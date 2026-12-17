<?php

namespace App\Enums;

/**
 * What a sign-in with a provider account led to (see ResolveSocialUser).
 */
enum SocialLoginOutcome: string
{
    /** The provider account was linked before; its account signs in. */
    case LoggedIn = 'logged_in';

    /** A signed-in account linked the provider account. */
    case Linked = 'linked';

    /** A new account was created for a verified address. */
    case Created = 'created';

    /** The address belongs to an existing account; the person must sign in with the password first. */
    case NeedsPasswordLogin = 'needs_password_login';

    /** A new account would be needed, but registration is closed on this site. */
    case RegistrationClosed = 'registration_closed';

    /** Nothing happened: unverified address, provider account in use, or provider already linked. */
    case Rejected = 'rejected';
}
