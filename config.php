<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ==========================================================================
//  CONFIGURAÇÕES CENTRALIZADAS — EDITE AQUI OU USE VARIÁVEIS DE AMBIENTE
//  NUNCA versione credenciais reais neste arquivo. Consulte o arquivo
//  config.example.php para o guia completo de instalação passo a passo.
// ==========================================================================

// --- Banco de dados principal do sistema (tabelas usuarios, atividades,
// --- configuracoes). Em hospedagem cPanel (HostGator) o host costuma ser 'localhost'.
$host = getenv('LAB_DB_HOST') ?: 'localhost';
$db   = getenv('LAB_DB_NAME') ?: 'COLOQUE_AQUI_O_NOME_DO_BANCO';
$user = getenv('LAB_DB_USER') ?: 'COLOQUE_AQUI_O_USUARIO';
$pass = getenv('LAB_DB_PASS') ?: 'COLOQUE_AQUI_A_SENHA';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$db;charset=utf8mb4", $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ]);
} catch (PDOException $e) {
    die("Erro de conexão com o banco de dados.");
}

// --- Banco de dados compartilhado padrão, usado nos arquivos conexao.php
// --- gerados dentro da pasta de cada aluno (uploads/<aluno>/conexao.php).
define('DB_ALUNOS_HOST', getenv('LAB_ALUNOS_DB_HOST') ?: 'localhost');
define('DB_ALUNOS_NAME', getenv('LAB_ALUNOS_DB_NAME') ?: 'COLOQUE_O_BANCO_PADRAO_DOS_ALUNOS');
define('DB_ALUNOS_USER', getenv('LAB_ALUNOS_DB_USER') ?: 'COLOQUE_O_USUARIO_PADRAO_DOS_ALUNOS');
define('DB_ALUNOS_PASS', getenv('LAB_ALUNOS_DB_PASS') ?: 'COLOQUE_A_SENHA_PADRAO_DOS_ALUNOS');

// --- Credenciais da API do cPanel (UAPI), usadas para provisionar o banco
// --- individual de cada aluno. Gere o token em: cPanel > Segurança > Gerenciar Tokens de API.
define('CPANEL_USER',  getenv('LAB_CPANEL_USER')  ?: 'COLOQUE_O_USUARIO_DO_CPANEL');
define('CPANEL_TOKEN', getenv('LAB_CPANEL_TOKEN') ?: 'COLOQUE_O_TOKEN_DO_CPANEL');

/**
 * Retorna conexão PDO com o banco de dados dos alunos
 */
function obterConexaoAlunos() {
    try {
        return new PDO("mysql:host=" . DB_ALUNOS_HOST . ";dbname=" . DB_ALUNOS_NAME . ";charset=utf8mb4", DB_ALUNOS_USER, DB_ALUNOS_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
        ]);
    } catch (PDOException $e) {
        return null;
    }
}

/**
 * Retorna o prefixo oficial e exclusivo da tabela do aluno
 * Formato: aluno_{id}_ (ex: aluno_5_)
 */
function obterPrefixoAluno($usuarioId) {
    return 'aluno_' . intval($usuarioId) . '_';
}

