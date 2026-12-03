"use client";

import { zodResolver } from "@hookform/resolvers/zod";
import { AlertCircle, CheckCircle2, Info, KeyRound } from "lucide-react";
import { useEffect, useMemo, useState } from "react";
import { useForm } from "react-hook-form";
import { z } from "zod";
import { AuthRequiredCard } from "@/components/auth/auth-required-card";
import { useCustomerAuth } from "@/components/providers/providers";
import { ApiClientError } from "@/services/client";
import { changeCustomerPassword, updateCustomerProfile } from "@/services/auth";
import { useLocale, useT } from "@/hooks";
import { formatDateTimeInCambodia } from "@/lib/utils";

type ProfileValues = {
  name: string;
  email: string;
  phone: string;
};

type PasswordValues = {
  currentPassword: string;
  password: string;
  passwordConfirmation: string;
};

export function ProfileForm() {
  const t = useT();
  const locale = useLocale();
  const { status, user, refreshAuth } = useCustomerAuth();
  const [saved, setSaved] = useState(false);
  const [apiError, setApiError] = useState<string | null>(null);
  const [passwordSaved, setPasswordSaved] = useState(false);
  const [passwordApiError, setPasswordApiError] = useState<string | null>(null);

  const profileSchema = useMemo(
    () =>
      z.object({
        name: z.string().trim().min(2, t("fullNameError")).max(120),
        email: z.string().trim().email(t("emailError")),
        phone: z
          .string()
          .trim()
          .refine(
            (val) => val === "" || /^(\+?855|0)[1-9]\d{7,8}$/.test(val.replace(/[\s\-().]+/g, "")),
            t("phoneError")
          ),
      }),
    [t]
  );

  const passwordSchema = useMemo(
    () =>
      z
        .object({
          currentPassword: z.string().min(1, t("currentPasswordError")),
          password: z.string().min(8, t("passwordError")),
          passwordConfirmation: z.string(),
        })
        .refine((values) => values.password === values.passwordConfirmation, {
          path: ["passwordConfirmation"],
          message: t("passwordsMismatch"),
        }),
    [t]
  );

  const {
    register,
    handleSubmit,
    reset,
    setError,
    formState: { errors, isSubmitting },
  } = useForm<ProfileValues>({
    resolver: zodResolver(profileSchema),
    defaultValues: {
      name: user?.name ?? "",
      email: user?.email ?? "",
      phone: user?.phone ?? "",
    },
  });

  const passwordForm = useForm<PasswordValues>({
    resolver: zodResolver(passwordSchema),
    defaultValues: { currentPassword: "", password: "", passwordConfirmation: "" },
  });

  useEffect(() => {
    if (user) {
      reset({
        name: user.name ?? "",
        email: user.email ?? "",
        phone: user.phone ?? "",
      });
    }
  }, [user, reset]);

  if (status === "loading") {
    return (
      <div className="space-y-4">
        <div className="h-64 animate-pulse rounded-3xl bg-border/60" />
        <p className="text-sm text-muted">{t("loadingData")}</p>
      </div>
    );
  }

  if (status !== "authenticated" || !user) {
    return <AuthRequiredCard redirectPath="/profile" descriptionKey="authRequiredAccountText" />;
  }

  async function onSubmitProfile(values: ProfileValues) {
    setSaved(false);
    setApiError(null);
    try {
      await updateCustomerProfile({
        name: values.name,
        email: values.email,
        phone: values.phone || null,
      });
      await refreshAuth();
      setSaved(true);
    } catch (error) {
      if (error instanceof ApiClientError) {
        if (error.errors) {
          for (const [field, messages] of Object.entries(error.errors)) {
            const firstMsg = messages[0];
            if (!firstMsg) continue;
            if (field === "name" || field === "email" || field === "phone") {
              setError(field, { message: firstMsg });
            } else {
              setApiError(firstMsg);
            }
          }
        } else {
          setApiError(error.message);
        }
        return;
      }
      setApiError(t("apiLoadError"));
    }
  }

  async function onSubmitPassword(values: PasswordValues) {
    setPasswordSaved(false);
    setPasswordApiError(null);
    try {
      await changeCustomerPassword({
        currentPassword: values.currentPassword,
        password: values.password,
        passwordConfirmation: values.passwordConfirmation,
      });
      passwordForm.reset();
      setPasswordSaved(true);
    } catch (error) {
      if (error instanceof ApiClientError) {
        if (error.errors?.current_password?.[0]) {
          passwordForm.setError("currentPassword", { message: error.errors.current_password[0] });
          return;
        }
        if (error.errors?.password?.[0]) {
          passwordForm.setError("password", { message: error.errors.password[0] });
          return;
        }
        setPasswordApiError(error.message);
        return;
      }
      setPasswordApiError(t("apiLoadError"));
    }
  }

  const initialLetter = (user.name?.trim()[0] ?? "T").toUpperCase();

  return (
    <div className="space-y-6">
      <form
        noValidate
        onSubmit={handleSubmit(onSubmitProfile)}
        className="space-y-4 rounded-3xl border border-border bg-card p-5 sm:p-6"
      >
        <div className="flex flex-wrap items-center gap-4">
          <span
            className="grid h-16 w-16 shrink-0 place-items-center rounded-full bg-primary text-2xl font-bold text-white"
            aria-hidden
          >
            {initialLetter}
          </span>
          <div className="min-w-0 flex-1">
            <h2 className="font-display text-lg font-bold">{t("profileHeading")}</h2>
            <p className="text-sm text-muted">{t("profileSubtitle")}</p>
            {user.createdAt && (
              <p className="mt-1 text-xs text-muted">
                {t("memberSince")}: {formatDateTimeInCambodia(user.createdAt, locale)}
              </p>
            )}
          </div>
        </div>

        <p className="flex items-center gap-2 rounded-xl bg-background px-3 py-2 text-xs text-muted">
          <Info className="h-4 w-4 shrink-0 text-primary" aria-hidden />
          {t("profilePhotoNotice")}
        </p>

        <label className="block">
          <span className="text-sm font-semibold">{t("fullNameLabel")}</span>
          <input
            type="text"
            autoComplete="name"
            {...register("name", { onChange: () => setSaved(false) })}
            aria-invalid={Boolean(errors.name)}
            className="mt-1 h-11 w-full rounded-xl border border-border px-3 text-sm outline-none focus:border-primary aria-[invalid=true]:border-error"
          />
          {errors.name && <span className="mt-1 block text-xs text-error">{errors.name.message}</span>}
        </label>

        <label className="block">
          <span className="text-sm font-semibold">{t("emailLabel")}</span>
          <input
            type="email"
            autoComplete="email"
            {...register("email", { onChange: () => setSaved(false) })}
            aria-invalid={Boolean(errors.email)}
            className="mt-1 h-11 w-full rounded-xl border border-border px-3 text-sm outline-none focus:border-primary aria-[invalid=true]:border-error"
          />
          {errors.email && <span className="mt-1 block text-xs text-error">{errors.email.message}</span>}
        </label>

        <label className="block">
          <span className="text-sm font-semibold">{t("phoneLabel")}</span>
          <input
            type="tel"
            autoComplete="tel"
            placeholder={t("phoneHint")}
            {...register("phone", { onChange: () => setSaved(false) })}
            aria-invalid={Boolean(errors.phone)}
            className="mt-1 h-11 w-full rounded-xl border border-border px-3 text-sm outline-none focus:border-primary aria-[invalid=true]:border-error"
          />
          {errors.phone && <span className="mt-1 block text-xs text-error">{errors.phone.message}</span>}
        </label>

        {apiError && (
          <p className="flex items-center gap-2 rounded-xl bg-red-50 p-3 text-sm text-error" role="alert">
            <AlertCircle className="h-4 w-4 shrink-0" aria-hidden />
            {apiError}
          </p>
        )}

        <div className="flex flex-wrap items-center gap-3">
          <button
            type="submit"
            disabled={isSubmitting}
            className="h-11 rounded-full bg-primary px-6 font-semibold text-white hover:bg-primary-dark disabled:opacity-60"
          >
            {isSubmitting ? t("savingChanges") : t("saveChanges")}
          </button>
          {saved && (
            <span className="inline-flex items-center gap-1.5 text-sm text-success" role="status">
              <CheckCircle2 className="h-4 w-4" aria-hidden />
              {t("profileSaved")}
            </span>
          )}
        </div>
      </form>

      <form
        noValidate
        onSubmit={passwordForm.handleSubmit(onSubmitPassword)}
        className="space-y-4 rounded-3xl border border-border bg-card p-5 sm:p-6"
      >
        <div className="flex items-center gap-3">
          <KeyRound className="h-5 w-5 text-primary" aria-hidden />
          <div>
            <h2 className="font-display text-lg font-bold">{t("changePasswordTitle")}</h2>
            <p className="text-sm text-muted">{t("changePasswordSubtitle")}</p>
          </div>
        </div>

        <label className="block">
          <span className="text-sm font-semibold">{t("currentPasswordLabel")}</span>
          <input
            type="password"
            autoComplete="current-password"
            {...passwordForm.register("currentPassword", { onChange: () => setPasswordSaved(false) })}
            aria-invalid={Boolean(passwordForm.formState.errors.currentPassword)}
            className="mt-1 h-11 w-full rounded-xl border border-border px-3 text-sm outline-none focus:border-primary aria-[invalid=true]:border-error"
          />
          {passwordForm.formState.errors.currentPassword && (
            <span className="mt-1 block text-xs text-error">
              {passwordForm.formState.errors.currentPassword.message}
            </span>
          )}
        </label>

        <div className="grid gap-4 sm:grid-cols-2">
          <label className="block">
            <span className="text-sm font-semibold">{t("newPasswordLabel")}</span>
            <input
              type="password"
              autoComplete="new-password"
              {...passwordForm.register("password", { onChange: () => setPasswordSaved(false) })}
              aria-invalid={Boolean(passwordForm.formState.errors.password)}
              className="mt-1 h-11 w-full rounded-xl border border-border px-3 text-sm outline-none focus:border-primary aria-[invalid=true]:border-error"
            />
            {passwordForm.formState.errors.password && (
              <span className="mt-1 block text-xs text-error">
                {passwordForm.formState.errors.password.message}
              </span>
            )}
          </label>
          <label className="block">
            <span className="text-sm font-semibold">{t("confirmPasswordLabel")}</span>
            <input
              type="password"
              autoComplete="new-password"
              {...passwordForm.register("passwordConfirmation", { onChange: () => setPasswordSaved(false) })}
              aria-invalid={Boolean(passwordForm.formState.errors.passwordConfirmation)}
              className="mt-1 h-11 w-full rounded-xl border border-border px-3 text-sm outline-none focus:border-primary aria-[invalid=true]:border-error"
            />
            {passwordForm.formState.errors.passwordConfirmation && (
              <span className="mt-1 block text-xs text-error">
                {passwordForm.formState.errors.passwordConfirmation.message}
              </span>
            )}
          </label>
        </div>

        {passwordApiError && (
          <p className="flex items-center gap-2 rounded-xl bg-red-50 p-3 text-sm text-error" role="alert">
            <AlertCircle className="h-4 w-4 shrink-0" aria-hidden />
            {passwordApiError}
          </p>
        )}

        <div className="flex flex-wrap items-center gap-3">
          <button
            type="submit"
            disabled={passwordForm.formState.isSubmitting}
            className="h-11 rounded-full border border-primary px-6 font-semibold text-primary hover:bg-primary-soft disabled:opacity-60"
          >
            {passwordForm.formState.isSubmitting ? t("updatingPasswordBtn") : t("updatePasswordBtn")}
          </button>
          {passwordSaved && (
            <span className="inline-flex items-center gap-1.5 text-sm text-success" role="status">
              <CheckCircle2 className="h-4 w-4" aria-hidden />
              {t("passwordUpdated")}
            </span>
          )}
        </div>
      </form>
    </div>
  );
}
