<?php
    session_start(); // Inicia a sessão para verificar o acesso
    require_once '../connect.php'; // Inclui a conexão com o bd

    // Proteção de login
    if (!isset($_SESSION['usuario_id'])) {
        header("Location: ../login.php");
        exit;
    }

    $mensagem = "";
    $id_logado = $_SESSION['usuario_id']; 
    $is_gerente = ($_SESSION['perfil_acesso'] === 'Gerente'); 

    if ($_SERVER["REQUEST_METHOD"] == "POST") {
        $acao = isset($_POST['acao']) ? $_POST['acao'] : 'dados';

        if ($acao === 'foto') {
            // Envio da foto de perfil (validada pelo conteúdo do arquivo, máx. 2 MB)
            list($ok, $msg) = avatar_salvar($id_logado, isset($_FILES['foto']) ? $_FILES['foto'] : array());
            if ($ok) {
                registrarLog($pdo, $id_logado, 'Meu Perfil', "O usuário atualizou a sua foto de perfil.");
            }
            $mensagem = "<div class='" . ($ok ? 'sucesso' : 'erro') . "'>" . esc($msg) . "</div>";

        } elseif ($acao === 'remover_foto') {
            avatar_remover($id_logado);
            registrarLog($pdo, $id_logado, 'Meu Perfil', "O usuário removeu a sua foto de perfil.");
            $mensagem = "<div class='sucesso'>Foto removida. Seu avatar voltou a mostrar as suas iniciais.</div>";

        } else {
            $nome = trim($_POST['nome']);
            $email = trim($_POST['email']);
            $nova_senha = $_POST['nova_senha']; // Pode ser vazia

            try {
                if (!empty($nova_senha)) {
                    // Se digitou uma senha nova, atualiza com criptografia
                    $senha_hash = password_hash($nova_senha, PASSWORD_DEFAULT);
                    $sql = "UPDATE usuarios SET nome = :nome, email = :email, senha_hash = :senha_hash WHERE id = :id";
                    $stmt = $pdo->prepare($sql);
                    $stmt->bindParam(':senha_hash', $senha_hash);
                } else {
                    // Se deixou a senha em branco, atualiza apenas nome e email
                    $sql = "UPDATE usuarios SET nome = :nome, email = :email WHERE id = :id";
                    $stmt = $pdo->prepare($sql);
                }
                $stmt->bindParam(':nome', $nome);
                $stmt->bindParam(':email', $email);
                $stmt->bindParam(':id', $id_logado, PDO::PARAM_INT); // Atualiza APENAS o próprio utilizador

                if ($stmt->execute()) {
                    // Atualiza a "memória" do crachá para o novo nome aparecer no painel
                    $_SESSION['nome_usuario'] = $nome;
                    registrarLog($pdo, $id_logado, 'Meu Perfil', "O usuário atualizou as suas próprias informações de perfil.");
                    $mensagem = "<div class='sucesso'>Seus dados foram atualizados com sucesso!</div>";
                }
            } catch (PDOException $e) {
                if ($e->getCode() == '23505') {
                    $mensagem = "<div class='erro'>Atenção: Este e-mail já está a ser utilizado!</div>";
                } else {
                    error_log('Geek Hub - erro ao atualizar perfil: ' . $e->getMessage());
                    $mensagem = "<div class='erro'>Erro ao atualizar os dados. Tente novamente.</div>";
                }
            }
        }
    }

    try {
        $stmt = $pdo->prepare("SELECT nome, email, perfil_acesso FROM usuarios WHERE id = :id");
        $stmt->execute(['id' => $id_logado]);
        $usuario = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log('Geek Hub - erro ao carregar o perfil: ' . $e->getMessage());
        die("Erro ao carregar o perfil. Tente novamente.");
    }

    $base_path = "../";
    require_once '../header.php';
?>