// Cria colunas de banco de dados individual na tabela de usuários caso não existam
try {
    $pdo->exec("ALTER TABLE usuarios 
        ADD COLUMN db_nome VARCHAR(64) NULL,
        ADD COLUMN db_usuario VARCHAR(32) NULL,
        ADD COLUMN db_senha VARCHAR(64) NULL");
} catch (Exception $e) {}

/**
 * Provisiona um banco de dados real e individual no cPanel para o aluno
 */
function provisionarBancoAlunoCpanel($usuarioId) {
    global $pdo;

    $stmt = $pdo->prepare("SELECT id, nome, db_nome, db_usuario, db_senha FROM usuarios WHERE id = ?");
    $stmt->execute([$usuarioId]);
    $u = $stmt->fetch();

    if (!$u) {
        return ['success' => false, 'msg' => 'Aluno não encontrado no banco de dados.'];
    }

    // Se já possui credenciais registradas, verifica se a conexão está ativa
    if (!empty($u['db_nome']) && !empty($u['db_usuario']) && !empty($u['db_senha'])) {
        try {
            new PDO("mysql:host=localhost;dbname={$u['db_nome']};charset=utf8mb4", $u['db_usuario'], $u['db_senha'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
            ]);
            return [
                'success' => true,
                'db_nome' => $u['db_nome'],
                'db_usuario' => $u['db_usuario'],
                'db_senha' => $u['db_senha'],
                'status' => 'existente'
            ];
        } catch (Exception $e) {
            // Se falhou, tentará recriar ou atualizar privilégios abaixo
        }
    }

    // Regra cPanel: o nome do banco/usuário usa o prefixo da conta cPanel (CPANEL_USER).
    // Limite: 16 chars no total para o usuário (ex.: prefixo de 9 chars + '_a' + id).
    $dbName = CPANEL_USER . '_aluno' . intval($usuarioId);
    $dbUser = CPANEL_USER . '_a' . intval($usuarioId);
    $dbPass = 'Lab' . substr(md5(uniqid($usuarioId, true)), 0, 8) . '!@';

    // 1. Cria Banco de Dados no cPanel
    $resDb = executarCpanelUAPI('Mysql', 'create_database', ['name' => $dbName]);

    // 2. Cria Usuário MySQL no cPanel
    $resUsr = executarCpanelUAPI('Mysql', 'create_user', ['name' => $dbUser, 'password' => $dbPass]);

    // 3. Concede Privilégios Totais no Banco do Aluno
    $resPriv = executarCpanelUAPI('Mysql', 'set_privileges_on_database', [
        'user' => $dbUser,
        'database' => $dbName,
        'privileges' => 'ALL PRIVILEGES'
    ]);

    // 4. Salva as credenciais do aluno no banco de dados
    try {
        $stmtUp = $pdo->prepare("UPDATE usuarios SET db_nome = ?, db_usuario = ?, db_senha = ? WHERE id = ?");
        $stmtUp->execute([$dbName, $dbUser, $dbPass, $usuarioId]);
    } catch (Exception $e) {}

    return [
        'success' => true,
        'db_nome' => $dbName,
        'db_usuario' => $dbUser,
        'db_senha' => $dbPass,
        'status' => 'criado'
    ];
}

/**
 * Cria os arquivos conexao.php e exemplo_crud.php automaticamente na pasta do aluno
 */
function gerarArquivosBancoAluno($pastaDestino, $usuarioId, $nomeAluno = '') {
    global $pdo;
    if (!is_dir($pastaDestino)) {
        @mkdir($pastaDestino, 0755, true);
    }

    $prefixo = obterPrefixoAluno($usuarioId);

    // Verifica se o aluno tem banco individual provisionado
    $dbHost = DB_ALUNOS_HOST;
    $dbName = DB_ALUNOS_NAME;
    $dbUser = DB_ALUNOS_USER;
    $dbPass = DB_ALUNOS_PASS;

    try {
        $stmt = $pdo->prepare("SELECT db_nome, db_usuario, db_senha FROM usuarios WHERE id = ?");
        $stmt->execute([$usuarioId]);
        $cred = $stmt->fetch();
        if ($cred && !empty($cred['db_nome']) && !empty($cred['db_usuario']) && !empty($cred['db_senha'])) {
            $dbName = $cred['db_nome'];
            $dbUser = $cred['db_usuario'];
            $dbPass = $cred['db_senha'];
        }
    } catch (Exception $e) {}

    // 1. Arquivo conexao.php
    $conexaoCode = "<?php\n"
        . "// ==========================================================================\n"
        . "// CONEXÃO COM O BANCO DE DADOS HOSTGATOR - LAB ALUNOS\n"
        . "// Aluno: " . addslashes($nomeAluno) . " (ID: {$usuarioId})\n"
        . "// Banco Ativo: {$dbName}\n"
        . "// ==========================================================================\n\n"
        . "\$host = '{$dbHost}';\n"
        . "\$db   = '{$dbName}';\n"
        . "\$user = '{$dbUser}';\n"
        . "\$pass = '{$dbPass}';\n\n"
        . "try {\n"
        . "    \$pdo = new PDO(\"mysql:host=\$host;dbname=\$db;charset=utf8mb4\", \$user, \$pass, [\n"
        . "        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,\n"
        . "        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC\n"
        . "    ]);\n"
        . "} catch (PDOException \$e) {\n"
        . "    die(\"Erro ao conectar com o banco de dados: \" . \$e->getMessage());\n"
        . "}\n\n"
        . "// PREFIXO EXCLUSIVO DO SEU USUÁRIO:\n"
        . "// Útil para separar múltiplos projetos no mesmo banco!\n"
        . "\$prefixo_aluno = '{$prefixo}';\n\n"
        . "/**\n"
        . " * Função auxiliar para gerar o nome da tabela com prefixo do projeto.\n"
        . " * \n"
        . " * Exemplos de uso:\n"
        . " *   \$tabela = tabela('clientes');            // vira 'clientes' (ou '{$prefixo}clientes')\n"
        . " *   \$tabela = tabela('clientes', 'proj2');     // vira 'proj2_clientes'\n"
        . " */\n"
        . "function tabela(\$nome, \$projeto = '') {\n"
        . "    global \$prefixo_aluno;\n"
        . "    \$limpoNome = preg_replace('/[^a-zA-Z0-9_]/', '', \$nome);\n"
        . "    \$limpoProj = !empty(\$projeto) ? preg_replace('/[^a-zA-Z0-9_]/', '', \$projeto) . '_' : '';\n"
        . "    return (!empty(\$limpoProj)) ? \$limpoProj . \$limpoNome : \$limpoNome;\n"
        . "}\n";

    @file_put_contents($pastaDestino . '/conexao.php', $conexaoCode);

    // 2. Arquivo exemplo_crud.php
    $crudFile = $pastaDestino . '/exemplo_crud.php';
    if (!file_exists($crudFile)) {
        $crudCode = "<?php\n"
            . "// ==========================================================================\n"
            . "// EXEMPLO COMPLETO: CRUD COM BANCO DE DADOS (HostGator)\n"
            . "// Aluno: " . addslashes($nomeAluno) . " (ID: {$usuarioId})\n"
            . "// ==========================================================================\n"
            . "require_once 'conexao.php';\n\n"
            . "\$tabela = tabela('contatos'); // Nome da tabela: contatos\n\n"
            . "// Cria a tabela automaticamente se ela ainda não existir\n"
            . "\$pdo->exec(\"CREATE TABLE IF NOT EXISTS \$tabela (\n"
            . "    id INT AUTO_INCREMENT PRIMARY KEY,\n"
            . "    nome VARCHAR(100) NOT NULL,\n"
            . "    email VARCHAR(100) NOT NULL,\n"
            . "    criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP\n"
            . ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4\");\n\n"
            . "\$msg = '';\n\n"
            . "// Inserir novo contato via formulário\n"
            . "if (\$_SERVER['REQUEST_METHOD'] === 'POST' && isset(\$_POST['novo_contato'])) {\n"
            . "    \$nome = trim(\$_POST['nome'] ?? '');\n"
            . "    \$email = trim(\$_POST['email'] ?? '');\n"
            . "    if (!empty(\$nome) && !empty(\$email)) {\n"
            . "        \$stmt = \$pdo->prepare(\"INSERT INTO \$tabela (nome, email) VALUES (?, ?)\");\n"
            . "        \$stmt->execute([\$nome, \$email]);\n"
            . "        \$msg = '<div class=\"alert alert-success\">Contato salvo com sucesso!</div>';\n"
            . "    } else {\n"
            . "        \$msg = '<div class=\"alert alert-warning\">Preencha todos os campos.</div>';\n"
            . "    }\n"
            . "}\n\n"
            . "// Excluir contato\n"
            . "if (isset(\$_GET['excluir'])) {\n"
            . "    \$id = intval(\$_GET['excluir']);\n"
            . "    \$stmt = \$pdo->prepare(\"DELETE FROM \$tabela WHERE id = ?\");\n"
            . "    \$stmt->execute([\$id]);\n"
            . "    header(\"Location: exemplo_crud.php\");\n"
            . "    exit;\n"
            . "}\n\n"
            . "// Buscar todos os contatos salvos\n"
            . "\$stmt = \$pdo->query(\"SELECT * FROM \$tabela ORDER BY id DESC\");\n"
            . "\$contatos = \$stmt->fetchAll();\n"
            . "?>\n"
            . "<!DOCTYPE html>\n"
            . "<html lang=\"pt-br\">\n"
            . "<head>\n"
            . "    <meta charset=\"UTF-8\">\n"
            . "    <title>Exemplo de Banco de Dados</title>\n"
            . "    <link href=\"https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css\" rel=\"stylesheet\">\n"
            . "</head>\n"
            . "<body class=\"bg-light p-4\">\n"
            . "    <div class=\"container\" style=\"max-width: 650px;\">\n"
            . "        <div class=\"card shadow-sm mb-4\">\n"
            . "            <div class=\"card-header bg-primary text-white\">\n"
            . "                <h5 class=\"mb-0\">Agenda de Contatos - Lab Alunos</h5>\n"
            . "                <small>Tabela ativa no MySQL: <code><?= htmlspecialchars(\$tabela) ?></code> | Banco: <code><?= htmlspecialchars(\$db) ?></code></small>\n"
            . "            </div>\n"
            . "            <div class=\"card-body\">\n"
            . "                <?= \$msg ?>\n"
            . "                <form method=\"POST\" class=\"row g-3\">\n"
            . "                    <input type=\"hidden\" name=\"novo_contato\" value=\"1\">\n"
            . "                    <div class=\"col-md-6\">\n"
            . "                        <label class=\"form-label\">Nome</label>\n"
            . "                        <input type=\"text\" name=\"nome\" class=\"form-control\" placeholder=\"Ex: Maria Silva\" required>\n"
            . "                    </div>\n"
            . "                    <div class=\"col-md-6\">\n"
            . "                        <label class=\"form-label\">E-mail</label>\n"
            . "                        <input type=\"email\" name=\"email\" class=\"form-control\" placeholder=\"maria@email.com\" required>\n"
            . "                    </div>\n"
            . "                    <div class=\"col-12\">\n"
            . "                        <button type=\"submit\" class=\"btn btn-primary\">Salvar no Banco</button>\n"
            . "                    </div>\n"
            . "                </form>\n"
            . "            </div>\n"
            . "        </div>\n\n"
            . "        <div class=\"card shadow-sm\">\n"
            . "            <div class=\"card-header bg-dark text-white d-flex justify-content-between align-items-center\">\n"
            . "                <span>Contatos Cadastrados (<?= count(\$contatos) ?>)</span>\n"
            . "            </div>\n"
            . "            <div class=\"table-responsive\">\n"
            . "                <table class=\"table table-hover mb-0\">\n"
            . "                    <thead class=\"table-light\">\n"
            . "                        <tr><th>#</th><th>Nome</th><th>E-mail</th><th>Data</th><th>Ação</th></tr>\n"
            . "                    </thead>\n"
            . "                    <tbody>\n"
            . "                        <?php if (empty(\$contatos)): ?>\n"
            . "                            <tr><td colspan=\"5\" class=\"text-center text-muted p-3\">Nenhum contato cadastrado ainda.</td></tr>\n"
            . "                        <?php else: ?>\n"
            . "                            <?php foreach (\$contatos as \$c): ?>\n"
            . "                                <tr>\n"
            . "                                    <td><?= \$c['id'] ?></td>\n"
            . "                                    <td><strong><?= htmlspecialchars(\$c['nome']) ?></strong></td>\n"
            . "                                    <td><?= htmlspecialchars(\$c['email']) ?></td>\n"
            . "                                    <td><small class=\"text-muted\"><?= date('d/m/Y H:i', strtotime(\$c['criado_em'])) ?></small></td>\n"
            . "                                    <td><a href=\"exemplo_crud.php?excluir=<?= \$c['id'] ?>\" class=\"btn btn-sm btn-outline-danger\" onclick=\"return confirm('Excluir este registro?')\">Excluir</a></td>\n"
            . "                                </tr>\n"
            . "                            <?php endforeach; ?>\n"
            . "                        <?php endif; ?>\n"
            . "                    </tbody>\n"
            . "                </table>\n"
            . "            </div>\n"
            . "        </div>\n"
            . "    </div>\n"
            . "</body>\n"
            . "</html>\n";
        @file_put_contents($crudFile, $crudCode);
    }
}

/**
 * Executa comandos na UAPI do cPanel da HostGator
 */
function executarCpanelUAPI($modulo, $funcao, $params = []) {
    $url = "https://127.0.0.1:2083/execute/" . rawurlencode($modulo) . "/" . rawurlencode($funcao);
    if (!empty($params)) {
        $url .= '?' . http_build_query($params);
    }

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "Authorization: cpanel " . CPANEL_USER . ":" . CPANEL_TOKEN
    ]);

    $raw = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $json = json_decode($raw, true);
    return [
        'http_code' => $httpCode,
        'success' => ($httpCode === 200 && isset($json['status']) && $json['status'] == 1),
        'data' => $json['data'] ?? null,
        'errors' => $json['errors'] ?? null,
        'raw' => $json
    ];
}

