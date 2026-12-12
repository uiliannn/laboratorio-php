<?php
require 'config.php';
verificarLogado();

$pastaUsuario = (isset($_SESSION['pasta_raiz_temp'])) ? $_SESSION['pasta_raiz_temp'] : $_SESSION['pasta_raiz'];
$baseUploadDir = "uploads/" . $pastaUsuario;
if (!is_dir($baseUploadDir)) {
    @mkdir($baseUploadDir, 0777, true);
}
$baseDir = realpath($baseUploadDir);

// Configuração da Trava Anti-Colar
$bloquearColar = (obterConfig('bloquear_colar', '0') === '1');
$msgBloqueioColar = obterConfig('msg_bloqueio_colar', '⚠️ Ação bloqueada: Não é permitido colar conteúdo nesta atividade. Por favor, digite o código manualmente!');
$isAluno = (!isset($_SESSION['tipo']) || $_SESSION['tipo'] !== 'admin');
$travaColarAtiva = ($bloquearColar && $isAluno);

// Suporte a JSON no corpo da requisição (Raw input)
$rawInput = file_get_contents('php://input');
if ($rawInput) {
    $jsonBody = json_decode($rawInput, true);
    if (is_array($jsonBody)) {
        foreach ($jsonBody as $k => $v) {
            if (!isset($_POST[$k])) $_POST[$k] = $v;
        }
    }
}

// 1. Ação de Salvar via AJAX
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['ajax_save'])) {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');
    
    $arquivoReq = '';
    if (!empty($_POST['file_b64'])) {
        $arquivoReq = base64_decode($_POST['file_b64']);
    } elseif (!empty($_POST['file'])) {
        $arquivoReq = $_POST['file'];
    }
    
    $arquivoReq = str_replace(['..', './', '\\'], ['', '', '/'], trim($arquivoReq));
    
    $caminhoCompleto = realpath($baseUploadDir . "/" . $arquivoReq);
    if (!$caminhoCompleto) {
        $caminhoCompleto = $baseDir . DIRECTORY_SEPARATOR . ltrim($arquivoReq, '/\\');
    }

    $caminhoDir = dirname($caminhoCompleto);
    $realBase = realpath($baseDir);
    $realDir = realpath($caminhoDir);

    if (!$realDir || strpos($realDir, $realBase) !== 0) {
        echo json_encode(['success' => false, 'msg' => 'Acesso negado ou caminho inválido.']);
        exit;
    }

    $codigoParaSalvar = null;
    if (isset($_POST['codigo_base64']) && $_POST['codigo_base64'] !== '') {
        $codigoParaSalvar = base64_decode($_POST['codigo_base64']);
    } elseif (isset($_POST['codigo'])) {
        $codigoParaSalvar = $_POST['codigo'];
    }

    if ($codigoParaSalvar !== null) {
        if (@file_put_contents($caminhoCompleto, $codigoParaSalvar) !== false) {
            echo json_encode(['success' => true, 'msg' => 'Salvo às ' . date('H:i:s')]);
        } else {
            echo json_encode(['success' => false, 'msg' => 'Erro de permissão ao salvar arquivo no servidor.']);
        }
    } else {
        echo json_encode(['success' => false, 'msg' => 'Nenhum código recebido para salvar.']);
    }
    exit;
}

// 2. Ação de Obter Conteúdo de Arquivo para Tab
if (isset($_GET['get_file_content'])) {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');
    
    $fileReq = str_replace(['..', './', '\\'], ['', '', '/'], trim($_GET['get_file_content']));
    $fullPath = realpath($baseUploadDir . "/" . $fileReq);

    if ($fullPath && file_exists($fullPath) && strpos($fullPath, $baseDir) === 0) {
        $content = file_get_contents($fullPath);
        $ext = strtolower(pathinfo($fullPath, PATHINFO_EXTENSION));
        $mode = 'php';
        if ($ext === 'js') $mode = 'javascript';
        elseif ($ext === 'css') $mode = 'css';
        elseif ($ext === 'html' || $ext === 'htm') $mode = 'html';
        elseif ($ext === 'json') $mode = 'json';
        elseif ($ext === 'sql') $mode = 'sql';

        echo json_encode([
            'success' => true, 
            'content' => $content, 
            'content_base64' => base64_encode($content),
            'mode' => $mode
        ]);
    } else {
        echo json_encode(['success' => false, 'msg' => 'Arquivo não encontrado.']);
    }
    exit;
}

$arquivoInicial = isset($_GET['file']) ? $_GET['file'] : '';
$arquivoInicial = str_replace(['..', './', '\\'], ['', '', '/'], trim($arquivoInicial));
$caminhoInicial = realpath($baseUploadDir . "/" . $arquivoInicial);

