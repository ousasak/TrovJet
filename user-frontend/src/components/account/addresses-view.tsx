"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { MapPin, Pencil, Plus, RefreshCw, Star, Trash2 } from "lucide-react";
import { useState } from "react";
import { AddressForm, type AddressFormValues } from "@/components/address/address-form";
import { AuthRequiredCard } from "@/components/auth/auth-required-card";
import { useCustomerAuth } from "@/components/providers/providers";
import { ConfirmDialog } from "@/components/ui/confirm-dialog";
import { EmptyState } from "@/components/ui/empty-state";
import {
  createAddress,
  deleteAddress,
  fetchAddresses,
  formatAddress,
  setDefaultAddress,
  updateAddress,
} from "@/services/addresses";
import { ApiClientError } from "@/services/client";
import { useT } from "@/hooks";

export function AddressesView() {
  const t = useT();
  const queryClient = useQueryClient();
  const { status } = useCustomerAuth();
  const [editing, setEditing] = useState<string | "new" | null>(null);
  const [formError, setFormError] = useState<string | null>(null);
  const [actionError, setActionError] = useState<string | null>(null);
  const [confirmDeleteId, setConfirmDeleteId] = useState<string | null>(null);

  const addressesQuery = useQuery({
    queryKey: ["customer-addresses"],
    queryFn: fetchAddresses,
    enabled: status === "authenticated",
    staleTime: 30_000,
  });

  const saveMutation = useMutation({
    mutationFn: ({ id, values }: { id?: string; values: AddressFormValues }) =>
      id ? updateAddress(id, values) : createAddress(values),
    onSuccess: async () => {
      setFormError(null);
      setActionError(null);
      setEditing(null);
      await queryClient.invalidateQueries({ queryKey: ["customer-addresses"] });
    },
    onError: (error) => {
      setFormError(error instanceof ApiClientError ? error.message : t("apiLoadError"));
    },
  });

  const deleteMutation = useMutation({
    mutationFn: (id: string) => deleteAddress(id),
    onSuccess: async () => {
      setActionError(null);
      await queryClient.invalidateQueries({ queryKey: ["customer-addresses"] });
    },
    onError: (error) => {
      setActionError(error instanceof ApiClientError ? error.message : t("apiLoadError"));
    },
    onSettled: () => setConfirmDeleteId(null),
  });

  const defaultMutation = useMutation({
    mutationFn: (id: string) => setDefaultAddress(id),
    onSuccess: async () => {
      setActionError(null);
      await queryClient.invalidateQueries({ queryKey: ["customer-addresses"] });
    },
    onError: (error) => {
      setActionError(error instanceof ApiClientError ? error.message : t("apiLoadError"));
    },
  });

  if (status === "loading") {
    return (
      <div className="space-y-4">
        <div className="h-40 animate-pulse rounded-3xl bg-border/60" />
        <p className="text-sm text-muted">{t("loadingData")}</p>
      </div>
    );
  }

  if (status !== "authenticated") {
    return <AuthRequiredCard redirectPath="/profile/addresses" descriptionKey="authRequiredAccountText" />;
  }

  const addresses = addressesQuery.data ?? [];
  const current = addresses.find((address) => address.id === editing);
  const labelDisplay = (label: "Home" | "Work" | "Other") =>
    label === "Home" ? t("labelHome") : label === "Work" ? t("labelWork") : t("labelOther");

  if (editing) {
    return (
      <section className="rounded-3xl border border-border bg-card p-5 sm:p-6">
        <h2 className="mb-4 font-display text-lg font-bold">
          {editing === "new" ? t("addAddress") : t("editAddress")}
        </h2>
        <AddressForm
          key={editing}
          initial={current}
          errorMessage={formError}
          onCancel={() => {
            setFormError(null);
            setEditing(null);
          }}
          onSubmit={async (values) => {
            await saveMutation.mutateAsync({ id: current?.id, values });
          }}
        />
      </section>
    );
  }

  return (
    <section className="space-y-4">
      <div className="flex items-center justify-between gap-3">
        <h2 className="font-display text-lg font-bold">{t("savedAddresses")}</h2>
        <button
          type="button"
          onClick={() => {
            setFormError(null);
            setEditing("new");
          }}
          className="inline-flex h-10 items-center gap-2 rounded-full bg-primary px-4 text-sm font-semibold text-white"
        >
          <Plus className="h-4 w-4" aria-hidden /> {t("addAddress")}
        </button>
      </div>

      {actionError && (
        <p className="rounded-xl bg-red-50 p-3 text-sm text-error" role="alert">
          {actionError}
        </p>
      )}

      {addressesQuery.isLoading ? (
        <p className="text-sm text-muted">{t("loadingData")}</p>
      ) : addressesQuery.isError ? (
        <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-error/30 bg-red-50 p-4 text-sm text-error">
          <span>{t("apiLoadError")}</span>
          <button
            type="button"
            onClick={() => void addressesQuery.refetch()}
            className="inline-flex items-center gap-1.5 rounded-full bg-white px-4 py-1.5 font-semibold text-error ring-1 ring-error/30"
          >
            <RefreshCw className="h-3.5 w-3.5" aria-hidden /> {t("retry")}
          </button>
        </div>
      ) : addresses.length === 0 ? (
        <EmptyState emoji="📍" title={t("noAddressesTitle")} text={t("noAddressesText")} />
      ) : (
        <ul className="space-y-3">
          {addresses.map((address) => (
            <li
              key={address.id}
              className="flex flex-wrap items-start gap-4 rounded-2xl border border-border bg-card p-4"
            >
              <MapPin className="mt-0.5 h-5 w-5 text-primary" aria-hidden />
              <div className="min-w-0 flex-1 text-sm">
                <p className="flex items-center gap-2 font-semibold">
                  {labelDisplay(address.label)}
                  {address.isDefault && (
                    <span className="rounded-full bg-primary-soft px-2 py-0.5 text-[11px] text-primary">
                      {t("defaultBadge")}
                    </span>
                  )}
                </p>
                <p className="mt-1 text-muted">{formatAddress(address)}</p>
                <p className="text-muted">
                  {address.recipientName} · {address.phone}
                </p>
              </div>
              <div className="flex gap-1">
                {!address.isDefault && (
                  <button
                    type="button"
                    disabled={defaultMutation.isPending}
                    onClick={() => defaultMutation.mutate(address.id)}
                    aria-label={t("setDefault")}
                    className="grid h-10 w-10 place-items-center rounded-full hover:bg-primary-soft disabled:opacity-50"
                  >
                    <Star className="h-4 w-4" aria-hidden />
                  </button>
                )}
                <button
                  type="button"
                  onClick={() => {
                    setFormError(null);
                    setEditing(address.id);
                  }}
                  aria-label={t("edit")}
                  className="grid h-10 w-10 place-items-center rounded-full hover:bg-primary-soft"
                >
                  <Pencil className="h-4 w-4" aria-hidden />
                </button>
                <button
                  type="button"
                  disabled={deleteMutation.isPending}
                  onClick={() => setConfirmDeleteId(address.id)}
                  aria-label={t("delete")}
                  className="grid h-10 w-10 place-items-center rounded-full text-error hover:bg-red-50 disabled:opacity-50"
                >
                  <Trash2 className="h-4 w-4" aria-hidden />
                </button>
              </div>
            </li>
          ))}
        </ul>
      )}

      <ConfirmDialog
        open={confirmDeleteId !== null}
        onClose={() => setConfirmDeleteId(null)}
        onConfirm={() => confirmDeleteId !== null && deleteMutation.mutate(confirmDeleteId)}
        title={t("delete")}
        description={t("confirmDeleteAddress")}
        confirmLabel={t("delete")}
        cancelLabel={t("cancel")}
        loading={deleteMutation.isPending}
      />
    </section>
  );
}
