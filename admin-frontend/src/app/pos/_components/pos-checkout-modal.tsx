"use client";

import { useQuery } from "@tanstack/react-query";
import {
  AlertCircle,
  CheckCircle2,
  Clock,
  RefreshCw,
  RotateCcw,
  Wallet,
} from "lucide-react";
import { QRCodeSVG } from "qrcode.react";
import { useEffect, useMemo, useRef, useState } from "react";
import { useLanguage } from "@/components/providers/language-provider";
import { Button } from "@/components/ui/button";
import { Modal } from "@/components/ui/modal";
import { paymentMethodLabelKey } from "@/lib/labels";
import { cn, formatKhr, formatUsd } from "@/lib/utils";
import { checkPosKhqrStatus, generatePosKhqr } from "@/services/pos-khqr.service";
import type { PaymentMethod } from "@/types";
import { dedupePosPaymentMethods } from "@/lib/pos-payment";
import { khrToUsd, roundUsd } from "./pos-types";

export type CheckoutConfirmPayload = {
  paymentMethod: PaymentMethod;
  tenderCurrency: "USD" | "KHR";
  paidAmountUsd: number | undefined;
  completeNow: boolean;
  confirmDigitalPaid: boolean;
  digitalReference: string;
};

const USD_QUICK_BILLS = [1, 5, 10, 20, 50];
const KHR_QUICK_BILLS = [10_000, 20_000, 50_000, 100_000];

