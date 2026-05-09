# Guía operativa RGPD/LOPDGDD — ERP Lex

Esta guía traduce el marco legal aplicable a procedimientos concretos para el personal del despacho. Es complementaria a `docs/seguridad-rgpd.md` (que documenta los controles técnicos implementados en la aplicación) y se centra en **qué hacer** ante situaciones reales.

Versión: 1.0 · Fecha: 2026-05-09 · Responsable: dirección del despacho.

---

## 1. Marco normativo aplicable

Lex trata datos personales de clientes, terceros (contrarios, testigos, peritos), proveedores y personal del despacho. Las normas que aplican en España:

- **RGPD** — Reglamento (UE) 2016/679 del Parlamento Europeo y del Consejo, relativo a la protección de las personas físicas en lo que respecta al tratamiento de datos personales.
- **LOPDGDD** — Ley Orgánica 3/2018, de 5 de diciembre, de Protección de Datos Personales y garantía de los derechos digitales.
- **Ley 25/2009** — modifica diversas leyes para adaptación a la Directiva de Servicios; relevante para la profesión de la abogacía.
- **Estatuto General de la Abogacía** — Real Decreto 135/2021. Secreto profesional (Art. 21) y obligaciones deontológicas.
- **Código Deontológico** del Consejo General de la Abogacía Española.
- **Ley 10/2010** de prevención del blanqueo de capitales y financiación del terrorismo, en lo aplicable a despachos.

### 1.1. Roles en el tratamiento

| Rol | Quién |
|---|---|
| Responsable del tratamiento | El despacho (titular legal de la actividad). |
| Encargado del tratamiento | Anthropic (si analizador IA activo), proveedor de hosting, proveedor de backup externo, asesoría laboral/contable. |
| Delegado de Protección de Datos (DPO) | No obligatorio salvo umbrales del Art. 37 RGPD; recomendado con dedicación parcial si se manejan colectivos sensibles. |
| Interesado | Cliente, contrario, testigo, perito, cualquier persona física cuyos datos figuren en el expediente. |

---

## 2. Bases legales del tratamiento

| Categoría de datos | Base jurídica principal | Comentario |
|---|---|---|
| Datos del cliente (identificación, contacto, fiscal) | Art. 6.1.b RGPD — ejecución del contrato (encargo profesional) | El encargo aceptado es el contrato. |
| Datos económicos del cliente (provisiones, pagos, facturas) | Art. 6.1.b + obligación legal (Ley General Tributaria, normativa fiscal) | Conservación mínima 6 años (Código de Comercio, Ley 58/2003). |
| Datos del cliente Art. 9 (salud, ideología, etc.) si concurren en el asunto | Art. 9.2.f RGPD — defensa de pretensiones | Marcar expediente/documento como "especialmente protegido". |
| Datos de contrarios y terceros (Art. 14) | Art. 6.1.f RGPD — interés legítimo (defensa del cliente) | Información indirecta vía cliente cuando no sea desproporcionado. |
| Datos del personal del despacho | Relación laboral / mercantil | Tratamiento aparte; auditoría de actividad. |
| Auditoría de accesos | Art. 6.1.c (obligación legal — secreto profesional, trazabilidad) + Art. 6.1.f | Conservación 6 años configurada en `LEX_AUDIT_RETENTION_YEARS`. |
| Antecedentes penales | Art. 10 RGPD + Art. 10 LOPDGDD | Solo si imprescindible para el asunto; trazabilidad reforzada. |

---

## 3. Derechos de los interesados (ARCO + portabilidad + supresión)

### 3.1. Procedimiento de atención

- **Plazo legal**: 1 mes desde la recepción de la solicitud, ampliable a 2 meses motivadamente y comunicándolo al solicitante.
- **Identificación del solicitante**: exigir DNI/NIE u otro medio fehaciente. Si la petición llega por email no verificado, responder pidiendo la identificación antes de tramitar.
- **Responsable interno**: dirección del despacho (o DPO si existe).
- **Registro**: cada solicitud y su respuesta queda archivada al menos 6 años para acreditar cumplimiento ante AEPD.
- **Gratuidad**: la respuesta es gratuita salvo solicitud manifiestamente infundada o excesiva, en cuyo caso se puede cobrar tasa razonable o denegar motivadamente.

