import { Link } from '@inertiajs/react';
import axios from 'axios';
import { AlertTriangle, ShieldAlert } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Spinner } from '@/components/ui/spinner';
import type {
    DuplicateCheckPayload,
    DuplicateCheckResponse,
} from '@/types/clients';

type Props = {
    payload: DuplicateCheckPayload;
    /** Excluye este cliente de los duplicados (modo edición). */
    excludeClientId?: number;
    debounceMs?: number;
};

const DEFAULT_DEBOUNCE = 400;

/**
 * Devuelve true si el payload tiene al menos una señal accionable.
 * Evitamos llamar al backend con todos los campos vacíos.
 */
function hasSignal(payload: DuplicateCheckPayload): boolean {
    return Object.values(payload).some(
        (v) => typeof v === 'string' && v.trim().length >= 2,
    );
}

function payloadKey(payload: DuplicateCheckPayload): string {
    return JSON.stringify({
        dt: payload.document_type ?? '',
        dn: payload.document_number ?? '',
        e: payload.email ?? '',
        p: payload.phone ?? '',
        n: payload.name ?? '',
        s: payload.surname ?? '',
        b: payload.business_name ?? '',
    });
}

/**
 * Aviso debounced de posibles duplicados al rellenar documento/email/teléfono.
 *
 * - Llama POST /clientes/comprobar-duplicado vía axios (Laravel/Inertia).
 * - axios envía la cookie XSRF-TOKEN como header X-XSRF-TOKEN automáticamente
 *   si `withCredentials` está activo.
 * - Renderiza:
 *    · banner destructivo si existe `exact` (mismo documento ya en BD).
 *    · banner de aviso si hay `similar` (hasta 3, ordenados por score).
 *    · null si no hay señal o todavía no se ha respondido.
 */
export function ClientDuplicateWarning({
    payload,
    excludeClientId,
    debounceMs = DEFAULT_DEBOUNCE,
}: Props) {
    const [state, setState] = useState<{
        key: string;
        result: DuplicateCheckResponse | null;
        loading: boolean;
    }>({ key: '', result: null, loading: false });
    const abortRef = useRef<AbortController | null>(null);

    const signal = hasSignal(payload);
    const key = signal ? payloadKey(payload) : '';

    useEffect(() => {
        if (!signal) {
            // Cancelar petición previa si todavía estaba en curso.
            abortRef.current?.abort();

            return;
        }

        const handle = window.setTimeout(() => {
            abortRef.current?.abort();
            const controller = new AbortController();
            abortRef.current = controller;
            setState((prev) => ({ ...prev, key, loading: true }));

            axios
                .post<DuplicateCheckResponse>(
                    '/clientes/comprobar-duplicado',
                    payload,
                    {
                        signal: controller.signal,
                        withCredentials: true,
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest',
                            Accept: 'application/json',
                        },
                    },
                )
                .then((response) => {
                    setState({
                        key,
                        result: response.data,
                        loading: false,
                    });
                })
                .catch((error: unknown) => {
                    // Aborts se ignoran; otros errores los silenciamos en UI
                    // (no es crítico mostrar fallos del check al usuario).
                    if (axios.isCancel(error)) {
                        return;
                    }

                    setState({ key, result: null, loading: false });
                });
        }, debounceMs);

        return () => {
            window.clearTimeout(handle);
        };
    }, [signal, key, payload, debounceMs]);

    if (!signal) {
        return null;
    }

    // Si la clave del request en vuelo no coincide con la actual, los datos están
    // obsoletos. Mostramos el estado de carga hasta que llegue la respuesta nueva.
    const stale = state.key !== key;

    if (stale || (state.loading && !state.result)) {
        return (
            <p className="flex items-center gap-2 text-xs text-muted-foreground">
                <Spinner className="size-3" />
                Comprobando posibles duplicados…
            </p>
        );
    }

    if (!state.result) {
        return null;
    }

    const exact =
        state.result.exact && state.result.exact.id !== excludeClientId
            ? state.result.exact
            : null;
    const similar = (state.result.similar ?? [])
        .filter((s) => s.id !== excludeClientId)
        .slice(0, 3);

    if (!exact && similar.length === 0) {
        return null;
    }

    return (
        <div className="space-y-2">
            {exact && (
                <Alert variant="destructive">
                    <ShieldAlert />
                    <AlertTitle>Cliente duplicado</AlertTitle>
                    <AlertDescription>
                        <p>
                            Ya existe un cliente activo con este documento:{' '}
                            <Link
                                href={`/clientes/${exact.id}`}
                                className="font-semibold underline"
                            >
                                {exact.display_name}
                            </Link>
                            {exact.document_number && (
                                <> ({exact.document_number})</>
                            )}
                            .
                        </p>
                    </AlertDescription>
                </Alert>
            )}

            {similar.length > 0 && (
                <Alert className="border-amber-500/40 bg-amber-50 text-amber-900 dark:bg-amber-950/40 dark:text-amber-100">
                    <AlertTriangle className="text-amber-600 dark:text-amber-400" />
                    <AlertTitle>Posibles duplicados</AlertTitle>
                    <AlertDescription>
                        <p className="mb-1">
                            Estos clientes podrían coincidir. Verifica antes de
                            crear uno nuevo.
                        </p>
                        <ul className="space-y-1">
                            {similar.map((s) => (
                                <li key={s.id}>
                                    <Link
                                        href={`/clientes/${s.id}`}
                                        className="font-medium underline"
                                    >
                                        {s.display_name}
                                    </Link>
                                    <span className="ml-2 text-xs text-amber-800/80 dark:text-amber-200/80">
                                        {s.reason} · score{' '}
                                        {(s.score * 100).toFixed(0)}%
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </AlertDescription>
                </Alert>
            )}
        </div>
    );
}
