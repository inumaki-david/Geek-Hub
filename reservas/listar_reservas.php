<?php
    session_start(); // Inicia a sessão para verificar o acesso
    require_once '../connect.php'; // Inclui a conexão com o bd

    // Proteção de login
    if (!isset($_SESSION['usuario_id'])) {
        header("Location: ../login.php");
        exit;
    }

    $busca = isset($_GET['busca']) ? trim($_GET['busca']) : '';
    $status = isset($_GET['status']) ? $_GET['status'] : 'Aguardando';
    if (!in_array($status, array('Aguardando', 'Atendida', 'Cancelada', 'Todas'), true)) {
        $status = 'Aguardando';
    }

    $paginacao = array('linhas' => array(), 'total' => 0, 'pagina' => 1, 'total_paginas' => 1, 'por_pagina' => POR_PAGINA);
    $reservas = array();
    $erro_tabela = '';

    try {
        // A posição na fila é calculada sobre TODAS as reservas (por isso os filtros ficam na consulta externa)
        $sql = "SELECT x.* FROM (
                    SELECT r.id, r.status, r.criada_em, r.avisada_em, r.prazo_retirada, r.motivo_cancelamento, r.membro_id, r.produto_id,
                           m.nome AS membro_nome, m.telefone AS membro_telefone, m.status_ativo AS membro_ativo,
                           p.titulo AS produto_titulo, p.quantidade AS estoque,
                           ROW_NUMBER() OVER (PARTITION BY r.produto_id, r.status ORDER BY r.criada_em ASC, r.id ASC) AS posicao
                    FROM reservas r
                    JOIN membros m ON r.membro_id = m.id
                    JOIN produtos p ON r.produto_id = p.id
                ) x WHERE 1=1";
        $params = array();

        if ($status !== 'Todas') {
            $sql .= " AND x.status = :status";
            $params['status'] = $status;
        }
        if (!empty($busca)) {
            $sql .= " AND (x.membro_nome ILIKE :busca OR x.produto_titulo ILIKE :busca)";
            $params['busca'] = "%$busca%";
        }

        if ($status === 'Aguardando') {
            $sql .= " ORDER BY x.produto_titulo ASC, x.posicao ASC, x.id ASC";
        } else {
            $sql .= " ORDER BY x.criada_em DESC, x.id DESC";
        }

        $paginacao = paginar($pdo, $sql, $params);
        $reservas = $paginacao['linhas'];
    } catch (PDOException $e) {
        if ($e->getCode() === '42P01' || $e->getCode() === '42703') {
            $erro_tabela = "O banco de dados está na versão antiga (faltam tabelas ou colunas de reservas). Recrie o banco com o arquivo db/dump_geekhub.sql atualizado.";
        } else {
            error_log('Geek Hub - erro ao listar reservas: ' . $e->getMessage());
            $erro_tabela = "Erro ao carregar as reservas. Tente novamente.";
        }
    }

    // Reservas cujo título já está disponível e que ainda esperam o aviso ao cliente + prazo configurado
    $pendentes_aviso = reservas_pendentes_aviso($pdo);
    $dias_retirada = reservas_dias_retirada($pdo);

    $base_path = "../";
    require_once '../header.php';
?>

