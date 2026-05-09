# Seguridad y RGPD

## Estado

Documento inicial actualizado tras bootstrap. La aplicación base incluye autenticación Laravel Fortify, rutas protegidas por `auth` y `verified`, gestión de perfil y scaffold de 2FA.

## Principios obligatorios

- Todos los expedientes, documentos, comunicaciones y datos económicos son información sensible.
- Todo acceso relevante debe pasar por autenticación, autorización backend y auditoría cuando aplique.
- Los documentos no deben servirse desde rutas públicas directas.
- No se usarán datos reales de clientes en seeders, fixtures, pruebas o documentación.
- Los listados deben minimizar datos personales.
- Los logs de aplicación no deben incluir datos personales innecesarios.

## Roles iniciales previstos

- `admin`
- `direccion`
- `abogado`
- `administrativo`
- `contabilidad`
- `colaborador_externo`
- `solo_lectura`

## Permisos base previstos

- Ver, crear, editar y archivar expedientes.
- Ver, subir, descargar y eliminar documentos.
- Ver y editar economía.
- Ver auditoría.
- Administrar usuarios.
- Administrar configuración.

## Auditoría mínima

Implementada en Fase 1 (ADR-0005). Tabla `audit_logs` append-only. Acciones cubiertas hoy:

| Categoría | Acciones registradas |
|---|---|
| Autenticación | `auth.login`, `auth.logout`, `auth.failed` (vía listeners sobre eventos nativos Auth) |
| Gestión de usuarios | `user.created`, `user.updated`, `user.deleted` (vía trait `Auditable` en `User`) |
| Permisos | `permission.changed` (al asignar/cambiar roles desde `UsersController`) |

Mecánica:
- `App\Services\Security\AuditLogger` centraliza la escritura.
- `App\Support\Concerns\Auditable` (con `$auditable['sensitive']`) redacta diffs antes de guardar.
- Diffs en jsonb (`old_values`, `new_values`); IP en columna `INET` nativa Postgres; user agent text.
- No se escriben passwords, tokens 2FA ni `remember_token` en los logs (filtrados por `Auditable`).
- `AuditLog::$timestamps = false` y la única vía de creación lo setea `created_at` automáticamente — no hay updates desde aplicación.

Las acciones de Fases 2-7 (clientes, expedientes, documentos sensibles, comunicaciones, agenda, finanzas) se enchufarán al mismo trait/servicio.

## Checklist RGPD inicial

- [x] Completar `.env.example` sin secretos reales.
- [x] Implementar policies/gates base (`Gate::before` admin, `manageUsers`, `viewAudit`).
- [x] Implementar auditoría base (tabla, servicio, trait, listeners).
- [ ] Configurar storage privado para documentos (Fase 4).
- [ ] Documentar backup cifrado y restauración (Fase 10).
- [ ] Documentar retención y procedimiento de brechas (Fase 10).
- [ ] Revisar seeders y tests antes de incluir datos de ejemplo (continuo: hoy solo admin local con password documentada para dev).

## Riesgos abiertos

| Riesgo | Mitigación prevista | Estado |
|---|---|---|
| Acceso indebido a expedientes | Policies por modelo y roles. | Pendiente |
| Descarga directa de documentos | Storage privado y controlador autorizado. | Pendiente |
| Exposición de datos en logs | Convención de logging y revisión QA. | Pendiente |
| Permisos demasiado amplios | Revisión de seguridad por fase. | Pendiente |

## Controles ya presentes por starter

- Contraseñas gestionadas por mecanismos de Laravel.
- CSRF activo en rutas web.
- Login, registro, recuperación de contraseña y verificación de email mediante Fortify.
- Pantallas de perfil y seguridad bajo autenticación.
- 2FA disponible como scaffold de seguridad de usuario.

## Auditoría de cierre de Fase 4 — Documentos + OCR/IA Claude (2026-05-09)

### Threat model resumido

| Amenaza | Vector | Mitigación actual | Estado |
|---|---|---|---|
| Acceso directo al binario | URL `/storage/...` o symlink | `local_private` en `storage/app/private`, sin symlink en `public/`, descarga vía `DownloadController` | Cubierto |
| Descarga sin autorización | Enumeración de IDs por usuario autenticado | `Gate::authorize('download')` + `DocumentPolicy` con confidencialidad efectiva | Cubierto |
| Header injection en `Content-Disposition` | `original_filename` con CRLF | El displayName se construye desde `case.number + type + date + ext` (no usa `original_filename`); `makeDisposition` de Symfony sanitiza | Cubierto |
| Exfiltración masiva por usuario válido | Loop de descargas | Sin throttle en `documents.download/preview/show` | **Abierto (importante)** |
| Envío de Art. 9 (médico/penal) a Anthropic | OCR job sobre doc `especialmente_protegido` | Sin flag de exclusión por confidencialidad | **Abierto (bloqueante para producción)** |
| Transferencia internacional sin DPA | API a `api.anthropic.com` (USA) | `LEX_DOCUMENT_ANALYZER=null` por defecto; deuda DPA pendiente | Mitigado en MVP, abierto producción |
| Fuga de `ocr_text` a roles bajos | Inertia response | `ShowController::present()` no expone `ocr_text` ni `metadata` | Cubierto |
| Fuga de `ocr_text` vía búsqueda Fase 8 | `Document::searchByText` con `tsvector` | Pendiente: aplicar scope de confidencialidad antes de matching | **Abierto para Fase 8** |
| `metadata.partes` con PII de terceros | IA extrae denunciantes/víctimas | `Auditable::sensitive=['metadata']` redacta diffs, pero el campo se persiste sin minimización | **Importante** |
| Versión v1 con PII errónea | Soft-delete sin purga física | Documentado en deuda Fase 10 | Aceptado |
| Audit floods por `access_denied` | Atacante autenticado fuerza 403 masivos | Sin throttle ni dedupe | **Abierto (importante)** |
| Fallo silenciado en reintentos OCR | 5xx intento 1, OK intento 2 | Solo audit en `failed()` definitivo | Aceptado (riesgo bajo; ver más abajo) |

