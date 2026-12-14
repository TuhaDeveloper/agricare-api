<?php

namespace App\Console\Commands;

use App\Models\AiGenerationJob;
use App\Models\Guide;
use App\Models\GuideQuestion;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class GenerateGuideDrafts extends Command
{
    protected $signature = 'app:generate-guide-drafts {--min-count=2 : Minimum occurrence count before generating a draft} {--limit=5 : Max questions to process per run}';

    protected $description = 'Generate Bangla gardening guide drafts from repeated user questions using Gemini';

    public function handle(): int
    {
        $minCount = max(1, (int) $this->option('min-count'));
        $limit = max(1, (int) $this->option('limit'));

        $questions = GuideQuestion::query()
            ->where('status', 'pending')
            ->where('occurrence_count', '>=', $minCount)
            ->orderByDesc('occurrence_count')
            ->limit($limit)
            ->get();

        if ($questions->isEmpty()) {
            $this->info('No qualifying open guide questions found.');

            return self::SUCCESS;
        }

        $apiKey = (string) env('GEMINI_API_KEY', '');
        $model = (string) env('GEMINI_MODEL', 'gemini-3.5-flash-lite');

        if ($apiKey === '') {
            $this->error('GEMINI_API_KEY is not configured.');

            return self::FAILURE;
        }

        $createdCount = 0;

        foreach ($questions as $question) {
            $prompt = implode("\n", [
                'তুমি বাংলাদেশের ছাদবাগান ও ঘরোয়া বাগান বিশেষজ্ঞ।',
                "ব্যবহারকারীরা এই বিষয়টি বারবার খুঁজছেন: \"{$question->query_text}\"",
                'এই বিষয়ের ওপর একটি ব্যবহারিক ও সহজ বাংলা কৃষি গাইড তৈরি করো।',
                'শুধুমাত্র বৈধ JSON রিটার্ন করো এই ফরম্যাটে:',
                '{',
                '  "title_bn": "সংক্ষিপ্ত ও স্পষ্ট বাংলা শিরোনাম",',
                '  "summary_bn": "১-২ বাক্যে মূল সারসংক্ষেপ",',
                '  "category_bn": "টবের মাটি ও সার অথবা রোগ ও পোকামাকড় অথবা ছাদবাগান পরিচর্যা",',
                '  "care_tags": ["ট্যাগ ১", "ট্যাগ ২"],',
                '  "content_paragraphs": ["অনুচ্ছেদ ১", "অনুচ্ছেদ ২", "অনুচ্ছেদ ৩"],',
                '  "tips": ["টিপস ১", "টিপস ২", "টিপস ৩"],',
                '  "read_time_minutes": 4',
                '}',
            ]);

            try {
                $response = Http::timeout(45)->post(
                    "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}",
                    [
                        'contents' => [
                            ['parts' => [['text' => $prompt]]],
                        ],
                        'generationConfig' => [
                            'responseMimeType' => 'application/json',
                            'temperature' => 0.4,
                        ],
                    ]
                );

                if (! $response->successful()) {
                    throw new \RuntimeException('Gemini HTTP '.$response->status());
                }

                $rawText = data_get($response->json(), 'candidates.0.content.parts.0.text', '');
                $decoded = json_decode((string) $rawText, true);

                if (! is_array($decoded) || empty($decoded['title_bn']) || empty($decoded['content_paragraphs'])) {
                    throw new \RuntimeException('Invalid JSON structure returned by Gemini.');
                }

                $slugBase = Str::slug((string) $decoded['title_bn']);
                if ($slugBase === '') {
                    $slugBase = 'guide-'.substr($question->normalized_hash, 0, 8);
                }
                $slug = $slugBase.'-'.substr($question->normalized_hash, 0, 6);

                $guide = Guide::updateOrCreate(
                    ['slug' => $slug],
                    [
                        'title_bn' => (string) $decoded['title_bn'],
                        'summary_bn' => (string) ($decoded['summary_bn'] ?? $question->query_text),
                        'category_bn' => (string) ($decoded['category_bn'] ?? 'ছাদবাগান পরিচর্যা'),
                        'care_tags_json' => array_values(array_slice((array) ($decoded['care_tags'] ?? ['ছাদবাগান']), 0, 4)),
                        'cover_image_url' => '/images/guide-rooftop-chili.jpg',
                        'content_paragraphs_json' => array_values((array) $decoded['content_paragraphs']),
                        'tips_json' => array_values((array) ($decoded['tips'] ?? [])),
                        'read_time_minutes' => max(2, min(12, (int) ($decoded['read_time_minutes'] ?? 4))),
                        'sources_json' => [
                            [
                                'type' => 'repeated_user_question',
                                'query' => $question->query_text,
                                'occurrence_count' => $question->occurrence_count,
                            ],
                        ],
                        'is_ai_generated' => true,
                        'status' => 'draft',
                    ]
                );

                $question->update(['status' => 'drafted']);

                AiGenerationJob::create([
                    'job_type' => 'guide_draft',
                    'source_urls_json' => [$question->query_text],
                    'prompt_version' => 'v1',
                    'model_name' => $model,
                    'output_guide_id' => $guide->id,
                    'status' => 'completed',
                    'created_at' => now(),
                ]);

                $createdCount++;
                $this->info("Draft created: {$guide->title_bn} (#{$guide->id})");
            } catch (\Throwable $e) {
                AiGenerationJob::create([
                    'job_type' => 'guide_draft',
                    'source_urls_json' => [$question->query_text],
                    'prompt_version' => 'v1',
                    'model_name' => $model,
                    'status' => 'failed',
                    'error_message' => $e->getMessage(),
                    'created_at' => now(),
                ]);

                $this->warn("Failed for \"{$question->query_text}\": {$e->getMessage()}");
            }
        }

        $this->info("Processed {$createdCount} guide draft(s).");

        return self::SUCCESS;
    }
}
