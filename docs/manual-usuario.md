# Manual de usuario — ERP Lex

Este manual describe el uso diario del ERP Lex desde la perspectiva del personal del despacho. Está pensado para usuarios no técnicos: socios, abogados, personal administrativo, contabilidad y colaboradores externos.

Versión: 1.0 · Fecha: 2026-05-09 · Estado: producción ready (Fases 0-10 cerradas).

---

## 1. Introducción

Lex es la herramienta interna del despacho para sustituir las carpetas físicas de expedientes por una gestión digital ordenada, segura y compartida.

### 1.1. Para qué sirve

- Tener todos los expedientes en un único lugar, accesibles desde cualquier puesto autorizado.
- No volver a perder un plazo: la agenda y los recordatorios automáticos avisan antes de las fechas críticas.
- Encontrar un expediente en segundos por número, cliente, DNI/NIF, contrario o juzgado.
- Conservar todas las comunicaciones (llamadas, emails, reuniones, burofaxes) ordenadas por expediente.
- Subir, versionar y proteger los documentos digitalizados.
- Llevar al día las provisiones, pagos, gastos y facturas básicas.
- Saber en cada momento quién accedió a qué documento (auditoría).

### 1.2. Cómo entrar

1. Abre el navegador y entra en la URL interna del despacho (por defecto `https://lex.test` en local; en producción la facilitará dirección).
2. Introduce tu correo profesional y la contraseña que te haya dado el administrador.
3. Si tienes 2FA activado, introduce el código de tu app de autenticación.
4. Aterrizarás en el dashboard.

### 1.3. Recuperación de contraseña

- Si olvidas la contraseña, pulsa "¿Olvidaste tu contraseña?" en la pantalla de login.
- Recibirás un correo con enlace de un solo uso.
- Si no llega el correo en pocos minutos, avisa al administrador. Por seguridad, los enlaces caducan rápido.

### 1.4. 2FA (autenticación en dos pasos) opcional

- Recomendado para roles `admin`, `direccion` y cuentas con acceso financiero.
- Se activa desde "Configuración > Seguridad" generando un código QR con Google Authenticator, Authy o similar.
- El sistema te entregará "códigos de recuperación" de un solo uso. Guárdalos en lugar seguro fuera del propio Lex.

---

## 2. Roles y permisos (resumen funcional)

Cada usuario tiene un rol que determina qué puede hacer. La siguiente tabla resume el comportamiento del sistema en lenguaje funcional. La matriz técnica detallada vive en `CLAUDE.md` sección 10.

| Rol | Lo que puede hacer |
|---|---|
| Admin | Configuración del sistema, alta de usuarios, todo el contenido, auditoría completa. |
| Dirección | Visión global del despacho, todos los expedientes, dashboard, informes y auditoría. |
| Abogado | Sus expedientes asignados: crear, editar, subir documentos, registrar comunicaciones, programar agenda, marcar tareas. |
| Administrativo | Alta de clientes, alta de expedientes, agenda, documentos no confidenciales, registro de provisiones y pagos. |
| Contabilidad | Lectura de expedientes vinculados a economía, facturas, exportaciones financieras. |
| Colaborador externo | Solo los expedientes que dirección le haya asignado explícitamente. |
| Solo lectura | Lectura general controlada; no puede modificar nada. |

Reglas transversales:

- Nadie ve un expediente que no le esté asignado o no le corresponda por su rol.
- Los expedientes marcados como "muy confidencial" o "especialmente protegido" requieren permiso explícito.
- Toda acción sensible queda registrada en auditoría con usuario, fecha y dirección IP.

---

## 3. Pantallas comunes

### 3.1. Topbar

Arriba, siempre visible:

- Logo del despacho (vuelve al dashboard).
- Buscador global (atajo `Ctrl+K` o `Cmd+K`).
- Campana de notificaciones (recordatorios, plazos próximos, asignaciones).
- Menú de usuario (perfil, seguridad, salir).

