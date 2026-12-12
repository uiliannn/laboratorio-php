<?php
require 'config.php';
verificarLogado();

if (!isset($_SESSION['tipo'])) { $_SESSION['tipo'] = 'aluno'; }

// LÓGICA DE ADMIN: Visualizar pasta de outro aluno
if ($_SESSION['tipo'] == 'admin' && isset($_GET['view_as'])) {
    $_SESSION['pasta_raiz_temp'] = $_GET['view_as'];
    $_SESSION['nome_temp'] = isset($_GET['nome_aluno']) ? $_GET['nome_aluno'] : 'Aluno';
}

// BOTÃO RESET: Admin volta para sua própria pasta
if (isset($_GET['reset_view'])) {
    unset($_SESSION['pasta_raiz_temp']);
    unset($_SESSION['nome_temp']);
    header("Location: home.php");
    exit;
}

// Define diretórios dinâmicos
$pastaAtual = (isset($_SESSION['pasta_raiz_temp'])) ? $_SESSION['pasta_raiz_temp'] : $_SESSION['pasta_raiz'];
$nomeExibicao = (isset($_SESSION['nome_temp'])) ? "Visualizando: " . $_SESSION['nome_temp'] : $_SESSION['nome'];

$ehAdmin = (isset($_SESSION['tipo']) && $_SESSION['tipo'] === 'admin');

// Configurações de restrição de upload e segurança
$bloquearTodoUpload = (obterConfig('bloquear_todo_upload', '0') === '1') && !$ehAdmin;
$bloquearExtensoes = (obterConfig('bloquear_upload_extensoes', '1') === '1') && !$ehAdmin;

$strExts = obterConfig('extensoes_bloqueadas_upload', 'php, zip, phtml, php3, php4, php5, phar, rar, 7z, tar, gz, js, html, htm');
$extensoesBloqueadas = array_values(array_filter(array_map('trim', explode(',', strtolower($strExts)))));
if (empty($extensoesBloqueadas)) {
    $extensoesBloqueadas = ['php', 'zip', 'phtml', 'php3', 'php4', 'php5', 'phar', 'rar', '7z', 'tar', 'gz', 'js', 'html', 'htm'];
}
$msgAvisoUpload = obterConfig('msg_bloqueio_upload', '⚠️ Upload bloqueado: O envio de arquivos de código ou compactados (.php, .zip, etc.) é proibido pelo professor. Digite o código no editor!');

$baseUploadDir = "uploads/" . $pastaAtual;
if (!is_dir($baseUploadDir)) {
    mkdir($baseUploadDir, 0777, true);
}
$baseDir = realpath($baseUploadDir);

$currentSubDir = isset($_GET['dir']) ? trim($_GET['dir'], '/\\') : '';
$currentSubDir = str_replace(['..', './', '../'], '', $currentSubDir);
$targetPath = $currentSubDir ? $baseDir . DIRECTORY_SEPARATOR . $currentSubDir : $baseDir;

if (!is_dir($targetPath)) {
    mkdir($targetPath, 0777, true);
}

// CÁLCULO DE COTA DE ARMAZENAMENTO (ex: limite de 50 MB por aluno)
$limiteCotaMB = 50;
$totalBytesUsados = 0;
if (is_dir($baseDir)) {
    $iter = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($baseDir, FilesystemIterator::SKIP_DOTS));
    foreach ($iter as $f) {
        $totalBytesUsados += $f->getSize();
    }
}
$totalMBUsados = round($totalBytesUsados / (1024 * 1024), 2);
$porcentagemUso = min(100, round(($totalMBUsados / $limiteCotaMB) * 100));

// --- BANCO DE DADOS DO ALUNO (cPanel HostGator & phpMyAdmin) ---
$alunoIdLogado = $_SESSION['usuario_id'];
$stmtDb = $pdo->prepare("SELECT db_nome, db_usuario FROM usuarios WHERE id = ?");
$stmtDb->execute([$alunoIdLogado]);
$dadosDbAluno = $stmtDb->fetch();

// Se o aluno ainda não tem banco individual gerado no cPanel, provisiona na hora
if (empty($dadosDbAluno['db_nome'])) {
    $resProv = provisionarBancoAlunoCpanel($alunoIdLogado);
    if ($resProv['success']) {
        $dadosDbAluno['db_nome'] = $resProv['db_nome'];
        $dadosDbAluno['db_usuario'] = $resProv['db_usuario'];
    }
}

// Garante que conexao.php e exemplo_crud.php existam na pasta do aluno
if (!file_exists($baseDir . '/conexao.php')) {
    gerarArquivosBancoAluno($baseDir, $alunoIdLogado, $_SESSION['nome']);
}

// Ação para recriar arquivos de conexão
if (isset($_GET['regenerar_db'])) {
    provisionarBancoAlunoCpanel($alunoIdLogado);
    gerarArquivosBancoAluno($baseDir, $alunoIdLogado, $_SESSION['nome']);
    header("Location: home.php?msg=" . urlencode("Banco de dados e arquivos de conexão atualizados com sucesso!"));
    exit;
}

