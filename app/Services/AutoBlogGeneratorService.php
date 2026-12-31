<?php

namespace App\Services;

use App\Models\AgriUpdate;
use App\Models\AiGenerationJob;
use App\Models\Guide;
use App\Models\GuideQuestion;
use App\Models\Product;
use App\Models\SiteSetting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class AutoBlogGeneratorService
{
    public const DEFAULT_SETTINGS = [
        'auto_blog_enabled' => '0',
        'auto_blog_frequency' => 'daily',
        'auto_blog_run_time' => '10:00',
        'auto_blog_publish_mode' => 'draft',
        'auto_blog_image_provider' => 'auto',
        'auto_blog_muse_endpoint' => '',
        'auto_blog_muse_api_key' => '',
        'auto_blog_default_category' => 'auto',
        'auto_blog_last_run_at' => '',
        'auto_blog_last_status' => '',
    ];

    public function getRawSettings(): array
    {
        $stored = SiteSetting::query()
            ->whereIn('key', array_keys(self::DEFAULT_SETTINGS))
            ->pluck('value_text', 'key')
            ->all();

        $merged = [];
        foreach (self::DEFAULT_SETTINGS as $key => $default) {
            $merged[$key] = array_key_exists($key, $stored) && $stored[$key] !== null
                ? (string) $stored[$key]
                : $default;
        }

        return $merged;
    }

    public function getPublicSettings(): array
    {
        $raw = $this->getRawSettings();
        $hasMuseKey = trim($raw['auto_blog_muse_api_key']) !== '';
        $hasGeminiKey = trim((string) config('services.gemini.key', '')) !== '';

        return [
            'enabled' => $raw['auto_blog_enabled'] === '1',
            'frequency' => $raw['auto_blog_frequency'] ?: 'daily',
            'run_time' => $raw['auto_blog_run_time'] ?: '10:00',
            'publish_mode' => in_array($raw['auto_blog_publish_mode'], ['draft', 'published'], true)
                ? $raw['auto_blog_publish_mode']
                : 'draft',
            'image_provider' => in_array($raw['auto_blog_image_provider'], ['auto', 'gemini', 'muse', 'library'], true)
                ? $raw['auto_blog_image_provider']
                : 'auto',
            'muse_endpoint' => $raw['auto_blog_muse_endpoint'],
            'muse_api_key_set' => $hasMuseKey,
            'gemini_api_key_set' => $hasGeminiKey,
            'default_category' => $raw['auto_blog_default_category'] ?: 'auto',
            'last_run_at' => $raw['auto_blog_last_run_at'] ?: null,
            'last_status' => $raw['auto_blog_last_status'] ?: null,
        ];
    }

    public function saveSettings(array $input): array
    {
        $pairs = [];

        if (array_key_exists('enabled', $input)) {
            $pairs['auto_blog_enabled'] = $input['enabled'] ? '1' : '0';
        }
        if (array_key_exists('frequency', $input)) {
            $pairs['auto_blog_frequency'] = in_array($input['frequency'], ['daily', 'every_2_days', 'weekly'], true)
                ? $input['frequency']
                : 'daily';
        }
        if (array_key_exists('run_time', $input)) {
            $time = trim((string) $input['run_time']);
            if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) {
                $pairs['auto_blog_run_time'] = $time;
            }
        }
        if (array_key_exists('publish_mode', $input)) {
            $pairs['auto_blog_publish_mode'] = $input['publish_mode'] === 'published' ? 'published' : 'draft';
        }
        if (array_key_exists('image_provider', $input)) {
            $pairs['auto_blog_image_provider'] = in_array($input['image_provider'], ['auto', 'gemini', 'muse', 'library'], true)
                ? $input['image_provider']
                : 'auto';
        }
        if (array_key_exists('muse_endpoint', $input)) {
            $pairs['auto_blog_muse_endpoint'] = trim((string) ($input['muse_endpoint'] ?? ''));
        }
        if (array_key_exists('muse_api_key', $input)) {
            $newKey = trim((string) ($input['muse_api_key'] ?? ''));
            if ($newKey !== '') {
                $pairs['auto_blog_muse_api_key'] = $newKey;
            }
        }
        if (! empty($input['clear_muse_api_key'])) {
            $pairs['auto_blog_muse_api_key'] = '';
        }
        if (array_key_exists('default_category', $input)) {
            $pairs['auto_blog_default_category'] = trim((string) ($input['default_category'] ?: 'auto'));
        }

        foreach ($pairs as $key => $value) {
            SiteSetting::updateOrCreate(
                ['key' => $key],
                ['value_text' => $value, 'group_name' => 'auto_blog', 'updated_at' => now()]
            );
        }

        return $this->getPublicSettings();
    }

    public function shouldRunNow(): bool
    {
        $raw = $this->getRawSettings();
        if ($raw['auto_blog_enabled'] !== '1') {
            return false;
        }

        $nowDhaka = now('Asia/Dhaka');
        $targetTime = preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $raw['auto_blog_run_time'])
            ? $raw['auto_blog_run_time']
            : '10:00';
        [$hour, $minute] = array_map('intval', explode(':', $targetTime));
        $scheduledToday = $nowDhaka->copy()->setTime($hour, $minute, 0);

        // Wait until today's configured run time has been reached
        if ($nowDhaka->lt($scheduledToday)) {
            return false;
        }

        if (trim($raw['auto_blog_last_run_at']) === '') {
            return true;
        }

        try {
            $lastRun = Carbon::parse($raw['auto_blog_last_run_at'])->setTimezone('Asia/Dhaka');
        } catch (\Throwable) {
            return true;
        }

        $minHours = match ($raw['auto_blog_frequency']) {
            'every_2_days' => 42,
            'weekly' => 156,
            default => 18,
        };

        return $lastRun->diffInHours($nowDhaka) >= $minHours;
    }

    /**
     * Generate and store an SEO/AEO/GEO optimized Bangla gardening blog.
     *
     * @param  array{topic?: string|null, category_bn?: string|null, publish_mode?: string|null, image_provider?: string|null, trigger?: string|null}  $options
     * @return array{guide: Guide, imageNote: string, modelUsed: string, job: AiGenerationJob}
     */
    public function generateBlog(array $options = []): array
    {
        $rawSettings = $this->getRawSettings();
        $apiKey = trim((string) config('services.gemini.key', ''));

        if ($apiKey === '') {
            throw new \RuntimeException('GEMINI_API_KEY কনফিগার করা নেই।');
        }

        $topic = trim((string) ($options['topic'] ?? ''));
        $requestedCategory = trim((string) ($options['category_bn'] ?? $rawSettings['auto_blog_default_category']));
        $publishMode = in_array($options['publish_mode'] ?? '', ['draft', 'published'], true)
            ? $options['publish_mode']
            : ($rawSettings['auto_blog_publish_mode'] === 'published' ? 'published' : 'draft');
        $imageProvider = in_array($options['image_provider'] ?? '', ['auto', 'gemini', 'muse', 'library'], true)
            ? $options['image_provider']
            : ($rawSettings['auto_blog_image_provider'] ?: 'auto');
        $trigger = (string) ($options['trigger'] ?? 'manual');

        $season = $this->getBangladeshSeasonContext();
        $existingTitles = Guide::query()->latest('id')->limit(30)->pluck('title_bn')->all();
        $topQuestions = GuideQuestion::query()
            ->where('status', 'pending')
            ->orderByDesc('occurrence_count')
            ->limit(6)
            ->pluck('query_text')
            ->all();
        $recentUpdates = AgriUpdate::query()
            ->latest('id')
            ->limit(4)
            ->get()
            ->map(fn (AgriUpdate $u) => "{$u->title_bn}: {$u->summary_bn}")
            ->all();
        $products = Product::query()
            ->where('is_active', true)
            ->where('stock_count', '>', 0)
            ->get(['name_bn', 'slug', 'price_bdt', 'short_description_bn']);

        $productsList = $products
            ->map(fn (Product $p) => "- {$p->name_bn} (slug: {$p->slug}, ৳{$p->price_bdt}) | {$p->short_description_bn}")
            ->implode("\n");

        $prompt = $this->buildBlogPrompt(
            $season,
            $topic,
            $requestedCategory,
            $existingTitles,
            $topQuestions,
            $recentUpdates,
            $productsList
        );

        [$decoded, $modelUsed] = $this->callGeminiForJson($apiKey, $prompt);

        if (! is_array($decoded) || empty($decoded['title_bn']) || (empty($decoded['sections']) && empty($decoded['content_paragraphs']))) {
            $this->logJob('failed', $modelUsed, null, $topic ?: $season['label'], 'Gemini returned invalid blog JSON.');
            $this->recordLastRun("ব্যর্থ: সঠিক JSON পাওয়া যায়নি ({$modelUsed})");

            throw new \RuntimeException('AI থেকে সঠিক ব্লগ ফরম্যাট পাওয়া যায়নি। অনুগ্রহ করে আবার চেষ্টা করুন।');
        }

        $titleBn = trim((string) $decoded['title_bn']);
        $categoryBn = $this->normalizeCategory(
            (string) ($decoded['category_bn'] ?? ($requestedCategory !== 'auto' ? $requestedCategory : 'ছাদবাগান'))
        );

        $sections = collect((array) ($decoded['sections'] ?? []))
            ->filter(fn ($s) => is_array($s) && ! empty($s['heading']) && ! empty($s['body']))
            ->map(fn (array $s) => [
                'heading' => trim((string) $s['heading']),
                'body' => trim((string) $s['body']),
            ])
            ->values()
            ->all();

        $contentParagraphs = collect((array) ($decoded['content_paragraphs'] ?? []))
            ->filter(fn ($p) => is_string($p) && trim($p) !== '')
            ->map(fn ($p) => trim((string) $p))
            ->values()
            ->all();

        if (empty($contentParagraphs) && ! empty($sections)) {
            $contentParagraphs = array_map(
                fn (array $s) => $s['body'],
                $sections
            );
        }

        $tips = collect((array) ($decoded['tips'] ?? []))
            ->filter(fn ($t) => is_string($t) && trim($t) !== '')
            ->map(fn ($t) => trim((string) $t))
            ->take(6)
            ->values()
            ->all();

        $keyTakeaways = collect((array) ($decoded['key_takeaways'] ?? []))
            ->filter(fn ($t) => is_string($t) && trim($t) !== '')
            ->map(fn ($t) => trim((string) $t))
            ->take(5)
            ->values()
            ->all();

        $faqs = collect((array) ($decoded['faqs'] ?? []))
            ->filter(fn ($f) => is_array($f) && ! empty($f['question']) && ! empty($f['answer']))
            ->map(fn (array $f) => [
                'question' => trim((string) $f['question']),
                'answer' => trim((string) $f['answer']),
            ])
            ->take(6)
            ->values()
            ->all();

        $keywords = collect((array) ($decoded['keywords'] ?? []))
            ->filter(fn ($k) => is_string($k) && trim($k) !== '')
            ->map(fn ($k) => trim((string) $k))
            ->unique()
            ->take(10)
            ->values()
            ->all();

        $careTags = collect((array) ($decoded['care_tags'] ?? []))
            ->filter(fn ($k) => is_string($k) && trim($k) !== '')
            ->map(fn ($k) => trim((string) $k))
            ->take(5)
            ->values()
            ->all();

        $imagePrompt = trim((string) ($decoded['image_prompt'] ?? ''));
        if ($imagePrompt === '') {
            $imagePrompt = "Editorial realistic photograph of a lush home rooftop balcony garden in Dhaka Bangladesh representing {$categoryBn}, morning natural sunlight, terracotta clay pots, vibrant green leaves, shallow depth of field, clean composition, no text, no watermark, 16:9 aspect ratio.";
        }

        $imageResult = $this->generateCoverImage($imagePrompt, $categoryBn, $titleBn, $imageProvider, $rawSettings);

        $slug = $this->buildUniqueSlug((string) ($decoded['slug'] ?? ''), $titleBn);

        $guide = Guide::create([
            'slug' => $slug,
            'title_bn' => Str::limit($titleBn, 215, ''),
            'summary_bn' => trim((string) ($decoded['summary_bn'] ?? $titleBn)),
            'meta_title_bn' => Str::limit(trim((string) ($decoded['meta_title_bn'] ?? $titleBn)), 250, ''),
            'meta_description_bn' => trim((string) ($decoded['meta_description_bn'] ?? $decoded['summary_bn'] ?? $titleBn)),
            'focus_keyword_bn' => Str::limit(trim((string) ($decoded['focus_keyword_bn'] ?? ($keywords[0] ?? $categoryBn))), 155, ''),
            'keywords_json' => $keywords,
            'key_takeaways_json' => $keyTakeaways,
            'category_bn' => $categoryBn,
            'care_tags_json' => $careTags ?: [$categoryBn],
            'cover_image_url' => $imageResult['url'],
            'image_prompt' => $imagePrompt,
            'image_provider' => $imageResult['provider'],
            'content_paragraphs_json' => $contentParagraphs,
            'sections_json' => $sections,
            'tips_json' => $tips,
            'faq_json' => $faqs,
            'read_time_minutes' => max(3, min(12, (int) ($decoded['read_time_minutes'] ?? 5))),
            'sources_json' => [
                [
                    'type' => $trigger === 'scheduled' ? 'auto_blog_scheduled' : 'auto_blog_manual',
                    'season' => $season['label'],
                    'topic' => $topic ?: 'auto_selected_trending_topic',
                    'image_note' => $imageResult['note'],
                    'recommended_products' => array_values(array_slice((array) ($decoded['recommended_product_slugs'] ?? []), 0, 3)),
                    'generated_at' => now('Asia/Dhaka')->toIso8601String(),
                ],
            ],
            'is_ai_generated' => true,
            'status' => $publishMode,
            'published_at' => $publishMode === 'published' ? now() : null,
        ]);

        // Mark matching pending question as drafted if user had asked something close
        if ($topic !== '') {
            $hash = hash('sha256', mb_strtolower($topic));
            GuideQuestion::where('normalized_hash', $hash)->where('status', 'pending')->update(['status' => 'drafted']);
        } elseif (! empty($topQuestions)) {
            $matchedQuestion = GuideQuestion::query()
                ->where('status', 'pending')
                ->where('query_text', $topQuestions[0])
                ->first();
            if ($matchedQuestion && str_contains(mb_strtolower($titleBn), mb_strtolower(Str::words($topQuestions[0], 2, '')))) {
                $matchedQuestion->update(['status' => 'drafted']);
            }
        }

        $job = $this->logJob(
            'completed',
            $modelUsed,
            $guide->id,
            $topic ?: $season['label'],
            $imageResult['provider'] !== 'gemini' && $imageResult['provider'] !== 'muse'
                ? "কভার ছবি নোট: {$imageResult['note']}"
                : null
        );

        $this->recordLastRun("সফল: \"{$guide->title_bn}\" ({$guide->status}, ছবি: {$imageResult['provider']})");

        return [
            'guide' => $guide->fresh(),
            'imageNote' => $imageResult['note'],
            'modelUsed' => $modelUsed,
            'job' => $job,
        ];
    }

    /**
     * Regenerate cover image for an existing guide.
     *
     * @return array{guide: Guide, provider: string, note: string}
     */
    public function regenerateGuideImage(Guide $guide, ?string $customPrompt = null, ?string $providerOverride = null): array
    {
        $rawSettings = $this->getRawSettings();
        $provider = in_array($providerOverride ?? '', ['auto', 'gemini', 'muse', 'library'], true)
            ? $providerOverride
            : ($rawSettings['auto_blog_image_provider'] ?: 'auto');

        $prompt = trim((string) ($customPrompt ?: $guide->image_prompt));
        if ($prompt === '') {
            $prompt = "Photorealistic editorial gardening photograph for a Bangladeshi home rooftop garden guide titled '{$guide->title_bn}' in category '{$guide->category_bn}', morning sunlight, clay pots, healthy green plants, no text, no watermark, 16:9.";
        }

        $result = $this->generateCoverImage($prompt, $guide->category_bn, $guide->title_bn, $provider, $rawSettings);

        $guide->update([
            'cover_image_url' => $result['url'],
            'image_prompt' => $prompt,
            'image_provider' => $result['provider'],
        ]);

        return [
            'guide' => $guide->fresh(),
            'provider' => $result['provider'],
            'note' => $result['note'],
        ];
    }

    /**
     * @return array{url: string, provider: string, note: string}
     */
    private function generateCoverImage(
        string $prompt,
        string $categoryBn,
        string $titleBn,
        string $provider,
        array $rawSettings
    ): array {
        $notes = [];

        if (in_array($provider, ['auto', 'gemini'], true)) {
            $geminiImg = $this->tryGeminiImage($prompt);
            if ($geminiImg) {
                return $geminiImg;
            }
            $notes[] = 'Gemini Image কোটা/বিলিং সীমায় আছে বা অনুপলব্ধ';
            if ($provider === 'gemini') {
                return [
                    'url' => $this->pickCuratedLibraryImage($categoryBn, $titleBn),
                    'provider' => 'library',
                    'note' => implode(' · ', $notes).' — সাময়িকভাবে কিউরেটেড বাগান ছবি ব্যবহার করা হয়েছে।',
                ];
            }
        }

        if (in_array($provider, ['auto', 'muse'], true)) {
            $endpoint = trim((string) ($rawSettings['auto_blog_muse_endpoint'] ?? ''));
            $museKey = trim((string) ($rawSettings['auto_blog_muse_api_key'] ?? ''));
            if ($endpoint !== '' && $museKey !== '') {
                $museImg = $this->tryMuseImage($endpoint, $museKey, $prompt);
                if ($museImg) {
                    return $museImg;
                }
                $notes[] = 'Muse AI/Custom endpoint থেকে ছবি পাওয়া যায়নি';
            } elseif ($provider === 'muse') {
                $notes[] = 'Muse AI endpoint বা API Key সেট করা নেই';
            }
        }

        return [
            'url' => $this->pickCuratedLibraryImage($categoryBn, $titleBn),
            'provider' => 'library',
            'note' => $notes
                ? implode(' · ', $notes).' — কিউরেটেড গার্ডেন ছবি ব্যবহার করা হয়েছে।'
                : 'কিউরেটেড গার্ডেন লাইব্রেরি থেকে প্রাসঙ্গিক ছবি ব্যবহার করা হয়েছে।',
        ];
    }

    /**
     * @return array{url: string, provider: string, note: string}|null
     */
    private function tryGeminiImage(string $prompt): ?array
    {
        $apiKey = trim((string) config('services.gemini.key', ''));
        if ($apiKey === '') {
            return null;
        }

        $imageModels = (array) config('services.gemini.image_models', ['gemini-2.5-flash-image', 'gemini-3.1-flash-lite-image']);

        foreach ($imageModels as $model) {
            try {
                $response = Http::timeout(40)->post(
                    "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}",
                    [
                        'contents' => [[
                            'parts' => [['text' => $prompt]],
                        ]],
                        'generationConfig' => [
                            'responseModalities' => ['IMAGE', 'TEXT'],
                        ],
                    ]
                );

                if (! $response->successful()) {
                    Log::warning('AutoBlog: Gemini image generation failed.', [
                        'model' => $model,
                        'status' => $response->status(),
                        'body' => Str::limit($response->body(), 300),
                    ]);

                    continue;
                }

                $parts = (array) data_get($response->json(), 'candidates.0.content.parts', []);
                foreach ($parts as $part) {
                    $b64 = data_get($part, 'inlineData.data') ?? data_get($part, 'inline_data.data');
                    $mime = data_get($part, 'inlineData.mimeType') ?? data_get($part, 'inline_data.mime_type') ?? 'image/png';
                    if (is_string($b64) && $b64 !== '') {
                        $savedUrl = $this->saveBase64Image($b64, (string) $mime);
                        if ($savedUrl) {
                            return [
                                'url' => $savedUrl,
                                'provider' => 'gemini',
                                'note' => "Gemini ({$model}) দিয়ে নতুন কভার ছবি তৈরি হয়েছে।",
                            ];
                        }
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('AutoBlog: Gemini image exception.', [
                    'model' => $model,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return null;
    }

    /**
     * Supports OpenAI-compatible image generation APIs or simple JSON {image_url}/{url}/{image_base64} APIs.
     *
     * @return array{url: string, provider: string, note: string}|null
     */
    private function tryMuseImage(string $endpoint, string $apiKey, string $prompt): ?array
    {
        try {
            $response = Http::timeout(45)
                ->withToken($apiKey)
                ->post($endpoint, [
                    'prompt' => $prompt,
                    'size' => '1280x720',
                    'aspect_ratio' => '16:9',
                    'n' => 1,
                ]);

            if (! $response->successful()) {
                Log::warning('AutoBlog: Muse AI image request failed.', [
                    'status' => $response->status(),
                    'body' => Str::limit($response->body(), 300),
                ]);

                return null;
            }

            $json = $response->json();
            $b64 = data_get($json, 'data.0.b64_json') ?? data_get($json, 'image_base64') ?? data_get($json, 'b64_json');
            if (is_string($b64) && $b64 !== '') {
                $saved = $this->saveBase64Image($b64, 'image/png');
                if ($saved) {
                    return [
                        'url' => $saved,
                        'provider' => 'muse',
                        'note' => 'Muse AI দিয়ে নতুন কভার ছবি তৈরি হয়েছে।',
                    ];
                }
            }

            $remoteUrl = data_get($json, 'data.0.url') ?? data_get($json, 'image_url') ?? data_get($json, 'url');
            if (is_string($remoteUrl) && filter_var($remoteUrl, FILTER_VALIDATE_URL)) {
                $imgResp = Http::timeout(25)->get($remoteUrl);
                if ($imgResp->successful() && strlen($imgResp->body()) > 500) {
                    $mime = $imgResp->header('Content-Type') ?: 'image/jpeg';
                    $saved = $this->saveBinaryImage($imgResp->body(), $mime);
                    if ($saved) {
                        return [
                            'url' => $saved,
                            'provider' => 'muse',
                            'note' => 'Muse AI থেকে ছবি ডাউনলোড ও সংরক্ষণ হয়েছে।',
                        ];
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('AutoBlog: Muse AI image exception.', [
                'error' => $e->getMessage(),
            ]);
        }

        return null;
    }

    private function saveBase64Image(string $base64, string $mime): ?string
    {
        $clean = preg_replace('/^data:image\/[a-zA-Z0-9.+-]+;base64,/', '', trim($base64)) ?? $base64;
        $bytes = base64_decode($clean, true);
        if ($bytes === false || strlen($bytes) < 500) {
            return null;
        }

        return $this->saveBinaryImage($bytes, $mime);
    }

    private function saveBinaryImage(string $bytes, string $mime): ?string
    {
        $ext = match (true) {
            str_contains($mime, 'png') => 'png',
            str_contains($mime, 'webp') => 'webp',
            default => 'jpg',
        };

        $folder = 'uploads/guides/'.now()->format('Y-m');
        $dir = public_path($folder);
        if (! is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        $filename = Str::uuid()->toString().'.'.$ext;
        $path = $dir.DIRECTORY_SEPARATOR.$filename;

        if (@file_put_contents($path, $bytes) === false) {
            return null;
        }

        $appUrl = rtrim((string) config('app.url', 'http://127.0.0.1:8000'), '/');

        return "{$appUrl}/{$folder}/{$filename}";
    }

    private function pickCuratedLibraryImage(string $categoryBn, string $titleBn): string
    {
        $text = mb_strtolower("{$categoryBn} {$titleBn}");

        if (preg_match('/(লেবু|lemon|কমলা|ফল|ফলের|গাছে ফুল)/iu', $text)) {
            return '/images/guide-lemon-tree.jpg';
        }
        if (preg_match('/(মরিচ|chili|টমেটো|সবজি|বীজ|seed)/iu', $text)) {
            return '/images/guide-rooftop-chili.jpg';
        }
        if (preg_match('/(দাগ|রোগ|পোকা|ছত্রাক|হলুদ|কুঁকড়|মিলিবাগ|leaf|spot|pest|নিম)/iu', $text)) {
            return '/images/guide-leaf-spot.jpg';
        }
        if (preg_match('/(মাটি|সার|কম্পোস্ট|কোকোপিট|পটিং|soil|vermi)/iu', $text)) {
            return '/images/guide-rooftop-soil.jpg';
        }
        if (preg_match('/(ইনডোর|ঘরের|indoor|বারান্দা|ছায়া)/iu', $text)) {
            return '/images/product-indoor-plants.jpg';
        }

        $pool = [
            '/images/hero-rooftop-garden-v2.jpg',
            '/images/guide-rooftop-soil.jpg',
            '/images/guide-rooftop-chili.jpg',
            '/images/guide-lemon-tree.jpg',
            '/images/guide-leaf-spot.jpg',
        ];

        return $pool[abs(crc32($titleBn)) % count($pool)];
    }

    private function getBangladeshSeasonContext(): array
    {
        $now = now('Asia/Dhaka');
        $month = (int) $now->format('n');
        $dateLabel = $now->format('j F Y');

        $season = match (true) {
            in_array($month, [12, 1], true) => [
                'name' => 'শীতকাল',
                'focus' => 'কুয়াশা ও আর্দ্রতায় ছত্রাক প্রতিরোধ, শীতকালীন সবজি (টমেটো, মরিচ, ধনেপাতা, পালং, লেটুস), মৃদু রোদ ও পরিমিত সেচ ব্যবস্থাপনা, পাতা কুঁকড়ানো ও জাব পোকা দমন',
            ],
            in_array($month, [2, 3], true) => [
                'name' => 'বসন্তকাল ও গ্রীষ্মের প্রস্তুতি',
                'focus' => 'রিপটিং, ছাঁটাই, নতুন বীজ বপন, মাটি প্রস্তুত ও জৈব সার প্রয়োগ, মরিচ-টমেটো ও ফুল গাছের যত্ন',
            ],
            in_array($month, [4, 5], true) => [
                'name' => 'গ্রীষ্মকাল',
                'focus' => 'তীব্র রোদ ও গরমে গাছ বাঁচানো, মালচিং, সকাল-বিকেল সেচ, কোকোপিট ও শেড নেট ব্যবহার, পাতা ঝলসানো রোধ',
            ],
            in_array($month, [6, 7, 8], true) => [
                'name' => 'বর্ষাকাল',
                'focus' => 'টবের নিষ্কাশন ও জলাবদ্ধতা রোধ, শিকড় পচা প্রতিরোধ, ছত্রাক ও ব্যাকটেরিয়াল দাগ, শামুক-কেঁচো ও আর্দ্রতার যত্ন',
            ],
            default => [
                'name' => 'শরৎ ও হেমন্তকাল (শীতের প্রস্তুতি)',
                'focus' => 'বর্ষা-পরবর্তী মাটি পুনরুজ্জীবন, শীতকালীন সবজির বীজতলা তৈরি, ভার্মিকম্পোস্ট প্রয়োগ, পোকামাকড় দমন ও ছাঁটাই',
            ],
        };

        return [
            'date' => $dateLabel,
            'name' => $season['name'],
            'focus' => $season['focus'],
            'label' => "{$season['name']} ({$dateLabel})",
        ];
    }

    private function buildBlogPrompt(
        array $season,
        string $topic,
        string $requestedCategory,
        array $existingTitles,
        array $topQuestions,
        array $recentUpdates,
        string $productsList
    ): string {
        $existingBlock = $existingTitles
            ? implode("\n", array_map(fn ($t) => "- {$t}", $existingTitles))
            : '- এখনো কোনো ব্লগ নেই';

        $questionsBlock = $topQuestions
            ? implode("\n", array_map(fn ($q) => "- {$q}", $topQuestions))
            : '- কোনো পেন্ডিং প্রশ্ন নেই';

        $updatesBlock = $recentUpdates
            ? implode("\n", array_map(fn ($u) => "- {$u}", $recentUpdates))
            : '- কোনো সাম্প্রতিক আপডেট নেই';

        $topicInstruction = $topic !== ''
            ? "নির্দিষ্ট বিষয় (অবশ্যই এই বিষয়ের ওপর লিখবে): \"{$topic}\""
            : "বিষয় নির্বাচন: বর্তমান বাংলাদেশের তারিখ ও মৌসুম ({$season['label']}) এবং ব্যবহারকারীদের জনপ্রিয় প্রশ্ন দেখে সবচেয়ে সময়োপযোগী, উচ্চ সার্চ-ভলিউম ও বাস্তব সমস্যার সমাধানভিত্তিক একটি একদম নতুন বিষয় নিজেই বেছে নাও (আগের প্রকাশিত শিরোনামের সাথে মিলবে না)।";

        $categoryInstruction = $requestedCategory !== 'auto'
            ? "ক্যাটাগরি: অবশ্যই \"{$requestedCategory}\" ব্যবহার করবে।"
            : 'ক্যাটাগরি: "রোগবালাই", "মাটি ও সার", অথবা "ছাদবাগান"—এর মধ্যে সবচেয়ে মানানসই একটি বেছে নাও।';

        return implode("\n", [
            'তুমি বাংলাদেশের শীর্ষস্থানীয় কৃষিবিদ, ছাদবাগান বিশেষজ্ঞ এবং SEO/AEO/GEO কনটেন্ট স্ট্র্যাটেজিস্ট — "চাষঘর (ChashGhor)" ব্লগের জন্য লিখছ।',
            '',
            "আজকের তারিখ ও মৌসুম (Asia/Dhaka): {$season['date']} — {$season['name']}",
            "এই সময়ের মূল বাগান-সমস্যা ও সুযোগ: {$season['focus']}",
            $topicInstruction,
            $categoryInstruction,
            '',
            'আগের প্রকাশিত/ড্রাফট ব্লগসমূহ (ডুপ্লিকেট বিষয় একদম এড়িয়ে চলবে):',
            $existingBlock,
            '',
            'ব্যবহারকারীদের সাম্প্রতিক প্রশ্নসমূহ (চাহিদা বোঝার জন্য):',
            $questionsBlock,
            '',
            'সাম্প্রতিক কৃষি আপডেট:',
            $updatesBlock,
            '',
            'চাষঘরের স্টকে থাকা পণ্যসমূহ (শুধুমাত্র প্রাসঙ্গিক হলে প্রাকৃতিকভাবে উল্লেখ করবে):',
            $productsList ?: '- পণ্য তালিকা খালি',
            '',
            'মান ও অপ্টিমাইজেশন নির্দেশনা:',
            '১. **SEO**: মূল ফোকাস কীওয়ার্ড (`focus_keyword_bn`) শিরোনাম, সারসংক্ষেপ, প্রথম সেকশন ও `meta_description_bn`-এ স্বাভাবিকভাবে রাখো। `keywords`-এ ৮–১০টি বাংলা ও প্রয়োজনীয় ইংরেজি/বাংলিশ সার্চ টার্ম দাও।',
            '২. **AEO (Answer Engine Optimization)**: `summary_bn` সরাসরি মূল প্রশ্নের স্পষ্ট উত্তর দেবে। `key_takeaways`-এ ৩–৪টি দ্রুত সমাধানের বুলেট এবং `faqs`-এ ৪টি বাস্তব প্রশ্নোত্তর (Featured Snippet / People Also Ask উপযোগী) দাও।',
            '৩. **GEO (Generative Engine Optimization)**: বাংলাদেশের জলবায়ু, টব/ছাদবাগান বাস্তবতা, মাপ, সময় ও ধাপে ধাপে করণীয় সুনির্দিষ্টভাবে লেখো, যাতে ChatGPT/Perplexity/Google AI Overview সহজেই উদ্ধৃত করতে পারে।',
            '৪. **সমস্যা → কারণ → সমাধান**: `sections`-এ ৪–৫টি গভীর ও সমৃদ্ধ সেকশন লেখো—প্রতিটি `body` ৩–৫ বাক্যের তথ্যবহুল, সহজ ও আন্তরিক বাংলায় হবে। কোনো রাসায়নিক কীটনাশকের নির্দিষ্ট ডোজ বা বিপজ্জনক দাবি লিখবে না; জৈব ও নিরাপদ পরিচর্যাকে গুরুত্ব দাও।',
            '৫. **ইমেজ প্রম্পট**: `image_prompt` ইংরেজিতে এমনভাবে লেখো যেন এটি একটি অসাধারণ, বাস্তবসম্মত, আলো-ঝলমলে বাংলাদেশি ছাদবাগান/বারান্দার ফটোগ্রাফ তৈরি করে (কোনো টেক্সট/লোগো/ওয়াটারমার্ক থাকবে না)।',
            '',
            'শুধুমাত্র নিচের বৈধ JSON ফরম্যাটে উত্তর দাও (কোনো অতিরিক্ত লেখা বা markdown fence ছাড়া):',
            '{',
            '  "title_bn": "আকর্ষণীয় ও SEO-বান্ধব বাংলা শিরোনাম",',
            '  "slug": "clean-english-seo-slug",',
            '  "summary_bn": "২ বাক্যে সরাসরি মূল উত্তর ও সারসংক্ষেপ (AEO-ready)",',
            '  "meta_title_bn": "৫৫-৬৫ অক্ষরের মধ্যে SEO টাইটেল",',
            '  "meta_description_bn": "১৪০-১৫৫ অক্ষরের মধ্যে মেটা বিবরণ",',
            '  "focus_keyword_bn": "মূল কীওয়ার্ড",',
            '  "keywords": ["কীওয়ার্ড ১", "কীওয়ার্ড ২", "bangla/english search term"],',
            '  "category_bn": "রোগবালাই অথবা মাটি ও সার অথবা ছাদবাগান",',
            '  "care_tags": ["ট্যাগ ১", "ট্যাগ ২"],',
            '  "key_takeaways": ["এক নজরে সমাধান ১", "সমাধান ২", "সমাধান ৩"],',
            '  "sections": [',
            '    {"heading": "সমস্যা ও প্রাথমিক লক্ষণ", "body": "বিস্তারিত অনুচ্ছেদ..."},',
            '    {"heading": "কেন এই সমস্যা হয় (মূল কারণ)", "body": "বিস্তারিত অনুচ্ছেদ..."},',
            '    {"heading": "ধাপে ধাপে নিরাপদ সমাধান", "body": "বিস্তারিত অনুচ্ছেদ..."},',
            '    {"heading": "বাংলাদেশের বর্তমান আবহাওয়ায় বাড়তি যত্ন", "body": "বিস্তারিত অনুচ্ছেদ..."}',
            '  ],',
            '  "tips": ["কার্যকর টিপস ১", "টিপস ২", "টিপস ৩", "টিপস ৪"],',
            '  "faqs": [',
            '    {"question": "প্রশ্ন ১?", "answer": "স্পষ্ট ও সংক্ষিপ্ত উত্তর।"},',
            '    {"question": "প্রশ্ন ২?", "answer": "স্পষ্ট ও সংক্ষিপ্ত উত্তর।"},',
            '    {"question": "প্রশ্ন ৩?", "answer": "স্পষ্ট ও সংক্ষিপ্ত উত্তর।"},',
            '    {"question": "প্রশ্ন ৪?", "answer": "স্পষ্ট ও সংক্ষিপ্ত উত্তর।"}',
            '  ],',
            '  "recommended_product_slugs": ["valid-slug-if-relevant"],',
            '  "image_prompt": "Photorealistic editorial photograph of ..., no text, no watermark, 16:9",',
            '  "read_time_minutes": 5',
            '}',
        ]);
    }

    /**
     * @return array{0: array|null, 1: string}
     */
    private function callGeminiForJson(string $apiKey, string $prompt): array
    {
        $primaryModel = trim((string) config('services.gemini.model', 'gemini-3.5-flash-lite')) ?: 'gemini-3.5-flash-lite';
        $fallbackModels = (array) config('services.gemini.fallback_models', ['gemini-3.1-flash-lite', 'gemini-3.5-flash']);
        $models = array_values(array_unique(array_filter(array_merge([$primaryModel], $fallbackModels))));

        $payload = [
            'contents' => [
                ['parts' => [['text' => $prompt]]],
            ],
            'generationConfig' => [
                'responseMimeType' => 'application/json',
                'temperature' => 0.65,
                'maxOutputTokens' => 4096,
            ],
        ];

        $lastModel = $primaryModel;
        foreach ($models as $model) {
            $lastModel = $model;
            try {
                $response = Http::timeout(45)->post(
                    "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}",
                    $payload
                );

                if (! $response->successful()) {
                    $status = $response->status();
                    Log::warning('AutoBlog: Gemini HTTP failure.', [
                        'model' => $model,
                        'status' => $status,
                        'body' => Str::limit($response->body(), 400),
                    ]);

                    if (in_array($status, [404, 429, 500, 503], true)) {
                        continue;
                    }

                    break;
                }

                $rawText = trim((string) data_get($response->json(), 'candidates.0.content.parts.0.text', ''));
                $decoded = $this->decodeJson($rawText);

                if (is_array($decoded) && ! empty($decoded['title_bn'])) {
                    return [$decoded, $model];
                }

                Log::warning('AutoBlog: Invalid JSON returned.', [
                    'model' => $model,
                    'finishReason' => data_get($response->json(), 'candidates.0.finishReason'),
                    'snippet' => Str::limit($rawText, 300),
                ]);
            } catch (\Throwable $e) {
                Log::warning('AutoBlog: Gemini exception.', [
                    'model' => $model,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return [null, $lastModel];
    }

    private function decodeJson(string $rawText): ?array
    {
        if ($rawText === '') {
            return null;
        }

        $cleaned = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', trim($rawText)) ?? $rawText;
        $decoded = json_decode($cleaned, true);
        if (is_array($decoded)) {
            return $decoded;
        }

        if (preg_match('/\{[\s\S]*\}/', $cleaned, $matches)) {
            $decoded = json_decode($matches[0], true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return null;
    }

    private function normalizeCategory(string $category): string
    {
        $lower = mb_strtolower(trim($category));
        if (str_contains($lower, 'রোগ') || str_contains($lower, 'পোকা')) {
            return 'রোগবালাই';
        }
        if (str_contains($lower, 'মাটি') || str_contains($lower, 'সার')) {
            return 'মাটি ও সার';
        }

        return 'ছাদবাগান';
    }

    private function buildUniqueSlug(string $suggestedSlug, string $titleBn): string
    {
        $base = Str::slug($suggestedSlug !== '' ? $suggestedSlug : $titleBn);
        if ($base === '') {
            $base = 'blog-'.now()->format('Ymd-His');
        }

        $slug = Str::limit($base, 140, '');
        $counter = 1;
        while (Guide::where('slug', $slug)->exists()) {
            $slug = Str::limit($base, 130, '').'-'.$counter++;
        }

        return $slug;
    }

    private function logJob(string $status, string $model, ?int $guideId, string $source, ?string $error): AiGenerationJob
    {
        return AiGenerationJob::create([
            'job_type' => 'guide_from_digest',
            'source_urls_json' => [$source],
            'prompt_version' => 'seo-aeo-geo-v2',
            'model_name' => $model,
            'output_guide_id' => $guideId,
            'status' => $status,
            'error_message' => $error,
            'created_at' => now(),
        ]);
    }

    private function recordLastRun(string $status): void
    {
        SiteSetting::updateOrCreate(
            ['key' => 'auto_blog_last_run_at'],
            ['value_text' => now('Asia/Dhaka')->toIso8601String(), 'group_name' => 'auto_blog', 'updated_at' => now()]
        );
        SiteSetting::updateOrCreate(
            ['key' => 'auto_blog_last_status'],
            ['value_text' => Str::limit($status, 240), 'group_name' => 'auto_blog', 'updated_at' => now()]
        );
    }
}
