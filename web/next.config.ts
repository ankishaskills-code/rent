import type { NextConfig } from "next";

const isProd = process.env.NODE_ENV === "production";
// Where listing photos are served from (API storage or a CDN), e.g. https://api.example.in
const mediaOrigin = process.env.NEXT_PUBLIC_MEDIA_ORIGIN ?? "http://localhost:8000";
const tileOrigin = (() => {
  try { return new URL((process.env.NEXT_PUBLIC_MAP_TILE_URL ?? "https://tile.openstreetmap.org/{z}/{x}/{y}.png").replace(/\{[a-z]\}/g, "a")).origin; } catch { return "https://tile.openstreetmap.org"; }
})();

/**
 * Content-Security-Policy. Next.js injects inline bootstrap scripts, so 'unsafe-inline' is needed for scripts
 * without a nonce setup; sources are still locked to our origin and Razorpay Checkout.
 */
// Firebase phone login: Google's auth APIs and the invisible reCAPTCHA. Local emulator only outside production.
const firebaseConnect = "https://identitytoolkit.googleapis.com https://securetoken.googleapis.com https://www.google.com" + (isProd ? "" : " http://127.0.0.1:9099 http://localhost:9099");
const recaptcha = "https://www.google.com/recaptcha/ https://www.gstatic.com/recaptcha/";

const csp = [
  "default-src 'self'",
  `script-src 'self' 'unsafe-inline' https://checkout.razorpay.com ${recaptcha} https://apis.google.com${isProd ? "" : " 'unsafe-eval'"}`,
  "style-src 'self' 'unsafe-inline'",
  `img-src 'self' data: blob: ${mediaOrigin} ${tileOrigin} https://*.razorpay.com https://www.gstatic.com`,
  `media-src 'self' ${mediaOrigin}`,
  "font-src 'self' data:",
  `connect-src 'self' https://*.razorpay.com ${firebaseConnect}`,
  `frame-src https://api.razorpay.com https://checkout.razorpay.com ${recaptcha} https://recaptcha.google.com https://*.firebaseapp.com`,
  "frame-ancestors 'none'",
  "base-uri 'self'",
  "form-action 'self'",
  "object-src 'none'",
  ...(isProd ? ["upgrade-insecure-requests"] : []),
].join("; ");

const securityHeaders = [
  { key: "Content-Security-Policy", value: csp },
  { key: "X-Frame-Options", value: "DENY" },
  { key: "X-Content-Type-Options", value: "nosniff" },
  { key: "Referrer-Policy", value: "strict-origin-when-cross-origin" },
  { key: "Permissions-Policy", value: "camera=(), microphone=(), geolocation=(self), payment=(self \"https://checkout.razorpay.com\")" },
  ...(isProd ? [{ key: "Strict-Transport-Security", value: "max-age=31536000; includeSubDomains" }] : []),
];

const config: NextConfig = {
  poweredByHeader: false,
  reactStrictMode: true,
  async redirects() {
    // Old footer link
    // Homes, flats and rooms became one type: the old per-type pages open the combined page.
    const homes = ["homes-for-rent", "flats-for-rent", "rooms-for-rent"].flatMap((old) => [
      { source: `/:city/${old}`, destination: "/:city/homes-and-rooms", permanent: true },
      { source: `/:city/:locality/${old}`, destination: "/:city/:locality/homes-and-rooms", permanent: true },
    ]);
    return [{ source: "/info/contact", destination: "/contact", permanent: true }, ...homes];
  },
  async headers() {
    return [{ source: "/:path*", headers: securityHeaders }];
  },
};

export default config;
