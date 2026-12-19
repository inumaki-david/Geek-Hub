<?php
    session_start(); // Inicia a sessão para verificar o acesso
    require_once '../connect.php'; // Inclui a conexão com o bd

    // Proteção de login
    if (!isset($_SESSION['usuario_id'])) {
        header("Location: ../login.php");
        exit;
    }

    $erro = "";

    $id_reserva = isset($_GET['id']) ? (int) $_GET['id'] : (isset($_POST['id']) ? (int) $_POST['id'] : 0);
    if ($id_reserva <= 0) {
        header("Location: listar_reservas.php");
        exit;
    }

    // Prazo (em dias) que o cliente terá para retirar o título (configurável pelo Gerente).
    // Lido ANTES de qualquer transação.
    $dias_retirada = reservas_dias_retirada($pdo);

    // Carrega a reserva (só as que ainda estão aguardando) e a posição dela na fila do título
    try {
        $stmt = $pdo->prepare("SELECT x.* FROM (
                                   SELECT r.id, r.status, r.criada_em, r.avisada_em, r.prazo_retirada, r.membro_id, r.produto_id,
                                          m.nome AS membro_nome, m.telefone AS membro_telefone,
                                          p.titulo AS produto_titulo, p.imagem_capa, p.quantidade AS estoque,
                                          ROW_NUMBER() OVER (PARTITION BY r.produto_id ORDER BY r.criada_em ASC, r.id ASC) AS posicao
                                     FROM reservas r
                                     JOIN membros m ON r.membro_id = m.id
                                     JOIN produtos p ON r.produto_id = p.id
                                    WHERE r.status = 'Aguardando'
                               ) x WHERE x.id = :id");
        $stmt->execute(['id' => $id_reserva]);
        $reserva = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log('Geek Hub - erro ao abrir aviso de reserva: ' . $e->getMessage());
        die("Erro ao carregar a reserva. Se o banco de dados for de uma versão antiga, recrie-o com o arquivo db/dump_geekhub.sql atualizado.");
    }

    if (!$reserva) {
        flash_set('erro', "Reserva não encontrada ou já finalizada.");
        header("Location: listar_reservas.php");
        exit;
    }
    if ((int) $reserva['posicao'] > (int) $reserva['estoque']) {
        flash_set('erro', "Este título ainda não está disponível para {$reserva['membro_nome']}: ele é o {$reserva['posicao']}º da fila e há {$reserva['estoque']} unidade(s) em estoque.");
        header("Location: listar_reservas.php");
        exit;
    }
    if (!empty($reserva['avisada_em'])) {
        flash_set('info', "{$reserva['membro_nome']} já foi avisado(a) em " . data_br($reserva['avisada_em']) . ". Prazo para retirada: até " . data_br($reserva['prazo_retirada']) . ".");
        header("Location: listar_reservas.php");
        exit;
    }

    // Confirmação: "Sim, já avisei" -> só agora o prazo de retirada começa a contar
    if ($_SERVER["REQUEST_METHOD"] == "POST") {
        try {
            $pdo->beginTransaction();

            // Trava a reserva para evitar confirmação dupla (duas pessoas ao mesmo tempo)
            $stmtTrava = $pdo->prepare("SELECT id FROM reservas WHERE id = :id AND status = 'Aguardando' AND avisada_em IS NULL FOR UPDATE");
            $stmtTrava->execute(['id' => $id_reserva]);
            if (!$stmtTrava->fetch()) {
                throw new RuntimeException("Esta reserva já foi avisada ou finalizada por outra pessoa.");
            }

            // Confere de novo, dentro da transação, se ainda é a vez dele na fila
            $stmtVez = $pdo->prepare("SELECT p.quantidade AS estoque,
                                             (SELECT COUNT(*) FROM reservas r2
                                               WHERE r2.produto_id = r.produto_id AND r2.status = 'Aguardando'
                                                 AND (r2.criada_em < r.criada_em OR (r2.criada_em = r.criada_em AND r2.id <= r.id))) AS posicao
                                        FROM reservas r JOIN produtos p ON r.produto_id = p.id
                                       WHERE r.id = :id");
            $stmtVez->execute(['id' => $id_reserva]);
            $vez = $stmtVez->fetch(PDO::FETCH_ASSOC);
            if (!$vez || (int) $vez['posicao'] > (int) $vez['estoque']) {
                throw new RuntimeException("Este título não está mais disponível para este membro.");
            }

            $stmtAviso = $pdo->prepare("UPDATE reservas SET avisada_em = NOW(), prazo_retirada = CURRENT_DATE + (:dias)::integer
                                         WHERE id = :id RETURNING prazo_retirada");
            $stmtAviso->execute(['dias' => $dias_retirada, 'id' => $id_reserva]);
            $prazo = $stmtAviso->fetchColumn();

            $pdo->commit();

            registrarLog($pdo, $_SESSION['usuario_id'], 'Aviso de Reserva',
                "Confirmou que avisou o membro '{$reserva['membro_nome']}' pelo WhatsApp: o produto '{$reserva['produto_titulo']}' está disponível para retirada até " . data_br($prazo) . " ({$dias_retirada} dia(s)).");
            flash_set('sucesso', "Aviso confirmado! {$reserva['membro_nome']} tem até " . data_br($prazo) . " para retirar '{$reserva['produto_titulo']}'. Passado o prazo, a reserva será cancelada automaticamente.");
            header("Location: listar_reservas.php");
            exit;

        } catch (PDOException $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            error_log('Geek Hub - erro ao confirmar aviso de reserva: ' . $e->getMessage());
            $erro = "Erro ao confirmar o aviso. Tente novamente.";
        } catch (RuntimeException $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            $erro = $e->getMessage();
        }
    }

    // Mensagem pronta para o WhatsApp (o prazo informado é o que valerá se a confirmação for feita agora)
    $prazo_previsto = date('d/m/Y', strtotime("+{$dias_retirada} days"));
    $mensagem = "Olá, " . primeiro_nome($reserva['membro_nome']) . "! Aqui é da Geek Hub. "
              . "O título *" . $reserva['produto_titulo'] . "* que você reservou já está disponível para retirada! "
              . "Você tem *" . $dias_retirada . "* dia(s), até *" . $prazo_previsto . "*, para vir buscá-lo e fazer o empréstimo. "
              . "Depois desse prazo a reserva será cancelada e passará para o próximo da fila. "
              . "Qualquer dúvida, é só responder esta mensagem.";
    $link_whats = whatsapp_link($reserva['membro_telefone'], $mensagem);

    $base_path = "../";
    require_once '../header.php';
?>

<style>
    .card-aviso { text-align: center; max-width: 480px; margin: 0 auto; border-top: 5px solid var(--primary) !important; }
    .card-aviso h2 { color: var(--primary); margin-top: 0; }
    .titulo-destaque { font-size: 20px; font-weight: bold; margin: 15px 0 5px 0; color: var(--text-primary); }
    .capa-filme { max-width: 120px; border-radius: var(--radius-sm); margin-bottom: 15px; box-shadow: 0 4px 10px rgba(0,0,0,0.5); }

    .passo { text-align: left; margin-top: 18px; padding: 14px; border: 1px solid var(--outline); border-radius: var(--radius-card); background-color: var(--surface-low); }
    .passo-titulo { font-weight: bold; margin-bottom: 8px; color: var(--text-primary); }
    .previa-msg { margin-top: 10px; padding: 10px; border-radius: var(--radius-sm); background-color: var(--surface-high); color: var(--text-secondary); font-size: 13px; line-height: 19px; text-align: left; white-space: pre-line; overflow-wrap: anywhere; }
    .confirmacao { border-color: var(--primary); }

    .botoes { display: flex; justify-content: space-between; margin-top: 20px; gap: 10px; }
    .btn { padding: 12px 20px; flex: 1; text-align: center; text-decoration: none; }
    .btn-whats-grande { display: flex; align-items: center; justify-content: center; width: 100%; box-sizing: border-box; }
</style>

<div class="card-aviso">
    <h2>💬 Avisar cliente</h2>
    <p style="color: var(--text-secondary);">O título reservado já está disponível. Avise o cliente pelo WhatsApp e depois confirme abaixo.</p>

    <?php if (!empty($reserva['imagem_capa'])): ?>
        <img src="<?= esc($reserva['imagem_capa']) ?>" alt="Capa de <?= esc($reserva['produto_titulo']) ?>" class="capa-filme">
    <?php endif; ?>
    <div class="titulo-destaque">"<?= esc($reserva['produto_titulo']) ?>"</div>
    <p style="color: var(--text-secondary); margin-top: 0;">
        Reservado por <strong><?= esc($reserva['membro_nome']) ?></strong> em <?= data_br($reserva['criada_em']) ?><br>
        Telefone: <?= esc($reserva['membro_telefone']) ?>
    </p>

    <?php if ($erro): ?>
        <div class="erro" style="margin-bottom: 10px;"><?= esc($erro) ?></div>
    <?php endif; ?>

    <div class="passo">
        <div class="passo-titulo">1. Envie a mensagem pelo WhatsApp</div>
        <?php if ($link_whats): ?>
            <a href="<?= esc($link_whats) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-whats btn-whats-grande">💬 Abrir o WhatsApp com a mensagem pronta</a>
        <?php else: ?>
            <div class="info-box" style="padding: 10px;">Este membro não tem um telefone válido cadastrado. Avise por outro meio (ligação, pessoalmente) e confirme abaixo.</div>
        <?php endif; ?>
        <div class="previa-msg"><?= esc($mensagem) ?></div>
    </div>

    <form action="avisar_reserva.php" method="POST">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int) $reserva['id'] ?>">

        <div class="passo confirmacao">
            <div class="passo-titulo">2. Você já avisou <?= esc(primeiro_nome($reserva['membro_nome'])) ?> pelo WhatsApp?</div>
            <div style="color: var(--text-secondary); font-size: 14px; line-height: 21px;">
                O prazo de <strong><?= (int) $dias_retirada ?> dia(s)</strong> para retirar o título <strong>só começa a contar depois da sua confirmação</strong>.
                Confirmando agora, <?= esc(primeiro_nome($reserva['membro_nome'])) ?> terá até <strong><?= esc($prazo_previsto) ?></strong>.
                Passado o prazo, a reserva é cancelada automaticamente e o próximo da fila passa a ser avisado.
            </div>
        </div>

        <div class="botoes">
            <a href="listar_reservas.php" class="btn btn-cancelar">Ainda não</a>
            <button type="submit" class="btn">✅ Sim, já avisei</button>
        </div>
    </form>
</div>

<?php
    require_once '../footer.php';
?>
