# Mapa de Arquitetura & Segurança — NEXUS-FIELD (Fase 1 / Zero Trust)

> **Data:** 2026-12-23  
> **Método:** Inspeção estática integral do repositório + `artisan route:list --json` + `npm audit --omit=dev` (nota: CLI `graphify` não estava instalado neste ambiente Windows).

---

## 1. Stack Detectada

| Camada | Tecnologia real identificada |
|---|---|
| Backend / Framework | **PHP 8.3/8.4** + **Laravel 13.17** (57 controllers, 9 middlewares originais + `SecurityTelemetry` = 10) |
| Frontend / UI | **Blade** + **AdminLTE 4.10** + **Bootstrap 5.3** + **Vite 8** + **TypeScript** + **Leaflet 1.9.4** + **FullCalendar 6.1** |
| Banco de Dados | **MySQL 8 / TiDB Cloud** (TLS obrigatório em produção via `DB_REQUIRE_TLS` + `MYSQL_ATTR_SSL_CA`) |
| Autenticação & Sessão | Sessão server-side/cookie (`HttpOnly`, `Secure` em produção, `SameSite=lax`, `serialization=json`), `ValidateSessionVersion`, **2FA TOTP** (`CryptoVault` AES-256-GCM) |
| Infraestrutura / Deploy | **Vercel Container Runtime** (`gru1`, Nginx + PHP-FPM, `docker/entrypoint.sh`), filesystem read-only com `/tmp/nexusfield` |
| Serviços Opcionais | S3/R2 (`league/flysystem-aws-s3-v3`), Firebase Firestore/Storage client-side (`docs/firebase-field-radar-rules.md`), Gateways Mercado Pago / Stripe (HMAC + anti-replay) |
| Segurança & CI | `.github/workflows/security.yml`, `dependabot.yml`, `database/security/01-usuarios-menor-privilegio.sql`, `my.cnf.example` |

---

## 2. Grafo Lógico de Arquitetura (Fluxo Zero Trust)

```mermaid
flowchart LR
    Client["Navegador / App Campo PWA"] --> Edge["Vercel Edge + Nginx (HTTPS, gzip, deny dotfiles)"]
    Edge --> Tel["SecurityTelemetry (X-Request-Id, Limite JSON 413, Logs 401/403/429)"]
    Tel --> Ref["SanitizeReferer + SecurityHeaders (CSP, HSTS preload, COOP/CORP, nosniff)"]
    Ref --> Auth["Auth + ValidateSessionVersion + CSRF + 2FA TOTP"]
    Auth --> Tenant["ResolveCompany (TenantContext + CompanyScope antes de SubstituteBindings)"]
    Tenant --> RBAC["EnsureRoot / EnsureSubscriptionAccess / EnsurePlanFeature / EnsurePermission"]
    RBAC --> Ctrl["57 Controllers (Validação estrita + SafeUrl + TextoSeguro)"]
    Ctrl --> DB[("MySQL 8 / TiDB Cloud (TLS, menor privilégio)")]
    Ctrl --> Audit["AuditLog (append-only) + SecurityLogger (JSON mascarado)"]
    Webhook["Gateway Pagamento (HMAC + Timestamp + IP Allowlist)"] --> WHCtrl["PaymentWebhookController (sem CSRF, idempotente)"]
    WHCtrl --> DB
```

---

## 3. Superfície de Exposição (265 Rotas Mapeadas)

| Fronteira de Segurança | Quantidade | Proteções aplicadas |
|---|---:|---|
| Públicas / Guest / Webhook / Cron | `41` | `throttle`, CSRF (exceto `webhooks/payments/*`), HMAC + anti-replay + IP allowlist em webhooks, `CRON_SECRET` em `/cron/schedule` |
| Autenticadas (`auth`) | `224` | `ValidateSessionVersion`, `ResolveCompany`, `NoStore`, RBAC negar-por-padrão |
| Com assinatura ativa (`subscribed`) | `194` | `EnsureSubscriptionAccess` + `EnsurePlanFeature` + `EnsurePermission` |
| Exclusivas da conta raiz (`root`) | `17` | `EnsureRoot` (CMS, Planos, Assinaturas, Mapa de Rotas, Status, Segurança, Cache global) |
| Endpoints `/api/*` | `0` | Toda interação AJAX passa pela casca web autenticada com CSRF e escopo multi-tenant |

---

