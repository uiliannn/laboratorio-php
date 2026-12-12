<?php
require_once 'config.php';
verificarLogado();

// Se for professor (admin), pode especificar qual aluno deseja inspecionar
if ($_SESSION['tipo'] === 'admin') {
    if (isset($_GET['aluno_id'])) {
        $_SESSION['admin_inspect_aluno_id'] = intval($_GET['aluno_id']);
    } elseif (!isset($_GET['server']) && !isset($_GET['username']) && !isset($_GET['db']) && $_SERVER['REQUEST_METHOD'] === 'GET') {
        unset($_SESSION['admin_inspect_aluno_id']);
    }

    if (!empty($_SESSION['admin_inspect_aluno_id'])) {
        $usuarioId = $_SESSION['admin_inspect_aluno_id'];
        $stmtNome = $pdo->prepare("SELECT nome FROM usuarios WHERE id = ?");
        $stmtNome->execute([$usuarioId]);
        $nomeAluno = $stmtNome->fetchColumn() ?: 'Aluno';
    } else {
        $usuarioId = $_SESSION['usuario_id'];
        $nomeAluno = $_SESSION['nome'] ?? 'Aluno';
    }
} else {
    $usuarioId = $_SESSION['usuario_id'];
    $nomeAluno = $_SESSION['nome'] ?? 'Aluno';
}

// Provisiona ou recupera o banco individual deste aluno
$prov = provisionarBancoAlunoCpanel($usuarioId);

if (!$prov['success']) {
    die("Erro ao carregar o banco de dados do aluno: " . ($prov['msg'] ?? 'Erro desconhecido'));
}

$dbName = $prov['db_nome'];
$dbUser = $prov['db_usuario'];
$dbPass = $prov['db_senha'];

// Configura auto-login no Adminer garantindo que não haja divergência de usuário/banco
$_GET['db'] = $dbName;
$_GET['server'] = 'localhost';
$_GET['username'] = $dbUser;

// Limpa cache de sessão do Adminer de outros usuários/alunos para evitar abrir o banco errado
if (isset($_SESSION['pwds']['server']['localhost'])) {
    foreach (array_keys($_SESSION['pwds']['server']['localhost']) as $cachedUser) {
        if ($cachedUser !== $dbUser) {
            unset($_SESSION['pwds']['server']['localhost'][$cachedUser]);
        }
    }
}
if (isset($_SESSION['db']['server']['localhost'])) {
    foreach (array_keys($_SESSION['db']['server']['localhost']) as $cachedUser) {
        if ($cachedUser !== $dbUser) {
            unset($_SESSION['db']['server']['localhost'][$cachedUser]);
        }
    }
}
unset($_COOKIE['adminer_permanent']);

function adminer_object() {
    class AdminerCustom extends Adminer {
        function name() {
            return 'Banco de Dados - Lab Alunos';
        }
        function credentials() {
            global $dbUser, $dbPass;
            return ['localhost', $dbUser, $dbPass];
        }
        function database() {
            global $dbName;
            return $dbName;
        }
        function login($login, $password) {
            return true;
        }
        function databases($flush = true) {
            global $dbName;
            return [$dbName];
        }
        function navigation($missing) {
            echo '<div style="margin: 10px 0; padding: 10px 14px; background: #2563eb; color: #ffffff; border-radius: 8px; font-family: sans-serif; font-size: 13px; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">';
            echo '<a href="home.php" style="color: #ffffff; font-weight: 700; text-decoration: none; display: inline-flex; align-items: center; gap: 6px;">&larr; Voltar ao Laboratório</a>';
            echo '</div>';
            parent::navigation($missing);
        }
    }
    return new AdminerCustom;
}

// Carrega o núcleo do Adminer
require_once __DIR__ . '/adminer_base.php';