### Bloqueantes

1. **Sin filtro Art. 9 antes de enviar a Claude.** `AnalyzeDocumentJob::handle()` (`app/Jobs/AnalyzeDocumentJob.php:73-82`) llama al analyzer sobre cualquier documento si el adaptador es Claude, incluyendo expedientes `especialmente_protegido`. Antes de activar Claude en producción se exige flag de exclusión `LEX_DOCUMENT_ANALYZER_SKIP_LEVELS=especialmente_protegido` (lista de niveles en `config/lex.php`) verificado en el job: si `$document->effectiveConfidentiality()` está en la lista, marcar `skipped` y registrar `document.ocr_skipped` con motivo `art9_protected`. Bloqueante para usar Claude en producción; no bloqueante en MVP por estar el adaptador en `null`.

2. **Sin DPA firmado con Anthropic + cláusulas tipo de transferencia internacional.** Mientras `LEX_DOCUMENT_ANALYZER=null` no hay tratamiento, pero el día que se cambie a `claude` debe estar el contrato firmado, configurado el modo zero-retention y documentada la base de transferencia (Art. 46 RGPD: cláusulas tipo). Documentado en deuda y reforzado en checklist.

### Hallazgos importantes

- **Throttling ausente en endpoints documentales.** `routes/web.php:119-136` registra `documents.store`, `documents.show`, `documents.download`, `documents.preview`, `documents.destroy`, `document-versions.store` sin middleware `throttle:`. Otros endpoints sí lo aplican (`clients.store` 30/min, `duplicate-check` 30/min). Recomendado: `throttle:60,1` para `show/preview`, `throttle:30,1` para `download`, `throttle:20,1` para `store` y versiones, `throttle:10,1` para `destroy`.

- **`metadata.partes` se persiste íntegro.** `AnalyzeDocumentJob::handle()` (`app/Jobs/AnalyzeDocumentJob.php:81`) hace `array_merge($existingMetadata, $result->metadata)` sin saneo. La IA puede extraer nombres, DNIs, importes y fechas de víctimas/denunciantes mencionados en el documento. Aunque no se devuelve al frontend desde `ShowController`, el campo es accesible vía cualquier futuro controlador o búsqueda. Mitigaciones: (a) limitar las claves persistidas en `metadata` a una whitelist (`fechas`, `importes`, `partes_count`, `suggested_type`), (b) tratar `metadata` como texto cifrado en reposo Fase 10, (c) registrar `Auditable::sensitive=['metadata']` ya cubre el diff de auditoría — confirmado en `app/Models/Document.php:41`.

- **Logging del adaptador no debe filtrar binarios ni API key.** `ClaudeDocumentAnalyzer` (`app/Services/Documents/ClaudeDocumentAnalyzer.php:78-90`) hace `Http::withHeaders([...])->post(...)` sin `Http::withOptions(['debug' => true])` ni listeners. Confirmar que no se conecta `Http::globalRequestMiddleware` con logging genérico que volcaría headers (`x-api-key`) o body (binario base64) a `storage/logs`. Recomendación: añadir test que verifique que `Log::channel('default')` no captura `api.anthropic.com` con body. Documentar en `config/logging.php` un canal específico para Anthropic con `formatter` que redacte `data` y `x-api-key`.

- **Reintentos exitosos silencian el primer 5xx.** `AnalyzeDocumentJob::failed()` solo se llama tras agotar `$tries=3`. Un fallo transitorio en intento 1 que se resuelve en 2 no deja huella. **Aceptable** porque `OcrStatus::Processing → Done` ya implica éxito final, pero recomendado registrar `document.ocr_retry` con `attempt` y `error_class` (sin payload) en cada `RuntimeException` no terminal. Útil para detectar abuso de la API o degradación del proveedor.

- **`document.access_denied` puede usarse como amplificador.** Cada 403 escribe una fila en `audit_logs`. Sin throttle, un atacante autenticado con `solo_lectura` puede inflar la tabla. Mitigación: el throttle propuesto en el primer punto cubre este vector.

