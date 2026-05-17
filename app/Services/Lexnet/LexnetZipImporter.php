<?php

namespace App\Services\Lexnet;

use App\Enums\AuditAction;
use App\Enums\LexnetFileKind;
use App\Enums\LexnetMessageClass;
use App\Enums\LexnetNotificationStatus;
use App\Models\Court;
use App\Models\LexnetNotification;
use App\Models\LexnetNotificationFile;
use App\Models\User;
use App\Services\Security\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

/**
 * Importa un paquete ZIP descargado de LexNET (portal Justicia o
 * Abogacía) a la bandeja interna del despacho.
 *
 * El parser es deliberadamente tolerante: el formato real del descriptor
 * varía según versión de LexNET y jurisdicción. Buscamos rutas y nombres
 * de campos en distintas variantes (`<Identificador>`, `<id>`,
 * `<ClaseMensaje>`, `<Mensaje>/<Clase>`, etc.). Lo que no encaja en
 * columnas se conserva en `metadata.raw_descriptor` para análisis.
 *
 * Idempotencia: si ya existe una notificación con el mismo
 * `external_id`, devolvemos la existente y NO duplicamos archivos. Esto
 * permite reimportar el mismo ZIP sin efectos secundarios.
 */
class LexnetZipImporter
{
    /** Tamaño máximo del ZIP (40 MB). Coincide con el límite del portal. */
    public const MAX_ZIP_BYTES = 40 * 1024 * 1024;

    /** Tipos MIME aceptados para los archivos internos del paquete. */
    private const ALLOWED_INNER_MIMES = [
        'application/pdf',
        'application/xml',
        'text/xml',
        'image/jpeg',
        'image/png',
        'image/tiff',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'application/octet-stream',
        'text/plain',
    ];

    public function __construct(
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Resultado de la importación.
     *
     * @return array{notification: LexnetNotification, created: bool}
     */
    public function importUpload(UploadedFile $upload, User $user): array
    {
        if ($upload->getSize() > self::MAX_ZIP_BYTES) {
            throw new RuntimeException('El paquete LexNET supera el tamaño máximo permitido.');
        }

        $checksum = (string) hash_file('sha256', $upload->getRealPath());

        $existing = LexnetNotification::query()
            ->where('source_zip_checksum', $checksum)
            ->first();

        if ($existing !== null) {
            return ['notification' => $existing, 'created' => false];
        }

        $tmpDir = $this->extractZip($upload);

        try {
            $descriptorPath = $this->locateDescriptor($tmpDir);
            $descriptor = $descriptorPath !== null
                ? $this->parseDescriptor($descriptorPath)
                : $this->fallbackDescriptor($upload);

            $externalId = $descriptor['external_id'] ?: 'sha256:'.substr($checksum, 0, 24);

            $existingByExternal = LexnetNotification::query()
                ->where('external_id', $externalId)
                ->first();

            if ($existingByExternal !== null) {
                return ['notification' => $existingByExternal, 'created' => false];
            }

            $notification = DB::transaction(function () use ($descriptor, $externalId, $upload, $checksum, $user, $tmpDir, $descriptorPath) {
                $court = $this->matchCourt($descriptor);

                $notification = LexnetNotification::create([
                    'external_id' => $externalId,
                    'court_id' => $court?->id,
                    'message_class' => $descriptor['message_class']->value,
                    'subject' => $descriptor['subject'],
                    'court_name' => $descriptor['court_name'],
                    'court_code' => $descriptor['court_code'],
                    'court_city' => $descriptor['court_city'],
                    'procedure_number' => $descriptor['procedure_number'],
                    'procedure_type' => $descriptor['procedure_type'],
                    'nig' => $descriptor['nig'],
                    'jurisdiction' => $descriptor['jurisdiction'],
                    'issued_at' => $descriptor['issued_at'],
                    'received_at' => $descriptor['received_at'] ?? now(),
                    'status' => LexnetNotificationStatus::Pendiente->value,
                    'uploaded_by' => $user->getKey(),
                    'metadata' => [
                        'raw_descriptor' => $descriptor['raw'],
                        'raw_class' => $descriptor['raw_class'],
                    ],
                    'source_zip_filename' => $upload->getClientOriginalName(),
                    'source_zip_checksum' => $checksum,
                ]);

                $this->persistFiles($notification, $tmpDir, $descriptorPath);

                return $notification;
            });

            $this->audit->record(
                AuditAction::LexnetUploaded,
                $notification,
                [],
                $notification->only([
                    'external_id', 'message_class', 'court_name',
                    'procedure_number', 'subject',
                ]),
                ['files_count' => $notification->files()->count()],
                $user->getKey(),
            );

            return ['notification' => $notification, 'created' => true];
        } finally {
            $this->removeTmpDir($tmpDir);
        }
    }

    private function extractZip(UploadedFile $upload): string
    {
        $tmpDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'lexnet_'.Str::uuid()->toString();
        if (! mkdir($tmpDir, 0700, true) && ! is_dir($tmpDir)) {
            throw new RuntimeException('No se pudo crear el directorio temporal.');
        }

        $zip = new ZipArchive();
        $opened = $zip->open($upload->getRealPath());
        if ($opened !== true) {
            throw new RuntimeException('El paquete no es un ZIP válido.');
        }

        // Defensa frente a ZIP-slip: validamos cada nombre antes de extraer.
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            if ($name === '' || str_contains($name, '..') || str_starts_with($name, '/')) {
                $zip->close();
                throw new RuntimeException('El paquete contiene rutas no permitidas.');
            }
        }

        $zip->extractTo($tmpDir);
        $zip->close();

        return $tmpDir;
    }

