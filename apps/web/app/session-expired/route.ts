import { NextResponse } from "next/server";

import { ACCESS_COOKIE, EMAIL_OTP_COOKIE, REFRESH_COOKIE } from "@/lib/cookies";

const COOKIES = [ACCESS_COOKIE, REFRESH_COOKIE, EMAIL_OTP_COOKIE];

/**
 * Clears stale auth cookies when the API rejects a token that still exists in
 * the browser, then sends the user back to the sign-in page. Without this the
 * proxy would bounce between /dashboard (401) and /login (cookie present).
 */
export function GET(request: Request) {
  const response = NextResponse.redirect(new URL("/login", request.url));

  for (const name of COOKIES) {
    response.cookies.delete(name);
  }

  return response;
}
