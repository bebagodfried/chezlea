import { ChevronDown } from "lucide-react";
import type { ComponentProps } from "react";

import { Label } from "@/components/ui/label";
import { cn } from "@/lib/utils";

type SelectOption = {
  value: string;
  label: string;
};

type FormSelectProps = ComponentProps<"select"> & {
  label?: string;
  name: string;
  errors?: string[];
  hint?: string;
  options: SelectOption[];
};

function FormSelect({
  label,
  name,
  errors,
  hint,
  options,
  className,
  id,
  ...props
}: FormSelectProps) {
  const selectId = id ?? name;
  const hasError = Boolean(errors?.length);

  return (
    <div className="grid gap-1.5">
      {label ? <Label htmlFor={selectId}>{label}</Label> : null}
      <div className="relative">
        <select
          id={selectId}
          name={name}
          aria-invalid={hasError}
          aria-describedby={
            hasError
              ? `${selectId}-error`
              : hint
                ? `${selectId}-hint`
                : undefined
          }
          className={cn("w-full appearance-none pr-9", className)}
          {...props}
        >
          {options.map((option) => (
            <option key={option.value} value={option.value}>
              {option.label}
            </option>
          ))}
        </select>
        <ChevronDown className="pointer-events-none absolute top-1/2 right-3 size-4 -translate-y-1/2 text-muted-foreground" />
      </div>
      {hint && !hasError ? (
        <p id={`${selectId}-hint`} className="text-xs text-muted-foreground">
          {hint}
        </p>
      ) : null}
      {hasError ? (
        <p
          id={`${selectId}-error`}
          className="text-xs font-medium text-destructive"
        >
          {errors?.join(" ")}
        </p>
      ) : null}
    </div>
  );
}

export { FormSelect };
