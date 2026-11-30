"use client";

import { zodResolver } from "@hookform/resolvers/zod";
import { useMemo } from "react";
import { useForm } from "react-hook-form";
import { z } from "zod";
import { useT } from "@/lib/i18n";
import type { Address } from "@/types";

export type AddressFormValues = {
  label: "Home" | "Work" | "Other";
  recipientName: string;
  phone: string;
  province: string;
  city: string;
  district: string;
  commune: string;
  street: string;
  houseNumber: string;
  additionalInfo: string;
  isDefault: boolean;
};

const emptyAddress: AddressFormValues = {
  label: "Home",
  recipientName: "",
  phone: "",
  province: "Phnom Penh",
  city: "Phnom Penh",
  district: "",
  commune: "",
  street: "",
  houseNumber: "",
  additionalInfo: "",
  isDefault: true,
};

type AddressFormProps = {
  initial?: Address;
  onSubmit: (values: AddressFormValues) => Promise<void> | void;
  onCancel?: () => void;
  submitLabel?: string;
  errorMessage?: string | null;
};

export function AddressForm({ initial, onSubmit, onCancel, submitLabel, errorMessage }: AddressFormProps) {
  const t = useT();

  const addressSchema = useMemo(
    () =>
      z.object({
        label: z.enum(["Home", "Work", "Other"]),
        recipientName: z.string().trim().min(2, t("recipientNameError")).max(120),
        phone: z
          .string()
          .trim()
          .refine(
            (val) => /^(\+?855|0)[1-9]\d{7,8}$/.test(val.replace(/[\s\-().]+/g, "")),
            t("phoneError")
          ),
        province: z.string().trim().min(2, t("provinceError")).max(100),
        city: z.string().trim().min(2, t("cityError")).max(100),
        district: z.string().trim().min(2, t("districtError")).max(100),
        commune: z.string().trim().max(100),
        street: z.string().trim().min(1, t("streetError")).max(180),
        houseNumber: z.string().trim().max(60),
        additionalInfo: z.string().trim().max(255),
        isDefault: z.boolean(),
      }),
    [t]
  );

  const {
    register,
    handleSubmit,
    formState: { errors, isSubmitting },
  } = useForm<AddressFormValues>({
    resolver: zodResolver(addressSchema),
    defaultValues: initial ?? emptyAddress,
  });

  const labelNames = {
    Home: t("labelHome"),
    Work: t("labelWork"),
    Other: t("labelOther"),
  };

  const field = (
    name: keyof AddressFormValues,
    label: string,
    props: React.InputHTMLAttributes<HTMLInputElement> = {}
  ) => (
    <label className="block">
      <span className="text-sm font-semibold">{label}</span>
      <input
        {...register(name)}
        {...props}
        aria-invalid={Boolean(errors[name])}
        className="mt-1 h-11 w-full rounded-xl border border-border bg-card px-3 text-sm outline-none focus:border-primary aria-[invalid=true]:border-error"
      />
      {errors[name] && (
        <span className="mt-1 block text-xs text-error">{String(errors[name]?.message)}</span>
      )}
    </label>
  );

  return (
    <form onSubmit={handleSubmit(onSubmit)} noValidate className="space-y-4">
      <fieldset>
        <legend className="text-sm font-semibold">{t("addressLabelField")}</legend>
        <div className="mt-2 flex gap-2">
          {(["Home", "Work", "Other"] as const).map((label) => (
            <label key={label} className="cursor-pointer">
              <input type="radio" value={label} {...register("label")} className="peer sr-only" />
              <span className="inline-flex h-10 items-center rounded-full border border-border px-4 text-sm font-semibold peer-checked:border-primary peer-checked:bg-primary peer-checked:text-white peer-focus-visible:ring-2 peer-focus-visible:ring-primary/40">
                {labelNames[label]}
              </span>
            </label>
          ))}
        </div>
      </fieldset>
      <div className="grid gap-4 sm:grid-cols-2">
        {field("recipientName", t("recipientName"), { autoComplete: "name" })}
        {field("phone", t("phoneLabel"), {
          autoComplete: "tel",
          inputMode: "tel",
          placeholder: t("phoneHint"),
        })}
        {field("houseNumber", t("houseNumber"), { placeholder: "e.g. 41B" })}
        {field("street", t("street"), { autoComplete: "address-line1", placeholder: "e.g. St. 41" })}
        {field("commune", t("commune"))}
        {field("district", t("district"))}
        {field("city", t("city"))}
        {field("province", t("province"))}
      </div>
      <label className="block">
        <span className="text-sm font-semibold">{t("additionalInfo")}</span>
        <textarea
          {...register("additionalInfo")}
          rows={2}
          placeholder={t("additionalInfoPlaceholder")}
          className="mt-1 w-full rounded-xl border border-border bg-card p-3 text-sm outline-none focus:border-primary"
        />
      </label>
      <label className="flex items-center gap-3 text-sm">
        <input
          type="checkbox"
          {...register("isDefault")}
          className="h-5 w-5 rounded accent-[var(--primary)]"
        />
        {t("setAsDefaultCheckbox")}
      </label>

      {errorMessage && (
        <p className="rounded-xl bg-red-50 p-3 text-sm text-error" role="alert">
          {errorMessage}
        </p>
      )}

      <div className="flex gap-2">
        {onCancel && (
          <button
            type="button"
            onClick={onCancel}
            className="h-12 flex-1 rounded-full border border-border font-semibold hover:border-primary"
          >
            {t("cancel")}
          </button>
        )}
        <button
          type="submit"
          disabled={isSubmitting}
          className="h-12 flex-1 rounded-full bg-primary font-semibold text-white hover:bg-primary-dark disabled:opacity-60"
        >
          {isSubmitting ? t("savingAddressBtn") : submitLabel ?? t("saveAddressBtn")}
        </button>
      </div>
    </form>
  );
}
