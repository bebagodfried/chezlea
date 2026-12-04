"use client";

import { useActionState } from "react";

import { updateProfileAction } from "@/app/actions/account";
import { FormField } from "@/components/form-field";
import { SubmitButton } from "@/components/submit-button";
import { Alert } from "@/components/ui/alert";
import { initialActionState } from "@/lib/forms";
import type { ActionState, User } from "@/lib/types";

type ProfileFormProps = {
  user: User;
};

function ProfileForm({ user }: ProfileFormProps) {
  const [state, formAction] = useActionState<ActionState, FormData>(
    updateProfileAction,
    initialActionState,
  );

  return (
    <form action={formAction} className="grid gap-4">
      {state.message ? (
        <Alert
          variant={state.ok ? "success" : "error"}
          message={state.message}
        />
      ) : null}

      <div className="grid gap-4 sm:grid-cols-2">
        <FormField
          label="Prénom"
          name="firstname"
          autoComplete="given-name"
          defaultValue={user.firstname}
          errors={state.errors?.firstname}
          required
        />
        <FormField
          label="Nom"
          name="lastname"
          autoComplete="family-name"
          defaultValue={user.lastname}
          errors={state.errors?.lastname}
          required
        />
      </div>
      <FormField
        label="E-mail"
        name="email"
        type="email"
        autoComplete="email"
        defaultValue={user.email}
        errors={state.errors?.email}
        required
      />
      <FormField
        label="Nom d'utilisateur"
        name="username"
        autoComplete="username"
        defaultValue={user.username}
        disabled
        hint="Le nom d'utilisateur ne peut pas être modifié depuis le tableau de bord."
      />

      <div className="flex justify-end">
        <SubmitButton pendingLabel="Enregistrement…">
          Enregistrer le profil
        </SubmitButton>
      </div>
    </form>
  );
}

export { ProfileForm };
