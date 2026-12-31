<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('guides', function (Blueprint $table) {
            $table->string('meta_title_bn', 255)->nullable()->after('summary_bn');
            $table->text('meta_description_bn')->nullable()->after('meta_title_bn');
            $table->string('focus_keyword_bn', 160)->nullable()->after('meta_description_bn');
            $table->json('keywords_json')->nullable()->after('focus_keyword_bn');
            $table->json('key_takeaways_json')->nullable()->after('keywords_json');
            $table->json('sections_json')->nullable()->after('content_paragraphs_json');
            $table->json('faq_json')->nullable()->after('tips_json');
            $table->text('image_prompt')->nullable()->after('cover_image_url');
            $table->string('image_provider', 40)->nullable()->after('image_prompt');
        });
    }

    public function down(): void
    {
        Schema::table('guides', function (Blueprint $table) {
            $table->dropColumn([
                'meta_title_bn',
                'meta_description_bn',
                'focus_keyword_bn',
                'keywords_json',
                'key_takeaways_json',
                'sections_json',
                'faq_json',
                'image_prompt',
                'image_provider',
            ]);
        });
    }
};
