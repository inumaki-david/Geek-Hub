<?php
    session_start(); // Inicia a sessão para verificar o acesso
    require_once '../connect.php'; // Inclui a conexão com o bd

    // Proteção de login
    if (!isset($_SESSION['usuario_id'])) {
        header("Location: ../login.php");
        exit;
    }

    $erro = "";

    // Taxa fixa de multa (configurável pelo Gerente). Lida ANTES de qualquer transação.
    $taxa_fixa_atraso = (float) config_get($pdo, 'taxa_fixa_multa', 5.00);

    // Processar a Devolução (POST)
    // IMPORTANTE: o formulário envia APENAS o id do empréstimo. Produto, membro e multa são lidos/recalculados aqui no servidor, a partir do que está gravado no banco.
    if ($_SERVER["REQUEST_METHOD"] == "POST") {
        $id_emprestimo = isset($_POST['id_emprestimo']) ? (int) $_POST['id_emprestimo'] : 0;

        try {
            $pdo->beginTransaction();

            // Trava o registro para evitar devolução dupla (duas abas / dois funcionários ao mesmo tempo)
            $stmtBusca = $pdo->prepare("SELECT * FROM emprestimos WHERE id = :id AND status != 'Concluído' FOR UPDATE");
            $stmtBusca->execute(['id' => $id_emprestimo]);
            $emp = $stmtBusca->fetch(PDO::FETCH_ASSOC);

            if (!$emp) {
                throw new RuntimeException("Empréstimo não encontrado ou já devolvido.");
            }

            $produto_id = (int) $emp['produto_id'];
            $membro_id = (int) $emp['membro_id'];
            $calculo = calcular_devolucao($emp, $taxa_fixa_atraso);
            $multa_aplicada = number_format($calculo['multa'], 2, '.', '');

            $stmtEmp = $pdo->prepare("UPDATE emprestimos SET status = 'Concluído', data_devolucao = CURRENT_DATE, multa_aplicada = :multa WHERE id = :id");
            $stmtEmp->execute(['multa' => $multa_aplicada, 'id' => $id_emprestimo]);

            $stmtProd = $pdo->prepare("UPDATE produtos SET quantidade = quantidade + 1, disponivel = true WHERE id = :produto_id");
            $stmtProd->execute(['produto_id' => $produto_id]);

            $stmtVerifica = $pdo->prepare("SELECT COUNT(*) FROM emprestimos WHERE membro_id = :membro_id AND status != 'Concluído' AND data_fim_prevista < CURRENT_DATE");
            $stmtVerifica->execute(['membro_id' => $membro_id]);

            if ($stmtVerifica->fetchColumn() == 0) {
                $stmtReativa = $pdo->prepare("UPDATE membros SET status_ativo = true WHERE id = :membro_id");
                $stmtReativa->execute(['membro_id' => $membro_id]);
            }

            // Busca os nomes para um log mais limpo (ainda dentro da transação)
            $stmtNomes = $pdo->prepare("SELECT (SELECT titulo FROM produtos WHERE id = :pid) AS produto, (SELECT nome FROM membros WHERE id = :mid) AS membro");
            $stmtNomes->execute(['pid' => $produto_id, 'mid' => $membro_id]);
            $nomes = $stmtNomes->fetch(PDO::FETCH_ASSOC);

            $pdo->commit();

            registrarLog($pdo, $_SESSION['usuario_id'], 'Devolução', "Recebeu a devolução do produto '{$nomes['produto']}' do cliente '{$nomes['membro']}'. Multa aplicada: R$ " . number_format($calculo['multa'], 2, ',', '.'));

            flash_set('sucesso', "Devolução registrada com sucesso! Total recebido: " . brl($calculo['total']) . ".");

            // Avisa se há membros esperando por este título (lista de espera)
            try {
                $stmtFila = $pdo->prepare("SELECT COUNT(*) FROM reservas WHERE produto_id = :pid AND status = 'Aguardando'");
                $stmtFila->execute(['pid' => $produto_id]);
                $na_fila = (int) $stmtFila->fetchColumn();
                if ($na_fila > 0) {
                    flash_set('info', "Atenção: há {$na_fila} reserva(s) aguardando o título '{$nomes['produto']}'. Avise o primeiro da fila em Reservas.");
                }
            } catch (PDOException $e) {
                // Tabela de reservas ainda não criada: ignora
            }

            header("Location: listar_emprestimos.php");
            exit;
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            error_log('Geek Hub - erro na devolucao: ' . $e->getMessage());
            $erro = "Erro ao processar a devolução. Tente novamente.";
        } catch (RuntimeException $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            $erro = $e->getMessage();
        }
    }

    // Identifica o empréstimo (GET ao abrir a tela; POST caso a devolução tenha falhado e a tela seja exibida de novo)
    $id = isset($_GET['id']) ? (int) $_GET['id'] : (isset($_POST['id_emprestimo']) ? (int) $_POST['id_emprestimo'] : 0);
    if ($id <= 0) {
        header("Location: listar_emprestimos.php");
        exit;
    }

    try {
        $sql = "SELECT e.*, m.nome AS membro_nome, p.titulo AS produto_titulo FROM emprestimos e
                JOIN membros m ON e.membro_id = m.id
                JOIN produtos p ON e.produto_id = p.id
                WHERE e.id = :id AND e.status != 'Concluído'";
        $stmt = $pdo->prepare($sql);
        $stmt->execute(['id' => $id]);
        $emprestimo = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$emprestimo) {
            echo "<h2>Erro: Empréstimo não encontrado ou já devolvido!</h2>";
            exit;
        }

        // Mesmo cálculo usado no momento de gravar a devolução
        $calculo = calcular_devolucao($emprestimo, $taxa_fixa_atraso);
        $hoje = $calculo['hoje'];
        $diaria = $calculo['diaria'];
        $dias_previstos = $calculo['dias_previstos'];
        $valor_base = $calculo['valor_base'];
        $dias_atraso = $calculo['dias_atraso'];
        $multa = $calculo['multa'];
        $total_pagar = $calculo['total'];

    } catch (PDOException $e) {
        error_log('Geek Hub - erro ao abrir devolucao: ' . $e->getMessage());
        die("Erro ao carregar o empréstimo. Tente novamente.");
    }

    $base_path = "../";
    require_once '../header.php';
