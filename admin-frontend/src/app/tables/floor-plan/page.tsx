"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Move, RotateCcw, Save, Sparkles, Users, Utensils } from "lucide-react";
import Link from "next/link";
import { useMemo, useRef, useState } from "react";
import { AdminShell } from "@/components/layout/app-shell";
import { TablesSubnav } from "@/components/shared/tables-subnav";
import { Button } from "@/components/ui/button";
import { Modal } from "@/components/ui/modal";
import { EmptyState, ErrorState, LoadingSkeleton, StatusBadge } from "@/components/ui/state-views";
import { api } from "@/services/client";
import { useAuthSession } from "@/stores/auth-store";
import { useLanguage } from "@/components/providers/language-provider";
import { tableShapeLabelKey, tableStatusLabelKey } from "@/lib/labels";
import { cn, formatUsd } from "@/lib/utils";
import type { DiningTableRecord, TableShape, TablesBoardResponse, TableStatus } from "@/types";

type LayoutDraft = Record<
  number,
  { positionX: number; positionY: number; width: number; height: number; rotation: number; shape: TableShape }
>;

function tableStatusColors(status: TableStatus): string {
  switch (status) {
    case "AVAILABLE":
      return "border-success bg-success/10 text-success hover:bg-success/15";
    case "OCCUPIED":
      return "border-error bg-error/10 text-error hover:bg-error/15";
    case "RESERVED":
      return "border-blue-600 bg-blue-600/10 text-blue-700 hover:bg-blue-600/15";
    case "BILL_REQUESTED":
      return "border-secondary bg-secondary/15 text-warning hover:bg-secondary/25";
    case "WAITING_FOR_CLEANING":
      return "border-orange-500 bg-orange-500/10 text-orange-700 hover:bg-orange-500/15";
    case "INACTIVE":
    default:
      return "border-border bg-muted/10 text-muted";
  }
}

