"use client";

import { ArrowLeft, KeyRound, Mail } from "lucide-react";
import Link from "next/link";
import { useActionState } from "react";

import {
  requestPasswordResetAction,
  resetPasswordAction,
  verifyPasswordResetOtpAction,
} from "@/app/actions/auth";
import { FormField } from "@/components/form-field";
import { SubmitButton } from "@/components/submit-button";
import { Alert } from "@/components/ui/alert";
import { authSubmitClassName, initialActionState } from "@/lib/forms";
import type { ActionState } from "@/lib/types";

function ForgotPasswordForm() {
  const [requestState, requestAction] = useActionState<ActionState, FormData>(
    requestPasswordResetAction,
    initialActionState,
  );
  const [verifyState, verifyAction] = useActionState<ActionState, FormData>(
    verifyPasswordResetOtpAction,
    initialActionState,
  );
  const [resetState, resetAction] = useActionState<ActionState, FormData>(
    resetPasswordAction,
    initialActionState,
  );

  const otpToken = requestState.otpToken ?? verifyState.otpToken;
  const resetToken = verifyState.resetToken ?? resetState.resetToken;
  const step = resetToken ? "reset" : otpToken ? "otp" : "email";

  if (step === "otp" && otpToken) {
    return (
      <div className="grid gap-5">
        <div className="grid gap-1.5">
          <span className="grid size-10 place-items-center rounded-lg bg-muted">
            <Mail className="size-5" />
          </span>
          <h1 className="mt-2 text-xl font-semibold tracking-tight">
            Saisissez votre code
          </h1>
          <p className="text-sm text-muted-foreground">
            {verifyState.message ??
              requestState.message ??
              "Nous avons envoyé un code à 6 chiffres à votre adresse e-mail."}
          </p>
        </div>

        {verifyState.message && !verifyState.ok ? (
          <Alert variant="error" message={verifyState.message} />
        ) : null}

        <form action={verifyAction} className="grid gap-4">
          <input type="hidden" name="otpToken" value={otpToken} />
          <FormField
            label="Code de vérification"
            name="otpCode"
            inputMode="numeric"
            autoComplete="one-time-code"
            pattern="[0-9]{6}"
            maxLength={6}
            placeholder="000000"
            required
            autoFocus
          />
          <SubmitButton
            className={authSubmitClassName}
            pendingLabel="Vérification…"
          >
            Continuer
          </SubmitButton>
        </form>

        <a
          href="/forgot-password"
          className="inline-flex items-center gap-1.5 text-sm text-muted-foreground underline-offset-4 hover:text-foreground hover:underline"
        >
          <ArrowLeft className="size-3.5" />
          Utiliser une autre adresse e-mail
        </a>
      </div>
    );
  }

  if (step === "reset" && resetToken) {
    return (
      <div className="grid gap-5">
        <div className="grid gap-1.5">
          <span className="grid size-10 place-items-center rounded-lg bg-muted">
            <KeyRound className="size-5" />
          </span>
          <h1 className="mt-2 text-xl font-semibold tracking-tight">
            Choisissez un nouveau mot de passe
          </h1>
          <p className="text-sm text-muted-foreground">
            Votre vérification a réussi. Définissez un nouveau mot de passe
            ci-dessous.
          </p>
        </div>

        {resetState.message && !resetState.ok ? (
          <Alert variant="error" message={resetState.message} />
        ) : null}

        <form action={resetAction} className="grid gap-4">
          <input type="hidden" name="resetToken" value={resetToken} />
          <FormField
            label="Nouveau mot de passe"
            name="password"
            type="password"
            autoComplete="new-password"
            placeholder="••••••••"
            errors={resetState.errors?.password}
            hint="Au moins 8 caractères avec une majuscule, une minuscule, un chiffre et un symbole."
            required
          />
          <FormField
            label="Confirmer le nouveau mot de passe"
            name="password_confirmation"
            type="password"
            autoComplete="new-password"
            placeholder="••••••••"
            errors={resetState.errors?.password_confirmation}
            required
          />
          <SubmitButton
            className={authSubmitClassName}
            pendingLabel="Enregistrement du mot de passe…"
          >
            Réinitialiser le mot de passe
          </SubmitButton>
        </form>
      </div>
    );
  }

  return (
    <div className="grid gap-5">
      <div className="grid gap-1.5">
        <h1 className="text-xl font-semibold tracking-tight">
          Réinitialisez votre mot de passe
        </h1>
        <p className="text-sm text-muted-foreground">
          Saisissez votre adresse e-mail et nous vous enverrons un code de
          vérification à usage unique.
        </p>
      </div>

      {requestState.message && !requestState.ok ? (
        <Alert variant="error" message={requestState.message} />
      ) : null}

      <form action={requestAction} className="grid gap-4">
        <FormField
          label="E-mail"
          name="email"
          type="email"
          autoComplete="email"
          placeholder="...@chezlea.tg"
          errors={requestState.errors?.email}
          required
        />
        <SubmitButton
          className={authSubmitClassName}
          pendingLabel="Envoi du code…"
        >
          Envoyer le code de vérification
        </SubmitButton>
      </form>

      <Link
        href="/login"
        className="inline-flex items-center gap-1.5 text-sm text-muted-foreground underline-offset-4 hover:text-foreground hover:underline"
      >
        <ArrowLeft className="size-3.5" />
        Retour à la connexion
      </Link>
    </div>
  );
}

export { ForgotPasswordForm };
