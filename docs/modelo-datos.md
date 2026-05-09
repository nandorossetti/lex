# Modelo de datos

## Estado

Documento inicial basado en `agents.md`. La plantilla Laravel ya aporta migraciones base de usuarios, cache, jobs y columnas 2FA.

## Principios

- PostgreSQL será la base de datos objetivo.
- Las relaciones críticas deben tener claves foráneas e índices explícitos.
- Los importes económicos usarán `decimal`, nunca `float`.
- Las entidades sensibles deberán integrarse con policies y auditoría.
- Las columnas JSON se reservarán para metadatos variables justificados.

## Entidades previstas

| Entidad | Fase | Estado |
|---|---:|---|
| `users` | 0/1 | Extendida en Fase 1 con `is_active`, `last_login_at`, `last_login_ip`, `disabled_at`. |
| `roles` / `permissions` | 1 | Implementadas con `spatie/laravel-permission` (ADR-0004). 7 roles, 36 permisos. |
| `model_has_roles` / `model_has_permissions` / `role_has_permissions` | 1 | Pivot del paquete spatie. |
| `audit_logs` | 1 | Implementada. Append-only, `(entity_type,entity_id)`, `(action,created_at)`, `(user_id,created_at)` indexados. jsonb para old/new/metadata, INET para ip_address. |
| `clients` | 2 | Implementada Fase 2. softDeletes, jsonb para direcciones, único parcial `(document_type, document_number)` solo con documento informado y no borrado, índice GIN tsvector('spanish') sobre nombre/apellido/razón social. **Fase 3:** añadido `default_confidentiality_level` (string libre, indexado) para que los expedientes hereden confidencialidad del cliente principal. |
| `client_contacts` | 2 | Implementada Fase 2. cascadeOnDelete sobre `clients`. Único parcial `is_primary = TRUE` por `client_id` (máximo un contacto principal). |
| `courts` | 3 | Implementada Fase 3. Catálogo de juzgados/tribunales (CLAUDE.md 7.6). Índice `(jurisdiction, city)` y `name`. Sembrada con ~120 entradas representativas (TS, AN, 17 TSJ ×2 salas, AAPP de 25 capitales ×2 secciones, Juzgados de Instancia/Instrucción/Social/Mercantil/Familia en 4 ciudades grandes) vía `CourtsSpainSeeder` idempotente. |
| `case_number_sequences` | 3 | Implementada Fase 3. Tabla auxiliar para generar `cases.number` (`YYYY-NNNN`) con `SELECT FOR UPDATE` por año. PK = `year` (smallint), `last_value` (integer). Sin id ni timestamps por diseño. |
| `cases` | 3 | Implementada Fase 3 (CLAUDE.md 7.4). Modelo Eloquent será `LegalCase` con `$table='cases'`. softDeletesTz, `number` único, índices simples (legacy_number, client_id, responsible_user_id, status, legal_area, opened_at, archived_at) y compuesto `(status, opened_at)`. Índice GIN tsvector('spanish') `cases_search_idx` sobre number+legacy_number+title+subject. `client_id` restrictOnDelete; usuarios nullOnDelete. |
| `case_parties` | 3 | Implementada Fase 3 (CLAUDE.md 7.5). cascadeOnDelete sobre `cases`. FK self-ref `represented_party_id` con nullOnDelete. nullOnDelete sobre `clients` y `client_contacts`. Único parcial `case_parties_one_client` (un único `party_type='cliente'` por expediente). Índices: case_id, party_type, client_id, contact_id. |
| `proceedings` | 3 | Implementada Fase 3 (CLAUDE.md 7.7). cascadeOnDelete sobre `cases`, restrictOnDelete sobre `courts`. Índices: case_id, court_id, trial_date, judgment_date y compuesto `(autos_number, court_id)`. |
| `documents` | 4 | Implementada Fase 4 (CLAUDE.md 7.8). softDeletesTz, FK `case_id`/`client_id` cascadeOnDelete, `uploaded_by` restrictOnDelete (preserva trazabilidad de subida). Strings libres para enums de aplicación (`document_type`, `status` def. `final`, `confidentiality_level` def. `normal`, `ocr_status` def. `pending`). `storage_disk` default `local_private` y `storage_path` apuntando al binario en disco privado (ADR-0006). `metadata` jsonb para señales variables del analyzer (ADR-0007). Índices simples (case_id, client_id, document_type, confidentiality_level, ocr_status), compuestos `(case_id, document_type)` y `(case_id, document_date)`, y GIN tsvector('spanish') `documents_search_idx` sobre title + ocr_text. |
| `document_versions` | 4 | Implementada Fase 4 (CLAUDE.md 7.9). Append-only: solo `created_at` (`useCurrent`), sin `updated_at`. cascadeOnDelete sobre `documents`, restrictOnDelete sobre `users` (`uploaded_by`). Único compuesto `(document_id, version)`. |
| `communications` | 5 | Implementada Fase 5 (CLAUDE.md 7.10). softDeletesTz, cascadeOnDelete sobre `cases`, restrictOnDelete sobre `users` (preserva trazabilidad), nullOnDelete sobre `client_contacts`. Strings libres para enums (`type`, `direction`, `visibility` def. `interna`). Índices simples (case_id, user_id, type, visibility), compuesto `(case_id, occurred_at)` y `(case_id, occurred_at DESC)` para timeline, GIN tsvector('spanish') `communications_search_idx` sobre subject + summary. |
| `communication_attachments` | 5 | Pivot Communication ↔ Document. Solo `created_at` (sin `updated_at`). cascadeOnDelete en ambas FKs. Único compuesto `(communication_id, document_id)`. La frontera cross-case (documento debe pertenecer al mismo expediente que la comunicación) se valida en FormRequest. |
| `events` | 6 | Pendiente. |
| `tasks` | 6 | Pendiente. |
| `reminders` | 6 | Pendiente. |
| `provisions` | 7 | Implementada Fase 7 (CLAUDE.md 7.13). softDeletesTz; `case_id`/`client_id`/`created_by` restrictOnDelete (trazabilidad fiscal); `document_id` nullOnDelete. Importes decimal(12,2). Strings libres para enums (`status` def. `solicitada`, `payment_method`). Índices: case_id, (case_id, status), client_id. |
| `payments` | 7 | Implementada Fase 7 (CLAUDE.md 7.14). softDeletesTz; `client_id`/`created_by` restrictOnDelete; `case_id` restrictOnDelete (nullable); `invoice_id`/`received_by`/`document_id` nullOnDelete. Importes decimal(12,2). Strings libres para `payment_method`. Índices: case_id, client_id, paid_at, invoice_id. |
| `expenses` | 7 | Implementada Fase 7 (CLAUDE.md 7.15). softDeletesTz; `case_id`/`created_by` restrictOnDelete; `document_id` nullOnDelete. Importes decimal(12,2). Strings libres para `expense_type`. Índices: case_id, expense_type, expense_date. |
| `invoices` | 7 | Implementada Fase 7 (CLAUDE.md 7.16). softDeletesTz; `client_id`/`created_by` restrictOnDelete (trazabilidad fiscal); `case_id` nullable + restrictOnDelete; `pdf_document_id` nullOnDelete. `invoice_number` UNIQUE nullable (asignado SOLO al emitir, vía `InvoiceNumberGenerator`). Importes decimal(12,2). Status string libre def. `borrador`. Índices: (client_id, issued_at), status, case_id. |
| `invoice_lines` | 7 | Implementada Fase 7 (CLAUDE.md 7.17). cascadeOnDelete sobre `invoices` (descartar borrador limpia líneas). Sin softDeletes — el ciclo de vida lo controla la cabecera. `quantity`/`unit_price`/`line_total` decimal; `tax_rate`/`withholding_rate` decimal(5,2) en porcentaje. `line_total = qty * unit_price` recalculado backend (bcmath escala 4, persistencia 2). Índice: invoice_id. |
| `invoice_number_sequences` | 7 | Tabla auxiliar Fase 7. PK compuesta `(series, year)` (series default `F`); sin id ni timestamps. Asignación transaccional con `SELECT ... FOR UPDATE` para serializar correlativos sin colisión. |
| `imports` | 9 | Implementada Fase 9 (CLAUDE.md 7.19). softDeletesTz; `uploaded_by` restrictOnDelete (preserva trazabilidad). `type` string ('clients_cases' \| 'clients'); `storage_disk` default `local_private` y `storage_path` apunta al CSV en disco privado. Estados de `status`: `uploaded → validating → validated → executing → completed \| failed`. Contadores `total_rows`, `valid_rows`, `error_rows`. Índices: type, status, uploaded_by. |
| `import_rows` | 9 | Implementada Fase 9 (CLAUDE.md 7.20). cascadeOnDelete sobre `imports`. Único compuesto `(import_id, row_number)` para idempotencia (re-ejecutar `validate()` o `execute()` no duplica filas). `raw_data`/`normalized_data`/`errors` jsonb. Mini-relación polimórfica `(created_entity_type, created_entity_id)` apunta al Client/Case generado por la fila. Índices: `(import_id, status)`. |