### 3.2. Sidebar

Menú lateral con accesos a:

- Dashboard.
- Clientes.
- Expedientes.
- Juzgados.
- Agenda.
- Tareas.
- Finanzas / Facturas (solo si tu rol tiene acceso económico).
- Búsqueda.
- Informes.
- Importaciones (solo administradores).
- Configuración (usuarios, auditoría — restringido).

Las opciones que no estén permitidas para tu rol no aparecen.

### 3.3. Búsqueda global (Ctrl+K)

- Disponible desde cualquier pantalla.
- Pulsa `Ctrl+K` (Windows/Linux) o `Cmd+K` (Mac).
- Empieza a escribir: número de expediente, nombre de cliente, DNI/NIF, contrario, juzgado, número de procedimiento, teléfono o email.
- Los resultados se filtran a lo que tu rol puede ver.

### 3.4. Notificaciones

- La campana muestra las notificaciones recientes no leídas.
- Pulsa una para ir directamente al expediente, evento o tarea relacionado.
- Marca como leída desde la propia notificación o desde la bandeja completa.

### 3.5. Perfil

Desde el menú de usuario:

- Editar nombre y datos personales.
- Cambiar contraseña.
- Activar/desactivar 2FA.
- Cerrar sesión.

---

## 4. Gestión de clientes

Ruta: `Clientes` en sidebar (`/clientes`).

### 4.1. Cuándo dar de alta persona física vs. persona jurídica

- **Persona física**: cualquier particular (DNI, NIE, pasaporte). Incluye autónomos cuando actúan como particulares.
- **Persona jurídica**: empresas, sociedades, asociaciones (CIF/NIF empresarial).
- **Otros**: comunidades de propietarios, administraciones, colectivos.

Selecciona el tipo correcto al inicio del alta: el formulario adapta los campos obligatorios.

### 4.2. Datos mínimos

Persona física:
- Nombre y apellidos.
- Tipo y número de documento (DNI, NIE, NIF, CIF, pasaporte).
- Al menos un canal de contacto (teléfono o email).
- Dirección de notificaciones.

Persona jurídica:
- Razón social.
- CIF o NIF empresarial.
- Persona de contacto principal.
- Teléfono y email de la empresa.

### 4.3. Detección de duplicados

Cuando empiezas a teclear el documento, teléfono o email, el sistema te avisa si ya existe un cliente con datos coincidentes.

Tres tipos de aviso:

- **Duplicado exacto** (mismo DNI/NIF): no permite avanzar. Abre el cliente existente.
- **Duplicado posible** (mismo teléfono o email, o nombre similar): muestra una lista de candidatos. Decide si vincular al existente o crear uno nuevo (excepción justificada).
- **Sin coincidencias**: continúa con el alta normal.

Recomendación: ante la duda, abre el cliente existente. Crear duplicados ensucia los expedientes y los informes.

### 4.4. Edición de datos sensibles

- Cambiar el DNI/NIF queda registrado en auditoría.
- El cambio puede afectar a expedientes en curso. Avisa al abogado responsable antes de modificar.
- Los datos de protección de datos (fecha de entrega de cláusula informativa) son obligatorios para cumplir RGPD.

### 4.5. Ficha del cliente

Muestra:

- Datos identificativos.
- Direcciones (fiscal y notificaciones).
- Contactos asociados (familiares, representantes, etc.).
- Listado de expedientes vinculados.
- Notas internas.

Acciones rápidas:

- Crear expediente para este cliente.
- Añadir contacto.
- Editar.

---

## 5. Gestión de expedientes

Ruta: `Expedientes` en sidebar (`/expedientes`).

### 5.1. Alta de un expediente

