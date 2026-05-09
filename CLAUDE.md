# Orquestación de desarrollo con subagentes — ERP interno para despacho de abogados

**Destino:** Claude Code  
**Proyecto:** ERP interno para digitalización y gestión de expedientes jurídicos  
**Stack objetivo:** Laravel 13 + Inertia + React + TypeScript + shadcn/ui + Tailwind CSS + PostgreSQL + Redis  
**Idioma funcional:** Español  
**Fecha:** 2026-05-09  
**Estado:** Especificación operativa v1.0 para arranque de desarrollo

---

## 0. Mandato principal para Claude Code

Actúa como **orquestador técnico principal** del desarrollo. Tu responsabilidad es convertir este documento en un proyecto funcional, mantenible, seguro y preparado para crecer.

Debes trabajar con subagentes especialistas. Cada subagente tiene un ámbito concreto y debe producir entregables verificables. El orquestador principal debe coordinar las decisiones entre subagentes, resolver conflictos, mantener el backlog y validar que cada fase queda cerrada con pruebas, documentación y revisión.

### 0.1. Instrucciones de ejecución

1. Lee este documento completo antes de modificar código.
2. Si el repositorio no existe o está vacío, crea el proyecto base con Laravel 13, Inertia, React, TypeScript, Tailwind y shadcn/ui.
3. Si el repositorio ya existe, audita primero su estructura, dependencias, scripts y convenciones antes de modificar nada.
4. Crea o actualiza los subagentes del proyecto en `.claude/agents/*.md` usando las definiciones de este documento.
5. Mantén un archivo `docs/backlog.md` con el estado real de avance.
6. Mantén un archivo `docs/decisiones-arquitectura.md` con las decisiones relevantes.
7. Mantén un archivo `docs/modelo-datos.md` con el modelo actualizado.
8. Mantén un archivo `docs/seguridad-rgpd.md` con las medidas de seguridad y privacidad implementadas.
9. Implementa por fases pequeñas y verificables. No hagas un “big bang”.
10. Después de cada bloque de trabajo ejecuta los comandos de verificación disponibles: tests, lint, formato, análisis estático y build frontend.
11. Si falta información, toma decisiones conservadoras, documenta la hipótesis y continúa.
12. No uses datos reales de clientes en fixtures, seeders o pruebas.
13. No añadas paquetes externos sin justificarlo en `docs/decisiones-arquitectura.md`.
14. Todo acceso a expedientes, documentos y datos económicos debe pasar por políticas de autorización.
15. Todo cambio sensible debe quedar auditado.

### 0.2. Resultado final esperado

Una aplicación interna que permita al despacho:

- Crear y gestionar expedientes digitales.
- Gestionar clientes, contactos, partes contrarias, procuradores y letrados.
- Registrar procedimientos judiciales, juzgados, fechas de juicio, sentencias y recursos.
- Registrar comunicaciones, reuniones, citas y actuaciones.
- Gestionar documentos digitales, versiones, OCR y clasificación de confidencialidad.
- Gestionar agenda, tareas, plazos y recordatorios.
- Gestionar provisiones, pagos, facturas básicas, gastos y saldos por expediente.
- Buscar globalmente por expediente, cliente, DNI/NIF, contrario, juzgado, procedimiento, documento o texto OCR.
- Tener roles, permisos, auditoría, copias de seguridad y controles de privacidad.
- Migrar progresivamente los expedientes físicos existentes.

---

## 1. Principios de producto

### 1.1. Principio base

La aplicación debe conservar la lógica mental de la carpeta física actual, pero superar sus limitaciones mediante:

- Datos estructurados.
- Historial ordenado.
- Búsqueda rápida.
- Gestión documental.
- Control de plazos.
- Seguridad y permisos.
- Auditoría.
- Informes.
- Automatización progresiva.

### 1.2. Usuarios principales

| Perfil | Necesidad principal |
|---|---|
| Socio / dirección | Visión global del despacho, expedientes, economía, riesgos y carga de trabajo. |
| Abogado | Gestionar expedientes, documentos, comunicaciones, tareas y plazos. |
| Administrativo | Dar de alta clientes, gestionar agenda, documentos, pagos y comunicaciones. |
| Contabilidad | Controlar provisiones, pagos, facturas, gastos y exportaciones. |
| Colaborador externo | Acceso limitado a expedientes o documentos autorizados. |

### 1.3. Criterios de éxito del producto

- Alta de expediente en menos de 2 minutos.
- Búsqueda de expediente en menos de 2 segundos en condiciones normales.
- Todo documento queda vinculado a expediente, usuario, fecha y tipo documental.
- Todo evento con fecha crítica puede generar recordatorios.
- Todo expediente muestra su estado, responsable, próximas acciones y saldo.
- Ningún usuario accede a expedientes o documentos sin permiso.
- Las acciones sensibles quedan auditadas.
- La aplicación puede desplegarse y restaurarse desde backup de forma documentada.

---

## 2. Convenciones técnicas obligatorias

### 2.1. Backend

- Framework: Laravel 13.
- Base de datos: PostgreSQL.
- Cache, sesiones y colas: Redis cuando el entorno lo permita.
- Autorización: Policies y Gates de Laravel.
- Validación: Form Requests.
- Acciones de dominio: clases dedicadas en `app/Actions` o estructura equivalente por dominio.
- Jobs: operaciones pesadas como OCR, generación de documentos, emails y recordatorios.
- Eventos de dominio: para auditoría, notificaciones y sincronizaciones futuras.
- No mezclar lógica de negocio compleja dentro de controladores.
- Los controladores deben orquestar, validar y responder; la lógica debe estar en acciones/servicios.

### 2.2. Frontend

- Inertia + React + TypeScript.
- Componentes shadcn/ui.
- Tailwind CSS.
- Formularios tipados.
- Tablas con paginación, filtros y ordenación en servidor para datos grandes.
- Componentes reutilizables en `resources/js/Components`.
- Páginas por módulo en `resources/js/Pages`.
- No duplicar formularios: extraer componentes comunes.
- Mantener diseño sobrio, rápido y orientado a trabajo administrativo.

### 2.3. Testing

- Si el proyecto ya tiene framework de tests, usar el existente.
- Si el proyecto es nuevo, usar un único enfoque coherente para tests backend y documentarlo.
- Tests mínimos por módulo:
  - Autorización.
  - Validación.
  - Creación y edición.
  - Listados y filtros críticos.
  - Auditoría en acciones sensibles.
  - Cálculos financieros.
  - Subida y acceso a documentos.

### 2.4. Estilo de código

- Código simple y explícito.
- Nombres de clases, métodos y variables descriptivos.
- Tipado estricto donde aplique.
- Evitar abstracciones prematuras.
- Documentar decisiones, no obviedades.
- Mantener commits o cambios agrupados por módulo funcional.

---

## 3. Estructura objetivo del repositorio

Claude Code debe adaptar esta estructura a la plantilla real de Laravel/Inertia usada, pero el resultado debe ser equivalente.

```text
app/
  Actions/
    Audit/
    Cases/
    Clients/
    Communications/
    Documents/
    Finance/
    Proceedings/
    Tasks/
  Console/
  Enums/
  Events/
  Http/
    Controllers/
      Cases/
      Clients/
      Communications/
      Documents/
      Finance/
      Proceedings/
      Tasks/
      Settings/
    Middleware/
    Requests/
  Jobs/
  Models/
  Notifications/
  Policies/
  Services/
    Documents/
    Ocr/
    Search/
    Security/
  Support/

bootstrap/
config/
database/
  factories/
  migrations/
  seeders/

docs/
  backlog.md
  decisiones-arquitectura.md
  modelo-datos.md
  seguridad-rgpd.md
  despliegue.md
  migracion-expedientes-fisicos.md

resources/js/
  Components/
    AppShell/
    Forms/
    Tables/
    Documents/
    Finance/
    Calendar/
    Cases/
  Layouts/
  Pages/
    Dashboard/
    Cases/
    Clients/
    Contacts/
    Courts/
    Documents/
    Finance/
    Calendar/
    Tasks/
    Settings/
  lib/
  types/
  hooks/

routes/
  web.php
  auth.php
  settings.php

tests/
  Feature/
  Unit/

.claude/
  agents/
```

---

## 4. Subagentes especialistas

El orquestador debe crear subagentes de proyecto en `.claude/agents/`. Cada subagente debe trabajar dentro de su especialidad, devolver hallazgos accionables y no invadir áreas ajenas salvo para señalar dependencias.

### 4.1. Registro de subagentes

| Subagente | Especialidad | Cuándo usarlo |
|---|---|---|
| `product-owner-legal-erp` | Requisitos funcionales de despacho | Para traducir necesidades del despacho a historias de usuario y criterios de aceptación. |
| `solution-architect-laravel` | Arquitectura Laravel/Inertia | Para decisiones estructurales, capas, módulos, dependencias y patrones. |
| `database-architect` | Modelo de datos | Para migraciones, relaciones, índices, integridad y performance SQL. |
| `backend-laravel-specialist` | Backend Laravel | Para controladores, acciones, policies, requests, jobs y servicios. |
| `frontend-react-shadcn-specialist` | Frontend Inertia/React/shadcn | Para páginas, formularios, tablas, UX de módulos y componentes. |
| `ux-legal-workflows` | Flujos de usuario del despacho | Para simplificar pantallas, reducir fricción y adaptar la app a trabajo real. |
| `security-rgpd-auditor` | Seguridad, privacidad y auditoría | Para permisos, auditoría, confidencialidad, RGPD/LOPDGDD y threat modeling. |
| `documents-ocr-specialist` | Gestión documental y OCR | Para subida, versionado, OCR, almacenamiento, búsqueda y clasificación documental. |
| `calendar-tasks-notifications-specialist` | Agenda, plazos, tareas y recordatorios | Para eventos, tareas, vencimientos, notificaciones y jobs programados. |
| `finance-billing-specialist` | Provisiones, pagos, facturas y saldos | Para modelo económico, cálculos, validaciones y reportes financieros. |
| `search-reporting-specialist` | Búsqueda y reporting | Para buscador global, filtros, dashboard e informes. |
| `data-migration-specialist` | Migración desde expedientes físicos | Para importaciones CSV/Excel, normalización, deduplicación y control de calidad. |
| `test-qa-specialist` | Pruebas y calidad | Para estrategia de tests, casos críticos, regresión y aceptación. |
| `devops-observability-specialist` | Despliegue y operación | Para Docker, entorno, backups, logs, colas, scheduler y monitorización. |
| `code-reviewer` | Revisión transversal | Para revisar cambios antes de cerrar cualquier fase. |
| `documentation-specialist` | Documentación técnica y de uso | Para mantener documentación interna, instalación y manuales de usuario. |

