<?php
    session_start();
    require_once 'connect.php';

    if (!isset($_SESSION['usuario_id'])) {
        header("Location: login.php");
        exit;
    }

    if (isset($_GET['sair'])) {
        session_destroy();
        header("Location: login.php");
        exit;
    }

    $e_gerente = eh_gerente();

    // ====== DADOS DO USUÁRIO / SISTEMA (painel da esquerda) ======
    $nome_usuario = isset($_SESSION['nome_usuario']) ? $_SESSION['nome_usuario'] : '';
    $partes_nome = preg_split('/\s+/', trim($nome_usuario));
    $primeiro_nome = $partes_nome[0];

    // Saudação inicial
    // 05h-11h59 = Bom dia | 12h-17h59 = Boa tarde | 18h-04h59 = Boa noite
    $hora = (int) date('G');
    if ($hora >= 5 && $hora < 12) {
        $saudacao = 'Bom dia';
    } elseif ($hora >= 12 && $hora < 18) {
        $saudacao = 'Boa tarde';
    } else {
        $saudacao = 'Boa noite';
    }
    $dias_semana = array('domingo', 'segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado');
    $nomes_meses_extenso = array(1 => 'janeiro', 2 => 'fevereiro', 3 => 'março', 4 => 'abril', 5 => 'maio', 6 => 'junho',
                                 7 => 'julho', 8 => 'agosto', 9 => 'setembro', 10 => 'outubro', 11 => 'novembro', 12 => 'dezembro');
    $data_extenso = $dias_semana[(int) date('w')] . ', ' . date('j') . ' de ' . $nomes_meses_extenso[(int) date('n')] . ' de ' . date('Y');

    $sistema = array('titulos' => 0, 'unidades' => 0, 'membros_ativos' => 0);
    try {
        $sistema = $pdo->query("SELECT (SELECT COUNT(*) FROM produtos) AS titulos,
                                       (SELECT COALESCE(SUM(quantidade), 0) FROM produtos) AS unidades,
                                       (SELECT COUNT(*) FROM membros WHERE status_ativo = true) AS membros_ativos")->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log('Geek Hub - erro nos dados do sistema: ' . $e->getMessage());
    }

    // ====== DADOS DO DASHBOARD ======
    $kpi = array('no_prazo' => 0, 'vencem_hoje' => 0, 'atrasados' => 0);
    $reservas_aguardando = 0;
    $avisos_pendentes = 0;
    $top_itens = array();
    $receita_meses = array();
    $receita_mes_atual = 0;

    try {
        // Empréstimos em andamento, vencendo hoje e atrasados
        $kpi = $pdo->query("SELECT
                COUNT(*) FILTER (WHERE status != 'Concluído' AND data_fim_prevista >= CURRENT_DATE) AS no_prazo,
                COUNT(*) FILTER (WHERE status != 'Concluído' AND data_fim_prevista = CURRENT_DATE) AS vencem_hoje,
                COUNT(*) FILTER (WHERE status != 'Concluído' AND data_fim_prevista < CURRENT_DATE) AS atrasados
            FROM emprestimos")->fetch(PDO::FETCH_ASSOC);

        // Itens mais alugados (top 5)
        $top_itens = $pdo->query("SELECT p.id, p.titulo, COUNT(*) AS vezes
                                  FROM emprestimos e JOIN produtos p ON e.produto_id = p.id
                                  GROUP BY p.id, p.titulo
                                  ORDER BY vezes DESC, p.titulo ASC
                                  LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);

        // Receita dos últimos 6 meses (apenas Gerente enxerga valores financeiros)
        if ($e_gerente) {
            $stmtRec = $pdo->query("SELECT to_char(date_trunc('month', e.data_devolucao), 'YYYY-MM') AS mes,
                                           COALESCE(SUM(" . SQL_VALOR_TOTAL . "), 0) AS total
                                    FROM emprestimos e
                                    WHERE e.status = 'Concluído'
                                      AND e.data_devolucao >= (date_trunc('month', CURRENT_DATE) - INTERVAL '5 months')
                                    GROUP BY 1 ORDER BY 1");
            $por_mes = array();
            foreach ($stmtRec->fetchAll(PDO::FETCH_ASSOC) as $linha) {
                $por_mes[$linha['mes']] = (float) $linha['total'];
            }
            $nomes_meses = array(1 => 'Jan', 2 => 'Fev', 3 => 'Mar', 4 => 'Abr', 5 => 'Mai', 6 => 'Jun',
                                 7 => 'Jul', 8 => 'Ago', 9 => 'Set', 10 => 'Out', 11 => 'Nov', 12 => 'Dez');
            for ($i = 5; $i >= 0; $i--) {
                $ts = strtotime("first day of -{$i} month");
                $chave = date('Y-m', $ts);
                $receita_meses[] = array('rotulo' => $nomes_meses[(int) date('n', $ts)], 'valor' => isset($por_mes[$chave]) ? $por_mes[$chave] : 0.0);
            }
            $receita_mes_atual = $receita_meses[5]['valor'];
        }
    } catch (PDOException $e) {
        error_log('Geek Hub - erro no dashboard: ' . $e->getMessage());
    }

    // Reservas aguardando (a tabela pode não existir se o banco ainda for a versão antiga)
    try {
        $reservas_aguardando = (int) $pdo->query("SELECT COUNT(*) FROM reservas WHERE status = 'Aguardando'")->fetchColumn();
        $avisos_pendentes = reservas_pendentes_aviso($pdo);
    } catch (PDOException $e) {
        $reservas_aguardando = 0;
    }

    $max_vezes = 0;
    foreach ($top_itens as $t) { $max_vezes = max($max_vezes, (int) $t['vezes']); }
    $max_receita = 0;
    foreach ($receita_meses as $r) { $max_receita = max($max_receita, $r['valor']); }

    $base_path = "";
    require_once 'header.php';
?>

<style>
    .home-grid { display: grid; grid-template-columns: minmax(0, 1.1fr) minmax(0, 1fr); gap: 20px; align-items: start; max-width: 1280px; margin: 20px auto; padding: 0 16px; box-sizing: border-box; }
    .home-esquerda, .home-direita { min-width: 0; }

    .dashboard {
        margin-top: 16px;
        padding: 18px;
        box-sizing: border-box;
        background-color: rgba(18, 20, 20, 0.70);   
        border: 1px solid var(--outline);
        border-radius: var(--radius-card);
        -webkit-backdrop-filter: blur(6px);
        backdrop-filter: blur(6px);                 
    }
    .dashboard h2 {
        margin: 0 0 16px 0;
        padding-bottom: 10px;
        border-bottom: 1px solid var(--outline);
        color: #1275e2;                             
        font-size: 22px;
        letter-spacing: 0.3px;
        text-shadow: 0 2px 6px rgba(0, 0, 0, 0.6);
    }

    /* Painel do usuário / sistema */
    .painel-usuario { display: flex; flex-wrap: wrap; align-items: center; gap: 14px; background-color: var(--surface-low); border: 1px solid var(--outline); border-radius: var(--radius-card); padding: 16px; }
    .painel-usuario .dados { flex: 1; min-width: 180px; }
    .saudacao { font-size: 20px; font-weight: bold; color: var(--text-primary); overflow-wrap: anywhere; }
    .badge-perfil { display: inline-block; margin-top: 4px; padding: 2px 10px; border-radius: 999px; border: 1px solid var(--outline); background-color: var(--surface-high); color: var(--text-primary); font-size: 12px; font-weight: bold; }
    .data-hoje { margin-top: 6px; font-size: 13px; color: var(--text-secondary); }
    .mini-stats { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px; width: 100%; }
    .mini-stat { background-color: var(--surface-high); border-radius: var(--radius-btn); padding: 10px 6px; text-align: center; }
    .mini-stat .num { font-size: 20px; font-weight: bold; color: var(--text-primary); }
    .mini-stat .txt { font-size: 11px; text-transform: uppercase; letter-spacing: 0.4px; color: var(--text-secondary); }

    /* Ações rápidas (coluna da direita) */
    .container-cards { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; padding: 0; margin: 0; max-width: none; }
    .container-cards .card { margin: 0 !important; min-width: 0; text-align: center; display: flex; flex-direction: column; }
    .container-cards .card h3 { margin-top: 0; }
    .container-cards .card p { flex: 1; }
    .card { background: white; padding: 30px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0,0,0,0.1); text-align: center; }
    .card h3 { color: #3182ce; margin-top: 0; }
    .btn { display: inline-block; padding: 10px 20px; background-color: #3182ce; color: white; text-decoration: none; border-radius: 4px; margin-top: 15px; font-weight: bold;}
    .btn:hover { background-color: #2b6cb0; }
    .container-cards .card .btn { margin-top: 12px; }

    @media (max-width: 1000px) {
        /* Uma coluna só. No celular as AÇÕES RÁPIDAS vêm logo depois do painel do usuário
           (o que se usa o tempo todo) e o dashboard fica por último. */
        .home-grid { grid-template-columns: 1fr; gap: 16px; }
        .home-esquerda { display: contents; }
        .painel-usuario { order: 1; }
        .home-direita { order: 2; }
        .dashboard { order: 3; margin-top: 0; }
        .dashboard h2 { margin-top: 0; }
    }
    @media (max-width: 480px) {
        .home-grid { padding: 0 10px; margin: 12px auto; }
        .painel-usuario { padding: 14px; gap: 12px; }
        .saudacao { font-size: 18px; }
        .mini-stat .num { font-size: 18px; }
        .mini-stat .txt { font-size: 11px; letter-spacing: 0; }

        /* Ações rápidas viram "atalhos" compactos: título + botão, 2 por linha */
        .container-cards { gap: 10px; }
        .container-cards .card { padding: 14px 10px !important; }
        .container-cards .card h3 { margin-bottom: 4px; font-size: 16px; }
        .container-cards .card p { display: none; }
        .container-cards .card .btn { margin-top: 8px; padding: 12px 6px; font-size: 12px; min-height: 44px; box-sizing: border-box; display: flex; align-items: center; justify-content: center; line-height: 1.2; }

        .dashboard .dash-kpi { flex: 1 1 calc(50% - 6px); padding: 12px 8px; }
        .dashboard .dash-kpi .valor { font-size: 20px; }
        .dashboard { padding: 12px; }
    }

    /* ===== Dashboard ===== */
    .dash-kpis { display: flex; flex-wrap: wrap; gap: 12px; }
    .dash-kpi { flex: 1 1 170px; box-sizing: border-box; display: block; text-decoration: none; background-color: var(--surface-low); border: 1px solid var(--outline); border-radius: var(--radius-card); padding: 14px; text-align: center; }
    a.dash-kpi:hover { background-color: var(--surface-high); }
    .dash-kpi .valor { font-size: 24px; font-weight: bold; color: var(--text-primary); overflow-wrap: anywhere; }
    .dash-kpi .rotulo { font-size: 12px; text-transform: uppercase; letter-spacing: 0.5px; color: var(--text-secondary); }
    .dash-kpi.perigo .valor { color: var(--error-text); }
    .dash-kpi.positivo .valor { color: #aac7ff; }
    .dash-graficos { display: grid; grid-template-columns: 1fr; gap: 12px; margin-top: 12px; }
    .dash-painel { background-color: var(--surface-low); border: 1px solid var(--outline); border-radius: var(--radius-card); padding: 16px; }
    .dash-painel h3 { margin: 0 0 12px 0; font-size: 15px; color: var(--text-primary); }
    .barra-linha { min-height: 34px; display: grid; grid-template-columns: minmax(80px, 38%) 1fr auto; align-items: center; gap: 8px; margin-bottom: 10px; font-size: 13px; }
    .barra-rotulo { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: var(--text-secondary); }
    .barra-rotulo a { display: block; padding: 6px 0; overflow: hidden; text-overflow: ellipsis; color: inherit; text-decoration: none; }
    .barra-rotulo a:hover { color: var(--primary); }
    .barra-trilho { background-color: var(--surface-highest); border-radius: 999px; height: 12px; overflow: hidden; }
    .barra-preenchida { background-color: var(--primary); height: 100%; border-radius: 999px; }
    .barra-valor { color: var(--text-primary); font-weight: bold; min-width: 34px; text-align: right; }
    .colunas { display: flex; gap: 8px; align-items: flex-end; }
    .coluna { flex: 1; min-width: 0; text-align: center; }
    .coluna-area { height: 120px; display: flex; align-items: flex-end; }
    .coluna-barra { width: 100%; background: linear-gradient(180deg, #5b9cf0 0%, var(--primary) 100%); border-radius: 6px 6px 0 0; min-height: 3px; }
    .coluna-valor { font-size: 11px; color: var(--text-primary); height: 16px; overflow: hidden; white-space: nowrap; }
    .coluna-mes { font-size: 12px; color: var(--text-secondary); margin-top: 4px; }
    .dash-vazio { color: var(--text-secondary); font-size: 13px; }
</style>

<div class="home-grid">

    <section class="home-esquerda">
    <div class="painel-usuario">
        <?= avatar_html($_SESSION['usuario_id'], $nome_usuario, 'lg', '') ?>
        <div class="dados">
            <div class="saudacao"><span id="saudacao-txt"><?= esc($saudacao) ?></span>, <?= esc($primeiro_nome) ?>!</div>
            <span class="badge-perfil"><?= $e_gerente ? 'Gerente' : 'Funcionário' ?></span>
            <div class="data-hoje">📅 <span id="data-hoje-txt"><?= esc($data_extenso) ?></span></div>
        </div>
        <div class="mini-stats">
            <div class="mini-stat"><div class="num"><?= (int) $sistema['titulos'] ?></div><div class="txt">Títulos no acervo</div></div>
            <div class="mini-stat"><div class="num"><?= (int) $sistema['unidades'] ?></div><div class="txt">Unidades em estoque</div></div>
            <div class="mini-stat"><div class="num"><?= (int) $sistema['membros_ativos'] ?></div><div class="txt">Membros ativos</div></div>
        </div>
    </div>

    <div class="dashboard">
        <h2>Visão Geral</h2>
    
        <div class="dash-kpis">
            <a href="emprestimos/listar_emprestimos.php?status_emp=Pendente" class="dash-kpi">
                <div class="valor"><?= (int) $kpi['no_prazo'] ?></div>
                <div class="rotulo">Empréstimos em andamento</div>
            </a>
            <a href="emprestimos/listar_emprestimos.php?status_emp=Pendente" class="dash-kpi <?= ((int) $kpi['vencem_hoje'] > 0) ? 'perigo' : '' ?>">
                <div class="valor"><?= (int) $kpi['vencem_hoje'] ?></div>
                <div class="rotulo">Vencem hoje</div>
            </a>
            <a href="emprestimos/atrasos.php" class="dash-kpi <?= ((int) $kpi['atrasados'] > 0) ? 'perigo' : '' ?>">
                <div class="valor"><?= (int) $kpi['atrasados'] ?></div>
                <div class="rotulo">Atrasados (ver e cobrar)</div>
            </a>
            <a href="reservas/listar_reservas.php" class="dash-kpi">
                <div class="valor"><?= (int) $reservas_aguardando ?></div>
                <div class="rotulo">Reservas aguardando</div>
            </a>
            <a href="reservas/listar_reservas.php" class="dash-kpi <?= ((int) $avisos_pendentes > 0) ? 'perigo' : '' ?>">
                <div class="valor"><?= (int) $avisos_pendentes ?></div>
                <div class="rotulo">Reservas a avisar (WhatsApp)</div>
            </a>
            <?php if ($e_gerente): ?>
                <a href="relatorios/receita.php" class="dash-kpi positivo">
                    <div class="valor"><?= brl($receita_mes_atual) ?></div>
                    <div class="rotulo">Receita do mês</div>
                </a>
            <?php endif; ?>
        </div>
    
        <div class="dash-graficos">
            <div class="dash-painel">
                <h3>Itens mais alugados</h3>
                <?php if (count($top_itens) > 0): ?>
                    <?php foreach ($top_itens as $t): ?>
                        <?php $pct = ($max_vezes > 0) ? round(((int) $t['vezes'] / $max_vezes) * 100) : 0; ?>
                        <div class="barra-linha">
                            <div class="barra-rotulo" title="<?= esc($t['titulo']) ?>"><a href="produtos/perfil_produto.php?id=<?= (int) $t['id'] ?>"><?= esc($t['titulo']) ?></a></div>
                            <div class="barra-trilho"><div class="barra-preenchida" style="width: <?= (int) $pct ?>%;"></div></div>
                            <div class="barra-valor"><?= (int) $t['vezes'] ?>x</div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="dash-vazio">Ainda não há empréstimos registrados.</div>
                <?php endif; ?>
            </div>
    
            <?php if ($e_gerente): ?>
                <div class="dash-painel">
                    <h3>Receita dos últimos 6 meses</h3>
                    <div class="colunas">
                        <?php foreach ($receita_meses as $r): ?>
                            <?php $pct = ($max_receita > 0) ? round(($r['valor'] / $max_receita) * 100) : 0; ?>
                            <div class="coluna" title="<?= esc(brl($r['valor'])) ?>">
                                <div class="coluna-valor"><?= $r['valor'] > 0 ? esc(number_format($r['valor'], 0, ',', '.')) : '' ?></div>
                                <div class="coluna-area"><div class="coluna-barra" style="height: <?= (int) $pct ?>%;"></div></div>
                                <div class="coluna-mes"><?= esc($r['rotulo']) ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="dash-vazio" style="margin-top: 8px;">Valores em R$ (aluguéis + multas das devoluções do mês).</div>
                </div>
            <?php endif; ?>
        </div>
    </div>
    </section>

    <section class="home-direita">
        <div class="container-cards">
            <div class="card">
                <h3>Acervo</h3>
                <p>Gerencie filmes, jogos e mangás da locadora.</p>
                <a href="produtos/listar.php" class="btn">Acessar Acervo</a>
            </div>
        
            <div class="card">
                <h3>Membros</h3>
                <p>Cadastre e gerencie os clientes da locadora.</p>
                <a href="membros/listar_membros.php" class="btn">Gerenciar Membros</a>
            </div>
        
            <div class="card">
                <h3>Empréstimos</h3>
                <p>Realize empréstimos e controle as devoluções.</p>
                <a href="emprestimos/listar_emprestimos.php" class="btn">Gerenciar Empréstimos</a>
            </div>

            <div class="card">
                <h3>Reservas</h3>
                <p>Controle a lista de espera dos títulos indisponíveis.</p>
                <a href="reservas/listar_reservas.php" class="btn">Ver Reservas</a>
            </div>
        
            <?php if ($_SESSION['perfil_acesso'] === 'Gerente'): ?>
                <div class="card" style="border-top: 5px solid #e53e3e;">
                    <h3 style="color: #e53e3e;">Usuários</h3>
                    <p>Gerencie os usuários, mude cargos e resete senhas.</p>
                    <a href="usuarios/listar_usuarios.php" class="btn" style="background-color: #e53e3e;">Controlar Acessos</a>
                </div>
            <?php endif; ?>
        
            <?php if ($_SESSION['perfil_acesso'] === 'Gerente'): ?>
                <div class="card" style="border-top: 5px solid #e53e3e;">
                    <h3 style="color: #e53e3e;">Auditoria</h3>
                    <p>Visualize e gere relatórios de atividades do sistema.</p>
                    <a href="auditoria/relatorio_logs.php" class="btn" style="background-color: #e53e3e;">Acessar Relatórios</a>
                </div>
            <?php endif; ?>
        
            <?php if ($_SESSION['perfil_acesso'] === 'Gerente'): ?>
                <div class="card" style="border-top: 5px solid #e53e3e;">
                    <h3 style="color: #e53e3e;">Receita e Multas</h3>
                    <p>Acompanhe o faturamento por período e exporte em CSV.</p>
                    <a href="relatorios/receita.php" class="btn" style="background-color: #e53e3e;">Ver Relatório</a>
                </div>
        
                <div class="card" style="border-top: 5px solid #e53e3e;">
                    <h3 style="color: #e53e3e;">Configurações</h3>
                    <p>Ajuste a taxa de multa e as regras de renovação.</p>
                    <a href="configuracoes/configuracoes.php" class="btn" style="background-color: #e53e3e;">Configurar</a>
                </div>
            <?php endif; ?>
        </div>
    </section>

</div>

<script>
    // Saudação e data pelo horário LOCAL do aparelho do usuário (independe do fuso do servidor)
    (function () {
        var agora = new Date();
        var h = agora.getHours();
        var saudacao = (h >= 5 && h < 12) ? 'Bom dia' : ((h >= 12 && h < 18) ? 'Boa tarde' : 'Boa noite');
        var elSaudacao = document.getElementById('saudacao-txt');
        if (elSaudacao) { elSaudacao.textContent = saudacao; }
        var elData = document.getElementById('data-hoje-txt');
        if (elData) {
            try {
                elData.textContent = agora.toLocaleDateString('pt-BR', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
            } catch (e) { /* mantém a data enviada pelo servidor */ }
        }
    })();
</script>

<?php
    require_once 'footer.php';
?>