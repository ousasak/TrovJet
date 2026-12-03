"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Plus } from "lucide-react";
import { useState } from "react";
import { InventorySubnav } from "@/components/shared/inventory-subnav";
import { AdminShell } from "@/components/layout/app-shell";
import { Button } from "@/components/ui/button";
import { Modal } from "@/components/ui/modal";
import { ErrorState, LoadingSkeleton, StatusBadge } from "@/components/ui/state-views";
import { api } from "@/services/client";
import { useAuthSession } from "@/stores/auth-store";
import { useLanguage } from "@/components/providers/language-provider";
import type {
  IngredientConversion,
  MeasurementUnit,
  UnitConversion,
  UnitDimension,
} from "@/types";

const DIMENSIONS: UnitDimension[] = ["WEIGHT", "VOLUME", "COUNT", "LENGTH", "PACKAGING", "OTHER"];

export default function UnitsAndConversionsPage() {
  const { t } = useLanguage();
  const session = useAuthSession();
  const queryClient = useQueryClient();

  const [unitModalOpen, setUnitModalOpen] = useState(false);
  const [unitCode, setUnitCode] = useState("");
  const [unitName, setUnitName] = useState("");
  const [unitNameKm, setUnitNameKm] = useState("");
  const [dimension, setDimension] = useState<UnitDimension>("PACKAGING");

  const [convModalOpen, setConvModalOpen] = useState(false);
  const [fromUnitId, setFromUnitId] = useState("");
  const [toUnitId, setToUnitId] = useState("");
  const [factor, setFactor] = useState("");
  const [convNotes, setConvNotes] = useState("");

  const enabled = Boolean(session.authenticated);

  const unitsQuery = useQuery({
    queryKey: ["measurement-units-all"],
    queryFn: async () => (await api.get<MeasurementUnit[]>("/admin/units")).data,
    enabled,
  });

  const conversionsQuery = useQuery({
    queryKey: ["unit-conversions"],
    queryFn: async () =>
      (
        await api.get<{ generic: UnitConversion[]; ingredient: IngredientConversion[] }>(
          "/admin/units/conversions"
        )
      ).data,
    enabled,
  });

  const createUnitMutation = useMutation({
    mutationFn: async () =>
      api.post("/admin/units", {
        code: unitCode.trim(),
        name: unitName.trim(),
        name_km: unitNameKm.trim() || undefined,
        dimension,
        symbol: unitCode.trim(),
      }),
    onSuccess: async () => {
      setUnitModalOpen(false);
      setUnitCode("");
      setUnitName("");
      setUnitNameKm("");
      await queryClient.invalidateQueries({ queryKey: ["measurement-units-all"] });
      await queryClient.invalidateQueries({ queryKey: ["measurement-units"] });
    },
  });

  const createConvMutation = useMutation({
    mutationFn: async () =>
      api.post("/admin/units/conversions", {
        from_unit_id: Number(fromUnitId),
        to_unit_id: Number(toUnitId),
        factor: Number(factor),
        notes: convNotes.trim() || undefined,
      }),
    onSuccess: async () => {
      setConvModalOpen(false);
      setFactor("");
      setConvNotes("");
      await queryClient.invalidateQueries({ queryKey: ["unit-conversions"] });
    },
  });

  const units = unitsQuery.data ?? [];
  const genericConversions = conversionsQuery.data?.generic ?? [];
  const ingredientConversions = conversionsQuery.data?.ingredient ?? [];

  return (
    <AdminShell title={t("unit.title")} subtitle={t("unit.subtitle")}>
      <InventorySubnav />

      <div className="space-y-5">
        <div className="flex flex-wrap justify-end gap-2">
          <Button size="sm" variant="outline" onClick={() => setConvModalOpen(true)}>
            <Plus className="h-4 w-4" aria-hidden />
            {t("unit.createConversion")}
          </Button>
          <Button size="sm" onClick={() => setUnitModalOpen(true)}>
            <Plus className="h-4 w-4" aria-hidden />
            {t("unit.createUnit")}
          </Button>
        </div>

        {unitsQuery.isLoading || conversionsQuery.isLoading ? (
          <LoadingSkeleton rows={6} />
        ) : unitsQuery.isError || conversionsQuery.isError ? (
          <ErrorState
            message={t("common.errorTitle")}
            onRetry={() => {
              unitsQuery.refetch();
              conversionsQuery.refetch();
            }}
          />
        ) : (
          <div className="grid gap-5 lg:grid-cols-2">
            {/* Measurement Units */}
            <section className="rounded-[var(--radius)] border border-border bg-card p-5">
              <h2 className="mb-3 font-[family-name:var(--font-display)] text-base font-bold">
                {t("unit.title")}
              </h2>
              <div className="overflow-x-auto">
                <table className="w-full text-left text-xs">
                  <thead className="border-b border-border text-muted">
                    <tr>
                      <th className="py-2 pr-3">{t("unit.code")}</th>
                      <th className="py-2 pr-3">{t("users.colName")}</th>
                      <th className="py-2 pr-3">{t("unit.dimension")}</th>
                      <th className="py-2 pr-3">{t("common.status")}</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {units.map((u) => (
                      <tr key={u.id}>
                        <td className="py-2 pr-3 font-mono font-bold">{u.code}</td>
                        <td className="py-2 pr-3 text-foreground">
                          {u.name} {u.nameKm ? `· ${u.nameKm}` : ""}
                        </td>
                        <td className="py-2 pr-3 text-muted">{u.dimension}</td>
                        <td className="py-2 pr-3">
                          <StatusBadge
                            value={u.isActive ? "APPROVED" : "CANCELLED"}
                            label={u.isActive ? t("common.active") : t("common.archived")}
                          />
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </section>

            {/* Generic + Ingredient Specific Conversions */}
            <div className="space-y-5">
              <section className="rounded-[var(--radius)] border border-border bg-card p-5">
                <h2 className="mb-3 font-[family-name:var(--font-display)] text-base font-bold">
                  {t("unit.genericConversions")}
                </h2>
                <div className="space-y-2 text-xs">
                  {genericConversions.map((c) => (
                    <div
                      key={c.id}
                      className="flex items-center justify-between rounded-sm border border-border bg-background/60 px-3 py-2"
                    >
                      <span>
                        1 <strong>{c.fromUnit?.code}</strong> = <strong>{c.factor}</strong>{" "}
                        <strong>{c.toUnit?.code}</strong>
                      </span>
                      <span className="text-muted">{c.notes ?? ""}</span>
                    </div>
                  ))}
                </div>
              </section>

              <section className="rounded-[var(--radius)] border border-border bg-card p-5">
                <h2 className="mb-3 font-[family-name:var(--font-display)] text-base font-bold">
                  {t("unit.ingredientConversions")}
                </h2>
                <div className="space-y-2 text-xs">
                  {ingredientConversions.length === 0 ? (
                    <p className="text-muted">{t("common.emptyTitle")}</p>
                  ) : (
                    ingredientConversions.map((c) => (
                      <div
                        key={c.id}
                        className="flex items-center justify-between rounded-sm border border-border bg-background/60 px-3 py-2"
                      >
                        <span>
                          #{c.ingredientId}: 1 <strong>{c.fromUnit?.code}</strong> ={" "}
                          <strong>{c.factor}</strong> <strong>{c.toUnit?.code}</strong>
                        </span>
                        <span className="text-muted">{c.notes ?? ""}</span>
                      </div>
                    ))
                  )}
                </div>
              </section>
            </div>
          </div>
        )}
      </div>

      <Modal open={unitModalOpen} onClose={() => setUnitModalOpen(false)} title={t("unit.createUnit")} size="md">
        <form
          onSubmit={(e) => {
            e.preventDefault();
            createUnitMutation.mutate();
          }}
          className="space-y-3 text-xs"
        >
          <label className="block">
            <span className="font-semibold">{t("unit.code")}</span>
            <input
              required
              value={unitCode}
              onChange={(e) => setUnitCode(e.target.value)}
              className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 font-mono outline-none focus:border-primary"
            />
          </label>
          <label className="block">
            <span className="font-semibold">{t("inv.nameEn")}</span>
            <input
              required
              value={unitName}
              onChange={(e) => setUnitName(e.target.value)}
              className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
            />
          </label>
          <label className="block">
            <span className="font-semibold">{t("inv.nameKm")}</span>
            <input
              value={unitNameKm}
              onChange={(e) => setUnitNameKm(e.target.value)}
              className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
            />
          </label>
          <label className="block">
            <span className="font-semibold">{t("unit.dimension")}</span>
            <select
              value={dimension}
              onChange={(e) => setDimension(e.target.value as UnitDimension)}
              className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
            >
              {DIMENSIONS.map((d) => (
                <option key={d} value={d}>
                  {d}
                </option>
              ))}
            </select>
          </label>
          {createUnitMutation.isError && (
            <p role="alert" className="text-error">
              {createUnitMutation.error instanceof Error ? createUnitMutation.error.message : t("common.errorTitle")}
            </p>
          )}
          <div className="flex justify-end gap-2 pt-2">
            <Button type="button" variant="outline" onClick={() => setUnitModalOpen(false)}>
              {t("common.cancel")}
            </Button>
            <Button type="submit" disabled={createUnitMutation.isPending}>
              {t("common.save")}
            </Button>
          </div>
        </form>
      </Modal>

      <Modal open={convModalOpen} onClose={() => setConvModalOpen(false)} title={t("unit.createConversion")} size="md">
        <form
          onSubmit={(e) => {
            e.preventDefault();
            createConvMutation.mutate();
          }}
          className="space-y-3 text-xs"
        >
          <label className="block">
            <span className="font-semibold">{t("unit.fromUnit")}</span>
            <select
              required
              value={fromUnitId}
              onChange={(e) => setFromUnitId(e.target.value)}
              className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
            >
              <option value="">—</option>
              {units.map((u) => (
                <option key={u.id} value={u.id}>
                  {u.name} ({u.code}) · {u.dimension}
                </option>
              ))}
            </select>
          </label>
          <label className="block">
            <span className="font-semibold">{t("unit.toUnit")}</span>
            <select
              required
              value={toUnitId}
              onChange={(e) => setToUnitId(e.target.value)}
              className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
            >
              <option value="">—</option>
              {units.map((u) => (
                <option key={u.id} value={u.id}>
                  {u.name} ({u.code}) · {u.dimension}
                </option>
              ))}
            </select>
          </label>
          <label className="block">
            <span className="font-semibold">{t("unit.factor")}</span>
            <input
              required
              type="number"
              step="0.0001"
              min="0.000001"
              value={factor}
              onChange={(e) => setFactor(e.target.value)}
              className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
            />
          </label>
          <label className="block">
            <span className="font-semibold">{t("common.notes")}</span>
            <input
              value={convNotes}
              onChange={(e) => setConvNotes(e.target.value)}
              className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
            />
          </label>
          {createConvMutation.isError && (
            <p role="alert" className="text-error">
              {createConvMutation.error instanceof Error ? createConvMutation.error.message : t("common.errorTitle")}
            </p>
          )}
          <div className="flex justify-end gap-2 pt-2">
            <Button type="button" variant="outline" onClick={() => setConvModalOpen(false)}>
              {t("common.cancel")}
            </Button>
            <Button type="submit" disabled={createConvMutation.isPending}>
              {t("common.save")}
            </Button>
          </div>
        </form>
      </Modal>
    </AdminShell>
  );
}
