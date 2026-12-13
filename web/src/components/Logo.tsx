/** RentMyGhar logo: house with a keyhole door, plus the wordmark. */
export function LogoMark({ className = "h-8 w-8" }: { className?: string }) {
  return (
    <svg viewBox="0 0 64 64" className={className} aria-hidden="true">
      <rect width="64" height="64" rx="15" fill="#0f766e" />
      <path d="M32 10.5 54 29.5h-6V50a3 3 0 0 1-3 3H19a3 3 0 0 1-3-3V29.5h-6Z" fill="#fff" stroke="#fff" strokeWidth="2" strokeLinejoin="round" />
      <circle cx="32" cy="35.5" r="5.2" fill="#f59e0b" />
      <path d="M29.4 38.5 27.8 47.5h8.4l-1.6-9Z" fill="#f59e0b" />
    </svg>
  );
}

export function Logo({ dark = false, className = "" }: { dark?: boolean; className?: string }) {
  return (
    <span className={`inline-flex items-center gap-2 ${className}`}>
      <LogoMark />
      <span className={`text-lg font-extrabold tracking-tight ${dark ? "text-white" : "text-brand-900"}`}>
        RentMy<span className={dark ? "text-accent-500" : "text-brand-600"}>Ghar</span>
      </span>
    </span>
  );
}
