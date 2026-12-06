"use client";
import { useRouter } from "next/navigation";
import { type ReactNode, startTransition, useRef, useState } from "react";
import { mutateOperation, type Operation } from "@/app/actions/operations";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { createRequestKey } from "@/lib/request-key";
export function OperationForm({
  kind,
  children,
  label,
  onSuccess,
  onStart,
  onFailure,
}: {
  kind: Operation;
  children: ReactNode;
  label: string;
  onSuccess?: (id?: number, change?: string) => void;
  onStart?: () => void;
  onFailure?: () => void;
}) {
  const [pending, setPending] = useState(false);
  const [result, setResult] = useState<{ ok: boolean; message: string } | null>(
    null,
  );
  const request = useRef<{ signature: string; key: string } | null>(null);
  const submitting = useRef(false);
  const router = useRouter();
  return (
    <form
      className="grid gap-4"
      onSubmit={(event) => {
        event.preventDefault();
        if (submitting.current) return;
        const form = new FormData(event.currentTarget);
        submitting.current = true;
        try {
          onStart?.();
        } catch {
          // Printing is optional; it must not prevent the payment.
        }
        startTransition(async () => {
          setPending(true);
          setResult(null);
          try {
            const signature = JSON.stringify([...form.entries()]);
            if (request.current?.signature !== signature)
              request.current = { signature, key: createRequestKey() };
            form.set("cle_idempotence", request.current.key);
            const response = await mutateOperation(kind, form);
            setResult(response);
            if (response.ok) {
              request.current = null;
              onSuccess?.(response.id, response.change);
              router.refresh();
            } else {
              onFailure?.();
            }
          } catch {
            onFailure?.();
            setResult({
              ok: false,
              message:
                kind === "article" || kind === "table" || kind === "family"
                  ? "Connexion interrompue. Vérifiez la liste avant de réessayer."
                  : "Connexion interrompue. Réessayez avec les mêmes valeurs pour éviter un doublon.",
            });
          } finally {
            submitting.current = false;
            setPending(false);
          }
        });
      }}
    >
      <fieldset disabled={pending} className="grid min-w-0 gap-4">
        {children}
      </fieldset>
      {result && (
        <Alert
          variant={result.ok ? "success" : "error"}
          message={result.message}
        />
      )}
      <Button type="submit" disabled={pending}>
        {pending ? "Enregistrement…" : label}
      </Button>
    </form>
  );
}
