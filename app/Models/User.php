<?php

namespace App\Models;

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Observers\UserCommentObserver;
use App\Support\Permissions\RoleLabel;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Sanctum\HasApiTokens;
use NotificationChannels\WebPush\HasPushSubscriptions;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property string|null $admin_locale
 * @property-read string|null $role
 * @property-read string|null $roleLabel
 * @property bool $comment_notifications
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password', 'admin_locale', 'comment_notifications'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token', 'comment_notifications', 'roles', 'permissions'])]
#[ObservedBy(UserCommentObserver::class)]
class User extends Authenticatable implements HasLocalePreference, MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasPushSubscriptions, HasRoles, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['comment_notifications' => true];

    protected static function booted(): void
    {
        // Both relations are polymorphic: no foreign key removes them.
        static::deleting(function (User $user): void {
            $user->pushSubscriptions()->delete();
            $user->notifications()->delete();
            $user->tokens()->delete();
        });
    }

    /**
     * The accessors to append to the model's array form.
     *
     * @var list<string>
     */
    protected $appends = [
        'two_factor_enabled',
        'role',
        'roleLabel',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'admin_locale' => 'string',
            'comment_notifications' => 'boolean',
        ];
    }

    /**
     * Get the user's preferred locale for notifications.
     */
    public function preferredLocale(): ?string
    {
        return $this->admin_locale ?: config('localization.admin_default', 'en');
    }

    /**
     * Determine whether the user has the given panel permission.
     *
     * A permission that does not exist in the database is denied. Every
     * environment follows the role of the account.
     */
    public function hasPermission(Permission|string $permission): bool
    {
        return $this->checkPermissionTo($permission instanceof Permission ? $permission->value : $permission);
    }

    /**
     * Whether the account meets the panel's sign-in requirements, which API
     * tokens of the account have to meet on every request too.
     */
    public function canUseContentApi(): bool
    {
        return $this->hasPermission(Permission::PanelAccess)
            && $this->hasVerifiedEmail()
            && (! config('fortify.require_two_factor_for_admin') || $this->two_factor_confirmed_at !== null);
    }

    /**
     * The name of the account's role, built-in or made in the panel; null
     * without a role.
     */
    public function panelRoleName(): ?string
    {
        $name = $this->relationLoaded('roles')
            ? $this->roles->first()?->getAttribute('name')
            : $this->roles()->value('name');

        return is_string($name) ? $name : null;
    }

    /**
     * The built-in role of the account; null without a role and for a role
     * made in the panel.
     */
    public function panelRole(): ?UserRole
    {
        $name = $this->panelRoleName();

        return $name === null ? null : UserRole::tryFrom($name);
    }

    /**
     * The role name for the UI and the shared `auth.user` prop.
     *
     * @return Attribute<string|null, never>
     */
    protected function role(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => $this->panelRoleName(),
        );
    }

    /**
     * The role as shown on screen. A classic accessor, because an appended
     * camelCase key is not resolved for `Attribute` accessors.
     */
    public function getRoleLabelAttribute(): ?string
    {
        $name = $this->panelRoleName();

        return $name === null ? null : RoleLabel::of($name);
    }

    /**
     * Determine whether two-factor authentication is enabled.
     *
     * @return Attribute<bool, never>
     */
    protected function twoFactorEnabled(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->hasEnabledTwoFactorAuthentication(),
        );
    }

    /**
     * Provider accounts (Google, GitHub) this account can sign in with.
     *
     * @return HasMany<SocialIdentity, $this>
     */
    public function socialIdentities(): HasMany
    {
        return $this->hasMany(SocialIdentity::class);
    }
}
