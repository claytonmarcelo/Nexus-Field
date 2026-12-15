# Checklist de Infraestrutura e Borda — NEXUS-FIELD

Controles que dependem diretamente do provedor de nuvem, DNS/WAF ou servidor e **não podem** ser garantidos apenas pelo código da aplicação.

## 1. Banco de Dados (TiDB Cloud / MySQL 8)

- [ ] **Menor privilégio:** criar usuário dedicado `nexus_app` (DML apenas; sem DDL, sem `UPDATE`/`DELETE` em `audit_logs`), `nexus_migrator` (usado só em deploy) e `nexus_backup` (somente leitura) usando [01-usuarios-menor-privilegio.sql](../database/security/01-usuarios-menor-privilegio.sql).
- [ ] **TLS obrigatório:** manter `MYSQL_ATTR_SSL_CA=/etc/ssl/certs/ca-certificates.crt` e ativar `DB_REQUIRE_TLS=true` na Vercel.
- [ ] **Isolamento de rede:** no TiDB Cloud, configurar *IP Access List* ou *Private Endpoint* restringindo origem quando disponível no plano. Em MySQL próprio, manter porta 3306 fechada para a internet ([docker-compose.security.yml](../docker-compose.security.yml) e [my.cnf.example](../database/security/my.cnf.example)).
- [ ] **Criptografia em repouso:** confirmar *Encryption at Rest* ativa no cluster TiDB Cloud (habilitada por padrão na AWS) ou volume LUKS/InnoDB Tablespace Encryption em VPS.

## 2. Vercel (Container Runtime) & Segredos

- [ ] **Segredos apenas no painel da Vercel (Production):** `APP_KEY`, `DB_PASSWORD`, `NEXUS_CRYPTO_KEY`, `PAYMENT_WEBHOOK_SECRET`, `CRON_SECRET`, `SEED_ADMIN_PASSWORD`, `MAIL_PASSWORD`, `SECURITY_ALERT_WEBHOOK_URL`.
- [ ] **Produção travada:** `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, `TRUSTED_HOSTS` preenchido com PCRE do domínio real (nunca `*` em `TRUSTED_PROXIES`).
- [ ] **Rotação de chaves sem downtime:**
  1. Gere uma nova chave `NEXUS_CRYPTO_KEY` e incremente `NEXUS_CRYPTO_KEY_VERSION=v2`.
  2. Mova a chave anterior para `NEXUS_CRYPTO_PREVIOUS_KEYS=v1:base64:...`.
  3. Faça deploy e re-criptografe backups/segredos quando oportuno.

## 3. Camada de Borda (Cloudflare WAF / DDoS)

- [ ] **Proxy laranja (DNS proxied)** ativo no domínio principal.
- [ ] **SSL/TLS:** modo `Full (Strict)` + *Always Use HTTPS* + HSTS.
- [ ] **WAF gerenciado:** ativar regras OWASP Core Ruleset e proteção contra bots.
- [ ] **Rate limiting de borda:** regras extras em `/login`, `/register`, `/forgot-password` e `/webhooks/payments/*`.
- [ ] **Modo "Under Attack":** documentado para ativação imediata sob DDoS volumétrico.

## 4. Servidor Próprio (quando rodar fora da Vercel, em VPS)

- [ ] **Firewall (UFW / Security Group):** liberar apenas portas `80` e `443`; bloquear `3306` externamente.
- [ ] **SSH endurecido:** autenticação somente por chave pública, `PermitRootLogin no`, `PasswordAuthentication no`, porta restrita por IP/VPN.
- [ ] **Fail2ban:** ativo para SSH e logs de 401/429 do Nginx.

## 5. Backups, RPO e RTO

- **RPO alvo (perda máxima tolerável):** 24 horas (backup diário automatizado via [backup-db.sh](../scripts/security/backup-db.sh) + snapshots contínuos do TiDB Cloud).
- **RTO alvo (tempo de recuperação):** 60 minutos usando [restore-db.sh](../scripts/security/restore-db.sh).
- [ ] **Armazenamento externo separado:** enviar backups criptografados para bucket S3/R2 com versionamento e *Object Lock* (credencial somente de escrita).
- [ ] **Teste periódico de restauração:** executar restauração em ambiente de homologação mensalmente e registrar a data no log operacional.
