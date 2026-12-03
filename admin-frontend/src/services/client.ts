import { ApiClientError, formatSafeApiError } from "@/lib/error-info";
import { clearAuthSession } from "@/stores/auth-store";
import type { PaginationMeta, UploadResponse } from "@/types";

export const API_BASE_URL =
  process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8007/api/v1";

export { ApiClientError, formatSafeApiError };

export type ApiSuccess<T> = {
  success: true;
  message: string;
  data: T;
  meta?: PaginationMeta;
};

export type ApiErrorPayload = {
  success: false;
  code?: string;
  error_id?: string;
  message: string;
  errors?: Record<string, string[]>;
};

export type RequestOptions = Omit<RequestInit, "body"> & {
  body?: unknown;
  skipAuthRedirect?: boolean;
};

export async function parseApiResponse<T>(
  response: Response,
  options: { skipAuthRedirect?: boolean } = {}
): Promise<ApiSuccess<T>> {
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
    const rawMsg =
      firstFieldError ||
      (payload && "message" in payload && payload.message ? payload.message : undefined);
    const errCode =
      payload && "code" in payload && typeof payload.code === "string"
        ? payload.code
        : `ERR_${response.status}`;
    const errorId =
      payload && "error_id" in payload && typeof payload.error_id === "string"
        ? payload.error_id
        : undefined;
    const safeMsg = formatSafeApiError(rawMsg, response.status, errCode, errorId);
    const errors = payload && "errors" in payload ? payload.errors : undefined;
    throw new ApiClientError(safeMsg, response.status, errors, errCode, errorId);
  }

  return payload;
}

async function request<T>(path: string, options: RequestOptions = {}): Promise<ApiSuccess<T>> {
  const headers = new Headers(options.headers);
  headers.set("Accept", "application/json");
  if (options.skipAuthRedirect) {
    headers.set("x-skip-auth-clear", "1");
  }

  const isFormData = typeof FormData !== "undefined" && options.body instanceof FormData;
  if (!isFormData && !headers.has("Content-Type")) {
    headers.set("Content-Type", "application/json");
  }

  const body = isFormData
    ? (options.body as FormData)
    : options.body !== undefined
      ? JSON.stringify(options.body)
      : undefined;

  const targetUrl = path.startsWith("/api/") ? path : `/api/proxy${path.startsWith("/") ? path : `/${path}`}`;
  const response = await fetch(targetUrl, {
    ...options,
    headers,
    body,
    credentials: "same-origin",
    cache: "no-store",
  });

  return parseApiResponse<T>(response, options);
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
  folder:
    | "foods"
    | "categories"
    | "shop"
    | "branding"
    | "ingredients"
    | "waste"
    | "expenses" = "foods"
): Promise<UploadResponse> {
  const formData = new FormData();
  formData.append("image", file);
  formData.append("folder", folder);

  const endpoint =
    folder === "ingredients" || folder === "waste" || folder === "expenses"
      ? "/admin/inventory/uploads/image"
      : "/admin/uploads/image";
  const response = await api.post<UploadResponse>(endpoint, formData);
  return response.data;
}
