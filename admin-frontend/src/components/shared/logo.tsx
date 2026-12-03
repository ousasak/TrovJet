import Link from "next/link";
import { API_BASE_URL } from "@/services/client";
import { cn, resolveMediaUrl } from "@/lib/utils";

type LogoProps = {
  href?: string;
  className?: string;
  inverted?: boolean;
  size?: "sm" | "md" | "lg";
  shopName?: string;
  logoUrl?: string | null;
  compact?: boolean;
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
  compact = false,
}: LogoProps) {
  const customLogo = resolveMediaUrl(logoUrl, API_BASE_URL);
  const defaultSrc = compact
    ? "/brand/trovjet-mark.svg"
    : inverted
      ? "/brand/trovjet-logo-on-dark.png"
      : "/brand/trovjet-logo-transparent.png";

  if (customLogo && shopName) {
    return (
      <Link
        href={href}
        aria-label={shopName}
        title={shopName}
        className={cn("inline-flex items-center gap-2.5", className)}
      >
        {/* eslint-disable-next-line @next/next/no-img-element */}
        <img
          src={customLogo}
          alt={shopName}
          className={cn(
            "aspect-square rounded-sm border border-border object-cover",
            sizeMap[size]
          )}
        />
        {!compact && (
          <span className="truncate font-[family-name:var(--font-display)] text-sm font-bold text-foreground">
            {shopName}
          </span>
        )}
      </Link>
    );
  }

  return (
    <Link
      href={href}
      aria-label={shopName ?? "TrovJet Store Console"}
      title={shopName ?? "TrovJet"}
      className={cn("inline-flex items-center", className)}
    >
      {compact || inverted ? (
        // eslint-disable-next-line @next/next/no-img-element
        <img
          src={defaultSrc}
          alt={shopName ?? "TrovJet"}
          className={cn(
            compact ? "aspect-square w-8 object-contain" : "w-auto object-contain object-left",
            sizeMap[size]
          )}
        />
      ) : (
        <>
          {/* eslint-disable-next-line @next/next/no-img-element */}
          <img
            src="/brand/trovjet-logo-transparent.png"
            alt={shopName ?? "TrovJet"}
            className={cn("w-auto object-contain object-left dark:hidden", sizeMap[size])}
          />
          {/* eslint-disable-next-line @next/next/no-img-element */}
          <img
            src="/brand/trovjet-logo-on-dark.png"
            alt={shopName ?? "TrovJet"}
            className={cn("hidden w-auto object-contain object-left dark:block", sizeMap[size])}
          />
        </>
      )}
    </Link>
  );
}
