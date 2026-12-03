"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Award, Edit2, Plus, Search, SlidersHorizontal } from "lucide-react";
import { useState } from "react";
import { AdminShell } from "@/components/layout/app-shell";
import { Button } from "@/components/ui/button";
import { Modal } from "@/components/ui/modal";
import { EmptyState, ErrorState, LoadingSkeleton, PaginationControls } from "@/components/ui/state-views";
import { api } from "@/services/client";
import { useAuthSession } from "@/stores/auth-store";
import { useLanguage } from "@/components/providers/language-provider";
import { formatDateTime, formatUsd } from "@/lib/utils";
import type {
  LoyaltyCustomerRecord,
  LoyaltyProgramSettings,
  LoyaltyRewardRecord,
  LoyaltyTierRecord,
  LoyaltyTransactionRecord,
} from "@/types";

type LoyaltyTab = "settings" | "tiers" | "rewards" | "customers" | "ledger";

export default function LoyaltyAdminPage() {
  const { t, locale } = useLanguage();
  const session = useAuthSession();
  const queryClient = useQueryClient();

  const [tab, setTab] = useState<LoyaltyTab>("customers");
  const [search, setSearch] = useState("");
  const [custPage, setCustPage] = useState(1);
  const [txPage, setTxPage] = useState(1);
  const [statusMsg, setStatusMsg] = useState<string | null>(null);

  // Tier modal
  const [tierModalOpen, setTierModalOpen] = useState(false);
  const [editingTier, setEditingTier] = useState<LoyaltyTierRecord | null>(null);
  const [tierCode, setTierCode] = useState("");
  const [tierName, setTierName] = useState("");
  const [tierNameKm, setTierNameKm] = useState("");
  const [tierMinSpent, setTierMinSpent] = useState("0");
  const [tierMultiplier, setTierMultiplier] = useState("1");
  const [tierDiscount, setTierDiscount] = useState("0");
  const [tierPriority, setTierPriority] = useState("1");
  const [tierFreeDelivery, setTierFreeDelivery] = useState(false);

  // Reward modal
  const [rewardModalOpen, setRewardModalOpen] = useState(false);
  const [editingReward, setEditingReward] = useState<LoyaltyRewardRecord | null>(null);
  const [rewCode, setRewCode] = useState("");
  const [rewTitle, setRewTitle] = useState("");
  const [rewTitleKm, setRewTitleKm] = useState("");
  const [rewType, setRewType] = useState<"FIXED_DISCOUNT" | "PERCENTAGE_DISCOUNT" | "FREE_DELIVERY" | "FREE_ITEM">("FIXED_DISCOUNT");
  const [rewCost, setRewCost] = useState("100");
  const [rewValue, setRewValue] = useState("2");
  const [rewMinOrder, setRewMinOrder] = useState("5");

  // Adjust modal
  const [adjustTarget, setAdjustTarget] = useState<LoyaltyCustomerRecord | null>(null);
  const [adjustDelta, setAdjustDelta] = useState("100");
  const [adjustReason, setAdjustReason] = useState("");

  // Program form overrides
  const [progDraft, setProgDraft] = useState<Partial<LoyaltyProgramSettings>>({});

  const programQuery = useQuery({
    queryKey: ["admin-loyalty-program"],
    queryFn: async () => (await api.get<LoyaltyProgramSettings>("/admin/loyalty/program")).data,
    enabled: Boolean(session.authenticated),
  });

  const tiersQuery = useQuery({
    queryKey: ["admin-loyalty-tiers"],
    queryFn: async () => (await api.get<LoyaltyTierRecord[]>("/admin/loyalty/tiers")).data,
    enabled: Boolean(session.authenticated),
  });

  const rewardsQuery = useQuery({
    queryKey: ["admin-loyalty-rewards"],
    queryFn: async () => (await api.get<LoyaltyRewardRecord[]>("/admin/loyalty/rewards")).data,
    enabled: Boolean(session.authenticated),
  });

  const customersQuery = useQuery({
    queryKey: ["admin-loyalty-customers", search, custPage],
    queryFn: async () => {
      const qs = new URLSearchParams({ page: String(custPage) });
      if (search.trim()) qs.set("q", search.trim());
      return api.get<LoyaltyCustomerRecord[]>(`/admin/loyalty/customers?${qs.toString()}`);
    },
    enabled: Boolean(session.authenticated),
  });

  const ledgerQuery = useQuery({
    queryKey: ["admin-loyalty-ledger", txPage],
    queryFn: async () => api.get<LoyaltyTransactionRecord[]>(`/admin/loyalty/transactions?page=${txPage}`),
    enabled: Boolean(session.authenticated),
  });

  const prog = { ...(programQuery.data ?? ({} as LoyaltyProgramSettings)), ...progDraft };

  const saveProgramMutation = useMutation({
    mutationFn: async () =>
      api.put("/admin/loyalty/program", {
        is_active: prog.isActive,
        name: prog.name,
        name_km: prog.nameKm,
        points_per_usd: Number(prog.pointsPerUsd ?? 10),
        usd_per_point: Number(prog.usdPerPoint ?? 0.01),
        minimum_order_to_earn: Number(prog.minimumOrderToEarn ?? 1),
        minimum_points_to_redeem: Number(prog.minimumPointsToRedeem ?? 50),
        points_expiry_days: prog.pointsExpiryDays ? Number(prog.pointsExpiryDays) : null,
      }),
    onSuccess: async () => {
      setProgDraft({});
      setStatusMsg(t("common.savedSuccess"));
      await queryClient.invalidateQueries({ queryKey: ["admin-loyalty-program"] });
    },
    onError: (e) => setStatusMsg(e instanceof Error ? e.message : t("common.errorTitle")),
  });

  const saveTierMutation = useMutation({
    mutationFn: async () => {
      const payload = {
        code: tierCode.trim().toUpperCase(),
        name: tierName.trim(),
        name_km: tierNameKm.trim() || null,
        min_lifetime_spent: Number(tierMinSpent || 0),
        points_multiplier: Number(tierMultiplier || 1),
        discount_percent: Number(tierDiscount || 0),
        priority: Number(tierPriority || 1),
        free_delivery: tierFreeDelivery,
      };
      if (editingTier) return api.patch(`/admin/loyalty/tiers/${editingTier.id}`, payload);
      return api.post("/admin/loyalty/tiers", payload);
    },
    onSuccess: async () => {
      setTierModalOpen(false);
      setStatusMsg(t("common.savedSuccess"));
      await queryClient.invalidateQueries({ queryKey: ["admin-loyalty-tiers"] });
    },
    onError: (e) => setStatusMsg(e instanceof Error ? e.message : t("common.errorTitle")),
  });

  const saveRewardMutation = useMutation({
    mutationFn: async () => {
      const payload = {
        code: rewCode.trim().toUpperCase(),
        title: rewTitle.trim(),
        title_km: rewTitleKm.trim() || null,
        reward_type: rewType,
        points_cost: Number(rewCost || 100),
        discount_value: Number(rewValue || 0),
        minimum_order_amount: Number(rewMinOrder || 0),
      };
      if (editingReward) return api.patch(`/admin/loyalty/rewards/${editingReward.id}`, payload);
      return api.post("/admin/loyalty/rewards", payload);
    },
    onSuccess: async () => {
      setRewardModalOpen(false);
      setStatusMsg(t("common.savedSuccess"));
      await queryClient.invalidateQueries({ queryKey: ["admin-loyalty-rewards"] });
    },
    onError: (e) => setStatusMsg(e instanceof Error ? e.message : t("common.errorTitle")),
  });

  const adjustMutation = useMutation({
    mutationFn: async () => {
      if (!adjustTarget) return;
      return api.post(`/admin/loyalty/customers/${adjustTarget.id}/adjust`, {
        points_delta: Number(adjustDelta),
        reason: adjustReason.trim(),
      });
    },
    onSuccess: async () => {
      setAdjustTarget(null);
      setAdjustReason("");
      setStatusMsg(t("common.savedSuccess"));
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ["admin-loyalty-customers"] }),
        queryClient.invalidateQueries({ queryKey: ["admin-loyalty-ledger"] }),
      ]);
    },
    onError: (e) => setStatusMsg(e instanceof Error ? e.message : t("common.errorTitle")),
  });

  const tabs: { key: LoyaltyTab; label: string }[] = [
    { key: "customers", label: t("loyalty.tabCustomers") },
    { key: "tiers", label: t("loyalty.tabTiers") },
    { key: "rewards", label: t("loyalty.tabRewards") },
    { key: "ledger", label: t("loyalty.tabLedger") },
    { key: "settings", label: t("loyalty.tabSettings") },
  ];

  return (
    <AdminShell title={t("loyalty.title")} subtitle={t("loyalty.subtitle")}>
      <div className="space-y-5">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div className="flex flex-wrap gap-2">
            {tabs.map((item) => (
              <Button key={item.key} size="sm" variant={tab === item.key ? "default" : "outline"} onClick={() => setTab(item.key)}>
                {item.label}
              </Button>
            ))}
          </div>
          {statusMsg && <span className="text-xs font-semibold text-primary">{statusMsg}</span>}
        </div>

        {tab === "customers" && (
          <div className="space-y-4">
            <div className="relative max-w-xs">
              <Search className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-muted" />
              <input
                value={search}
                onChange={(e) => {
                  setSearch(e.target.value);
                  setCustPage(1);
                }}
                placeholder={t("common.search")}
                className="h-9 w-full rounded-sm border border-border bg-card pr-3 pl-9 text-sm"
              />
            </div>

            {customersQuery.isLoading ? (
              <LoadingSkeleton rows={4} />
            ) : customersQuery.isError ? (
              <ErrorState message={customersQuery.error instanceof Error ? customersQuery.error.message : null} onRetry={() => customersQuery.refetch()} />
            ) : (customersQuery.data?.data ?? []).length === 0 ? (
              <EmptyState />
            ) : (
              <div className="overflow-hidden rounded-[var(--radius)] border border-border bg-card">
                <div className="overflow-x-auto">
                  <table className="w-full text-left text-sm">
                    <thead className="border-b border-border bg-surface/60 text-xs font-semibold text-muted uppercase">
                      <tr>
                        <th className="px-4 py-3">{t("orders.colCustomer")}</th>
                        <th className="px-4 py-3">{t("loyalty.tabTiers")}</th>
                        <th className="px-4 py-3">Points</th>
                        <th className="px-4 py-3">Lifetime Spent</th>
                        <th className="px-4 py-3 text-right">{t("common.actions")}</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                      {(customersQuery.data?.data ?? []).map((acct) => (
                        <tr key={acct.id}>
                          <td className="px-4 py-3">
                            <p className="font-semibold text-foreground">{acct.customerName ?? "—"}</p>
                            <p className="text-xs text-muted">{acct.customerEmail}</p>
                          </td>
                          <td className="px-4 py-3">
                            <span className="inline-flex items-center gap-1 rounded-full bg-surface px-2.5 py-0.5 text-xs font-bold">
                              <Award className="h-3.5 w-3.5 text-primary" />
                              {acct.tier ? (locale === "km" && acct.tier.nameKm ? acct.tier.nameKm : acct.tier.name) : "—"}
                            </span>
                          </td>
                          <td className="px-4 py-3 font-mono font-bold text-primary">{acct.pointsBalance.toLocaleString()}</td>
                          <td className="px-4 py-3 font-semibold">{formatUsd(acct.lifetimeQualifyingSpent)} ({acct.qualifyingOrdersCount})</td>
                          <td className="px-4 py-3 text-right">
                            <Button
                              size="sm"
                              variant="outline"
                              onClick={() => {
                                setAdjustTarget(acct);
                                setAdjustDelta("100");
                                setAdjustReason("");
                              }}
                            >
                              <SlidersHorizontal className="h-3.5 w-3.5" />
                              {t("loyalty.adjustPoints")}
                            </Button>
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
                {customersQuery.data?.meta && <PaginationControls meta={customersQuery.data.meta} onPageChange={setCustPage} />}
              </div>
            )}
          </div>
        )}

        {tab === "tiers" && (
          <div className="space-y-4">
            <div className="flex justify-end">
              <Button
                size="sm"
                onClick={() => {
                  setEditingTier(null);
                  setTierCode("");
                  setTierName("");
                  setTierNameKm("");
                  setTierMinSpent("50");
                  setTierMultiplier("1.25");
                  setTierDiscount("2");
                  setTierPriority("2");
                  setTierFreeDelivery(false);
                  setTierModalOpen(true);
                }}
              >
                <Plus className="h-4 w-4" />
                {t("common.create")}
              </Button>
            </div>
            <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-4">
              {(tiersQuery.data ?? []).map((tier) => (
                <div key={tier.id} className="rounded-[var(--radius)] border border-border bg-card p-5 space-y-2">
                  <div className="flex items-center justify-between">
                    <h3 className="font-bold text-foreground">{locale === "km" && tier.nameKm ? tier.nameKm : tier.name}</h3>
                    <span className="font-mono text-xs text-muted">{tier.code}</span>
                  </div>
                  <p className="text-xs text-muted">Min Spent: {formatUsd(tier.minLifetimeSpent)}</p>
                  <p className="text-xs text-muted">Multiplier: {tier.pointsMultiplier}x · Discount: {tier.discountPercent}%</p>
                  <Button
                    size="sm"
                    variant="outline"
                    onClick={() => {
                      setEditingTier(tier);
                      setTierCode(tier.code);
                      setTierName(tier.name);
                      setTierNameKm(tier.nameKm ?? "");
                      setTierMinSpent(String(tier.minLifetimeSpent));
                      setTierMultiplier(String(tier.pointsMultiplier));
                      setTierDiscount(String(tier.discountPercent));
                      setTierPriority(String(tier.priority));
                      setTierFreeDelivery(tier.freeDelivery);
                      setTierModalOpen(true);
                    }}
                  >
                    <Edit2 className="h-3.5 w-3.5" />
                    {t("common.edit")}
                  </Button>
                </div>
              ))}
            </div>
          </div>
        )}

        {tab === "rewards" && (
          <div className="space-y-4">
            <div className="flex justify-end">
              <Button
                size="sm"
                onClick={() => {
                  setEditingReward(null);
                  setRewCode("");
                  setRewTitle("");
                  setRewTitleKm("");
                  setRewType("FIXED_DISCOUNT");
                  setRewCost("200");
                  setRewValue("2");
                  setRewMinOrder("5");
                  setRewardModalOpen(true);
                }}
              >
                <Plus className="h-4 w-4" />
                {t("common.create")}
              </Button>
            </div>
            <div className="grid gap-4 md:grid-cols-3">
              {(rewardsQuery.data ?? []).map((rw) => (
                <div key={rw.id} className="rounded-[var(--radius)] border border-border bg-card p-5 space-y-2">
                  <div className="flex items-start justify-between gap-2">
                    <div>
                      <h3 className="font-bold text-foreground">{locale === "km" && rw.titleKm ? rw.titleKm : rw.title}</h3>
                      <p className="font-mono text-xs text-muted">{rw.code} · {rw.rewardType}</p>
                    </div>
                    <span className="rounded-full bg-primary-soft px-2.5 py-0.5 text-xs font-extrabold text-primary">
                      {rw.pointsCost} pts
                    </span>
                  </div>
                  <p className="text-xs text-muted">Value: {rw.discountValue} · Min Order: {formatUsd(rw.minimumOrderAmount)}</p>
                  <p className="text-xs text-muted">Redeemed: {rw.redeemedCount}</p>
                  <Button
                    size="sm"
                    variant="outline"
                    onClick={() => {
                      setEditingReward(rw);
                      setRewCode(rw.code);
                      setRewTitle(rw.title);
                      setRewTitleKm(rw.titleKm ?? "");
                      setRewType(rw.rewardType);
                      setRewCost(String(rw.pointsCost));
                      setRewValue(String(rw.discountValue));
                      setRewMinOrder(String(rw.minimumOrderAmount));
                      setRewardModalOpen(true);
                    }}
                  >
                    <Edit2 className="h-3.5 w-3.5" />
                    {t("common.edit")}
                  </Button>
                </div>
              ))}
            </div>
          </div>
        )}

        {tab === "ledger" && (
          <div className="overflow-hidden rounded-[var(--radius)] border border-border bg-card">
            <div className="overflow-x-auto">
              <table className="w-full text-left text-sm">
                <thead className="border-b border-border bg-surface/60 text-xs font-semibold text-muted uppercase">
                  <tr>
                    <th className="px-4 py-3">{t("common.createdAt")}</th>
                    <th className="px-4 py-3">{t("orders.colCustomer")}</th>
                    <th className="px-4 py-3">Type</th>
                    <th className="px-4 py-3">Points</th>
                    <th className="px-4 py-3">Balance</th>
                    <th className="px-4 py-3">Note</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-border">
                  {(ledgerQuery.data?.data ?? []).map((tx) => (
                    <tr key={tx.id}>
                      <td className="px-4 py-3 text-xs text-muted">{formatDateTime(tx.occurredAt, locale)}</td>
                      <td className="px-4 py-3">{tx.customerName ?? tx.customerEmail ?? "—"}</td>
                      <td className="px-4 py-3 font-mono text-xs">{tx.type}</td>
                      <td className={`px-4 py-3 font-mono font-bold ${tx.points >= 0 ? "text-success" : "text-error"}`}>
                        {tx.points >= 0 ? `+${tx.points}` : tx.points}
                      </td>
                      <td className="px-4 py-3 font-mono">{tx.balanceAfter}</td>
                      <td className="px-4 py-3 text-xs text-muted">{tx.description ?? "—"}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            {ledgerQuery.data?.meta && <PaginationControls meta={ledgerQuery.data.meta} onPageChange={setTxPage} />}
          </div>
        )}

        {tab === "settings" && programQuery.data && (
          <div className="rounded-[var(--radius)] border border-border bg-card p-5 grid gap-4 sm:grid-cols-2 max-w-2xl">
            <label className="flex items-center gap-2 text-sm sm:col-span-2">
              <input
                type="checkbox"
                checked={Boolean(prog.isActive)}
                onChange={(e) => setProgDraft((p) => ({ ...p, isActive: e.target.checked }))}
              />
              <span className="font-semibold">{t("loyalty.tabSettings")}</span>
            </label>
            <div>
              <label className="mb-1 block text-xs font-semibold text-muted">Points per $1</label>
              <input
                type="number"
                step="0.5"
                value={prog.pointsPerUsd ?? 10}
                onChange={(e) => setProgDraft((p) => ({ ...p, pointsPerUsd: Number(e.target.value) }))}
                className="h-10 w-full rounded-sm border border-border bg-background px-3 text-sm"
              />
            </div>
            <div>
              <label className="mb-1 block text-xs font-semibold text-muted">USD per point</label>
              <input
                type="number"
                step="0.001"
                value={prog.usdPerPoint ?? 0.01}
                onChange={(e) => setProgDraft((p) => ({ ...p, usdPerPoint: Number(e.target.value) }))}
                className="h-10 w-full rounded-sm border border-border bg-background px-3 text-sm"
              />
            </div>
            <div>
              <label className="mb-1 block text-xs font-semibold text-muted">Minimum Order ($)</label>
              <input
                type="number"
                step="0.5"
                value={prog.minimumOrderToEarn ?? 1}
                onChange={(e) => setProgDraft((p) => ({ ...p, minimumOrderToEarn: Number(e.target.value) }))}
                className="h-10 w-full rounded-sm border border-border bg-background px-3 text-sm"
              />
            </div>
            <div>
              <label className="mb-1 block text-xs font-semibold text-muted">Expiry Days</label>
              <input
                type="number"
                value={prog.pointsExpiryDays ?? 365}
                onChange={(e) => setProgDraft((p) => ({ ...p, pointsExpiryDays: e.target.value ? Number(e.target.value) : null }))}
                className="h-10 w-full rounded-sm border border-border bg-background px-3 text-sm"
              />
            </div>
            <div className="sm:col-span-2 flex justify-end">
              <Button disabled={saveProgramMutation.isPending} onClick={() => saveProgramMutation.mutate()}>
                {t("common.save")}
              </Button>
            </div>
          </div>
        )}
      </div>

      <Modal open={tierModalOpen} onClose={() => setTierModalOpen(false)} title={t("loyalty.tabTiers")} size="md">
        <div className="space-y-3">
          <input value={tierCode} disabled={Boolean(editingTier)} onChange={(e) => setTierCode(e.target.value)} placeholder="Code (e.g. GOLD)" className="h-10 w-full rounded-sm border border-border bg-background px-3 text-sm" />
          <input value={tierName} onChange={(e) => setTierName(e.target.value)} placeholder="Name" className="h-10 w-full rounded-sm border border-border bg-background px-3 text-sm" />
          <input value={tierNameKm} onChange={(e) => setTierNameKm(e.target.value)} placeholder="Name (KM)" className="h-10 w-full rounded-sm border border-border bg-background px-3 text-sm" />
          <div className="grid grid-cols-2 gap-2">
            <input type="number" step="0.01" value={tierMinSpent} onChange={(e) => setTierMinSpent(e.target.value)} placeholder="Min Spent" className="h-10 rounded-sm border border-border bg-background px-3 text-sm" />
            <input type="number" step="0.05" value={tierMultiplier} onChange={(e) => setTierMultiplier(e.target.value)} placeholder="Multiplier" className="h-10 rounded-sm border border-border bg-background px-3 text-sm" />
            <input type="number" step="0.5" value={tierDiscount} onChange={(e) => setTierDiscount(e.target.value)} placeholder="Discount %" className="h-10 rounded-sm border border-border bg-background px-3 text-sm" />
            <input type="number" value={tierPriority} onChange={(e) => setTierPriority(e.target.value)} placeholder="Priority" className="h-10 rounded-sm border border-border bg-background px-3 text-sm" />
          </div>
          <label className="flex items-center gap-2 text-sm">
            <input type="checkbox" checked={tierFreeDelivery} onChange={(e) => setTierFreeDelivery(e.target.checked)} />
            <span>Free Delivery</span>
          </label>
          <div className="flex justify-end gap-2">
            <Button variant="outline" onClick={() => setTierModalOpen(false)}>{t("common.cancel")}</Button>
            <Button disabled={saveTierMutation.isPending} onClick={() => saveTierMutation.mutate()}>{t("common.save")}</Button>
          </div>
        </div>
      </Modal>

      <Modal open={rewardModalOpen} onClose={() => setRewardModalOpen(false)} title={t("loyalty.tabRewards")} size="md">
        <div className="space-y-3">
          <input value={rewCode} disabled={Boolean(editingReward)} onChange={(e) => setRewCode(e.target.value)} placeholder="Code (e.g. REW-5OFF)" className="h-10 w-full rounded-sm border border-border bg-background px-3 text-sm" />
          <input value={rewTitle} onChange={(e) => setRewTitle(e.target.value)} placeholder="Title" className="h-10 w-full rounded-sm border border-border bg-background px-3 text-sm" />
          <input value={rewTitleKm} onChange={(e) => setRewTitleKm(e.target.value)} placeholder="Title (KM)" className="h-10 w-full rounded-sm border border-border bg-background px-3 text-sm" />
          <select value={rewType} onChange={(e) => setRewType(e.target.value as typeof rewType)} className="h-10 w-full rounded-sm border border-border bg-background px-3 text-sm">
            <option value="FIXED_DISCOUNT">FIXED_DISCOUNT</option>
            <option value="PERCENTAGE_DISCOUNT">PERCENTAGE_DISCOUNT</option>
            <option value="FREE_DELIVERY">FREE_DELIVERY</option>
          </select>
          <div className="grid grid-cols-3 gap-2">
            <input type="number" value={rewCost} onChange={(e) => setRewCost(e.target.value)} placeholder="Pts Cost" className="h-10 rounded-sm border border-border bg-background px-3 text-sm" />
            <input type="number" step="0.5" value={rewValue} onChange={(e) => setRewValue(e.target.value)} placeholder="Value" className="h-10 rounded-sm border border-border bg-background px-3 text-sm" />
            <input type="number" step="0.5" value={rewMinOrder} onChange={(e) => setRewMinOrder(e.target.value)} placeholder="Min $" className="h-10 rounded-sm border border-border bg-background px-3 text-sm" />
          </div>
          <div className="flex justify-end gap-2">
            <Button variant="outline" onClick={() => setRewardModalOpen(false)}>{t("common.cancel")}</Button>
            <Button disabled={saveRewardMutation.isPending} onClick={() => saveRewardMutation.mutate()}>{t("common.save")}</Button>
          </div>
        </div>
      </Modal>

      <Modal open={Boolean(adjustTarget)} onClose={() => setAdjustTarget(null)} title={`${t("loyalty.adjustPoints")} · ${adjustTarget?.customerName ?? ""}`} size="md">
        <div className="space-y-3">
          <input type="number" value={adjustDelta} onChange={(e) => setAdjustDelta(e.target.value)} placeholder="Points delta (+/-)" className="h-10 w-full rounded-sm border border-border bg-background px-3 text-sm" />
          <input value={adjustReason} onChange={(e) => setAdjustReason(e.target.value)} placeholder="Adjustment reason" className="h-10 w-full rounded-sm border border-border bg-background px-3 text-sm" />
          <div className="flex justify-end gap-2">
            <Button variant="outline" onClick={() => setAdjustTarget(null)}>{t("common.cancel")}</Button>
            <Button disabled={!adjustReason.trim() || adjustMutation.isPending} onClick={() => adjustMutation.mutate()}>{t("common.save")}</Button>
          </div>
        </div>
      </Modal>
    </AdminShell>
  );
}