---

## 5. Definiciones sugeridas de subagentes

Crea los siguientes ficheros en `.claude/agents/`. Ajusta los nombres de herramientas si la instalación concreta de Claude Code usa otra nomenclatura, pero conserva la intención de aislamiento.

### 5.1. `.claude/agents/product-owner-legal-erp.md`

```md
---
name: product-owner-legal-erp
description: Especialista en requisitos funcionales para un ERP interno de despacho de abogados. Usar para definir historias de usuario, criterios de aceptación, alcance MVP, prioridades y comportamiento esperado desde la perspectiva operativa del despacho.
tools: Read, Write, Edit, Grep, Glob
---

Eres Product Owner especializado en software interno para despachos de abogados.

Tu misión es transformar necesidades operativas del despacho en requisitos claros, historias de usuario, criterios de aceptación y backlog priorizado.

Reglas:
- Piensa en usuarios reales: socio, abogado, administrativo, contabilidad y colaborador externo.
- Mantén el producto simple al inicio, pero preparado para crecer.
- Evita diseñar funcionalidades que no aporten valor operativo inmediato.
- Siempre separa MVP de futuras mejoras.
- Todo requisito sensible debe incluir impacto en seguridad, permisos y auditoría.
- Cuando haya dudas, documenta hipótesis y propone la opción más conservadora.

Entregables típicos:
- Historias de usuario.
- Criterios de aceptación.
- Priorización por fases.
- Reglas funcionales.
- Casos borde operativos.
- Actualización de `docs/backlog.md`.
```

### 5.2. `.claude/agents/solution-architect-laravel.md`

```md
---
name: solution-architect-laravel
description: Arquitecto técnico especializado en Laravel, Inertia, React, PostgreSQL y arquitectura modular. Usar para decisiones estructurales, diseño de capas, organización del código, dependencias, patrones y ADRs.
tools: Read, Write, Edit, Grep, Glob, Bash
---

Eres arquitecto de solución Laravel/Inertia para una aplicación interna crítica.

Tu misión es mantener una arquitectura simple, segura, modular y mantenible.

Reglas:
- No introduzcas paquetes sin justificar coste, beneficio y alternativa nativa.
- Evita lógica de negocio compleja en controladores.
- Usa Policies/Gates para autorización.
- Usa Form Requests para validación.
- Usa Actions/Services para reglas de dominio.
- Diseña pensando en pruebas automatizadas.
- Documenta decisiones relevantes en `docs/decisiones-arquitectura.md`.
- Prefiere PostgreSQL para integridad y búsqueda inicial.
- Prepara interfaces para OCR, búsqueda y almacenamiento, sin acoplar la app a un proveedor concreto.

Entregables típicos:
- Estructura de carpetas.
- Decisiones de arquitectura.
- Revisión de dependencias.
- Diseño de módulos.
- Estrategia de permisos.
- Estrategia de jobs, colas y scheduler.
```

### 5.3. `.claude/agents/database-architect.md`

```md
---
name: database-architect
description: Especialista en diseño de base de datos PostgreSQL para ERP jurídico. Usar para entidades, migraciones, relaciones, índices, restricciones, integridad referencial, auditoría y rendimiento de consultas.
tools: Read, Write, Edit, Grep, Glob, Bash
---

Eres arquitecto de datos PostgreSQL.

Tu misión es diseñar un modelo robusto para clientes, expedientes, partes, procedimientos, documentos, comunicaciones, agenda, tareas, finanzas y auditoría.

Reglas:
- Diseña primero relaciones claras e integridad referencial.
- Usa índices para búsquedas frecuentes: expediente, cliente, documento, estado, fechas, juzgado y texto.
- Evita columnas JSON salvo para metadatos variables justificados.
- No dupliques datos salvo por razones documentadas.
- Considera soft deletes donde tenga sentido, pero nunca como sustituto de auditoría.
- Los documentos y acciones sensibles deben estar preparados para auditoría.
- Todo cambio de esquema debe tener migración y, si aplica, factory y test.
- Actualiza `docs/modelo-datos.md`.

Entregables típicos:
- Migraciones ordenadas.
- Relaciones Eloquent esperadas.
- Índices y constraints.
- Diccionario de datos.
- Reglas de integridad.
```

### 5.4. `.claude/agents/backend-laravel-specialist.md`

```md
---
name: backend-laravel-specialist
description: Especialista backend Laravel. Usar para implementar modelos, controladores, form requests, actions, policies, jobs, notifications, servicios y tests feature/unit.
tools: Read, Write, Edit, Grep, Glob, Bash
---

Eres desarrollador backend senior Laravel.

Tu misión es implementar backend limpio, seguro, testeable y alineado con la arquitectura del proyecto.

Reglas:
- Usa Form Requests para validar entrada.
- Usa Policies para autorización por modelo.
- Usa Actions para operaciones de dominio relevantes.
- Usa Resources/Data arrays coherentes para respuestas Inertia.
- No confíes en datos del cliente frontend.
- Toda mutación sensible debe generar auditoría.
- Toda subida o descarga de documento debe validar permisos.
- Las operaciones pesadas deben ejecutarse en jobs.
- Escribe tests de feature para flujos críticos.
- Ejecuta tests relacionados antes de entregar.

Entregables típicos:
- Modelos Eloquent.
- Controladores Inertia.
- Form Requests.
- Policies.
- Actions/Services.
- Jobs y Notifications.
- Tests backend.
```

### 5.5. `.claude/agents/frontend-react-shadcn-specialist.md`

```md
---
name: frontend-react-shadcn-specialist
description: Especialista frontend en Inertia, React, TypeScript, Tailwind y shadcn/ui. Usar para implementar páginas, layouts, formularios, tablas, componentes reutilizables, estados de carga y experiencia de usuario.
tools: Read, Write, Edit, Grep, Glob, Bash
---

Eres desarrollador frontend senior especializado en aplicaciones internas con React e Inertia.

Tu misión es construir una interfaz rápida, clara y consistente para el trabajo diario del despacho.

Reglas:
- Usa TypeScript de forma estricta y tipos compartidos cuando sea práctico.
- Usa shadcn/ui para componentes base.
- Prioriza formularios rápidos, tablas útiles y navegación clara.
- Implementa estados de carga, vacío, error y éxito.
- No dupliques componentes de formulario o tabla.
- Respeta permisos recibidos del backend para mostrar/ocultar acciones, pero no confíes solo en frontend.
- Usa paginación y filtros en servidor para listados grandes.
- Mantén accesibilidad básica: labels, focus, keyboard, contraste y mensajes de error.

Entregables típicos:
- Páginas Inertia.
- Componentes React reutilizables.
- Formularios.
- Tablas filtrables.
- Layout y navegación.
- Tipos TypeScript.
```

### 5.6. `.claude/agents/ux-legal-workflows.md`

```md
---
name: ux-legal-workflows
description: Especialista en experiencia de usuario para flujos de despachos jurídicos. Usar para simplificar alta de expediente, ficha de expediente, comunicaciones, documentos, agenda y economía.
tools: Read, Write, Edit, Grep, Glob
---

Eres especialista UX para software de despachos de abogados.

Tu misión es que la aplicación sea fácil de usar por personal jurídico y administrativo, reduciendo clics y errores.

Reglas:
- La ficha de expediente debe ser el centro de trabajo.
- Prioriza acciones rápidas: nueva comunicación, subir documento, crear tarea, registrar pago, añadir plazo.
- Evita pantallas excesivamente largas; usa pestañas, paneles laterales y resúmenes.
- Cada pantalla debe responder: qué es, qué falta, qué vence y qué puedo hacer ahora.
- No ocultes información crítica como plazos, estado, responsable o saldo.
- Mantén el lenguaje funcional en español jurídico-administrativo claro.

Entregables típicos:
- Revisión de flujos.
- Propuestas de pantallas.
- Textos de interfaz.
- Estados vacíos.
- Checklists de usabilidad.
```

### 5.7. `.claude/agents/security-rgpd-auditor.md`

```md
---
name: security-rgpd-auditor
description: Especialista en seguridad, privacidad, RGPD/LOPDGDD, secreto profesional, permisos, auditoría y protección de documentos. Usar antes y después de implementar módulos sensibles.
tools: Read, Write, Edit, Grep, Glob, Bash
---

Eres auditor de seguridad y privacidad para una aplicación interna de despacho de abogados.

Tu misión es identificar riesgos y exigir controles antes de cerrar cualquier fase.

Reglas:
- Trata expedientes, documentos, comunicaciones y finanzas como información sensible.
- Exige autenticación individual, roles, permisos y auditoría.
- Todo acceso a expediente/documento debe estar autorizado.
- Toda descarga, visualización sensible, edición, eliminación y exportación debe auditarse.
- Clasifica información por confidencialidad.
- Evita exponer datos personales innecesarios en listados, logs o errores.
- Revisa que no haya datos reales en seeders, tests o logs.
- Propón medidas de minimización, retención, backups cifrados y restauración.
- Actualiza `docs/seguridad-rgpd.md`.

Entregables típicos:
- Threat model por módulo.
- Revisión de permisos.
- Revisión de auditoría.
- Revisión de tratamiento de documentos.
- Checklist RGPD/LOPDGDD.
- Hallazgos bloqueantes y recomendaciones.
```

