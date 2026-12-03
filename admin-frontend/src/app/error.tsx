"use client";

import { AlertTriangle, RefreshCw } from "lucide-react";
import { useEffect } from "react";
import { useLanguage } from "@/components/providers/language-provider";
import { Button } from "@/components/ui/button";

export default function AppError({
  error,
  reset,
}: {
  error: Error & { digest?: string };
  reset: () => void;
}) {
  const { t } = useLanguage();

  useEffect(() => {
    console.error(error);
  }, [error]);

  return (
    <div className="grid min-h-screen place-items-center bg-background px-4">
      <div className="w-full max-w-md rounded-[var(--radius)] border border-border bg-card p-6 text-center shadow-sm">
        <div className="mx-auto mb-3 grid h-12 w-12 place-items-center rounded-full bg-error/10 text-error">
          <AlertTriangle className="h-6 w-6" aria-hidden />
        </div>
        <h2 className="font-[family-name:var(--font-display)] text-lg font-bold text-foreground">
          {t("common.errorTitle")}
        </h2>
        <p className="mt-1.5 text-xs text-muted">{error.message}</p>
        <Button onClick={reset} variant="outline" className="mt-4">
          <RefreshCw className="h-3.5 w-3.5" aria-hidden />
          {t("common.retry")}
        </Button>
      </div>
    </div>
  );
}
