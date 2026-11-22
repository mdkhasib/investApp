<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('businesses', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('type')->default('business'); // business | individual | shop
            $table->string('owner_name')->nullable();
            $table->string('phone')->nullable()->index();
            $table->string('category')->nullable()->index();
            $table->string('area')->nullable()->index();
            $table->string('address')->nullable();
            $table->string('trade_license')->nullable();
            $table->string('tin')->nullable();
            $table->unsignedSmallInteger('years_in_operation')->nullable();
            $table->boolean('is_verified')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('claimed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('claim_status')->default('none'); // none | pending | approved | rejected
            $table->decimal('risk_score', 5, 2)->nullable();
            $table->string('risk_level')->default('unrated'); // low | medium | high | very_high | unrated
            $table->string('risk_override_level')->nullable();
            $table->string('risk_override_reason')->nullable();
            $table->string('recommendation')->default('not_enough_data');
            $table->text('recommendation_reason')->nullable();
            $table->timestamps();
        });

        Schema::create('business_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('type'); // trade_license | tin | address | ownership | other
            $table->string('path');
            $table->string('original_name')->nullable();
            $table->string('status')->default('pending'); // pending | verified | rejected
            $table->string('admin_note')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('groups', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->foreignId('admin_id')->constrained('users');
            $table->decimal('admin_fee_percent', 5, 2)->default(0);
            $table->string('status')->default('active'); // active | closed
            $table->timestamps();
        });

        Schema::create('investments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete(); // owner / group admin
            $table->foreignId('business_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('group_id')->nullable()->constrained('groups')->cascadeOnDelete();
            $table->string('type')->default('individual'); // individual | group
            $table->string('title');
            $table->date('start_date');
            $table->unsignedSmallInteger('duration_months');
            $table->string('contact_name')->nullable();
            $table->string('contact_phone')->nullable();
            $table->unsignedTinyInteger('payment_day')->default(1);
            $table->string('status')->default('active'); // active | completed | written_off
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('investment_terms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('investment_id')->constrained()->cascadeOnDelete();
            // fixed_percent | fixed_amount | profit_share | lump_sum | installment
            $table->string('deal_type');
            $table->decimal('rate_percent', 8, 4)->nullable();
            $table->decimal('fixed_amount', 15, 2)->nullable();
            $table->decimal('expected_monthly_profit', 15, 2)->nullable(); // base for profit_share
            $table->decimal('maturity_amount', 15, 2)->nullable(); // lump_sum / installment total return
            $table->unsignedSmallInteger('installments')->nullable();
            $table->timestamps();
        });

        Schema::create('payment_schedule', function (Blueprint $table) {
            $table->id();
            $table->foreignId('investment_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('seq');
            $table->date('due_date')->index();
            $table->decimal('expected_profit', 15, 2)->default(0);
            $table->decimal('expected_principal', 15, 2)->default(0);
            $table->decimal('expected_amount', 15, 2)->default(0);
            $table->decimal('received_amount', 15, 2)->default(0);
            $table->date('last_paid_on')->nullable();
            // upcoming | paid | partial | late | overdue | missed
            $table->string('status')->default('upcoming');
            $table->timestamp('reminded_3d_at')->nullable();
            $table->timestamp('reminded_due_at')->nullable();
            $table->timestamp('reminded_overdue_at')->nullable();
            $table->timestamps();
        });

        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('investment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('schedule_id')->nullable()->constrained('payment_schedule')->nullOnDelete();
            // investment | profit | principal_return | penalty_bonus | loss_writeoff
            $table->string('type');
            $table->decimal('amount', 15, 2);
            $table->date('paid_on');
            $table->string('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->morphs('documentable'); // Investment or Group
            $table->string('name');
            $table->string('path');
            $table->string('mime')->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('group_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('phone');
            $table->string('display_name')->nullable();
            $table->string('status')->default('invited'); // invited | accepted | declined | left | removed
            $table->decimal('contribution', 15, 2)->default(0);
            $table->timestamp('contribution_confirmed_at')->nullable();
            $table->boolean('is_admin')->default(false);
            $table->timestamp('joined_at')->nullable();
            $table->timestamps();
            $table->unique(['group_id', 'phone']);
        });

        Schema::create('group_share_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('version');
            $table->date('effective_from');
            $table->string('reason')->nullable();
            $table->timestamps();
        });

        Schema::create('group_share_version_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('share_version_id')->constrained('group_share_versions')->cascadeOnDelete();
            $table->foreignId('group_member_id')->constrained('group_members')->cascadeOnDelete();
            $table->decimal('contribution', 15, 2);
            $table->decimal('share_percent', 9, 6);
        });

        Schema::create('group_ledger', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('schedule_id')->nullable()->constrained('payment_schedule')->nullOnDelete();
            $table->foreignId('reverses_id')->nullable()->constrained('group_ledger')->nullOnDelete();
            // investment | profit | principal_return | expense | loss
            $table->string('type');
            $table->decimal('amount', 15, 2);
            $table->decimal('admin_fee', 15, 2)->default(0);
            $table->date('entry_date');
            $table->string('description')->nullable();
            $table->foreignId('share_version_id')->nullable()->constrained('group_share_versions')->nullOnDelete();
            $table->foreignId('recorded_by')->constrained('users');
            $table->timestamps();
        });

        Schema::create('group_ledger_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ledger_id')->constrained('group_ledger')->cascadeOnDelete();
            $table->foreignId('group_member_id')->constrained('group_members')->cascadeOnDelete();
            $table->decimal('profit_amount', 15, 2)->default(0);    // signed effect on member profit
            $table->decimal('principal_amount', 15, 2)->default(0); // signed principal returned to member
            $table->decimal('writeoff_amount', 15, 2)->default(0);  // signed loss written off against member capital
            $table->decimal('fee_amount', 15, 2)->default(0);       // admin fee credited to the admin
            $table->timestamp('confirmed_at')->nullable();          // member confirms receipt
        });

        Schema::create('group_ledger_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ledger_id')->constrained('group_ledger')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->timestamps();
        });

        Schema::create('group_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->timestamps();
        });

        Schema::create('group_polls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->constrained('users');
            $table->string('question');
            $table->string('status')->default('open'); // open | closed
            $table->timestamp('closes_at')->nullable();
            $table->timestamps();
        });

        Schema::create('group_poll_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('poll_id')->constrained('group_polls')->cascadeOnDelete();
            $table->string('label');
        });

        Schema::create('group_poll_votes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('poll_id')->constrained('group_polls')->cascadeOnDelete();
            $table->foreignId('option_id')->constrained('group_poll_options')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['poll_id', 'user_id']);
        });

        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type'); // positive | negative | warning | general
            $table->unsignedTinyInteger('rating_payment')->nullable();
            $table->unsignedTinyInteger('rating_honesty')->nullable();
            $table->unsignedTinyInteger('rating_communication')->nullable();
            $table->unsignedTinyInteger('rating_documentation')->nullable();
            $table->unsignedTinyInteger('rating_overall');
            $table->string('title')->nullable();
            $table->text('body');
            $table->string('status')->default('pending'); // pending | approved | rejected | needs_info
            $table->boolean('evidence_verified')->default(false);
            $table->text('moderator_note')->nullable();
            $table->foreignId('moderated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });

        Schema::create('review_evidence', function (Blueprint $table) {
            $table->id();
            $table->foreignId('review_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->string('original_name')->nullable();
            $table->string('mime')->nullable();
            $table->timestamps();
        });

        Schema::create('review_replies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('review_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->timestamps();
        });

        Schema::create('disputes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('review_id')->constrained()->cascadeOnDelete();
            $table->foreignId('raised_by')->constrained('users');
            $table->text('reason');
            $table->string('status')->default('open'); // open | upheld | dismissed
            $table->text('resolution')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('risk_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->decimal('score', 5, 2);
            $table->string('level');
            $table->json('factors');
            $table->timestamps();
        });

        Schema::create('app_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->string('title');
            $table->text('body')->nullable();
            $table->json('data')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action');
            $table->nullableMorphs('subject');
            $table->json('meta')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach ([
            'audit_logs', 'app_notifications', 'risk_scores', 'disputes', 'review_replies', 'review_evidence',
            'reviews', 'group_poll_votes', 'group_poll_options', 'group_polls', 'group_messages',
            'group_ledger_comments', 'group_ledger_allocations', 'group_ledger', 'group_share_version_members',
            'group_share_versions', 'group_members', 'documents', 'transactions', 'payment_schedule',
            'investment_terms', 'investments', 'groups', 'business_documents', 'businesses',
        ] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
