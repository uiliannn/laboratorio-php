<?php
/**
 * ==========================================================================
 *  LABORATÓRIO PHP — MODELO DE CONFIGURAÇÃO (config.example.php)
 * ==========================================================================
 *  Este arquivo é um GUIA. Ele NÃO é usado pelo sistema.
 *
 *  COMO USAR:
 *    1. O arquivo config.php já vem com placeholders prontos — basta
 *       editá-lo diretamente (por FTP/cPanel) com as credenciais da sua
 *       hospedagem. Este exemplo serve de referência do que cada campo
 *       significa e onde obter cada valor.
 *
 *  REGRAS DE OURO:
 *    • NUNCA versione credenciais reais no Git/GitHub.
 *    • Prefira variáveis de ambiente (LAB_DB_*, LAB_CPANEL_*) quando
 *      a hospedagem permitir (setenv no .htaccess, .user.ini, etc).
 * ==========================================================================
 */

/* -------------------------------------------------------------------------
 * 1) BANCO DE DADOS PRINCIPAL DO SISTEMA
 * -------------------------------------------------------------------------
 * Crie o banco no cPanel (Bancos de Dados MySQL) e importe o script
 * database.sql (tabelas: usuarios, atividades, configuracoes).
 * Em hospedagens cPanel (HostGator etc.) o host é quase sempre 'localhost'
 * e o nome do banco/usuário recebe o prefixo da conta, ex.: cpaneluser_alunos.
 */
$host = getenv('LAB_DB_HOST') ?: 'localhost';              // ex.: 'localhost'
$db   = getenv('LAB_DB_NAME') ?: 'prefixo_laboratorio';    // ex.: 'cpaneluser_alunos'
$user = getenv('LAB_DB_USER') ?: 'prefixo_usuario_bd';     // ex.: 'cpaneluser_alunos'
$pass = getenv('LAB_DB_PASS') ?: 'senha_forte_aqui';       // senha do usuário acima

/* -------------------------------------------------------------------------
 * 2) BANCO COMPARTILHADO PADRÃO DOS ALUNOS
 * -------------------------------------------------------------------------
 * Usado nos arquivos conexao.php gerados dentro da pasta de cada aluno
 * (uploads/<aluno>/conexao.php) enquanto o banco individual do aluno não
 * é provisionado via cPanel. Cada aluno recebe o prefixo de tabela
 * exclusivo `aluno_{id}_` para separar seus projetos.
 */
define('DB_ALUNOS_HOST', getenv('LAB_ALUNOS_DB_HOST') ?: 'localhost');
define('DB_ALUNOS_NAME', getenv('LAB_ALUNOS_DB_NAME') ?: 'prefixo_sistemaalunos');
define('DB_ALUNOS_USER', getenv('LAB_ALUNOS_DB_USER') ?: 'prefixo_sistemaalunos');
define('DB_ALUNOS_PASS', getenv('LAB_ALUNOS_DB_PASS') ?: 'senha_forte_aqui');

/* -------------------------------------------------------------------------
 * 3) CPANEL UAPI — PROVISIONAMENTO DE BANCOS INDIVIDUAIS
 * -------------------------------------------------------------------------
 * O sistema cria, para cada aluno, um banco `<prefixo>_aluno<id>` e um
 * usuário `<prefixo>_a<id>` com ALL PRIVILEGES, via chamadas de loopback:
 *   https://127.0.0.1:2083/execute/Mysql/create_database
 *   https://127.0.0.1:2083/execute/Mysql/create_user
 *   https://127.0.0.1:2083/execute/Mysql/set_privileges_on_database
 *
 * Para gerar o token: cPanel > Segurança > "Gerenciar Tokens de API".
 * O usuário é o login da conta cPanel (ex.: 'cpaneluser').
 */
define('CPANEL_USER',  getenv('LAB_CPANEL_USER')  ?: 'usuario_cpanel');
define('CPANEL_TOKEN', getenv('LAB_CPANEL_TOKEN') ?: 'TOKEN_DE_API_AQUI');

/* -------------------------------------------------------------------------
 * 4) CONFIGURAÇÕES DINÂMICAS (ficam na tabela `configuracoes`)
 * -------------------------------------------------------------------------
 * O painel do professor (admin.php) gerencia estas chaves em tempo real:
 *   bloquear_colar                — trava anti-cola no editor (0/1)
 *   msg_bloqueio_colar            — mensagem exibida ao aluno ao tentar colar
 *   bloquear_upload_extensoes     — bloqueia extensões proibidas no upload (0/1)
 *   extensoes_bloqueadas_upload   — lista separada por vírgula
 *                                   (padrão: php,zip,phtml,php3,php4,php5,
 *                                   phar,rar,7z,tar,gz,js,html,htm)
 *   msg_bloqueio_upload           — mensagem exibida ao aluno
 *   bloquear_todo_upload          — desativa todo o upload (0/1)
 *   gemini_api_key                — chave da API Gemini usada no auditor.php
 * ==========================================================================
 */
