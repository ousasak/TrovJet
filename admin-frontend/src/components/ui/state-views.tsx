"use client";

import { AlertTriangle, ChevronLeft, ChevronRight, Inbox, RefreshCw } from "lucide-react";
import { Button } from "@/components/ui/button";
import { formatSafeApiError } from "@/services/client";
import { useLanguage } from "@/components/providers/language-provider";
import { cn } from "@/lib/utils";
import type { PaginationMeta } from "@/types";

export function LoadingSkeleton({ rows = 4 }: { rows?: number }) {
  return (
    <div className="space-y-3" aria-busy="true">
      {Array.from({ length: rows }).map((_, index) => (
        <div
          key={index}
          className="h-16 w-full animate-pulse rounded-[var(--radius)] border border-border bg-card"
        />
      ))}
    </div>
  );
}

export function ErrorState({
  message,
  onRetry,
}: {
  message?: string | null;
  onRetry?: () => void;
}) {
  const { t } = useLanguage();
  const safeMessage = message ? formatSafeApiError(message, 0) : null;
  const isCodeOnly = Boolean(
    safeMessage &&
      (safeMessage.startsWith("Server error [") || safeMessage.startsWith("Request error ["))
  );

  return (
    <div className="flex flex-col items-center justify-center rounded-[var(--radius)] border border-error/25 bg-card px-6 py-12 text-center">
      <div className="mb-3 grid h-12 w-12 place-items-center rounded-full bg-error/10 text-error">
        <AlertTriangle className="h-6 w-6" aria-hidden />
      </div>
      <p className="text-base font-semibold text-foreground">{t("common.errorTitle")}</p>
      {isCodeOnly ? (
        <div className="mt-2 max-w-md space-y-2">
          <p className="text-xs text-muted">{t("common.serverErrorHint")}</p>
          <span className="inline-block rounded-sm border border-error/25 bg-error/5 px-2.5 py-1 font-mono text-xs font-bold text-error">
            {safeMessage}
          </span>
        </div>
      ) : (
        safeMessage && <p className="mt-1 max-w-md text-sm text-muted">{safeMessage}</p>
      )}
      {onRetry && (
        <Button onClick={onRetry} variant="outline" size="sm" className="mt-4">
          <RefreshCw className="h-4 w-4" aria-hidden />
          {t("common.retry")}
        </Button>
      )}
    </div>
  );
}

export function EmptyState({
  title,
  actionLabel,
  onAction,
}: {
  title?: string;
  actionLabel?: string;
  onAction?: () => void;
}) {
  const { t } = useLanguage();

  return (
    <div className="flex flex-col items-center justify-center rounded-[var(--radius)] border border-border bg-card px-6 py-12 text-center">
      <div className="mb-3 grid h-12 w-12 place-items-center rounded-full bg-primary-soft text-primary">
        <Inbox className="h-6 w-6" aria-hidden />
      </div>
      <p className="text-sm font-medium text-muted">{title ?? t("common.emptyTitle")}</p>
      {actionLabel && onAction && (
        <Button onClick={onAction} variant="outline" size="sm" className="mt-4">
          {actionLabel}
        </Button>
      )}
    </div>
  );
}

