/**
 * A drawing of a public page in the colours of the surrounding
 * `AppearancePreview`, with a still picture of the theme's effect. It fills
 * the preview edge to edge. Not exported from the primitives: it is part of
 * `ThemeChoiceGroup`.
 */

/** Positions of flakes: spread evenly enough, the same on every render. */
const FLAKES = Array.from({ length: 26 }, (_, index) => ({
    x: ((index * 67) % 157) + 2,
    y: ((index * 41) % 74) + 24,
    r: 0.7 + (index % 3) * 0.45,
}));

const BUBBLES = [
    [130, 84, 6],
    [143, 66, 3.5],
    [88, 91, 4],
    [150, 36, 2.5],
    [70, 82, 2],
    [116, 23, 3],
] as const;

const BULBS = [
    'oklch(0.66 0.18 25)',
    'oklch(0.84 0.13 84)',
    'oklch(0.9 0.05 230)',
];

/** Icicles hanging from the header. */
const ICICLES = `M0 14${Array.from(
    { length: 20 },
    (_, index) =>
        `L${index * 8 + 4} ${19 + ((index * 7) % 5) * 1.6}L${index * 8 + 8} 14`,
).join('')}Z`;

function Snow() {
    return (
        <>
            <path d={ICICLES} fill="oklch(0.83 0.08 230)" opacity="0.65" />
            <path
                d="M0 20Q80 31 160 20"
                fill="none"
                className="stroke-foreground"
                strokeOpacity="0.3"
            />
            {Array.from({ length: 11 }, (_, index) => {
                const position = (index + 0.5) / 11;

                return (
                    <circle
                        key={index}
                        cx={position * 160}
                        cy={21.5 + 22 * position * (1 - position)}
                        r="2.1"
                        fill={BULBS[index % BULBS.length]}
                    />
                );
            })}
            <g
                transform="translate(148 90)"
                stroke="oklch(0.76 0.1 232)"
                strokeWidth="0.9"
                opacity="0.7"
            >
                {[0, 60, 120, 180, 240, 300].map((angle) => (
                    <path
                        key={angle}
                        d="M0 0V-19M0-12l-4-4M0-12l4-4"
                        transform={`rotate(${angle})`}
                    />
                ))}
            </g>
            {FLAKES.map((flake, index) => (
                <circle
                    key={index}
                    cx={flake.x}
                    cy={flake.y}
                    r={flake.r}
                    fill="white"
                    stroke="oklch(0.68 0.07 240)"
                    strokeWidth="0.35"
                />
            ))}
        </>
    );
}

function Bubbles() {
    return (
        <>
            {BUBBLES.map(([x, y, r]) => (
                <circle
                    key={`${x}-${y}`}
                    cx={x}
                    cy={y}
                    r={r}
                    fill="none"
                    className="stroke-primary"
                    opacity="0.7"
                />
            ))}
        </>
    );
}

function Aurora() {
    return (
        <g transform="rotate(-14 120 40)">
            <ellipse
                cx="124"
                cy="26"
                rx="62"
                ry="15"
                fill="oklch(0.61 0.22 293)"
                opacity="0.28"
            />
            <ellipse
                cx="102"
                cy="48"
                rx="62"
                ry="9"
                fill="oklch(0.66 0.21 354)"
                opacity="0.22"
            />
        </g>
    );
}

export function ThemeMiniature({ effect }: { effect: string | null }) {
    return (
        <div className="-m-4 overflow-hidden rounded-lg">
            <svg
                viewBox="0 0 160 104"
                className="block h-auto w-full"
                aria-hidden="true"
            >
                <rect width="160" height="104" className="fill-background" />
                {effect === 'aurora' && <Aurora />}

                {/* Header: logo, name, menu. */}
                <rect width="160" height="14" className="fill-card" />
                <circle cx="10" cy="7" r="3.5" className="fill-primary" />
                <g className="fill-foreground">
                    <rect x="18" y="5.5" width="20" height="3" rx="1.5" />
                    <g opacity="0.4">
                        <rect x="108" y="5.5" width="14" height="3" rx="1.5" />
                        <rect x="128" y="5.5" width="14" height="3" rx="1.5" />
                    </g>
                </g>

                {/* Hero: heading, lead, two buttons. */}
                <g className="fill-foreground">
                    <rect x="10" y="32" width="72" height="7" rx="2" />
                    <rect x="10" y="43" width="54" height="7" rx="2" />
                    <rect
                        x="10"
                        y="56"
                        width="66"
                        height="3"
                        rx="1.5"
                        opacity="0.45"
                    />
                </g>
                <rect
                    x="10"
                    y="65"
                    width="34"
                    height="11"
                    rx="3"
                    className="fill-primary"
                />
                <rect
                    x="48"
                    y="65"
                    width="28"
                    height="11"
                    rx="3"
                    fill="none"
                    className="stroke-input"
                />

                {/* A card and a band below. */}
                <rect
                    x="96"
                    y="32"
                    width="54"
                    height="44"
                    rx="4"
                    className="fill-card stroke-border"
                />
                <rect
                    x="104"
                    y="42"
                    width="30"
                    height="4"
                    rx="2"
                    className="fill-foreground"
                    opacity="0.65"
                />
                <rect
                    x="104"
                    y="52"
                    width="38"
                    height="3"
                    rx="1.5"
                    className="fill-muted-foreground"
                />
                <circle cx="108" cy="66" r="4" className="fill-primary" />
                <rect
                    x="10"
                    y="87"
                    width="140"
                    height="10"
                    rx="3"
                    className="fill-secondary"
                />

                {effect === 'snow' && <Snow />}
                {effect === 'bubbles' && <Bubbles />}
            </svg>
        </div>
    );
}
