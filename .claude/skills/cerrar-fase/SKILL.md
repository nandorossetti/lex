---
name: cerrar-fase
description: Ejecuta la "Definición global de hecho" del proyecto (CI completa + build) y guía la actualización de docs/backlog.md y la revisión por code-reviewer antes de dar una fase por cerrada.
disable-model-invocation: true
---

# Cerrar una fase del backlog

Skill de uso manual (`/cerrar-fase`) que operacionaliza la **Definición global de hecho** (`CLAUDE.md §17`)
y el flujo de orquestación (`§19`). No marques ninguna fase como hecha sin completar todos los pasos.

## 1. Verificación técnica (bloqueante)

Ejecuta y NO continúes si algo falla:

```bash
composer ci:check
```

`ci:check` encadena `npm run lint:check`, `npm run format:check`, `npm run types:check` y `php artisan test`.
Luego el build de producción del frontend:

```bash
npm run build
```

Si un comando falla por entorno (no por el código), documenta en `docs/backlog.md`: comando, error, causa
probable, acción correctiva y si bloquea o no la fase (`CLAUDE.md §18`).

## 2. Comprobaciones de la Definición de hecho

Repasa explícitamente cada punto de `CLAUDE.md §17` para la fase:

- [ ] Implementado en backend y frontend (si aplica)
- [ ] Validación server-side (Form Requests)
- [ ] Autorización backend (Policies/Gates)
- [ ] Estados de error/vacío en frontend
- [ ] Auditoría en acciones sensibles (`audit_logs`)
- [ ] Tests proporcionales al riesgo (autorización, validación, cálculos, documentos)
- [ ] Permisos por rol respetados (matriz `CLAUDE.md §10`)
- [ ] Sin datos reales de clientes en seeders/tests/logs
- [ ] No rompe build ni tests existentes

## 3. Revisión

Invoca el subagente **`code-reviewer`** sobre los cambios de la fase y resuelve los hallazgos bloqueantes
antes de cerrar. Para módulos sensibles (documentos, finanzas, permisos) invoca además
**`security-rgpd-auditor`**.

## 4. Documentación

- Actualiza `docs/backlog.md` con el formato de `CLAUDE.md §24` (estado global, casillas de la fase,
  decisiones pendientes, bugs conocidos).
- Actualiza `docs/decisiones-arquitectura.md` (ADR con el formato de `§25`) si hubo decisiones relevantes.
- Actualiza `docs/modelo-datos.md` y `docs/seguridad-rgpd.md` si la fase los afecta.

## 5. Cierre

Resume al usuario: qué se verificó, salida real de los comandos (no afirmes "pasa" sin evidencia),
hallazgos de revisión resueltos y el estado actualizado del backlog.
