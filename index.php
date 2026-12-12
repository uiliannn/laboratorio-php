<?php
require 'config.php';

// Se já estiver logado, redireciona diretamente
if (isset($_SESSION['usuario_id'])) {
    header("Location: home.php");
    exit;
}

$erro = "";
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $email = trim($_POST['email']);
    $senha = $_POST['senha'];

    $sql = "SELECT * FROM usuarios WHERE email = ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if ($user && password_verify($senha, $user['senha'])) {
        session_regenerate_id(true);
        $_SESSION['usuario_id'] = $user['id'];
        $_SESSION['nome']       = $user['nome'];
        $_SESSION['pasta_raiz'] = $user['pasta_raiz'];
        $_SESSION['tipo']       = $user['tipo'];
        $_SESSION['turma']      = $user['turma'] ?? '3A';

        header("Location: home.php");
        exit;
    } else {
        $erro = "E-mail ou senha incorretos.";
    }
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login - Lab PHP</title>
    <!-- Google Fonts & Bootstrap -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    
    <style>
        :root {
            --bg-main: #0f172a;
            --card-bg: #1e293b;
            --border-ui: #334155;
            --accent: #6366f1;
            --accent-hover: #4f46e5;
        }

        body {
            background-color: var(--bg-main);
            color: #f8fafc;
            font-family: 'Inter', sans-serif;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .auth-card {
            background-color: var(--card-bg);
            border: 1px solid var(--border-ui);
            border-radius: 16px;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.5);
            width: 100%;
            max-width: 420px;
            overflow: hidden;
        }

        .auth-header {
            text-align: center;
            padding: 32px 24px 16px 24px;
        }

        .brand-icon {
            width: 56px;
            height: 56px;
            background: linear-gradient(135deg, #6366f1 0%, #8b5cf6 100%);
            border-radius: 14px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 28px;
            color: white;
            margin-bottom: 16px;
            box-shadow: 0 10px 25px -5px rgba(99, 102, 241, 0.4);
        }

        .form-control-custom {
            background-color: #0f172a;
            border: 1px solid var(--border-ui);
            color: #f8fafc;
            border-radius: 8px;
            padding: 10px 14px;
            font-size: 0.9rem;
        }
        .form-control-custom:focus {
            background-color: #0f172a;
            border-color: var(--accent);
            color: #f8fafc;
            box-shadow: 0 0 0 0.2rem rgba(99, 102, 241, 0.25);
        }

        .btn-auth {
            background: linear-gradient(135deg, var(--accent) 0%, #4f46e5 100%);
            border: none;
            color: white;
            font-weight: 600;
            padding: 12px;
            border-radius: 8px;
            transition: all 0.2s ease;
        }
        .btn-auth:hover {
            opacity: 0.95;
            transform: translateY(-1px);
            color: white;
        }
    </style>
</head>
<body>

    <div class="auth-card">
        <div class="auth-header">
            <div class="brand-icon">
                <i class="bi bi-terminal-fill"></i>
            </div>
            <h4 class="fw-bold mb-1">Laboratório PHP</h4>
            <p class="text-secondary small">Entre com seu e-mail institucional ou de cadastro</p>
        </div>

        <div class="p-4 pt-0">
            <?php if(!empty($erro)): ?>
                <div class="alert alert-danger py-2 small d-flex align-items-center gap-2 mb-3">
                    <i class="bi bi-exclamation-circle-fill"></i> <?php echo htmlspecialchars($erro); ?>
                </div>
            <?php endif; ?>

            <form method="POST">
                <div class="mb-3">
                    <label class="form-label small text-secondary fw-semibold">E-mail</label>
                    <div class="input-group">
                        <span class="input-group-text bg-transparent border-secondary border-opacity-25 text-secondary">
                            <i class="bi bi-envelope"></i>
                        </span>
                        <input type="email" name="email" class="form-control form-control-custom" required placeholder="exemplo@email.com">
                    </div>
                </div>

                <div class="mb-4">
                    <label class="form-label small text-secondary fw-semibold">Senha</label>
                    <div class="input-group">
                        <span class="input-group-text bg-transparent border-secondary border-opacity-25 text-secondary">
                            <i class="bi bi-lock"></i>
                        </span>
                        <input type="password" name="senha" class="form-control form-control-custom" required placeholder="••••••••">
                    </div>
                </div>

                <button type="submit" class="btn btn-auth w-100">
                    Acessar Plataforma <i class="bi bi-arrow-right ms-1"></i>
                </button>
            </form>

            <div class="text-center mt-4 pt-2 border-top border-secondary border-opacity-25">
                <a href="cadastro.php" class="text-decoration-none small text-info">
                    Não possui conta? Cadastre-se
                </a>
            </div>
        </div>
    </div>

</body>
</html>