// Cria tabela de configurações do sistema se não existir
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS configuracoes (
        chave VARCHAR(50) PRIMARY KEY,
        valor TEXT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
} catch (Exception $e) {}

// Funções para gerenciar configurações dinâmicas
function obterConfig($chave, $default = '') {
    global $pdo;
    try {
        $stmt = $pdo->prepare("SELECT valor FROM configuracoes WHERE chave = ?");
        $stmt->execute([$chave]);
        $val = $stmt->fetchColumn();
        return ($val !== false) ? $val : $default;
    } catch (Exception $e) {
        return $default;
    }
}

function salvarConfig($chave, $valor) {
    global $pdo;
    try {
        $stmt = $pdo->prepare("INSERT INTO configuracoes (chave, valor) VALUES (?, ?) ON DUPLICATE KEY UPDATE valor = ?");
        return $stmt->execute([$chave, $valor, $valor]);
    } catch (Exception $e) {
        return false;
    }
}

// Função para proteger as páginas
function verificarLogado() {
    if (!isset($_SESSION['usuario_id'])) {
        if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest' || isset($_POST['ajax_save']) || isset($_GET['get_file_content'])) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'msg' => 'Sessão expirada. Faça login novamente.']);
            exit;
        }
        header("Location: index.php");
        exit;
    }
}

function verificarAdmin() {
    if (!isset($_SESSION['usuario_id']) || $_SESSION['tipo'] != 'admin') {
        header("Location: home.php");
        exit;
    }
}