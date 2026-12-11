import { useEffect, useRef, useState } from 'react';
import type {
    RichTextLinkOption,
    RichTextLinkPicker,
} from './rich-text-document';
import { SearchInput } from './search-input';
import { Stack } from './stack';

/** Shorter phrases are not searched; the server rejects them too. */
const MIN_LENGTH = 2;

type State =
    | { status: 'idle' | 'loading' | 'error' }
    | { status: 'ready'; items: RichTextLinkOption[] };

export type RichTextLinkSearchProps = {
    name: string;
    picker: RichTextLinkPicker;
    /** Address in the field, marked in the results. */
    selected: string;
    onPick: (option: RichTextLinkOption) => void;
};

/**
 * Internal search over own content in the link and button dialogs (not public
 * DS API): picking a result fills the address field.
 */
export function RichTextLinkSearch({
    name,
    picker,
    selected,
    onPick,
}: RichTextLinkSearchProps) {
    const { labels } = picker;
    const [search, setSearch] = useState('');
    const [state, setState] = useState<State>({ status: 'idle' });
    const loadRef = useRef(picker.load);
    const term = search.trim();

    useEffect(() => {
        loadRef.current = picker.load;
    });

    useEffect(() => {
        if (term.length < MIN_LENGTH) {
            setState({ status: 'idle' });
            return;
        }

        const request = new AbortController();
        setState({ status: 'loading' });

        loadRef
            .current(term, request.signal)
            .then((items) => {
                if (!request.signal.aborted) {
                    setState({ status: 'ready', items });
                }
            })
            .catch(() => {
                if (!request.signal.aborted) {
                    setState({ status: 'error' });
                }
            });

        return () => request.abort();
    }, [term]);

    return (
        <Stack gap="tight">
            <SearchInput
                name={`${name}-link-search`}
                label={labels.search}
                placeholder={labels.search}
                clearLabel={labels.clear}
                value={search}
                onChange={setSearch}
            />
            <p role="status" className="text-xs text-muted-foreground">
                {state.status === 'loading' && labels.loading}
                {state.status === 'error' && labels.error}
                {state.status === 'ready' &&
                    state.items.length === 0 &&
                    labels.empty}
            </p>
            {state.status === 'ready' && state.items.length > 0 && (
                <ul
                    aria-label={labels.results}
                    className="max-h-48 overflow-y-auto rounded-md border border-border"
                >
                    {state.items.map((item) => (
                        <li key={item.url}>
                            <button
                                type="button"
                                aria-pressed={item.url === selected}
                                onClick={() => onPick(item)}
                                className="flex min-h-11 w-full flex-col items-start px-3 py-2 text-left text-sm hover:bg-accent hover:text-accent-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none focus-visible:ring-inset aria-pressed:bg-accent aria-pressed:text-accent-foreground"
                            >
                                <span className="font-medium">
                                    {item.title}
                                </span>
                                <span className="text-xs break-all text-muted-foreground">
                                    {item.typeLabel} · {item.url}
                                </span>
                            </button>
                        </li>
                    ))}
                </ul>
            )}
        </Stack>
    );
}
