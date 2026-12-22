<?php

namespace App\Console\Commands;

use App\Actions\Users\AssignUserRole;
use App\Concerns\ResolvesRoleArgument;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('app:user-role {email : The e-mail address of the user} {role? : The role to assign (admin|editor|viewer|none or the exact name of a panel role)}')]
#[Description('Assign or revoke the administration panel role of a user')]
class UserRoleCommand extends Command
{
    use ResolvesRoleArgument;

    /**
     * Execute the console command.
     */
    public function handle(AssignUserRole $assignUserRole): int
    {
        $emailArgument = $this->argument('email');
        $roleArgument = $this->argument('role');
        $email = $emailArgument;
        $role = $this->resolveRole(is_string($roleArgument) ? $roleArgument : self::NO_ROLE);

        if ($role === false) {
            return self::INVALID;
        }

        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $this->error(sprintf('No user found with e-mail "%s".', $email));

            return self::FAILURE;
        }

        $assignUserRole->handle($user, $role, actor: null);

        $this->info($role === null
            ? sprintf('Role revoked from %s.', $user->email)
            : sprintf('Role "%s" assigned to %s.', $role, $user->email));

        return self::SUCCESS;
    }
}
