"use client";

import type { ReactNode } from "react";
import { cn } from "@/lib/utils";

export function DropdownMenu({
  children,
  className,
}: {
  children: ReactNode;
  className?: string;
}) {
  return (
    <div
      role="menu"
      className={cn(
        "rounded-md border border-border bg-card p-1.5 shadow-lg",
        className
      )}
    >
      {children}
    </div>
  );
}