### 3.2. Derecho de acceso

**Procedimiento operativo:**

1. Verifica identidad del solicitante.
2. Localiza al cliente en Lex (`/clientes`).
3. Si es admin o dirección, exporta:
   - Datos del cliente (ficha completa).
   - Lista de expedientes vinculados.
   - Historial de comunicaciones registradas.
   - Documentos donde aparezca como interesado.
4. Filtra cualquier dato que afecte a terceros (contrarios) salvo que sea inevitable para el ejercicio del derecho.
5. Entrega por canal seguro (email cifrado, entrega presencial firmando recibí).

**Plantilla de respuesta**:

```
Estimado/a [nombre],

Acusamos recibo de su solicitud de acceso a datos personales con fecha [fecha].

En cumplimiento del artículo 15 del RGPD, le informamos de los datos personales suyos que tratamos:

- Datos identificativos: [extraer de Lex]
- Datos de contacto: [extraer]
- Expedientes profesionales en los que figura: [listado]
- Finalidad del tratamiento: prestación de servicios jurídicos profesionales en virtud del encargo aceptado.
- Conservación: durante la vigencia del encargo y, tras su finalización, por los plazos legales aplicables (Código de Comercio 6 años; secreto profesional indefinido).
- Destinatarios: ninguno salvo obligación legal o consentimiento expreso.
- Encargados de tratamiento: [hosting], [backup externo si aplica], [Anthropic si analizador IA activo].

Tiene derecho a rectificación, supresión, limitación, oposición y portabilidad, así como a presentar reclamación ante la Agencia Española de Protección de Datos (www.aepd.es).

Atentamente,
[Despacho]
```

### 3.3. Derecho de rectificación

1. Verifica identidad.
2. Comprueba qué dato debe rectificarse y si efectivamente es incorrecto.
3. Edita la ficha del cliente o del expediente en Lex.
4. La acción queda auditada automáticamente.
5. Comunica al interesado el cambio realizado.

### 3.4. Derecho de supresión ("derecho al olvido")

**No es absoluto.** En despachos jurídicos prevalecen frecuentemente:

- **Conservación obligatoria** por ejecución del contrato y obligaciones legales (6 años fiscales, plazos de prescripción civil/penal del asunto).
- **Defensa de pretensiones** (Art. 17.3.e RGPD): se puede mantener mientras exista riesgo de reclamación.
- **Secreto profesional**: la documentación del encargo se conserva indefinidamente para acreditar la actuación profesional.

**Procedimiento:**

1. Verifica identidad.
2. Evalúa si el plazo legal mínimo se ha cumplido.
3. Si procede la supresión: anonimiza el cliente (nombre → "Cliente eliminado", DNI → null) en lugar de borrar (preserva la integridad del expediente).
4. Si no procede, responde motivadamente.

**Plantilla de denegación motivada**:

```
Estimado/a [nombre],

Hemos analizado su solicitud de supresión recibida el [fecha].

Lamentamos comunicarle que, en aplicación del artículo 17.3.b y 17.3.e del RGPD, no podemos atenderla en su totalidad debido a:

1. Existe obligación legal de conservación durante [N] años por motivos fiscales (Ley 58/2003) y mercantiles (Código de Comercio).
2. La documentación es necesaria para la formulación, ejercicio o defensa de reclamaciones derivadas del encargo profesional.
3. El secreto profesional que asiste al despacho exige conservar acreditación de la actuación profesional realizada.

Una vez transcurrido el plazo legal, procederemos a la anonimización de los datos sin necesidad de nueva solicitud.

Mientras tanto, sus datos permanecen exclusivamente en nuestros sistemas internos con acceso restringido y no se ceden a terceros.

Atentamente,
[Despacho]
```

### 3.5. Derecho de limitación

