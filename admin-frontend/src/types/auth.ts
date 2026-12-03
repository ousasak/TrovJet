export type UserRole =
  | "customer"
  | "restaurant_owner"
  | "restaurant_staff"
  | "driver"
  | "admin";

export type StaffRole =
  | "waiter"
  | "cashier"
  | "manager"
  | "kitchen"
  | "inventory_clerk"
  | "accountant";

export type AuthUser = {
  id: number;
  name: string;
  email: string;
  phone: string | null;
  role: UserRole;
  staffRole?: StaffRole | null;
  permissions?: string[];
  restaurantId?: number | null;
  createdAt: string | null;
  ordersCount?: number;
  totalSpent?: number;
};

export type LoginPayload = {
  user: AuthUser;
  expiresAt?: string | null;
};