- **`Storage::fake('local_private')` en tests:** confirmado en 9 tests de `tests/Feature/Documents/`. `Storage::fake` reemplaza el disco con un disco en memoria/temp aislado durante el test, garantizando que los binarios no aterrizan en `storage/app/private` real. Pendiente: añadir un test boundary que asserte que tras la suite, `storage/app/private/cases/` no contiene basura.

- **`PreviewController` audita igual que `Show`** — confidencialidad ≥ muy_confidencial → `document.viewed`. Bien. Pero **no fuerza `Content-Disposition: inline`** explícito (`app/Http/Controllers/Documents/PreviewController.php:46-61`). Algunos navegadores podrían heredar comportamiento ambiguo si el mime no es de tipo renderizable. Recomendación: setear `inline; filename="..."` con `makeDisposition(DISPOSITION_INLINE, ...)` para coherencia.

### Cumplimiento RGPD/LOPDGDD

- **Art. 5 (minimización)**: cumplido en respuesta Inertia (`ShowController::present()` no expone `ocr_text` ni `metadata`).
- **Art. 9 (categorías especiales)**: **incompleto** — falta exclusión automática del análisis IA para `especialmente_protegido`. Antes de pasar `LEX_DOCUMENT_ANALYZER=claude` a producción, implementar.
- **Art. 14 (PII de terceros)**: el `metadata.partes` extraído por IA introduce nuevos titulares no informados. La doctrina del esfuerzo desproporcionado (Art. 14.5.b) puede aplicar, pero debe quedar registrado en el RAT (Art. 30) — pendiente Fase 10.
- **Art. 32 (seguridad técnica)**: cumplido en almacenamiento privado, descarga autorizada, auditoría. Falta cifrado en reposo selectivo (deuda Fase 10) y antivirus (deuda).
- **Art. 44-49 (transferencias internacionales)**: dependiente de DPA con Anthropic. Mientras `null`, no aplica. **Antes de activar Claude**: DPA + zero-retention + cláusulas tipo + actualización del RAT y de la cláusula informativa al cliente.
- **Art. 33-34 (brechas)**: el storage privado y la auditoría facilitan detectar exfiltración. Procedimiento operativo de brechas pendiente Fase 10.

### Recomendaciones para fases siguientes

- **Fase 5 (Comunicaciones)**: si las comunicaciones permiten adjuntar documentos existentes, la policy debe re-verificar `view` sobre cada `document_id` adjuntado, no confiar en que el usuario pueda verlo solo porque puede ver la comunicación. Visibilidad de comunicación + confidencialidad efectiva del documento son AND, no OR.
- **Fase 6 (Agenda)**: los recordatorios y notificaciones por email NO deben incluir `ocr_text`, `title` completo si el doc es `muy_confidencial+`, ni adjuntar el PDF — solo el link autenticado. La plantilla email debe diferenciar audiencia interna vs. cliente.
- **Fase 7 (Finanzas)**: las facturas y justificantes seguirán siendo `Document` con `document_type ∈ {factura, justificante_pago}`. Reforzar que el rol contabilidad NO puede ver/descargar otros tipos (ya cubierto en `DocumentPolicy`); validar con test de regresión cuando se añadan flujos económicos.
- **Fase 8 (Búsqueda)**: aplicar scope de confidencialidad efectiva ANTES del `tsvector` match. Patrón: `Document::query()->whereVisibleTo($user)->searchByText($q)`. Sin esto, el dashboard global filtra por permiso al final pero el SQL ya hizo full-text sobre docs vetados (timing side-channel teórico, peor: si el rendering del snippet no se filtra, fuga). Documentar el patrón en `solution-architect-laravel`.
- **Fase 10 (Endurecimiento)**:
  - Cifrado en reposo selectivo para `confidentiality_level ∈ {muy_confidencial, especialmente_protegido}`.
  - Antivirus pre-persistencia (interfaz desacoplada `AntivirusServiceInterface`).
  - DPA Anthropic firmado y zero-retention activado antes de `LEX_DOCUMENT_ANALYZER=claude` en producción.
  - Purga física de versiones tras retención.
  - Test boundary que asserte limpieza de `storage/app/private` tras suite.
  - Job `PurgeOldDocumentsJob` aplicando política de retención por estado de expediente.

### Aprobación

**APROBADO con condiciones** para cierre de Fase 4 en MVP (modo `LEX_DOCUMENT_ANALYZER=null`). Los hallazgos importantes (throttling, whitelist `metadata`, logging Anthropic, ocr_retry audit) deben atenderse en un sprint inmediato post-cierre o, como mínimo, antes de empezar Fase 5. Los bloqueantes (filtro Art. 9, DPA Anthropic) son **NO-GO para activar `claude` en producción** — quedan registrados como gates para el día que se cambie el adaptador.

## Refuerzos aplicados al cierre de Fase 3 (post audit + code-review)

