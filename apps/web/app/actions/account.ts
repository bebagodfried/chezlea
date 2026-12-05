"use server";

import { revalidatePath } from "next/cache";
import { redirect } from "next/navigation";

import { apiFetch } from "@/lib/api";
import { clearSession, getAccessToken } from "@/lib/session";
import type { ActionState, FieldErrors, User } from "@/lib/types";

function read(formData: FormData, name: string) {
  const value = formData.get(name);

  return typeof value === "string" ? value.trim() : "";
}

function readSecret(formData: FormData, name: string) {
  const value = formData.get(name);

  return typeof value === "string" ? value : "";
}

export async function updateProfileAction(
  _previousState: ActionState,
  formData: FormData,
): Promise<ActionState> {
  const token = await getAccessToken();

  if (!token) {
    return { ok: false, message: "Votre session a expiré. Reconnectez-vous." };
  }

  const firstname = read(formData, "firstname");
  const lastname = read(formData, "lastname");
  const email = read(formData, "email");
  const errors: FieldErrors = {};

  if (firstname.length < 2) {
    errors.firstname = ["Saisissez au moins 2 caractères."];
  }

  if (lastname.length < 2) {
    errors.lastname = ["Saisissez au moins 2 caractères."];
  }

  if (!email.includes("@")) {
    errors.email = ["Saisissez une adresse e-mail valide."];
  }

  if (Object.keys(errors).length > 0) {
    return {
      ok: false,
      message: "Veuillez vérifier les champs indiqués.",
      errors,
    };
  }

  const result = await apiFetch<User>("/auth/user", {
    method: "PUT",
    token,
    body: { firstname, lastname, email },
  });

  if (result.ok) {
    revalidatePath("/dashboard");
    revalidatePath("/account");

    return { ok: true, message: "Profil mis à jour." };
  }

  return {
    ok: false,
    message: result.message ?? "Impossible de mettre à jour votre profil.",
    errors: result.errors,
  };
}

export async function changePasswordAction(
  _previousState: ActionState,
  formData: FormData,
): Promise<ActionState> {
  const token = await getAccessToken();

  if (!token) {
    return { ok: false, message: "Votre session a expiré. Reconnectez-vous." };
  }

  const currentPassword = readSecret(formData, "current_password");
  const password = readSecret(formData, "password");
  const passwordConfirmation = readSecret(formData, "password_confirmation");
  const errors: FieldErrors = {};

  if (!currentPassword) {
    errors.current_password = ["Saisissez votre mot de passe actuel."];
  }

  if (password.length < 8) {
    errors.password = ["Utilisez au moins 8 caractères."];
  }

  if (password !== passwordConfirmation) {
    errors.password_confirmation = ["Les mots de passe ne correspondent pas."];
  }

  if (Object.keys(errors).length > 0) {
    return {
      ok: false,
      message: "Veuillez vérifier les champs indiqués.",
      errors,
    };
  }

  const result = await apiFetch<{ success: boolean; message: string }>(
    "/auth/user/password",
    {
      method: "PUT",
      token,
      body: {
        current_password: currentPassword,
        password,
        password_confirmation: passwordConfirmation,
      },
    },
  );

  if (result.ok) {
    return {
      ok: true,
      message: result.data?.message ?? "Mot de passe mis à jour.",
    };
  }

  return {
    ok: false,
    message:
      result.message ?? "Impossible de mettre à jour votre mot de passe.",
    errors: result.errors,
  };
}

export async function revokeSessionAction(formData: FormData) {
  const token = await getAccessToken();
  const sessionId = read(formData, "sessionId");

  if (!token || !sessionId) {
    return;
  }

  await apiFetch(`/auth/sessions/${encodeURIComponent(sessionId)}`, {
    method: "DELETE",
    token,
  });

  revalidatePath("/dashboard");
  revalidatePath("/account");
}

export async function revokeAllSessionsAction() {
  const token = await getAccessToken();

  if (token) {
    await apiFetch("/auth/sessions", { method: "DELETE", token });
  }

  await clearSession();
  revalidatePath("/", "layout");
  redirect("/login");
}
