<?php

namespace App\Services\Content;

/**
 * Line-by-line difference of two texts (longest common subsequence), cut down
 * to the changed lines and a little context.
 */
class LineDiff
{
    private const int CONTEXT = 2;

    /** Largest table computed; beyond it the changed block is shown whole. */
    private const int MAX_CELLS = 1_000_000;

    /**
     * @param  list<string>  $old
     * @param  list<string>  $new
     * @return list<array{type: 'same'|'removed'|'added'|'skipped', text: string}>
     */
    public function compare(array $old, array $new): array
    {
        $start = 0;
        while ($start < count($old) && $start < count($new) && $old[$start] === $new[$start]) {
            $start++;
        }

        $end = 0;
        while ($end < count($old) - $start && $end < count($new) - $start
            && $old[count($old) - 1 - $end] === $new[count($new) - 1 - $end]) {
            $end++;
        }

        $lines = [
            ...$this->lines('same', array_slice($old, 0, $start)),
            ...$this->middle(
                array_slice($old, $start, count($old) - $start - $end),
                array_slice($new, $start, count($new) - $start - $end),
            ),
            ...$this->lines('same', array_slice($old, count($old) - $end)),
        ];

        return $this->collapse($lines);
    }

    /**
     * @param  list<string>  $old
     * @param  list<string>  $new
     * @return list<array{type: 'same'|'removed'|'added', text: string}>
     */
    private function middle(array $old, array $new): array
    {
        $rows = count($old);
        $columns = count($new);

        if ($rows * $columns === 0 || $rows * $columns > self::MAX_CELLS) {
            return [...$this->lines('removed', $old), ...$this->lines('added', $new)];
        }

        // $length[i][j]: common lines of what is left from old line i and new line j.
        $length = array_fill(0, $rows + 1, array_fill(0, $columns + 1, 0));

        for ($i = $rows - 1; $i >= 0; $i--) {
            for ($j = $columns - 1; $j >= 0; $j--) {
                $length[$i][$j] = $old[$i] === $new[$j]
                    ? $length[$i + 1][$j + 1] + 1
                    : max($length[$i + 1][$j], $length[$i][$j + 1]);
            }
        }

        $lines = [];
        $i = $j = 0;

        while ($i < $rows && $j < $columns) {
            if ($old[$i] === $new[$j]) {
                $lines[] = ['type' => 'same', 'text' => $old[$i]];
                $i++;
                $j++;
            } elseif ($length[$i + 1][$j] >= $length[$i][$j + 1]) {
                $lines[] = ['type' => 'removed', 'text' => $old[$i++]];
            } else {
                $lines[] = ['type' => 'added', 'text' => $new[$j++]];
            }
        }

        return [...$lines, ...$this->lines('removed', array_slice($old, $i)), ...$this->lines('added', array_slice($new, $j))];
    }

    /**
     * @template T of 'same'|'removed'|'added'
     *
     * @param  T  $type
     * @param  list<string>  $texts
     * @return list<array{type: T, text: string}>
     */
    private function lines(string $type, array $texts): array
    {
        return array_map(static fn (string $text): array => ['type' => $type, 'text' => $text], $texts);
    }

    /**
     * Replace unchanged lines far from any change with one `skipped` marker.
     *
     * @param  list<array{type: 'same'|'removed'|'added', text: string}>  $lines
     * @return list<array{type: 'same'|'removed'|'added'|'skipped', text: string}>
     */
    private function collapse(array $lines): array
    {
        $keep = [];

        foreach ($lines as $index => $line) {
            if ($line['type'] !== 'same') {
                for ($near = $index - self::CONTEXT; $near <= $index + self::CONTEXT; $near++) {
                    $keep[$near] = true;
                }
            }
        }

        $collapsed = [];
        $skipping = false;

        foreach ($lines as $index => $line) {
            if (isset($keep[$index])) {
                $collapsed[] = $line;
                $skipping = false;
            } elseif (! $skipping) {
                $collapsed[] = ['type' => 'skipped', 'text' => ''];
                $skipping = true;
            }
        }

        return $collapsed;
    }
}
