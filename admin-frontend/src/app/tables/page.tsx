"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import {
  CheckCircle2,
  Edit3,
  Layers,
  Plus,
  Sparkles,
  Trash2,
  Users,
  Utensils,
} from "lucide-react";
import Link from "next/link";
import { useMemo, useState, type FormEvent } from "react";
import { AdminShell } from "@/components/layout/app-shell";
import { ConfirmDialog } from "@/components/shared/confirm-dialog";
import {
  FilterBar,
  FilterResetButton,
  FilterSearch,
  FilterSelect,
} from "@/components/shared/filter-bar";
import { TablesSubnav } from "@/components/shared/tables-subnav";
import { Button } from "@/components/ui/button";
import { Modal } from "@/components/ui/modal";
import { EmptyState, ErrorState, LoadingSkeleton, StatusBadge } from "@/components/ui/state-views";
import { api } from "@/services/client";
import { useAuthSession } from "@/stores/auth-store";
import { useLanguage } from "@/components/providers/language-provider";
import { tableShapeLabelKey, tableStatusLabelKey } from "@/lib/labels";
import { cn, formatUsd } from "@/lib/utils";
import type {
  DiningSessionRecord,
  DiningTableRecord,
  RestaurantFloor,
  TableShape,
  TableStatus,
  TablesBoardResponse,
  WaiterStaffMember,
} from "@/types";

const STATUS_TABS: Array<{ value: "" | TableStatus; labelKey: string }> = [
  { value: "", labelKey: "common.all" },
  { value: "AVAILABLE", labelKey: "tables.available" },
  { value: "OCCUPIED", labelKey: "tables.occupied" },
  { value: "BILL_REQUESTED", labelKey: "tables.billRequested" },
  { value: "RESERVED", labelKey: "tables.reserved" },
  { value: "WAITING_FOR_CLEANING", labelKey: "tables.waitingCleaning" },
  { value: "INACTIVE", labelKey: "tables.inactive" },
];

