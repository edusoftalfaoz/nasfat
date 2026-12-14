<?php

namespace Database\Seeders;

use App\Support\PermissionRegistry;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Safe for production: it creates no users and no default passwords.
     * Create the first super admin with:  php artisan portal:create-admin
     */
    public function run(): void
    {
        PermissionRegistry::sync();
        PermissionRegistry::seedDefaultRoles();
    }
}
