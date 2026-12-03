import * as React from "react";
import { cn } from "@/lib/utils";

export function Avatar({
  name,
  className,
}: {
  name?: string | null;
  className?: string;
}) {
  const initial = name?.trim().charAt(0).toUpperCase() || "A";
  return (
    <span
      className={cn(
        "grid h-8 w-8 shrink-0 place-items-center rounded-sm bg-primary text-xs font-bold text-white",
        className
      )}
    >
      {initial}
    </span>
  );
}
