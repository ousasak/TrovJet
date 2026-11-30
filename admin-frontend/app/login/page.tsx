"use client";

import { zodResolver } from "@hookform/resolvers/zod";
import { useQuery } from "@tanstack/react-query";
import { Eye, EyeOff, Lock, Store } from "lucide-react";
import { useRouter } from "next/navigation";
import { useEffect, useState } from "react";
import { useForm } from "react-hook-form";
import { z } from "zod";
import { Logo } from "@/components/brand/logo";
import { Button } from "@/components/ui/button";
import { api, ApiClientError } from "@/lib/api";
import { clearAuthSession, setAuthSession, useAuthSession } from "@/lib/auth";
import { LanguageSwitcher, useLanguage } from "@/lib/i18n";
import { useHydrated } from "@/lib/store";
import type { AdminShop, LoginPayload } from "@/types";

const loginSchema = z.object({
  email: z.string().trim().email(),
  password: z.string().min(1),
});

type LoginFormValues = z.infer<typeof loginSchema>;

export default function AdminLoginPage() {
  const router = useRouter();
  const hydrated = useHydrated();
  const session = useAuthSession();
  const { t } = useLanguage();
  const [showPassword, setShowPassword] = useState(false);
  const [submitError, setSubmitError] = useState<string | null>(null);

  const shopQuery = useQuery({
    queryKey: ["public-shop-branding"],
    queryFn: async () => {
      const res = await api.get<AdminShop>("/shop", { skipAuthRedirect: true });
      return res.data;
    },
    retry: 0,
  });

  const {
    register,
    handleSubmit,
    formState: { errors, isSubmitting },
  } = useForm<LoginFormValues>({
    resolver: zodResolver(loginSchema),
    defaultValues: {
      email: "",
      password: "",
    },
  });

  useEffect(() => {
    if (!hydrated || !session.token || !session.user) return;
    if (session.user.role === "admin") {
      router.replace("/");
    } else if (
      session.user.role === "restaurant_owner" ||
      session.user.role === "restaurant_staff"
    ) {
      router.replace("/pos");
    }
  }, [hydrated, session.token, session.user, router]);

  async function onSubmit(values: LoginFormValues) {
    setSubmitError(null);
    try {
      const response = await api.post<LoginPayload>(
        "/auth/login",
        {
          email: values.email,
          password: values.password,
          device_name: "store-console",
        },
        { skipAuthRedirect: true }
      );

      const { user, token } = response.data;
      if (
        user.role !== "admin" &&
        user.role !== "restaurant_owner" &&
        user.role !== "restaurant_staff"
      ) {
        clearAuthSession();
        setSubmitError(t("auth.adminRequired"));
        return;
      }

      setAuthSession(token, user);
      router.replace(user.role === "admin" ? "/" : "/pos");
    } catch (err) {
      if (err instanceof ApiClientError && err.status === 401) {
        setSubmitError(t("auth.invalidCredentials"));
      } else if (err instanceof Error) {
        setSubmitError(err.message);
      } else {
        setSubmitError(t("common.errorTitle"));
      }
    }
  }

  return (
    <main className="flex min-h-screen flex-col bg-background">
      <header className="border-b border-border bg-card">
        <div className="mx-auto flex max-w-5xl items-center justify-between px-4 py-3 sm:px-6">
          <div className="flex items-center gap-3">
            <Logo
              href="/login"
              size="sm"
              shopName={shopQuery.data?.name}
              logoUrl={shopQuery.data?.logoUrl}
            />
            <span className="hidden rounded-full bg-primary-soft px-2.5 py-0.5 text-xs font-semibold text-primary sm:inline-flex">
              {t("brand.console")}
            </span>
          </div>
          <LanguageSwitcher />
        </div>
      </header>

      <div className="flex flex-1 items-center justify-center px-4 py-12">
        <div className="w-full max-w-md rounded-2xl border border-border bg-card p-6 shadow-sm sm:p-8">
          <div className="mb-6 flex items-center gap-3">
            <div className="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-primary-soft text-primary">
              <Store className="h-6 w-6" aria-hidden />
            </div>
            <div>
              <h1 className="font-[family-name:var(--font-display)] text-xl font-bold text-foreground">
                {t("auth.title")}
              </h1>
              <p className="text-xs text-muted">
                {shopQuery.data?.name ?? t("brand.tagline")}
              </p>
            </div>
          </div>

          <p className="mb-6 text-sm leading-relaxed text-muted">{t("auth.subtitle")}</p>

          <form noValidate onSubmit={handleSubmit(onSubmit)} className="space-y-4">
            <label className="block">
              <span className="text-sm font-semibold text-foreground">{t("auth.email")}</span>
              <input
                type="email"
                autoComplete="email"
                placeholder={t("auth.emailPlaceholder")}
                aria-invalid={Boolean(errors.email)}
                {...register("email")}
                className="mt-1.5 h-11 w-full rounded-xl border border-border bg-background px-3.5 text-sm text-foreground outline-none transition-colors focus:border-primary focus:bg-card aria-[invalid=true]:border-error"
              />
              {errors.email && (
                <span className="mt-1 block text-xs text-error">{t("auth.emailRequired")}</span>
              )}
            </label>

            <div className="relative">
              <label className="block">
                <span className="text-sm font-semibold text-foreground">{t("auth.password")}</span>
                <input
                  type={showPassword ? "text" : "password"}
                  autoComplete="current-password"
                  placeholder={t("auth.passwordPlaceholder")}
                  aria-invalid={Boolean(errors.password)}
                  {...register("password")}
                  className="mt-1.5 h-11 w-full rounded-xl border border-border bg-background pl-3.5 pr-11 text-sm text-foreground outline-none transition-colors focus:border-primary focus:bg-card aria-[invalid=true]:border-error"
                />
                {errors.password && (
                  <span className="mt-1 block text-xs text-error">
                    {t("auth.passwordRequired")}
                  </span>
                )}
              </label>
              <button
                type="button"
                onClick={() => setShowPassword((prev) => !prev)}
                aria-label={showPassword ? t("auth.hidePassword") : t("auth.showPassword")}
                className="absolute right-1.5 top-[30px] grid h-9 w-9 place-items-center rounded-lg text-muted hover:text-primary"
              >
                {showPassword ? (
                  <EyeOff className="h-4 w-4" aria-hidden />
                ) : (
                  <Eye className="h-4 w-4" aria-hidden />
                )}
              </button>
            </div>

            {submitError && (
              <div
                role="alert"
                className="rounded-xl border border-error/25 bg-error/10 px-3.5 py-2.5 text-sm font-medium text-error"
              >
                {submitError}
              </div>
            )}

            <Button type="submit" disabled={isSubmitting} className="h-11 w-full">
              <Lock className="h-4 w-4" aria-hidden />
              {isSubmitting ? t("auth.submitting") : t("auth.submit")}
            </Button>
          </form>
        </div>
      </div>
    </main>
  );
}
