import type { AddressFormValues } from "@/components/address/address-form";
import { api } from "@/services/client";
import type { Address } from "@/types";

export async function fetchAddresses(): Promise<Address[]> {
  const response = await api.get<Address[]>("/customer/addresses");
  return response.data;
}

export async function createAddress(values: AddressFormValues): Promise<Address> {
  const response = await api.post<Address>("/customer/addresses", values);
  return response.data;
}

export async function updateAddress(id: string, values: Partial<AddressFormValues>): Promise<Address> {
  const response = await api.patch<Address>(`/customer/addresses/${encodeURIComponent(id)}`, values);
  return response.data;
}

export async function deleteAddress(id: string): Promise<void> {
  await api.delete<null>(`/customer/addresses/${encodeURIComponent(id)}`);
}

export async function setDefaultAddress(id: string): Promise<Address> {
  return updateAddress(id, { isDefault: true });
}

export function formatAddress(address: Partial<Address>) {
  return [
    address.houseNumber,
    address.street,
    address.commune,
    address.district,
    address.city,
  ]
    .filter(Boolean)
    .join(", ");
}