// --- LÓGICA: TROCA DE SENHA DO PRÓPRIO ALUNO ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['acao_trocar_senha'])) {
    $senhaAtual = $_POST['senha_atual'];
    $novaSenha = $_POST['nova_senha'];
    $confirma = $_POST['confirmar_senha'];

    $stmt = $pdo->prepare("SELECT senha FROM usuarios WHERE id = ?");
    $stmt->execute([$_SESSION['usuario_id']]);
    $dbHash = $stmt->fetchColumn();

    if (!password_verify($senhaAtual, $dbHash)) {
        header("Location: home.php?msg_erro=" . urlencode("Senha atual incorreta!"));
        exit;
    } elseif (strlen($novaSenha) < 4) {
        header("Location: home.php?msg_erro=" . urlencode("A nova senha deve ter no mínimo 4 caracteres!"));
        exit;
    } elseif ($novaSenha !== $confirma) {
        header("Location: home.php?msg_erro=" . urlencode("As senhas não coincidem!"));
        exit;
    } else {
        $novoHash = password_hash($novaSenha, PASSWORD_DEFAULT);
        $stmtUpdate = $pdo->prepare("UPDATE usuarios SET senha = ? WHERE id = ?");
        $stmtUpdate->execute([$novoHash, $_SESSION['usuario_id']]);
        header("Location: home.php?msg=" . urlencode("Sua senha foi alterada com sucesso!"));
        exit;
    }
}

// --- LÓGICA: EXCLUIR ITEM ---
if (isset($_GET['delete'])) {
    $itemToDelete = str_replace(['..', './', '../'], '', $_GET['delete']);
    $fullPathDelete = realpath($baseDir . DIRECTORY_SEPARATOR . $itemToDelete);
    
    if ($fullPathDelete && strpos($fullPathDelete, $baseDir) === 0 && file_exists($fullPathDelete)) {
        if (is_dir($fullPathDelete)) {
            $files = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($fullPathDelete, RecursiveDirectoryIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($files as $fileinfo) {
                $todo = ($fileinfo->isDir() ? 'rmdir' : 'unlink');
                @$todo($fileinfo->getRealPath());
            }
            @rmdir($fullPathDelete);
        } else {
            @unlink($fullPathDelete);
        }
        header("Location: home.php?dir=" . urlencode($currentSubDir) . "&msg=" . urlencode("Item excluído com sucesso!"));
        exit;
    }
}

// --- LÓGICA: EXTRAIR ZIP ---
if (isset($_GET['unzip'])) {
    if ($bloquearExtensoes && in_array('zip', $extensoesBloqueadas)) {
        header("Location: home.php?dir=" . urlencode($currentSubDir) . "&msg_erro=" . urlencode("A descompactação de arquivos ZIP está bloqueada pelo professor."));
        exit;
    }
    $fileToUnzip = str_replace(['..', './', '../'], '', $_GET['unzip']);
    $fullPathZip = realpath($baseDir . DIRECTORY_SEPARATOR . $fileToUnzip);
    
    if ($fullPathZip && strpos($fullPathZip, $baseDir) === 0 && file_exists($fullPathZip) && pathinfo($fullPathZip, PATHINFO_EXTENSION) == 'zip') {
        $zip = new ZipArchive;
        if ($zip->open($fullPathZip) === TRUE) {
            $zip->extractTo($targetPath);
            $zip->close();
            header("Location: home.php?dir=" . urlencode($currentSubDir) . "&msg=" . urlencode("Arquivo ZIP descompactado com sucesso!"));
            exit;
        }
    }
}

// --- LÓGICA: RENOMEAR ARQUIVO OU PASTA (POST) ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['acao_renomear'])) {
    $nomeAntigo = trim($_POST['nome_antigo']);
    $nomeNovo = trim($_POST['nome_novo']);

    $caminhoOrigem = realpath($targetPath . DIRECTORY_SEPARATOR . $nomeAntigo);
    $nomeNovoLimpo = preg_replace('/[^a-zA-Z0-9_.-]/', '', $nomeNovo);

    if ($caminhoOrigem && strpos($caminhoOrigem, $baseDir) === 0 && !empty($nomeNovoLimpo)) {
        $caminhoDestino = dirname($caminhoOrigem) . DIRECTORY_SEPARATOR . $nomeNovoLimpo;
        if (!file_exists($caminhoDestino)) {
            rename($caminhoOrigem, $caminhoDestino);
            header("Location: home.php?dir=" . urlencode($currentSubDir) . "&msg=" . urlencode("Renomeado com sucesso!"));
            exit;
        }
    }
}