## Migraciones existentes

| Migración | Estado |
|---|---|
| `0001_01_01_000000_create_users_table` | Ejecutada en PostgreSQL local. |
| `0001_01_01_000001_create_cache_table` | Ejecutada en PostgreSQL local. |
| `0001_01_01_000002_create_jobs_table` | Ejecutada en PostgreSQL local. |
| `2025_08_14_170933_add_two_factor_columns_to_users_table` | Ejecutada en PostgreSQL local. |
| `2026_05_09_081708_create_permission_tables` | Fase 1. Tablas spatie sin teams. |
| `2026_05_09_081717_add_profile_fields_to_users_table` | Fase 1. is_active + last_login_at + last_login_ip (INET) + disabled_at. |
| `2026_05_09_081717_create_audit_logs_table` | Fase 1. Tabla append-only. |
| `2026_05_09_104415_enable_postgres_extensions` | Fase 2. Habilita `pg_trgm` y `unaccent` (similitud y normalización para detección de duplicados). |
| `2026_05_09_104416_create_clients_table` | Fase 2. Tabla `clients` (CLAUDE.md 7.2). Incluye índice único parcial `clients_document_unique` y GIN tsvector `clients_search_idx`. |
| `2026_05_09_104417_create_client_contacts_table` | Fase 2. Tabla `client_contacts` (CLAUDE.md 7.3). Incluye único parcial `client_contacts_one_primary`. |
| `2026_05_09_120000_add_default_confidentiality_level_to_clients_table` | Fase 3. Añade `clients.default_confidentiality_level` (string(40), nullable, indexado). Resuelve la deuda de Fase 2: los expedientes heredan confidencialidad del cliente principal. |
| `2026_05_09_120001_create_courts_table` | Fase 3. Tabla `courts` (CLAUDE.md 7.6). Índices `(jurisdiction, city)` y `name`. Catálogo sembrado con `CourtsSpainSeeder`. |
| `2026_05_09_120002_create_case_number_sequences_table` | Fase 3. Tabla auxiliar para generar correlativo anual `YYYY-NNNN` con `SELECT FOR UPDATE`. PK = `year`. |
| `2026_05_09_120003_create_cases_table` | Fase 3. Tabla `cases` (CLAUDE.md 7.4). Modelo `LegalCase`. softDeletes, `number` único, índices simples + compuesto `(status, opened_at)`, GIN tsvector `cases_search_idx`. |
| `2026_05_09_120004_create_case_parties_table` | Fase 3. Tabla `case_parties` (CLAUDE.md 7.5). cascadeOnDelete sobre `cases`, FK self-ref `represented_party_id`, único parcial `case_parties_one_client`. |
| `2026_05_09_120005_create_proceedings_table` | Fase 3. Tabla `proceedings` (CLAUDE.md 7.7). cascadeOnDelete sobre `cases`, restrictOnDelete sobre `courts`, índice compuesto `(autos_number, court_id)`. |
| `2026_05_09_120006_create_documents_table` | Fase 4. Tabla `documents` (CLAUDE.md 7.8). softDeletesTz, FKs cascade/restrict según rol, defaults para enums (`status`, `confidentiality_level`, `ocr_status`), `storage_disk` default `local_private`, `metadata` jsonb. Índices simples + compuestos `(case_id,document_type)` y `(case_id,document_date)`, GIN tsvector('spanish') `documents_search_idx` sobre title+ocr_text. |
| `2026_05_09_120007_create_document_versions_table` | Fase 4. Tabla `document_versions` (CLAUDE.md 7.9). Append-only (sin `updated_at`). cascadeOnDelete sobre `documents`, restrictOnDelete sobre `users`. Único compuesto `(document_id, version)`. |
| `2026_05_09_120008_create_communications_table` | Fase 5. Tabla `communications` (CLAUDE.md 7.10). softDeletesTz, FKs cascade/restrict/null según rol. Strings libres para enums (`type`, `direction`, `visibility`). Índices: simples (case_id, user_id, type, visibility), compuesto `(case_id, occurred_at)`, `(case_id, occurred_at DESC)` para timeline, GIN tsvector('spanish') sobre subject+summary. |
| `2026_05_09_120009_create_communication_attachments_table` | Fase 5. Pivot Communication ↔ Document. cascadeOnDelete en ambas FKs. Único compuesto `(communication_id, document_id)`. Sin `updated_at` (relación inmutable). |