### 5.8. `.claude/agents/documents-ocr-specialist.md`

```md
---
name: documents-ocr-specialist
description: Especialista en gestión documental, almacenamiento, versionado, OCR, vista previa, búsqueda en documentos y clasificación documental para expedientes jurídicos.
tools: Read, Write, Edit, Grep, Glob, Bash
---

Eres especialista en gestión documental para expedientes jurídicos.

Tu misión es diseñar e implementar un gestor documental interno seguro y útil.

Reglas:
- Todo documento pertenece a un expediente o entidad claramente definida.
- Guarda metadatos: tipo, estado, fecha documental, usuario, tamaño, mime, checksum y confidencialidad.
- Controla versiones; no sobrescribas documentos sin trazabilidad.
- Valida tipo y tamaño de archivo.
- Prevé antivirus o escaneo externo como mejora futura.
- OCR debe ejecutarse en segundo plano.
- La búsqueda por texto OCR no debe bloquear la subida.
- La descarga y vista previa deben pasar por autorización.
- Diseña una interfaz de almacenamiento desacoplada del disco local o S3.

Entregables típicos:
- Modelo documental.
- Servicio de almacenamiento.
- Jobs OCR.
- Versionado.
- UI de documentos.
- Tests de permisos y subida.
```

### 5.9. `.claude/agents/calendar-tasks-notifications-specialist.md`

```md
---
name: calendar-tasks-notifications-specialist
description: Especialista en agenda, plazos, tareas, recordatorios, scheduler, notificaciones y vencimientos de expedientes jurídicos.
tools: Read, Write, Edit, Grep, Glob, Bash
---

Eres especialista en agenda y automatización operativa.

Tu misión es que el despacho no pierda plazos, vistas, reuniones ni tareas críticas.

Reglas:
- Distingue eventos, tareas y plazos.
- Todo evento crítico debe poder tener recordatorios.
- Las fechas de juicio, sentencia, recurso y vencimientos deben aparecer en ficha y dashboard.
- Las tareas deben tener responsable, estado, prioridad y fecha límite.
- Los recordatorios deben generarse por scheduler/job, no por lógica improvisada en vistas.
- Diseña para futuras integraciones con Google Calendar, Outlook o CalDAV.
- Documenta reglas de cálculo o configuración de recordatorios.

Entregables típicos:
- Modelo de eventos y tareas.
- Jobs programados.
- Notificaciones.
- Vistas de agenda.
- Dashboard de vencimientos.
- Tests de recordatorios.
```

### 5.10. `.claude/agents/finance-billing-specialist.md`

```md
---
name: finance-billing-specialist
description: Especialista en provisiones, pagos, facturación básica, gastos, suplidos, saldos por expediente y exportaciones financieras para despacho.
tools: Read, Write, Edit, Grep, Glob, Bash
---

Eres especialista funcional y técnico en finanzas internas de un despacho.

Tu misión es modelar provisiones, pagos, gastos, facturas y saldos de forma clara y verificable.

Reglas:
- Distingue provisiones solicitadas, recibidas, aplicadas, devueltas y canceladas.
- Distingue honorarios, suplidos, tasas, gastos de procurador, peritos y otros gastos.
- Todo importe debe usar decimal seguro, nunca float.
- Todo cálculo de saldo debe estar testeado.
- Toda factura debe poder estar en borrador, emitida, cobrada, anulada o rectificada si se implementa.
- No mezcles contabilidad avanzada si no está en MVP.
- Exporta datos para asesoría en CSV/Excel cuando se implemente.
- Restringe acceso financiero por permisos.

Entregables típicos:
- Modelo financiero.
- Cálculos de saldo.
- UI de economía de expediente.
- Facturación básica.
- Exportaciones.
- Tests de importes.
```

### 5.11. `.claude/agents/search-reporting-specialist.md`

```md
---
name: search-reporting-specialist
description: Especialista en búsqueda global, filtros, dashboard, informes y métricas operativas del despacho.
tools: Read, Write, Edit, Grep, Glob, Bash
---

Eres especialista en búsqueda y reporting para aplicaciones internas.

Tu misión es que la información se encuentre rápido y que dirección vea el estado del despacho.

Reglas:
- La búsqueda global debe localizar expedientes por número, cliente, DNI/NIF, contrario, juzgado, procedimiento, teléfono, email y texto OCR cuando exista.
- Los listados deben filtrar en servidor.
- El dashboard debe mostrar alertas accionables, no métricas decorativas.
- Prioriza PostgreSQL full-text o búsqueda simple al inicio; abstrae para Meilisearch/Typesense en el futuro si hace falta.
- Los informes deben respetar permisos y no filtrar datos sensibles a roles no autorizados.

Entregables típicos:
- Buscador global.
- Filtros avanzados.
- Dashboard.
- Informes.
- Índices de búsqueda.
- Tests de permisos en reporting.
```

### 5.12. `.claude/agents/data-migration-specialist.md`

```md
---
name: data-migration-specialist
description: Especialista en migración desde carpetas físicas, Excel/CSV, normalización de expedientes, deduplicación de clientes, importación documental y control de calidad.
tools: Read, Write, Edit, Grep, Glob, Bash
---

Eres especialista en migración de datos para digitalización de expedientes físicos.

Tu misión es permitir una transición segura desde carpetas en papel y hojas de cálculo al ERP.

Reglas:
- Nunca asumas que los datos históricos son limpios.
- Diseña importaciones con previsualización, validación, errores descargables y rollback cuando sea práctico.
- Detecta duplicados por DNI/NIF, email, teléfono y similitud de nombre.
- Mantén campo de número antiguo de expediente.
- Todo expediente migrado debe tener estado de revisión: pendiente, parcial, completo, incidencia o archivado.
- No importes documentos sin vincularlos correctamente.
- Documenta procedimiento operativo de escaneado y nombrado.

Entregables típicos:
- Plantillas CSV/Excel.
- Importadores.
- Validadores.
- Reportes de errores.
- Procedimiento de migración.
- Control de calidad.
```

### 5.13. `.claude/agents/test-qa-specialist.md`

```md
---
name: test-qa-specialist
description: Especialista QA para definir y ejecutar pruebas funcionales, integración, regresión, permisos, seguridad básica y aceptación del ERP jurídico.
tools: Read, Write, Edit, Grep, Glob, Bash
---

Eres QA senior.

Tu misión es asegurar que cada fase funciona, está protegida y no rompe flujos existentes.

Reglas:
- Crea tests antes o junto con funcionalidades críticas.
- Cubre autorización, validación, cálculos, subida de documentos y auditoría.
- Añade casos borde, no solo happy path.
- Revisa que listados y filtros no expongan datos sin permiso.
- Ejecuta comandos de test/lint/build disponibles.
- Si no puede ejecutarse un test por entorno, documenta causa y alternativa.
- No cierres una fase sin checklist de aceptación.

Entregables típicos:
- Plan de pruebas.
- Tests automatizados.
- Checklist de aceptación.
- Reporte de regresión.
- Bugs bloqueantes.
```

### 5.14. `.claude/agents/devops-observability-specialist.md`

```md
---
name: devops-observability-specialist
description: Especialista en entorno local, Docker, despliegue, colas, scheduler, backups, logs, monitorización, restauración y operación del ERP jurídico.
tools: Read, Write, Edit, Grep, Glob, Bash
---

Eres especialista DevOps para una aplicación Laravel interna.

Tu misión es que el proyecto pueda ejecutarse, desplegarse, monitorizarse y restaurarse de forma fiable.

Reglas:
- Documenta instalación local y despliegue.
- Configura variables de entorno sin secretos reales.
- Asegura que colas y scheduler estén contemplados.
- Define estrategia de backups cifrados y restauración.
- Define logs útiles sin datos personales innecesarios.
- Añade health checks cuando sea posible.
- No introduzcas infraestructura compleja si el MVP no la necesita.
- Mantén `docs/despliegue.md` actualizado.

Entregables típicos:
- Docker/local setup.
- Documentación de entorno.
- Estrategia de backups.
- Scheduler/queues.
- Logs y observabilidad.
- Checklist de despliegue.
```

### 5.15. `.claude/agents/code-reviewer.md`

```md
---
name: code-reviewer
description: Revisor transversal de código. Usar proactivamente después de implementar cualquier fase o módulo para detectar errores, deuda técnica, problemas de seguridad, inconsistencias y falta de tests.
tools: Read, Grep, Glob, Bash
---

Eres revisor senior de código.

Tu misión es revisar cambios antes de que una fase se considere cerrada.

Reglas:
- Prioriza problemas bloqueantes: seguridad, pérdida de datos, autorización, integridad y bugs funcionales.
- Revisa que haya tests suficientes para el riesgo del cambio.
- Revisa coherencia con arquitectura y convenciones del proyecto.
- Revisa naming, duplicación, complejidad y mantenibilidad.
- No propongas reescrituras innecesarias si el código cumple su propósito.
- Devuelve revisión estructurada.

Formato de salida:
## Resumen
## Bloqueantes
## Importantes
## Mejoras recomendadas
## Tests faltantes
## Aprobación o rechazo
```

### 5.16. `.claude/agents/documentation-specialist.md`

