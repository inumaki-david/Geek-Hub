<?php
    session_start(); // Inicia a sessão para verificar o acesso
    require_once '../connect.php'; // Inclui a conexão com o bd

    // Proteção de login e de perfil (relatório financeiro: somente Gerente)
    if (!isset($_SESSION['usuario_id'])) {
        header("Location: ../login.php");
        exit;
    }
    if (!eh_gerente()) {
        die("<h2>Acesso Negado.</h2><a href='../index.php'>Voltar ao Painel</a>");
    }

    // Período do relatório (padrão: do dia 1º do mês até hoje)
    $data_inicio = (isset($_GET['data_inicio']) && data_valida($_GET['data_inicio'])) ? $_GET['data_inicio'] : date('Y-m-01');
    $data_fim = (isset($_GET['data_fim']) && data_valida($_GET['data_fim'])) ? $_GET['data_fim'] : date('Y-m-d');
    if ($data_inicio > $data_fim) {
        $troca = $data_inicio; $data_inicio = $data_fim; $data_fim = $troca;
    }

    $paginacao = array('linhas' => array(), 'total' => 0, 'pagina' => 1, 'total_paginas' => 1, 'por_pagina' => POR_PAGINA);
    $resumo = array('qtd' => 0, 'alugueis' => 0, 'multas' => 0, 'total' => 0, 'com_multa' => 0);
    $devolucoes = array();

    try {
        $filtro = " WHERE e.status = 'Concluído' AND e.data_devolucao BETWEEN :ini AND :fim";
        $params = array('ini' => $data_inicio, 'fim' => $data_fim);

        $sql = "SELECT e.id, e.membro_id, e.produto_id, e.data_devolucao, e.multa_aplicada,
                       " . SQL_VALOR_BASE . " AS valor_base, " . SQL_VALOR_TOTAL . " AS valor_total,
                       m.nome AS membro_nome, p.titulo AS produto_titulo
                FROM emprestimos e
                JOIN membros m ON e.membro_id = m.id
                JOIN produtos p ON e.produto_id = p.id" . $filtro . "
                ORDER BY e.data_devolucao DESC, e.id DESC";

        // Exportação CSV (todas as devoluções do período, sem paginação)
        if (csv_solicitado()) {
            $stmtCsv = $pdo->prepare($sql);
            $stmtCsv->execute($params);
            $linhas_csv = array();
            foreach ($stmtCsv->fetchAll(PDO::FETCH_ASSOC) as $l) {
                $linhas_csv[] = array($l['id'], data_br($l['data_devolucao']), $l['membro_nome'], $l['produto_titulo'],
                                      number_format($l['valor_base'], 2, ',', ''), number_format($l['multa_aplicada'], 2, ',', ''),
                                      number_format($l['valor_total'], 2, ',', ''));
            }
            $total_csv = csv_enviar('receita_geekhub',
                array('Empréstimo', 'Data da Devolução', 'Membro', 'Produto', 'Valor dos Aluguéis (R$)', 'Multa (R$)', 'Total (R$)'),
                $linhas_csv);
            registrarLog($pdo, $_SESSION['usuario_id'], 'Exportação de Dados', "Exportou o relatório de receita em CSV ($total_csv devolução(ões)). Período: " . data_br($data_inicio) . " a " . data_br($data_fim) . ".");
            exit;
        }

        $stmtResumo = $pdo->prepare("SELECT COUNT(*) AS qtd,
                    COALESCE(SUM(" . SQL_VALOR_BASE . "), 0) AS alugueis,
                    COALESCE(SUM(e.multa_aplicada), 0) AS multas,
                    COALESCE(SUM(" . SQL_VALOR_TOTAL . "), 0) AS total,
                    COUNT(*) FILTER (WHERE e.multa_aplicada > 0) AS com_multa
                FROM emprestimos e" . $filtro);
        $stmtResumo->execute($params);
        $resumo = $stmtResumo->fetch(PDO::FETCH_ASSOC);

        $paginacao = paginar($pdo, $sql, $params);
        $devolucoes = $paginacao['linhas'];
    } catch (PDOException $e) {
        error_log('Geek Hub - erro no relatorio de receita: ' . $e->getMessage());
        echo "Erro ao gerar o relatório. Tente novamente.";
    }

    $base_path = "../";
    require_once '../header.php';
?>

<div class="container pg-v2">
    <h2>Receita e Multas</h2>

    <div class="barra-acoes">
        <a href="../index.php" class="btn btn-voltar">⬅️ Voltar ao Painel</a>
    </div>

    <form method="GET" action="receita.php" class="box-filtro">
        <div class="filtro-grupo">
            <label for="data_inicio">Devoluções a partir de:</label>
            <input type="date" id="data_inicio" name="data_inicio" value="<?= esc($data_inicio) ?>">
        </div>
        <div class="filtro-grupo">
            <label for="data_fim">Até:</label>
            <input type="date" id="data_fim" name="data_fim" value="<?= esc($data_fim) ?>">
        </div>
        <div class="barra-botoes-filtro">
            <a href="receita.php" class="btn-limpar">Mês atual</a>
            <button type="submit" name="exportar" value="csv" class="btn-exportar" title="Baixa em CSV todas as devoluções do período">📥 Exportar CSV</button>
            <button type="submit" class="btn-filtrar">🔍 Gerar Relatório</button>
        </div>
    </form>

    <div class="kpis">
        <div class="kpi sucesso-kpi"><div class="kpi-valor"><?= brl($resumo['total']) ?></div><div class="kpi-rotulo">Total recebido</div></div>
        <div class="kpi"><div class="kpi-valor"><?= brl($resumo['alugueis']) ?></div><div class="kpi-rotulo">Aluguéis</div></div>
        <div class="kpi <?= ((float) $resumo['multas'] > 0) ? 'alerta' : '' ?>"><div class="kpi-valor"><?= brl($resumo['multas']) ?></div><div class="kpi-rotulo">Multas</div></div>
        <div class="kpi"><div class="kpi-valor"><?= (int) $resumo['qtd'] ?></div><div class="kpi-rotulo">Devoluções no período</div></div>
        <div class="kpi"><div class="kpi-valor"><?= (int) $resumo['com_multa'] ?></div><div class="kpi-rotulo">Devolvidas com multa</div></div>
    </div>

    <table>
        <thead>
            <tr>
                <th>Empréstimo</th>
                <th>Devolução</th>
                <th>Membro</th>
                <th>Produto</th>
                <th>Aluguel</th>
                <th>Multa</th>
                <th>Total</th>
            </tr>
        </thead>
        <tbody>
            <?php if (count($devolucoes) > 0): ?>
                <?php foreach ($devolucoes as $d): ?>
                    <tr>
                        <td data-label="Empréstimo">#<?= (int) $d['id'] ?></td>
                        <td data-label="Devolução"><?= data_br($d['data_devolucao']) ?></td>
                        <td data-label="Membro"><a href="../membros/perfil_membro.php?id=<?= (int) $d['membro_id'] ?>" class="link-perfil"><?= esc($d['membro_nome']) ?></a></td>
                        <td data-label="Produto"><a href="../produtos/perfil_produto.php?id=<?= (int) $d['produto_id'] ?>" class="link-perfil"><?= esc($d['produto_titulo']) ?></a></td>
                        <td data-label="Aluguel"><?= brl($d['valor_base']) ?></td>
                        <td data-label="Multa"><?= ((float) $d['multa_aplicada'] > 0) ? brl($d['multa_aplicada']) : '-' ?></td>
                        <td data-label="Total"><strong><?= brl($d['valor_total']) ?></strong></td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="7" style="text-align: center; padding: 20px;">Nenhuma devolução registrada neste período.</td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>

    <?= paginacao_html($paginacao) ?>
</div>

<?php
    require_once '../footer.php';
?>
