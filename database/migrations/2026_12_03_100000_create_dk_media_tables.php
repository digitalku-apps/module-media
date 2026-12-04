<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dk_media_folders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('dk_media_folders')->cascadeOnDelete();
            $table->string('name', 150);
            $table->timestamps();
        });

        // One library entry per file; the file itself is a spatie media row (collection "file").
        Schema::create('dk_media_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('folder_id')->nullable()->constrained('dk_media_folders')->nullOnDelete();
            $table->string('name');
            $table->json('alt')->nullable();            // translatable alt text
            $table->string('kind', 20)->index();        // image | document | video | audio | other
            $table->string('visibility', 10)->default('public');
            $table->foreignId('uploaded_by')->nullable();
            $table->timestamps();
            $table->index(['folder_id', 'created_at']);
        });

        // Where a file is used (spec 09 §9 "dipakai di mana").
        Schema::create('dk_media_usages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('media_item_id')->constrained('dk_media_items')->cascadeOnDelete();
            $table->string('usable_type');
            $table->string('usable_id');
            $table->string('field', 100);
            $table->timestamps();
            $table->unique(['media_item_id', 'usable_type', 'usable_id', 'field'], 'dk_media_usages_unique');
            $table->index(['usable_type', 'usable_id']);
        });

        // spatie/laravel-medialibrary table (renamed with the dk_ prefix).
        Schema::create('dk_media', function (Blueprint $table) {
            $table->id();
            $table->morphs('model');
            $table->uuid()->nullable()->unique();
            $table->string('collection_name');
            $table->string('name');
            $table->string('file_name');
            $table->string('mime_type')->nullable();
            $table->string('disk');
            $table->string('conversions_disk')->nullable();
            $table->unsignedBigInteger('size');
            $table->json('manipulations');
            $table->json('custom_properties');
            $table->json('generated_conversions');
            $table->json('responsive_images');
            $table->unsignedInteger('order_column')->nullable()->index();
            $table->nullableTimestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dk_media');
        Schema::dropIfExists('dk_media_usages');
        Schema::dropIfExists('dk_media_items');
        Schema::dropIfExists('dk_media_folders');
    }
};
