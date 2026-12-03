"use client";

import { createPersistentStore, useStore } from "@/lib/store";
import type { AuthUser } from "@/types";

export const CUSTOMER_SESSION_KEY = "trovjet_customer_session";

export type CustomerSession = {
  authenticated: boolean;
  user: AuthUser | null;
};

const EMPTY_SESSION: CustomerSession = {
  authenticated: false,
  user: null,
};

export const customerAuthStore = createPersistentStore<CustomerSession>(
  CUSTOMER_SESSION_KEY,
  EMPTY_SESSION
);

export function setCustomerSession(user: AuthUser): void {
  customerAuthStore.set({ authenticated: true, user });
}

export function setCustomerUser(user: AuthUser): void {
  customerAuthStore.set((previous) => ({
    authenticated: previous.authenticated || Boolean(user),
    user,
  }));
}

export function clearCustomerSession(): void {
  customerAuthStore.set(EMPTY_SESSION);
}

export function useCustomerSession(): CustomerSession {
  return useStore(customerAuthStore);
}
