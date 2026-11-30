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
        Schema::create('finance_categories', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('unit_id')->nullable()->index(); // null = available everywhere
            $t->string('name');
            $t->string('type', 10); // income | expense
            $t->string('code')->nullable();
            $t->boolean('is_active')->default(true);
            $this->syncColumns($t);
        });

        // Each unit, group and SCC keeps its own independent books.
        Schema::create('accounts', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('unit_id')->index();
            $t->string('owner_type', 20); // org_unit | group | scc | project
            $t->uuid('owner_id')->index();
            $t->string('name');
            $t->string('type', 20)->default('cash'); // cash | bank | mobile_money | petty_cash
            $t->string('bank_name')->nullable();
            $t->string('account_number')->nullable();
            $t->string('currency', 3)->default('KES');
            $t->decimal('opening_balance', 14, 2)->default(0);
            $t->date('opening_date')->nullable();
            $t->boolean('is_active')->default(true);
            $this->syncColumns($t);
        });

        Schema::create('transactions', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('unit_id')->index();
            $t->uuid('account_id')->index();
            $t->string('type', 20); // income | expense | transfer_in | transfer_out
            $t->uuid('category_id')->nullable()->index();
            $t->decimal('amount', 14, 2);
            $t->date('txn_date')->index();
            $t->string('description')->nullable();
            $t->string('reference')->nullable();
            $t->string('payment_method', 20)->nullable(); // cash | mpesa | bank | cheque
            $t->string('party_name')->nullable(); // payer or payee
            $t->uuid('member_id')->nullable();
            $t->uuid('project_id')->nullable()->index();
            $t->uuid('contribution_id')->nullable()->index();
            $t->uuid('transfer_id')->nullable()->index(); // pairs the two legs of a transfer
            $t->string('status', 10)->default('posted'); // posted | void
            $t->foreignId('recorded_by')->nullable();
            $this->syncColumns($t);
        });

        Schema::create('projects', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('unit_id')->index();
            $t->string('owner_type', 20); // org_unit | group | scc
            $t->uuid('owner_id')->index();
            $t->string('code')->nullable();
            $t->string('name');
            $t->text('description')->nullable();
            $t->string('category')->nullable(); // construction, renovation, education, welfare, equipment
            $t->string('status', 20)->default('proposed');
            $t->string('priority', 10)->default('medium');
            $t->date('planned_start')->nullable();
            $t->date('planned_end')->nullable();
            $t->date('actual_start')->nullable();
            $t->date('actual_end')->nullable();
            $t->decimal('budget_amount', 14, 2)->default(0);
            $t->decimal('funding_target', 14, 2)->default(0);
            $t->uuid('account_id')->nullable();
            $t->uuid('manager_member_id')->nullable();
            $t->unsignedTinyInteger('progress')->default(0);
            $t->text('objectives')->nullable();
            $this->syncColumns($t);
        });

        Schema::create('project_budget_items', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('unit_id')->index();
            $t->uuid('project_id')->index();
            $t->string('item');
            $t->string('category')->nullable(); // materials, labour, professional fees...
            $t->decimal('quantity', 12, 2)->default(1);
            $t->decimal('unit_cost', 14, 2)->default(0);
            $t->string('notes')->nullable();
            $this->syncColumns($t);
        });

        Schema::create('project_milestones', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('unit_id')->index();
            $t->uuid('project_id')->index();
            $t->string('title');
            $t->text('description')->nullable();
            $t->date('due_date')->nullable();
            $t->date('completed_on')->nullable();
            $t->string('status', 20)->default('pending'); // pending | in_progress | done | blocked
            $t->unsignedTinyInteger('weight')->default(1);
            $t->string('responsible')->nullable();
            $this->syncColumns($t);
        });

        Schema::create('project_funding_sources', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('unit_id')->index();
            $t->uuid('project_id')->index();
            $t->string('source_name');
            $t->string('source_type', 20); // internal | grant | donor | fundraiser | loan
            $t->decimal('amount_committed', 14, 2)->default(0);
            $t->decimal('amount_received', 14, 2)->default(0);
            $t->date('expected_on')->nullable();
            $t->string('notes')->nullable();
            $this->syncColumns($t);
        });

        // Causes people give to: a project, a harambee, an appeal, tithe...
        Schema::create('campaigns', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('unit_id')->index();
            $t->string('owner_type', 20)->default('org_unit');
            $t->uuid('owner_id')->nullable();
            $t->uuid('project_id')->nullable()->index();
            $t->uuid('account_id')->nullable(); // contributions post into this account
            $t->uuid('category_id')->nullable();
            $t->string('name');
            $t->string('type', 20)->default('general'); // general | project | harambee | appeal | tithe | thanksgiving
            $t->text('description')->nullable();
            $t->decimal('target_amount', 14, 2)->default(0);
            $t->date('start_date')->nullable();
            $t->date('end_date')->nullable();
            $t->string('status', 10)->default('active'); // active | closed
            $this->syncColumns($t);
        });

        Schema::create('donors', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('unit_id')->index();
            $t->string('type', 20)->default('individual'); // individual | family | organization | group | scc
            $t->uuid('member_id')->nullable()->index();
            $t->uuid('family_id')->nullable();
            $t->string('name');
            $t->string('phone')->nullable();
            $t->string('email')->nullable();
            $t->string('address')->nullable();
            $t->boolean('is_anonymous')->default(false);
            $this->syncColumns($t);
        });

        Schema::create('pledges', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('unit_id')->index();
            $t->uuid('campaign_id')->index();
            $t->uuid('donor_id')->index();
            $t->decimal('amount', 14, 2);
            $t->date('pledge_date');
            $t->date('due_date')->nullable();
            $t->string('status', 15)->default('open'); // open | fulfilled | cancelled
            $t->string('notes')->nullable();
            $this->syncColumns($t);
        });

        Schema::create('contributions', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('unit_id')->index();
            $t->uuid('campaign_id')->index();
            $t->uuid('donor_id')->nullable()->index();
            $t->uuid('pledge_id')->nullable()->index();
            $t->decimal('amount', 14, 2);
            $t->date('contribution_date')->index();
            $t->string('payment_method', 20)->default('cash');
            $t->string('reference')->nullable();
            $t->string('receipt_no')->nullable();
            $t->uuid('account_id')->nullable();
            $t->uuid('transaction_id')->nullable(); // auto-posted finance entry
            $t->string('in_kind_description')->nullable();
            $t->string('notes')->nullable();
            $this->syncColumns($t);
        });
    }

    public function down(): void
    {
        foreach (['contributions', 'pledges', 'donors', 'campaigns', 'project_funding_sources', 'project_milestones',
            'project_budget_items', 'projects', 'transactions', 'accounts', 'finance_categories'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
