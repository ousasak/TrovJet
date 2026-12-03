"use client";

import { useSyncExternalStore } from "react";

type Updater<T> = T | ((previous: T) => T);

export type PersistentStore<T> = {
  get: () => T;
  getServer: () => T;
  set: (updater: Updater<T>) => void;
  subscribe: (listener: () => void) => () => void;
};

export function createPersistentStore<T>(key: string, initial: T): PersistentStore<T> {
  let state = initial;
  let loaded = false;
  const listeners = new Set<() => void>();

  function load() {
    if (loaded || typeof window === "undefined") return;
    loaded = true;
    try {
      const raw = window.localStorage.getItem(key);
      if (raw !== null) {
        state = JSON.parse(raw) as T;
      }
    } catch {
      state = initial;
    }
  }

  function onStorage(event: StorageEvent) {
    if (event.key !== key) return;
    loaded = false;
    load();
    listeners.forEach((listener) => listener());
  }

  return {
    get() {
      load();
      return state;
    },
    getServer() {
      return initial;
    },
    set(updater) {
      load();
      state = typeof updater === "function" ? (updater as (previous: T) => T)(state) : updater;
      if (typeof window !== "undefined") {
        try {
          if (state === null) {
            window.localStorage.removeItem(key);
          } else {
            window.localStorage.setItem(key, JSON.stringify(state));
          }
        } catch {
          // Ignore storage quota or private browsing errors.
        }
      }
      listeners.forEach((listener) => listener());
    },
    subscribe(listener) {
      listeners.add(listener);
      if (typeof window !== "undefined" && listeners.size === 1) {
        window.addEventListener("storage", onStorage);
      }
      return () => {
        listeners.delete(listener);
        if (typeof window !== "undefined" && listeners.size === 0) {
          window.removeEventListener("storage", onStorage);
        }
      };
    },
  };
}

export function useStore<T>(store: PersistentStore<T>): T {
  return useSyncExternalStore(store.subscribe, store.get, store.getServer);
}

const emptySubscribe = () => () => {};

export function useHydrated(): boolean {
  return useSyncExternalStore(emptySubscribe, () => true, () => false);
}