- **`CaseParty` ahora `Auditable`** con `sensitive=['document_number','phone','email','address','notes']` y `created_log_keys=['party_type','case_id']`. Cualquier alta/edición/borrado de partes (procuradores, letrados, clientes principales, contrarios) deja audit log `case_party.created/updated/deleted` con PII de terceros redactada del diff.
- **`case.viewed_sensitive` también desde `edit`**: abrir la pantalla de edición de un expediente `muy_confidencial+` queda trazado con `metadata.context='edit'`. (En `update` el log de cambios ya genera trazabilidad por `case.updated`.)
- **Bypass de confidencialidad cerrado**: `UpdateCaseRequest` ya valida que cualquier cambio de `confidentiality_level` requiere `cases.viewSensitive`. Antes, un rol con `cases.update` podía degradar/escalar el nivel sin permiso explícito.
- **Cross-case `represented_party_id`** rechazado en `Store/UpdateCasePartyRequest` con mensaje específico. Antes, era posible enlazar como representada a una parte de OTRO expediente, lo que permitía inferir relaciones entre clientes.
- **`UpdateCasePartyRequest`** valida unicidad de cliente por caso al cambiar `party_type` (antes daba 500 al chocar con índice único parcial).
- **`UpdateProceedingRequest`** evalúa coherencia de fechas contra estado combinado BD+payload (no solo payload). Antes, un PUT parcial con `judgment_date` anterior a `trial_date` ya persistida pasaba sin error.
- **Tests añadidos**: `CasePartyAuditTest` (3), `SensitiveCaseEditAuditTest` (2), `UpdateConfidentialityProtectionTest` (3), `CasePartiesAndProceedingsValidationTest` (5).

## Tratamiento de PII de terceros (Art. 14 RGPD)

`case_parties` almacena `phone`, `email`, `address`, `document_number` de procuradores contrarios, letrados contrarios, peritos, testigos, denunciados, etc. **Estos datos NO se obtuvieron del interesado** y RGPD Art. 14 obliga, en principio, a informar al titular en plazo razonable.

Postura del despacho (a documentar en el registro de actividades de tratamiento Art. 30):

- **Base legal**: interés legítimo (Art. 6.1.f) y obligación legal procesal — defensa de los derechos del cliente en el procedimiento. La actividad pertenece al ámbito del secreto profesional.
- **Excepción Art. 14.5.b** (esfuerzo desproporcionado): aplicable cuando el tercero es identificable solo a partir de documentación procesal pública (sentencias, escritos, demandas notificadas). Documentar caso por caso.
- **Categorías y origen**: solo los datos estrictamente necesarios para el procedimiento, normalmente extraídos de la documentación judicial recibida.
- **Retención**: mientras el procedimiento esté activo + plazos de prescripción (general 6 años; civil/laboral según el caso). Tras la prescripción, anonimización (`AnonymizeCaseParty`) — **pendiente Fase 10**.
- **Procedimiento ARCO de partes contrarias**: cualquier ejercicio de derechos por parte de un tercero que aparezca como `case_party` se gestiona caso por caso, comprobando la existencia del procedimiento y el legítimo interés vigente. **UI de gestión de derechos pendiente Fase 10**.

## Política de retención por estado de expediente (LOPDGDD/secreto profesional)

- Expediente `archivado`: conservación mínima 5 años desde el archivo. Tras ese plazo, `AnonymizeCase` action (pendiente Fase 10) NULL-ifica PII pero conserva `id`, `number`, `audit_logs` para trazabilidad histórica.
- Expediente `cerrado`: conservación 6 años (plazo Ley General Tributaria si hay facturación asociada). Tras ese plazo se evalúa anonimización.
- Casos con secreto profesional reforzado o procedimientos penales: conservación según prescripción del delito (incluido eventos imprescriptibles).
- `audit_logs` se conservan al menos 6 años (ya documentado tras Fase 1) y se purgan/anonimizan vía `PurgeOldAuditLogsJob` (Fase 10).

## Deuda explícita registrada para Fase 4 (Documentos)

- Aplicar el mismo patrón de defensa en profundidad que `IndexController` de expedientes a documentos: filtrar por confidencialidad **antes** de paginar.
- Auditar visualización (no solo descarga) en documentos cuyo expediente sea `muy_confidencial+`.
- Storage privado fuera de `public/`. Descargas siempre por `StreamedResponse` autorizado, nunca URL firmada de larga duración.
- Cifrado en reposo para documentos cuyo caso sea `muy_confidencial` o `especialmente_protegido`.
- OCR job: respeta redacción Art. 9 — no indexar `ocr_text` para roles sin `cases.viewSensitive`.
- Antivirus/escaneo previo a la persistencia (interfaz desacoplada).
- Firmar DPA con Anthropic antes de activar `ClaudeDocumentAnalyzer` en producción (zero-retention + sub-encargados).

## Refuerzos aplicados al cierre de Fase 2 (post audit + code-review)