1. Pulsa "Nuevo expediente".
2. Selecciona o crea el cliente principal.
3. Indica asunto, descripción y materia jurídica (Civil, Penal, Familia, Laboral, etc.).
4. Asigna responsable (abogado encargado).
5. Define prioridad y nivel de confidencialidad.
6. Guarda. El sistema asigna automáticamente un número correlativo (`AAAA/NNNN`).

Tiempo objetivo: alta completa en menos de 2 minutos.

### 5.2. Estados del expediente y cuándo cambiarlos

| Estado | Cuándo aplicarlo |
|---|---|
| Precliente | Primera consulta, sin encargo aceptado. |
| Pendiente documentación | Esperando que el cliente entregue documentos. |
| Abierto | Encargo aceptado, expediente operativo. |
| En trámite | Trabajo activo en curso. |
| Pendiente juzgado | Esperando resolución, señalamiento o respuesta. |
| Pendiente cliente | Esperando decisión o documentación del cliente. |
| Vista señalada | Hay fecha de juicio o vista. |
| Sentencia dictada | Sentencia recibida; pendiente decidir recurso. |
| En recurso | Procedimiento en fase de recurso. |
| En ejecución | Sentencia firme, fase de ejecución. |
| Cerrado | Asunto resuelto operativamente. |
| Archivado | Expediente conservado solo a efectos de archivo. |

Cambiar el estado dispara eventos internos (auditoría y, en algunos casos, recordatorios).

### 5.3. Asignación de responsable

- El responsable es el abogado principal del expediente.
- Solo el responsable, dirección o admin pueden modificar el expediente (un abogado no responsable no lo verá en su listado).
- Para reasignar, edita el expediente y cambia "Responsable".

### 5.4. Confidencialidad

Cuatro niveles:

- **Normal**: el rol decide acceso.
- **Confidencial**: requiere rol con permiso de acceso.
- **Muy confidencial**: requiere permiso `cases.viewSensitive`. Pensado para asuntos delicados (familia, laboral con menores, conflictos internos).
- **Especialmente protegido**: Art. 9 RGPD (datos de salud, ideología, religión, vida sexual, datos biométricos, antecedentes penales). El sistema impide automáticamente el envío de estos documentos al analizador de IA.

Marca el nivel correcto desde el alta. Cambiarlo después queda auditado y exige permiso explícito.

### 5.5. Archivado vs. cierre

- **Cerrado**: el asunto operativo terminó pero el expediente sigue siendo consultable.
- **Archivado**: bloquea ediciones. Solo dirección o admin pueden volver a abrirlo. El motivo del archivado queda registrado.

### 5.6. Ficha del expediente

Pestañas disponibles:

- **Resumen**: cliente, asunto, estado, responsable, materia, próximas fechas críticas, saldo.
- **Partes**: cliente, contrarios, procuradores, letrados, testigos, peritos.
- **Procedimiento**: juzgado, número de autos/diligencias/procedimiento, fecha de admisión, fecha de juicio, fecha de sentencia, recurso.
- **Documentos**: listado por tipo documental, con versionado.
- **Comunicaciones**: timeline cronológico con todas las interacciones.
- **Agenda**: eventos vinculados al expediente.
- **Tareas**: tareas pendientes y completadas.
- **Economía**: provisiones, pagos, gastos, facturas, saldo (solo si tu rol ve economía).
- **Historial**: auditoría visible (quién y cuándo modificó qué).

---

## 6. Documentos

Ruta: pestaña "Documentos" dentro de cada expediente.

### 6.1. Subida de un documento

1. Entra en la ficha del expediente.
2. Pestaña "Documentos".
3. Pulsa "Subir documento" o arrastra el archivo a la zona indicada.
4. Selecciona tipo documental: Identificación cliente, Hoja de encargo, Demanda, Contestación, Sentencia, Recurso, Comunicación, Factura, Justificante de pago, Apud acta, etc.
5. Indica estado (Borrador, Final, Firmado, Presentado, Recibido, Archivado).
6. Indica nivel de confidencialidad si difiere del expediente.
7. Guarda.

