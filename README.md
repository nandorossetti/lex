# ERP Lex — Despacho de abogados

Estado: producción ready · Fases 0–10 cerradas · 2026-05-09

ERP interno para digitalización y gestión de expedientes jurídicos. Pensado para sustituir las carpetas físicas por una gestión digital ordenada, segura y trazable. La especificación funcional vive en [`CLAUDE.md`](CLAUDE.md).

---

## Stack

- Laravel 13.7 · PHP 8.3+
- Inertia 3.0 + React 19.2 + TypeScript 5.7 estricto
- Tailwind CSS 4.0 + shadcn/ui (estilo new-york, instalación manual — ADR-0018)
- PostgreSQL 14+ con extensiones `pg_trgm`, `unaccent` e índices GIN tsvector spanish
- Redis opcional (driver `database` por defecto para cache, sesiones y colas — ADR-0017)
- Auth: Laravel Fortify (login + registro + 2FA + códigos de recuperación)
- RBAC: `spatie/laravel-permission` 7.4 (ADR-0004) — 7 roles, 36 permisos
- IA / OCR: Claude Haiku 4.5 vía adapter (ADR-0007), por defecto desactivado (`LEX_DOCUMENT_ANALYZER=null`)
- Storage documental: disco privado `local_private` (ADR-0006)
- Tests: PHPUnit 12 con TDD obligatorio (ADR-0014)
- Visualizaciones: `react-big-calendar` (ADR-0015) y `recharts` vía shadcn `chart` (ADR-0016)

---

## Funcionalidad principal

- Gestión de expedientes con número correlativo `AAAA/NNNN`, partes, contrarios, procuradores, letrados, juzgados (122 sembrados) y procedimientos.
- Clientes (persona física, jurídica, autónomos, comunidades, etc.) con detección de duplicados por DNI/NIF, email, teléfono y similitud de nombre con `pg_trgm`+`unaccent`.
- Documentos con versionado, storage privado, niveles de confidencialidad (incluido `especialmente_protegido` Art. 9 RGPD) y OCR opcional con Claude (DPA pendiente firma legal).
- Comunicaciones con timeline cronológico inverso, visibilidad (interna/cliente/confidencial), adjuntos del propio expediente y ventana de edición configurable.
- Agenda y tareas con recordatorios automáticos a 30/15/7/3/1 día antes y el mismo día.
- Provisiones, pagos, gastos y facturación básica con cálculo de saldo centralizado en `FinanceCalculator` (decimal con bcmath escala 4) y serie correlativa `F2026/0001`.
- Búsqueda global PostgreSQL FTS con scope por permiso aplicado **antes** de devolver resultados; atajo `Ctrl+K` desde cualquier pantalla.
- Importación CSV de expedientes físicos con plantilla de 26 columnas, detección de duplicados, validación previa idempotente y preservación del `legacy_number`.
- Auditoría completa append-only (`audit_logs`) de acciones sensibles con purga automática a 6 años configurables.
- 7 roles + matriz de permisos completa (CLAUDE.md sec. 10).
- Backups cifrados con `age` y restauración documentada.

---

## Arranque local

Requisitos: Herd o equivalente con PostgreSQL ≥14. Redis es opcional.

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate

# Base de datos local
php artisan migrate --seed
```

Para desarrollo simultáneo de servidor + worker + scheduler en una sola terminal:

```bash
composer dev
```

URL por defecto: `https://lex.test` (Herd) o `http://127.0.0.1:8000` con `composer dev`.

### Credenciales seed

> ⚠️ **Solo para desarrollo local.** Estas credenciales solo se siembran cuando `APP_ENV=local`. En producción el `DatabaseSeeder` está bloqueado por gate y el primer admin se crea exclusivamente con `php artisan lex:create-admin` (ver `docs/despliegue.md` y comando `lex:create-admin --help`). Nunca despliegues con estas contraseñas.

- `admin@lex.local` / `LexAdmin2026!` — admin global.

Con `php artisan db:seed --class=DemoDataSeeder` adicional, todas con `LexDemo2026!`:

| Email | Rol |
|---|---|
| `direccion@lex.local` | direccion |
| `abogado@lex.local` | abogado |
| `sara@lex.local` | abogado |
| `admin-staff@lex.local` | administrativo |
| `contabilidad@lex.local` | contabilidad |
| `colaborador@lex.local` | colaborador_externo |
| `lectura@lex.local` | solo_lectura |

---

## Comandos útiles