## Notas de diseño iniciales

### Clientes

Se separará persona física, persona jurídica, autónomo, comunidad de propietarios, administración y otros tipos mediante un campo de tipo controlado. La detección de duplicados empezará por documento exacto y sugerencias por email/teléfono.

### Expedientes

El expediente es el centro operativo. La tabla `cases` (Fase 3) materializa: número automático (`YYYY-NNNN` generado vía `case_number_sequences` con `SELECT FOR UPDATE`), número legado, cliente principal (FK restrictOnDelete), responsable (FK nullOnDelete), estado, materia, prioridad y confidencialidad. La confidencialidad por defecto se hereda del cliente vía `clients.default_confidentiality_level`. Búsqueda textual mediante GIN tsvector('spanish') sobre número, número legado, título y asunto.

Las partes (`case_parties`) admiten 18 roles distintos, FK self-ref para representación (procurador → demandante), y un constraint único parcial garantiza que cada expediente tiene como máximo una parte con `party_type='cliente'`.

Los procedimientos judiciales (`proceedings`) cuelgan del expediente con cascadeOnDelete y referencian un `court` con restrictOnDelete (no se puede borrar un juzgado con procedimientos vivos).

### Documentos

Los documentos se guardan fuera de directorios públicos en el disco privado `local_private` (ADR-0006), expuesto en `config/filesystems.php` con `visibility=private`, `throw=true` y permisos POSIX 0600/0700. El acceso se mediará por controladores autorizados (Fase 4 backend).

