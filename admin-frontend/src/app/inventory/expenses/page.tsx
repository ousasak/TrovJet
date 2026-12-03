"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Check, FolderPlus, Plus, X } from "lucide-react";
import { useState } from "react";
import { AdminShell } from "@/components/layout/app-shell";
import { FilterBar, FilterResetButton, FilterSelect } from "@/components/shared/filter-bar";
import { Button } from "@/components/ui/button";
import { ImageUploadField } from "@/components/ui/image-upload";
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
import { approvalStatusLabelKey } from "@/lib/labels";
import { formatKhr, formatUsd } from "@/lib/utils";
import type { AdminShop, Expense, ExpenseCategory } from "@/types";

export default function ExpensesPage() {
  const { t, locale } = useLanguage();
  const session = useAuthSession();
  const queryClient = useQueryClient();

  const [page, setPage] = useState(1);
  const [categoryFilter, setCategoryFilter] = useState("");
  const [statusFilter, setStatusFilter] = useState("");

  const [modalOpen, setModalOpen] = useState(false);
  const [catModalOpen, setCatModalOpen] = useState(false);

  const [categoryId, setCategoryId] = useState("");
  const [description, setDescription] = useState("");
  const [amount, setAmount] = useState("");
  const [currency, setCurrency] = useState<"USD" | "KHR">("USD");
  const [expenseDate, setExpenseDate] = useState(new Date().toISOString().slice(0, 10));
  const [paymentMethod, setPaymentMethod] = useState("cash");
  const [referenceNumber, setReferenceNumber] = useState("");
  const [notes, setNotes] = useState("");
  const [attachmentUrl, setAttachmentUrl] = useState("");

  const [newCatName, setNewCatName] = useState("");
  const [newCatNameKm, setNewCatNameKm] = useState("");

  const enabled = Boolean(session.authenticated);

  const shopQuery = useQuery({
    queryKey: ["primary-shop"],
    queryFn: async () => (await api.get<AdminShop>("/shop", { skipAuthRedirect: true })).data,
    enabled,
  });
  const khrRate = shopQuery.data?.exchangeRate ?? 4100;

  const categoriesQuery = useQuery({
    queryKey: ["expense-categories"],
    queryFn: async () => (await api.get<ExpenseCategory[]>("/admin/expenses/categories")).data,
    enabled,
  });

  const expensesQuery = useQuery({
    queryKey: ["admin-expenses", page, categoryFilter, statusFilter],
    queryFn: async () => {
      const qs = new URLSearchParams({ page: String(page), per_page: "20" });
      if (categoryFilter) qs.set("expense_category_id", categoryFilter);
      if (statusFilter) qs.set("status", statusFilter);
      return api.get<Expense[]>(`/admin/expenses?${qs.toString()}`);
    },
    enabled,
  });

  const createMutation = useMutation({
    mutationFn: async () =>
      api.post("/admin/expenses", {
        expense_category_id: Number(categoryId),
        description: description.trim(),
        amount: Number(amount),
        currency,
        expense_date: expenseDate,
        payment_method: paymentMethod,
        reference_number: referenceNumber.trim() || undefined,
        attachment_url: attachmentUrl.trim() || undefined,
        notes: notes.trim() || undefined,
      }),
    onSuccess: async () => {
      setModalOpen(false);
      setDescription("");
      setAmount("");
      setReferenceNumber("");
      setNotes("");
      setAttachmentUrl("");
      await queryClient.invalidateQueries({ queryKey: ["admin-expenses"] });
      await queryClient.invalidateQueries({ queryKey: ["profit-report"] });
    },
  });

  const createCatMutation = useMutation({
    mutationFn: async () =>
      api.post("/admin/expenses/categories", {
        name: newCatName.trim(),
        name_km: newCatNameKm.trim() || undefined,
      }),
    onSuccess: async () => {
      setCatModalOpen(false);
      setNewCatName("");
      setNewCatNameKm("");
      await queryClient.invalidateQueries({ queryKey: ["expense-categories"] });
    },
  });

  const transitionMutation = useMutation({
    mutationFn: async ({ id, action }: { id: number; action: "approve" | "reject" }) =>
      api.post(
        `/admin/expenses/${id}/${action}`,
        action === "reject" ? { reason: t("common.reject") } : undefined
      ),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ["admin-expenses"] });
      await queryClient.invalidateQueries({ queryKey: ["profit-report"] });
    },
  });

  const categories = categoriesQuery.data ?? [];
  const items = expensesQuery.data?.data ?? [];
  const meta = expensesQuery.data?.meta;

  return (
    <AdminShell title={t("exp.title")} subtitle={t("exp.subtitle")}>
      <div className="space-y-4">
        <FilterBar
          actions={
            <>
              <Button size="sm" variant="outline" onClick={() => setCatModalOpen(true)}>
                <FolderPlus className="h-4 w-4" aria-hidden />
                {t("exp.createCategory")}
              </Button>
              <Button
                size="sm"
                onClick={() => {
                  if (categories[0]) setCategoryId(String(categories[0].id));
                  createMutation.reset();
                  setModalOpen(true);
                }}
              >
                <Plus className="h-4 w-4" aria-hidden />
                {t("exp.createExpense")}
              </Button>
            </>
          }
        >
          <FilterSelect
            label={t("inv.category")}
            value={categoryFilter}
            onChange={(val) => {
              setCategoryFilter(val);
              setPage(1);
            }}
            options={categories.map((c) => ({
              value: String(c.id),
              label: locale === "km" && c.nameKm ? c.nameKm : c.name,
            }))}
          />

          <FilterSelect
            label={t("common.status")}
            value={statusFilter}
            onChange={(val) => {
              setStatusFilter(val);
              setPage(1);
            }}
            options={[
              { value: "APPROVED", label: t("po.statusApproved") },
              { value: "SUBMITTED", label: t("po.statusSubmitted") },
              { value: "REJECTED", label: t("po.statusRejected") },
            ]}
          />

          <FilterResetButton
            visible={Boolean(categoryFilter || statusFilter)}
            onReset={() => {
              setCategoryFilter("");
              setStatusFilter("");
              setPage(1);
            }}
          />
        </FilterBar>

        {expensesQuery.isLoading ? (
          <LoadingSkeleton rows={5} />
        ) : expensesQuery.isError ? (
          <ErrorState
            message={
              expensesQuery.error instanceof Error ? expensesQuery.error.message : t("common.errorTitle")
            }
            onRetry={() => expensesQuery.refetch()}
          />
        ) : items.length === 0 ? (
          <EmptyState title={t("common.emptyTitle")} />
        ) : (
          <>
            <div className="overflow-hidden rounded-[var(--radius)] border border-border bg-card">
              <div className="overflow-x-auto">
                <table className="w-full min-w-[860px] text-left text-xs">
                  <thead className="border-b border-border bg-background/60 uppercase text-muted">
                    <tr>
                      <th className="px-4 py-3 font-semibold">{t("exp.expenseDate")}</th>
                      <th className="px-4 py-3 font-semibold">{t("inv.category")}</th>
                      <th className="px-4 py-3 font-semibold">{t("exp.description")}</th>
                      <th className="px-4 py-3 font-semibold">{t("exp.amount")}</th>
                      <th className="px-4 py-3 font-semibold">{t("common.status")}</th>
                      <th className="px-4 py-3 text-right font-semibold">{t("common.actions")}</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {items.map((exp) => (
                      <tr key={exp.id} className="hover:bg-background/40">
                        <td className="px-4 py-3">
                          <p className="font-mono font-bold text-foreground">{exp.expenseNumber}</p>
                          <p className="text-[11px] text-muted">{exp.expenseDate ?? "—"}</p>
                        </td>
                        <td className="px-4 py-3 font-semibold text-foreground">
                          {locale === "km" && exp.category?.nameKm ? exp.category.nameKm : exp.category?.name}
                        </td>
                        <td className="max-w-xs px-4 py-3">
                          <p className="truncate font-medium text-foreground">{exp.description}</p>
                          {exp.referenceNumber && (
                            <p className="font-mono text-[10px] text-muted">{exp.referenceNumber}</p>
                          )}
                        </td>
                        <td className="px-4 py-3">
                          <p className="font-bold text-foreground">{formatUsd(exp.amountUsd)}</p>
                          <p className="text-[11px] text-muted">
                            {exp.currency === "KHR"
                              ? `${exp.amount.toLocaleString()} KHR`
                              : formatKhr(exp.amountUsd, khrRate)}
                          </p>
                        </td>
                        <td className="px-4 py-3">
                          <StatusBadge
                            value={exp.status}
                            label={t(approvalStatusLabelKey(exp.status))}
                          />
                        </td>
                        <td className="px-4 py-3 text-right">
                          {exp.status === "SUBMITTED" && (
                            <div className="inline-flex gap-1.5">
                              <Button
                                size="sm"
                                variant="success"
                                onClick={() => transitionMutation.mutate({ id: exp.id, action: "approve" })}
                              >
                                <Check className="h-3.5 w-3.5" aria-hidden />
                              </Button>
                              <Button
                                size="sm"
                                variant="outline"
                                onClick={() => transitionMutation.mutate({ id: exp.id, action: "reject" })}
                              >
                                <X className="h-3.5 w-3.5 text-error" aria-hidden />
                              </Button>
                            </div>
                          )}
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

      <Modal open={modalOpen} onClose={() => setModalOpen(false)} title={t("exp.createExpense")} size="md">
        <form
          onSubmit={(e) => {
            e.preventDefault();
            createMutation.mutate();
          }}
          className="space-y-3 text-xs"
        >
          <label className="block">
            <span className="font-semibold">{t("inv.category")}</span>
            <select
              required
              value={categoryId}
              onChange={(e) => setCategoryId(e.target.value)}
              className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none"
            >
              <option value="">—</option>
              {categories.map((c) => (
                <option key={c.id} value={c.id}>
                  {locale === "km" && c.nameKm ? c.nameKm : c.name}
                </option>
              ))}
            </select>
          </label>
          <label className="block">
            <span className="font-semibold">{t("exp.description")}</span>
            <input
              required
              value={description}
              onChange={(e) => setDescription(e.target.value)}
              className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none"
            />
          </label>
          <div className="grid grid-cols-3 gap-2">
            <label className="block">
              <span className="font-semibold">{t("exp.amount")}</span>
              <input
                required
                type="number"
                step="0.01"
                min="0.01"
                value={amount}
                onChange={(e) => setAmount(e.target.value)}
                className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none"
              />
            </label>
            <label className="block">
              <span className="font-semibold">{t("exp.currency")}</span>
              <select
                value={currency}
                onChange={(e) => setCurrency(e.target.value as "USD" | "KHR")}
                className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-2 outline-none"
              >
                <option value="USD">USD</option>
                <option value="KHR">KHR</option>
              </select>
            </label>
            <label className="block">
              <span className="font-semibold">{t("exp.expenseDate")}</span>
              <input
                required
                type="date"
                value={expenseDate}
                onChange={(e) => setExpenseDate(e.target.value)}
                className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-2 outline-none"
              />
            </label>
          </div>
          <div className="grid grid-cols-2 gap-2">
            <label className="block">
              <span className="font-semibold">{t("orders.colPayment")}</span>
              <select
                value={paymentMethod}
                onChange={(e) => setPaymentMethod(e.target.value)}
                className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none"
              >
                <option value="cash">{t("payment.cash")}</option>
                <option value="bakong_khqr">{t("payment.khqr")}</option>
                <option value="aba">{t("payment.aba")}</option>
                <option value="bank_transfer">Bank Transfer</option>
              </select>
            </label>
            <label className="block">
              <span className="font-semibold">{t("exp.reference")}</span>
              <input
                value={referenceNumber}
                onChange={(e) => setReferenceNumber(e.target.value)}
                className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none"
              />
            </label>
          </div>
          <ImageUploadField
            label={t("common.uploadImage")}
            value={attachmentUrl}
            onChange={setAttachmentUrl}
            folder="expenses"
          />
          <div className="flex justify-end gap-2 pt-2">
            <Button type="button" variant="outline" onClick={() => setModalOpen(false)}>
              {t("common.cancel")}
            </Button>
            <Button type="submit" disabled={createMutation.isPending}>
              {t("common.save")}
            </Button>
          </div>
        </form>
      </Modal>

      <Modal open={catModalOpen} onClose={() => setCatModalOpen(false)} title={t("exp.createCategory")} size="md">
        <form
          onSubmit={(e) => {
            e.preventDefault();
            createCatMutation.mutate();
          }}
          className="space-y-3 text-xs"
        >
          <label className="block">
            <span className="font-semibold">{t("inv.nameEn")}</span>
            <input
              required
              value={newCatName}
              onChange={(e) => setNewCatName(e.target.value)}
              className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none"
            />
          </label>
          <label className="block">
            <span className="font-semibold">{t("inv.nameKm")}</span>
            <input
              value={newCatNameKm}
              onChange={(e) => setNewCatNameKm(e.target.value)}
              className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none"
            />
          </label>
          <div className="flex justify-end gap-2">
            <Button type="button" variant="outline" onClick={() => setCatModalOpen(false)}>
              {t("common.cancel")}
            </Button>
            <Button type="submit" disabled={createCatMutation.isPending}>
              {t("common.save")}
            </Button>
          </div>
        </form>
      </Modal>
    </AdminShell>
  );
}
