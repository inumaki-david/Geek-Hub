<?php
    session_start(); // Inicia a sessão para verificar o acesso
    require_once '../connect.php'; // Inclui a conexão com o bd

    // Proteção de login e de perfil (somente Gerente)
    if (!isset($_SESSION['usuario_id'])) {
        header("Location: ../login.php");
        exit;
    }
    if (!eh_gerente()) {
        die("<h2>Acesso Negado.</h2><a href='../index.php'>Voltar ao Painel</a>");
    }

    $erro = "";

    // Valores atuais (ou padrão, caso a tabela de configurações ainda não exista)
    $taxa_atual = (float) config_get($pdo, 'taxa_fixa_multa', 5.00);
    $max_dias_atual = dias_maximos_aluguel($pdo);
    $max_atual = (int) config_get($pdo, 'max_renovacoes', 1);
    $dias_atual = (int) config_get($pdo, 'dias_renovacao', 7);
    $retirada_atual = (int) config_get($pdo, 'dias_retirada_reserva', 3);

    if ($_SERVER["REQUEST_METHOD"] == "POST") {
        $taxa_txt = isset($_POST['taxa_fixa_multa']) ? str_replace(',', '.', trim($_POST['taxa_fixa_multa'])) : '';
        $maxdias_txt = isset($_POST['max_dias_aluguel']) ? trim($_POST['max_dias_aluguel']) : '';
        $max_txt = isset($_POST['max_renovacoes']) ? trim($_POST['max_renovacoes']) : '';
        $dias_txt = isset($_POST['dias_renovacao']) ? trim($_POST['dias_renovacao']) : '';
        $ret_txt = isset($_POST['dias_retirada_reserva']) ? trim($_POST['dias_retirada_reserva']) : '';

        try {
            // Validações no servidor
            if (!is_numeric($taxa_txt) || $taxa_txt < 0 || $taxa_txt > 500) {
                throw new RuntimeException("A taxa fixa de multa deve ser um valor entre R$ 0,00 e R$ 500,00.");
            }
            if (!ctype_digit($maxdias_txt) || (int) $maxdias_txt < 1 || (int) $maxdias_txt > 365) {
                throw new RuntimeException("O limite de dias de aluguel deve ser um número inteiro entre 1 e 365.");
            }
            if (!ctype_digit($max_txt) || (int) $max_txt > 5) {
                throw new RuntimeException("O limite de renovações deve ser um número inteiro entre 0 e 5 (0 desativa a renovação).");
            }
            if (!ctype_digit($dias_txt) || (int) $dias_txt < 1 || (int) $dias_txt > 30) {
                throw new RuntimeException("Os dias por renovação devem ser um número inteiro entre 1 e 30.");
            }
            if ((int) $dias_txt > (int) $maxdias_txt) {
                throw new RuntimeException("Os dias por renovação ({$dias_txt}) não podem ser maiores que o limite de dias de aluguel ({$maxdias_txt}).");
            }
            if (!ctype_digit($ret_txt) || (int) $ret_txt < 1 || (int) $ret_txt > 30) {
                throw new RuntimeException("O prazo de retirada da reserva deve ser um número inteiro de dias entre 1 e 30.");
            }

            $novos = array(
                'taxa_fixa_multa' => number_format((float) $taxa_txt, 2, '.', ''),
                'max_dias_aluguel' => (string) (int) $maxdias_txt,
                'max_renovacoes'  => (string) (int) $max_txt,
                'dias_renovacao'  => (string) (int) $dias_txt,
                'dias_retirada_reserva' => (string) (int) $ret_txt
            );

            $pdo->beginTransaction();
            $stmt = $pdo->prepare("INSERT INTO configuracoes (chave, valor) VALUES (:chave, :valor)
                                   ON CONFLICT (chave) DO UPDATE SET valor = EXCLUDED.valor");
            foreach ($novos as $chave => $valor) {
                $stmt->execute(['chave' => $chave, 'valor' => $valor]);
            }
            $pdo->commit();

            registrarLog($pdo, $_SESSION['usuario_id'], 'Alteração de Configurações',
                "Taxa fixa de multa: " . brl($taxa_atual) . " → " . brl($novos['taxa_fixa_multa']) .
                "; limite de dias de aluguel: {$max_dias_atual} → {$novos['max_dias_aluguel']}" .
                "; máximo de renovações: {$max_atual} → {$novos['max_renovacoes']}" .
                "; dias por renovação: {$dias_atual} → {$novos['dias_renovacao']}" .
                "; prazo de retirada da reserva: {$retirada_atual} → {$novos['dias_retirada_reserva']} dia(s).");

            flash_set('sucesso', "Configurações salvas com sucesso!");
            header("Location: configuracoes.php");
            exit;

        } catch (PDOException $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            if ($e->getCode() === '42P01') {
                $erro = "A tabela de configurações não existe. Recrie o banco com o arquivo db/dump_geekhub.sql atualizado.";
            } else {
                error_log('Geek Hub - erro ao salvar configuracoes: ' . $e->getMessage());
                $erro = "Erro ao salvar as configurações. Tente novamente.";
            }
        } catch (RuntimeException $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            $erro = $e->getMessage();
        }

        // Mantém no formulário o que a pessoa digitou
        $taxa_atual = is_numeric($taxa_txt) ? (float) $taxa_txt : $taxa_atual;
        $max_dias_atual = ctype_digit($maxdias_txt) ? (int) $maxdias_txt : $max_dias_atual;
        $max_atual = ctype_digit($max_txt) ? (int) $max_txt : $max_atual;
        $dias_atual = ctype_digit($dias_txt) ? (int) $dias_txt : $dias_atual;
        $retirada_atual = ctype_digit($ret_txt) ? (int) $ret_txt : $retirada_atual;
    }

    $base_path = "../";
    require_once '../header.php';
?>

<div class="container pg-v2" style="max-width: 600px;">
    <h2>Configurações do Sistema</h2>

    <?= flash_render() ?>

    <?php if ($erro): ?>
        <div class="erro" style="margin-bottom: 15px; padding: 12px;"><?= esc($erro) ?></div>
    <?php endif; ?>

    <div class="info-box" style="padding: 14px; margin-bottom: 18px;">
        As alterações valem para os <strong>próximos</strong> atendimentos. Devoluções já registradas mantêm a multa cobrada na época.
    </div>

    <form action="configuracoes.php" method="POST">
        <?= csrf_field() ?>
        <div class="form-group">
            <label for="taxa_fixa_multa">Taxa fixa de multa por atraso (R$)</label>
            <input type="text" inputmode="decimal" id="taxa_fixa_multa" name="taxa_fixa_multa" value="<?= esc(number_format($taxa_atual, 2, ',', '')) ?>" required>
            <small>Somada às diárias em atraso: multa = (dias de atraso × diária) + taxa fixa.</small>
        </div>

        <div class="form-group">
            <label for="max_dias_aluguel">Limite máximo de dias de aluguel</label>
            <input type="number" id="max_dias_aluguel" name="max_dias_aluguel" min="1" max="365" value="<?= (int) $max_dias_atual ?>" required>
            <small>Nenhum empréstimo pode ter data de devolução além deste número de dias a partir de hoje. Também vale para cada renovação.</small>
        </div>

        <div class="form-group">
            <label for="max_renovacoes">Máximo de renovações por empréstimo</label>
            <input type="number" id="max_renovacoes" name="max_renovacoes" min="0" max="5" value="<?= (int) $max_atual ?>" required>
            <small>Use 0 para desativar as renovações.</small>
        </div>

        <div class="form-group">
            <label for="dias_renovacao">Dias acrescentados em cada renovação</label>
            <input type="number" id="dias_renovacao" name="dias_renovacao" min="1" max="30" value="<?= (int) $dias_atual ?>" required>
        </div>

        <div class="form-group">
            <label for="dias_retirada_reserva">Prazo para retirar um título reservado (dias)</label>
            <input type="number" id="dias_retirada_reserva" name="dias_retirada_reserva" min="1" max="30" value="<?= (int) $retirada_atual ?>" required>
            <small>Conta a partir do momento em que o funcionário confirma que avisou o cliente. Passado o prazo, a reserva é cancelada automaticamente e o próximo da fila passa a ser avisado.</small>
        </div>

        <button type="submit">💾 Salvar Configurações</button>
        <br><br>
        <a href="../index.php" class="btn btn-voltar">⬅️ Voltar ao Painel</a>
    </form>
</div>

<?php
    require_once '../footer.php';
?>
