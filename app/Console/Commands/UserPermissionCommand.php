<?php

namespace App\Console\Commands;

use App\Actions\Users\ChangeUserPermission;
use App\Enums\Permission;
use App\Models\CustomTheme;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;

#[Signature('app:user-permission {email : The e-mail address of the user} {permission : The reserved permission (themes.advanced)} {--revoke : Take the permission away}')]
#[Description('Grant or revoke a reserved permission that no panel role holds')]
class UserPermissionCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(ChangeUserPermission $changeUserPermission): int
    {
        $name = $this->argument('permission');
        $permission = Permission::tryFrom($name);

        if ($permission === null || ! in_array($permission, Permission::reserved(), true)) {
            $this->error(sprintf(
                'Unknown permission "%s". Allowed values: %s.',
                $name,
                implode(', ', array_column(Permission::reserved(), 'value')),
            ));

            return self::INVALID;
        }

        $email = $this->argument('email');
        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $this->error(sprintf('No user found with e-mail "%s".', $email));

            return self::FAILURE;
        }

        $isRevoked = (bool) $this->option('revoke');

        try {
            $changeUserPermission->handle($user, $permission, ! $isRevoked);
        } catch (PermissionDoesNotExist) {
            $this->error(sprintf(
                'The permission "%s" is not in the database yet. Run the migrations first: php artisan migrate',
                $permission->value,
            ));

            return self::FAILURE;
        }

        $this->info(sprintf(
            $isRevoked ? 'Permission "%s" revoked from %s.' : 'Permission "%s" granted to %s.',
            $permission->value,
            $user->email,
        ));

        if (! $isRevoked && ! $user->refresh()->can('advanced', CustomTheme::class)) {
            $this->warn(sprintf(
                'The account cannot use it yet: its role does not include "%s".',
                Permission::SiteSettingsUpdate->value,
            ));
        }

        return self::SUCCESS;
    }
}
