import "server-only";
import { getAmenities, getCategories, getFurnishingItems, getLocalities, getPhotoLabels } from "./catalog";
import { DEFAULT_CITY } from "./config";

export async function wizardData(citySlug = DEFAULT_CITY) {
  const [categories, localities, amenities, furnishingItems, photoLabels] = await Promise.all([getCategories(), getLocalities(citySlug), getAmenities(), getFurnishingItems(), getPhotoLabels()]);
  return { categories, localities, amenities, furnishingItems, photoLabels, citySlug };
}
