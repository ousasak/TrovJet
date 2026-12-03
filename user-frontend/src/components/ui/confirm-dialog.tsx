"use client";

import { Modal } from "@/components/ui/modal";
import { cn } from "@/lib/utils";

type ConfirmDialogProps = {
  open: boolean;
  onClose: () => void;
  onConfirm: () => void;
  title: string;
  description?: string;
  confirmLabel: string;
  cancelLabel: string;
  loading?: boolean;
  variant?: "destructive" | "default";
};

export function ConfirmDialog({
  open,
  onClose,
  onConfirm,
  title,
  description,
  confirmLabel,
  cancelLabel,
  loading = false,
  variant = "destructive",
}: ConfirmDialogProps) {
  return (
    <Modal open={open} onClose={onClose} title={title} className="sm:max-w-md">
      <div className="space-y-5 p-5">
        {description && <p className="text-sm text-muted">{description}</p>}
        <div className="flex justify-end gap-2">
          <button
            type="button"
            disabled={loading}
            onClick={onClose}
            className="h-10 rounded-full border border-border px-5 text-sm font-semibold hover:border-primary disabled:opacity-60"
          >
            {cancelLabel}
          </button>
          <button
            type="button"
            disabled={loading}
            onClick={onConfirm}
            className={cn(
              "h-10 rounded-full px-5 text-sm font-semibold text-white disabled:opacity-60",
              variant === "destructive"
                ? "bg-error hover:bg-error/90"
                : "bg-primary hover:bg-primary-dark"
            )}
          >
            {confirmLabel}
          </button>
        </div>
      </div>
    </Modal>
  );
}