## 4. Trânsito e Armazenamento de Dados Sensíveis

- **Credenciais & 2FA:** senhas com bcrypt (`rounds >= 12` fora de testing) + `rehash_on_login = true` (Argon2id disponível via `HASH_DRIVER=argon2id`); `two_factor_secret` e `two_factor_recovery_codes` cifrados com **AES-256-GCM** versionado (`CryptoVault`).
- **PII (CPF/CNPJ, telefone, e-mail):** mascarados automaticamente em `Auditor::limpar()` e `SecurityLogger::scrub()`.
- **Geolocalização & Fotos de Campo:** trafegam exclusivamente por HTTPS com isolamento multi-tenant (`company_id` + `technician_id`), câmera integrada (`getUserMedia`, zero `<input type="file">`), validação de `data:image/*;base64` e limite JSON específico (`6 MB`).
- **Uploads de Marca:** verificação de MIME real via `finfo`, re-encode via GD para remover EXIF/polyglots, bloqueio de SVG e nome aleatório.
- **Rich Text (Chamados):** sanitização por lista fechada (`TextoSeguro::sanitizar` com `DOMDocument` + `LIBXML_NONET`).

---

## 5. Matriz de Riscos Identificados & Mitigação (Fase 1 → Fase 2)

| Severidade | Achado verificado na Fase 1 | Correção aplicada na Fase 2 |
|---|---|---|
| **Alto** | `es-toolkit < 1.53.1` (`GHSA-mc5p-3gj7-h877`) em `npm audit --omit=dev` | Atualização via `npm audit fix` |
| **Médio** | Ausência de `config/cors.php` explícito e de `config/hashing.php` explícito | Criados `config/cors.php` (allowlist sem `*`, `supports_credentials=false`) e `config/hashing.php` (`rounds >= 12`, `argon2id` pronto, `rehash_on_login=true`) |
| **Médio** | `SESSION_ENCRYPT` padrão `false` mesmo em produção | `config/session.php` atualizado para `env('SESSION_ENCRYPT', env('APP_ENV') === 'production')` |
| **Médio** | Ausência de `COOP`, `CORP`, `X-Permitted-Cross-Domain-Policies` e `preload` no HSTS | Adicionados em `SecurityHeaders.php`, junto com remoção de `X-Powered-By`/`Server` e HSTS `max-age=63072000; includeSubDomains; preload` |
| **Médio** | Sem Correlation ID (`X-Request-Id`), limite JSON global ou log automático de 401/403/429 | Criado middleware `SecurityTelemetry` + canal `security_json` (JSONL/stderr) + mascaramento de `x-api-key`/`api_key`/`bearer`/`session`/`email` em `SecurityLogger` |
| **Baixo** | `.gitignore` com `.vercel` duplicado e sem exceção `!.env.example` | Corrigido em `.gitignore` e variáveis documentadas (sem segredos) em `.env.example` |
| **Info** | `docker/nginx/default.conf` já possui `nosniff`, `DENY`, `HSTS` e `location ~ /\.` | Preservado intacto para manter deploy rápido com cache Docker |
| **Alto** | Uploads de `CmsController` e `TechnicianController` aceitavam SVG / `file_get_contents` sem `finfo` nem re-encode GD; `GpsController::storeEvidence` checava apenas regex no base64 | Criado `SafeImageUpload` (bloqueia SVG, valida magic bytes via `finfo`, valida dimensões via `getimagesizefromstring`, re-encoda via GD para remover EXIF/polyglot); `CmsController` agora valida URLs de imagem com `SafeUrl::isSafe()` (anti-SSRF) e removeu `image/svg+xml` do upload |
| **Médio** | `SanitizeReferer` sanitizava apenas `Referer`, sem bloquear `Origin` externo/nulo em requisições mutáveis (`POST/PUT/PATCH/DELETE`) | Adicionada validação estrita de `Origin` (403 + evento `http.origin_mismatch` em `SecurityLogger`), exceto webhooks HMAC e cron |
| **Médio** | CSP sem `connect-src 'self'` explícito e sem `upgrade-insecure-requests` em HTTPS; canal `security_json` não recebia cópia dos eventos de `SecurityLogger` | `SecurityHeaders` agora emite `connect-src 'self'` (+ `upgrade-insecure-requests` em HTTPS); `SecurityLogger` escreve também no canal estruturado `security_json`; `config/cors.php` cobre `gps/geo/buscar` e `gps/geo/reverso` |

