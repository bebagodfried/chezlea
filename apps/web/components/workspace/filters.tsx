"use client";
import { Button } from "@/components/ui/button";
import { cn } from "@/lib/utils";
export function Filters({
  options,
  value,
  onChange,
  label,
}: {
  options: string[];
  value: string;
  onChange: (value: string) => void;
  label: string;
}) {
  return (
    <fieldset className="flex min-w-0 flex-wrap gap-2 border-0 p-0">
      <legend className="sr-only">{label}</legend>
      {["", ...options].map((option) => (
        <Button
          key={option}
          type="button"
          variant={value === option ? "default" : "outline"}
          className={cn(
            "h-9 rounded-full px-4",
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
