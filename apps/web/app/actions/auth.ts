"use server";

import { revalidatePath } from "next/cache";
import { redirect } from "next/navigation";

import { apiFetch } from "@/lib/api";
import { formatRole } from "@/lib/roles";
import {
  clearEmailOtpToken,
  clearSession,
  getAccessToken,
  getEmailOtpToken,
  getSessionUser,
  setEmailOtpToken,
  setSession,
} from "@/lib/session";
import type {
  ActionState,
  AuthTokens,
  FieldErrors,
  OtpChallenge,
  Role,
} from "@/lib/types";

type EmailVerificationResponse = {
  success: boolean;
  otpToken?: string;
  message: string;
};

type PasswordResetResponse = {
  success: boolean;
  otpToken?: string;
  resetToken?: string;
  message: string;
};

function read(formData: FormData, name: string) {
  const value = formData.get(name);

  return typeof value === "string" ? value.trim() : "";
}

function readSecret(formData: FormData, name: string) {
  const value = formData.get(name);

  return typeof value === "string" ? value : "";
}

function isTokens(
  value: AuthTokens | OtpChallenge | null,
): value is AuthTokens {
  return Boolean(value && "access_token" in value);
}

function isChallenge(
  value: AuthTokens | OtpChallenge | null,
): value is OtpChallenge {
  return Boolean(value && "otpToken" in value);
}

function withErrors(errors: FieldErrors, message: string): ActionState {
  return { ok: false, message, errors };
}

export async function loginAction(
  _previousState: ActionState,
  formData: FormData,
): Promise<ActionState> {
  const identifier = read(formData, "identifier");
  const password = readSecret(formData, "password");
  const errors: FieldErrors = {};

  if (!identifier) {
    errors.identifier = [
      "Saisissez votre nom d'utilisateur ou votre adresse e-mail.",
    ];
  }

  if (!password) {
    errors.password = ["Saisissez votre mot de passe."];
  }

  if (Object.keys(errors).length > 0) {
    return withErrors(errors, "Veuillez remplir tous les champs.");
  }

  const result = await apiFetch<AuthTokens | OtpChallenge>("/auth/token", {
    method: "POST",
    body: identifier.includes("@")
      ? { email: identifier, password }
      : { username: identifier, password },
  });

  if (isTokens(result.data)) {
    await setSession(result.data);
    redirect("/dashboard");
  }

  if (isChallenge(result.data)) {
    return {
      ok: false,
      otpToken: result.data.otpToken,
      message: result.data.message,
    };
  }

  return {
    ok: false,
    message:
      result.message ?? "Impossible de vous connecter. Veuillez réessayer.",
    errors: result.errors,
  };
}

export async function verifyLoginOtpAction(
  _previousState: ActionState,
  formData: FormData,
): Promise<ActionState> {
  const otpToken = read(formData, "otpToken");
  const otpCode = read(formData, "otpCode");

  if (!otpToken) {
    return {
      ok: false,
      message: "Votre demande de vérification a expiré. Reconnectez-vous.",
    };
  }

  if (!/^\d{6}$/.test(otpCode)) {
    return {
      ok: false,
      otpToken,
      message: "Saisissez le code à 6 chiffres reçu par e-mail.",
    };
  }

  const result = await apiFetch<AuthTokens>("/auth/verify-otp", {
    method: "POST",
    body: { otpToken, otpCode },
  });

  if (isTokens(result.data)) {
    await setSession(result.data);
    redirect("/dashboard");
  }

  return {
    ok: false,
    otpToken,
    message: result.message ?? "Ce code n'a pas pu être vérifié.",
  };
}

