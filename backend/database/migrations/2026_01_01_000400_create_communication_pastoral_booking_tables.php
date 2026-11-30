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
        Schema::create('announcements', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('unit_id')->index();
            $t->uuid('group_id')->nullable()->index(); // optional: only for a group
            $t->string('title');
            $t->text('body');
            $t->string('category', 20)->default('general'); // general | liturgy | notice | obituary | wedding_banns
            $t->timestamp('publish_at')->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->boolean('is_pinned')->default(false);
            $t->string('author_name')->nullable();
            $this->syncColumns($t);
        });

        Schema::create('events', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('unit_id')->index();
            $t->uuid('group_id')->nullable()->index();
            $t->string('title');
            $t->text('description')->nullable();
            $t->string('type', 20)->default('activity'); // mass | meeting | retreat | fundraiser | activity | sacrament
            $t->string('location')->nullable();
            $t->dateTime('starts_at')->index();
            $t->dateTime('ends_at')->nullable();
            $t->boolean('all_day')->default(false);
            $t->string('recurrence', 10)->default('none'); // none | weekly | monthly
            $t->string('contact')->nullable();
            $t->string('status', 15)->default('scheduled'); // scheduled | cancelled | completed
            $this->syncColumns($t);
        });

        Schema::create('liturgical_days', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('unit_id')->nullable()->index(); // null = universal
            $t->date('date')->index();
            $t->string('season', 20);
            $t->string('celebration')->nullable();
            $t->string('rank', 20)->nullable(); // solemnity | feast | memorial | optional_memorial | weekday | sunday
            $t->string('color', 10)->nullable();
            $t->string('sunday_cycle', 1)->nullable(); // A B C
            $t->string('weekday_cycle', 2)->nullable(); // I II
            $t->string('first_reading')->nullable();
            $t->string('responsorial_psalm')->nullable();
            $t->string('second_reading')->nullable();
            $t->string('gospel_acclamation')->nullable();
            $t->string('gospel')->nullable();
            $t->text('readings_text')->nullable();
            $t->text('reflection')->nullable();
            $t->string('reflection_author')->nullable();
            $this->syncColumns($t);
        });

        Schema::create('service_types', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('unit_id')->index();
            $t->string('name');
            $t->string('code', 30)->nullable(); // mass_intention, baptism, marriage, funeral, confession...
            $t->text('description')->nullable();
            $t->text('requirements')->nullable();
            $t->unsignedSmallInteger('duration_minutes')->default(30);
            $t->decimal('suggested_offering', 10, 2)->default(0);
            $t->unsignedSmallInteger('lead_time_days')->default(0);
            $t->boolean('requires_slot')->default(false);
            $t->boolean('is_active')->default(true);
            $this->syncColumns($t);
        });

        // Priest-office availability windows that faithful can book into.
        Schema::create('service_slots', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('unit_id')->index();
            $t->uuid('service_type_id')->nullable()->index();
            $t->string('officiant')->nullable();
            $t->date('date')->index();
            $t->time('start_time');
            $t->time('end_time');
            $t->unsignedSmallInteger('capacity')->default(1);
            $t->string('location')->nullable();
            $t->boolean('is_open')->default(true);
            $this->syncColumns($t);
        });

        Schema::create('bookings', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('unit_id')->index();
            $t->uuid('service_type_id')->index();
            $t->uuid('slot_id')->nullable()->index();
            $t->string('booking_no')->nullable();
            $t->foreignId('requested_by')->nullable();
            $t->uuid('member_id')->nullable();
            $t->string('requester_name');
            $t->string('phone')->nullable();
            $t->string('email')->nullable();
            $t->date('preferred_date')->nullable();
            $t->string('preferred_time', 5)->nullable();
            $t->text('details')->nullable(); // e.g. Mass intention text, names of couple
            $t->string('status', 15)->default('pending'); // pending | approved | rescheduled | declined | completed | cancelled
            $t->dateTime('scheduled_at')->nullable();
            $t->string('officiant')->nullable();
            $t->decimal('offering_amount', 10, 2)->default(0);
            $t->text('office_notes')->nullable();
            $this->syncColumns($t);
        });
    }

    public function down(): void
    {
        foreach (['bookings', 'service_slots', 'service_types', 'liturgical_days', 'events', 'announcements'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
