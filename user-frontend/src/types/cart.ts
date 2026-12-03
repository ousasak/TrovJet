import type { Addon } from "./catalog";

export type CartSelection = {
  groupId: string;
  groupName: string;
  choiceId: string;
  choiceName: string;
  priceDelta: number;
};

export type CartLine = {
  key: string;
  foodId: string;
  name: string;
  emoji: string;
  imageUrl?: string;
  unitPrice: number;
  quantity: number;
  selections: CartSelection[];
  addons: Addon[];
  note: string;
};

export type Cart = { restaurantSlug: string | null; lines: CartLine[] };

export type AddressLabel = "Home" | "Work" | "Other";

export type Address = {
  id: string;
  label: AddressLabel;
  recipientName: string;
  phone: string;
  province: string;
  city: string;
  district: string;
  commune: string;
  street: string;
  houseNumber: string;
  additionalInfo: string;
  latitude: number | null;
  longitude: number | null;
  isDefault: boolean;
};
