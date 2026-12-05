"use server";

import { revalidatePath } from "next/cache";

import { apiFetch } from "@/lib/api";
import { getAccessToken } from "@/lib/session";

export type CartItem = {
  id: number;
  name: string;
  price: number;
  qty: number;
};

export type SubmitOrderInput = {
  cle_idempotence: string;
  type: "sur_place" | "a_emporter";
  table_id: number | null;
  commentaire: string | null;
  items: {
    article_id: number;
    quantity: number;
    name: string;
    price: number;
  }[];
};

export type SubmitOrderResult =
  | { ok: true; queued: false; orderId: number }
  | { ok: true; queued: true; message: string }
  | { ok: false; message: string };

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
    return { ok: false, message: "Session expirée. Reconnectez-vous." };
  }

  try {
    const result = await apiFetch<{ id: number }>("/orders", {
      method: "POST",
      token,
      body: {
        cle_idempotence: input.cle_idempotence,
        type: input.type,
        table_id: input.table_id,
        commentaire: input.commentaire,
        items: input.items.map((item) => ({
          article_id: item.article_id,
          quantity: item.quantity,
        })),
      },
    });

    if (result.ok && result.data) {
      revalidatePath("/orders");
      return { ok: true, queued: false, orderId: result.data.id };
    }

    if (result.status >= 400 && result.status < 500) {
      return {
        ok: false,
        message: result.message ?? "Impossible d'enregistrer la commande.",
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
  if (!token) {
    return { ok: false as const, orders: [] as never[], auth: false };
  }
  try {
    const result = await apiFetch<unknown[]>("/orders", { token });
    if (!result.ok || !result.data) {
      return {
        ok: false as const,
        orders: [] as never[],
        auth: result.status !== 401,
      };
    }
    return { ok: true as const, orders: result.data, auth: true };
  } catch {
    return { ok: false as const, orders: [] as never[], auth: true };
  }
}
