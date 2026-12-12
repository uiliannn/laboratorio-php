<?php
require 'config.php';
verificarAdmin();

// A chave da API do Gemini é configurada pelo professor na interface do auditor
// (armazenada na tabela `configuracoes`) ou via variável de ambiente LAB_GEMINI_API_KEY.
$chaveGeminiAtual = getenv('LAB_GEMINI_API_KEY') ?: '';
if (empty(obterConfig('gemini_api_key')) && !empty($chaveGeminiAtual)) {
    salvarConfig('gemini_api_key', $chaveGeminiAtual);
}

// ---------------- API AJAX ----------------
if (isset($_GET['api'])) {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');

    $action = $_GET['api'];

    // 1. Salvar Chave Gemini
    if ($action === 'salvar_chave' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $novaChave = trim($_POST['chave'] ?? '');
        if (!empty($novaChave)) {
            salvarConfig('gemini_api_key', $novaChave);
            echo json_encode(['success' => true, 'msg' => 'Chave do Gemini atualizada com sucesso!']);
        } else {
            echo json_encode(['success' => false, 'msg' => 'Chave inválida.']);
        }
        exit;
    }

    // 2. Excluir Arquivo de Aluno
    if ($action === 'excluir' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $pastaAluno = preg_replace('/[^a-zA-Z0-9_-]/', '', $_POST['pasta_aluno'] ?? '');
        $arquivo = str_replace(['..', '/', '\\'], '', $_POST['arquivo'] ?? '');

        if (!$pastaAluno || !$arquivo) {
            echo json_encode(['success' => false, 'msg' => 'Parâmetros inválidos.']);
            exit;
        }

        $caminhoArquivo = realpath("uploads/" . $pastaAluno . "/" . $arquivo);
        $baseAluno = realpath("uploads/" . $pastaAluno);

        if ($caminhoArquivo && $baseAluno && strpos($caminhoArquivo, $baseAluno) === 0 && file_exists($caminhoArquivo)) {
            if (@unlink($caminhoArquivo)) {
                echo json_encode(['success' => true, 'msg' => "Arquivo '$arquivo' excluído com sucesso!"]);
            } else {
                echo json_encode(['success' => false, 'msg' => 'Erro de permissão ao excluir o arquivo.']);
            }
        } else {
            echo json_encode(['success' => false, 'msg' => 'Arquivo não encontrado no servidor.']);
        }
        exit;
    }

    // 3. Obter Código do Aluno
    if ($action === 'obter_codigo') {
        $pastaAluno = preg_replace('/[^a-zA-Z0-9_-]/', '', $_GET['pasta_aluno'] ?? '');
        $arquivo = str_replace(['..', '/', '\\'], '', $_GET['arquivo'] ?? '');

        $caminhoArquivo = realpath("uploads/" . $pastaAluno . "/" . $arquivo);
        $baseAluno = realpath("uploads/" . $pastaAluno);

        if ($caminhoArquivo && $baseAluno && strpos($caminhoArquivo, $baseAluno) === 0 && file_exists($caminhoArquivo)) {
            $codigo = file_get_contents($caminhoArquivo);
            echo json_encode(['success' => true, 'codigo' => $codigo]);
        } else {
            echo json_encode(['success' => false, 'msg' => 'Arquivo inexistente.']);
        }
        exit;
    }

    // 4. Escanear e Analisar com Gemini / Heurística
    if ($action === 'escanear') {
        $horas = isset($_GET['horas']) ? (int)$_GET['horas'] : 24;
        $filtroArquivo = strtolower(trim($_GET['arquivo'] ?? ''));
        $filtroTurma = trim($_GET['turma'] ?? 'TODAS');
        $usarGemini = isset($_GET['usar_gemini']) ? ($_GET['usar_gemini'] === '1') : true;

        $chaveGemini = obterConfig('gemini_api_key', '');

        // Busca alunos
        $sqlAlunos = "SELECT id, nome, email, turma, pasta_raiz FROM usuarios WHERE tipo = 'aluno'";
        $paramsAlunos = [];
        if ($filtroTurma !== 'TODAS' && !empty($filtroTurma)) {
            $sqlAlunos .= " AND turma = ?";
            $paramsAlunos[] = $filtroTurma;
        }
        $sqlAlunos .= " ORDER BY nome ASC";

        $stmtAl = $pdo->prepare($sqlAlunos);
        $stmtAl->execute($paramsAlunos);
        $alunos = $stmtAl->fetchAll();

        $agora = time();
        $limiteTimestamp = ($horas > 0) ? ($agora - ($horas * 3600)) : 0;

        $arquivosParaAnalisar = [];

        foreach ($alunos as $al) {
            $dirAluno = "uploads/" . $al['pasta_raiz'];
            if (!is_dir($dirAluno)) continue;

            $itens = scandir($dirAluno);
            foreach ($itens as $it) {
                if ($it === '.' || $it === '..') continue;
                $caminhoCompleto = $dirAluno . DIRECTORY_SEPARATOR . $it;

                if (is_file($caminhoCompleto)) {
                    $ext = strtolower(pathinfo($it, PATHINFO_EXTENSION));
                    if (!in_array($ext, ['php', 'html', 'js'])) continue;

                    if (!empty($filtroArquivo) && $filtroArquivo !== '*' && strpos(strtolower($it), $filtroArquivo) === false) {
                        continue;
                    }

                    $mtime = filemtime($caminhoCompleto);
                    if ($horas > 0 && $mtime < $limiteTimestamp) {
                        continue;
                    }

                    $arquivosParaAnalisar[] = [
                        'aluno_id' => $al['id'],
                        'aluno_nome' => $al['nome'],
                        'aluno_email' => $al['email'],
                        'aluno_turma' => $al['turma'] ?? '3A',
                        'pasta_aluno' => $al['pasta_raiz'],
                        'arquivo' => $it,
                        'caminho' => $caminhoCompleto,
                        'mtime' => $mtime,
                        'mtime_formatado' => formatarTempoRelativo($mtime)
                    ];
                }
            }
        }

        // Analisa cada arquivo
        $resultados = [];
        foreach ($arquivosParaAnalisar as $item) {
            $codigo = file_get_contents($item['caminho']);
            $analise = null;

            if ($usarGemini && !empty($chaveGemini)) {
                $analise = chamarGeminiAI($chaveGemini, $codigo, $item['arquivo']);
            }

            if (!$analise) {
                $analise = analisarHeuristicaLocal($codigo);
            }

            $item['analise'] = $analise;
            $resultados[] = $item;
        }

        // Ordena da maior probabilidade de IA para a menor
        usort($resultados, function($a, $b) {
            $sa = $a['analise']['probabilidade_ia'] ?? 0;
            $sb = $b['analise']['probabilidade_ia'] ?? 0;
            return $sb <=> $sa;
        });

        echo json_encode([
            'success' => true,
            'total' => count($resultados),
            'horas_filtro' => $horas,
            'resultados' => $resultados
        ]);
        exit;
    }
}

