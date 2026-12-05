import type { ApiResult, FieldErrors } from "./types";

const API_BASE_URL = (process.env.API_URL ?? "http://127.0.0.1:8000").replace(
  /\/+$/,
  "",
);
const API_PREFIX = "/api/v1";

type ApiFetchOptions = {
  method?: "GET" | "POST" | "PUT" | "PATCH" | "DELETE";
  token?: string | null;
  body?: unknown;
};

function getMessage(payload: unknown): string | null {
  if (typeof payload === "string" && payload.length > 0) {
    return payload;
  }

  if (payload && typeof payload === "object") {
    const record = payload as Record<string, unknown>;

    if (typeof record.message === "string" && record.message.length > 0) {
      return record.message;
    }

    if (typeof record.error === "string" && record.error.length > 0) {
      return record.error;
    }
  }

  return null;
}

function getErrors(payload: unknown): FieldErrors | undefined {
  if (!payload || typeof payload !== "object") {
    return undefined;
  }

  const errors = (payload as Record<string, unknown>).errors;

  if (!errors || typeof errors !== "object") {
    return undefined;
  }

  const result: FieldErrors = {};

  for (const [key, value] of Object.entries(errors)) {
    if (Array.isArray(value)) {
      result[key] = value.filter(
        (item): item is string => typeof item === "string",
      );
    } else if (typeof value === "string") {
      result[key] = [value];
    }
  }

  return Object.keys(result).length > 0 ? result : undefined;
}

/**
 * Server-side client for the Laravel API.
 *
 * Never import this module from a Client Component: it is meant for Server
 * Components, Server Actions and Route Handlers so bearer tokens stay on the
 * server.
 */
export async function apiFetch<T>(
  path: string,
  { method = "GET", token, body }: ApiFetchOptions = {},
): Promise<ApiResult<T>> {
  const headers = new Headers({ Accept: "application/json" });

  const multipart = body instanceof FormData;
  if (body !== undefined && !multipart) {
    headers.set("Content-Type", "application/json");
  }

  if (token) {
    headers.set("Authorization", `Bearer ${token}`);
  }

  try {
    const response = await fetch(`${API_BASE_URL}${API_PREFIX}${path}`, {
      method,
      headers,
      body: multipart
        ? body
        : body === undefined
          ? undefined
          : JSON.stringify(body),
      cache: "no-store",
    });

    const text = await response.text();
    let payload: unknown = null;

    if (text) {
      try {
        payload = JSON.parse(text);
      } catch {
        payload = text;
      }
    }

    return {
      ok: response.ok,
      status: response.status,
      data: (payload as T) ?? null,
      message: getMessage(payload),
      errors: getErrors(payload),
    };
  } catch {
    return {
      ok: false,
      status: 0,
      data: null,
      message: `Impossible de joindre l'API à ${API_BASE_URL}. Est-elle démarrée sur le port 8000 ?`,
    };
  }
}
