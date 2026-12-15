# Modelo de Ameaças — NEXUS-FIELD

**Aplicação:** NEXUS-FIELD (SaaS multiempresa de Field Service Management)  
**Stack:** Laravel 13, PHP 8.4, Blade/AdminLTE 4, Vite 8, MySQL 8 / TiDB Cloud Serverless, Vercel Container Runtime (Nginx + PHP-FPM).

## 1. Ativos Críticos Protegidos

1. **Banco de dados multiempresa (`nexus_db`):** clientes, ordens de serviço, histórico financeiro, pagamentos de assinatura, chamados, técnicos, GPS/visitas e auditoria.
2. **Credenciais e sessões:** hashes de senha (Bcrypt 12 rounds), segredos TOTP (2FA), cookies de sessão criptografados (`APP_KEY`), segredos de webhook (`PAYMENT_WEBHOOK_SECRET`), chave de criptografia (`NEXUS_CRYPTO_KEY`).
3. **Conta Raiz da Plataforma (`is_root = true`):** acesso irrestrito a `/plataforma/*` (planos comerciais, assinaturas e reprocessamento de webhooks).
4. **Arquivos enviados e backups:** logos de empresas, documentos cadastrais e cópias lógicas de configuração.

## 2. Vetores de Ameaça e Contramedidas Implementadas

| Categoria | Ameaça | Contramedida no NEXUS-FIELD |
|---|---|---|
| **Invasão / Vazamento** | SQL Injection | 100% Eloquent/Query Builder parametrizado; whitelists em `ListFilters`, `Relatorio` e `SqlCompat`; teste automatizado anti-SQL concatenado (`SecurityHardeningTest`). |
| **Invasão / Vazamento** | IDOR / BOLA entre empresas | `ResolveCompany` executado antes de `SubstituteBindings`, `CompanyScope` global em todos os modelos de negócio e `TenantIsolationSecurityTest`. |
| **Invasão / Vazamento** | Escalonamento de privilégio / Mass assignment | Middleware `permission:*`, `root`, `subscribed`, `plan.feature:*`; `is_root` fora de `$fillable` e protegido no `booted()` de `User`; validação estrita em controllers/FormRequests. |
| **Invasão / Vazamento** | Roubo de sessão após troca de senha | `session_version` validado em cada requisição autenticada (`ValidateSessionVersion`), revogando sessões antigas mesmo em `SESSION_DRIVER=cookie`. |
| **Invasão / Vazamento** | Força bruta e enumeração | Rate limiting progressivo com backoff exponencial no login, resposta uniforme na recuperação de senha, 2FA TOTP com códigos de recuperação. |
| **Invasão / Vazamento** | XSS, CSRF, CSV Injection, SSRF | Escape Blade padrão + `TextoSeguro` no único `{!! !!}`, CSRF nativo, `Export::celula()` neutralizando `= + - @ \t \r`, `SafeUrl` bloqueando IPs privados/loopback, `SecurityHeaders` + Nginx `DENY`. |
| **Invasão / Vazamento** | Upload malicioso | Validação por `finfo_file` (magic bytes), limite de tamanho, nome aleatório, re-encode via GD (remoção de EXIF/polyglots) para logos. |
| **Fraude Financeira** | Webhook forjado ou replay | HMAC SHA-256 em tempo constante (`hash_equals`), janela de timestamp anti-replay, idempotência por `event_id` único, limite de payload (256 KB) e allowlist opcional de IP. |
| **Indisponibilidade (DoS)** | Flood de rotas caras / Slowloris | Rate limiters nomeados por camada (`exports`, `reports`, `uploads`, `backups`, `webhooks`, `auth`), timeouts no Nginx e PHP-FPM, `DB_TIMEOUT=5`, cache de métricas e identidade. |
| **Perda / Corrupção / LGPD** | Ransomware, alteração de trilha ou vazamento de backup | `AuditLog` imutável (`append-only`), mascaramento de PII no diff/logs, backups lógicos criptografados com AES-256-GCM (`CryptoVault`), scripts de backup completo criptografado e teste de restauração. |

## 3. Controles Dependentes de Infraestrutura

Os controles de borda e nuvem (Cloudflare WAF/DDoS, IP allowlist no TiDB Cloud, rotação de segredos na Vercel, firewall/SSH/fail2ban em VPS) estão documentados com passos manuais em `docs/seguranca-infra-checklist.md`.
