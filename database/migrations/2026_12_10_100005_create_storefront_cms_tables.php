<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('banners', function (Blueprint $table) {
            $table->id();
            $table->string('key', 60)->unique();
            $table->string('badge_text', 120)->nullable();
            $table->string('title_bn', 220);
            $table->text('subtitle_bn')->nullable();
            $table->string('primary_cta_label', 80)->nullable();
            $table->string('primary_cta_href', 200)->nullable();
            $table->string('secondary_cta_label', 80)->nullable();
            $table->string('secondary_cta_href', 200)->nullable();
            $table->string('image_url', 255);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('testimonials', function (Blueprint $table) {
            $table->id();
            $table->string('name_bn', 120);
            $table->string('location_bn', 120);
            $table->unsignedTinyInteger('rating')->default(5);
            $table->text('quote_bn');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('faqs', function (Blueprint $table) {
            $table->id();
            $table->string('question_bn', 255);
            $table->text('answer_bn');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('faqs');
        Schema::dropIfExists('testimonials');
        Schema::dropIfExists('banners');
    }
};
