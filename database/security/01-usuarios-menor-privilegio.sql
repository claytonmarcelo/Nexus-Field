-- =============================================================================
-- NEXUS-FIELD — Princípio do Menor Privilégio no Banco de Dados (MySQL 8 / TiDB)
-- =============================================================================
-- NUNCA utilize o usuário `root` em produção na aplicação.
-- Substitua:
--   - `nexus_db` pelo nome real do banco
--   - `10.0.%` pelo IP/sub-rede privada do servidor ou container da aplicação
--   - `TROQUE_ESTA_SENHA_*` por senhas aleatórias fortes (>= 24 caracteres)
-- =============================================================================

-- 1. Usuário da aplicação em runtime (DML apenas; SEM DROP, ALTER, CREATE, GRANT, FILE, SUPER)
CREATE USER IF NOT EXISTS 'nexus_app'@'10.0.%'
    IDENTIFIED BY 'TROQUE_ESTA_SENHA_APP_24_CHARS'
    WITH MAX_USER_CONNECTIONS 40;

GRANT SELECT, INSERT, UPDATE, DELETE ON `nexus_db`.* TO 'nexus_app'@'10.0.%';

-- Trilha de auditoria append-only: a aplicação só pode ler e inserir em `audit_logs`,
-- jamais atualizar ou apagar registros de auditoria.
REVOKE UPDATE, DELETE ON `nexus_db`.`audit_logs` FROM 'nexus_app'@'10.0.%';
GRANT SELECT, INSERT ON `nexus_db`.`audit_logs` TO 'nexus_app'@'10.0.%';

-- 2. Usuário de migrações (usado exclusivamente no deploy / `php artisan migrate`)
CREATE USER IF NOT EXISTS 'nexus_migrator'@'10.0.%'
    IDENTIFIED BY 'TROQUE_ESTA_SENHA_MIGRATOR_24_CHARS'
    WITH MAX_USER_CONNECTIONS 5;

GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, DROP, INDEX, REFERENCES, TRIGGER
    ON `nexus_db`.* TO 'nexus_migrator'@'10.0.%';

-- 3. Usuário de backup (somente leitura + lock/consistência para mysqldump)
CREATE USER IF NOT EXISTS 'nexus_backup'@'10.0.%'
    IDENTIFIED BY 'TROQUE_ESTA_SENHA_BACKUP_24_CHARS'
    WITH MAX_USER_CONNECTIONS 3;

GRANT SELECT, SHOW VIEW, TRIGGER, LOCK TABLES, EVENT ON `nexus_db`.* TO 'nexus_backup'@'10.0.%';

-- Exige TLS para todos os usuários em produção (MySQL 8 / TiDB Cloud)
ALTER USER 'nexus_app'@'10.0.%' REQUIRE SSL;
ALTER USER 'nexus_migrator'@'10.0.%' REQUIRE SSL;
ALTER USER 'nexus_backup'@'10.0.%' REQUIRE SSL;

FLUSH PRIVILEGES;
