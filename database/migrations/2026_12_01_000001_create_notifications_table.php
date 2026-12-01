<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('type', 120);
            $table->string('notifiable_type', 100);
            $table->unsignedBigInteger('notifiable_id');
            $table->text('data');
            $table->timestamp('read_at', 6)->nullable();
            $table->timestamps(6);

            $table->index(
                ['notifiable_type', 'notifiable_id', 'created_at', 'id'],
                'notifications_notifiable_created_id_idx',
            );
            $table->index(
                ['notifiable_type', 'notifiable_id', 'read_at', 'created_at', 'id'],
                'notifications_notifiable_read_created_id_idx',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
