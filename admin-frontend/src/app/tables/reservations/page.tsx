"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import {
  CalendarClock,
  CheckCircle2,
  Edit3,
  Plus,
  UserCheck,
  Users,
  Utensils,
  XCircle,
} from "lucide-react";
import Link from "next/link";
import { useMemo, useState } from "react";
import { AdminShell } from "@/components/layout/app-shell";
import {
  FilterBar,
  FilterResetButton,
  FilterSearch,
  FilterSelect,
} from "@/components/shared/filter-bar";
import { TablesSubnav } from "@/components/shared/tables-subnav";
import { Button } from "@/components/ui/button";
import { Modal } from "@/components/ui/modal";
import {
  EmptyState,
  ErrorState,
  LoadingSkeleton,
  PaginationControls,
  StatusBadge,
} from "@/components/ui/state-views";
import { api } from "@/services/client";
import { useAuthSession } from "@/stores/auth-store";
import { useLanguage } from "@/components/providers/language-provider";
import { reservationSourceLabelKey, reservationStatusLabelKey } from "@/lib/labels";
import { cn } from "@/lib/utils";
import type {
  PaginationMeta,
  ReservationSource,
  ReservationStatus,
  TableReservationRecord,
  TablesBoardResponse,
  WaiterStaffMember,
} from "@/types";

type CalendarDaySummary = {
  date: string;
  count: number;
  guests: number;
};

type ReservationListPayload = {
  reservations: TableReservationRecord[];
  calendar: CalendarDaySummary[];
};

function todayYmd(): string {
  const now = new Date();
  const y = now.getFullYear();
  const m = String(now.getMonth() + 1).padStart(2, "0");
  const d = String(now.getDate()).padStart(2, "0");
  return `${y}-${m}-${d}`;
}

