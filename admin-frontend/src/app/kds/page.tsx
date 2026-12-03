"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import {
  AlertTriangle,
  ArrowUp,
  Bell,
  Check,
  CheckCheck,
  ChefHat,
  ChevronDown,
  ChevronUp,
  Clock,
  Maximize2,
  Minimize2,
  Plus,
  Printer,
  Settings2,
  Volume2,
  VolumeX,
  WifiOff,
} from "lucide-react";
import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import { AdminShell } from "@/components/layout/app-shell";
import { RefreshButton } from "@/components/shared/refresh-button";
import { Button } from "@/components/ui/button";
import { Modal } from "@/components/ui/modal";
import {
  EmptyState,
  ErrorState,
  LoadingSkeleton,
  StatusBadge,
} from "@/components/ui/state-views";
import { api } from "@/services/client";
import { useAuthSession } from "@/stores/auth-store";
import { useLanguage } from "@/components/providers/language-provider";
import { kitchenStatusLabelKey, paymentStatusLabelKey } from "@/lib/labels";
import { createPersistentStore, useHydrated, useStore } from "@/lib/store";
import { cn, formatDateTime } from "@/lib/utils";
import type {
  KdsBoardResponse,
  KitchenStation,
  KitchenStatus,
  KitchenTicket,
  KitchenTicketItem,
} from "@/types";

const KDS_STATION_STORAGE_KEY = "trovjet_kds_station_id";
const KDS_SOUND_STORAGE_KEY = "trovjet_kds_sound";

const kdsStationStore = createPersistentStore<number | null>(
  KDS_STATION_STORAGE_KEY,
  null,
);
const kdsSoundStore = createPersistentStore<boolean>(
  KDS_SOUND_STORAGE_KEY,
  false,
);

function formatElapsed(seconds: number): string {
  const m = Math.floor(seconds / 60);
  const s = seconds % 60;
  return `${String(m).padStart(2, "0")}:${String(s).padStart(2, "0")}`;
}

function ticketStatusRank(status: KitchenStatus): number {
  switch (status) {
    case "NEW":
    case "ACCEPTED":
    case "PREPARING":
    case "READY":
      return 0;
    case "SERVED":
      return 1;
    case "CANCELLED":
      return 2;
    default:
      return 3;
  }
}

function playKdsChime() {
  if (typeof window === "undefined") return;
  try {
    const AudioCtx =
      window.AudioContext ||
      (window as unknown as { webkitAudioContext: typeof AudioContext })
        .webkitAudioContext;
    if (!AudioCtx) return;
    const ctx = new AudioCtx();
    const osc = ctx.createOscillator();
    const gain = ctx.createGain();
    osc.type = "sine";
    osc.frequency.setValueAtTime(880, ctx.currentTime);
    osc.frequency.setValueAtTime(1174.66, ctx.currentTime + 0.12);
    gain.gain.setValueAtTime(0.08, ctx.currentTime);
    gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.35);
    osc.connect(gain);
    gain.connect(ctx.destination);
    osc.start();
    osc.stop(ctx.currentTime + 0.36);
  } catch {
    // Ignore browser audio restriction errors cleanly
  }
}

