<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('zatca_return_requests', function (Blueprint $table): void {
            $table->id();
            $table->uuid('request_key')->unique();
            $table->unsignedBigInteger('sale_id')->index();
            $table->unsignedBigInteger('user_id');
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('return_id')->nullable()->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('zatca_return_requests');
    }
};