Bloqueo del tratamiento sin borrar. Útil cuando hay disputa sobre la exactitud de los datos. En Lex se aplica marcando el cliente o expediente como "limitado" (campo a evaluar; mientras tanto, registrarlo en notas internas y restringir acceso).

### 3.6. Derecho de oposición

Cuando la base es interés legítimo (típico para datos de contrarios). El interesado puede oponerse y el despacho debe valorar si su interés legítimo prevalece (defensa del cliente).

### 3.7. Derecho de portabilidad

Aplica solo cuando la base es contrato o consentimiento. Para datos del cliente, entrega en formato CSV/JSON estructurado.

---

## 4. Brechas de seguridad (Art. 33-34 RGPD)

### 4.1. Detección

Eventos a vigilar:

- Acceso no autorizado a expedientes (revisar auditoría: `Configuración > Auditoría`).
- Pérdida de un dispositivo con sesión activa.
- Phishing exitoso → credenciales comprometidas.
- Ransomware o cifrado masivo del storage.
- Filtración accidental (email enviado al destinatario equivocado con datos personales).
- Volcado de base de datos en lugar inseguro.

### 4.2. Procedimiento de respuesta (72 horas)

| Plazo | Acción |
|---|---|
| 0-15 min | Detectar y alertar a dirección/admin. |
| 15-60 min | Contener: revocar sesiones, cambiar contraseñas afectadas, aislar el sistema si procede. |
| 1-4 h | Documentar el incidente (qué, cuándo, cómo, alcance, datos afectados). |
| 4-24 h | Evaluar riesgo para los interesados. |
| 24-72 h | Notificar a la AEPD (sede electrónica) si hay riesgo para derechos y libertades. |
| 24-72 h | Notificar a los interesados si el riesgo es alto. |
| Posterior | Plan correctivo, lecciones aprendidas, ADR si aplica. |

### 4.3. Plantilla notificación AEPD (campos mínimos)

```
1. Identificación del responsable del tratamiento
   - Razón social, NIF, dirección, email, teléfono.

2. Identificación del DPO (si existe)

3. Naturaleza del incidente
   - Fecha y hora estimada del incidente.
   - Fecha y hora de detección.
   - Tipo: confidencialidad / integridad / disponibilidad.
   - Causa probable: ataque externo, error humano, fallo técnico, etc.

4. Categorías y volumen de interesados afectados
   - Personas físicas afectadas (estimación).
   - Categorías: clientes, contrarios, terceros, personal.

5. Categorías y volumen de datos afectados
   - Identificativos, contacto, datos económicos, datos especiales (Art. 9), etc.

6. Consecuencias probables del incidente

7. Medidas adoptadas o propuestas
   - Contención inmediata.
   - Recuperación.
   - Comunicación a interesados.
   - Medidas para evitar repetición.

8. Información a interesados (si procede)
   - Cuándo, cómo, qué se comunica.
```

Sede electrónica: https://sedeagpd.gob.es/

### 4.4. Plantilla aviso a interesado (alto riesgo)

```
Estimado/a [nombre],

En cumplimiento del artículo 34 del RGPD le comunicamos que, con fecha [fecha], hemos detectado un incidente de seguridad que ha podido afectar a sus datos personales tratados por nuestro despacho.

Naturaleza del incidente: [breve descripción no técnica]

Datos potencialmente afectados: [categorías]

Consecuencias probables: [riesgos concretos]

Medidas adoptadas:
- [contención]
- [recuperación]
- [refuerzos preventivos]

Recomendaciones para usted:
- [cambiar contraseñas si procede]
- [vigilancia de movimientos sospechosos si datos económicos]
- [otras según el caso]

Para más información puede dirigirse a [contacto del despacho]. También tiene derecho a presentar reclamación ante la Agencia Española de Protección de Datos (www.aepd.es).

Atentamente,
[Despacho]
```

---

## 5. Retención de datos