Formatos admitidos por defecto: PDF, JPG, PNG, WEBP, DOC, DOCX, XLS, XLSX, TXT, EML. Tamaño máximo: 50 MB.

### 6.2. Versionado

- Cada vez que subes una versión nueva del mismo documento, el sistema conserva las anteriores.
- La pestaña "Versiones" muestra el historial: quién subió, cuándo y nota de cambio.
- Las versiones antiguas siguen siendo descargables si tienes permiso.

### 6.3. Vista previa y descarga

- "Vista previa" muestra el documento dentro de Lex sin descargar.
- "Descargar" entrega el archivo. Cada descarga queda auditada con usuario, fecha e IP.
- Si tu rol no tiene permiso, las acciones aparecen deshabilitadas.

### 6.4. OCR (análisis IA opcional)

- El analizador de IA con Claude está integrado pero **desactivado por defecto** (`LEX_DOCUMENT_ANALYZER=null`).
- Se activará cuando dirección firme el contrato de encargo de tratamiento (DPA) con Anthropic.
- Cuando esté activo, el sistema procesará texto OCR en segundo plano para que la búsqueda global encuentre dentro de los documentos.
- Documentos marcados como "especialmente protegido" nunca se envían al analizador, aunque esté activo.
- Estados del OCR: Pendiente, Procesando, Completado, Error, Omitido.

### 6.5. Niveles de confidencialidad por documento

Un documento puede tener nivel propio (más restrictivo que el expediente). Útil para informes médicos, antecedentes penales, etc., dentro de un expediente de confidencialidad normal.

---

## 7. Comunicaciones

Ruta: pestaña "Comunicaciones" dentro del expediente.

### 7.1. Tipos

Llamada, Email, Reunión, WhatsApp, Burofax, Carta, Videollamada, Comparecencia, Nota interna, Otro.

### 7.2. Cómo registrar una comunicación

1. Pestaña "Comunicaciones" del expediente.
2. Pulsa "Registrar".
3. Selecciona tipo y dirección (entrante / saliente / interna).
4. Indica fecha y hora (por defecto el momento actual).
5. Selecciona contacto (cliente, contrario, juzgado…).
6. Asunto y resumen.
7. "Próxima acción": qué hay que hacer a continuación. Es la base del seguimiento.
8. Marca visibilidad (ver siguiente punto).
9. Adjunta documentos si procede.
10. Guarda.

### 7.3. Visibilidad

- **Interna**: solo personal del despacho con acceso al expediente.
- **Cliente**: incluye al cliente si en el futuro se activa portal externo.
- **Confidencial**: solo el creador, dirección y admin. Útil para conversaciones sensibles (estrategia procesal, decisiones internas).

Marca correctamente la visibilidad. Una comunicación marcada "confidencial" no aparecerá ni en informes ni en búsquedas para roles no autorizados.

### 7.4. Adjuntar documentos

- Solo se permiten adjuntar documentos del **mismo expediente** (frontera dura).
- Si necesitas referenciar un documento ajeno, hazlo desde notas o súbelo de nuevo al expediente correcto.

### 7.5. Crear tarea o evento desde una comunicación

Al guardar una comunicación con próxima acción, puedes crear directamente:

- Una tarea con responsable y fecha límite.
- Un evento de agenda (reunión, vista, plazo).

Esto evita olvidar el seguimiento.

### 7.6. Ventana de edición

- Una comunicación se puede editar durante 24 horas tras el registro (configurable por dirección).
- Pasada la ventana, solo dirección o admin pueden modificar.
- Toda edición queda auditada.

---

## 8. Agenda y tareas

### 8.1. Agenda (`/agenda`)

Vista central con todos los eventos del despacho:

- Vista mes / semana / día / agenda (lista).
- Filtros por responsable, expediente y tipo.
- Click en un evento → abre la ficha del expediente.

