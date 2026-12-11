import { Icon } from "./Icon";

/**
 * Hero illustration: a small town drawn in SVG (no stock photos, so nothing to license and it loads instantly),
 * with three floating cards that describe real product features — not fake listings.
 */
export function HeroArt({ freeUnlocks, labels }: { freeUnlocks: number; labels: { verified: string; verifiedSub: string; unlock: string; unlockSub: string; chat: string; chatSub: string } }) {
  return (
    <div className="relative mx-auto aspect-[13/11] w-full max-w-[540px]" aria-hidden="true">
      <svg viewBox="0 0 520 440" className="absolute inset-0 h-full w-full">
        <defs>
          <linearGradient id="ha-sky" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0" stopColor="#14907f" stopOpacity=".55" />
            <stop offset="1" stopColor="#0d5f59" stopOpacity=".15" />
          </linearGradient>
          <linearGradient id="ha-ground" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0" stopColor="#14907f" />
            <stop offset="1" stopColor="#0d5f59" />
          </linearGradient>
        </defs>
        {/* backdrop */}
        <rect x="30" y="40" width="460" height="360" rx="36" fill="url(#ha-sky)" />
        <circle cx="390" cy="120" r="46" fill="#f59e0b" />
        <circle cx="390" cy="120" r="70" fill="#f59e0b" opacity=".18" />
        {/* clouds */}
        <g fill="#fff" opacity=".85">
          <rect x="206" y="112" width="86" height="22" rx="11" />
          <rect x="228" y="100" width="46" height="22" rx="11" />
          <rect x="300" y="186" width="70" height="18" rx="9" opacity=".7" />
        </g>
        {/* ground */}
        <rect x="30" y="330" width="460" height="70" rx="0" fill="url(#ha-ground)" />
        <path d="M30 330h460v34c0 20-16 36-36 36H66c-20 0-36-16-36-36z" fill="url(#ha-ground)" />
        <path d="M60 372h400" stroke="#aae4dc" strokeWidth="4" strokeDasharray="18 14" strokeLinecap="round" opacity=".5" />

        {/* PG / hostel block (tall) */}
        <g>
          <rect x="300" y="168" width="120" height="164" rx="6" fill="#effaf8" />
          <rect x="300" y="160" width="120" height="16" rx="4" fill="#0d5f59" />
          {[0, 1, 2, 3].map((r) =>
            [0, 1, 2].map((c) => (
              <rect key={`${r}${c}`} x={316 + c * 34} y={188 + r * 30} width="20" height="18" rx="3" fill={(r + c) % 3 === 0 ? "#f59e0b" : "#aae4dc"} />
            )),
          )}
          <rect x="348" y="300" width="24" height="32" rx="3" fill="#0d5f59" />
        </g>

        {/* apartment block */}
        <g>
          <rect x="196" y="206" width="104" height="126" rx="6" fill="#d5f2ee" />
          <rect x="190" y="198" width="116" height="14" rx="4" fill="#0a3b38" />
          {[0, 1, 2].map((r) =>
            [0, 1].map((c) => <rect key={`${r}${c}`} x={214 + c * 44} y={226 + r * 30} width="24" height="18" rx="3" fill={r === 1 && c === 0 ? "#f59e0b" : "#fff"} />),
          )}
          <rect x="236" y="302" width="24" height="30" rx="3" fill="#0a3b38" />
        </g>

        {/* family house with gable roof */}
        <g>
          <path d="M84 250 L146 200 L208 250 Z" fill="#0a3b38" />
          <rect x="96" y="246" width="100" height="86" rx="4" fill="#fff" />
          <rect x="112" y="264" width="26" height="22" rx="3" fill="#aae4dc" />
          <rect x="156" y="264" width="26" height="22" rx="3" fill="#f59e0b" />
          <rect x="134" y="298" width="24" height="34" rx="3" fill="#14907f" />
          <rect x="176" y="208" width="12" height="26" fill="#0a3b38" />
        </g>

        {/* trees */}
        {[[62, 300], [450, 296], [282, 314]].map(([x, y]) => (
          <g key={x}>
            <rect x={x - 3} y={y + 10} width="6" height="24" rx="3" fill="#0a3b38" />
            <circle cx={x} cy={y} r="18" fill="#14907f" />
            <circle cx={x + 8} cy={y - 8} r="10" fill="#aae4dc" opacity=".6" />
          </g>
        ))}

        {/* location pin over the house */}
        <g transform="translate(146 140)">
          <path d="M0 44 C-22 18 -22 0 -22 -4 A22 22 0 0 1 22 -4 C22 0 22 18 0 44 Z" fill="#f59e0b" />
          <circle cx="0" cy="-4" r="8" fill="#fff" />
        </g>
      </svg>

      {/* floating feature cards — real product features, not listings */}
      <div className="hero-float absolute left-0 top-[12%] flex items-center gap-2.5 rounded-2xl bg-white px-3.5 py-2.5 text-ink-900 shadow-xl shadow-black/20">
        <span className="grid h-9 w-9 place-items-center rounded-full bg-brand-50 text-brand-600"><Icon name="shield" className="h-5 w-5" /></span>
        <span className="text-sm leading-tight"><b className="block">{labels.verified}</b><span className="text-xs text-ink-500">{labels.verifiedSub}</span></span>
      </div>
      <div className="hero-float hero-float-2 absolute right-0 top-[46%] w-[46%] min-w-[190px] rounded-2xl bg-white p-3.5 text-ink-900 shadow-xl shadow-black/20">
        <span className="flex items-center gap-2 text-sm font-bold"><span className="grid h-8 w-8 place-items-center rounded-full bg-accent-500/15 text-accent-600"><Icon name="phone" className="h-4 w-4" /></span>{labels.unlock}</span>
        <span className="mt-1.5 block text-xs text-ink-500">{labels.unlockSub.replace("{n}", String(freeUnlocks))}</span>
      </div>
      <div className="hero-float hero-float-3 absolute bottom-[4%] left-[6%] flex items-center gap-2.5 rounded-2xl bg-white px-3.5 py-2.5 text-ink-900 shadow-xl shadow-black/20">
        <span className="grid h-9 w-9 place-items-center rounded-full bg-brand-50 text-brand-600"><Icon name="chat" className="h-5 w-5" /></span>
        <span className="text-sm leading-tight"><b className="block">{labels.chat}</b><span className="text-xs text-ink-500">{labels.chatSub}</span></span>
      </div>
    </div>
  );
}
