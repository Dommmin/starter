<?php

namespace App\Console\Commands;

use App\Actions\Content\DeleteArticle;
use App\Actions\Content\DeletePage;
use App\Actions\Home\EnsureHomeSections;
use App\Actions\Users\AssignUserRole;
use App\Actions\Users\DeleteUser;
use App\Enums\AiProvider;
use App\Enums\HomeSectionType;
use App\Enums\MediaStatus;
use App\Enums\UserRole;
use App\Models\AiSetting;
use App\Models\Article;
use App\Models\Comment;
use App\Models\ContactMessage;
use App\Models\HomeSection;
use App\Models\MediaAsset;
use App\Models\Page;
use App\Models\User;
use Database\Seeders\HomeSectionSeeder;
use Database\Seeders\NeutralDemoSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;

#[Signature('app:e2e-prepare {--client-host= : Host name of the E2E browser container whose contact rate limit is reset} {--accounts-only : Prepare only the admin and editor accounts and leave the content alone (demo sets)} {--admin-name= : Display name of the admin account (screenshots of a demo)} {--admin-locale= : Admin panel language of the admin account (screenshots of a demo)}')]
#[Description('Prepare synthetic accounts and clean data of previous browser E2E runs (local/testing only)')]
class PrepareE2eCommand extends Command
{
    private const int MIN_PASSWORD_LENGTH = 12;

    /**
     * Execute the console command.
     */
    public function handle(AssignUserRole $assignUserRole, DeletePage $deletePage, DeleteArticle $deleteArticle, DeleteUser $deleteUser, EnsureHomeSections $ensureHomeSections): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('E2E data may be prepared only in the local or testing environment.');

