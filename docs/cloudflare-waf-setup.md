# Guia de Configuração Cloudflare (WAF, DNS & Rate Limit de Borda) — NEXUS-FIELD

Este guia prepara o **NEXUS-FIELD** para operar atrás da **Cloudflare** assim que um domínio próprio for conectado ao projeto na **Vercel**, preservando 100% das defesas já ativas no Laravel (`TrustProxies`, `TrustCloudflareIp`, `SecurityHeaders`, `SecurityTelemetry`, `SanitizeReferer`, `throttle:*` e `PaymentWebhookController`).

> **Importante:** enquanto o domínio estiver apenas em `*.vercel.app`, mantenha `CLOUDFLARE_PROXY_ENABLED=false`. O cabeçalho `CF-Connecting-IP` é completamente ignorado nesse modo para impedir falsificação de IP.

---

## 1. Arquitetura de Borda

```text
Visitante / App Campo PWA
   │  (HTTPS)
   ▼
Cloudflare Edge (DNS Proxied · SSL Full Strict · WAF · Rate Limit · Transform Rule X-CF-Origin-Verify)
   │  (HTTPS + CF-Connecting-IP + X-CF-Origin-Verify)
   ▼
Vercel Edge (TLS · Roteamento)
   │
   ▼
Nginx (docker/nginx/default.conf) + PHP-FPM
   │  (fastcgi_params repassa HTTP_CF_CONNECTING_IP, HTTP_X_CF_ORIGIN_VERIFY e HTTP_X_FORWARDED_FOR)
   ▼
Laravel 13
   ├─ TrustProxies (rejeita curinga `*`)
   ├─ TrustCloudflareIp (valida segredo X-CF-Origin-Verify OU TRUSTED_PROXIES antes de aceitar CF-Connecting-IP)
   ├─ SecurityTelemetry / SanitizeReferer / SecurityHeaders
   └─ RateLimiter interno (camada secundária ativa em todas as rotas sensíveis)
```

---

## 2. Registros DNS Recomendados (Compatíveis com Vercel)

No painel **Cloudflare → DNS → Records**, substitua `seudominio.com.br` pelo seu domínio real:

| Tipo | Nome | Conteúdo | Proxy status (inicial) | Proxy status (após validar SSL na Vercel) |
|---|---|---|---|---|
| `A` | `@` | `76.76.21.21` | **DNS only** (nuvem cinza) | **Proxied** (nuvem laranja) |
| `CNAME` | `www` | `cname.vercel-dns.com` | **DNS only** (nuvem cinza) | **Proxied** (nuvem laranja) |

### Passo a passo de ativação sem queda
1. Adicione o domínio no projeto **Vercel → Settings → Domains**.
2. Cadastre os registros acima em **DNS only** (cinza) para a Vercel validar o domínio e emitir o certificado TLS de origem automaticamente.
3. Confirme que o domínio aparece como **Valid Configuration** na Vercel e abre por HTTPS.
4. No painel da Cloudflare, ajuste **SSL/TLS → Overview** para **`Full (strict)`** (nunca `Flexible` nem `Off`, pois causam loop de redirecionamento e tráfego sem TLS até a origem).
5. Em **SSL/TLS → Edge Certificates**, ative:
   - **Always Use HTTPS:** `On`
   - **Minimum TLS Version:** `TLS 1.2`
   - **Opportunistic Encryption:** `On`
   - **Automatic HTTPS Rewrites:** `On`
6. Somente então mude os registros `@` e `www` para **Proxied** (nuvem laranja).

---

## 3. Autenticação de Origem (`X-CF-Origin-Verify`) & Variáveis na Vercel

Para impedir que alguém envie `CF-Connecting-IP` forjado diretamente para `*.vercel.app` ou bypass da Cloudflare:

1. Gere um segredo aleatório forte (ex.: no terminal):
   ```bash
   php -r "echo bin2hex(random_bytes(32)).PHP_EOL;"
   ```
2. Na **Cloudflare → Rules → Transform Rules → Modify Request Header**, crie a regra:
   - **Nome:** `Nexus-Field Origin Verify`
   - **When incoming requests match:** `All incoming requests`
   - **Then → Set static:**
     - **Header name:** `X-CF-Origin-Verify`
     - **Value:** `<SEU_SEGREDO_DE_64_HEX>`
