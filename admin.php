<?php
require 'config.php';
verificarAdmin();

$msg = "";
$msgTipo = "success";
$resultados_correcao = [];
$resultados_plagio = [];

// --- 0. LÓGICA: TRAVA ANTI-COLAR E CONTROLE DE UPLOAD (SEGURANÇA) ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['salvar_trava_colar'])) {
    $bloquear = isset($_POST['bloquear_colar']) ? '1' : '0';
    $msgPadrao = '⚠️ Ação bloqueada: Não é permitido colar conteúdo nesta atividade. Por favor, digite o código manualmente!';
    $msgCustom = !empty(trim($_POST['msg_bloqueio_colar'])) ? trim($_POST['msg_bloqueio_colar']) : $msgPadrao;
    
    $bloquearUpload = isset($_POST['bloquear_upload_extensoes']) ? '1' : '0';
    $extensoesBloqueadas = trim($_POST['extensoes_bloqueadas_upload'] ?? 'php, zip, phtml, php3, php4, php5, phar, rar, 7z, tar, gz, js, html, htm');
    $msgUploadPadrao = '⚠️ Upload bloqueado: O envio de arquivos de código ou compactados (.php, .zip, etc.) é proibido pelo professor. Digite o código no editor!';
    $msgUploadCustom = !empty(trim($_POST['msg_bloqueio_upload'])) ? trim($_POST['msg_bloqueio_upload']) : $msgUploadPadrao;
    $bloquearTodoUpload = isset($_POST['bloquear_todo_upload']) ? '1' : '0';

    salvarConfig('bloquear_colar', $bloquear);
    salvarConfig('msg_bloqueio_colar', $msgCustom);
    salvarConfig('bloquear_upload_extensoes', $bloquearUpload);
    salvarConfig('extensoes_bloqueadas_upload', $extensoesBloqueadas);
    salvarConfig('msg_bloqueio_upload', $msgUploadCustom);
    salvarConfig('bloquear_todo_upload', $bloquearTodoUpload);
    
    $statusTxt = ($bloquear === '1') ? 'ativada' : 'desativada';
    $statusUpTxt = ($bloquearUpload === '1' || $bloquearTodoUpload === '1') ? 'ativado' : 'desativado';
    $msg = "Configurações atualizadas: Trava anti-colar <b>$statusTxt</b> e bloqueio de envio de arquivos (.zip, .php) <b>$statusUpTxt</b>!";
}

$cfgBloquearColar = (obterConfig('bloquear_colar', '0') === '1');
$cfgMsgBloqueio = obterConfig('msg_bloqueio_colar', '⚠️ Ação bloqueada: Não é permitido colar conteúdo nesta atividade. Por favor, digite o código manualmente!');

// Configurações de Bloqueio de Upload
$cfgBloquearUpload = (obterConfig('bloquear_upload_extensoes', '1') === '1');
$cfgExtensoesBloqueadas = obterConfig('extensoes_bloqueadas_upload', 'php, zip, phtml, php3, php4, php5, phar, rar, 7z, tar, gz, js, html, htm');
$cfgMsgBloqueioUpload = obterConfig('msg_bloqueio_upload', '⚠️ Upload bloqueado: O envio de arquivos de código ou compactados (.php, .zip, etc.) é proibido pelo professor. Digite o código no editor!');
$cfgBloquearTodoUpload = (obterConfig('bloquear_todo_upload', '0') === '1');

// --- 1. LÓGICA: CRIAR NOVA ATIVIDADE OFICIAL ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['criar_atividade'])) {
    $titulo = trim($_POST['titulo']);
    $desc = trim($_POST['descricao']);
    $arq = trim($_POST['arquivo_esperado']);
    $prazo = !empty($_POST['prazo_entrega']) ? $_POST['prazo_entrega'] : null;
    $turmaAlvo = !empty($_POST['turma_alvo']) ? trim($_POST['turma_alvo']) : 'TODAS';

    if (!empty($titulo) && !empty($arq)) {
        $stmt = $pdo->prepare("INSERT INTO atividades (titulo, descricao, arquivo_esperado, prazo_entrega, turma_alvo) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$titulo, $desc, $arq, $prazo, $turmaAlvo]);
        $msg = "Atividade <b>" . htmlspecialchars($titulo) . "</b> cadastrada com sucesso para a turma <b>" . htmlspecialchars($turmaAlvo) . "</b>!";
    }
}

// --- 2. LÓGICA: EXCLUIR ATIVIDADE ---
if (isset($_GET['excluir_atividade'])) {
    $delId = (int)$_GET['excluir_atividade'];
    $stmt = $pdo->prepare("DELETE FROM atividades WHERE id = ?");
    $stmt->execute([$delId]);
    header("Location: admin.php?msg=" . urlencode("Atividade excluída com sucesso!"));
    exit;
}

// --- 3. LÓGICA: RESETAR SENHA DO ALUNO ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['reset_senha_id'])) {
    $alunoId = (int)$_POST['reset_senha_id'];
    $novaSenha = trim($_POST['nova_senha']);
    if (!empty($novaSenha)) {
        $hash = password_hash($novaSenha, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("UPDATE usuarios SET senha = ? WHERE id = ? AND tipo = 'aluno'");
        if ($stmt->execute([$hash, $alunoId])) {
            $msg = "Senha do aluno atualizada para: <b>" . htmlspecialchars($novaSenha) . "</b>";
        }
    }
}

