# Migración de expedientes físicos

## Estado

Fase 9 implementada. Importador CSV operativo con `ImportProcessor`,
plantilla exportable vía artisan y jobs idempotentes.

## Procedimiento operativo

1. Generar plantilla CSV oficial:

   ```bash
   php artisan lex:export-import-template --path=plantilla.csv
   ```

   Cabecera con 26 columnas separadas por `;` (no por coma — las
   direcciones y observaciones contienen comas con frecuencia).

2. Rellenar la plantilla con datos del expediente físico. Mantener el
   `numero_antiguo` (se conserva en `cases.legacy_number`).

3. Subir el CSV en `Configuración → Importaciones` (solo admin) o vía
   `POST /importaciones`. El `ValidateImportJob` parsea con `fgetcsv`,
   normaliza valores, valida DNI/NIE/CIF y email y detecta duplicados
   contra `clients.document_number`.

4. Revisar el preview en `/importaciones/{id}`: filas válidas,
   inválidas y duplicados (warning `_warning_duplicate`). El operador
   decide si corrige el CSV y vuelve a subir o si fuerza la ejecución.

5. Pulsar **Ejecutar importación**. `ExecuteImportJob` crea Clients
   (`firstOrCreate` por DNI) y, si la plantilla es `clients_cases`,
   también `LegalCase` con `migration_review_status='data_imported'`.

6. Escanear documentos a 300 dpi (un PDF por documento lógico) y
   subirlos al expediente correspondiente desde la ficha. El OCR/IA
   se ejecuta asincrónicamente (Fase 4).

7. Marcar el expediente como `migration_review_status='reviewed'` cuando
   el equipo del despacho haya validado los datos importados.

## Idempotencia

- `validate()` usa `updateOrCreate` por `(import_id, row_number)`, así
  que re-ejecutar el job sobreescribe filas sin duplicar.
- `execute()` solo procesa filas con `status='valid'` y
  `created_entity_id IS NULL`, y usa `firstOrCreate` por DNI/NIF.
  Re-ejecutar el job NO duplica entidades.

## Objetivo

Permitir pasar progresivamente desde carpetas físicas y hojas de cálculo a expedientes digitales, evitando duplicados y manteniendo trazabilidad.

## Flujo previsto

1. Inventariar carpetas físicas.
2. Completar plantilla CSV/Excel.
3. Prevalidar datos.
4. Revisar errores y duplicados.
5. Importar clientes y expedientes mínimos.
6. Escanear documentos.
7. Cargar documentos en expediente correcto.
8. Ejecutar OCR si procede.
9. Revisar calidad.
10. Marcar estado de migración.

## Plantilla inicial

Columnas previstas:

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

## Reglas documentales

- Escanear a 300 dpi.
- Un PDF por documento lógico.
- Evitar nombres con datos excesivos si no son necesarios.
- Asociar cada documento al expediente correcto.
- Revisar legibilidad antes de archivar físicamente.

## Estados previstos

- `not_migrated`
- `data_imported`
- `documents_pending`
- `documents_imported`
- `review_pending`
- `reviewed`
- `incident`
