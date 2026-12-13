export const API_BASE_URL = (process.env.API_BASE_URL ?? "http://127.0.0.1:8000").replace(/\/$/, "");
export const SITE_URL = (process.env.NEXT_PUBLIC_SITE_URL ?? "http://localhost:3000").replace(/\/$/, "");
export const BRAND = "RentMyGhar";
export const DEFAULT_CITY = "lakhimpur-kheri";
export const TOKEN_COOKIE = "rm_token";
/** Minimum live listings before a city/category/locality page is offered to search engines. */
export const SEO_MIN_LISTINGS = 3;