| Tipo de información | Plazo de conservación | Justificación |
|---|---|---|
| Expedientes abiertos / en trámite / en recurso / en ejecución | Mientras dure el asunto | Ejecución del encargo. |
| Expedientes cerrados | Política del despacho (típicamente 5-10 años desde cierre) | Defensa de pretensiones, secreto profesional. |
| Expedientes archivados | 5-10 años según naturaleza | Plazos de prescripción civil/penal aplicables. |
| Documentación contable y fiscal | 6 años | Código de Comercio (Art. 30) y Ley General Tributaria (Art. 66). |
| Documentos especialmente protegidos (Art. 9) | Mínimo necesario para el asunto + plazo legal | Tratamiento reforzado, no se envía a IA. |
| Auditoría (`audit_logs`) | 6 años (configurable `LEX_AUDIT_RETENTION_YEARS`) | Trazabilidad ante reclamaciones y AEPD. Purga automática mensual mediante `PurgeOldAuditLogsJob`. |
| Backups locales cifrados | 30 días | Recuperación operativa ante incidentes. |
| Backups en frío (almacenamiento externo cifrado) | 6 años | Plazo fiscal y de defensa. |
| Datos de personal del despacho | Vigencia + 4 años tras baja | Plazo prescripción acciones laborales. |

Detalles técnicos en `docs/despliegue.md` (estrategia de backup) y en `docs/seguridad-rgpd.md` (controles).

---

## 6. Tratamiento de datos especialmente protegidos (Art. 9)

### 6.1. Categorías

- Datos de salud (informes médicos, partes hospitalarios).
- Origen racial o étnico.
- Opiniones políticas.
- Convicciones religiosas o filosóficas.
- Afiliación sindical.
- Datos genéticos y biométricos.
- Vida sexual u orientación sexual.

### 6.2. Procedimiento operativo

1. **Marca el documento como `especialmente_protegido`** desde la subida en Lex.
2. **Marca también el expediente** como `especialmente_protegido` si la totalidad del asunto encaja (ej.: expedientes de violencia de género, casos de incapacidad, asuntos de menores con datos de salud).
3. El sistema garantiza automáticamente:
   - El analizador IA **NO procesa** estos documentos (controlado por `LEX_DOCUMENT_ANALYZER_SKIP_LEVELS=especialmente_protegido`).
   - Solo roles con permiso `cases.viewSensitive` acceden.
   - Cada visualización y descarga queda auditada.
4. **No copies estos datos a Word/Excel sin protección**: trabaja siempre dentro de Lex.
5. **No envíes por email sin cifrar** documentos especialmente protegidos.

### 6.3. Antecedentes penales (Art. 10)

Tratamiento equivalente. Marcar como `especialmente_protegido` y restringir acceso solo a abogado responsable y dirección.

---

## 7. Encargados de tratamiento

Cada proveedor que acceda a datos personales requiere contrato Art. 28 RGPD (DPA).

### 7.1. Anthropic (analizador IA con Claude)

- **Estado actual**: pendiente firma legal por dirección.
- **Mientras tanto**: `LEX_DOCUMENT_ANALYZER=null` en producción → no se envía nada a Anthropic.
- **Alcance cuando se active**: solo OCR y extracción de metadatos no sensibles. Documentos `especialmente_protegido` siempre excluidos.
- **Plantilla email** para iniciar la firma del DPA: ver `docs/seguridad-rgpd.md`.

### 7.2. Hosting (TBD por dirección)

- Firmar DPA antes del despliegue productivo.
- Verificar ubicación geográfica (UE preferentemente; EEUU requiere garantías Art. 46-49).
- Cláusulas de cifrado en reposo y en tránsito.

### 7.3. Backup externo (cuando se contrate)

- Firmar DPA con el proveedor.
- Garantizar cifrado antes del envío (`age` ya implementado).
- Verificar borrado seguro al fin del contrato.

### 7.4. Asesoría laboral / contable

- DPA firmado.
- Limitar la información cedida a lo estrictamente necesario para nóminas, fiscalidad, etc.
- Canal de comunicación seguro.

---

## 8. Información al cliente (cláusula informativa)

### 8.1. Cuándo entregar

En el primer contacto efectivo (visita inicial, firma del encargo profesional).

