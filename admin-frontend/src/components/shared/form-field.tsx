import type { ReactNode } from "react";
import { cn } from "@/lib/utils";

export function FormField({
  label,
  hint,
  error,
  className,
  children,
}: {
  label: string;
  hint?: string;
  error?: string;
  className?: string;
  children: ReactNode;
}) {
  return (
    <label className={cn("block space-y-1", className)}>
      <span className="block text-xs font-semibold text-foreground">{label}</span>
      {children}
      {hint && !error && <span className="block text-[11px] text-muted">{hint}</span>}
      {error && <span className="block text-[11px] font-medium text-error">{error}</span>}
    </label>
  );
}
