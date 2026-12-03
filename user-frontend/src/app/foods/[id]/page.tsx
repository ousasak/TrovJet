import type { Metadata } from "next";
import { FoodDetailLoader } from "@/components/menu/food-detail-loader";
import { fetchFoodServer } from "@/services/catalog-server";

export const dynamic = "force-dynamic";

type Props = { params: Promise<{ id: string }> };

export async function generateMetadata({ params }: Props): Promise<Metadata> {
  const { id } = await params;
  const food = await fetchFoodServer(id);
  if (!food) return { title: id };
  const title = food.restaurantName ? `${food.name} — ${food.restaurantName}` : food.name;
  return {
    title,
    description: food.description,
    alternates: { canonical: `/foods/${food.id}` },
    openGraph: { title, description: food.description },
  };
}

export default async function FoodPage({ params }: Props) {
  const { id } = await params;
  const initialFood = await fetchFoodServer(id);
  return <FoodDetailLoader id={id} initialFood={initialFood} />;
}
