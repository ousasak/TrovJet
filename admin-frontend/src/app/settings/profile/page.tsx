"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { KeyRound, Save, UserCheck } from "lucide-react";
import { useState, type FormEvent } from "react";
import { AdminShell } from "@/components/layout/app-shell";
import { useLanguage } from "@/components/providers/language-provider";
import { FormField } from "@/components/shared/form-field";
import { NoticeAlert } from "@/components/shared/notice-alert";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { ErrorState, LoadingSkeleton, StatusBadge } from "@/components/ui/state-views";
import { userRoleLabelKey } from "@/lib/labels";
import { formatDateTime } from "@/lib/utils";
import { authService } from "@/services/auth";
import { setAuthUser, useAuthSession } from "@/stores/auth-store";
import type { AuthUser } from "@/types";

function ProfileForms({ user }: { user: AuthUser }) {
  const { t, locale } = useLanguage();
  const queryClient = useQueryClient();

  const [name, setName] = useState(user.name);
  const [email, setEmail] = useState(user.email);
  const [phone, setPhone] = useState(user.phone ?? "");
  const [profileMsg, setProfileMsg] = useState<string | null>(null);
  const [profileErr, setProfileErr] = useState<string | null>(null);

  const [currentPassword, setCurrentPassword] = useState("");
  const [newPassword, setNewPassword] = useState("");
  const [confirmPassword, setConfirmPassword] = useState("");
  const [pwMsg, setPwMsg] = useState<string | null>(null);
  const [pwErr, setPwErr] = useState<string | null>(null);

  const profileMutation = useMutation({
    mutationFn: async () => {
      const res = await authService.updateProfile({
        name: name.trim(),
        email: email.trim(),
        phone: phone.trim() ? phone.trim() : null,
      });
      return res.data;
    },
    onSuccess: async (updated) => {
      setAuthUser(updated);
      setProfileErr(null);
      setProfileMsg(t("common.savedSuccess"));
      await queryClient.invalidateQueries({ queryKey: ["auth-me"] });
    },
    onError: (err) => {
      setProfileMsg(null);
      setProfileErr(err instanceof Error ? err.message : t("common.errorTitle"));
    },
  });

  const passwordMutation = useMutation({
    mutationFn: async () =>
      authService.changePassword({
        current_password: currentPassword,
        password: newPassword,
        password_confirmation: confirmPassword,
      }),
    onSuccess: () => {
      setCurrentPassword("");
      setNewPassword("");
      setConfirmPassword("");
      setPwErr(null);
      setPwMsg(t("auth.passwordChanged"));
    },
    onError: (err) => {
      setPwMsg(null);
      setPwErr(err instanceof Error ? err.message : t("common.errorTitle"));
    },
  });

  function handleProfileSubmit(event: FormEvent) {
    event.preventDefault();
    setProfileMsg(null);
    setProfileErr(null);
    profileMutation.mutate();
  }

  function handlePasswordSubmit(event: FormEvent) {
    event.preventDefault();
    setPwMsg(null);
    setPwErr(null);
    passwordMutation.mutate();
  }

  return (
    <div className="grid gap-4 lg:grid-cols-2">
      <section className="rounded-[var(--radius)] border border-border bg-card p-4">
        <div className="mb-4 flex items-center justify-between gap-2">
          <div className="flex items-center gap-2">
            <UserCheck className="h-4 w-4 text-primary" aria-hidden />
            <h2 className="font-[family-name:var(--font-display)] text-base font-bold text-foreground">
              {t("auth.profileSectionInfo")}
            </h2>
          </div>
          <StatusBadge value="approved" label={t(userRoleLabelKey(user.role))} />
        </div>

        <form onSubmit={handleProfileSubmit} className="space-y-3">
          <NoticeAlert variant="success" message={profileMsg} />
          <NoticeAlert variant="destructive" message={profileErr} />

          <FormField label={t("auth.name")}>
            <Input
              required
              minLength={2}
              value={name}
              onChange={(e) => setName(e.target.value)}
            />
          </FormField>

          <FormField label={t("auth.email")}>
            <Input
              required
              type="email"
              value={email}
              onChange={(e) => setEmail(e.target.value)}
            />
          </FormField>

          <FormField label={t("auth.phone")}>
            <Input
              type="tel"
              value={phone}
              onChange={(e) => setPhone(e.target.value)}
            />
          </FormField>

          <div className="flex items-center justify-between gap-3 pt-1">
            <p className="text-xs text-muted">
              {t("common.createdAt")}: {formatDateTime(user.createdAt, locale)}
            </p>
            <Button type="submit" disabled={profileMutation.isPending}>
              <Save className="h-3.5 w-3.5" aria-hidden />
              {profileMutation.isPending ? t("common.saving") : t("common.save")}
            </Button>
          </div>
        </form>
      </section>

      <section className="rounded-[var(--radius)] border border-border bg-card p-4">
        <div className="mb-4 flex items-center gap-2">
          <KeyRound className="h-4 w-4 text-primary" aria-hidden />
          <h2 className="font-[family-name:var(--font-display)] text-base font-bold text-foreground">
            {t("auth.profileSectionPassword")}
          </h2>
        </div>

        <form onSubmit={handlePasswordSubmit} className="space-y-3">
          <NoticeAlert variant="success" message={pwMsg} />
          <NoticeAlert variant="destructive" message={pwErr} />

          <FormField label={t("auth.currentPassword")}>
            <Input
              required
              type="password"
              autoComplete="current-password"
              value={currentPassword}
              onChange={(e) => setCurrentPassword(e.target.value)}
            />
          </FormField>

          <FormField label={t("auth.newPassword")}>
            <Input
              required
              minLength={8}
              type="password"
              autoComplete="new-password"
              value={newPassword}
              onChange={(e) => setNewPassword(e.target.value)}
            />
          </FormField>

          <FormField label={t("auth.confirmPassword")}>
            <Input
              required
              minLength={8}
              type="password"
              autoComplete="new-password"
              value={confirmPassword}
              onChange={(e) => setConfirmPassword(e.target.value)}
            />
          </FormField>

          <div className="flex justify-end pt-1">
            <Button type="submit" disabled={passwordMutation.isPending}>
              <KeyRound className="h-3.5 w-3.5" aria-hidden />
              {passwordMutation.isPending ? t("common.saving") : t("auth.updatePassword")}
            </Button>
          </div>
        </form>
      </section>
    </div>
  );
}

export default function ProfilePage() {
  const { t } = useLanguage();
  const session = useAuthSession();

  const meQuery = useQuery({
    queryKey: ["auth-me", session.authenticated],
    queryFn: async () => {
      const res = await authService.me();
      setAuthUser(res.data);
      return res.data;
    },
    enabled: Boolean(session.authenticated),
  });

  const user = meQuery.data ?? session.user;

  return (
    <AdminShell title={t("auth.profileTitle")} subtitle={t("auth.profileSubtitle")}>
      {meQuery.isLoading && !user ? (
        <LoadingSkeleton rows={4} />
      ) : meQuery.isError && !user ? (
        <ErrorState
          message={meQuery.error instanceof Error ? meQuery.error.message : null}
          onRetry={() => void meQuery.refetch()}
        />
      ) : user ? (
        <ProfileForms key={user.id} user={user} />
      ) : null}
    </AdminShell>
  );
}