export default function TablesDashboardPage() {
  const { t } = useLanguage();
  const session = useAuthSession();
  const queryClient = useQueryClient();
  const enabled = Boolean(session.authenticated);
  const canManageStructure =
    session.user?.role === "admin" ||
    session.user?.role === "restaurant_owner" ||
    Boolean(session.user?.permissions?.includes("table.manage_floor"));

  const [floorFilter, setFloorFilter] = useState<string>("");
  const [statusFilter, setStatusFilter] = useState<string>("");
  const [searchQuery, setSearchQuery] = useState("");

  // Floor CRUD modal
  const [floorModalOpen, setFloorModalOpen] = useState(false);
  const [editingFloor, setEditingFloor] = useState<RestaurantFloor | null>(null);
  const [floorName, setFloorName] = useState("");
  const [floorNameKm, setFloorNameKm] = useState("");
  const [floorSortOrder, setFloorSortOrder] = useState("0");
  const [confirmDeleteFloor, setConfirmDeleteFloor] = useState<RestaurantFloor | null>(null);

  // Table CRUD modal
  const [tableModalOpen, setTableModalOpen] = useState(false);
  const [editingTable, setEditingTable] = useState<DiningTableRecord | null>(null);
  const [tableFloorId, setTableFloorId] = useState("");
  const [tableNumber, setTableNumber] = useState("");
  const [tableLabel, setTableLabel] = useState("");
  const [tableCapacity, setTableCapacity] = useState("4");
  const [tableShape, setTableShape] = useState<TableShape>("square");
  const [tableNotes, setTableNotes] = useState("");
  const [tableActive, setTableActive] = useState(true);

  // Start Session modal
  const [seatingTable, setSeatingTable] = useState<DiningTableRecord | null>(null);
  const [guestCount, setGuestCount] = useState("2");
  const [waiterId, setWaiterId] = useState("");
  const [guestName, setGuestName] = useState("");
  const [guestPhone, setGuestPhone] = useState("");
  const [seatingNotes, setSeatingNotes] = useState("");

  const [actionError, setActionError] = useState<string | null>(null);

  const boardQuery = useQuery({
    queryKey: ["admin-tables-board", { floorFilter, statusFilter, searchQuery }],
    queryFn: async () => {
      const params = new URLSearchParams();
      if (floorFilter) params.set("floor_id", floorFilter);
      if (statusFilter) params.set("status", statusFilter);
      if (searchQuery.trim()) params.set("q", searchQuery.trim());
      const res = await api.get<TablesBoardResponse>(`/admin/tables?${params.toString()}`);
      return res.data;
    },
    enabled,
    refetchInterval: 5_000,
    refetchOnWindowFocus: true,
  });

  const staffQuery = useQuery({
    queryKey: ["waiter-staff"],
    queryFn: async () => {
      const res = await api.get<WaiterStaffMember[]>("/admin/waiter/staff");
      return res.data;
    },
    enabled,
  });

  const floors = useMemo(() => boardQuery.data?.floors ?? [], [boardQuery.data?.floors]);
  const tables = useMemo(() => boardQuery.data?.tables ?? [], [boardQuery.data?.tables]);
  const summary = boardQuery.data?.summary;
  const staffList = staffQuery.data ?? [];

  async function invalidateAll() {
    await Promise.all([
      queryClient.invalidateQueries({ queryKey: ["admin-tables-board"] }),
      queryClient.invalidateQueries({ queryKey: ["admin-dining-sessions"] }),
      queryClient.invalidateQueries({ queryKey: ["waiter-overview"] }),
    ]);
  }

  const saveFloorMutation = useMutation({
    mutationFn: async () => {
      const payload = {
        name: floorName.trim(),
        name_km: floorNameKm.trim() || null,
        sort_order: Number(floorSortOrder || 0),
      };
      if (editingFloor) {
        return api.patch<RestaurantFloor>(`/admin/floors/${editingFloor.id}`, payload);
      }
      return api.post<RestaurantFloor>("/admin/floors", payload);
    },
    onSuccess: async () => {
      setEditingFloor(null);
      setFloorName("");
      setFloorNameKm("");
      setActionError(null);
      await invalidateAll();
    },
    onError: (err) => setActionError(err instanceof Error ? err.message : t("common.errorTitle")),
  });

  const deleteFloorMutation = useMutation({
    mutationFn: async (floorId: number) => api.delete(`/admin/floors/${floorId}?deactivate=1`),
    onSuccess: async () => {
      setActionError(null);
      await invalidateAll();
    },
    onError: (err) => setActionError(err instanceof Error ? err.message : t("common.errorTitle")),
    onSettled: () => setConfirmDeleteFloor(null),
  });

  const saveTableMutation = useMutation({
    mutationFn: async () => {
      const payload = {
        floor_id: Number(tableFloorId),
        table_number: tableNumber.trim().toUpperCase(),
        display_label: tableLabel.trim() || null,
        capacity: Math.max(1, Number(tableCapacity || 4)),
        shape: tableShape,
        notes: tableNotes.trim() || null,
        is_active: tableActive,
      };
      if (editingTable) {
        return api.patch<DiningTableRecord>(`/admin/tables/${editingTable.id}`, payload);
      }
      return api.post<DiningTableRecord>("/admin/tables", payload);
    },
    onSuccess: async () => {
      setTableModalOpen(false);
      setEditingTable(null);
      setActionError(null);
      await invalidateAll();
    },
    onError: (err) => setActionError(err instanceof Error ? err.message : t("common.errorTitle")),
  });

  const startSessionMutation = useMutation({
    mutationFn: async () => {
      if (!seatingTable) throw new Error("No table selected");
      return api.post<DiningSessionRecord>("/admin/table-sessions", {
        dining_table_id: seatingTable.id,
        guest_count: Math.max(1, Number(guestCount || 1)),
        waiter_user_id: waiterId ? Number(waiterId) : null,
        customer_name: guestName.trim() || undefined,
        customer_phone: guestPhone.trim() || undefined,
        notes: seatingNotes.trim() || undefined,
      });
    },
    onSuccess: async () => {
      setSeatingTable(null);
      setGuestName("");
      setGuestPhone("");
      setSeatingNotes("");
      setActionError(null);
      await invalidateAll();
    },
    onError: (err) => setActionError(err instanceof Error ? err.message : t("common.errorTitle")),
  });

  const markCleanedMutation = useMutation({
    mutationFn: async (tableId: number) => api.post(`/admin/tables/${tableId}/clean`, {}),
    onSuccess: async () => {
      setActionError(null);
      await invalidateAll();
    },
    onError: (err) => setActionError(err instanceof Error ? err.message : t("common.errorTitle")),
  });

  function openNewTableModal() {
    setEditingTable(null);
    setTableFloorId(floorFilter || String(floors[0]?.id ?? ""));
    setTableNumber("");
    setTableLabel("");
    setTableCapacity("4");
    setTableShape("square");
    setTableNotes("");
    setTableActive(true);
    setActionError(null);
    setTableModalOpen(true);
  }

  function openEditTableModal(tbl: DiningTableRecord) {
    setEditingTable(tbl);
    setTableFloorId(String(tbl.floorId));
    setTableNumber(tbl.tableNumber);
    setTableLabel(tbl.displayLabel ?? "");
    setTableCapacity(String(tbl.capacity));
    setTableShape(tbl.shape);
    setTableNotes(tbl.notes ?? "");
    setTableActive(tbl.isActive);
    setActionError(null);
    setTableModalOpen(true);
  }

  function submitFloorForm(e: FormEvent) {
    e.preventDefault();
    saveFloorMutation.mutate();
  }

  function submitTableForm(e: FormEvent) {
    e.preventDefault();
    saveTableMutation.mutate();
  }

  return (
    <AdminShell title={t("tables.title")} subtitle={t("tables.subtitle")}>
      <div className="space-y-6">
        <TablesSubnav
          syncMode={boardQuery.data?.sync.mode}
          onRefresh={() => void boardQuery.refetch()}
          isFetching={boardQuery.isFetching}
        />

        {summary && (
          <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4 xl:grid-cols-7">
            {[
              { label: t("tables.totalTables"), value: summary.totalTables, tone: "text-foreground" },
              { label: t("tables.available"), value: summary.availableTables, tone: "text-success" },
              { label: t("tables.occupied"), value: summary.occupiedTables, tone: "text-error" },
              { label: t("tables.reserved"), value: summary.reservedTables, tone: "text-blue-700" },
              { label: t("tables.waitingCleaning"), value: summary.waitingForCleaningTables, tone: "text-orange-700" },
              { label: t("tables.activeSessions"), value: summary.activeSessions, tone: "text-primary" },
              { label: t("tables.currentGuests"), value: summary.currentGuests, tone: "text-primary" },
            ].map((kpi) => (
              <div
                key={kpi.label}
                className="rounded-[var(--radius)] border border-border bg-card p-3.5"
              >
                <p className="text-[11px] font-semibold text-muted">{kpi.label}</p>
                <p className={cn("mt-1 font-[family-name:var(--font-display)] text-2xl font-bold", kpi.tone)}>
                  {kpi.value}
                </p>
              </div>
            ))}
          </div>
        )}

        {/* Controls Bar */}
        <FilterBar
          actions={
            canManageStructure ? (
              <>
                <Button type="button" variant="outline" size="sm" onClick={() => setFloorModalOpen(true)}>
                  <Layers className="h-4 w-4" aria-hidden />
                  {t("tables.manageFloors")}
                </Button>
                <Button type="button" size="sm" onClick={openNewTableModal} disabled={floors.length === 0}>
                  <Plus className="h-4 w-4" aria-hidden />
                  {t("tables.addTable")}
                </Button>
              </>
            ) : undefined
          }
        >
          <FilterSearch
            value={searchQuery}
            onChange={setSearchQuery}
            placeholder={t("tables.searchPlaceholder")}
          />

          <FilterSelect
            label={t("tables.floor")}
            value={floorFilter}
            onChange={setFloorFilter}
            options={floors.map((fl) => ({
              value: String(fl.id),
              label: `${fl.name} (${fl.tablesCount})`,
            }))}
          />

          <FilterSelect
            label={t("common.status")}
            value={statusFilter}
            onChange={setStatusFilter}
            options={STATUS_TABS.filter((tab) => tab.value !== "").map((tab) => ({
              value: tab.value,
              label: t(tab.labelKey as Parameters<typeof t>[0]),
            }))}
          />

          <FilterResetButton
            visible={Boolean(searchQuery || floorFilter || statusFilter)}
            onReset={() => {
              setSearchQuery("");
              setFloorFilter("");
              setStatusFilter("");
            }}
          />
        </FilterBar>

        {actionError && (
          <div className="rounded-sm border border-error/30 bg-error/10 px-4 py-3 text-xs font-semibold text-error">
            {actionError}
          </div>
        )}

        {boardQuery.isLoading ? (
          <LoadingSkeleton rows={4} />
        ) : boardQuery.isError ? (
          <ErrorState message={boardQuery.error?.message} onRetry={() => void boardQuery.refetch()} />
        ) : tables.length === 0 ? (
          <EmptyState
            title={t("tables.empty")}
            actionLabel={canManageStructure && floors.length > 0 ? t("tables.addTable") : undefined}
            onAction={canManageStructure && floors.length > 0 ? openNewTableModal : undefined}
          />
        ) : (
          <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
            {tables.map((tbl) => {
              const s = tbl.currentSession;
              return (
                <article
                  key={tbl.id}
                  className={cn(
                    "flex flex-col justify-between rounded-[var(--radius)] border bg-card p-4 transition-shadow hover:shadow-sm",
                    tbl.status === "OCCUPIED"
                      ? "border-error/40"
                      : tbl.status === "WAITING_FOR_CLEANING"
                        ? "border-orange-500/40"
                        : tbl.status === "RESERVED"
                          ? "border-blue-600/40"
                          : tbl.status === "BILL_REQUESTED"
                            ? "border-secondary"
                            : "border-border"
                  )}
                >
                  <div>
                    <div className="flex items-start justify-between gap-2">
                      <div>
                        <p className="font-[family-name:var(--font-display)] text-lg font-bold text-foreground">
                          {tbl.tableNumber}
                        </p>
                        <p className="text-xs text-muted">
                          {tbl.floorName} · {t(tableShapeLabelKey(tbl.shape))}
                        </p>
                      </div>
                      <StatusBadge value={tbl.status} label={t(tableStatusLabelKey(tbl.status))} />
                    </div>

                    <div className="mt-3 flex items-center gap-3 text-xs text-muted">
                      <span className="inline-flex items-center gap-1 font-semibold text-foreground">
                        <Users className="h-3.5 w-3.5 text-primary" aria-hidden />
                        {tbl.capacity} {t("tables.guestsUnit")}
                      </span>
                      {tbl.displayLabel && <span className="truncate">{tbl.displayLabel}</span>}
                    </div>

                    {s && (
                      <div className="mt-3 space-y-1 rounded-sm bg-background p-2.5 text-xs">
                        <div className="flex items-center justify-between font-bold text-foreground">
                          <span>{s.sessionNumber}</span>
                          <span>{formatUsd(s.total)}</span>
                        </div>
                        <p className="text-[11px] text-muted">
                          {s.guestCount} {t("tables.guestsUnit")} · {s.elapsedMinutes} {t("sessions.minutes")}
                          {s.waiterName ? ` · ${s.waiterName}` : ""}
                        </p>
                        {s.outstandingBalance > 0 && (
                          <p className="text-[11px] font-semibold text-warning">
                            {t("waiter.remainingBalance")}: {formatUsd(s.outstandingBalance)}
                          </p>
                        )}
                      </div>
                    )}
                  </div>

                  <div className="mt-4 flex flex-wrap items-center gap-2 border-t border-border pt-3">
                    {tbl.status === "AVAILABLE" && tbl.isActive && (
                      <Button
                        type="button"
                        size="sm"
                        onClick={() => {
                          setSeatingTable(tbl);
                          setGuestCount(String(Math.min(2, tbl.capacity)));
                          setWaiterId("");
                          setActionError(null);
                        }}
                      >
                        <Utensils className="h-3.5 w-3.5" aria-hidden />
                        {t("tables.startSession")}
                      </Button>
                    )}

                    {tbl.status === "WAITING_FOR_CLEANING" && (
                      <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        disabled={markCleanedMutation.isPending}
                        onClick={() => markCleanedMutation.mutate(tbl.id)}
                      >
                        <Sparkles className="h-3.5 w-3.5 text-success" aria-hidden />
                        {t("tables.markCleaned")}
                      </Button>
                    )}

                    {s && (
                      <Link href={`/tables/sessions?sessionId=${s.id}`}>
                        <Button type="button" size="sm" variant="outline">
                          <CheckCircle2 className="h-3.5 w-3.5" aria-hidden />
                          {t("tables.openDetail")}
                        </Button>
                      </Link>
                    )}

                    {canManageStructure && (
                      <Button
                        type="button"
                        size="sm"
                        variant="ghost"
                        onClick={() => openEditTableModal(tbl)}
                        aria-label={t("common.edit")}
                      >
                        <Edit3 className="h-3.5 w-3.5" aria-hidden />
                      </Button>
                    )}
                  </div>
                </article>
              );
            })}
          </div>
        )}
      </div>

      {/* Floor Management Modal */}
      <Modal
        open={floorModalOpen}
        onClose={() => {
          setFloorModalOpen(false);
          setEditingFloor(null);
        }}
        title={t("tables.manageFloors")}
        size="lg"
      >
        <div className="space-y-4 text-xs">
          <ul className="space-y-2">
            {floors.map((fl) => (
              <li
                key={fl.id}
                className="flex flex-wrap items-center justify-between gap-2 rounded-sm border border-border bg-background px-3 py-2"
              >
                <div>
                  <p className="font-bold text-foreground">
                    {fl.name} {fl.nameKm ? `(${fl.nameKm})` : ""}
                  </p>
                  <p className="text-muted">
                    {fl.tablesCount} {t("tables.totalTables")} ·{" "}
                    {fl.isActive ? t("categories.active") : t("categories.inactive")}
                  </p>
                </div>
                <div className="flex items-center gap-1.5">
                  <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    onClick={() => {
                      setEditingFloor(fl);
                      setFloorName(fl.name);
                      setFloorNameKm(fl.nameKm ?? "");
                      setFloorSortOrder(String(fl.sortOrder));
                    }}
                  >
                    {t("common.edit")}
                  </Button>
                  <Button
                    type="button"
                    size="sm"
                    variant="ghost"
                    className="text-error"
                    disabled={deleteFloorMutation.isPending}
                    onClick={() => setConfirmDeleteFloor(fl)}
                  >
                    <Trash2 className="h-3.5 w-3.5" aria-hidden />
                  </Button>
                </div>
              </li>
            ))}
          </ul>

          <form onSubmit={submitFloorForm} className="space-y-3 border-t border-border pt-3">
            <p className="font-bold text-foreground">
              {editingFloor ? t("tables.editFloor") : t("tables.addFloor")}
            </p>
            <div className="grid gap-3 sm:grid-cols-3">
              <input
                required
                placeholder={t("tables.floorName")}
                value={floorName}
                onChange={(e) => setFloorName(e.target.value)}
                className="h-10 rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
              />
              <input
                placeholder={t("tables.floorNameKm")}
                value={floorNameKm}
                onChange={(e) => setFloorNameKm(e.target.value)}
                className="h-10 rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
              />
              <input
                type="number"
                min="0"
                value={floorSortOrder}
                onChange={(e) => setFloorSortOrder(e.target.value)}
                className="h-10 rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
              />
            </div>
            <div className="flex justify-end gap-2">
              {editingFloor && (
                <Button
                  type="button"
                  variant="outline"
                  onClick={() => {
                    setEditingFloor(null);
                    setFloorName("");
                    setFloorNameKm("");
                  }}
                >
                  {t("common.cancel")}
                </Button>
              )}
              <Button type="submit" disabled={saveFloorMutation.isPending}>
                {t("common.save")}
              </Button>
            </div>
          </form>
        </div>
      </Modal>

      {/* Add / Edit Table Modal */}
      <Modal
        open={tableModalOpen}
        onClose={() => setTableModalOpen(false)}
        title={editingTable ? t("tables.editTable") : t("tables.addTable")}
        size="md"
      >
        <form onSubmit={submitTableForm} className="space-y-4 text-xs">
          <div className="grid grid-cols-2 gap-3">
            <label className="block">
              <span className="font-semibold text-foreground">{t("tables.floor")}</span>
              <select
                required
                value={tableFloorId}
                onChange={(e) => setTableFloorId(e.target.value)}
                className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
              >
                {floors.map((f) => (
                  <option key={f.id} value={f.id}>
                    {f.name}
                  </option>
                ))}
              </select>
            </label>

            <label className="block">
              <span className="font-semibold text-foreground">{t("tables.tableNumber")}</span>
              <input
                required
                value={tableNumber}
                onChange={(e) => setTableNumber(e.target.value.toUpperCase())}
                placeholder="A01"
                className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm uppercase outline-none focus:border-primary"
              />
            </label>
          </div>

          <div className="grid grid-cols-2 gap-3">
            <label className="block">
              <span className="font-semibold text-foreground">{t("tables.displayLabel")}</span>
              <input
                value={tableLabel}
                onChange={(e) => setTableLabel(e.target.value)}
                className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
              />
            </label>

            <label className="block">
              <span className="font-semibold text-foreground">{t("tables.capacity")}</span>
              <input
                required
                type="number"
                min="1"
                max="60"
                value={tableCapacity}
                onChange={(e) => setTableCapacity(e.target.value)}
                className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
              />
            </label>
          </div>

          <label className="block">
            <span className="font-semibold text-foreground">{t("tables.shape")}</span>
            <select
              value={tableShape}
              onChange={(e) => setTableShape(e.target.value as TableShape)}
              className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
            >
              {(["square", "round", "rectangle", "group"] as TableShape[]).map((sh) => (
                <option key={sh} value={sh}>
                  {t(tableShapeLabelKey(sh))}
                </option>
              ))}
            </select>
          </label>

          <label className="block">
            <span className="font-semibold text-foreground">{t("tables.notes")}</span>
            <input
              value={tableNotes}
              onChange={(e) => setTableNotes(e.target.value)}
              className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
            />
          </label>

          <label className="flex cursor-pointer items-center gap-2 font-semibold text-foreground">
            <input
              type="checkbox"
              checked={tableActive}
              onChange={(e) => setTableActive(e.target.checked)}
              className="h-4 w-4 accent-[var(--primary)]"
            />
            <span>{t("tables.active")}</span>
          </label>

          <div className="flex justify-end gap-2">
            <Button type="button" variant="outline" onClick={() => setTableModalOpen(false)}>
              {t("common.cancel")}
            </Button>
            <Button type="submit" disabled={saveTableMutation.isPending}>
              {t("common.save")}
            </Button>
          </div>
        </form>
      </Modal>

      {/* Start Dining Session Modal */}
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
              startSessionMutation.mutate();
            }}
            className="space-y-4 text-xs"
          >
            <div className="grid grid-cols-2 gap-3">
              <label className="block">
                <span className="font-semibold text-foreground">{t("sessions.guestCount")}</span>
                <input
                  required
                  type="number"
                  min="1"
                  max="100"
                  value={guestCount}
                  onChange={(e) => setGuestCount(e.target.value)}
                  className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
                />
              </label>

              <label className="block">
                <span className="font-semibold text-foreground">{t("sessions.assignWaiter")}</span>
                <select
                  value={waiterId}
                  onChange={(e) => setWaiterId(e.target.value)}
                  className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
                >
                  <option value="">{t("sessions.unassigned")}</option>
                  {staffList.map((st) => (
                    <option key={st.id} value={st.id}>
                      {st.name}
                    </option>
                  ))}
                </select>
              </label>
            </div>

            <div className="grid grid-cols-2 gap-3">
              <label className="block">
                <span className="font-semibold text-foreground">{t("pos.customerName")}</span>
                <input
                  value={guestName}
                  onChange={(e) => setGuestName(e.target.value)}
                  className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
                />
              </label>
              <label className="block">
                <span className="font-semibold text-foreground">{t("pos.customerPhone")}</span>
                <input
                  value={guestPhone}
                  onChange={(e) => setGuestPhone(e.target.value)}
                  className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
                />
              </label>
            </div>

            <label className="block">
              <span className="font-semibold text-foreground">{t("tables.notes")}</span>
              <input
                value={seatingNotes}
                onChange={(e) => setSeatingNotes(e.target.value)}
                className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
              />
            </label>

            <div className="flex justify-end gap-2">
              <Button type="button" variant="outline" onClick={() => setSeatingTable(null)}>
                {t("common.cancel")}
              </Button>
              <Button type="submit" disabled={startSessionMutation.isPending}>
                {t("tables.startSession")}
              </Button>
            </div>
          </form>
        )}
      </Modal>

      <ConfirmDialog
        open={Boolean(confirmDeleteFloor)}
        onClose={() => setConfirmDeleteFloor(null)}
        onConfirm={() => confirmDeleteFloor && deleteFloorMutation.mutate(confirmDeleteFloor.id)}
        title={t("common.delete")}
        description={
          confirmDeleteFloor
            ? `${confirmDeleteFloor.name} — ${t("common.confirmDelete")}`
            : undefined
        }
        confirmLabel={t("common.delete")}
        cancelLabel={t("common.cancel")}
        loading={deleteFloorMutation.isPending}
      />
    </AdminShell>
  );
}
