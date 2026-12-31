<?php

namespace App\Console\Commands;

use App\Services\AutoBlogGeneratorService;
use Illuminate\Console\Command;

class RunAutoBlog extends Command
{
    protected $signature = 'app:run-auto-blog {--force : Ignore schedule/enabled toggle and generate immediately} {--topic= : Optional topic to write about}';

    protected $description = 'Automatically analyze current Bangladesh gardening season and generate an SEO/AEO/GEO optimized Bangla blog';

    public function handle(AutoBlogGeneratorService $service): int
    {
        $force = (bool) $this->option('force');
        $topic = trim((string) ($this->option('topic') ?? ''));

        if (! $force && ! $service->shouldRunNow()) {
            $this->info('Auto-blog is disabled or not due yet.');

            return self::SUCCESS;
        }

        try {
            $result = $service->generateBlog([
                'topic' => $topic !== '' ? $topic : null,
                'trigger' => $force ? 'manual_cli' : 'scheduled',
            ]);

            $guide = $result['guide'];
            $this->info("Generated guide #{$guide->id}: {$guide->title_bn} (status: {$guide->status}, image: {$guide->image_provider})");
            $this->line($result['imageNote']);

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('Auto-blog generation failed: '.$e->getMessage());

            return self::FAILURE;
        }
    }
}
