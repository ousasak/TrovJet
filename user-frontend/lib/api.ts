import { clearCustomerSession, getCustomerToken } from "@/lib/auth-session";
import { API_BASE_URL, resolveBackendMediaUrl } from "@/lib/env";

export { API_BASE_URL, resolveBackendMediaUrl };

export type PaginationMeta = {
  current_page: number;
  per_page: number;
  total: number;
  total_pages: number;
};

export type ApiSuccess<T> = {
  success: true;
  message: string;
  data: T;
  meta?: PaginationMeta;
};

export type ApiErrorPayload = {
  success: false;
  message: string;
  errors?: Record<string, string[]>;
};

export class ApiClientError extends Error {
  status: number;
  errors?: Record<string, string[]>;

  constructor(message: string, status: number, errors?: Record<string, string[]>) {
    super(message);
    this.name = "ApiClientError";
    this.status = status;
    this.errors = errors;
  }
}

type RequestOptions = Omit<RequestInit, "body"> & {
  body?: unknown;
  skipAuthClear?: boolean;
  authToken?: string | null;
};

async function request<T>(path: string, options: RequestOptions = {}): Promise<ApiSuccess<T>> {
  const token = options.authToken !== undefined ? options.authToken : getCustomerToken();
  const headers = new Headers(options.headers);
  headers.set("Accept", "application/json");

  const isFormData = typeof FormData !== "undefined" && options.body instanceof FormData;
  if (!isFormData && !headers.has("Content-Type")) {
    headers.set("Content-Type", "application/json");
  }

  if (token && !headers.has("Authorization")) {
    headers.set("Authorization", `Bearer ${token}`);
  }

  const body = isFormData
    ? (options.body as FormData)
    : options.body !== undefined
      ? JSON.stringify(options.body)
      : undefined;

  let response: Response;
  try {
    response = await fetch(`${API_BASE_URL}${path}`, {
      ...options,
      headers,
      body,
      cache: "no-store",
    });
  } catch {
    throw new ApiClientError("Network error. Please check your connection.", 0);
  }

  let payload: ApiSuccess<T> | ApiErrorPayload | null = null;
  try {
    payload = (await response.json()) as ApiSuccess<T> | ApiErrorPayload;
  } catch {
    payload = null;
  }

  if (response.status === 401 && !options.skipAuthClear) {
    clearCustomerSession();
  }

  if (!response.ok || !payload || !payload.success) {
    const firstFieldError =
      payload && "errors" in payload && payload.errors
        ? Object.values(payload.errors).flat()[0]
        : undefined;
    const message =
      firstFieldError ||
      (payload && "message" in payload && payload.message
        ? payload.message
        : `Request failed (${response.status})`);
    const errors = payload && "errors" in payload ? payload.errors : undefined;
    throw new ApiClientError(message, response.status, errors);
  }

  return payload;
}

export const api = {
  get: <T>(path: string, options?: RequestOptions) =>
    request<T>(path, { ...options, method: "GET" }),
  post: <T>(path: string, body?: unknown, options?: RequestOptions) =>
    request<T>(path, { ...options, method: "POST", body }),
  put: <T>(path: string, body?: unknown, options?: RequestOptions) =>
    request<T>(path, { ...options, method: "PUT", body }),
  patch: <T>(path: string, body?: unknown, options?: RequestOptions) =>
    request<T>(path, { ...options, method: "PATCH", body }),
  delete: <T>(path: string, options?: RequestOptions) =>
    request<T>(path, { ...options, method: "DELETE" }),
};

export async function apiGet<T>(path: string, init?: RequestInit): Promise<ApiSuccess<T>> {
  return api.get<T>(path, init as RequestOptions);
}