---

## 6. Atualização de Rotas & Integrações (Rodada 2026-12-23)

- **Novas rotas autenticadas (`267` no total):** `GET /gps/geo/buscar` (`gps.geo.search`) e `GET /gps/geo/reverso` (`gps.geo.reverse`), ambas protegidas por `auth`, `subscribed`, `plan.feature:gps`, `permission:orders.view` e `throttle:60,1`.
- **Anti-SSRF em Geocodificação (`BrazilGeocodingService`):** allowlist fixa HTTPS (`nominatim.openstreetmap.org`, `viacep.com.br`, `photon.komoot.io`), timeout explícito (`6s`), cache server-side e zero exposição de chaves externas no bundle client-side.
- **Auditoria `npm audit --omit=dev`:** `0 vulnerabilities`.

---

## 7. Blindagem Zero Trust RBAC, Anti-IDOR de Campo & Logo Mobile (Rodada 2026-12-23)

- **Logo proporcional no aplicativo de campo e mobile (Dark/Light):**
  - `brand-mark.blade.php`: `max-width: 100%; max-height: 100%; object-fit: contain; decoding="async"`.
  - Telas de autenticação (`auth-shell.blade.php` + `auth-split.css`): bloco `.nf-auth-mobile-brand` exibido apenas em `< 992px` com altura `clamp(64px, 16vw, 80px)` (`max 88px`) e `drop-shadow` calibrado para tema claro/escuro.
  - Cabeçalho/sidebar (`components.css`, `public.css`): `max-width/max-height` entre `32px` e `40px` (`object-fit: contain`); logo de destaque da boas-vindas mobile em `64–88px`; preloader mobile em `max 80px`.
  - Aplicativo de campo (`field/app.blade.php` + `responsive.css`): cabeçalho compacto `.nf-field-app-hero` com `.nf-field-app-logo` (`36px`, `max 40px`) e selo de perfil `Navigation::roleBadge($usuario)`.
- **Prevenção rigorosa de IDOR/BOLA em campo:**
  - `RouteSequenceValidator::ordemPertenceAoTecnico()`: valida `company_id`, `technician_id` ou atribuição ativa (`released_at IS NULL`) antes de aceitar operação em ordem.
  - `GpsController::app()`: bloqueia contas exclusivas de cliente (`403 Forbidden`).
  - `GpsController::storeEvidence()`, `storeMessage()`, `localizacao()` e `syncOffline()`: bloqueiam ordens ou `technician_id` alheios com `403` e registram evento `rbac.idor_attempt` no `SecurityLogger` (e filtram IDs inválidos nos breadcrumbs/sync offline).
- **Auditoria RBAC imutável com `X-Request-Id` e detecção de escalonamento:**
  - `Auditor::gravarRbac()`: grava diff estruturado + `request_id` no `AuditLog` append-only e emite evento JSON `warning` em `SecurityLogger`.
  - `RoleController` e `UserController`: passaram a registrar criação, atualização e exclusão de papéis/usuários (incluindo diff de `permissions`, `roles`, `status`, `email` e marcador `[redefinida]` para senha) via `Auditor::gravarRbac()`.
  - `ProfileController::update()` e `RegisterController::store()`: detectam e logam `rbac.escalation_attempt` sempre que campos privilegiados (`role`, `roles`, `papeis`, `permissions`, `permissoes`, `is_root`, `company_id`, `status`, `client_id`, `subscription_status`, `plan_id`) são enviados indevidamente no payload.
- **Navegação exclusiva por perfil e abas inferiores mobile/tablet (`< 992px`):**
  - `Navigation::for()` entrega grupos dedicados para técnico de campo (`Minha Rota`, `Meus Atendimentos`, `Minha Conta`) e cliente (`Portal do Cliente`, `Minha Conta`), ocultando menus administrativos.
  - `Navigation::mobileTabs()` + `resources/views/components/app/mobile-nav.blade.php` + `responsive.css` (`@media (max-width: 991.98px)`) renderizam barra inferior fixa com `env(safe-area-inset-bottom)` e até 5 atalhos exclusivos do papel ativo.
  - Contrato existente preservado: `supervisor` mantém gestão de usuários dentro do próprio alcance, bloqueado (`403`) para editar papéis de sistema/criar papéis/atribuir `administrator`/tocar em `is_root`.
