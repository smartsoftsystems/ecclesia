<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Infrastructure for offline sync + the church hierarchy.
 *
 * Every syncable table has: uuid id, unit_id (owning org unit, used for
 * scoping), version (optimistic concurrency), timestamps and soft deletes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('unit_levels', function (Blueprint $t) {
            $t->unsignedTinyInteger('rank')->primary();
            $t->string('key')->unique();
            $t->string('label');
            $t->timestamps();
        });

        Schema::create('org_units', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('parent_id')->nullable()->index();
            $t->uuid('unit_id')->nullable()->index(); // = parent_id; the unit that "owns" this record for scoping
            $t->unsignedTinyInteger('level');
            $t->string('name');
            $t->string('code')->nullable();
            $t->string('path', 1024)->index(); // materialized path "/root/child/self/"
            $t->string('patron_saint')->nullable();
            $t->string('address')->nullable();
            $t->string('phone')->nullable();
            $t->string('email')->nullable();
            $t->date('established_on')->nullable();
            $t->boolean('is_active')->default(true);
            $t->unsignedInteger('version')->default(1);
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('role_assignments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->uuid('unit_id')->index();
            $t->string('role');
            $t->timestamps();
            $t->unique(['user_id', 'unit_id', 'role']);
        });

        Schema::table('users', function (Blueprint $t) {
            $t->string('phone')->nullable()->after('email');
            $t->uuid('member_id')->nullable()->after('phone');
            $t->uuid('home_unit_id')->nullable()->after('member_id');
            $t->boolean('is_super_admin')->default(false)->after('home_unit_id');
        });

        // Append-only change feed. The auto-increment id is the sync cursor.
        Schema::create('sync_changes', function (Blueprint $t) {
            $t->id();
            $t->string('entity', 64);
            $t->uuid('record_id');
            $t->uuid('unit_id')->nullable();
            $t->string('owner_ref', 80)->nullable(); // e.g. "group:{uuid}", "user:{id}"
            $t->boolean('deleted')->default(false);
            $t->timestamp('created_at')->nullable();
            $t->index(['unit_id', 'id']);
            $t->index(['owner_ref', 'id']);
        });

        // Idempotency: each client mutation is applied exactly once.
        Schema::create('sync_mutations', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('device_id', 100)->nullable();
            $t->string('entity', 64);
            $t->uuid('record_id');
            $t->string('status', 20);
            $t->json('response')->nullable();
            $t->timestamps();
        });

        Schema::create('sync_conflicts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('device_id', 100)->nullable();
            $t->string('entity', 64);
            $t->uuid('record_id');
            $t->string('resolution', 30); // merged | rejected
            $t->unsignedInteger('client_base_version')->nullable();
            $t->unsignedInteger('server_version')->nullable();
            $t->json('client_data')->nullable();
            $t->json('server_data')->nullable();
            $t->timestamp('resolved_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_conflicts');
        Schema::dropIfExists('sync_mutations');
        Schema::dropIfExists('sync_changes');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['phone', 'member_id', 'home_unit_id', 'is_super_admin']));
        Schema::dropIfExists('role_assignments');
        Schema::dropIfExists('org_units');
        Schema::dropIfExists('unit_levels');
    }
};