if (!$caminhoInicial || strpos($caminhoInicial, $baseDir) !== 0) {
    die("Acesso negado ou arquivo inexistente.");
}

$conteudoInicial = file_exists($caminhoInicial) ? file_get_contents($caminhoInicial) : "";
$extensaoInicial = strtolower(pathinfo($caminhoInicial, PATHINFO_EXTENSION));

$aceModeInicial = 'php';
if ($extensaoInicial === 'js') $aceModeInicial = 'javascript';
elseif ($extensaoInicial === 'css') $aceModeInicial = 'css';
elseif ($extensaoInicial === 'html' || $extensaoInicial === 'htm') $aceModeInicial = 'html';
elseif ($extensaoInicial === 'json') $aceModeInicial = 'json';
elseif ($extensaoInicial === 'sql') $aceModeInicial = 'sql';

$previewUrlInicial = "uploads/" . rawurlencode($pastaUsuario) . "/" . str_replace('\\', '/', $arquivoInicial);

// Lista outros arquivos da mesma pasta para alternar rápido
$dirAtual = dirname($caminhoInicial);
$outrosArquivos = [];
if (is_dir($dirAtual)) {
    $scan = scandir($dirAtual);
    foreach ($scan as $it) {
        if ($it !== '.' && $it !== '..' && is_file($dirAtual . DIRECTORY_SEPARATOR . $it)) {
            $rel = ltrim(str_replace($baseDir, '', $dirAtual . DIRECTORY_SEPARATOR . $it), '/\\');
            $outrosArquivos[] = str_replace('\\', '/', $rel);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Editor: <?php echo htmlspecialchars(basename($arquivoInicial)); ?> - Lab PHP</title>
    <!-- Google Fonts & Bootstrap -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fira+Code:wght@400;500;600&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    
    <!-- JS Beautify para Formatar Código -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/js-beautify/1.14.9/beautify.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/js-beautify/1.14.9/beautify-html.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/js-beautify/1.14.9/beautify-css.min.js"></script>

    <style>
        :root {
            --bg-dark: #111827;
            --bg-panel: #1f2937;
            --border-color: #374151;
            --accent: #6366f1;
            --accent-hover: #4f46e5;
        }

        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 0;
            height: 100vh;
            display: flex;
            flex-direction: column;
            background-color: var(--bg-dark);
            color: #f8fafc;
            font-family: 'Inter', sans-serif;
            overflow: hidden;
        }

        .editor-header {
            height: 52px;
            background: var(--bg-panel);
            border-bottom: 1px solid var(--border-color);
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 16px;
            flex-shrink: 0;
            z-index: 10;
        }

        .tabs-bar {
            height: 38px;
            background: #182234;
            border-bottom: 1px solid var(--border-color);
            display: flex;
            align-items: center;
            padding: 0 8px;
            gap: 4px;
            overflow-x: auto;
        }

        .tab-item {
            padding: 5px 12px;
            background: #111827;
            border: 1px solid var(--border-color);
            border-bottom: none;
            border-radius: 6px 6px 0 0;
            font-size: 0.8rem;
            color: #94a3b8;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 8px;
            white-space: nowrap;
            user-select: none;
            transition: all 0.15s;
        }
        .tab-item:hover {
            color: #f8fafc;
            background: #1f2937;
        }
        .tab-item.active {
            color: #818cf8;
            background: var(--bg-dark);
            border-color: #4f46e5;
            font-weight: 600;
        }

        .workspace {
            display: flex;
            flex: 1;
            height: calc(100vh - 90px);
            width: 100vw;
            position: relative;
        }

        .editor-pane {
            flex: 1;
            height: 100%;
            display: flex;
            flex-direction: column;
            position: relative;
            min-width: 250px;
        }

        #editor {
            flex: 1;
            width: 100%;
            height: 100%;
            font-family: 'Fira Code', monospace;
            font-size: 14px;
        }

        .ace_editor textarea.ace_text-input {
            z-index: 10 !important;
            opacity: 0.01 !important;
        }

        .resizer {
            width: 6px;
            background: var(--border-color);
            cursor: col-resize;
            transition: background 0.2s;
            flex-shrink: 0;
        }
        .resizer:hover, .resizer.dragging {
            background: var(--accent);
        }

        .preview-pane {
            flex: 1;
            height: 100%;
            display: flex;
            flex-direction: column;
            background: #ffffff;
            position: relative;
            min-width: 250px;
        }

        .preview-header {
            height: 38px;
            background: #252536;
            border-bottom: 1px solid var(--border-color);
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 12px;
            color: #94a3b8;
            font-size: 0.8rem;
        }

        .preview-iframe {
            width: 100%;
            flex: 1;
            border: none;
            background: #ffffff;
        }

        /* Console Gaveta Inferior */
        .console-drawer {
            height: 110px;
            background: #0b0f17;
            border-top: 1px solid #2d3748;
            display: flex;
            flex-direction: column;
            font-family: 'Fira Code', monospace;
            font-size: 0.78rem;
        }
        .console-header {
            height: 26px;
            background: #141c2b;
            padding: 0 12px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            color: #94a3b8;
            border-bottom: 1px solid #2d3748;
        }
        .console-body {
            flex: 1;
            padding: 8px 12px;
            overflow-y: auto;
            color: #cbd5e1;
            line-height: 1.5;
        }

        /* Botões */
        .btn-custom {
            font-size: 0.82rem;
            font-weight: 500;
            padding: 6px 13px;
            border-radius: 6px;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: all 0.2s;
        }
        .btn-run {
            background: #10b981;
            color: white;
            border: none;
        }
        .btn-run:hover {
            background: #059669;
            color: white;
        }
        .btn-save {
            background: var(--accent);
            color: white;
            border: none;
        }
        .btn-save:hover {
            background: var(--accent-hover);
            color: white;
        }
        .btn-outline-custom {
            background: #283548;
            border: 1px solid #3b4d66;
            color: #cbd5e1;
        }
        .btn-outline-custom:hover {
            background: #364863;
            color: white;
        }

        .save-badge {
            font-size: 0.78rem;
            transition: all 0.3s ease;
            opacity: 0;
        }
        .save-badge.show {
            opacity: 1;
        }

        /* Modal / Overlay de Bloqueio de Colar */
        .modal-bloqueio-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100vw;
            height: 100vh;
            background: rgba(15, 23, 42, 0.82);
            backdrop-filter: blur(8px);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 99999;
            animation: fadeIn 0.2s ease-out;
        }
        .modal-bloqueio-card {
            background: #1e293b;
            border: 1px solid #ef4444;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.7), 0 0 30px rgba(239, 68, 68, 0.3);
            border-radius: 16px;
            padding: 32px 28px;
            max-width: 460px;
            width: 90%;
            text-align: center;
            color: #f8fafc;
            animation: scaleUp 0.25s cubic-bezier(0.16, 1, 0.3, 1);
        }
        .modal-bloqueio-icon {
            width: 68px;
            height: 68px;
            border-radius: 50%;
            background: rgba(239, 68, 68, 0.15);
            border: 2px solid #ef4444;
            color: #ef4444;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 32px;
            margin-bottom: 18px;
        }
        .modal-bloqueio-title {
            font-size: 1.25rem;
            font-weight: 700;
            margin-bottom: 12px;
            color: #f87171;
        }
        .modal-bloqueio-text {
            font-size: 0.95rem;
            line-height: 1.6;
            color: #cbd5e1;
            background: #0f172a;
            padding: 14px;
            border-radius: 8px;
            border: 1px solid #334155;
            margin-bottom: 24px;
            word-break: break-word;
        }
        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }
        @keyframes scaleUp {
            from { transform: scale(0.9); opacity: 0; }
            to { transform: scale(1); opacity: 1; }
        }
    </style>
