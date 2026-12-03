"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Archive, Eye, Link2, Pencil, Plus, RotateCcw } from "lucide-react";
import { useState } from "react";
import { ConfirmDialog } from "@/components/shared/confirm-dialog";
import {
  FilterBar,
  FilterResetButton,
  FilterSearch,
  FilterSelect,
} from "@/components/shared/filter-bar";
import { AdminShell } from "@/components/layout/app-shell";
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
import { formatUsd } from "@/lib/utils";
import type { Ingredient, MeasurementUnit, Supplier } from "@/types";

export default function SuppliersPage() {
  const { t } = useLanguage();
  const session = useAuthSession();
  const queryClient = useQueryClient();

  const [page, setPage] = useState(1);
  const [searchInput, setSearchInput] = useState("");
  const [searchQuery, setSearchQuery] = useState("");
  const [statusFilter, setStatusFilter] = useState("ACTIVE");

  const [formOpen, setFormOpen] = useState(false);
  const [editing, setEditing] = useState<Supplier | null>(null);
  const [code, setCode] = useState("");
  const [name, setName] = useState("");
  const [contactPerson, setContactPerson] = useState("");
  const [phone, setPhone] = useState("");
  const [email, setEmail] = useState("");
  const [address, setAddress] = useState("");
  const [taxId, setTaxId] = useState("");
  const [paymentTerms, setPaymentTerms] = useState("");
  const [notes, setNotes] = useState("");

  const [detailId, setDetailId] = useState<number | null>(null);
  const [confirmSupplier, setConfirmSupplier] = useState<Supplier | null>(null);
  const [linkIngId, setLinkIngId] = useState("");
  const [linkUnitId, setLinkUnitId] = useState("");
  const [linkPrice, setLinkPrice] = useState("");

  const enabled = Boolean(session.authenticated);

  const suppliersQuery = useQuery({
    queryKey: ["admin-suppliers", page, searchQuery, statusFilter],
    queryFn: async () => {
      const qs = new URLSearchParams({
        page: String(page),
        per_page: "20",
        status: statusFilter,
      });
      if (searchQuery) qs.set("q", searchQuery);
      return api.get<Supplier[]>(`/admin/suppliers?${qs.toString()}`);
    },
    enabled,
  });

  const detailQuery = useQuery({
    queryKey: ["supplier-detail", detailId],
    queryFn: async () =>
      (
        await api.get<{
          supplier: Supplier;
          outstandingPurchaseOrdersCount: number;
          priceHistory: Array<Record<string, unknown>>;
        }>(`/admin/suppliers/${detailId}`)
      ).data,
    enabled: Boolean(session.authenticated && detailId),
  });

  const ingredientsQuery = useQuery({
    queryKey: ["ingredients-mini"],
    queryFn: async () => (await api.get<Ingredient[]>("/admin/ingredients?per_page=100")).data,
    enabled,
  });

  const unitsQuery = useQuery({
    queryKey: ["measurement-units"],
    queryFn: async () => (await api.get<MeasurementUnit[]>("/admin/units?active_only=1")).data,
    enabled,
  });

  const saveMutation = useMutation({
    mutationFn: async () => {
      const payload = {
        code: code.trim() || undefined,
        name: name.trim(),
        contact_person: contactPerson.trim() || undefined,
        phone: phone.trim() || undefined,
        email: email.trim() || undefined,
        address: address.trim() || undefined,
        tax_id: taxId.trim() || undefined,
        payment_terms: paymentTerms.trim() || undefined,
        notes: notes.trim() || undefined,
      };
      if (editing) {
        return api.put(`/admin/suppliers/${editing.id}`, payload);
      }
      return api.post("/admin/suppliers", payload);
    },
    onSuccess: async () => {
      setFormOpen(false);
      await queryClient.invalidateQueries({ queryKey: ["admin-suppliers"] });
      await queryClient.invalidateQueries({ queryKey: ["suppliers-dropdown"] });
    },
  });

  const archiveMutation = useMutation({
    mutationFn: async (id: number) => api.post(`/admin/suppliers/${id}/archive`),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ["admin-suppliers"] });
    },
    onSettled: () => setConfirmSupplier(null),
  });

  const linkMutation = useMutation({
    mutationFn: async () =>
      api.post(`/admin/suppliers/${detailId}/ingredients`, {
        ingredient_id: Number(linkIngId),
        purchase_unit_id: linkUnitId ? Number(linkUnitId) : undefined,
        last_unit_price: linkPrice ? Number(linkPrice) : undefined,
      }),
    onSuccess: async () => {
      setLinkIngId("");
      setLinkPrice("");
      await queryClient.invalidateQueries({ queryKey: ["supplier-detail", detailId] });
    },
  });

  function openCreate() {
    setEditing(null);
    setCode("");
    setName("");
    setContactPerson("");
    setPhone("");
    setEmail("");
    setAddress("");
    setTaxId("");
    setPaymentTerms("Net 15 Days");
    setNotes("");
    saveMutation.reset();
    setFormOpen(true);
  }

  function openEdit(s: Supplier) {
    setEditing(s);
    setCode(s.code);
    setName(s.name);
    setContactPerson(s.contactPerson ?? "");
    setPhone(s.phone ?? "");
    setEmail(s.email ?? "");
    setAddress(s.address ?? "");
    setTaxId(s.taxId ?? "");
    setPaymentTerms(s.paymentTerms ?? "");
    setNotes(s.notes ?? "");
    saveMutation.reset();
    setFormOpen(true);
  }

  const hasActiveFilters = Boolean(statusFilter !== "ACTIVE" || searchInput.trim() || searchQuery);

  function resetFilters() {
    setStatusFilter("ACTIVE");
    setSearchInput("");
    setSearchQuery("");
    setPage(1);
  }

  const suppliers = suppliersQuery.data?.data ?? [];
  const meta = suppliersQuery.data?.meta;

  return (
    <AdminShell title={t("sup.title")} subtitle={t("sup.subtitle")}>
      <div className="space-y-4">
        <FilterBar
          actions={
            <Button size="sm" onClick={openCreate}>
              <Plus className="h-4 w-4" aria-hidden />
              {t("sup.createSupplier")}
            </Button>
          }
        >
          <FilterSearch
            value={searchInput}
            onChange={setSearchInput}
            onSearch={(q) => {
              setSearchQuery(q);
              setPage(1);
            }}
            placeholder={t("common.search")}
          />

          <FilterSelect
            label={t("common.status")}
            value={statusFilter}
            includeAll={false}
            onChange={(val) => {
              setStatusFilter(val);
              setPage(1);
            }}
            options={[
              { value: "ACTIVE", label: `${t("common.status")}: ${t("common.active")}` },
              { value: "ARCHIVED", label: `${t("common.status")}: ${t("common.archived")}` },
              { value: "ALL", label: `${t("common.status")}: ${t("common.all")}` },
            ]}
          />

          <FilterResetButton visible={hasActiveFilters} onReset={resetFilters} />
        </FilterBar>

        {suppliersQuery.isLoading ? (
          <LoadingSkeleton rows={5} />
        ) : suppliersQuery.isError ? (
          <ErrorState
            message={
              suppliersQuery.error instanceof Error ? suppliersQuery.error.message : t("common.errorTitle")
            }
            onRetry={() => suppliersQuery.refetch()}
          />
        ) : suppliers.length === 0 ? (
          <EmptyState title={t("common.emptyTitle")} />
        ) : (
          <>
            <div className="overflow-hidden rounded-[var(--radius)] border border-border bg-card">
              <div className="overflow-x-auto">
                <table className="w-full min-w-[820px] text-left text-xs">
                  <thead className="border-b border-border bg-background/60 uppercase text-muted">
                    <tr>
                      <th className="px-4 py-3 font-semibold">{t("po.supplier")}</th>
                      <th className="px-4 py-3 font-semibold">{t("sup.contactPerson")}</th>
                      <th className="px-4 py-3 font-semibold">{t("settings.phone")} / {t("settings.email")}</th>
                      <th className="px-4 py-3 font-semibold">{t("sup.paymentTerms")}</th>
                      <th className="px-4 py-3 font-semibold">{t("common.status")}</th>
                      <th className="px-4 py-3 text-right font-semibold">{t("common.actions")}</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {suppliers.map((s) => (
                      <tr key={s.id} className="hover:bg-background/40">
                        <td className="px-4 py-3">
                          <p className="font-bold text-foreground">{s.name}</p>
                          <p className="font-mono text-[11px] text-muted">{s.code}</p>
                        </td>
                        <td className="px-4 py-3 text-foreground">{s.contactPerson ?? "—"}</td>
                        <td className="px-4 py-3 text-muted">
                          <p>{s.phone ?? "—"}</p>
                          <p>{s.email ?? ""}</p>
                        </td>
                        <td className="px-4 py-3 text-foreground">{s.paymentTerms ?? "—"}</td>
                        <td className="px-4 py-3">
                          <StatusBadge
                            value={s.status === "ACTIVE" ? "APPROVED" : "CANCELLED"}
                            label={s.status === "ACTIVE" ? t("common.active") : t("common.archived")}
                          />
                        </td>
                        <td className="px-4 py-3 text-right">
                          <div className="inline-flex gap-1.5">
                            <Button size="sm" variant="outline" onClick={() => setDetailId(s.id)}>
                              <Eye className="h-3.5 w-3.5" aria-hidden />
                            </Button>
                            <Button size="sm" variant="outline" onClick={() => openEdit(s)}>
                              <Pencil className="h-3.5 w-3.5" aria-hidden />
                            </Button>
                            <Button
                              size="sm"
                              variant="outline"
                              disabled={archiveMutation.isPending}
                              onClick={() => setConfirmSupplier(s)}
                              title={s.status === "ARCHIVED" ? t("common.restore") : t("common.archive")}
                            >
                              {s.status === "ARCHIVED" ? (
                                <RotateCcw className="h-3.5 w-3.5 text-success" aria-hidden />
                              ) : (
                                <Archive className="h-3.5 w-3.5 text-warning" aria-hidden />
                              )}
                            </Button>
                          </div>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </div>
            <PaginationControls meta={meta} onPageChange={setPage} />
          </>
        )}
      </div>

      {/* Create/Edit Modal */}
      <Modal
        open={formOpen}
        onClose={() => setFormOpen(false)}
        title={editing ? t("common.edit") : t("sup.createSupplier")}
        size="md"
      >
        <form
          onSubmit={(e) => {
            e.preventDefault();
            saveMutation.mutate();
          }}
          className="space-y-3 text-xs"
        >
          <div className="grid grid-cols-2 gap-3">
            <label className="block">
              <span className="font-semibold">{t("unit.code")}</span>
              <input
                value={code}
                onChange={(e) => setCode(e.target.value.toUpperCase())}
                className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 font-mono outline-none focus:border-primary"
              />
            </label>
            <label className="block">
              <span className="font-semibold">{t("po.supplier")}</span>
              <input
                required
                value={name}
                onChange={(e) => setName(e.target.value)}
                className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
              />
            </label>
            <label className="block">
              <span className="font-semibold">{t("sup.contactPerson")}</span>
              <input
                value={contactPerson}
                onChange={(e) => setContactPerson(e.target.value)}
                className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
              />
            </label>
            <label className="block">
              <span className="font-semibold">{t("settings.phone")}</span>
              <input
                value={phone}
                onChange={(e) => setPhone(e.target.value)}
                className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
              />
            </label>
            <label className="block">
              <span className="font-semibold">{t("settings.email")}</span>
              <input
                type="email"
                value={email}
                onChange={(e) => setEmail(e.target.value)}
                className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
              />
            </label>
            <label className="block">
              <span className="font-semibold">{t("sup.paymentTerms")}</span>
              <input
                value={paymentTerms}
                onChange={(e) => setPaymentTerms(e.target.value)}
                className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
              />
            </label>
          </div>
          <label className="block">
            <span className="font-semibold">{t("sup.taxId")}</span>
            <input
              value={taxId}
              onChange={(e) => setTaxId(e.target.value)}
              className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
            />
          </label>
          <label className="block">
            <span className="font-semibold">{t("settings.address")}</span>
            <input
              value={address}
              onChange={(e) => setAddress(e.target.value)}
              className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
            />
          </label>
          <label className="block">
            <span className="font-semibold">{t("common.notes")}</span>
            <input
              value={notes}
              onChange={(e) => setNotes(e.target.value)}
              className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
            />
          </label>
          <div className="flex justify-end gap-2 pt-2">
            <Button type="button" variant="outline" onClick={() => setFormOpen(false)}>
              {t("common.cancel")}
            </Button>
            <Button type="submit" disabled={saveMutation.isPending}>
              {t("common.save")}
            </Button>
          </div>
        </form>
      </Modal>

      {/* Supplier Detail & Linked Ingredients Modal */}
      <Modal
        open={Boolean(detailId)}
        onClose={() => setDetailId(null)}
        title={detailQuery.data?.supplier.name ?? t("sup.title")}
        size="lg"
      >
        {detailQuery.isLoading || !detailQuery.data ? (
          <LoadingSkeleton rows={4} />
        ) : (
          <div className="space-y-4 text-xs">
            <div className="grid grid-cols-3 gap-3 rounded-sm bg-background p-3">
              <div>
                <span className="text-muted">{t("sup.contactPerson")}</span>
                <p className="font-bold">{detailQuery.data.supplier.contactPerson ?? "—"}</p>
              </div>
              <div>
                <span className="text-muted">{t("sup.paymentTerms")}</span>
                <p className="font-bold">{detailQuery.data.supplier.paymentTerms ?? "—"}</p>
              </div>
              <div>
                <span className="text-muted">{t("inv.pendingPo")}</span>
                <p className="font-bold text-primary">
                  {detailQuery.data.outstandingPurchaseOrdersCount}
                </p>
              </div>
            </div>

            <div>
              <h3 className="mb-2 font-bold text-foreground">{t("nav.ingredients")}</h3>
              <div className="space-y-1.5">
                {(detailQuery.data.supplier.supplierIngredients ?? []).map((link) => (
                  <div
                    key={link.id}
                    className="flex items-center justify-between rounded-sm border border-border bg-background/60 px-3 py-2"
                  >
                    <span className="font-semibold">
                      {link.ingredientName} ({link.purchaseUnitCode ?? link.baseUnitCode ?? ""})
                    </span>
                    <span className="font-bold text-primary">
                      {link.lastUnitPrice !== null ? formatUsd(link.lastUnitPrice) : "—"}
                    </span>
                  </div>
                ))}
              </div>
              <form
                onSubmit={(e) => {
                  e.preventDefault();
                  linkMutation.mutate();
                }}
                className="mt-3 grid grid-cols-4 gap-2"
              >
                <select
                  required
                  value={linkIngId}
                  onChange={(e) => setLinkIngId(e.target.value)}
                  className="h-9 rounded-sm border border-border bg-background px-2 outline-none"
                >
                  <option value="">{t("nav.ingredients")}</option>
                  {(ingredientsQuery.data ?? []).map((i) => (
                    <option key={i.id} value={i.id}>
                      {i.name}
                    </option>
                  ))}
                </select>
                <select
                  value={linkUnitId}
                  onChange={(e) => setLinkUnitId(e.target.value)}
                  className="h-9 rounded-sm border border-border bg-background px-2 outline-none"
                >
                  <option value="">{t("inv.purchaseUnit")}</option>
                  {(unitsQuery.data ?? []).map((u) => (
                    <option key={u.id} value={u.id}>
                      {u.code}
                    </option>
                  ))}
                </select>
                <input
                  type="number"
                  step="0.0001"
                  min="0"
                  placeholder={t("po.unitCost")}
                  value={linkPrice}
                  onChange={(e) => setLinkPrice(e.target.value)}
                  className="h-9 rounded-sm border border-border bg-background px-2.5 outline-none"
                />
                <Button type="submit" size="sm" disabled={linkMutation.isPending}>
                  <Link2 className="h-3.5 w-3.5" aria-hidden />
                  {t("common.add")}
                </Button>
              </form>
            </div>
          </div>
        )}
      </Modal>

      <ConfirmDialog
        open={Boolean(confirmSupplier)}
        onClose={() => setConfirmSupplier(null)}
        onConfirm={() => confirmSupplier && archiveMutation.mutate(confirmSupplier.id)}
        title={confirmSupplier?.status === "ARCHIVED" ? t("common.restore") : t("common.archive")}
        description={
          confirmSupplier
            ? `${confirmSupplier.name} — ${
                confirmSupplier.status === "ARCHIVED"
                  ? t("common.confirmRestore")
                  : t("common.confirmArchive")
              }`
            : undefined
        }
        confirmLabel={confirmSupplier?.status === "ARCHIVED" ? t("common.restore") : t("common.archive")}
        cancelLabel={t("common.cancel")}
        loading={archiveMutation.isPending}
        variant={confirmSupplier?.status === "ARCHIVED" ? "default" : "destructive"}
      />
    </AdminShell>
  );
}