// --- 4. LÓGICA: CADASTRO EM LOTE ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['lote_usuarios'])) {
    $linhas = explode("\n", $_POST['lote_usuarios']);
    $turmaPadraoLote = !empty($_POST['turma_lote']) ? trim($_POST['turma_lote']) : '3A';
    $cadastrados = 0;
    foreach ($linhas as $linha) {
        $dados = explode(",", $linha);
        if (count($dados) >= 2) {
            $nome = trim($dados[0]);
            $email = trim($dados[1]);
            $turma = (isset($dados[2]) && !empty(trim($dados[2]))) ? trim($dados[2]) : $turmaPadraoLote;
            $senhaPadrao = password_hash("123456", PASSWORD_DEFAULT);
            $pasta = preg_replace('/[^a-z0-9]/', '', strtolower($nome)) . "_" . uniqid();

            $stmt = $pdo->prepare("INSERT IGNORE INTO usuarios (nome, email, senha, pasta_raiz, tipo, turma) VALUES (?, ?, ?, ?, 'aluno', ?)");
            if ($stmt->execute([$nome, $email, $senhaPadrao, $pasta, $turma])) {
                if ($stmt->rowCount() > 0) {
                    if (!is_dir("uploads/" . $pasta)) mkdir("uploads/" . $pasta, 0777, true);
                    $cadastrados++;
                }
            }
        }
    }
    $msg = "Sucesso: $cadastrados novos alunos cadastrados na turma $turmaPadraoLote!";
}

// --- 5. LÓGICA: DETECTOR DE SIMILARIDADE / PLÁGIO ENTRE ALUNOS ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['verificar_plagio'])) {
    $arquivoAlvoPlagio = trim($_POST['nome_arquivo_plagio']);
    $limiar = (int)$_POST['limiar_similaridade']; // Ex: 75%
    $todosAlunos = $pdo->query("SELECT id, nome, pasta_raiz FROM usuarios WHERE tipo = 'aluno' ORDER BY nome ASC")->fetchAll();

    $codigos = [];
    foreach ($todosAlunos as $al) {
        $dir = "uploads/" . $al['pasta_raiz'];
        if (is_dir($dir)) {
            $iter = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir));
            foreach ($iter as $f) {
                if ($f->isFile() && $f->getFilename() === $arquivoAlvoPlagio) {
                    $raw = file_get_contents($f->getRealPath());
                    $clean = preg_replace('!/\*.*?\*/!s', '', $raw);
                    $clean = preg_replace('/\/\/.*$/m', '', $clean);
                    $clean = preg_replace('/\s+/', ' ', trim($clean));
                    if (!empty($clean)) {
                        $codigos[] = ['nome' => $al['nome'], 'codigo' => $clean];
                    }
                    break;
                }
            }
        }
    }

    $totalCod = count($codigos);
    for ($i = 0; $i < $totalCod; $i++) {
        for ($j = $i + 1; $j < $totalCod; $j++) {
            similar_text($codigos[$i]['codigo'], $codigos[$j]['codigo'], $percent);
            if ($percent >= $limiar) {
                $resultados_plagio[] = [
                    'aluno1' => $codigos[$i]['nome'],
                    'aluno2' => $codigos[$j]['nome'],
                    'similaridade' => round($percent, 1)
                ];
            }
        }
    }
}

// --- 6. LÓGICA: FERRAMENTA DE CORREÇÃO DINÂMICA ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['corrigir'])) {
    $arquivoAlvo = trim($_POST['nome_arquivo']);
    
    $chkVars = isset($_POST['chk_vars']);
    $chkFuncs = isset($_POST['chk_funcs']);
    $chkIfs = isset($_POST['chk_ifs']);

    $minVars = (int)$_POST['min_vars'];
    $minFuncs = (int)$_POST['min_funcs'];
    $minIfs = (int)$_POST['min_ifs'];

    $todosAlunos = $pdo->query("SELECT id, nome, email, pasta_raiz FROM usuarios WHERE tipo = 'aluno' ORDER BY nome ASC")->fetchAll();

    foreach ($todosAlunos as $u) {
        $diretorioAluno = "uploads/" . $u['pasta_raiz'];
        $status = "<span class='badge bg-danger'>Não encontrado</span>";
        $statusRaw = "Nao encontrado";
        $resVars = 0; $resFuncs = 0; $resIfs = 0;
        $caminhoEncontrado = "";

        if (is_dir($diretorioAluno)) {
            $arquivos = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($diretorioAluno));
            foreach ($arquivos as $file) {
                if ($file->isFile() && $file->getFilename() == $arquivoAlvo) {
                    $caminhoEncontrado = str_replace($diretorioAluno, '', $file->getRealPath());
                    $conteudo = file_get_contents($file->getRealPath());
                    
                    if($chkVars) {
                        preg_match_all('/\$[a-zA-Z_\x7f-\xff][a-zA-Z0-9_\x7f-\xff]*/', $conteudo, $m);
                        $resVars = count(array_unique($m[0]));
                    }
                    if($chkFuncs) {
                        preg_match_all('/function\s+\w+\s*\(/i', $conteudo, $m);
                        $resFuncs = count($m[0]);
                    }
                    if($chkIfs) {
                        preg_match_all('/if\s*\(/i', $conteudo, $m);
                        $resIfs = count($m[0]);
                    }

                    $valido = true;
                    if($chkVars && $resVars < $minVars) $valido = false;
                    if($chkFuncs && $resFuncs < $minFuncs) $valido = false;
                    if($chkIfs && $resIfs < $minIfs) $valido = false;

                    $status = $valido ? "<span class='badge bg-success'>Aprovado</span>" : "<span class='badge bg-warning text-dark'>Incompleto</span>";
                    $statusRaw = $valido ? "Aprovado" : "Incompleto";
                    break; 
                }
            }
        }

        $resultados_correcao[] = [
            'nome' => $u['nome'],
            'email' => $u['email'],
            'status' => $status,
            'status_raw' => $statusRaw,
            'vars' => $resVars,
            'funcs' => $resFuncs,
            'ifs' => $resIfs,
            'local' => $caminhoEncontrado
        ];
    }
}