export default function FloorPlanPage() {
  const { t } = useLanguage();
  const session = useAuthSession();
  const queryClient = useQueryClient();
  const enabled = Boolean(session.authenticated);
  const canEditLayout =
    session.user?.role === "admin" ||
    session.user?.role === "restaurant_owner" ||
    Boolean(session.user?.permissions?.includes("table.manage_floor"));

  const [selectedFloorId, setSelectedFloorId] = useState<number | null>(null);
  const [editMode, setEditMode] = useState(false);
  const [drafts, setDrafts] = useState<LayoutDraft>({});
  const [selectedTable, setSelectedTable] = useState<DiningTableRecord | null>(null);
  const [guestCount, setGuestCount] = useState("2");
  const [feedback, setFeedback] = useState<string | null>(null);

  const dragRef = useRef<{
    tableId: number;
    startClientX: number;
    startClientY: number;
    origX: number;
    origY: number;
  } | null>(null);

  const boardQuery = useQuery({
    queryKey: ["admin-tables-board", "floor-plan"],
    queryFn: async () => {
      const res = await api.get<TablesBoardResponse>("/admin/tables");
      return res.data;
    },
    enabled,
    refetchInterval: editMode ? false : 5_000,
    refetchOnWindowFocus: !editMode,
  });

  const floors = useMemo(() => boardQuery.data?.floors ?? [], [boardQuery.data?.floors]);
  const activeFloorId = selectedFloorId ?? floors[0]?.id ?? null;

  const floorTables = useMemo(
    () => (boardQuery.data?.tables ?? []).filter((tbl) => activeFloorId === null || tbl.floorId === activeFloorId),
    [boardQuery.data?.tables, activeFloorId]
  );

  function getRect(tbl: DiningTableRecord) {
    return (
      drafts[tbl.id] ?? {
        positionX: tbl.positionX,
        positionY: tbl.positionY,
        width: tbl.width,
        height: tbl.height,
        rotation: tbl.rotation,
        shape: tbl.shape,
      }
    );
  }

  function updateDraft(tbl: DiningTableRecord, patch: Partial<LayoutDraft[number]>) {
    setDrafts((prev) => ({
      ...prev,
      [tbl.id]: {
        ...getRect(tbl),
        ...patch,
      },
    }));
  }

  const saveLayoutMutation = useMutation({
    mutationFn: async () => {
      const payloadTables = floorTables.map((tbl) => {
        const rect = getRect(tbl);
        return {
          id: tbl.id,
          floor_id: tbl.floorId,
          position_x: Math.max(0, Math.round(rect.positionX)),
          position_y: Math.max(0, Math.round(rect.positionY)),
          width: Math.max(40, Math.round(rect.width)),
          height: Math.max(40, Math.round(rect.height)),
          rotation: Math.round(rect.rotation) % 360,
          shape: rect.shape,
        };
      });
      return api.patch("/admin/tables/floor-plan/layout", { tables: payloadTables });
    },
    onSuccess: async () => {
      setDrafts({});
      setEditMode(false);
      setFeedback(t("tables.layoutSaved"));
      await queryClient.invalidateQueries({ queryKey: ["admin-tables-board"] });
    },
  });

  const startSessionMutation = useMutation({
    mutationFn: async (tableId: number) =>
      api.post("/admin/table-sessions", {
        dining_table_id: tableId,
        guest_count: Math.max(1, Number(guestCount || 2)),
      }),
    onSuccess: async () => {
      setSelectedTable(null);
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ["admin-tables-board"] }),
        queryClient.invalidateQueries({ queryKey: ["admin-dining-sessions"] }),
      ]);
    },
  });

  const cleanTableMutation = useMutation({
    mutationFn: async (tableId: number) => api.post(`/admin/tables/${tableId}/clean`, {}),
    onSuccess: async () => {
      setSelectedTable(null);
      await queryClient.invalidateQueries({ queryKey: ["admin-tables-board"] });
    },
  });

  return (
    <AdminShell title={t("nav.floorPlan")} subtitle={t("tables.subtitle")}>
      <div className="space-y-5">
        <TablesSubnav
          syncMode={boardQuery.data?.sync.mode}
          onRefresh={() => void boardQuery.refetch()}
          isFetching={boardQuery.isFetching}
        />

        {/* Floor tabs & Edit toggle */}
        <div className="flex flex-wrap items-center justify-between gap-3 rounded-[var(--radius)] border border-border bg-card p-3.5">
          <div className="flex flex-wrap items-center gap-1.5">
            {floors.map((fl) => (
              <button
                key={fl.id}
                type="button"
                onClick={() => setSelectedFloorId(fl.id)}
                className={cn(
                  "cursor-pointer rounded-sm px-3.5 py-2 text-xs font-semibold transition-colors",
                  activeFloorId === fl.id
                    ? "bg-primary text-white"
                    : "bg-background text-muted hover:text-foreground"
                )}
              >
                {fl.name} ({fl.tablesCount})
              </button>
            ))}
          </div>

          {canEditLayout && (
            <div className="flex flex-wrap items-center gap-2">
              {editMode ? (
                <>
                  <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    onClick={() => {
                      setDrafts({});
                      setEditMode(false);
                    }}
                  >
                    <RotateCcw className="h-3.5 w-3.5" aria-hidden />
                    {t("tables.restoreLayout")}
                  </Button>
                  <Button
                    type="button"
                    size="sm"
                    disabled={saveLayoutMutation.isPending || floorTables.length === 0}
                    onClick={() => saveLayoutMutation.mutate()}
                  >
                    <Save className="h-3.5 w-3.5" aria-hidden />
                    {t("tables.saveLayout")}
                  </Button>
                </>
              ) : (
                <Button
                  type="button"
                  size="sm"
                  variant="outline"
                  onClick={() => {
                    setFeedback(null);
                    setEditMode(true);
                  }}
                >
                  <Move className="h-3.5 w-3.5" aria-hidden />
                  {t("tables.editLayoutMode")}
                </Button>
              )}
            </div>
          )}
        </div>

        {/* Accessible Status Legend (Color + Label) */}
        <div className="flex flex-wrap items-center gap-2 text-xs">
          {(
            [
              "AVAILABLE",
              "OCCUPIED",
              "RESERVED",
              "BILL_REQUESTED",
              "WAITING_FOR_CLEANING",
              "INACTIVE",
            ] as TableStatus[]
          ).map((st) => (
            <StatusBadge key={st} value={st} label={t(tableStatusLabelKey(st))} />
          ))}
        </div>

        {editMode && (
          <p className="rounded-sm border border-primary/25 bg-primary-soft px-4 py-2 text-xs font-semibold text-primary">
            {t("tables.dragHint")}
          </p>
        )}

        {feedback && (
          <p className="rounded-sm border border-success/25 bg-success/10 px-4 py-2 text-xs font-semibold text-success">
            {feedback}
          </p>
        )}

        {boardQuery.isLoading ? (
          <LoadingSkeleton rows={4} />
        ) : boardQuery.isError ? (
          <ErrorState message={boardQuery.error?.message} onRetry={() => void boardQuery.refetch()} />
        ) : floorTables.length === 0 ? (
          <EmptyState title={t("tables.empty")} />
        ) : (
          <div className="space-y-4">
            {/* Interactive Canvas */}
            <div
              className="relative min-h-[460px] w-full overflow-auto rounded-[var(--radius)] border border-border bg-card shadow-inner"
              style={{
                backgroundImage:
                  "radial-gradient(circle, rgba(11,16,32,0.08) 1px, transparent 1px)",
                backgroundSize: "24px 24px",
              }}
              onPointerMove={(e) => {
                if (!editMode || !dragRef.current) return;
                const drag = dragRef.current;
                const dx = e.clientX - drag.startClientX;
                const dy = e.clientY - drag.startClientY;
                const tbl = floorTables.find((x) => x.id === drag.tableId);
                if (!tbl) return;
                updateDraft(tbl, {
                  positionX: Math.max(0, Math.round((drag.origX + dx) / 10) * 10),
                  positionY: Math.max(0, Math.round((drag.origY + dy) / 10) * 10),
                });
              }}
              onPointerUp={() => {
                dragRef.current = null;
              }}
            >
              <div className="relative h-[520px] min-w-[760px]">
                {floorTables.map((tbl) => {
                  const rect = getRect(tbl);
                  const isRound = rect.shape === "round";
                  const sess = tbl.currentSession;

                  return (
                    <div
                      key={tbl.id}
                      onPointerDown={(e) => {
                        if (!editMode) return;
                        e.currentTarget.setPointerCapture(e.pointerId);
                        dragRef.current = {
                          tableId: tbl.id,
                          startClientX: e.clientX,
                          startClientY: e.clientY,
                          origX: rect.positionX,
                          origY: rect.positionY,
                        };
                      }}
                      onClick={() => {
                        if (editMode) {
                          setSelectedTable(tbl);
                          return;
                        }
                        setSelectedTable(tbl);
                      }}
                      style={{
                        left: `${rect.positionX}px`,
                        top: `${rect.positionY}px`,
                        width: `${rect.width}px`,
                        height: `${rect.height}px`,
                        transform: `rotate(${rect.rotation}deg)`,
                      }}
                      className={cn(
                        "absolute flex cursor-pointer select-none flex-col items-center justify-center border-2 p-2 text-center shadow-xs transition-colors",
                        isRound ? "rounded-full" : "rounded-md",
                        tableStatusColors(tbl.status)
                      )}
                    >
                      <span className="font-[family-name:var(--font-display)] text-sm font-bold leading-tight">
                        {tbl.tableNumber}
                      </span>
                      <span className="text-[10px] font-semibold">
                        {sess ? `${sess.guestCount}/${tbl.capacity}` : `${tbl.capacity} ${t("tables.guestsUnit")}`}
                      </span>
                      <span className="mt-0.5 line-clamp-1 text-[10px] font-bold">
                        {sess ? formatUsd(sess.total) : t(tableStatusLabelKey(tbl.status))}
                      </span>
                      {sess && (
                        <span className="text-[9px] font-medium opacity-80">
                          {sess.elapsedMinutes}m
                        </span>
                      )}
                    </div>
                  );
                })}
              </div>
            </div>

            {/* Selected table property editor (in Edit Mode) */}
            {editMode && selectedTable && (
              <div className="rounded-[var(--radius)] border border-border bg-card p-4 text-xs">
                <p className="mb-3 font-bold text-foreground">
                  {t("tables.editTable")}: {selectedTable.tableNumber}
                </p>
                <div className="grid gap-3 sm:grid-cols-4">
                  <label className="block">
                    <span className="font-semibold text-muted">{t("tables.shape")}</span>
                    <select
                      value={getRect(selectedTable).shape}
                      onChange={(e) => updateDraft(selectedTable, { shape: e.target.value as TableShape })}
                      className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-2"
                    >
                      {(["square", "round", "rectangle", "group"] as TableShape[]).map((sh) => (
                        <option key={sh} value={sh}>
                          {t(tableShapeLabelKey(sh))}
                        </option>
                      ))}
                    </select>
                  </label>

                  <label className="block">
                    <span className="font-semibold text-muted">{t("tables.width")} (px)</span>
                    <input
                      type="number"
                      min="60"
                      max="400"
                      value={getRect(selectedTable).width}
                      onChange={(e) => updateDraft(selectedTable, { width: Number(e.target.value || 110) })}
                      className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-2"
                    />
                  </label>

                  <label className="block">
                    <span className="font-semibold text-muted">{t("tables.height")} (px)</span>
                    <input
                      type="number"
                      min="60"
                      max="400"
                      value={getRect(selectedTable).height}
                      onChange={(e) => updateDraft(selectedTable, { height: Number(e.target.value || 110) })}
                      className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-2"
                    />
                  </label>

                  <label className="block">
                    <span className="font-semibold text-muted">{t("tables.rotation")} (°)</span>
                    <input
                      type="number"
                      min="0"
                      max="359"
                      step="15"
                      value={getRect(selectedTable).rotation}
                      onChange={(e) => updateDraft(selectedTable, { rotation: Number(e.target.value || 0) })}
                      className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-2"
                    />
                  </label>
                </div>
              </div>
            )}
          </div>
        )}
      </div>

      {/* Live Operations Quick Modal */}
      <Modal
        open={!editMode && Boolean(selectedTable)}
        onClose={() => setSelectedTable(null)}
        title={selectedTable ? `${selectedTable.tableNumber} · ${selectedTable.floorName ?? ""}` : ""}
        size="md"
      >
        {selectedTable && (
          <div className="space-y-4 text-xs">
            <div className="flex items-center justify-between">
              <span className="inline-flex items-center gap-1.5 font-semibold text-foreground">
                <Users className="h-4 w-4 text-primary" aria-hidden />
                {selectedTable.capacity} {t("tables.guestsUnit")} · {t(tableShapeLabelKey(selectedTable.shape))}
              </span>
              <StatusBadge
                value={selectedTable.status}
                label={t(tableStatusLabelKey(selectedTable.status))}
              />
            </div>

            {selectedTable.currentSession ? (
              <div className="space-y-3 rounded-sm border border-border bg-background p-3">
                <div className="flex justify-between font-bold text-foreground">
                  <span>{selectedTable.currentSession.sessionNumber}</span>
                  <span>{formatUsd(selectedTable.currentSession.total)}</span>
                </div>
                <p className="text-muted">
                  {selectedTable.currentSession.guestCount} {t("tables.guestsUnit")} ·{" "}
                  {selectedTable.currentSession.elapsedMinutes} {t("sessions.minutes")}
                  {selectedTable.currentSession.waiterName
                    ? ` · ${selectedTable.currentSession.waiterName}`
                    : ""}
                </p>
                <div className="flex flex-wrap gap-2 pt-1">
                  <Link href={`/tables/sessions?sessionId=${selectedTable.currentSession.id}`}>
                    <Button type="button" size="sm">
                      {t("tables.openDetail")}
                    </Button>
                  </Link>
                  <Link href={`/tables/waiter?sessionId=${selectedTable.currentSession.id}`}>
                    <Button type="button" size="sm" variant="outline">
                      {t("sessions.addOrder")}
                    </Button>
                  </Link>
                  <Link href={`/tables/split-bills?sessionId=${selectedTable.currentSession.id}`}>
                    <Button type="button" size="sm" variant="outline">
                      {t("sessions.splitBill")}
                    </Button>
                  </Link>
                </div>
              </div>
            ) : selectedTable.status === "AVAILABLE" ? (
              <div className="space-y-3 rounded-sm border border-border bg-background p-3">
                <label className="block">
                  <span className="font-semibold text-foreground">{t("sessions.guestCount")}</span>
                  <input
                    type="number"
                    min="1"
                    max="100"
                    value={guestCount}
                    onChange={(e) => setGuestCount(e.target.value)}
                    className="mt-1 h-10 w-full rounded-sm border border-border bg-card px-3 text-sm"
                  />
                </label>
                <Button
                  type="button"
                  className="w-full"
                  disabled={startSessionMutation.isPending}
                  onClick={() => startSessionMutation.mutate(selectedTable.id)}
                >
                  <Utensils className="h-4 w-4" aria-hidden />
                  {t("tables.startSession")}
                </Button>
              </div>
            ) : selectedTable.status === "WAITING_FOR_CLEANING" ? (
              <Button
                type="button"
                className="w-full"
                disabled={cleanTableMutation.isPending}
                onClick={() => cleanTableMutation.mutate(selectedTable.id)}
              >
                <Sparkles className="h-4 w-4" aria-hidden />
                {t("tables.markCleaned")}
              </Button>
            ) : null}
          </div>
        )}
      </Modal>
    </AdminShell>
  );
}
