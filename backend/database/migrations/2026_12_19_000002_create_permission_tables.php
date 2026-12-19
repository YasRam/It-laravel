<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * spatie/laravel-permission tables, with "teams" turned on and the team being a location:
     * a user gets a role per location (model_has_roles.location_id).
     *
     * Roles are shared by every location (roles.location_id stays NULL). `base` is the kind of
     * account a role stands for (provider / user / viewer) and `built_in` protects the default roles.
     */
    public function up(): void
    {
        $tables = config('permission.table_names');
        $columns = config('permission.column_names');
        $team = $columns['team_foreign_key'];

        Schema::create($tables['permissions'], function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('name', 100);
            $table->string('guard_name', 50);
            $table->timestamps();
            $table->unique(['name', 'guard_name']);
        });

        Schema::create($tables['roles'], function (Blueprint $table) use ($team) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger($team)->nullable()->index();
            $table->string('name', 60);
            $table->string('guard_name', 50);
            $table->enum('base', ['provider', 'user', 'viewer'])->default('user');
            $table->boolean('built_in')->default(false);
            $table->timestamps();
            $table->unique([$team, 'name', 'guard_name']);
        });

        Schema::create($tables['model_has_permissions'], function (Blueprint $table) use ($tables, $columns, $team) {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger($columns['model_morph_key']);
            $table->unsignedBigInteger($team);
            $table->index([$columns['model_morph_key'], 'model_type'], 'model_has_permissions_model_id_model_type_index');
            $table->index($team, 'model_has_permissions_team_foreign_key_index');
            $table->foreign('permission_id')->references('id')->on($tables['permissions'])->cascadeOnDelete();
            $table->primary([$team, 'permission_id', $columns['model_morph_key'], 'model_type'], 'model_has_permissions_permission_model_type_primary');
        });

        Schema::create($tables['model_has_roles'], function (Blueprint $table) use ($tables, $columns, $team) {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger($columns['model_morph_key']);
            $table->unsignedBigInteger($team);
            $table->index([$columns['model_morph_key'], 'model_type'], 'model_has_roles_model_id_model_type_index');
            $table->index($team, 'model_has_roles_team_foreign_key_index');
            // A role in use cannot be deleted (the API says so first); a deleted location takes its assignments with it.
            $table->foreign('role_id')->references('id')->on($tables['roles'])->restrictOnDelete();
            $table->foreign($team)->references('id')->on('locations')->cascadeOnDelete();
            // One role per user and location.
            $table->primary([$team, $columns['model_morph_key'], 'model_type'], 'model_has_roles_role_model_type_primary');
        });

        Schema::create($tables['role_has_permissions'], function (Blueprint $table) use ($tables) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
            $table->foreign('permission_id')->references('id')->on($tables['permissions'])->cascadeOnDelete();
            $table->foreign('role_id')->references('id')->on($tables['roles'])->cascadeOnDelete();
            $table->primary(['permission_id', 'role_id'], 'role_has_permissions_permission_id_role_id_primary');
        });

        app('cache')->store(config('permission.cache.store') !== 'default' ? config('permission.cache.store') : null)
            ->forget(config('permission.cache.key'));
    }

    public function down(): void
    {
        $tables = config('permission.table_names');
        Schema::dropIfExists($tables['role_has_permissions']);
        Schema::dropIfExists($tables['model_has_roles']);
        Schema::dropIfExists($tables['model_has_permissions']);
        Schema::dropIfExists($tables['roles']);
        Schema::dropIfExists($tables['permissions']);
    }
};
