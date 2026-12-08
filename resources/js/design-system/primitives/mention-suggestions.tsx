import { useEffect, useState } from 'react';

export type Participant = { id: number; name: string };

type MentionSuggestionsProps = {
    url: string;
    /** Text typed after `@`. */
    query: string;
    label: string;
    onPick: (participant: Participant) => void;
};

/**
 * Names of the people already in the discussion, fetched once the reader
 * types `@`. Plain buttons, so the keyboard reaches them with Tab. A failed
 * request only means there are no suggestions: typing the name still works.
 */
export default function MentionSuggestions({
    url,
    query,
    label,
    onPick,
}: MentionSuggestionsProps) {
    const [participants, setParticipants] = useState<Participant[]>([]);

    useEffect(() => {
        const abort = new AbortController();

        fetch(url, {
            headers: { Accept: 'application/json' },
            signal: abort.signal,
        })
            .then((response) => (response.ok ? response.json() : []))
            .then((list: Participant[]) => setParticipants(list))
            .catch(() => setParticipants([]));

        return () => abort.abort();
    }, [url]);

    const needle = query.toLocaleLowerCase();
    const matches = participants
        .filter(({ name }) => name.toLocaleLowerCase().startsWith(needle))
        .slice(0, 6);

    if (matches.length === 0) {
        return null;
    }

    return (
        <ul aria-label={label} className="flex flex-wrap gap-2">
            {matches.map((participant) => (
                <li key={participant.id}>
                    <button
                        type="button"
                        onClick={() => onPick(participant)}
                        className="min-h-[44px] rounded-(--control-radius) border border-border-subtle px-3 text-sm text-foreground hover:bg-surface-subtle focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    >
                        @{participant.name}
                    </button>
                </li>
            ))}
        </ul>
    );
}
