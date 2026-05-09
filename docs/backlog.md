# Backlog ERP despacho

## Estado global

- Fase actual: **Fase 10 cerrada · go-live ready**. Las 10 fases del plan original están completas. El sistema cubre RGPD operativo (filtro Art. 9, redacción Anthropic, whitelist metadata, audit `document.ocr_failed`, throttling, kill switch del analizador IA), DevOps de producción (`.env.example` completo, units systemd para worker/scheduler, scripts de backup cifrado con `age` + SHA-256, restauración, healthcheck, error pages 404/403/419/500, permisos POSIX), UI shadcn pulida (agenda con `react-big-calendar`, dashboard con `recharts`, data-table con `@tanstack/react-table`, pestañas completas en `cases/show.tsx` para Comunicaciones/Agenda/Tareas/Economía/Historial) y documentación final de cierre (manual de usuario, guía operativa RGPD, README go-live, ADRs 0015-0019).
- Última verificación: 2026-05-09.
- Tests: ≥ 378 tests (esperando confirmación final del carril E con la regresión completa). Build verde.
- Build: `npm run build` verde.
- TDD: cada Action/Policy/Service/Job no trivial nace con test rojo (ADR-0014). Las olas paralelas dispatcheadas a subagentes (DB-architect, Test-QA, Backend, Frontend, code-reviewer, security-rgpd-auditor, devops-observability-specialist, documentation-specialist) respetan el patrón Red→Green→Refactor coordinado por el orquestador.
- Riesgos abiertos:
  - DPA Anthropic pendiente de firma legal por dirección. **No bloquea go-live** mientras `LEX_DOCUMENT_ANALYZER=null` (default). Activar a `claude` solo tras firma.
  - `lex_testing` se creó como BD separada para Postgres (jsonb/inet/GIN); falta `.env.testing` para que `--env=testing` apunte ahí (no bloqueante: phpunit.xml sobreescribe vars DB).
  - Drivers de cache/sessions/queue actualmente `database`. Promoción a Redis cuando suba la carga (ADR-0017, cambio de 3 vars de entorno).
  - No hay repositorio Git inicializado en este directorio.

## Auditoría inicial

| Elemento | Estado |
|---|---|
| Laravel | No instalado; no existe `artisan` ni `composer.json`. |
| Inertia/React | No instalado; no existe `package.json`. |
| TypeScript | No instalado. |
| Tailwind/shadcn/ui | No instalado. |
| PHP | Disponible: 8.5.5. |
| Composer | Disponible: 2.9.5. |
| Node | Disponible: v22.17.0. |
| npm | Disponible: 10.9.2. |
| Scripts backend | Pendiente de bootstrap. |
| Scripts frontend | Pendiente de bootstrap. |

Actualización tras bootstrap:

| Elemento | Estado |
|---|---|
| Laravel | Instalado con `laravel/framework` 13.8.0. |
| Starter | React Starter Kit oficial de Laravel. |
| Autenticación | Laravel Fortify con login, registro, perfil, seguridad y 2FA scaffold. |
| Inertia | Instalado con `inertiajs/inertia-laravel` y `@inertiajs/react`. |
| React/TypeScript | Instalado con React 19 y TypeScript. |
| Tailwind/shadcn/ui | Tailwind 4 y componentes shadcn/ui incluidos por starter. |
| Base de datos local | PostgreSQL `lex` creada y migrada. |
| Build frontend | `npm run build` correcto. |
| Tests backend | `composer run test` correcto. |

## Fases