    /**
     * Devuelve la ruta del descriptor XML si existe, o `null` si el
     * paquete no incluye ninguno. Los ZIPs nuevos del portal LexNET a
     * veces se descargan sin el descriptor (escritos sueltos sin
     * acuse), por lo que la importación debe seguir funcionando con
     * metadatos vacíos.
     */
    private function locateDescriptor(string $tmpDir): ?string
    {
        $candidates = [
            'DescriptorMensaje.xml',
            'descriptormensaje.xml',
            'Descriptor.xml',
            'descriptor.xml',
            'Mensaje.xml',
            'mensaje.xml',
        ];

        foreach ($candidates as $name) {
            $path = $tmpDir.DIRECTORY_SEPARATOR.$name;
            if (is_file($path)) {
                return $path;
            }
        }

        // Fallback: si hay un único .xml en la raíz, asumimos que es
        // el descriptor (algunos ZIPs lo renombran).
        $xmls = glob($tmpDir.DIRECTORY_SEPARATOR.'*.xml') ?: [];
        if (count($xmls) === 1) {
            return $xmls[0];
        }

        return null;
    }

    /**
     * Descriptor "vacío" para paquetes sin XML. Toma el nombre del
     * ZIP como asunto provisional y deja todos los campos
     * estructurados a null. El usuario los completa después editando
     * la notificación o vinculándola a un expediente.
     *
     * @return array{
     *   external_id: ?string,
     *   message_class: LexnetMessageClass,
     *   raw_class: ?string,
     *   subject: ?string,
     *   court_name: ?string,
     *   court_code: ?string,
     *   court_city: ?string,
     *   procedure_number: ?string,
     *   procedure_type: ?string,
     *   nig: ?string,
     *   jurisdiction: ?string,
     *   issued_at: ?\Carbon\CarbonImmutable,
     *   received_at: ?\Carbon\CarbonImmutable,
     *   raw: array<string, mixed>
     * }
     */
    private function fallbackDescriptor(UploadedFile $upload): array
    {
        return [
            'external_id' => null,
            'message_class' => LexnetMessageClass::Otros,
            'raw_class' => null,
            'subject' => pathinfo($upload->getClientOriginalName(), PATHINFO_FILENAME),
            'court_name' => null,
            'court_code' => null,
            'court_city' => null,
            'procedure_number' => null,
            'procedure_type' => null,
            'nig' => null,
            'jurisdiction' => null,
            'issued_at' => null,
            'received_at' => null,
            'raw' => ['_note' => 'sin descriptor XML en el ZIP'],
        ];
    }

