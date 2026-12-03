export type Profile = {
  id?: number;
  name: string;
  phone: string | null;
  email: string;
  role?: string;
  createdAt?: string | null;
};

export type AuthUser = {
  id: number;
  name: string;
  email: string;
  phone: string | null;
  role: string;
  restaurantId?: number | null;
  createdAt?: string | null;
};
