import { createPersistentStore, useStore } from "@/lib/store";
import type { AuthUser } from "@/types";

export const CUSTOMER_SESSION_KEY = "trovjet_customer_session";

export type CustomerSession = {
  token: string | null;
  user: AuthUser | null;
};

const EMPTY_SESSION: CustomerSession = {
  token: null,
  user: null,
};

export const customerAuthStore = createPersistentStore<CustomerSession>(
  CUSTOMER_SESSION_KEY,
  EMPTY_SESSION
);

export function getCustomerToken(): string | null {
  return customerAuthStore.get().token;
}

export function setCustomerSession(token: string, user: AuthUser): void {
  customerAuthStore.set({ token, user });
}

export function setCustomerUser(user: AuthUser): void {
  customerAuthStore.set((previous) => ({
    ...previous,
    user,
  }));
}

export function clearCustomerSession(): void {
  customerAuthStore.set(EMPTY_SESSION);
}

export function useCustomerSession(): CustomerSession {
  return useStore(customerAuthStore);
}
