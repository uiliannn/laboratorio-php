<?php
require 'config.php';

$sucesso = "";
$erro = "";

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $nome = trim($_POST['nome']);
    $email = trim($_POST['email']);
    $senha = $_POST['senha'];
    $turma = trim($_POST['turma']);

    if (empty($nome) || empty($email) || empty($senha) || empty($turma)) {
        $erro = "Preencha todos os campos obrigatórios.";
    } elseif (strlen($senha) < 4) {
        $erro = "A senha deve conter no mínimo 4 caracteres.";
    } else {
        $senhaHash = password_hash($senha, PASSWORD_DEFAULT);
        // Gera pasta única e segura
        $pasta_raiz = preg_replace('/[^a-z0-9]/', '', strtolower($nome)) . "_" . uniqid();

        try {
            $sql = "INSERT INTO usuarios (nome, email, senha, pasta_raiz, tipo, turma) VALUES (?, ?, ?, ?, 'aluno', ?)";
            $stmt = $pdo->prepare($sql);
            
            if ($stmt->execute([$nome, $email, $senhaHash, $pasta_raiz, $turma])) {
                $caminho = "uploads/" . $pasta_raiz;
                if (!is_dir($caminho)) {
                    mkdir($caminho, 0777, true);
                }
                $sucesso = "Cadastro realizado com sucesso na turma <b>" . htmlspecialchars($turma) . "</b>! <a href='index.php' class='alert-link fw-bold'>Clique aqui para fazer login</a>";
            }
        } catch (PDOException $e) {
            if ($e->getCode() == 23000) {
                $erro = "Este e-mail já está cadastrado.";
            } else {
                $erro = "Erro ao cadastrar: " . $e->getMessage();
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Cadastro de Alunos - Lab PHP</title>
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
            --accent: #10b981;
            --accent-hover: #059669;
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
            max-width: 460px;
            overflow: hidden;
        }

        .auth-header {
            text-align: center;
            padding: 32px 24px 16px 24px;
        }

        .brand-icon {
            width: 56px;
            height: 56px;
            background: linear-gradient(135deg, #10b981 0%, #06b6d4 100%);
            border-radius: 14px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 28px;
            color: white;
            margin-bottom: 16px;
            box-shadow: 0 10px 25px -5px rgba(16, 185, 129, 0.4);
        }

        .form-control-custom, .form-select-custom {
            background-color: #0f172a;
            border: 1px solid var(--border-ui);
            color: #f8fafc;
            border-radius: 8px;
            padding: 10px 14px;
            font-size: 0.9rem;
        }
        .form-control-custom::placeholder {
            color: #64748b !important;
            opacity: 1;
        }
        .form-control-custom:focus, .form-select-custom:focus {
            background-color: #0f172a;
            border-color: var(--accent);
            color: #f8fafc;
            box-shadow: 0 0 0 0.2rem rgba(16, 185, 129, 0.25);
        }

        .btn-auth {
            background: linear-gradient(135deg, var(--accent) 0%, #059669 100%);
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
                <i class="bi bi-person-plus-fill"></i>
            </div>
            <h4 class="fw-bold mb-1">Cadastro de Aluno</h4>
            <p class="text-secondary small">Selecione sua turma e comece a programar no Lab PHP</p>
        </div>

        <div class="p-4 pt-0">
            <?php if(!empty($sucesso)): ?>
                <div class="alert alert-success py-2 small d-flex align-items-center gap-2 mb-3">
                    <i class="bi bi-check-circle-fill"></i> <div><?php echo $sucesso; ?></div>
                </div>
            <?php endif; ?>

            <?php if(!empty($erro)): ?>
                <div class="alert alert-danger py-2 small d-flex align-items-center gap-2 mb-3">
                    <i class="bi bi-exclamation-circle-fill"></i> <?php echo htmlspecialchars($erro); ?>
                </div>
            <?php endif; ?>

            <form method="POST">
                <div class="mb-3">
                    <label class="form-label small text-secondary fw-semibold">Nome Completo</label>
                    <input type="text" name="nome" class="form-control form-control-custom" required placeholder="Ex: Maria Clara Souza">
                </div>

                <div class="mb-3">
                    <label class="form-label small text-secondary fw-semibold">E-mail Institucional ou Pessoal</label>
                    <input type="email" name="email" class="form-control form-control-custom" required placeholder="exemplo@escola.pr.gov.br">
                </div>

                <div class="row g-2 mb-3">
                    <div class="col-md-6">
                        <label class="form-label small text-secondary fw-semibold">Turma / Série</label>
                        <select name="turma" class="form-select form-select-custom" required>
                            <option value="3A" selected>3º A (3A)</option>
                            <option value="3B">3º B (3B)</option>
                            <option value="3C">3º C (3C)</option>
                            <option value="2A">2º A (2A)</option>
                            <option value="2B">2º B (2B)</option>
                            <option value="1A">1º A (1A)</option>
                            <option value="Outra">Outra Turma</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small text-secondary fw-semibold">Senha</label>
                        <input type="password" name="senha" class="form-control form-control-custom" required placeholder="Mínimo 4 dígitos">
                    </div>
                </div>

                <button type="submit" class="btn btn-auth w-100">
                    Concluir Cadastro <i class="bi bi-check-lg ms-1"></i>
                </button>
            </form>

            <div class="text-center mt-4 pt-2 border-top border-secondary border-opacity-25">
                <a href="index.php" class="text-decoration-none small text-info">
                    Já possui conta? Fazer Login
                </a>
            </div>
        </div>
    </div>

</body>
</html>