export async function registerAction(
  _previousState: ActionState,
  formData: FormData,
): Promise<ActionState> {
  const session = await getSessionUser();

  if (session.kind === "error") {
    return { ok: false, message: session.message };
  }

  if (session.kind !== "authenticated") {
    return {
      ok: false,
      message:
        "Seuls les administrateurs peuvent créer des comptes utilisateurs.",
    };
  }

  if (!session.user.roles.includes("admin")) {
    return {
      ok: false,
      message:
        "Seuls les administrateurs peuvent créer des comptes utilisateurs.",
    };
  }

  const firstname = read(formData, "firstname");
  const lastname = read(formData, "lastname");
  const username = read(formData, "username");
  const email = read(formData, "email");
  const role = read(formData, "role");
  const password = readSecret(formData, "password");
  const passwordConfirmation = readSecret(formData, "password_confirmation");
  const errors: FieldErrors = {};

  if (firstname.length < 2) {
    errors.firstname = ["Saisissez au moins 2 caractères."];
  }

  if (lastname.length < 2) {
    errors.lastname = ["Saisissez au moins 2 caractères."];
  }

  if (username.length < 2) {
    errors.username = ["Saisissez au moins 2 caractères."];
  }

  if (!email.includes("@")) {
    errors.email = ["Saisissez une adresse e-mail valide."];
  }

  if (!role) {
    errors.role = ["Sélectionnez un rôle."];
  }

  if (password.length < 8) {
    errors.password = ["Utilisez au moins 8 caractères."];
  }

  if (password !== passwordConfirmation) {
    errors.password_confirmation = ["Les mots de passe ne correspondent pas."];
  }

  if (Object.keys(errors).length > 0) {
    return withErrors(errors, "Veuillez vérifier les champs indiqués.");
  }

  const rolesResult = await apiFetch<Role[]>("/roles", {
    token: session.token,
  });

  if (!rolesResult.ok || !rolesResult.data) {
    return {
      ok: false,
      message: rolesResult.message ?? "Impossible de charger les rôles.",
    };
  }

  if (!rolesResult.data.some((availableRole) => availableRole.name === role)) {
    return withErrors(
      { role: ["Sélectionnez un rôle valide."] },
      "Veuillez vérifier les champs indiqués.",
    );
  }

  const result = await apiFetch<AuthTokens>("/auth/register", {
    method: "POST",
    body: {
      firstname,
      lastname,
      username,
      email,
      password,
      password_confirmation: passwordConfirmation,
    },
  });

  if (isTokens(result.data)) {
    const newUserId = result.data.user.id;

    if (role !== "user") {
      const assignResult = await apiFetch(`/users/${newUserId}/roles`, {
        method: "POST",
        token: session.token,
        body: { role },
      });

      if (!assignResult.ok) {
        return {
          ok: false,
          message:
            assignResult.message ??
            "Le compte a été créé, mais l'attribution du rôle a échoué.",
        };
      }

      await apiFetch(`/users/${newUserId}/roles/user`, {
        method: "DELETE",
        token: session.token,
      });
    }

    revalidatePath("/dashboard");

    return {
      ok: true,
      message: `Compte créé pour ${email} avec le rôle ${formatRole(role)}. Communiquez-lui le mot de passe temporaire — il devra vérifier son adresse e-mail lors de sa première connexion.`,
    };
  }

  return {
    ok: false,
    message: result.message ?? "Impossible de créer le compte utilisateur.",
    errors: result.errors,
  };
}

export async function logoutAction() {
  const token = await getAccessToken();

  if (token) {
    await apiFetch("/auth/logout", { method: "DELETE", token });
  }

  await clearSession();
  revalidatePath("/", "layout");
  redirect("/login");
}

export async function requestEmailVerificationAction(
  _previousState: ActionState,
): Promise<ActionState> {
  const token = await getAccessToken();

  if (!token) {
    return { ok: false, message: "Votre session a expiré. Reconnectez-vous." };
  }

  const result = await apiFetch<EmailVerificationResponse>(
    "/auth/user/email/verify",
    {
      method: "POST",
      token,
    },
  );

  if (result.ok && result.data?.otpToken) {
    await setEmailOtpToken(result.data.otpToken);

    return {
      ok: true,
      message: result.data.message,
    };
  }

  return {
    ok: false,
    message: result.message ?? "Impossible d'envoyer un code de vérification.",
  };
}