### 8.2. Crear evento

1. En la agenda, pulsa "Nuevo evento" (o haz click sobre la franja horaria).
2. Tipo: Juicio, Vista, Reunión, Llamada, Vencimiento, Plazo procesal, Recordatorio, Otro.
3. Título, descripción, lugar (físico o URL videollamada).
4. Inicio y fin.
5. Vincula expediente si procede.
6. Define política de recordatorios (ver 8.4).
7. Guarda.

Eventos automáticos: al fijar fecha de juicio en un procedimiento, el sistema crea evento y recordatorios.

### 8.3. Tareas (`/tareas`)

Bandeja con tus tareas asignadas, ordenadas por prioridad y fecha límite.

Crear tarea:

1. En la bandeja, pulsa "Nueva tarea" (o desde la pestaña "Tareas" del expediente).
2. Título y descripción.
3. Responsable (puede ser otro usuario).
4. Prioridad: Baja, Normal, Alta, Crítica.
5. Fecha límite.
6. Guarda.

Estados: Pendiente, En curso, Bloqueada, En revisión, Completada, Cancelada.

### 8.4. Recordatorios automáticos

Por defecto, el sistema genera notificaciones a los **30, 15, 7, 3, 1 días antes** y el mismo día del evento o tarea con fecha crítica.

- Configurable por evento (política a medida).
- Las notificaciones llegan a la campana del topbar.
- En el futuro podrán enviarse por email cuando dirección lo active.

### 8.5. Reasignación de tareas

- El responsable, dirección o admin pueden reasignar una tarea.
- Un abogado responsable de un expediente puede reasignar tareas dentro de ese expediente aunque no tenga el permiso global.
- La reasignación queda auditada.

---

## 9. Economía

Solo visible para roles con permiso financiero (admin, dirección, abogado responsable, contabilidad).

### 9.1. Provisiones

Anticipos solicitados al cliente:

1. Pestaña "Economía" del expediente → "Nueva provisión".
2. Importe solicitado, concepto y fecha.
3. Cuando el cliente paga, marca "Recibida" e introduce importe e fecha de cobro.
4. Adjunta justificante.

Estados: Solicitada, Parcialmente recibida, Recibida, Aplicada, Devuelta, Cancelada.

### 9.2. Pagos

Cobros del cliente (no necesariamente vinculados a una factura):

1. "Nuevo pago" en la pestaña Economía.
2. Importe, fecha, concepto, forma de pago.
3. Pagador (si difiere del cliente).
4. Asocia justificante.
5. Si corresponde a una factura emitida, vincula la factura.

### 9.3. Gastos

Para suplidos, tasas, procurador, perito, desplazamientos, etc.:

1. "Nuevo gasto" en la pestaña Economía.
2. Tipo de gasto, importe, fecha, concepto, beneficiario.
3. Adjunta factura o justificante si lo hay.

### 9.4. Facturación básica

Ruta: `/facturas` (sidebar, requiere `finance.view`).

Flujo:

1. **Borrador**: crea factura en blanco. Añade líneas (descripción, cantidad, precio, IVA, IRPF). El sistema calcula totales en tiempo real.
2. **Emitida**: cuando el documento es definitivo. Se asigna número correlativo `F2026/0001`, ya no se puede editar.
3. **Cobrada**: marcar al recibir el pago.
4. **Anulada**: solo admin/dirección. Genera registro de anulación; la numeración no se reutiliza.

Permisos:

- Crear borrador: contabilidad, dirección, admin.
- Emitir factura: contabilidad, dirección, admin (`finance.issueInvoice`).
- Anular factura: dirección, admin (`finance.cancelInvoice`).

### 9.5. Saldo del expediente

Calculado automáticamente a partir de provisiones recibidas, pagos, facturas y gastos. Siempre derivado, nunca introducido a mano. Visible en la pestaña Economía y en el resumen del expediente.

