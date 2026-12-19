<?php

    // connect.php - Conexão segura com o PostgreSQL usando PDO

    // Fuso horário do sistema. Sem isto o PHP usa UTC (3h adiantado em relação ao Brasil):
    // a data, a saudação, os prazos e o cálculo de multas viravam "amanhã" a partir das 21h.
    date_default_timezone_set('America/Sao_Paulo');

    $host = 'localhost';          
    $port = '5432';               
    $dbname = 'geekhub_db';         
    $user = 'postgres';    
    $password = 'postgres';

    try {
        // Monta a string de conexão
        $dsn = "pgsql:host=$host;port=$port;dbname=$dbname";
        
        // Instancia o PDO
        $pdo = new PDO($dsn, $user, $password);
        
        // Configura para mostrar erros detalhados 
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        
        // Força a conexão UTF-8
        $pdo->exec("SET client_encoding TO 'UTF8'");

        // O banco usa o mesmo fuso do PHP (CURRENT_DATE e NOW() batem com o date() do PHP)
        $pdo->exec("SET TIME ZONE 'America/Sao_Paulo'");

    } catch (PDOException $e) {
        // Se a conexão falhar (senha errada, banco não existe), registra o detalhe no log do servidor
        // e mostra uma mensagem genérica (não expõe host, usuário ou banco na tela)
        error_log('Geek Hub - erro de conexao: ' . $e->getMessage());
        http_response_code(500);
        echo "Erro na conexão com o banco de dados. Verifique o connect.php e se o PostgreSQL está em execução.";
        exit;
    }

    // Função global para registar os rastros do sistema (Auditoria)
    function registrarLog($pdo, $usuario_id, $acao, $descricao) {
        try {
            $sql = "INSERT INTO logsAuditoria (usuario_id, acao, descricao) VALUES (:uid, :acao, :desc)";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                'uid' => $usuario_id, 
                'acao' => $acao, 
                'desc' => $descricao
            ]);
        } catch (PDOException $e) {
            // Ignora erros de log silenciosamente para não travar o funcionamento normal do sistema
        }
    }

    // Funções compartilhadas (CSRF, paginação, configurações, CSV, WhatsApp...)
    require_once __DIR__ . '/helpers.php';

?>