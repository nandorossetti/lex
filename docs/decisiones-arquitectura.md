# Decisiones de arquitectura

## ADR-0001 - Arranque por fases y documentación viva

Fecha: 2026-05-09  
Estado: Aceptada  
Responsable: Orquestador técnico

### Contexto

El repositorio está vacío salvo `agents.md`. La especificación exige construir un ERP jurídico interno por fases, con documentación, pruebas y revisión antes de cerrar cada bloque.

### Decisión

Se seguirá un desarrollo incremental por fases. Antes del bootstrap técnico se crean subagentes, backlog, decisiones, modelo de datos, seguridad, despliegue y migración para dejar trazabilidad desde el primer cambio.

### Alternativas consideradas

- Crear primero el proyecto Laravel y documentar después. Se rechaza porque la especificación pide completar auditoría, subagentes y planificación antes del bootstrap.
- Implementar varias fases a la vez. Se rechaza por riesgo de seguridad, datos y verificación.

### Consecuencias

- El primer bloque no entrega funcionalidad de usuario final.
- La fase 0 queda trazable y preparada para verificación técnica.

### Seguimiento

Actualizar esta decisión si el bootstrap técnico impone cambios relevantes de estructura o versiones.

## ADR-0002 - Stack objetivo inicial

Fecha: 2026-05-09  
Estado: Aceptada  
Responsable: solution-architect-laravel

### Contexto

La especificación fija Laravel 13, Inertia, React, TypeScript, shadcn/ui, Tailwind CSS, PostgreSQL y Redis.

### Decisión

El bootstrap usa el React Starter Kit oficial de Laravel mediante `laravel new --react --database=pgsql --phpunit --npm --no-boost --no-interaction`. La plantilla aporta autenticación con Fortify, Inertia, React, TypeScript, Tailwind 4, componentes shadcn/ui, scripts de lint/formato/typecheck y build Vite.

PostgreSQL queda como base de datos objetivo. Redis se mantiene documentado para cache, sesiones y colas, pero el arranque local conserva drivers de base de datos para no bloquear el MVP si Redis no está disponible.

### Alternativas consideradas

- Crear una estructura manual desde cero. Se rechaza porque el starter oficial ya resuelve autenticación, layout, Inertia, React, TypeScript y shadcn/ui.
- Añadir paquetes externos de permisos desde el arranque. Se pospone hasta Fase 1.
- Usar Breeze o Jetstream. Se rechaza porque Laravel sustituyó estos flujos por starter kits completos para nuevas aplicaciones.

### Consecuencias

- Se aceptan las dependencias incluidas por el starter oficial como parte del bootstrap base.
- Las dependencias de dominio nuevas deberán justificarse en ADRs posteriores.
- El proyecto ya contiene `.env.example` con PostgreSQL y una `.env` local ignorada para desarrollo.

### Seguimiento

Comandos confirmados: `composer run test`, `npm run build`, `npm run lint:check`, `npm run format:check`, `npm run types:check`.

## ADR-0003 - PostgreSQL local para bootstrap

Fecha: 2026-05-09  
Estado: Aceptada  
Responsable: devops-observability-specialist

### Contexto

La especificación objetivo exige PostgreSQL. El instalador intentó migrar durante el arranque, pero no podía conectar desde el sandbox hasta autorizar acceso local.

### Decisión

Se crea la base local `lex` en PostgreSQL Herd y se ejecutan las migraciones base del starter. `.env.example` queda preparado con `DB_CONNECTION=pgsql`, `DB_DATABASE=lex` y usuario `postgres`.

### Alternativas consideradas

- Usar SQLite para el desarrollo inicial. Se rechaza como configuración principal porque ocultaría diferencias con PostgreSQL.
- Posponer migraciones hasta Fase 1. Se rechaza porque Fase 0 debe verificar que la app arranca con base de datos.

### Consecuencias

- Las migraciones locales requieren PostgreSQL levantado.
- En el sandbox, comandos que conectan a `127.0.0.1:5432` pueden requerir permisos elevados.