export default function ReservationsPage() {
  const { t, locale } = useLanguage();
  const session = useAuthSession();
  const queryClient = useQueryClient();
  const enabled = Boolean(session.authenticated);

  const [dateFilter, setDateFilter] = useState<string>(todayYmd());
  const [showAllDates, setShowAllDates] = useState(false);
  const [statusFilter, setStatusFilter] = useState<"" | ReservationStatus>("");
  const [searchQuery, setSearchQuery] = useState("");
  const [page, setPage] = useState(1);

  // Create / Edit modal state
  const [formOpen, setFormOpen] = useState(false);
  const [editing, setEditing] = useState<TableReservationRecord | null>(null);
  const [customerName, setCustomerName] = useState("");
  const [customerPhone, setCustomerPhone] = useState("");
  const [guestCount, setGuestCount] = useState("2");
  const [reservationDate, setReservationDate] = useState(todayYmd());
  const [startTime, setStartTime] = useState("18:30");
  const [durationMinutes, setDurationMinutes] = useState("90");
  const [diningTableId, setDiningTableId] = useState("");
  const [source, setSource] = useState<ReservationSource>("phone");
  const [confirmImmediately, setConfirmImmediately] = useState(true);
  const [specialRequests, setSpecialRequests] = useState("");
  const [notes, setNotes] = useState("");

  // Seat modal state
  const [seatTarget, setSeatTarget] = useState<TableReservationRecord | null>(null);
  const [seatTableId, setSeatTableId] = useState("");
  const [seatWaiterId, setSeatWaiterId] = useState("");

  // Cancel modal state
  const [cancelTarget, setCancelTarget] = useState<TableReservationRecord | null>(null);
  const [cancelReason, setCancelReason] = useState("");

  const [actionError, setActionError] = useState<string | null>(null);

  const reservationsQuery = useQuery({
    queryKey: ["admin-reservations", { dateFilter, showAllDates, statusFilter, searchQuery, page }],
    queryFn: async () => {
      const params = new URLSearchParams();
      if (!showAllDates && dateFilter) params.set("date", dateFilter);
      if (statusFilter) params.set("status", statusFilter);
      if (searchQuery.trim()) params.set("q", searchQuery.trim());
      params.set("page", String(page));
      params.set("per_page", "20");
      const res = await api.get<ReservationListPayload>(`/admin/reservations?${params.toString()}`);
      return {
        data: res.data,
        meta: res.meta as PaginationMeta | undefined,
      };
    },
    enabled,
    refetchInterval: 5_000,
  });

  const tablesQuery = useQuery({
    queryKey: ["admin-tables-board", "reservations-selector"],
    queryFn: async () => {
      const res = await api.get<TablesBoardResponse>("/admin/tables");
      return res.data;
    },
    enabled,
  });

  const staffQuery = useQuery({
    queryKey: ["admin-waiter-staff"],
    queryFn: async () => {
      const res = await api.get<WaiterStaffMember[]>("/admin/waiter/staff");
      return res.data;
    },
    enabled,
  });

  const allTables = useMemo(() => tablesQuery.data?.tables ?? [], [tablesQuery.data?.tables]);
  const activeTables = useMemo(
    () => allTables.filter((tbl) => tbl.isActive && tbl.status !== "INACTIVE"),
    [allTables]
  );
  const availableForSeating = useMemo(
    () => activeTables.filter((tbl) => tbl.status === "AVAILABLE" || tbl.status === "RESERVED"),
    [activeTables]
  );

  const reservations = reservationsQuery.data?.data.reservations ?? [];
  const calendarDays = reservationsQuery.data?.data.calendar ?? [];
  const paginationMeta = reservationsQuery.data?.meta;

  async function invalidateAll() {
    await Promise.all([
      queryClient.invalidateQueries({ queryKey: ["admin-reservations"] }),
      queryClient.invalidateQueries({ queryKey: ["admin-tables-board"] }),
      queryClient.invalidateQueries({ queryKey: ["waiter-overview"] }),
      queryClient.invalidateQueries({ queryKey: ["admin-dining-sessions"] }),
    ]);
  }

  function openCreateModal() {
    setEditing(null);
    setCustomerName("");
    setCustomerPhone("");
    setGuestCount("2");
    setReservationDate(dateFilter || todayYmd());
    setStartTime("18:30");
    setDurationMinutes("90");
    setDiningTableId("");
    setSource("phone");
    setConfirmImmediately(true);
    setSpecialRequests("");
    setNotes("");
    setActionError(null);
    setFormOpen(true);
  }

  function openEditModal(resv: TableReservationRecord) {
    setEditing(resv);
    setCustomerName(resv.customerName);
    setCustomerPhone(resv.customerPhone);
    setGuestCount(String(resv.guestCount));
    setReservationDate(resv.reservationDate);
    setStartTime(resv.startTime.slice(0, 5));
    setDurationMinutes(String(resv.durationMinutes));
    setDiningTableId(resv.diningTableId ? String(resv.diningTableId) : "");
    setSource(resv.source);
    setConfirmImmediately(resv.status === "CONFIRMED");
    setSpecialRequests(resv.specialRequests ?? "");
    setNotes(resv.notes ?? "");
    setActionError(null);
    setFormOpen(true);
  }

  const saveMutation = useMutation({
    mutationFn: async () => {
      const basePayload = {
        customer_name: customerName.trim(),
        customer_phone: customerPhone.trim(),
        guest_count: Math.max(1, Number(guestCount) || 2),
        reservation_date: reservationDate,
        start_time: startTime,
        duration_minutes: Math.max(15, Number(durationMinutes) || 90),
        dining_table_id: diningTableId ? Number(diningTableId) : null,
        special_requests: specialRequests.trim() || null,
        notes: notes.trim() || null,
      };
      if (editing) {
        return api.patch<TableReservationRecord>(`/admin/reservations/${editing.id}`, basePayload);
      }
      return api.post<TableReservationRecord>("/admin/reservations", {
        ...basePayload,
        source,
        confirm: confirmImmediately,
      });
    },
    onSuccess: async () => {
      setActionError(null);
      setFormOpen(false);
      await invalidateAll();
    },
    onError: (err) => setActionError(err instanceof Error ? err.message : t("common.errorTitle")),
  });

  const confirmMutation = useMutation({
    mutationFn: (id: number) => api.post(`/admin/reservations/${id}/confirm`, {}),
    onSuccess: async () => {
      setActionError(null);
      await invalidateAll();
    },
    onError: (err) => setActionError(err instanceof Error ? err.message : t("common.errorTitle")),
  });

  const checkInMutation = useMutation({
    mutationFn: (id: number) => api.post(`/admin/reservations/${id}/check-in`, {}),
    onSuccess: async () => {
      setActionError(null);
      await invalidateAll();
    },
    onError: (err) => setActionError(err instanceof Error ? err.message : t("common.errorTitle")),
  });

  const seatMutation = useMutation({
    mutationFn: async () => {
      if (!seatTarget) return;
      return api.post(`/admin/reservations/${seatTarget.id}/seat`, {
        dining_table_id: seatTableId ? Number(seatTableId) : undefined,
        waiter_user_id: seatWaiterId ? Number(seatWaiterId) : undefined,
      });
    },
    onSuccess: async () => {
      setActionError(null);
      setSeatTarget(null);
      await invalidateAll();
    },
    onError: (err) => setActionError(err instanceof Error ? err.message : t("common.errorTitle")),
  });

  const cancelMutation = useMutation({
    mutationFn: async () => {
      if (!cancelTarget) return;
      return api.post(`/admin/reservations/${cancelTarget.id}/cancel`, {
        reason: cancelReason.trim(),
      });
    },
    onSuccess: async () => {
      setActionError(null);
      setCancelTarget(null);
      setCancelReason("");
      await invalidateAll();
    },
    onError: (err) => setActionError(err instanceof Error ? err.message : t("common.errorTitle")),
  });

  const noShowMutation = useMutation({
    mutationFn: (id: number) => api.post(`/admin/reservations/${id}/no-show`, {}),
    onSuccess: async () => {
      setActionError(null);
      await invalidateAll();
    },
    onError: (err) => setActionError(err instanceof Error ? err.message : t("common.errorTitle")),
  });

  return (
    <AdminShell title={t("reservations.title")} subtitle={t("reservations.subtitle")}>
      <div className="space-y-4">
        <TablesSubnav
          syncMode={tablesQuery.data?.sync.mode ?? "polling"}
          onRefresh={() => void reservationsQuery.refetch()}
          isFetching={reservationsQuery.isFetching}
        />

        {/* Toolbar */}
        <FilterBar
          actions={
            <Button type="button" size="sm" onClick={openCreateModal}>
              <Plus className="h-4 w-4" aria-hidden />
              {t("reservations.add")}
            </Button>
          }
        >
          <FilterSearch
            value={searchQuery}
            onChange={(val) => {
              setSearchQuery(val);
              setPage(1);
            }}
            placeholder={t("reservations.searchPlaceholder")}
          />

          <div className="flex items-center gap-1.5">
            <select
              value={showAllDates ? "all" : "date"}
              onChange={(e) => {
                setShowAllDates(e.target.value === "all");
                setPage(1);
              }}
              aria-label={t("reservations.date")}
              className="h-9 cursor-pointer rounded-sm border border-border bg-background px-3 text-xs font-semibold text-foreground outline-none focus:border-primary"
            >
              <option value="date">{t("reservations.date")}</option>
              <option value="all">
                {t("reservations.date")}: {t("common.all")}
              </option>
            </select>

            {!showAllDates && (
              <input
                type="date"
                value={dateFilter}
                onChange={(e) => {
                  setDateFilter(e.target.value);
                  setShowAllDates(false);
                  setPage(1);
                }}
                aria-label={t("reservations.date")}
                className="h-9 rounded-sm border border-border bg-background px-2.5 text-xs outline-none focus:border-primary"
              />
            )}
          </div>

          <FilterSelect
            label={t("common.status")}
            value={statusFilter}
            onChange={(val) => {
              setStatusFilter(val as "" | ReservationStatus);
              setPage(1);
            }}
            options={(
              [
                "PENDING",
                "CONFIRMED",
                "CHECKED_IN",
                "SEATED",
                "COMPLETED",
                "NO_SHOW",
                "CANCELLED",
              ] as ReservationStatus[]
            ).map((s) => ({
              value: s,
              label: t(reservationStatusLabelKey(s)),
            }))}
          />

          <FilterResetButton
            visible={Boolean(searchQuery || statusFilter || showAllDates)}
            onReset={() => {
              setSearchQuery("");
              setStatusFilter("");
              setShowAllDates(false);
              setDateFilter(todayYmd());
              setPage(1);
            }}
          />
        </FilterBar>

        {/* Monthly Calendar Summary Strip */}
        {calendarDays.length > 0 && (
          <div className="rounded-[var(--radius)] border border-border bg-card p-3.5">
            <div className="mb-2 flex items-center gap-2 text-xs font-bold text-foreground">
              <CalendarClock className="h-4 w-4 text-primary" aria-hidden />
              <span>{t("reservations.calendarOverview")}</span>
            </div>
            <div className="flex flex-wrap gap-2">
              {calendarDays.map((day) => {
                const selected = !showAllDates && dateFilter === day.date;
                return (
                  <button
                    key={day.date}
                    type="button"
                    onClick={() => {
                      setDateFilter(day.date);
                      setShowAllDates(false);
                      setPage(1);
                    }}
                    className={cn(
                      "flex cursor-pointer items-center gap-2 rounded-sm border px-3 py-1.5 text-xs transition-colors",
                      selected
                        ? "border-primary bg-primary text-white"
                        : "border-border bg-background text-foreground hover:border-primary"
                    )}
                  >
                    <span className="font-bold">{day.date}</span>
                    <span
                      className={cn(
                        "rounded-full px-1.5 py-0.5 text-[11px] font-semibold",
                        selected ? "bg-white/20 text-white" : "bg-primary-soft text-primary"
                      )}
                    >
                      {day.count} ({day.guests} {t("tables.guestsUnit")})
                    </span>
                  </button>
                );
              })}
            </div>
          </div>
        )}

        {actionError && (
          <div
            role="alert"
            className="rounded-sm border border-error/25 bg-error/10 px-4 py-3 text-xs font-semibold text-error"
          >
            {actionError}
          </div>
        )}

        {/* Reservations List */}
        {reservationsQuery.isLoading ? (
          <LoadingSkeleton rows={4} />
        ) : reservationsQuery.isError ? (
          <ErrorState
            message={reservationsQuery.error?.message}
            onRetry={() => void reservationsQuery.refetch()}
          />
        ) : reservations.length === 0 ? (
          <EmptyState
            title={t("reservations.empty")}
            actionLabel={t("reservations.add")}
            onAction={openCreateModal}
          />
        ) : (
          <div className="space-y-3">
            <div className="grid gap-3 md:grid-cols-2">
              {reservations.map((resv) => {
                const isEditable = ["PENDING", "CONFIRMED", "CHECKED_IN"].includes(resv.status);
                const canConfirm = resv.status === "PENDING";
                const canCheckIn = resv.status === "CONFIRMED";
                const canSeat = resv.status === "CONFIRMED" || resv.status === "CHECKED_IN";
                const canCancelOrNoShow = ["PENDING", "CONFIRMED", "CHECKED_IN"].includes(
                  resv.status
                );

                return (
                  <article
                    key={resv.id}
                    className="flex flex-col justify-between rounded-[var(--radius)] border border-border bg-card p-4 shadow-xs"
                  >
                    <div className="space-y-2.5">
                      <div className="flex flex-wrap items-start justify-between gap-2 border-b border-border pb-2.5">
                        <div>
                          <div className="flex flex-wrap items-center gap-2">
                            <span className="font-mono text-xs font-bold text-primary">
                              {resv.reservationNumber}
                            </span>
                            <StatusBadge
                              value={resv.status}
                              label={t(reservationStatusLabelKey(resv.status))}
                            />
                            <span className="rounded-full border border-border bg-background px-2 py-0.5 text-[11px] font-semibold text-muted">
                              {t(reservationSourceLabelKey(resv.source))}
                            </span>
                          </div>
                          <h3 className="mt-1 font-[family-name:var(--font-display)] text-base font-bold text-foreground">
                            {resv.customerName}
                          </h3>
                          <p className="text-xs text-muted">{resv.customerPhone}</p>
                        </div>

                        <div className="text-right text-xs">
                          <p className="font-bold text-foreground">
                            {resv.reservationDate} · {resv.startTime}
                          </p>
                          <p className="text-muted">
                            {resv.durationMinutes} {t("foods.prepMinutes")}
                          </p>
                          <p className="mt-1 inline-flex items-center gap-1 font-semibold text-foreground">
                            <Users className="h-3.5 w-3.5 text-primary" aria-hidden />
                            {resv.guestCount} {t("tables.guestsUnit")}
                          </p>
                        </div>
                      </div>

                      <div className="flex flex-wrap items-center justify-between gap-2 text-xs">
                        <div>
                          <span className="text-muted">{t("tables.tableNumber")}: </span>
                          <span className="font-bold text-foreground">
                            {resv.tableNumber ?? "—"}
                            {resv.floorName ? ` (${resv.floorName})` : ""}
                          </span>
                        </div>
                        {resv.diningSessionId && (
                          <Link
                            href={`/tables/sessions?sessionId=${resv.diningSessionId}`}
                            className="font-semibold text-primary hover:underline"
                          >
                            {resv.sessionNumber ?? `#${resv.diningSessionId}`}
                          </Link>
                        )}
                      </div>

                      {(resv.specialRequests || resv.notes || resv.cancellationReason) && (
                        <div className="space-y-1 rounded-sm bg-background px-3 py-2 text-xs">
                          {resv.specialRequests && (
                            <p className="font-medium text-foreground">{resv.specialRequests}</p>
                          )}
                          {resv.notes && <p className="text-muted">{resv.notes}</p>}
                          {resv.cancellationReason && (
                            <p className="font-semibold text-error">{resv.cancellationReason}</p>
                          )}
                        </div>
                      )}
                    </div>

                    <div className="mt-3 flex flex-wrap items-center gap-1.5 border-t border-border pt-3">
                      {isEditable && (
                        <Button
                          type="button"
                          size="sm"
                          variant="outline"
                          onClick={() => openEditModal(resv)}
                        >
                          <Edit3 className="h-3.5 w-3.5" aria-hidden />
                          {t("common.edit")}
                        </Button>
                      )}
                      {canConfirm && (
                        <Button
                          type="button"
                          size="sm"
                          disabled={confirmMutation.isPending}
                          onClick={() => confirmMutation.mutate(resv.id)}
                        >
                          <CheckCircle2 className="h-3.5 w-3.5" aria-hidden />
                          {t("reservations.confirm")}
                        </Button>
                      )}
                      {canCheckIn && (
                        <Button
                          type="button"
                          size="sm"
                          variant="outline"
                          disabled={checkInMutation.isPending}
                          onClick={() => checkInMutation.mutate(resv.id)}
                        >
                          <UserCheck className="h-3.5 w-3.5" aria-hidden />
                          {t("reservations.checkIn")}
                        </Button>
                      )}
                      {canSeat && (
                        <Button
                          type="button"
                          size="sm"
                          variant="success"
                          onClick={() => {
                            setSeatTarget(resv);
                            setSeatTableId(resv.diningTableId ? String(resv.diningTableId) : "");
                            setSeatWaiterId("");
                            setActionError(null);
                          }}
                        >
                          <Utensils className="h-3.5 w-3.5" aria-hidden />
                          {t("reservations.seatGuest")}
                        </Button>
                      )}
                      {canCancelOrNoShow && (
                        <>
                          <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            disabled={noShowMutation.isPending}
                            onClick={() => noShowMutation.mutate(resv.id)}
                          >
                            {t("reservations.markNoShow")}
                          </Button>
                          <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => {
                              setCancelTarget(resv);
                              setCancelReason("");
                            }}
                          >
                            <XCircle className="h-3.5 w-3.5 text-error" aria-hidden />
                            {t("reservations.cancel")}
                          </Button>
                        </>
                      )}
                    </div>
                  </article>
                );
              })}
            </div>

            <PaginationControls meta={paginationMeta} onPageChange={(nextPage) => setPage(nextPage)} />
          </div>
        )}
      </div>

      {/* Create / Edit Reservation Modal */}
      <Modal
        open={formOpen}
        onClose={() => setFormOpen(false)}
        title={editing ? t("reservations.edit") : t("reservations.add")}
        size="lg"
      >
        <form
          onSubmit={(e) => {
            e.preventDefault();
            saveMutation.mutate();
          }}
          className="space-y-4 text-xs"
        >
          <div className="grid gap-3 sm:grid-cols-2">
            <label className="block">
              <span className="font-semibold text-foreground">{t("pos.customerName")}</span>
              <input
                required
                minLength={2}
                value={customerName}
                onChange={(e) => setCustomerName(e.target.value)}
                className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
              />
            </label>
            <label className="block">
              <span className="font-semibold text-foreground">{t("pos.customerPhone")}</span>
              <input
                required
                minLength={6}
                value={customerPhone}
                onChange={(e) => setCustomerPhone(e.target.value)}
                className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
              />
            </label>
            <label className="block">
              <span className="font-semibold text-foreground">{t("sessions.guestCount")}</span>
              <input
                type="number"
                min={1}
                max={100}
                required
                value={guestCount}
                onChange={(e) => setGuestCount(e.target.value)}
                className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
              />
            </label>
            <label className="block">
              <span className="font-semibold text-foreground">{t("tables.tableNumber")}</span>
              <select
                value={diningTableId}
                onChange={(e) => setDiningTableId(e.target.value)}
                className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
              >
                <option value="">{t("sessions.unassigned")}</option>
                {activeTables.map((tbl) => (
                  <option key={tbl.id} value={tbl.id}>
                    {tbl.tableNumber} ({tbl.capacity} {t("tables.guestsUnit")} ·{" "}
                    {locale === "km" && tbl.floorNameKm ? tbl.floorNameKm : tbl.floorName})
                  </option>
                ))}
              </select>
            </label>
            <label className="block">
              <span className="font-semibold text-foreground">{t("reservations.date")}</span>
              <input
                type="date"
                required
                value={reservationDate}
                onChange={(e) => setReservationDate(e.target.value)}
                className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
              />
            </label>
            <label className="block">
              <span className="font-semibold text-foreground">{t("reservations.startTime")}</span>
              <input
                type="time"
                required
                value={startTime}
                onChange={(e) => setStartTime(e.target.value)}
                className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
              />
            </label>
            <label className="block">
              <span className="font-semibold text-foreground">{t("reservations.duration")}</span>
              <input
                type="number"
                min={15}
                max={720}
                step={15}
                value={durationMinutes}
                onChange={(e) => setDurationMinutes(e.target.value)}
                className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
              />
            </label>
            {!editing && (
              <label className="block">
                <span className="font-semibold text-foreground">{t("reservations.source")}</span>
                <select
                  value={source}
                  onChange={(e) => setSource(e.target.value as ReservationSource)}
                  className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
                >
                  {(["phone", "walk_in", "staff", "online"] as ReservationSource[]).map((src) => (
                    <option key={src} value={src}>
                      {t(reservationSourceLabelKey(src))}
                    </option>
                  ))}
                </select>
              </label>
            )}
          </div>

          {!editing && (
            <label className="flex cursor-pointer items-center gap-2 font-semibold text-foreground">
              <input
                type="checkbox"
                checked={confirmImmediately}
                onChange={(e) => setConfirmImmediately(e.target.checked)}
                className="h-4 w-4 accent-[var(--primary)]"
              />
              <span>{t("reservations.confirm")}</span>
            </label>
          )}

          <label className="block">
            <span className="font-semibold text-foreground">{t("reservations.specialRequests")}</span>
            <input
              value={specialRequests}
              onChange={(e) => setSpecialRequests(e.target.value)}
              className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
            />
          </label>

          <label className="block">
            <span className="font-semibold text-foreground">{t("tables.notes")}</span>
            <input
              value={notes}
              onChange={(e) => setNotes(e.target.value)}
              className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
            />
          </label>

          <div className="flex justify-end gap-2 pt-2">
            <Button type="button" variant="outline" onClick={() => setFormOpen(false)}>
              {t("common.cancel")}
            </Button>
            <Button type="submit" disabled={saveMutation.isPending}>
              {saveMutation.isPending ? t("common.saving") : t("common.save")}
            </Button>
          </div>
        </form>
      </Modal>

      {/* Seat Reservation Modal */}
      <Modal
        open={Boolean(seatTarget)}
        onClose={() => setSeatTarget(null)}
        title={seatTarget ? `${t("reservations.seatGuest")} · ${seatTarget.customerName}` : ""}
        size="md"
      >
        {seatTarget && (
          <form
            onSubmit={(e) => {
              e.preventDefault();
              seatMutation.mutate();
            }}
            className="space-y-4 text-xs"
          >
            <label className="block">
              <span className="font-semibold text-foreground">{t("tables.tableNumber")}</span>
              <select
                value={seatTableId}
                onChange={(e) => setSeatTableId(e.target.value)}
                required={!seatTarget.diningTableId}
                className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
              >
                <option value="">{t("pos.selectTable")}</option>
                {availableForSeating.map((tbl) => (
                  <option key={tbl.id} value={tbl.id}>
                    {tbl.tableNumber} ({tbl.capacity} {t("tables.guestsUnit")})
                  </option>
                ))}
              </select>
            </label>

            <label className="block">
              <span className="font-semibold text-foreground">{t("sessions.assignWaiter")}</span>
              <select
                value={seatWaiterId}
                onChange={(e) => setSeatWaiterId(e.target.value)}
                className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
              >
                <option value="">{t("sessions.unassigned")}</option>
                {(staffQuery.data ?? []).map((member) => (
                  <option key={member.id} value={member.id}>
                    {member.name}
                  </option>
                ))}
              </select>
            </label>

            <div className="flex justify-end gap-2">
              <Button type="button" variant="outline" onClick={() => setSeatTarget(null)}>
                {t("common.cancel")}
              </Button>
              <Button type="submit" variant="success" disabled={seatMutation.isPending}>
                {seatMutation.isPending ? t("common.saving") : t("reservations.seatGuest")}
              </Button>
            </div>
          </form>
        )}
      </Modal>

      {/* Cancel Reservation Modal */}
      <Modal
        open={Boolean(cancelTarget)}
        onClose={() => setCancelTarget(null)}
        title={cancelTarget ? `${t("reservations.cancel")} · ${cancelTarget.reservationNumber}` : ""}
        size="md"
      >
        {cancelTarget && (
          <form
            onSubmit={(e) => {
              e.preventDefault();
              cancelMutation.mutate();
            }}
            className="space-y-4 text-xs"
          >
            <label className="block">
              <span className="font-semibold text-foreground">{t("reservations.cancelReason")}</span>
              <input
                required
                minLength={2}
                value={cancelReason}
                onChange={(e) => setCancelReason(e.target.value)}
                className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
              />
            </label>

            <div className="flex justify-end gap-2">
              <Button type="button" variant="outline" onClick={() => setCancelTarget(null)}>
                {t("common.close")}
              </Button>
              <Button type="submit" disabled={cancelMutation.isPending}>
                {cancelMutation.isPending ? t("common.saving") : t("reservations.cancel")}
              </Button>
            </div>
          </form>
        )}
      </Modal>
    </AdminShell>
  );
}
