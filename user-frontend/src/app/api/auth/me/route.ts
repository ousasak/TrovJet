import { NextRequest, NextResponse } from "next/server";
import {
  clearCustomerCookie,
  getCustomerCookieToken,
  getUpstreamApiBaseUrl,
} from "@/server/bff";

export async function GET(request: NextRequest) {
  const token = await getCustomerCookieToken();
  if (!token) {
    return NextResponse.json(
      { success: false, code: "ERR_UNAUTHENTICATED", message: "Unauthenticated" },
      { status: 401 }
    );
  }

  let upstream: Response;
  try {
    upstream = await fetch(`${getUpstreamApiBaseUrl()}/auth/me`, {
      method: "GET",
      headers: {
        Accept: "application/json",
        Authorization: `Bearer ${token}`,
      },
      cache: "no-store",
    });
  } catch {
    return NextResponse.json(
      { success: false, code: "ERR_UPSTREAM", message: "Authentication service unavailable." },
      { status: 502 }
    );
  }

  const payload = (await upstream.json().catch(() => null)) as {
    success?: boolean;
    data?: { role?: string; [key: string]: unknown };
  } | null;

  if (!upstream.ok || !payload?.success || !payload.data) {
    const res = NextResponse.json(
      payload ?? { success: false, code: `ERR_${upstream.status}`, message: "Unauthenticated" },
      { status: upstream.status || 401 }
    );
    if (upstream.status === 401) {
      clearCustomerCookie(res, request);
    }
    return res;
  }

  if (payload.data.role !== "customer") {
    const res = NextResponse.json(
      { success: false, code: "ROLE_NOT_CUSTOMER", message: "Forbidden" },
      { status: 403 }
    );
    clearCustomerCookie(res, request);
    return res;
  }

  return NextResponse.json(payload);
}