### Seguimiento

Documentar Docker o alternativa reproducible si el entorno del despacho no usa Herd.

## ADR-0004 - RBAC con spatie/laravel-permission

Fecha: 2026-05-09
Estado: Aceptada
Responsable: security-rgpd-auditor

### Contexto

Se necesita autorización por rol (admin, dirección, abogado, administrativo, contabilidad, colaborador externo, solo lectura) y por permisos granulares sobre expedientes, clientes, documentos, comunicaciones, agenda, tareas, finanzas y auditoría.

### Decisión

Se adopta `spatie/laravel-permission` 7.x como motor de RBAC. Sin teams. Cache de permisos de 24 horas (default del paquete). Catálogo y matriz de roles centralizados en `Database\Seeders\RolesAndPermissionsSeeder` (ver métodos estáticos `permissionCatalog()` y `roleMatrix()`). El rol `admin` recibe automáticamente todos los permisos del catálogo y, además, un `Gate::before` en `AppServiceProvider::registerAuthorization()` le concede `true` global para evitar olvidos.

### Alternativas consideradas

- RBAC propio basado en enum de rol en `users` + Policies. Rechazada por menor granularidad y porque una segunda capa de permisos por usuario sería duplicación.
- RBAC propio con tablas `roles`, `permissions`, `role_user`, `permission_role`. Rechazada por coste de mantenimiento sin ventaja sobre el paquete.

### Consecuencias

- Migración `create_permission_tables` añadida.
- `User` usa `Spatie\Permission\Traits\HasRoles`.
- `HandleInertiaRequests::share()` expone `auth.user.roles[]` y `auth.user.permissions[]`.
- Frontend dispone de hook `usePermissions` y componente `<PermissionGate>` para UI condicional (no es la última fuente de verdad: el backend valida por Policy + middleware `can:`).
- `RolePermissionMatrixTest` actúa como test canónico: si la matriz cambia, falla.

### Seguimiento

- En Fase 2, ampliar la matriz cuando lleguen permisos de Clients (ya están reservados).
- Si cambia el listado de permisos, sincronizar también la matriz de tests.

## ADR-0005 - Auditoría con trait Auditable + tabla `audit_logs` append-only

Fecha: 2026-05-09
Estado: Aceptada
Responsable: security-rgpd-auditor

### Contexto

CLAUDE.md sec. 11 exige auditar acciones críticas (auth, gestión de usuarios y permisos, mutaciones sobre clientes/expedientes/documentos/comunicaciones/agenda/finanzas, exportaciones, importaciones, accesos sensibles). El registro debe ser inmutable y completo.

### Decisión

Tabla propia `audit_logs` con esquema sec. 7.18 (user_id, action, entity_type, entity_id, ip, user_agent, old_values jsonb, new_values jsonb, metadata jsonb, created_at timestampTz). Sin `updated_at` y sin updates desde aplicación: append-only.

Mecanismos:

1. `App\Services\Security\AuditLogger` centraliza la escritura. Nunca lanza excepción: si falla, escribe `Log::warning` y continúa.
2. `App\Actions\Audit\RecordAuditEvent` invocable es la API recomendada para puntos manuales (controllers).
3. Trait `App\Support\Concerns\Auditable` se aplica a modelos de dominio. Engancha hooks Eloquent `created/updated/deleted` y delega en `AuditLogger::recordModelEvent`. Soporta `$auditable['action_prefix']` y `$auditable['sensitive']` para controlar el prefijo de acción y los campos a redactar de los diffs.
4. Listeners (`RecordLoginAudit`, `RecordLogoutAudit`, `RecordFailedLogin`) suscritos a eventos nativos `Illuminate\Auth\Events\Login|Logout|Failed`.
5. Enum `App\Enums\AuditAction` es la fuente única de verdad de las claves de acción.

### Alternativas consideradas

