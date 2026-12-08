import { apiFetch } from "@/lib/api";
import { getAccessToken } from "@/lib/session";

export async function POST(request: Request) {
  const origin = request.headers.get("origin");
  const host =
    request.headers.get("x-forwarded-host") ?? request.headers.get("host");
  let sameOrigin = false;
  try {
    sameOrigin = Boolean(origin && new URL(origin).host === host);
  } catch {
    /* Invalid origins are refused. */
  }
  if (!sameOrigin)
    return Response.json({ message: "Origine refusée." }, { status: 403 });
  const token = await getAccessToken();
  if (!token)
    return Response.json({ message: "Session expirée." }, { status: 401 });
  try {
    const body = await request.json();
    const result = await apiFetch("/printing/documents", {
      token,
      method: "POST",
      body,
    });
    return Response.json(
      result.ok
        ? result.data
        : {
            message: result.errors
              ? Object.values(result.errors).flat().join(" ")
              : (result.message ?? "Impression indisponible."),
          },
      {
        status: result.status || 503,
        headers: { "Cache-Control": "private, no-store" },
      },
    );
  } catch {
    return Response.json({ message: "Demande invalide." }, { status: 400 });
  }
}
