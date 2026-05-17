<?php

namespace App\Services\Email;

use App\Models\EmailAccount;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;
use Webklex\PHPIMAP\Address;
use Webklex\PHPIMAP\Attachment;
use Webklex\PHPIMAP\Client;
use Webklex\PHPIMAP\ClientManager;
use Webklex\PHPIMAP\Folder;
use Webklex\PHPIMAP\Message;

/**
 * Adapter de webklex/php-imap (ADR-0018).
 *
 * Cada operación abre y cierra conexión: sin pool persistente. La
 * conexión usa SSL por defecto en puerto 993; los errores se traducen
 * a `RuntimeException` con mensaje útil para la UI (sin filtrar
 * información sensible del servidor).
 */
class WebklexImapClient implements MailboxClientInterface
{
    public function __construct(
        private readonly ClientManager $manager,
    ) {}

    public function testConnection(EmailAccount $account): int
    {
        $client = $this->makeClient($account);

        try {
            $client->connect();
            $folder = $this->openInbox($client);

            // Solo necesitamos saber si la conexión funciona y cuántos
            // mensajes hay. `count()` evita traer cuerpos.
            return (int) $folder->messages()->all()->count();
        } catch (Throwable $e) {
            throw new RuntimeException(
                'No se ha podido conectar al servidor IMAP: '.$e->getMessage(),
                0,
                $e,
            );
        } finally {
            $client->disconnect();
        }
    }

    public function fetchHeadersSince(EmailAccount $account, ?int $sinceUid, int $limit): array
    {
        $client = $this->makeClient($account);

        try {
            $client->connect();
            $folder = $this->openInbox($client);

            // Paso 1 — SEARCH bruto: solo pedimos UIDs. Esto no toca el
            // parser de mensajes y no puede romper por una fecha rara o
            // un Carbon::__get problemático.
            $searchQuery = $folder->messages()->softFail(true);

            // IMAP exige al menos un criterio en SEARCH; sin él el
            // servidor responde "BAD Missing search parameters".
            if ($sinceUid !== null) {
                // UIDs IMAP son monótonamente crecientes dentro de la
                // misma uidvalidity: pedimos los posteriores al último
                // visto.
                $searchQuery->whereUid(($sinceUid + 1).':*');
            } else {
                // Primer sync: ALL. Ordenamos y recortamos en PHP, así
                // no dependemos del comportamiento de fetch_order del
                // servidor (que puede ignorarlo).
                $searchQuery->whereAll();
            }

            $uids = $searchQuery->search();

            // `search()->validatedData()` devuelve a menudo `[[uid, ...]]`
            // (un nivel extra) según el servidor IMAP. `flatten()` deja
            // un array plano de UIDs sin importar la forma exacta.
            $allUids = collect($uids instanceof \Webklex\PHPIMAP\Support\Collection
                ? $uids->all()
                : (array) $uids)
                ->flatten()
                ->filter(fn ($v) => is_numeric($v))
                ->map(fn ($v) => (int) $v)
                ->unique()
                ->values();

            // El servidor devuelve TODOS los UIDs que cumplen el SEARCH;
            // recortamos por nuestra cuenta. En primer sync queremos los
            // más recientes (UIDs altos); en incremental, los primeros
            // posteriores al cursor.
            if ($sinceUid === null) {
                $uidList = $allUids->sortDesc()->take($limit)->values()->all();
            } else {
                $uidList = $allUids->sort()->take($limit)->values()->all();
            }

            Log::info('IMAP sync — UIDs candidatos', [
                'account_id' => $account->id,
                'since_uid' => $sinceUid,
                'limit' => $limit,
                'total_found' => $allUids->count(),
                'after_limit' => count($uidList),
                'sample_uids' => array_slice($uidList, 0, 10),
            ]);

            // Paso 2 — fetch por UID, uno a uno, con try/catch GLOBAL
            // (Throwable, no solo Exception). Esto cubre la
            // UnknownGetterException de Carbon que `Query::make()` no
            // captura y que rompía el sync entero. Un mensaje malo se
            // descarta con log; el resto entra normalmente.
            $headers = [];
            $skipped = 0;
            foreach ($uidList as $uid) {
                try {
                    $detailQuery = $folder->query()
                        ->setFetchOptions(\Webklex\PHPIMAP\IMAP::FT_PEEK)
                        ->setFetchBody(false)
                        ->softFail(true);

                    $message = $detailQuery->getMessageByUid((int) $uid);

                    if ($message === null) {
                        $skipped++;

                        continue;
                    }

                    $headers[] = $this->mapHeader($message, null);
                } catch (Throwable $messageError) {
                    $skipped++;
                    Log::warning('IMAP: mensaje saltado al mapear headers', [
                        'account_id' => $account->id,
                        'uid' => $uid,
                        'class' => $messageError::class,
                        'error' => mb_substr($messageError->getMessage(), 0, 200),
                    ]);
                }
            }

            Log::info('IMAP sync — resultado fetch', [
                'account_id' => $account->id,
                'requested' => count($uidList),
                'mapped' => count($headers),
                'skipped' => $skipped,
            ]);

            return $headers;
        } catch (Throwable $e) {
            throw new RuntimeException(
                'Error al sincronizar IMAP: '.$e->getMessage(),
                0,
                $e,
            );
        } finally {
            $client->disconnect();
        }
    }

