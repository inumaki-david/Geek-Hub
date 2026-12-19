<?php
    session_start(); // Inicia a sessão para verificar o acesso
    require_once '../connect.php'; // Inclui a conexão com o bd

    // Proteção de login
    if (!isset($_SESSION['usuario_id'])) {
        header("Location: ../login.php");
        exit;
    }

    // Esta página só processa o formulário de renovação (POST + token CSRF validado no helpers.php)
    if ($_SERVER["REQUEST_METHOD"] != "POST") {
        header("Location: listar_emprestimos.php");
        exit;
    }

    $id_emprestimo = isset($_POST['id_emprestimo']) ? (int) $_POST['id_emprestimo'] : 0;

    // Regras configuráveis (lidas ANTES da transação)
    $max_renovacoes = (int) config_get($pdo, 'max_renovacoes', 1);
    $dias_renovacao = (int) config_get($pdo, 'dias_renovacao', 7);
    $max_dias_aluguel = dias_maximos_aluguel($pdo);

    // Cada renovação é um novo período de aluguel: não pode passar do limite definido pelo gerente
    if ($dias_renovacao > $max_dias_aluguel) {
        flash_set('erro', "Não é possível renovar: cada renovação soma {$dias_renovacao} dia(s), mais que o limite de {$max_dias_aluguel} dia(s) de aluguel definido pelo gerente. Peça ao gerente para ajustar em Configurações.");
        header("Location: listar_emprestimos.php");
        exit;
    }

    try {
        $pdo->beginTransaction();

        // Trava o empréstimo para evitar renovações simultâneas
        $stmt = $pdo->prepare("SELECT e.*, m.nome AS membro_nome, m.status_ativo AS membro_ativo, p.titulo AS produto_titulo
                               FROM emprestimos e
                               JOIN membros m ON e.membro_id = m.id
                               JOIN produtos p ON e.produto_id = p.id
                               WHERE e.id = :id AND e.status != 'Concluído'
                               FOR UPDATE OF e");
        $stmt->execute(['id' => $id_emprestimo]);
        $emp = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$emp) {
            throw new RuntimeException("Empréstimo não encontrado ou já devolvido.");
        }

        // REGRA 1: só renova quem ainda está no prazo
        if ($emp['data_fim_prevista'] < date('Y-m-d')) {
            throw new RuntimeException("Não é possível renovar: este empréstimo já está atrasado. Faça a devolução.");
        }

        // REGRA 2: limite de renovações por empréstimo
        if ($max_renovacoes <= 0 || (int) $emp['renovacoes'] >= $max_renovacoes) {
            throw new RuntimeException("Limite de renovações atingido para este empréstimo (máximo: {$max_renovacoes}).");
        }

        // REGRA 3: o membro precisa estar ativo e sem nenhum outro empréstimo atrasado
        if (!$emp['membro_ativo']) {
            throw new RuntimeException("Não é possível renovar: o membro está inativo.");
        }
        $stmtAtraso = $pdo->prepare("SELECT COUNT(*) FROM emprestimos WHERE membro_id = :mid AND status != 'Concluído' AND data_fim_prevista < CURRENT_DATE");
        $stmtAtraso->execute(['mid' => $emp['membro_id']]);
        if ($stmtAtraso->fetchColumn() > 0) {
            throw new RuntimeException("Não é possível renovar: o membro possui empréstimo(s) atrasado(s).");
        }

        // REGRA 4: se há gente na lista de espera por este título, ele precisa voltar para a fila
        $na_fila = 0;
        $pdo->exec("SAVEPOINT sp_reservas");
        try {
            $stmtFila = $pdo->prepare("SELECT COUNT(*) FROM reservas WHERE produto_id = :pid AND status = 'Aguardando'");
            $stmtFila->execute(['pid' => $emp['produto_id']]);
            $na_fila = (int) $stmtFila->fetchColumn();
            $pdo->exec("RELEASE SAVEPOINT sp_reservas");
        } catch (PDOException $e) {
            // Tabela de reservas ainda não criada: segue sem esta regra
            $pdo->exec("ROLLBACK TO SAVEPOINT sp_reservas");
        }
        if ($na_fila > 0) {
            throw new RuntimeException("Não é possível renovar: há {$na_fila} membro(s) na lista de espera por este título.");
        }

        // Tudo certo: prorroga o prazo
        $nova_data = date('Y-m-d', strtotime($emp['data_fim_prevista'] . " +{$dias_renovacao} days"));

        $stmtUp = $pdo->prepare("UPDATE emprestimos SET data_fim_prevista = :nova_data, renovacoes = renovacoes + 1 WHERE id = :id");
        $stmtUp->execute(['nova_data' => $nova_data, 'id' => $id_emprestimo]);

        $pdo->commit();

        registrarLog($pdo, $_SESSION['usuario_id'], 'Renovação', "Renovou o empréstimo #{$id_emprestimo} do produto '{$emp['produto_titulo']}' (membro '{$emp['membro_nome']}'). Novo prazo: " . date('d/m/Y', strtotime($nova_data)) . " (+{$dias_renovacao} dia(s)).");

        flash_set('sucesso', "Empréstimo renovado! Novo prazo de devolução: " . date('d/m/Y', strtotime($nova_data)) . ".");

    } catch (PDOException $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        error_log('Geek Hub - erro ao renovar emprestimo: ' . $e->getMessage());
        flash_set('erro', "Erro ao renovar o empréstimo. Tente novamente.");
    } catch (RuntimeException $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        flash_set('erro', $e->getMessage());
    }

    header("Location: listar_emprestimos.php");
    exit;
