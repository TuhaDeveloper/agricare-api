<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plant_scans', function (Blueprint $table) {
            $table->id();
            $table->uuid('scan_uuid')->unique();
            $table->string('image_path', 255);
            $table->string('plant_name', 120)->nullable();
            $table->string('symptoms_input', 255)->nullable();
            $table->string('duration_input', 80)->nullable();
            $table->string('ai_provider', 60)->default('gemini-2.5-flash');
            $table->json('detected_tags_json')->nullable();
            $table->text('observed_symptoms_bn')->nullable();
            $table->json('possible_causes_json')->nullable();
            $table->text('uncertainty_note_bn')->nullable();
            $table->json('action_steps_json')->nullable();
            $table->json('recommended_guide_ids_json')->nullable();
            $table->json('recommended_product_ids_json')->nullable();
            $table->enum('status', ['queued', 'completed', 'failed', 'needs_clarity'])->default('completed');
            $table->timestamps();
        });

        Schema::create('support_leads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plant_scan_id')->nullable()->constrained('plant_scans')->nullOnDelete();
            $table->string('customer_name', 120);
            $table->string('phone', 20);
            $table->text('message');
            $table->boolean('consent_given')->default(false);
            $table->enum('status', ['new', 'contacted', 'resolved'])->default('new');
            $table->timestamps();
        });

        Schema::create('unmet_demands', function (Blueprint $table) {
            $table->id();
            $table->string('requested_item_name', 200);
            $table->string('category_hint', 100)->nullable();
            $table->string('phone', 20)->nullable();
            $table->boolean('consent_given')->default(false);
            $table->unsignedInteger('occurrence_count')->default(1);
            $table->enum('status', ['open', 'sourced', 'dismissed'])->default('open');
            $table->timestamps();
        });

        Schema::create('guides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('slug', 160)->unique();
            $table->string('title_bn', 220);
            $table->text('summary_bn');
            $table->string('category_bn', 80);
            $table->json('care_tags_json')->nullable();
            $table->string('cover_image_url', 255);
            $table->json('content_paragraphs_json');
            $table->json('tips_json')->nullable();
            $table->unsignedSmallInteger('read_time_minutes')->default(4);
            $table->json('sources_json')->nullable();
            $table->boolean('is_ai_generated')->default(false);
            $table->enum('status', ['draft', 'approved', 'scheduled', 'published'])->default('draft');
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'published_at']);
        });

        Schema::create('guide_questions', function (Blueprint $table) {
            $table->id();
            $table->string('query_text', 255);
            $table->string('normalized_hash', 64)->unique();
            $table->unsignedInteger('occurrence_count')->default(1);
            $table->enum('status', ['pending', 'draft_created', 'ignored'])->default('pending');
            $table->timestamps();
        });

        Schema::create('ai_generation_jobs', function (Blueprint $table) {
            $table->id();
            $table->enum('job_type', ['guide_from_question', 'guide_from_digest', 'daily_digest']);
            $table->json('source_urls_json')->nullable();
            $table->string('prompt_version', 40)->default('v1');
            $table->string('model_name', 80)->default('gemini-2.5-flash');
            $table->foreignId('output_guide_id')->nullable()->constrained('guides')->nullOnDelete();
            $table->enum('status', ['queued', 'processing', 'completed', 'failed'])->default('queued');
            $table->text('error_message')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('agri_updates', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 160)->unique();
            $table->string('source_name', 60);
            $table->string('source_url', 255)->nullable();
            $table->string('content_hash', 64)->unique();
            $table->string('title_bn', 220);
            $table->text('summary_bn');
            $table->text('what_changed_bn');
            $table->text('who_it_affects_bn');
            $table->text('practical_takeaway_bn');
            $table->unsignedTinyInteger('relevance_score')->default(80);
            $table->enum('status', ['draft', 'published'])->default('published');
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'published_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agri_updates');
        Schema::dropIfExists('ai_generation_jobs');
        Schema::dropIfExists('guide_questions');
        Schema::dropIfExists('guides');
        Schema::dropIfExists('unmet_demands');
        Schema::dropIfExists('support_leads');
        Schema::dropIfExists('plant_scans');
    }
};
