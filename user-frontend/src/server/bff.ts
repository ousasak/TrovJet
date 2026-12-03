import { cookies } from "next/headers";
import { NextRequest, NextResponse } from "next/server";

export const CUSTOMER_TOKEN_COOKIE = "trovjet_customer_token";

export function getUpstreamApiBaseUrl(): string {
  return (
    process.env.API_INTERNAL_URL ??
    process.env.NEXT_PUBLIC_API_URL ??
    process.env.NEXT_PUBLIC_API_BASE_URL ??
    "http://localhost:8007/api/v1"
  ).replace(/\/+$/, "");
}

export function shouldUseSecureCookie(request: NextRequest): boolean {
  if (process.env.NODE_ENV === "production") return true;
  const proto = request.headers.get("x-forwarded-proto") ?? request.nextUrl.protocol;
  return proto.replace(/:$/, "") === "https";
}

export function setCustomerCookie(
  response: NextResponse,
  request: NextRequest,
  token: string,
  maxAgeSeconds = 60 * 60 * 24 * 7
): void {
  response.cookies.set(CUSTOMER_TOKEN_COOKIE, token, {
    httpOnly: true,
    secure: shouldUseSecureCookie(request),
    sameSite: "lax",
    path: "/",
    maxAge: maxAgeSeconds,
  });
}

export function clearCustomerCookie(response: NextResponse, request: NextRequest): void {
  response.cookies.set(CUSTOMER_TOKEN_COOKIE, "", {
    httpOnly: true,
    secure: shouldUseSecureCookie(request),
    sameSite: "lax",
    path: "/",
    maxAge: 0,
  });
}

export async function getCustomerCookieToken(): Promise<string | null> {
  const store = await cookies();
  return store.get(CUSTOMER_TOKEN_COOKIE)?.value ?? null;
}

export function isSameOriginMutation(request: NextRequest): boolean {
  if (request.method === "GET" || request.method === "HEAD" || request.method === "OPTIONS") {
    return true;
  }

  const host = request.headers.get("host");
  const origin = request.headers.get("origin");
  if (!origin || !host) {
    return true;
  }

  try {
    return new URL(origin).host === host;
  } catch {
    return false;
  }
}
