import { NextRequest, NextResponse } from "next/server";
import {
  ADMIN_ALLOWED_ROLES,
  getUpstreamApiBaseUrl,
  isSameOriginMutation,
  setAuthCookie,
} from "@/server/bff";

export async function POST(request: NextRequest) {
  if (!isSameOriginMutation(request)) {
    return NextResponse.json(
      { success: false, code: "ERR_FORBIDDEN", message: "Cross-origin request rejected." },
      { status: 403 }
    );
  }

  let body: unknown;
  try {
    body = await request.json();
  } catch {
    return NextResponse.json(
      { success: false, code: "ERR_BAD_REQUEST", message: "Invalid JSON payload." },
      { status: 400 }
    );
  }

  const apiBase = getUpstreamApiBaseUrl();
  let upstream: Response;
  try {
    upstream = await fetch(`${apiBase}/auth/login`, {
      method: "POST",
      headers: {
        Accept: "application/json",
        "Content-Type": "application/json",
      },
      body: JSON.stringify(body),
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
    message?: string;
    code?: string;
    error_id?: string;
    errors?: Record<string, string[]>;
    data?: {
      user?: { role?: string; [key: string]: unknown };
      token?: string;
      expiresAt?: string;
    };
  } | null;

  if (!upstream.ok || !payload?.success || !payload.data?.token || !payload.data.user) {
    return NextResponse.json(
      payload ?? { success: false, code: `ERR_${upstream.status}`, message: "Login failed." },
      { status: upstream.status || 401 }
    );
  }

  const { user, token, expiresAt } = payload.data;
  if (!user.role || !ADMIN_ALLOWED_ROLES.has(user.role)) {
    await fetch(`${apiBase}/auth/logout`, {
      method: "POST",
      headers: {
        Accept: "application/json",
        Authorization: `Bearer ${token}`,
      },
      cache: "no-store",
    }).catch(() => null);

    return NextResponse.json(
      { success: false, code: "ERR_ROLE_FORBIDDEN", message: "Administrator or staff role required." },
      { status: 403 }
    );
  }

  const response = NextResponse.json({
    success: true,
    message: payload.message ?? "Logged in successfully",
    data: {
      user,
      expiresAt: expiresAt ?? null,
    },
  });

  setAuthCookie(response, request, token, 60 * 60 * 12);
  return response;
}
