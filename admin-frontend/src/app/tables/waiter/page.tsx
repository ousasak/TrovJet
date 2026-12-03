"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { ChefHat, Minus, Plus, Receipt, Search, ShoppingBag, Trash2, Users, Utensils } from "lucide-react";
import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { Suspense, useMemo, useState } from "react";
import { AdminShell } from "@/components/layout/app-shell";
import { TablesSubnav } from "@/components/shared/tables-subnav";
import { Button } from "@/components/ui/button";
import { Modal } from "@/components/ui/modal";
import { EmptyState, ErrorState, LoadingSkeleton, StatusBadge } from "@/components/ui/state-views";
import { API_BASE_URL, api } from "@/services/client";
import { useAuthSession } from "@/stores/auth-store";
import { useLanguage } from "@/components/providers/language-provider";
import { kitchenStatusLabelKey, sessionStatusLabelKey, tableStatusLabelKey } from "@/lib/labels";
import { cn, formatUsd, resolveMediaUrl } from "@/lib/utils";
import type { AdminFood, AdminShop, DiningSessionRecord, DiningTableRecord, WaiterOverviewResponse } from "@/types";

type CartLine = {
  key: string;
  food: AdminFood;
  quantity: number;
  selections: Array<{ group_id: string; groupName: string; choice_id: string; choiceName: string; priceDelta: number }>;
  addon_ids: string[];
  addonNames: string[];
  unitPrice: number;
  note: string;
};