<style>
    .container { max-width: 500px; margin: auto; background: white; padding: 20px; border-radius: 8px; box-shadow: 0 0 10px rgba(0,0,0,0.1); }
    h2 { text-align: center; color: #3182ce; margin-top: 0; }
    .form-group { margin-bottom: 15px; }
    label { display: block; margin-bottom: 5px; font-weight: bold; color: #333;}
    input[type="text"], input[type="email"], input[type="password"], select { width: 100%; padding: 10px; border: 1px solid #ccc; border-radius: 4px; box-sizing: border-box; }
    .input-bloqueado { background-color: #e9ecef; cursor: not-allowed; color: #666; font-weight: bold; }
    button { width: 100%; padding: 12px; background-color: #3182ce; color: white; border: none; border-radius: 4px; font-size: 16px; cursor: pointer; font-weight: bold; }
    .btn { padding: 6px 12px; text-decoration: none; border-radius: 4px; color: white; font-size: 14px; margin: 2px; display: inline-block; }
    .btn-voltar { background-color: #6c757d; font-weight: bold; padding: 10px 15px; margin-bottom: 15px; margin-right: 10px;}
    .sucesso { color: #155724; background-color: #d4edda; padding: 10px; border-radius: 4px; margin-bottom: 15px; text-align: center; font-weight: bold;}
    .erro { color: #721c24; background-color: #f8d7da; padding: 10px; border-radius: 4px; margin-bottom: 15px; text-align: center; font-weight: bold;}
    .aviso { font-size: 12px; color: #666; font-style: italic; }

    /* Foto de perfil */
    .foto-perfil { display: flex; align-items: center; gap: 20px; flex-wrap: wrap; margin-bottom: 22px; padding-bottom: 20px; border-bottom: 1px solid var(--outline); }
    .foto-acoes { flex: 1; min-width: 220px; display: flex; flex-direction: column; gap: 10px; }
    .foto-acoes form { display: flex; flex-direction: column; gap: 8px; }
    .foto-acoes input[type="file"] { width: 100%; box-sizing: border-box; }
    button.btn-remover-foto[type="submit"] { background-color: var(--error-bg) !important; color: var(--error-text) !important; border: 1px solid #000000 !important; }
</style>

<div class="container">
    <h2>Meu Perfil</h2>

    <?= $mensagem ?>

    <div class="foto-perfil">
        <?= avatar_html($id_logado, $usuario['nome'], 'xl', '../') ?>
        <div class="foto-acoes">
            <form action="meu_perfil.php" method="POST" enctype="multipart/form-data">
                <?= csrf_field() ?>
                <input type="hidden" name="acao" value="foto">
                <label for="foto">Foto de perfil</label>
                <input type="file" id="foto" name="foto" accept="image/jpeg,image/png,image/webp" required>
                <span class="aviso">JPG, PNG ou WEBP, até 2 MB. A imagem é recortada em formato quadrado. Sem foto, aparecem as suas iniciais.</span>
                <button type="submit">📷 Enviar foto</button>
            </form>
            <?php if (avatar_arquivo($id_logado)): ?>
                <form action="meu_perfil.php" method="POST">
                    <?= csrf_field() ?>
                    <input type="hidden" name="acao" value="remover_foto">
                    <button type="submit" class="btn-remover-foto">🗑️ Remover foto</button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <form action="meu_perfil.php" method="POST">
        <?= csrf_field() ?>
        <div class="form-group">
            <label>Cargo no Sistema</label>
            <input type="text" class="input-bloqueado" value="<?= htmlspecialchars($usuario['perfil_acesso'] === 'Comum') ? 'Funcionário' : $_SESSION['perfil_acesso'] ?>" readonly>
            <span class="aviso">Apenas Gerentes podem alterar cargos.</span>
        </div>

        <div class="form-group">
            <label>Nome</label>
            <input type="text" name="nome" value="<?= htmlspecialchars($usuario['nome']) ?>" required>
        </div>

        <div class="form-group">
            <label>E-mail de Acesso</label>
            <input type="email" class="input-bloqueado" name="email" value="<?= htmlspecialchars($usuario['email']) ?>" readonly>
            <span class="aviso">Apenas Gerentes podem alterar e-mails.</span>
        </div>

        <div class="form-group">
            <label>Mudar Senha (Opcional)</label>
            <input type="password" name="nova_senha" placeholder="Deixe em branco para manter a atual">
            <span class="aviso">Apenas preenche se quiseres trocar a tua senha.</span>
        </div>
        <button type="submit">Guardar Alterações</button>

        <br><br>
        <a href="../index.php" class="btn btn-voltar">⬅️ Voltar ao Painel</a>
    </form>
</div>

<?php 
    require_once '../footer.php'; 
?>