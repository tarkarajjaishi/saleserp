<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('task_activity_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('task_id');
            $table->unsignedInteger('user_id')->nullable();
            $table->string('type', 20);
            $table->mediumText('note')->nullable();
            $table->unsignedTinyInteger('task_progress')->nullable();
            $table->string('task_status', 40)->nullable();
            $table->string('task_hour', 40)->nullable();
            $table->timestamps();

            $table->index(['task_id', 'type']);
            $table->foreign('task_id', 'task_activity_logs_task_id_foreign')
                ->references('id')->on('tasks')->onDelete('cascade');
            $table->foreign('user_id', 'task_activity_logs_user_id_foreign')
                ->references('id')->on('users')->onDelete('set null');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('task_activity_logs');
    }
};