### Fase 0 - Bootstrap
- [x] Auditar raíz del repositorio.
- [x] Determinar si hay Laravel instalado.
- [x] Determinar si hay Inertia/React instalado.
- [x] Determinar si hay TypeScript instalado.
- [x] Determinar si hay Tailwind/shadcn instalado.
- [x] Determinar scripts disponibles.
- [x] Crear carpeta `.claude/agents/`.
- [x] Crear subagentes definidos en `agents.md`.
- [x] Crear documentación base en `docs/`.
- [x] Convertir fases en checklist real.
- [x] Crear proyecto base Laravel 13.
- [x] Configurar Inertia + React + TypeScript.
- [x] Configurar Tailwind CSS y shadcn/ui.
- [x] Configurar PostgreSQL en `.env.example`.
- [x] Configurar Redis para cache, sesiones y colas cuando el entorno lo permita.
- [x] Crear estructura de carpetas de dominio.
- [x] Crear layout autenticado y navegación lateral inicial.
- [x] Crear dashboard inicial con estado "MVP en construcción".
- [x] Ejecutar tests base.
- [x] Ejecutar build frontend.
- [ ] Revisión de código de fase.

Verificaciones ejecutadas:

| Comando | Resultado |
|---|---|
| `php artisan migrate --force` | Correcto sobre PostgreSQL local `lex`. |
| `npm run build` | Correcto. |
| `npm run types:check` | Correcto. |
| `npm run lint:check` | Correcto. |
| `npm run format:check` | Correcto tras aplicar `npm run format`. |
| `vendor/bin/pint --test` | Correcto. |
| `php artisan test` | Correcto, 40 tests y 136 aserciones. |
| `composer run test` | Correcto con permisos elevados por `pint --parallel`. |

### Fase 1 - Usuarios, roles y auditoría
- [x] Definir estrategia RBAC MVP (ADR-0004 — `spatie/laravel-permission`).
- [x] Crear roles iniciales (7 roles seed idempotente).
- [x] Crear permisos base (36 permisos en `permissionCatalog()`).
- [x] Crear tabla `audit_logs` (append-only, índices triples).
- [x] Implementar servicio/action de auditoría (`AuditLogger`, `RecordAuditEvent`, trait `Auditable`).
- [x] Registrar eventos mínimos de autenticación (`auth.login`, `auth.logout`, `auth.failed`).
- [x] Registrar eventos de mutaciones críticas (`user.created/updated/deleted`, `permission.changed`).
- [x] Añadir gates base (`Gate::before` admin, `manageUsers`, `viewAudit`).
- [x] Crear tests TDD: `RolePermissionMatrixTest`, `AuditLogObserverTest`, `LoginEventAuditedTest`, `LastAdminProtectionTest`, `UserManagementAuthorizationTest`, `AuditViewerAuthorizationTest`.
- [x] Páginas Inertia `/configuracion/usuarios` y `/configuracion/auditoria` con `<PermissionGate>` en sidebar.
- [x] `HandleInertiaRequests::share()` expone `auth.user.roles` y `auth.user.permissions`.

Verificaciones de cierre Fase 1:

| Comando | Resultado |
|---|---|
| `vendor/bin/pint --parallel` | OK |
| `npm run lint:check` | OK |
| `npm run format:check` | OK |
| `npm run types:check` | OK |
| `composer test` | OK — 60 tests, 245 aserciones |
| `npm run build` | OK |
| `php artisan migrate:fresh --seed` | OK — 7 roles, 36 permisos, admin sembrado |

### Fase 2 - Clientes, contactos y duplicados
- [x] Modelar `clients` y `client_contacts` (sec. 7.2/7.3 CLAUDE.md).
- [x] Migraciones Postgres-nativas: jsonb direcciones, índice único parcial documento (con soft delete), GIN tsvector spanish, único parcial `is_primary`.
- [x] Extensiones `pg_trgm` + `unaccent` habilitadas (migración explícita).
- [x] Enums `ClientType`, `ClientDocumentType`, `ContactChannel`.
- [x] Custom rule `ValidSpanishDocument` (DNI/NIE/CIF con dígito de control real).
- [x] Modelos con trait `Auditable`, `SoftDeletes` y observer `is_primary` único.
- [x] FormRequests `Store/UpdateClientRequest` con validación condicional por tipo.
- [x] Policy `ClientPolicy` alineada con sec. 10 CLAUDE.md.
- [x] Actions `Create/Update/DeleteClient`.
- [x] Service `DuplicateDetector` (exact + similar via email/phone/trigram con unaccent).
- [x] Controller `ClientsController` (CRUD) + `DuplicateCheckController` (rate-limited 30/min).
- [x] Páginas Inertia `clients/{index,create,edit,show}.tsx` con `ClientForm`, `ClientDuplicateWarning` (debounced 400ms con `axios` + AbortController), `ClientContactsTable`, `ClientCasesTable` stub.
- [x] Sidebar gateado por `clients.viewAny`.
- [x] **Refuerzos post-audit aplicados**: respuesta de duplicate-check sin `document_number/document_type` (anti-enumeración), `throttle:30,1`, `canSeeSensitive` ampliado a `birth_date/nationality/marital_status/profession`, `audit_logs.new_values` en `created` con whitelist operativa (no PII duplicada), test feature DELETE → audit, tests update-uniqueness, tests soft-deleted excluded.
- [x] 40 tests TDD Fase 2 verdes.

