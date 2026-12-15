# Runbook de Resposta a Incidentes — NEXUS-FIELD

## 1. Detecção e Triagem

Sinais monitorados pelo `SecurityLogger` e pela tabela `audit_logs`:
- Picos de `401`, `403`, `429` ou `auth.login.failed` / `auth.login.throttled`.
- Eventos `webhook.invalid_signature`, `webhook.timestamp_replay_rejected` ou `webhook.ip_blocked`.
- Queda do endpoint `/health/readiness` (status `503`).
- Alterações inesperadas de permissões, planos ou conta raiz.

## 2. Contenção Imediata (primeiros 15 minutos)

1. **Ativar modo de defesa na borda:** habilitar *Under Attack Mode* na Cloudflare e bloquear IPs abusivos.
2. **Revogar sessões de conta comprometida (funciona inclusive com `SESSION_DRIVER=cookie`):**
   - Incrementar `users.session_version` no banco (`UPDATE users SET session_version = session_version + 1 WHERE id = ?`) ou suspender a conta (`status = 'inactive'`).
   - Em caso de comprometimento amplo, incrementar `session_version` de todas as contas e rotacionar `APP_KEY` na Vercel.
3. **Suspender empresa abusiva:** acessar `/plataforma/assinaturas` com a conta raiz e alterar o status da empresa para `suspended`.
4. **Revogar webhooks/integrações:** rotacionar `PAYMENT_WEBHOOK_SECRET` na Vercel e no painel do gateway.

## 3. Erradicação e Recuperação

1. Preservar evidências (exportar logs da Vercel e `audit_logs` do período antes de limpar qualquer estado).
2. Corrigir a causa raiz e validar com a suíte automatizada (`php artisan test tests/Feature/SecurityHardeningTest.php`).
3. Se houver corrupção ou exclusão maliciosa de dados, restaurar o backup criptografado mais recente íntegro:
   ```bash
   CONFIRM_RESTORE=SIM ./scripts/security/restore-db.sh ./backups/nexusfield-nexus_db-YYYYMMDD-HHMMSS.sql.gz.enc
   ```
4. Verificar `/up` e `/health/readiness` antes de liberar o tráfego.

## 4. Comunicação de Incidente (LGPD — Art. 48 / ANPD)

Em caso de incidente que possa acarretar risco ou dano relevante aos titulares de dados pessoais, comunicar à **ANPD** e aos **titulares** em prazo razoável (conforme Resolução CD/ANPD nº 15/2024 — em regra, até 3 dias úteis da ciência) contendo:
- Descrição da natureza dos dados pessoais afetados;
- Informações sobre os titulares envolvidos;
- Medidas técnicas e de segurança utilizadas para a proteção dos dados;
- Riscos relacionados ao incidente;
- Medidas adotadas para reverter ou mitigar os efeitos do prejuízo;
- Canal de contato do Encarregado pelo Tratamento de Dados (DPO).

## 5. Roteiro de Varredura Periódica (OWASP ZAP)

Executar contra ambiente de homologação (nunca contra terceiros):
```bash
docker run --rm -t ghcr.io/zaproxy/zaproxy:stable zap-baseline.py \
  -t https://homologacao.nexusfield.com.br \
  -r zap-report.html
```
Revisar todos os achados `High` e `Medium` antes de promover novas releases críticas.
