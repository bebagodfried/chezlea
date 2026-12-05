"use client";
import { Button } from "@/components/ui/button";
import { NativeSelect } from "@/components/ui/native-select";
import { cn } from "@/lib/utils";
export function Filters({
  options,
  value,
  onChange,
  label,
  className,
}: {
  options: string[];
  value: string;
  onChange: (value: string) => void;
  label: string;
  className?: string;
}) {
  return (
    <fieldset
      className={cn("flex min-w-0 flex-wrap gap-2 border-0 p-0", className)}
    >
      <legend className="sr-only">{label}</legend>
      <div className="lg:hidden">
        <NativeSelect
          aria-label={label}
          value={value}
          onChange={(event) => onChange(event.target.value)}
        >
          <option value="">Tous</option>
          {options.map((option) => (
            <option key={option} value={option}>
              {option.toUpperCase()}
            </option>
          ))}
        </NativeSelect>
      </div>
      {["", ...options].map((option) => (
        <Button
          key={option}
          type="button"
          variant={value === option ? "default" : "outline"}
          className={cn(
            "hidden h-9 rounded-full px-4 lg:inline-flex",
            value !== option && "bg-white",
          )}
          aria-pressed={value === option}
          onClick={() => onChange(option)}
        >
          {option ? option.toUpperCase() : "Tous"}
        </Button>
      ))}
    </fieldset>
  );
}
