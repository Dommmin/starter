<?php

namespace App\Services\Content;

use Illuminate\Support\Str;
use InvalidArgumentException;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\GithubFlavoredMarkdownConverter;
use League\CommonMark\Node\Block\Paragraph;
use League\CommonMark\Node\Inline\Newline;
use League\CommonMark\Node\Inline\Text;
use League\CommonMark\Node\Node;
use League\CommonMark\Output\RenderedContentInterface;

/**
 * Markdown operations on the server: plain text and summary for SEO and the
 * quality report, link and media references, and the text segments used by
 * the AI translation, which never sees the markdown structure.
 *
 * The parser strips raw HTML and refuses unsafe links, so no caller has to
 * trust the stored markdown.
 */
final class MarkdownText
{
    private const array CONFIG = [
        'html_input' => 'strip',
        'allow_unsafe_links' => false,
    ];

    /** @var list<string> */
    private const array ALLOWED_SCHEMES = ['http', 'https', 'mailto'];

    /**
     * Line endings of the body normalised to LF, so snapshots, exports and
     * segment replacement see the same text on every platform.
     */
    public function normalize(string $markdown): string
    {
        return str_replace(["\r\n", "\r"], "\n", $markdown);
    }

    /**
     * HTML of the document without raw HTML or unsafe links.
     */
    public function toHtml(string $markdown): string
    {
        return $this->convert($markdown)->getContent();
    }

    public function plainText(string $markdown): string
    {
        $text = html_entity_decode(
            strip_tags($this->convert($markdown)->getContent()),
            ENT_QUOTES | ENT_HTML5,
            'UTF-8',
        );

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    public function summary(string $markdown, int $limit = 160): ?string
    {
        foreach ($this->parse($markdown)->children() as $node) {
            if (! $node instanceof Paragraph) {
                continue;
            }

            $text = trim((string) preg_replace('/\s+/u', ' ', $this->inlineText($node)));

            if ($text !== '') {
                return Str::limit($text, $limit, '…', preserveWords: true);
            }
        }

        return null;
    }

    /**
     * Absolute http(s) and mailto links of the document, in document order.
     *
     * @return list<string>
     */
    public function links(string $markdown): array
    {
        $links = [];

        $this->walk($this->parse($markdown), function (Node $node) use (&$links): void {
            if ($node instanceof Link && $this->isAllowedUrl($node->getUrl())) {
                $links[] = $node->getUrl();
            }
        });

        return $links;
    }

    /**
     * URLs of every image of the document, in document order.
     *
     * @return list<string>
     */
    public function imageUrls(string $markdown): array
    {
        $urls = [];

        $this->walk($this->parse($markdown), function (Node $node) use (&$urls): void {
            if ($node instanceof Image) {
                $urls[] = $node->getUrl();
            }
        });

        return $urls;
    }

    /**
     * Ids of the DAM images written as `![alt](media:<id>)`.
     *
     * @return list<int>
     */
    public function mediaIds(string $markdown): array
    {
        $ids = [];

        foreach ($this->imageUrls($markdown) as $url) {
            if (preg_match('/^media:(\d+)$/', $url, $matches) === 1) {
                $ids[] = (int) $matches[1];
            }
        }

        return $ids;
    }

    /**
     * Texts of all text nodes, depth first in document order. Code blocks
     * and inline code are not text nodes, so they are never translated.
     *
     * @return list<string>
     */
    public function segments(string $markdown): array
    {
        $segments = [];

        $this->walk($this->parse($markdown), function (Node $node) use (&$segments): void {
            if ($node instanceof Text) {
                $segments[] = $node->getLiteral();
            }
        });

        return $segments;
    }

    /**
     * The markdown with every text segment replaced in document order. The
     * new texts are written back into the source, so syntax, links and code
     * blocks stay exactly as they were. Anything that cannot be matched
     * safely is refused instead of guessed: escapes and entities, autolinks,
     * and a literal that also occurs in an earlier code block.
     *
     * @param  list<string>  $segments
     *
     * @throws InvalidArgumentException When the number of segments does not match, a segment is blank or the result would change the structure.
     */
    public function replace(string $markdown, array $segments): string
    {
        $source = $this->segments($markdown);

        if (count($segments) !== count($source)) {
            throw new InvalidArgumentException('The number of segments does not match the document.');
        }

        if (preg_match('/<https?:\/\//i', $markdown) === 1) {
            throw new InvalidArgumentException('Markdown with autolinks cannot be translated by segments.');
        }

        $result = '';
        $cursor = 0;
        $expected = [];

        foreach ($source as $index => $original) {
            $position = strpos($markdown, $original, $cursor);

            if ($position === false) {
                throw new InvalidArgumentException('A segment cannot be found in the source markdown.');
            }

            $replacement = $this->withSourceWhitespace($original, $segments[$index]);

            $result .= substr($markdown, $cursor, $position - $cursor).$replacement;
            $cursor = $position + strlen($original);
            $expected[] = $replacement;
        }

        $result .= substr($markdown, $cursor);

        if ($this->segments($result) !== $expected) {
            throw new InvalidArgumentException('The replaced markdown does not keep the original structure.');
        }

        return $result;
    }

    private function convert(string $markdown): RenderedContentInterface
    {
        return (new GithubFlavoredMarkdownConverter(self::CONFIG))->convert($markdown);
    }

    private function parse(string $markdown): Node
    {
        return $this->convert($markdown)->getDocument();
    }

    /**
     * @param  callable(Node): void  $visit
     */
    private function walk(Node $node, callable $visit): void
    {
        $visit($node);

        foreach ($node->children() as $child) {
            $this->walk($child, $visit);
        }
    }

    private function inlineText(Node $node): string
    {
        if ($node instanceof Text) {
            return $node->getLiteral();
        }

        if ($node instanceof Newline) {
            return ' ';
        }

        $text = '';

        foreach ($node->children() as $child) {
            $text .= $this->inlineText($child);
        }

        return $text;
    }

    private function isAllowedUrl(string $url): bool
    {
        return preg_match('/^([a-z][a-z0-9+.\-]*):/i', $url, $matches) === 1
            && in_array(strtolower($matches[1]), self::ALLOWED_SCHEMES, true);
    }

    private function withSourceWhitespace(string $source, string $translation): string
    {
        if (trim($source) === '') {
            return $source;
        }

        $translated = trim($translation);

        if ($translated === '') {
            throw new InvalidArgumentException('A translated segment is blank.');
        }

        $leading = substr($source, 0, strlen($source) - strlen(ltrim($source)));
        $trailing = substr($source, strlen(rtrim($source)));

        return $leading.$translated.$trailing;
    }
}
