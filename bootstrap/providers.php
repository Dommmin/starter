<?php

use App\Providers\AdminSearchServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\AssistantChatE2eFakeProvider;
use App\Providers\FortifyServiceProvider;
use App\Providers\HorizonServiceProvider;
use App\Providers\PublicSearchServiceProvider;
use App\Providers\SitemapServiceProvider;

return [
    AppServiceProvider::class,
    AssistantChatE2eFakeProvider::class,
    AdminSearchServiceProvider::class,
    FortifyServiceProvider::class,
    HorizonServiceProvider::class,
    PublicSearchServiceProvider::class,
    SitemapServiceProvider::class,
];