?>

<style>
    .recibo-card { width: 100%; max-width: 500px; margin: 0 auto; }
    h2 { text-align: center; color: var(--primary); margin-top: 0; border-bottom: 1px solid var(--outline); padding-bottom: 15px; }
    .linha { display: flex; justify-content: space-between; margin-bottom: 12px; font-size: 15px; }
    .destaque { font-weight: bold; color: var(--text-primary); }
    .atraso { color: var(--error-text); font-weight: bold; }
    hr { border: 0; border-top: 1px dashed var(--outline); margin: 20px 0; }
    .total { font-size: 22px; font-weight: bold; color: var(--success-text); text-align: right; }
    .botoes { display: flex; justify-content: space-between; margin-top: 30px; gap: 10px; }
    .btn { padding: 12px 20px; flex: 1; text-align: center; text-decoration: none; }
</style>

<div class="recibo-card">
    <h2>Resumo da Devolução</h2>
    <?php if ($erro): ?> <div style="color: red; margin-bottom: 15px; text-align: center;"><?= esc($erro) ?></div> <?php endif; ?>
    
    <div class="linha"><span>Cliente:</span><span class="destaque"><?= htmlspecialchars($emprestimo['membro_nome']) ?></span></div>
    <div class="linha"><span>Produto:</span><span class="destaque"><?= htmlspecialchars($emprestimo['produto_titulo']) ?></span></div>
    <hr>
    <div class="linha"><span>Data Saída:</span><span><?= date('d/m/Y', strtotime($emprestimo['data_inicio'])) ?></span></div>
    <div class="linha"><span>Prazo Combinado:</span><span><?= date('d/m/Y', strtotime($emprestimo['data_fim_prevista'])) ?></span></div>
    <div class="linha"><span>Data de Hoje:</span><span class="destaque"><?= $hoje->format('d/m/Y') ?></span></div>
    <hr>
    <div class="linha">
        <span>Valor Base (<?= $dias_previstos ?> dia/s x R$ <?= number_format($diaria, 2, ',', '.') ?>):</span>
        <span>R$ <?= number_format($valor_base, 2, ',', '.') ?></span>
    </div>
    
    <?php if ($dias_atraso > 0): ?>
        <div class="linha atraso">
            <span>Atraso Identificado:</span>
            <span><?= $dias_atraso ?> dia(s)</span>
        </div>
        <div class="linha atraso">
            <span>Multa Aplicada:</span>
            <span>+ R$ <?= number_format($multa, 2, ',', '.') ?> (Inclui taxa fixa de R$ <?= number_format($taxa_fixa_atraso, 2, ',', '.') ?>)</span>
        </div>
    <?php else: ?>
        <div class="linha" style="color: #28a745;">
            <span>Atraso:</span>
            <span>Sem atrasos! Entregue no prazo.</span>
        </div>
    <?php endif; ?>
    <hr>
    <div class="linha total"><span>TOTAL A PAGAR:</span><span>R$ <?= number_format($total_pagar, 2, ',', '.') ?></span></div>

    <form action="devolucao.php" method="POST" class="botoes">
        <?= csrf_field() ?>
        <input type="hidden" name="id_emprestimo" value="<?= (int) $emprestimo['id'] ?>">
        <a href="listar_emprestimos.php" class="btn btn-cancelar">Cancelar</a>
        <button type="submit" class="btn btn-confirmar">Receber Pagamento & Devolver</button>
    </form>
</div>

<?php 
    require_once '../footer.php'; 
?>