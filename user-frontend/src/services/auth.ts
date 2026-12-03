import { api, ApiClientError, parseApiResponse } from "@/services/client";
import {
  clearCustomerSession,
  customerAuthStore,
  setCustomerSession,
  setCustomerUser,
} from "@/stores/auth-store";
import type { AuthUser } from "@/types";

export {
  clearCustomerSession,
  customerAuthStore,
  setCustomerSession,
  setCustomerUser,
  useCustomerSession,
} from "@/stores/auth-store";

type AuthResponseData = {
  user: AuthUser;
  expiresAt?: string | null;
};

export async function loginCustomer(input: {
  identifier: string;
  password: string;
}): Promise<AuthUser> {
  const response = await fetch("/api/auth/login", {
    method: "POST",
    headers: {
      Accept: "application/json",
      "Content-Type": "application/json",
    },
    credentials: "same-origin",
    body: JSON.stringify({
      identifier: input.identifier.trim(),
      password: input.password,
      device_name: "trovjet-web",
    }),
    cache: "no-store",
  });

  const payload = await parseApiResponse<AuthResponseData>(response, { skipAuthClear: true });
  const { user } = payload.data;
  if (user.role !== "customer") {
    throw new ApiClientError("ROLE_NOT_CUSTOMER", 403);
  }

  setCustomerSession(user);
  return user;
}

export async function registerCustomer(input: {
  name: string;
  email: string;
  phone?: string;
  password: string;
  passwordConfirmation: string;
}): Promise<AuthUser> {
  const response = await fetch("/api/auth/register", {
    method: "POST",
    headers: {
      Accept: "application/json",
      "Content-Type": "application/json",
    },
    credentials: "same-origin",
    body: JSON.stringify({
      name: input.name.trim(),
      email: input.email.trim(),
      phone: input.phone?.trim() || null,
      password: input.password,
      password_confirmation: input.passwordConfirmation,
      device_name: "trovjet-web",
    }),
    cache: "no-store",
  });

  const payload = await parseApiResponse<AuthResponseData>(response, { skipAuthClear: true });
  setCustomerSession(payload.data.user);
  return payload.data.user;
}

export async function fetchCurrentCustomer(): Promise<AuthUser | null> {
  if (!customerAuthStore.get().authenticated) return null;

  const response = await fetch("/api/auth/me", {
    method: "GET",
    headers: { Accept: "application/json" },
    credentials: "same-origin",
    cache: "no-store",
  });

  const payload = await parseApiResponse<AuthUser>(response);
  const user = payload.data;
  if (user.role !== "customer") {
    clearCustomerSession();
    return null;
  }

  setCustomerUser(user);
  return user;
}

export async function logoutCustomer(): Promise<void> {
  try {
    await fetch("/api/auth/logout", {
      method: "POST",
      headers: { Accept: "application/json" },
      credentials: "same-origin",
      cache: "no-store",
    });
  } catch {
    // Token cookie may already be expired; clear local state regardless.
  }
  clearCustomerSession();
}

export async function updateCustomerProfile(input: {
  name: string;
  email: string;
  phone: string | null;
}): Promise<AuthUser> {
  const response = await api.patch<AuthUser>("/auth/me", {
    name: input.name.trim(),
    email: input.email.trim(),
    phone: input.phone?.trim() ? input.phone.trim() : null,
  });
  setCustomerUser(response.data);
  return response.data;
}

export async function changeCustomerPassword(input: {
  currentPassword: string;
  password: string;
  passwordConfirmation: string;
}): Promise<void> {
  await api.put<null>("/auth/password", {
    current_password: input.currentPassword,
    password: input.password,
    password_confirmation: input.passwordConfirmation,
  });
}
