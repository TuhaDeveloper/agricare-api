<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\Guide;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class ChatController extends Controller
{
    public function message(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'min:1', 'max:1000'],
            'sessionToken' => ['nullable', 'string', 'max:80'],
            'intent' => ['nullable', 'in:plant_care,product_selection,order_help,general'],
        ]);

        $text = trim($validated['message']);
        $token = ($validated['sessionToken'] ?? null) ?: Str::uuid()->toString();
        $intent = ($validated['intent'] ?? null) ?: $this->detectIntent($text);

        $session = ChatSession::firstOrCreate(
            ['session_token' => $token],
            ['intent' => $intent]
        );
        $session->update(['intent' => $intent]);

        $history = ChatMessage::query()
            ->where('chat_session_id', $session->id)
            ->orderByDesc('id')
            ->limit(8)
            ->get()
            ->reverse()
            ->values();

        ChatMessage::create([
            'chat_session_id' => $session->id,
            'sender' => 'user',
            'message_text' => $text,
        ]);

        $reply = $this->askGemini($text, $intent, $history)
            ?? $this->buildFallbackReply($intent, $text);

        ChatMessage::create([
            'chat_session_id' => $session->id,
            'sender' => 'assistant',
            'message_text' => $reply['reply'],
            'metadata_json' => ['links' => $reply['links']],
        ]);

        return response()->json([
            'sessionToken' => $token,
            'intent' => $intent,
            'reply' => $reply['reply'],
            'links' => $reply['links'],
        ]);
    }

    private function askGemini(string $text, string $intent, $history): ?array
    {
        $apiKey = trim((string) env('GEMINI_API_KEY', ''));
        if ($apiKey === '') {
            return null;
        }

        $model = trim((string) env('GEMINI_MODEL', 'gemini-3.5-flash-lite')) ?: 'gemini-3.5-flash-lite';

        $productsContext = Product::query()
            ->where('is_active', true)
            ->select(['name_bn', 'slug', 'price_bdt', 'stock_count', 'unit_label', 'short_description_bn'])
            ->limit(15)
            ->get()
            ->map(fn (Product $p) => "- {$p->name_bn} (৳{$p->price_bdt}, {$p->unit_label}, স্টক: {$p->stock_count}) -> লিংক: /shop/{$p->slug} | {$p->short_description_bn}")
            ->implode("\n");

        $guidesContext = Guide::query()
            ->where('status', 'published')
            ->select(['title_bn', 'slug', 'summary_bn'])
            ->limit(10)
            ->get()
            ->map(fn (Guide $g) => "- {$g->title_bn} -> লিংক: /guides/{$g->slug} | {$g->summary_bn}")
            ->implode("\n");

        $orderContext = 'কোনো নির্দিষ্ট অর্ডার নম্বর উল্লেখ করা হয়নি।';
        if (preg_match('/KS-[A-Z0-9-]{4,20}/i', $text, $matches)) {
            $order = Order::with('shipment')->where('order_number', strtoupper($matches[0]))->first();
            if ($order) {
                $courier = $order->shipment?->courier_name ? " ({$order->shipment->courier_name})" : '';
                $orderContext = "অর্ডার {$order->order_number}: অবস্থা={$order->status}, মোট=৳{$order->total_bdt}{$courier}। ট্র্যাকিং পেজ: /track-order?order={$order->order_number}";
            } else {
                $orderContext = "অর্ডার নম্বর {$matches[0]} ডাটাবেসে পাওয়া যায়নি; গ্রাহককে /track-order পেজে অর্ডার নম্বর ও ফোন দিয়ে যাচাই করতে বলুন।";
            }
        }

        $systemInstruction = implode("\n", [
            'তুমি "কৃষিসেবা (KrishiSheva)"-এর একজন আন্তরিক, বন্ধুত্বপূর্ণ এবং মানুষের মতো কথা বলা AI সহকারী।',
            'ব্যবহারকারী যেকোনো বিষয়ে প্রশ্ন করতে পারেন—গাছের যত্ন, ছাদবাগান, রোগবালাই, পণ্য বা দাম, অর্ডার/ডেলিভারি, অথবা একদম বাইরের যেকোনো সাধারণ প্রশ্ন।',
            'নির্দেশনা:',
            '১. সবসময় মানুষের মতো স্বাভাবিক, উষ্ণ ও সহজ বাংলায় উত্তর দাও (ব্যবহারকারী ইংরেজি বা বাংলিশে লিখলেও সহজ বাংলায় আন্তরিকভাবে উত্তর দাও)। মুখস্থ বা রোবটিক উত্তর দেবে না।',
            '২. গাছ, বাগান, মাটি, সার বা কৃষিসেবার পণ্য/অর্ডার নিয়ে প্রশ্ন হলে নিচের লাইভ তথ্য ব্যবহার করে সঠিক ও বাস্তবসম্মত পরামর্শ দাও। পাতার রোগ বোঝার জন্য ছবি স্ক্যান করতে /#plant-check উল্লেখ করতে পারো।',
            '৩. যদি ব্যবহারকারী বাগান বা কৃষিসেবার বাইরের কোনো সাধারণ প্রশ্ন করেন (যেমন সাধারণ জ্ঞান, শুভেচ্ছা, রান্না, দৈনন্দিন কথা), তবে বিরক্ত না হয়ে ভদ্র ও বন্ধুত্বপূর্ণভাবে সঠিক সংক্ষিপ্ত উত্তর দাও।',
            '৪. উত্তর সংক্ষিপ্ত ও পয়েন্ট-ভিত্তিক বা সহজ প্যারাগ্রাফে দাও (২-৫ বাক্য), যাতে চ্যাটবক্সে পড়তে আরাম হয়।',
            '৫. শুধুমাত্র প্রাসঙ্গিক হলেই `links` অ্যারেতে সর্বোচ্চ ৩টি লিংক দাও (অন্যথায় খালি অ্যারে `[]` দাও)।',
            '',
            '--- কৃষিসেবার তথ্য ---',
            'ডেলিভারি ও রিটার্ন: ঢাকায় ২৪–৪৮ ঘণ্টা (৳৬০), ঢাকার বাইরে ২–৪ দিন (৳১২০), ক্যাশ অন ডেলিভারি (COD), ৭ দিনের সহজ রিটার্ন/এক্সচেঞ্জ (/track-order)।',
            "অর্ডার তথ্য: {$orderContext}",
            "স্টকের পণ্যসমূহ:\n{$productsContext}",
            "প্রকাশিত কৃষি গাইডসমূহ:\n{$guidesContext}",
            '',
            'শুধুমাত্র এই বৈধ JSON ফরম্যাটে উত্তর দাও:',
            '{"reply": "তোমার আন্তরিক উত্তর", "links": [{"label": "বাটনের লেখা", "href": "/valid-path"}]}',
        ]);

        $contents = [];
        foreach ($history as $item) {
            $contents[] = [
                'role' => $item->sender === 'user' ? 'user' : 'model',
                'parts' => [['text' => $item->message_text]],
            ];
        }
        $contents[] = [
            'role' => 'user',
            'parts' => [['text' => "[ইঙ্গিত: {$intent}] {$text}"]],
        ];

        try {
            $response = Http::timeout(25)->post(
                "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}",
                [
                    'systemInstruction' => [
                        'parts' => [['text' => $systemInstruction]],
                    ],
                    'contents' => $contents,
                    'generationConfig' => [
                        'responseMimeType' => 'application/json',
                        'temperature' => 0.7,
                        'maxOutputTokens' => 600,
                    ],
                ]
            );

            if (! $response->successful()) {
                return null;
            }

            $rawText = (string) data_get($response->json(), 'candidates.0.content.parts.0.text', '');
            $decoded = json_decode($rawText, true);

            if (! is_array($decoded) || empty($decoded['reply']) || ! is_string($decoded['reply'])) {
                return null;
            }

            $links = [];
            if (isset($decoded['links']) && is_array($decoded['links'])) {
                foreach (array_slice($decoded['links'], 0, 3) as $link) {
                    if (
                        is_array($link) &&
                        ! empty($link['label']) &&
                        ! empty($link['href']) &&
                        is_string($link['label']) &&
                        is_string($link['href']) &&
                        str_starts_with($link['href'], '/')
                    ) {
                        $links[] = [
                            'label' => $link['label'],
                            'href' => $link['href'],
                        ];
                    }
                }
            }

            return [
                'reply' => trim($decoded['reply']),
                'links' => $links,
            ];
        } catch (\Throwable) {
            return null;
        }
    }

    private function detectIntent(string $text): string
    {
        $lower = mb_strtolower($text);
        if (str_contains($lower, 'অর্ডার') || str_contains($lower, 'ডেলিভারি') || str_contains($lower, 'ks-')) {
            return 'order_help';
        }
        if (str_contains($lower, 'দাম') || str_contains($lower, 'কিন') || str_contains($lower, 'টব') || str_contains($lower, 'মাটি') || str_contains($lower, 'কাঁচি')) {
            return 'product_selection';
        }
        if (str_contains($lower, 'পাতা') || str_contains($lower, 'রোগ') || str_contains($lower, 'পোকা') || str_contains($lower, 'দাগ') || str_contains($lower, 'যত্ন')) {
            return 'plant_care';
        }

        return 'general';
    }

    private function buildFallbackReply(string $intent, string $text): array
    {
        if ($intent === 'order_help') {
            if (preg_match('/KS-[A-Z0-9-]{4,20}/i', $text, $matches)) {
                $order = Order::where('order_number', strtoupper($matches[0]))->first();
                if ($order) {
                    return [
                        'reply' => "অর্ডার {$order->order_number}-এর বর্তমান অবস্থা: {$order->status}। বিস্তারিত ট্র্যাক করতে অর্ডার ট্র্যাকিং পেজে যান।",
                        'links' => [['label' => 'অর্ডার ট্র্যাক করুন', 'href' => '/track-order']],
                    ];
                }
            }

            return [
                'reply' => 'অর্ডার বা ডেলিভারি জানতে আপনার অর্ডার নম্বর ও মোবাইল নম্বর দিয়ে ট্র্যাকিং পেজ থেকে তাৎক্ষণিক অবস্থা দেখতে পারবেন। ঢাকায় ডেলিভারি ২৪–৪৮ ঘণ্টা এবং বাইরে ২–৪ দিন।',
                'links' => [
                    ['label' => 'অর্ডার ট্র্যাক করুন', 'href' => '/track-order'],
                    ['label' => 'ডেলিভারি ও রিটার্ন নীতি', 'href' => '/support#delivery'],
                ],
            ];
        }

        if ($intent === 'product_selection') {
            $products = Product::where('is_active', true)
                ->where('stock_count', '>', 0)
                ->where(function ($q) use ($text) {
                    $q->where('name_bn', 'like', "%{$text}%")
                        ->orWhere('short_description_bn', 'like', "%{$text}%");
                })
                ->take(2)
                ->get();

            if ($products->isEmpty()) {
                $products = Product::where('is_active', true)->where('stock_count', '>', 0)->take(2)->get();
            }

            return [
                'reply' => 'আপনার বাগানের জন্য আমাদের স্টকে থাকা নিচের পণ্যগুলো দেখতে পারেন:',
                'links' => $products->map(fn (Product $p) => [
                    'label' => "{$p->name_bn} (৳ {$p->price_bdt})",
                    'href' => "/shop/{$p->slug}",
                ])->values()->all(),
            ];
        }

        $guides = Guide::where('status', 'published')
            ->where(function ($q) use ($text) {
                $q->where('title_bn', 'like', "%{$text}%")
                    ->orWhere('summary_bn', 'like', "%{$text}%")
                    ->orWhere('category_bn', 'like', "%{$text}%");
            })
            ->take(2)
            ->get();

        if ($guides->isEmpty()) {
            $guides = Guide::where('status', 'published')->take(2)->get();
        }

        return [
            'reply' => 'গাছের সমস্যার জন্য আক্রান্ত পাতার ছবি স্ক্যান করতে পারেন অথবা নিচের প্রকাশিত গাইডগুলো পড়ে দেখতে পারেন:',
            'links' => $guides->map(fn (Guide $g) => [
                'label' => $g->title_bn,
                'href' => "/guides/{$g->slug}",
            ])->values()->all(),
        ];
    }
}
