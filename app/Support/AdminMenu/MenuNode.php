<?php

namespace App\Support\AdminMenu;

/**
 * One entry of the panel menu. The permission is not repeated here: it comes
 * from the middleware of the route the entry leads to.
 */
final class MenuNode
{
    /** @var list<self> */
    public private(set) array $children = [];

    /** @var array<string, string> anchor id => translation key */
    public private(set) array $sections = [];

    public private(set) ?string $keywords = null;

    private function __construct(
        public readonly string $id,
        public readonly string $label,
        public readonly string $route,
        public readonly string $icon,
    ) {}

    /**
     * @param  string  $label  Translation key of the label.
     * @param  string  $route  Name of a route without record parameters.
     * @param  string  $icon  Kebab-case lucide icon name.
     */
    public static function make(string $id, string $label, string $route, string $icon): self
    {
        return new self($id, $label, $route, $icon);
    }

    public function children(self ...$nodes): self
    {
        $clone = clone $this;
        $clone->children = array_values($nodes);

        return $clone;
    }

    /**
     * Parts of the screen (`#section-{id}`) that only the search lists.
     *
     * @param  array<string, string>  $sections  anchor id => translation key
     */
    public function sections(array $sections): self
    {
        $clone = clone $this;
        $clone->sections = $sections;

        return $clone;
    }

    /**
     * Extra words the search matches, as one comma-separated translation.
     */
    public function keywords(string $translationKey): self
    {
        $clone = clone $this;
        $clone->keywords = $translationKey;

        return $clone;
    }
}
