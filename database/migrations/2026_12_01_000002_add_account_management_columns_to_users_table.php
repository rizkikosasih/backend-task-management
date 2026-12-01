<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('avatar_url', 2048)->nullable()->after('email');
            $table->boolean('is_active')->default(true)->after('is_oauth_user');
            $table->boolean('has_local_password')->default(true)->after('is_active');
            $table->timestamp('deactivated_at', 6)->nullable()->after('last_login_at');
            $table->index(['is_active', 'created_at', 'id'], 'users_active_created_id_idx');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex('users_active_created_id_idx');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn([
                'avatar_url',
                'is_active',
                'has_local_password',
                'deactivated_at',
            ]);
        });
    }
};
