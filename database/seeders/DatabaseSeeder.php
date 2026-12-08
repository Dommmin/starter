<?php

namespace Database\Seeders;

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
     * everywhere.
     */
    public function run(): void
    {
        $this->call(RolePermissionSeeder::class);

        if (DemoContent::samplesEnabled()) {
            if (! User::query()->where('email', DemoContent::USER_EMAIL)->exists()) {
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
}
