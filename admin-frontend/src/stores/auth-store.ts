"use client";

import { createPersistentStore, useStore } from "@/lib/store";
import type { AuthUser } from "@/types";

export type AuthSession = {
  authenticated: boolean;
  user: AuthUser | null;
};

const EMPTY_SESSION: AuthSession = {
  authenticated: false,
  user: null,
};

export const authStore = createPersistentStore<AuthSession>(
  "trovjet_admin_session",
  EMPTY_SESSION
);

export function setAuthSession(user: AuthUser): void {
  authStore.set({ authenticated: true, user });
}

export function setAuthUser(user: AuthUser): void {
  authStore.set((previous) => ({
    authenticated: previous.authenticated || Boolean(user),
    user,
  }));
}

export function clearAuthSession(): void {
  authStore.set(EMPTY_SESSION);
}

export function useAuthSession(): AuthSession {
  return useStore(authStore);
}
