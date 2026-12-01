<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Seeded Administrator
    |--------------------------------------------------------------------------
    |
    | The first admin account that DatabaseSeeder creates. Deploys run
    | migrate:fresh --seed, so in production the email and password must come
    | from the environment: the seeder refuses to run without them. Outside
    | production the seeder falls back to dev-only defaults.
    |
    */

    'name' => env('ADMIN_NAME', 'Inventory System Admin'),

    'email' => env('ADMIN_EMAIL'),

    'password' => env('ADMIN_PASSWORD'),

];
