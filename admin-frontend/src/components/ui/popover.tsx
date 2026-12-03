"use client";

import type { ReactNode } from "react";
import { cn } from "@/lib/utils";

export function Popover({
  open,
  children,
  className,
}: {
  open: boolean;
  children: ReactNode;
  className?: string;
}) {
  if (!open) return null;
  return (
    <div
      className={cn(
        "absolute z-40 mt-1.5 rounded-md border border-border bg-card p-2 shadow-lg",
        className
      )}
    >
      {children}
    </div>
  );
}
