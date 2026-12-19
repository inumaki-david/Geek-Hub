<?php
    session_start(); // Inicia a sessão para verificar o acesso
    require_once '../connect.php'; // Inclui a conexão com o bd

    // Proteção de login
    if (!isset($_SESSION['usuario_id'])) {
        header("Location: ../login.php");
        exit;
    }

    $id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
    if ($id <= 0) {
        header("Location: listar.php");
        exit;
    }

    $paginacao = array('linhas' => array(), 'total' => 0, 'pagina' => 1, 'total_paginas' => 1, 'por_pagina' => POR_PAGINA);
    $historico = array();
    $fila = array();

    try {
        $stmt = $pdo->prepare("SELECT p.*, " . SQL_PRODUTO_RESERVAVEL . " AS reservavel FROM produtos p WHERE p.id = :id");
        $stmt->execute(['id' => $id]);
        $produto = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$produto) {
            header("Location: listar.php");
            exit;
        }

        // Números gerais do título
        $stmtKpi = $pdo->prepare("SELECT COUNT(*) AS total,
                COUNT(*) FILTER (WHERE e.status != 'Concluído') AS andamento,
                COUNT(DISTINCT e.membro_id) AS membros_distintos
            FROM emprestimos e WHERE e.produto_id = :pid");
        $stmtKpi->execute(['pid' => $id]);
        $kpi = $stmtKpi->fetch(PDO::FETCH_ASSOC);

        // Histórico paginado: quem alugou este título
        $sql = "SELECT e.id, e.membro_id, e.data_inicio, e.data_fim_prevista, e.data_devolucao, e.status, e.renovacoes,
                       m.nome AS membro_nome
                FROM emprestimos e
                JOIN membros m ON e.membro_id = m.id
                WHERE e.produto_id = :pid
                ORDER BY e.data_inicio DESC, e.id DESC";
        $paginacao = paginar($pdo, $sql, ['pid' => $id]);
        $historico = $paginacao['linhas'];
    } catch (PDOException $e) {
        error_log('Geek Hub - erro no perfil do produto: ' . $e->getMessage());
        die("Erro ao carregar o perfil do produto. Tente novamente.");
    }

    // Fila de espera (a tabela pode não existir se o banco ainda for a versão antiga)
    try {
        $stmtFila = $pdo->prepare("SELECT r.id, r.status, r.criada_em, r.avisada_em, r.prazo_retirada, r.motivo_cancelamento,
                                          m.id AS membro_id, m.nome,
                                          ROW_NUMBER() OVER (ORDER BY r.criada_em ASC, r.id ASC) AS posicao
                                   FROM reservas r JOIN membros m ON r.membro_id = m.id
                                   WHERE r.produto_id = :pid AND r.status = 'Aguardando'
                                   ORDER BY r.criada_em ASC, r.id ASC");
        $stmtFila->execute(['pid' => $id]);
        $fila = $stmtFila->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $fila = array();
    }

    $mapa_categorias = [
        'Manga' => 'Mangá / HQ',
        'Filme' => 'Filme (DVD/Blu-ray)',
        'Jogo'  => 'Jogo (Mídia Física)',
        'Outro' => 'Outro Produto Geek'
    ];
    $nome_categoria = array_key_exists($produto['categoria'], $mapa_categorias) ? $mapa_categorias[$produto['categoria']] : $produto['categoria'];

    $base_path = "../";
    require_once '../header.php';
?>

<style>
    .ficha { display: flex; gap: 20px; align-items: flex-start; flex-wrap: wrap; margin-bottom: 10px; }
    .ficha img { max-width: 140px; border-radius: 8px; border: 1px solid var(--outline); }
    .ficha .dados { flex: 1; min-width: 220px; line-height: 26px; }
</style>

<div class="container pg-v2">
    <h2>Perfil do Produto</h2>

    <?= flash_render() ?>

    <div class="barra-acoes">
        <a href="listar.php" class="btn btn-voltar">⬅️ Voltar ao Acervo</a>
        <a href="editar.php?id=<?= (int) $produto['id'] ?>" class="btn btn-editar">✏️ Editar Produto</a>
        <?php if (!empty($produto['reservavel'])): ?>
            <a href="../reservas/nova_reserva.php?produto_id=<?= (int) $produto['id'] ?>" class="btn btn-novo">⏳ Reservar</a>
        <?php elseif ((int) $produto['quantidade'] > 0): ?>
            <a href="../emprestimos/novo_emprestimo.php?produto_id=<?= (int) $produto['id'] ?>" class="btn btn-novo">📦 Emprestar</a>
        <?php endif; ?>
    </div>

    <div class="ficha info-box" style="padding: 14px;">
        <?php if (!empty($produto['imagem_capa'])): ?>
            <img src="<?= esc($produto['imagem_capa']) ?>" alt="Capa de <?= esc($produto['titulo']) ?>">
        <?php endif; ?>
        <div class="dados">
            <strong style="font-size: 18px;"><?= esc($produto['titulo']) ?></strong><br>
            Categoria: <?= esc($nome_categoria) ?><br>
            Valor da diária: <?= brl($produto['valor_diaria']) ?><br>
            Em estoque agora: <strong><?= (int) $produto['quantidade'] ?></strong><br>
            Status:
            <?php if ($produto['disponivel']): ?>
                <span class="status status-on">Disponível</span>
            <?php else: ?>
                <span class="status status-off">Indisponível</span>
            <?php endif; ?>
        </div>
    </div>

    <div class="kpis">
        <div class="kpi"><div class="kpi-valor"><?= (int) $kpi['total'] ?></div><div class="kpi-rotulo">Vezes alugado</div></div>
        <div class="kpi"><div class="kpi-valor"><?= (int) $kpi['membros_distintos'] ?></div><div class="kpi-rotulo">Membros diferentes</div></div>
        <div class="kpi"><div class="kpi-valor"><?= (int) $kpi['andamento'] ?></div><div class="kpi-rotulo">Emprestado agora</div></div>
        <div class="kpi"><div class="kpi-valor"><?= count($fila) ?></div><div class="kpi-rotulo">Na lista de espera</div></div>
    </div>

    <?php if (count($fila) > 0): ?>
        <h3>Lista de espera</h3>
        <table>
            <thead>
                <tr>
                    <th>Posição</th>
                    <th>Membro</th>
                    <th>Reservado em</th>
                    <th>Situação</th>
                    <th>Prazo de retirada</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($fila as $f): ?>
                    <?php
                        $na_vez = ((int) $f['posicao'] <= (int) $produto['quantidade']);
                        $sit = reserva_situacao($f['status'], $na_vez, $f['avisada_em'], $f['prazo_retirada'], $f['motivo_cancelamento']);
                    ?>
                    <tr>
                        <td data-label="Posição"><?= (int) $f['posicao'] ?>º</td>
                        <td data-label="Membro"><a href="../membros/perfil_membro.php?id=<?= (int) $f['membro_id'] ?>" class="link-perfil"><?= esc($f['nome']) ?></a></td>
                        <td data-label="Reservado em"><?= data_br($f['criada_em']) ?></td>
                        <td data-label="Situação"><span class="status <?= $sit['classe'] ?>"><?= esc($sit['rotulo']) ?></span></td>
                        <td data-label="Prazo de retirada"><?= !empty($f['prazo_retirada']) ? data_br($f['prazo_retirada']) : '-' ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <h3>Quem alugou este título</h3>
    <table>
        <thead>
            <tr>
                <th>Cód</th>
                <th>Membro</th>
                <th>Saída</th>
                <th>Prazo</th>
                <th>Devolução</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            <?php if (count($historico) > 0): ?>
                <?php foreach ($historico as $h): ?>
                    <?php
                        $status_visual = $h['status'];
                        $classe_status = 'status-pendente';
                        if ($h['status'] == 'Concluído') {
                            $classe_status = 'status-concluido';
                        } elseif (strtotime(date('Y-m-d')) > strtotime($h['data_fim_prevista'])) {
                            $status_visual = 'Atrasado';
                            $classe_status = 'status-atrasado';
                        }
                    ?>
                    <tr>
                        <td data-label="Cód">#<?= (int) $h['id'] ?></td>
                        <td data-label="Membro"><a href="../membros/perfil_membro.php?id=<?= (int) $h['membro_id'] ?>" class="link-perfil"><?= esc($h['membro_nome']) ?></a></td>
                        <td data-label="Saída"><?= data_br($h['data_inicio']) ?></td>
                        <td data-label="Prazo">
                            <?= data_br($h['data_fim_prevista']) ?>
                            <?php if ((int) $h['renovacoes'] > 0): ?><br><small>🔁 renovado <?= (int) $h['renovacoes'] ?>x</small><?php endif; ?>
                        </td>
                        <td data-label="Devolução"><?= data_br($h['data_devolucao']) ?></td>
                        <td data-label="Status"><span class="status <?= $classe_status ?>"><?= esc($status_visual) ?></span></td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="6" style="text-align: center; padding: 20px;">Este título ainda não foi emprestado.</td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>

    <?= paginacao_html($paginacao) ?>
</div>

<?php
    require_once '../footer.php';
?>