export default function KdsPage() {
  const { t, locale } = useLanguage();
  const session = useAuthSession();
  const queryClient = useQueryClient();
  const enabled = Boolean(session.authenticated);
  const isManagerOrAdmin =
    session.user?.role === "admin" || session.user?.role === "restaurant_owner";

  const hydrated = useHydrated();
  const storedStationId = useStore(kdsStationStore);
  const storedSound = useStore(kdsSoundStore);

  const stationId = hydrated ? storedStationId : null;
  const soundEnabled = hydrated ? storedSound : false;

  const [statusFilter, setStatusFilter] = useState<
    "" | KitchenStatus | "DELAYED"
  >("");
  const [includeCompleted, setIncludeCompleted] = useState(false);
  const [alertsOpen, setAlertsOpen] = useState(false);
  const [isFullscreen, setIsFullscreen] = useState(false);

  const updateStationId = useCallback((nextId: number | null) => {
    kdsStationStore.set(nextId);
  }, []);

  const toggleSound = useCallback(() => {
    kdsSoundStore.set((prev) => !prev);
  }, []);

  const [kotTicket, setKotTicket] = useState<KitchenTicket | null>(null);
  const [kotStationFilter, setKotStationFilter] = useState<number | null>(null);
  const [overrideTarget, setOverrideTarget] = useState<{
    item: KitchenTicketItem;
    ticket: KitchenTicket;
  } | null>(null);
  const [overrideStatus, setOverrideStatus] =
    useState<KitchenStatus>("PREPARING");
  const [overrideReason, setOverrideReason] = useState("");
  const [stationModalOpen, setStationModalOpen] = useState(false);
  const [newStationName, setNewStationName] = useState("");
  const [newStationNameKm, setNewStationNameKm] = useState("");
  const [newStationColor, setNewStationColor] = useState("#00008b");

  const alertedTicketIdsRef = useRef<Set<number>>(new Set());
  const initialLoadRef = useRef(true);

  const boardQuery = useQuery({
    queryKey: ["kds-board", { stationId, includeCompleted }],
    queryFn: async () => {
      const params = new URLSearchParams();
      if (stationId !== null) params.set("station_id", String(stationId));
      if (includeCompleted) params.set("include_completed", "1");
      const res = await api.get<KdsBoardResponse>(
        `/admin/kds/board?${params.toString()}`,
      );
      return res.data;
    },
    enabled,
    refetchInterval: 5_000,
    refetchOnWindowFocus: true,
    refetchOnReconnect: true,
  });

  // Alert sound once per newly arrived ticket when sound is enabled
  useEffect(() => {
    const tickets = boardQuery.data?.tickets;
    if (!tickets) return;

    if (initialLoadRef.current) {
      tickets.forEach((tk) => alertedTicketIdsRef.current.add(tk.id));
      initialLoadRef.current = false;
      return;
    }

    let hasNew = false;
    tickets.forEach((tk) => {
      if (!alertedTicketIdsRef.current.has(tk.id)) {
        alertedTicketIdsRef.current.add(tk.id);
        if (tk.status === "NEW") hasNew = true;
      }
    });

    if (hasNew && soundEnabled) {
      playKdsChime();
    }
  }, [boardQuery.data?.tickets, soundEnabled]);

  const toggleFullscreen = useCallback(() => {
    if (typeof document === "undefined") return;
    if (!document.fullscreenElement) {
      document.documentElement
        .requestFullscreen?.()
        .then(() => setIsFullscreen(true))
        .catch(() => {});
    } else {
      document
        .exitFullscreen?.()
        .then(() => setIsFullscreen(false))
        .catch(() => {});
    }
  }, []);

  const itemMutation = useMutation({
    mutationFn: async ({
      itemId,
      status,
      override,
      reason,
    }: {
      itemId: number;
      status: KitchenStatus;
      override?: boolean;
      reason?: string;
    }) => {
      return api.patch<KitchenTicket>(`/admin/kds/items/${itemId}/status`, {
        status,
        override: override ?? false,
        reason,
      });
    },
    onSuccess: async () => {
      setOverrideTarget(null);
      setOverrideReason("");
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ["kds-board"] }),
        queryClient.invalidateQueries({ queryKey: ["admin-orders"] }),
      ]);
    },
  });

  const ticketMutation = useMutation({
    mutationFn: async ({
      ticketId,
      status,
      targetStationId,
    }: {
      ticketId: number;
      status: KitchenStatus;
      targetStationId?: number | null;
    }) => {
      return api.patch<KitchenTicket>(`/admin/kds/tickets/${ticketId}/status`, {
        status,
        station_id: targetStationId ?? undefined,
      });
    },
    onSuccess: async () => {
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ["kds-board"] }),
        queryClient.invalidateQueries({ queryKey: ["admin-orders"] }),
      ]);
    },
  });

  const priorityMutation = useMutation({
    mutationFn: async ({
      ticketId,
      priority,
    }: {
      ticketId: number;
      priority: number;
    }) => {
      return api.patch<KitchenTicket>(
        `/admin/kds/tickets/${ticketId}/priority`,
        {
          priority,
          reason: "KDS manual priority bump",
        },
      );
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ["kds-board"] });
    },
  });

  const ackMutation = useMutation({
    mutationFn: async (notificationId: number) => {
      return api.post(`/admin/kds/notifications/${notificationId}/ack`);
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ["kds-board"] });
    },
  });

  const ackAllMutation = useMutation({
    mutationFn: async (notificationIds: number[]) => {
      await Promise.all(
        notificationIds.map((id) =>
          api.post(`/admin/kds/notifications/${id}/ack`),
        ),
      );
    },
    onSuccess: async () => {
      setAlertsOpen(false);
      await queryClient.invalidateQueries({ queryKey: ["kds-board"] });
    },
  });

  const createStationMutation = useMutation({
    mutationFn: async () => {
      return api.post<KitchenStation>("/admin/kds/stations", {
        name: newStationName.trim(),
        name_km: newStationNameKm.trim() || undefined,
        color: newStationColor,
      });
    },
    onSuccess: async () => {
      setNewStationName("");
      setNewStationNameKm("");
      await queryClient.invalidateQueries({ queryKey: ["kds-board"] });
    },
  });

  const board = boardQuery.data;
  const stations = board?.stations ?? [];
  const counts = board?.counts;
  const notifications = board?.notifications ?? [];

  const visibleTickets = useMemo(() => {
    const raw = board?.tickets ?? [];
    // Deduplicate by ticket.id defensively
    const seen = new Set<number>();
    const deduped = raw.filter((tk) => {
      if (seen.has(tk.id)) return false;
      seen.add(tk.id);
      return true;
    });

    const filtered =
      statusFilter === "DELAYED"
        ? deduped.filter((tk) => tk.isDelayed)
        : statusFilter
          ? deduped.filter((tk) => tk.status === statusFilter)
          : deduped;

    // Prioritize urgent, delayed, active, and longest-waiting tickets first
    return [...filtered].sort((a, b) => {
      const rankDiff = ticketStatusRank(a.status) - ticketStatusRank(b.status);
      if (rankDiff !== 0) return rankDiff;
      if (b.priority !== a.priority) return b.priority - a.priority;
      if (Number(b.isDelayed) !== Number(a.isDelayed)) {
        return Number(b.isDelayed) - Number(a.isDelayed);
      }
      return b.elapsedSeconds - a.elapsedSeconds;
    });
  }, [board?.tickets, statusFilter]);

  function nextActionForStatus(
    status: KitchenStatus,
  ): { next: KitchenStatus; label: string } | null {
    switch (status) {
      case "NEW":
        return { next: "ACCEPTED", label: t("kds.acceptTicket") };
      case "ACCEPTED":
        return { next: "PREPARING", label: t("kds.startPrep") };
      case "PREPARING":
        return { next: "READY", label: t("kds.markReady") };
      case "READY":
        return { next: "SERVED", label: t("kds.markServed") };
      default:
        return null;
    }
  }

  return (
    <AdminShell title={t("kds.title")} subtitle={t("kds.subtitle")}>
      <div className="space-y-4">
        {/* Compact Command Bar: Alerts, Controls, Station & Status Filters */}
        <section className="space-y-2.5 rounded-[var(--radius)] border border-border bg-card p-3">
          {/* Row 1: Connection Alert (on error), Alerts Toggle & Global Controls */}
          <div className="flex flex-wrap items-center justify-between gap-2.5">
            {(boardQuery.isError || notifications.length > 0) && (
              <div className="flex flex-wrap items-center gap-2">
                {boardQuery.isError && (
                  <span className="inline-flex h-8 items-center gap-1.5 rounded-sm border border-error/30 bg-error/10 px-2.5 text-xs font-semibold text-error">
                    <WifiOff className="h-3.5 w-3.5" aria-hidden />
                    <span>{t("kds.syncReconnecting")}</span>
                  </span>
                )}

                {notifications.length > 0 && (
                  <button
                    type="button"
                    onClick={() => setAlertsOpen((v) => !v)}
                    className={cn(
                      "inline-flex h-8 cursor-pointer items-center gap-1.5 rounded-sm border px-2.5 text-xs font-bold transition-colors",
                      alertsOpen
                        ? "border-secondary bg-secondary/20 text-foreground"
                        : "border-secondary/50 bg-secondary/10 text-warning hover:bg-secondary/20",
                    )}
                  >
                    <Bell className="h-3.5 w-3.5" aria-hidden />
                    <span>{t("kds.notifications")}</span>
                    <span className="rounded-sm bg-card px-1.5 py-0.5 text-[11px] font-extrabold text-foreground">
                      {notifications.length}
                    </span>
                    {alertsOpen ? (
                      <ChevronUp className="h-3.5 w-3.5" aria-hidden />
                    ) : (
                      <ChevronDown className="h-3.5 w-3.5" aria-hidden />
                    )}
                  </button>
                )}
              </div>
            )}

            <div className="ml-auto flex flex-wrap items-center gap-2">
              <label className="flex h-8 cursor-pointer items-center gap-1.5 rounded-sm border border-border bg-background px-2.5 text-xs font-semibold text-muted hover:text-foreground">
                <input
                  type="checkbox"
                  checked={includeCompleted}
                  onChange={(e) => setIncludeCompleted(e.target.checked)}
                  className="h-3.5 w-3.5 accent-[var(--primary)]"
                />
                <span>{t("kds.includeCompleted")}</span>
              </label>

              <Button
                type="button"
                size="sm"
                variant={soundEnabled ? "default" : "outline"}
                onClick={toggleSound}
              >
                {soundEnabled ? (
                  <Volume2 className="h-3.5 w-3.5" aria-hidden />
                ) : (
                  <VolumeX className="h-3.5 w-3.5" aria-hidden />
                )}
                {soundEnabled ? t("kds.soundOn") : t("kds.soundOff")}
              </Button>

              <Button
                type="button"
                size="sm"
                variant="outline"
                onClick={toggleFullscreen}
              >
                {isFullscreen ? (
                  <Minimize2 className="h-3.5 w-3.5" aria-hidden />
                ) : (
                  <Maximize2 className="h-3.5 w-3.5" aria-hidden />
                )}
                {isFullscreen ? t("kds.exitFullscreen") : t("kds.fullscreen")}
              </Button>

              {isManagerOrAdmin && (
                <Button
                  type="button"
                  size="sm"
                  variant="outline"
                  onClick={() => setStationModalOpen(true)}
                >
                  <Settings2 className="h-3.5 w-3.5" aria-hidden />
                  {t("kds.manageStations")}
                </Button>
              )}

              <RefreshButton
                onRefresh={() => boardQuery.refetch()}
                isFetching={boardQuery.isFetching}
              />
            </div>
          </div>

          {/* Row 2: Station Tabs (Left) & Status Filter Counts (Right) */}
          <div className="flex flex-wrap items-center justify-between gap-2.5 border-t border-border pt-2.5">
            <div className="flex flex-wrap items-center gap-1.5">
              <button
                type="button"
                onClick={() => updateStationId(null)}
                className={cn(
                  "h-8 cursor-pointer rounded-sm border px-3 text-xs font-semibold transition-colors",
                  stationId === null
                    ? "border-primary bg-primary text-white"
                    : "border-border bg-background text-muted hover:border-primary hover:text-foreground",
                )}
              >
                {t("kds.allStations")}
              </button>

              {stations.map((st) => (
                <button
                  key={st.id}
                  type="button"
                  onClick={() => updateStationId(st.id)}
                  className={cn(
                    "inline-flex h-8 cursor-pointer items-center gap-1.5 rounded-sm border px-3 text-xs font-semibold transition-colors",
                    stationId === st.id
                      ? "border-primary bg-primary text-white"
                      : "border-border bg-background text-foreground hover:border-primary",
                  )}
                >
                  <span
                    className="h-2 w-2 rounded-full"
                    style={{ backgroundColor: st.color }}
                    aria-hidden
                  />
                  <span>
                    {locale === "km" && st.nameKm ? st.nameKm : st.name}
                  </span>
                </button>
              ))}
            </div>

            {counts && (
              <div className="flex flex-wrap items-center gap-1.5">
                {(
                  [
                    {
                      key: "",
                      label: t("common.all"),
                      count:
                        (counts.NEW ?? 0) +
                        (counts.ACCEPTED ?? 0) +
                        (counts.PREPARING ?? 0) +
                        (counts.READY ?? 0),
                    },
                    {
                      key: "NEW",
                      label: t("kds.statusNew"),
                      count: counts.NEW ?? 0,
                    },
                    {
                      key: "ACCEPTED",
                      label: t("kds.statusAccepted"),
                      count: counts.ACCEPTED ?? 0,
                    },
                    {
                      key: "PREPARING",
                      label: t("kds.statusPreparing"),
                      count: counts.PREPARING ?? 0,
                    },
                    {
                      key: "READY",
                      label: t("kds.statusReady"),
                      count: counts.READY ?? 0,
                    },
                    {
                      key: "DELAYED",
                      label: t("kds.delayed"),
                      count: counts.DELAYED ?? 0,
                    },
                  ] as const
                ).map((pill) => (
                  <button
                    key={pill.key || "all"}
                    type="button"
                    onClick={() => setStatusFilter(pill.key)}
                    className={cn(
                      "flex h-8 cursor-pointer items-center gap-1.5 rounded-sm border px-2.5 text-xs font-bold transition-colors",
                      statusFilter === pill.key
                        ? "border-primary bg-primary text-white"
                        : pill.key === "DELAYED" && pill.count > 0
                          ? "border-error/40 bg-error/10 text-error"
                          : "border-border bg-background text-foreground hover:border-primary",
                    )}
                  >
                    <span>{pill.label}</span>
                    <span
                      className={cn(
                        "rounded-sm px-1.5 py-0.5 text-[11px]",
                        statusFilter === pill.key
                          ? "bg-white/20 text-white"
                          : "bg-card text-foreground",
                      )}
                    >
                      {pill.count}
                    </span>
                  </button>
                ))}
              </div>
            )}
          </div>
        </section>

        {/* Collapsible Kitchen Notifications Drawer */}
        {alertsOpen && notifications.length > 0 && (
          <section className="shrink-0 rounded-[var(--radius)] border border-secondary/40 bg-secondary/10 p-3">
            <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
              <div className="flex items-center gap-2 text-xs font-bold text-foreground">
                <Bell className="h-4 w-4 text-warning" aria-hidden />
                <span>
                  {t("kds.notifications")} ({notifications.length})
                </span>
              </div>
              <Button
                type="button"
                size="sm"
                variant="outline"
                disabled={ackAllMutation.isPending}
                onClick={() =>
                  ackAllMutation.mutate(notifications.map((n) => n.id))
                }
              >
                <CheckCheck className="h-3.5 w-3.5" aria-hidden />
                {t("kds.ackAll")}
              </Button>
            </div>
            <div className="grid max-h-40 gap-2 overflow-y-auto sm:grid-cols-2 lg:grid-cols-3">
              {notifications.map((notif) => (
                <div
                  key={notif.id}
                  className="flex items-center justify-between gap-2 rounded-sm border border-border bg-card px-3 py-2 text-xs"
                >
                  <div className="min-w-0">
                    <p className="truncate font-bold text-foreground">
                      {notif.title}
                    </p>
                    <p className="truncate text-[11px] text-muted">
                      {notif.message}
                    </p>
                  </div>
                  <Button
                    type="button"
                    size="icon"
                    variant="outline"
                    disabled={ackMutation.isPending}
                    aria-label={t("kds.acknowledge")}
                    onClick={() => ackMutation.mutate(notif.id)}
                  >
                    <Check className="h-3.5 w-3.5" aria-hidden />
                  </Button>
                </div>
              ))}
            </div>
          </section>
        )}

        {(itemMutation.isError || ticketMutation.isError) && (
          <div
            role="alert"
            className="shrink-0 rounded-sm border border-error/25 bg-error/10 px-4 py-2.5 text-xs font-semibold text-error"
          >
            {(itemMutation.error instanceof Error &&
              itemMutation.error.message) ||
              (ticketMutation.error instanceof Error &&
                ticketMutation.error.message) ||
              t("common.errorTitle")}
          </div>
        )}

        {/* Kitchen Ticket Grid */}
        <div>
          {boardQuery.isLoading ? (
            <LoadingSkeleton rows={4} />
          ) : boardQuery.isError ? (
            <ErrorState
              message={boardQuery.error?.message}
              onRetry={() => void boardQuery.refetch()}
            />
          ) : visibleTickets.length === 0 ? (
            <EmptyState title={t("kds.empty")} />
          ) : (
            <div className="grid items-start gap-3.5 md:grid-cols-2 xl:grid-cols-3">
              {visibleTickets.map((ticket) => {
                const filteredItems =
                  stationId !== null
                    ? ticket.items.filter((i) => i.stationId === stationId)
                    : ticket.items;
                const batchAction = nextActionForStatus(ticket.status);
                const fulfilmentLabel =
                  ticket.fulfilment === "dine_in"
                    ? t("orders.dineIn")
                    : ticket.fulfilment === "pickup"
                      ? t("orders.pickup")
                      : t("orders.delivery");
                const hasTable = Boolean(
                  ticket.tableLabel || ticket.tableNumber,
                );
                const orderCodeTail = ticket.orderNumber.split("-").slice(1).join("-");
                const ticketCodeTail = ticket.ticketNumber.split("-").slice(1).join("-");
                const showTicketNumber =
                  Boolean(ticket.ticketNumber) &&
                  (!orderCodeTail || ticketCodeTail !== orderCodeTail);
                const customerName =
                  ticket.customerDisplayName &&
                  (hasTable ||
                    ticket.customerDisplayName.toLowerCase() !== "walk-in")
                    ? ticket.customerDisplayName
                    : null;
                const metaLine = [
                  showTicketNumber ? ticket.ticketNumber : null,
                  ticket.channel ? ticket.channel.toUpperCase() : null,
                  hasTable ? fulfilmentLabel : null,
                  customerName,
                  ticket.waiterName || null,
                ]
                  .filter(Boolean)
                  .join(" · ");

                return (
                  <article
                    key={ticket.id}
                    className={cn(
                      "flex flex-col rounded-[var(--radius)] border-2 bg-card p-3.5 shadow-xs",
                      ticket.isDelayed
                        ? "border-error"
                        : ticket.status === "READY"
                          ? "border-success"
                          : ticket.status === "NEW"
                            ? "border-secondary"
                            : "border-border",
                    )}
                  >
                    <div className="space-y-2.5">
                      {/* Ticket Header: Order #, Destination/Table, Timer & Urgency */}
                      <div className="space-y-2 border-b border-border pb-2.5">
                        <div className="flex items-start justify-between gap-2">
                          <div className="min-w-0 space-y-1">
                            <div className="flex flex-wrap items-center gap-1.5">
                              <span className="font-[family-name:var(--font-display)] text-base font-extrabold text-foreground">
                                {ticket.orderNumber}
                              </span>
                              {hasTable ? (
                                <span className="rounded-sm bg-primary-soft px-2 py-0.5 text-xs font-extrabold text-primary">
                                  {ticket.tableLabel ?? ticket.tableNumber}
                                </span>
                              ) : (
                                <span className="rounded-sm border border-border bg-background px-2 py-0.5 text-xs font-bold text-foreground">
                                  {fulfilmentLabel}
                                </span>
                              )}
                              {ticket.orderRound && ticket.orderRound > 0 && (
                                <span className="rounded-sm border border-border bg-background px-1.5 py-0.5 text-[11px] font-semibold text-foreground">
                                  {t("sessions.round")} #{ticket.orderRound}
                                </span>
                              )}
                            </div>

                            {metaLine && (
                              <p className="truncate text-[11px] text-muted">
                                {metaLine}
                              </p>
                            )}
                          </div>

                          <div className="shrink-0 text-right">
                            <div
                              className={cn(
                                "inline-flex items-center gap-1 rounded-sm px-2 py-1 font-mono text-xs font-bold",
                                ticket.isDelayed
                                  ? "bg-error/10 text-error"
                                  : "bg-background text-foreground",
                              )}
                            >
                              <Clock
                                className={cn(
                                  "h-3.5 w-3.5",
                                  ticket.isDelayed
                                    ? "text-error"
                                    : "text-primary",
                                )}
                                aria-hidden
                              />
                              <span>
                                {formatElapsed(ticket.elapsedSeconds)}
                              </span>
                            </div>
                            <p className="mt-0.5 text-[10px] text-muted">
                              {t("kds.sla")}: {ticket.expectedPrepMinutes}m
                            </p>
                          </div>
                        </div>

                        {/* Status, Delay, Payment & Priority Row */}
                        <div className="flex flex-wrap items-center justify-between gap-1.5">
                          <div className="flex flex-wrap items-center gap-1.5">
                            <StatusBadge
                              value={ticket.status}
                              label={t(kitchenStatusLabelKey(ticket.status))}
                            />
                            {ticket.isDelayed && (
                              <span className="inline-flex items-center gap-1 rounded-sm bg-error px-2 py-0.5 text-[11px] font-bold text-white">
                                <AlertTriangle
                                  className="h-3 w-3"
                                  aria-hidden
                                />
                                {t("kds.delayed")} +{ticket.delayMinutes}m
                              </span>
                            )}
                            {ticket.paymentStatus && (
                              <StatusBadge
                                value={ticket.paymentStatus}
                                label={t(
                                  paymentStatusLabelKey(ticket.paymentStatus),
                                )}
                              />
                            )}
                            {ticket.priority > 0 && (
                              <span className="rounded-sm bg-primary-soft px-2 py-0.5 text-[11px] font-bold text-primary">
                                {t("kds.priorityLabel")} #{ticket.priority}
                              </span>
                            )}
                          </div>

                          <button
                            type="button"
                            onClick={() =>
                              priorityMutation.mutate({
                                ticketId: ticket.id,
                                priority: Math.min(10, ticket.priority + 1),
                              })
                            }
                            className="inline-flex h-7 cursor-pointer items-center gap-1 rounded-sm border border-border px-2 text-[11px] font-semibold text-muted transition-colors hover:border-primary hover:text-primary"
                          >
                            <ArrowUp className="h-3 w-3" aria-hidden />
                            {t("kds.priorityUp")}
                          </button>
                        </div>
                      </div>

                      {ticket.specialInstructions && (
                        <div className="rounded-sm border border-warning/30 bg-warning/10 px-3 py-2 text-xs font-semibold text-warning">
                          {ticket.specialInstructions}
                        </div>
                      )}

                      {/* Station Items */}
                      <ul className="space-y-2">
                        {filteredItems.map((item) => {
                          const itemNext = nextActionForStatus(item.status);
                          const showItemAction =
                            Boolean(itemNext) &&
                            (filteredItems.length > 1 ||
                              item.status !== ticket.status ||
                              !batchAction);
                          return (
                            <li
                              key={item.id}
                              className={cn(
                                "rounded-sm border p-2.5",
                                item.status === "CANCELLED"
                                  ? "border-error/30 bg-error/5 opacity-75"
                                  : item.status === "READY"
                                    ? "border-success/40 bg-success/5"
                                    : "border-border bg-background/60",
                              )}
                            >
                              <div className="flex items-start justify-between gap-2">
                                <div className="min-w-0">
                                  <p
                                    className={cn(
                                      "text-sm font-extrabold leading-snug text-foreground",
                                      item.status === "CANCELLED" &&
                                        "line-through",
                                    )}
                                  >
                                    {item.quantity}× {item.foodName}
                                  </p>
                                  {stationId === null &&
                                    (item.stationName ||
                                      item.stationNameKm) && (
                                      <span className="mt-1 inline-block rounded-sm border border-border bg-card px-2 py-0.5 text-[10px] font-bold text-primary">
                                        {locale === "km" && item.stationNameKm
                                          ? item.stationNameKm
                                          : item.stationName}
                                      </span>
                                    )}
                                  {(item.selections.length > 0 ||
                                    item.addons.length > 0 ||
                                    item.note) && (
                                    <p className="mt-1 text-xs font-medium text-foreground/80">
                                      {[
                                        ...item.selections.map(
                                          (s) => s.choiceName,
                                        ),
                                        ...item.addons.map(
                                          (a) => `+ ${a.name}`,
                                        ),
                                        item.note,
                                      ]
                                        .filter(Boolean)
                                        .join(" · ")}
                                    </p>
                                  )}
                                  {item.cancellationReason && (
                                    <p className="mt-1 text-xs font-semibold text-error">
                                      {item.cancellationReason}
                                    </p>
                                  )}
                                </div>

                                <StatusBadge
                                  value={item.status}
                                  label={t(kitchenStatusLabelKey(item.status))}
                                />
                              </div>

                              {(showItemAction || isManagerOrAdmin) && (
                                <div
                                  className={cn(
                                    "flex flex-wrap items-center justify-between gap-2",
                                    showItemAction ? "mt-2" : "mt-1.5",
                                  )}
                                >
                                  {showItemAction && itemNext ? (
                                    <Button
                                      type="button"
                                      size="sm"
                                      variant={
                                        item.status === "PREPARING"
                                          ? "success"
                                          : "default"
                                      }
                                      disabled={itemMutation.isPending}
                                      onClick={() =>
                                        itemMutation.mutate({
                                          itemId: item.id,
                                          status: itemNext.next,
                                        })
                                      }
                                    >
                                      {itemNext.label}
                                    </Button>
                                  ) : (
                                    <span />
                                  )}

                                  {isManagerOrAdmin && (
                                    <button
                                      type="button"
                                      onClick={() => {
                                        setOverrideTarget({ item, ticket });
                                        setOverrideStatus("PREPARING");
                                        setOverrideReason("");
                                      }}
                                      className="cursor-pointer text-[11px] font-semibold text-muted hover:text-primary hover:underline"
                                    >
                                      {t("kds.overrideTitle")}
                                    </button>
                                  )}
                                </div>
                              )}
                            </li>
                          );
                        })}
                      </ul>
                    </div>

                    {/* Ticket Footer Actions */}
                    <div className="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-border pt-2.5">
                      <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={() => {
                          setKotTicket(ticket);
                          setKotStationFilter(stationId);
                        }}
                      >
                        <Printer className="h-3.5 w-3.5" aria-hidden />
                        {t("kds.printKot")}
                      </Button>

                      {batchAction &&
                        ticket.status !== "CANCELLED" &&
                        ticket.status !== "SERVED" && (
                          <Button
                            type="button"
                            size="sm"
                            variant={
                              ticket.status === "PREPARING"
                                ? "success"
                                : "default"
                            }
                            disabled={ticketMutation.isPending}
                            onClick={() =>
                              ticketMutation.mutate({
                                ticketId: ticket.id,
                                status: batchAction.next,
                                targetStationId: stationId,
                              })
                            }
                          >
                            <ChefHat className="h-3.5 w-3.5" aria-hidden />
                            {batchAction.label}
                          </Button>
                        )}
                    </div>
                  </article>
                );
              })}
            </div>
          )}
        </div>
      </div>

      {/* KOT Print Modal */}
      <Modal
        open={Boolean(kotTicket)}
        onClose={() => setKotTicket(null)}
        title={
          kotTicket ? `${t("kds.printKot")} · ${kotTicket.orderNumber}` : ""
        }
        size="md"
      >
        {kotTicket && (
          <div className="space-y-4 font-mono text-xs">
            <div className="thermal-print-area space-y-3 rounded-sm border border-dashed border-border bg-white p-3 text-[#0b1020]">
              <div className="border-b border-dashed border-border pb-3 text-center">
                <p className="text-base font-bold">{kotTicket.ticketNumber}</p>
                <p className="font-bold">
                  {kotTicket.orderNumber}
                  {kotTicket.orderRound
                    ? ` · ${t("sessions.round")} #${kotTicket.orderRound}`
                    : ""}
                </p>
                {(kotTicket.tableLabel || kotTicket.tableNumber) && (
                  <p className="mt-1 text-sm font-extrabold">
                    {t("tables.tableNumber")}:{" "}
                    {kotTicket.tableLabel ?? kotTicket.tableNumber}
                  </p>
                )}
                <p className="text-muted">
                  {kotTicket.channel?.toUpperCase()} ·{" "}
                  {kotTicket.fulfilment === "dine_in"
                    ? t("orders.dineIn")
                    : kotTicket.fulfilment === "pickup"
                      ? t("orders.pickup")
                      : t("orders.delivery")}
                </p>
                {kotTicket.waiterName && (
                  <p className="text-muted">{kotTicket.waiterName}</p>
                )}
                <p className="text-muted">
                  {formatDateTime(kotTicket.createdAt, locale)}
                </p>
                {kotStationFilter !== null && (
                  <p className="mt-1 font-bold text-primary">
                    {stations.find((s) => s.id === kotStationFilter)?.name}
                  </p>
                )}
              </div>

              <div className="space-y-2 border-b border-dashed border-border pb-3">
                {kotTicket.items
                  .filter(
                    (i) =>
                      i.status !== "CANCELLED" &&
                      (kotStationFilter === null ||
                        i.stationId === kotStationFilter),
                  )
                  .map((item) => (
                    <div key={item.id}>
                      <p className="text-sm font-bold">
                        {item.quantity}× {item.foodName}
                      </p>
                      {(item.selections.length > 0 ||
                        item.addons.length > 0 ||
                        item.note) && (
                        <p className="pl-3 text-muted">
                          {[
                            ...item.selections.map((s) => s.choiceName),
                            ...item.addons.map((a) => `+ ${a.name}`),
                            item.note,
                          ]
                            .filter(Boolean)
                            .join(" · ")}
                        </p>
                      )}
                    </div>
                  ))}
              </div>

              {kotTicket.specialInstructions && (
                <p className="font-bold text-warning">
                  Note: {kotTicket.specialInstructions}
                </p>
              )}
            </div>

            <div className="flex justify-end gap-2 print:hidden">
              <Button
                type="button"
                variant="outline"
                onClick={() => setKotTicket(null)}
              >
                {t("common.close")}
              </Button>
              <Button
                type="button"
                onClick={() => {
                  if (
                    typeof document !== "undefined" &&
                    typeof window !== "undefined"
                  ) {
                    document.body.classList.add("printing-thermal");
                    const cleanup = () => {
                      document.body.classList.remove("printing-thermal");
                      window.removeEventListener("afterprint", cleanup);
                    };
                    window.addEventListener("afterprint", cleanup);
                    window.print();
                    setTimeout(cleanup, 1000);
                  }
                }}
              >
                <Printer className="h-4 w-4" aria-hidden />
                {t("common.print")}
              </Button>
            </div>
          </div>
        )}
      </Modal>

      {/* Manager Override Modal */}
      <Modal
        open={Boolean(overrideTarget)}
        onClose={() => setOverrideTarget(null)}
        title={t("kds.overrideTitle")}
        size="md"
      >
        {overrideTarget && (
          <form
            onSubmit={(e) => {
              e.preventDefault();
              itemMutation.mutate({
                itemId: overrideTarget.item.id,
                status: overrideStatus,
                override: true,
                reason: overrideReason.trim(),
              });
            }}
            className="space-y-4 text-xs"
          >
            <p className="font-bold text-foreground">
              {overrideTarget.item.quantity}× {overrideTarget.item.foodName}
            </p>
            <label className="block">
              <span className="font-semibold text-foreground">
                {t("common.status")}
              </span>
              <select
                value={overrideStatus}
                onChange={(e) =>
                  setOverrideStatus(e.target.value as KitchenStatus)
                }
                className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
              >
                {(
                  [
                    "NEW",
                    "ACCEPTED",
                    "PREPARING",
                    "READY",
                    "SERVED",
                    "CANCELLED",
                  ] as KitchenStatus[]
                ).map((s) => (
                  <option key={s} value={s}>
                    {t(kitchenStatusLabelKey(s))}
                  </option>
                ))}
              </select>
            </label>

            <label className="block">
              <span className="font-semibold text-foreground">
                {t("kds.overrideReason")}
              </span>
              <input
                required
                value={overrideReason}
                onChange={(e) => setOverrideReason(e.target.value)}
                className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
              />
            </label>

            <div className="flex justify-end gap-2">
              <Button
                type="button"
                variant="outline"
                onClick={() => setOverrideTarget(null)}
              >
                {t("common.cancel")}
              </Button>
              <Button type="submit" disabled={itemMutation.isPending}>
                {t("common.save")}
              </Button>
            </div>
          </form>
        )}
      </Modal>

      {/* Station Management Modal */}
      <Modal
        open={stationModalOpen}
        onClose={() => setStationModalOpen(false)}
        title={t("kds.manageStations")}
        size="md"
      >
        <div className="space-y-4 text-xs">
          <ul className="space-y-2">
            {stations.map((st) => (
              <li
                key={st.id}
                className="flex items-center justify-between rounded-sm border border-border bg-background px-3 py-2"
              >
                <div>
                  <p className="font-bold text-foreground">{st.name}</p>
                  {st.nameKm && <p className="text-muted">{st.nameKm}</p>}
                </div>
                <span
                  className="h-4 w-4 rounded-full border border-border"
                  style={{ backgroundColor: st.color }}
                />
              </li>
            ))}
          </ul>

          <form
            onSubmit={(e) => {
              e.preventDefault();
              createStationMutation.mutate();
            }}
            className="space-y-3 border-t border-border pt-3"
          >
            <p className="font-bold text-foreground">{t("kds.addStation")}</p>
            <input
              required
              placeholder={t("kds.stationName")}
              value={newStationName}
              onChange={(e) => setNewStationName(e.target.value)}
              className="h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
            />
            <input
              placeholder={t("kds.stationNameKm")}
              value={newStationNameKm}
              onChange={(e) => setNewStationNameKm(e.target.value)}
              className="h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
            />
            <div className="flex items-center justify-between gap-2">
              <input
                type="color"
                value={newStationColor}
                onChange={(e) => setNewStationColor(e.target.value)}
                className="h-9 w-16 cursor-pointer rounded-sm border border-border"
              />
              <Button type="submit" disabled={createStationMutation.isPending}>
                <Plus className="h-3.5 w-3.5" aria-hidden />
                {t("kds.addStation")}
              </Button>
            </div>
          </form>
        </div>
      </Modal>
    </AdminShell>
  );
}