const BADGE_STYLES: Record<string, string> = {
  approved: "bg-success/10 text-success border-success/20",
  active: "bg-success/10 text-success border-success/20",
  available: "bg-success/10 text-success border-success/20",
  DELIVERED: "bg-success/10 text-success border-success/20",
  PAID: "bg-success/10 text-success border-success/20",
  SERVED: "bg-success/10 text-success border-success/20",
  COMPLETED: "bg-success/10 text-success border-success/20",
  SUCCESS: "bg-success/10 text-success border-success/20",
  OPEN: "bg-success/10 text-success border-success/20",
  APPROVED: "bg-primary-soft text-primary border-primary/20",
  pending: "bg-warning/10 text-warning border-warning/20",
  PENDING: "bg-warning/10 text-warning border-warning/20",
  PENDING_APPROVAL: "bg-warning/10 text-warning border-warning/20",
  NEW: "bg-warning/10 text-warning border-warning/20",
  ACCEPTED: "bg-primary-soft text-primary border-primary/20",
  CONFIRMED: "bg-primary-soft text-primary border-primary/20",
  PREPARING: "bg-primary-soft text-primary border-primary/20",
  PROCESSING: "bg-primary-soft text-primary border-primary/20",
  PARTIALLY_PAID: "bg-secondary/20 text-warning border-secondary/40",
  READY: "bg-secondary/20 text-warning border-secondary/40",
  OUT_FOR_DELIVERY: "bg-primary-soft text-primary border-primary/20",
  REJECTED: "bg-error/10 text-error border-error/20",
  rejected: "bg-error/10 text-error border-error/20",
  suspended: "bg-error/10 text-error border-error/20",
  CANCELLED: "bg-error/10 text-error border-error/20",
  FAILED: "bg-error/10 text-error border-error/20",
  VOIDED: "bg-muted/10 text-muted border-border",
  REFUNDED: "bg-warning/10 text-warning border-warning/20",
  PARTIALLY_REFUNDED: "bg-warning/10 text-warning border-warning/20",
  CLOSED: "bg-muted/10 text-muted border-border",
  inactive: "bg-muted/10 text-muted border-border",
  unavailable: "bg-muted/10 text-muted border-border",
  UNPAID: "bg-muted/10 text-muted border-border",
  AVAILABLE: "bg-success/10 text-success border-success/20",
  OCCUPIED: "bg-error/10 text-error border-error/20",
  RESERVED: "bg-blue-600/10 text-blue-700 border-blue-600/20",
  BILL_REQUESTED: "bg-secondary/20 text-warning border-secondary/40",
  WAITING_FOR_CLEANING: "bg-orange-500/10 text-orange-700 border-orange-500/25",
  INACTIVE: "bg-muted/10 text-muted border-border",
  PAYMENT_PENDING: "bg-secondary/20 text-warning border-secondary/40",
  MERGED: "bg-muted/10 text-muted border-border",
  CHECKED_IN: "bg-primary-soft text-primary border-primary/20",
  SEATED: "bg-success/10 text-success border-success/20",
  NO_SHOW: "bg-error/10 text-error border-error/20",
};

export function StatusBadge({
  value,
  label,
  className,
}: {
  value: string;
  label: string;
  className?: string;
}) {
  const tone = BADGE_STYLES[value] ?? "bg-primary-soft text-primary border-primary/20";

  return (
    <span
      className={cn(
        "inline-flex items-center rounded-sm border px-2 py-0.5 text-xs font-semibold",
        tone,
        className
      )}
    >
      {label}
    </span>
  );
}

export function PaginationControls({
  meta,
  onPageChange,
}: {
  meta?: PaginationMeta;
  onPageChange: (page: number) => void;
}) {
  const { t } = useLanguage();

  if (!meta || meta.total_pages <= 1) return null;

  return (
    <div className="flex flex-wrap items-center justify-between gap-3 rounded-[var(--radius)] border border-border bg-card px-4 py-3 text-sm">
      <p className="text-muted">
        {t("common.pageOf")} <span className="font-semibold text-foreground">{meta.current_page}</span>{" "}
        {t("common.of")} <span className="font-semibold text-foreground">{meta.total_pages}</span> ·{" "}
        {t("common.totalRecords")} <span className="font-semibold text-foreground">{meta.total}</span>
      </p>
      <div className="flex items-center gap-2">
        <Button
          variant="outline"
          size="sm"
          disabled={meta.current_page <= 1}
          onClick={() => onPageChange(meta.current_page - 1)}
        >
          <ChevronLeft className="h-4 w-4" aria-hidden />
          {t("common.previous")}
        </Button>
        <Button
          variant="outline"
          size="sm"
          disabled={meta.current_page >= meta.total_pages}
          onClick={() => onPageChange(meta.current_page + 1)}
        >
          {t("common.next")}
          <ChevronRight className="h-4 w-4" aria-hidden />
        </Button>
      </div>
    </div>
  );
}
