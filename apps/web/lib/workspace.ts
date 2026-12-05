import { cache } from "react";
import { apiFetch } from "@/lib/api";
import { getAccessToken } from "@/lib/session";
import type { User } from "@/lib/types";

export const getPersonnel = cache(async () => {
  const token = await getAccessToken();
  const result = await apiFetch<{ data: User[] } | User[]>("/users", { token });
  const users = Array.isArray(result.data) ? result.data : result.data?.data;
  return {
    users: users ?? [],
    available: result.ok,
    message:
      result.status === 403
        ? "L’accès au personnel est réservé aux administrateurs."
        : "Le personnel est indisponible. Vérifiez la connexion à l’API.",
  };
});
