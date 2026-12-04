"use client";

import { LoaderCircle } from "lucide-react";
import type { ComponentProps } from "react";
import { useFormStatus } from "react-dom";

import { Button } from "@/components/ui/button";

import { authSubmitClassName } from "@/lib/forms"

type SubmitButtonProps = ComponentProps<typeof Button> & {
  pendingLabel?: string;
};

function SubmitButton({
  children,
  pendingLabel = "Veuillez patienter…",
  disabled,
  ...props
}: SubmitButtonProps) {
  const { pending } = useFormStatus();

  return (
    <Button className="{ authSubmitClassName }" type="submit" disabled={disabled ?? pending} {...props}>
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
