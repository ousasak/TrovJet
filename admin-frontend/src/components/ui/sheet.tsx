"use client";

import { X } from "lucide-react";
import type { ReactNode } from "react";
import { cn } from "@/lib/utils";

export function Sheet({
  open,
  onClose,
  closeLabel = "Close",
  children,
  className,
}: {
  open: boolean;
  onClose: () => void;
  closeLabel?: string;
  children: ReactNode;
  className?: string;
}) {
  if (!open) return null;

  return (
    <div className="fixed inset-0 z-50 flex lg:hidden">
      <button
        type="button"
        aria-label={closeLabel}
        onClick={onClose}
        className="fixed inset-0 bg-foreground/40"
      />
      <aside
        className={cn(
          "relative z-10 h-full w-64 border-r border-border bg-card shadow-xl",
          className
        )}
      >
        <button
          type="button"
          aria-label={closeLabel}
          onClick={onClose}
          className="absolute right-3 top-3 grid h-8 w-8 place-items-center rounded-sm text-muted hover:bg-background"
        >
          <X className="h-4 w-4" aria-hidden />
        </button>
        {children}
      </aside>
    </div>
  );
}
