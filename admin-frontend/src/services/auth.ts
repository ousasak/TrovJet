import { api, parseApiResponse } from "@/services/client";
import type { AuthUser, LoginPayload } from "@/types";

export const authService = {
  me: async () => {
    const res = await fetch("/api/auth/me", {
      method: "GET",
      headers: { Accept: "application/json" },
      credentials: "same-origin",
      cache: "no-store",
    });
    return parseApiResponse<AuthUser>(res);
  },
  login: async (payload: { email: string; password: string; device_name?: string }) => {
    const res = await fetch("/api/auth/login", {
      method: "POST",
      headers: {
        Accept: "application/json",
        "Content-Type": "application/json",
      },
      credentials: "same-origin",
      body: JSON.stringify(payload),
      cache: "no-store",
    });
    return parseApiResponse<LoginPayload>(res, { skipAuthRedirect: true });
  },
  logout: async () => {
    const res = await fetch("/api/auth/logout", {
      method: "POST",
      headers: { Accept: "application/json" },
      credentials: "same-origin",
      cache: "no-store",
    });
    return parseApiResponse<null>(res, { skipAuthRedirect: true });
  },
  updateProfile: (payload: { name?: string; email?: string; phone?: string | null }) =>
    api.patch<AuthUser>("/auth/me", payload),
  changePassword: (payload: {
    current_password: string;
    password: string;
    password_confirmation: string;
  }) => api.patch<null>("/auth/password", payload),
};
