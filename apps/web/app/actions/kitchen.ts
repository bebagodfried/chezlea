"use server";

import { revalidatePath } from "next/cache";
import { apiFetch } from "@/lib/api";
import type { Preparation, PreparationStatus } from "@/lib/ordering";
import { getAccessToken } from "@/lib/session";

export type KitchenData = {
  data: Preparation[];
  meta: { current_page: number; last_page: number; total: number };
};

export async function fetchKitchenAction(status = "", page = 1) {
  const token = await getAccessToken();
  if (!token)
    return {
      ok: false as const,
      message: "Session expirée. Reconnectez-vous.",
      denied: true,
    };
  const search = new URLSearchParams({ page: String(page) });
  if (status) search.set("status", status);
  const result = await apiFetch<KitchenData>(`/kitchen?${search}`, { token });
  if (!result.ok || !result.data)
    return {
      ok: false as const,
      denied: result.status === 401 || result.status === 403,
      message: result.message ?? "La cuisine est momentanément indisponible.",
    };
  return { ok: true as const, data: result.data };
}

export async function updatePreparationAction(
  id: number,
  status: PreparationStatus,
  expected: PreparationStatus,
) {
  const token = await getAccessToken();
  if (!token)
    return { ok: false, message: "Session expirée. Reconnectez-vous." };
  const result = await apiFetch<Preparation>(`/preparations/${id}`, {
    token,
    method: "PATCH",
    body: { status, expected_status: expected },
  });
  if (!result.ok)
    return {
      ok: false,
      message: result.errors
        ? Object.values(result.errors).flat().join(" ")
        : (result.message ?? "Impossible de modifier le bon."),
    };
  revalidatePath("/kitchen");
  revalidatePath("/orders");
  return { ok: true, message: "Statut mis à jour." };
}

export async function printPreparationAction(
  id: number,
  issue: boolean,
  key: string,
) {
  const token = await getAccessToken();
  if (!token)
    return {
      ok: false as const,
      message: "Session expirée. Reconnectez-vous.",
    };
  const result = await apiFetch<{ print_key: string }>(
    `/preparations/${id}/${issue ? "issue" : "prints"}`,
    { token, method: "POST", body: { cle_idempotence: key } },
  );
  if (!result.ok || !result.data)
    return {
      ok: false as const,
      message: result.errors
        ? Object.values(result.errors).flat().join(" ")
        : (result.message ?? "Impossible de générer les bons."),
    };
  revalidatePath("/orders");
  revalidatePath("/kitchen");
  return {
    ok: true as const,
    href: `/orders/bons/${id}/${result.data.print_key}`,
  };
}