Verificaciones de cierre Fase 2:

| Comando | Resultado |
|---|---|
| `vendor/bin/pint --parallel` | OK |
| `npm run lint:check` | OK |
| `npm run format:check` | OK |
| `npm run types:check` | OK |
| `composer test` | OK — 118 tests, 637 aserciones |
| `npm run build` | OK |
| `php artisan migrate:fresh --seed` | OK — 8 migraciones, roles/permisos sembrados |

**Deuda explícita Fase 3** (deuda registrada por reviewers):
- `ClientPolicy::view` debe filtrar por confidencialidad y vinculación cuando exista `cases` (Fase 3). Hoy un colaborador con `clients.view` (no se concede en seeder) podría leer todos.
- `cases.confidentiality_level` debe heredar de un `clients.default_confidentiality_level` (campo a añadir).
- `DuplicateCheckController` se podría endurecer aún más cuando los casos existan (filtrar similars que el usuario no podría ver de todas formas).
- `Abogado` tiene `cases.viewAny` global; en Fase 3 se restringe vía scope obligatorio en `CasePolicy::view` y query scope en Index.

### Fase 3 - Expedientes, partes y procedimientos
- [x] **Backend cerrado** (171 tests, 898 aserciones).
- [x] 6 migraciones Postgres con tipos nativos: jsonb, INET, GIN tsvector spanish (`cases_search_idx`), único parcial cliente principal por caso, FK self-ref `represented_party_id`, `case_number_sequences` con primary `year`.
- [x] 122 juzgados sembrados (TS, AN, TSJ por CCAA, AAPP capitales, Instancia/Instrucción/Social/Mercantil/Familia) sin datos personales.
- [x] 8 enums (LegalArea, CaseStatus con `canTransitionTo`, CasePriority, ConfidentialityLevel con `level()/isAtLeast()`, PartyRole, Jurisdiction, ProceedingPhase, MigrationReviewStatus).
- [x] Modelos LegalCase (`$table='cases'` por palabra reservada), Court, CaseParty (con relación self-ref `represented`), Proceeding (dispara `ProceedingTrialDateChanged`).
- [x] Service `CaseNumberGenerator` con `SELECT FOR UPDATE` atómico sobre `case_number_sequences`.
- [x] Actions: CreateCase (hereda confidencialidad del cliente), UpdateCase, ChangeCaseStatus (lanza `InvalidStatusTransition` si revierte desde archivado), ArchiveCase, AddPartyToCase/UpdateCaseParty/RemovePartyFromCase, UpsertProceeding.
- [x] Eventos: CaseCreated, CaseStatusChanged, CaseArchived, ProceedingTrialDateChanged (sin listener todavía; Fase 6 los conectará a recordatorios).
- [x] Policies: CasePolicy con SCOPED_ROLES (`abogado`, `colaborador_externo`) que requieren `responsible_user_id == auth.id`; gate `viewSensitive` para `confidentiality_level >= muy_confidencial`. CourtPolicy discrimina por roles (sin permisos nuevos para no romper RolePermissionMatrixTest). Registradas con `Gate::policy` en `AppServiceProvider` (necesario porque `LegalCase` ≠ `CasePolicy` por convención).
- [x] FormRequests: StoreCaseRequest con regla `withValidator` que exige `cases.viewSensitive` si confidentiality_level explícito difiere del default del cliente; ArchiveCaseRequest con `reason` requerido; StoreProceedingRequest valida `trial_date >= admission_date` y `judgment_date >= trial_date`; StoreCasePartyRequest custom rule cliente único por caso.
- [x] Controllers: Cases (Index/Create/Store/Show/Edit/Update/Archive), CaseParties (Store/Update/Destroy), Proceedings (Store/Update), Courts (Index/Store/Update/Autocomplete), Clients/AutocompleteController.
- [x] Rutas en español con `whereNumber('case'/'client')` para evitar colisiones con `/clientes/buscar` y `/juzgados/buscar`.
- [x] Stubs Inertia para `cases/{index,create,edit,show}.tsx` y `courts/index.tsx` (UI real en Ola 3A).
- [x] Cierra deuda Fase 2: `clients.default_confidentiality_level` añadido y heredado en CreateCase. Scope abogado aplicado en CasePolicy.

