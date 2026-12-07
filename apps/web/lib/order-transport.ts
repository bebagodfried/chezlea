import type {
  SubmitOrderInput,
  SubmitOrderResult,
} from "../app/actions/orders";
import type { Order } from "./ordering";

function connection(online: boolean) {
  if (typeof window !== "undefined")
    window.dispatchEvent(
      new CustomEvent("chezlea:connection", { detail: online }),
    );
}

export async function submitOrderRequest(
  input: SubmitOrderInput,
): Promise<SubmitOrderResult> {
  try {
    const response = await fetch("/mobile/orders", {
      method: "POST",
      credentials: "same-origin",
      cache: "no-store",
      headers: { "Content-Type": "application/json", "X-ChezLea-Offline": "1" },
      body: JSON.stringify(input),
      signal: AbortSignal.timeout(8000),
    });
    const result = await response.json();
    if (response.status >= 500) throw new Error("Unavailable");
    connection(true);
    if (!response.ok)
      return {
        ok: false,
        message: result.message ?? "Envoi refusé.",
        reason: result.reason,
      };
    if (!result.ok || result.queued || !Number.isSafeInteger(result.orderId))
      throw new Error("Invalid acknowledgement");
    return result;
  } catch {
    connection(false);
    return {
      ok: true,
      queued: true,
      message:
        "Serveur indisponible. La commande est conservée sur cet appareil, en attente d’envoi.",
    };
  }
}

export async function fetchServerOrders() {
  try {
    const response = await fetch("/mobile/orders", {
      cache: "no-store",
      credentials: "same-origin",
      signal: AbortSignal.timeout(8000),
    });
    const result = await response.json();
    connection(response.status > 0 && response.status < 500);
    if (!response.ok || !Array.isArray(result.orders))
      return {
        ok: false as const,
        orders: [],
        denied: response.status === 401 || response.status === 403,
        message: result.message ?? "Serveur indisponible.",
      };
    return {
      ok: true as const,
      orders: result.orders as Order[],
      denied: false,
      message: null,
    };
  } catch {
    connection(false);
    return {
      ok: false as const,
      orders: [],
      denied: false,
      message: "Serveur indisponible.",
    };
  }
}