- Paquete externo (owen-it/laravel-auditing). Rechazado por coste extra y porque la lógica que necesitamos es lineal.
- Eventos de dominio en cada Action. Rechazado para Fase 1 — los listeners cubrirán Fases 3+ con eventos `CaseCreated`, etc., pero el trait absorbe el 80% de los casos.

### Consecuencias

- Cualquier modelo con `use Auditable` produce logs automáticos al crear/actualizar/eliminar, sin código repetido.
- Campos sensibles (passwords, secretos, direcciones cuando proceda) se filtran del diff a través de `$auditable['sensitive']`.
- `AuditLog` no es editable (`$timestamps=false`, `created_at` se setea en `creating`).
- `AuditLogObserverTest` cubre creación, actualización con diff, eliminación y caso "solo cambia campo sensible → no graba".

### Seguimiento

- Fase 4 añadirá auditoría granular para `document.viewed` y `document.downloaded` (no automática por trait — se invoca desde controllers de Stream).
- Volumen: cuando supere los X registros/mes, evaluar particionado por mes en Postgres o archivado a S3.

## ADR-0014 - TDD obligatorio para backend de dominio

Fecha: 2026-05-09
Estado: Aceptada
Responsable: solution-architect-laravel

### Contexto

El plan de cierre MVP-7 atraviesa código sensible (autorización, dinero, descargas auditadas, recordatorios). La probabilidad de regresiones en código añadido sin test rojo previo es alta. La especificación marca tests proporcionales al riesgo.

### Decisión

Toda Action, Policy, Service, Job y FormRequest no trivial de las Fases 1-7 nace siguiendo Red→Green→Refactor:

1. Escribir el test mínimo del comportamiento requerido.
2. Ejecutar `composer test --filter=NombreTest` y verificar que falla por *feature missing* (no por typo o setup roto).
3. Escribir el código mínimo que pase el test, sin abstracciones prematuras.
4. Refactorizar manteniendo verde.

Si se detecta código de producción introducido sin test rojo previo, ese código se borra y se reimplementa partiendo del test. No hay excepciones.

Frontend: las páginas Inertia se cubren indirectamente con Feature tests Laravel que assertan props vía `Inertia::assert(...)`. Solo cuando un componente React tenga lógica de cálculo o estado complejo (caso previsto: `InvoiceLinesEditor` con preview) se introducirá Vitest+Testing Library, justificándolo en una ADR ad-hoc.

### Alternativas consideradas

- Tests *después* del código. Rechazada por el patrón conocido: los tests escritos a posteriori validan lo que se ha construido, no lo que se debe construir, y miss edge cases que el TDD obliga a pensar antes.
- TDD opcional. Rechazada porque el alcance de las Fases 4 (descargas/policy de documentos) y 7 (cálculos financieros decimales) hace que un olvido se traduzca en bug en producción difícil de revertir.

### Consecuencias

- El cierre de cada fase añade un paso 0 al checklist K: verificar que cada test listado existe y pasa, y que no hay código de dominio sin cobertura.
- Se invoca `Skill: superpowers:test-driven-development` al comenzar cada fase.
- Bonus: la suite cumulada actúa como contrato vivo entre fases (la matriz de permisos, la integridad de cálculos, las reglas de negocio).

### Seguimiento

- Fases 4 y 7: prestar atención especial — son las de mayor riesgo y requieren más tests por bloque.
- Si una clase es trivialmente generada (resource accesor, simple mapper), no es obligatorio el test, pero sí recomendable si no añade ruido.

## ADR-0015 - `react-big-calendar` para vista de agenda mes/semana/día

Fecha: 2026-05-09
Estado: Aceptada
Responsable: frontend-react-shadcn-specialist

### Contexto

La pantalla `/agenda` necesita una vista profesional con cambio mes/semana/día/agenda, drag-resize visual de eventos, filtro por responsable y click directo al expediente vinculado. El componente `Calendar` de shadcn/ui es un date picker simple y no cubre este caso de uso.

