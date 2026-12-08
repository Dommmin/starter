import type { CSSProperties } from 'react';

/**
 * Decorative effects of the themes, loaded only by a theme that has one and
 * rendered in the browser alone (styles are set through the CSSOM, so no
 * inline style reaches the server HTML). They take no pointer events, are
 * hidden from assistive technology and disappear with reduced motion (see
 * `data-slot='theme-effects'` in app.css). Their look is in
 * `resources/css/themes/{slug}.css`.
 */

/** A stable value in [0, 1), so an element looks the same on every render. */
function spread(index: number, salt: number): number {
    const value = Math.sin((index + 1) * 12.9898 + salt * 78.233) * 43758.5453;

    return value - Math.floor(value);
}

const percent = (value: number) => `${(value * 100).toFixed(2)}%`;
const rem = (value: number) => `${value.toFixed(2)}rem`;
const seconds = (value: number) => `${value.toFixed(2)}s`;
const items = (count: number) => Array.from({ length: count }, (_, i) => i);

const OVERLAY = 'pointer-events-none fixed inset-0 z-10 overflow-hidden';

function Bubbles() {
    return (
        <div className={OVERLAY}>
            {items(18).map((index) => {
                const size = rem(0.35 + spread(index, 1) * 1.05);
                const rise = 15 + spread(index, 2) * 15;

                return (
                    <span
                        key={index}
                        className="fx-bubble absolute"
                        style={
                            {
                                left: percent(spread(index, 5)),
                                width: size,
                                height: size,
                                opacity: 0.32 + spread(index, 6) * 0.3,
                                '--bubble-rise': seconds(rise),
                                '--bubble-sway': seconds(
                                    3 + spread(index, 3) * 4,
                                ),
                                '--bubble-delay': seconds(
                                    -spread(index, 4) * rise,
                                ),
                            } as CSSProperties
                        }
                    />
                );
            })}
        </div>
    );
}

function Aurora() {
    return (
        <div className="fx-aurora">
            <span className="fx-aurora__band fx-aurora__band--violet" />
            <span className="fx-aurora__band fx-aurora__band--rose" />
            <span className="fx-aurora__band fx-aurora__band--indigo" />
            {items(24).map((index) => {
                const size = rem(0.12 + spread(index, 1) * 0.16);
                const duration = 4 + spread(index, 2) * 4;

                return (
                    <span
                        key={index}
                        className="fx-aurora__star"
                        style={{
                            left: percent(spread(index, 4)),
                            top: percent(spread(index, 5)),
                            width: size,
                            height: size,
                            animationDuration: seconds(duration),
                            animationDelay: seconds(
                                -spread(index, 3) * duration,
                            ),
                        }}
                    />
                );
            })}
        </div>
    );
}

/** A six-armed ice crystal: one arm, rotated around the centre. */
function Crystal({ position }: { position: string }) {
    return (
        <svg
            className={`holiday-frost__crystal holiday-frost__crystal--${position}`}
            viewBox="0 0 120 120"
            fill="none"
            stroke="currentColor"
            strokeWidth="1.15"
            strokeLinecap="round"
        >
            {[0, 60, 120].map((angle) => (
                <path
                    key={angle}
                    transform={`rotate(${angle} 60 60)`}
                    d="M60 60V5M60 19L50 10M60 19l10-9M60 31l-7-7M60 31l7-7M60 43l-5-5M60 43l5-5"
                />
            ))}
            <circle cx="60" cy="60" r="2.4" fill="currentColor" stroke="none" />
        </svg>
    );
}

