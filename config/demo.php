<?php

use Database\Seeders\DemoSet;
use Database\Seeders\NeutralDemoSeeder;

return [

    /*
    |--------------------------------------------------------------------------
    | Public demo
    |--------------------------------------------------------------------------
    |
    | Only for a dedicated demo installation with synthetic data. When on:
    | sample content is seeded outside the local environment, the login page
    | offers a one-click demo administrator, every change (except signing in
    | and out) is refused, and `demo:reset` rebuilds the database every hour.
    | Never enable it on a client site: it signs anyone in as administrator.
    |
    */

    'enabled' => (bool) env('APP_DEMO', false),

    /*
    |--------------------------------------------------------------------------
    | Reset minute
    |--------------------------------------------------------------------------
    |
    | Minute of every hour at which the scheduler runs `demo:reset`. Give each
    | demo installation on one server its own, so they do not rebuild their
    | databases at the same moment.
    |
    */

    'reset_minute' => max(0, min(59, (int) env('DEMO_RESET_MINUTE', 0))),

    /*
    |--------------------------------------------------------------------------
    | Demo set
    |--------------------------------------------------------------------------
    |
    | Which sample content a demo installation shows. `seeder` is a key of
    | `seeders`; empty keeps the built-in feature showcase. Only seeding and
    | `demo:reset` read it, never a request. One installation, one set.
    | `seeders` holds `neutral` and every set that brings a
    | database/seeders/Demo/{Set}/set.php.
    |
    */

    'seeder' => env('DEMO_SEEDER'),

    'seeders' => DemoSet::discover(
        ['neutral' => NeutralDemoSeeder::class],
        dirname(__DIR__).'/database/seeders/Demo',
    ),

    /*
    |--------------------------------------------------------------------------
    | Photos of the demo sets
    |--------------------------------------------------------------------------
    |
    | Directory with one subdirectory per set. Photos are licensed files that
    | never enter this repository's Git: a set kept in its own repository
    | brings them along. A missing one is replaced by a generated placeholder.
    |
    */

    'images_path' => env('DEMO_IMAGES_PATH') ?: dirname(__DIR__).'/database/demo-images',

    /*
    |--------------------------------------------------------------------------
    | Offer link
    |--------------------------------------------------------------------------
    |
    | Address a demo set may link to for visitors who want a site like it. The
    | set adds its own name to the link, so an enquiry shows which demo it came
    | from. Empty means no link. Read only while seeding.
    |
    */

    'offer_url' => env('DEMO_OFFER_URL'),

];
