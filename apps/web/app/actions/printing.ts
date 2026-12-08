"use server";
import { revalidatePath } from "next/cache";
import { apiFetch } from "@/lib/api";
import type { PrinterEndpoint } from "@/lib/network-printing";
import { getAccessToken } from "@/lib/session";

export async function configurePrinting(
  mode: "browser" | "network",
  printers: Partial<Record<"caisse" | "cuisine", PrinterEndpoint>>,
) {
  return mutatePrinting("/printing/configuration", { mode, printers }, "PUT");
}
export async function retryPrintJob(id: number) {
  if (!Number.isSafeInteger(id) || id < 1)
    return { ok: false, message: "Demande invalide." };
  return mutatePrinting(`/printing/jobs/${id}/retry`, {});
}
export async function testNetworkPrinter(
  destination: "caisse" | "cuisine",
  key: string,
) {
  if (!["caisse", "cuisine"].includes(destination))
    return { ok: false, message: "Destination invalide." };
  return mutatePrinting(`/printing/test/${destination}`, {
    cle_idempotence: key,
  });
}
export async function duplicatePrintJob(
  id: number,
  key: string,
  motif: string,
) {
  if (!Number.isSafeInteger(id) || id < 1)
    return { ok: false, message: "Demande invalide." };
  return mutatePrinting(`/printing/jobs/${id}/duplicates`, {
    cle_idempotence: key,
    motif,
  });
}
async function mutatePrinting(
  path: string,
  body: unknown,
  method: "POST" | "PUT" = "POST",
) {
  const token = await getAccessToken();
  if (!token)
    return { ok: false, message: "Session expirée. Reconnectez-vous." };
  const result = await apiFetch(path, { token, method, body });
  if (!result.ok)
    return {
      ok: false,
      message: result.errors
        ? Object.values(result.errors).flat().join(" ")
        : (result.message ?? "Impression indisponible."),
    };
  revalidatePath("/printing");
  return {
    ok: true,
    message:
      method === "PUT"
        ? "Configuration enregistrée."
        : "Demande enregistrée. Consultez son état avant toute nouvelle impression.",
  };
}
