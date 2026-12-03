import type { LucideIcon } from "lucide-react";
import Link from "next/link";

export function StatCard({
  label,
  value,
  sub,
  icon: Icon,
  href,
}: {
  label: string;
  value: string;
  sub?: string;
  icon: LucideIcon;
  href?: string;
}) {
  const inner = (
    <div className="flex items-start justify-between gap-3">
      <div className="min-w-0">
        <p className="text-xs font-semibold uppercase tracking-wide text-muted">{label}</p>
        <p className="mt-1.5 font-[family-name:var(--font-display)] text-xl font-bold text-foreground sm:text-2xl">
          {value}
        </p>
        {sub && <p className="mt-1 truncate text-xs text-muted">{sub}</p>}
      </div>
      <div className="grid h-9 w-9 shrink-0 place-items-center rounded-sm bg-primary-soft text-primary transition-colors group-hover:bg-primary group-hover:text-white dark:bg-primary/20 dark:text-blue-300 dark:group-hover:bg-primary dark:group-hover:text-white">
        <Icon className="h-4 w-4" aria-hidden />
      </div>
    </div>
  );

  if (href) {
    return (
      <Link
        href={href}
        className="group rounded-[var(--radius)] border border-border bg-card p-4 transition-colors hover:border-primary/35"
      >
        {inner}
      </Link>
    );
  }

  return (
    <div className="rounded-[var(--radius)] border border-border bg-card p-4">
      {inner}
    </div>
  );
}