    public function markSeen(EmailAccount $account, int $uid, bool $seen): void
    {
        $client = $this->makeClient($account);

        try {
            $client->connect();
            // SELECT INBOX explícito: sin él el servidor responde
            // "BAD No mailbox selected" al ejecutar STORE.
            // `getFolderByPath` no envía SELECT por sí mismo.
            $client->getConnection()->selectFolder('INBOX');

            // STORE directo por UID. Evita el parser de Header que
            // rompía con "no headers found" en algunos mensajes.
            $client->getConnection()->store(
                flags: ['Seen'],
                from: $uid,
                to: $uid,
                mode: $seen ? '+' : '-',
                silent: true,
                uid: \Webklex\PHPIMAP\IMAP::ST_UID,
            );
        } catch (Throwable $e) {
            throw new RuntimeException(
                'Error IMAP al cambiar flag Seen: '.$e->getMessage(),
                0,
                $e,
            );
        } finally {
            $client->disconnect();
        }
    }

    public function deleteMessage(EmailAccount $account, int $uid): void
    {
        $client = $this->makeClient($account);

        try {
            $client->connect();
            $client->getConnection()->selectFolder('INBOX');

            // Marca \Deleted y expulga. Tampoco usamos `getMessageByUid`
            // — el parser de webklex puede fallar y abortar borrados
            // perfectamente válidos.
            $client->getConnection()->store(
                flags: ['Deleted'],
                from: $uid,
                to: $uid,
                mode: '+',
                silent: true,
                uid: \Webklex\PHPIMAP\IMAP::ST_UID,
            );
            $client->getConnection()->expunge();
        } catch (Throwable $e) {
            throw new RuntimeException(
                'Error IMAP al borrar el mensaje: '.$e->getMessage(),
                0,
                $e,
            );
        } finally {
            $client->disconnect();
        }
    }

    public function fetchMessageBody(EmailAccount $account, int $uid): array
    {
        $client = $this->makeClient($account);

        try {
            $client->connect();
            $folder = $this->openInbox($client);

            $message = $folder->query()
                ->setFetchOptions(\Webklex\PHPIMAP\IMAP::FT_PEEK)
                ->setFetchBody(true)
                ->softFail(true)
                ->getMessageByUid($uid);

            if ($message === null) {
                throw new RuntimeException('El mensaje no existe en INBOX (UID '.$uid.').');
            }

            return [
                'text' => $message->getTextBody() ?: null,
                'html' => $message->getHTMLBody() ?: null,
            ];
        } catch (Throwable $e) {
            throw new RuntimeException(
                'Error al descargar el cuerpo IMAP: '.$e->getMessage(),
                0,
                $e,
            );
        } finally {
            $client->disconnect();
        }
    }

