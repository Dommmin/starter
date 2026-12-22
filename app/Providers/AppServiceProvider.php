<?php

namespace App\Providers;

use App\Enums\Permission;
use App\Models\Article;
use App\Models\ArticleTranslation;
use App\Models\Comment;
use App\Models\MediaAsset;
use App\Models\MenuItem;
use App\Models\NewsletterSetting;
use App\Models\Page;
use App\Models\PageTranslation;
use App\Models\User;
use App\Observers\ArticleOgImageObserver;
use App\Observers\NavigationCacheObserver;
use App\Observers\PageMenuAnchorObserver;
use App\Observers\ReactionTargetObserver;
use App\Policies\RolePolicy;
use App\Repositories\Settings\SiteSettingsRepository;
use App\Services\Localization\LocalizationConfig;
use App\Services\Localization\LocalizationManager;
use App\Services\Localization\LocalizedUrlGenerator;
use App\Services\Newsletter\NewsletterMailer;
use App\Services\ResponseCache\PageCache;
use App\Support\Assistant\AiCredentials;
use App\Support\Assistant\GuardAiEndpointRequests;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Spatie\LaravelTypeScriptTransformer\TypeScriptTransformerApplicationServiceProvider;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(AiCredentials::class);

        $this->app->singleton(LocalizationConfig::class, function () {
            $config = new LocalizationConfig;
            $config->validate();

            return $config;
        });

        $this->app->singleton(LocalizationManager::class, function ($app) {
            return new LocalizationManager($app->make(LocalizationConfig::class));
        });

        $this->app->singleton(LocalizedUrlGenerator::class, function ($app) {
            return new LocalizedUrlGenerator(
                $app->make(LocalizationConfig::class),
                $app->make(LocalizationManager::class),
            );
        });

        // Dev-only type generation (spatie/laravel-typescript-transformer is require-dev).
        if (class_exists(TypeScriptTransformerApplicationServiceProvider::class)) {
            $this->app->register(TypeScriptTransformerServiceProvider::class);
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureRateLimiting();
        $this->configureGates();
        Http::globalMiddleware(new GuardAiEndpointRequests);

        Event::listen(Logout::class, function (): void {
            if (session()->isStarted()) {
                session()->forget('admin_locale');
            }
        });

        $this->forgetSiteSettingsWhenMediaChanges();
        $this->configureNavigationCache();
        $this->clearPageCacheWhenContentChanges();
        $this->reloadPermissionsForEveryJob();
    }

    /**
     * spatie keeps the permission matrix in memory in a singleton, which a
     * queue worker never rebuilds: a revoked permission would last as long as
     * the worker. Only the memory is dropped, so a job reads the shared cache.
     */
    protected function reloadPermissionsForEveryJob(): void
    {
        Queue::before(fn () => $this->app->make(PermissionRegistrar::class)->clearPermissionsCollection());
    }

    /**
     * The rule of the assistant chat: panel access and the right to create a
     * page or an article. One definition for the routes, the queued job and
     * the navigation item.
     */
    protected function configureGates(): void
    {
        // The model belongs to the package, so the policy is not discovered.
        Gate::policy(Role::class, RolePolicy::class);

        Gate::define('use-assistant-chat', fn (User $user): bool => $user->hasPermission(Permission::PanelAccess)
            && ($user->can('create', Page::class) || $user->can('create', Article::class)));

        // One screen for both types; it lists only the types the user may see.
        Gate::define('view-trash', fn (User $user): bool => $user->can('viewTrashed', Page::class)
            || $user->can('viewTrashed', Article::class));
    }

    /**
     * Saving anything visitors can see empties the full-page cache, whether
     * the change comes from the panel, a command or a queued job.
     */
    protected function clearPageCacheWhenContentChanges(): void
    {
        Event::listen(
            ['eloquent.saved: *', 'eloquent.deleted: *', 'eloquent.restored: *'],
            function (string $event, array $payload): void {
                if (($payload[0] ?? null) instanceof Model) {
                    PageCache::clearForModel($payload[0]);
                }
            },
        );
    }

    /**
     * The cached site settings embed resolved logo and og:image URLs, so a
     * deleted, rescanned or re-rendered asset must rebuild them.
     */
    protected function forgetSiteSettingsWhenMediaChanges(): void
    {
        $forget = function (): void {
            DB::afterCommit(fn () => app(SiteSettingsRepository::class)->forget());
        };

        MediaAsset::updated($forget);
        MediaAsset::deleted($forget);
    }

    /**
     * Cached public menus depend on menu items and on the titles, slugs
     * and publication of their page/article targets. Anchors on a page are
     * deleted with that page.
     */
    protected function configureNavigationCache(): void
    {
        foreach ([MenuItem::class, Page::class, PageTranslation::class, Article::class, ArticleTranslation::class] as $model) {
            $model::observe(NavigationCacheObserver::class);
        }

        Page::observe(PageMenuAnchorObserver::class);
        Article::observe(ReactionTargetObserver::class);
        Article::observe(ArticleOgImageObserver::class);
        ArticleTranslation::observe(ArticleOgImageObserver::class);
        Comment::observe(ReactionTargetObserver::class);
    }

    /**
     * Public contact form limits, counted per hour in the cache only (the
     * limiter hashes its keys; no IP address or email is persisted), and the
     * per-IP limit of the stateless readiness probe and the per-user limit of
     * admin assistant suggestions.
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('contact', function (Request $request): array {
            $email = $request->input('email');
            $email = is_string($email) ? Str::lower(trim($email)) : '';

            return [
                Limit::perHour((int) config('contact.rate_limits.per_ip_per_hour'))
                    ->by('contact-ip|'.$request->ip()),
                Limit::perHour((int) config('contact.rate_limits.per_email_per_hour'))
                    ->by('contact-email|'.hash('sha256', $email)),
            ];
        });

        // The pace of the SES account, read from the panel settings per job.
        RateLimiter::for(NewsletterMailer::RATE_LIMITER, fn (): Limit => Limit::perSecond(
            max(1, NewsletterSetting::current()->ses_rate_per_second),
        ));

        RateLimiter::for('content-api', fn (Request $request): Limit => Limit::perMinute(30)
            ->by('content-api|'.$request->ip()));

        // As-you-type search fires a request per pause in typing.
        RateLimiter::for('search', fn (Request $request): Limit => Limit::perMinute(60)
            ->by('search|'.$request->ip()));

        RateLimiter::for('health', fn (Request $request): Limit => Limit::perMinute(
            max(1, (int) config('ops.health.rate_limit_per_minute')),
        )->by('health|'.$request->ip()));

        // The hourly ceiling bounds the mail one account can cause.
        RateLimiter::for('reactions', fn (Request $request): Limit => Limit::perMinute(30)
            ->by('reactions|'.$request->user()?->getAuthIdentifier()));

        RateLimiter::for('comments', fn (Request $request): array => [
            Limit::perMinute(5)->by('comments|'.$request->user()?->getAuthIdentifier()),
            Limit::perHour(30)->by('comments-hour|'.$request->user()?->getAuthIdentifier()),
        ]);

        RateLimiter::for('assistant', fn (Request $request): Limit => Limit::perMinute(
            max(1, (int) config('assistant.rate_limit_per_minute')),
        )->by('assistant|'.$request->user()?->getAuthIdentifier()));
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        Model::shouldBeStrict(! app()->isProduction());

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): Password => Password::min(8)
            ->max(128)
            ->mixedCase()
            ->letters()
            ->numbers()
            ->symbols()
            ->when(
                app()->isProduction(),
                fn (Password $rule): Password => $rule->uncompromised(),
            ),
        );
    }
}
