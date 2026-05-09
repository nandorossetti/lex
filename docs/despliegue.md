# Despliegue y operación

## Estado

Tras Fases 1-9 cerradas y entrando en Fase 10 (endurecimiento), este documento recoge el procedimiento operativo real del MVP. Plantillas systemd y scripts de backup/restore/healthcheck están extraídos a ficheros reales en `docs/systemd/` y `docs/scripts/`.

## Stack instalado

| Componente | Versión | Notas |
|---|---|---|
| PHP | 8.3+ | Requerido por Laravel 13. |
| Composer | 2.x | |
| Node | 22 LTS | Vite 8 y React 19. |
| Laravel | 13.7 | con Fortify (auth + 2FA), Inertia 3, Wayfinder. |
| PostgreSQL | 14+ | tipos `jsonb`, `INET`, GIN tsvector spanish, `pg_trgm`, `unaccent`. |
| Redis | opcional | Documentado para producción; MVP usa drivers de BD. Ver ADR-0017. |
| spatie/laravel-permission | 7.4 | RBAC. |

## Variables de entorno críticas

Editar `.env` en el servidor (NO commit). Plantilla en `.env.example`.

```ini
APP_ENV=production
APP_KEY=base64:...                                  # php artisan key:generate
APP_URL=https://lex.tudespacho.es
APP_TIMEZONE=Europe/Madrid                          # ADR-0012
APP_DEBUG=false                                     # NUNCA true en producción
LOG_LEVEL=warning
LOG_CHANNEL=daily
LOG_DAILY_DAYS=14

DB_CONNECTION=pgsql
DB_HOST=...
DB_DATABASE=lex
DB_USERNAME=lex_app                                 # NO usar 'postgres' en producción
DB_PASSWORD=...

QUEUE_CONNECTION=database                           # default; redis = ADR-0017 upgrade
SESSION_DRIVER=database
CACHE_STORE=database
SESSION_SECURE_COOKIE=true                          # HTTPS obligatorio
SESSION_ENCRYPT=true

# Fase 4 — Documentos / OCR/IA
LEX_DOCUMENT_ANALYZER=null                          # 'null' = sin Claude (default seguro)
LEX_DOCUMENT_MAX_MB=50
LEX_DOCUMENT_ANALYZER_SKIP_LEVELS=especialmente_protegido
ANTHROPIC_API_KEY=                                  # solo si analyzer=claude
ANTHROPIC_MODEL=claude-haiku-4-5
ANTHROPIC_TIMEOUT=60
ANTHROPIC_LOG_LEVEL=warning

# Retención y dominio
LEX_AUDIT_RETENTION_YEARS=6
LEX_INVOICE_SERIES=F
LEX_FINANCE_PROVISION_OVERFLOW=0

# Mail
MAIL_FROM_ADDRESS="no-reply@despacho.local"
MAIL_FROM_NAME="${APP_NAME}"

# Fase 1 — bootstrap de admin (NUNCA committear)
SEED_ADMIN_PASSWORD=                                # password fuerte; vacío en producción
```

## Procedimiento de despliegue inicial

```bash
# 1. Clonar y dependencias
git clone <repo> /var/www/lex
cd /var/www/lex
composer install --no-dev --optimize-autoloader
npm ci
npm run build

# 2. Configuración
cp .env.example .env
# Editar .env con valores reales (DB, APP_URL, etc.).
php artisan key:generate

# 3. Permisos POSIX (ver sección dedicada más abajo)

# 4. Extensiones Postgres (una sola vez)
psql -d lex -c 'CREATE EXTENSION IF NOT EXISTS pg_trgm; CREATE EXTENSION IF NOT EXISTS unaccent;'

# 5. Migraciones + roles/permisos
php artisan migrate --force
php artisan db:seed --class=Database\\Seeders\\RolesAndPermissionsSeeder --force
php artisan lex:create-admin admin@tudespacho.es --name="Administrador"

# 6. Cache de configuración y rutas
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache
```

## Permisos POSIX producción

El disco `local_private` (`storage/app/private`) almacena documentos confidenciales. Aplicar permisos restrictivos:

```bash
sudo chown -R www-data:www-data storage bootstrap/cache
sudo find storage bootstrap/cache -type d -exec chmod 0750 {} \;
sudo find storage bootstrap/cache -type f -exec chmod 0640 {} \;
sudo chmod 0700 storage/app/private
```

Notas:
- `config/filesystems.php` ya fija `permissions` a 0600/0700 para el disco `local_private`. La línea `chmod 0700` refuerza el directorio raíz por si Laravel no lo creó con esos modos.
- La aplicación NO usa `Storage::url()` para documentos privados — todo va por controlador autorizado. **No** ejecutar `php artisan storage:link` salvo que se sirvan assets públicos vía el disco `public`.
- Verificar que `storage/app/private` no es accesible desde `public/`.

