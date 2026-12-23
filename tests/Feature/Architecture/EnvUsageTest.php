<?php

declare(strict_types=1);

use Pest\Arch\Repositories\ObjectsRepository;

// env() tylko w plikach config/: po `php artisan config:cache` env() poza nimi zwraca null.
arch('kod aplikacji czyta konfigurację przez config(), nie env()')
    ->expect('App')
    ->not->toUse('env');

// Pest trzyma rozebrane pliki całego `app` (ok. 150 MB) w statycznym polu do
// końca procesu; żaden inny test z nich nie korzysta.
afterAll(function (): void {
    new ReflectionProperty(ObjectsRepository::class, 'instance')->setValue(null, null);
    gc_collect_cycles();
});