    /**
     * @return array{
     *   external_id: ?string,
     *   message_class: LexnetMessageClass,
     *   raw_class: ?string,
     *   subject: ?string,
     *   court_name: ?string,
     *   court_code: ?string,
     *   court_city: ?string,
     *   procedure_number: ?string,
     *   procedure_type: ?string,
     *   nig: ?string,
     *   jurisdiction: ?string,
     *   issued_at: ?\Carbon\CarbonImmutable,
     *   received_at: ?\Carbon\CarbonImmutable,
     *   raw: array<string, mixed>
     * }
     */
    private function parseDescriptor(string $path): array
    {
        $contents = (string) file_get_contents($path);
        if ($contents === '') {
            throw new RuntimeException('El descriptor XML está vacío.');
        }

        // libxml_use_internal_errors evita que un descriptor malformado lance
        // warnings; capturamos los errores y los traducimos a una excepción.
        $previous = libxml_use_internal_errors(true);

        try {
            $xml = @simplexml_load_string($contents, SimpleXMLElement::class, LIBXML_NONET);
            if (! $xml instanceof SimpleXMLElement) {
                $errors = libxml_get_errors();
                libxml_clear_errors();
                $first = $errors[0]->message ?? 'desconocido';
                throw new RuntimeException('Descriptor XML inválido: '.trim($first));
            }
        } finally {
            libxml_use_internal_errors($previous);
        }

        $raw = $this->xmlToArray($xml);

        $rawClass = $this->pluckString($raw, [
            'ClaseMensaje', 'TipoMensaje', 'Tipo', 'Clase',
            'Mensaje.ClaseMensaje', 'Mensaje.Tipo',
        ]);

        return [
            'external_id' => $this->pluckString($raw, [
                'Identificador', 'IdMensaje', 'id', 'Id', 'Mensaje.Identificador', 'Mensaje.Id',
            ]),
            'message_class' => LexnetMessageClass::fromRaw($rawClass),
            'raw_class' => $rawClass,
            'subject' => $this->pluckString($raw, [
                'Asunto', 'Mensaje.Asunto', 'Descripcion', 'Mensaje.Descripcion',
            ]),
            'court_name' => $this->pluckString($raw, [
                'Organo.Descripcion', 'Organo.Nombre', 'OrganoOrigen.Descripcion',
                'OrganoOrigen.Nombre', 'OrganoOrigen', 'Organo',
            ]),
            'court_code' => $this->pluckString($raw, [
                'Organo.Codigo', 'OrganoOrigen.Codigo', 'CodigoOrgano',
            ]),
            'court_city' => $this->pluckString($raw, [
                'Organo.Sede', 'Organo.Localidad', 'OrganoOrigen.Sede',
            ]),
            'procedure_number' => $this->pluckString($raw, [
                'Procedimiento.NumProc', 'Procedimiento.Numero', 'NumProcedimiento',
                'NumProc', 'NumeroProcedimiento',
            ]),
            'procedure_type' => $this->pluckString($raw, [
                'Procedimiento.Tipo', 'TipoProcedimiento',
            ]),
            'nig' => $this->pluckString($raw, [
                'Procedimiento.NIG', 'NIG', 'Mensaje.NIG',
            ]),
            'jurisdiction' => $this->pluckString($raw, [
                'Procedimiento.Jurisdiccion', 'Jurisdiccion', 'Orden',
            ]),
            'issued_at' => $this->pluckDate($raw, [
                'FechaHora', 'Fecha', 'Mensaje.FechaHora', 'FechaEnvio',
            ]),
            'received_at' => $this->pluckDate($raw, [
                'FechaRecepcion', 'Mensaje.FechaRecepcion',
            ]),
            'raw' => $raw,
        ];
    }

    /**
     * Convierte un SimpleXMLElement a array asociativo recursivo. Nodos con
     * múltiples hijos del mismo nombre se preservan como listas.
     *
     * @return array<string, mixed>
     */
    private function xmlToArray(SimpleXMLElement $element): array
    {
        $result = [];

        foreach ($element->attributes() as $key => $value) {
            $result['@'.$key] = (string) $value;
        }

        foreach ($element->children() as $key => $child) {
            $value = $child->count() > 0
                ? $this->xmlToArray($child)
                : trim((string) $child);

            if (isset($result[$key])) {
                if (! is_array($result[$key]) || ! array_is_list($result[$key])) {
                    $result[$key] = [$result[$key]];
                }
                $result[$key][] = $value;
            } else {
                $result[$key] = $value;
            }
        }

        return $result;
    }

