const units: [Intl.RelativeTimeFormatUnit, number][] = [
    ['day', 86_400],
    ['hour', 3_600],
    ['minute', 60],
];

/** "5 minutes ago" in the reader's language; under a minute reads as "now". */
export function formatTimeAgo(
    date: string,
    locale: string,
    now: number = Date.now(),
): string {
    const seconds = Math.max(0, (now - new Date(date).getTime()) / 1000);
    const format = new Intl.RelativeTimeFormat(locale, { numeric: 'auto' });

    for (const [unit, size] of units) {
        if (seconds >= size) {
            return format.format(-Math.floor(seconds / size), unit);
        }
    }

    return format.format(0, 'second');
}