### Decisión

Adoptar `react-big-calendar` 1.x con `date-fns` como adaptador de localización (locale español) y `@types/react-big-calendar` para TS estricto. Importar el CSS base del paquete en `resources/css/app.css` y sobreescribir lo justo con utilidades Tailwind para mantener la coherencia visual con shadcn (radius, colores, tipografía).

### Alternativas consideradas

- Construir la agenda desde cero con shadcn primitives. Rechazada: drag, virtualización por mes y vista semana suponen meses de trabajo recreando lo que ya está resuelto.
- FullCalendar. Rechazada: licencia restrictiva en algunos plugins y peso superior.
- Solo lista cronológica (sin vista mes). Rechazada: la agenda es central en el día a día del despacho y la vista mes la pidió ux-legal-workflows.

### Consecuencias

- ~100 KB extra en el bundle (aceptable, lazy-load si se ve necesario más adelante).
- Dependencia de upstream para parches de seguridad; revisar con `npm audit` periódicamente.
- CSS importado globalmente; cualquier cambio de tema requiere ajustar overrides locales en `app.css`.

### Seguimiento

- Si en el futuro se introduce sincronización bidireccional con Google/Outlook, evaluar si el modelo de eventos del paquete sigue siendo suficiente o conviene una capa intermedia.

## ADR-0016 - `recharts` (vía shadcn `chart`) para visualizaciones del dashboard

Fecha: 2026-05-09
Estado: Aceptada
Responsable: frontend-react-shadcn-specialist

### Contexto

El dashboard real (Fase 8 + cierre Fase 10) necesita gráficos accionables: expedientes por mes, facturado vs cobrado por periodo, tareas vencidas vs completadas. shadcn ofrece el patrón `chart` que envuelve `recharts` con composiciones tipadas y theme tokens propios.

### Decisión

Instalar el patrón `chart` de shadcn (recharts 3.8.0) manualmente — ver ADR-0018 sobre instalación manual de shadcn. Usar los wrappers `ChartContainer`, `ChartTooltip` y `ChartLegend` para mantener el theming consistente.

### Alternativas consideradas

- `chart.js` + `react-chartjs-2`: más pesado y con peor integración con tokens de tema.
- `nivo`: peso elevado y curva de aprendizaje superior.
- `victory`: API distinta, peor integración con shadcn.
- SVG custom: no escala a más de 2-3 visualizaciones sin reescribir lo básico.

### Consecuencias

- ~80 KB extra en el bundle (aceptable, los gráficos están en pocas pantallas y se podría code-split a futuro).
- recharts 3.x rompe tipos de `Legend` y `Tooltip` respecto a 2.x; los wrappers locales necesitan algún `unknown` o `eslint-disable-next-line` puntual con comentario justificativo. Documentado en el código.

### Seguimiento

- Vigilar parches de recharts; si la regresión de tipos se resuelve en 3.x, retirar los workarounds locales.

## ADR-0017 - Mantener `QUEUE_CONNECTION=database` por defecto; Redis como upgrade opcional

Fecha: 2026-05-09
Estado: Aceptada
Responsable: devops-observability-specialist

### Contexto

El stack objetivo contempla Redis para cache, sesiones y colas. Sin embargo, durante el MVP el volumen de tráfico previsto es bajo (un despacho interno), y la infraestructura local se ha probado con drivers de base de datos sin incidencias. Añadir Redis al despliegue inicial supone un componente más que monitorizar, persistir (AOF) y respaldar.

### Decisión

En producción inicial, mantener:

- `CACHE_STORE=database`
- `SESSION_DRIVER=database`
- `QUEUE_CONNECTION=database`

Documentar en `docs/despliegue.md` y en `.env.example` el procedimiento exacto para promocionar a Redis cuando la carga lo justifique: levantar Redis con persistencia AOF, cambiar las 3 variables, reiniciar workers y purgar cache.

### Alternativas consideradas