// Exportação CSV do relatório
if (isset($_GET['export_csv']) && !empty($_SESSION['ultimo_relatorio'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="relatorio_atividades_' . date('Y-m-d_H-i') . '.csv"');
    $output = fopen('php://output', 'w');
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
    fputcsv($output, ['Aluno', 'Email', 'Status', 'Variaveis', 'Funcoes', 'Condicionais', 'Localizacao']);
    foreach ($_SESSION['ultimo_relatorio'] as $row) {
        fputcsv($output, [
            $row['nome'],
            $row['email'],
            $row['status_raw'],
            $row['vars'],
            $row['funcs'],
            $row['ifs'],
            $row['local']
        ]);
    }
    fclose($output);
    exit;
}

// --- 5. LÓGICA: PROVISIONAMENTO DE BANCO DE DADOS cPanel EM LOTE ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['provisionar_todos_bancos'])) {
    $stmtAl = $pdo->query("SELECT id, nome, db_nome, pasta_raiz FROM usuarios WHERE tipo = 'aluno'");
    $alunosParaProv = $stmtAl->fetchAll();
    $sucessos = 0;
    foreach ($alunosParaProv as $al) {
        if (empty($al['db_nome'])) {
            $res = provisionarBancoAlunoCpanel($al['id']);
            if ($res['success']) {
                if (!empty($al['pasta_raiz'])) {
                    gerarArquivosBancoAluno("uploads/" . $al['pasta_raiz'], $al['id'], $al['nome']);
                }
                $sucessos++;
            }
        }
    }
    $msg = "Provisionamento cPanel concluído! <b>{$sucessos}</b> novo(s) banco(s) de dados MySQL individual(is) criado(s).";
}

// Provisionamento individual de aluno via GET
if (isset($_GET['provisionar_aluno'])) {
    $alId = intval($_GET['provisionar_aluno']);
    $res = provisionarBancoAlunoCpanel($alId);
    if ($res['success']) {
        $uInfo = $pdo->query("SELECT nome, pasta_raiz FROM usuarios WHERE id = $alId")->fetch();
        if ($uInfo && !empty($uInfo['pasta_raiz'])) {
            gerarArquivosBancoAluno("uploads/" . $uInfo['pasta_raiz'], $alId, $uInfo['nome']);
        }
        $msg = "Banco de dados criado com sucesso no cPanel: <b>{$res['db_nome']}</b> (Usuário: <b>{$res['db_usuario']}</b>)";
    } else {
        $msg = "Erro ao provisionar banco no cPanel: " . htmlspecialchars($res['msg'] ?? 'Erro cPanel');
    }
}

if (!empty($resultados_correcao)) {
    $_SESSION['ultimo_relatorio'] = $resultados_correcao;
}

$listaUsuarios = $pdo->query("SELECT * FROM usuarios WHERE tipo = 'aluno' ORDER BY nome ASC")->fetchAll();
try {
    $atividadesCadastradas = $pdo->query("SELECT * FROM atividades ORDER BY id DESC")->fetchAll();
} catch (Exception $e) {
    $atividadesCadastradas = [];
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Painel do Professor - Lab PHP</title>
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
            font-size: 0.82rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .form-control-custom {
            background-color: #0f172a;
            border: 1px solid var(--border-ui);
            color: #f8fafc;
            font-size: 0.85rem;
        }
        .form-control-custom::placeholder {
            color: #64748b !important;
            opacity: 1;
        }
        .form-control-custom:focus {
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
        code {
            color: #38bdf8 !important;
            background: #0f172a;
            padding: 2px 6px;
            border-radius: 4px;
        }

        .table-custom {
            color: #f8fafc !important;
            margin-bottom: 0;
            font-size: 0.88rem;
            background-color: var(--card-bg) !important;
            --bs-table-bg: var(--card-bg) !important;
            --bs-table-hover-bg: #28374d !important;
            --bs-table-color: #f8fafc !important;
        }
        .table-custom tbody, .table-custom tr, .table-custom td, .table-custom th {
            background-color: transparent !important;
            border-color: var(--border-ui) !important;
            color: #f8fafc !important;
        }
        .table-custom tr {
            border-color: var(--border-ui);
            transition: background 0.15s ease;
        }
        .table-custom tr:hover {
            background-color: #28374d !important;
        }
        .table-custom td, .table-custom th {
            vertical-align: middle;
            padding: 10px 14px;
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

    <!-- Topbar -->
    <nav class="navbar navbar-dark shadow-sm mb-4">
        <div class="container">
            <a class="navbar-brand fw-bold d-flex align-items-center gap-2" href="admin.php">
                <i class="bi bi-shield-lock-fill text-warning fs-5"></i>
                <span>Painel do Professor</span>
            </a>
            <div class="d-flex align-items-center gap-2">
                <a href="auditor.php" class="btn btn-warning btn-sm fw-bold text-dark">
                    <i class="bi bi-robot me-1"></i> Auditor IA Mobile
                </a>
                <a href="home.php" class="btn btn-primary btn-sm fw-semibold">
                    <i class="bi bi-terminal-fill me-1"></i> Meu Laboratório
                </a>
                <a href="logout.php" class="btn btn-outline-danger btn-sm">Sair</a>
            </div>
        </div>
    </nav>

    <div class="container pb-5">
        <?php if(!empty($msg)): ?>
            <div class="alert alert-success py-2 shadow-sm d-flex align-items-center gap-2 mb-4">
                <i class="bi bi-check-circle-fill"></i> <div><?php echo $msg; ?></div>
            </div>
        <?php endif; ?>

        <div class="row g-4">
            <!-- Sidebar: Ações do Professor -->
            <div class="col-lg-4">

                <!-- 0. Trava Anti-Colar e Bloqueio de Arquivos (Anti-Plágio) -->
                <div class="card card-custom shadow-sm mb-4 border-danger border-opacity-50">
                    <div class="card-header card-header-custom text-danger d-flex align-items-center justify-content-between">
                        <span class="d-flex align-items-center gap-2">
                            <i class="bi bi-shield-slash-fill fs-6"></i> Travas de Segurança (Anti-Plágio)
                        </span>
                        <div class="d-flex gap-1">
                            <?php if ($cfgBloquearColar): ?>
                                <span class="badge bg-danger" style="font-size: 0.68rem;">Anti-Colar ON</span>
                            <?php endif; ?>
                            <?php if ($cfgBloquearUpload || $cfgBloquearTodoUpload): ?>
                                <span class="badge bg-warning text-dark" style="font-size: 0.68rem;">Bloqueio Upload ON</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="card-body">
                        <form method="POST">
                            <input type="hidden" name="salvar_trava_colar" value="1">
                            
                            <!-- 1. Digitação no Editor -->
                            <h6 class="fw-bold text-danger border-bottom pb-1 mb-2 d-flex align-items-center gap-1" style="font-size: 0.85rem;">
                                <i class="bi bi-keyboard"></i> 1. Digitação no Editor
                            </h6>
                            <div class="form-check form-switch mb-2">
                                <input class="form-check-input" type="checkbox" name="bloquear_colar" id="checkBloquearColar" value="1" <?php echo $cfgBloquearColar ? 'checked' : ''; ?>>
                                <label class="form-check-label small fw-semibold" for="checkBloquearColar">
                                    Bloquear Colagem de Código
                                </label>
                                <div class="form-text text-secondary" style="font-size: 0.74rem;">
                                    Impede que os alunos colem códigos (Ctrl+V ou botão direito) no editor.
                                </div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label small fw-semibold mb-1" style="font-size: 0.78rem;">Mensagem ao tentar colar:</label>
                                <textarea name="msg_bloqueio_colar" class="form-control form-control-custom" rows="2" style="font-size: 0.78rem;" placeholder="Digite o aviso para os alunos..."><?php echo htmlspecialchars($cfgMsgBloqueio); ?></textarea>
                            </div>

                            <!-- 2. Bloqueio de Envio de Arquivos (Upload) -->
                            <h6 class="fw-bold text-danger border-bottom pb-1 mb-2 mt-3 d-flex align-items-center gap-1" style="font-size: 0.85rem;">
                                <i class="bi bi-cloud-slash"></i> 2. Bloqueio de Envio de Arquivos (Upload)
                            </h6>
                            
                            <div class="form-check form-switch mb-2">
                                <input class="form-check-input" type="checkbox" name="bloquear_upload_extensoes" id="checkBloquearUpload" value="1" <?php echo $cfgBloquearUpload ? 'checked' : ''; ?>>
                                <label class="form-check-label small fw-semibold" for="checkBloquearUpload">
                                    Bloquear Envio por Tipo de Arquivo (.zip, .php)
                                </label>
                                <div class="form-text text-secondary" style="font-size: 0.74rem;">
                                    Impede que os alunos enviem códigos prontos ou projetos compactados.
                                </div>
                            </div>

                            <div class="mb-2">
                                <label class="form-label small fw-semibold mb-1" style="font-size: 0.78rem;">Extensões bloqueadas para alunos:</label>
                                <input type="text" name="extensoes_bloqueadas_upload" class="form-control form-control-custom font-monospace" style="font-size: 0.78rem;" value="<?php echo htmlspecialchars($cfgExtensoesBloqueadas); ?>" placeholder="php, zip, rar, 7z, html, js">
                                <div class="form-text text-secondary" style="font-size: 0.72rem;">
                                    Separadas por vírgula. Padrão: <code>php, zip, phtml, rar, 7z, tar, gz</code>
                                </div>
                            </div>

                            <div class="mb-2">
                                <label class="form-label small fw-semibold mb-1" style="font-size: 0.78rem;">Mensagem ao tentar enviar arquivo bloqueado:</label>
                                <textarea name="msg_bloqueio_upload" class="form-control form-control-custom" rows="2" style="font-size: 0.78rem;" placeholder="Aviso de upload bloqueado..."><?php echo htmlspecialchars($cfgMsgBloqueioUpload); ?></textarea>
                            </div>

                            <div class="form-check form-switch mb-3">
                                <input class="form-check-input" type="checkbox" name="bloquear_todo_upload" id="checkBloquearTodoUpload" value="1" <?php echo $cfgBloquearTodoUpload ? 'checked' : ''; ?>>
                                <label class="form-check-label small fw-semibold text-danger" for="checkBloquearTodoUpload">
                                    Bloquear Totalmente o Upload de Arquivos
                                </label>
                                <div class="form-text text-secondary" style="font-size: 0.72rem;">
                                    Desativa completamente a área de envio de arquivos para os alunos.
                                </div>
                            </div>

                            <button type="submit" class="btn btn-danger btn-sm w-100 fw-bold">
                                <i class="bi bi-shield-check me-1"></i> Salvar Configurações de Segurança
                            </button>
                        </form>
                    </div>
                </div>

                <!-- Card Integração cPanel & Bancos de Dados -->
                <div class="card card-custom shadow-sm mb-4 border-info border-opacity-50">
                    <div class="card-header card-header-custom text-info d-flex align-items-center justify-content-between">
                        <span class="d-flex align-items-center gap-2">
                            <i class="bi bi-database-fill-gear fs-6"></i> Bancos de Dados cPanel (HostGator)
                        </span>
                        <span class="badge bg-success-subtle text-success border border-success-subtle" style="font-size: 0.7rem;">API Conectada</span>
                    </div>
                    <div class="card-body">
                        <p class="small text-secondary mb-3">
                            Cada aluno possui um banco MySQL individual no cPanel com permissões restritas e acesso direto ao seu próprio phpMyAdmin.
                        </p>
                        <form method="POST" onsubmit="return confirm('Deseja provisionar bancos de dados no cPanel para todos os alunos que ainda não possuem?');">
                            <input type="hidden" name="provisionar_todos_bancos" value="1">
                            <button type="submit" class="btn btn-info btn-sm w-100 text-dark fw-bold mb-2">
                                <i class="bi bi-magic me-1"></i> Provisionar Bancos para Todos os Alunos
                            </button>
                        </form>
                        <div class="d-flex justify-content-between align-items-center pt-2 border-top border-secondary border-opacity-25">
                            <small class="text-secondary">Usuário cPanel: <code><?= htmlspecialchars(CPANEL_USER) ?></code></small>
                            <a href="phpmyadmin.php" target="_blank" class="btn btn-outline-info btn-sm py-0 px-2" style="font-size: 0.75rem;">
                                <i class="bi bi-box-arrow-up-right"></i> phpMyAdmin Geral
                            </a>
                        </div>
                    </div>
                </div>

                <!-- 1. Nova Atividade Oficial com Prazo -->
                <div class="card card-custom shadow-sm mb-4">
                    <div class="card-header card-header-custom text-warning d-flex align-items-center gap-2">
                        <i class="bi bi-journal-check fs-6"></i> Cadastrar Nova Atividade
                    </div>
                    <div class="card-body">
                        <form method="POST">
                            <input type="hidden" name="criar_atividade" value="1">
                            <div class="mb-2">
                                <label class="form-label small fw-semibold">Título da Atividade</label>
                                <input type="text" name="titulo" class="form-control form-control-custom" placeholder="ex: Atividade 2 - Calculadora" required>
                            </div>
                            <div class="mb-2">
                                <label class="form-label small fw-semibold">Arquivo Esperado</label>
                                <input type="text" name="arquivo_esperado" class="form-control form-control-custom" placeholder="ex: calculadora.php" required>
                            </div>
                            <div class="row g-2 mb-2">
                                <div class="col-6">
                                    <label class="form-label small fw-semibold">Turma Alvo</label>
                                    <select name="turma_alvo" class="form-select form-control-custom form-select-sm" required>
                                        <option value="TODAS" selected>Todas as Turmas</option>
                                        <option value="3A">Turma 3A</option>
                                        <option value="3B">Turma 3B</option>
                                        <option value="3C">Turma 3C</option>
                                        <option value="2A">Turma 2A</option>
                                        <option value="2B">Turma 2B</option>
                                        <option value="1A">Turma 1A</option>
                                    </select>
                                </div>
                                <div class="col-6">
                                    <label class="form-label small fw-semibold">Prazo de Entrega</label>
                                    <input type="datetime-local" name="prazo_entrega" class="form-control form-control-custom form-control-sm">
                                </div>
                            </div>
                            <div class="mb-3">
                                <label class="form-label small fw-semibold">Instruções / Enunciado</label>
                                <textarea name="descricao" class="form-control form-control-custom" rows="2" placeholder="Requisitos para os alunos..."></textarea>
                            </div>
                            <button type="submit" class="btn btn-warning btn-sm w-100 fw-bold">
                                <i class="bi bi-plus-circle me-1"></i> Publicar Atividade
                            </button>
                        </form>
                    </div>
                </div>

                <!-- 2. Detector de Similaridade / Plágio -->
                <div class="card card-custom shadow-sm mb-4">
                    <div class="card-header card-header-custom text-info d-flex align-items-center gap-2">
                        <i class="bi bi-search fs-6"></i> Detector de Similaridade (Plágio)
                    </div>
                    <div class="card-body">
                        <form method="POST">
                            <input type="hidden" name="verificar_plagio" value="1">
                            <div class="mb-2">
                                <label class="form-label small fw-semibold">Arquivo a Comparar</label>
                                <input type="text" name="nome_arquivo_plagio" class="form-control form-control-custom" placeholder="ex: calculadora.php" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label small fw-semibold">Alerta a partir de: <b><span id="labelLimiar">75</span>% similar</b></label>
                                <input type="range" name="limiar_similaridade" class="form-range" min="50" max="100" value="75" oninput="document.getElementById('labelLimiar').innerText = this.value">
                            </div>
                            <button type="submit" class="btn btn-info btn-sm w-100 text-dark fw-bold">
                                <i class="bi bi-intersect me-1"></i> Analisar Códigos dos Alunos
                            </button>
                        </form>
                    </div>
                </div>

                <!-- 3. Correção Dinâmica (Regex) -->
                <div class="card card-custom shadow-sm mb-4">
                    <div class="card-header card-header-custom text-success d-flex align-items-center gap-2">
                        <i class="bi bi-check2-circle fs-6"></i> Corretor Automático (Regex)
                    </div>
                    <div class="card-body">
                        <form method="POST">
                            <input type="hidden" name="corrigir" value="1">
                            <div class="mb-3">
                                <label class="form-label small fw-semibold">Nome do Arquivo Alvo</label>
                                <input type="text" name="nome_arquivo" class="form-control form-control-custom" placeholder="ex: atividade1.php" value="<?php echo isset($_POST['nome_arquivo']) ? htmlspecialchars($_POST['nome_arquivo']) : ''; ?>" required>
                            </div>

                            <div class="border border-secondary border-opacity-25 rounded p-3 mb-3" style="background:#141e33;">
                                <div class="form-check mb-2 d-flex align-items-center justify-content-between">
                                    <div>
                                        <input class="form-check-input" type="checkbox" name="chk_vars" id="cV" checked>
                                        <label class="form-check-label small" for="cV">Mín. Variáveis ($)</label>
                                    </div>
                                    <input type="number" name="min_vars" class="form-control form-control-custom form-control-sm text-center" style="width: 60px;" value="3">
                                </div>
                                <div class="form-check mb-2 d-flex align-items-center justify-content-between">
                                    <div>
                                        <input class="form-check-input" type="checkbox" name="chk_funcs" id="cF" checked>
                                        <label class="form-check-label small" for="cF">Mín. Funções</label>
                                    </div>
                                    <input type="number" name="min_funcs" class="form-control form-control-custom form-control-sm text-center" style="width: 60px;" value="1">
                                </div>
                                <div class="form-check d-flex align-items-center justify-content-between">
                                    <div>
                                        <input class="form-check-input" type="checkbox" name="chk_ifs" id="cI">
                                        <label class="form-check-label small" for="cI">Mín. Condicionais (if)</label>
                                    </div>
                                    <input type="number" name="min_ifs" class="form-control form-control-custom form-control-sm text-center" style="width: 60px;" value="2">
                                </div>
                            </div>
                            <button type="submit" class="btn btn-success btn-sm w-100 fw-bold">
                                <i class="bi bi-play-circle me-1"></i> Verificar Todos os Alunos
                            </button>
                        </form>
                    </div>
                </div>

                <!-- 4. Cadastro em Lote -->
                <div class="card card-custom shadow-sm">
                    <div class="card-header card-header-custom">
                        <i class="bi bi-person-plus me-1"></i> Cadastro em Lote
                    </div>
                    <div class="card-body">
                        <form method="POST">
                            <div class="mb-2">
                                <label class="form-label small text-secondary">Turma de Destino</label>
                                <select name="turma_lote" class="form-select form-control-custom form-select-sm">
                                    <option value="3A" selected>3º A (3A)</option>
                                    <option value="3B">3º B (3B)</option>
                                    <option value="3C">3º C (3C)</option>
                                    <option value="2A">2º A (2A)</option>
                                    <option value="2B">2º B (2B)</option>
                                    <option value="1A">1º A (1A)</option>
                                </select>
                            </div>
                            <label class="form-label small text-secondary">Formato: <code>Nome, Email</code> (ou <code>Nome, Email, Turma</code>)</label>
                            <textarea name="lote_usuarios" class="form-control form-control-custom mb-3" rows="3" placeholder="Carlos Silva, carlos@escola.pr.gov.br&#10;Mariana Souza, mariana@escola.pr.gov.br"></textarea>
                            <button type="submit" class="btn btn-outline-light btn-sm w-100">
                                <i class="bi bi-upload me-1"></i> Importar Alunos
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Principal: Relatórios, Atividades e Alunos -->
            <div class="col-lg-8">
                <!-- Alerta de Plágio Detectado -->
                <?php if (!empty($resultados_plagio)): ?>
                <div class="card card-custom shadow-sm mb-4 border-danger">
                    <div class="card-header card-header-custom bg-danger-subtle text-danger border-danger">
                        <i class="bi bi-shield-exclamation me-1"></i> Alertas de Alta Similaridade de Código Encontrados!
                    </div>
                    <div class="table-responsive">
                        <table class="table table-custom">
                            <thead>
                                <tr>
                                    <th>Aluno 1</th>
                                    <th>Aluno 2</th>
                                    <th>Similaridade</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach($resultados_plagio as $plag): ?>
                                <tr>
                                    <td class="fw-semibold text-danger"><?php echo htmlspecialchars($plag['aluno1']); ?></td>
                                    <td class="fw-semibold text-danger"><?php echo htmlspecialchars($plag['aluno2']); ?></td>
                                    <td><span class="badge bg-danger fs-6"><?php echo $plag['similaridade']; ?>%</span></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Relatório da Correção Automática -->
                <?php if (!empty($resultados_correcao)): ?>
                <div class="card card-custom shadow-sm mb-4">
                    <div class="card-header card-header-custom d-flex justify-content-between align-items-center">
                        <span><i class="bi bi-clipboard-data me-1"></i> Relatório de Correção: <?php echo htmlspecialchars($_POST['nome_arquivo']); ?></span>
                        <a href="admin.php?export_csv=1" class="btn btn-outline-success btn-sm py-0 px-2 fw-semibold">
                            <i class="bi bi-file-earmark-spreadsheet me-1"></i> Baixar Planilha (CSV)
                        </a>
                    </div>
                    <div class="table-responsive" style="max-height: 380px; overflow-y: auto;">
                        <table class="table table-custom">
                            <thead>
                                <tr>
                                    <th>Aluno</th>
                                    <th>Status</th>
                                    <th>Variáveis</th>
                                    <th>Funções</th>
                                    <th>Ifs</th>
                                    <th>Localização</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($resultados_correcao as $res): ?>
                                <tr>
                                    <td class="fw-medium">
                                        <?php echo htmlspecialchars($res['nome']); ?><br>
                                        <small class="text-secondary"><?php echo htmlspecialchars($res['email']); ?></small>
                                    </td>
                                    <td><?php echo $res['status']; ?></td>
                                    <td><?php echo $res['vars']; ?></td>
                                    <td><?php echo $res['funcs']; ?></td>
                                    <td><?php echo $res['ifs']; ?></td>
                                    <td><code><?php echo htmlspecialchars($res['local'] ?: '-'); ?></code></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Lista de Atividades Cadastradas -->
                <?php if (!empty($atividadesCadastradas)): ?>
                <div class="card card-custom shadow-sm mb-4">
                    <div class="card-header card-header-custom d-flex align-items-center justify-content-between">
                        <span><i class="bi bi-list-task me-1"></i> Atividades em Andamento</span>
                        <span class="badge bg-primary"><?php echo count($atividadesCadastradas); ?> atividades</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-custom">
                            <thead>
                                <tr>
                                    <th>Título</th>
                                    <th>Arquivo</th>
                                    <th>Turma</th>
                                    <th>Prazo</th>
                                    <th class="text-end">Ações</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($atividadesCadastradas as $atv): ?>
                                <tr>
                                    <td class="fw-semibold">
                                        <?php echo htmlspecialchars($atv['titulo']); ?>
                                        <?php if (!empty($atv['descricao'])): ?>
                                            <br><small class="text-secondary fw-normal"><?php echo htmlspecialchars(mb_strimwidth($atv['descricao'], 0, 50, '...')); ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td><code><?php echo htmlspecialchars($atv['arquivo_esperado']); ?></code></td>
                                    <td><span class="badge bg-secondary"><?php echo htmlspecialchars($atv['turma_alvo'] ?? 'TODAS'); ?></span></td>
                                    <td>
                                        <?php if (!empty($atv['prazo_entrega'])): ?>
                                            <small class="text-warning"><i class="bi bi-clock me-1"></i><?php echo date('d/m/Y H:i', strtotime($atv['prazo_entrega'])); ?></small>
                                        <?php else: ?>
                                            <small class="text-secondary">Sem prazo</small>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end">
                                        <a href="admin.php?excluir_atividade=<?php echo $atv['id']; ?>" class="btn btn-outline-danger btn-sm py-0 px-2" onclick="return confirm('Deseja realmente excluir esta atividade?');">
                                            <i class="bi bi-trash"></i>
                                        </a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Lista de Todos os Alunos Cadastrados -->
                <div class="card card-custom shadow-sm">
                    <div class="card-header card-header-custom d-flex align-items-center justify-content-between flex-wrap gap-2">
                        <div class="d-flex align-items-center gap-2">
                            <i class="bi bi-people me-1"></i>
                            <span>Alunos Cadastrados (<?php echo count($listaUsuarios); ?>)</span>
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            <select id="filtroTurma" class="form-select form-select-sm form-control-custom" style="width: 110px;" onchange="filtrarTabela()">
                                <option value="" selected>Todas</option>
                                <option value="3A">3º A</option>
                                <option value="3B">3º B</option>
                                <option value="3C">3º C</option>
                                <option value="2A">2º A</option>
                                <option value="2B">2º B</option>
                                <option value="1A">1º A</option>
                            </select>
                            <input type="text" id="filtroAluno" class="form-control form-control-custom form-control-sm" placeholder="Buscar aluno..." style="width: 180px;" onkeyup="filtrarTabela()">
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-custom" id="tabelaAlunos">
                            <thead>
                                <tr>
                                    <th>Nome / Email</th>
                                    <th>Turma</th>
                                    <th>Pasta Raiz</th>
                                    <th>Banco cPanel</th>
                                    <th class="text-end">Ações</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($listaUsuarios as $u): ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold text-light"><?php echo htmlspecialchars($u['nome']); ?></div>
                                        <small class="text-secondary"><?php echo htmlspecialchars($u['email']); ?></small>
                                    </td>
                                    <td><span class="badge bg-dark border border-secondary"><?php echo htmlspecialchars($u['turma'] ?? '3A'); ?></span></td>
                                    <td><code style="font-size: 0.78rem;"><?php echo htmlspecialchars($u['pasta_raiz']); ?></code></td>
                                    <td>
                                        <?php if (!empty($u['db_nome'])): ?>
                                            <span class="badge bg-dark border border-secondary text-info font-monospace" style="font-size: 0.75rem;">
                                                <?php echo htmlspecialchars($u['db_nome']); ?>
                                            </span>
                                            <a href="phpmyadmin.php?aluno_id=<?php echo $u['id']; ?>" target="_blank" class="btn btn-outline-info btn-sm py-0 px-1 ms-1" title="Abrir phpMyAdmin deste aluno">
                                                <i class="bi bi-database-fill-gear"></i>
                                            </a>
                                        <?php else: ?>
                                            <a href="admin.php?provisionar_aluno=<?php echo $u['id']; ?>" class="btn btn-outline-success btn-sm py-0 px-2" style="font-size: 0.75rem;" title="Criar Banco de Dados no cPanel">
                                                <i class="bi bi-plus-circle"></i> Criar Banco
                                            </a>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end">
                                        <button type="button" class="btn btn-outline-warning btn-sm py-1 px-2" onclick="abrirModalReset(<?php echo $u['id']; ?>, '<?php echo htmlspecialchars($u['nome'], ENT_QUOTES); ?>')" title="Resetar Senha">
                                            <i class="bi bi-key"></i>
                                        </button>
                                        <a href="home.php?view_as=<?php echo urlencode($u['pasta_raiz']); ?>&nome_aluno=<?php echo urlencode($u['nome']); ?>" class="btn btn-outline-info btn-sm py-1 px-2 text-decoration-none" title="Ver arquivos do aluno">
                                            <i class="bi bi-folder2-open"></i> Acessar
                                        </a>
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

    <!-- Modal Resetar Senha -->
    <div class="modal fade" id="modalResetSenha" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="POST">
                    <input type="hidden" name="reset_senha_id" id="resetAlunoId">
                    <div class="modal-header">
                        <h5 class="modal-title fs-6"><i class="bi bi-key-fill text-warning me-1"></i> Resetar Senha do Aluno</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>
                    </div>
                    <div class="modal-body">
                        <p class="small text-secondary mb-3">Defina a nova senha para o aluno <b class="text-white" id="resetAlunoNome"></b>:</p>
                        <div class="input-group">
                            <input type="text" name="nova_senha" id="inputNovaSenha" class="form-control form-control-custom" value="123456" required>
                            <button class="btn btn-outline-secondary btn-sm" type="button" onclick="gerarSenhaAleatoria()">Gerar</button>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-warning btn-sm fw-bold">Confirmar Nova Senha</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        var modalResetEl = document.getElementById('modalResetSenha');
        var modalReset = new bootstrap.Modal(modalResetEl);

        function abrirModalReset(id, nome) {
            document.getElementById('resetAlunoId').value = id;
            document.getElementById('resetAlunoNome').innerText = nome;
            document.getElementById('inputNovaSenha').value = "123456";
            modalReset.show();
        }

        function gerarSenhaAleatoria() {
            var chars = "abcdefghjkmnpqrstuvwxyz23456789";
            var pass = "";
            for (var i = 0; i < 6; i++) {
                pass += chars.charAt(Math.floor(Math.random() * chars.length));
            }
            document.getElementById('inputNovaSenha').value = pass;
        }

        function filtrarTabela() {
            var input = document.getElementById('filtroAluno');
            var filterText = input.value.toLowerCase();
            var selectTurma = document.getElementById('filtroTurma').value.toLowerCase();
            var table = document.getElementById('tabelaAlunos');
            var tr = table.getElementsByTagName('tr');

            for (var i = 0; i < tr.length; i++) {
                var td = tr[i].getElementsByTagName('td')[0];
                if (td) {
                    var txtValue = (td.textContent || td.innerText).toLowerCase();
                    var matchText = (filterText === '' || txtValue.indexOf(filterText) > -1);
                    var matchTurma = (selectTurma === '' || txtValue.indexOf(selectTurma) > -1);

                    tr[i].style.display = (matchText && matchTurma) ? "" : "none";
                }
            }
        }
    </script>
</body>
</html>