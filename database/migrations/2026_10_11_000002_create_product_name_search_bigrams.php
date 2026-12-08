<?php

use Illuminate\Database\Migrations\Migration;

// Retain the historical migration identity without installing optional triggers.
// Setup/removal now belongs exclusively to product-search:index --supervised.
return new class extends Migration
{
    public function up(): void {}
    public function down(): void {}
};