- Redis desde día 1: rechazada por simplicidad operativa. Aporta complejidad sin beneficio observable a este volumen.
- Mezclar (Redis solo para cache, database para queue): rechazada por ser configuración difícil de razonar.

### Consecuencias

- Operación más sencilla en go-live: un único servicio crítico (PostgreSQL) y dos auxiliares (worker + scheduler).
- La promoción a Redis es un cambio de 3 vars + reinicio de workers, no requiere modificar código.
- Las colas en `database` rinden bien hasta el orden de miles de jobs/día; superado ese umbral, evaluar Redis.

### Seguimiento

- Monitorizar el lag de la cola `documents` y la latencia del scheduler. Si el lag medio supera el SLA operativo, promocionar a Redis.

## ADR-0018 - Instalación manual de componentes shadcn

Fecha: 2026-05-09
Estado: Aceptada
Responsable: frontend-react-shadcn-specialist

### Contexto

`shadcn` CLI asume `pnpm` con lockfile presente para resolver dependencias. Este repositorio usa `npm` con `package-lock.json`, lo que provoca que el comando `npx shadcn add ...` falle al intentar resolver el grafo de dependencias del componente. Se valoraron tres caminos: (a) cambiar a pnpm, (b) forkear shadcn CLI, (c) instalar componentes manualmente.

### Decisión

Instalar componentes shadcn manualmente desde el registry oficial:

1. Localizar el componente en https://ui.shadcn.com/.
2. Copiar el archivo `.tsx` desde el repositorio del registry a `resources/js/components/ui/`.
3. Añadir las dependencias declaradas (Radix primitives, `class-variance-authority`, etc.) a `package.json` con `npm install`.
4. Ajustar imports al alias `@/components/ui/...` del proyecto.
5. Documentar en el PR qué componente se trae y desde qué versión del registry (commit hash o fecha).

### Alternativas consideradas

- Migrar a pnpm: rechazada — supone cambiar el gestor de paquetes y romper el flujo de CI existente sin ganancia equivalente.
- Forkear shadcn CLI con soporte npm: rechazada — coste de mantenimiento y riesgo de divergencia respecto al upstream.

### Consecuencias

- Pequeño overhead manual al añadir un componente shadcn nuevo (5-10 minutos vs el comando CLI).
- Los componentes shadcn no se actualizan automáticamente; son **código del repositorio**, lo cual es la filosofía explícita de shadcn ("you own the code").
- La trazabilidad de qué versión del registry se usó depende de la disciplina del autor del PR — política documentada.

### Seguimiento

- Si shadcn CLI gana soporte robusto a npm con lockfile, reevaluar la decisión.
- Mantener un índice ligero en `docs/decisiones-arquitectura.md` o en `resources/js/components/ui/README` con los componentes instalados y su origen (mejora futura).

## ADR-0019 - Logging del adaptador Anthropic con canal `anthropic` y redacción

Fecha: 2026-05-09
Estado: Aceptada
Responsable: security-rgpd-auditor

### Contexto

El adaptador `claude` (`DocumentAnalysisServiceInterface` impl. Anthropic) realiza llamadas HTTP a la API de Anthropic con cuerpo que puede contener fragmentos del documento procesado. El logging por defecto de Laravel volcaría headers (`Authorization`, `x-api-key`) y body completo en `laravel.log` ante cualquier excepción, lo que constituye:

- Filtración de la API key de Anthropic en logs.
- Filtración potencial de PII de documentos en logs no destinados a contener PII.

### Decisión

Crear canal de log dedicado `anthropic` en `config/logging.php` con:

- Driver `daily`, retención 14 días.
- `tap` que aplica `App\Logging\ApplyAnthropicRedaction` a cualquier handler antes de escribir.
- La clase tap añade un processor que, sobre cada record, redacta:
  - Cualquier clave cuyo nombre contenga (insensitive) `authorization`, `api_key`, `api-key`, `apikey`, `secret`, `token` o `cookie` → `[REDACTED]`.
  - Campos `body`, `payload`, `request_body`, `response_body`, `data`, `content` o `text` → sustituidos por el marcador `[REDACTED-CONTENT length=N]` (N = longitud original); no se preserva contenido parcial.
  - Recursión sobre `extra` y nested arrays para asegurar que ningún anidado escapa al filtro.