export function PosCheckoutModal({
  open,
  onClose,
  shopName,
  totalUsd,
  exchangeRate,
  paymentMethods,
  referenceNo,
  hasActiveShift = true,
  onRequestOpenShift,
  showCompleteNowToggle,
  defaultCompleteNow,
  allowCodOption = false,
  loading,
  errorMessage,
  onConfirm,
}: {
  open: boolean;
  onClose: () => void;
  shopName: string;
  totalUsd: number;
  exchangeRate: number;
  paymentMethods: PaymentMethod[];
  referenceNo?: string;
  hasActiveShift?: boolean;
  onRequestOpenShift?: () => void;
  showCompleteNowToggle: boolean;
  defaultCompleteNow: boolean;
  allowCodOption?: boolean;
  loading: boolean;
  errorMessage: string | null;
  onConfirm: (payload: CheckoutConfirmPayload) => void;
}) {
  const { t } = useLanguage();

  // Consolidate KHQR / ABA / ACLEDA / Wing into ONE universal KHQR option on POS
  const availableMethods = useMemo(
    () => dedupePosPaymentMethods(paymentMethods),
    [paymentMethods]
  );

  const [paymentMethod, setPaymentMethod] = useState<PaymentMethod>(
    availableMethods[0] ?? "cash"
  );
  const [usdInput, setUsdInput] = useState("");
  const [khrInput, setKhrInput] = useState("");
  const [completeNow, setCompleteNow] = useState(defaultCompleteNow);
  const [collectOnDelivery, setCollectOnDelivery] = useState(false);
  const [confirmDigitalPaid, setConfirmDigitalPaid] = useState(true);
  const [digitalReference, setDigitalReference] = useState("");
  const [localError, setLocalError] = useState<string | null>(null);
  const [khqrNonce, setKhqrNonce] = useState(0);
  const [nowMs, setNowMs] = useState(() => Date.now());

  const submittedAutoRef = useRef(false);
  const onConfirmRef = useRef(onConfirm);
  useEffect(() => {
    onConfirmRef.current = onConfirm;
  }, [onConfirm]);

  const effectiveMethod = availableMethods.includes(paymentMethod)
    ? paymentMethod
    : (availableMethods[0] ?? "cash");
  const isCash = effectiveMethod === "cash";
  const isKhqr = !isCash && totalUsd > 0;
  const needsOpenShiftForCash =
    !hasActiveShift && isCash && (!allowCodOption || !collectOnDelivery);

  // Generate live EMVCo Bakong + ACLEDA KHQR from backend
  const khqrQuery = useQuery({
    queryKey: ["pos-khqr-generate", khqrNonce, totalUsd, referenceNo ?? ""],
    enabled: open && isKhqr,
    staleTime: Infinity,
    retry: false,
    queryFn: () =>
      generatePosKhqr({
        amount: totalUsd,
        currency: "USD",
        billNumber: referenceNo,
      }),
  });

  const khqrData = khqrQuery.data ?? null;
  const expiresAtMs = khqrData?.expiresAt ? new Date(khqrData.expiresAt).getTime() : null;
  const secondsLeft =
    expiresAtMs && !Number.isNaN(expiresAtMs)
      ? Math.max(0, Math.floor((expiresAtMs - nowMs) / 1000))
      : 300;
  const isExpired = Boolean(khqrData && secondsLeft <= 0);

  // Poll NBC Bakong MD5 status every 3s when BAKONG_API_TOKEN is configured
  const pollQuery = useQuery({
    queryKey: ["pos-khqr-check", khqrData?.md5 ?? ""],
    enabled:
      open &&
      isKhqr &&
      Boolean(khqrData?.md5) &&
      Boolean(khqrData?.hasApiToken) &&
      !isExpired,
    retry: false,
    refetchInterval: (query) => (query.state.data?.isPaid ? false : 3000),
    queryFn: () => checkPosKhqrStatus(khqrData!.md5!),
  });

  const isBakongPaid = Boolean(pollQuery.data?.isPaid);

  // Live 1-second countdown ticker while KHQR ticket is active
  useEffect(() => {
    if (!open || !isKhqr || !expiresAtMs || isBakongPaid) return;
    const timer = setInterval(() => {
      setNowMs(Date.now());
    }, 1000);
    return () => clearInterval(timer);
  }, [open, isKhqr, expiresAtMs, isBakongPaid]);

  // Auto-complete sale once NBC Bakong Open API confirms payment
  useEffect(() => {
    if (!open || !isKhqr || !isBakongPaid || submittedAutoRef.current || loading) {
      return;
    }
    submittedAutoRef.current = true;
    const txId = pollQuery.data?.providerTransactionId ?? "";
    const timer = setTimeout(() => {
      onConfirmRef.current({
        paymentMethod: effectiveMethod,
        tenderCurrency: "USD",
        paidAmountUsd: totalUsd,
        completeNow: showCompleteNowToggle ? completeNow : true,
        confirmDigitalPaid: true,
        digitalReference: txId || digitalReference.trim(),
      });
    }, 900);
    return () => clearTimeout(timer);
  }, [
    open,
    isKhqr,
    isBakongPaid,
    loading,
    pollQuery.data?.providerTransactionId,
    effectiveMethod,
    totalUsd,
    showCompleteNowToggle,
    completeNow,
    digitalReference,
  ]);

  const usdVal = usdInput.trim() === "" ? 0 : Number(usdInput);
  const khrVal = khrInput.trim() === "" ? 0 : Number(khrInput);
  const hasAnyCash = usdInput.trim() !== "" || khrInput.trim() !== "";
  const tenderedUsd = roundUsd(
    (Number.isNaN(usdVal) ? 0 : usdVal) +
      (Number.isNaN(khrVal) ? 0 : khrToUsd(khrVal, exchangeRate))
  );

  const diffUsd = roundUsd(tenderedUsd - totalUsd);
  const shortfallUsd = hasAnyCash && diffUsd < 0 ? roundUsd(-diffUsd) : 0;
  const changeDueUsd = isCash && hasAnyCash && diffUsd >= 0 ? diffUsd : 0;

  function applyExactUsd() {
    setLocalError(null);
    setUsdInput(totalUsd.toFixed(2));
    setKhrInput("");
  }

  function addUsdBill(amount: number) {
    setLocalError(null);
    setUsdInput(String(roundUsd((Number.isNaN(usdVal) ? 0 : usdVal) + amount)));
  }

  function addKhrBill(amount: number) {
    setLocalError(null);
    setKhrInput(String(Math.round((Number.isNaN(khrVal) ? 0 : khrVal) + amount)));
  }

  function clearCashInputs() {
    setLocalError(null);
    setUsdInput("");
    setKhrInput("");
  }

  function handleRegenerateKhqr() {
    submittedAutoRef.current = false;
    setNowMs(Date.now());
    setKhqrNonce((prev) => prev + 1);
  }

  function handleSubmit() {
    setLocalError(null);
    if (isCash) {
      if (allowCodOption && collectOnDelivery) {
        onConfirm({
          paymentMethod: "cash",
          tenderCurrency: "USD",
          paidAmountUsd: undefined,
          completeNow: false,
          confirmDigitalPaid: false,
          digitalReference: "",
        });
        return;
      }

      if (!hasActiveShift) {
        if (onRequestOpenShift) {
          onRequestOpenShift();
        } else {
          setLocalError(t("pos.shiftRequiredCashError"));
        }
        return;
      }

      if (!hasAnyCash || tenderedUsd < totalUsd) {
        setLocalError(t("pos.cashRequiredForComplete"));
        return;
      }
      const primaryCurrency: "USD" | "KHR" = khrVal > 0 && usdVal === 0 ? "KHR" : "USD";
      onConfirm({
        paymentMethod: "cash",
        tenderCurrency: primaryCurrency,
        paidAmountUsd: tenderedUsd,
        completeNow: showCompleteNowToggle ? completeNow : true,
        confirmDigitalPaid: false,
        digitalReference: "",
      });
      return;
    }

    const effectivePaid = isBakongPaid || confirmDigitalPaid;
    const effectiveRef =
      pollQuery.data?.providerTransactionId ?? digitalReference.trim();

    onConfirm({
      paymentMethod: effectiveMethod,
      tenderCurrency: "USD",
      paidAmountUsd: effectivePaid ? totalUsd : undefined,
      completeNow: showCompleteNowToggle ? completeNow : true,
      confirmDigitalPaid: effectivePaid,
      digitalReference: effectiveRef,
    });
  }

  const combinedError = localError ?? errorMessage;
  const mins = Math.floor(secondsLeft / 60);
  const secs = String(secondsLeft % 60).padStart(2, "0");

  return (
    <Modal open={open} onClose={onClose} title={t("pos.checkoutTitle")} size="md">
      <div className="space-y-4 text-xs">
        {!hasActiveShift && (
          <div className="flex flex-wrap items-center justify-between gap-2 rounded-sm border border-warning/40 bg-warning/10 px-3 py-2 text-warning">
            <span className="font-semibold">{t("pos.noShiftWarning")}</span>
            {onRequestOpenShift && (
              <Button type="button" size="sm" variant="outline" onClick={onRequestOpenShift}>
                {t("shifts.openShift")}
              </Button>
            )}
          </div>
        )}

        {/* Total Banner */}
        <div className="flex items-center justify-between rounded-[var(--radius)] border border-primary/25 bg-primary-soft/45 px-4 py-3">
          <span className="font-bold text-foreground">{t("pos.amountDue")}</span>
          <div className="text-right">
            <p className="font-[family-name:var(--font-display)] text-xl font-extrabold text-primary">
              {formatUsd(totalUsd)}
            </p>
            <p className="text-[11px] font-semibold text-muted">
              {formatKhr(totalUsd, exchangeRate)}
            </p>
          </div>
        </div>

        {/* Unified Payment Method Selector: Cash or Single Universal KHQR */}
        <div>
          <span className="mb-1.5 block font-semibold text-muted">{t("pos.paymentMethod")}</span>
          <div className="grid grid-cols-2 gap-2">
            {availableMethods.map((method) => {
              const selected = effectiveMethod === method;
              return (
                <button
                  key={method}
                  type="button"
                  onClick={() => {
                    submittedAutoRef.current = false;
                    setPaymentMethod(method);
                    setLocalError(null);
                  }}
                  className={cn(
                    "flex cursor-pointer flex-col items-start rounded-sm border px-3 py-2 text-left transition-colors",
                    selected
                      ? "border-primary bg-primary text-white"
                      : "border-border bg-background text-foreground hover:border-primary/50"
                  )}
                >
                  <span className="text-xs font-bold">{t(paymentMethodLabelKey(method))}</span>
                  {method === "khqr" && (
                    <span
                      className={cn(
                        "text-[10px] font-medium",
                        selected ? "text-white/80" : "text-muted"
                      )}
                    >
                      {t("pos.khqrMethodSubtitle")}
                    </span>
                  )}
                </button>
              );
            })}
          </div>
        </div>

        {isCash ? (
          <div className="space-y-3 rounded-sm border border-border bg-background/60 p-3">
            {allowCodOption && (
              <label className="flex cursor-pointer items-center gap-2 rounded-sm border border-border bg-card px-3 py-2 font-semibold text-foreground">
                <input
                  type="checkbox"
                  checked={collectOnDelivery}
                  onChange={(e) => {
                    setCollectOnDelivery(e.target.checked);
                    setLocalError(null);
                  }}
                  className="h-4 w-4 accent-[var(--primary)]"
                />
                <span>{t("pos.codToggle")}</span>
              </label>
            )}

            {(!allowCodOption || !collectOnDelivery) && (
              <>
                <div className="flex items-center justify-between gap-2">
                  <span className="flex items-center gap-1.5 font-semibold text-foreground">
                    <Wallet className="h-3.5 w-3.5 text-primary" aria-hidden />
                    {t("pos.cashReceived")}
                  </span>
                  {hasAnyCash && (
                    <button
                      type="button"
                      onClick={clearCashInputs}
                      className="inline-flex cursor-pointer items-center gap-1 text-[11px] font-semibold text-muted hover:text-foreground"
                    >
                      <RotateCcw className="h-3 w-3" aria-hidden />
                      {t("common.clearFilters")}
                    </button>
                  )}
                </div>

                {/* Quick USD + KHR Bills */}
                <div className="flex flex-wrap gap-1.5">
                  <Button
                    type="button"
                    size="sm"
                    variant={!hasAnyCash ? "default" : "outline"}
                    onClick={applyExactUsd}
                  >
                    {t("pos.exactCash")} ({formatUsd(totalUsd)})
                  </Button>
                  {USD_QUICK_BILLS.map((amt) => (
                    <Button
                      key={`usd-${amt}`}
                      type="button"
                      size="sm"
                      variant="outline"
                      onClick={() => addUsdBill(amt)}
                    >
                      +${amt}
                    </Button>
                  ))}
                  {KHR_QUICK_BILLS.map((amt) => (
                    <Button
                      key={`khr-${amt}`}
                      type="button"
                      size="sm"
                      variant="outline"
                      onClick={() => addKhrBill(amt)}
                    >
                      +{amt.toLocaleString("en-US")}៛
                    </Button>
                  ))}
                </div>

                {/* Dual Mixed Currency Tender Inputs */}
                <div className="grid grid-cols-2 gap-2.5">
                  <label className="block">
                    <span className="mb-1 block font-semibold text-muted">
                      {t("pos.mixedUsdLabel")}
                    </span>
                    <input
                      type="number"
                      min="0"
                      step="0.01"
                      value={usdInput}
                      onChange={(e) => {
                        setUsdInput(e.target.value);
                        setLocalError(null);
                      }}
                      placeholder={totalUsd.toFixed(2)}
                      className="h-10 w-full rounded-sm border border-border bg-card px-3 text-sm font-bold outline-none focus:border-primary"
                    />
                  </label>

                  <label className="block">
                    <span className="mb-1 block font-semibold text-muted">
                      {t("pos.mixedKhrLabel")}
                    </span>
                    <input
                      type="number"
                      min="0"
                      step="100"
                      value={khrInput}
                      onChange={(e) => {
                        setKhrInput(e.target.value);
                        setLocalError(null);
                      }}
                      placeholder="0"
                      className="h-10 w-full rounded-sm border border-border bg-card px-3 text-sm font-bold outline-none focus:border-primary"
                    />
                  </label>
                </div>
              </>
            )}

            {/* Live Tender Summary & Change Due */}
            {(!allowCodOption || !collectOnDelivery) && (
              <div className="grid grid-cols-2 gap-2.5 rounded-sm border border-border bg-card px-3 py-2.5">
              <div>
                <span className="block text-[11px] text-muted">{t("orders.paidAmount")}</span>
                <p className="text-sm font-bold text-foreground">
                  {formatUsd(tenderedUsd)} · {formatKhr(tenderedUsd, exchangeRate)}
                </p>
              </div>
              <div className="text-right">
                {shortfallUsd > 0 ? (
                  <>
                    <span className="block text-[11px] font-semibold text-error">
                      {t("pos.remainingShortfall")}
                    </span>
                    <p className="text-sm font-extrabold text-error">
                      −{formatUsd(shortfallUsd)} · {formatKhr(shortfallUsd, exchangeRate)}
                    </p>
                  </>
                ) : (
                  <>
                    <span className="block text-[11px] text-muted">{t("pos.changeDue")}</span>
                    <p className="text-sm font-extrabold text-success">
                      {formatUsd(changeDueUsd)} · {formatKhr(changeDueUsd, exchangeRate)}
                    </p>
                  </>
                )}
              </div>
            </div>
            )}
          </div>
        ) : (
          <div className="space-y-3 rounded-sm border border-border bg-background/60 p-3.5">
            {/* Bakong + ACLEDA Authentic KHQR Ticket Card */}
            <div className="mx-auto max-w-[290px] overflow-hidden rounded-md border border-border bg-white text-center text-[#0b1020] shadow-xs">
              <div
                className="relative flex h-10 items-center justify-center bg-[#E1251B] text-white select-none"
                style={{
                  clipPath:
                    "polygon(0 0, 100% 0, 100% 100%, calc(100% - 16px) calc(100% - 9px), 0 calc(100% - 9px))",
                }}
              >
                <span className="pb-1.5 text-sm font-black tracking-widest">KHQR</span>
              </div>

              <div className="flex items-start justify-between gap-2 px-4 pt-2.5 pb-1 text-left">
                <div className="min-w-0">
                  <p className="truncate text-[11px] font-semibold text-slate-600">
                    {khqrData?.merchantName || shopName}
                    {khqrData?.bankName ? ` · ${khqrData.bankName}` : ""}
                  </p>
                  <div className="mt-0.5 flex items-baseline gap-1.5">
                    <span className="text-xl font-black leading-none text-slate-900">
                      {totalUsd.toFixed(2)}
                    </span>
                    <span className="text-[11px] font-bold text-slate-600">USD</span>
                    <span className="text-[11px] font-semibold text-slate-500">
                      ({formatKhr(totalUsd, exchangeRate)})
                    </span>
                  </div>
                </div>

                {khqrData?.qr && !isBakongPaid && (
                  <span className="inline-flex shrink-0 items-center gap-1 rounded-sm border border-slate-200 bg-slate-50 px-1.5 py-0.5 font-mono text-[10px] font-bold text-slate-700">
                    <Clock className="h-3 w-3 text-[#E1251B]" aria-hidden />
                    {mins}:{secs}
                  </span>
                )}
              </div>

              <div className="relative flex items-center justify-center py-2">
                <div className="w-full border-b border-dashed border-slate-300 mx-4" />
              </div>

              <div className="flex min-h-[184px] flex-col items-center justify-center px-4 pb-3">
                {khqrQuery.isLoading || khqrQuery.isFetching ? (
                  <div className="flex h-44 w-44 flex-col items-center justify-center gap-2 rounded-sm bg-slate-50 text-slate-500">
                    <RefreshCw className="h-5 w-5 animate-spin text-primary" aria-hidden />
                    <span className="text-[11px] font-semibold">{t("pos.khqrGenerating")}</span>
                  </div>
                ) : khqrQuery.isError ? (
                  <div className="flex h-44 w-44 flex-col items-center justify-center gap-2 rounded-sm border border-error/30 bg-error/10 p-3 text-error">
                    <AlertCircle className="h-6 w-6" aria-hidden />
                    <span className="text-[11px] font-semibold">
                      {t("pos.khqrGenerationFailed")}
                    </span>
                    <Button type="button" size="sm" variant="outline" onClick={handleRegenerateKhqr}>
                      {t("pos.khqrRegenerate")}
                    </Button>
                  </div>
                ) : !khqrData?.qr ? (
                  <div className="flex h-44 w-44 flex-col items-center justify-center gap-2 rounded-sm border border-warning/30 bg-warning/10 p-3 text-warning">
                    <AlertCircle className="h-6 w-6" aria-hidden />
                    <span className="text-[11px] font-semibold">{t("pos.khqrNotConfigured")}</span>
                  </div>
                ) : isBakongPaid ? (
                  <div className="flex h-44 w-44 flex-col items-center justify-center gap-2 rounded-sm border border-success/30 bg-success/10 p-3 text-success">
                    <CheckCircle2 className="h-9 w-9" aria-hidden />
                    <span className="text-xs font-extrabold">{t("pos.khqrVerifiedSuccess")}</span>
                    {pollQuery.data?.fromAccountId && (
                      <span className="text-[11px] font-semibold">
                        {t("pos.khqrFromAccount")}: {pollQuery.data.fromAccountId}
                      </span>
                    )}
                  </div>
                ) : isExpired ? (
                  <div className="flex h-44 w-44 flex-col items-center justify-center gap-2 rounded-sm border border-error/30 bg-error/10 p-3 text-error">
                    <AlertCircle className="h-7 w-7" aria-hidden />
                    <span className="text-xs font-bold">{t("pos.khqrExpired")}</span>
                    <Button type="button" size="sm" variant="outline" onClick={handleRegenerateKhqr}>
                      <RefreshCw className="h-3 w-3" aria-hidden />
                      {t("pos.khqrRegenerate")}
                    </Button>
                  </div>
                ) : (
                  <div className="rounded-sm bg-white p-1.5">
                    <QRCodeSVG
                      value={khqrData.qr}
                      size={168}
                      level="M"
                      bgColor="#ffffff"
                      fgColor="#000000"
                    />
                  </div>
                )}
              </div>

              <div className="border-t border-slate-100 bg-slate-50 px-3 py-2">
                <p className="text-[10px] font-medium text-slate-500">
                  {t("pos.khqrScanAnyApp")}
                </p>
              </div>
            </div>

            {/* Live Verification Status / Manual Override Controls */}
            {khqrData?.hasApiToken && khqrData.qr && !isBakongPaid && !isExpired && (
              <div className="flex items-center justify-between gap-2 rounded-sm border border-primary/20 bg-primary-soft/35 px-3 py-2 text-[11px] text-primary">
                <span className="flex items-center gap-1.5 font-semibold">
                  <span className="h-2 w-2 rounded-full bg-primary animate-pulse" />
                  {t("pos.khqrVerifyingLive")}
                </span>
                <Button
                  type="button"
                  size="sm"
                  variant="outline"
                  disabled={pollQuery.isFetching}
                  onClick={() => void pollQuery.refetch()}
                >
                  <RefreshCw
                    className={cn("h-3 w-3", pollQuery.isFetching && "animate-spin")}
                    aria-hidden
                  />
                  {t("pos.khqrCheckNow")}
                </Button>
              </div>
            )}

            {!isBakongPaid && (
              <>
                <label className="flex cursor-pointer items-center gap-2 font-semibold text-foreground">
                  <input
                    type="checkbox"
                    checked={confirmDigitalPaid}
                    onChange={(e) => setConfirmDigitalPaid(e.target.checked)}
                    className="h-4 w-4 accent-[var(--primary)]"
                  />
                  <CheckCircle2 className="h-3.5 w-3.5 text-success" aria-hidden />
                  <span>{t("pos.confirmDigitalPaidNow")}</span>
                </label>

                {confirmDigitalPaid && (
                  <input
                    value={digitalReference}
                    onChange={(e) => setDigitalReference(e.target.value)}
                    placeholder={t("pos.digitalRefPlaceholder")}
                    className="h-9 w-full rounded-sm border border-border bg-card px-3 text-xs outline-none focus:border-primary"
                  />
                )}
              </>
            )}
          </div>
        )}

        {showCompleteNowToggle &&
          ((isCash && (!allowCodOption || !collectOnDelivery)) ||
            confirmDigitalPaid ||
            isBakongPaid) && (
          <label className="flex cursor-pointer items-center gap-2 font-medium text-foreground">
            <input
              type="checkbox"
              checked={completeNow}
              onChange={(e) => setCompleteNow(e.target.checked)}
              className="h-4 w-4 accent-[var(--primary)]"
            />
            <span>{t("pos.completeNow")}</span>
          </label>
        )}

        {combinedError && (
          <p role="alert" className="flex items-start gap-1.5 text-xs font-semibold text-error">
            <AlertCircle className="mt-0.5 h-3.5 w-3.5 shrink-0" aria-hidden />
            <span>{combinedError}</span>
          </p>
        )}

        <div className="flex justify-end gap-2 border-t border-border pt-3">
          <Button type="button" variant="outline" onClick={onClose} disabled={loading}>
            {t("common.cancel")}
          </Button>
          {needsOpenShiftForCash && onRequestOpenShift ? (
            <Button type="button" onClick={onRequestOpenShift} className="min-w-36">
              {t("pos.openShiftFirstBtn")}
            </Button>
          ) : (
            <Button type="button" disabled={loading} onClick={handleSubmit} className="min-w-36">
              {loading ? t("common.saving") : `${t("pos.chargeBtn")} · ${formatUsd(totalUsd)}`}
            </Button>
          )}
        </div>
      </div>
    </Modal>
  );
}
