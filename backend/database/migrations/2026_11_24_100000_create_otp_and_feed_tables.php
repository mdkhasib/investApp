<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('phone_verified_at')->nullable()->after('phone');
        });
        // People who registered before OTP existed keep working.
        DB::table('users')->update(['phone_verified_at' => now()]);

        Schema::create('otp_codes', function (Blueprint $table) {
            $table->id();
            $table->string('phone')->index();
            $table->string('purpose'); // verify | reset
            $table->string('code_hash');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('business_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind')->default('news'); // news | offer
            $table->string('title', 160);
            $table->text('body');
            $table->date('offer_ends_on')->nullable();
            $table->string('status')->default('published')->index(); // published | hidden
            $table->timestamps();
            $table->index(['business_id', 'created_at']);
        });

        Schema::create('business_post_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_post_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_post_comments');
        Schema::dropIfExists('business_posts');
        Schema::dropIfExists('otp_codes');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('phone_verified_at'));
    }
};
