"use client";

import { RefreshCw } from "lucide-react";
import { useEffect, useRef, useState } from "react";
import { useLanguage } from "@/components/providers/language-provider";
import { Button } from "@/components/ui/button";
import { cn } from "@/lib/utils";

/** Shared refresh button: reloads the full page by default so stuck UI/cache recovers cleanly. */
export function RefreshButton({
  onRefresh,
  isFetching = false,
  hardReload = true,
  label,
  className,
}: {
  onRefresh?: () => void | Promise<unknown>;
  isFetching?: boolean;
  hardReload?: boolean;
  label?: string;
  className?: string;
}) {
  const { t } = useLanguage();
  const [spinning, setSpinning] = useState(false);
  const timerRef = useRef<number | null>(null);

  useEffect(() => {
    return () => {
      if (timerRef.current !== null) window.clearTimeout(timerRef.current);
    };
  }, []);

  async function handleClick() {
    setSpinning(true);
    if (hardReload || !onRefresh) {
      window.location.reload();
      return;
    }
    const minSpin = new Promise((resolve) => {
      if (timerRef.current !== null) window.clearTimeout(timerRef.current);
      timerRef.current = window.setTimeout(resolve, 450);
    });
    try {
      await Promise.all([Promise.resolve(onRefresh()), minSpin]);
    } finally {
      setSpinning(false);
    }
  }

  const active = isFetching || spinning;

  return (
    <Button
      type="button"
      variant="outline"
      size="sm"
      onClick={() => void handleClick()}
      disabled={active}
      className={className}
    >
      <RefreshCw className={cn("h-3.5 w-3.5", active && "animate-spin")} aria-hidden />
      <span>{label ?? t("common.refresh")}</span>
    </Button>
  );
}
