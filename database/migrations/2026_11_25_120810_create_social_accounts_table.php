<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 20);
            $table->string('provider_id');
            $table->timestamps();

            $table->unique(['provider', 'provider_id']);
            $table->unique(['user_id', 'provider']);
        });

        DB::statement("INSERT INTO social_accounts (user_id, provider, provider_id, created_at, updated_at) SELECT id, 'google', google_id, NOW(), NOW() FROM users WHERE google_id IS NOT NULL");

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('google_id');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('google_id', 30)->nullable()->unique()->after('email');
        });

        DB::statement("UPDATE users SET google_id = social_accounts.provider_id FROM social_accounts WHERE social_accounts.user_id = users.id AND social_accounts.provider = 'google'");

        Schema::dropIfExists('social_accounts');
    }
};
