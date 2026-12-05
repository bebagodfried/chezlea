import { getAccessToken } from "@/lib/session";
export async function GET(
  _request: Request,
  { params }: { params: Promise<{ id: string }> },
) {
  const { id } = await params;
  if (!/^[1-9]\d*$/.test(id)) return new Response(null, { status: 404 });
  const token = await getAccessToken();
  if (!token) return new Response(null, { status: 401 });
  const base = (process.env.API_URL ?? "http://127.0.0.1:8000").replace(
    /\/+$/,
    "",
  );
  try {
    const result = await fetch(`${base}/api/v1/articles/${id}/photo`, {
      headers: {
        Authorization: `Bearer ${token}`,
        Accept: "image/jpeg,image/png,image/webp",
      },
      cache: "no-store",
    });
    if (!result.ok) return new Response(null, { status: result.status });
    const type = result.headers.get("Content-Type")?.split(";")[0];
    if (!type || !["image/jpeg", "image/png", "image/webp"].includes(type))
      return new Response(null, { status: 415 });
    return new Response(result.body, {
      headers: {
        "Content-Type": type,
        "Cache-Control": "private, no-store",
        "X-Content-Type-Options": "nosniff",
        "Content-Security-Policy": "default-src 'none'; sandbox",
      },
    });
  } catch {
    return new Response(null, { status: 503 });
  }
}