- **Anti-enumeración**: la respuesta de `POST /clientes/comprobar-duplicado` ya NO devuelve `document_number` ni `document_type`. Solo `id` y `display_name` para el match exacto, y `id, display_name, score, reason, reasons` para los similares.
- **Rate limit**: `throttle:30,1` en la ruta `clients.duplicate-check`. Bloquea ataques de enumeración masiva.
- **Minimización RGPD ampliada (Art. 5.1.c)**: en `ClientsController::presentForShow`, los roles sin `clients.update` ni `clients.delete` reciben `null` en `notes, fiscal_address, notification_address, birth_date, nationality, marital_status, profession`.
- **Audit log de creación con whitelist**: `audit_logs.new_values` en `client.created` y `user.created` ya no duplica PII. Se persiste solo claves operativas (`type, document_type` para Client; `is_active` para User). La trazabilidad funcional se mantiene vía `entity_id` que enlaza con la fila real. Configurable por modelo via `$auditable['created_log_keys']`.
- **`forceFull` eliminado** de `ClientsController::edit`: la minimización por permiso es la única fuente de verdad. Si en el futuro se concede `clients.update` parcial, no hay leak.
- **Tests añadidos**: `DuplicateCheckResponseSecurityTest` (2), `ClientShowMinimisationTest` (4), `CreatedAuditWhitelistTest` (2), `ClientDestroyAndUpdateTest` (4 — DELETE→audit, update unique, update-self, soft-deleted excluded).

## Deuda RGPD/LOPDGDD a abordar en Fases 3-10

- **Art. 15 (acceso del titular)**: pendiente endpoint de export con todos los datos del cliente. Programado para Fase 10.
- **Art. 17 (supresión)**: hoy se hace soft-delete. La anonimización irreversible (`AnonymizeClient` action que NULL-ifique PII conservando id+audit) está pendiente para Fase 10.
- **Cláusula informativa**: el campo `data_protection_notice_delivered_at` existe pero la UI para registrarlo se difiere. Mientras, el consentimiento se captura fuera de la app y se importa cuando se rellene el campo. Deuda explícita.
- **Confidencialidad heredada**: en Fase 3, `cases.confidentiality_level` debe heredar de `clients.default_confidentiality_level` (campo a añadir).
- **Anonimización de contactos al borrar cliente**: hoy `client_contacts` con cascada física tras `forceDelete` desaparece, pero soft-delete del padre los deja huérfanos. La regla de retención y limpieza se documenta en Fase 10.
- **Logging operativo**: revisar `config/logging.php` para deshabilitar `log_context` con PII en errores 500. Programado Fase 10.

## Refuerzos aplicados al cierre de Fase 1 (post code-review)

- **Login bloqueado para cuentas inactivas**: `Fortify::authenticateUsing` en `FortifyServiceProvider` rechaza el login si `is_active = false` o `disabled_at != null`. Devuelve null como cualquier login fallido (no revela si la cuenta existe ni si está deshabilitada). El evento `Failed` se dispara y queda auditado, lo que permite detectar abuso de cuentas suspendidas.
- **`last_login_at` y `last_login_ip` se actualizan en cada login exitoso** desde `RecordLoginAudit`. Útil para investigaciones forenses y para detectar accesos desde IPs inesperadas.
- **`auth.logout` resiliente**: `AuditLogger::record` admite ahora un `$userId` explícito y, si `Auth::id()` es null (caso del evento `Logout` que dispara tras `Auth::logout()`), infiere el id desde el `entity` cuando es un `User`. Cubierto por test.
- **Tests añadidos**: `InactiveUserCannotAuthenticateTest` (3), `LastLoginRecordedTest` (1), reforzado `LoginEventAuditedTest`.

## Controles ya presentes tras Fase 1

- Modelo de roles y permisos: `spatie/laravel-permission`. 7 roles + 36 permisos en `RolesAndPermissionsSeeder` (catálogo público vía métodos estáticos `permissionCatalog()` y `roleMatrix()`).
- Gate global `before` que concede al rol `admin` cualquier comprobación de permiso (tras seed inicial, además todos los permisos están asignados explícitamente al admin para resistir accidentes).
- Gates `manageUsers` (admin) y `viewAudit` (admin/dirección) registrados en `AppServiceProvider::registerAuthorization()`.
- Middleware `can:manageUsers` y `can:viewAudit` aplicados a `/configuracion/usuarios*` y `/configuracion/auditoria` respectivamente.
- Inertia `share()` expone `auth.user.roles[]` y `auth.user.permissions[]`. Frontend usa hook `usePermissions` y `<PermissionGate>` solo para UX (no es la última fuente de verdad).
- `LastAdminCannotBeRemoved`: la regla en `UpdateUserRequest::withValidator` y en `UsersController::destroy` impide quedarse sin admin activo (cubierto por `LastAdminProtectionTest`).
- Matriz de permisos validada por `RolePermissionMatrixTest` — si la matriz cambia y el seeder no, el test falla.

## Tratamiento de PII en logs de seguridad

- `auth.failed` ya no almacena el email en claro. Se guarda `email_hash` (HMAC SHA-256 con `APP_KEY`) para detectar intentos repetidos contra el mismo destinatario y `email_masked` (forma `j***@d***.tld`) para forenses humanas. Decisión adoptada tras la auditoría de cierre de Fase 1.
- El resto de claves de auditoría no contienen PII sensible más allá del nombre/email del usuario al que pertenece la acción (entity).

## Política de retención de auditoría

