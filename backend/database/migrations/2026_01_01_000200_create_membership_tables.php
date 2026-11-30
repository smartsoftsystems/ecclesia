<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private function syncColumns(Blueprint $t): void
    {
        $t->unsignedInteger('version')->default(1);
        $t->timestamps();
        $t->softDeletes();
    }

    public function up(): void
    {
        // Small Christian Communities (Jumuiya) - belong to a church/outstation.
        Schema::create('sccs', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('unit_id')->index();
            $t->string('name');
            $t->string('patron_saint')->nullable();
            $t->string('meeting_day')->nullable();
            $t->string('meeting_place')->nullable();
            $t->text('description')->nullable();
            $t->boolean('is_active')->default(true);
            $this->syncColumns($t);
        });

        Schema::create('families', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('unit_id')->index();
            $t->uuid('scc_id')->nullable()->index();
            $t->string('name');
            $t->uuid('head_member_id')->nullable();
            $t->string('phone')->nullable();
            $t->string('address')->nullable();
            $t->string('marriage_status')->nullable(); // church, customary, civil, none
            $t->text('notes')->nullable();
            $this->syncColumns($t);
        });

        Schema::create('members', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('unit_id')->index();
            $t->uuid('family_id')->nullable()->index();
            $t->uuid('scc_id')->nullable()->index();
            $t->string('member_no')->nullable()->index();
            $t->string('first_name');
            $t->string('middle_name')->nullable();
            $t->string('last_name');
            $t->string('baptismal_name')->nullable();
            $t->string('gender', 10)->nullable();
            $t->date('date_of_birth')->nullable();
            $t->string('phone')->nullable();
            $t->string('email')->nullable();
            $t->string('national_id')->nullable();
            $t->string('occupation')->nullable();
            $t->string('marital_status', 20)->nullable();
            $t->string('relationship_to_head', 30)->nullable();
            $t->date('baptism_date')->nullable();
            $t->string('baptism_place')->nullable();
            $t->date('first_communion_date')->nullable();
            $t->date('confirmation_date')->nullable();
            $t->date('marriage_date')->nullable();
            $t->string('status', 20)->default('active'); // active, inactive, transferred, deceased
            $t->text('notes')->nullable();
            $this->syncColumns($t);
        });

        Schema::create('groups', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('unit_id')->index(); // any level: diocese, deanery, parish, church
            $t->string('name');
            $t->string('category')->nullable(); // CWA, CMA, Youth, Choir, PMC, Legion of Mary...
            $t->text('description')->nullable();
            $t->string('meeting_schedule')->nullable();
            $t->date('founded_on')->nullable();
            $t->boolean('is_active')->default(true);
            $this->syncColumns($t);
        });

        Schema::create('group_members', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('unit_id')->index();
            $t->uuid('group_id')->index();
            $t->uuid('member_id')->index();
            $t->date('joined_on')->nullable();
            $t->string('status', 20)->default('active');
            $this->syncColumns($t);
        });

        // Moderator / Secretary / Treasurer etc. of a group or an SCC.
        Schema::create('leadership_positions', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('unit_id')->index();
            $t->string('owner_type', 20); // group | scc | org_unit
            $t->uuid('owner_id')->index();
            $t->uuid('member_id')->index();
            $t->string('role', 30);
            $t->date('start_date')->nullable();
            $t->date('end_date')->nullable();
            $t->boolean('is_current')->default(true);
            $this->syncColumns($t);
        });
    }

    public function down(): void
    {
        foreach (['leadership_positions', 'group_members', 'groups', 'members', 'families', 'sccs'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
