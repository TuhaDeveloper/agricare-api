<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Guide;
use App\Models\PlantScan;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class PlantCheckController extends Controller
{
    public function analyze(Request $request): JsonResponse
    {
        $request->validate([
            'image' => ['required', 'image', 'max:10240'],
            'plant_name' => ['nullable', 'string', 'max:120'],
            'symptoms' => ['nullable', 'string', 'max:255'],
            'duration' => ['nullable', 'string', 'max:80'],
        ]);

        $image = $request->file('image');
        $storedPath = $image->store('private/plant-scans');

        $plantName = $request->string('plant_name')->trim()->toString();
        $symptoms = $request->string('symptoms')->trim()->toString();
        $duration = $request->string('duration')->trim()->toString();

        $apiKey = trim((string) config('services.gemini.key', ''));
        $analysis = null;

        if ($apiKey !== '') {
            $analysis = $this->callGeminiFlash($apiKey, $image->getRealPath(), $image->getMimeType() ?: 'image/jpeg', $plantName, $symptoms, $duration);
        }

        if (! $analysis) {
            return response()->json([
                'mode' => 'pending',
                'message' => 'ছবিটি নিরাপদে সংরক্ষিত হয়েছে। লাইভ AI বিশ্লেষণের জন্য Laravel .env-এ GEMINI_API_KEY যুক্ত করুন।',
            ]);
        }

        $tags = $analysis['tags'] ?? ['পাতায় দাগ'];
        $careTags = $analysis['careTags'] ?? ['leaf_spot', 'pruning', 'care'];

        $matchedProducts = Product::query()
            ->with('images')
            ->where('is_active', true)
            ->where('stock_count', '>', 0)
            ->get()
            ->filter(function (Product $product) use ($careTags) {
                $productTags = $product->care_tags_json ?? [];
                return count(array_intersect($careTags, $productTags)) > 0;
            })
            ->take(3)
            ->values();

        if ($matchedProducts->isEmpty()) {
            $matchedProducts = Product::query()
                ->with('images')
                ->where('is_active', true)
                ->where('stock_count', '>', 0)
                ->take(3)
                ->get();
        }

        $matchedGuides = Guide::query()
            ->where('status', 'published')
            ->take(2)
            ->get();

        $scan = PlantScan::create([
            'scan_uuid' => (string) Str::uuid(),
            'image_path' => $storedPath,
            'plant_name' => $plantName ?: null,
            'symptoms_input' => $symptoms ?: null,
            'duration_input' => $duration ?: null,
            'detected_tags_json' => $tags,
            'observed_symptoms_bn' => $analysis['observedSymptoms'] ?? null,
            'possible_causes_json' => $analysis['possibleCauses'] ?? [],
            'uncertainty_note_bn' => $analysis['uncertaintyNote'] ?? null,
            'action_steps_json' => $analysis['actionSteps'] ?? [],
            'recommended_guide_ids_json' => $matchedGuides->pluck('id')->all(),
            'recommended_product_ids_json' => $matchedProducts->pluck('id')->all(),
            'status' => 'completed',
        ]);

        return response()->json([
            'mode' => 'live',
            'scanUuid' => $scan->scan_uuid,
            'message' => 'AI-ভিত্তিক প্রাথমিক বিশ্লেষণ সম্পন্ন হয়েছে।',
            'plantIdentification' => $analysis['plantIdentification'] ?? null,
            'tags' => $tags,
            'observedSymptoms' => $analysis['observedSymptoms'] ?? '',
            'possibleCauses' => $analysis['possibleCauses'] ?? [],
            'alternativeCauses' => $analysis['alternativeCauses'] ?? [],
            'additionalInfoNeeded' => $analysis['additionalInfoNeeded'] ?? [],
            'uncertaintyNote' => $analysis['uncertaintyNote'] ?? '',
            'actionSteps' => $analysis['actionSteps'] ?? [],
            'recommendedGuides' => $matchedGuides->map(fn (Guide $g) => [
                'slug' => $g->slug,
                'title' => $g->title_bn,
                'category' => $g->category_bn,
            ]),
            'recommendedProducts' => $matchedProducts->map(fn (Product $p) => [
                'id' => (string) $p->id,
                'slug' => $p->slug,
                'name' => $p->name_bn,
                'priceBdt' => $p->price_bdt,
                'imageUrl' => $p->images->first()?->url ?? '/images/product-clay-pot.jpg',
            ]),
        ]);
    }

    private function callGeminiFlash(
        string $apiKey,
        string $filePath,
        string $mimeType,
        string $plantName,
        string $symptoms,
        string $duration
    ): ?array {
        $model = trim((string) config('services.gemini.flash_model', 'gemini-3.5-flash-lite')) ?: 'gemini-3.5-flash-lite';
        $base64 = base64_encode(file_get_contents($filePath));

        $prompt = "আপনি বাংলাদেশের ছাদবাগান ও ঘরোয়া বাগানের জন্য একজন সহায়ক AI উদ্ভিদ-পরিচর্যা সহকারী।\n"
            ."এই পাতার ছবিটি পর্যবেক্ষণ করে বাংলায় JSON ফরম্যাটে উত্তর দিন। নিশ্চিত রোগ নির্ণয় দাবি করবেন না এবং রাসায়নিক কীটনাশকের ডোজ লিখবেন না।\n"
            .($plantName ? "গাছের নাম: {$plantName}\n" : '')
            .($symptoms ? "লক্ষণ: {$symptoms}\n" : '')
            .($duration ? "সময়কাল: {$duration}\n" : '')
            ."JSON schema: {\"plantIdentification\":\"...\",\"tags\":[\"...\"],\"careTags\":[\"leaf_spot\",\"pruning\",\"soil\",\"nutrient\",\"pest\",\"care\"],\"observedSymptoms\":\"...\",\"possibleCauses\":[\"...\"],\"alternativeCauses\":[\"...\"],\"additionalInfoNeeded\":[\"...\"],\"uncertaintyNote\":\"...\",\"actionSteps\":[\"...\"]}";

        $response = Http::timeout(25)->post(
            "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}",
            [
                'contents' => [[
                    'parts' => [
                        ['text' => $prompt],
                        ['inline_data' => ['mime_type' => $mimeType, 'data' => $base64]],
                    ],
                ]],
                'generationConfig' => [
                    'responseMimeType' => 'application/json',
                    'temperature' => 0.3,
                ],
            ]
        );

        if (! $response->successful()) {
            return null;
        }

        $text = data_get($response->json(), 'candidates.0.content.parts.0.text');
        if (! is_string($text)) {
            return null;
        }

        return json_decode($text, true);
    }
}
