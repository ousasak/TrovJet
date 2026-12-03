import { NextRequest, NextResponse } from "next/server";
import {
  getUpstreamApiBaseUrl,
  isSameOriginMutation,
  setCustomerCookie,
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

  let upstream: Response;
  try {
    upstream = await fetch(`${getUpstreamApiBaseUrl()}/auth/register`, {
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
      { success: false, code: "ERR_UPSTREAM", message: "Registration service unavailable." },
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
      payload ?? { success: false, code: `ERR_${upstream.status}`, message: "Registration failed." },
      { status: upstream.status || 422 }
    );
  }

  const { user, token, expiresAt } = payload.data;
  const response = NextResponse.json(
    {
      success: true,
      message: payload.message ?? "Registered successfully",
      data: {
        user,
        expiresAt: expiresAt ?? null,
      },
    },
    { status: 201 }
  );

  setCustomerCookie(response, request, token);
  return response;
}
