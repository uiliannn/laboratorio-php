-- ============================================================
--  LABORATÓRIO PHP — Estrutura do banco de dados principal
--  Importe este arquivo no phpMyAdmin (cPanel > Bancos de Dados MySQL)
--  antes do primeiro acesso ao sistema.
-- ============================================================

SET NAMES utf8mb4;

-- ------------------------------------------------------------
-- 1) USUÁRIOS (alunos e professores/admins)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `usuarios` (
    `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `nome`        VARCHAR(120)  NOT NULL,
    `email`       VARCHAR(150)  NOT NULL,
    `senha`       VARCHAR(255)  NOT NULL,               -- hash gerado por password_hash()
    `pasta_raiz`  VARCHAR(255)  DEFAULT NULL,           -- ex.: uploads/nome_uniqid
    `tipo`        ENUM('aluno','admin') NOT NULL DEFAULT 'aluno',
    `turma`       VARCHAR(60)   DEFAULT NULL,
    `db_nome`     VARCHAR(64)   DEFAULT NULL,           -- banco individual (cPanel UAPI)
    `db_usuario`  VARCHAR(32)   DEFAULT NULL,
    `db_senha`    VARCHAR(64)   DEFAULT NULL,
    `criado_em`   TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_usuarios_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 2) ATIVIDADES (trabalhos solicitados pelo professor)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `atividades` (
    `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `titulo`           VARCHAR(150) NOT NULL,
    `descricao`        TEXT         DEFAULT NULL,
    `arquivo_esperado` VARCHAR(150) DEFAULT NULL,      -- ex.: index.php
    `prazo_entrega`    DATETIME     DEFAULT NULL,
    `turma_alvo`       VARCHAR(60)  DEFAULT 'TODAS',   -- 'TODAS' ou nome da turma
    `criado_em`        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 3) CONFIGURAÇÕES DINÂMICAS (gerenciadas pelo painel do professor)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `configuracoes` (
    `chave` VARCHAR(50) NOT NULL,
    `valor` TEXT,
    PRIMARY KEY (`chave`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Chaves padrão do sistema (o painel admin.php altera esses valores)
INSERT IGNORE INTO `configuracoes` (`chave`, `valor`) VALUES
('bloquear_colar',              '0'),
('msg_bloqueio_colar',          '⚠️ Ação bloqueada: Não é permitido colar conteúdo nesta atividade. Por favor, digite o código manualmente!'),
('bloquear_upload_extensoes',   '1'),
('extensoes_bloqueadas_upload', 'php, zip, phtml, php3, php4, php5, phar, rar, 7z, tar, gz, js, html, htm'),
('msg_bloqueio_upload',         '⚠️ Upload bloqueado: O envio de arquivos de código ou compactados (.php, .zip, etc.) é proibido pelo professor. Digite o código no editor!'),
('bloquear_todo_upload',        '0'),
('gemini_api_key',              '');

-- ------------------------------------------------------------
-- 4) PROFESSOR / ADMIN INICIAL
-- ------------------------------------------------------------
-- Gere o hash da senha NO SERVIDOR com:
--   php -r "echo password_hash('SuaSenhaForte', PASSWORD_DEFAULT);"
-- Depois descomente e ajuste a linha abaixo:
--
-- INSERT INTO `usuarios` (`nome`, `email`, `senha`, `pasta_raiz`, `tipo`) VALUES
-- ('Professor', 'professor@exemplo.com', '$2y$10$COLE_AQUI_O_HASH_GERADO', 'uploads/professor', 'admin');