---

## 10. Búsqueda global

### 10.1. Ctrl+K en cualquier pantalla

- `Ctrl+K` (Windows/Linux) o `Cmd+K` (Mac) abre la búsqueda rápida.
- Escribe el término y los resultados aparecen al instante.
- Pulsa Enter en un resultado para abrirlo.

### 10.2. Búsqueda completa (`/buscar`)

Pantalla con filtros avanzados:

- Tipo de entidad: expedientes, clientes, contactos, juzgados, documentos, comunicaciones.
- Filtros por estado, materia, responsable, rango de fechas, juzgado, etiquetas.
- Resultados paginados.

### 10.3. Qué se puede buscar

- Número de expediente actual y antiguo (legacy).
- Nombre / apellidos / razón social del cliente.
- DNI, NIE, CIF.
- Nombre del contrario.
- Procurador, letrado contrario.
- Juzgado.
- Número de autos / diligencias / procedimiento.
- Teléfono, email.
- Texto OCR de los documentos (cuando el OCR esté activo).
- Etiquetas.

### 10.4. Permisos en la búsqueda

Los resultados ya vienen filtrados por lo que tu rol puede ver. No verás expedientes ajenos ni documentos confidenciales para los que no estés autorizado.

---

## 11. Informes (`/informes`)

Para dirección, admin y roles con permiso. Pestañas:

### 11.1. Expedientes

- Por estado: cuántos abiertos, en trámite, en recurso, archivados.
- Por abogado responsable.
- Por materia jurídica.
- Por periodo (fecha de apertura).

### 11.2. Agenda

- Próximos juicios y vistas.
- Plazos críticos próximos.
- Tareas vencidas.

### 11.3. Finanzas

- Provisiones pendientes.
- Pagos recibidos por periodo.
- Facturas emitidas.
- Saldos por expediente.

### 11.4. Filtros y exportación

- Cada informe permite ajustar fechas, materia y responsable.
- Los datos respetan los permisos del usuario logado.
- Exportación CSV pendiente para iteraciones futuras.

---

## 12. Importación de expedientes físicos

Ruta: `Importaciones` en sidebar (solo administrador).

### 12.1. Plantilla CSV

1. Genera la plantilla con `php artisan lex:export-import-template` o pídela al administrador.
2. La plantilla tiene 26 columnas (separador `;`): número antiguo de expediente, datos del cliente, asunto, fechas, juzgado, procurador, letrado contrario, observaciones.
3. Rellena fila a fila.

### 12.2. Procedimiento (resumen — detalle en `docs/migracion-expedientes-fisicos.md`)

1. Sube el CSV: el sistema **valida primero** sin crear nada.
2. Revisa los avisos:
   - Errores: filas que no se importarán hasta corregir.
   - Duplicados: clientes ya existentes (puedes decidir vincular o crear nuevo).
3. Si el resultado es correcto, pulsa "Ejecutar importación".
4. El sistema crea clientes y expedientes preservando el número antiguo en `legacy_number` para que las búsquedas históricas funcionen.

### 12.3. Estados de revisión migración

Cada expediente importado nace con estado de revisión:

- Pendiente de revisar.
- Revisado parcialmente.
- Revisado completo.
- Incidencia.
- Archivado.

Esto permite digitalizar progresivamente sin perder visibilidad de qué falta por cerrar.

---

## 13. Casos de uso paso a paso por rol

### 13.1. Admin

**Crear un nuevo usuario y asignarle rol:**

1. `Configuración > Usuarios`.
2. "Nuevo usuario".
3. Email, nombre, contraseña inicial.
4. Asigna rol (Abogado, Administrativo, etc.).
5. Guarda. El usuario podrá entrar y debería cambiar su contraseña en el primer acceso.

**Revisar la auditoría:**

