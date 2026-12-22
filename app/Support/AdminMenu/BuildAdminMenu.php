<?php

namespace App\Support\AdminMenu;

use App\Data\Admin\Menu\AdminMenuGroupData;
use App\Data\Admin\Menu\AdminMenuItemData;
use App\Models\User;

/**
 * The panel menu as the user may see it, translated into the current locale.
 */
class BuildAdminMenu
{
    public function __construct(private readonly RouteAccess $access) {}

    /**
     * @return array{groups: list<AdminMenuGroupData>, footer: list<AdminMenuItemData>}
     */
    public function handle(User $user): array
    {
        $groups = [];

        foreach (AdminMenu::groups() as $group) {
            $items = $this->items($user, $group['nodes']);

            if ($items === []) {
                continue;
            }

            $groups[] = new AdminMenuGroupData(
                id: $group['id'],
                label: $group['label'] === null ? null : $this->translate($group['label']),
                defaultOpen: $group['defaultOpen'],
                items: $items,
            );
        }

        return ['groups' => $groups, 'footer' => $this->items($user, AdminMenu::footer())];
    }

    /**
     * A hidden entry gives its place to the children the user may still open.
     *
     * @param  list<MenuNode>  $nodes
     * @return list<AdminMenuItemData>
     */
    private function items(User $user, array $nodes): array
    {
        $items = [];

        foreach ($nodes as $node) {
            $children = $this->items($user, $node->children);

            if (! $this->access->allows($user, $node->route)) {
                array_push($items, ...$children);

                continue;
            }

            $href = route($node->route, absolute: false);

            $items[] = new AdminMenuItemData(
                id: $node->id,
                label: $this->translate($node->label),
                href: $href,
                icon: $node->icon,
                keywords: $this->keywords($node),
                searchOnly: false,
                children: [...$children, ...$this->sections($node, $href)],
            );
        }

        return $items;
    }

    /**
     * @return list<AdminMenuItemData>
     */
    private function sections(MenuNode $node, string $href): array
    {
        $sections = [];

        foreach ($node->sections as $id => $label) {
            $sections[] = new AdminMenuItemData(
                id: $id,
                label: $this->translate($label),
                href: "{$href}#section-{$id}",
                icon: $node->icon,
                keywords: [],
                searchOnly: true,
                children: [],
            );
        }

        return $sections;
    }

    /**
     * @return list<string>
     */
    private function keywords(MenuNode $node): array
    {
        if ($node->keywords === null) {
            return [];
        }

        return array_values(array_filter(array_map(trim(...), explode(',', $this->translate($node->keywords)))));
    }

    private function translate(string $key): string
    {
        $translation = __($key);

        return is_string($translation) ? $translation : $key;
    }
}
