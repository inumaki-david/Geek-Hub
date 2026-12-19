<?php
    session_start(); // Inicia a sessão para verificar o acesso
    require_once '../connect.php'; // Inclui a conexão com o bd

    // Proteção de login
    if (!isset($_SESSION['usuario_id'])) {
        header("Location: ../login.php");
        exit;
    }

    // Título pré-selecionado (vem do Acervo ou do perfil do produto); é opcional
    $produto_pre = isset($_GET['produto_id']) ? (int) $_GET['produto_id'] : 0;

    $erro = "";
    $aviso = "";

    // Processa a nova reserva
    if ($_SERVER["REQUEST_METHOD"] == "POST") {
        $produto_id = isset($_POST['produto_id']) ? (int) $_POST['produto_id'] : 0;
        $membro_id = isset($_POST['membro_id']) ? (int) $_POST['membro_id'] : 0;
        $produto_pre = $produto_id;

        try {
            if ($produto_id <= 0 || $membro_id <= 0) {
                throw new RuntimeException("Selecione o título e o membro que deseja colocar na lista de espera.");
            }

            $pdo->beginTransaction();

            // Trava o produto para conferir estoque e empréstimos com segurança
            $stmtProd = $pdo->prepare("SELECT p.titulo, p.quantidade, (SELECT COUNT(*) FROM emprestimos er WHERE er.produto_id = p.id AND er.status != 'Concluído') AS emprestados
                                       FROM produtos p WHERE p.id = :id FOR UPDATE OF p");
            $stmtProd->execute(['id' => $produto_id]);
            $prod = $stmtProd->fetch(PDO::FETCH_ASSOC);

            if (!$prod) {
                throw new RuntimeException("Produto não encontrado.");
            }
            // REGRA: só se reserva título SEM estoque...
            if ((int) $prod['quantidade'] > 0) {
                throw new RuntimeException("Este título está disponível no estoque. Faça o empréstimo direto em vez de reservar.");
            }
            // ...e que esteja emprestado agora (senão nenhuma cópia vai voltar)
            if ((int) $prod['emprestados'] === 0) {
                throw new RuntimeException("Este título está fora de circulação (sem estoque e sem empréstimos em aberto) e não pode ser reservado.");
            }

            $stmtMembro = $pdo->prepare("SELECT nome, status_ativo FROM membros WHERE id = :id");
            $stmtMembro->execute(['id' => $membro_id]);
            $membro = $stmtMembro->fetch(PDO::FETCH_ASSOC);

            if (!$membro) {
                throw new RuntimeException("Membro não encontrado.");
            }
            if (!$membro['status_ativo']) {
                throw new RuntimeException("Membros inativos não podem fazer reservas.");
            }

            $stmtIns = $pdo->prepare("INSERT INTO reservas (membro_id, produto_id, usuario_id) VALUES (:mid, :pid, :uid)");
            $stmtIns->execute(['mid' => $membro_id, 'pid' => $produto_id, 'uid' => $_SESSION['usuario_id']]);

            $stmtPos = $pdo->prepare("SELECT COUNT(*) FROM reservas WHERE produto_id = :pid AND status = 'Aguardando'");
            $stmtPos->execute(['pid' => $produto_id]);
            $posicao = (int) $stmtPos->fetchColumn();

            $pdo->commit();

            registrarLog($pdo, $_SESSION['usuario_id'], 'Nova Reserva', "Reservou o produto '{$prod['titulo']}' para o membro '{$membro['nome']}' (posição {$posicao} na fila).");
            flash_set('sucesso', "Reserva registrada! {$membro['nome']} está na posição {$posicao} da fila para '{$prod['titulo']}'.");
            header("Location: listar_reservas.php");
            exit;

        } catch (PDOException $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            if ($e->getCode() === '23505') {
                $erro = "Este membro já está na lista de espera deste título.";
            } elseif ($e->getCode() === '42P01') {
                $erro = "A tabela de reservas não existe. Recrie o banco com o arquivo db/dump_geekhub.sql atualizado.";
            } else {
                error_log('Geek Hub - erro ao criar reserva: ' . $e->getMessage());
                $erro = "Erro ao registrar a reserva. Tente novamente.";
            }
        } catch (RuntimeException $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            $erro = $e->getMessage();
        }
    }

    // Listas do formulário: SOMENTE títulos que podem ser reservados e membros ativos
    $produtos = array();
    $membros = array();
    try {
        $stmtLista = $pdo->query("SELECT p.id, p.titulo,
                                         (SELECT COUNT(*) FROM reservas r WHERE r.produto_id = p.id AND r.status = 'Aguardando') AS fila
                                  FROM produtos p
                                  WHERE " . SQL_PRODUTO_RESERVAVEL . "
                                  ORDER BY p.titulo ASC");
        $produtos = $stmtLista->fetchAll(PDO::FETCH_ASSOC);

        $membros = $pdo->query("SELECT id, nome, cpf FROM membros WHERE status_ativo = true ORDER BY nome ASC")->fetchAll(PDO::FETCH_ASSOC);

        // Veio um título pela URL que não está na lista? Explica o motivo
        if ($produto_pre > 0 && $_SERVER["REQUEST_METHOD"] != "POST") {
            $ids_reservaveis = array_map('intval', array_column($produtos, 'id'));
            if (!in_array($produto_pre, $ids_reservaveis, true)) {
                $stmtMotivo = $pdo->prepare("SELECT titulo, quantidade FROM produtos WHERE id = :id");
                $stmtMotivo->execute(['id' => $produto_pre]);
                $motivo = $stmtMotivo->fetch(PDO::FETCH_ASSOC);
                if ($motivo && (int) $motivo['quantidade'] > 0) {
                    $aviso = "O título \"{$motivo['titulo']}\" está disponível no estoque e não precisa de reserva: faça o empréstimo direto.";
                } elseif ($motivo) {
                    $aviso = "O título \"{$motivo['titulo']}\" está fora de circulação (sem estoque e sem empréstimos em aberto) e não pode ser reservado.";
                }
                $produto_pre = 0;
            }
        }
    } catch (PDOException $e) {
        if ($e->getCode() === '42P01') {
            $erro = "A tabela de reservas não existe. Recrie o banco com o arquivo db/dump_geekhub.sql atualizado.";
        } else {
            error_log('Geek Hub - erro ao abrir nova reserva: ' . $e->getMessage());
            $erro = "Erro ao carregar os dados. Tente novamente.";
        }
    }

    $base_path = "../";
    require_once '../header.php';
?>

<div class="container pg-v2" style="max-width: 600px;">
    <h2>Nova Reserva</h2>

    <div class="info-box" style="padding: 14px; margin-bottom: 18px;">
        <strong>Regras:</strong><br>
        1. A lista mostra apenas os títulos que podem ser reservados: sem estoque agora e emprestados no momento.<br>
        2. Títulos disponíveis no estoque devem ser emprestados direto.<br>
        3. Membros inativos não podem reservar.<br>
        4. A fila segue a ordem de chegada: quando o título voltar, o primeiro da fila tem prioridade.
    </div>

    <?php if ($aviso): ?>
        <div class="info-box" style="margin-bottom: 15px; padding: 12px;"><?= esc($aviso) ?></div>
    <?php endif; ?>

    <?php if ($erro): ?>
        <div class="erro" style="margin-bottom: 15px; padding: 12px;"><?= esc($erro) ?></div>
    <?php endif; ?>

    <?php if (count($produtos) === 0): ?>
        <div class="sucesso" style="margin-bottom: 15px; padding: 12px;">
            No momento nenhum título está indisponível: todos podem ser emprestados direto.
        </div>
        <a href="../emprestimos/novo_emprestimo.php" class="btn btn-novo">📦 Ir para o Empréstimo</a>
    <?php else: ?>
        <form action="nova_reserva.php" method="POST">
            <?= csrf_field() ?>

            <div class="form-group">
                <label>Título indisponível *</label>
                <select id="produto_id" name="produto_id" class="select-pesquisa" style="width: 100%;" required>
                    <option value="">Pesquise ou Selecione o Título</option>
                    <?php foreach ($produtos as $p): ?>
                        <option value="<?= (int) $p['id'] ?>" <?= ((int) $p['id'] === $produto_pre) ? 'selected' : '' ?>>
                            <?= esc($p['titulo']) ?> (<?= (int) $p['fila'] ?> na fila)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label>Membro (Pesquise por Nome) *</label>
                <select id="membro_id" name="membro_id" class="select-pesquisa" style="width: 100%;" required>
                    <option value="">Pesquise ou Selecione o Membro</option>
                    <?php foreach ($membros as $m): ?>
                        <option value="<?= (int) $m['id'] ?>"><?= esc($m['nome']) ?> - <?= esc($m['cpf']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <button type="submit">⏳ Entrar na Lista de Espera</button>
        </form>
    <?php endif; ?>

    <br>
    <a href="listar_reservas.php" class="btn btn-voltar">⬅️ Ver Reservas</a>
</div>

<script>
    $(document).ready(function() {
        $('.select-pesquisa').select2({ language: "pt-BR" });
    });
</script>

<?php
    require_once '../footer.php';
?>
