import { cookies } from "next/headers";

import { apiFetch } from "./api";
import { ACCESS_COOKIE, EMAIL_OTP_COOKIE, REFRESH_COOKIE } from "./cookies";
import type { AuthTokens, User } from "./types";

const REFRESH_MAX_AGE = 60 * 60 * 24 * 7;
const EMAIL_OTP_MAX_AGE = 60 * 5;

function isProduction() {
  return process.env.NODE_ENV === "production";
}

export async function setSession(tokens: AuthTokens) {
  const store = await cookies();

  store.set({
    name: ACCESS_COOKIE,
    value: tokens.access_token,
    httpOnly: true,
    sameSite: "lax",
    secure: isProduction(),
    path: "/",
    maxAge: Math.max(tokens.expires_in, 60),
    priority: "high",
  });

  store.set({
    name: REFRESH_COOKIE,
    value: tokens.refresh_token,
    httpOnly: true,
    sameSite: "lax",
    secure: isProduction(),
    path: "/",
    maxAge: REFRESH_MAX_AGE,
    priority: "high",
  });
}

export async function clearSession() {
  const store = await cookies();

  store.delete(ACCESS_COOKIE);
  store.delete(REFRESH_COOKIE);
  store.delete(EMAIL_OTP_COOKIE);
}

export async function getAccessToken() {
  return (await cookies()).get(ACCESS_COOKIE)?.value ?? null;
}

export async function getRefreshToken() {
  return (await cookies()).get(REFRESH_COOKIE)?.value ?? null;
}

export async function getEmailOtpToken() {
  return (await cookies()).get(EMAIL_OTP_COOKIE)?.value ?? null;
}

export async function setEmailOtpToken(token: string) {
  const store = await cookies();

  store.set({
    name: EMAIL_OTP_COOKIE,
    value: token,
    httpOnly: true,
    sameSite: "lax",
    secure: isProduction(),
    path: "/",
    maxAge: EMAIL_OTP_MAX_AGE,
  });
}

export async function clearEmailOtpToken() {
  (await cookies()).delete(EMAIL_OTP_COOKIE);
}

export type SessionResult =
  | { kind: "authenticated"; user: User; token: string }
  | { kind: "unverified"; token: string }
  | { kind: "unauthenticated" }
  | { kind: "expired" }
  | { kind: "error"; message: string };

export async function getSessionUser(): Promise<SessionResult> {
  const token = await getAccessToken();

  if (!token) {
    return { kind: "unauthenticated" };
  }

  const result = await apiFetch<User>("/auth/user", { token });

  if (result.status === 401) {
    return { kind: "expired" };
  }

  if (result.status === 403) {
    return { kind: "unverified", token };
  }

  if (!result.ok || !result.data) {
    return {
      kind: "error",
      message: result.message ?? "L'API a renvoyé une réponse inattendue.",
    };
  }

  return { kind: "authenticated", user: result.data, token };
}