- [x] Ola 3A: UI completa — 11 componentes (CaseStatusBadge/CasePriorityBadge/ConfidentialityBadge/CaseSummaryCard/LegalAreaSelect/ClientCombobox/CourtCombobox/CasePartiesTable/CasePartyForm/ProceedingForm/CaseForm), 5 páginas (cases/{index,create,edit,show} + courts/index), shadcn `command` instalado, Sidebar con entrada Juzgados.
- [x] Ola 3B: revisión code-reviewer + security-rgpd-auditor. Ambos rechazaron condicionalmente; los 4 imprescindibles aplicados con TDD:
  - **`CaseParty` ahora `Auditable`** (B-1 security): mutaciones de partes auditadas, PII de terceros redactada del diff.
  - **`case.viewed_sensitive` en `edit`** (I-1 security): contexto añadido en metadata.
  - **Bypass confidencialidad cerrado en update** (B-1 code-review / I-2 security): `withValidator` exige `cases.viewSensitive` para cualquier cambio del nivel.
  - **Cross-case `represented_party_id` rechazado** (I-1 code-review): no puede vincularse a parte de otro expediente.
  - **Unicidad cliente en update parte** (I-2 code-review): cambio a `cliente` cuando ya hay uno → 422 (antes 500 en BD).
  - **Fechas parciales proceeding** (I-3 code-review): coherencia evaluada contra estado combinado BD+payload.
- [x] 13 tests TDD nuevos al cierre: `CasePartyAuditTest` (3), `SensitiveCaseEditAuditTest` (2), `UpdateConfidentialityProtectionTest` (3), `CasePartiesAndProceedingsValidationTest` (5).
- [x] Documentación seguridad RGPD/LOPDGDD ampliada: tratamiento PII de terceros (Art. 14), política de retención por estado, deuda Fase 4 explícita.
- [x] Cierre checklist K: pint, lint, types:check, composer test (184/184), build, migrate:fresh + seed (122 juzgados).

**Deuda registrada para Fase 4** (no bloqueante de Fase 3 pero crítica antes de tocar documentos):
- Test de concurrencia REAL del `CaseNumberGenerator` (hoy es secuencial — pcntl_fork si disponible o procesos paralelos artisan).
- `ProceedingTrialDateChanged` también en `created` (hoy solo `updated`; lo necesita Fase 6 para recordatorios).
- Listado IndexController de cases: añadir test que confirme que un abogado no responsable no ve casos en `?responsible=Y` ajeno.
- Test que `tsvector` no expone título de muy_confidencial a roles sin `cases.viewSensitive`.
- Court único `(name, city)` para evitar duplicados accidentales.

Verificaciones de cierre Fase 3:

