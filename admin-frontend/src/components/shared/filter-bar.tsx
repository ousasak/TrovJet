"use client";

import { Search, X } from "lucide-react";
import { useEffect, useRef, type ReactNode } from "react";
import { useLanguage } from "@/components/providers/language-provider";
import { formatDateInCambodia } from "@/lib/format";
import { cn } from "@/lib/utils";

export type FilterOption = {
  value: string;
  label: string;
};

/** Consistent single-row toolbar container for table/list filters and actions. */
export function FilterBar({
  children,
  actions,
  className,
}: {
  children: ReactNode;
  actions?: ReactNode;
  className?: string;
}) {
  return (
    <div
      className={cn(
        "flex flex-wrap items-center justify-between gap-2.5 rounded-[var(--radius)] border border-border bg-card p-3.5",
        className
      )}
    >
      <div className="flex flex-1 flex-wrap items-center gap-2">{children}</div>
      {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
    </div>
  );
}

/** Auto-debounced search field with instant Enter submit and clear button. */
export function FilterSearch({
  value,
  onChange,
  onSearch,
  placeholder,
  delayMs = 250,
  className,
}: {
  value: string;
  onChange: (value: string) => void;
  onSearch?: (trimmed: string) => void;
  placeholder?: string;
  delayMs?: number;
  className?: string;
}) {
  const { t } = useLanguage();
  const onSearchRef = useRef(onSearch);
  const lastEmittedRef = useRef(value.trim());

  useEffect(() => {
    onSearchRef.current = onSearch;
  });

  useEffect(() => {
    if (!onSearchRef.current) return;
    const trimmed = value.trim();
    if (trimmed === lastEmittedRef.current) return;
    const timer = window.setTimeout(() => {
      lastEmittedRef.current = trimmed;
      onSearchRef.current?.(trimmed);
    }, delayMs);
    return () => window.clearTimeout(timer);
  }, [value, delayMs]);

  function handleClear() {
    onChange("");
    lastEmittedRef.current = "";
    onSearchRef.current?.("");
  }

  return (
    <div className={cn("relative min-w-[200px] flex-1 sm:max-w-xs", className)}>
      <Search
        className="pointer-events-none absolute left-2.5 top-2.5 h-4 w-4 text-muted"
        aria-hidden
      />
      <input
        type="text"
        value={value}
        onChange={(e) => onChange(e.target.value)}
        onKeyDown={(e) => {
          if (e.key === "Enter" && onSearchRef.current) {
            e.preventDefault();
            const trimmed = value.trim();
            lastEmittedRef.current = trimmed;
            onSearchRef.current(trimmed);
          }
        }}
        placeholder={placeholder ?? t("common.search")}
        aria-label={placeholder ?? t("common.search")}
        className="h-9 w-full rounded-sm border border-border bg-background pl-8 pr-8 text-xs text-foreground outline-none focus:border-primary focus:bg-card"
      />
      {value && (
        <button
          type="button"
          onClick={handleClear}
          aria-label={t("common.clearFilters")}
          className="absolute right-2 top-2 grid h-5 w-5 cursor-pointer place-items-center rounded-full text-muted hover:bg-card hover:text-foreground"
        >
          <X className="h-3.5 w-3.5" aria-hidden />
        </button>
      )}
    </div>
  );
}

/** Standard labeled dropdown filter so default "All" always explains what is filtered. */
export function FilterSelect({
  label,
  value,
  onChange,
  options,
  includeAll = true,
  allText,
  ariaLabel,
  className,
}: {
  label: string;
  value: string;
  onChange: (value: string) => void;
  options: FilterOption[];
  includeAll?: boolean;
  allText?: string;
  ariaLabel?: string;
  className?: string;
}) {
  const { t } = useLanguage();
  const resolvedAll = allText ?? t("common.all");

  return (
    <select
      value={value}
      onChange={(e) => onChange(e.target.value)}
      aria-label={ariaLabel ?? label}
      className={cn(
        "h-9 cursor-pointer rounded-sm border border-border bg-background px-3 text-xs font-semibold text-foreground outline-none focus:border-primary",
        className
      )}
    >
      {includeAll && (
        <option value="">
          {label}: {resolvedAll}
        </option>
      )}
      {options.map((opt) => (
        <option key={opt.value} value={opt.value}>
          {opt.label}
        </option>
      ))}
    </select>
  );
}

function getPresetDates(preset: "today" | "7d" | "30d"): { from: string; to: string } {
  const now = new Date();
  const to = formatDateInCambodia(now);
  const daysBack = preset === "today" ? 0 : preset === "7d" ? 6 : 29;
  const from = formatDateInCambodia(new Date(now.getTime() - daysBack * 86_400_000));
  return { from, to };
}

/** Compact date preset dropdown that expands native date pickers only for custom ranges. */
export function DateRangeFilter({
  dateFrom,
  dateTo,
  onChange,
}: {
  dateFrom: string;
  dateTo: string;
  onChange: (from: string, to: string) => void;
}) {
  const { t } = useLanguage();

  const today = getPresetDates("today");
  const week = getPresetDates("7d");
  const month = getPresetDates("30d");

  let preset: "" | "today" | "7d" | "30d" | "custom" = "";
  if (dateFrom === today.from && dateTo === today.to) {
    preset = "today";
  } else if (dateFrom === week.from && dateTo === week.to) {
    preset = "7d";
  } else if (dateFrom === month.from && dateTo === month.to) {
    preset = "30d";
  } else if (dateFrom || dateTo) {
    preset = "custom";
  }

  function handlePresetChange(next: string) {
    if (next === "") {
      onChange("", "");
    } else if (next === "today" || next === "7d" || next === "30d") {
      const range = getPresetDates(next);
      onChange(range.from, range.to);
    } else if (next === "custom") {
      onChange(dateFrom || today.from, dateTo || today.to);
    }
  }

  return (
    <div className="flex flex-wrap items-center gap-1.5">
      <select
        value={preset}
        onChange={(e) => handlePresetChange(e.target.value)}
        aria-label={t("common.dateRange")}
        className="h-9 cursor-pointer rounded-sm border border-border bg-background px-3 text-xs font-semibold text-foreground outline-none focus:border-primary"
      >
        <option value="">
          {t("common.dateRange")}: {t("common.all")}
        </option>
        <option value="today">{t("reports.presetToday")}</option>
        <option value="7d">{t("reports.presetWeek")}</option>
        <option value="30d">{t("reports.presetMonth")}</option>
        <option value="custom">{t("common.dateCustom")}</option>
      </select>

      {preset === "custom" && (
        <>
          <input
            type="date"
            value={dateFrom}
            onChange={(e) => onChange(e.target.value, dateTo)}
            aria-label={t("common.dateFrom")}
            className="h-9 rounded-sm border border-border bg-background px-2.5 text-xs font-medium outline-none focus:border-primary"
          />
          <input
            type="date"
            value={dateTo}
            onChange={(e) => onChange(dateFrom, e.target.value)}
            aria-label={t("common.dateTo")}
            className="h-9 rounded-sm border border-border bg-background px-2.5 text-xs font-medium outline-none focus:border-primary"
          />
        </>
      )}
    </div>
  );
}

/** Clear-all-filters button shown only when at least one filter is active. */
export function FilterResetButton({
  visible,
  onReset,
}: {
  visible: boolean;
  onReset: () => void;
}) {
  const { t } = useLanguage();
  if (!visible) return null;

  return (
    <button
      type="button"
      onClick={onReset}
      className="inline-flex h-9 cursor-pointer items-center gap-1 rounded-sm border border-border bg-background px-2.5 text-xs font-semibold text-muted transition-colors hover:border-primary hover:text-foreground"
    >
      <X className="h-3.5 w-3.5" aria-hidden />
      <span>{t("common.clearFilters")}</span>
    </button>
  );
}
