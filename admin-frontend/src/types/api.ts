export type Locale = "km" | "en";

export type PaginationMeta = {
  current_page: number;
  per_page: number;
  total: number;
  total_pages: number;
};

export type CityOption = {
  id: number;
  name: string;
};

export type UploadResponse = {
  path: string;
  url: string;
};

export type HealthStatus = {
  status: string;
  service: string;
  database: string;
  timestamp: string;
};
