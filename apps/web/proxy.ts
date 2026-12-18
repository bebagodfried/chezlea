import { type NextRequest, NextResponse } from "next/server";

import {
  ACCESS_COOKIE,
  cookiesUseSecureFlag,
  REFRESH_COOKIE,
} from "@/lib/cookies";

const PROTECTED_PREFIXES = [
  "/audit",
  "/corrections",
  "/kitchen",
  "/dashboard",
  "/verify-email",
  "/register",
  "/orders",
  "/tables",
  "/articles",
  "/users",
  "/sales",
  "/account",
  "/inventory",
  "/caisse",
  "/printing",
];
const AUTH_PAGES = ["/login", "/forgot-password"];

const API_BASE_URL = (process.env.API_URL ?? "http://127.0.0.1:8000").replace(
  /\/+$/,
  "",
);
const REFRESH_MAX_AGE = 60 * 60 * 24 * 7;

type TokenPair = {
  access_token: string;
  refresh_token: string;
  expires_in: number;
};

async function refreshSession(refreshToken: string): Promise<TokenPair | null> {
  try {
    const response = await fetch(`${API_BASE_URL}/api/v1/auth/refresh`, {
      method: "POST",
      headers: {
        Accept: "application/json",
        Authorization: `Bearer ${refreshToken}`,
      },
      cache: "no-store",
    });

    if (!response.ok) {
      return null;
    }

    const payload: unknown = await response.json();

    if (!payload || typeof payload !== "object") {
      return null;
    }

    const tokens = payload as Partial<TokenPair>;

    if (
      typeof tokens.access_token !== "string" ||
      typeof tokens.refresh_token !== "string"
    ) {
      return null;
    }

    return {
      access_token: tokens.access_token,
      refresh_token: tokens.refresh_token,
      expires_in:
        typeof tokens.expires_in === "number" && tokens.expires_in > 0
          ? tokens.expires_in
          : 7200,
    };
  } catch {
    return null;
  }
}

function withRefreshedSession(request: NextRequest, tokens: TokenPair) {
  const secure = cookiesUseSecureFlag();
  const headers = new Headers(request.headers);
  const cookies = request.cookies
    .getAll()
    .filter(
      (cookie) =>
        cookie.name !== ACCESS_COOKIE && cookie.name !== REFRESH_COOKIE,
    );

  cookies.push({ name: ACCESS_COOKIE, value: tokens.access_token });
  cookies.push({ name: REFRESH_COOKIE, value: tokens.refresh_token });

  headers.set(
    "cookie",
    cookies
      .map((cookie) => `${cookie.name}=${encodeURIComponent(cookie.value)}`)
      .join("; "),
  );

  const response = NextResponse.next({ request: { headers } });

  response.cookies.set({
    name: ACCESS_COOKIE,
    value: tokens.access_token,
    httpOnly: true,
    sameSite: "lax",
    secure,
    path: "/",
    maxAge: Math.max(tokens.expires_in, 60),
    priority: "high",
  });

  response.cookies.set({
    name: REFRESH_COOKIE,
    value: tokens.refresh_token,
    httpOnly: true,
    sameSite: "lax",
    secure,
    path: "/",
    maxAge: REFRESH_MAX_AGE,
    priority: "high",
  });

  return response;
}

export async function proxy(request: NextRequest) {
  const { pathname, search } = request.nextUrl;
  const accessToken = request.cookies.get(ACCESS_COOKIE)?.value;
  const refreshToken = request.cookies.get(REFRESH_COOKIE)?.value;
  const isProtected =
    pathname === "/" ||
    PROTECTED_PREFIXES.some((prefix) => pathname.startsWith(prefix));
  const isAuthPage = AUTH_PAGES.includes(pathname);

  if (isProtected) {
    if (accessToken) {
      return NextResponse.next();
    }

    if (refreshToken) {
      const tokens = await refreshSession(refreshToken);

      if (tokens) {
        return withRefreshedSession(request, tokens);
      }
    }

    const loginUrl = new URL("/login", request.url);
    loginUrl.searchParams.set("next", `${pathname}${search}`);

    const response = NextResponse.redirect(loginUrl);

    if (refreshToken) {
      response.cookies.delete(REFRESH_COOKIE);
    }

    return response;
  }

  if (isAuthPage && accessToken) {
    return NextResponse.redirect(new URL("/", request.url));
  }

  return NextResponse.next();
}

export const config = {
  matcher: [
    "/",
    "/audit/:path*",
    "/corrections/:path*",
    "/kitchen/:path*",
    "/dashboard/:path*",
    "/verify-email",
    "/login",
    "/register",
    "/forgot-password",
    "/orders/:path*",
    "/tables/:path*",
    "/articles/:path*",
    "/users/:path*",
    "/sales/:path*",
    "/account/:path*",
    "/inventory/:path*",
    "/caisse/:path*",
    "/printing/:path*",
  ],
};
