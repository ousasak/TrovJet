import { NextRequest, NextResponse } from "next/server";
import {
  clearAuthCookie,
  getAuthCookieToken,
  getUpstreamApiBaseUrl,
  isSameOriginMutation,
} from "@/server/bff";

async function handleProxy(
  request: NextRequest,
  context: { params: Promise<{ path: string[] }> }
) {
  if (!isSameOriginMutation(request)) {
    return NextResponse.json(
      { success: false, code: "ERR_FORBIDDEN", message: "Cross-origin request rejected." },
      { status: 403 }
    );
  }

  const { path } = await context.params;
  const targetPath = path.map((segment) => encodeURIComponent(segment)).join("/");
  const search = request.nextUrl.search;
  const upstreamUrl = `${getUpstreamApiBaseUrl()}/${targetPath}${search}`;

  const token = await getAuthCookieToken();
  const headers = new Headers();
  const accept = request.headers.get("accept");
  const contentType = request.headers.get("content-type");
  const xRequestedWith = request.headers.get("x-requested-with");

  headers.set("Accept", accept ?? "application/json");
  if (contentType) headers.set("Content-Type", contentType);
  if (xRequestedWith) headers.set("X-Requested-With", xRequestedWith);
  if (token) headers.set("Authorization", `Bearer ${token}`);

  const hasBody = request.method !== "GET" && request.method !== "HEAD";
  const body = hasBody ? await request.arrayBuffer() : undefined;

  let upstream: Response;
  try {
    upstream = await fetch(upstreamUrl, {
      method: request.method,
      headers,
      body: body && body.byteLength > 0 ? body : undefined,
      cache: "no-store",
    });
  } catch {
    return NextResponse.json(
      { success: false, code: "ERR_UPSTREAM", message: "Upstream API unavailable." },
      { status: 502 }
    );
  }

  const responseHeaders = new Headers();
  const upstreamType = upstream.headers.get("content-type");
  const upstreamDisposition = upstream.headers.get("content-disposition");
  if (upstreamType) responseHeaders.set("Content-Type", upstreamType);
  if (upstreamDisposition) responseHeaders.set("Content-Disposition", upstreamDisposition);
  responseHeaders.set("Cache-Control", "no-store, no-cache, must-revalidate");

  const responseBody = await upstream.arrayBuffer();
  const response = new NextResponse(responseBody, {
    status: upstream.status,
    headers: responseHeaders,
  });

  const skipAuthClear = request.headers.get("x-skip-auth-clear") === "1";
  if (upstream.status === 401 && !skipAuthClear) {
    clearAuthCookie(response, request);
  }

  return response;
}

export const GET = handleProxy;
export const POST = handleProxy;
export const PUT = handleProxy;
export const PATCH = handleProxy;
export const DELETE = handleProxy;
