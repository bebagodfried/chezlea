import { salesQueryKeys } from "@/lib/sales";
import { getAccessToken } from "@/lib/session";

export async function GET(request: Request) {
  const token = await getAccessToken();
  if (!token)
    return Response.json(
      { message: "Authentification requise." },
      { status: 401 },
    );
  const input = new URL(request.url).searchParams;
  const query = new URLSearchParams();
  for (const key of [...salesQueryKeys, "format", "view"])
    if (input.has(key)) query.set(key, input.get(key) ?? "");
  const base = (process.env.API_URL ?? "http://127.0.0.1:8000").replace(
    /\/+$/,
    "",
  );
  try {
    const result = await fetch(`${base}/api/v1/reports/sales/export?${query}`, {
      headers: {
        Accept: "application/json",
        Authorization: `Bearer ${token}`,
      },
      cache: "no-store",
      signal: AbortSignal.timeout(120000),
    });
    if (!result.ok) {
      const error = await result.json().catch(() => null);
      const errors = error?.errors as Record<string, string[]> | undefined;
      return Response.json(
        {
          message: errors
            ? Object.values(errors).flat().join(" ")
            : result.status === 403
              ? "Accès refusé. Vérifiez votre session et votre caisse."
              : "L’export est indisponible. Réessayez.",
        },
        {
          status: result.status,
          headers: { "Cache-Control": "private, no-store" },
        },
      );
    }
    const type = result.headers.get("content-type") ?? "";
    if (!type.startsWith("application/pdf") && !type.startsWith("text/csv"))
      return Response.json(
        { message: "Format d’export inattendu." },
        { status: 502 },
      );
    return new Response(result.body, {
      headers: {
        "Content-Type": type,
        "Content-Disposition":
          result.headers.get("content-disposition") ?? "attachment",
        "Cache-Control": "private, no-store",
        "X-Content-Type-Options": "nosniff",
      },
    });
  } catch {
    return Response.json(
      { message: "Impossible de joindre l’API pour générer l’export." },
      { status: 503 },
    );
  }
}
