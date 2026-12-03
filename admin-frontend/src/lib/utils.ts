import { clsx, type ClassValue } from "clsx";
import { twMerge } from "tailwind-merge";

export {
  CAMBODIA_TIMEZONE,
  formatDateInCambodia,
  formatDateTime,
  formatKhr,
  formatUsd,
  resolveMediaUrl,
} from "./format";

export function cn(...inputs: ClassValue[]) {
  return twMerge(clsx(inputs));
}
