"use client";

import { createPersistentStore } from "@/lib/store";

export type AdminTheme = "light" | "dark";

export const ADMIN_THEME_STORAGE_KEY = "trovjet_admin_theme";
export const SIDEBAR_COLLAPSED_STORAGE_KEY = "trovjet_admin_sidebar_collapsed";

export const themeStore = createPersistentStore<AdminTheme>(ADMIN_THEME_STORAGE_KEY, "light");
export const sidebarCollapsedStore = createPersistentStore<boolean>(
  SIDEBAR_COLLAPSED_STORAGE_KEY,
  false
);

export function applyThemeToDom(theme: AdminTheme) {
  if (typeof document === "undefined") return;
  const root = document.documentElement;
  root.classList.toggle("dark", theme === "dark");
  root.style.colorScheme = theme;
}
