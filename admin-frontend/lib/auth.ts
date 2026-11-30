"use client";

import { createPersistentStore, useStore } from "@/lib/store";
import type { AuthUser } from "@/types";

export type AuthSession = {
  token: string | null;
  user: AuthUser | null;
};

const EMPTY_SESSION: AuthSession = {
  token: null,
  user: null,
};

export const authStore = createPersistentStore<AuthSession>(
  "trovjet_admin_session",
  EMPTY_SESSION
);

export function getAuthToken(): string | null {
  return authStore.get().token;
}

export function setAuthSession(token: string, user: AuthUser): void {
  authStore.set({ token, user });
}

export function setAuthUser(user: AuthUser): void {
  authStore.set((previous) => ({
    ...previous,
    user,
  }));
}

export function clearAuthSession(): void {
  authStore.set(EMPTY_SESSION);
}

export function useAuthSession(): AuthSession {
  return useStore(authStore);
}
