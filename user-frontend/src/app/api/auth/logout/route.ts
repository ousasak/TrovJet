import { NextRequest, NextResponse } from "next/server";
import {
  clearCustomerCookie,
  getCustomerCookieToken,
  getUpstreamApiBaseUrl,
  isSameOriginMutation,
} from "@/server/bff";

export async function POST(request: NextRequest) {
  if (!isSameOriginMutation(request)) {
    return NextResponse.json(
      { success: false, code: "ERR_FORBIDDEN", message: "Cross-origin request rejected." },
      { status: 403 }
    );
  }

  const token = await getCustomerCookieToken();
  if (token) {
    await fetch(`${getUpstreamApiBaseUrl()}/auth/logout`, {
      method: "POST",
      headers: {
        Accept: "application/json",
        Authorization: `Bearer ${token}`,
      },
      cache: "no-store",
    }).catch(() => null);
  }

  const response = NextResponse.json({
    success: true,
    message: "Logged out successfully",
    data: null,
  });
  clearCustomerCookie(response, request);
  return response;
}