| Comando | Función |
|---|---|
| `composer dev` | Arranca server + queue worker + scheduler en paralelo |
| `composer test` | pint + phpunit (regresión completa) |
| `composer ci:check` | lint + format + types + tests |
| `php artisan test` | Ejecuta phpunit directamente |
| `php artisan lex:create-admin email --name=Nombre` | Crea admin de producción (password vía stdin, no en argv) |
| `php artisan lex:export-import-template` | Genera plantilla CSV de 26 columnas para importación |
| `php artisan schedule:list` | Lista tareas programadas |
| `php artisan queue:work --queue=documents,default --tries=3` | Worker de colas (obligatorio en producción) |
| `npm run build` | Build frontend producción |
| `npm run dev` | Vite hot reload |
| `npm run types:check` | TypeScript estricto |
| `npm run lint:check` | ESLint |
| `vendor/bin/pint --test` | Lint PHP |

---

## Páginas principales

| Ruta | Función |
|---|---|
| `/dashboard` | Resumen operativo: próximos eventos, tareas, casos por estado, alertas |
| `/clientes` | CRUD clientes con detección de duplicados |
| `/expedientes` | Núcleo: listado, alta, ficha con pestañas (Resumen, Partes, Procedimiento, Documentos, Comunicaciones, Agenda, Tareas, Economía, Historial) |
| `/juzgados` | Catálogo de juzgados |
| `/agenda` | Agenda mes/semana/día con `react-big-calendar` |
| `/tareas` | Bandeja de tareas con `@tanstack/react-table` |
| `/finanzas` | Dashboard económico (admin/dirección/contabilidad) |
| `/facturas` | Listado, creación, emisión y anulación |
| `/buscar` | Búsqueda completa con filtros |
| `/informes` | Informes con tabs Expedientes/Agenda/Finanzas |
| `/importaciones` | Carga CSV de expedientes físicos (admin) |
| `/configuracion/usuarios` | Gestión de usuarios (admin) |
| `/configuracion/auditoria` | Visor de auditoría (admin/dirección) |

---

## Tests

Suite completa con TDD obligatorio (ADR-0014):

- ≥ 378 tests / 1700+ aserciones (2026-05-09).
- Cobertura de autorización, validación, cálculos financieros decimales, subida y descarga de documentos, auditoría, búsqueda y permisos en informes.
- `php artisan test` para regresión completa.
- Base de datos de tests separada en PostgreSQL (`lex_testing`) por dependencia de tipos nativos jsonb/INET/GIN tsvector.

---

## Operación productiva

El worker de colas y el scheduler son **obligatorios** en producción:

```bash
php artisan queue:work --queue=documents,default --tries=3
php artisan schedule:work
```

Los detalles operativos completos (units systemd, scripts de backup cifrado con `age`, restauración, healthchecks, error pages, permisos POSIX, checklist pre-go-live) están en [`docs/despliegue.md`](docs/despliegue.md).

Para crear el primer admin productivo sin dejar la contraseña en el historial de shell:

```bash
php artisan lex:create-admin admin@tudespacho.es --name="Administrador"
# pide password vía stdin
```

---

## Documentación

| Documento | Contenido |
|---|---|
| [`CLAUDE.md`](CLAUDE.md) | Especificación funcional maestra (orquestación, fases, modelo). |
| [`docs/manual-usuario.md`](docs/manual-usuario.md) | Manual de usuario para personal del despacho (no técnico). |
| [`docs/guia-operativa-rgpd.md`](docs/guia-operativa-rgpd.md) | Procedimientos RGPD/LOPDGDD operativos (derechos ARCO, brechas, RAT, plantillas). |
| [`docs/despliegue.md`](docs/despliegue.md) | Despliegue, backups, restauración, checklist pre-go-live. |
| [`docs/seguridad-rgpd.md`](docs/seguridad-rgpd.md) | Threat model, controles técnicos, RGPD a nivel implementación. |
| [`docs/modelo-datos.md`](docs/modelo-datos.md) | Entidades, migraciones, relaciones, índices. |
| [`docs/migracion-expedientes-fisicos.md`](docs/migracion-expedientes-fisicos.md) | Procedimiento de migración (Fase 9). |
| [`docs/backlog.md`](docs/backlog.md) | Estado real por fase y siguientes pasos. |
| [`docs/decisiones-arquitectura.md`](docs/decisiones-arquitectura.md) | ADRs 0001-0019. |

---

## Licencia

Software interno propietario del despacho. No distribuir.
