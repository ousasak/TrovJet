import {
  api,
  ApiClientError,
} from "@/lib/api";
import {
  clearCustomerSession,
  getCustomerToken,
  setCustomerSession,
  setCustomerUser,
} from "@/lib/auth-session";
import type { AuthUser } from "@/types";

export {
  clearCustomerSession,
  customerAuthStore,
  getCustomerToken,
  setCustomerSession,
  setCustomerUser,
  useCustomerSession,
} from "@/lib/auth-session";

type AuthResponseData = {
  user: AuthUser;
  token: string;
  tokenType: string;
};

export async function loginCustomer(input: {
  identifier: string;
  password: string;
}): Promise<AuthUser> {
  const response = await api.post<AuthResponseData>(
    "/auth/login",
    {
      identifier: input.identifier.trim(),
      password: input.password,
      device_name: "trovjet-web",
    },
    { skipAuthClear: true }
  );

  const { user, token } = response.data;
  if (user.role !== "customer") {
    try {
      await api.post("/auth/logout", undefined, { authToken: token, skipAuthClear: true });
    } catch {
      // Ignore cleanup failure for non-customer token.
    }
    throw new ApiClientError("ROLE_NOT_CUSTOMER", 403);
  }

  setCustomerSession(token, user);
  return user;
}

export async function registerCustomer(input: {
  name: string;
  email: string;
  phone?: string;
  password: string;
  passwordConfirmation: string;
}): Promise<AuthUser> {
  const response = await api.post<AuthResponseData>(
    "/auth/register",
    {
      name: input.name.trim(),
      email: input.email.trim(),
      phone: input.phone?.trim() || null,
      password: input.password,
      password_confirmation: input.passwordConfirmation,
      device_name: "trovjet-web",
    },
    { skipAuthClear: true }
  );

  const { user, token } = response.data;
  setCustomerSession(token, user);
  return user;
}

export async function fetchCurrentCustomer(): Promise<AuthUser | null> {
  if (!getCustomerToken()) return null;

  const response = await api.get<AuthUser>("/auth/me");
  const user = response.data;
  if (user.role !== "customer") {
    clearCustomerSession();
    return null;
  }

  setCustomerUser(user);
  return user;
}

export async function logoutCustomer(): Promise<void> {
  if (getCustomerToken()) {
    try {
      await api.post<null>("/auth/logout", undefined, { skipAuthClear: true });
    } catch {
      // Token may already be expired or revoked; clear local state regardless.
    }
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
