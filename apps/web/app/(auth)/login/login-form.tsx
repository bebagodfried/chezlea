"use client";

import { ArrowLeft, Mail } from "lucide-react";
import Link from "next/link";
import { useActionState } from "react";

import { loginAction, verifyLoginOtpAction } from "@/app/actions/auth";
import { BrandLoader } from "@/components/brand-loader";
import { FormField } from "@/components/form-field";
import { SubmitButton } from "@/components/submit-button";
import { Alert } from "@/components/ui/alert";
import { Label } from "@/components/ui/label";
import {
  authInputClassName,
  authSubmitClassName,
  initialActionState,
} from "@/lib/forms";
import type { ActionState } from "@/lib/types";

function LoginForm() {
  const [loginState, loginFormAction, loginPending] = useActionState<
    ActionState,
    FormData
  >(loginAction, initialActionState);
  const [otpState, otpFormAction, otpPending] = useActionState<
    ActionState,
    FormData
  >(verifyLoginOtpAction, initialActionState);

  const challenge = loginState.otpToken ? loginState : null;
  const otpToken = challenge?.otpToken ?? otpState.otpToken;
  const otpRequested = Boolean(challenge ?? otpState.otpToken);

  if (otpRequested && otpToken) {
    return (
      <div className="grid gap-5">
        {otpPending && <BrandLoader label="Vérification de la connexion" />}
        <div className="grid gap-1.5">
          <span className="grid size-10 place-items-center rounded-lg bg-muted">
            <Mail className="size-5" />
          </span>
          <h1 className="mt-2 text-xl font-semibold tracking-tight">
            Vérifiez votre boîte de réception
          </h1>
          <p className="text-sm text-muted-foreground">
            {challenge?.message ??
              "Saisissez le code à 6 chiffres envoyé à votre adresse e-mail."}
          </p>
        </div>

        {otpState.message && !otpState.ok ? (
          <Alert variant="error" message={otpState.message} />
        ) : null}

        <form action={otpFormAction} className="grid gap-4">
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
            className={authInputClassName}
          />
          <SubmitButton
            pendingLabel="Vérification…"
            className={authSubmitClassName}
          >
            Vérifier et se connecter
          </SubmitButton>
        </form>

        <a
          href="/login"
          className="inline-flex items-center gap-1.5 text-sm text-muted-foreground underline-offset-4 hover:text-foreground hover:underline"
        >
          <ArrowLeft className="size-3.5" />
          Utiliser un autre compte
        </a>
      </div>
    );
  }

  return (
    <div className="grid gap-5">
      {loginPending && <BrandLoader label="Connexion en cours" />}
      <div className="grid gap-1.5">
        <h1 className="text-xl font-semibold tracking-tight">Bon retour</h1>
        <p className="text-sm text-muted-foreground">
          Connectez-vous à votre espace de travail Chez Léa.
        </p>
      </div>

      {loginState.message ? (
        <Alert variant="error" message={loginState.message} />
      ) : null}

      <form action={loginFormAction} className="grid gap-4">
        <FormField
          label="Identifiant ou e-mail"
          name="identifier"
          autoComplete="username"
          placeholder="USR-XXXXXX"
          errors={loginState.errors?.identifier}
          required
          className={authInputClassName}
        />
        <div className="grid gap-1.5">
          <div className="flex items-center justify-between gap-2">
            <Label htmlFor="password">Mot de passe</Label>
            <Link
              href="/forgot-password"
              className="text-xs font-medium text-primary underline-offset-4 hover:text-primary/80 hover:underline"
            >
              Mot de passe oublié ?
            </Link>
          </div>
          <FormField
            name="password"
            type="password"
            autoComplete="current-password"
            placeholder="••••••••"
            errors={loginState.errors?.password}
            required
            className={authInputClassName}
          />
        </div>
        <SubmitButton pendingLabel="Connexion…" className={authSubmitClassName}>
          Se connecter
        </SubmitButton>
      </form>
    </div>
  );
}

export { LoginForm };
