<?php
    session_start(); // Inicia a sessão para verificar o acesso
    require_once '../connect.php'; // Inclui a conexão com o bd

    // Proteção de login
    if (!isset($_SESSION['usuario_id'])) {
        header("Location: ../login.php");
        exit;
    }

    // Inativa membros inadimplentes automaticamente (mesma rotina das outras telas)
    try {
        $pdo->exec("UPDATE membros SET status_ativo = false WHERE id IN (SELECT membro_id FROM emprestimos WHERE status != 'Concluído' AND data_fim_prevista < CURRENT_DATE)");
    } catch (PDOException $e) {}

    $taxa_fixa = (float) config_get($pdo, 'taxa_fixa_multa', 5.00);

    // ===== FILTROS (nome/CPF e período do prazo de devolução) =====
    $busca = isset($_GET['busca']) ? trim($_GET['busca']) : '';
    $data_inicio = (isset($_GET['data_inicio']) && data_valida($_GET['data_inicio'])) ? $_GET['data_inicio'] : '';
    $data_fim = (isset($_GET['data_fim']) && data_valida($_GET['data_fim'])) ? $_GET['data_fim'] : '';
    if ($data_inicio !== '' && $data_fim !== '' && $data_inicio > $data_fim) {
        $troca = $data_inicio; $data_inicio = $data_fim; $data_fim = $troca; // datas invertidas: corrige sozinho
    }
    $filtros_ativos = ($busca !== '' || $data_inicio !== '' || $data_fim !== '');

    // Condições: só empréstimos em andamento e já vencidos + filtros escolhidos
    $where = "e.status != 'Concluído' AND e.data_fim_prevista < CURRENT_DATE";
    $params = array();

    if ($busca !== '') {
        // Procura no nome e no CPF; se digitarem só os números do CPF (sem pontos e traço), também encontra
        $condicao = "m.nome ILIKE :busca OR m.cpf ILIKE :busca";
        $params['busca'] = "%$busca%";
        $digitos = preg_replace('/\D/', '', $busca);
        if (strlen($digitos) >= 3) {
            $condicao .= " OR regexp_replace(m.cpf, '\\D', '', 'g') LIKE :busca_digitos";
            $params['busca_digitos'] = "%$digitos%";
        }
        $where .= " AND ($condicao)";
    }
    if ($data_inicio !== '') {
        $where .= " AND e.data_fim_prevista >= :data_inicio";
        $params['data_inicio'] = $data_inicio;
    }
    if ($data_fim !== '') {
        $where .= " AND e.data_fim_prevista <= :data_fim";
        $params['data_fim'] = $data_fim;
    }

    $paginacao = array('linhas' => array(), 'total' => 0, 'pagina' => 1, 'total_paginas' => 1, 'por_pagina' => POR_PAGINA);
    $resumo = array('qtd' => 0, 'soma_diarias_atraso' => 0);
    $atrasados = array();

    try {
        $sql = "SELECT e.id, e.data_fim_prevista, e.valor_diaria_cobrado, e.membro_id, e.produto_id,
                       (CURRENT_DATE - e.data_fim_prevista) AS dias_atraso,
                       m.nome AS membro_nome, m.cpf AS membro_cpf, m.telefone AS membro_telefone,
                       p.titulo AS produto_titulo
                FROM emprestimos e
                JOIN membros m ON e.membro_id = m.id
                JOIN produtos p ON e.produto_id = p.id
                WHERE $where
                ORDER BY dias_atraso DESC, e.id ASC";
        $paginacao = paginar($pdo, $sql, $params);
        $atrasados = $paginacao['linhas'];

        // Totais (de todas as páginas, já considerando os filtros)
        $stmtResumo = $pdo->prepare("SELECT COUNT(*) AS qtd,
                                            COALESCE(SUM((CURRENT_DATE - e.data_fim_prevista) * e.valor_diaria_cobrado), 0) AS soma_diarias_atraso
                                     FROM emprestimos e
                                     JOIN membros m ON e.membro_id = m.id
                                     WHERE $where");
        $stmtResumo->execute($params);
        $resumo = $stmtResumo->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log('Geek Hub - erro ao listar atrasos: ' . $e->getMessage());
        echo "Erro ao carregar os atrasos. Tente novamente.";
        $atrasados = array();
    }

    $multa_total_estimada = (float) $resumo['soma_diarias_atraso'] + ((int) $resumo['qtd'] * $taxa_fixa);

    $base_path = "../";
    require_once '../header.php';
?>

<div class="container pg-v2">
    <h2>Empréstimos em Atraso</h2>

    <?= flash_render() ?>

    <div class="barra-acoes">
        <a href="../index.php" class="btn btn-voltar">⬅️ Voltar ao Painel</a>
        <a href="listar_emprestimos.php" class="btn btn-voltar">📋 Todos os Empréstimos</a>
    </div>

    <form method="GET" action="atrasos.php" class="box-filtro">
        <div class="filtro-grupo" style="flex: 2;">
            <label for="busca">Pesquisar Membro:</label>
            <input type="text" id="busca" name="busca" value="<?= esc($busca) ?>" placeholder="Nome ou CPF do membro...">
        </div>
        <div class="filtro-grupo">
            <label for="data_inicio">Prazo de devolução (de):</label>
            <input type="date" id="data_inicio" name="data_inicio" value="<?= esc($data_inicio) ?>">
        </div>
        <div class="filtro-grupo">
            <label for="data_fim">Prazo de devolução (até):</label>
            <input type="date" id="data_fim" name="data_fim" value="<?= esc($data_fim) ?>">
        </div>
        <div class="barra-botoes-filtro">
            <a href="atrasos.php" class="btn-limpar">Limpar Filtros</a>
            <button type="submit" class="btn-filtrar">🔍 Aplicar Filtros</button>
        </div>
    </form>

    <?php if ($filtros_ativos): ?>
        <div class="info-box" style="margin-bottom: 15px; padding: 12px;">
            🔎 Mostrando apenas os atrasos que correspondem aos filtros aplicados.
            <a href="atrasos.php" class="link-perfil">Limpar filtros</a>
        </div>
    <?php endif; ?>

    <div class="kpis">
        <div class="kpi alerta">
            <div class="kpi-valor"><?= (int) $resumo['qtd'] ?></div>
            <div class="kpi-rotulo"><?= $filtros_ativos ? 'Atrasados encontrados' : 'Empréstimos atrasados' ?></div>
        </div>
        <div class="kpi">
            <div class="kpi-valor"><?= brl($multa_total_estimada) ?></div>
            <div class="kpi-rotulo">Multas acumuladas (estimativa de hoje)</div>
        </div>
    </div>

    <table>
        <thead>
            <tr>
                <th>Cód</th>
                <th>Membro</th>
                <th>Produto</th>
                <th>Prazo</th>
                <th>Atraso</th>
                <th>Multa Atual</th>
                <th>Cobrança</th>
            </tr>
        </thead>
        <tbody>
            <?php if (count($atrasados) > 0): ?>
                <?php foreach ($atrasados as $a): ?>
                    <?php
                        $dias = (int) $a['dias_atraso'];
                        $multa = ($dias * (float) $a['valor_diaria_cobrado']) + $taxa_fixa;

                        // Mensagem de cobrança pronta para o WhatsApp
                        $mensagem = "Olá, " . primeiro_nome($a['membro_nome']) . "! Aqui é da Geek Hub 🎮. "
                                  . "Passando para lembrar que o item \"" . $a['produto_titulo'] . "\" estava com devolução prevista para "
                                  . data_br($a['data_fim_prevista']) . " e está com " . $dias . " dia(s) de atraso. "
                                  . "A multa até hoje é de " . brl($multa) . ". "
                                  . "Consegue devolvê-lo o quanto antes? Qualquer dúvida, é só responder esta mensagem. Obrigado!";
                        $link_whats = whatsapp_link($a['membro_telefone'], $mensagem);
                    ?>
                    <tr>
                        <td data-label="Cód">#<?= (int) $a['id'] ?></td>
                        <td data-label="Membro">
                            <strong><a href="../membros/perfil_membro.php?id=<?= (int) $a['membro_id'] ?>" class="link-perfil"><?= esc($a['membro_nome']) ?></a></strong><br>
                            <small>CPF: <?= esc($a['membro_cpf']) ?></small><br>
                            <small><?= esc($a['membro_telefone']) ?></small>
                        </td>
                        <td data-label="Produto"><a href="../produtos/perfil_produto.php?id=<?= (int) $a['produto_id'] ?>" class="link-perfil"><?= esc($a['produto_titulo']) ?></a></td>
                        <td data-label="Prazo"><?= data_br($a['data_fim_prevista']) ?></td>
                        <td data-label="Atraso"><span class="status status-atrasado"><?= $dias ?> dia(s)</span></td>
                        <td data-label="Multa Atual"><?= brl($multa) ?></td>
                        <td data-label="Ações">
                            <div class="grupo-acoes">
                                <?php if ($link_whats): ?>
                                    <a href="<?= esc($link_whats) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-whats">💬 Cobrar no WhatsApp</a>
                                <?php else: ?>
                                    <span class="sem-telefone">Telefone inválido ou não informado</span>
                                <?php endif; ?>
                                <a href="devolucao.php?id=<?= (int) $a['id'] ?>" class="btn btn-devolver">📦 Devolver</a>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="7" style="text-align: center; padding: 20px;">
                        <?= $filtros_ativos ? 'Nenhum atraso encontrado com estes filtros.' : '🎉 Nenhum empréstimo em atraso no momento.' ?>
                    </td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>

    <?= paginacao_html($paginacao) ?>
</div>

<?php
    require_once '../footer.php';
?>