## Worker de colas (CRÍTICO en producción)

El sistema usa colas para:
- Análisis OCR/IA de documentos (`AnalyzeDocumentJob` — queue `documents`).
- Despacho de recordatorios (`DispatchDueRemindersJob` — queue `default`).

Plantilla en `docs/systemd/lex-worker.service` — copiar a `/etc/systemd/system/`:

```bash
sudo cp docs/systemd/lex-worker.service /etc/systemd/system/
sudo mkdir -p /var/log/lex && sudo chown www-data:www-data /var/log/lex
sudo systemctl daemon-reload
sudo systemctl enable --now lex-worker.service
sudo systemctl status lex-worker.service
```

Flags relevantes (ya en la plantilla): `--queue=documents,default --tries=3 --max-time=3600 --sleep=3`. Si en el futuro se promociona Redis (ADR-0017), basta con cambiar `QUEUE_CONNECTION=redis` en `.env` y reiniciar el worker — el comando no cambia.

## Scheduler (CRÍTICO para recordatorios — Fase 6)

`DispatchDueRemindersJob` se programa cada 5 min y `PurgeOldAuditLogsJob` diario en `routes/console.php`. Sin scheduler corriendo NUNCA se enviarán recordatorios ni se purgarán logs.

Plantillas en `docs/systemd/lex-scheduler.service` (oneshot) y `docs/systemd/lex-scheduler.timer` (cada minuto). Copiar a `/etc/systemd/system/`:

```bash
sudo cp docs/systemd/lex-scheduler.service /etc/systemd/system/
sudo cp docs/systemd/lex-scheduler.timer /etc/systemd/system/
sudo systemctl daemon-reload
sudo systemctl enable --now lex-scheduler.timer
sudo systemctl list-timers | grep lex
```

Alternativa cron clásica (si systemd no está disponible):

```cron
* * * * * cd /var/www/lex && php artisan schedule:run >> /dev/null 2>&1
```

## Backups cifrados con `age`

Estrategia: dump nocturno (BD + storage privado), cifrado asimétrico con `age`, checksums SHA-256, rotación 30 días en local, retención 6 años en almacenamiento frío (LOPDGDD).

Scripts reales en `docs/scripts/`:
- `lex-backup.sh.example` — dump BD + tar storage + cifrado age + sha256 + rotación.
- `lex-restore.sh.example` — verifica sha256, descifra, restaura en BD/dir paralelo (no sobreescribe).

Instalación recomendada:

```bash
# 1. Generar par de claves age (UNA vez, guardar privada en bóveda)
age-keygen -o /root/.age/lex-backup.key
grep '^# public key:' /root/.age/lex-backup.key > /etc/lex/age_recipients.txt

# 2. Copiar script con permisos restrictivos
sudo cp docs/scripts/lex-backup.sh.example /usr/local/sbin/lex-backup.sh
sudo chmod 0700 /usr/local/sbin/lex-backup.sh
sudo chown root:root /usr/local/sbin/lex-backup.sh

# 3. Cron nocturno
sudo tee /etc/cron.d/lex-backup <<'EOF'
0 3 * * * root LEX_APP_DIR=/var/www/lex /usr/local/sbin/lex-backup.sh /backups /etc/lex/age_recipients.txt >> /var/log/lex/backup.log 2>&1
EOF
```

Restauración (modo rehearsal mensual obligatorio):

```bash
sudo cp docs/scripts/lex-restore.sh.example /usr/local/sbin/lex-restore.sh
sudo chmod 0700 /usr/local/sbin/lex-restore.sh
LEX_APP_DIR=/var/www/lex /usr/local/sbin/lex-restore.sh \
  /backups/lex-db-20260509-030000.dump.age \
  /backups/lex-storage-20260509-030000.tar.age \
  /root/.age/lex-backup.key
```

El script restaura en `${DB_DATABASE}_restore` y `storage/app/private.restored` para no destruir datos vivos. Promoción manual tras smoke test.

**Probar restauración mensualmente** en máquina aislada. Sin prueba, el backup es un placebo.

## Logs

- Aplicación: `storage/logs/laravel-YYYY-MM-DD.log` (canal `daily`, rotación honra `LOG_DAILY_DAYS`, default 14 días).
- Worker: `/var/log/lex/worker.log` (configurado en la unit) o `journalctl -u lex-worker.service`.
- Web: nginx/apache access + error logs separados, fuera del scope de la app.

