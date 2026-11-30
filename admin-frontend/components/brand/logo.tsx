import Link from "next/link";
import { API_BASE_URL } from "@/lib/api";
import { cn, resolveMediaUrl } from "@/lib/utils";

type LogoProps = {
  href?: string;
  className?: string;
  inverted?: boolean;
  size?: "sm" | "md" | "lg";
  shopName?: string;
  logoUrl?: string | null;
};

const sizeMap = {
  sm: "h-8",
  md: "h-9",
  lg: "h-12",
} as const;

export function Logo({
  href = "/",
  className,
  inverted = false,
  size = "md",
  shopName,
  logoUrl,
}: LogoProps) {
  const customLogo = resolveMediaUrl(logoUrl, API_BASE_URL);
  const defaultSrc = inverted
    ? "/brand/trovjet-logo-on-dark.png"
    : "/brand/trovjet-logo-transparent.png";

  if (customLogo && shopName) {
    return (
      <Link
        href={href}
        aria-label={shopName}
        className={cn("inline-flex items-center gap-2.5", className)}
      >
        {/* eslint-disable-next-line @next/next/no-img-element */}
        <img
          src={customLogo}
          alt={shopName}
          className={cn(
            "aspect-square rounded-xl border border-border object-cover",
            sizeMap[size]
          )}
        />
        <span className="truncate font-[family-name:var(--font-display)] text-sm font-bold text-foreground">
          {shopName}
        </span>
      </Link>
    );
  }

  return (
    <Link
      href={href}
      aria-label={shopName ?? "TrovJet Store Console"}
      className={cn("inline-flex items-center", className)}
    >
      {/* eslint-disable-next-line @next/next/no-img-element */}
      <img
        src={defaultSrc}
        alt={shopName ?? "TrovJet"}
        className={cn("w-auto object-contain object-left", sizeMap[size])}
      />
    </Link>
  );
}
