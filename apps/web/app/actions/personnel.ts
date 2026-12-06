"use server";

import { revalidatePath } from "next/cache";
import { apiFetch } from "@/lib/api";
import { getSessionUser } from "@/lib/session";
import type { User } from "@/lib/types";

export async function updatePersonnel(id: number, form: FormData) {
  const session = await getSessionUser();
  if (
    session.kind !== "authenticated" ||
    !session.user.roles.includes("admin") ||
    session.user.roles.includes("superviseur")
  )
    return { ok: false, message: "Modification réservée aux administrateurs." };
  if (!Number.isSafeInteger(id) || id < 1)
    return { ok: false, message: "Utilisateur invalide." };
  const body = Object.fromEntries(
    ["firstname", "lastname", "username", "email"].map((key) => [
      key,
      String(form.get(key) ?? "").trim(),
    ]),
  );
  const result = await apiFetch<User>(`/users/${id}`, {
    token: session.token,
    method: "PUT",
    body: {
      ...body,
      active: form.get("active") === "1",
      ...(form.has("role") ? { roles: [String(form.get("role") ?? "")] } : {}),
    },
  });
  if (!result.ok || !result.data)
    return {
      ok: false,
      message: result.errors
        ? Object.values(result.errors).flat().join(" ")
        : (result.message ?? "Impossible de modifier cet utilisateur."),
    };
  revalidatePath("/users");
  if (id === session.user.id) revalidatePath("/", "layout");
  return { ok: true, message: "Informations mises à jour.", user: result.data };
}