// --- LÓGICA: CRIAÇÃO E UPLOAD COM BOILERPLATES (POST) ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && !isset($_POST['acao_renomear']) && !isset($_POST['acao_trocar_senha'])) {
    // 1. Criar Pasta
    if (isset($_POST['nova_pasta'])) {
        $nomeP = preg_replace('/[^a-zA-Z0-9_-]/', '', $_POST['nova_pasta']);
        if (!empty($nomeP)) {
            $newDirPath = $targetPath . DIRECTORY_SEPARATOR . $nomeP;
            if (!file_exists($newDirPath)) {
                mkdir($newDirPath, 0777, true);
            }
        }
    }
    // 2. Criar Novo Arquivo com Modelos
    if (isset($_POST['novo_arquivo'])) {
        $nomeA = preg_replace('/[^a-zA-Z0-9_.-]/', '', $_POST['novo_arquivo']);
        $modelo = isset($_POST['modelo_template']) ? $_POST['modelo_template'] : 'blank';

        if (!empty($nomeA)) {
            if (!strpos($nomeA, '.')) $nomeA .= ".php";
            $newFilePath = $targetPath . DIRECTORY_SEPARATOR . $nomeA;
            if (!file_exists($newFilePath)) {
                $codeTemplate = "<?php\n\n// Arquivo criado em " . date('d/m/Y H:i') . "\n";
                if ($modelo === 'html5') {
                    $codeTemplate = "<!DOCTYPE html>\n<html lang=\"pt-br\">\n<head>\n    <meta charset=\"UTF-8\">\n    <title>Meu Projeto</title>\n    <link href=\"https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css\" rel=\"stylesheet\">\n</head>\n<body class=\"p-4\">\n    <div class=\"container\">\n        <h1>Olá Mundo!</h1>\n        <?php echo '<p>Hora atual: ' . date('H:i:s') . '</p>'; ?>\n    </div>\n</body>\n</html>";
                } elseif ($modelo === 'form_post') {
                    $codeTemplate = "<?php\n\$resultado = '';\nif (\$_SERVER['REQUEST_METHOD'] === 'POST') {\n    \$nome = htmlspecialchars(\$_POST['nome'] ?? '');\n    \$resultado = \"Olá, \$nome!\";\n}\n?>\n<!DOCTYPE html>\n<html>\n<head>\n    <title>Formulário POST</title>\n    <link href=\"https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css\" rel=\"stylesheet\">\n</head>\n<body class=\"p-4\">\n    <div class=\"container\">\n        <form method=\"POST\">\n            <label class=\"form-label\">Seu Nome:</label>\n            <input type=\"text\" name=\"nome\" class=\"form-control mb-2\" required>\n            <button class=\"btn btn-primary\">Enviar</button>\n        </form>\n        <?php if (!empty(\$resultado)) echo \"<div class='alert alert-info mt-3'>\$resultado</div>\"; ?>\n    </div>\n</body>\n</html>";
                } elseif ($modelo === 'db_connect') {
                    $codeTemplate = "<?php\n// Conexão rápida com o banco local\n\$host = 'localhost';\n\$db   = 'nome_do_banco';\n\$user = 'root';\n\$pass = '';\n\ntry {\n    \$pdo = new PDO(\"mysql:host=\$host;dbname=\$db;charset=utf8mb4\", \$user, \$pass);\n    echo \"Conexão bem sucedida com o banco MySQL!\";\n} catch (PDOException \$e) {\n    die(\"Erro ao conectar: \" . \$e->getMessage());\n}\n";
                }
                file_put_contents($newFilePath, $codeTemplate);
            }
            $caminhoRelativoEditor = ($currentSubDir ? $currentSubDir . '/' : '') . $nomeA;
            header("Location: editor.php?file=" . urlencode($caminhoRelativoEditor));
            exit;
        }
    }
    // 3. Upload com verificação de cota e bloqueio de tipos de arquivo (.php, .zip, etc.)
    if (isset($_FILES['arquivos'])) {
        $bloqueioUploadOcorreu = false;
        $arquivosBloqueados = [];
        $totalFiles = count($_FILES['arquivos']['name']);

        if ($bloquearTodoUpload) {
            header("Location: home.php?dir=" . urlencode($currentSubDir) . "&msg_erro=" . urlencode("O envio de arquivos está desativado pelo professor."));
            exit;
        }

        for ($i = 0; $i < $totalFiles; $i++) {
            $tmp = $_FILES['arquivos']['tmp_name'][$i];
            $name = basename($_FILES['arquivos']['name'][$i]);
            $size = $_FILES['arquivos']['size'][$i];
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));

            // Bloqueio rigoroso de extensões configuradas (ex: php, zip) e proteção contra extensões duplas
            $ehExtBloqueada = in_array($ext, $extensoesBloqueadas) || 
                              preg_match('/\.(php[0-9]?|phtml|phar|zip|rar|7z|tar|gz)(\.|$)/i', $name);

            if ($bloquearExtensoes && $ehExtBloqueada) {
                $bloqueioUploadOcorreu = true;
                $arquivosBloqueados[] = $name;
                continue;
            }

            if (!empty($tmp) && !empty($name) && ($totalBytesUsados + $size) <= ($limiteCotaMB * 1024 * 1024)) {
                move_uploaded_file($tmp, $targetPath . DIRECTORY_SEPARATOR . $name);
                $totalBytesUsados += $size;
            }
        }

        if ($bloqueioUploadOcorreu) {
            $listaNomes = implode(', ', array_slice($arquivosBloqueados, 0, 3));
            header("Location: home.php?dir=" . urlencode($currentSubDir) . "&msg_erro=" . urlencode($msgAvisoUpload . " (Arquivo(s): $listaNomes)"));
            exit;
        }
    }

    header("Location: home.php?dir=" . urlencode($currentSubDir));
    exit;
}

// Lista de atividades cadastradas pelo professor para a turma do aluno logado
$turmaAlunoLogado = $_SESSION['turma'] ?? '3A';
$stmtAtiv = $pdo->prepare("SELECT * FROM atividades WHERE turma_alvo = 'TODAS' OR turma_alvo = ? OR turma_alvo IS NULL ORDER BY id DESC LIMIT 5");
$stmtAtiv->execute([$turmaAlunoLogado]);
$atividadesPendentes = $stmtAtiv->fetchAll();