/** Falling snow (every fifth flake a crystal), sparkles and corner frost. */
function Snow() {
    return (
        <>
            <div className="holiday-frost">
                <Crystal position="top-left" />
                <Crystal position="mid-left" />
                <Crystal position="bottom-right" />
            </div>
            <div className={OVERLAY}>
                {items(56).map((index) => {
                    const crystal = index % 5 === 0;
                    const size = rem(
                        0.26 + spread(index, 1) * 0.5 + (crystal ? 0.12 : 0),
                    );
                    const fall = 9 + spread(index, 2) * 9;
                    const delay = seconds(-spread(index, 4) * fall);

                    return (
                        <span
                            key={index}
                            className={`fx-snowflake absolute ${crystal ? 'fx-snowflake--crystal' : 'rounded-full'}`}
                            style={
                                {
                                    left: percent(spread(index, 5)),
                                    width: size,
                                    height: size,
                                    opacity: 0.65 + spread(index, 6) * 0.35,
                                    animationDuration: `${seconds(fall)}, ${seconds(1.2 + spread(index, 3) * 1.8)}`,
                                    animationDelay: `${delay}, ${delay}`,
                                    '--snow-top': percent(spread(index, 7)),
                                } as CSSProperties
                            }
                        />
                    );
                })}
                {items(22).map((index) => {
                    const size = rem(0.32 + spread(index, 11) * 0.38);
                    const duration = 3 + spread(index, 12) * 3.5;

                    return (
                        <span
                            key={`sparkle-${index}`}
                            className="fx-sparkle absolute"
                            style={{
                                left: percent(spread(index, 14)),
                                top: percent(spread(index, 15)),
                                width: size,
                                height: size,
                                animationDuration: seconds(duration),
                                animationDelay: seconds(
                                    -spread(index, 13) * duration,
                                ),
                            }}
                        />
                    );
                })}
            </div>
        </>
    );
}

const ICICLE_WIDTH = 1200;

/** A jagged sheet of ice for the lower edge of the header. */
function iciclePath(): string {
    const shapes: string[] = [];
    let x = -12;

    for (let index = 1; x < ICICLE_WIDTH; index += 1) {
        const width = 13 + Math.abs(Math.sin(index * 3.7)) * 20;
        const height = 9 + Math.abs(Math.sin(index * 1.9)) * 26;

        shapes.push(
            `M${x.toFixed(1)} 0h${width.toFixed(1)}L${(x + width / 2).toFixed(1)} ${height.toFixed(1)}Z`,
        );
        x += width + 6 + Math.abs(Math.sin((index + 1) * 2.3)) * 10;
    }

    return shapes.join('');
}

const BULB_COLORS = [
    'var(--holiday-berry)',
    'var(--holiday-gold)',
    'var(--holiday-pine)',
];

/** Icicles under the header and a festoon of bulbs along a shallow wire. */
function Lights() {
    return (
        <div className="holiday-lights">
            <svg
                className="holiday-icicles"
                viewBox={`0 0 ${ICICLE_WIDTH} 24`}
                preserveAspectRatio="none"
            >
                <path d={iciclePath()} fill="currentColor" opacity="0.4" />
            </svg>
            <div className="holiday-lights__wire" />
            {items(30).map((index) => {
                const position = (index + 0.5) / 30;
                const sag =
                    1.55 + 0.85 * Math.sqrt(1 - (2 * position - 1) ** 2);

                return (
                    <span
                        key={index}
                        className="holiday-lights__bulb"
                        style={
                            {
                                left: percent(position),
                                top: rem(sag),
                                '--bulb-color':
                                    BULB_COLORS[index % BULB_COLORS.length],
                                '--bulb-delay': seconds(-(index % 6) * 0.62),
                            } as CSSProperties
                        }
                    />
                );
            })}
        </div>
    );
}

export type ThemeEffectsProps = {
    effect: string;
    /** `page`: over or behind the whole page; `header`: below the header. */
    place: 'page' | 'header';
};

export default function ThemeEffects({ effect, place }: ThemeEffectsProps) {
    const content =
        place === 'header' ? (
            effect === 'snow' && <Lights />
        ) : (
            <>
                {effect === 'snow' && <Snow />}
                {effect === 'bubbles' && <Bubbles />}
                {effect === 'aurora' && <Aurora />}
            </>
        );

    return (
        <div data-slot="theme-effects" aria-hidden="true">
            {content}
        </div>
    );
}
