<?php
/**
 * helpers.php - Funções compartilhadas do Geek Hub
 * Carregado automaticamente no final do connect.php (todas as páginas já o incluem).
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ======================================================================
// 1. SEGURANÇA: PROTEÇÃO CSRF
// ======================================================================

// Gera (uma vez por sessão) e devolve o token CSRF
function csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

// Campo hidden que deve ser colocado dentro de TODO formulário POST
function csrf_field() {
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

// Confere o token enviado pelo formulário com o da sessão
function csrf_valido() {
    $enviado = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
    return !empty($_SESSION['csrf_token']) && is_string($enviado) && hash_equals($_SESSION['csrf_token'], $enviado);
}

// Validação automática e global: qualquer POST sem token válido é bloqueado
// antes de chegar na página (assim nenhum formulário "escapa" da proteção).
if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST' && !csrf_valido()) {
    http_response_code(403);
    echo '<!DOCTYPE html><html lang="pt-BR"><head><meta charset="UTF-8">'
       . '<meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Requisição bloqueada</title></head>'
       . '<body style="font-family:sans-serif;background:#121414;color:#e2e2e2;text-align:center;padding:40px 16px;">'
       . '<h2>Requisição bloqueada</h2>'
       . '<p>Sua sessão expirou ou o formulário é inválido (proteção CSRF).<br>Volte, recarregue a página e tente novamente.</p>'
       . '<p><a href="javascript:history.back()" style="color:#aac7ff;">⬅️ Voltar</a></p>'
       . '</body></html>';
    exit;
}

// ======================================================================
// 2. PERFIL, MENSAGENS E FORMATAÇÃO
// ======================================================================

function eh_gerente() {
    return isset($_SESSION['perfil_acesso']) && $_SESSION['perfil_acesso'] === 'Gerente';
}

// Escapa texto para exibir com segurança no HTML
function esc($texto) {
    return htmlspecialchars((string) $texto, ENT_QUOTES, 'UTF-8');
}

// Mensagens "flash": guardadas na sessão e exibidas uma única vez (após redirecionar)
function flash_set($tipo, $mensagem) {
    $_SESSION['flash'][] = array('tipo' => $tipo, 'msg' => $mensagem);
}

function flash_render() {
    if (empty($_SESSION['flash'])) {
        return '';
    }
    $html = '';
    foreach ($_SESSION['flash'] as $f) {
        $classe = ($f['tipo'] === 'erro') ? 'erro' : (($f['tipo'] === 'info') ? 'info-box' : 'sucesso');
        $html .= "<div class='" . $classe . "' style='margin-bottom: 15px; padding: 12px;'>" . esc($f['msg']) . "</div>";
    }
    unset($_SESSION['flash']);
    return $html;
}

function brl($valor) {
    return 'R$ ' . number_format((float) $valor, 2, ',', '.');
}

function data_br($data) {
    return $data ? date('d/m/Y', strtotime($data)) : '-';
}

// Confere se a string é uma data real no formato AAAA-MM-DD
function data_valida($texto) {
    $d = DateTime::createFromFormat('Y-m-d', (string) $texto);
    return $d && $d->format('Y-m-d') === $texto;
}

function primeiro_nome($nome) {
    $partes = preg_split('/\s+/', trim((string) $nome));
    return isset($partes[0]) ? $partes[0] : '';
}

// ======================================================================
// 3. CÁLCULOS FINANCEIROS (usados no servidor, nunca vindos do formulário)
// ======================================================================

// Expressões SQL (alias "e" = emprestimos). Espelham o cálculo do recibo:
// valor base = dias previstos (mínimo 1) x diária congelada.
const SQL_VALOR_BASE  = "(GREATEST(1, (e.data_fim_prevista - e.data_inicio::date)) * e.valor_diaria_cobrado)";
const SQL_VALOR_TOTAL = "((GREATEST(1, (e.data_fim_prevista - e.data_inicio::date)) * e.valor_diaria_cobrado) + COALESCE(e.multa_aplicada, 0))";

// Um título só pode ser RESERVADO quando está sem estoque E emprestado no momento
// (alguma cópia ainda vai voltar). Título sem estoque e sem nenhum empréstimo em aberto
// está fora de circulação (baixa de estoque) e não pode receber reservas. Alias esperado: "p".
const SQL_PRODUTO_RESERVAVEL = "(p.quantidade <= 0 AND EXISTS (SELECT 1 FROM emprestimos er WHERE er.produto_id = p.id AND er.status != 'Concluído'))";

// Calcula o recibo de devolução a partir de um registro de empréstimo
function calcular_devolucao($emp, $taxa_fixa) {
    $hoje = new DateTime();
    $hoje->setTime(0, 0, 0);
    $inicio = new DateTime($emp['data_inicio']);
    $inicio->setTime(0, 0, 0);
    $prevista = new DateTime($emp['data_fim_prevista']);
    $prevista->setTime(0, 0, 0);

    $diaria = (float) $emp['valor_diaria_cobrado'];
    $dias_previstos = max(1, $inicio->diff($prevista)->days);
    $valor_base = $dias_previstos * $diaria;

    $dias_atraso = 0;
    $multa = 0.00;
    if ($hoje > $prevista) {
        $dias_atraso = $prevista->diff($hoje)->days;
        $multa = ($dias_atraso * $diaria) + (float) $taxa_fixa;
    }

    return array(
        'hoje'           => $hoje,
        'diaria'         => $diaria,
        'dias_previstos' => $dias_previstos,
        'valor_base'     => $valor_base,
        'dias_atraso'    => $dias_atraso,
        'taxa_fixa'      => (float) $taxa_fixa,
        'multa'          => $multa,
        'total'          => $valor_base + $multa
    );
}

// ======================================================================
// 4. CONFIGURAÇÕES DO SISTEMA (tabela "configuracoes")
// ======================================================================

// Lê uma configuração. Se a tabela/chave não existir, devolve o valor padrão.
// ATENÇÃO: chame ANTES de $pdo->beginTransaction() (um erro dentro de transação
// do PostgreSQL aborta a transação inteira).
function config_get($pdo, $chave, $padrao) {
    static $cache = null;
    if ($cache === null) {
        $cache = array();
        try {
            foreach ($pdo->query("SELECT chave, valor FROM configuracoes") as $linha) {
                $cache[$linha['chave']] = $linha['valor'];
            }
        } catch (PDOException $e) {
            error_log('Geek Hub: tabela configuracoes indisponivel - ' . $e->getMessage());
        }
    }
    return array_key_exists($chave, $cache) ? $cache[$chave] : $padrao;
}

// ======================================================================
// 5. ATRASOS E COBRANÇA POR WHATSAPP
// ======================================================================

function contar_atrasos($pdo) {
    try {
        return (int) $pdo->query("SELECT COUNT(*) FROM emprestimos WHERE status != 'Concluído' AND data_fim_prevista < CURRENT_DATE")->fetchColumn();
    } catch (PDOException $e) {
        return 0;
    }
}

// Monta o link wa.me (sem API). Devolve null se o telefone não for válido.
function whatsapp_link($telefone, $mensagem) {
    $numero = preg_replace('/\D+/', '', (string) $telefone);
    if (strlen($numero) < 10) {
        return null;
    }
    if (strlen($numero) <= 11) {
        $numero = '55' . $numero; // acrescenta o código do Brasil
    }
    return 'https://wa.me/' . $numero . '?text=' . rawurlencode($mensagem);
}

// ======================================================================
// 6. PAGINAÇÃO
// ======================================================================

const POR_PAGINA = 10;

// Recebe o SQL completo (com ORDER BY, sem LIMIT) e os parâmetros nomeados.
function paginar($pdo, $sql, $params = array(), $por_pagina = POR_PAGINA) {
    $pagina = isset($_GET['pagina']) ? max(1, (int) $_GET['pagina']) : 1;

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM (" . $sql . ") AS contagem");
    $stmt->execute($params);
    $total = (int) $stmt->fetchColumn();

    $total_paginas = max(1, (int) ceil($total / $por_pagina));
    if ($pagina > $total_paginas) {
        $pagina = $total_paginas;
    }
    $offset = ($pagina - 1) * $por_pagina;

    $stmt = $pdo->prepare($sql . " LIMIT " . (int) $por_pagina . " OFFSET " . (int) $offset);
    $stmt->execute($params);

    return array(
        'linhas'        => $stmt->fetchAll(PDO::FETCH_ASSOC),
        'total'         => $total,
        'pagina'        => $pagina,
        'total_paginas' => $total_paginas,
        'por_pagina'    => $por_pagina
    );
}

// URL da própria página mantendo os filtros atuais
function paginacao_url($pagina) {
    $q = $_GET;
    unset($q['exportar']);
    $q['pagina'] = $pagina;
    return '?' . http_build_query($q);
}

function paginacao_html($info) {
    $pag = $info['pagina'];
    $tot = $info['total_paginas'];
    $de  = ($info['total'] > 0) ? (($pag - 1) * $info['por_pagina']) + 1 : 0;
    $ate = min($info['total'], $pag * $info['por_pagina']);

    $html = '<div class="paginacao">';
    $html .= '<div class="paginacao-info">Mostrando ' . $de . ' a ' . $ate . ' de ' . $info['total'] . ' registro(s)</div>';

    if ($tot > 1) {
        $html .= '<nav class="paginacao-nav" aria-label="Paginação">';
        if ($pag > 1) {
            $html .= '<a class="pg-link" href="' . esc(paginacao_url($pag - 1)) . '">&laquo; Anterior</a>';
        }
        if ($pag > 3) {
            $html .= '<a class="pg-link pg-extra" href="' . esc(paginacao_url(1)) . '">1</a>';
            if ($pag > 4) {
                $html .= '<span class="pg-reticencias pg-extra">...</span>';
            }
        }
        for ($i = max(1, $pag - 2); $i <= min($tot, $pag + 2); $i++) {
            if ($i == $pag) {
                $html .= '<span class="pg-link pg-atual" aria-current="page">' . $i . '</span>';
            } else {
                $extra = (abs($i - $pag) == 2) ? ' pg-extra' : '';
                $html .= '<a class="pg-link' . $extra . '" href="' . esc(paginacao_url($i)) . '">' . $i . '</a>';
            }
        }
        if ($pag < $tot - 2) {
            if ($pag < $tot - 3) {
                $html .= '<span class="pg-reticencias pg-extra">...</span>';
            }
            $html .= '<a class="pg-link pg-extra" href="' . esc(paginacao_url($tot)) . '">' . $tot . '</a>';
        }
        if ($pag < $tot) {
            $html .= '<a class="pg-link" href="' . esc(paginacao_url($pag + 1)) . '">Próxima &raquo;</a>';
        }
        $html .= '</nav>';
    }

    $html .= '</div>';
    return $html;
}

// ======================================================================
// 8. FOTO DE PERFIL / AVATAR
//    A foto fica em uploads/perfis/usuario_<id>.<ext> (não precisa de coluna no banco).
//    Sem foto, é exibido um círculo com as iniciais do nome e sobrenome.
// ======================================================================

function avatar_pasta() {
    return __DIR__ . '/uploads/perfis/';
}

function avatar_arquivo($usuario_id) {
    $arquivos = glob(avatar_pasta() . 'usuario_' . (int) $usuario_id . '.*');
    return (!empty($arquivos)) ? $arquivos[0] : null;
}

function iniciais_nome($nome) {
    $partes = preg_split('/\s+/', trim((string) $nome));
    $primeira = isset($partes[0]) ? $partes[0] : '';
    $ultima = (count($partes) > 1) ? end($partes) : '';
    if (function_exists('mb_substr')) {
        $ini = mb_strtoupper(mb_substr($primeira, 0, 1, 'UTF-8'), 'UTF-8');
        if ($ultima !== '') {
            $ini .= mb_strtoupper(mb_substr($ultima, 0, 1, 'UTF-8'), 'UTF-8');
        }
        return $ini;
    }
    return strtoupper(substr($primeira, 0, 1) . ($ultima !== '' ? substr($ultima, 0, 1) : ''));
}

// Tamanhos: xs (22px), sm (30px), md (40px), lg (56px), xl (110px)
function avatar_html($usuario_id, $nome, $tamanho = 'md', $base = '') {
    $arquivo = avatar_arquivo($usuario_id);
    if ($arquivo) {
        $url = $base . 'uploads/perfis/' . basename($arquivo) . '?v=' . filemtime($arquivo);
        return '<img class="avatar avatar-' . esc($tamanho) . '" src="' . esc($url) . '" alt="Foto de ' . esc($nome) . '">';
    }
    return '<span class="avatar avatar-' . esc($tamanho) . '" aria-hidden="true">' . esc(iniciais_nome($nome)) . '</span>';
}

function avatar_remover($usuario_id) {
    $arquivos = glob(avatar_pasta() . 'usuario_' . (int) $usuario_id . '.*');
    if ($arquivos) {
        foreach ($arquivos as $arquivo) {
            @unlink($arquivo);
        }
    }
}

// Valida e salva a foto enviada. Devolve array(true|false, mensagem).
function avatar_salvar($usuario_id, $arquivo) {
    if (!isset($arquivo['error']) || $arquivo['error'] === UPLOAD_ERR_NO_FILE) {
        return array(false, 'Selecione uma imagem para enviar.');
    }
    if ($arquivo['error'] === UPLOAD_ERR_INI_SIZE || $arquivo['error'] === UPLOAD_ERR_FORM_SIZE) {
        return array(false, 'A imagem é muito grande (máximo: 2 MB).');
    }
    if ($arquivo['error'] !== UPLOAD_ERR_OK) {
        return array(false, 'Não foi possível receber a imagem. Tente novamente.');
    }
    if ($arquivo['size'] > 2 * 1024 * 1024) {
        return array(false, 'A imagem é muito grande (máximo: 2 MB).');
    }
    if (!is_uploaded_file($arquivo['tmp_name'])) {
        return array(false, 'Envio inválido.');
    }

    // O tipo é descoberto pelo CONTEÚDO do arquivo (não pelo nome nem pela extensão)
    $info = @getimagesize($arquivo['tmp_name']);
    if ($info === false) {
        return array(false, 'O arquivo enviado não é uma imagem válida.');
    }
    $tipos = array(IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png');
    if (defined('IMAGETYPE_WEBP')) {
        $tipos[IMAGETYPE_WEBP] = 'webp';
    }
    if (!isset($tipos[$info[2]])) {
        return array(false, 'Formato não aceito. Use uma imagem JPG, PNG ou WEBP.');
    }
    if ($info[0] > 6000 || $info[1] > 6000) {
        return array(false, 'A imagem tem dimensões muito grandes (máximo: 6000 x 6000 px).');
    }

    $pasta = avatar_pasta();
    if (!is_dir($pasta) && !@mkdir($pasta, 0775, true)) {
        return array(false, 'Não foi possível criar a pasta de fotos (uploads/perfis).');
    }
    $id = (int) $usuario_id;

    // Com a extensão GD: recorta em quadrado 400x400 e regrava como JPG (também remove metadados)
    if (extension_loaded('gd')) {
        $leitores = array(IMAGETYPE_JPEG => 'imagecreatefromjpeg', IMAGETYPE_PNG => 'imagecreatefrompng');
        if (defined('IMAGETYPE_WEBP')) {
            $leitores[IMAGETYPE_WEBP] = 'imagecreatefromwebp';
        }
        $leitor = isset($leitores[$info[2]]) ? $leitores[$info[2]] : null;
        if ($leitor && function_exists($leitor)) {
            $origem = @$leitor($arquivo['tmp_name']);
            if ($origem) {
                $largura = imagesx($origem);
                $altura = imagesy($origem);
                $lado = min($largura, $altura);
                $x = (int) (($largura - $lado) / 2);
                $y = (int) (($altura - $lado) / 2);
                $destino_img = imagecreatetruecolor(400, 400);
                imagefill($destino_img, 0, 0, imagecolorallocate($destino_img, 255, 255, 255));
                imagecopyresampled($destino_img, $origem, 0, 0, $x, $y, 400, 400, $lado, $lado);
                avatar_remover($id);
                $salvou = imagejpeg($destino_img, $pasta . 'usuario_' . $id . '.jpg', 88);
                imagedestroy($origem);
                imagedestroy($destino_img);
                if ($salvou) {
                    return array(true, 'Foto de perfil atualizada!');
                }
            }
        }
    }

    // Sem GD: guarda o arquivo original (já validado acima)
    avatar_remover($id);
    if (!move_uploaded_file($arquivo['tmp_name'], $pasta . 'usuario_' . $id . '.' . $tipos[$info[2]])) {
        return array(false, 'Não foi possível salvar a imagem.');
    }
    return array(true, 'Foto de perfil atualizada!');
}

// ======================================================================
// 9. AUDITORIA: destaque dos valores variáveis nas descrições dos logs
// ======================================================================

// Devolve a descrição já escapada (HTML seguro) com os valores variáveis em azul:
// textos entre aspas simples, valores em R$, datas, #IDs, CPFs, quantidades
// e nomes que vêm depois de "cliente:", "funcionário:", "usuário:" ou "acervo:".
function log_destacar($descricao) {
    $descricao = (string) $descricao;
    $padrao = '/\'[^\'\r\n]+\'|R\$ ?[\d.]+,\d{2}|\b\d{2}\/\d{2}\/\d{4}\b|#\d+|CPF: \K[\d.\-]+|(?:funcionário|cliente|usuário|acervo): \K[^(.\r\n]+?(?=\s\(|\.(?:\s|$)|$)|(?:posição|Removeu|Exportou|restante:) \K\d+/u';
    $html = '';
    $pos = 0;
    if (preg_match_all($padrao, $descricao, $achados, PREG_OFFSET_CAPTURE)) {
        foreach ($achados[0] as $achado) {
            $texto = $achado[0];
            $inicio = $achado[1];
            if ($inicio < $pos) {
                continue;
            }
            $html .= esc(substr($descricao, $pos, $inicio - $pos));
            $html .= '<span class="log-var">' . esc($texto) . '</span>';
            $pos = $inicio + strlen($texto);
        }
    }
    return $html . esc(substr($descricao, $pos));
}

// ======================================================================
// 10. RESERVAS: prazo de retirada, expiração automática e situação
// ======================================================================

// Dias que o cliente tem para retirar o título depois de ser avisado
// (configurável pelo Gerente; padrão: 3). O prazo só começa a contar
// quando o funcionário CONFIRMA que avisou o cliente pelo WhatsApp.
function reservas_dias_retirada($pdo) {
    $dias = (int) config_get($pdo, 'dias_retirada_reserva', 3);
    return ($dias >= 1 && $dias <= 30) ? $dias : 3;
}

// Cancela automaticamente as reservas cujo prazo de retirada venceu e registra na auditoria.
// Quem era o próximo da fila passa a aparecer como "Avisar agora". Roda a cada página
// aberta por um usuário logado (não precisa de agendador/cron).
function reservas_expirar_vencidas($pdo) {
    try {
        $stmt = $pdo->query("WITH vencidas AS (
                                 UPDATE reservas
                                    SET status = 'Cancelada', motivo_cancelamento = 'Prazo de retirada expirado'
                                  WHERE status = 'Aguardando' AND prazo_retirada IS NOT NULL AND prazo_retirada < CURRENT_DATE
                              RETURNING id, membro_id, produto_id, prazo_retirada
                             )
                             SELECT v.id, v.produto_id, v.prazo_retirada, m.nome AS membro_nome, p.titulo AS produto_titulo
                               FROM vencidas v
                               JOIN membros m ON v.membro_id = m.id
                               JOIN produtos p ON v.produto_id = p.id");
        $vencidas = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        return 0; // banco ainda na versão antiga (sem as colunas novas): ignora
    }

    foreach ($vencidas as $v) {
        $proximo = '';
        try {
            $stmtProximo = $pdo->prepare("SELECT m.nome FROM reservas r JOIN membros m ON r.membro_id = m.id
                                          WHERE r.produto_id = :pid AND r.status = 'Aguardando'
                                          ORDER BY r.criada_em ASC, r.id ASC LIMIT 1");
            $stmtProximo->execute(['pid' => $v['produto_id']]);
            $nome_proximo = $stmtProximo->fetchColumn();
            if ($nome_proximo) {
                $proximo = " Próximo da fila: '" . $nome_proximo . "' (deve ser avisado).";
            }
        } catch (PDOException $e) {
            // sem o próximo da fila no texto do log
        }
        registrarLog($pdo, null, 'Reserva Expirada',
            "A reserva do produto '{$v['produto_titulo']}' do membro '{$v['membro_nome']}' foi cancelada automaticamente: o prazo de retirada terminou em "
            . data_br($v['prazo_retirada']) . "." . $proximo);
    }
    return count($vencidas);
}

// Quantas reservas já têm o título disponível e ainda esperam o aviso ao cliente
function reservas_pendentes_aviso($pdo) {
    try {
        return (int) $pdo->query("SELECT COUNT(*) FROM (
                                      SELECT r.avisada_em, p.quantidade AS estoque,
                                             ROW_NUMBER() OVER (PARTITION BY r.produto_id ORDER BY r.criada_em ASC, r.id ASC) AS pos
                                        FROM reservas r JOIN produtos p ON r.produto_id = p.id
                                       WHERE r.status = 'Aguardando'
                                  ) t
                                  WHERE t.pos <= t.estoque AND t.avisada_em IS NULL")->fetchColumn();
    } catch (PDOException $e) {
        return 0;
    }
}

// Texto e cor da "Situação" de uma reserva (usado na lista de reservas e nos perfis)
function reserva_situacao($status, $na_vez, $avisada_em, $prazo_retirada, $motivo = '') {
    if ($status === 'Atendida') {
        return array('rotulo' => 'Atendida', 'classe' => 'status-concluido', 'detalhe' => '');
    }
    if ($status === 'Cancelada') {
        return array('rotulo' => 'Cancelada', 'classe' => 'status-off', 'detalhe' => (string) $motivo);
    }
    if ($na_vez && empty($avisada_em)) {
        return array('rotulo' => 'Avisar agora', 'classe' => 'status-aviso', 'detalhe' => 'Título disponível: avise o cliente');
    }
    if ($na_vez && !empty($avisada_em)) {
        $restam = (int) floor((strtotime($prazo_retirada) - strtotime(date('Y-m-d'))) / 86400);
        if ($restam <= 0) {
            $texto = 'Hoje é o último dia para retirar';
        } elseif ($restam == 1) {
            $texto = 'Falta 1 dia para retirar';
        } else {
            $texto = 'Faltam ' . $restam . ' dias para retirar';
        }
        return array('rotulo' => 'Avisado', 'classe' => ($restam <= 0 ? 'status-pendente' : 'status-on'), 'detalhe' => $texto . ' (até ' . data_br($prazo_retirada) . ')');
    }
    return array('rotulo' => 'Aguardando devolução', 'classe' => 'status-pendente', 'detalhe' => '');
}

// ======================================================================
// 11. MEMBROS (E-MAIL) E LIMITE DE DIAS DE ALUGUEL
// ======================================================================

// Normaliza o e-mail: sem espaços e em minúsculas ("Ana@X.com" e "ana@x.com" contam como o mesmo)
function email_normalizar($email) {
    return strtolower(trim((string) $email));
}

// Formato válido: usa o validador nativo do PHP e respeita o tamanho da coluna (100)
function email_valido($email) {
    return $email !== '' && strlen($email) <= 100
        && filter_var($email, FILTER_VALIDATE_EMAIL) !== false
        && preg_match('/@[^@\s]+\.[^@\s]{2,}$/', $email) === 1; // exige domínio com ponto (ex.: .com, .com.br)
}

// Já existe OUTRO membro com este e-mail? ($ignorar_id = o próprio membro, na edição)
function membro_email_em_uso($pdo, $email, $ignorar_id = 0) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM membros WHERE lower(email) = :email AND id <> :id");
    $stmt->execute(['email' => email_normalizar($email), 'id' => (int) $ignorar_id]);
    return (int) $stmt->fetchColumn() > 0;
}

// Limite máximo de dias de um aluguel, definido pelo Gerente em Configurações (padrão: 30)
function dias_maximos_aluguel($pdo) {
    $dias = (int) config_get($pdo, 'max_dias_aluguel', 30);
    return ($dias >= 1 && $dias <= 365) ? $dias : 30;
}

// Quantos dias faltam de hoje até a data de devolução (negativo = data no passado)
function dias_do_periodo($data_fim) {
    $hoje = new DateTime('today');
    $fim = new DateTime($data_fim);
    $fim->setTime(0, 0, 0);
    return (int) $hoje->diff($fim)->format('%r%a');
}

// ======================================================================
// 7. EXPORTAÇÃO CSV
// ======================================================================

const CSV_DELIMITADOR = ';'; // ";" abre direto em colunas no Excel em português

// O usuário pediu o CSV e tem permissão (apenas Gerente)?
function csv_solicitado() {
    return isset($_GET['exportar']) && $_GET['exportar'] === 'csv' && eh_gerente();
}

// Texto com os filtros usados (para registrar a exportação na auditoria)
function descrever_filtros($filtros) {
    $partes = array();
    foreach ($filtros as $nome => $valor) {
        if ($valor !== '' && $valor !== null) {
            $partes[] = $nome . ' "' . $valor . '"';
        }
    }
    return empty($partes) ? 'nenhum (todos os registros)' : implode('; ', $partes);
}

// Evita "injeção de fórmulas" em planilhas (= + - @ no início do texto)
function csv_celula($valor) {
    $valor = (string) $valor;
    if ($valor !== '' && strpbrk($valor[0], "=+-@\t\r") !== false) {
        return "'" . $valor;
    }
    return $valor;
}

// Envia o arquivo CSV (UTF-8 com BOM) para download. Devolve a quantidade de linhas.
function csv_enviar($nome_base, $cabecalho, $linhas) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    $nome_arquivo = $nome_base . '_' . date('Y-m-d_His') . '.csv';
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $nome_arquivo . '"');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');

    $saida = fopen('php://output', 'w');
    fwrite($saida, "\xEF\xBB\xBF"); // BOM UTF-8: o Excel exibe os acentos corretamente
    fputcsv($saida, $cabecalho, CSV_DELIMITADOR, '"', '');

    $total = 0;
    foreach ($linhas as $linha) {
        $celulas = array();
        foreach ($linha as $valor) {
            $celulas[] = csv_celula($valor);
        }
        fputcsv($saida, $celulas, CSV_DELIMITADOR, '"', '');
        $total++;
    }
    fclose($saida);
    return $total;
}

// ======================================================================
// Rotina automática: expira as reservas com prazo de retirada vencido
// (somente com usuário logado e conexão disponível)
// ======================================================================
if (isset($pdo) && isset($_SESSION['usuario_id'])) {
    reservas_expirar_vencidas($pdo);
}
