import { getAccessToken } from "@/lib/session";
export async function GET(
  _request: Request,
  { params }: { params: Promise<{ id: string }> },
) {
  const { id } = await params;
  if (!/^\d+$/.test(id))
    return new Response("Rapport introuvable", { status: 404 });
  const token = await getAccessToken();
  if (!token) return new Response("Authentification requise", { status: 401 });
  const base = (process.env.API_URL ?? "http://127.0.0.1:8000").replace(
    /\/+$/,
    "",
  );
  try {
    const result = await fetch(`${base}/api/v1/caisse/${id}/rapport`, {
      headers: { Accept: "text/html", Authorization: `Bearer ${token}` },
      cache: "no-store",
    });
    if (!result.ok)
      return new Response("Rapport indisponible ou accès refusé", {
        status: result.status,
      });
    return new Response(result.body, {
      headers: {
        "Content-Type": "text/html; charset=utf-8",
        "Cache-Control": "private, no-store",
        "Content-Security-Policy":
          result.headers.get("Content-Security-Policy") ??
          "default-src 'none'; frame-ancestors 'none'",
        "X-Content-Type-Options": "nosniff",
      },
    });
  } catch {
    return new Response("Rapport indisponible", { status: 503 });
  }
}