- `audit_logs` se conserva mínimo **6 años** desde su creación, plazo conservador para cubrir secreto profesional y obligaciones LOPDGDD/Ley General Tributaria. Los registros vinculados a procedimientos judiciales pueden necesitar conservación adicional según el plazo de prescripción del asunto.
- Tras ese plazo, los registros se anonimizan (user_id → null) o se archivan a cold storage cifrado. Implementación pendiente para Fase 10 — añadir job programado `PurgeOldAuditLogsJob` con configuración en `config/lex.php`.
- Eliminación de un usuario: `audit_logs.user_id` ya está definido con `nullOnDelete()`, por lo que el log queda preservado de forma anónima cuando un usuario se elimina (no rompe trazabilidad histórica del despacho).

## Deuda técnica registrada (heredada por fases siguientes)

- **Contabilidad** tiene `documents.upload` y `documents.download` como permisos base. La sec. 10 CLAUDE.md restringe esto a documentos financieros. La restricción se aplicará en **`DocumentPolicy` de Fase 4** (`document_type ∈ {factura, justificante_pago}` para contabilidad). El permiso amplio se justifica en MVP solo porque no hay docs sensibles aún.
- **Abogado** tiene `cases.viewAny` global, pero la sec. 10 dice "Ver todos los expedientes: No". La restricción "solo asignados o responsable" se aplicará vía **scope obligatorio en `CasePolicy::view` y query scope en Index** durante **Fase 3**. El test `CaseAuthorizationMatrixTest` debe cubrirlo antes del cierre de esa fase.
- **Colaborador externo**: hoy solo tiene `cases.view` (sin viewAny). En Fase 3 hay que validar que la Policy retorna `false` por defecto salvo expediente expresamente asignado.

## Password de admin sembrado

- El seeder `AdminUserSeeder` corre solo en `local` y `testing` (gate explícito en `DatabaseSeeder::run()`). Lee `env('SEED_ADMIN_PASSWORD')` antes del fallback dev `LexAdmin2026!`. En staging/CI **debe** definirse la variable en el entorno.
- Producción nunca pasa por el seeder. El admin de producción se crea con un comando administrativo dedicado o vía `php artisan tinker`, documentado en `docs/despliegue.md`.

## Controles pendientes (siguientes fases)

- Policies por modelo de dominio (Fase 2: `ClientPolicy`; Fase 3: `CasePolicy` con gate `viewSensitive` + scope; Fase 4: `DocumentPolicy` con confidencialidad efectiva).
- Storage privado y descargas siempre vía controlador con audit (Fase 4).
- DPA con proveedor del análisis documental IA (Anthropic) — solo activable en producción tras firmarlo (Fase 4).
- Backups cifrados, retención automatizada de auditoría y procedimiento de brechas (Fase 10).
- Registro de actividades de tratamiento (Art. 30 RGPD) — documento operativo, no código (Fase 10).

## Finanzas — controles aplicados (Fase 7)

- **Acceso restrictivo**: `finance.view` (lectura) y `finance.update`
  (mutaciones) gobiernan todo el módulo. Colaborador externo y solo
  lectura **NO** lo tienen y reciben 403 en cualquier endpoint
  financiero. Tests que cierran la matriz: `FinancialAuthorizationTest`.
- **Anti-leak en `/expedientes/{case}`**: el campo `economy` del payload
  Inertia es `null` para roles sin `finance.view`. Confirmado por
  `FinanceFieldNotExposedToUnauthorizedTest` (4 escenarios). El frontend
  no renderiza la pestaña Economía si recibe `null`.
- **Defensa anti-cross-client**: `RecordProvision` y `RecordPayment`
  toman `client_id` del caso, no del payload del cliente. El
  `StorePaymentRequest` valida además que la factura asociada pertenece
  al MISMO cliente del caso.
- **Concurrencia**: `InvoiceNumberGenerator` (SELECT FOR UPDATE) y
  `RecordPayment::maybeMarkInvoiceCobrada` (lockForUpdate sobre invoice
  dentro de la transacción) cierran race conditions de duplicación de
  número y de doble cobro.
- **Auditoría redactada**: `notes` (provisión, pago, gasto) y
  `payer_name` (pago) se filtran en `audit_logs` (whitelist
  `created_log_keys` + `sensitive`). Acciones específicas:
  `provision.created/updated`, `payment.created/updated/deleted`,
  `expense.created`, `invoice.created/issued/cancelled`. Las dos últimas
  se loguean con `AuditLogger::record` explícito porque son
  transiciones de estado que la simple actualización Eloquent no
  describe bien.
- **Decimal seguro (ADR-0011)**: `decimal(12,2)` en BD; `decimal:2` cast
  Eloquent; bcmath con `Money::SCALE_INTERNAL=4`/`SCALE_PERSIST=2` y
  redondeo half-away-from-zero. Tests `MoneyDecimalPrecisionTest`
  cubren la trampa de IEEE 754, líneas con qty/unit_price decimales y
  agregados con tipos de IVA mixtos.
- **Inmutabilidad de facturas emitidas**: `InvoicePolicy::update`
  rechaza cualquier modificación cuando el estado no es `borrador`.
  Solo `IssueInvoice`/`CancelInvoice` cambian estado, ambas con audit
  log dedicado.
- **Throttling defensivo**: 30/min en mutaciones financieras, 10/min en
  `destroy`/`issue`/`cancel`, 60/min en `preview` (cálculo barato y
  llamado en vivo desde el editor).