            return self::FAILURE;
        }

        if (config('fortify.require_two_factor_for_admin')) {
            $this->error('The E2E suite signs in without TOTP: set ADMIN_REQUIRE_TWO_FACTOR=false in the local environment.');

            return self::FAILURE;
        }

        $password = config('e2e.password');

        if (! is_string($password) || strlen($password) < self::MIN_PASSWORD_LENGTH) {
            $this->error(sprintf('Set E2E_PASSWORD (at least %d characters); `make e2e` generates one per run.', self::MIN_PASSWORD_LENGTH));

            return self::FAILURE;
        }

        $admin = $this->prepareUser(
            (string) config('e2e.admin_email'),
            (string) ($this->option('admin-name') ?: 'E2E Admin'),
            $password,
            $this->option('admin-locale') ?: null,
        );
        $editor = $this->prepareUser((string) config('e2e.editor_email'), 'E2E Editor', $password);

        $assignUserRole->handle($admin, UserRole::Admin->value, actor: null);
        $assignUserRole->handle($editor, UserRole::Editor->value, actor: null);

        if ($this->option('accounts-only')) {
            $this->info(sprintf('E2E accounts ready (%s, %s); content left as it was.', $admin->email, $editor->email));

            return self::SUCCESS;
        }

        // The comment journey expects a reader whose first comment still waits.
        $reader = $this->prepareUser((string) config('e2e.reader_email'), 'E2E Reader', $password);
        Comment::query()->where('user_id', $reader->id)->delete();

        $deletedPages = $this->deletePreviousPages($deletePage, $admin);
        $deletedArticles = $this->deletePreviousArticles($deleteArticle, $admin);
        $deletedUsers = $this->deletePreviousUsers($deleteUser, $admin);
        $deletedMessages = ContactMessage::query()
            ->where('email', 'like', config('e2e.slug_prefix').'%@example.test')
            ->delete();

        $this->prepareCatalog();
        $this->prepareMaterialFile();

        $this->prepareAssistantChat();

        $createdSections = $this->ensureHomeSections($ensureHomeSections);

        $this->resetContactRateLimit();

        $this->info(sprintf(
            'E2E accounts ready (%s, %s); created %d home section(s); removed %d page(s), %d article(s), %d user(s) and %d contact message(s) of previous runs.',
            $admin->email,
            $editor->email,
            $createdSections,
            $deletedPages,
            $deletedArticles,
            $deletedUsers,
            $deletedMessages,
        ));

        return self::SUCCESS;
    }

    /**
     * The material journey attaches a scanned PDF from the media library; an
     * empty E2E database has none, so one synthetic file is kept ready.
     */
    private function prepareMaterialFile(): void
    {
        $uuid = '00000000-0000-4000-8000-00000000e2e1';
        $path = "{$uuid}/original.pdf";
        $content = "%PDF-1.4\n% E2E material\n%%EOF\n";

        Storage::disk('media')->put($path, $content);

        (MediaAsset::query()->where('uuid', $uuid)->first() ?? new MediaAsset)->forceFill([
            'uuid' => $uuid,
            'disk' => 'media',
            'path' => $path,
            'original_name' => 'e2e-material.pdf',
            'mime' => 'application/pdf',
            'size' => strlen($content),
            'checksum' => hash('sha256', $content),
            'status' => MediaStatus::Clean,
        ])->save();
    }

    /**
     * The assistant chat journey answers with a faked model
     * (assistant.chat.e2e_fake), so it needs a configured provider to get
     * past the availability check; the key is a placeholder that is never
     * sent anywhere. Nothing is stored while the flag is off.
     */
    private function prepareAssistantChat(): void
    {
        if (config('assistant.chat.e2e_fake') !== true) {
            return;
        }

        $setting = AiSetting::query()->find(AiSetting::SINGLETON_ID) ?? new AiSetting;

        $setting->forceFill([
            'id' => AiSetting::SINGLETON_ID,
            'provider' => AiProvider::Anthropic,
            'model' => 'claude-haiku-4-5',
            'url' => null,
            'region' => null,
            'api_key' => 'e2e-fake-key',
            'updated_by' => null,
        ])->save();
    }

    private function prepareUser(string $email, string $name, string $password, ?string $adminLocale = null): User
    {
        $user = User::query()->firstOrNew(['email' => $email]);

        $user->forceFill([
            'name' => $name,
            'password' => $password,
            'email_verified_at' => now(),
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'admin_locale' => $adminLocale,
        ])->save();

        return $user;
    }

    private function deletePreviousPages(DeletePage $deletePage, User $actor): int
    {
        $pages = Page::query()
            ->whereHas('translations', fn ($query) => $query->where('slug', 'like', config('e2e.slug_prefix').'%'))
            ->get();

        foreach ($pages as $page) {
            $deletePage->handle($page, $actor);
        }

        return $pages->count();
    }

    /**
     * The catalog journey (home → project → service → contact) uses the
     * neutral demo set: its services, projects and images, shown in the
     * portfolio section of the English and the Polish home page, with its
     * price list and enquiry form. The other sections stay the landing ones
     * the home journeys expect.
     */
    private function prepareCatalog(): void
    {
        $set = new NeutralDemoSeeder;
        $set->catalog();
        $set->enquiry();

        foreach (NeutralDemoSeeder::LOCALES as $locale) {
            HomeSection::query()->updateOrCreate(
                ['locale' => $locale, 'type' => HomeSectionType::Portfolio],
                ['position' => HomeSectionType::Portfolio->defaultPosition(), 'enabled' => true, 'content' => $set->portfolio($locale)],
            );
        }
    }

    /**
     * The home journeys expect the demo landing sections (hero, features,
     * contact form, CTA). A freshly migrated database (CI) has none; existing
     * sections are never changed (EnsureHomeSections is idempotent).
     */
    private function ensureHomeSections(EnsureHomeSections $ensureHomeSections): int
    {
        return $ensureHomeSections->handle(
            HomeSectionSeeder::landingContent(...),
            HomeSectionSeeder::ENABLED_TYPES,
        );
    }

    private function deletePreviousArticles(DeleteArticle $deleteArticle, User $actor): int
    {
        $articles = Article::query()
            ->whereHas('translations', fn ($query) => $query->where('slug', 'like', config('e2e.slug_prefix').'%'))
            ->get();

        foreach ($articles as $article) {
            $deleteArticle->handle($article, $actor);
        }

        return $articles->count();
    }

    /**
     * Accounts invited by the user management journey (`e2e-user-*`); the
     * prepared admin and editor accounts never match the pattern.
     */
    private function deletePreviousUsers(DeleteUser $deleteUser, User $actor): int
    {
        $users = User::query()
            ->where('email', 'like', config('e2e.slug_prefix').'user-%@example.test')
            ->get();

        foreach ($users as $user) {
            $deleteUser->handle($actor, $user);
        }

        return $users->count();
    }

    /**
     * The contact form allows a few messages per IP and hour; repeated local
     * runs would otherwise hit the limit. Keys follow the named `contact`
     * limiter (see AppServiceProvider and ThrottleRequests).
     */
    private function resetContactRateLimit(): void
    {
        $host = $this->option('client-host');

        if (! is_string($host) || $host === '') {
            return;
        }

        $addresses = gethostbynamel($host);

        if ($addresses === false) {
            $this->warn(sprintf('Host "%s" could not be resolved; the contact rate limit was not reset.', $host));

            return;
        }

        foreach ($addresses as $address) {
            RateLimiter::clear(md5('contact'.'contact-ip|'.$address));
        }
    }
}