1. `Configuración > Auditoría`.
2. Filtra por usuario, acción o fecha.
3. Ejemplos útiles: revisar quién descargó documentos confidenciales, quién emitió una factura, quién cambió permisos.

**Cambiar parámetros del sistema:**

- Editado por equipo técnico vía `.env` (no por interfaz). El admin puede pedir el cambio.

### 13.2. Dirección

**Vista del día:**

1. Dashboard: alertas accionables (próximos juicios, plazos, tareas vencidas, provisiones pendientes, expedientes sin movimiento).
2. `Informes`: foto global por estado, abogado, materia.
3. `Configuración > Auditoría`: revisar accesos a expedientes muy confidenciales.

**Auditar un caso sospechoso:**

1. Abre la ficha del expediente.
2. Pestaña "Historial": ver cambios.
3. `Configuración > Auditoría` filtrando por entidad: ver quién accedió.

### 13.3. Abogado

**Día típico:**

1. Entra al dashboard: revisa "Próximos eventos" y "Tareas pendientes".
2. `Agenda` → vista del día: prepara las vistas/reuniones.
3. Para cada expediente del día, abre la ficha:
   - Pestaña "Comunicaciones": registra llamadas y emails con cliente o juzgado.
   - Pestaña "Documentos": sube escritos y resoluciones recibidas.
   - Pestaña "Tareas": marca lo completado, crea seguimientos.
4. Si hay sentencia, actualiza fecha y resultado en la pestaña "Procedimiento".
5. Si hay nuevo plazo (recurso, ejecución), créalo en la agenda.
6. Cierra sesión al salir.

### 13.4. Administrativo

**Alta de cliente y primer expediente:**

1. `Clientes` → "Nuevo cliente". Comprueba duplicados y guarda.
2. Desde la ficha del cliente, "Crear expediente". Asigna abogado responsable.
3. Sube documentación inicial en la pestaña "Documentos" del expediente.
4. Programa cita inicial en la agenda.
5. Si hay provisión inicial, regístrala.

**Programar agenda:**

1. `Agenda` → "Nuevo evento" (vista, reunión, llamada).
2. Vincula al expediente.
3. Asigna responsable.
4. Configura recordatorios (por defecto 30/15/7/3/1 día antes).

### 13.5. Contabilidad

**Ciclo de facturación:**

1. `Facturas` → "Nueva factura".
2. Selecciona cliente y expediente.
3. Añade líneas con concepto, cantidad, precio, IVA, IRPF si procede.
4. Verifica totales calculados.
5. Guarda como borrador.
6. Cuando esté correcta, "Emitir": el sistema asigna número correlativo definitivo.
7. Cuando se cobre, "Marcar cobrada".

**Exportar al asesor:**

- Exportación CSV/Excel disponible en informes financieros (cuando se active).

### 13.6. Colaborador externo

- Solo ves los expedientes que dirección te haya asignado.
- Las acciones disponibles dependen de los permisos asignados (típicamente lectura + subida de documentos).
- Si no ves un expediente que crees que deberías ver, pide al abogado responsable que te asigne acceso.

---

## 14. Buenas prácticas

- **No subas datos reales en pruebas.** Usa el seeder demo si necesitas probar.
- **No compartas tu contraseña.** Cada acción queda auditada bajo tu usuario.
- **Cierra sesión al salir** del puesto, especialmente en zonas comunes.
- **Actualiza los plazos** en cuanto los conozcas. Los recordatorios automáticos solo funcionan con fechas correctas.
- **Marca correctamente la visibilidad** de comunicaciones y la confidencialidad de documentos.
- **Sube los documentos al expediente correcto desde el principio.** Mover documentos entre expedientes está restringido por trazabilidad.
- **Registra todo el contacto con el cliente** en "Comunicaciones": evita reconstruir conversaciones desde el correo o el móvil.
- **Cumple los plazos de revisión** de expedientes importados desde papel: el estado de migración te ayuda a saber qué queda por revisar.