3. Na **Vercel → Project Settings → Environment Variables (Production)**, configure:
   ```dotenv
   CLOUDFLARE_PROXY_ENABLED=true
   CLOUDFLARE_ORIGIN_SECRET=<MESMO_SEGREDO_DE_64_HEX>
   CLOUDFLARE_ORIGIN_HEADER=X-CF-Origin-Verify
   APP_URL=https://seudominio.com.br
   CORS_ALLOWED_ORIGINS=https://seudominio.com.br,https://www.seudominio.com.br
   TRUSTED_HOSTS=^seudominio\.com\.br$,^www\.seudominio\.com\.br$,^.*\.vercel\.app$
   ```
   > `TRUSTED_PROXIES` **não** aceita `*` nem `**` (`config/deploy.php` lança exceção). Com `CLOUDFLARE_ORIGIN_SECRET` definido, o middleware [TrustCloudflareIp.php](../app/Http/Middleware/TrustCloudflareIp.php) exige igualdade em tempo constante (`hash_equals`) no cabeçalho `X-CF-Origin-Verify` antes de aceitar `CF-Connecting-IP`. Se `CLOUDFLARE_ORIGIN_SECRET` não estiver definido, o middleware exige que `REMOTE_ADDR` esteja listado explicitamente em `TRUSTED_PROXIES`.

4. Faça redeploy na Vercel após salvar as variáveis.

---

## 4. Regras de Rate Limiting na Cloudflare (Prontas para Copiar)

Configure em **Cloudflare → Security → WAF → Rate limiting rules**:

### 4.1 Login e Desafio 2FA (`POST /login` e `POST /login/2fa`)
- **Expressão:**
  ```txt
  (http.request.method eq "POST" and (http.request.uri.path eq "/login" or http.request.uri.path eq "/login/2fa"))
  ```
- **Characteristic:** `IP`
- **Requests:** `10` requests per `1 minute`
- **Action:** `Block` (ou `Managed Challenge` para reduzir atrito em redes corporativas/CGNAT)
- **Duration:** `1 minute`

### 4.2 Cadastro (`POST /register`)
- **Expressão:**
  ```txt
  (http.request.method eq "POST" and http.request.uri.path eq "/register")
  ```
- **Characteristic:** `IP`
- **Requests:** `6` requests per `1 minute`
- **Action:** `Managed Challenge` (ou `Block` sob ataque)
- **Duration:** `1 minute`

### 4.3 Recuperação e Redefinição de Senha (`POST /forgot-password` e `POST /reset-password`)
- **Expressão:**
  ```txt
  (http.request.method eq "POST" and (http.request.uri.path eq "/forgot-password" or http.request.uri.path eq "/reset-password"))
  ```
- **Characteristic:** `IP`
- **Requests:** `5` requests per `1 minute`
- **Action:** `Managed Challenge` (ou `Block` sob ataque)
- **Duration:** `1 minute`

### 4.4 Aplicativo de Campo e GPS (`/campo/*` e `/gps/*`)
- **Expressão:**
  ```txt
  (starts_with(http.request.uri.path, "/campo/") or starts_with(http.request.uri.path, "/gps/"))
  ```
- **Characteristic:** `IP`
- **Requests:** `120` requests per `1 minute` (margem segura para telemetria legítima + múltiplas equipes em CGNAT)
- **Action:** `Managed Challenge`
- **Duration:** `1 minute`

### 4.5 Webhooks de Pagamento (`POST /webhooks/payments/*`)
- **Expressão:**
  ```txt
  (http.request.method eq "POST" and starts_with(http.request.uri.path, "/webhooks/payments/"))
  ```
- **Characteristic:** `IP`
- **Requests:** `60` requests per `1 minute`
- **Action:** `Block`
- **Duration:** `1 minute`

---

## 5. Regras de WAF Custom (Exceção de Webhook + Bloqueio de Probes)

Configure em **Cloudflare → Security → WAF → Custom rules**:

### 5.1 Liberar Webhooks de Pagamento de Challenge (Prioridade #1)
Webhooks do Mercado Pago / Stripe são chamadas servidor-a-servidor (não resolvem CAPTCHA). Eles já são protegidos por assinatura HMAC, anti-replay, allowlist opcional e limite de payload no Laravel.
- **Expressão:**
  ```txt
  (http.request.method eq "POST" and starts_with(http.request.uri.path, "/webhooks/payments/"))
  ```
- **Action:** `Skip` → marque `Managed Challenge` / `Super Bot Fight Mode` (mantenha o **Rate Limiting** acima e a verificação HMAC ativos).

### 5.2 Bloquear Sondagens Comuns (`/.env`, `/.git`, WordPress)
- **Expressão:**
  ```txt
  (starts_with(http.request.uri.path, "/.env") or starts_with(http.request.uri.path, "/.git") or http.request.uri.path eq "/wp-login.php" or http.request.uri.path eq "/xmlrpc.php")
  ```
- **Action:** `Block`

---

## 6. Rate Limiting Interno do Laravel (Camada Secundária Ativa)

Mesmo antes da Cloudflare (enquanto o acesso for `*.vercel.app`) e depois como defesa em profundidade, as rotas sensíveis já possuem limitadores próprios em [routes/web.php](../routes/web.php) e [AppServiceProvider.php](../app/Providers/AppServiceProvider.php):