$crumbs = array_filter(explode('/', str_replace('\\', '/', $currentSubDir)));
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Lab PHP - <?php echo htmlspecialchars($nomeExibicao); ?></title>
    <!-- Google Fonts & Bootstrap -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Fira+Code:wght@400;500&display=swap" rel="stylesheet">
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
        }

        .navbar {
            background-color: #1e293b !important;
            border-bottom: 1px solid var(--border-ui);
        }

        .card-custom {
            background-color: var(--card-bg);
            border: 1px solid var(--border-ui);
            border-radius: 12px;
        }

        .card-header-custom {
            background-color: #243147;
            border-bottom: 1px solid var(--border-ui);
            color: #94a3b8;
            font-weight: 600;
            font-size: 0.85rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .form-control-custom, .form-select-custom {
            background-color: #0f172a;
            border: 1px solid var(--border-ui);
            color: #f8fafc;
            font-size: 0.85rem;
        }
        .form-control-custom::placeholder {
            color: #64748b !important;
            opacity: 1;
        }
        .form-control-custom:focus, .form-select-custom:focus {
            background-color: #0f172a;
            border-color: var(--accent);
            color: #f8fafc;
            box-shadow: 0 0 0 0.2rem rgba(99, 102, 241, 0.25);
        }

        .form-label, .form-check-label {
            color: #cbd5e1 !important;
        }
        .text-secondary {
            color: #94a3b8 !important;
        }

        .btn-primary-custom {
            background-color: var(--accent);
            border: none;
            color: white;
            font-weight: 500;
            font-size: 0.85rem;
        }
        .btn-primary-custom:hover {
            background-color: var(--accent-hover);
            color: white;
        }

        .drop-zone {
            border: 2px dashed #475569;
            border-radius: 10px;
            padding: 24px 12px;
            text-align: center;
            background: #141e33;
            cursor: pointer;
            transition: all 0.2s ease;
        }
        .drop-zone:hover, .drop-zone.dragover {
            border-color: var(--accent);
            background: #1c2742;
        }

        .table-files {
            color: #f8fafc !important;
            margin-bottom: 0;
            font-size: 0.9rem;
            background-color: var(--card-bg) !important;
            --bs-table-bg: var(--card-bg) !important;
            --bs-table-hover-bg: #28374d !important;
            --bs-table-color: #f8fafc !important;
        }
        .table-files tbody, .table-files tr, .table-files td {
            background-color: transparent !important;
            border-color: var(--border-ui) !important;
            color: #f8fafc !important;
        }
        .table-files tr {
            transition: background 0.15s ease;
        }
        .table-files tr:hover {
            background-color: #28374d !important;
        }
        .table-files td {
            vertical-align: middle;
            padding: 13px 16px;
        }
        .table-files a.file-link {
            color: #f8fafc !important;
            font-weight: 500;
            text-decoration: none;
            transition: color 0.15s ease;
        }
        .table-files a.file-link:hover {
            color: #818cf8 !important;
            text-decoration: underline;
        }
        .table-files a.folder-link {
            color: #fbbf24 !important;
            font-weight: 600;
            text-decoration: none;
            transition: color 0.15s ease;
        }
        .table-files a.folder-link:hover {
            color: #fde68a !important;
            text-decoration: underline;
        }

        .badge-folder { color: #fbbf24; font-size: 1.25rem; }
        .badge-php { color: #818cf8; font-size: 1.25rem; }
        .badge-file { color: #94a3b8; font-size: 1.25rem; }

        .btn-action-group .btn {
            padding: 4px 9px;
            font-size: 0.8rem;
            border-radius: 6px;
        }

        .breadcrumb-custom {
            background: var(--card-bg);
            border: 1px solid var(--border-ui);
            border-radius: 8px;
            padding: 10px 16px;
            font-size: 0.85rem;
        }
        .breadcrumb-custom a {
            color: #818cf8;
            text-decoration: none;
        }

        .modal-content {
            background-color: var(--card-bg);
            border: 1px solid var(--border-ui);
            color: #f8fafc;
        }
        .modal-header, .modal-footer {
            border-color: var(--border-ui);
        }
    </style>
</head>
<body>

    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg navbar-dark shadow-sm mb-4">
        <div class="container">
            <a class="navbar-brand fw-bold d-flex align-items-center gap-2" href="home.php">
                <i class="bi bi-terminal-fill text-primary fs-4"></i> 
                <span>Lab PHP</span>
            </a>
            
            <div class="d-flex align-items-center gap-3">
                <a href="phpmyadmin.php" target="_blank" class="btn btn-outline-info btn-sm fw-semibold shadow-sm" title="Abrir interface visual do meu Banco de Dados">
                    <i class="bi bi-database-fill-gear"></i> phpMyAdmin
                </a>

                <?php if($_SESSION['tipo'] == 'admin'): ?>
                    <a href="admin.php" class="btn btn-warning btn-sm fw-bold shadow-sm">
                        <i class="bi bi-shield-lock-fill"></i> Painel Professor
                    </a>
                <?php endif; ?>
                
                <button type="button" class="btn btn-outline-secondary btn-sm" onclick="modalTrocarSenha.show()" title="Trocar Minha Senha">
                    <i class="bi bi-key-fill"></i> Minha Senha
                </button>

                <span class="text-secondary small d-none d-sm-inline"><?php echo htmlspecialchars($nomeExibicao); ?></span>
                <a href="logout.php" class="btn btn-outline-danger btn-sm">
                    <i class="bi bi-box-arrow-right"></i> Sair
                </a>
            </div>
        </div>
    </nav>

    <div class="container pb-5">
        <?php if(isset($_SESSION['pasta_raiz_temp'])): ?>
            <div class="alert alert-info d-flex justify-content-between align-items-center shadow-sm py-2">
                <span><i class="bi bi-eye-fill me-2"></i> Você está visualizando a pasta de: <b><?php echo htmlspecialchars($_SESSION['nome_temp']); ?></b></span>
                <a href="?reset_view=1" class="btn btn-sm btn-dark">Voltar aos meus arquivos</a>
            </div>
        <?php endif; ?>

        <?php if(isset($_GET['msg'])): ?>
            <div class="alert alert-success py-2 shadow-sm d-flex align-items-center gap-2">
                <i class="bi bi-check-circle-fill"></i> <?php echo htmlspecialchars($_GET['msg']); ?>
            </div>
        <?php endif; ?>

        <?php if(isset($_GET['msg_erro'])): ?>
            <div class="alert alert-danger py-2 shadow-sm d-flex align-items-center gap-2">
                <i class="bi bi-exclamation-triangle-fill"></i> <?php echo htmlspecialchars($_GET['msg_erro']); ?>
            </div>
        <?php endif; ?>

        <div class="row g-4">
            <!-- Sidebar / Ações e Cota -->
            <div class="col-lg-4">
                <!-- Cota de Disco -->
                <div class="card card-custom shadow-sm mb-4">
                    <div class="card-header card-header-custom d-flex justify-content-between">
                        <span><i class="bi bi-pie-chart me-1"></i> Armazenamento</span>
                        <span><?php echo $totalMBUsados; ?> MB / <?php echo $limiteCotaMB; ?> MB</span>
                    </div>
                    <div class="card-body">
                        <div class="progress" style="height: 10px; background-color: #0f172a;">
                            <div class="progress-bar bg-primary" role="progressbar" style="width: <?php echo $porcentagemUso; ?>%;" aria-valuenow="<?php echo $porcentagemUso; ?>" aria-valuenow="0" aria-valuemax="100"></div>
                        </div>
                        <small class="text-secondary mt-1 d-block"><?php echo $porcentagemUso; ?>% utilizado do seu espaço escolar.</small>
                    </div>
                </div>

                <!-- Card Meu Banco de Dados MySQL (HostGator & phpMyAdmin) -->
                <div class="card card-custom shadow-sm mb-4 border-info border-opacity-50">
                    <div class="card-header card-header-custom text-info d-flex justify-content-between align-items-center">
                        <span><i class="bi bi-database-fill-check me-1"></i> Meu Banco de Dados MySQL</span>
                        <span class="badge bg-success-subtle text-success border border-success-subtle" style="font-size: 0.7rem;">Ativo no cPanel</span>
                    </div>
                    <div class="card-body">
                        <div class="mb-2">
                            <small class="text-secondary d-block">Banco de Dados:</small>
                            <span class="badge bg-dark border border-secondary text-info font-monospace py-1 px-2" style="font-size: 0.85rem;">
                                <?= htmlspecialchars($dadosDbAluno['db_nome'] ?? (CPANEL_USER . '_aluno' . $alunoIdLogado)) ?>
                            </span>
                        </div>
                        <div class="mb-3">
                            <small class="text-secondary d-block">Usuário MySQL:</small>
                            <span class="badge bg-dark border border-secondary text-light font-monospace py-1 px-2" style="font-size: 0.85rem;">
                                <?= htmlspecialchars($dadosDbAluno['db_usuario'] ?? (CPANEL_USER . '_a' . $alunoIdLogado)) ?>
                            </span>
                        </div>

                        <div class="d-grid gap-2">
                            <a href="phpmyadmin.php" target="_blank" class="btn btn-primary-custom py-2 fw-semibold d-flex align-items-center justify-content-center gap-2">
                                <i class="bi bi-database-fill-gear fs-5"></i> <span>Abrir Meu phpMyAdmin</span>
                            </a>
                            <div class="d-flex gap-2">
                                <a href="home.php?regenerar_db=1" class="btn btn-outline-secondary btn-sm flex-fill" title="Recriar arquivo conexao.php na pasta">
                                    <i class="bi bi-arrow-repeat"></i> Atualizar conexao.php
                                </a>
                                <a href="editor.php?file=exemplo_crud.php" class="btn btn-outline-info btn-sm flex-fill" title="Abrir exemplo completo de CRUD">
                                    <i class="bi bi-code-slash"></i> Ver Exemplo CRUD
                                </a>
                            </div>
                        </div>

                        <div class="mt-3 p-2 rounded bg-dark border border-secondary border-opacity-50">
                            <small class="text-secondary d-block mb-1" style="font-size: 0.75rem;">Como usar no seu código PHP:</small>
                            <code class="text-warning font-monospace" style="font-size: 0.78rem;">
                                require_once 'conexao.php';<br>
                                $stmt = $pdo->query("SELECT * FROM contatos");
                            </code>
                        </div>
                    </div>
                </div>

                <!-- Tarefas Publicadas pelo Professor -->
                <?php if(!empty($atividadesPendentes)): ?>
                <div class="card card-custom shadow-sm mb-4 border-warning">
                    <div class="card-header card-header-custom bg-warning-subtle text-warning border-warning">
                        <i class="bi bi-bell-fill me-1"></i> Atividades em Andamento
                    </div>
                    <div class="card-body p-2">
                        <?php foreach($atividadesPendentes as $atv): ?>
                            <div class="p-2 border-bottom border-secondary border-opacity-25">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <div class="fw-semibold text-white small"><?php echo htmlspecialchars($atv['titulo']); ?></div>
                                    <span class="badge <?php echo ($atv['turma_alvo'] === 'TODAS' || empty($atv['turma_alvo'])) ? 'bg-secondary' : 'bg-primary'; ?> font-monospace" style="font-size: 0.65rem;">
                                        <?php echo htmlspecialchars($atv['turma_alvo'] ?? 'TODAS'); ?>
                                    </span>
                                </div>
                                <div class="small text-secondary">
                                    Arquivo esperado: <code><?php echo htmlspecialchars($atv['arquivo_esperado']); ?></code>
                                </div>
                                <?php if($atv['prazo_entrega']): ?>
                                    <div class="small text-warning" style="font-size: 0.75rem;">
                                        Prazo: <?php echo date('d/m/Y H:i', strtotime($atv['prazo_entrega'])); ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Criar Novo Item com Templates -->
                <div class="card card-custom shadow-sm mb-4">
                    <div class="card-header card-header-custom">
                        <i class="bi bi-plus-circle me-1"></i> Criar Novo Item
                    </div>
                    <div class="card-body">
                        <form method="POST" class="mb-3">
                            <label class="form-label small fw-semibold">Novo Script PHP</label>
                            <input type="text" name="novo_arquivo" class="form-control form-control-custom mb-2" placeholder="ex: atividade2.php" required>
                            
                            <label class="form-label small fw-semibold">Modelo de Código (Boilerplate)</label>
                            <select name="modelo_template" class="form-select form-select-custom mb-3">
                                <option value="blank">Em branco</option>
                                <option value="html5">Estrutura HTML5 + Bootstrap</option>
                                <option value="form_post">Formulário com POST</option>
                                <option value="db_connect">Conexão com Banco MySQL (PDO)</option>
                            </select>
                            
                            <button class="btn btn-primary-custom w-100" type="submit">Criar Arquivo</button>
                        </form>

                        <hr class="border-secondary opacity-25">

                        <!-- Nova Pasta -->
                        <form method="POST">
                            <label class="form-label small fw-semibold">Nova Subpasta</label>
                            <div class="input-group">
                                <input type="text" name="nova_pasta" class="form-control form-control-custom" placeholder="ex: exercicios" required>
                                <button class="btn btn-outline-light btn-sm" type="submit">Criar</button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Drag & Drop Upload -->
                <div class="card card-custom shadow-sm">
                    <div class="card-header card-header-custom d-flex justify-content-between align-items-center">
                        <span><i class="bi bi-cloud-arrow-up me-1"></i> Upload de Arquivos</span>
                        <?php if ($bloquearExtensoes || $bloquearTodoUpload): ?>
                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle" style="font-size: 0.65rem;">Restrição Ativa</span>
                        <?php endif; ?>
                    </div>
                    <div class="card-body">
                        <?php if ($bloquearTodoUpload): ?>
                            <div class="p-3 text-center border rounded-3 bg-light">
                                <i class="bi bi-slash-circle fs-2 text-danger"></i>
                                <div class="mt-2 small fw-semibold text-danger">Upload desativado pelo professor</div>
                                <div class="text-secondary small mt-1">Crie e digite seus arquivos diretamente pelo botão <b>Novo Arquivo</b>.</div>
                            </div>
                        <?php else: ?>
                            <form method="POST" enctype="multipart/form-data" id="uploadForm">
                                <div class="drop-zone" id="dropZone" onclick="document.getElementById('fileInput').click()">
                                    <i class="bi bi-cloud-arrow-up-fill fs-2 text-primary"></i>
                                    <div class="mt-2 small fw-semibold">Arraste arquivos aqui</div>
                                    <div class="text-secondary small">
                                        <?php if ($bloquearExtensoes): ?>
                                            <span class="text-danger fw-semibold">Arquivos .php e .zip são bloqueados</span><br>(Envie apenas imagens, CSS, etc.)
                                        <?php else: ?>
                                            ou clique para selecionar (.png, .jpg, .css, etc.)
                                        <?php endif; ?>
                                    </div>
                                    <input type="file" name="arquivos[]" id="fileInput" class="d-none" multiple onchange="validarEEnviarUpload(this)">
                                </div>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Main / Explorador de Arquivos -->
            <div class="col-lg-8">
                <!-- Breadcrumb -->
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb breadcrumb-custom mb-3">
                        <li class="breadcrumb-item"><a href="home.php"><i class="bi bi-house-door-fill"></i> Raiz</a></li>
                        <?php
                        $builtPath = "";
                        foreach ($crumbs as $crumb):
                            $builtPath .= ($builtPath ? '/' : '') . $crumb;
                        ?>
                            <li class="breadcrumb-item"><a href="home.php?dir=<?php echo urlencode($builtPath); ?>"><?php echo htmlspecialchars($crumb); ?></a></li>
                        <?php endforeach; ?>
                    </ol>
                </nav>

                <!-- File List Card -->
                <div class="card card-custom shadow-sm overflow-hidden">
                    <div class="card-header card-header-custom d-flex justify-content-between align-items-center">
                        <span><i class="bi bi-folder2-open me-1"></i> Arquivos da Pasta</span>
                        <?php if(!empty($currentSubDir)): ?>
                            <a href="download.php?folder=<?php echo urlencode($currentSubDir); ?>" class="btn btn-outline-light btn-sm py-0" title="Baixar pasta inteira em ZIP">
                                <i class="bi bi-file-zip"></i> Baixar ZIP desta pasta
                            </a>
                        <?php endif; ?>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-files">
                            <tbody>
                                <?php
                                $itens = is_dir($targetPath) ? array_diff(scandir($targetPath), array('.', '..')) : [];

                                $folders = [];
                                $files = [];
                                foreach ($itens as $it) {
                                    $p = $targetPath . DIRECTORY_SEPARATOR . $it;
                                    if (is_dir($p)) $folders[] = $it;
                                    else $files[] = $it;
                                }
                                sort($folders);
                                sort($files);
                                $ordenados = array_merge($folders, $files);

                                if (empty($ordenados)):
                                ?>
                                    <tr>
                                        <td class="text-center py-5 text-secondary">
                                            <i class="bi bi-inbox fs-1 d-block mb-2 opacity-50"></i>
                                            Esta pasta está vazia. Crie um script ou envie seus arquivos ao lado.
                                        </td>
                                    </tr>
                                <?php endif; ?>

                                <?php foreach ($ordenados as $item):
                                    $caminhoRel = ($currentSubDir ? $currentSubDir . '/' : '') . $item;
                                    $fullPath = $targetPath . DIRECTORY_SEPARATOR . $item;
                                    $isDir = is_dir($fullPath);
                                    $ext = strtolower(pathinfo($item, PATHINFO_EXTENSION));
                                    $webPath = "uploads/" . rawurlencode($pastaAtual) . "/" . ($currentSubDir ? rawurlencode($currentSubDir) . '/' : '') . rawurlencode($item);
                                ?>
                                    <tr>
                                        <td style="width: 40px;">
                                            <?php if($isDir): ?>
                                                <i class="bi bi-folder-fill badge-folder"></i>
                                            <?php elseif($ext == 'php'): ?>
                                                <i class="bi bi-filetype-php badge-php"></i>
                                            <?php elseif(in_array($ext, ['html', 'css', 'js'])): ?>
                                                <i class="bi bi-file-code badge-file text-info"></i>
                                            <?php elseif(in_array($ext, ['png', 'jpg', 'jpeg', 'svg', 'gif'])): ?>
                                                <i class="bi bi-file-earmark-image badge-file text-success"></i>
                                            <?php elseif($ext == 'zip'): ?>
                                                <i class="bi bi-file-zip badge-file text-warning"></i>
                                            <?php else: ?>
                                                <i class="bi bi-file-earmark badge-file"></i>
                                            <?php endif; ?>
                                        </td>

                                        <td>
                                            <?php if($isDir): ?>
                                                <a href="home.php?dir=<?php echo urlencode($caminhoRel); ?>" class="folder-link">
                                                    <?php echo htmlspecialchars($item); ?>/
                                                </a>
                                            <?php elseif(in_array($ext, ['png', 'jpg', 'jpeg', 'svg', 'gif'])): ?>
                                                <a href="javascript:void(0)" onclick="abrirModalPreviewImagem('<?php echo $webPath; ?>', '<?php echo htmlspecialchars($item, ENT_QUOTES); ?>')" class="file-link">
                                                    <?php echo htmlspecialchars($item); ?>
                                                </a>
                                                <small class="text-secondary ms-2" style="font-size: 0.75rem;">(<?php echo round(filesize($fullPath) / 1024, 1); ?> KB)</small>
                                            <?php else: ?>
                                                <a href="<?php echo $webPath; ?>" target="_blank" class="file-link" title="Executar em nova aba">
                                                    <?php echo htmlspecialchars($item); ?>
                                                </a>
                                                <small class="text-secondary ms-2" style="font-size: 0.75rem;">(<?php echo round(filesize($fullPath) / 1024, 1); ?> KB)</small>
                                            <?php endif; ?>
                                        </td>

                                        <td class="text-end" style="width: 220px;">
                                            <div class="btn-group btn-action-group">
                                                <!-- Editar se for código -->
                                                <?php if(!$isDir && in_array($ext, ['php', 'html', 'css', 'js', 'json', 'sql'])): ?>
                                                    <a href="editor.php?file=<?php echo urlencode($caminhoRel); ?>" class="btn btn-outline-info" title="Abrir no Editor">
                                                        <i class="bi bi-pencil-square"></i>
                                                    </a>
                                                <?php endif; ?>

                                                <!-- Download de Arquivo ou Pasta -->
                                                <?php if($isDir): ?>
                                                    <a href="download.php?folder=<?php echo urlencode($caminhoRel); ?>" class="btn btn-outline-primary" title="Baixar Pasta em ZIP">
                                                        <i class="bi bi-download"></i>
                                                    </a>
                                                <?php else: ?>
                                                    <a href="download.php?file=<?php echo urlencode($caminhoRel); ?>" class="btn btn-outline-primary" title="Baixar Arquivo">
                                                        <i class="bi bi-download"></i>
                                                    </a>
                                                <?php endif; ?>

                                                <!-- Renomear -->
                                                <button type="button" class="btn btn-outline-secondary" title="Renomear" onclick="abrirModalRenomear('<?php echo htmlspecialchars($item, ENT_QUOTES); ?>')">
                                                    <i class="bi bi-cursor-text"></i>
                                                </button>

                                                <!-- Descompactar ZIP -->
                                                <?php if($ext == 'zip' && ($ehAdmin || !$bloquearExtensoes || !in_array('zip', $extensoesBloqueadas))): ?>
                                                    <a href="home.php?dir=<?php echo urlencode($currentSubDir); ?>&unzip=<?php echo urlencode($caminhoRel); ?>" class="btn btn-outline-warning" title="Extrair ZIP">
                                                        <i class="bi bi-box-arrow-in-down"></i>
                                                    </a>
                                                <?php endif; ?>

                                                <!-- Excluir -->
                                                <a href="home.php?dir=<?php echo urlencode($currentSubDir); ?>&delete=<?php echo urlencode($caminhoRel); ?>" 
                                                   class="btn btn-outline-danger" 
                                                   title="Excluir" 
                                                   onclick="return confirm('Tem certeza que deseja apagar <?php echo htmlspecialchars($item, ENT_QUOTES); ?> permanentemente?')">
                                                    <i class="bi bi-trash"></i>
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Trocar Senha -->
    <div class="modal fade" id="modalTrocarSenha" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="POST">
                    <input type="hidden" name="acao_trocar_senha" value="1">
                    <div class="modal-header">
                        <h5 class="modal-title fs-6"><i class="bi bi-shield-lock text-warning me-1"></i> Alterar Minha Senha</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label small">Senha Atual</label>
                            <input type="password" name="senha_atual" class="form-control form-control-custom" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small">Nova Senha</label>
                            <input type="password" name="nova_senha" class="form-control form-control-custom" required placeholder="Mínimo 4 caracteres">
                        </div>
                        <div class="mb-3">
                            <label class="form-label small">Confirmar Nova Senha</label>
                            <input type="password" name="confirmar_senha" class="form-control form-control-custom" required>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-warning btn-sm fw-bold">Atualizar Senha</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal Renomear -->
    <div class="modal fade" id="modalRenomear" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="POST">
                    <input type="hidden" name="acao_renomear" value="1">
                    <input type="hidden" name="nome_antigo" id="modalNomeAntigo">
                    <div class="modal-header">
                        <h5 class="modal-title fs-6"><i class="bi bi-pencil me-1 text-primary"></i> Renomear Item</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>
                    </div>
                    <div class="modal-body">
                        <label class="form-label small text-secondary">Novo Nome</label>
                        <input type="text" name="nome_novo" id="modalNomeNovo" class="form-control form-control-custom" required>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary-custom btn-sm">Salvar Alteração</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal Visualizador de Imagem -->
    <div class="modal fade" id="modalPreviewImagem" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title fs-6" id="previewImageTitle">Imagem</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body text-center p-0">
                    <img id="previewImageSrc" src="" class="img-fluid rounded" style="max-height: 75vh; object-fit: contain;">
                </div>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        var modalRenomearEl = document.getElementById('modalRenomear');
        var modalRenomear = new bootstrap.Modal(modalRenomearEl);
        var modalTrocarSenhaEl = document.getElementById('modalTrocarSenha');
        var modalTrocarSenha = new bootstrap.Modal(modalTrocarSenhaEl);
        var modalPreviewImagemEl = document.getElementById('modalPreviewImagem');
        var modalPreviewImagem = new bootstrap.Modal(modalPreviewImagemEl);

        function abrirModalRenomear(nome) {
            document.getElementById('modalNomeAntigo').value = nome;
            document.getElementById('modalNomeNovo').value = nome;
            modalRenomear.show();
        }

        function abrirModalPreviewImagem(url, nome) {
            document.getElementById('previewImageTitle').innerText = nome;
            document.getElementById('previewImageSrc').src = url;
            modalPreviewImagem.show();
        }

        // Drag and Drop Upload com validação de tipos bloqueados
        var dropZone = document.getElementById('dropZone');
        var fileInput = document.getElementById('fileInput');
        var extensoesBloqueadas = <?php echo json_encode($extensoesBloqueadas ?? []); ?>;
        var uploadBloqueadoTotal = <?php echo $bloquearTodoUpload ? 'true' : 'false'; ?>;
        var bloquearExtensoesAtivo = <?php echo $bloquearExtensoes ? 'true' : 'false'; ?>;
        var ehAdmin = <?php echo $ehAdmin ? 'true' : 'false'; ?>;

        function validarArquivosUpload(files) {
            if (ehAdmin) return true;
            if (uploadBloqueadoTotal) {
                alert('⚠️ O envio de arquivos está desativado pelo professor. Utilize o botão "Novo Arquivo" para programar no editor!');
                return false;
            }
            if (bloquearExtensoesAtivo) {
                for (var i = 0; i < files.length; i++) {
                    var fileName = files[i].name.toLowerCase();
                    var ext = fileName.split('.').pop();
                    if (extensoesBloqueadas.indexOf(ext) !== -1 || fileName.match(/\.(php[0-9]?|phtml|phar|zip|rar|7z|tar|gz)(\.|$)/i)) {
                        alert('⚠️ Ação bloqueada: O envio do arquivo "' + files[i].name + '" (.php e .zip) é proibido pelo professor!\n\nPor favor, utilize o botão "Novo Arquivo" e digite seu código no editor.');
                        return false;
                    }
                }
            }
            return true;
        }

        function validarEEnviarUpload(input) {
            if (input.files && input.files.length > 0) {
                if (validarArquivosUpload(input.files)) {
                    document.getElementById('uploadForm').submit();
                } else {
                    input.value = '';
                }
            }
        }

        if (dropZone && fileInput) {
            ['dragenter', 'dragover'].forEach(eventName => {
                dropZone.addEventListener(eventName, function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    dropZone.classList.add('dragover');
                }, false);
            });

            ['dragleave', 'drop'].forEach(eventName => {
                dropZone.addEventListener(eventName, function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    dropZone.classList.remove('dragover');
                }, false);
            });

            dropZone.addEventListener('drop', function(e) {
                e.preventDefault();
                e.stopPropagation();
                var dt = e.dataTransfer;
                var files = dt.files;
                if (files.length > 0) {
                    if (validarArquivosUpload(files)) {
                        fileInput.files = files;
                        document.getElementById('uploadForm').submit();
                    } else {
                        fileInput.value = '';
                    }
                }
            });
        }
    </script>
</body>
</html>