"use client";

import { useMutation, useQueryClient } from "@tanstack/react-query";
import { Clock, Printer, Search, Sparkles, Users, Wallet } from "lucide-react";
import { useMemo, useState } from "react";
import { useLanguage } from "@/components/providers/language-provider";
import { Button } from "@/components/ui/button";
import { Modal } from "@/components/ui/modal";
import { EmptyState, StatusBadge } from "@/components/ui/state-views";
import { tableStatusLabelKey } from "@/lib/labels";
import { cn, formatUsd } from "@/lib/utils";
import { api } from "@/services/client";
import type { DiningTableRecord, RestaurantFloor } from "@/types";

type StatusFilter = "ALL" | "AVAILABLE" | "OCCUPIED" | "CLEANING";

export function PosTablePickerModal({
  open,
  onClose,
  floors,
  tables,
  selectedTableId,
  onSelectTable,
  onPrintPreBill,
  onSettleTable,
}: {
  open: boolean;
  onClose: () => void;
  floors: RestaurantFloor[];
  tables: DiningTableRecord[];
  selectedTableId: string;
  onSelectTable: (table: DiningTableRecord) => void;
  onPrintPreBill: (sessionId: number) => void;
  onSettleTable: (table: DiningTableRecord) => void;
}) {
  const { t, locale } = useLanguage();
  const queryClient = useQueryClient();

  const [selectedFloorId, setSelectedFloorId] = useState<string>("ALL");
  const [statusFilter, setStatusFilter] = useState<StatusFilter>("ALL");
  const [search, setSearch] = useState("");
  const [cleanError, setCleanError] = useState<string | null>(null);

  const activeFloors = useMemo(
    () => floors.filter((f) => f.isActive).sort((a, b) => a.sortOrder - b.sortOrder),
    [floors]
  );

  const activeTables = useMemo(
    () =>
      tables.filter(
        (tbl) =>
          tbl.isActive &&
          ["AVAILABLE", "OCCUPIED", "BILL_REQUESTED", "WAITING_FOR_CLEANING"].includes(
            tbl.status
          )
      ),
    [tables]
  );

  const floorCounts = useMemo(() => {
    const map = new Map<number, number>();
    activeTables.forEach((tbl) => {
      map.set(tbl.floorId, (map.get(tbl.floorId) ?? 0) + 1);
    });
    return map;
  }, [activeTables]);

  const statusCounts = useMemo(() => {
    let available = 0;
    let occupied = 0;
    let cleaning = 0;
    activeTables.forEach((tbl) => {
      if (tbl.status === "AVAILABLE") available += 1;
      else if (tbl.status === "OCCUPIED" || tbl.status === "BILL_REQUESTED") occupied += 1;
      else if (tbl.status === "WAITING_FOR_CLEANING") cleaning += 1;
    });
    return { total: activeTables.length, available, occupied, cleaning };
  }, [activeTables]);

  const filteredTables = useMemo(() => {
    const q = search.trim().toLowerCase();
    return activeTables.filter((tbl) => {
      if (selectedFloorId !== "ALL" && String(tbl.floorId) !== selectedFloorId) {
        return false;
      }
      if (statusFilter === "AVAILABLE" && tbl.status !== "AVAILABLE") return false;
      if (
        statusFilter === "OCCUPIED" &&
        tbl.status !== "OCCUPIED" &&
        tbl.status !== "BILL_REQUESTED"
      ) {
        return false;
      }
      if (statusFilter === "CLEANING" && tbl.status !== "WAITING_FOR_CLEANING") return false;

      if (q) {
        const hay = [
          tbl.tableNumber,
          tbl.displayLabel ?? "",
          tbl.floorName ?? "",
          tbl.floorNameKm ?? "",
          tbl.currentSession?.sessionNumber ?? "",
        ]
          .join(" ")
          .toLowerCase();
        if (!hay.includes(q)) return false;
      }
      return true;
    });
  }, [activeTables, selectedFloorId, statusFilter, search]);

  const cleanTableMutation = useMutation({
    mutationFn: async (tableId: number) => api.post(`/admin/tables/${tableId}/clean`, {}),
    onSuccess: async () => {
      setCleanError(null);
      await queryClient.invalidateQueries({ queryKey: ["admin-tables-board"] });
    },
    onError: (err) => {
      setCleanError(err instanceof Error ? err.message : t("common.errorTitle"));
    },
  });

  return (
    <Modal open={open} onClose={onClose} title={t("pos.tablePickerTitle")} size="xl">
      <div className="space-y-3 text-xs">
        {cleanError && (
          <div role="alert" className="rounded-sm border border-error/30 bg-error/10 px-3 py-2 text-error">
            {cleanError}
          </div>
        )}

        {/* Search + Status Filter Pills */}
        <div className="flex flex-wrap items-center justify-between gap-2">
          <div className="relative min-w-[200px] flex-1">
            <Search
              className="pointer-events-none absolute left-2.5 top-2.5 h-3.5 w-3.5 text-muted"
              aria-hidden
            />
            <input
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              placeholder={t("pos.searchTablePlaceholder")}
              className="h-8 w-full rounded-sm border border-border bg-background pl-8 pr-3 text-xs outline-none focus:border-primary"
            />
          </div>

          <div className="flex flex-wrap gap-1.5">
            {(
              [
                { id: "ALL" as const, label: `${t("common.all")} (${statusCounts.total})` },
                {
                  id: "AVAILABLE" as const,
                  label: `${t("pos.filterAvailable")} (${statusCounts.available})`,
                },
                {
                  id: "OCCUPIED" as const,
                  label: `${t("pos.filterOccupied")} (${statusCounts.occupied})`,
                },
                ...(statusCounts.cleaning > 0
                  ? [
                      {
                        id: "CLEANING" as const,
                        label: `${t("pos.filterCleaning")} (${statusCounts.cleaning})`,
                      },
                    ]
                  : []),
              ]
            ).map((pill) => (
              <button
                key={pill.id}
                type="button"
                onClick={() => setStatusFilter(pill.id)}
                className={cn(
                  "cursor-pointer rounded-sm border px-2.5 py-1.5 text-[11px] font-semibold transition-colors",
                  statusFilter === pill.id
                    ? "border-primary bg-primary text-white"
                    : "border-border bg-background text-muted hover:text-foreground"
                )}
              >
                {pill.label}
              </button>
            ))}
          </div>
        </div>

        {/* Floor Tabs */}
        {activeFloors.length > 0 && (
          <div className="flex items-center gap-1.5 overflow-x-auto pb-0.5">
            <button
              type="button"
              onClick={() => setSelectedFloorId("ALL")}
              className={cn(
                "shrink-0 cursor-pointer rounded-sm px-3 py-1.5 text-xs font-semibold transition-colors",
                selectedFloorId === "ALL"
                  ? "bg-primary text-white"
                  : "bg-background text-muted hover:text-foreground"
              )}
            >
              {t("common.all")} ({activeTables.length})
            </button>
            {activeFloors.map((floor) => (
              <button
                key={floor.id}
                type="button"
                onClick={() => setSelectedFloorId(String(floor.id))}
                className={cn(
                  "shrink-0 cursor-pointer rounded-sm px-3 py-1.5 text-xs font-semibold transition-colors",
                  selectedFloorId === String(floor.id)
                    ? "bg-primary text-white"
                    : "bg-background text-muted hover:text-foreground"
                )}
              >
                {locale === "km" && floor.nameKm ? floor.nameKm : floor.name} (
                {floorCounts.get(floor.id) ?? 0})
              </button>
            ))}
          </div>
        )}

        {/* Scalable Visual Table Grid */}
        {filteredTables.length === 0 ? (
          <EmptyState title={t("pos.noTableSelected")} />
        ) : (
          <div className="grid max-h-[58vh] gap-2.5 overflow-y-auto pr-0.5 sm:grid-cols-3 md:grid-cols-4">
            {filteredTables.map((tbl) => {
              const isSelected = String(tbl.id) === selectedTableId;
              const isOccupied = tbl.status === "OCCUPIED" || tbl.status === "BILL_REQUESTED";
              const isCleaning = tbl.status === "WAITING_FOR_CLEANING";
              const sess = tbl.currentSession;

              return (
                <div
                  key={tbl.id}
                  className={cn(
                    "flex flex-col justify-between gap-2 rounded-[var(--radius)] border p-3 transition-colors",
                    isSelected
                      ? "border-primary bg-primary-soft/45 ring-1 ring-primary"
                      : isOccupied
                        ? "border-warning/50 bg-warning/10"
                        : isCleaning
                          ? "border-border bg-muted/10"
                          : "border-success/35 bg-card hover:border-primary"
                  )}
                >
                  <button
                    type="button"
                    disabled={isCleaning}
                    onClick={() => {
                      if (isCleaning) return;
                      onSelectTable(tbl);
                      onClose();
                    }}
                    className={cn(
                      "w-full text-left",
                      isCleaning ? "cursor-not-allowed opacity-75" : "cursor-pointer"
                    )}
                  >
                    <div className="flex items-start justify-between gap-1.5">
                      <div>
                        <p className="text-sm font-extrabold text-foreground">{tbl.tableNumber}</p>
                        {(tbl.floorName || tbl.displayLabel) && (
                          <p className="truncate text-[10px] text-muted">
                            {locale === "km" && tbl.floorNameKm ? tbl.floorNameKm : tbl.floorName}
                            {tbl.displayLabel ? ` · ${tbl.displayLabel}` : ""}
                          </p>
                        )}
                      </div>
                      <StatusBadge
                        value={tbl.status}
                        label={t(tableStatusLabelKey(tbl.status))}
                      />
                    </div>

                    <div className="mt-2 flex flex-wrap items-center gap-2 text-[11px] text-muted">
                      <span className="inline-flex items-center gap-1">
                        <Users className="h-3 w-3" aria-hidden />
                        {sess ? sess.guestCount : tbl.capacity} {t("pos.guestsShort")}
                      </span>
                      {sess && (
                        <>
                          <span className="inline-flex items-center gap-1">
                            <Clock className="h-3 w-3" aria-hidden />
                            {sess.elapsedMinutes} {t("pos.minutesShort")}
                          </span>
                          <span className="font-extrabold text-primary">
                            {formatUsd(sess.outstandingBalance)}
                          </span>
                        </>
                      )}
                    </div>
                  </button>

                  {sess && (
                    <div className="flex gap-1.5 border-t border-border/60 pt-2">
                      <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        className="flex-1 px-2"
                        onClick={() => {
                          onClose();
                          onPrintPreBill(sess.id);
                        }}
                      >
                        <Printer className="h-3 w-3" aria-hidden />
                        {t("pos.preBillBtn")}
                      </Button>
                      <Button
                        type="button"
                        size="sm"
                        className="flex-1 px-2"
                        onClick={() => {
                          onClose();
                          onSettleTable(tbl);
                        }}
                      >
                        <Wallet className="h-3 w-3" aria-hidden />
                        {t("pos.chargeBtn")}
                      </Button>
                    </div>
                  )}

                  {isCleaning && (
                    <Button
                      type="button"
                      size="sm"
                      variant="outline"
                      disabled={cleanTableMutation.isPending}
                      onClick={() => cleanTableMutation.mutate(tbl.id)}
                      className="w-full"
                    >
                      <Sparkles className="h-3 w-3 text-warning" aria-hidden />
                      {t("tables.markCleaned")}
                    </Button>
                  )}
                </div>
              );
            })}
          </div>
        )}
      </div>
    </Modal>
  );
}