export async function confirmEmailVerificationAction(
  _previousState: ActionState,
  formData: FormData,
): Promise<ActionState> {
  const token = await getAccessToken();
  const otpToken = (await getEmailOtpToken()) ?? read(formData, "otpToken");
  const otpCode = read(formData, "otpCode");

  if (!token) {
    return { ok: false, message: "Votre session a expiré. Reconnectez-vous." };
  }

  if (!otpToken) {
    return {
      ok: false,
      message: "Demandez d'abord un nouveau code de vérification.",
    };
  }

  if (!/^\d{6}$/.test(otpCode)) {
    return {
      ok: false,
      message: "Saisissez le code à 6 chiffres reçu par e-mail.",
    };
  }

  const result = await apiFetch<{ success: boolean; message: string }>(
    "/auth/user/email/confirm",
    {
      method: "POST",
      token,
      body: { otpToken, otpCode },
    },
  );

  if (result.ok && result.data?.success) {
    await clearEmailOtpToken();
    revalidatePath("/dashboard");
    redirect("/dashboard");
  }

  return {
    ok: false,
    message: result.message ?? "Ce code n'a pas pu être vérifié.",
  };
}

export async function requestPasswordResetAction(
  _previousState: ActionState,
  formData: FormData,
): Promise<ActionState> {
  const email = read(formData, "email");

  if (!email.includes("@")) {
    return withErrors(
      { email: ["Saisissez une adresse e-mail valide."] },
      "Saisissez votre adresse e-mail.",
    );
  }

  const result = await apiFetch<PasswordResetResponse>(
    "/auth/forget-password",
    {
      method: "POST",
      body: { email },
    },
  );

  if (result.ok && result.data?.otpToken) {
    return {
      ok: true,
      step: "otp",
      otpToken: result.data.otpToken,
      message: result.data.message,
    };
  }

  return {
    ok: false,
    message:
      result.message ??
      "Impossible de démarrer la réinitialisation du mot de passe.",
    errors: result.errors,
  };
}

export async function verifyPasswordResetOtpAction(
  _previousState: ActionState,
  formData: FormData,
): Promise<ActionState> {
  const otpToken = read(formData, "otpToken");
  const otpCode = read(formData, "otpCode");

  if (!otpToken) {
    return {
      ok: false,
      message: "Votre demande de réinitialisation a expiré. Recommencez.",
    };
  }

  if (!/^\d{6}$/.test(otpCode)) {
    return {
      ok: false,
      otpToken,
      message: "Saisissez le code à 6 chiffres reçu par e-mail.",
    };
  }

  const result = await apiFetch<PasswordResetResponse>(
    "/auth/verify-otp-for-password-reset",
    {
      method: "POST",
      body: { otpToken, otpCode },
    },
  );

  if (result.ok && result.data?.resetToken) {
    return {
      ok: true,
      step: "reset",
      resetToken: result.data.resetToken,
      message: result.data.message,
    };
  }

  return {
    ok: false,
    otpToken,
    message: result.message ?? "Ce code n'a pas pu être vérifié.",
  };
}

export async function resetPasswordAction(
  _previousState: ActionState,
  formData: FormData,
): Promise<ActionState> {
  const resetToken = read(formData, "resetToken");
  const password = readSecret(formData, "password");
  const passwordConfirmation = readSecret(formData, "password_confirmation");
  const errors: FieldErrors = {};

  if (!resetToken) {
    return {
      ok: false,
      message: "Votre demande de réinitialisation a expiré. Recommencez.",
    };
  }

  if (password.length < 8) {
    errors.password = ["Utilisez au moins 8 caractères."];
  }

  if (password !== passwordConfirmation) {
    errors.password_confirmation = ["Les mots de passe ne correspondent pas."];
  }

  if (Object.keys(errors).length > 0) {
    return withErrors(errors, "Veuillez vérifier les champs indiqués.");
  }

  const result = await apiFetch<PasswordResetResponse>("/auth/reset-password", {
    method: "POST",
    body: {
      resetToken,
      password,
      password_confirmation: passwordConfirmation,
    },
  });

  if (result.ok && result.data?.success) {
    redirect("/login");
  }

  return {
    ok: false,
    resetToken,
    message:
      result.message ?? "Impossible de réinitialiser votre mot de passe.",
    errors: result.errors,
  };
}
