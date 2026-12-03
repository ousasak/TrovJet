import Link from "next/link";
import { cn } from "@/lib/utils";

type LogoProps = {
  className?: string;
  inverted?: boolean;
  variant?: "full" | "mark";
  size?: "sm" | "md" | "lg";
};

const imageClass = {
  sm: "h-7 sm:h-8",
  md: "h-8 sm:h-10",
  lg: "h-12 sm:h-14",
} as const;

export function Logo({ className, inverted = false, variant = "full", size = "md" }: LogoProps) {
  const src =
    variant === "mark"
      ? "/brand/trovjet-mark.png"
      : inverted
        ? "/brand/trovjet-logo-on-dark.png"
        : "/brand/trovjet-logo-transparent.png";

  return (
    <Link href="/" aria-label="TrovJet home" className={cn("inline-flex items-center", className)}>
      {/* eslint-disable-next-line @next/next/no-img-element */}
      <img
        src={src}
        alt="TrovJet — Fast · Fresh · For You"
        className={cn(
          "w-auto object-contain object-left",
          imageClass[size],
          variant === "mark" && "aspect-square object-center"
        )}
      />
    </Link>
  );
}
