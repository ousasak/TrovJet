export const API_BASE_URL = (
  process.env.NEXT_PUBLIC_API_URL ??
  process.env.NEXT_PUBLIC_API_BASE_URL ??
  "http://localhost:8007/api/v1"
).replace(/\/+$/, "");

export function resolveBackendMediaUrl(url: string | null | undefined): string | null {
  if (!url) return null;
  if (/^https?:\/\//i.test(url)) return url;
  if (url.startsWith("/storage/") || url.startsWith("storage/")) {
    const origin = API_BASE_URL.replace(/\/api\/v1\/?$/, "");
    return `${origin}${url.startsWith("/") ? "" : "/"}${url}`;
  }
  return url;
}
