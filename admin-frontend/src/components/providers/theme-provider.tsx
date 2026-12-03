"use client";

import { useEffect, type ReactNode } from "react";
import { useHydrated, useStore } from "@/lib/store";
import { applyThemeToDom, themeStore, type AdminTheme } from "@/stores/theme-store";

export function ThemeProvider({ children }: { children: ReactNode }) {
  const theme = useStore(themeStore);

  useEffect(() => {
    applyThemeToDom(theme);
  }, [theme]);

  return <>{children}</>;
}

export function useTheme() {
  const hydrated = useHydrated();
  const theme = useStore(themeStore);
  const resolvedTheme: AdminTheme = hydrated ? theme : "light";

  return {
    theme: resolvedTheme,
    setTheme: (next: AdminTheme) => {
      themeStore.set(next);
      applyThemeToDom(next);
    },
    toggleTheme: () => {
      const next: AdminTheme = themeStore.get() === "dark" ? "light" : "dark";
      themeStore.set(next);
      applyThemeToDom(next);
    },
  };
}