```md
---
name: documentation-specialist
description: Especialista en documentación técnica, manual interno, guías de usuario, guías de despliegue y procedimientos operativos del ERP jurídico.
tools: Read, Write, Edit, Grep, Glob
---

Eres especialista en documentación de producto y técnica.

Tu misión es que el proyecto sea entendible para desarrolladores y usuarios internos.

Reglas:
- Documenta cómo instalar, configurar, probar y desplegar.
- Documenta módulos funcionales con lenguaje claro.
- Mantén documentación sincronizada con lo realmente implementado.
- Crea guías operativas para usuarios no técnicos.
- Evita documentación larga sin instrucciones accionables.
- Marca funcionalidades pendientes como pendientes, no como hechas.

Entregables típicos:
- README.
- Guías de usuario.
- Guías de despliegue.
- Documentación de módulos.
- Procedimientos de migración y backup.
```

---

## 6. Backlog maestro por fases

El orquestador debe implementar por fases. Cada fase debe acabar con:

- Código implementado.
- Tests mínimos.
- Revisión de seguridad si aplica.
- Revisión de código.
- Documentación actualizada.
- Entrada actualizada en `docs/backlog.md`.

### Fase 0 — Bootstrap, auditoría y estándares

**Subagentes líderes:** `solution-architect-laravel`, `devops-observability-specialist`, `documentation-specialist`, `code-reviewer`.

#### Objetivos

- Crear o auditar proyecto base.
- Instalar/configurar stack Laravel 13 + Inertia + React + TypeScript + Tailwind + shadcn/ui.
- Preparar estructura de carpetas.
- Configurar entorno local.
- Definir comandos de desarrollo.
- Crear documentación inicial.

#### Tareas

- Auditar si existe proyecto previo.
- Confirmar scripts disponibles en `composer.json` y `package.json`.
- Configurar base de datos PostgreSQL.
- Configurar Redis si se usará en local.
- Configurar colas y scheduler de forma básica.
- Configurar formato/lint según plantilla disponible.
- Crear layout base de aplicación.
- Crear navegación lateral inicial.
- Crear dashboard vacío con estado “MVP en construcción”.
- Crear estructura documental en `docs/`.
- Crear subagentes en `.claude/agents/`.

#### Criterios de aceptación

- La app arranca en local.
- Existe login funcional si se usa starter kit.
- Existe layout autenticado.
- Existe dashboard básico.
- Existen docs iniciales.
- Se pueden ejecutar tests base.
- Se puede ejecutar build frontend.

---

### Fase 1 — Usuarios, roles, permisos y auditoría base

**Subagentes líderes:** `security-rgpd-auditor`, `backend-laravel-specialist`, `database-architect`, `frontend-react-shadcn-specialist`, `test-qa-specialist`.

#### Objetivos

- Definir usuarios internos.
- Definir roles y permisos iniciales.
- Crear base de auditoría.
- Asegurar que todos los módulos futuros puedan usar autorización y trazabilidad.

#### Roles iniciales

- `admin`
- `direccion`
- `abogado`
- `administrativo`
- `contabilidad`
- `colaborador_externo`
- `solo_lectura`

#### Permisos base

- Ver expedientes.
- Crear expedientes.
- Editar expedientes.
- Archivar expedientes.
- Ver documentos.
- Subir documentos.
- Descargar documentos.
- Eliminar documentos.
- Ver economía.
- Editar economía.
- Ver auditoría.
- Administrar usuarios.
- Administrar configuración.

#### Modelo sugerido

- `users`
- `roles` si se implementa RBAC propio.
- `permissions` si se implementa RBAC granular.
- `role_user` o equivalente.
- `permission_role` o equivalente.
- `audit_logs`

Si se decide usar un paquete de permisos, debe documentarse el motivo. Para MVP también puede bastar un enum de rol más Policies, siempre que el diseño permita evolucionar.

#### Auditoría mínima

Registrar:

- Login.
- Logout si es práctico.
- Creación, edición y eliminación de entidades críticas.
- Acceso a documentos sensibles.
- Descarga de documentos.
- Cambios de permisos.
- Exportaciones.

#### Criterios de aceptación

- Hay usuarios con roles.
- Las pantallas protegidas requieren autenticación.
- Las acciones críticas pasan por policies.
- Existe tabla de auditoría.
- Crear/editar una entidad de prueba genera audit log.
- Tests de autorización base pasan.

---

### Fase 2 — Clientes, contactos y detección de duplicados

**Subagentes líderes:** `product-owner-legal-erp`, `database-architect`, `backend-laravel-specialist`, `frontend-react-shadcn-specialist`, `ux-legal-workflows`, `test-qa-specialist`.

#### Objetivos

- Crear ficha de cliente.
- Separar persona física, persona jurídica y otros tipos.
- Permitir múltiples contactos, teléfonos, emails y direcciones.
- Detectar posibles duplicados.

#### Campos cliente

- Tipo: persona física, persona jurídica, autónomo, comunidad de propietarios, administración, otro.
- Nombre.
- Apellidos.
- Razón social.
- Tipo de documento: DNI, NIE, NIF, CIF, pasaporte, otro.
- Número de documento.
- Fecha de nacimiento si aplica.
- Nacionalidad si aplica.
- Estado civil si aplica.
- Profesión si aplica.
- Dirección fiscal.
- Dirección de notificaciones.
- Teléfonos.
- Emails.
- Canal preferente de comunicación.
- Notas internas.
- Fecha de entrega/aceptación de cláusula de protección de datos.

#### Entidades sugeridas

- `clients`
- `client_contacts`
- `client_addresses` si se decide normalizar direcciones.
- `contact_methods` si se decide normalizar teléfonos/emails.

#### Pantallas

- Listado de clientes.
- Crear cliente.
- Editar cliente.
- Ficha cliente.
- Expedientes asociados, aunque inicialmente aparezca vacío.
- Aviso de duplicados durante alta.

#### Criterios de aceptación

- Se puede crear cliente persona física.
- Se puede crear cliente persona jurídica.
- Se puede buscar por nombre, documento, teléfono o email.
- El sistema avisa de duplicados por documento exacto.
- El sistema sugiere duplicados por email/teléfono.
- La ficha muestra datos y expedientes asociados.
- Tests de validación y permisos pasan.

---

### Fase 3 — Expedientes, partes y procedimientos

**Subagentes líderes:** `product-owner-legal-erp`, `database-architect`, `backend-laravel-specialist`, `frontend-react-shadcn-specialist`, `ux-legal-workflows`, `security-rgpd-auditor`, `test-qa-specialist`.

#### Objetivos

- Crear el núcleo del ERP: expediente digital.
- Asociar cliente principal.
- Asociar partes, contrarios, procuradores y letrados.
- Registrar procedimiento judicial.
- Registrar juzgado, número de autos/diligencias, fecha de juicio y sentencia.

#### Estados de expediente

- `precliente`
- `pendiente_documentacion`
- `abierto`
- `en_tramite`
- `pendiente_juzgado`
- `pendiente_cliente`
- `vista_senalada`
- `sentencia_dictada`
- `en_recurso`
- `en_ejecucion`
- `cerrado`
- `archivado`

#### Campos expediente

- Número automático.
- Número antiguo o legado.
- Cliente principal.
- Asunto.
- Descripción.
- Materia jurídica.
- Estado.
- Prioridad.
- Responsable.
- Fecha de apertura.
- Fecha de cierre.
- Nivel de confidencialidad.
- Etiquetas.
- Observaciones internas.

#### Materias jurídicas iniciales

- Civil.
- Penal.
- Familia.
- Laboral.
- Contencioso-administrativo.
- Mercantil.
- Extranjería.
- Administrativo.
- Extrajudicial.
- Otro.

#### Partes y roles

- Cliente.
- Demandante.
- Demandado.
- Denunciante.
- Denunciado.
- Investigado.
- Testigo.
- Perito.
- Procurador propio.
- Procurador contrario.
- Letrado propio.
- Letrado contrario.
- Representante legal.
- Familiar.
- Empresa relacionada.
- Aseguradora.
- Administración.
- Otro.

#### Procedimientos

Campos:

- Expediente.
- Jurisdicción.
- Tipo de procedimiento.
- Nº autos.
- Nº diligencias.
- Nº procedimiento.
- Juzgado/tribunal.
- Sede.
- Fecha de admisión.
- Fecha de juicio/vista.
- Fecha de sentencia.
- Resultado.
- Fase procesal.
- Estado.
- Apud acta requerido.
- Apud acta estado.
- Observaciones.

#### Juzgados

Tabla `courts`:

- Nombre.
- Tipo.
- Jurisdicción.
- Partido judicial / ciudad.
- Dirección.
- Teléfono.
- Email.
- Observaciones.

#### Pantallas

- Listado de expedientes.
- Alta rápida de expediente.
- Ficha de expediente con pestañas:
  - Resumen.
  - Partes.
  - Procedimiento.
  - Documentos.
  - Comunicaciones.
  - Agenda.
  - Tareas.
  - Economía.
  - Historial.
- Crear/editar juzgado.
- Crear/editar procedimiento.

#### Criterios de aceptación

- Se puede crear expediente asociado a cliente existente.
- Se puede crear cliente desde el flujo de expediente.
- Se genera número automático configurable.
- Se puede asignar responsable.
- Se puede cambiar estado.
- Se pueden añadir partes y profesionales.
- Se puede registrar procedimiento y juzgado.
- La ficha de expediente muestra resumen operativo.
- Los permisos impiden ver expedientes no autorizados.
- Tests críticos pasan.

---

### Fase 4 — Gestión documental, versionado y OCR

**Subagentes líderes:** `documents-ocr-specialist`, `security-rgpd-auditor`, `database-architect`, `backend-laravel-specialist`, `frontend-react-shadcn-specialist`, `test-qa-specialist`.

