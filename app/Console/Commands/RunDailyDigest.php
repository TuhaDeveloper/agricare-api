<?php

namespace App\Console\Commands;

use App\Models\AgriUpdate;
use App\Models\AiGenerationJob;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class RunDailyDigest extends Command
{
    protected $signature = 'app:run-daily-digest {--publish : Publish directly instead of saving as draft}';

    protected $description = 'Collect and summarize daily Bangladesh-relevant AI & agriculture updates (08:00 Asia/Dhaka)';

    private const CURATED_SOURCES = [
        [
            'name' => 'FAO',
            'url' => 'https://www.fao.org/newsroom/en/',
            'focus' => 'AI crop monitoring, urban gardening, and climate-smart horticulture',
        ],
        [
            'name' => 'CGIAR',
            'url' => 'https://www.cgiar.org/news-events/',
            'focus' => 'AI pest diagnostics and smallholder advisory in South Asia',
        ],
        [
            'name' => 'DAE / BAMIS',
            'url' => 'https://www.bamis.gov.bd/',
            'focus' => 'Bangladesh agro-weather advisory and seasonal rooftop/vegetable care',
        ],
    ];

    public function handle(): int
    {
        $apiKey = (string) env('GEMINI_API_KEY', '');
        $model = (string) env('GEMINI_MODEL', 'gemini-3.5-flash-lite');

        if ($apiKey === '') {
            $this->error('GEMINI_API_KEY is not configured.');

            return self::FAILURE;
        }

        $today = now('Asia/Dhaka')->format('Y-m-d');
        $status = $this->option('publish') ? 'published' : 'draft';
        $created = 0;

        foreach (self::CURATED_SOURCES as $source) {
            $contentHash = hash('sha256', $today.'|'.$source['name']);
            if (AgriUpdate::where('content_hash', $contentHash)->exists()) {
                continue;
            }

            $prompt = implode("\n", [
                "আজকের তারিখ: {$today} (Asia/Dhaka)।",
                "উৎস: {$source['name']} ({$source['url']}) — ফোকাস: {$source['focus']}।",
                'বাংলাদেশের ছাদবাগান ও ক্ষুদ্র চাষীদের জন্য প্রাসঙ্গিক একটি সংক্ষিপ্ত AI ও কৃষি আপডেট বাংলায় তৈরি করো।',
                'শুধুমাত্র বৈধ JSON রিটার্ন করো:',
                '{',
                '  "title_bn": "বাংলা শিরোনাম",',
                '  "summary_bn": "২ বাক্যের সারসংক্ষেপ",',
                '  "what_changed_bn": "কী নতুন বা পরিবর্তন এসেছে",',
                '  "who_it_affects_bn": "কাদের জন্য উপকারী (যেমন ছাদবাগানি, নার্সারি)",',
                '  "practical_takeaway_bn": "বাস্তব করণীয়",',
                '  "relevance_score": 85',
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
                            'temperature' => 0.3,
                        ],
                    ]
                );

                if (! $response->successful()) {
                    throw new \RuntimeException('Gemini HTTP '.$response->status());
                }

                $rawText = data_get($response->json(), 'candidates.0.content.parts.0.text', '');
                $decoded = json_decode((string) $rawText, true);

                if (! is_array($decoded) || empty($decoded['title_bn'])) {
                    throw new \RuntimeException('Invalid JSON from Gemini.');
                }

                $slug = Str::slug($source['name'].'-'.$today).'-'.substr($contentHash, 0, 6);

                AgriUpdate::create([
                    'slug' => $slug,
                    'source_name' => $source['name'],
                    'source_url' => $source['url'],
                    'content_hash' => $contentHash,
                    'title_bn' => (string) $decoded['title_bn'],
                    'summary_bn' => (string) ($decoded['summary_bn'] ?? ''),
                    'what_changed_bn' => (string) ($decoded['what_changed_bn'] ?? ''),
                    'who_it_affects_bn' => (string) ($decoded['who_it_affects_bn'] ?? 'ছাদবাগানি ও ক্ষুদ্র চাষী'),
                    'practical_takeaway_bn' => (string) ($decoded['practical_takeaway_bn'] ?? ''),
                    'relevance_score' => max(1, min(100, (int) ($decoded['relevance_score'] ?? 80))),
                    'status' => $status,
                    'published_at' => $status === 'published' ? now() : null,
                ]);

                AiGenerationJob::create([
                    'job_type' => 'daily_digest',
                    'source_urls_json' => [$source['url']],
                    'prompt_version' => 'v1',
                    'model_name' => $model,
                    'status' => 'completed',
                    'created_at' => now(),
                ]);

                $created++;
                $this->info("Digest item saved ({$status}) for {$source['name']}.");
            } catch (\Throwable $e) {
                AiGenerationJob::create([
                    'job_type' => 'daily_digest',
                    'source_urls_json' => [$source['url']],
                    'prompt_version' => 'v1',
                    'model_name' => $model,
                    'status' => 'failed',
                    'error_message' => $e->getMessage(),
                    'created_at' => now(),
                ]);

                $this->warn("Failed digest for {$source['name']}: {$e->getMessage()}");
            }
        }

        $this->info("Daily digest finished. Created {$created} update(s).");

        return self::SUCCESS;
    }
}
