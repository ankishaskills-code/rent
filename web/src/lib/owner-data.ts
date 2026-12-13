import "server-only";
import { getAmenities, getCategories, getFurnishingItems, getLocalities } from "./catalog";
import { DEFAULT_CITY } from "./config";

export async function wizardData(citySlug = DEFAULT_CITY) {
  const [categories, localities, amenities, furnishingItems] = await Promise.all([getCategories(), getLocalities(citySlug), getAmenities(), getFurnishingItems()]);
  return { categories, localities, amenities, furnishingItems, citySlug };
}
