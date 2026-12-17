<?php

/*
| API tokens only: no cookie (SPA) authentication, so no session guard, no
| stateful domains and no CSRF cookie route.
*/
return [
    'routes' => false,
    'stateful' => [],
    'guard' => [],
];
