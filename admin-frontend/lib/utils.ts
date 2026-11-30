import { clsx, type ClassValue } from "clsx";
import { twMerge } from "tailwind-merge";

export const CAMBODIA_TIMEZONE = "Asia/Phnom_Penh";

export function cn(...inputs: ClassValue[]) {
  return twMerge(clsx(inputs));
}

export function formatUsd(amount: number): string {
  return `$${Number(amount || 0).toFixed(2)}`;
}

export function formatKhr(amountUsd: number, rate = 4100): string {
  const khr = Math.round((Number(amountUsd || 0) * rate) / 100) * 100;
  return `${khr.toLocaleString("en-US")} ៛`;
}

export function formatDateTime(iso: string | null | undefined, locale: "km" | "en"): string {
  if (!iso) return "—";
  const date = new Date(iso);
  if (Number.isNaN(date.getTime())) return "—";
  return new Intl.DateTimeFormat(locale === "km" ? "km-KH" : "en-US", {
    dateStyle: "medium",
    timeStyle: "short",
    timeZone: CAMBODIA_TIMEZONE,
  }).format(date);
}

export function formatDateInCambodia(date: Date): string {
  const parts = new Intl.DateTimeFormat("en-CA", {
    timeZone: CAMBODIA_TIMEZONE,
    year: "numeric",
    month: "2-digit",
    day: "2-digit",
  }).formatToParts(date);
  const year = parts.find((p) => p.type === "year")?.value ?? "2026";
  const month = parts.find((p) => p.type === "month")?.value ?? "01";
  const day = parts.find((p) => p.type === "day")?.value ?? "01";
  return `${year}-${month}-${day}`;
}

export function resolveMediaUrl(url: string | null | undefined, apiBaseUrl: string): string | null {
  if (!url) return null;
  if (/^https?:\/\//i.test(url) || url.startsWith("/brand/")) return url;
  const origin = apiBaseUrl.replace(/\/api\/v1\/?$/, "");
  return `${origin}${url.startsWith("/") ? "" : "/"}${url}`;
}
