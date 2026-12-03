export class ApiClientError extends Error {
  status: number;
  code: string;
  errorId?: string;
  errors?: Record<string, string[]>;

  constructor(
    message: string,
    status: number,
    errors?: Record<string, string[]>,
    code?: string,
    errorId?: string
  ) {
    super(message);
    this.name = "ApiClientError";
    this.status = status;
    this.code = code ?? `ERR_${status || "NETWORK"}`;
    this.errorId = errorId;
    this.errors = errors;
  }
}

const LEAKY_ERROR_PATTERN =
  /SQLSTATE\[|PDOException|QueryException|Connection:\s*(?:pgsql|mysql|sqlite)|Database:\s*|Host:\s*|Port:\s*\d+|No query results for model|Stack trace:|vendor\/laravel|\.php:\d+/i;

export function formatSafeApiError(
  rawMessage: string | null | undefined,
  status: number,
  code?: string,
  errorId?: string
): string {
  const errCode = code ?? `ERR_${status || "NETWORK"}`;
  const trimmed = (rawMessage ?? "").trim();

  if (status >= 500 || !trimmed || LEAKY_ERROR_PATTERN.test(trimmed)) {
    return errorId
      ? `Server error [${errCode} · ${errorId}]`
      : `Request error [${errCode}]`;
  }

  return trimmed;
}
