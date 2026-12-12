# 🧪 Laboratório PHP — Plataforma Educacional de Programação

> 🇧🇷 **Português** | [🇬🇧 English (abaixo)](#-laboratory-php--educational-programming-platform)

Plataforma web **educacional e gratuita** para o **ensino de programação em escolas públicas**. Cada aluno recebe, no servidor, uma **pasta isolada**, um **editor de código online (IDE)** e um **banco de dados MySQL individual** — bastando um navegador com internet para programar, sem instalar nada no computador da escola.

O projeto nasceu para **democratizar o ensino de tecnologia**: roda em hospedagem compartilhada barata (cPanel/HostGator), é leve para laboratórios de informática antigos e dá ao professor controle total sobre turmas, atividades, uploads e integridade acadêmica (anti-cola e auditoria de código com IA).

---

## ✨ Funcionalidades

### 👨‍🎓 Para o aluno (`home.php` + `editor.php`)
- **Explorador de arquivos isolado** com breadcrumb, criação de pastas/arquivos com modelos prontos (*boilerplates*: Em branco, HTML5 + Bootstrap, Formulário POST, Conexão PDO), renomear, excluir e baixar.
- **Cota de armazenamento** com barra de progresso em tempo real (padrão: 50 MB por aluno).
- **IDE online** com [Ace Editor](https://ace.c9.io/): destaque de sintaxe (PHP, HTML, CSS, JS, JSON, SQL), autocomplete, salvamento via `Ctrl+S` (AJAX) e **preview ao vivo** do arquivo executando no servidor.
- **Upload seguro** (drag & drop) com dupla validação (JS + PHP) das regras definidas pelo professor.
- **Banco de dados individual**: card com host/nome/usuário, atalho para o gerenciador visual (Adminer) e botão para (re)gerar `conexao.php` + `exemplo_crud.php` prontos para estudo.
- **Atividades da turma** com prazo de entrega e **troca de senha** pelo próprio painel.

### 🛡️ Anti-cola e anti-plágio
- Trava anti-colar configurável no editor (bloqueia `Ctrl+V`, menu de contexto e arrastar texto), com mensagem personalizada do professor — sem afetar setas, `Enter`, `Backspace`, `Tab`, `Home`, `End` ou o autocomplete.
- Bloqueio de upload por extensões proibidas (padrão: `php, zip, phtml, php3, php4, php5, phar, rar, 7z, tar, gz, js, html,htm`), proteção contra **extensões duplas** (`arquivo.php.png`) e opção de bloqueio total de upload.

### 👩‍🏫 Para o professor (`admin.php` + `auditor.php`)
- **Gestão de turmas e atividades** (criar/excluir, por turma ou para todas).
- **Gestão de alunos**: listar por turma, acessar a pasta em modo visualização (`view_as`), abrir o banco do aluno, resetar senha, importar em lote e excluir contas.
- **Provisionamento de bancos MySQL em lote ou individual** via **cPanel UAPI** (loopback `127.0.0.1:2083`).
- **Painel de travas de segurança** (anti-cola e upload) com mensagens personalizadas.
- **Auditoria com IA** (`auditor.php`): análise dos códigos dos alunos via **API do Gemini** para detectar código gerado por IA/plágio, com exclusão segura de arquivos suspeitos (validação `realpath`).

---

## 🧰 Stack

| Camada | Tecnologia |
|---|---|
| Backend | PHP 8+ (PDO, Prepared Statements) |
| Banco | MySQL/MariaDB (`utf8mb4`) |
| Frontend | HTML5, CSS3, Bootstrap 5, Bootstrap Icons, JavaScript |
| Editor | Ace Editor (CDN) |
| Gerenciador de BD | [Adminer](https://www.adminer.org/) (embarcado em `adminer_base.php`) |
| Infra alvo | Servidor compartilhado Linux + Apache + cPanel (ex.: HostGator) |

## 📁 Estrutura

```
laboratorio-php/
├── config.php          # Conexão PDO, sessões, proteção, cPanel UAPI, geração de conexao.php
├── config.example.php  # Guia comentado de configuração
├── database.sql        # Criação das tabelas + configurações padrão
├── index.php           # Login (aluno/professor)
├── cadastro.php        # Cadastro de aluno + criação da pasta isolada
├── logout.php          # Encerra a sessão
├── home.php            # Painel do aluno (arquivos, cota, atividades, BD)
├── editor.php          # IDE online (Ace Editor + preview + anti-cola)
├── download.php        # Download de arquivos/pastas (.zip via ZipArchive)
├── phpmyadmin.php      # Wrapper do Adminer com auto-login no BD do aluno
├── adminer_base.php    # Adminer (aplicação embarcada)
├── admin.php           # Painel do professor
└── auditor.php         # Auditoria de código com IA (Gemini)
```

## 🚀 Instalação (hospedagem cPanel)

1. **Banco principal** — crie o banco/usuário MySQL no cPanel e importe o script [`database.sql`](database.sql) (phpMyAdmin → Importar). Ele cria as tabelas `usuarios`, `atividades` e `configuracoes` já com as configurações padrão.
2. **Configuração** — edite [`config.php`](config.php) com as credenciais da **sua** hospedagem (guia completo em [`config.example.php`](config.example.php)). Opcionalmente use variáveis de ambiente: `LAB_DB_HOST`, `LAB_DB_NAME`, `LAB_DB_USER`, `LAB_DB_PASS`, `LAB_ALUNOS_DB_*`, `LAB_CPANEL_USER`, `LAB_CPANEL_TOKEN`, `LAB_GEMINI_API_KEY`.
3. **Upload** — envie todos os arquivos por FTP/Gerenciador de Arquivos para a pasta pública (ex.: `public_html/laboratorio/`).
4. **Permissões** — garanta permissão de escrita (755/755) na pasta `uploads/`, onde ficam as pastas dos alunos.
5. **Token cPanel (opcional, para bancos individuais)** — cPanel → *Segurança* → **Gerenciar Tokens de API**. Sem o token, o restante do sistema funciona normalmente (os alunos usam o banco compartilhado com prefixo de tabela `aluno_{id}_`).
6. **Primeiro acesso** — crie o professor executando no banco o `INSERT` indicado no final do `database.sql` (gere o hash com `php -r "echo password_hash('SuaSenha', PASSWORD_DEFAULT);"`) e depois **troque a senha** no painel.

## 🔐 Segurança implementada

- 100% **Prepared Statements (PDO)** — sem concatenação de SQL.
- Saídas HTML escapadas com `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')`.
- Proteção **anti-Path Traversal** em todas as operações de arquivo (`home.php`, `editor.php`, `download.php`, `auditor.php`) via `realpath()` + verificação de prefixo da pasta do aluno.
- Senhas com `password_hash()` / `password_verify()` (bcrypt).
- Uploads validados no servidor (extensões, extensões duplas, bloqueio total).
- **Nenhuma credencial versionada**: o `config.php` do repositório contém apenas placeholders — preencha no servidor. ⚠️ Se editar o `config.php` de produção, **não faça commit** dessas alterações.

## 🎯 Feito para escolas públicas

- **Custo zero de software** — roda em qualquer hospedagem compartilhada PHP/MySQL.
- **Zero instalação** nos computadores do laboratório: só um navegador.
- **Isolamento por aluno** evita que uma turma apague o trabalho da outra.
- **Auditoria com IA** apoia o professor na detecção de plágio, incentivando autoria própria.

## 📄 Licença / créditos

Código do Laboratório PHP: livre para uso educacional. O arquivo `adminer_base.php` contém o [Adminer](https://www.adminer.org/) (Apache-2.0/GPL-2.0), mantido por Jakub Vrána.

---

# 🧪 Laboratory PHP — Educational Programming Platform

> 🇧🇷 [Português (acima)](#-laboratório-php--plataforma-educacional-de-programação) | 🇬🇧 **English**

A **free, educational web platform** for **teaching programming in public schools**. Every student gets their own **isolated folder**, an **online code editor (IDE)** and an **individual MySQL database** on the server — all they need is a browser, nothing to install on school computers.

The project was born to **democratize technology education**: it runs on inexpensive shared hosting (cPanel/HostGator), stays light on older computer-lab machines, and gives teachers full control over classes, assignments, uploads and academic integrity (anti-paste locks and AI-powered code auditing).

## ✨ Features

### 👨‍🎓 For students (`home.php` + `editor.php`)
- **Isolated file explorer** with breadcrumbs, file/folder creation from ready-made templates (Blank, HTML5 + Bootstrap, POST Form, PDO Connection), rename, delete and download.
- **Storage quota** with a real-time progress bar (default: 50 MB per student).
- **Online IDE** powered by [Ace Editor](https://ace.c9.io/): syntax highlighting (PHP, HTML, CSS, JS, JSON, SQL), autocomplete, `Ctrl+S` AJAX saving and a **live preview** of the file running on the server.
- **Secure upload** (drag & drop) validated on both the client (JS) and the server (PHP) against teacher-defined rules.
- **Individual database card**: host/database/user info, shortcut to the visual manager (Adminer) and a button to (re)generate ready-to-study `conexao.php` + `exemplo_crud.php`.
- **Class assignments** with due dates and self-service **password change**.

### 🛡️ Anti-cheating & anti-plagiarism
- Configurable paste lock in the editor (blocks `Ctrl+V`, context menu and text dragging) with a custom teacher message — while keeping arrow keys, `Enter`, `Backspace`, `Tab`, `Home`, `End` and Ace autocomplete fully working.
- Upload blocking by forbidden extensions (default: `php, zip, phtml, php3, php4, php5, phar, rar, 7z, tar, gz, js, html, htm`), **double-extension** protection (`file.php.png`) and a total upload kill-switch.

### 👩‍🏫 For teachers (`admin.php` + `auditor.php`)
- **Class & assignment management** (create/delete, per class or for all).
- **Student management**: list by class, browse the student's folder in view mode (`view_as`), open the student's database, reset passwords, bulk import and delete accounts.
- **Bulk or individual MySQL provisioning** via **cPanel UAPI** (loopback `127.0.0.1:2083`).
- **Security locks panel** (anti-paste and upload rules) with custom messages.
- **AI auditing** (`auditor.php`): analyzes student code through the **Gemini API** to detect AI-generated code/plagiarism, with safe deletion of suspicious files (`realpath`-validated).

## 🧰 Stack

| Layer | Technology |
|---|---|
| Backend | PHP 8+ (PDO, Prepared Statements) |
| Database | MySQL/MariaDB (`utf8mb4`) |
| Frontend | HTML5, CSS3, Bootstrap 5, Bootstrap Icons, JavaScript |
| Editor | Ace Editor (CDN) |
| DB manager | [Adminer](https://www.adminer.org/) (embedded in `adminer_base.php`) |
| Target hosting | Shared Linux + Apache + cPanel (e.g. HostGator) |

## 🚀 Installation (cPanel hosting)

1. **Main database** — create the MySQL database/user in cPanel and import [`database.sql`](database.sql) (phpMyAdmin → Import). It creates the `usuarios`, `atividades` and `configuracoes` tables with default settings.
2. **Configuration** — edit [`config.php`](config.php) with **your** hosting credentials (full guide in [`config.example.php`](config.example.php)). Optionally use environment variables: `LAB_DB_HOST`, `LAB_DB_NAME`, `LAB_DB_USER`, `LAB_DB_PASS`, `LAB_ALUNOS_DB_*`, `LAB_CPANEL_USER`, `LAB_CPANEL_TOKEN`, `LAB_GEMINI_API_KEY`.
3. **Upload** — send all files via FTP/File Manager to the web root (e.g. `public_html/laboratorio/`).
4. **Permissions** — make the `uploads/` folder writable (755); student folders live there.
5. **cPanel token (optional, for individual DBs)** — cPanel → *Security* → **Manage API Tokens**. Without it, everything else still works (students share a database using the `aluno_{id}_` table prefix).
6. **First login** — create the teacher by running the commented `INSERT` at the end of `database.sql` (hash it with `php -r "echo password_hash('YourPassword', PASSWORD_DEFAULT);"`) and change the password afterwards.

## 🔐 Security highlights

- 100% **PDO Prepared Statements** — no SQL concatenation.
- All HTML output escaped with `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')`.
- **Anti-Path-Traversal** protection in every file operation (`home.php`, `editor.php`, `download.php`, `auditor.php`) using `realpath()` + base-directory prefix checks.
- Passwords hashed with `password_hash()` / `password_verify()` (bcrypt).
- Server-side upload validation (extensions, double extensions, total block).
- **No credentials in the repository**: the tracked `config.php` holds placeholders only — fill them in on your server. ⚠️ If you edit the production `config.php`, **do not commit** those changes.

## 🎯 Built for public schools

- **Zero software cost** — runs on any shared PHP/MySQL host.
- **Nothing to install** in the lab — a browser is enough.
- **Per-student isolation** keeps one class from breaking another's work.
- **AI auditing** supports teachers in detecting plagiarism and encouraging original authorship.

## 📄 License / credits

Laboratório PHP code: free for educational use. The `adminer_base.php` file embeds [Adminer](https://www.adminer.org/) (Apache-2.0/GPL-2.0), maintained by Jakub Vrána.