---

## 15. Preguntas frecuentes (FAQ)

### "No veo un expediente que sé que existe"

Tu rol no tiene permiso o no estás asignado como responsable. Pide al abogado responsable o al admin que te incluya. Para expedientes muy confidenciales o especialmente protegidos, hace falta permiso explícito.

### "El OCR no se ejecuta sobre los documentos"

Es el comportamiento por defecto: el analizador con IA está desactivado (`LEX_DOCUMENT_ANALYZER=null`) hasta que dirección firme el DPA con Anthropic. Cuando se active, el OCR procesará en segundo plano. Los documentos especialmente protegidos seguirán sin enviarse a la IA.

### "No puedo descargar un documento"

Tres motivos posibles:

1. El documento es confidencial o muy confidencial y tu rol no lo cubre.
2. El expediente no está asignado a ti.
3. Tu rol es "solo lectura" sin permiso de descarga.

Pide al admin o al responsable del expediente revisar tus permisos.

### "¿Cómo cambio mi contraseña?"

`Configuración > Seguridad > Actualizar contraseña`. Necesitas la contraseña actual y la nueva (mínimo 12 caracteres recomendado).

### "¿Qué hace el sistema con mis datos personales?"

Los datos del personal del despacho se usan únicamente para autenticación y registro de actividad (auditoría). No se ceden a terceros. La política completa vive en `docs/seguridad-rgpd.md` y la guía operativa en `docs/guia-operativa-rgpd.md`.

### "El buscador no encuentra lo que escribo"

- Asegúrate de buscar por términos exactos o cercanos.
- La búsqueda dentro del texto de los documentos solo funciona cuando el OCR está activo.
- Si esperas un resultado y no aparece, puede ser un problema de permisos: los resultados se filtran por lo que tu rol puede ver.

### "He subido un documento al expediente equivocado"

1. Avisa al admin.
2. El admin puede eliminar el documento (queda auditado).
3. Vuelve a subirlo en el expediente correcto.

### "¿Por qué no puedo editar una comunicación de hace dos días?"

La ventana de edición es de 24 horas (configurable por dirección). Pasada esa ventana, solo dirección o admin pueden modificar para preservar la trazabilidad.

### "Tengo una incidencia o detecto un fallo"

Avisa al equipo técnico con: usuario, expediente afectado, hora aproximada, captura del error si es posible. El sistema registra logs internos que ayudan a diagnosticar.

---

## Anexo A — Atajos de teclado

| Atajo | Acción |
|---|---|
| `Ctrl+K` / `Cmd+K` | Abrir búsqueda global |
| `Esc` | Cerrar diálogo o panel lateral |
| `Tab` | Saltar al siguiente campo de formulario |
| `Enter` en formulario | Confirmar (si el cursor no está en un textarea) |

## Anexo B — Glosario rápido

- **Expediente**: caso o asunto del despacho. Núcleo de la aplicación.
- **Procedimiento**: trámite judicial concreto dentro de un expediente.
- **Parte**: persona o entidad implicada en el expediente (cliente, contrario, testigo, perito, procurador, letrado).
- **Provisión**: anticipo solicitado al cliente para gastos o suplidos.
- **Suplido**: gasto pagado por el despacho en nombre del cliente y luego repercutido.
- **Apud acta**: comparecencia ante el secretario judicial para otorgar representación.
- **Confidencialidad**: nivel de protección del expediente o documento.
- **Auditoría**: registro inmutable de quién hizo qué y cuándo.
- **OCR**: reconocimiento óptico de caracteres; permite buscar texto dentro de imágenes y PDFs escaneados.
- **DPA**: contrato de encargo de tratamiento (Art. 28 RGPD).

---

Para dudas operativas, contacta con dirección o con el administrador del sistema. Para cuestiones técnicas avanzadas, consulta `README.md` y `docs/despliegue.md`.