function WaiterWorkspaceContent() {
  const { t } = useLanguage();
  const session = useAuthSession();
  const searchParams = useSearchParams();
  const queryClient = useQueryClient();
  const enabled = Boolean(session.authenticated);

  const initialSessionId = searchParams.get("sessionId");
  const [tableTab, setTableTab] = useState<"my" | "all" | "available">("all");
  const [manualSessionId, setManualSessionId] = useState<number | null>(null);
  const selectedSessionId = manualSessionId ?? (initialSessionId ? Number(initialSessionId) : null);

  // Ordering cart
  const [categoryFilter, setCategoryFilter] = useState("");
  const [foodSearch, setFoodSearch] = useState("");
  const [cart, setCart] = useState<CartLine[]>([]);
  const [orderNotes, setOrderNotes] = useState("");
  const [customizingFood, setCustomizingFood] = useState<AdminFood | null>(null);
  const [draftSelections, setDraftSelections] = useState<Record<string, string>>({});
  const [draftAddons, setDraftAddons] = useState<string[]>([]);
  const [draftNote, setDraftNote] = useState("");

  // Start session modal
  const [seatingTable, setSeatingTable] = useState<DiningTableRecord | null>(null);
  const [guestCount, setGuestCount] = useState("2");
  const [actionError, setActionError] = useState<string | null>(null);

  const overviewQuery = useQuery({
    queryKey: ["waiter-overview"],
    queryFn: async () => {
      const res = await api.get<WaiterOverviewResponse>("/admin/waiter/overview");
      return res.data;
    },
    enabled,
    refetchInterval: 5_000,
  });

  const shopQuery = useQuery({
    queryKey: ["public-shop-menu"],
    queryFn: async () => {
      const res = await api.get<AdminShop & { foods: AdminFood[]; menuCategories: string[] }>("/shop");
      return res.data;
    },
    enabled,
  });

  const activeSessionDetailQuery = useQuery({
    queryKey: ["admin-dining-session-detail", selectedSessionId],
    queryFn: async () => {
      const res = await api.get<DiningSessionRecord>(`/admin/table-sessions/${selectedSessionId}`);
      return res.data;
    },
    enabled: enabled && selectedSessionId !== null,
    refetchInterval: 5_000,
  });

  async function refreshAll() {
    await Promise.all([
      queryClient.invalidateQueries({ queryKey: ["waiter-overview"] }),
      queryClient.invalidateQueries({ queryKey: ["admin-dining-session-detail"] }),
      queryClient.invalidateQueries({ queryKey: ["admin-tables-board"] }),
      queryClient.invalidateQueries({ queryKey: ["kds-board"] }),
    ]);
  }

  const startSessionMutation = useMutation({
    mutationFn: async (tableId: number) =>
      api.post<DiningSessionRecord>("/admin/table-sessions", {
        dining_table_id: tableId,
        guest_count: Math.max(1, Number(guestCount || 2)),
        waiter_user_id: session.user?.id,
      }),
    onSuccess: async (res) => {
      setSeatingTable(null);
      setManualSessionId(res.data.id);
      setActionError(null);
      await refreshAll();
    },
    onError: (err) => setActionError(err instanceof Error ? err.message : t("common.errorTitle")),
  });

  const submitRoundMutation = useMutation({
    mutationFn: async () => {
      if (!selectedSessionId) throw new Error("No session selected");
      return api.post(`/admin/table-sessions/${selectedSessionId}/orders`, {
        idempotency_key: `waiter-${selectedSessionId}-${Date.now()}-${Math.random().toString(36).slice(2, 6)}`,
        special_instructions: orderNotes.trim() || undefined,
        items: cart.map((line) => ({
          food_id: line.food.id,
          quantity: line.quantity,
          selections: line.selections.map((s) => ({ group_id: s.group_id, choice_id: s.choice_id })),
          addon_ids: line.addon_ids,
          note: line.note || undefined,
        })),
      });
    },
    onSuccess: async () => {
      setCart([]);
      setOrderNotes("");
      setActionError(null);
      await refreshAll();
    },
    onError: (err) => setActionError(err instanceof Error ? err.message : t("common.errorTitle")),
  });

  const requestBillMutation = useMutation({
    mutationFn: async (sessionId: number) => api.post(`/admin/table-sessions/${sessionId}/request-bill`, {}),
    onSuccess: async () => {
      setActionError(null);
      await refreshAll();
    },
    onError: (err) => setActionError(err instanceof Error ? err.message : t("common.errorTitle")),
  });

  const overview = overviewQuery.data;
  const foods = shopQuery.data?.foods ?? [];
  const categories = shopQuery.data?.menuCategories ?? [];

  const displayedTables = useMemo(() => {
    const all = overview?.tables ?? [];
    if (tableTab === "available") return all.filter((tbl) => tbl.status === "AVAILABLE" && tbl.isActive);
    if (tableTab === "my") {
      const mySessionIds = new Set((overview?.mySessions ?? []).map((s) => s.id));
      return all.filter((tbl) => tbl.currentSessionId !== null && mySessionIds.has(tbl.currentSessionId));
    }
    return all.filter((tbl) => tbl.isActive);
  }, [overview, tableTab]);

  const filteredFoods = foods.filter((f) => {
    if (!f.available) return false;
    if (categoryFilter && f.category !== categoryFilter) return false;
    if (foodSearch.trim()) {
      const q = foodSearch.trim().toLowerCase();
      return f.name.toLowerCase().includes(q) || Boolean(f.sku?.toLowerCase().includes(q));
    }
    return true;
  });

  function openCustomize(food: AdminFood) {
    const defaults: Record<string, string> = {};
    food.optionGroups.forEach((g) => {
      if (g.choices[0]) defaults[g.id] = g.choices[0].id;
    });
    setDraftSelections(defaults);
    setDraftAddons([]);
    setDraftNote("");
    setCustomizingFood(food);
  }

  function addLineToCart(
    food: AdminFood,
    selections: CartLine["selections"],
    addonIds: string[],
    note: string
  ) {
    const base = food.discountPrice ?? food.price;
    const optDelta = selections.reduce((sum, s) => sum + s.priceDelta, 0);
    const chosenAddons = food.addons.filter((a) => addonIds.includes(a.id));
    const addonTotal = chosenAddons.reduce((sum, a) => sum + a.price, 0);
    const unitPrice = Math.round((base + optDelta + addonTotal) * 100) / 100;
    const key = JSON.stringify({
      id: food.id,
      sel: selections.map((s) => `${s.group_id}:${s.choice_id}`).sort(),
      add: [...addonIds].sort(),
      note: note.trim(),
    });

    setCart((prev) => {
      const existing = prev.find((l) => l.key === key);
      if (existing) {
        return prev.map((l) => (l.key === key ? { ...l, quantity: l.quantity + 1 } : l));
      }
      return [
        ...prev,
        {
          key,
          food,
          quantity: 1,
          selections,
          addon_ids: addonIds,
          addonNames: chosenAddons.map((a) => a.name),
          unitPrice,
          note: note.trim(),
        },
      ];
    });
  }

  const activeDetail = activeSessionDetailQuery.data;
  const cartTotal = Math.round(cart.reduce((s, l) => s + l.unitPrice * l.quantity, 0) * 100) / 100;

  return (
    <AdminShell title={t("waiter.title")} subtitle={t("waiter.subtitle")}>
      <div className="space-y-5">
        <TablesSubnav
          syncMode={overview?.sync.mode}
          onRefresh={() => void refreshAll()}
          isFetching={overviewQuery.isFetching}
        />

        {actionError && (
          <div className="rounded-sm border border-error/30 bg-error/10 px-4 py-3 text-xs font-semibold text-error">
            {actionError}
          </div>
        )}

        <div className="grid gap-5 lg:grid-cols-[320px_1fr]">
          {/* Left: Floor Table Switcher */}
          <aside className="space-y-3 rounded-[var(--radius)] border border-border bg-card p-4">
            <div className="grid grid-cols-3 gap-1 rounded-sm bg-background p-1 text-[11px] font-semibold">
              {(
                [
                  { id: "all", label: t("waiter.allTables") },
                  { id: "my", label: t("waiter.myTables") },
                  { id: "available", label: t("waiter.availableTables") },
                ] as const
              ).map((tab) => (
                <button
                  key={tab.id}
                  type="button"
                  onClick={() => setTableTab(tab.id)}
                  className={cn(
                    "cursor-pointer rounded-sm px-2 py-1.5 transition-colors",
                    tableTab === tab.id ? "bg-primary text-white" : "text-muted hover:text-foreground"
                  )}
                >
                  {tab.label}
                </button>
              ))}
            </div>

            {overviewQuery.isLoading ? (
              <LoadingSkeleton rows={4} />
            ) : overviewQuery.isError ? (
              <ErrorState message={overviewQuery.error?.message} onRetry={() => void overviewQuery.refetch()} />
            ) : displayedTables.length === 0 ? (
              <EmptyState title={t("tables.empty")} />
            ) : (
              <div className="grid max-h-[65vh] grid-cols-2 gap-2 overflow-y-auto pr-1">
                {displayedTables.map((tbl) => {
                  const isSelected = tbl.currentSessionId !== null && tbl.currentSessionId === selectedSessionId;
                  return (
                    <button
                      key={tbl.id}
                      type="button"
                      onClick={() => {
                        if (tbl.currentSessionId) {
                          setManualSessionId(tbl.currentSessionId);
                        } else if (tbl.status === "AVAILABLE") {
                          setSeatingTable(tbl);
                          setGuestCount(String(Math.min(2, tbl.capacity)));
                        }
                      }}
                      className={cn(
                        "flex cursor-pointer flex-col justify-between rounded-sm border p-2.5 text-left text-xs transition-colors",
                        isSelected
                          ? "border-primary bg-primary-soft"
                          : tbl.status === "OCCUPIED"
                            ? "border-error/40 bg-error/5"
                            : "border-border bg-background hover:border-primary/40"
                      )}
                    >
                      <div className="flex items-center justify-between gap-1">
                        <span className="font-bold text-foreground">{tbl.tableNumber}</span>
                        <span className="inline-flex items-center gap-0.5 text-[10px] text-muted">
                          <Users className="h-3 w-3" aria-hidden />
                          {tbl.currentSession?.guestCount ?? tbl.capacity}
                        </span>
                      </div>
                      <StatusBadge
                        value={tbl.status}
                        label={t(tableStatusLabelKey(tbl.status))}
                        className="mt-1.5 w-fit text-[10px]"
                      />
                      {tbl.currentSession && (
                        <span className="mt-1 font-bold text-primary">
                          {formatUsd(tbl.currentSession.total)}
                        </span>
                      )}
                    </button>
                  );
                })}
              </div>
            )}
          </aside>

          {/* Right: Active Table Ordering & KDS Status */}
          <section className="space-y-4">
            {!selectedSessionId || !activeDetail ? (
              <div className="rounded-[var(--radius)] border border-border bg-card p-6">
                <EmptyState title={t("pos.noTableSelected")} />
              </div>
            ) : (
              <>
                {/* Active Tab Header */}
                <div className="flex flex-wrap items-center justify-between gap-3 rounded-[var(--radius)] border border-border bg-card p-4 text-xs">
                  <div>
                    <div className="flex flex-wrap items-center gap-2">
                      <h2 className="font-[family-name:var(--font-display)] text-lg font-bold text-foreground">
                        {activeDetail.tableLabel || activeDetail.primaryTableNumber}
                      </h2>
                      <span className="font-mono text-muted">{activeDetail.sessionNumber}</span>
                      <StatusBadge value={activeDetail.status} label={t(sessionStatusLabelKey(activeDetail.status))} />
                    </div>
                    <p className="mt-1 text-muted">
                      {t("waiter.currentTab")}: <strong className="text-foreground">{formatUsd(activeDetail.financials.total)}</strong> ·{" "}
                      {t("waiter.remainingBalance")}:{" "}
                      <strong className="text-warning">{formatUsd(activeDetail.financials.outstandingBalance)}</strong>
                    </p>
                  </div>

                  <div className="flex flex-wrap gap-2">
                    {activeDetail.status === "OPEN" && (
                      <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={() => requestBillMutation.mutate(activeDetail.id)}
                      >
                        <Receipt className="h-3.5 w-3.5" aria-hidden />
                        {t("sessions.requestBill")}
                      </Button>
                    )}
                    <Link href={`/tables/sessions?sessionId=${activeDetail.id}`}>
                      <Button type="button" size="sm" variant="outline">
                        {t("tables.openDetail")}
                      </Button>
                    </Link>
                  </div>
                </div>

                <div className="grid gap-4 xl:grid-cols-[1fr_340px]">
                  {/* Menu Selector */}
                  <div className="space-y-3 rounded-[var(--radius)] border border-border bg-card p-4">
                    <div className="relative">
                      <Search className="pointer-events-none absolute left-3 top-2.5 h-4 w-4 text-muted" aria-hidden />
                      <input
                        type="search"
                        value={foodSearch}
                        onChange={(e) => setFoodSearch(e.target.value)}
                        placeholder={t("pos.searchPlaceholder")}
                        className="h-9 w-full rounded-sm border border-border bg-background pl-9 pr-3 text-xs outline-none focus:border-primary"
                      />
                    </div>
                    <div className="flex flex-wrap gap-1.5">
                      <button
                        type="button"
                        onClick={() => setCategoryFilter("")}
                        className={cn(
                          "cursor-pointer rounded-sm px-3 py-1 text-xs font-semibold",
                          categoryFilter === "" ? "bg-primary text-white" : "bg-background text-muted"
                        )}
                      >
                        {t("common.all")}
                      </button>
                      {categories.map((c) => (
                        <button
                          key={c}
                          type="button"
                          onClick={() => setCategoryFilter(c)}
                          className={cn(
                            "cursor-pointer rounded-sm px-3 py-1 text-xs font-semibold",
                            categoryFilter === c ? "bg-primary text-white" : "bg-background text-muted"
                          )}
                        >
                          {c}
                        </button>
                      ))}
                    </div>

                    <div className="grid gap-2.5 sm:grid-cols-2">
                      {filteredFoods.map((food) => {
                        const img = resolveMediaUrl(food.imageUrl, API_BASE_URL);
                        const price = food.discountPrice ?? food.price;
                        return (
                          <button
                            key={food.id}
                            type="button"
                            onClick={() =>
                              food.optionGroups.length === 0 && food.addons.length === 0
                                ? addLineToCart(food, [], [], "")
                                : openCustomize(food)
                            }
                            className="flex cursor-pointer items-center gap-3 rounded-sm border border-border bg-background p-2.5 text-left transition-colors hover:border-primary"
                          >
                            {img ? (
                              // eslint-disable-next-line @next/next/no-img-element
                              <img src={img} alt={food.name} className="h-12 w-12 shrink-0 rounded-md object-cover" />
                            ) : (
                              <div className="grid h-12 w-12 shrink-0 place-items-center rounded-md bg-primary-soft text-xl">
                                {food.emoji ?? "🍲"}
                              </div>
                            )}
                            <div className="min-w-0 flex-1">
                              <p className="truncate text-xs font-bold text-foreground">{food.name}</p>
                              <p className="text-xs font-bold text-primary">{formatUsd(price)}</p>
                            </div>
                          </button>
                        );
                      })}
                    </div>
                  </div>

                  {/* Round Cart + Live KDS Item Readiness */}
                  <div className="space-y-4">
                    <div className="rounded-[var(--radius)] border border-border bg-card p-4 text-xs">
                      <div className="flex items-center justify-between border-b border-border pb-2.5">
                        <span className="inline-flex items-center gap-1.5 font-bold text-foreground">
                          <ShoppingBag className="h-4 w-4 text-primary" aria-hidden />
                          {t("sessions.addOrder")}
                        </span>
                        {cart.length > 0 && (
                          <button
                            type="button"
                            onClick={() => setCart([])}
                            className="cursor-pointer text-error hover:underline"
                          >
                            <Trash2 className="h-3.5 w-3.5" aria-hidden />
                          </button>
                        )}
                      </div>

                      <div className="my-3 max-h-60 space-y-2 overflow-y-auto">
                        {cart.length === 0 ? (
                          <p className="py-4 text-center text-muted">{t("pos.cartEmpty")}</p>
                        ) : (
                          cart.map((line) => (
                            <div key={line.key} className="rounded-sm border border-border bg-background p-2">
                              <div className="flex justify-between gap-2 font-bold">
                                <span>{line.food.name}</span>
                                <span>{formatUsd(line.unitPrice * line.quantity)}</span>
                              </div>
                              <input
                                placeholder={t("pos.itemNotePlaceholder")}
                                value={line.note}
                                onChange={(e) =>
                                  setCart((prev) =>
                                    prev.map((l) => (l.key === line.key ? { ...l, note: e.target.value } : l))
                                  )
                                }
                                className="mt-1.5 h-7 w-full rounded-sm border border-border bg-card px-2 text-[11px] outline-none focus:border-primary"
                              />
                              <div className="mt-1.5 flex items-center gap-1.5">
                                <button
                                  type="button"
                                  onClick={() =>
                                    setCart((prev) =>
                                      prev
                                        .map((l) =>
                                          l.key === line.key ? { ...l, quantity: l.quantity - 1 } : l
                                        )
                                        .filter((l) => l.quantity > 0)
                                    )
                                  }
                                  className="grid h-6 w-6 cursor-pointer place-items-center rounded border border-border bg-card"
                                >
                                  <Minus className="h-3 w-3" aria-hidden />
                                </button>
                                <span className="w-5 text-center font-bold">{line.quantity}</span>
                                <button
                                  type="button"
                                  onClick={() =>
                                    setCart((prev) =>
                                      prev.map((l) =>
                                        l.key === line.key ? { ...l, quantity: l.quantity + 1 } : l
                                      )
                                    )
                                  }
                                  className="grid h-6 w-6 cursor-pointer place-items-center rounded border border-border bg-card"
                                >
                                  <Plus className="h-3 w-3" aria-hidden />
                                </button>
                              </div>
                            </div>
                          ))
                        )}
                      </div>

                      <input
                        placeholder={t("pos.notesPlaceholder")}
                        value={orderNotes}
                        onChange={(e) => setOrderNotes(e.target.value)}
                        className="mb-3 h-9 w-full rounded-sm border border-border bg-background px-2.5 outline-none focus:border-primary"
                      />

                      <div className="mb-3 flex justify-between font-bold text-foreground">
                        <span>{t("orders.colTotal")}</span>
                        <span>{formatUsd(cartTotal)}</span>
                      </div>

                      <Button
                        type="button"
                        className="w-full"
                        disabled={cart.length === 0 || submitRoundMutation.isPending}
                        onClick={() => submitRoundMutation.mutate()}
                      >
                        <ChefHat className="h-4 w-4" aria-hidden />
                        {t("waiter.sendToKitchen")}
                      </Button>
                    </div>

                    {/* Kitchen Preparation Status */}
                    <div className="rounded-[var(--radius)] border border-border bg-card p-4 text-xs">
                      <h3 className="mb-2 font-bold text-foreground">{t("orders.kitchenStatus")}</h3>
                      {(activeDetail.orders ?? []).length === 0 ? (
                        <p className="text-muted">{t("common.emptyTitle")}</p>
                      ) : (
                        <div className="space-y-2">
                          {(activeDetail.orders ?? []).map((ord) => (
                            <div key={ord.id} className="rounded-sm bg-background p-2.5">
                              <div className="flex items-center justify-between">
                                <span className="font-bold">
                                  {ord.number} · {t("sessions.round")} {ord.orderRound ?? 1}
                                </span>
                                {ord.kitchenStatus && (
                                  <StatusBadge
                                    value={ord.kitchenStatus}
                                    label={t(kitchenStatusLabelKey(ord.kitchenStatus))}
                                  />
                                )}
                              </div>
                              <ul className="mt-1.5 space-y-0.5 text-[11px] text-muted">
                                {ord.lines.map((line) => (
                                  <li key={line.key} className="flex justify-between">
                                    <span>
                                      {line.quantity}× {line.name}
                                    </span>
                                    <span>{formatUsd(line.lineTotal)}</span>
                                  </li>
                                ))}
                              </ul>
                            </div>
                          ))}
                        </div>
                      )}
                    </div>
                  </div>
                </div>
              </>
            )}
          </section>
        </div>
      </div>

      {/* Seat Walk-In Modal */}
      <Modal
        open={Boolean(seatingTable)}
        onClose={() => setSeatingTable(null)}
        title={seatingTable ? `${t("tables.startSession")} · ${seatingTable.tableNumber}` : ""}
        size="md"
      >
        {seatingTable && (
          <form
            onSubmit={(e) => {
              e.preventDefault();
              startSessionMutation.mutate(seatingTable.id);
            }}
            className="space-y-4 text-xs"
          >
            <label className="block">
              <span className="font-semibold text-foreground">{t("sessions.guestCount")}</span>
              <input
                required
                type="number"
                min="1"
                max="100"
                value={guestCount}
                onChange={(e) => setGuestCount(e.target.value)}
                className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm"
              />
            </label>
            <div className="flex justify-end gap-2">
              <Button type="button" variant="outline" onClick={() => setSeatingTable(null)}>
                {t("common.cancel")}
              </Button>
              <Button type="submit" disabled={startSessionMutation.isPending}>
                <Utensils className="h-3.5 w-3.5" aria-hidden />
                {t("tables.startSession")}
              </Button>
            </div>
          </form>
        )}
      </Modal>

      {/* Food Customization Modal */}
      <Modal
        open={Boolean(customizingFood)}
        onClose={() => setCustomizingFood(null)}
        title={customizingFood?.name ?? t("pos.selectOptions")}
        size="md"
      >
        {customizingFood && (
          <div className="space-y-4 text-xs">
            {customizingFood.optionGroups.map((group) => (
              <div key={group.id} className="space-y-2">
                <p className="font-bold uppercase text-muted">{group.name}</p>
                <div className="flex flex-wrap gap-2">
                  {group.choices.map((choice) => (
                    <button
                      key={choice.id}
                      type="button"
                      onClick={() =>
                        setDraftSelections((prev) => ({ ...prev, [group.id]: choice.id }))
                      }
                      className={cn(
                        "cursor-pointer rounded-sm border px-3 py-1.5 font-semibold",
                        draftSelections[group.id] === choice.id
                          ? "border-primary bg-primary text-white"
                          : "border-border bg-background text-foreground"
                      )}
                    >
                      {choice.name}
                      {choice.priceDelta > 0 ? ` (+${formatUsd(choice.priceDelta)})` : ""}
                    </button>
                  ))}
                </div>
              </div>
            ))}
            {customizingFood.addons.length > 0 && (
              <div className="space-y-1.5">
                <p className="font-bold uppercase text-muted">{t("foods.addons")}</p>
                {customizingFood.addons.map((addon) => (
                  <label
                    key={addon.id}
                    className="flex cursor-pointer items-center justify-between rounded-sm border border-border bg-background px-3 py-2"
                  >
                    <span className="flex items-center gap-2 font-semibold">
                      <input
                        type="checkbox"
                        checked={draftAddons.includes(addon.id)}
                        onChange={(e) =>
                          setDraftAddons((prev) =>
                            e.target.checked ? [...prev, addon.id] : prev.filter((id) => id !== addon.id)
                          )
                        }
                        className="h-4 w-4 accent-[var(--primary)]"
                      />
                      {addon.name}
                    </span>
                    <span>+{formatUsd(addon.price)}</span>
                  </label>
                ))}
              </div>
            )}
            <input
              placeholder={t("pos.itemNotePlaceholder")}
              value={draftNote}
              onChange={(e) => setDraftNote(e.target.value)}
              className="h-10 w-full rounded-sm border border-border bg-background px-3 text-sm"
            />
            <div className="flex justify-end gap-2">
              <Button type="button" variant="outline" onClick={() => setCustomizingFood(null)}>
                {t("common.cancel")}
              </Button>
              <Button
                type="button"
                onClick={() => {
                  const sels: CartLine["selections"] = [];
                  for (const g of customizingFood.optionGroups) {
                    const ch = g.choices.find((c) => c.id === draftSelections[g.id]);
                    if (ch) {
                      sels.push({
                        group_id: g.id,
                        groupName: g.name,
                        choice_id: ch.id,
                        choiceName: ch.name,
                        priceDelta: ch.priceDelta,
                      });
                    }
                  }
                  addLineToCart(customizingFood, sels, draftAddons, draftNote);
                  setCustomizingFood(null);
                }}
              >
                {t("pos.addToCart")}
              </Button>
            </div>
          </div>
        )}
      </Modal>
    </AdminShell>
  );
}

export default function WaiterPage() {
  return (
    <Suspense fallback={<LoadingSkeleton rows={4} />}>
      <WaiterWorkspaceContent />
    </Suspense>
  );
}
