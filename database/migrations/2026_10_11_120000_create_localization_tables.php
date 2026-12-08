<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('localization_settings', function (Blueprint $table) {
            $table->string('scope', 100)->primary();
            $table->string('default_locale', 20)->default('en');
            $table->unsignedBigInteger('revision')->default(1);
            $table->timestamps();
        });
        Schema::create('localization_languages', function (Blueprint $table) {
            $table->id();
            $table->string('scope', 100);
            $table->string('locale', 20);
            $table->string('name');
            $table->string('native_name');
            $table->string('direction', 3);
            $table->boolean('enabled')->default(true);
            $table->string('status', 20)->default('ready');
            $table->string('pack_version', 30);
            $table->timestamps();
            $table->unique(['scope', 'locale']);
        });
        Schema::create('localization_entries', function (Blueprint $table) {
            $table->id();
            $table->string('scope', 100);
            $table->string('locale', 20);
            $table->string('kind', 10);
            $table->string('namespace', 150);
            $table->string('group', 150);
            $table->text('key');
            $table->string('key_hash', 64);
            $table->longText('source');
            $table->longText('supplied_value')->nullable();
            $table->longText('custom_value')->nullable();
            $table->boolean('customized')->default(false);
            $table->boolean('needs_review')->default(false);
            $table->boolean('deprecated')->default(false);
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->unique(['scope', 'locale', 'key_hash'], 'localization_entry_identity');
            $table->index(['scope', 'locale', 'kind', 'group'], 'localization_group_lookup');
        });
        Schema::create('localization_imports', function (Blueprint $table) {
            $table->id();
            $table->string('scope', 100);
            $table->string('locale', 20);
            $table->string('pack_version', 30);
            $table->string('checksum', 64);
            $table->unsignedInteger('entry_count');
            $table->timestamps();
        });
        Schema::create('localization_changes', function (Blueprint $table) {
            $table->id();
            $table->string('scope', 100);
            $table->string('locale', 20);
            $table->unsignedBigInteger('entry_id')->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('action', 30);
            $table->longText('old_value')->nullable();
            $table->longText('new_value')->nullable();
            $table->timestamps();
            $table->index(['scope', 'locale']);
        });
        Schema::create('localization_preferences', function (Blueprint $table) {
            $table->id();
            $table->string('scope', 100);
            $table->unsignedBigInteger('user_id');
            $table->string('locale', 20);
            $table->timestamps();
            $table->unique(['scope', 'user_id']);
        });
    }

    public function down(): void
    {
        foreach (['localization_preferences', 'localization_changes', 'localization_imports', 'localization_entries', 'localization_languages', 'localization_settings'] as $table) Schema::dropIfExists($table);
    }
};