// ---------------- FUNÇÕES AUXILIARES ----------------
function formatarTempoRelativo($timestamp) {
    $diff = time() - $timestamp;
    if ($diff < 60) return "Agora mesmo";
    if ($diff < 3600) return "Há " . round($diff / 60) . " min";
    if ($diff < 86400) return "Há " . round($diff / 3600) . " horas";
    if ($diff < 172800) return "Ontem às " . date('H:i', $timestamp);
    return date('d/m/Y H:i', $timestamp);
}

function chamarGeminiAI($apiKey, $codigo, $arquivoNome) {
    $prompt = "Você é um perito em análise forense de código acadêmico de programação (nível escolar/técnico). " .
              "Analise o arquivo '$arquivoNome' e determine se foi gerado por IA (ChatGPT, Claude, Copilot, DeepSeek). " .
              "Considere sinais como: comentários didáticos excessivos explicando cada linha, resquícios de formatação Markdown (**texto**), " .
              "construções defensivas avançadas (strict_types, filter_input) incomuns para alunos iniciantes, e indentação perfeita. " .
              "Retorne EXCLUSIVAMENTE um JSON sem markdown: " .
              "{\"probabilidade_ia\": <0 a 100>, \"nivel\": \"<ALTO|MEDIO|BAIXO>\", \"resumo\": \"<explicação em português>\", \"evidencias\": [\"ponto 1\", \"ponto 2\"], \"trechos_suspeitos\": [\"trecho 1\"]}";

    $payload = json_encode([
        'contents' => [
            ['parts' => [['text' => $prompt . "\n\nCódigo:\n" . substr($codigo, 0, 5000)]]]
        ],
        'generationConfig' => [
            'temperature' => 0.2,
            'responseMimeType' => 'application/json'
        ]
    ]);

    $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-3.8-flash:generateContent?key=" . urlencode($apiKey);

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_TIMEOUT, 8);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode === 200 && $response) {
        $resData = json_decode($response, true);
        if (isset($resData['candidates'][0]['content']['parts'][0]['text'])) {
            $txt = $resData['candidates'][0]['content']['parts'][0]['text'];
            $clean = trim(preg_replace('/^```json|```$/', '', trim($txt)));
            $parsed = json_decode($clean, true);
            if ($parsed && isset($parsed['probabilidade_ia'])) {
                $parsed['fonte'] = 'Gemini 3.8 Flash';
                return $parsed;
            }
        }
    }
    return null;
}