El adaptador Claude usa `Log::channel('anthropic')->...` para todas sus trazas. Las excepciones del adaptador se capturan y se relanzan con mensaje sanitizado.

### Alternativas consideradas

- Suprimir todo log del adaptador. Rechazada: imposibilita diagnóstico de errores reales (timeouts, 5xx de Anthropic, rate limits).
- Redactar a posteriori vía script de log shipping. Rechazada: la redacción debe ocurrir antes de tocar disco para minimizar la ventana de exposición.

### Consecuencias

- Trazabilidad de errores de IA preservada sin riesgo de filtrar PII ni la API key.
- Rotación a 14 días limita el horizonte de exposición incluso ante un fallo en la redacción.
- Los desarrolladores que diagnostiquen fallos del analizador deben usar `tail -f storage/logs/anthropic-YYYY-MM-DD.log` (no `laravel.log`).

### Seguimiento

- Si Anthropic publica nuevos endpoints o cambia la estructura de respuesta, revisar la lista de patrones a redactar.
- Cuando se firme el DPA y se active el analizador en producción, verificar manualmente con un documento sintético que la redacción funciona en runtime.


## ADR-0018 — webklex/php-imap para sincronización de email

Fecha: 2026-05-10
Estado: Aceptada
Responsable: Backend / Lex Team

### Contexto

El módulo de Email permite a cada usuario conectar su cuenta IMAP (Gmail con app password, Outlook IMAP, hosting estándar) y vincular emails individuales a expedientes. Necesitamos un cliente IMAP en PHP capaz de:

- Conectar con TLS/SSL.
- Listar UIDs de INBOX, recuperar headers, cuerpo y adjuntos.
- Decodificar MIME multipart, encodings (base64, quoted-printable) y charsets.
- Compatibilidad Gmail (app passwords) y Outlook IMAP.

### Decisión

Adoptar **webklex/php-imap ^6.2** como cliente IMAP del módulo. La librería:

- No requiere la extensión nativa **ext-imap** (no garantizada en macOS Herd ni en muchos contenedores Docker).
- Es PHP puro y mantiene compatibilidad con PHP 8.3.
- Tiene API limpia (Client → Folder → Message → Attachment) ya integrada con Laravel.
- Soporte explícito Gmail/Outlook IMAP/cualquier hosting IMAP estándar.

### Alternativas consideradas

- **ext-imap nativa**: rechazada por requerir compilación contra libc-client en cada entorno y por estar marcada como deprecation candidate en algunos paquetes de PHP.
- **Implementar IMAP a mano** (RFC 3501): rechazada por coste de tiempo, parsing MIME complejo y riesgo de bugs sutiles en codings y attachments.
- **OAuth Gmail (Google API)**: registrada como Fase futura; requiere homologación scope sensible y dominio verificado en Google Cloud Console.

### Consecuencias

- Una dependencia nueva (~1.2 MB instalada) sin extensiones PHP exóticas.
- Las contraseñas IMAP del usuario viven cifradas en BBDD (cast `encrypted` Laravel).
- El modo de sync es **manual** (CLAUDE.md sec. 23 → automatización en Fase posterior).
- Conexiones IMAP se cierran tras cada operación (no pool persistente).

### Seguimiento

- Si la fase OAuth Gmail llega, abstraer la lógica de cliente detrás de una interfaz `MailboxClientInterface` para que IMAP y Gmail-OAuth compartan llamadas.
- Vigilar avisos de seguridad de webklex/php-imap (Composer audit).
- Si en algún momento Google fuerza OAuth (deshabilitando login con app passwords), levantar bandera y migrar a OAuth.