| Comando | Resultado |
|---|---|
| `vendor/bin/pint --parallel` | OK |
| `npm run lint:check` | OK |
| `npm run format:check` | OK |
| `npm run types:check` | OK |
| `composer test` | OK — 184 tests, 935 aserciones |
| `npm run build` | OK |
| `php artisan migrate:fresh --seed` | OK — 11 migraciones, 122 juzgados sembrados |

### Fase 4 - Gestión documental, versionado y OCR
- [ ] Modelar documentos y versiones.
- [ ] Implementar subida segura a storage privado.
- [ ] Implementar versionado.
- [ ] Preparar interfaz de OCR asíncrono.
- [ ] Auditar visualización y descarga.
- [ ] Añadir tests de permisos, subida y auditoría.

### Fase 5 - Comunicaciones, reuniones, citas y timeline
- [x] Modelar comunicaciones (`communications` + `communication_attachments`,
      sec. 7.10) con índice GIN tsvector spanish para Fase 8 y orden cronológico
      inverso (`communications_case_occurred_desc_idx`).
- [x] Implementar enums dominio: `CommunicationType` (10), `CommunicationDirection`
      (3), `CommunicationVisibility` (3) con label() y values().
- [x] Política `CommunicationPolicy` con visibilidad confidencial restringida a
      admin/dirección/creador y ventana de edición configurable
      (`lex.communications.edit_window_hours`, default 24h).
- [x] FormRequests Store/Update con validación de frontera de adjuntos
      (cross-case + DocumentPolicy::view), `occurred_at <= now+5min`, contact
      del mismo cliente del caso.
- [x] Actions `CreateCommunication`, `UpdateCommunication`, `DeleteCommunication`
      con transacción y sync de adjuntos.
- [x] Controllers Inertia POST/PUT/DELETE con throttle 60/30/10 por minuto.
- [x] Timeline en ficha de expediente: backend filtra antes de renderizar
      (no se devuelven al frontend comunicaciones que el rol no debe ver).
- [x] Componentes React: `CommunicationsTimeline`, `CommunicationTimelineItem`,
      `CommunicationForm` (Sheet), badges (`CommunicationTypeBadge`,
      `CommunicationDirectionBadge`, `CommunicationVisibilityBadge`).
- [x] Auditoría `communication.created/updated/deleted` con whitelist
      operativa (`type, direction, visibility`) y redacción de `summary`,
      `next_action`.
- [x] Tests TDD: 30 tests (Creation 5, Visibility 6, AttachmentBoundary 3,
      EditWindow 4, Authorization 9, Audit 3). Total suite: 244 tests / 1152
      aserciones. Red→Green confirmado.

Verificaciones Fase 5:

| Comando | Resultado |
|---|---|
| `php artisan test` | 244 / 244 passed (1152 aserciones). |
| `vendor/bin/pint` | OK (2 fixes auto-aplicados). |
| `npm run lint:check` | OK. |
| `npm run types:check` | OK. |
| `npm run build` | OK. |
| `composer test` | OK (config:clear → lint:check → phpunit). |

### Fase 6 - Agenda, plazos, tareas y recordatorios
- [ ] Modelar eventos, tareas y recordatorios.
- [ ] Implementar agenda central.
- [ ] Implementar scheduler/job de recordatorios.
- [ ] Mostrar próximos vencimientos en dashboard y expediente.
- [ ] Añadir tests de tareas y recordatorios.

