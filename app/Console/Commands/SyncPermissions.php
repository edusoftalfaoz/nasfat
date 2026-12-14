<?php

namespace App\Console\Commands;

use App\Support\PermissionRegistry;
use Illuminate\Console\Command;

class SyncPermissions extends Command
{
    protected $signature = 'permissions:sync {--prune : Delete permissions that are no longer in config/permissions.php}';

    protected $description = 'Sync the permission catalogue (config/permissions.php) into the database';

    public function handle(): int
    {
        $r = PermissionRegistry::sync((bool) $this->option('prune'));
        PermissionRegistry::seedDefaultRoles();

        $this->info("Permissions synced: {$r['created']} created, {$r['updated']} updated, {$r['pruned']} pruned.");

        return self::SUCCESS;
    }
}
