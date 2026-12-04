"use client";

import { useActionState, useEffect, useRef } from "react";

import { changePasswordAction } from "@/app/actions/account";
import { FormField } from "@/components/form-field";
import { SubmitButton } from "@/components/submit-button";
import { Alert } from "@/components/ui/alert";
import { initialActionState } from "@/lib/forms";
import type { ActionState } from "@/lib/types";

function PasswordForm() {
  const [state, formAction] = useActionState<ActionState, FormData>(
    changePasswordAction,
    initialActionState,
  );
  const formRef = useRef<HTMLFormElement>(null);

  useEffect(() => {
    if (state.ok) {
      formRef.current?.reset();
    }
  }, [state.ok]);

  return (
    <form ref={formRef} action={formAction} className="grid gap-4">
      {state.message ? (
        <Alert
          variant={state.ok ? "success" : "error"}
          message={state.message}
        />
      ) : null}

      <FormField
        label="Mot de passe actuel"
        name="current_password"
        type="password"
        autoComplete="current-password"
        placeholder="••••••••"
        errors={state.errors?.current_password}
        required
      />
      <div className="grid gap-4 sm:grid-cols-2">
        <FormField
          label="Nouveau mot de passe"
          name="password"
          type="password"
          autoComplete="new-password"
          placeholder="••••••••"
          errors={state.errors?.password}
          hint="Au moins 8 caractères avec une majuscule, une minuscule, un chiffre et un symbole."
          required
        />
        <FormField
          label="Confirmer le nouveau mot de passe"
          name="password_confirmation"
          type="password"
          autoComplete="new-password"
          placeholder="••••••••"
          errors={state.errors?.password_confirmation}
          required
        />
      </div>

      <div className="flex justify-end">
        <SubmitButton pendingLabel="Mise à jour…">
          Mettre à jour le mot de passe
        </SubmitButton>
      </div>
    </form>
  );
}

export { PasswordForm };