### 8.2. Plantilla cláusula informativa

```
INFORMACIÓN BÁSICA SOBRE PROTECCIÓN DE DATOS

Responsable del tratamiento: [Despacho], [NIF], [dirección], [email contacto].

Finalidad: prestación de servicios jurídicos profesionales en virtud del encargo aceptado, incluyendo gestión de expedientes, contacto, facturación y obligaciones legales asociadas.

Legitimación: ejecución del contrato profesional (Art. 6.1.b RGPD); cumplimiento de obligaciones legales fiscales y mercantiles (Art. 6.1.c); en su caso, interés legítimo del despacho para la defensa de pretensiones (Art. 6.1.f).

Datos recabados: identificativos, de contacto, profesionales, económicos y, cuando el asunto lo requiera, datos especialmente protegidos (salud, ideología, etc.) bajo el amparo del Art. 9.2.f RGPD (formulación, ejercicio o defensa de reclamaciones).

Destinatarios: no se cederán datos a terceros salvo obligación legal o consentimiento expreso. Como encargados de tratamiento intervienen [hosting], [backup externo si aplica], [Anthropic si analizador IA activo].

Conservación: durante la vigencia del encargo y los plazos legales aplicables (Código de Comercio 6 años; secreto profesional indefinido).

Derechos: acceso, rectificación, supresión, limitación, oposición y portabilidad. Reclamaciones ante la Agencia Española de Protección de Datos (www.aepd.es).

He leído y acepto la presente información.

Fecha: ___/___/______           Firma:
```

### 8.3. Registro en Lex

Al dar de alta el cliente, completa el campo "Fecha de entrega de cláusula de protección de datos" (`data_protection_notice_delivered_at`). Sirve como acreditación.

---

## 9. Información a terceros (Art. 14 RGPD)

### 9.1. Casos típicos

- Contrarios y demandados en procedimientos.
- Testigos, peritos, terceros mencionados.
- Personas relacionadas con el cliente (cónyuge, familiares).

### 9.2. Procedimiento

1. **Información directa cuando sea posible y proporcionado**: en escritos procesales el contrario suele recibir la información por la propia vía judicial (efectos de notificación).
2. **Información indirecta vía cliente**: cuando el cliente es la fuente, exponer en la cláusula informativa que sus datos pueden cruzarse con terceros.
3. **Esfuerzo desproporcionado** (Art. 14.5.b): si informar individualmente al tercero es desproporcionado, documentar el motivo internamente. Útil cuando hay decenas o cientos de afectados.
4. **Política de privacidad pública** del despacho con información general accesible (web).

---

## 10. Procedimiento ante incidente — guía rápida

```
1. DETECTAR
   ├─ Aviso de usuario, alerta automática, anomalía en auditoría.
   └─ Confirmar el incidente.

2. CONTENER
   ├─ Revocar sesiones comprometidas.
   ├─ Cambiar contraseñas afectadas.
   ├─ Desconectar sistemas si infección activa.
   └─ Aislar dato afectado.

3. DOCUMENTAR
   ├─ Cronología.
   ├─ Datos y volumen.
   ├─ Causa raíz inicial.
   └─ Medidas tomadas.

4. EVALUAR RIESGO
   ├─ ¿Hay riesgo para derechos/libertades de personas?
   ├─ ¿Son datos especiales (Art. 9)?
   └─ ¿Volumen significativo?

5. NOTIFICAR (< 72h si procede)
   ├─ AEPD vía sede electrónica.
   └─ Interesados si alto riesgo.

6. RECUPERAR
   ├─ Restaurar desde backup si necesario (procedimiento docs/despliegue.md).
   └─ Verificar integridad.

7. POST-MORTEM
   ├─ Lecciones aprendidas.
   ├─ ADR si afecta a arquitectura.
   └─ Mejoras preventivas.
```

---

## 11. Registro de actividades de tratamiento (RAT) — plantilla mínima

Obligatorio (Art. 30 RGPD). Mantener actualizado.

### Tratamiento 1 — Gestión de expedientes y clientes

