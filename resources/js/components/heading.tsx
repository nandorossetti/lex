export default function Heading({
    title,
    description,
    variant = 'default',
}: {
    title: string;
    description?: string;
    variant?: 'default' | 'small';
}) {
    // El wrapper de página gestiona el espacio (`flex-col gap-N`); el Heading
    // sólo aporta el espacio interno entre título y descripción.
    return (
        <header className={variant === 'small' ? '' : 'space-y-1'}>
            <h2
                className={
                    variant === 'small'
                        ? 'mb-0.5 text-base font-medium'
                        : 'text-xl font-semibold tracking-tight'
                }
            >
                {title}
            </h2>
            {description && (
                <p className="max-w-2xl text-sm text-muted-foreground">
                    {description}
                </p>
            )}
        </header>
    );
}