    /**
     * Lee un campo del array soportando rutas con punto: `Procedimiento.NIG`.
     *
     * @param  array<string, mixed>  $haystack
     * @param  array<int, string>  $paths
     */
    private function pluckString(array $haystack, array $paths): ?string
    {
        foreach ($paths as $path) {
            $value = $this->resolvePath($haystack, $path);
            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $haystack
     * @param  array<int, string>  $paths
     */
    private function pluckDate(array $haystack, array $paths): ?CarbonImmutable
    {
        $raw = $this->pluckString($haystack, $paths);
        if ($raw === null) {
            return null;
        }

        try {
            return CarbonImmutable::parse($raw);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $haystack
     */
    private function resolvePath(array $haystack, string $path): mixed
    {
        $segments = explode('.', $path);
        $current = $haystack;

        foreach ($segments as $segment) {
            if (! is_array($current) || ! array_key_exists($segment, $current)) {
                return null;
            }
            $current = $current[$segment];
        }

        return $current;
    }

    /**
     * Búsqueda heurística del juzgado en el catálogo interno por nombre y
     * ciudad. La tabla `courts` no almacena el código LexNET, así que el
     * `court_code` se conserva en `metadata` para reconciliaciones futuras
     * pero no participa en el match.
     *
     * @param  array<string, mixed>  $descriptor
     */
    private function matchCourt(array $descriptor): ?Court
    {
        $name = $descriptor['court_name'] ?? null;
        if ($name === null || $name === '') {
            return null;
        }

        $query = Court::query()->whereRaw('lower(name) = ?', [mb_strtolower($name)]);

        $city = $descriptor['court_city'] ?? null;
        if ($city !== null && $city !== '') {
            $query->whereRaw('lower(city) = ?', [mb_strtolower($city)]);
        }

        return $query->first();
    }

    private function persistFiles(LexnetNotification $notification, string $tmpDir, ?string $descriptorPath): void
    {
        $disk = Storage::disk('local_private');
        $year = now()->format('Y');
        $month = now()->format('m');
        $base = sprintf('lexnet/%s/%s/%d', $year, $month, $notification->id);

        $descriptorBasename = $descriptorPath !== null
            ? basename($descriptorPath)
            : '';

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($tmpDir, \FilesystemIterator::SKIP_DOTS),
        );

        foreach ($iterator as $fileInfo) {
            /** @var \SplFileInfo $fileInfo */
            if (! $fileInfo->isFile()) {
                continue;
            }

            $absolutePath = $fileInfo->getRealPath();
            if ($absolutePath === false) {
                continue;
            }

            $originalName = $fileInfo->getFilename();
            $kind = $this->classifyFile($originalName, $descriptorBasename);

            $mime = mime_content_type($absolutePath) ?: 'application/octet-stream';
            if (! in_array($mime, self::ALLOWED_INNER_MIMES, true)) {
                $mime = 'application/octet-stream';
            }

            $relative = $base.'/'.Str::uuid()->toString().'_'.$this->safeFilename($originalName);
            $disk->put($relative, file_get_contents($absolutePath) ?: '');

            LexnetNotificationFile::create([
                'lexnet_notification_id' => $notification->id,
                'kind' => $kind->value,
                'original_filename' => $originalName,
                'storage_disk' => 'local_private',
                'storage_path' => $relative,
                'mime_type' => $mime,
                'size_bytes' => $fileInfo->getSize(),
                'checksum' => (string) hash_file('sha256', $absolutePath),
                'metadata' => null,
            ]);
        }
    }

    private function classifyFile(string $name, string $descriptorBasename): LexnetFileKind
    {
        if ($name === $descriptorBasename) {
            return LexnetFileKind::Descriptor;
        }

        $lower = mb_strtolower($name);

        if (str_contains($lower, 'acuse')) {
            return LexnetFileKind::Acuse;
        }
        if (str_contains($lower, 'notificacion') || str_contains($lower, 'diligencia') || str_contains($lower, 'resolucion') || str_contains($lower, 'providencia')) {
            return LexnetFileKind::Escrito;
        }
        if (str_ends_with($lower, '.csig') || str_ends_with($lower, '.p7s') || str_contains($lower, 'firma')) {
            return LexnetFileKind::Firma;
        }
        if (str_ends_with($lower, '.xml')) {
            return LexnetFileKind::Otro;
        }

        return LexnetFileKind::Anexo;
    }

    private function safeFilename(string $name): string
    {
        $name = preg_replace('/[^A-Za-z0-9._-]/', '_', $name) ?? 'file';

        return Str::limit($name, 120, '');
    }

    private function removeTmpDir(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }

        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($items as $item) {
            /** @var \SplFileInfo $item */
            if ($item->isDir()) {
                @rmdir($item->getRealPath() ?: $item->getPathname());
            } else {
                @unlink($item->getRealPath() ?: $item->getPathname());
            }
        }

        @rmdir($dir);
    }
}
