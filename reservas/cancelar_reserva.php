<?php
    session_start(); // Inicia a sessão e inclui a conexão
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

    // Carrega os dados da reserva (precisa ainda estar aguardando)
    try {
        $stmt = $pdo->prepare("SELECT r.id, r.status, r.criada_em, r.membro_id, r.produto_id,
                                      m.nome AS membro_nome, p.titulo AS produto_titulo, p.imagem_capa
                               FROM reservas r
                               JOIN membros m ON r.membro_id = m.id
                               JOIN produtos p ON r.produto_id = p.id
                               WHERE r.id = :id");
        $stmt->execute(['id' => $id_reserva]);
        $reserva = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log('Geek Hub - erro ao abrir cancelamento de reserva: ' . $e->getMessage());
        die("Erro ao carregar a reserva. Tente novamente.");
    }

    if (!$reserva) {
        flash_set('erro', "Reserva não encontrada.");
        header("Location: listar_reservas.php");
        exit;
    }
    if ($reserva['status'] !== 'Aguardando') {
        flash_set('erro', "Esta reserva já foi finalizada e não pode mais ser cancelada.");
        header("Location: listar_reservas.php");
        exit;
    }

    // Processar o cancelamento (POST + token CSRF validado no helpers.php)
    if ($_SERVER["REQUEST_METHOD"] == "POST") {
        $senha_confirmacao = isset($_POST['senha_confirmacao']) ? $_POST['senha_confirmacao'] : '';

        try {
            // Confirmação por senha: a senha de quem está logado
            $stmtUser = $pdo->prepare("SELECT senha_hash FROM usuarios WHERE id = :id");
            $stmtUser->execute(['id' => $_SESSION['usuario_id']]);
            $usuario = $stmtUser->fetch(PDO::FETCH_ASSOC);

            if ($usuario && password_verify($senha_confirmacao, $usuario['senha_hash'])) {
                $stmtCancela = $pdo->prepare("UPDATE reservas SET status = 'Cancelada' WHERE id = :id AND status = 'Aguardando'");
                $stmtCancela->execute(['id' => $id_reserva]);

                if ($stmtCancela->rowCount() > 0) {
                    registrarLog($pdo, $_SESSION['usuario_id'], 'Reserva Cancelada', "Cancelou a reserva do produto '{$reserva['produto_titulo']}' do membro '{$reserva['membro_nome']}'.");
                    flash_set('sucesso', "Reserva de {$reserva['membro_nome']} cancelada com sucesso.");
                } else {
                    flash_set('erro', "Esta reserva já havia sido finalizada.");
                }
                header("Location: listar_reservas.php");
                exit;
            } else {
                $erro = "Senha incorreta! A reserva foi mantida.";
            }
        } catch (PDOException $e) {
            error_log('Geek Hub - erro ao cancelar reserva: ' . $e->getMessage());
            $erro = "Erro ao cancelar a reserva. Tente novamente.";
        }
    }

    $base_path = "../";
    require_once '../header.php';
?>

<style>
    .card-aviso { text-align: center; max-width: 450px; margin: 0 auto; border-top: 5px solid var(--error-bg) !important; }
    .card-aviso h2 { color: var(--error-text); margin-top: 0; }
    .titulo-destaque { font-size: 20px; font-weight: bold; margin: 15px 0 5px 0; color: var(--text-primary); }

    .box-senha { padding: 15px; margin-top: 15px; text-align: left; }
    .box-senha label { display: block; font-size: 14px; font-weight: bold; margin-bottom: 8px; }
    .box-senha input { width: 100%; box-sizing: border-box; }

    .botoes { display: flex; justify-content: space-between; margin-top: 25px; gap: 10px; }
    .btn { padding: 12px 20px; flex: 1; text-align: center; text-decoration: none; }

    .capa-filme { max-width: 120px; border-radius: var(--radius-sm); margin-bottom: 15px; box-shadow: 0 4px 10px rgba(0,0,0,0.5); }
</style>

<div class="card-aviso">
    <h2>⚠️ Confirmação Necessária</h2>
    <p style="color: var(--text-secondary);">Você está a um passo de cancelar esta reserva. O membro perderá o lugar na lista de espera.</p>

    <?php if (!empty($reserva['imagem_capa'])): ?>
        <img src="<?= esc($reserva['imagem_capa']) ?>" alt="Capa" class="capa-filme">
    <?php endif; ?>
    <div class="titulo-destaque">"<?= esc($reserva['produto_titulo']) ?>"</div>
    <p style="color: var(--text-secondary); margin-top: 0;">
        Reservado por <strong><?= esc($reserva['membro_nome']) ?></strong> em <?= data_br($reserva['criada_em']) ?>
    </p>

    <form action="cancelar_reserva.php" method="POST">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int) $reserva['id'] ?>">

        <div class="box-senha">
            <label for="senha_confirmacao">Confirme a sua senha:</label>
            <input type="password" id="senha_confirmacao" name="senha_confirmacao" required placeholder="Digite a sua senha de segurança...">
        </div>

        <br>
        <?php if ($erro): ?>
            <div class="erro"><?= esc($erro) ?></div>
        <?php endif; ?>

        <div class="botoes">
            <a href="listar_reservas.php" class="btn btn-cancelar">Voltar</a>
            <button type="submit" class="btn btn-excluir">Cancelar Reserva</button>
        </div>
    </form>
</div>

<?php
    require_once '../footer.php';
?>