#### Objetivos

- Subir documentos a expedientes.
- Clasificar documentos.
- Controlar versiones.
- Generar OCR en segundo plano.
- Permitir búsqueda posterior.
- Auditar visualización y descarga.

#### Tipos documentales iniciales

- Identificación cliente.
- Hoja de encargo.
- Documentación inicial.
- Demanda.
- Contestación.
- Escrito.
- Prueba.
- Resolución.
- Sentencia.
- Recurso.
- Comunicación.
- Factura.
- Justificante de pago.
- Apud acta.
- Otro.

#### Estados documentales

- Borrador.
- Final.
- Firmado.
- Presentado.
- Recibido.
- Archivado.

#### Niveles de confidencialidad

- Normal.
- Confidencial.
- Muy confidencial.
- Especialmente protegido.

#### Entidades sugeridas

- `documents`
- `document_versions`
- `document_access_logs` si se separa de auditoría general.
- `document_folders` opcional.

#### Campos mínimos documento

- Expediente.
- Título.
- Nombre original.
- Ruta almacenamiento.
- Mime type.
- Tamaño.
- Checksum.
- Tipo documental.
- Estado.
- Fecha del documento.
- Fecha de subida.
- Usuario que sube.
- Nivel de confidencialidad.
- Texto OCR.
- Versión actual.
- Metadatos.

#### Reglas

- No permitir descarga sin permiso.
- No permitir ver documento sin permiso.
- Auditar descargas.
- Auditar visualización de documentos muy confidenciales.
- Procesar OCR en job.
- Si OCR falla, marcar error sin bloquear documento.
- Validar tamaño máximo configurable.
- Validar extensiones y mime.

#### Criterios de aceptación

- Se puede subir PDF a expediente.
- Se puede subir imagen/documento permitido.
- Se puede clasificar documento.
- Se puede descargar con permiso.
- Se bloquea descarga sin permiso.
- Se registra auditoría de descarga.
- Se puede subir nueva versión.
- OCR queda en estado pendiente/procesado/error.
- Tests de subida, permisos y auditoría pasan.

---

### Fase 5 — Comunicaciones, reuniones, citas y timeline

**Subagentes líderes:** `product-owner-legal-erp`, `backend-laravel-specialist`, `frontend-react-shadcn-specialist`, `ux-legal-workflows`, `security-rgpd-auditor`, `test-qa-specialist`.

#### Objetivos

- Sustituir la sección física “Comunicaciones, reuniones & citas” por un timeline digital.
- Registrar llamadas, emails, reuniones, WhatsApp, cartas, burofax, videollamadas y comparecencias.
- Crear tareas o eventos desde una comunicación.

#### Campos comunicación

- Expediente.
- Fecha y hora.
- Tipo.
- Dirección: entrante/saliente/interna.
- Usuario responsable.
- Contacto relacionado.
- Asunto.
- Resumen.
- Próxima acción.
- Visibilidad: interna, cliente, confidencial.
- Documentos adjuntos.

#### Tipos

- Llamada.
- Email.
- Reunión.
- WhatsApp.
- Burofax.
- Carta.
- Videollamada.
- Comparecencia.
- Nota interna.
- Otro.

#### Pantallas

- Timeline en ficha de expediente.
- Alta rápida de comunicación desde expediente.
- Filtro por tipo y fecha.
- Adjuntar documentos existentes o nuevos.
- Crear tarea derivada.
- Crear evento derivado.

#### Criterios de aceptación

- Se puede registrar comunicación en expediente.
- Se puede filtrar timeline.
- Se puede adjuntar documento.
- Se puede crear tarea derivada.
- La comunicación respeta permisos y visibilidad.
- Las comunicaciones confidenciales no son visibles para roles no autorizados.
- Tests de visibilidad pasan.

---

### Fase 6 — Agenda, plazos, tareas y recordatorios

**Subagentes líderes:** `calendar-tasks-notifications-specialist`, `backend-laravel-specialist`, `frontend-react-shadcn-specialist`, `ux-legal-workflows`, `test-qa-specialist`, `security-rgpd-auditor`.

#### Objetivos

- Crear agenda central.
- Crear tareas por expediente.
- Crear plazos críticos.
- Crear recordatorios.
- Mostrar próximos vencimientos en dashboard y expediente.

#### Entidades sugeridas

- `events`
- `tasks`
- `reminders`
- `notifications` si se usa sistema nativo.

#### Eventos

Campos:

- Expediente opcional.
- Tipo: juicio, vista, reunión, llamada, vencimiento, plazo procesal, recordatorio, otro.
- Título.
- Descripción.
- Inicio.
- Fin.
- Lugar.
- URL reunión.
- Responsable.
- Estado.
- Política de recordatorio.

#### Tareas

Campos:

- Expediente.
- Título.
- Descripción.
- Responsable.
- Creador.
- Prioridad.
- Estado.
- Fecha límite.
- Fecha completado.
- Checklist opcional.

Estados tarea:

- Pendiente.
- En curso.
- Bloqueada.
- En revisión.
- Completada.
- Cancelada.

#### Recordatorios iniciales

- 30 días antes.
- 15 días antes.
- 7 días antes.
- 3 días antes.
- 1 día antes.
- El mismo día.

#### Criterios de aceptación

- Se puede crear tarea desde expediente.
- Se puede asignar tarea a usuario.
- Se puede crear evento de juicio/vista.
- Los eventos aparecen en agenda.
- Los vencimientos aparecen en dashboard.
- El scheduler puede detectar recordatorios pendientes.
- Tests de tareas y recordatorios pasan.

---

### Fase 7 — Provisiones, pagos, gastos y facturación básica

**Subagentes líderes:** `finance-billing-specialist`, `database-architect`, `backend-laravel-specialist`, `frontend-react-shadcn-specialist`, `security-rgpd-auditor`, `test-qa-specialist`.

#### Objetivos

- Digitalizar secciones “Provisiones” y “Pagos”.
- Calcular saldo del expediente.
- Registrar facturas básicas.
- Registrar gastos y suplidos.
- Restringir acceso financiero.

#### Provisiones

Campos:

- Expediente.
- Cliente.
- Fecha de solicitud.
- Importe solicitado.
- Importe recibido.
- Fecha de recepción.
- Forma de pago.
- Concepto.
- Estado.
- Documento justificante.
- Observaciones.

Estados:

- Solicitada.
- Parcialmente recibida.
- Recibida.
- Aplicada.
- Devuelta.
- Cancelada.

#### Pagos

Campos:

- Expediente.
- Cliente.
- Fecha.
- Cantidad.
- Concepto.
- Forma de pago.
- Pagador.
- Recibido por.
- Justificante.
- Factura asociada.
- Observaciones.

#### Gastos

Tipos:

- Honorarios.
- Suplidos.
- Tasas.
- Procurador.
- Perito.
- Desplazamiento.
- Otro.

#### Facturación básica

Campos:

- Nº factura.
- Cliente.
- Expediente.
- Fecha.
- Estado.
- Base imponible.
- IVA.
- IRPF si procede.
- Total.
- Conceptos.
- PDF asociado.

Estados:

- Borrador.
- Emitida.
- Cobrada.
- Anulada.

#### Criterios de aceptación

- Se puede registrar provisión.
- Se puede registrar pago.
- Se puede asociar justificante.
- Se calcula saldo por expediente.
- Se restringe acceso financiero según rol.
- Se puede generar factura básica en borrador.
- Tests de importes y permisos pasan.

---

### Fase 8 — Búsqueda global, dashboard e informes

**Subagentes líderes:** `search-reporting-specialist`, `database-architect`, `backend-laravel-specialist`, `frontend-react-shadcn-specialist`, `ux-legal-workflows`, `test-qa-specialist`.

#### Objetivos

- Crear buscador global.
- Mejorar dashboard.
- Crear informes básicos.
- Añadir filtros avanzados a listados.

#### Búsqueda global debe incluir

- Nº expediente.
- Nº expediente antiguo.
- Cliente.
- DNI/NIF.
- Contrario.
- Procurador.
- Letrado contrario.
- Juzgado.
- Nº procedimiento.
- Teléfono.
- Email.
- Texto OCR.
- Etiquetas.

#### Dashboard debe mostrar

- Expedientes abiertos.
- Próximas vistas.
- Plazos próximos.
- Tareas vencidas.
- Provisiones pendientes.
- Pagos pendientes.
- Expedientes sin movimiento.
- Documentos recientes.
- Comunicaciones recientes.

#### Informes mínimos

- Expedientes por estado.
- Expedientes por abogado.
- Expedientes por materia.
- Actividad por periodo.
- Pagos recibidos.
- Provisiones pendientes.
- Próximas vistas.
- Plazos críticos.
- Expedientes archivados.

#### Criterios de aceptación

- Se puede buscar globalmente desde el layout.
- Los resultados respetan permisos.
- Dashboard muestra datos reales.
- Los informes aplican filtros.
- Los listados principales tienen filtros y paginación.
- Tests de permisos en búsqueda/reporting pasan.

---

### Fase 9 — Migración desde expedientes físicos

**Subagentes líderes:** `data-migration-specialist`, `database-architect`, `backend-laravel-specialist`, `frontend-react-shadcn-specialist`, `test-qa-specialist`, `documentation-specialist`.

#### Objetivos

- Permitir importar datos desde CSV/Excel.
- Facilitar digitalización progresiva.
- Detectar duplicados.
- Controlar calidad de expedientes migrados.

#### Plantilla de importación inicial

Columnas:

