/**
 * Renderiza un importe monetario en EUR con formato es-ES.
 *
 * Recibe un string decimal del backend (formato "1234.50"). El frontend
 * NUNCA hace aritmética; sólo formatea para mostrar.
 */

const formatter = new Intl.NumberFormat('es-ES', {
    style: 'currency',
    currency: 'EUR',
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
});

type Props = {
    value: string | null | undefined;
    className?: string;
    /** Cuando el valor es nulo o vacío. Por defecto "—". */
    fallback?: string;
};

export function MoneyAmount({ value, className, fallback = '—' }: Props) {
    if (value === null || value === undefined || value === '') {
        return <span className={className}>{fallback}</span>;
    }

    const numeric = Number(value);

    if (Number.isNaN(numeric)) {
        // Devolvemos el string crudo si no es parseable (defensa contra
        // datos sucios). NO intentamos calcular nada.
        return <span className={className}>{value}</span>;
    }

    return <span className={className}>{formatter.format(numeric)}</span>;
}