## ADR-0020 - Cobertura de tests: driver pcov, exclusiones y umbral mínimo

Fecha: 2026-05-17
Estado: Aceptada
Responsable: test-qa-specialist

### Contexto

El PHP de Laravel Herd (8.5) no incluye driver de cobertura (Xdebug/pcov) ni
toolchain (`phpize`/`pecl`) para compilarlo, por lo que no se podía medir
cobertura. Se necesitaba: (a) una forma reproducible de medirla, (b) decidir
qué código es razonable cubrir y (c) un listón mínimo verificable en CI.

### Decisión

1. **Driver:** medir cobertura con el PHP 8.5 de Homebrew + extensión `pcov`
   (tap `shivammathur/extensions/pcov@8.5`). Herd no se modifica; el PHP de
   brew se usa **solo** para la corrida de cobertura.
2. **Script reproducible:** `scripts/coverage.sh` localiza un PHP con
   pcov/xdebug, genera informe texto + clover + HTML y, si `COVERAGE_MIN`
   está definido, falla cuando la cobertura de líneas baja del umbral.
   Expuesto como `composer test:coverage` (umbral 90%).
3. **Exclusión:** `app/Services/Email/WebklexImapClient.php` se excluye de la
   fuente de cobertura (`phpunit.xml` → `<source><exclude>`). Es el adaptador
   IMAP real con I/O de red; se prueba vía `FakeMailboxClient` contra
   `MailboxClientInterface`. Cubrirlo exigiría un servidor IMAP real.
4. **Umbral mínimo:** 90% de líneas. Estado al fijarlo: **95.05%**
   (7539/7932), 949 tests.

### Alternativas consideradas

- Activar Xdebug en Herd (GUI): rechazada como mecanismo de CI — no
  reproducible ni scriptable; Xdebug además es más lento que pcov.
- Compilar pcov contra el PHP de Herd: inviable, sin `phpize`/`php-config`.
- Cobertura vía Docker: descartada por añadir orquestación de entorno (BD,
  etc.) sin ganancia frente a brew + pcov.
- Forzar 100%: rechazada — cubrir adaptadores de I/O y ramas defensivas
  inalcanzables por esquema aporta tests frágiles de bajo valor.

### Consecuencias

- Medir cobertura en local requiere `brew install php shivammathur/extensions/pcov@8.5`
  (documentado en el propio script y en `docs/despliegue.md`).
- Ramas defensivas inalcanzables por esquema (FK `NOT NULL`/`cascade`) no se
  persiguen; quedan documentadas en los tests correspondientes.
- `coverage/` está en `.gitignore` (artefactos generados).

### Seguimiento

- Bugs detectados durante el aumento de cobertura, todos **corregidos** con
  test de regresión:
  - `Cases\ShowController`: faltaba `use App\Enums\EventType;` → HTTP 500 en
    expedientes con eventos de agenda. Corregido.
  - `Notifications\IndexController` renderizaba `notifications/index` sin
    página React → bandeja rota. Creada `resources/js/pages/notifications/index.tsx`.
  - `AuditAction`: añadidos `ExpenseDeleted`/`ProvisionDeleted` con label;
    los Destroy ahora auditan con acción type-safe.
  - `ImportProcessor`: el duplicado pasa a ser aviso no bloqueante
    (`detectWarnings`); las filas legítimas se materializan.
  - `UpdateInvoiceDraft`: revalida estado borrador defensivamente (igual que
    `IssueInvoice`/`CancelInvoice`) frente al `Gate::before` de admin.
  - `PreviewController`: audita `document.access_denied` igual que la
    descarga (sec. 11).
  - Menores: `EmailMessagePolicy::isOwner` compara con cast `int`;
    `LexnetMessageClass::fromRaw` descarta conectores ("Traslado de copias").
- Si CI corre en contenedor con pcov/xdebug nativo, `scripts/coverage.sh`
  funciona sin cambios (detecta el driver disponible).