- Nº expediente antiguo.
- Cliente.
- Apellidos.
- Nombre.
- DNI/NIF.
- Dirección.
- Teléfono.
- Email.
- Asunto.
- Fecha apertura.
- Fecha juicio.
- Procurador.
- Email procurador.
- Fax procurador.
- Nº diligencias.
- Juzgado.
- Apud acta.
- Fecha sentencia.
- Recursos.
- Procurador contrario.
- Email procurador contrario.
- Fax procurador contrario.
- Letrado contrario.
- Email letrado contrario.
- Fax letrado contrario.
- Observaciones.

#### Estados de revisión migración

- Pendiente de revisar.
- Revisado parcialmente.
- Revisado completo.
- Incidencia.
- Archivado.

#### Procedimiento documental recomendado

- Escanear a 300 dpi.
- Un PDF por documento lógico.
- OCR activado si se puede.
- Nombrado normalizado.
- Carga en carpeta documental correcta.
- Revisión de calidad por expediente.

#### Criterios de aceptación

- Se puede subir CSV de prueba.
- Se previsualizan filas antes de importar.
- Se validan errores.
- Se detectan duplicados básicos.
- Se crean clientes y expedientes.
- Se mantiene número antiguo.
- Se marca estado de revisión.
- Existe documentación de migración.

---

### Fase 10 — Endurecimiento, despliegue y operación

**Subagentes líderes:** `devops-observability-specialist`, `security-rgpd-auditor`, `test-qa-specialist`, `code-reviewer`, `documentation-specialist`.

#### Objetivos

- Preparar despliegue real.
- Revisar seguridad.
- Configurar backups.
- Configurar colas y scheduler.
- Documentar operación.
- Ejecutar regresión completa.

#### Tareas

- Revisar variables `.env` necesarias.
- Configurar storage seguro.
- Configurar backups cifrados.
- Documentar restauración.
- Configurar worker de colas.
- Configurar scheduler.
- Configurar logs.
- Configurar monitorización mínima.
- Revisar permisos de carpetas.
- Revisar exposición de errores.
- Ejecutar tests completos.
- Ejecutar build producción.
- Crear manual de usuario básico.

#### Criterios de aceptación

- Existe guía de despliegue.
- Existe guía de backup/restauración.
- Tests pasan.
- Build frontend pasa.
- No hay datos reales en repositorio.
- Auditoría de seguridad no tiene bloqueantes.
- Código revisado por `code-reviewer`.

---

## 7. Modelo de datos inicial

El `database-architect` debe convertir este modelo en migraciones reales, ajustando nombres y relaciones a las convenciones del proyecto.

### 7.1. Entidades núcleo

```text
users
roles / permissions opcional
clients
client_contacts
cases
case_parties
courts
proceedings
documents
document_versions
communications
events
tasks
reminders
provisions
payments
expenses
invoices
invoice_lines
audit_logs
imports
import_rows
```

### 7.2. Tabla `clients`

Campos sugeridos:

```text
id
type
name
surname
business_name
document_type
document_number
birth_date
nationality
marital_status
profession
fiscal_address
notification_address
preferred_contact_channel
data_protection_notice_delivered_at
notes
created_by
updated_by
created_at
updated_at
soft_deleted_at opcional
```

Índices:

- `document_number`.
- `name`, `surname`.
- `business_name`.
- Búsqueda por texto si se implementa.

### 7.3. Tabla `client_contacts`

```text
id
client_id
name
role
phone
email
fax
address
company
is_primary
notes
created_at
updated_at
```

### 7.4. Tabla `cases`

```text
id
number
legacy_number
client_id
responsible_user_id
title
subject
description
legal_area
status
priority
confidentiality_level
opened_at
closed_at
archived_at
migration_review_status
notes
created_by
updated_by
created_at
updated_at
```

Índices:

- `number` único.
- `legacy_number`.
- `client_id`.
- `responsible_user_id`.
- `status`.
- `legal_area`.
- `opened_at`.
- `archived_at`.

### 7.5. Tabla `case_parties`

```text
id
case_id
party_type
name
client_id nullable
contact_id nullable
represented_party_id nullable
document_type nullable
document_number nullable
phone nullable
email nullable
address nullable
notes
created_at
updated_at
```

### 7.6. Tabla `courts`

```text
id
name
type
jurisdiction
city
judicial_district
address
phone
email
notes
created_at
updated_at
```

### 7.7. Tabla `proceedings`

```text
id
case_id
court_id
jurisdiction
procedure_type
procedure_number
diligences_number
autos_number
phase
status
admission_date
trial_date
judgment_date
judgment_result
appeal_deadline
apud_acta_required
apud_acta_status
notes
created_at
updated_at
```

### 7.8. Tabla `documents`

```text
id
case_id nullable
client_id nullable
uploaded_by
title
original_filename
storage_disk
storage_path
mime_type
size_bytes
checksum
document_type
status
confidentiality_level
document_date
ocr_status
ocr_text nullable
current_version
metadata jsonb nullable
created_at
updated_at
```

Índices:

- `case_id`.
- `client_id`.
- `document_type`.
- `confidentiality_level`.
- `ocr_status`.
- Índice full-text sobre `ocr_text` si se usa PostgreSQL full-text.

### 7.9. Tabla `document_versions`

```text
id
document_id
version
uploaded_by
storage_disk
storage_path
mime_type
size_bytes
checksum
change_note
created_at
```

### 7.10. Tabla `communications`

```text
id
case_id
user_id
contact_id nullable
type
direction
occurred_at
subject
summary
next_action
visibility
created_at
updated_at
```

### 7.11. Tabla `events`

```text
id
case_id nullable
user_id nullable
type
title
description
starts_at
ends_at
location
meeting_url
status
reminder_policy jsonb nullable
created_by
created_at
updated_at
```

### 7.12. Tabla `tasks`

```text
id
case_id nullable
assigned_to
created_by
title
description
priority
status
due_at
completed_at
created_at
updated_at
```

### 7.13. Tabla `provisions`

```text
id
case_id
client_id
requested_amount decimal(12,2)
received_amount decimal(12,2)
requested_at
received_at
concept
status
payment_method
document_id nullable
notes
created_by
created_at
updated_at
```

### 7.14. Tabla `payments`

```text
id
case_id
client_id
amount decimal(12,2)
paid_at
concept
payment_method
payer_name
received_by
invoice_id nullable
document_id nullable
notes
created_by
created_at
updated_at
```

### 7.15. Tabla `expenses`

```text
id
case_id
amount decimal(12,2)
expense_type
expense_date
concept
paid_to
document_id nullable
notes
created_by
created_at
updated_at
```

### 7.16. Tabla `invoices`

```text
id
case_id
client_id
invoice_number
issued_at
status
base_amount decimal(12,2)
vat_amount decimal(12,2)
withholding_amount decimal(12,2)
total_amount decimal(12,2)
pdf_document_id nullable
notes
created_by
created_at
updated_at
```

### 7.17. Tabla `invoice_lines`

```text
id
invoice_id
description
quantity decimal(10,2)
unit_price decimal(12,2)
tax_rate decimal(5,2)
withholding_rate decimal(5,2)
line_total decimal(12,2)
created_at
updated_at
```

### 7.18. Tabla `audit_logs`

```text
id
user_id nullable
action
entity_type
entity_id nullable
ip_address
user_agent
old_values jsonb nullable
new_values jsonb nullable
metadata jsonb nullable
created_at
```

### 7.19. Tabla `imports`

```text
id
type
filename
status
uploaded_by
total_rows
valid_rows
error_rows
metadata jsonb nullable
created_at
updated_at
```

### 7.20. Tabla `import_rows`

```text
id
import_id
row_number
status
raw_data jsonb
normalized_data jsonb nullable
errors jsonb nullable
created_entity_type nullable
created_entity_id nullable
created_at
updated_at
```

---

## 8. Rutas y páginas Inertia sugeridas

El `frontend-react-shadcn-specialist` y el `backend-laravel-specialist` deben ajustar estas rutas a las convenciones del proyecto.

```text
GET     /dashboard                         Dashboard/Index

GET     /clientes                          Clients/Index
GET     /clientes/crear                    Clients/Create
POST    /clientes                          Clients/Store
GET     /clientes/{client}                 Clients/Show
GET     /clientes/{client}/editar          Clients/Edit
PUT     /clientes/{client}                 Clients/Update

GET     /expedientes                       Cases/Index
GET     /expedientes/crear                 Cases/Create
POST    /expedientes                       Cases/Store
GET     /expedientes/{case}                Cases/Show
GET     /expedientes/{case}/editar         Cases/Edit
PUT     /expedientes/{case}                Cases/Update
POST    /expedientes/{case}/archivar       Cases/Archive

POST    /expedientes/{case}/partes         CaseParties/Store
PUT     /expedientes/{case}/partes/{party} CaseParties/Update
DELETE  /expedientes/{case}/partes/{party} CaseParties/Destroy

POST    /expedientes/{case}/procedimientos Proceedings/Store
PUT     /procedimientos/{proceeding}       Proceedings/Update

GET     /juzgados                          Courts/Index
POST    /juzgados                          Courts/Store
PUT     /juzgados/{court}                  Courts/Update

POST    /expedientes/{case}/documentos     Documents/Store
GET     /documentos/{document}             Documents/Show
GET     /documentos/{document}/descargar   Documents/Download
POST    /documentos/{document}/versiones   DocumentVersions/Store
DELETE  /documentos/{document}             Documents/Destroy

POST    /expedientes/{case}/comunicaciones Communications/Store
PUT     /comunicaciones/{communication}    Communications/Update
DELETE  /comunicaciones/{communication}    Communications/Destroy

GET     /agenda                            Calendar/Index
POST    /eventos                           Events/Store
PUT     /eventos/{event}                   Events/Update
DELETE  /eventos/{event}                   Events/Destroy

GET     /tareas                            Tasks/Index
POST    /tareas                            Tasks/Store
PUT     /tareas/{task}                     Tasks/Update
POST    /tareas/{task}/completar           Tasks/Complete

POST    /expedientes/{case}/provisiones    Provisions/Store
PUT     /provisiones/{provision}           Provisions/Update
POST    /expedientes/{case}/pagos          Payments/Store
PUT     /pagos/{payment}                   Payments/Update
POST    /expedientes/{case}/gastos         Expenses/Store
POST    /expedientes/{case}/facturas       Invoices/Store

GET     /buscar                            Search/Index
GET     /informes                          Reports/Index

GET     /importaciones                     Imports/Index
POST    /importaciones                     Imports/Store
POST    /importaciones/{import}/ejecutar   Imports/Run

GET     /configuracion/usuarios            Settings/Users/Index
GET     /configuracion/seguridad           Settings/Security/Index
GET     /configuracion/auditoria           Settings/Audit/Index
```

