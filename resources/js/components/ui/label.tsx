import * as LabelPrimitive from "@radix-ui/react-label"
import * as React from "react"

import { cn } from "@/lib/utils"

/**
 * Label con soporte de marca "obligatorio" accesible.
 *
 * `required` añade un asterisco visual (`aria-hidden`) más un texto
 * "(obligatorio)" sólo para lectores de pantalla. Sustituye el patrón
 * `<Label>Foo<span className="text-destructive">*</span></Label>` que
 * dependía sólo del color (rojo) — fallo WCAG 1.4.1 Use of Color (A) —
 * y no era anunciado por screen readers.
 *
 * Acuérdate de propagar `aria-required="true"` al input asociado.
 */
function Label({
  className,
  required = false,
  children,
  ...props
}: React.ComponentProps<typeof LabelPrimitive.Root> & {
  required?: boolean;
}) {
  return (
    <LabelPrimitive.Root
      data-slot="label"
      className={cn(
        "text-sm leading-none font-medium select-none group-data-[disabled=true]:pointer-events-none group-data-[disabled=true]:opacity-50 peer-disabled:cursor-not-allowed peer-disabled:opacity-50",
        className
      )}
      {...props}
    >
      {children}
      {required && (
        <>
          <span aria-hidden="true" className="ml-0.5 text-destructive">
            *
          </span>
          <span className="sr-only"> (obligatorio)</span>
        </>
      )}
    </LabelPrimitive.Root>
  )
}

export { Label }