| Rota / Grupo | Limite interno Laravel | Chave |
|---|---|---|
| `POST /login` | `10/min` (`throttle:10,1`) | IP real |
| `POST /login/2fa` | `10/min` (`throttle:10,1`) | IP real |
| `POST /register` | `6/min` (`throttle:6,1`) | IP real |
| `POST /forgot-password` | `5/min` (`throttle:5,1`) | IP real |
| `POST /reset-password` | `10/min` (`throttle:10,1`) | IP real |
| `GET /cadastros/empresas/confirmar/{token}` | `10/min` (`throttle:10,1`) | IP real |
| `POST /campo/ordens/{ordem}/evidencia` | `20/min` (`throttle:20,1`) | IP real |
| `POST /campo/mensagens` | `30/min` (`throttle:30,1`) | IP real |
| `POST /campo/alertas/{alerta}/exibido` | `30/min` (`throttle:30,1`) | IP real |
| `POST /campo/alertas/{alerta}/justificar` | `30/min` (`throttle:30,1`) | IP real |
| `GET /gps/ao-vivo`, `alertas-mensais`, `geo/buscar`, `geo/reverso` | `60/min` (`throttle:60,1`) | IP real |
| `POST /gps/localizacao`, `POST /gps/sincronizar` | `30/min` (`throttle:30,1`) | IP real |
| `POST /webhooks/payments/{gateway}` | `60/min` (`throttle:webhooks`) | IP real |
| `GET /cron/schedule` | `10/min` (`throttle:10,1`) | IP real |
| `GET /health/readiness` | `30/min` (`throttle:30,1`) | IP real |
| `POST /perfil/2fa/ativar` e `DELETE /perfil/2fa` | `5/min` (`throttle:5,1`) | IP real |
| `POST /perfil/2fa/confirmar` e `cancelar` | `10/min` (`throttle:10,1`) | IP real |
| `POST /assinatura/checkout` | `15/min` (`throttle:15,1`) | IP real |
| `POST /assinatura/pagamento/{pagamento}/confirmar` | `10/min` (`throttle:10,1`) | IP real |
| `POST /assinatura/cancelar` | `5/min` (`throttle:5,1`) | IP real |
| `POST /sistema/cache/limpar` | `5/min` (`throttle:5,1`) | IP real |
| `/relatorios/*` | `45/min` (`throttle:reports`) | Empresa / IP |
| `/relatorios/{relatorio}/exportar` | `15/min` (`throttle:exports`) | Usuário / IP |

Limitadores nomeados adicionais prontos em `AppServiceProvider`: `backups` (`6/min`), `uploads` (`15/min`), `web-global` (`180/min`) e `auth-strict` (`10/min`).

---

## 7. Cabeçalhos de Segurança sem Duplicidade

O **NEXUS-FIELD** já emite cabeçalhos de segurança em [SecurityHeaders.php](../app/Http/Middleware/SecurityHeaders.php) e no container ([docker/nginx/default.conf](../docker/nginx/default.conf)):

- `Strict-Transport-Security` (`max-age=63072000; includeSubDomains; preload` no Laravel)
- `Content-Security-Policy` (`default-src 'self'`, `object-src 'none'`, `frame-ancestors 'none'`, `connect-src 'self'`, `upgrade-insecure-requests`)
- `X-Content-Type-Options: nosniff`
- `X-Frame-Options: DENY`
- `Referrer-Policy: strict-origin-when-cross-origin`
- `Permissions-Policy: camera=(self), microphone=(), geolocation=(self), payment=()`
- `Cross-Origin-Opener-Policy: same-origin`
- `Cross-Origin-Resource-Policy: same-origin`
- `X-Permitted-Cross-Domain-Policies: none`

**Recomendação na Cloudflare:**
- **NÃO** crie Transform Rules de *Modify Response Header* para adicionar novamente CSP, HSTS, `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy` ou `Permissions-Policy`.
- **NÃO** habilite o HSTS automático da Cloudflare em cima do Laravel sem conferir a resposta final (evita cabeçalhos duplicados com `max-age` divergente).
- Caso deseje eliminar futuramente as cópias emitidas pelo próprio Nginx (`Permissions-Policy`, `Referrer-Policy`, `Strict-Transport-Security`, `X-Content-Type-Options`, `X-Frame-Options`), consolide-as em uma janela de rebuild completo do container Docker.

---

## 8. Checklist de Validação Pós-Ativação

1. Confirmar resposta HTTP `200` e ausência de cabeçalhos extras inesperados:
   ```powershell
   curl.exe -sI https://seudominio.com.br/login
   ```
2. Testar que `CF-Connecting-IP` sem o segredo válido **não** altera o IP nem burla o throttle de `/login` (deve registrar `proxy.cf_spoof_attempt` nos logs JSON e retornar `429` após 10 tentativas).
3. Testar o envio de um webhook de pagamento (HMAC válido) e confirmar que não recebe `403` de Managed Challenge.
4. Testar o envio contínuo de localização em `/campo` e `/gps/ao-vivo` por um técnico autenticado confirmando zero bloqueios indevidos.