function analisarHeuristicaLocal($codigo) {
    $score = 0;
    $evidencias = [];
    $trechos = [];

    // 1. Resíduo de Markdown de LLM (**texto** ou ```)
    if (preg_match_all('/\*\*[a-zA-Z0-9À-ÿ\s_\-!?:.]+\*\*/', $codigo, $matches)) {
        $score += 35;
        $qtd = count($matches[0]);
        $evidencias[] = "Resíduo de Markdown de IA ($qtd ocorrências de '**texto**' em vez de tags HTML <strong>)";
        $trechos = array_slice($matches[0], 0, 3);
    }
    if (preg_match('/```[a-zA-Z]*|```/', $codigo)) {
        $score += 35;
        $evidencias[] = "Bloco com crases triplas (```) típico de cópia de chat de IA";
    }

    // 2. Comentários didáticos clássicos de IA
    $padroes = [
        '/\/\/\s*(recebe|obtem|coleta|captura)\s+(os|as|o|a)?\s*(dados|valores|notas|entradas)/i' => 'Comentário didático de captura de inputs',
        '/\/\/\s*verifica\s+se\s+(o\s+formul[aá]rio|a\s+requisi[cç][aã]o|o\s+m[eé]todo|o\s+post)/i' => 'Comentário didático de verificação de POST',
        '/\/\/\s*calcula\s+(a\s+m[eé]dia|o\s+total|o\s+resultado|os\s+valores)/i' => 'Comentário didático explicando cálculo',
        '/\/\/\s*(defini[cç][aã]o|define)\s+(da|do|de)\s*(m[eé]dia|limite|nota)/i' => 'Comentário definindo constante de aprovação',
        '/\/\/\s*(exibe|imprime|mostra|renderiza)\s+(o\s+resultado|a\s+mensagem|os\s+dados)/i' => 'Comentário didático de exibição de resultado',
        '/\/\/\s*(formata|formata[cç][aã]o)\s+(a\s+m[eé]dia|o\s+n[uú]mero|para\s+mostrar)/i' => 'Comentário explicando formatação com number_format'
    ];

    $contComent = 0;
    foreach ($padroes as $regex => $desc) {
        if (preg_match($regex, $codigo, $m)) {
            $contComent++;
            $trechos[] = trim($m[0]);
        }
    }
    if ($contComent >= 3) {
        $score += min(35, 15 + ($contComent * 6));
        $evidencias[] = "$contComent comentários explicativos no padrão clássico de respostas de IA";
    } elseif ($contComent >= 1) {
        $score += 10;
        $evidencias[] = "Comentário didático formal no estilo IA";
    }

    // 3. DocBlocks formais
    if (preg_match('/\/\*\*[\s\S]*?@param[\s\S]*?@return[\s\S]*?\*\//i', $codigo)) {
        $score += 25;
        $evidencias[] = "DocBlock PHPDoc profissional (@param, @return) incomum para alunos iniciantes";
    }

    // 4. Recursos avançados
    $avancados = [];
    if (preg_match('/declare\s*\(\s*strict_types\s*=\s*1\s*\);/i', $codigo)) $avancados[] = 'strict_types';
    if (preg_match('/filter_input\s*\(/i', $codigo)) $avancados[] = 'filter_input()';
    if (preg_match('/filter_var\s*\(/i', $codigo)) $avancados[] = 'filter_var()';
    if (preg_match('/try\s*\{[\s\S]*?\}\s*catch\s*\(\s*(Throwable|Exception)\s+\$/i', $codigo)) $avancados[] = 'try/catch com Throwable';

    if (!empty($avancados)) {
        $score += min(30, count($avancados) * 15);
        $evidencias[] = "Construções avançadas de mercado: " . implode(', ', $avancados);
    }

    $score = min(100, max(0, $score));
    $nivel = ($score >= 60) ? 'ALTO' : (($score >= 30) ? 'MEDIO' : 'BAIXO');

    return [
        'probabilidade_ia' => $score,
        'nivel' => $nivel,
        'resumo' => "Análise Forense Local: $score% de probabilidade de código gerado por IA com base em sintaxe e padrões.",
        'evidencias' => $evidencias,
        'trechos_suspeitos' => $trechos,
        'fonte' => 'Motor Forense Local'
    ];
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <meta name="theme-color" content="#0f172a">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <title>Auditor IA Mobile - Lab PHP</title>
    <!-- Bootstrap 5 & Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Fira+Code:wght@400;500&display=swap" rel="stylesheet">

    <style>
        :root {
            --bg-body: #0b0f19;
            --bg-card: #182234;
            --bg-input: #0f172a;
            --border-color: #27354d;
            --accent: #6366f1;
        }

        body {
            background-color: var(--bg-body);
            color: #f8fafc;
            font-family: 'Inter', sans-serif;
            padding-bottom: 80px;
            -webkit-tap-highlight-color: transparent;
        }

        .navbar-mobile {
            background-color: var(--bg-card);
            border-bottom: 1px solid var(--border-color);
            position: sticky;
            top: 0;
            z-index: 1000;
        }

        .card-custom {
            background-color: var(--bg-card);
            border: 1px solid var(--border-color);
            border-radius: 14px;
        }

        .form-control-custom, .form-select-custom {
            background-color: var(--bg-input);
            border: 1px solid var(--border-color);
            color: #f8fafc;
            border-radius: 10px;
        }
        .form-control-custom:focus, .form-select-custom:focus {
            background-color: var(--bg-input);
            border-color: var(--accent);
            color: #f8fafc;
            box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.25);
        }

        .badge-alto {
            background-color: #ef4444;
            color: white;
            font-weight: 700;
        }
        .badge-medio {
            background-color: #f59e0b;
            color: #111827;
            font-weight: 700;
        }
        .badge-baixo {
            background-color: #10b981;
            color: white;
            font-weight: 700;
        }

        .card-aluno {
            transition: transform 0.15s ease, border-color 0.15s ease;
            cursor: pointer;
        }
        .card-aluno:active {
            transform: scale(0.99);
        }
        .card-aluno.border-alto {
            border-left: 5px solid #ef4444 !important;
        }
        .card-aluno.border-medio {
            border-left: 5px solid #f59e0b !important;
        }
        .card-aluno.border-baixo {
            border-left: 5px solid #10b981 !important;
        }

        .code-box {
            font-family: 'Fira Code', monospace;
            background: #060911;
            color: #e2e8f0;
            font-size: 0.82rem;
            line-height: 1.5;
            border-radius: 8px;
            padding: 12px;
            max-height: 55vh;
            overflow: auto;
            white-space: pre;
            border: 1px solid #1e293b;
        }

        .evidence-pill {
            font-size: 0.75rem;
            background: #0f172a;
            border: 1px solid #334155;
            color: #cbd5e1;
            padding: 3px 8px;
            border-radius: 6px;
            display: inline-block;
            margin: 2px;
        }

        /* Modal Fullscreen no Mobile */
        @media (max-width: 768px) {
            .modal-dialog-mobile {
                margin: 0;
                width: 100vw;
                height: 100vh;
                max-width: 100vw;
            }
            .modal-content-mobile {
                height: 100vh;
                border-radius: 0;
            }
        }
    </style>
