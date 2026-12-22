import { apiFetch } from "@/lib/api";
import type { Order } from "@/lib/ordering";
import { canCreateOrders } from "@/lib/roles";
import { getSessionUser } from "@/lib/session";
import { selectTableTicketOrders } from "@/lib/table-ticket";

export async function GET(request: Request) {
  const headers = {
    "Cache-Control": "private, no-store",
    "X-Content-Type-Options": "nosniff",
  };
  const session = await getSessionUser();
  if (session.kind !== "authenticated")
    return new Response("Authentification requise", {
      status: session.kind === "error" ? 503 : 401,
      headers,
    });
  if (!session.user.active || !canCreateOrders(session.user.roles))
    return new Response("Accès refusé", { status: 403, headers });
  const params = new URL(request.url).searchParams;
  const table = params.get("table");
  const order = params.get("order");
  if (
    Boolean(table) === Boolean(order) ||
    !/^[1-9]\d*$/.test(table || order || "")
  )
    return new Response("Sélectionnez une table ou une commande", {
      status: 400,
      headers,
    });
  const result = await apiFetch<Order[]>("/orders?include_served=1", {
    token: session.token,
  });
  if (!result.ok)
    return new Response("Ticket indisponible", {
      status: result.status || 503,
      headers,
    });
  const orders = selectTableTicketOrders(result.data ?? [], session.user.id, {
    table,
    order,
  });
  if (!orders.length)
    return new Response("Ticket introuvable", { status: 404, headers });
  const apiBase = (process.env.API_URL ?? "http://127.0.0.1:8000").replace(
    /\/+$/,
    "",
  );
  try {
    const preview = await fetch(
      `${apiBase}/api/v1/printing/documents/preview`,
      {
        method: "POST",
        headers: {
          Accept: "text/html",
          Authorization: `Bearer ${session.token}`,
          "Content-Type": "application/json",
        },
        body: JSON.stringify({ type: "table", order_ids: orders.map((item) => item.id) }),
        cache: "no-store",
      },
    );
    if (!preview.ok)
      return new Response("Ticket indisponible", {
        status: preview.status || 503,
        headers,
      });
    return new Response(preview.body, {
      headers: {
        ...headers,
        "Content-Type": "text/html; charset=utf-8",
        "Content-Security-Policy":
          preview.headers.get("Content-Security-Policy") ??
          "default-src 'none'; frame-ancestors 'none'",
      },
    });
  } catch {
    return new Response("Ticket indisponible", { status: 503, headers });
  }
}
