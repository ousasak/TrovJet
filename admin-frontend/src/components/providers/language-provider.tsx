"use client";

import {
  createContext,
  useCallback,
  useContext,
  useEffect,
  useMemo,
  type ReactNode,
} from "react";
import {
  DEFAULT_LOCALE,
  LOCALE_STORAGE_KEY,
  translate,
  type Locale,
  type TranslationKey,
} from "@/lib/i18n";
import { createPersistentStore, useHydrated, useStore } from "@/lib/store";

export type { Locale, TranslationKey };

export const languageStore = createPersistentStore<Locale>(LOCALE_STORAGE_KEY, DEFAULT_LOCALE);

type LanguageContextValue = {
  locale: Locale;
  setLocale: (next: Locale) => void;
  t: (key: TranslationKey) => string;
};

const LanguageContext = createContext<LanguageContextValue | null>(null);

export function LanguageProvider({ children }: { children: ReactNode }) {
  const hydrated = useHydrated();
  const storedLocale = useStore(languageStore);
  const locale: Locale = hydrated ? storedLocale : DEFAULT_LOCALE;

  useEffect(() => {
    document.documentElement.lang = locale;
  }, [locale]);

  const setLocale = useCallback((next: Locale) => {
    languageStore.set(next);
  }, []);

  const t = useCallback(
    (key: TranslationKey) => translate(locale, key),
    [locale]
  );

  const value = useMemo<LanguageContextValue>(
    () => ({ locale, setLocale, t }),
    [locale, setLocale, t]
  );

  return <LanguageContext.Provider value={value}>{children}</LanguageContext.Provider>;
}

export function useLanguage(): LanguageContextValue {
  const ctx = useContext(LanguageContext);
  if (!ctx) {
    return {
      locale: DEFAULT_LOCALE,
      setLocale: (next) => languageStore.set(next),
      t: (key) => translate(DEFAULT_LOCALE, key),
    };
  }
  return ctx;
}
