export async function GET(request: Request) {
  return Response.redirect(new URL("/orders", request.url), 307);
}
