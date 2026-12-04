import type { ComponentProps } from "react";

import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { cn } from "@/lib/utils";

type FormFieldProps = ComponentProps<"input"> & {
  label?: string;
  name: string;
  errors?: string[];
  hint?: string;
};

function FormField({
  label,
  name,
  errors,
  hint,
  className,
  id,
  ...props
}: FormFieldProps) {
  const inputId = id ?? name;
  const hasError = Boolean(errors?.length);

  return (
    <div className="grid gap-1.5">
      {label ? <Label htmlFor={inputId}>{label}</Label> : null}
      <Input
        id={inputId}
        name={name}
        aria-invalid={hasError}
        aria-describedby={
          hasError ? `${inputId}-error` : hint ? `${inputId}-hint` : undefined
        }
        className={cn(className)}
        {...props}
      />
      {hint && !hasError ? (
        <p id={`${inputId}-hint`} className="text-xs text-muted-foreground">
          {hint}
        </p>
      ) : null}
      {hasError ? (
        <p
          id={`${inputId}-error`}
          className="text-xs font-medium text-destructive"
        >
          {errors?.join(" ")}
        </p>
      ) : null}
    </div>
  );
}

export { FormField };
