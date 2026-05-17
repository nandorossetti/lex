---
name: create-migration
description: Genera una migración Laravel siguiendo las convenciones del ERP jurídico (importes decimal, auditoría, índices, soft deletes) y recuerda crear factory, test y actualizar docs/modelo-datos.md.
disable-model-invocation: true
---

# Crear migración con las convenciones del proyecto

Skill de uso manual (`/create-migration`) para crear migraciones coherentes con `CLAUDE.md` y `docs/modelo-datos.md`.

## Pasos

1. **Confirma la entidad y campos** con el usuario si no están claros. Contrasta con la sección 7 de
   `CLAUDE.md` y con `docs/modelo-datos.md` (fuente de verdad del modelo de datos).

2. **Genera la migración**:
   ```bash
   php artisan make:migration create_<tabla>_table
   ```
   Para cambios sobre tablas existentes usa un nombre descriptivo:
   `php artisan make:migration add_<columna>_to_<tabla>_table`.

3. **Aplica las reglas obligatorias del proyecto** al escribir el `Schema::create`/`Schema::table`:

   - **Importes monetarios**: SIEMPRE `decimal(12, 2)` (o `decimal(10, 2)` para cantidades, `decimal(5, 2)`
     para tipos/porcentajes). NUNCA `float`/`double`. (`CLAUDE.md §15`)
   - **Auditoría / trazabilidad**: incluye `created_by` / `updated_by` (FK a `users`, `nullable`) cuando la
     entidad sea editable por usuarios. La auditoría de acciones va por `audit_logs` / observers, no sustituye
     columnas de autoría. (`CLAUDE.md §11`)
   - **Timestamps**: `$table->timestamps();` salvo justificación.
   - **Soft deletes**: `$table->softDeletes();` solo donde el modelo de datos lo indique; nunca como
     sustituto de auditoría. (`CLAUDE.md §7`)
   - **Claves foráneas**: con `constrained()` y `onDelete` explícito (`cascade`/`restrict`/`set null`)
     según integridad referencial.
   - **Índices**: añade índices para los campos de búsqueda frecuente declarados en `docs/modelo-datos.md`
     (p. ej. `number` único, `legacy_number`, `client_id`, `status`, `legal_area`, fechas, `document_type`,
     `confidentiality_level`, `ocr_status`). Para `documents.ocr_text` valora índice full-text PostgreSQL.
   - **Enums**: si el dominio tiene un Enum en `app/Enums`, usa `string`/`->default(...)` y castea en el
     modelo; no uses tipos `enum` nativos de BD.
   - **JSON**: solo `jsonb` para metadatos variables justificados (`metadata`, `old_values`, etc.).

4. **Crea artefactos asociados** (no opcionales para entidades nuevas):
   - Factory en `database/factories/` con datos **ficticios** (Faker). Nunca datos reales de clientes
     (`CLAUDE.md §0.1.12`).
   - Modelo Eloquent con `$fillable`/`$casts`, relaciones y casts de Enum/decimal.
   - Test feature/unit mínimo: creación + (si aplica) autorización por Policy.

5. **Actualiza `docs/modelo-datos.md`** con la tabla, columnas, índices y relaciones reales.

6. **Verifica**:
   ```bash
   php artisan migrate
   php artisan test --filter=<TestRelacionado>
   vendor/bin/pint --test
   ```
   Si `migrate` falla, NO edites una migración ya aplicada en otro entorno: crea una nueva migración correctiva.

## Checklist final

- [ ] Importes en `decimal`, no `float`
- [ ] `created_by`/`updated_by` si la entidad es editable
- [ ] Índices de búsqueda según `docs/modelo-datos.md`
- [ ] FKs con `onDelete` explícito
- [ ] Factory con datos ficticios
- [ ] Modelo con casts y relaciones
- [ ] Test mínimo (creación + autorización)
- [ ] `docs/modelo-datos.md` actualizado
- [ ] `php artisan migrate` y tests en verde
