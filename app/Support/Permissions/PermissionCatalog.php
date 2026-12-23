<?php

namespace App\Support\Permissions;

use App\Data\Admin\Roles\PermissionSectionData;
use App\Enums\Permission;
use App\Models\Role;
use Illuminate\Support\Str;

/**
 * The closed set of permissions (and the generated resources) grouped into
 * the sections and levels a panel role is built from.
 *
 * A section is the part of the name before the dot; `panel.access` belongs to
 * none, because every role has it. Reserved permissions are left out, so no
 * role can be given one.
 */
final class PermissionCatalog
{
    private const array VIEW_ABILITIES = ['view_any', 'view', 'preview'];

    private const array FULL_ABILITIES = ['delete', 'force_delete', 'restore', 'view_trashed', 'import', 'export', 'send', 'manage'];

    /**
     * Labels of the built-in sections: the menu label where the section has
     * a menu entry.
     */
    private const array LABELS = [
        'system' => 'admin.roles.sections.system',
        'pages' => 'admin.pages.navLabel',
        'articles' => 'admin.articles.navLabel',
        'faqs' => 'admin.faqs.navLabel',
        'tags' => 'admin.tags.navLabel',
        'menu_items' => 'admin.navigation.navLabel',
        'home_sections' => 'admin.homeSections.navLabel',
        'media_assets' => 'admin.media.navLabel',
        'contact_messages' => 'admin.contact.navLabel',
        'contact_forms' => 'admin.contactForms.navLabel',
        'site_settings' => 'admin.nav.siteSettings',
        'projects' => 'admin.projects.navLabel',
        'services' => 'admin.services.navLabel',
        'redirects' => 'admin.redirects.navLabel',
        'comments' => 'admin.comments.navLabel',
        'newsletter' => 'admin.newsletter.navLabel',
        'audit_logs' => 'admin.audit.navLabel',
        'users' => 'admin.users.title',
        'roles' => 'admin.roles.sections.roles',
    ];

    /**
     * Sections in the order of the enum, then the generated resources and the
     * queue monitor, a tool for whoever maintains the site.
     *
     * @return list<PermissionSectionData>
     */
    public function sections(): array
    {
        $sections = [];

        foreach ($this->grouped() as $id => $names) {
            $view = array_values(array_filter($names, fn (string $name): bool => $this->isView($name)));
            $edit = [...$view, ...array_values(array_filter($names, fn (string $name): bool => ! $this->isView($name) && ! $this->isFull($name)))];
            $full = [...$edit, ...array_values(array_filter($names, fn (string $name): bool => $this->isFull($name)))];

            $sections[] = new PermissionSectionData($id, $this->label($id), $view, $edit, $full);
        }

        return $sections;
    }

    /**
     * A selection as a role stores it: whoever holds anything of a section
     * also lists and opens its records, and enters the panel. Names outside
     * the closed set are dropped.
     *
     * @param  list<string>  $names
     * @return list<string> Sorted, without duplicates.
     */
    public function normalize(array $names): array
    {
        $normalized = in_array(Permission::PanelAccess->value, $names, true) ? [Permission::PanelAccess->value] : [];

        foreach ($this->grouped() as $id => $section) {
            $selected = array_intersect($section, $names);

            if ($selected === []) {
                continue;
            }

            array_push(
                $normalized,
                Permission::PanelAccess->value,
                ...$selected,
                ...array_intersect($section, [$id.'.view_any', $id.'.view']),
            );
        }

        $normalized = array_values(array_unique($normalized));
        sort($normalized);

        return $normalized;
    }

    /**
     * The closed set: every name a role may hold.
     *
     * @return list<string>
     */
    public function names(): array
    {
        return [Permission::PanelAccess->value, ...array_merge(...array_values($this->grouped()))];
    }

    /**
     * What the editor shows of a role: its permissions within the closed set. A
     * name left behind by a removed resource cannot be selected or saved; the
     * grant check of RolePolicy counts it nevertheless.
     *
     * @return list<string> Sorted.
     */
    public function of(Role $role): array
    {
        $names = array_values(array_intersect($role->permissions->pluck('name')->all(), $this->names()));
        sort($names);

        return $names;
    }

    /**
     * @return array<string, list<string>>
     */
    private function grouped(): array
    {
        $names = array_diff(
            [...array_column(Permission::cases(), 'value'), ...GeneratedPermissions::names()],
            array_column(Permission::reserved(), 'value'),
        );
        $sections = [];

        foreach (array_unique($names) as $name) {
            if ($name === Permission::PanelAccess->value) {
                continue;
            }

            $id = $name === Permission::HorizonView->value ? 'system' : Str::before($name, '.');
            $sections[$id][] = $name;
        }

        $system = $sections['system'];
        unset($sections['system']);

        return [...$sections, 'system' => $system];
    }

    private function isView(string $name): bool
    {
        return ! $this->isFull($name) && in_array(Str::after($name, '.'), self::VIEW_ABILITIES, true);
    }

    /**
     * The queue monitor shows job payloads and retries jobs, so seeing it is
     * not a read level.
     */
    private function isFull(string $name): bool
    {
        return $name === Permission::HorizonView->value
            || in_array(Str::after($name, '.'), self::FULL_ABILITIES, true);
    }

    /**
     * A generated resource is labelled like its menu entry.
     */
    private function label(string $id): string
    {
        $key = self::LABELS[$id] ?? 'admin.'.Str::camel($id).'.navLabel';
        $label = __($key);

        return is_string($label) && $label !== $key ? $label : Str::headline($id);
    }
}
