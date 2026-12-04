"use client";

import { ArrowLeft, UserPlus } from "lucide-react";
import Link from "next/link";
import { useActionState, useEffect, useRef } from "react";

import { registerAction } from "@/app/actions/auth";
import { FormField } from "@/components/form-field";
import { FormSelect } from "@/components/form-select";
import { SubmitButton } from "@/components/submit-button";
import { Alert } from "@/components/ui/alert";
import {
  authInputClassName,
  authSubmitClassName,
  initialActionState,
} from "@/lib/forms";
import { formatRole } from "@/lib/roles";
import type { ActionState, Role } from "@/lib/types";

type RegisterFormProps = {
  roles: Role[];
};

function RegisterForm({ roles }: RegisterFormProps) {
  const [state, formAction] = useActionState<ActionState, FormData>(
    registerAction,
    initialActionState,
  );
  const formRef = useRef<HTMLFormElement>(null);
  const defaultRole = roles.some((role) => role.name === "user")
    ? "user"
    : roles[0]?.name;

  useEffect(() => {
    if (state.ok) {
      formRef.current?.reset();
    }
  }, [state]);

  return (
    <div className="grid gap-5">
      <div className="grid gap-1.5">
        <span className="grid size-10 place-items-center rounded-lg bg-muted">
          <UserPlus className="size-5" />
        </span>
        <h1 className="mt-2 text-2xl font-semibold tracking-tight">
          Créer un utilisateur
        </h1>
        <p className="text-sm text-muted-foreground">
          Les administrateurs peuvent ajouter des membres à l'espace de travail
          Chez Léa.
        </p>
      </div>

      {state.message ? (
        <Alert
          variant={state.ok ? "success" : "error"}
          message={state.message}
        />
      ) : null}

      <form ref={formRef} action={formAction} className="grid gap-4">
        <div className="grid gap-4 sm:grid-cols-2">
          <FormField
            label="Prénom"
            name="firstname"
            autoComplete="given-name"
            placeholder="Léa"
            errors={state.errors?.firstname}
            required
            className={authInputClassName}
          />
          <FormField
            label="Nom"
            name="lastname"
            autoComplete="family-name"
            placeholder="Martin"
            errors={state.errors?.lastname}
            required
            className={authInputClassName}
          />
        </div>
        <FormField
          label="Nom d'utilisateur"
          name="username"
          autoComplete="off"
          placeholder="lea.martin"
          errors={state.errors?.username}
          required
          className={authInputClassName}
        />
        <FormField
          label="E-mail"
          name="email"
          type="email"
          autoComplete="off"
          placeholder="lea@example.com"
          errors={state.errors?.email}
          required
          className={authInputClassName}
        />
        <FormSelect
          label="Rôle"
          name="role"
          defaultValue={defaultRole}
          options={roles.map((role) => ({
            value: role.name,
            label: formatRole(role.name),
          }))}
          errors={state.errors?.role}
          hint="Le rôle détermine les autorisations accordées à l'utilisateur."
          required
          className={authInputClassName}
        />
        <FormField
          label="Mot de passe temporaire"
          name="password"
          type="password"
          autoComplete="new-password"
          placeholder="••••••••"
          errors={state.errors?.password}
          hint="Au moins 8 caractères avec une majuscule, une minuscule, un chiffre et un symbole."
          required
          className={authInputClassName}
        />
        <FormField
          label="Confirmer le mot de passe"
          name="password_confirmation"
          type="password"
          autoComplete="new-password"
          placeholder="••••••••"
          errors={state.errors?.password_confirmation}
          required
          className={authInputClassName}
        />
        <SubmitButton
          pendingLabel="Création de l'utilisateur…"
          className={authSubmitClassName}
        >
          Créer l'utilisateur
        </SubmitButton>
      </form>

      <Link
        href="/dashboard"
        className="inline-flex items-center gap-1.5 text-sm text-muted-foreground underline-offset-4 hover:text-foreground hover:underline"
      >
        <ArrowLeft className="size-3.5" />
        Retour au tableau de bord
      </Link>
    </div>
  );
}

export { RegisterForm };