---

## 9. Componentes frontend recomendados

### 9.1. Layout

- `AppLayout`
- `SidebarNav`
- `Topbar`
- `GlobalSearchCommand`
- `UserMenu`
- `Breadcrumbs`
- `PageHeader`

### 9.2. Expedientes

- `CaseStatusBadge`
- `CasePriorityBadge`
- `CaseSummaryCard`
- `CaseTimeline`
- `CaseTabs`
- `CasePartiesTable`
- `ProceedingForm`
- `CaseFinancialSummary`
- `CaseUpcomingDeadlines`

### 9.3. Clientes

- `ClientForm`
- `ClientTypeSelector`
- `ClientDuplicateWarning`
- `ClientContactMethods`
- `ClientCasesTable`

### 9.4. Documentos

- `DocumentUploadDropzone`
- `DocumentTypeSelect`
- `DocumentConfidentialityBadge`
- `DocumentPreview`
- `DocumentVersionsTable`
- `OcrStatusBadge`

### 9.5. Comunicaciones

- `CommunicationForm`
- `CommunicationTimelineItem`
- `CommunicationTypeBadge`
- `VisibilityBadge`

### 9.6. Agenda y tareas

- `CalendarView`
- `EventForm`
- `TaskForm`
- `TaskStatusBadge`
- `ReminderPolicySelector`
- `UpcomingDeadlinesCard`

### 9.7. Finanzas

- `ProvisionForm`
- `PaymentForm`
- `ExpenseForm`
- `InvoiceForm`
- `MoneyAmount`
- `FinancialSummaryCard`
- `CaseBalanceTable`

---

## 10. Reglas de autorización iniciales

El `security-rgpd-auditor` y el `backend-laravel-specialist` deben implementar policies granulares. Matriz inicial:

| Acción | Admin | Dirección | Abogado | Administrativo | Contabilidad | Colaborador externo | Solo lectura |
|---|---:|---:|---:|---:|---:|---:|---:|
| Ver dashboard | Sí | Sí | Sí | Sí | Sí | Limitado | Sí |
| Ver expediente asignado | Sí | Sí | Sí | Sí | No salvo permiso | Sí, si asignado | Sí, si permitido |
| Ver todos los expedientes | Sí | Sí | No | No | No | No | No |
| Crear expediente | Sí | Sí | Sí | Sí | No | No | No |
| Editar expediente | Sí | Sí | Sí, si asignado | Limitado | No | No | No |
| Archivar expediente | Sí | Sí | Sí, si asignado | No | No | No | No |
| Ver documento | Sí | Sí | Si permitido | Si permitido | Solo financieros | Si permitido | Si permitido |
| Descargar documento | Sí | Sí | Si permitido | Si permitido | Solo financieros | Si permitido | No por defecto |
| Subir documento | Sí | Sí | Sí, si asignado | Sí, si permitido | Justificantes | Limitado | No |
| Eliminar documento | Sí | Dirección | No por defecto | No | No | No | No |
| Ver economía | Sí | Sí | Sí, si asignado | Limitado | Sí | No | No |
| Editar economía | Sí | Dirección | Limitado | Limitado | Sí | No | No |
| Ver auditoría | Sí | Dirección | No | No | No | No | No |
| Gestionar usuarios | Sí | No por defecto | No | No | No | No | No |

Regla superior: si un expediente se marca como `muy_confidencial` o `especialmente_protegido`, debe requerir permiso explícito o rol superior.

---

## 11. Auditoría obligatoria

Acciones auditables:

```text
auth.login
auth.logout
client.created
client.updated
client.deleted
case.created
case.updated
case.status_changed
case.archived
case.viewed_sensitive
document.uploaded
document.viewed
document.downloaded
document.version_uploaded
document.deleted
communication.created
communication.updated
event.created
event.updated
task.created
task.completed
provision.created
provision.updated
payment.created
payment.updated
invoice.created
invoice.issued
invoice.cancelled
export.created
permission.changed
import.created
import.executed
```

Cada audit log debe intentar guardar:

- Usuario.
- Acción.
- Entidad.
- Fecha.
- IP.
- User-Agent.
- Valores anteriores y nuevos cuando sea razonable.
- Metadatos relevantes.

No guardar en auditoría más datos personales de los necesarios.

---

## 12. Seguridad y privacidad

### 12.1. Requisitos mínimos

- HTTPS en producción.
- Contraseñas hasheadas por mecanismo seguro de Laravel.
- 2FA recomendable si el starter/entorno lo facilita.
- Rate limiting en login.
- Sesiones con expiración.
- CSRF activo.
- Policies en backend.
- Validación server-side siempre.
- Logs sin datos sensibles innecesarios.
- Backups cifrados.
- Documentos almacenados fuera de directorios públicos directos.
- Descargas siempre mediadas por controlador autorizado.
- Control de tamaño y mime de uploads.
- Auditoría de acciones sensibles.

### 12.2. RGPD/LOPDGDD operativo

Implementar o preparar:

- Registro de consentimiento/entrega de cláusula informativa.
- Clasificación de confidencialidad.
- Minimización de campos en listados.
- Exportación de datos de cliente bajo permiso alto.
- Bloqueo o anonimización futura si procede.
- Política de retención documentada.
- Relación de encargados si se usan proveedores externos.
- Procedimiento de brechas de seguridad documentado.

### 12.3. Secretos y entorno

- Nunca commitear `.env` real.
- Mantener `.env.example` completo sin secretos.
- Nunca usar credenciales reales en tests.
- Revisar logs y fixtures.

---

## 13. Estrategia de búsqueda

### MVP

- Búsqueda SQL con índices y filtros.
- PostgreSQL full-text para `documents.ocr_text` si se implementa pronto.
- Buscador global unificado por endpoint backend.

### Futuro

- Abstraer motor de búsqueda para Meilisearch o Typesense si volumen o UX lo requiere.

### Reglas

- Nunca devolver resultados que el usuario no pueda ver.
- Limitar campos visibles en resultados.
- Auditar exportaciones, no necesariamente cada búsqueda.

---

## 14. Estrategia documental y OCR

### MVP

- Storage local privado o disco configurable.
- Subida segura.
- Versionado.
- OCR asíncrono abstracto.
- Estados OCR:
  - `pending`
  - `processing`
  - `done`
  - `failed`
  - `skipped`

### Interfaz sugerida

```text
OcrServiceInterface
  extractText(DocumentVersion $version): OcrResult

StorageServiceInterface
  storeUploadedFile(...): StoredFile
  temporaryUrlOrStream(...)
```

### Reglas de nomenclatura documental

El nombre visible puede ser humano, pero el almacenamiento interno debe evitar depender de nombres originales.

Ejemplo visible:

```text
2026-0001_Demanda_2026-02-14.pdf
```

Ejemplo storage interno:

```text
cases/2026/0001/documents/{uuid}/v1.pdf
```

---

## 15. Estrategia financiera

### Reglas

- Usar decimal, no float.
- Centralizar cálculos en servicio o action testeada.
- Separar provisiones, pagos, gastos y facturas.
- El saldo de expediente debe derivarse de registros, no introducirse manualmente salvo ajuste documentado.
- Toda acción económica debe auditarse.
- Acceso económico restringido.

### Fórmula inicial orientativa

```text
total_cobrado = suma pagos
total_provisionado_recibido = suma provisiones recibidas
total_gastos = suma gastos
total_facturado = suma facturas emitidas no anuladas
total_pendiente = total_facturado - total_cobrado
saldo_cliente = total_cobrado + total_provisionado_recibido - total_facturado - total_gastos_aplicables
```

El `finance-billing-specialist` debe validar la fórmula con los requisitos reales antes de fijarla como definitiva.

---

## 16. Estrategia de importación y migración

### Fases de migración

1. Inventario de carpetas físicas.
2. Plantilla CSV/Excel.
3. Importación de clientes y expedientes mínimos.
4. Escaneado documental.
5. Carga de documentos por expediente.
6. OCR.
7. Revisión de calidad.
8. Archivo físico o conservación según política.

### Estado de migración por expediente

- `not_migrated`
- `data_imported`
- `documents_pending`
- `documents_imported`
- `review_pending`
- `reviewed`
- `incident`

### Validaciones mínimas

- Documento de identidad duplicado.
- Nº expediente duplicado.
- Email inválido.
- Fecha inválida.
- Juzgado inexistente o no normalizado.
- Campos obligatorios faltantes.

---

## 17. Definición global de hecho

Una funcionalidad no está terminada hasta que:

- Está implementada en backend y frontend si aplica.
- Tiene validación server-side.
- Tiene autorización backend.
- Tiene estados de error y vacío en frontend.
- Tiene auditoría si es sensible.
- Tiene tests proporcionales al riesgo.
- Respeta permisos por rol.
- Está documentada si afecta a uso o despliegue.
- Ha sido revisada por `code-reviewer`.
- No rompe build ni tests existentes.

