import { apiFetch } from "@/lib/api";
import { getAccessToken } from "@/lib/session";
export async function GET(
  _request: Request,
  { params }: { params: Promise<{ id: string }> },
) {
  const { id } = await params;
  if (!/^\d+$/.test(id))
    return new Response("Reçu introuvable", { status: 404 });
  const token = await getAccessToken();
  if (!token) return new Response("Authentification requise", { status: 401 });
  const result = await apiFetch<string>(`/encaissements/${id}/recu`, { token });
  if (!result.ok || typeof result.data !== "string")
    return new Response("Reçu indisponible ou accès refusé", {
      status: result.status || 503,
    });
  return new Response(result.data, {
    headers: {
      "Content-Type": "text/html; charset=utf-8",
      "Cache-Control": "private, no-store",
      "Content-Security-Policy":
        "default-src 'none'; style-src 'unsafe-inline'; img-src 'self' data:; script-src 'none'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'",
      "X-Content-Type-Options": "nosniff",
    },
  });
}
