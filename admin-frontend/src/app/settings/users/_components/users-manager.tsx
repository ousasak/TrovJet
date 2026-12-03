"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Pencil, Plus } from "lucide-react";
import { useState, type FormEvent } from "react";
import { AdminShell } from "@/components/layout/app-shell";
import {
  FilterBar,
  FilterResetButton,
  FilterSearch,
  FilterSelect,
} from "@/components/shared/filter-bar";
import { RefreshButton } from "@/components/shared/refresh-button";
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
import { staffRoleLabelKey, userRoleLabelKey } from "@/lib/labels";
import { formatDateTime, formatUsd } from "@/lib/utils";
import type { AdminShop, AuthUser, StaffRole, UserRole } from "@/types";

export function UsersManager() {
  const { t, locale } = useLanguage();
  const session = useAuthSession();
  const queryClient = useQueryClient();

  const [roleFilter, setRoleFilter] = useState<"" | UserRole>("");
  const [searchInput, setSearchInput] = useState("");
  const [searchQuery, setSearchQuery] = useState("");
  const [page, setPage] = useState(1);

  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState<AuthUser | null>(null);
  const [name, setName] = useState("");
  const [email, setEmail] = useState("");
  const [phone, setPhone] = useState("");
  const [role, setRole] = useState<UserRole>("restaurant_staff");
  const [staffRole, setStaffRole] = useState<"" | StaffRole>("waiter");
  const [password, setPassword] = useState("");

  const shopQuery = useQuery({
    queryKey: ["primary-shop"],
    queryFn: async () => {
      const res = await api.get<AdminShop>("/shop");
      return res.data;
    },
    enabled: Boolean(session.authenticated),
  });

  const usersQuery = useQuery({
    queryKey: ["admin-users", { role: roleFilter, q: searchQuery, page }],
    queryFn: async () => {
      const params = new URLSearchParams();
      params.set("page", String(page));
      params.set("per_page", "20");
      if (roleFilter) params.set("role", roleFilter);
      if (searchQuery) params.set("q", searchQuery);
      return api.get<AuthUser[]>(`/admin/users?${params.toString()}`);
    },
    enabled: Boolean(session.authenticated),
  });

  const saveMutation = useMutation({
    mutationFn: async () => {
      const staffRestaurantId =
        role === "restaurant_staff"
          ? (editing?.restaurantId ?? shopQuery.data?.id ?? null)
          : null;

      if (editing) {
        return api.patch<AuthUser>(`/admin/users/${editing.id}`, {
          name: name.trim(),
          phone: phone.trim() || null,
          role,
          staff_role: role === "restaurant_staff" ? staffRole || null : null,
          restaurant_id: staffRestaurantId,
          password: password || undefined,
        });
      }
      return api.post<AuthUser>("/admin/users", {
        name: name.trim(),
        email: email.trim(),
        phone: phone.trim() || null,
        role,
        staff_role: role === "restaurant_staff" ? staffRole || null : null,
        restaurant_id: staffRestaurantId,
        password,
      });
    },
    onSuccess: async () => {
      setModalOpen(false);
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ["admin-users"] }),
        queryClient.invalidateQueries({ queryKey: ["admin-overview"] }),
      ]);
    },
  });

  function openCreate() {
    setEditing(null);
    setName("");
    setEmail("");
    setPhone("");
    setRole("restaurant_staff");
    setStaffRole("waiter");
    setPassword("");
    saveMutation.reset();
    setModalOpen(true);
  }

  function openEdit(user: AuthUser) {
    setEditing(user);
    setName(user.name);
    setEmail(user.email);
    setPhone(user.phone ?? "");
    setRole(user.role);
    setStaffRole(user.staffRole ?? "");
    setPassword("");
    saveMutation.reset();
    setModalOpen(true);
  }

  function handleSave(event: FormEvent) {
    event.preventDefault();
    saveMutation.mutate();
  }

  const users = usersQuery.data?.data ?? [];
  const meta = usersQuery.data?.meta;

  const hasActiveFilters = Boolean(roleFilter || searchInput.trim() || searchQuery);

  function resetFilters() {
    setRoleFilter("");
    setSearchInput("");
    setSearchQuery("");
    setPage(1);
  }

  return (
    <AdminShell title={t("users.title")} subtitle={t("users.subtitle")}>
      <div className="space-y-5">
        <FilterBar
          actions={
            <>
              <RefreshButton
                onRefresh={() => usersQuery.refetch()}
                isFetching={usersQuery.isFetching}
              />
              <Button size="sm" onClick={openCreate}>
                <Plus className="h-4 w-4" aria-hidden />
                {t("users.add")}
              </Button>
            </>
          }
        >
          <FilterSearch
            value={searchInput}
            onChange={setSearchInput}
            onSearch={(q) => {
              setSearchQuery(q);
              setPage(1);
            }}
            placeholder={t("users.searchPlaceholder")}
          />

          <FilterSelect
            label={t("users.colRole")}
            value={roleFilter}
            onChange={(val) => {
              setRoleFilter(val as "" | UserRole);
              setPage(1);
            }}
            options={[
              { value: "customer", label: t("common.roleCustomer") },
              { value: "restaurant_staff", label: t("common.roleStaff") },
              { value: "restaurant_owner", label: t("common.roleOwner") },
              { value: "admin", label: t("common.roleAdmin") },
            ]}
          />

          <FilterResetButton visible={hasActiveFilters} onReset={resetFilters} />
        </FilterBar>

        {usersQuery.isLoading ? (
          <LoadingSkeleton rows={5} />
        ) : usersQuery.isError ? (
          <ErrorState
            message={usersQuery.error?.message}
            onRetry={() => void usersQuery.refetch()}
          />
        ) : users.length === 0 ? (
          <EmptyState
            title={t("users.empty")}
            actionLabel={t("common.refresh")}
            onAction={() => {
              setRoleFilter("");
              setSearchInput("");
              setSearchQuery("");
              setPage(1);
            }}
          />
        ) : (
          <>
            <div className="overflow-hidden rounded-[var(--radius)] border border-border bg-card">
              <div className="overflow-x-auto">
                <table className="w-full min-w-[760px] text-left text-sm">
                  <thead className="border-b border-border bg-background/70 text-xs font-semibold uppercase text-muted">
                    <tr>
                      <th className="px-4 py-3">{t("users.colName")}</th>
                      <th className="px-4 py-3">{t("users.colEmail")}</th>
                      <th className="px-4 py-3">{t("users.colPhone")}</th>
                      <th className="px-4 py-3">{t("users.colRole")}</th>
                      <th className="px-4 py-3">{t("users.colOrders")}</th>
                      <th className="px-4 py-3">{t("users.colSpent")}</th>
                      <th className="px-4 py-3">{t("common.createdAt")}</th>
                      <th className="px-4 py-3 text-right">{t("common.actions")}</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {users.map((user) => (
                      <tr key={user.id} className="hover:bg-background/40">
                        <td className="px-4 py-3.5 font-semibold text-foreground">
                          {user.name}
                        </td>
                        <td className="px-4 py-3.5 text-muted">{user.email}</td>
                        <td className="px-4 py-3.5 text-muted">{user.phone ?? "—"}</td>
                        <td className="px-4 py-3.5">
                          <StatusBadge
                            value={user.role === "admin" ? "approved" : "CONFIRMED"}
                            label={
                              user.role === "restaurant_staff" && user.staffRole
                                ? t(staffRoleLabelKey(user.staffRole))
                                : t(userRoleLabelKey(user.role))
                            }
                          />
                        </td>
                        <td className="px-4 py-3.5 font-semibold text-foreground">
                          {user.ordersCount ?? 0}
                        </td>
                        <td className="px-4 py-3.5 font-semibold text-foreground">
                          {formatUsd(user.totalSpent ?? 0)}
                        </td>
                        <td className="px-4 py-3.5 text-xs text-muted">
                          {formatDateTime(user.createdAt, locale)}
                        </td>
                        <td className="px-4 py-3.5 text-right">
                          <Button
                            size="sm"
                            variant="outline"
                            onClick={() => openEdit(user)}
                          >
                            <Pencil className="h-3.5 w-3.5" aria-hidden />
                            {t("common.edit")}
                          </Button>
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

      <Modal
        open={modalOpen}
        onClose={() => setModalOpen(false)}
        title={editing ? t("users.edit") : t("users.add")}
        size="md"
      >
        <form onSubmit={handleSave} className="space-y-4">
          <label className="block">
            <span className="text-xs font-semibold text-foreground">
              {t("users.colName")}
            </span>
            <input
              required
              value={name}
              onChange={(e) => setName(e.target.value)}
              className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary focus:bg-card"
            />
          </label>

          {!editing && (
            <label className="block">
              <span className="text-xs font-semibold text-foreground">
                {t("users.colEmail")}
              </span>
              <input
                required
                type="email"
                value={email}
                onChange={(e) => setEmail(e.target.value)}
                className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary focus:bg-card"
              />
            </label>
          )}

          <label className="block">
            <span className="text-xs font-semibold text-foreground">
              {t("users.colPhone")}
            </span>
            <input
              value={phone}
              onChange={(e) => setPhone(e.target.value)}
              className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary focus:bg-card"
            />
          </label>

          <label className="block">
            <span className="text-xs font-semibold text-foreground">
              {t("users.colRole")}
            </span>
            <select
              value={role}
              onChange={(e) => setRole(e.target.value as UserRole)}
              className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary focus:bg-card"
            >
              <option value="customer">{t("common.roleCustomer")}</option>
              <option value="restaurant_staff">{t("common.roleStaff")}</option>
              <option value="restaurant_owner">{t("common.roleOwner")}</option>
              <option value="admin">{t("common.roleAdmin")}</option>
            </select>
          </label>

          {role === "restaurant_staff" && (
            <label className="block">
              <span className="text-xs font-semibold text-foreground">
                {t("common.roleStaff")}
              </span>
              <select
                value={staffRole}
                onChange={(e) => setStaffRole(e.target.value as "" | StaffRole)}
                className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary focus:bg-card"
              >
                <option value="">{t("common.roleStaff")}</option>
                <option value="waiter">{t("common.roleWaiter")}</option>
                <option value="cashier">{t("common.roleCashier")}</option>
                <option value="manager">{t("common.roleManager")}</option>
                <option value="kitchen">{t("common.roleKitchen")}</option>
                <option value="inventory_clerk">{t("common.roleInventoryClerk")}</option>
                <option value="accountant">{t("common.roleAccountant")}</option>
              </select>
            </label>
          )}

          <label className="block">
            <span className="text-xs font-semibold text-foreground">
              {editing ? t("users.passwordOptional") : t("auth.password")}
            </span>
            <input
              type="password"
              required={!editing}
              minLength={8}
              value={password}
              onChange={(e) => setPassword(e.target.value)}
              className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary focus:bg-card"
            />
          </label>

          {saveMutation.isError && (
            <p role="alert" className="text-xs font-medium text-error">
              {saveMutation.error instanceof Error
                ? saveMutation.error.message
                : t("common.errorTitle")}
            </p>
          )}

          <div className="flex justify-end gap-2 pt-2">
            <Button type="button" variant="outline" onClick={() => setModalOpen(false)}>
              {t("common.cancel")}
            </Button>
            <Button type="submit" disabled={saveMutation.isPending}>
              {saveMutation.isPending ? t("common.saving") : t("common.save")}
            </Button>
          </div>
        </form>
      </Modal>
    </AdminShell>
  );
}
