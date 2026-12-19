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
        header("Location: listar_membros.php");
        exit;
    }

    $paginacao = array('linhas' => array(), 'total' => 0, 'pagina' => 1, 'total_paginas' => 1, 'por_pagina' => POR_PAGINA);
    $historico = array();
    $reservas = array();

    try {
        $stmt = $pdo->prepare("SELECT * FROM membros WHERE id = :id");
        $stmt->execute(['id' => $id]);
        $membro = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$membro) {
            header("Location: listar_membros.php");
            exit;
        }

        // Números gerais do membro
        $stmtKpi = $pdo->prepare("SELECT COUNT(*) AS total,
                COUNT(*) FILTER (WHERE e.status != 'Concluído') AS andamento,
                COUNT(*) FILTER (WHERE e.status != 'Concluído' AND e.data_fim_prevista < CURRENT_DATE) AS atrasados,
                COUNT(*) FILTER (WHERE e.status = 'Concluído' AND e.multa_aplicada > 0) AS com_multa,
                COALESCE(SUM(" . SQL_VALOR_TOTAL . ") FILTER (WHERE e.status = 'Concluído'), 0) AS total_pago
            FROM emprestimos e WHERE e.membro_id = :mid");
        $stmtKpi->execute(['mid' => $id]);
        $kpi = $stmtKpi->fetch(PDO::FETCH_ASSOC);

        // Histórico paginado de empréstimos
        $sql = "SELECT e.id, e.produto_id, e.data_inicio, e.data_fim_prevista, e.data_devolucao, e.status,
                       e.renovacoes, e.multa_aplicada, " . SQL_VALOR_TOTAL . " AS valor_total,
                       p.titulo AS produto_titulo
                FROM emprestimos e
                JOIN produtos p ON e.produto_id = p.id
                WHERE e.membro_id = :mid
                ORDER BY e.data_inicio DESC, e.id DESC";
        $paginacao = paginar($pdo, $sql, ['mid' => $id]);
        $historico = $paginacao['linhas'];
    } catch (PDOException $e) {
        error_log('Geek Hub - erro no perfil do membro: ' . $e->getMessage());
        die("Erro ao carregar o perfil do membro. Tente novamente.");
    }

    // Reservas aguardando 
    try {
        $stmtRes = $pdo->prepare("SELECT r.id, r.status, r.criada_em, r.avisada_em, r.prazo_retirada, r.motivo_cancelamento,
                                         p.id AS produto_id, p.titulo, p.quantidade AS estoque,
                                         (SELECT COUNT(*) FROM reservas r2
                                           WHERE r2.produto_id = r.produto_id AND r2.status = 'Aguardando'
                                             AND (r2.criada_em < r.criada_em OR (r2.criada_em = r.criada_em AND r2.id <= r.id))) AS posicao
                                  FROM reservas r JOIN produtos p ON r.produto_id = p.id
                                  WHERE r.membro_id = :mid AND r.status = 'Aguardando'
                                  ORDER BY r.criada_em ASC, r.id ASC");
        $stmtRes->execute(['mid' => $id]);
        $reservas = $stmtRes->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $reservas = array();
    }

    $link_whats = whatsapp_link($membro['telefone'], "Olá, " . primeiro_nome($membro['nome']) . "! Aqui é da Geek Hub!");

    $base_path = "../";
    require_once '../header.php';
?>

<div class="container pg-v2">
    <h2>Perfil do Membro</h2>

    <?= flash_render() ?>

    <div class="barra-acoes">
        <a href="listar_membros.php" class="btn btn-voltar">⬅️ Voltar aos Membros</a>
        <a href="editar_membro.php?id=<?= (int) $membro['id'] ?>" class="btn btn-editar">✏️ Editar Membro</a>
        <?php if ($link_whats): ?>
            <a href="<?= esc($link_whats) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-whats">💬 WhatsApp</a>
        <?php endif; ?>
    </div>

    <div class="info-box" style="padding: 14px; margin-bottom: 10px;">
        <strong style="font-size: 18px;"><?= esc($membro['nome']) ?></strong><br>
        Status:
        <?php if ($membro['status_ativo']): ?>
            <span class="status status-on">Ativo</span>
        <?php else: ?>
            <span class="status status-off">Inativo</span>
        <?php endif; ?>
        <br>CPF: <?= esc($membro['cpf']) ?> &nbsp;|&nbsp; Telefone: <?= esc($membro['telefone']) ?>
        <br>E-mail: <?= !empty($membro['email']) ? esc($membro['email']) : '-' ?>
    </div>

    <div class="kpis">
        <div class="kpi"><div class="kpi-valor"><?= (int) $kpi['total'] ?></div><div class="kpi-rotulo">Empréstimos no total</div></div>
        <div class="kpi"><div class="kpi-valor"><?= (int) $kpi['andamento'] ?></div><div class="kpi-rotulo">Em andamento</div></div>
        <div class="kpi <?= ((int) $kpi['atrasados'] > 0) ? 'alerta' : '' ?>"><div class="kpi-valor"><?= (int) $kpi['atrasados'] ?></div><div class="kpi-rotulo">Atrasados agora</div></div>
        <div class="kpi"><div class="kpi-valor"><?= (int) $kpi['com_multa'] ?></div><div class="kpi-rotulo">Devolvidos com multa</div></div>
        <?php if (eh_gerente()): ?>
            <div class="kpi sucesso-kpi"><div class="kpi-valor"><?= brl($kpi['total_pago']) ?></div><div class="kpi-rotulo">Total já pago</div></div>
        <?php endif; ?>
    </div>

    <?php if (count($reservas) > 0): ?>
        <h3>Reservas aguardando</h3>
        <table>
            <thead>
                <tr>
                    <th>Título</th>
                    <th>Reservado em</th>
                    <th>Posição</th>
                    <th>Situação</th>
                    <th>Prazo de retirada</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($reservas as $r): ?>
                    <?php
                        $na_vez = ((int) $r['posicao'] <= (int) $r['estoque']);
                        $sit = reserva_situacao($r['status'], $na_vez, $r['avisada_em'], $r['prazo_retirada'], $r['motivo_cancelamento']);
                    ?>
                    <tr>
                        <td data-label="Título"><a href="../produtos/perfil_produto.php?id=<?= (int) $r['produto_id'] ?>" class="link-perfil"><?= esc($r['titulo']) ?></a></td>
                        <td data-label="Reservado em"><?= data_br($r['criada_em']) ?></td>
                        <td data-label="Posição"><?= (int) $r['posicao'] ?>º</td>
                        <td data-label="Situação"><span class="status <?= $sit['classe'] ?>"><?= esc($sit['rotulo']) ?></span></td>
                        <td data-label="Prazo de retirada"><?= !empty($r['prazo_retirada']) ? data_br($r['prazo_retirada']) : '-' ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <h3>Histórico de empréstimos</h3>
    <table>
        <thead>
            <tr>
                <th>Cód</th>
                <th>Produto</th>
                <th>Saída</th>
                <th>Prazo</th>
                <th>Devolução</th>
                <th>Status</th>
                <th>Valor</th>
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
                        <td data-label="Produto"><a href="../produtos/perfil_produto.php?id=<?= (int) $h['produto_id'] ?>" class="link-perfil"><?= esc($h['produto_titulo']) ?></a></td>
                        <td data-label="Saída"><?= data_br($h['data_inicio']) ?></td>
                        <td data-label="Prazo">
                            <?= data_br($h['data_fim_prevista']) ?>
                            <?php if ((int) $h['renovacoes'] > 0): ?><br><small>🔁 renovado <?= (int) $h['renovacoes'] ?>x</small><?php endif; ?>
                        </td>
                        <td data-label="Devolução"><?= data_br($h['data_devolucao']) ?></td>
                        <td data-label="Status"><span class="status <?= $classe_status ?>"><?= esc($status_visual) ?></span></td>
                        <td data-label="Valor">
                            <?php if ($h['status'] == 'Concluído'): ?>
                                <?= brl($h['valor_total']) ?>
                                <?php if ((float) $h['multa_aplicada'] > 0): ?><br><small>(multa <?= brl($h['multa_aplicada']) ?>)</small><?php endif; ?>
                            <?php else: ?>
                                -
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="7" style="text-align: center; padding: 20px;">Este membro ainda não realizou nenhum empréstimo.</td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>

    <?= paginacao_html($paginacao) ?>
</div>

<?php
    require_once '../footer.php';
?>