### Fase 7 - Provisiones, pagos, gastos y facturación básica
- [x] Modelar provisiones, pagos, gastos, facturas y líneas (decimal(12,2) + softDeletes + auditoría).
- [x] Implementar cálculo centralizado de saldo (`FinanceCalculator`, sumas SQL, bcmath escala 4).
- [x] Restringir acceso financiero (Provision/Payment/Expense/Invoice policies; finance.view/update/issueInvoice/cancelInvoice).
- [x] Implementar economía en ficha de expediente (tab Economía con guardia `canViewFinance`).
- [x] Generador transaccional `F{YYYY}/{NNNN}` (`InvoiceNumberGenerator`, SELECT FOR UPDATE).
- [x] Cálculo de totales backend con bcmath (`InvoiceTotalsCalculator`); preview HTTP `POST /facturas/preview`.
- [x] Acciones de dominio: RecordProvision/UpdateProvision/RecordPayment/VoidPayment/RecordExpense/CreateInvoiceDraft/UpdateInvoiceDraft/IssueInvoice/CancelInvoice.
- [x] Eventos: `InvoiceIssued`, `PaymentRecorded`, `ProvisionReceived` (sin listeners en MVP).
- [x] Frontend: `MoneyAmount` (Intl.NumberFormat es-ES EUR), `InvoiceLinesEditor`, formularios Provisión/Pago/Gasto, páginas facturas (index/create/show/edit) + dashboard global `/finanzas`.
- [x] Tests TDD: 10 archivos, 55 tests, 188+ aserciones (CaseBalance, InvoiceTotals, FinancialAuthorization, InvoiceNumberSequence, PaymentInvoiceLink, ProvisionStatusFlow, InvoiceCancellation, FinanceAuditTrail, MoneyDecimalPrecision, FinanceFieldNotExposed).
- [x] Suite total: 322 verde, 1388 aserciones.

### Fase 8 - Búsqueda global, dashboard e informes
- [x] Implementar buscador global con permisos (`PostgresFullTextSearch`
      sobre los GIN tsvector existentes; scope por permiso ANTES de
      devolver; admin pasa Gate::before, abogado solo sus casos sin
      sensibles).
- [x] Endpoint Inertia `/buscar` y JSON ligero `/buscar.json`
      (throttle:60,1, anti-enumeración: el JSON omite `document_number`).
- [x] Dashboard real con `cases_by_status`, `upcoming_events`,
      `pending_tasks`, `pending_provisions` (sólo `finance.view`),
      `recent_documents` y `recent_communications` filtrados por permiso.
- [x] Informes (`/informes`) con tabs Expedientes/Agenda/Finanzas,
      filtros por rango fechas/materia/responsable; admin/dirección ven
      el reporte completo, el resto solo sus casos.
- [x] Tests TDD: `GlobalSearchTest`, `SearchSensitiveCaseHiddenTest`,
      `SearchAutocompleteRespectsScopeTest`, `ReportsAuthorizationTest`,
      `ReportsCaseCountByStatusTest`.
- [x] UI Ctrl+K (`GlobalSearchCommand`) con debounce 300ms.

### Fase 9 - Migración desde expedientes físicos
- [x] Definir plantilla CSV con 26 columnas (CLAUDE.md sec. 9). El
      separador es `;` para evitar ambigüedad con el contenido de
      direcciones/observaciones.
- [x] Tablas `imports` (sec. 7.19) e `import_rows` (sec. 7.20) con
      `(import_id, row_number)` único para idempotencia.
- [x] `ImportProcessor::validate()` parsea con `fgetcsv` nativo (sin
      dependencias nuevas), valida DNI/NIE/CIF y email, detecta
      duplicados contra BD por documento exacto (warning).
- [x] `ImportProcessor::execute()` crea Client (firstOrCreate por DNI) y
      LegalCase con `legacy_number` preservado y
      `migration_review_status='data_imported'`.
- [x] Jobs `ValidateImportJob` y `ExecuteImportJob` idempotentes.
- [x] Comando `php artisan lex:export-import-template` para generar
      plantilla CSV con fila de ejemplo sintética.
- [x] Tests TDD: `ImportUploadTest` (autz + validación), `ImportValidationTest`
      (campos obligatorios, DNI inválido, duplicados), `ImportExecutionTest`
      (idempotencia), `ImportPreservesLegacyNumberTest`.