    public function fetchMessageDetails(EmailAccount $account, int $uid): MailboxMessageDetails
    {
        $client = $this->makeClient($account);

        try {
            $client->connect();
            $folder = $this->openInbox($client);

            $message = $folder->query()
                ->setFetchOptions(\Webklex\PHPIMAP\IMAP::FT_PEEK)
                ->setFetchBody(true)
                ->getMessageByUid($uid);

            if ($message === null) {
                throw new RuntimeException('El mensaje no existe en INBOX (UID '.$uid.').');
            }

            $bodyText = $message->getTextBody() ?: null;
            $bodyHtml = $message->getHTMLBody() ?: null;

            $attachments = [];
            foreach ($message->getAttachments() as $att) {
                /** @var Attachment $att */
                $contentId = $att->getContentId();
                $mime = (string) ($att->getMimeType() ?: 'application/octet-stream');
                $disposition = (string) ($att->getDisposition() ?? '');

                // Una parte se considera inline si:
                //  - Content-Disposition es 'inline', o
                //  - tiene Content-ID (típico de imágenes embebidas en
                //    HTML referenciadas con cid:), o
                //  - es una imagen sin filename "real" (algunos
                //    clientes envían el logo como image/png sin
                //    Content-Disposition; igualmente forma parte del
                //    cuerpo, no es un adjunto del usuario).
                $isInline = $disposition === 'inline'
                    || ($contentId !== null && $contentId !== '')
                    || (str_starts_with($mime, 'image/') && $disposition === '');

                $attachments[] = new MailboxAttachment(
                    filename: (string) ($att->getName() ?: 'attachment.bin'),
                    mimeType: $mime,
                    sizeBytes: (int) $att->getSize(),
                    contentId: $contentId,
                    isInline: $isInline,
                    content: (string) $att->getContent(),
                );
            }

            return new MailboxMessageDetails(
                bodyText: $bodyText,
                bodyHtml: $bodyHtml,
                attachments: $attachments,
            );
        } catch (Throwable $e) {
            throw new RuntimeException(
                'Error al descargar el mensaje IMAP: '.$e->getMessage(),
                0,
                $e,
            );
        } finally {
            $client->disconnect();
        }
    }

    private function makeClient(EmailAccount $account): Client
    {
        $encryption = match ($account->imap_encryption?->value ?? 'ssl') {
            'tls' => 'tls',
            'none' => false,
            default => 'ssl',
        };

        return $this->manager->make([
            'host' => $account->imap_host,
            'port' => $account->imap_port,
            'encryption' => $encryption,
            'validate_cert' => true,
            'username' => $account->imap_username,
            'password' => $account->readDecryptedImapPassword(),
            'protocol' => 'imap',
            'authentication' => null,
            'timeout' => 30,
            // ClientManager hace `array_merge` (NO recursivo) entre los
            // defaults del paquete y este array, así que `options` se
            // reemplaza entero. Hay que enviar la lista completa o se
            // pierden delimiter, fetch, sequence, common_folders, etc.
            'options' => [
                'delimiter' => '/',
                'fetch' => \Webklex\PHPIMAP\IMAP::FT_PEEK,
                'sequence' => \Webklex\PHPIMAP\IMAP::ST_UID,
                'fetch_body' => true,
                'fetch_flags' => true,

                // Si un mensaje individual revienta al parsear (charset
                // exótico, fecha no estándar, header malformado),
                // webklex lo deja fuera de la colección en vez de
                // abortar todo el SEARCH/FETCH.
                'soft_fail' => true,

                // Activamos el parser nativo si está disponible.
                'rfc822' => true,
                'debug' => false,
                'unescaped_search_dates' => false,
                'uid_cache' => true,

                // Si la fecha del header es no parseable (Aqua Mail,
                // PHPMailer antiguos, locales raros), webklex usa este
                // valor en vez de lanzar InvalidMessageDateException.
                'fallback_date' => '01.01.1970 00:00:00',

                'boundary' => '/boundary=(.*?(?=;)|(.*))/i',
                'message_key' => 'list',
                'fetch_order' => 'asc',
                'dispositions' => ['attachment', 'inline'],
                'common_folders' => [
                    'root' => 'INBOX',
                    'junk' => 'INBOX/Junk',
                    'draft' => 'INBOX/Drafts',
                    'sent' => 'INBOX/Sent',
                    'trash' => 'INBOX/Trash',
                ],
                'open' => [],
            ],
        ]);
    }

    private function openInbox(Client $client): Folder
    {
        $folder = $client->getFolderByPath('INBOX');
        if ($folder === null) {
            throw new RuntimeException('La cuenta no expone una carpeta INBOX.');
        }

        return $folder;
    }

