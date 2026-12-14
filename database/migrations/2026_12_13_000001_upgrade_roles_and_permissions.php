<?php

use App\Support\PermissionRegistry;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('permissions', function (Blueprint $table) {
            if (! Schema::hasColumn('permissions', 'group')) {
                $table->string('group')->nullable()->index()->after('name');
            }
            if (! Schema::hasColumn('permissions', 'label')) {
                $table->string('label')->nullable()->after('group');
            }
        });

        Schema::table('roles', function (Blueprint $table) {
            if (! Schema::hasColumn('roles', 'description')) {
                $table->text('description')->nullable()->after('name');
            }
            if (! Schema::hasColumn('roles', 'is_system')) {
                $table->boolean('is_system')->default(false)->after('description');
            }
        });

        // Names must be unique. Guarded so a legacy table with duplicate rows can never block a deploy.
        foreach (['permissions', 'roles'] as $tableName) {
            try {
                Schema::table($tableName, fn (Blueprint $t) => $t->unique('name', "{$tableName}_name_unique"));
            } catch (\Throwable $e) {
                report($e);
            }
        }

        // Direct (per-user) permission grants, in addition to the ones inherited from roles.
        if (! Schema::hasTable('permission_user')) {
            Schema::create('permission_user', function (Blueprint $table) {
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('permission_id')->constrained('permissions')->cascadeOnDelete();
                $table->primary(['user_id', 'permission_id']);
            });
        }

        // Make the whole catalogue available immediately after `php artisan migrate`.
        PermissionRegistry::sync();
        PermissionRegistry::seedDefaultRoles();
    }

    public function down(): void
    {
        Schema::dropIfExists('permission_user');
    }
};