| Campo | Contenido |
|---|---|
| Finalidad | Prestación de servicios jurídicos. |
| Categorías de interesados | Clientes (personas físicas y jurídicas). |
| Categorías de datos | Identificativos, contacto, fiscales, profesionales, económicos. Datos Art. 9 cuando proceda. |
| Base legal | Art. 6.1.b (contrato), 6.1.c (obligación legal), 9.2.f (defensa de pretensiones). |
| Destinatarios | No previstos salvo obligación legal. |
| Encargados de tratamiento | Hosting, backup externo, Anthropic (si IA activa), asesoría. |
| Transferencias internacionales | Solo a través de encargados con garantías Art. 46-49 si procede. |
| Plazos de supresión | Vigencia + 6 años fiscales + plazos prescripción. |
| Medidas técnicas y organizativas | Cifrado en tránsito, control de acceso por roles, auditoría, backups cifrados. Detalle en `docs/seguridad-rgpd.md`. |

### Tratamiento 2 — Gestión económica (provisiones, pagos, facturas)

| Campo | Contenido |
|---|---|
| Finalidad | Cumplimiento del encargo y obligaciones fiscales. |
| Categorías de interesados | Clientes. |
| Categorías de datos | Identificativos, fiscales, económicos. |
| Base legal | 6.1.b + 6.1.c. |
| Conservación | 6 años (Código de Comercio). |

### Tratamiento 3 — Auditoría de actividad interna

| Campo | Contenido |
|---|---|
| Finalidad | Trazabilidad de accesos y acciones para cumplimiento del secreto profesional. |
| Categorías de interesados | Personal del despacho, indirectamente afectados (los datos accedidos). |
| Categorías de datos | Usuario, IP, user agent, acción, valores antes/después. |
| Base legal | 6.1.c (obligación legal) + 6.1.f (interés legítimo). |
| Conservación | 6 años (`LEX_AUDIT_RETENTION_YEARS`). |

### Tratamiento 4 — Gestión de personal del despacho

(Tratamiento aparte, fuera del alcance principal de Lex; se documenta para completitud.)

---

## 12. Checklist anual de revisión RGPD

Realizar al menos una vez al año, idealmente cada seis meses:

- [ ] Revisar listado de usuarios activos: ¿alguien ha causado baja sin desactivar cuenta?
- [ ] Revisar logs de auditoría: ¿accesos sospechosos, descargas masivas, exportaciones inusuales?
- [ ] Verificar backups: ¿el último restore de prueba fue exitoso? (Procedimiento en `docs/despliegue.md`.)
- [ ] Revisar DPA con encargados: ¿siguen vigentes? ¿hay encargados nuevos sin DPA?
- [ ] Revisar política de retención: ¿hay expedientes que ya superan plazo y deberían anonimizarse?
- [ ] Revisar matriz de roles y permisos: ¿sigue ajustada a la realidad operativa?
- [ ] Revisar formación del personal: ¿todos saben qué hacer ante una solicitud ARCO o brecha?
- [ ] Actualizar el RAT si han aparecido nuevos tratamientos.
- [ ] Revisar `docs/seguridad-rgpd.md` y `docs/guia-operativa-rgpd.md`: ¿reflejan la realidad?
- [ ] Comprobar `LEX_AUDIT_RETENTION_YEARS` y que la purga programada se está ejecutando.
- [ ] Revisar incidentes del año y lecciones aplicadas.

Documentar la revisión en acta firmada por dirección. Conservar 6 años como acreditación.

---

## Anexo — Contactos útiles

- **Agencia Española de Protección de Datos (AEPD)**: www.aepd.es · sede electrónica https://sedeagpd.gob.es/ · 901 100 099.
- **Consejo General de la Abogacía Española**: www.abogacia.es.
- **Colegio de Abogados local**: completar según despacho.
- **Soporte técnico interno** (Lex): [completar email/teléfono interno].

---

Esta guía debe revisarse al menos anualmente o ante cambios normativos relevantes. Última revisión: 2026-05-09.