`documents` (CLAUDE.md 7.8) almacena la metadata estable: cliente/expediente, subidor, título, ruta en disco, mime, tamaño, `checksum` SHA-256, tipo documental, estado, confidencialidad, `document_date`, estado y texto OCR, `current_version` y `metadata` (jsonb para señales variables del analyzer Claude — ADR-0007). softDeletes activado para archivado lógico, sin sustituir auditoría. Búsqueda textual mediante GIN tsvector('spanish') `documents_search_idx` sobre `title` + `ocr_text`.

`document_versions` (CLAUDE.md 7.9) es append-only por diseño: cada subida nueva crea una fila con `version = current_version + 1`. No tiene `updated_at`; para "modificar" se sube versión nueva y se actualiza `documents.current_version`. Único compuesto `(document_id, version)` previene duplicados. cascadeOnDelete sobre `documents` y restrictOnDelete sobre `users` (no se puede borrar un usuario con versiones a su nombre — preserva trazabilidad).

### Comunicaciones

`communications` (CLAUDE.md 7.10) digitaliza el timeline operativo del
expediente. Tres ejes ortogonales describen cada interacción: tipo (10
casos: llamada, email, reunión, whatsapp, burofax, carta, videollamada,
comparecencia, nota interna, otro), dirección (entrante/saliente/interna)
y visibilidad (interna/cliente/confidencial).