</head>
<body>

    <!-- Header / Navbar -->
    <header class="editor-header">
        <div class="d-flex align-items-center gap-3">
            <a href="home.php" class="btn btn-outline-custom btn-custom py-1 px-2 text-decoration-none" title="Voltar aos arquivos">
                <i class="bi bi-arrow-left"></i>
            </a>
            <span class="badge bg-dark border border-secondary text-primary font-monospace py-1 px-2">
                <i class="bi bi-file-earmark-code me-1"></i> <span id="currentFileName"><?php echo htmlspecialchars($arquivoInicial); ?></span>
            </span>
            <?php if ($travaColarAtiva): ?>
                <span class="badge bg-danger-subtle text-danger border border-danger-subtle py-1 px-2" title="Colagem desativada pelo professor para esta atividade">
                    <i class="bi bi-shield-lock-fill me-1"></i> Trava Anti-Colar Ativa
                </span>
            <?php endif; ?>
            <span id="saveStatus" class="save-badge badge bg-success-subtle text-success border border-success-subtle">
                <i class="bi bi-check-circle me-1"></i> Salvo
            </span>
        </div>

        <div class="d-flex align-items-center gap-2">
            <!-- Formatar Código -->
            <button type="button" onclick="formatarCodigo()" class="btn btn-outline-custom btn-custom py-1 px-2" title="Formatar / Indentar Código (Shift + Alt + F)">
                <i class="bi bi-magic text-warning"></i> Formatar
            </button>

            <!-- Alternar Tema -->
            <select id="themeSelect" class="form-select form-select-sm bg-dark text-light border-secondary d-none d-md-inline-block" style="width: 120px;" onchange="mudarTema(this.value)">
                <option value="ace/theme/one_dark" selected>One Dark</option>
                <option value="ace/theme/monokai">Monokai</option>
                <option value="ace/theme/dracula">Dracula</option>
                <option value="ace/theme/chrome">Claro</option>
            </select>

            <!-- Botão Salvar -->
            <button type="button" onclick="salvarCodigo(false)" class="btn btn-save btn-custom" id="btnSalvar">
                <i class="bi bi-floppy"></i> <span>Salvar</span> <small class="opacity-75">(Ctrl+S)</small>
            </button>

            <!-- Botão Executar -->
            <button type="button" onclick="executarPreview()" class="btn btn-run btn-custom" title="Salvar e Executar (F5)">
                <i class="bi bi-play-fill fs-6"></i> <span>Executar</span> <small class="opacity-75">(F5)</small>
            </button>

            <!-- Toggle Split -->
            <button type="button" onclick="togglePreviewSplit()" class="btn btn-outline-custom btn-custom py-1 px-2" title="Ocultar/Exibir Split View">
                <i class="bi bi-layout-split"></i>
            </button>

            <a id="linkNovaAba" href="<?php echo $previewUrlInicial; ?>" target="_blank" class="btn btn-outline-custom btn-custom py-1 px-2" title="Abrir em Nova Aba">
                <i class="bi bi-box-arrow-up-right"></i>
            </a>
        </div>
    </header>

    <!-- Barra de Abas de Arquivos -->
    <div class="tabs-bar" id="tabsBar">
        <?php foreach ($outrosArquivos as $arq): 
            $isActive = ($arq === $arquivoInicial);
        ?>
            <div class="tab-item <?php echo $isActive ? 'active' : ''; ?>" onclick="alternarArquivo('<?php echo htmlspecialchars($arq, ENT_QUOTES); ?>')">
                <i class="bi bi-filetype-<?php echo pathinfo($arq, PATHINFO_EXTENSION); ?>"></i>
                <span><?php echo htmlspecialchars(basename($arq)); ?></span>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- Split-View Workspace -->
    <main class="workspace" id="workspace">
        <div class="editor-pane" id="editorPane">
            <div id="editor"><?php echo htmlspecialchars($conteudoInicial); ?></div>
            <!-- Console PHP Drawer -->
            <div class="console-drawer" id="consoleDrawer">
                <div class="console-header">
                    <span><i class="bi bi-terminal me-1 text-info"></i> Console de Execução & Diagnóstico</span>
                    <button class="btn btn-sm text-secondary p-0" onclick="limparConsole()"><i class="bi bi-trash"></i> Limpar</button>
                </div>
                <div class="console-body" id="consoleBody">
                    <span class="text-success"><i class="bi bi-check2"></i> Ambiente pronto. Pressione F5 ou Executar para rodar o script.</span>
                </div>
            </div>
        </div>

        <div class="resizer" id="resizer"></div>

        <div class="preview-pane" id="previewPane">
            <div class="preview-header">
                <span><i class="bi bi-browser-chrome me-1 text-info"></i> Navegador em Tempo Real</span>
                <div class="d-flex align-items-center gap-2">
                    <button class="btn btn-sm text-secondary p-0" onclick="recarregarIframe()" title="Recarregar tela">
                        <i class="bi bi-arrow-clockwise text-light"></i>
                    </button>
                    <small class="text-secondary font-monospace" id="previewUrlLabel" style="font-size: 0.75rem;"><?php echo htmlspecialchars($previewUrlInicial); ?></small>
                </div>
            </div>
            <iframe id="previewFrame" class="preview-iframe" src="<?php echo $previewUrlInicial; ?>" data-src="<?php echo $previewUrlInicial; ?>"></iframe>
        </div>
    </main>

    <!-- Modal / Alerta de Bloqueio de Colagem -->
    <div id="modalBloqueioColar" class="modal-bloqueio-overlay" style="display: none;">
        <div class="modal-bloqueio-card">
            <div class="modal-bloqueio-icon">
                <i class="bi bi-shield-slash-fill"></i>
            </div>
            <div class="modal-bloqueio-title">Colagem Bloqueada</div>
            <div class="modal-bloqueio-text" id="textoBloqueioColar"></div>
            <button type="button" id="btnEntendidoBloqueio" class="btn btn-danger px-4 py-2 fw-bold w-100" onclick="fecharAvisoBloqueio()">
                <i class="bi bi-pencil-square me-1"></i> Entendido, vou digitar o código
            </button>
        </div>
    </div>

    <!-- Ace Editor CDN -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/ace/1.32.7/ace.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/ace/1.32.7/ext-language_tools.js"></script>

    <script>
        // Funções para codificação Base64 segura para UTF-8 (evita bloqueios de WAF/ModSecurity)
        function utf8ToBase64(str) {
            return btoa(encodeURIComponent(str).replace(/%([0-9A-F]{2})/g, function(match, p1) {
                return String.fromCharCode('0x' + p1);
            }));
        }

        function base64ToUtf8(str) {
            return decodeURIComponent(Array.prototype.map.call(atob(str), function(c) {
                return '%' + ('00' + c.charCodeAt(0).toString(16)).slice(-2);
            }).join(''));
        }

        ace.require("ace/ext/language_tools");
        var editor = ace.edit("editor");
        editor.setTheme("ace/theme/one_dark");
        editor.session.setMode("ace/mode/<?php echo $aceModeInicial; ?>");
        editor.setKeyboardHandler(null); // Garante modo de teclado padrão limpo
        editor.setOptions({
            fontSize: "14px",
            showPrintMargin: false,
            dragEnabled: false, // Bloqueia Drag and Drop nativo interno do Ace Editor
            enableBasicAutocompletion: true,
            enableLiveAutocompletion: true,
            enableSnippets: true,
            tabSize: 4,
            useSoftTabs: true,
            wrap: true
        });

        // Garante suporte total e incondicional para teclas de navegação (Setas)
        editor.commands.addCommand({
            name: 'forcarSetaCima',
            bindKey: { win: 'Up', mac: 'Up' },
            exec: function(ed) { ed.navigateUp(1); },
            readOnly: true
        });
        editor.commands.addCommand({
            name: 'forcarSetaBaixo',
            bindKey: { win: 'Down', mac: 'Down' },
            exec: function(ed) { ed.navigateDown(1); },
            readOnly: true
        });
        editor.commands.addCommand({
            name: 'forcarSetaEsquerda',
            bindKey: { win: 'Left', mac: 'Left' },
            exec: function(ed) { ed.navigateLeft(1); },
            readOnly: true
        });
        editor.commands.addCommand({
            name: 'forcarSetaDireita',
            bindKey: { win: 'Right', mac: 'Right' },
            exec: function(ed) { ed.navigateRight(1); },
            readOnly: true
        });
        editor.commands.addCommand({
            name: 'forcarSelectUp',
            bindKey: { win: 'Shift-Up', mac: 'Shift-Up' },
            exec: function(ed) { ed.getSelection().selectUp(); },
            readOnly: true
        });
        editor.commands.addCommand({
            name: 'forcarSelectDown',
            bindKey: { win: 'Shift-Down', mac: 'Shift-Down' },
            exec: function(ed) { ed.getSelection().selectDown(); },
            readOnly: true
        });
        editor.commands.addCommand({
            name: 'forcarSelectLeft',
            bindKey: { win: 'Shift-Left', mac: 'Shift-Left' },
            exec: function(ed) { ed.getSelection().selectLeft(); },
            readOnly: true
        });
        editor.commands.addCommand({
            name: 'forcarSelectRight',
            bindKey: { win: 'Shift-Right', mac: 'Shift-Right' },
            exec: function(ed) { ed.getSelection().selectRight(); },
            readOnly: true
        });

        var arquivoAtual = "<?php echo addslashes($arquivoInicial); ?>";
        var pastaUsuario = "<?php echo addslashes($pastaUsuario); ?>";
        var saveStatus = document.getElementById('saveStatus');
        var previewFrame = document.getElementById('previewFrame');
        var isSaving = false;

        // Configuração da Trava Anti-Colar (Professor)
        var travaColarAtiva = <?php echo $travaColarAtiva ? 'true' : 'false'; ?>;
        var msgBloqueioColar = <?php echo json_encode($msgBloqueioColar, JSON_UNESCAPED_UNICODE); ?>;

        function mostrarAvisoBloqueio() {
            var modal = document.getElementById('modalBloqueioColar');
            var txt = document.getElementById('textoBloqueioColar');
            if (modal && txt) {
                txt.innerText = msgBloqueioColar;
                modal.style.display = 'flex';
                var btn = document.getElementById('btnEntendidoBloqueio');
                if (btn) btn.focus();
                logConsole('<span class="text-danger"><i class="bi bi-shield-slash-fill"></i> Tentativa de colagem bloqueada pelo professor.</span>');
            }
        }

        function fecharAvisoBloqueio() {
            var modal = document.getElementById('modalBloqueioColar');
            if (modal) modal.style.display = 'none';
            editor.focus();
        }

        window.allowBulkInsert = false;

        if (travaColarAtiva) {
            var isUndoing = false;
            var ultimoKeydownTime = 0;
            var ultimoKeydownKey = '';

            // 1. Bloqueia evento de paste nativo do Ace Editor
            editor.on('paste', function(e) {
                e.preventDefault();
                e.text = "";
                mostrarAvisoBloqueio();
                return false;
            });

            // 2. Bloqueio Total de Arrastar e Soltar (Drag & Drop) de qualquer janela externa
            var dragEvents = ['drag', 'dragstart', 'dragenter', 'dragover', 'dragleave', 'drop'];
            dragEvents.forEach(function(evt) {
                window.addEventListener(evt, function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    if (e.dataTransfer) {
                        e.dataTransfer.dropEffect = 'none';
                        e.dataTransfer.effectAllowed = 'none';
                    }
                    if (evt === 'drop') {
                        mostrarAvisoBloqueio();
                        return false;
                    }
                }, true);

                document.addEventListener(evt, function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    if (e.dataTransfer) {
                        e.dataTransfer.dropEffect = 'none';
                        e.dataTransfer.effectAllowed = 'none';
                    }
                    if (evt === 'drop') {
                        mostrarAvisoBloqueio();
                        return false;
                    }
                }, true);
            });

            // 3. Bloqueia evento de paste e menu de contexto no container do editor
            var editorElem = document.getElementById('editor');
            if (editorElem) {
                editorElem.addEventListener('paste', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    mostrarAvisoBloqueio();
                    return false;
                }, true);

                editorElem.addEventListener('contextmenu', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    mostrarAvisoBloqueio();
                    return false;
                }, true);

                // Garante foco no Ace Editor ao clicar no container
                editorElem.addEventListener('click', function() {
                    if (!editor.isFocused()) {
                        editor.focus();
                    }
                });
            }

            // 4. Captura atalhos de teclado: Ctrl+V, Cmd+V e Shift+Insert (atalho clássico do Windows)
            document.addEventListener('keydown', function(e) {
                var key = e.key || '';
                var code = e.code || '';
                var keyCode = e.keyCode || 0;

                ultimoKeydownTime = Date.now();
                ultimoKeydownKey = key;

                // NUNCA bloquear ou interferir em teclas de movimentação/setas do teclado, enter ou tab
                if (key.startsWith('Arrow') || key === 'Up' || key === 'Down' || key === 'Left' || key === 'Right' ||
                    keyCode === 37 || keyCode === 38 || keyCode === 39 || keyCode === 40 ||
                    key === 'Home' || key === 'End' || key === 'PageUp' || key === 'PageDown' ||
                    key === 'Tab' || key === 'Escape' || key === 'Enter' || keyCode === 13) {
                    return; // Libera navegação, quebras de linha e indentação livremente
                }

                var isPasteKey = ((e.ctrlKey || e.metaKey) && (key.toLowerCase() === 'v' || code === 'KeyV'));
                // Detecção precisa de Shift+Insert sem colidir com setas do Numpad
                var isShiftInsert = (e.shiftKey && (key === 'Insert' || code === 'Insert'));

                if (isPasteKey || isShiftInsert) {
                    var activeEl = document.activeElement;
                    if (activeEl && (activeEl.closest('#editor') || activeEl.closest('.ace_editor') || activeEl.tagName === 'TEXTAREA')) {
                        e.preventDefault();
                        e.stopPropagation();
                        mostrarAvisoBloqueio();
                    }
                }
            }, true);

            // 5. Integração com Autocomplete (Ace Language Tools)
            // Permite que as sugestões de código nativas do editor funcionem sem disparar o bloqueio
            var wrapCompleter = function() {
                if (editor.completer && !editor.completer._customInsertWrapped) {
                    editor.completer._customInsertWrapped = true;
                    var origInsertMatch = editor.completer.insertMatch.bind(editor.completer);
                    editor.completer.insertMatch = function(data, options) {
                        window.allowBulkInsert = true;
                        try {
                            return origInsertMatch(data, options);
                        } finally {
                            setTimeout(function() {
                                window.allowBulkInsert = false;
                            }, 120);
                        }
                    };
                }
            };

            editor.commands.on('exec', function(e) {
                var cmdName = (e.command && e.command.name) ? e.command.name : '';
                if (cmdName === 'insertMatch' || cmdName.toLowerCase().includes('snippet') || cmdName === 'startAutocomplete') {
                    window.allowBulkInsert = true;
                }
            });

            editor.commands.on('afterExec', function(e) {
                wrapCompleter();
                var cmdName = (e.command && e.command.name) ? e.command.name : '';
                if (cmdName === 'insertMatch' || cmdName.toLowerCase().includes('snippet')) {
                    setTimeout(function() {
                        window.allowBulkInsert = false;
                    }, 120);
                }
            });

            editor.on('focus', wrapCompleter);

            // 6. Sensor Heurístico de Precisão (Delta Inspector)
            // Desfaz automaticamente qualquer inserção em bloco de código que não seja digitação manual
            editor.session.on('change', function(delta) {
                if (isUndoing || window.allowBulkInsert) return;

                // Se o popup de autocompletion nativo do Ace estiver em uso, permite a inserção
                if (editor.completer && (editor.completer.activated || (editor.completer.popup && editor.completer.popup.isOpen))) {
                    return;
                }

                if (delta.action === 'insert') {
                    var isMultiLine = delta.lines && delta.lines.length > 1;
                    var textLen = (delta.lines) ? delta.lines.join('').length : 0;
                    var tempoDesdeKeydown = Date.now() - ultimoKeydownTime;

                    // Verifica se a inserção consiste apenas em espaços em branco ou quebras de linha (Enter, Tab, auto-indentação)
                    var apenasEspacosOuQuebras = (delta.lines) ? delta.lines.every(function(linha) {
                        return /^\s*$/.test(linha);
                    }) : false;

                    // Se for apenas espaços, quebra de linha ou indentação automática do Ace: É 100% LEGÍTIMO!
                    if (apenasEspacosOuQuebras) {
                        return;
                    }

                    // Se for digitação manual normal de código (1 caractere por vez ou 2 para snippets como "" ou ())
                    // e houve tecla física pressionada recentemente: É 100% LEGÍTIMO!
                    if (textLen <= 2 && !isMultiLine && tempoDesdeKeydown < 500) {
                        return;
                    }

                    // Se contém código real (letras/símbolos) em bloco (> 2 chars ou multilinhas ou sem keydown recente):
                    // Bloqueia e desfaz imediatamente (arrasto de outra janela ou injeção externa)
                    isUndoing = true;
                    setTimeout(function() {
                        try {
                            editor.session.undo();
                        } catch(err) {}
                        isUndoing = false;
                        mostrarAvisoBloqueio();
                    }, 0);
                }
            });

            // 7. Proteção contra execução no console DevTools (editor.setValue)
            var originalSetValue = editor.setValue.bind(editor);
            editor.setValue = function(val, cursorPos) {
                if (!window.allowBulkInsert && travaColarAtiva) {
                    mostrarAvisoBloqueio();
                    return;
                }
                return originalSetValue(val, cursorPos);
            };
        }

        // Alternar Tab de Arquivo
        function alternarArquivo(novoArquivo) {
            if (novoArquivo === arquivoAtual) return;
            salvarCodigo(false);

            fetch('editor.php?get_file_content=' + encodeURIComponent(novoArquivo))
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    arquivoAtual = novoArquivo;
                    var contentText = data.content_base64 ? base64ToUtf8(data.content_base64) : data.content;
                    window.allowBulkInsert = true;
                    editor.setValue(contentText, -1);
                    window.allowBulkInsert = false;
                    editor.session.setMode("ace/mode/" + data.mode);
                    document.getElementById('currentFileName').innerText = novoArquivo;
                    
                    var newUrl = 'uploads/' + encodeURIComponent(pastaUsuario) + '/' + novoArquivo;
                    previewFrame.setAttribute('data-src', newUrl);
                    previewFrame.src = newUrl + '?t=' + new Date().getTime();
                    document.getElementById('linkNovaAba').href = newUrl;
                    document.getElementById('previewUrlLabel').innerText = newUrl;

                    // Atualiza classe active na barra de abas
                    var tabs = document.querySelectorAll('.tab-item');
                    tabs.forEach(t => {
                        if (t.innerText.trim() === novoArquivo.split('/').pop()) {
                            t.classList.add('active');
                        } else {
                            t.classList.remove('active');
                        }
                    });

                    logConsole('<span class="text-info">Arquivo alternado para: ' + novoArquivo + '</span>');
                }
            })
            .catch(err => {
                console.error("Erro ao alternar arquivo:", err);
            });
        }

        // Salvar via AJAX com Base64 e JSON Payload (Bypassa totalmente ModSecurity HTTP 406)
        function salvarCodigo(callbackExecutar) {
            if (isSaving) return;
            isSaving = true;

            saveStatus.className = "save-badge badge bg-warning-subtle text-warning border border-warning-subtle show";
            saveStatus.innerHTML = '<i class="bi bi-hourglass-split me-1"></i> Salvando...';

            var codeValue = editor.getValue();
            var payload = {
                ajax_save: '1',
                file_b64: utf8ToBase64(arquivoAtual),
                codigo_base64: utf8ToBase64(codeValue)
            };

            fetch('editor.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify(payload)
            })
            .then(res => {
                if (!res.ok) {
                    throw new Error('HTTP ' + res.status);
                }
                return res.json();
            })
            .then(data => {
                isSaving = false;
                if (data.success) {
                    saveStatus.className = "save-badge badge bg-success-subtle text-success border border-success-subtle show";
                    saveStatus.innerHTML = '<i class="bi bi-check-circle me-1"></i> ' + data.msg;
                    setTimeout(() => { saveStatus.classList.remove('show'); }, 3000);

                    if (callbackExecutar) {
                        recarregarIframe();
                    }
                } else {
                    saveStatus.className = "save-badge badge bg-danger-subtle text-danger border border-danger-subtle show";
                    saveStatus.innerHTML = '<i class="bi bi-exclamation-triangle me-1"></i> ' + data.msg;
                }
            })
            .catch(err => {
                isSaving = false;
                console.error('Erro ao salvar:', err);
                saveStatus.className = "save-badge badge bg-danger-subtle text-danger border border-danger-subtle show";
                saveStatus.innerHTML = '<i class="bi bi-exclamation-triangle me-1"></i> Erro ao salvar (' + err.message + ')';
            });
        }

        function executarPreview() {
            salvarCodigo(true);
            logConsole('<span class="text-primary">[' + new Date().toLocaleTimeString() + '] Script executado: ' + arquivoAtual + '</span>');
        }

        function recarregarIframe() {
            var rawUrl = previewFrame.getAttribute('data-src') || previewFrame.src;
            var base = rawUrl.split('?')[0];
            previewFrame.src = base + '?t=' + new Date().getTime();
        }

        function formatarCodigo() {
            var val = editor.getValue();
            var mode = editor.session.getMode().$id;
            var formatted = val;

            if (mode.includes('html') || mode.includes('php')) {
                formatted = html_beautify(val, { indent_size: 4 });
            } else if (mode.includes('css')) {
                formatted = css_beautify(val, { indent_size: 4 });
            } else if (mode.includes('javascript') || mode.includes('json')) {
                formatted = js_beautify(val, { indent_size: 4 });
            }

            window.allowBulkInsert = true;
            editor.setValue(formatted, -1);
            window.allowBulkInsert = false;
            logConsole('<span class="text-success"><i class="bi bi-magic"></i> Código formatado automaticamente!</span>');
        }

        function logConsole(html) {
            var cb = document.getElementById('consoleBody');
            cb.innerHTML += '<br>' + html;
            cb.scrollTop = cb.scrollHeight;
        }

        function limparConsole() {
            document.getElementById('consoleBody').innerHTML = '<span class="text-secondary">Console limpo.</span>';
        }

        function mudarTema(theme) {
            editor.setTheme(theme);
        }

        // Atalhos de Teclado
        document.addEventListener('keydown', function(e) {
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') {
                e.preventDefault();
                salvarCodigo(false);
            }
            if (e.key === 'F5') {
                e.preventDefault();
                executarPreview();
            }
            if (e.shiftKey && e.altKey && e.key.toLowerCase() === 'f') {
                e.preventDefault();
                formatarCodigo();
            }
        });

        // Split view drag
        var previewPane = document.getElementById('previewPane');
        var resizer = document.getElementById('resizer');
        var isPreviewVisible = true;

        function togglePreviewSplit() {
            isPreviewVisible = !isPreviewVisible;
            previewPane.style.display = isPreviewVisible ? 'flex' : 'none';
            resizer.style.display = isPreviewVisible ? 'block' : 'none';
            editor.resize();
        }

        var isDragging = false;
        var workspace = document.getElementById('workspace');
        var editorPane = document.getElementById('editorPane');

        resizer.addEventListener('mousedown', function() {
            isDragging = true;
            resizer.classList.add('dragging');
            document.body.style.cursor = 'col-resize';
            previewFrame.style.pointerEvents = 'none';
        });

        document.addEventListener('mousemove', function(e) {
            if (!isDragging) return;
            var newWidth = (e.clientX / workspace.clientWidth) * 100;
            if (newWidth > 15 && newWidth < 85) {
                editorPane.style.flex = 'none';
                editorPane.style.width = newWidth + '%';
                previewPane.style.width = (100 - newWidth) + '%';
                editor.resize();
            }
        });

        document.addEventListener('mouseup', function() {
            if (isDragging) {
                isDragging = false;
                resizer.classList.remove('dragging');
                document.body.style.cursor = 'default';
                previewFrame.style.pointerEvents = 'auto';
                editor.resize();
            }
        });
    </script>
</body>
</html>