**Reglas de minimización (PII)**:
- Producción: `LOG_LEVEL=warning` y `LOG_CHANNEL=daily`.
- NO loggear DNI/NIF, emails, teléfonos ni contenido documental. Si un job necesita trazar un documento, usar el `id` o `checksum`, nunca `original_filename`.
- NO incluir bodies de requests en logs (los canales `single`/`daily` no añaden `request` por defecto; mantenerlo así).
- Errores 5xx van a `daily.ERROR` con stack trace pero **sin payload del request**.
- Los audit logs sensibles viven en `audit_logs` (tabla, no filesystem) y se purgan a `LEX_AUDIT_RETENTION_YEARS` años por `PurgeOldAuditLogsJob`.

## Monitorización mínima

Healthcheck en `docs/scripts/lex-healthcheck.sh.example` verifica 5 sondas:
1. HTTP 200 en `/up` (endpoint Laravel default).
2. `lex-worker.service` activo.
3. `lex-scheduler.timer` activo.
4. Tabla `jobs` con menos de 1000 pendientes.
5. Recordatorios `pending` con `fires_at` atrasado más de 1 hora < 50.

Las sondas usan `psql` directo (no `php artisan tinker`) porque tinker requiere TTY y bootear el framework — no apto para cron.

Instalación recomendada:

```bash
sudo cp docs/scripts/lex-healthcheck.sh.example /usr/local/sbin/lex-healthcheck.sh
sudo chmod 0750 /usr/local/sbin/lex-healthcheck.sh

# Cron cada 5 min, alerta por email a admin si falla
sudo tee /etc/cron.d/lex-healthcheck <<'EOF'
*/5 * * * * root LEX_APP_DIR=/var/www/lex APP_URL=https://lex.tudespacho.es DB_DATABASE=lex DB_USERNAME=lex_app DB_HOST=127.0.0.1 PGPASSWORD=... /usr/local/sbin/lex-healthcheck.sh || echo "Lex healthcheck FAIL $(hostname)" | mail -s "Lex DOWN" admin@despacho.es
EOF

# Alternativa webhook (Slack/Teams):
# */5 * * * * root /usr/local/sbin/lex-healthcheck.sh || curl -X POST -H 'Content-type: application/json' --data '{"text":"Lex DOWN"}' "$SLACK_WEBHOOK"
```

## Comando admin producción

`php artisan lex:create-admin {email} --name="..."` se documenta en `app/Console/Commands/CreateAdminUser.php`. Pide password vía stdin (no en argv para no quedar en el shell history) y obliga a contraseña fuerte.

## Procedimiento ante incidentes

1. **Brecha sospechada**: parar el `lex-worker` y rotar `APP_KEY` solo si hay evidencia de exfiltración. Avisar al DPO en 72h (RGPD Art. 33).
2. **Storage corrupto**: restaurar último backup verificado. Validar checksums de `documents.checksum` contra los binarios restaurados.
3. **Scheduler caído**: alarma `pending && fires_at < now() - 1h` en `reminders` (sonda 5 del healthcheck). Levantar el servicio y dejar que el job procese el backlog (idempotente).
4. **Worker bloqueado**: `systemctl restart lex-worker`. Revisar `failed_jobs` y reintentar con `php artisan queue:retry all` solo si los errores son transitorios.

## Checklist pre-go-live

- [ ] `.env` con valores producción y sin `APP_DEBUG=true`.
- [ ] `LOG_LEVEL=warning`, `LOG_CHANNEL=daily`, `LOG_DAILY_DAYS=14` confirmados.
- [ ] `SESSION_SECURE_COOKIE=true` y `SESSION_ENCRYPT=true`.
- [ ] HTTPS forzado (proxy nginx con `Strict-Transport-Security`).
- [ ] PostgreSQL con usuario dedicado (no `postgres`) y password rotado.
- [ ] Permisos POSIX aplicados (sección dedicada).
- [ ] `storage/app/private` excluido de cualquier `Storage::url()` o ruta pública (verificado con tests Fase 4).
- [ ] systemd: `lex-worker.service` activo y `lex-scheduler.timer` armado.
- [ ] `lex-backup.sh` instalado en cron y restauración probada al menos una vez.
- [ ] `lex-healthcheck.sh` armado en cron con destino de alerta real.
- [ ] Custom error pages (404/403/419/500) presentes en `resources/views/errors/`.
- [ ] Admin de producción creado con password fuerte (NO `LexAdmin2026!`).
- [ ] DPA Anthropic firmado **si y solo si** se activará `LEX_DOCUMENT_ANALYZER=claude`. Modo zero-retention configurado.
- [ ] Política de retención `audit_logs` activa (Fase 10).
- [ ] Procedimiento ARCO documentado y operativo (interno, fuera de código).

## Comandos de verificación

```bash
composer ci:check      # lint + format + types + tests
composer test          # suite completa
npm run build          # build producción
npm run types:check    # TS estricto
php artisan migrate:status
php artisan route:list --columns=method,uri,name | head -50
php artisan queue:listen --once    # smoke del worker
php artisan schedule:list
```