    private function mapHeader(Message $message, ?int $uidValidity): MailboxHeader
    {
        $from = $this->firstAddress($message->getFrom());
        $to = $this->mapAddresses($message->getTo());
        $cc = $this->mapAddresses($message->getCc());

        $sentAt = $this->dateAttribute($message);
        // El servidor IMAP no expone fecha de recepción del MTA aquí —
        // usamos la del header como aproximación.
        $receivedAt = $sentAt;

        $textBody = (string) ($message->getTextBody() ?: '');
        $preview = $textBody !== ''
            ? mb_substr(preg_replace('/\s+/u', ' ', $textBody) ?? '', 0, 280)
            : null;

        $rawHeaders = [];
        try {
            $rawHeaders = $message->getHeader()?->getAttributes() ?? [];
        } catch (Throwable) {
            // ignoramos: el header en algunos mensajes no es serializable.
        }

        // Flag `\Seen` ausente → el mensaje está sin leer en el
        // servidor. Comprobamos vía FlagCollection (insensible a
        // mayúsculas / prefijo `\`).
        $isUnread = true;
        try {
            $flagValues = $message->getFlags()?->all() ?? [];
            foreach ($flagValues as $flag) {
                $name = is_object($flag) && method_exists($flag, '__toString')
                    ? (string) $flag
                    : (is_scalar($flag) ? (string) $flag : '');
                if ($name !== '' && stripos($name, 'seen') !== false) {
                    $isUnread = false;

                    break;
                }
            }
        } catch (Throwable) {
            // si flags no son accesibles, asumimos no leído (peor
            // caso: el usuario ve el email en negrita aunque ya lo
            // leyó en remoto).
        }

        return new MailboxHeader(
            uid: (int) $message->getUid(),
            uidValidity: $uidValidity,
            messageIdHeader: $message->getMessageId()?->first(),
            subject: $message->getSubject()?->first(),
            fromEmail: $from['email'] ?? null,
            fromName: $from['name'] ?? null,
            to: $to,
            cc: $cc,
            sentAt: $sentAt,
            receivedAt: $receivedAt,
            bodyPreview: $preview,
            attachmentsCount: (int) $message->getAttachments()->count(),
            isUnread: $isUnread,
            rawHeaders: $this->scalarizeHeaders($rawHeaders),
        );
    }

    /**
     * @return ?array{name: ?string, email: string}
     */
    private function firstAddress($collection): ?array
    {
        if ($collection === null) {
            return null;
        }
        $first = $collection->first();
        if (! $first instanceof Address) {
            return null;
        }

        return [
            'name' => $first->personal !== '' ? $first->personal : null,
            'email' => $first->mail,
        ];
    }

    /**
     * @return list<array{name: ?string, email: string}>
     */
    private function mapAddresses($collection): array
    {
        if ($collection === null) {
            return [];
        }

        $out = [];
        foreach ($collection as $addr) {
            if (! $addr instanceof Address) {
                continue;
            }
            $out[] = [
                'name' => $addr->personal !== '' ? $addr->personal : null,
                'email' => $addr->mail,
            ];
        }

        return $out;
    }

    private function toCarbon($value): ?CarbonImmutable
    {
        if ($value === null) {
            return null;
        }
        try {
            if ($value instanceof \DateTimeInterface) {
                return CarbonImmutable::instance($value);
            }

            return CarbonImmutable::parse((string) $value);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Extrae la fecha del mensaje aceptando las distintas formas que
     * webklex devuelve: Attribute con Carbon, Attribute con string, o
     * string suelto. Si el header no es parseable, devolvemos null sin
     * romper el sync.
     */
    private function dateAttribute(Message $message): ?CarbonImmutable
    {
        try {
            $attr = $message->getDate();
            if ($attr === null) {
                return null;
            }

            // toDate() resuelve a Carbon o lanza excepción.
            return CarbonImmutable::instance($attr->toDate());
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $headers
     * @return array<string, mixed>
     */
    private function scalarizeHeaders(array $headers): array
    {
        $out = [];
        foreach ($headers as $key => $value) {
            $out[(string) $key] = is_object($value) ? (string) $value : $value;
        }

        return $out;
    }
}