## Encargados de tratamiento — Anthropic (B2, Fase 10)

> **Estado: pendiente firma legal.** Mientras
> `LEX_DOCUMENT_ANALYZER=null` (configuración por defecto), no hay
> tratamiento de datos por parte de Anthropic y esta sección actúa como
> gate previo a cambiar el adaptador a `claude` en producción.

### Naturaleza de la relación

- **Responsable del tratamiento**: el despacho.
- **Encargado**: Anthropic PBC (proveedor de la API que ejecuta el
  análisis documental).
- **Datos tratados**: el binario completo del documento (incluida PII de
  cliente y de terceros) más prompts de sistema. La respuesta vuelve al
  despacho como `ocr_text` y `metadata`.
- **Finalidad**: extracción de texto y metadatos estructurados (fechas,
  importes, sugerencia de tipo documental).
- **Categorías especiales**: nunca para documentos
  `especialmente_protegido` (filtro Art. 9 implementado, B1).
- **Localización**: Anthropic opera desde EE. UU. → transferencia
  internacional (Art. 44–49 RGPD).

### Documentos a firmar antes de activar `LEX_DOCUMENT_ANALYZER=claude`

Checklist bloqueante. Ningún ítem puede quedar abierto al activar el
adaptador en producción:

- [ ] **DPA Anthropic (Data Processing Addendum)** firmado por la
      cuenta del despacho. Solicitar a Anthropic vía portal o
      contactando con `privacy@anthropic.com`.
- [ ] **Cláusulas Contractuales Tipo (CCT/SCC)** Decisión 2021/914 UE
      adjuntas al DPA, módulo 2 (responsable → encargado fuera del EEE).
      Anthropic incluye SCC en su DPA estándar; verificar antes de
      firmar.
- [ ] **Modo zero-retention** activado en cuenta Anthropic (no se
      almacenan inputs/outputs para entrenamiento ni más allá de la
      ventana operativa). Confirmar por escrito con su equipo.
- [ ] **Sub-encargados** declarados en el DPA listados en el RAT
      (Art. 30 RGPD) del despacho.
- [ ] **TIA (Transfer Impact Assessment)** documentada: análisis del
      acceso de autoridades estadounidenses (FISA 702, EO 12333) y
      medidas suplementarias (cifrado en tránsito TLS, exclusión Art. 9
      en origen, modo zero-retention).
- [ ] **Actualización del RAT** del despacho con el tratamiento
      "análisis IA de documentos" y su flujo a Anthropic.
- [ ] **Cláusula informativa al cliente** (Art. 13 RGPD) actualizada
      con la categoría "transferencia a EE. UU. para análisis IA del
      contenido de documentos jurídicos" + identificación del encargado.
- [ ] **Aprobación interna firmada** por dirección/socios y, si aplica,
      por el DPO del despacho.

### Plantilla de email/ticket al responsable legal

```
Para: [responsable-legal@despacho]
Cc: dirección
Asunto: [Lex ERP] Activación analizador IA — DPA Anthropic pendiente firma

Solicito revisión y firma del Data Processing Addendum (DPA) de
Anthropic para activar el módulo de análisis documental IA en
producción (LEX_DOCUMENT_ANALYZER=claude). Adjunto:

  1. DPA Anthropic (versión vigente).
  2. Cláusulas Contractuales Tipo (CCT/SCC) UE módulo 2.
  3. Análisis de impacto de transferencia (TIA).
  4. Borrador de actualización del RAT (Art. 30 RGPD).
  5. Borrador de la nueva cláusula informativa Art. 13 RGPD.

Notas técnicas:
- En el ERP, los documentos clasificados como "especialmente_protegido"
  (Art. 9 RGPD) NO se envían a Anthropic — filtro implementado y
  cubierto por test (AnalyzeDocumentSkipsArt9Test).
- La metadata persistida está limitada por whitelist a {fechas,
  importes, partes_count, suggested_type}; cualquier otra clave que la
  IA devuelva se descarta.
- La API key se carga desde el entorno y nunca se loguea (canal
  `anthropic` con processor de redacción).
- Quedo a la espera de la confirmación firmada para mover el flag en
  producción.

[Solicitante]
```

### Kill switch — revocación inmediata del consentimiento

Procedimiento operativo si el cliente revoca el consentimiento, si se
detecta un incidente con Anthropic, o si dirección decide pausar el
tratamiento:

1. **Despliegue**: cambiar `LEX_DOCUMENT_ANALYZER=null` en el `.env` de
   producción y reiniciar workers (`php artisan queue:restart`). A
   partir de ese momento, todos los documentos nuevos quedan en
   `ocr_status='skipped'` sin contactar la API.
2. **Inflight**: los jobs ya despachados pero no ejecutados resolverán
   `DocumentAnalysisServiceInterface` desde el container con el binding
   refrescado y, al ser `NullDocumentAnalyzer`, se cortocircuitan a
   `skipped`. **No quedan llamadas pendientes a Anthropic**.