<div class="container pg-v2">
    <h2>Reservas e Lista de Espera</h2>

    <?= flash_render() ?>

    <?php if ($erro_tabela): ?>
        <div class="erro" style="margin-bottom: 15px; padding: 12px;"><?= esc($erro_tabela) ?></div>
    <?php endif; ?>

    <?php if ($pendentes_aviso > 0): ?>
        <div class="info-box" style="margin-bottom: 15px; padding: 12px;">
            ⚠️ <strong><?= (int) $pendentes_aviso ?></strong> reserva(s) já têm o título disponível e aguardam o <strong>aviso ao cliente</strong>.
            Use o botão "Avisar cliente" para enviar o WhatsApp e confirmar. O prazo de <?= (int) $dias_retirada ?> dia(s) para retirada só começa a contar depois da sua confirmação.
        </div>
    <?php endif; ?>

    <div class="barra-acoes">
        <a href="../index.php" class="btn btn-voltar">⬅️ Voltar ao Painel</a>
        <a href="nova_reserva.php" class="btn btn-novo">Nova Reserva</a>
    </div>

    <form method="GET" action="listar_reservas.php" class="box-filtro">
        <div class="filtro-grupo" style="flex: 2;">
            <label for="busca">Pesquisar Membro ou Título:</label>
            <input type="text" id="busca" name="busca" value="<?= esc($busca) ?>" placeholder="Nome do membro ou título...">
        </div>
        <div class="filtro-grupo">
            <label for="status">Situação:</label>
            <select id="status" name="status">
                <option value="Aguardando" <?= $status == 'Aguardando' ? 'selected' : '' ?>>Aguardando</option>
                <option value="Atendida" <?= $status == 'Atendida' ? 'selected' : '' ?>>Atendidas</option>
                <option value="Cancelada" <?= $status == 'Cancelada' ? 'selected' : '' ?>>Canceladas</option>
                <option value="Todas" <?= $status == 'Todas' ? 'selected' : '' ?>>Todas</option>
            </select>
        </div>
        <div class="barra-botoes-filtro">
            <a href="listar_reservas.php" class="btn-limpar">Limpar</a>
            <button type="submit" class="btn-filtrar">🔍 Filtrar</button>
        </div>
    </form>

    <table>
        <thead>
            <tr>
                <th>Posição</th>
                <th>Membro</th>
                <th>Título</th>
                <th>Reservado em</th>
                <th>Situação</th>
                <th>Ações</th>
            </tr>
        </thead>
        <tbody>
            <?php if (count($reservas) > 0): ?>
                <?php foreach ($reservas as $r): ?>
                    <?php
                        $aguardando = ($r['status'] === 'Aguardando');
                        // Está "na vez" quando a posição cabe no estoque atual (ex.: 1 unidade devolvida = 1º da fila)
                        $na_vez = $aguardando && ((int) $r['posicao'] <= (int) $r['estoque']);
                        $ja_avisado = $na_vez && !empty($r['avisada_em']);
                        $sit = reserva_situacao($r['status'], $na_vez, $r['avisada_em'], $r['prazo_retirada'], $r['motivo_cancelamento']);

                        // Lembrete (reenvio) para quem já foi avisado
                        $mensagem = "Olá, " . primeiro_nome($r['membro_nome']) . "! Aqui é da Geek Hub. "
                                  . "Passando para lembrar que o título *" . $r['produto_titulo'] . "* que você reservou está disponível para retirada até *"
                                  . data_br($r['prazo_retirada']) . "*. Depois dessa data a reserva será cancelada e passará para o próximo da fila. "
                                  . "Qualquer dúvida, é só responder esta mensagem.";
                        $link_whats = $ja_avisado ? whatsapp_link($r['membro_telefone'], $mensagem) : null;
                    ?>
                    <tr>
                        <td data-label="Posição"><?= $aguardando ? ((int) $r['posicao']) . 'º' : '-' ?></td>
                        <td data-label="Membro">
                            <a href="../membros/perfil_membro.php?id=<?= (int) $r['membro_id'] ?>" class="link-perfil"><?= esc($r['membro_nome']) ?></a>
                            <?php if (!$r['membro_ativo']): ?><br><small style="color: var(--error-text);">(Inativo)</small><?php endif; ?>
                        </td>
                        <td data-label="Título"><a href="../produtos/perfil_produto.php?id=<?= (int) $r['produto_id'] ?>" class="link-perfil"><?= esc($r['produto_titulo']) ?></a></td>
                        <td data-label="Reservado em"><?= data_br($r['criada_em']) ?></td>
                        <td data-label="Situação">
                            <span class="status <?= $sit['classe'] ?>"><?= esc($sit['rotulo']) ?></span>
                            <?php if ($sit['detalhe'] !== ''): ?>
                                <small class="detalhe-situacao"><?= esc($sit['detalhe']) ?></small>
                            <?php endif; ?>
                        </td>
                        <td data-label="Ações">
<div class="grupo-acoes">
                            <?php if ($na_vez && !$ja_avisado): ?>
                                <a href="avisar_reserva.php?id=<?= (int) $r['id'] ?>" class="btn btn-whats">💬 Avisar cliente</a>
                            <?php endif; ?>
                            <?php if ($ja_avisado): ?>
                                <?php if ($r['membro_ativo']): ?>
                                    <a href="../emprestimos/novo_emprestimo.php?membro_id=<?= (int) $r['membro_id'] ?>&produto_id=<?= (int) $r['produto_id'] ?>" class="btn btn-novo">📦 Emprestar</a>
                                <?php endif; ?>
                                <?php if ($link_whats): ?>
                                    <a href="<?= esc($link_whats) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-whats">💬 Lembrar</a>
                                <?php endif; ?>
                            <?php endif; ?>
                            <?php if ($aguardando): ?>
                                <a href="cancelar_reserva.php?id=<?= (int) $r['id'] ?>" class="btn btn-excluir">Cancelar</a>
                            <?php else: ?>
                                -
                            <?php endif; ?>
</div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="6" style="text-align: center; padding: 20px;">Nenhuma reserva encontrada.</td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>

    <?= paginacao_html($paginacao) ?>
</div>

<?php
    require_once '../footer.php';
?>
