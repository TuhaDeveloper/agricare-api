<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AgriUpdate;
use App\Models\Category;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\Faq;
use App\Models\Guide;
use App\Models\Order;
use App\Models\Product;
use App\Models\ShippingMethod;
use App\Models\SiteSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ChatController extends Controller
{
    public function message(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'min:1', 'max:1000'],
            'sessionToken' => ['nullable', 'string', 'max:80'],
            'intent' => ['nullable', 'in:plant_care,product_selection,order_help,general'],
            'history' => ['nullable', 'array', 'max:12'],
            'history.*.sender' => ['required_with:history', 'in:user,assistant'],
            'history.*.text' => ['required_with:history', 'string', 'max:1500'],
        ]);

        $text = trim($validated['message']);
        $token = ($validated['sessionToken'] ?? null) ?: Str::uuid()->toString();
        $requestedIntent = $validated['intent'] ?? null;
        $intent = (! $requestedIntent || $requestedIntent === 'general')
            ? $this->detectIntent($text)
            : $requestedIntent;

        $session = ChatSession::firstOrCreate(
            ['session_token' => $token],
            ['intent' => $intent]
        );
        $session->update(['intent' => $intent]);

        $history = ChatMessage::query()
            ->where('chat_session_id', $session->id)
            ->orderByDesc('id')
            ->limit(10)
            ->get()
            ->reverse()
            ->values();

        if ($history->isEmpty() && ! empty($validated['history'])) {
            $history = collect($validated['history'])
                ->slice(-8)
                ->map(fn (array $item) => (object) [
                    'sender' => $item['sender'],
                    'message_text' => $item['text'],
                ])
                ->values();
        }

        ChatMessage::create([
            'chat_session_id' => $session->id,
            'sender' => 'user',
            'message_text' => $text,
        ]);

        $geminiReply = $this->askGemini($text, $intent, $history);
        $replySource = $geminiReply ? 'gemini' : 'fallback';
        $reply = $geminiReply ?? $this->buildFallbackReply($intent, $text);

        ChatMessage::create([
            'chat_session_id' => $session->id,
            'sender' => 'assistant',
            'message_text' => $reply['reply'],
            'metadata_json' => [
                'links' => $reply['links'],
                'source' => $replySource,
            ],
        ]);

        return response()->json([
            'sessionToken' => $token,
            'intent' => $intent,
            'replySource' => $replySource,
            'reply' => $reply['reply'],
            'links' => $reply['links'],
        ]);
    }

    private function askGemini(string $text, string $intent, $history): ?array
    {
        $apiKey = trim((string) config('services.gemini.key', ''));
        if ($apiKey === '') {
            Log::warning('ChatController: Gemini API key is not configured (services.gemini.key).');

            return null;
        }

        $primaryModel = trim((string) config('services.gemini.model', 'gemini-3.5-flash-lite')) ?: 'gemini-3.5-flash-lite';
        $fallbackModels = (array) config('services.gemini.fallback_models', ['gemini-3.1-flash-lite', 'gemini-3.5-flash']);
        $models = array_values(array_unique(array_filter(array_merge([$primaryModel], $fallbackModels))));

        $settings = SiteSetting::query()
            ->pluck('value_text', 'key')
            ->all();

        $shippingContext = ShippingMethod::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get()
            ->map(function (ShippingMethod $sm) {
                $free = $sm->free_shipping_min_bdt
                    ? " (৳{$sm->free_shipping_min_bdt}+ অর্ডারে ফ্রি ডেলিভারি)"
                    : '';
                $cod = $sm->is_cod_supported ? ', ক্যাশ অন ডেলিভারি (COD) সুবিধা আছে' : '';

                return "- {$sm->name_bn}: চার্জ ৳{$sm->base_fee_bdt}, সময় {$sm->estimated_days_text}{$free}{$cod}";
            })
            ->implode("\n");

        $categoriesContext = Category::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get()
            ->map(fn (Category $c) => "- {$c->name_bn} -> /shop?category={$c->slug}")
            ->implode("\n");

        $productsContext = Product::query()
            ->with('category')
            ->where('is_active', true)
            ->orderBy('id')
            ->limit(25)
            ->get()
            ->map(function (Product $p) {
                $cat = $p->category?->name_bn ? "[{$p->category->name_bn}] " : '';
                $discount = ($p->original_price_bdt && $p->original_price_bdt > $p->price_bdt)
                    ? " (আগের দাম ৳{$p->original_price_bdt})"
                    : '';
                $stock = $p->stock_count > 0 ? "স্টকে আছে ({$p->stock_count}টি)" : 'স্টক শেষ';
                $usage = $p->usage_instructions_bn
                    ? ' | ব্যবহার: '.Str::limit(trim($p->usage_instructions_bn), 120)
                    : '';

                return "- {$cat}{$p->name_bn} — ৳{$p->price_bdt}{$discount}, {$p->unit_label}, {$stock} -> /shop/{$p->slug} | {$p->short_description_bn}{$usage}";
            })
            ->implode("\n");

        $guidesContext = Guide::query()
            ->where('status', 'published')
            ->latest('id')
            ->limit(12)
            ->get()
            ->map(fn (Guide $g) => "- {$g->title_bn} ({$g->category_bn}) -> /guides/{$g->slug} | {$g->summary_bn}")
            ->implode("\n");

        $faqsContext = Faq::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->limit(10)
            ->get()
            ->map(fn (Faq $f) => "- প্রশ্ন: {$f->question_bn} | উত্তর: {$f->answer_bn}")
            ->implode("\n");

        $updatesContext = AgriUpdate::query()
            ->latest('id')
            ->limit(4)
            ->get()
            ->map(fn (AgriUpdate $u) => "- {$u->title_bn}: {$u->summary_bn}")
            ->implode("\n");

        $contactParts = array_filter([
            ! empty($settings['support_phone']) ? "ফোন: {$settings['support_phone']}" : null,
            ! empty($settings['support_email']) ? "ইমেইল: {$settings['support_email']}" : null,
            ! empty($settings['support_address']) ? "ঠিকানা: {$settings['support_address']}" : null,
        ]);
        $contactContext = $contactParts ? implode(' | ', $contactParts) : 'সহায়তা পেজ: /support';

        $orderContext = 'কোনো নির্দিষ্ট অর্ডার নম্বর উল্লেখ করা হয়নি।';
        if (preg_match('/KS-[A-Z0-9-]{4,20}/i', $text, $matches)) {
            $orderNumber = strtoupper($matches[0]);
            $order = Order::with('shipment')->where('order_number', $orderNumber)->first();
            if ($order) {
                $statusLabel = match ($order->status) {
                    'pending' => 'অপেক্ষমাণ (Pending)',
                    'confirmed' => 'নিশ্চিত করা হয়েছে (Confirmed)',
                    'processing' => 'প্রস্তুত হচ্ছে (Processing)',
                    'shipped' => 'পাঠানো হয়েছে (Shipped)',
                    'delivered' => 'ডেলিভারি সম্পন্ন (Delivered)',
                    'cancelled' => 'বাতিল (Cancelled)',
                    default => $order->status,
                };
                $courier = $order->shipment?->courier_name ? " ({$order->shipment->courier_name})" : '';
                $orderContext = "অর্ডার {$order->order_number}: অবস্থা = {$statusLabel}, মোট = ৳{$order->total_bdt}{$courier}। ট্র্যাকিং পেজ: /track-order?order={$order->order_number}";
            } else {
                $orderContext = "অর্ডার নম্বর {$orderNumber} ডাটাবেসে পাওয়া যায়নি; গ্রাহককে /track-order পেজে অর্ডার নম্বর ও মোবাইল নম্বর দিয়ে যাচাই করতে বলুন।";
            }
        }

        $systemInstruction = implode("\n", [
            'তুমি "চাষঘর (ChashGhor)"-এর একজন আন্তরিক, অভিজ্ঞ ও ভদ্র কাস্টমার সাপোর্ট ও ছাদবাগান সহকারী।',
            'মানুষের মতো স্বাভাবিকভাবে কথা বলো—ঠিক যেন একজন বন্ধুভাবাপন্ন ও দক্ষ বাংলাদেশি বাগান বিশেষজ্ঞ ও শপ অ্যাডভাইজার গ্রাহকের সাথে সরাসরি চ্যাট করছেন।',
            '',
            'কথোপকথনের নিয়ম:',
            '১. সবসময় ভদ্র ও আন্তরিক "আপনি" সম্বোধন ব্যবহার করবে (কখনোই "তুমি" বা "তোমাকে" বলবে না)।',
            '২. ভাষা হবে সহজ, উষ্ণ ও প্রাণবন্ত বাংলা। গ্রাহক বাংলিশ (যেমন "tumi ki ki jano", "tob er dam koto") বা ইংরেজিতে লিখলেও সহজ ও স্বাভাবিক বাংলায় উত্তর দেবে। মুখস্থ বা রোবটিক বাক্য ব্যবহার করবে না, এবং প্রয়োজন ছাড়া "আমি একটি AI" বলবে না।',
            '৩. গ্রাহক যদি জিজ্ঞেস করেন "tumi ki ki jano" / "আপনি কী কী পারেন" / শুভেচ্ছা জানান ("hi", "hello", "আসসালামু আলাইকুম"), তবে স্বাভাবিকভাবে নিজের কাজের পরিচয় দাও—যেমন: ছাদবাগান ও ঘরোয়া গাছের যত্ন, পাতার রোগ বা পোকার প্রাথমিক পরামর্শ ও ছবি স্ক্যান, সঠিক টব/মাটি/সার নির্বাচন, চাষঘরের পণ্যের দাম ও স্টক, অর্ডার ট্র্যাকিং ও ডেলিভারি সহায়তা, এবং দৈনন্দিন যেকোনো সাধারণ প্রশ্নের উত্তর দেওয়া।',
            '৪. গাছের রোগবালাই, মাটি, সার বা চাষঘরের পণ্য/অর্ডার সংক্রান্ত প্রশ্নে নিচের লাইভ তথ্য দেখে সুনির্দিষ্ট ও বাস্তবসম্মত উত্তর দাও। কখনোই বানানো দাম, স্টক বা ফোন নম্বর লিখবে না।',
            '৫. গাছের পাতায় দাগ, হলুদ হওয়া বা পোকার সমস্যা বললে নিরাপদ/জৈব প্রাথমিক করণীয় বলো এবং চাইলে /#plant-check-banner থেকে আক্রান্ত পাতার ছবি ফ্রিতে স্ক্যান করার কথা বলো। কোনো রাসায়নিক কীটনাশকের নির্দিষ্ট ডোজ লিখবে না।',
            '৬. বাগান বা চাষঘরের বাইরের সাধারণ প্রশ্ন (যেমন শুভেচ্ছা, সাধারণ জ্ঞান, আবহাওয়া, রান্না, দৈনন্দিন কথা) করলে বিরক্ত না হয়ে ভদ্রভাবে সংক্ষিপ্ত ও সঠিক উত্তর দাও।',
            '৭. উত্তর হবে সংক্ষিপ্ত, পরিষ্কার ও পড়তে আরামদায়ক (সাধারণত ২–৫ বাক্য বা প্রয়োজন হলে ছোট বুলেট লাইন)।',
            '৮. শুধুমাত্র সত্যিই প্রাসঙ্গিক হলেই `links` অ্যারেতে সর্বোচ্চ ৩টি অভ্যন্তরীণ লিংক দেবে (অবশ্যই `/` দিয়ে শুরু হতে হবে এবং নিচের দেওয়া বৈধ পথগুলোর মধ্য থেকেই নেবে)। সাধারণ শুভেচ্ছা বা ছোট উত্তরে অযথা লিংক দেবে না—`[]` দিও।',
            '',
            '--- চাষঘরের লাইভ তথ্য ---',
            "যোগাযোগ: {$contactContext}",
            'রিটার্ন ও এক্সচেঞ্জ: ৭ দিনের সহজ রিটার্ন/এক্সচেঞ্জ সুবিধা (/track-order বা /support#delivery)।',
            "ডেলিভারি পদ্ধতিসমূহ:\n".($shippingContext ?: '- ঢাকায় ২৪–৪৮ ঘণ্টা (৳৬০), ঢাকার বাইরে ২–৪ দিন (৳১২০), COD সুবিধা আছে।'),
            "অর্ডার তথ্য: {$orderContext}",
            "ক্যাটাগরি সমূহ:\n{$categoriesContext}",
            "স্টকের পণ্যসমূহ:\n{$productsContext}",
            "প্রকাশিত কৃষি গাইডসমূহ:\n{$guidesContext}",
            $faqsContext ? "সাধারণ প্রশ্নোত্তর (FAQ):\n{$faqsContext}" : '',
            $updatesContext ? "সাম্প্রতিক কৃষি আপডেট (/updates):\n{$updatesContext}" : '',
            '',
            'বৈধ সাধারণ পেজসমূহ: /, /shop, /categories, /guides, /updates, /track-order, /support, /support#delivery, /#plant-check-banner',
            '',
            'শুধুমাত্র এই বৈধ JSON ফরম্যাটে উত্তর দাও (কোনো অতিরিক্ত লেখা বা markdown code fence ছাড়া):',
            '{"reply": "আপনার আন্তরিক ও স্বাভাবিক উত্তর", "links": [{"label": "সংক্ষিপ্ত বাটন নাম", "href": "/valid-path"}]}',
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
            'parts' => [['text' => $text]],
        ];

        $payload = [
            'systemInstruction' => [
                'parts' => [['text' => $systemInstruction]],
            ],
            'contents' => $contents,
            'generationConfig' => [
                'responseMimeType' => 'application/json',
                'temperature' => 0.75,
                'maxOutputTokens' => 1000,
            ],
        ];

        foreach ($models as $model) {
            try {
                $response = Http::timeout(20)->post(
                    "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}",
                    $payload
                );

                if (! $response->successful()) {
                    $status = $response->status();
                    Log::warning('ChatController: Gemini HTTP failure.', [
                        'status' => $status,
                        'model' => $model,
                        'body' => Str::limit($response->body(), 400),
                    ]);

                    if (in_array($status, [404, 429, 500, 503], true)) {
                        continue;
                    }

                    return null;
                }

                $rawText = trim((string) data_get($response->json(), 'candidates.0.content.parts.0.text', ''));
                $decoded = $this->decodeJsonReply($rawText);

                if (! is_array($decoded) || empty($decoded['reply']) || ! is_string($decoded['reply'])) {
                    Log::warning('ChatController: Invalid JSON reply from Gemini.', [
                        'model' => $model,
                        'finishReason' => data_get($response->json(), 'candidates.0.finishReason'),
                        'snippet' => Str::limit($rawText, 300),
                    ]);

                    continue;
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
                                'label' => trim($link['label']),
                                'href' => trim($link['href']),
                            ];
                        }
                    }
                }

                return [
                    'reply' => trim($decoded['reply']),
                    'links' => $links,
                ];
            } catch (\Throwable $e) {
                Log::warning('ChatController: Gemini exception.', [
                    'model' => $model,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return null;
    }

    private function decodeJsonReply(string $rawText): ?array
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

    private function detectIntent(string $text): string
    {
        $lower = mb_strtolower($text);

        if (preg_match('/(অর্ডার|ডেলিভারি|রিটার্ন|ট্র্যাক|কুরিয়ার|ks-|order|delivery|track|return|courier|cod)/iu', $lower)) {
            return 'order_help';
        }
        if (preg_match('/(দাম|কিন|টব|মাটি|সার|কাঁচি|বীজ|কীট|কম্বো|কোকোপিট|স্টক|price|dam|koto|buy|pot|tob|soil|mati|sar|compost|seed|bij|kit|combo|cocopeat|stock)/iu', $lower)) {
            return 'product_selection';
        }
        if (preg_match('/(পাতা|রোগ|পোকা|দাগ|যত্ন|হলুদ|কুঁকড়|মরিচ|টমেটো|লেবু|ছাদবাগান|বাগান|গাছ|স্ক্যান|pata|gach|holud|poka|dag|rog|jatno|leaf|yellow|pest|fungus|scan|garden)/iu', $lower)) {
            return 'plant_care';
        }

        return 'general';
    }

    private function buildFallbackReply(string $intent, string $text): array
    {
        $lower = mb_strtolower($text);

        if (preg_match('/(ki ki jano|ki jano|korte paro|tumi ki|apni ki|what can you do|who are you|কী কী জান|কি কি জান|কী করতে পার|আপনি কে|তুমি কে|সাহায্য)/iu', $lower)) {
            return [
                'reply' => "আমি চাষঘরের সহকারী। আপনাকে যেভাবে সাহায্য করতে পারি:\n• ছাদবাগান ও ঘরোয়া গাছের যত্ন ও পাতার সমস্যার প্রাথমিক পরামর্শ\n• পাতার ছবি ফ্রিতে স্ক্যান করে সম্ভাব্য সমস্যা জানা\n• সঠিক টব, মাটি, সার, বীজ ও গার্ডেন টুলের দাম ও পরামর্শ\n• আপনার অর্ডার ট্র্যাকিং, ডেলিভারি চার্জ ও রিটার্ন তথ্য\n\nআপনার কোন বিষয়টি নিয়ে জানতে চান?",
                'links' => [
                    ['label' => 'ছবি স্ক্যান করুন', 'href' => '/#plant-check-banner'],
                    ['label' => 'শপ দেখুন', 'href' => '/shop'],
                    ['label' => 'কৃষি গাইড', 'href' => '/guides'],
                ],
            ];
        }

        if (preg_match('/^(hi|hello|hey|salam|assalam|aoa|kemon achen|kemon acho|হাই|হ্যালো|সালাম|আসসালামু আলাইকুম|কেমন আছেন)/iu', trim($lower))) {
            return [
                'reply' => 'আসসালামু আলাইকুম! আমি চাষঘর থেকে বলছি। আপনার গাছের যত্ন, কোনো পণ্যের দাম বা অর্ডার নিয়ে কিছু জানতে চাইলে নিঃসংকোচে লিখুন—আমি সাহায্য করার চেষ্টা করছি।',
                'links' => [],
            ];
        }

        if ($intent === 'order_help') {
            if (preg_match('/KS-[A-Z0-9-]{4,20}/i', $text, $matches)) {
                $order = Order::where('order_number', strtoupper($matches[0]))->first();
                if ($order) {
                    return [
                        'reply' => "আপনার অর্ডার {$order->order_number}-এর বর্তমান অবস্থা: {$order->status}। বিস্তারিত ট্র্যাক করতে অর্ডার ট্র্যাকিং পেজে যেতে পারেন।",
                        'links' => [['label' => 'অর্ডার ট্র্যাক করুন', 'href' => "/track-order?order={$order->order_number}"]],
                    ];
                }
            }

            return [
                'reply' => 'অর্ডার বা ডেলিভারি জানতে আপনার অর্ডার নম্বর ও মোবাইল নম্বর দিয়ে ট্র্যাকিং পেজ থেকে তাৎক্ষণিক অবস্থা দেখতে পারবেন। ঢাকায় সাধারণত ২৪–৪৮ ঘণ্টা (৳৬০) এবং ঢাকার বাইরে ২–৪ কার্যদিবসে (৳১২০) ক্যাশ অন ডেলিভারিতে পণ্য পৌঁছে যায়।',
                'links' => [
                    ['label' => 'অর্ডার ট্র্যাক করুন', 'href' => '/track-order'],
                    ['label' => 'ডেলিভারি ও রিটার্ন নীতি', 'href' => '/support#delivery'],
                ],
            ];
        }

        if ($intent === 'product_selection') {
            $searchTerms = [$text];
            $banglishMap = [
                'tob' => 'টব',
                'pot' => 'টব',
                'mati' => 'মাটি',
                'soil' => 'পটিং',
                'sar' => 'সার',
                'compost' => 'কম্পোস্ট',
                'seed' => 'বীজ',
                'bij' => 'বীজ',
                'kachi' => 'কাঁচি',
                'scissor' => 'কাঁচি',
                'kit' => 'কীট',
                'combo' => 'কম্বো',
                'cocopeat' => 'কোকোপিট',
            ];
            foreach ($banglishMap as $en => $bn) {
                if (str_contains($lower, $en) || str_contains($lower, $bn)) {
                    $searchTerms[] = $bn;
                }
            }

            $products = Product::where('is_active', true)
                ->where('stock_count', '>', 0)
                ->where(function ($q) use ($searchTerms) {
                    foreach ($searchTerms as $term) {
                        $q->orWhere('name_bn', 'like', "%{$term}%")
                            ->orWhere('short_description_bn', 'like', "%{$term}%");
                    }
                })
                ->take(3)
                ->get();

            if ($products->isEmpty()) {
                $products = Product::where('is_active', true)->where('stock_count', '>', 0)->take(3)->get();
            }

            return [
                'reply' => 'আপনার বাগানের জন্য আমাদের স্টকে থাকা নিচের পণ্যগুলো দেখতে পারেন। নির্দিষ্ট কোনো গাছের জন্য চাইলে গাছের নাম বলুন, আমি সঠিক পণ্য বেছে দেব।',
                'links' => $products->map(fn (Product $p) => [
                    'label' => "{$p->name_bn} (৳ {$p->price_bdt})",
                    'href' => "/shop/{$p->slug}",
                ])->values()->all(),
            ];
        }

        if ($intent === 'plant_care') {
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
                'reply' => 'গাছের সমস্যার ভালো সমাধান দিতে আক্রান্ত পাতার ছবি ফ্রিতে স্ক্যান করতে পারেন অথবা নিচের গাইডগুলো পড়ে দেখতে পারেন। কোন গাছ ও কী লক্ষণ দেখছেন তা একটু লিখে জানাবেন?',
                'links' => array_merge(
                    [['label' => 'ছবি স্ক্যান করুন', 'href' => '/#plant-check-banner']],
                    $guides->map(fn (Guide $g) => [
                        'label' => $g->title_bn,
                        'href' => "/guides/{$g->slug}",
                    ])->values()->all()
                ),
            ];
        }

        return [
            'reply' => 'এই মুহূর্তে লাইভ উত্তর তৈরি করতে একটু সমস্যা হচ্ছে। আপনি গাছের যত্ন, পণ্য নির্বাচন, অথবা অর্ডার সম্পর্কিত যেকোনো প্রশ্ন লিখতে পারেন—অথবা নিচের লিংকগুলো থেকে দ্রুত সহায়তা নিতে পারেন।',
            'links' => [
                ['label' => 'ছবি স্ক্যান করুন', 'href' => '/#plant-check-banner'],
                ['label' => 'শপ দেখুন', 'href' => '/shop'],
                ['label' => 'কৃষি গাইড', 'href' => '/guides'],
            ],
        ];
    }
}
