<?php

namespace App\Enums;

/**
 * Closed set of destinations a home page action can point to. URLs are
 * resolved on the backend for the current locale; an unavailable target
 * (missing route, unpublished page) drops the action.
 */
enum HomeLinkTarget: string
{
    /** The contact section of the same page (`#contact`). */
    case Contact = 'contact';
    /** The portfolio section of the same page (`#portfolio`). */
    case Portfolio = 'portfolio';
    case Articles = 'articles';
    /** The public list of services. */
    case Services = 'services';
    /** The public list of projects (not the `#portfolio` section). */
    case Projects = 'projects';
    case Login = 'login';
    case Register = 'register';
    /** A published CMS page selected by `pageId`. */
    case Page = 'page';
    /** The embedded booking calendar; offered only while `BOOKING_URL` is valid. */
    case Booking = 'booking';
}