La visibilidad `confidencial` SOLO la ve admin/dirección o el usuario que la
registró: el filtrado se aplica antes de enviar el array a Inertia, no se
confía en el frontend. Los abogados responsables del caso no ven las
comunicaciones confidenciales que ellos no crearon.

Los adjuntos (`communication_attachments`) son un pivot inmutable
Communication ↔ Document. La frontera cross-case (un documento solo puede
adjuntarse a comunicaciones del MISMO caso) se valida en `StoreCommunicationRequest`
junto con `DocumentPolicy::view`: sin esto, un usuario podría enlazar
documentos de otros casos y filtrar metadata por inferencia.

La auditoría (`communication.created/updated/deleted`) usa whitelist
operativa (`type, direction, visibility`); `summary` y `next_action` son
sensibles y se redactan automáticamente. La ventana de edición del creador
(default 24h, configurable via `lex.communications.edit_window_hours`)
limita la reescritura silenciosa de la historia.

### Finanzas (Fase 7)

El módulo financiero (`provisions`, `payments`, `expenses`, `invoices`,
`invoice_lines`) usa decimal(12,2) en todas las columnas monetarias y se
opera con bcmath (escala interna 4, persistencia 2) — NUNCA float.

`provisions` distingue importe solicitado y recibido y deriva su `status`
(solicitada → parcialmente_recibida → recibida) automáticamente desde
ambos en `RecordProvision`/`UpdateProvision`. Los estados terminales
(`devuelta`, `cancelada`, `aplicada`) requieren marca explícita.

`payments` puede vincularse a una factura (`invoice_id`); el
`StorePaymentRequest` valida que `(SUM(payments.amount) + amount) <=
invoices.total_amount` y rechaza pagos a facturas en `borrador` o
`anulada`. Si el pago completa la factura, `RecordPayment` la marca como
`cobrada` dentro de la misma transacción (lockForUpdate sobre invoice).

`invoices` lleva una cabecera con `invoice_number` UNIQUE. El número se
asigna SOLO al emitir (transición `borrador → emitida`) por
`InvoiceNumberGenerator` — mismo patrón que `CaseNumberGenerator` con
`SELECT ... FOR UPDATE` en `invoice_number_sequences`. El borrador no
tiene número y puede editarse libremente. Anulación queda asentada con
`InvoiceCancelled` audit (admin/dirección via `finance.cancelInvoice`).

`invoice_lines` se recalcula backend con `InvoiceTotalsCalculator`
(qty × unit_price; vat = total × tax_rate/100; with = total ×
withholding_rate/100; total = base + vat - with). El cliente NUNCA envía
totales — los manda el editor para preview HTTP `/facturas/preview` y el
backend los recomputa al guardar.

`FinanceCalculator::caseBalance($case)` agrega via `SUM()` SQL filtrando
soft-deletes (`whereNull('deleted_at')`) y solo considera facturas
`emitida`+`cobrada` en `total_facturado`. `total_pendiente` se clamp a
0 cuando el cliente paga de más; el exceso se refleja en `saldo_cliente`.
Toda la salida es string decimal "1234.50".

La sección `economy` se incluye en `cases.show` SOLO si el usuario tiene
`finance.view`; la cuesta y filtrado lo hace el controller (no el
frontend), defendiendo contra inyección de queries Inertia.

### Auditoría

`audit_logs` registrará acción, usuario, entidad, IP, User-Agent y cambios razonables, minimizando datos personales.
