import "server-only";
import { getAmenities, getCategories, getLocalities } from "./catalog";
import { DEFAULT_CITY } from "./config";

export async function wizardData(citySlug = DEFAULT_CITY) {
  const [categories, localities, amenities] = await Promise.all([getCategories(), getLocalities(citySlug), getAmenities()]);
  return { categories, localities, amenities, citySlug };
}
