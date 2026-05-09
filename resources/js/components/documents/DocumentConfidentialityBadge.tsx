/**
 * Confidencialidad de un documento.
 *
 * Reutilizamos el `ConfidentialityBadge` del módulo cases — la enumeración
 * `ConfidentialityLevel` y los colores asociados son idénticos. Si en el
 * futuro se quisiera diferenciar visualmente "documento" vs "expediente",
 * este wrapper es el sitio donde divergir.
 */
export {
    CONFIDENTIALITY_LABELS,
    ConfidentialityBadge as DocumentConfidentialityBadge,
} from '@/components/cases/ConfidentialityBadge';
