"use client";

import { useEffect } from "react";
import { authService } from "@/services/auth";
import { authStore, clearAuthSession, setAuthSession } from "@/stores/auth-store";

export function AuthHydrator() {
  useEffect(() => {
    // Strip any legacy client-stored bearer token from older builds immediately.
    const current = authStore.get() as unknown as {
      token?: unknown;
      authenticated?: boolean;
      user?: unknown;
    };
    if ("token" in current) {
      authStore.set({
        authenticated: Boolean(current.authenticated),
        user: (current.user as ReturnType<typeof authStore.get>["user"]) ?? null,
      });
    }

    let cancelled = false;
    authService
      .me()
      .then((res) => {
        if (!cancelled) setAuthSession(res.data);
      })
      .catch(() => {
        if (!cancelled) clearAuthSession();
      });

    return () => {
      cancelled = true;
    };
  }, []);

  return null;
}