</head>
<body>

    <!-- Header Navbar Mobile -->
    <header class="navbar-mobile py-2 px-3 shadow-sm d-flex align-items-center justify-content-between">
        <div class="d-flex align-items-center gap-2">
            <a href="admin.php" class="btn btn-sm btn-outline-secondary py-1 px-2 text-white border-0" title="Voltar ao Painel">
                <i class="bi bi-arrow-left fs-5"></i>
            </a>
            <div>
                <div class="fw-bold fs-6 d-flex align-items-center gap-1 text-warning">
                    <i class="bi bi-robot"></i> Auditor IA Mobile
                </div>
                <small class="text-secondary" style="font-size: 0.72rem;">Auditoria de código dos alunos</small>
            </div>
        </div>
        <div class="d-flex align-items-center gap-2">
            <button type="button" class="btn btn-sm btn-outline-secondary py-1 px-2 text-light" data-bs-toggle="modal" data-bs-target="#modalConfig" title="Configurar Gemini">
                <i class="bi bi-gear-fill"></i>
            </button>
            <a href="home.php" class="btn btn-sm btn-primary py-1 px-2 fw-semibold" style="font-size: 0.8rem;">
                <i class="bi bi-terminal me-1"></i> Lab
            </a>
        </div>
    </header>

    <div class="container py-3">

        <!-- Card de Filtros com Seleção de Tempo -->
        <div class="card card-custom p-3 mb-3 shadow-sm">
            <h6 class="fw-bold mb-3 d-flex align-items-center gap-2 text-light">
                <i class="bi bi-funnel-fill text-primary"></i> Filtros de Varredura
            </h6>

            <div class="row g-2">
                <!-- 1. TEMPO DE MODIFICAÇÃO (DESTAQUE) -->
                <div class="col-12 col-md-4">
                    <label class="form-label small fw-semibold text-warning mb-1">
                        <i class="bi bi-clock-history me-1"></i> Modificado há quanto tempo?
                    </label>
                    <select id="filtroHoras" class="form-select form-select-custom form-select-sm">
                        <option value="6">⏱️ Últimas 6 horas</option>
                        <option value="12">⏱️ Últimas 12 horas</option>
                        <option value="24" selected>⏱️ Últimas 24 horas (Hoje)</option>
                        <option value="72">📅 Últimos 3 dias</option>
                        <option value="168">📅 Últimos 7 dias (1 semana)</option>
                        <option value="0">🌐 Todos os arquivos (Sem limite)</option>
                    </select>
                </div>

                <!-- 2. NOME DO ARQUIVO -->
                <div class="col-6 col-md-4">
                    <label class="form-label small fw-semibold text-secondary mb-1">
                        <i class="bi bi-file-code me-1"></i> Arquivo Alvo:
                    </label>
                    <input type="text" id="filtroArquivo" class="form-control form-control-custom form-control-sm" placeholder="ex: teste.php (ou vazio)">
                </div>

                <!-- 3. TURMA -->
                <div class="col-6 col-md-4">
                    <label class="form-label small fw-semibold text-secondary mb-1">
                        <i class="bi bi-people me-1"></i> Turma:
                    </label>
                    <select id="filtroTurma" class="form-select form-select-custom form-select-sm">
                        <option value="TODAS" selected>Todas as Turmas</option>
                        <option value="3A">Turma 3A</option>
                        <option value="3B">Turma 3B</option>
                        <option value="3C">Turma 3C</option>
                        <option value="2A">Turma 2A</option>
                        <option value="2B">Turma 2B</option>
                        <option value="1A">Turma 1A</option>
                    </select>
                </div>
            </div>

            <!-- Botão Escanear -->
            <button type="button" id="btnEscanear" class="btn btn-warning w-100 fw-bold py-2 mt-3 shadow-sm d-flex align-items-center justify-content-center gap-2" onclick="iniciarVarredura()">
                <i class="bi bi-stars fs-5"></i>
                <span>Escanear com Gemini 3.8</span>
            </button>
        </div>

        <!-- Indicador de Carregamento -->
        <div id="loadingBox" class="text-center py-4 d-none">
            <div class="spinner-border text-warning" role="status" style="width: 2.5rem; height: 2.5rem;"></div>
            <div class="mt-2 fw-semibold text-light">Analisando arquivos com Gemini...</div>
            <small class="text-secondary">Consultando alunos e verificando códigos recentes</small>
        </div>

        <!-- Contador e Resumo -->
        <div id="resumoBar" class="d-none mb-3 d-flex align-items-center justify-content-between px-2">
            <div class="small text-secondary" id="txtTotalEncontrados"></div>
            <div class="d-flex gap-1" id="badgesResumo"></div>
        </div>

        <!-- Lista Dinâmica de Cards dos Alunos -->
        <div id="listaResultados" class="d-flex flex-column gap-3">
            <div class="text-center py-5 text-secondary">
                <i class="bi bi-search fs-1 opacity-50"></i>
                <p class="mt-2">Escolha o tempo de modificação acima e toque em <b>Escanear</b>.</p>
            </div>
        </div>

    </div>

    <!-- Modal de Inspeção de Código (Mobile-Optimized) -->
    <div class="modal fade" id="modalInspecionar" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-dialog-mobile modal-lg">
            <div class="modal-content modal-content-mobile bg-dark text-light border-secondary">
                <div class="modal-header border-secondary py-2">
                    <div>
                        <h6 class="modal-title fw-bold text-warning mb-0" id="modalTituloAluno">Inspecionar Aluno</h6>
                        <small class="text-secondary" id="modalSubtituloArquivo"></small>
                    </div>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>

                <div class="modal-body p-3">
                    <!-- Card de Diagnóstico da IA -->
                    <div class="card bg-secondary bg-opacity-25 border-0 rounded-3 p-3 mb-3">
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <span class="fw-bold small text-light">Veredito da IA:</span>
                            <span id="modalBadgeScore" class="badge"></span>
                        </div>
                        <div id="modalResumoIA" class="small text-light mb-2"></div>
                        <div class="small fw-semibold text-secondary mb-1">Evidências Encontradas:</div>
                        <div id="modalEvidenciasLista" class="d-flex flex-wrap gap-1"></div>
                    </div>

                    <!-- Visualizador do Código -->
                    <div class="d-flex align-items-center justify-content-between mb-1">
                        <span class="small fw-bold text-secondary">Código PHP do Aluno:</span>
                        <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" onclick="copiarCodigoModal()">
                            <i class="bi bi-clipboard me-1"></i> Copiar
                        </button>
                    </div>
                    <pre class="code-box" id="modalCodigoCorpo">Carregando código...</pre>
                </div>

                <div class="modal-footer border-secondary py-2 d-flex justify-content-between">
                    <button type="button" id="modalBtnExcluir" class="btn btn-danger btn-sm fw-bold px-3">
                        <i class="bi bi-trash-fill me-1"></i> Excluir do Servidor
                    </button>
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Fechar</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Configurações (Chave Gemini) -->
    <div class="modal fade" id="modalConfig" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content bg-dark text-light border-secondary">
                <div class="modal-header border-secondary">
                    <h6 class="modal-title fw-bold"><i class="bi bi-key-fill text-warning me-1"></i> Chave da API do Gemini</h6>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <label class="form-label small text-secondary">Chave API Google Gemini:</label>
                    <input type="text" id="inputChaveGemini" class="form-control form-control-custom font-monospace" value="<?php echo htmlspecialchars($chaveGeminiAtual); ?>">
                    <div class="form-text text-secondary" style="font-size: 0.75rem;">
                        Essa chave é usada pelo servidor para auditar os códigos dos alunos automaticamente.
                    </div>
                </div>
                <div class="modal-footer border-secondary">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn btn-warning btn-sm fw-bold" onclick="salvarChaveGemini()">Salvar Chave</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Scripts Bootstrap e Lógica da Aplicação -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        var itemInspecionado = null;
        var modalInspecionar = new bootstrap.Modal(document.getElementById('modalInspecionar'));

        async function iniciarVarredura() {
            var btn = document.getElementById('btnEscanear');
            var loading = document.getElementById('loadingBox');
            var lista = document.getElementById('listaResultados');
            var resumoBar = document.getElementById('resumoBar');

            var horas = document.getElementById('filtroHoras').value;
            var arquivo = document.getElementById('filtroArquivo').value.trim();
            var turma = document.getElementById('filtroTurma').value;

            btn.disabled = true;
            loading.classList.remove('d-none');
            lista.innerHTML = '';
            resumoBar.classList.add('d-none');

            try {
                var url = 'auditor.php?api=escanear&horas=' + encodeURIComponent(horas) +
                          '&arquivo=' + encodeURIComponent(arquivo) +
                          '&turma=' + encodeURIComponent(turma);

                var resp = await fetch(url);
                var data = await resp.json();

                loading.classList.add('d-none');
                btn.disabled = false;

                if (!data.success || !data.resultados || data.resultados.length === 0) {
                    lista.innerHTML = `
                        <div class="card card-custom p-4 text-center text-secondary">
                            <i class="bi bi-info-circle fs-2 text-info mb-2"></i>
                            <h6>Nenhum arquivo encontrado</h6>
                            <p class="small mb-0">Nenhum aluno modificou arquivos com esses critérios no período selecionado.</p>
                        </div>
                    `;
                    return;
                }

                // Renderiza contadores
                var total = data.resultados.length;
                var altos = data.resultados.filter(r => (r.analise && r.analise.nivel === 'ALTO')).length;
                var medios = data.resultados.filter(r => (r.analise && r.analise.nivel === 'MEDIO')).length;

                document.getElementById('txtTotalEncontrados').innerText = total + ' arquivo(s) encontrado(s)';
                document.getElementById('badgesResumo').innerHTML = `
                    <span class="badge badge-alto">${altos} Alto</span>
                    <span class="badge badge-medio">${medios} Médio</span>
                `;
                resumoBar.classList.remove('d-none');

                // Renderiza Cards dos Alunos
                var html = '';
                data.resultados.forEach((res, index) => {
                    var an = res.analise || {};
                    var score = an.probabilidade_ia || 0;
                    var nivel = an.nivel || 'BAIXO';
                    var fonte = an.fonte || 'Heurística';

                    var badgeClass = (nivel === 'ALTO') ? 'badge-alto' : ((nivel === 'MEDIO') ? 'badge-medio' : 'badge-baixo');
                    var borderClass = (nivel === 'ALTO') ? 'border-alto' : ((nivel === 'MEDIO') ? 'border-medio' : 'border-baixo');

                    var evidenciasHtml = '';
                    if (an.evidencias && an.evidencias.length > 0) {
                        an.evidencias.forEach(ev => {
                            evidenciasHtml += `<span class="evidence-pill">${ev}</span>`;
                        });
                    }

                    html += `
                        <div class="card card-custom card-aluno ${borderClass} p-3 shadow-sm" id="card-${index}">
                            <div class="d-flex justify-content-between align-items-start mb-2">
                                <div>
                                    <h6 class="fw-bold mb-0 text-white">${res.aluno_nome}</h6>
                                    <small class="text-secondary"><i class="bi bi-mortarboard me-1"></i>Turma ${res.aluno_turma} • <i class="bi bi-clock me-1"></i>${res.mtime_formatado}</small>
                                </div>
                                <span class="badge ${badgeClass} fs-6 py-1 px-2">
                                    ${score}% IA
                                </span>
                            </div>

                            <div class="d-flex align-items-center gap-2 mb-2">
                                <span class="badge bg-dark border border-secondary text-info font-monospace py-1 px-2">
                                    <i class="bi bi-file-earmark-code me-1"></i>${res.arquivo}
                                </span>
                                <small class="text-secondary opacity-75" style="font-size: 0.72rem;">${fonte}</small>
                            </div>

                            <p class="small text-light mb-2 opacity-90">${an.resumo || 'Análise concluída.'}</p>

                            <div class="mb-3 d-flex flex-wrap">${evidenciasHtml}</div>

                            <div class="d-flex gap-2">
                                <button type="button" class="btn btn-outline-warning btn-sm flex-fill fw-semibold py-2" onclick='abrirModalInspecao(${JSON.stringify(res)})'>
                                    <i class="bi bi-eye-fill me-1"></i> Inspecionar Código
                                </button>
                                <button type="button" class="btn btn-outline-danger btn-sm px-3 py-2" title="Excluir Arquivo" onclick="excluirArquivoCard('${res.pasta_aluno}', '${res.arquivo}', '${res.aluno_nome}', 'card-${index}')">
                                    <i class="bi bi-trash-fill"></i>
                                </button>
                            </div>
                        </div>
                    `;
                });

                lista.innerHTML = html;

            } catch (err) {
                loading.classList.add('d-none');
                btn.disabled = false;
                alert('Erro ao escanear: ' + err.message);
            }
        }

        async function abrirModalInspecao(item) {
            itemInspecionado = item;
            var an = item.analise || {};

            document.getElementById('modalTituloAluno').innerText = item.aluno_nome + ' (Turma ' + item.aluno_turma + ')';
            document.getElementById('modalSubtituloArquivo').innerText = item.arquivo + ' • ' + item.mtime_formatado;

            var score = an.probabilidade_ia || 0;
            var nivel = an.nivel || 'BAIXO';
            var badgeClass = (nivel === 'ALTO') ? 'badge-alto' : ((nivel === 'MEDIO') ? 'badge-medio' : 'badge-baixo');

            var badgeEl = document.getElementById('modalBadgeScore');
            badgeEl.className = 'badge ' + badgeClass;
            badgeEl.innerText = score + '% - ' + nivel;

            document.getElementById('modalResumoIA').innerText = an.resumo || '';

            var evidBox = document.getElementById('modalEvidenciasLista');
            evidBox.innerHTML = '';
            if (an.evidencias && an.evidencias.length > 0) {
                an.evidencias.forEach(ev => {
                    evidBox.innerHTML += `<span class="evidence-pill">${ev}</span>`;
                });
            } else {
                evidBox.innerHTML = '<span class="text-secondary small">Nenhuma evidência grave encontrada.</span>';
            }

            var preCodigo = document.getElementById('modalCodigoCorpo');
            preCodigo.innerText = 'Carregando código...';

            modalInspecionar.show();

            // Busca código completo
            try {
                var resp = await fetch('auditor.php?api=obter_codigo&pasta_aluno=' + encodeURIComponent(item.pasta_aluno) + '&arquivo=' + encodeURIComponent(item.arquivo));
                var data = await resp.json();
                if (data.success) {
                    preCodigo.innerText = data.codigo;
                } else {
                    preCodigo.innerText = 'Erro ao carregar código: ' + data.msg;
                }
            } catch (err) {
                preCodigo.innerText = 'Erro de comunicação ao obter código.';
            }

            // Ação do botão Excluir no modal
            var btnExcluir = document.getElementById('modalBtnExcluir');
            btnExcluir.onclick = function() {
                if (confirm(`Excluir permanentemente o arquivo '${item.arquivo}' de ${item.aluno_nome}?`)) {
                    executarExclusao(item.pasta_aluno, item.arquivo, function() {
                        modalInspecionar.hide();
                        iniciarVarredura();
                    });
                }
            };
        }

        async function excluirArquivoCard(pastaAluno, arquivo, nomeAluno, cardId) {
            if (confirm(`Excluir permanentemente o arquivo '${arquivo}' de ${nomeAluno}?`)) {
                executarExclusao(pastaAluno, arquivo, function() {
                    var el = document.getElementById(cardId);
                    if (el) el.remove();
                });
            }
        }

        async function executarExclusao(pastaAluno, arquivo, onSuccess) {
            var form = new FormData();
            form.append('pasta_aluno', pastaAluno);
            form.append('arquivo', arquivo);

            try {
                var resp = await fetch('auditor.php?api=excluir', {
                    method: 'POST',
                    body: form
                });
                var data = await resp.json();
                if (data.success) {
                    alert(data.msg);
                    if (onSuccess) onSuccess();
                } else {
                    alert('Erro: ' + data.msg);
                }
            } catch (err) {
                alert('Erro de comunicação: ' + err.message);
            }
        }

        function copiarCodigoModal() {
            var codigo = document.getElementById('modalCodigoCorpo').innerText;
            navigator.clipboard.writeText(codigo).then(() => {
                alert('Código copiado para a área de transferência!');
            });
        }

        async function salvarChaveGemini() {
            var chave = document.getElementById('inputChaveGemini').value.trim();
            if (!chave) {
                alert('Digite uma chave válida.');
                return;
            }

            var form = new FormData();
            form.append('chave', chave);

            try {
                var resp = await fetch('auditor.php?api=salvar_chave', {
                    method: 'POST',
                    body: form
                });
                var data = await resp.json();
                alert(data.msg);
                if (data.success) {
                    var modalEl = document.getElementById('modalConfig');
                    bootstrap.Modal.getInstance(modalEl).hide();
                }
            } catch (err) {
                alert('Erro ao salvar: ' + err.message);
            }
        }
    </script>
</body>
</html>
