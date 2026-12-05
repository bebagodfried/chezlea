"use client";

import { LoaderCircle } from "lucide-react";
import type { ComponentProps } from "react";
import { useFormStatus } from "react-dom";

import { Button } from "@/components/ui/button";

import { cn } from "@/lib/utils";

type SubmitButtonProps = ComponentProps<typeof Button> & {
  pendingLabel?: string;
};

function SubmitButton({
  children,
  pendingLabel = "Veuillez patienter…",
  disabled,
  className,
  ...props
}: SubmitButtonProps) {
  const { pending } = useFormStatus();

  return (
    <Button
      className={cn("h-9", className)}
      type="submit"
      disabled={disabled || pending}
      {...props}
    >
      {pending ? (
        <>
          <LoaderCircle className="animate-spin" />
          {pendingLabel}
        </>
      ) : (
        children
      )}
    </Button>
  );
}

export { SubmitButton };