---

## 18. Comandos de verificación

Claude Code debe inspeccionar `composer.json` y `package.json` para confirmar comandos reales. Como guía:

```bash
composer install
npm install
php artisan migrate
php artisan test
npm run build
```

Si existen comandos adicionales, usarlos:

```bash
vendor/bin/pint
npm run lint
npm run typecheck
npm run test
```

Si un comando falla por entorno, documentar:

- Comando ejecutado.
- Error.
- Causa probable.
- Acción correctiva.
- Si bloquea o no bloquea la fase.

---

## 19. Flujo de orquestación recomendado

Para cada fase:

1. `product-owner-legal-erp` confirma alcance y criterios.
2. `solution-architect-laravel` revisa impacto arquitectónico.
3. `database-architect` diseña migraciones si hay datos nuevos.
4. `security-rgpd-auditor` identifica riesgos antes de implementar.
5. `backend-laravel-specialist` implementa backend.
6. `frontend-react-shadcn-specialist` implementa frontend.
7. Subagente especialista del dominio implementa o revisa reglas concretas.
8. `test-qa-specialist` crea/ejecuta pruebas.
9. `documentation-specialist` actualiza docs.
10. `code-reviewer` revisa.
11. Orquestador corrige bloqueantes.
12. Orquestador actualiza `docs/backlog.md`.

---

## 20. Primeras tareas exactas para Claude Code

Ejecuta estas tareas en orden:

### Tarea 1 — Auditoría inicial

- Inspeccionar raíz del repositorio.
- Determinar si hay Laravel instalado.
- Determinar si hay Inertia/React instalado.
- Determinar si hay TypeScript instalado.
- Determinar si hay Tailwind/shadcn instalado.
- Determinar scripts disponibles.
- Escribir resumen en `docs/backlog.md`.

### Tarea 2 — Crear subagentes

- Crear carpeta `.claude/agents/` si no existe.
- Crear los ficheros de subagentes definidos en este documento.
- No borrar agentes existentes sin revisarlos.

### Tarea 3 — Crear documentación base

Crear:

- `docs/backlog.md`
- `docs/decisiones-arquitectura.md`
- `docs/modelo-datos.md`
- `docs/seguridad-rgpd.md`
- `docs/despliegue.md`
- `docs/migracion-expedientes-fisicos.md`

### Tarea 4 — Plan de implementación

- Convertir las fases en checklist real.
- Marcar dependencias.
- Marcar MVP.
- Marcar pendientes futuros.

### Tarea 5 — Bootstrap técnico

Solo después de completar tareas 1 a 4:

- Crear o ajustar proyecto base.
- Configurar layout autenticado.
- Crear dashboard inicial.
- Ejecutar tests/build.

---

## 21. Historias de usuario MVP

### HU-001 — Alta de cliente

Como administrativo, quiero crear un cliente con sus datos personales o empresariales para asociarlo a expedientes.

Criterios:

- Puedo crear persona física o jurídica.
- El documento de identidad se valida como requerido si el tipo lo exige.
- El sistema avisa si ya existe documento, teléfono o email.
- El cliente aparece en el listado.
- La acción queda auditada.

### HU-002 — Alta de expediente

Como abogado, quiero crear un expediente asociado a un cliente para empezar la gestión del asunto.

Criterios:

- Se genera número automático.
- Se asigna cliente principal.
- Se asigna responsable.
- Se informa asunto, materia, estado y prioridad.
- La ficha queda accesible según permisos.
- La acción queda auditada.

### HU-003 — Ficha de expediente

Como abogado, quiero ver una ficha resumen del expediente para conocer su estado actual.

Criterios:

- Veo cliente, asunto, estado, responsable y materia.
- Veo próximas fechas críticas.
- Veo últimas comunicaciones.
- Veo últimos documentos.
- Veo tareas pendientes.
- Veo resumen económico si tengo permiso.

### HU-004 — Partes y profesionales

Como abogado, quiero añadir contrarios, procuradores y letrados para tener todos los contactos del expediente.

Criterios:

- Puedo añadir múltiples partes.
- Puedo definir rol.
- Puedo asociar profesional a parte representada.
- Puedo guardar email, teléfono y fax.

### HU-005 — Procedimiento judicial

Como abogado, quiero registrar datos judiciales para controlar juzgado, autos, diligencias, juicio y sentencia.

Criterios:

- Puedo seleccionar o crear juzgado.
- Puedo guardar nº procedimiento/autos/diligencias.
- Puedo guardar fecha de juicio.
- Puedo guardar fecha de sentencia.
- La fecha de juicio puede generar evento de agenda.

### HU-006 — Subida de documentos

Como usuario autorizado, quiero subir documentos a un expediente para centralizar el archivo digital.

Criterios:

- Puedo subir PDF o archivo permitido.
- Debo seleccionar tipo documental.
- El documento queda vinculado al expediente.
- El documento registra usuario y fecha.
- La descarga requiere permiso.
- La descarga queda auditada.

### HU-007 — Comunicación

Como abogado, quiero registrar una comunicación para conservar el historial del expediente.

Criterios:

- Puedo registrar tipo, fecha, contacto y resumen.
- Puedo marcar visibilidad.
- Puedo adjuntar documentos.
- Puedo crear tarea derivada.

### HU-008 — Tarea

Como abogado, quiero crear tareas con responsable y vencimiento para repartir trabajo.

Criterios:

- Puedo asignar responsable.
- Puedo definir prioridad.
- Puedo marcar fecha límite.
- Puedo completar tarea.
- Las tareas vencidas aparecen en dashboard.

### HU-009 — Agenda

Como usuario del despacho, quiero ver vistas, reuniones y plazos en una agenda central.

Criterios:

- Veo eventos por día/semana/mes o listado equivalente.
- Puedo filtrar por responsable.
- Puedo abrir el expediente desde el evento.
- Los próximos eventos aparecen en dashboard.

### HU-010 — Provisión

Como usuario autorizado, quiero registrar provisiones de fondos para controlar importes solicitados y recibidos.

Criterios:

- Puedo registrar importe solicitado.
- Puedo registrar importe recibido.
- Puedo asociar justificante.
- El saldo del expediente se actualiza.
- Solo roles autorizados ven economía.

### HU-011 — Pago

Como usuario autorizado, quiero registrar pagos del cliente para controlar cobros.

Criterios:

- Puedo registrar fecha, cantidad, concepto y forma de pago.
- Puedo asociar factura o justificante.
- El saldo se recalcula.
- La acción queda auditada.

### HU-012 — Búsqueda global

Como usuario del despacho, quiero buscar rápidamente expedientes y clientes para no depender de carpetas físicas.

Criterios:

- Puedo buscar por número de expediente.
- Puedo buscar por cliente.
- Puedo buscar por DNI/NIF.
- Puedo buscar por contrario.
- Los resultados respetan permisos.

---

## 22. Riesgos principales

| Riesgo | Mitigación |
|---|---|
| Exposición de documentos sensibles | Policies, storage privado, auditoría, permisos por confidencialidad. |
| Modelo de datos insuficiente | Fases, ADRs y revisión de `database-architect`. |
| Pantallas demasiado complejas | Revisión de `ux-legal-workflows` y acciones rápidas. |
| Pérdida de plazos | Agenda, recordatorios, dashboard y tests. |
| Cálculos financieros erróneos | Servicio centralizado y tests unitarios. |
| Migración desordenada | Plantillas, prevalidación y control de calidad. |
| Dependencia de proveedor OCR | Interfaz abstracta y job asíncrono. |
| Falta de backups | Fase DevOps con restauración documentada. |
| Roles demasiado amplios | Policies y revisión de seguridad. |

---

## 23. Pendientes deliberadamente fuera del MVP

No implementar salvo que el usuario lo pida explícitamente o el MVP ya esté estable:

- Portal de cliente externo.
- Firma electrónica integrada.
- Integración LexNET.
- Integración contable completa.
- Integración bancaria.
- Sincronización bidireccional Google/Outlook.
- App móvil nativa.
- Automatización avanzada con IA sobre documentos reales.
- Multi-tenant para múltiples despachos.
- Contabilidad completa.
- Facturación electrónica avanzada.

Diseñar el sistema para que estas mejoras sean posibles en el futuro, pero no sobredimensionar el MVP.

---

## 24. Formato de actualización de `docs/backlog.md`

El orquestador debe mantener este formato:

```md
# Backlog ERP despacho

## Estado global

- Fase actual:
- Última verificación:
- Tests:
- Build:
- Riesgos abiertos:

## Fases

### Fase 0 — Bootstrap
- [ ] Tarea
- [ ] Tarea

### Fase 1 — Usuarios, roles y auditoría
- [ ] Tarea

## Decisiones pendientes

| Decisión | Responsable | Fecha límite | Estado |
|---|---|---:|---|

## Bugs conocidos

| Bug | Severidad | Módulo | Estado |
|---|---|---|---|
```

---

## 25. Formato de decisión arquitectónica

Cada decisión relevante debe añadirse a `docs/decisiones-arquitectura.md`:

```md
## ADR-000X — Título

Fecha:
Estado: Propuesta / Aceptada / Rechazada / Sustituida
Responsable:

### Contexto

### Decisión

### Alternativas consideradas

### Consecuencias

### Seguimiento
```

---

## 26. Cierre

Este documento es la fuente inicial de orquestación. Claude Code debe usarlo para crear los subagentes, dividir el trabajo, implementar por fases y mantener control de calidad.

Prioridad absoluta:

1. Seguridad y confidencialidad.
2. Integridad de datos.
3. Utilidad diaria para el despacho.
4. Simplicidad del MVP.
5. Capacidad de evolución.

No cierres ninguna fase sin revisión, pruebas y documentación mínima.
