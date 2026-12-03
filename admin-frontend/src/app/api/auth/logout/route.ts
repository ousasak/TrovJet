import { NextRequest, NextResponse } from "next/server";
import {
  clearAuthCookie,
  getAuthCookieToken,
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

  const token = await getAuthCookieToken();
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
  clearAuthCookie(response, request);
  return response;
}
