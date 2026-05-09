export default function Heading({
    title,
    description,
    variant = 'default',
}: {
    title: string;
    description?: string;
    variant?: 'default' | 'small' | 'editorial';
}) {
    return (
        <header
            className={
                variant === 'small'
                    ? ''
                    : variant === 'editorial'
                      ? 'mb-10 space-y-2'
                      : 'mb-8 space-y-1'
            }
        >
            <h2
                className={
                    variant === 'small'
                        ? 'mb-0.5 text-base font-medium'
                        : variant === 'editorial'
                          ? 'font-serif text-4xl leading-tight font-normal tracking-tight md:text-5xl'
                          : 'font-serif text-2xl leading-tight font-normal tracking-tight md:text-3xl'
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
