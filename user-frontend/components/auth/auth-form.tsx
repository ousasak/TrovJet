"use client";

import { zodResolver } from "@hookform/resolvers/zod";
import { useQueryClient } from "@tanstack/react-query";
import { AlertCircle, Eye, EyeOff } from "lucide-react";
import Link from "next/link";
import { useRouter, useSearchParams } from "next/navigation";
import { useMemo, useState } from "react";
import { useForm } from "react-hook-form";
import { z } from "zod";
import { ApiClientError } from "@/lib/api";
import { getCustomerToken, loginCustomer, registerCustomer } from "@/lib/auth";
import { useT } from "@/lib/i18n";
import { sanitizeRedirectPath } from "@/lib/utils";

type Mode = "login" | "register";

type AuthFormValues = {
  identifier?: string;
  name?: string;
  email?: string;
  phone?: string;
  password: string;
  confirmPassword?: string;
  terms?: boolean;
};

export function AuthForm({ mode }: { mode: Mode }) {
  const t = useT();
  const router = useRouter();
  const searchParams = useSearchParams();
  const queryClient = useQueryClient();
  const redirectTarget = sanitizeRedirectPath(searchParams.get("redirect"), "/");

  const [showPassword, setShowPassword] = useState(false);
  const [formError, setFormError] = useState<string | null>(null);

  const schema = useMemo(() => {
    if (mode === "login") {
      return z.object({
        identifier: z.string().trim().min(3, t("identifierError")),
        password: z.string().min(8, t("passwordError")),
      });
    }

    return z
      .object({
        name: z.string().trim().min(2, t("fullNameError")).max(120),
        email: z.string().trim().email(t("emailError")),
        phone: z
          .string()
          .trim()
          .refine(
            (val) => val === "" || /^(\+?855|0)[1-9]\d{7,8}$/.test(val.replace(/[\s\-().]+/g, "")),
            t("phoneError")
          )
          .optional(),
        password: z.string().min(8, t("passwordError")),
        confirmPassword: z.string(),
        terms: z.boolean().refine((value) => value, t("termsError")),
      })
      .refine((values) => values.password === values.confirmPassword, {
        path: ["confirmPassword"],
        message: t("passwordsMismatch"),
      });
  }, [mode, t]);

  const {
    register,
    handleSubmit,
    setError,
    formState: { errors, isSubmitting },
  } = useForm<AuthFormValues>({
    resolver: zodResolver(schema) as never,
    defaultValues: { terms: false, phone: "" },
  });

  async function onSubmit(values: AuthFormValues) {
    setFormError(null);
    try {
      const authenticatedUser =
        mode === "login"
          ? await loginCustomer({
              identifier: values.identifier ?? "",
              password: values.password,
            })
          : await registerCustomer({
              name: values.name ?? "",
              email: values.email ?? "",
              phone: values.phone ?? "",
              password: values.password,
              passwordConfirmation: values.confirmPassword ?? "",
            });

      queryClient.setQueryData(["customer-auth-me", getCustomerToken()], authenticatedUser);
      await queryClient.invalidateQueries({ queryKey: ["customer-addresses"] });
      await queryClient.invalidateQueries({ queryKey: ["customer-orders"] });
      router.push(redirectTarget);
    } catch (error) {
      if (error instanceof ApiClientError) {
        if (error.message === "ROLE_NOT_CUSTOMER") {
          setFormError(t("nonCustomerLoginError"));
          return;
        }
        if (error.errors) {
          for (const [field, messages] of Object.entries(error.errors)) {
            const firstMsg = messages[0];
            if (!firstMsg) continue;
            if (field === "name" || field === "email" || field === "phone" || field === "password") {
              setError(field, { message: firstMsg });
            } else if (field === "identifier") {
              setError("identifier", { message: firstMsg });
            } else {
              setFormError(firstMsg);
            }
          }
          if (!Object.keys(error.errors).some((f) => ["name", "email", "phone", "password", "identifier"].includes(f))) {
            setFormError(error.message);
          }
          return;
        }
        setFormError(error.message);
        return;
      }
      setFormError(t("apiLoadError"));
    }
  }

  const input = (
    name: keyof AuthFormValues,
    label: string,
    props: React.InputHTMLAttributes<HTMLInputElement> = {}
  ) => (
    <label className="block">
      <span className="text-sm font-semibold">{label}</span>
      <input
        {...register(name)}
        {...props}
        aria-invalid={Boolean(errors[name])}
        className="mt-1 h-12 w-full rounded-xl border border-border px-3 text-sm outline-none focus:border-primary aria-[invalid=true]:border-error"
      />
      {errors[name] && (
        <span className="mt-1 block text-xs text-error">{String(errors[name]?.message)}</span>
      )}
    </label>
  );

  const switchQuery = redirectTarget !== "/" ? `?redirect=${encodeURIComponent(redirectTarget)}` : "";

  return (
    <form noValidate onSubmit={handleSubmit(onSubmit)} className="space-y-4">
      {mode === "register" && input("name", t("fullNameLabel"), { autoComplete: "name" })}
      {mode === "login" ? (
        input("identifier", t("identifierLabel"), { autoComplete: "username" })
      ) : (
        <>
          {input("email", t("emailLabel"), { type: "email", autoComplete: "email" })}
          {input("phone", t("phoneLabel"), {
            type: "tel",
            autoComplete: "tel",
            placeholder: t("phoneHint"),
          })}
        </>
      )}

      <div className="relative">
        {input("password", t("passwordLabel"), {
          type: showPassword ? "text" : "password",
          autoComplete: mode === "login" ? "current-password" : "new-password",
        })}
        <button
          type="button"
          onClick={() => setShowPassword((value) => !value)}
          aria-label={showPassword ? t("hidePassword") : t("showPassword")}
          className="absolute right-2 top-7 grid h-10 w-10 place-items-center rounded-full text-muted hover:text-primary"
        >
          {showPassword ? (
            <EyeOff className="h-4 w-4" aria-hidden />
          ) : (
            <Eye className="h-4 w-4" aria-hidden />
          )}
        </button>
      </div>

      {mode === "register" && (
        <>
          {input("confirmPassword", t("confirmPasswordLabel"), {
            type: showPassword ? "text" : "password",
            autoComplete: "new-password",
          })}
          <label className="flex items-start gap-3 text-sm">
            <input
              type="checkbox"
              {...register("terms")}
              className="mt-0.5 h-5 w-5 rounded accent-[var(--primary)]"
            />
            <span>
              {t("agreeTermsPrefix")}{" "}
              <Link href="/info/terms" className="font-semibold text-primary hover:underline">
                {t("terms")}
              </Link>{" "}
              {t("andWord")}{" "}
              <Link href="/info/privacy" className="font-semibold text-primary hover:underline">
                {t("privacy")}
              </Link>
            </span>
          </label>
          {errors.terms && (
            <span className="block text-xs text-error">{String(errors.terms.message)}</span>
          )}
        </>
      )}

      {formError && (
        <p className="flex items-start gap-2 rounded-xl bg-red-50 p-3 text-sm text-error" role="alert">
          <AlertCircle className="mt-0.5 h-4 w-4 shrink-0" aria-hidden />
          <span>{formError}</span>
        </p>
      )}

      <button
        type="submit"
        disabled={isSubmitting}
        className="h-12 w-full rounded-full bg-primary font-semibold text-white hover:bg-primary-dark disabled:opacity-60"
      >
        {isSubmitting
          ? mode === "login"
            ? t("loggingInBtn")
            : t("creatingAccountBtn")
          : mode === "login"
            ? t("login")
            : t("createAccountBtn")}
      </button>

      <p className="text-center text-sm text-muted">
        {mode === "login" ? t("newToTrovJet") : t("alreadyHaveAccount")}{" "}
        <Link
          href={`${mode === "login" ? "/register" : "/login"}${switchQuery}`}
          className="font-semibold text-primary hover:underline"
        >
          {mode === "login" ? t("signup") : t("login")}
        </Link>
      </p>
    </form>
  );
}
