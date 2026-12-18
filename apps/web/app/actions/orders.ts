"use server";

import { revalidatePath } from "next/cache";

import { apiFetch } from "@/lib/api";
import { getAccessToken } from "@/lib/session";

export type CartItem = {
  id: number;
  name: string;
  price: number;
  qty: number;
  commentaire?: string;
};

export type SubmitOrderInput = {
  order_id?: number;
  owner_id: number;
  cle_idempotence: string;
  type: "sur_place" | "a_emporter";
  table_id: number | null;
  commentaire: string | null;
  items: {
    article_id: number;
    quantity: number;
    commentaire?: string | null;
    name: string;
    price: number;
  }[];
};

export type SubmitOrderResult =
  | { ok: true; queued: false; orderId: number; printHref?: string }
  | { ok: true; queued: true; message: string }
  | {
      ok: false;
      message: string;
      reason?: "auth" | "forbidden" | "validation" | "table_unavailable";
    };

export async function submitOrderAction(
  input: SubmitOrderInput,
): Promise<SubmitOrderResult> {
  if (!input.items.length) {
    return { ok: false, message: "Ajoutez des articles avant de valider." };
  }
  if (input.type === "sur_place" && !input.table_id) {
    return {
      ok: false,
      message: "Sélectionnez une table pour une commande sur place.",
    };
  }

  const token = await getAccessToken();
  if (!token) {
    return {
      ok: false,
      message: "Session expirée. Reconnectez-vous.",
      reason: "auth",
    };
  }

  try {
    const result = await apiFetch<{
      id: number;
      print_key?: string;
      preparations?: { id: number; numero: number; print_key?: string }[];
    }>(input.order_id ? `/orders/${input.order_id}/complements` : "/orders", {
      method: "POST",
      token,
      body: {
        owner_id: input.owner_id,
        cle_idempotence: input.cle_idempotence,
        type: input.type,
        table_id: input.table_id,
        commentaire: input.commentaire,
        items: input.items.map((item) => ({
          article_id: item.article_id,
          quantity: item.quantity,
          commentaire: item.commentaire ?? null,
        })),
      },
    });

    if (result.ok && result.data) {
      revalidatePath("/orders");
      revalidatePath("/kitchen");
      const batch = input.order_id
        ? result.data
        : result.data.preparations?.find((batch) => batch.numero === 1);
      return {
        ok: true,
        queued: false,
        orderId: input.order_id ?? result.data.id,
        printHref: batch?.print_key
          ? `/orders/bons/${batch.id}/${batch.print_key}`
          : undefined,
      };
    }

    if (result.status >= 400 && result.status < 500) {
      const tableError = result.errors?.table_id?.[0];
      if (tableError !== undefined) {
        return { ok: false, message: tableError, reason: "table_unavailable" };
      }
      return {
        ok: false,
        message: result.errors
          ? Object.values(result.errors).flat().join(" ")
          : (result.message ?? "Impossible d’enregistrer la commande."),
        reason:
          result.status === 401
            ? "auth"
            : result.status === 403
              ? "forbidden"
              : "validation",
      };
    }

    return {
      ok: true,
      queued: true,
      message: "API indisponible, commande enregistrée localement.",
    };
  } catch {
    return {
      ok: true,
      queued: true,
      message: "API indisponible, commande enregistrée localement.",
    };
  }
}

export async function fetchOrdersAction() {
  const token = await getAccessToken();
  if (!token)
    return {
      ok: false as const,
      orders: [] as never[],
      denied: true,
      message: "Votre session a expiré. Reconnectez-vous.",
    };
  const result = await apiFetch<import("@/lib/ordering").Order[]>("/orders", {
    token,
  });
  if (!result.ok || !result.data)
    return {
      ok: false as const,
      orders: [] as never[],
      denied: result.status === 401 || result.status === 403,
      message:
        result.message ?? "Les commandes sont momentanément indisponibles.",
    };
  return {
    ok: true as const,
    orders: result.data,
    denied: false,
    message: null,
  };
}

export async function serveOrderAction(id: number) {
  const token = await getAccessToken();
  if (!token)
    return { ok: false, message: "Session expirée. Reconnectez-vous." };
  const result = await apiFetch(`/orders/${id}/serve`, {
    token,
    method: "POST",
  });
  if (!result.ok)
    return {
      ok: false,
      message: result.errors
        ? Object.values(result.errors).flat().join(" ")
        : (result.message ?? "Impossible de remettre cette commande."),
    };
  revalidatePath("/orders");
  return { ok: true };
}
