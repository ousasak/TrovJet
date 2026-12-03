"use client";

import { QueryClient, QueryClientProvider, useQuery } from "@tanstack/react-query";
import { createContext, useCallback, useContext, useEffect, useState, type ReactNode } from "react";
import { clearCustomerSession, customerAuthStore, fetchCurrentCustomer, useCustomerSession } from "@/services/auth";
import { fetchBootstrap } from "@/services/catalog";
import { appConfig } from "@/lib/config";
import type { AuthUser, Category, StorefrontBootstrap } from "@/types";

type AuthStatus = "loading" | "authenticated" | "unauthenticated";

type CustomerAuthContextValue = {
  status: AuthStatus;
  user: AuthUser | null;
  refreshAuth: () => Promise<void>;
};

const CustomerAuthContext = createContext<CustomerAuthContextValue>({
  status: "loading",
  user: null,
  refreshAuth: async () => {},
});

type StorefrontContextValue = {
  bootstrap: StorefrontBootstrap | null;
  isLoading: boolean;
  error: string | null;
  exchangeRate: number;
  refetch: () => void;
  findCategory: (slug: string) => Category | undefined;
};

const StorefrontContext = createContext<StorefrontContextValue>({
  bootstrap: null,
  isLoading: true,
  error: null,
  exchangeRate: appConfig.khrPerUsd,
  refetch: () => {},
  findCategory: () => undefined,
});

function AuthHydrator({ children }: { children: ReactNode }) {
  const session = useCustomerSession();
  const hasSession = Boolean(session.authenticated);

  useEffect(() => {
    // Strip any legacy client-stored bearer token immediately.
    const current = customerAuthStore.get() as unknown as {
      token?: unknown;
      authenticated?: boolean;
      user?: AuthUser | null;
    };
    if ("token" in current) {
      customerAuthStore.set({
        authenticated: Boolean(current.authenticated),
        user: current.user ?? null,
      });
    }
  }, []);

  const meQuery = useQuery({
    queryKey: ["customer-auth-me", session.authenticated],
    queryFn: async () => {
      try {
        return await fetchCurrentCustomer();
      } catch (err) {
        clearCustomerSession();
        throw err;
      }
    },
    enabled: hasSession,
    staleTime: 60_000,
    retry: false,
  });

  const verifiedUser = meQuery.data ?? null;
  const status: AuthStatus = !hasSession
    ? "unauthenticated"
    : meQuery.isPending
      ? "loading"
      : verifiedUser
        ? "authenticated"
        : "unauthenticated";

  const refreshAuth = useCallback(async () => {
    if (hasSession) {
      await meQuery.refetch();
    }
  }, [hasSession, meQuery]);

  return (
    <CustomerAuthContext.Provider
      value={{
        status,
        user: status === "authenticated" ? (session.user ?? verifiedUser) : null,
        refreshAuth,
      }}
    >
      {children}
    </CustomerAuthContext.Provider>
  );
}

function BootstrapProvider({ children }: { children: ReactNode }) {
  const query = useQuery({
    queryKey: ["storefront-bootstrap"],
    queryFn: () => fetchBootstrap(),
    staleTime: 60_000,
    retry: 1,
  });

  const bootstrap = query.data?.data ?? null;
  const exchangeRate = bootstrap?.exchangeRate?.rate ?? appConfig.khrPerUsd;

  const findCategory = useCallback(
    (slug: string): Category | undefined => {
      if (!bootstrap) return undefined;
      return [...bootstrap.cuisines, ...bootstrap.shopTypes].find((cat) => cat.slug === slug);
    },
    [bootstrap]
  );

  return (
    <StorefrontContext.Provider
      value={{
        bootstrap,
        isLoading: query.isLoading,
        error: query.error instanceof Error ? query.error.message : null,
        exchangeRate,
        refetch: () => {
          void query.refetch();
        },
        findCategory,
      }}
    >
      {children}
    </StorefrontContext.Provider>
  );
}

export function Providers({ children }: { children: ReactNode }) {
  const [queryClient] = useState(
    () =>
      new QueryClient({
        defaultOptions: {
          queries: {
            staleTime: 20_000,
            retry: 1,
            refetchOnWindowFocus: false,
          },
        },
      })
  );

  return (
    <QueryClientProvider client={queryClient}>
      <AuthHydrator>
        <BootstrapProvider>{children}</BootstrapProvider>
      </AuthHydrator>
    </QueryClientProvider>
  );
}

export function useCustomerAuth() {
  return useContext(CustomerAuthContext);
}

export function useStorefrontBootstrap() {
  return useContext(StorefrontContext);
}

export function useExchangeRate() {
  return useContext(StorefrontContext).exchangeRate;
}
