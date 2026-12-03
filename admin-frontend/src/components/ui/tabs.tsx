"use client";

import { cn } from "@/lib/utils";

export function Tabs({
  items,
  value,
  onValueChange,
  className,
}: {
  items: Array<{ value: string; label: string }>;
  value: string;
  onValueChange: (value: string) => void;
  className?: string;
}) {
  return (
    <div className={cn("flex flex-wrap gap-1.5", className)} role="tablist">
      {items.map((item) => {
        const active = item.value === value;
        return (
          <button
            key={item.value}
            type="button"
            role="tab"
            aria-selected={active}
            onClick={() => onValueChange(item.value)}
            className={cn(
              "inline-flex h-8 cursor-pointer items-center rounded-sm border px-3 text-xs font-semibold transition-colors",
              active
                ? "border-primary bg-primary text-white"
                : "border-border bg-card text-muted hover:bg-background hover:text-foreground"
            )}
          >
            {item.label}
          </button>
        );
      })}
    </div>
  );
}
