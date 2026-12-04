import { CircleAlert, CircleCheck, Info } from "lucide-react";
import type { ComponentProps } from "react";

import { cn } from "@/lib/utils";

const variants = {
  error: {
    className: "border-destructive/30 bg-destructive/5 text-destructive",
    icon: CircleAlert,
  },
  info: {
    className: "border-border bg-muted/50 text-foreground",
    icon: Info,
  },
  success: {
    className:
      "border-emerald-500/30 bg-emerald-500/5 text-emerald-700 dark:text-emerald-300",
    icon: CircleCheck,
  },
} as const;

type AlertProps = ComponentProps<"div"> & {
  variant?: keyof typeof variants;
  message?: string | null;
};

function Alert({
  className,
  variant = "info",
  message,
  children,
  ...props
}: AlertProps) {
  const { className: variantClassName, icon: Icon } = variants[variant];

  return (
    <div
      data-slot="alert"
      role={variant === "error" ? "alert" : "status"}
      className={cn(
        "flex items-start gap-2 rounded-lg border px-3 py-2 text-sm leading-relaxed",
        variantClassName,
        className,
      )}
      {...props}
    >
      <Icon className="mt-0.5 size-4 shrink-0" />
      <div>{message ?? children}</div>
    </div>
  );
}

export { Alert };
