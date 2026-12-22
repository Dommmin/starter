<?php

namespace Database\Seeders;

use App\Actions\Home\EnsureHomeSections;
use App\Enums\Module;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database. Idempotent: a second run adds nothing.
     * The sample administrator and the sample content of every module are
     * created only in the local environment and on the public demo; legal
     * page templates, contact forms, menus and home sections exist
     * everywhere. With a demo set selected (config('demo.seeder')) the set
     * replaces the sample content.
     */
    public function run(): void
    {
        // Resolved first: an unknown key must fail before anything is written.
        $set = DemoContent::samplesEnabled() ? DemoSet::seeder() : null;

        if (! DemoContent::samplesEnabled() && filled(config('demo.seeder'))) {
            $this->command?->warn('DEMO_SEEDER is ignored: demo sets are seeded only locally and on the public demo.');
        }

        $this->call(RolePermissionSeeder::class);
        $this->call(NewsletterSeeder::class);

        if ($set !== null) {
            $this->seedSet($set);

            return;
        }

        if (DemoContent::samplesEnabled()) {
            $this->ensureAdministrator();

            $this->call([
                DemoUserSeeder::class,
                DemoMediaSeeder::class,
                PageSeeder::class,
                ArticleSeeder::class,
                TagSeeder::class,
                FaqSeeder::class,
                ContactMessageSeeder::class,
                SiteSettingsSeeder::class,
            ]);
        }

        $this->call(LegalPageSeeder::class);
        $this->call(ContactFormSeeder::class);
        $this->call(NavigationMenuSeeder::class);
        $this->call(HomeSectionSeeder::class);

        if (DemoContent::samplesEnabled()) {
            $this->call(DemoNavigationSeeder::class);
            $this->call(FeatureShowcaseSeeder::class);

            if (Module::Comments->isEnabled()) {
                $this->call(CommentSeeder::class);
            }
        }
    }

    /**
     * A demo set instead of the feature showcase: base data, the set, then
     * the defaults for what the set left out. The set runs before the menu
     * seeder, which fills only menus that are still empty; home sections the
     * set did not create are added disabled.
     *
     * @param  class-string<Seeder>  $set
     */
    private function seedSet(string $set): void
    {
        $this->ensureAdministrator();
        $this->call(LegalPageSeeder::class);
        $this->call(ContactFormSeeder::class);
        $this->call($set);
        $this->call(NavigationMenuSeeder::class);
        app(EnsureHomeSections::class)->handle();
    }

    /**
     * The sample administrator of the local environment and the public demo.
     */
    private function ensureAdministrator(): void
    {
        if (User::query()->where('email', DemoContent::USER_EMAIL)->exists()) {
            return;
        }

        // No factory: the public demo runs without dev dependencies (Faker).
        $administrator = new User;
        $administrator->forceFill([
            'name' => DemoContent::USER_NAME,
            'email' => DemoContent::USER_EMAIL,
            'email_verified_at' => now(),
            'password' => Str::password(32),
        ]);
        $administrator->save();
        $administrator->assignRole(UserRole::Admin->value);
    }
}