3. **Borrado de claves**: opcionalmente, vaciar `ANTHROPIC_API_KEY=` en
   `.env`; el adaptador Claude lanza `RuntimeException` si la key no
   está, lo que añade defensa en profundidad si alguien revierte el
   flag por error.
4. **Auditoría**: el cambio de configuración debe quedar registrado por
   el sistema operativo de despliegue (no es un evento del ERP).
   Documentar en el RAT la fecha de pausa.
5. **Ejercicio del derecho del titular**: si la revocación viene de un
   cliente concreto, además del kill switch global se debe verificar
   que sus expedientes no tengan `metadata` IA persistida
   (`Document::query()->where('case_id', ...)
   ->whereNotNull('metadata')`); si la hay, decidir entre purga o
   anonimización (procedimiento ARCO Fase 10).

## Throttling documental (B4)

Tabla aplicada en `routes/web.php` para los endpoints documentales.
Defensa frente a exfiltración masiva por usuario válido y frente a
audit floods (cada 403 escribe `document.access_denied`):

| Endpoint | Ruta | Throttle |
|---|---|---|
| Subida nueva | `POST /expedientes/{case}/documentos` (`documents.store`) | `throttle:20,1` |
| Visualización Inertia | `GET /documentos/{document}` (`documents.show`) | `throttle:60,1` |
| Descarga | `GET /documentos/{document}/descargar` (`documents.download`) | `throttle:30,1` |
| Preview inline | `GET /documentos/{document}/preview` (`documents.preview`) | `throttle:60,1` |
| Borrado | `DELETE /documentos/{document}` (`documents.destroy`) | `throttle:10,1` |
| Nueva versión | `POST /documentos/{document}/versiones` (`document-versions.store`) | `throttle:20,1` |

Razonamiento:

- `download` 30/min es lo bastante alto para un perfil legítimo
  (revisar 30 documentos en 1 minuto es plausible) y bajo para
  contener exfiltración con `xargs curl` por usuario comprometido.
- `destroy` 10/min: el borrado es soft pero queda en
  `audit_logs.document.deleted`; un atacante podría usarlo para
  inflar la auditoría y/o ocultar trazas. 10/min permite limpiezas
  legítimas y contiene abuso.
- `show`/`preview` 60/min: navegación normal de pestañas en una
  ficha de expediente. Si un perfil necesita más, el patrón es de
  bot.
- `store`/`versiones` 20/min: subida humana realista; impide
  flood de subidas para reventar quota disco o storage S3.

Las claves del throttle son por usuario autenticado (Laravel default),
no por IP, lo que es correcto para un ERP interno: dos abogados detrás
del mismo NAT no se penalizan entre sí.

## Logging del adaptador Anthropic (B3)

Canal dedicado `anthropic` (`config/logging.php`):

- Driver `daily`, fichero `storage/logs/anthropic.log`, retención por
  defecto 14 días (`ANTHROPIC_LOG_DAYS`).
- Nivel por defecto `warning` (`ANTHROPIC_LOG_LEVEL`); en local se
  puede subir a `info` o `debug` para diagnóstico.
- Tap `App\Logging\Taps\ApplyAnthropicRedaction` que enchufa el
  processor `App\Logging\AnthropicRedactionProcessor` a todos los
  handlers del canal.

El processor aplica DOS reglas sobre `context` y `extra` del registro
(recursivo):

1. Cualquier clave cuyo nombre contenga `api_key`, `apikey`, `secret`,
   `token`, `cookie` o `authorization` (case-insensitive) se sustituye
   por el literal `[REDACTED]`. Headers HTTP conocidos
   (`Authorization`, `x-api-key`, `anthropic-api-key`, `Cookie`,
   `Set-Cookie`) se redactan dentro del array `headers`.

2. Las claves `body`, `payload`, `request_body`, `response_body`,
   `data`, `content`, `text` se sustituyen por
   `[REDACTED-CONTENT length=N]`, donde N es la longitud del valor
   original. Esto evita filtrar al fichero de log:
   - el binario base64 del PDF subido,
   - el `ocr_text` ya extraído,
   - cualquier fragmento de respuesta literal de la IA.

Campos seguros que SIEMPRE se preservan (no caen en regla 1 ni 2):
`event_type`, `model`, `latency_ms`, `status_code`, `request_id`,
`document_id`, `document_version_id`, `dropped_keys`, `Content-Type`,
`anthropic-version`, `attempt`, `error_class`.

Puntos del código que escriben al canal `anthropic`:

- `App\Services\Documents\ClaudeDocumentAnalyzer::analyze()` — emite
  `anthropic.response_ok` (info) y `anthropic.response_error`
  (warning) con `event_type`, `model`, `status_code`, `latency_ms`,
  `document_version_id`. Sin headers, sin body.
- `App\Jobs\AnalyzeDocumentJob::handle()` — emite
  `analyzer.metadata_keys_dropped` (info) cuando la IA devuelve
  claves fuera del whitelist (B6) con `dropped_keys` (lista de
  nombres, no contenido).

Test de regresión: `Tests\Unit\Logging\AnthropicRedactionProcessorTest`
cubre los cuatro casos críticos (header, key sospechosa, body
truncado, recursión a `extra`).
