"use client";

import { LogOut, Mail, RefreshCw } from "lucide-react";
import { useActionState } from "react";

import {
  confirmEmailVerificationAction,
  logoutAction,
  requestEmailVerificationAction,
} from "@/app/actions/auth";
import { FormField } from "@/components/form-field";
import { SubmitButton } from "@/components/submit-button";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { initialActionState } from "@/lib/forms";
import type { ActionState } from "@/lib/types";

type VerifyEmailFormProps = {
  otpSent: boolean;
};

function VerifyEmailForm({ otpSent }: VerifyEmailFormProps) {
  const [sendState, sendAction] = useActionState<ActionState, FormData>(
    requestEmailVerificationAction,
    initialActionState,
  );
  const [confirmState, confirmAction] = useActionState<ActionState, FormData>(
    confirmEmailVerificationAction,
    initialActionState,
  );
  const codeWasSent = otpSent || sendState.ok;

  return (
    <div className="grid gap-5">
      <div className="grid gap-1.5">
        <span className="grid size-10 place-items-center rounded-lg bg-muted">
          <Mail className="size-5" />
        </span>
        <h1 className="mt-2 text-xl font-semibold tracking-tight">
          Vérifiez votre adresse e-mail
        </h1>
        <p className="text-sm text-muted-foreground">
          Confirmez votre adresse e-mail pour accéder au tableau de bord. Nous
          enverrons un code à 6 chiffres à votre boîte de réception.
        </p>
      </div>

      {codeWasSent ? (
        <Alert
          variant="success"
          message={
            sendState.message ??
            "Un code de vérification a été envoyé à votre adresse e-mail."
          }
        />
      ) : null}

      {sendState.message && !sendState.ok ? (
        <Alert variant="error" message={sendState.message} />
      ) : null}

      {confirmState.message && !confirmState.ok ? (
        <Alert variant="error" message={confirmState.message} />
      ) : null}

      {!codeWasSent ? (
        <form action={sendAction}>
          <SubmitButton pendingLabel="Envoi du code…" className="w-full">
            Envoyer le code de vérification
          </SubmitButton>
        </form>
      ) : null}

      <form action={confirmAction} className="grid gap-4">
        <FormField
          label="Code de vérification"
          name="otpCode"
          inputMode="numeric"
          autoComplete="one-time-code"
          pattern="[0-9]{6}"
          maxLength={6}
          placeholder="000000"
          required
        />
        <SubmitButton pendingLabel="Vérification…">
          Vérifier l'e-mail
        </SubmitButton>
      </form>

      {codeWasSent ? (
        <form action={sendAction}>
          <Button type="submit" variant="ghost" size="sm" className="w-full">
            <RefreshCw />
            Renvoyer le code
          </Button>
        </form>
      ) : null}

      <form action={logoutAction} className="border-t border-border/70 pt-4">
        <Button
          type="submit"
          variant="ghost"
          size="sm"
          className="w-full text-muted-foreground"
        >
          <LogOut />
          Se déconnecter
        </Button>
      </form>
    </div>
  );
}

export { VerifyEmailForm };
