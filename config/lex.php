<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Configuración de dominio del ERP Lex
    |--------------------------------------------------------------------------
    |
    | Parámetros operativos no relacionados con servicios externos. Los valores
    | sensibles o dependientes de entorno (claves API, hosts) deben vivir en
    | `config/services.php` u otros ficheros estándar de Laravel.
    |
    */

    'audit' => [

        // Política de retención de `audit_logs` (LOPDGDD + secreto profesional).
        // Mínimo 6 años desde la creación. `PurgeOldAuditLogsJob` (programado
        // diariamente en routes/console.php) elimina filas más antiguas.
        'retention_years' => (int) env('LEX_AUDIT_RETENTION_YEARS', 6),

    ],

    'reminders' => [

        // Recordatorios por defecto (en días antes de la fecha base) cuando un
        // evento/tarea/procedimiento no declara `reminder_policy.days_before`.
        // 0 = el mismo día. CLAUDE.md sec. 6 (Fase 6).
        'default_days_before' => [30, 15, 7, 3, 1, 0],

    ],

    'documents' => [

        // Adaptador de análisis documental. 'claude' usa Anthropic Haiku 4.5
        // (ADR-0007); 'null' (default) hace no-op y no consume créditos. El
        // service container resuelve `DocumentAnalysisServiceInterface` según
        // este valor.
        'analyzer' => env('LEX_DOCUMENT_ANALYZER', 'null'),

        // Tamaño máximo aceptado en la subida (MB). Validado server-side
        // antes de aceptar el upload, y reflejado en cliente para mensajes.
        'max_size_mb' => (int) env('LEX_DOCUMENT_MAX_MB', 50),

        // Lista blanca de mimes admitidos en upload. Toda subida con mime
        // fuera de esta lista se rechaza. Si necesitas soportar un nuevo
        // tipo, añádelo aquí explícitamente y revisa que el analyzer pueda
        // tratarlo (o agrégalo a `analyzer_skip_mimes`).
        'allowed_mimes' => [
            'application/pdf',
            'image/jpeg',
            'image/png',
            'image/webp',
            'application/msword',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/vnd.ms-excel',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'text/plain',
            'message/rfc822',
        ],

        // Si el adaptador de análisis falla N veces, el job marca el
        // documento como `ocr_status = 'failed'` y deja de reintentar.
        'analyzer_max_retries' => 3,

        // Mimes que NO se mandan al analyzer. Útil para binarios opacos,
        // archivos encriptados o cualquier formato que reventaría el job.
        'analyzer_skip_mimes' => [
            'application/octet-stream',
        ],

        // Art. 9 RGPD / secreto profesional reforzado: niveles de
        // confidencialidad efectiva que NUNCA se envían a Anthropic, aunque
        // el adaptador `claude` esté activo. Por defecto solo se excluye
        // `especialmente_protegido`; configurable via env si dirección
        // decide endurecer.
        'analyzer_skip_levels' => array_filter(
            array_map('trim', explode(',', (string) env('LEX_DOCUMENT_ANALYZER_SKIP_LEVELS', 'especialmente_protegido'))),
        ),

    ],

    'invoices' => [

        // Serie de facturación. Aparece como prefijo en el correlativo
        // anual: "F2026/0001". Configurable por si dirección decide
        // separar líneas (e.g. "FA" honorarios, "FS" suplidos).
        'series' => env('LEX_INVOICE_SERIES', 'F'),

    ],

    'finance' => [

        // Tolerancia (en EUR) para que `received_amount` exceda al
        // `requested_amount` de una provisión sin disparar 422. Por
        // defecto 0: el cliente paga exactamente lo solicitado.
        'provision_overflow_tolerance' => (float) env('LEX_FINANCE_PROVISION_OVERFLOW', 0),

    ],

];