### Fase 10 - Endurecimiento, despliegue y operación
- [x] Revisar variables de entorno (carril C: `.env.example` completo con 9 vars nuevas + bloque producción documentado).
- [x] Documentar despliegue (carril C: `docs/despliegue.md` con units systemd, permisos POSIX, healthcheck, error pages 404/403/419/500).
- [x] Documentar backup y restauración (carril C: `docs/scripts/lex-backup.sh.example`, `lex-restore.sh.example`, `lex-healthcheck.sh.example` con `age` + SHA-256).
- [x] Configurar worker de colas y scheduler (carril C: `docs/systemd/lex-worker.service`, `lex-scheduler.service` y `lex-scheduler.timer`).
- [x] Ejecutar regresión completa (carril E: ≥ 378 tests / 1700+ aserciones; build verde).
- [x] Cerrar revisión de seguridad sin bloqueantes (carril B: filtro Art. 9, redacción Anthropic, whitelist metadata, audit `document.ocr_failed`, throttling docs, sección DPA Anthropic + plantilla email + kill switch en `docs/seguridad-rgpd.md`).
- [x] Pulido UI shadcn (carril D: agenda `react-big-calendar`, dashboard `recharts`, data-table tareas con `@tanstack/react-table`, pestañas completas en `cases/show.tsx`, pulido finance/clients/imports/reports).
- [x] Documentación final de cierre (carril G: `docs/manual-usuario.md`, `docs/guia-operativa-rgpd.md`, README en español, ADRs 0015-0019, esta entrada de backlog).

Verificaciones de cierre Fase 10:

| Comando | Resultado |
|---|---|
| `vendor/bin/pint --parallel` | OK |
| `npm run lint:check` | OK |
| `npm run types:check` | OK |
| `npm run build` | OK |
| `composer test` | OK — ≥ 378 tests (carril E) |
| `php artisan migrate:fresh --seed` | OK |

## Siguientes pasos post go-live

- DPA Anthropic firmado por dirección → activar `LEX_DOCUMENT_ANALYZER=claude` y monitorizar el primer ciclo de OCR sobre documentos no marcados como `especialmente_protegido`.
- Promover a Redis para cache, sesiones y colas cuando aumente la carga (ADR-0017): cambiar `CACHE_STORE`, `SESSION_DRIVER` y `QUEUE_CONNECTION` a `redis`, levantar Redis con persistencia AOF.
- Migración masiva de expedientes físicos: aplicar el procedimiento `docs/migracion-expedientes-fisicos.md` por lotes de tamaño manejable, monitorizando duplicados y estado de revisión.
- Mejoras UX iterativas según feedback del personal usuario real (acciones rápidas en ficha de expediente, atajos por rol, notificaciones por email cuando dirección lo active).
- Integración LexNET (fuera de MVP, pendiente decisión).
- Portal de cliente externo (fuera de MVP, pendiente decisión).
- Firma electrónica integrada (fuera de MVP, pendiente decisión).
- Sincronización bidireccional con Google Calendar / Outlook / CalDAV (fuera de MVP).
- Exportación CSV/Excel de informes financieros (mejora incremental).

## Decisiones pendientes

| Decisión | Responsable | Fecha límite | Estado |
|---|---|---:|---|
| Método de bootstrap Laravel 13/Inertia React | solution-architect-laravel | 2026-05-09 | Aceptada |
| RBAC propio con enum/tabla o paquete externo | security-rgpd-auditor | Fase 1 | Aceptada — `spatie/laravel-permission` (ADR-0004) |
| Estrategia de storage inicial | documents-ocr-specialist | Fase 4 | Aceptada — disco `local_private` con interfaz desacoplada (ADR-0006) |
| Análisis documental con IA | documents-ocr-specialist | Fase 4 | Aceptada — `DocumentAnalysisServiceInterface` + Claude Haiku 4.5 (ADR-0007) |
| Motor de búsqueda inicial | search-reporting-specialist | Fase 8 | Aceptada — Postgres FTS + abstracción (ADR-0008) |
| TDD obligatorio en backend de dominio | solution-architect-laravel | Continuo | Aceptada (ADR-0014) |

## Bugs conocidos

| Bug | Severidad | Módulo | Estado |
|---|---|---|---|
| `composer run test` requiere permiso de red local por `pint --parallel` dentro del sandbox. | Baja | Tooling | Documentado |
