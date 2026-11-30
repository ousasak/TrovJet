import { clearAuthSession, getAuthToken } from "@/lib/auth";
import type { PaginationMeta, UploadResponse } from "@/types";

export const API_BASE_URL =
  process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8007/api/v1";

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
  skipAuthRedirect?: boolean;
};

async function request<T>(path: string, options: RequestOptions = {}): Promise<ApiSuccess<T>> {
  const token = getAuthToken();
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

  const response = await fetch(`${API_BASE_URL}${path}`, {
    ...options,
    headers,
    body,
    cache: "no-store",
  });

  let payload: ApiSuccess<T> | ApiErrorPayload | null = null;
  try {
    payload = (await response.json()) as ApiSuccess<T> | ApiErrorPayload;
  } catch {
    payload = null;
  }

  if (response.status === 401 && !options.skipAuthRedirect) {
    clearAuthSession();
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

export async function uploadAdminImage(
  file: File,
  folder: "foods" | "categories" | "shop" | "branding" = "foods"
): Promise<UploadResponse> {
  const formData = new FormData();
  formData.append("image", file);
  formData.append("folder", folder);

  const response = await api.post<UploadResponse>("/admin/uploads/image", formData);
  return response.data;
}

export async function apiGet<T>(path: string, init?: RequestInit): Promise<ApiSuccess<T>> {
  return api.get<T>(path, init as RequestOptions);
}
