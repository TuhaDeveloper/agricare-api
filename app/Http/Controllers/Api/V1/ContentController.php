<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AgriUpdate;
use App\Models\Banner;
use App\Models\Category;
use App\Models\Faq;
use App\Models\Guide;
use App\Models\GuideQuestion;
use App\Models\SiteSetting;
use App\Models\SupportLead;
use App\Models\Testimonial;
use App\Models\UnmetDemand;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ContentController extends Controller
{
    public function storefront(): JsonResponse
    {
        $banners = Banner::where('is_active', true)->get()->keyBy('key');
        $testimonials = Testimonial::where('is_active', true)->orderBy('sort_order')->get();
        $faqs = Faq::where('is_active', true)->orderBy('sort_order')->get();
        $settings = SiteSetting::all()->pluck('value_text', 'key');
        $categories = Category::where('is_active', true)
            ->orderBy('sort_order')
            ->get()
            ->map(fn (Category $cat) => [
                'id' => (string) $cat->id,
                'slug' => $cat->slug,
                'name' => $cat->name_bn,
                'description' => $cat->description_bn,
                'imageUrl' => $cat->image_url,
                'imageAlt' => $cat->name_bn,
            ]);

        return response()->json([
            'banners' => $banners,
            'testimonials' => $testimonials,
            'faqs' => $faqs,
            'settings' => $settings,
            'categories' => $categories,
        ]);
    }
    public function guides(Request $request): JsonResponse
    {
        $query = Guide::query()
            ->where('status', 'published')
            ->orderByDesc('published_at');

        if ($request->filled('q')) {
            $term = $request->string('q')->toString();
            $query->where(function ($q) use ($term) {
                $q->where('title_bn', 'like', "%{$term}%")
                    ->orWhere('summary_bn', 'like', "%{$term}%")
                    ->orWhere('category_bn', 'like', "%{$term}%");
            });
        }

        $guides = $query->get()->map(fn (Guide $g) => $this->transformGuide($g));

        return response()->json(['data' => $guides]);
    }

    public function showGuide(string $slug): JsonResponse
    {
        $guide = Guide::query()
            ->where('slug', $slug)
            ->where('status', 'published')
            ->firstOrFail();

        return response()->json(['data' => $this->transformGuide($guide)]);
    }

    public function updates(): JsonResponse
    {
        $updates = AgriUpdate::query()
            ->where('status', 'published')
            ->orderByDesc('published_at')
            ->get()
            ->map(fn (AgriUpdate $u) => [
                'id' => (string) $u->id,
                'slug' => $u->slug,
                'title' => $u->title_bn,
                'summary' => $u->summary_bn,
                'whatChanged' => $u->what_changed_bn,
                'whoItAffects' => $u->who_it_affects_bn,
                'practicalTakeaway' => $u->practical_takeaway_bn,
                'sourceName' => $u->source_name,
                'publishedAt' => optional($u->published_at)->format('Y-m-d') ?? now()->format('Y-m-d'),
            ]);

        return response()->json(['data' => $updates]);
    }

    public function storeSupportLead(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'customerName' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['required', 'string', 'regex:/^01[3-9]\d{8}$/'],
            'message' => ['required', 'string', 'min:3', 'max:1000'],
            'requestedProduct' => ['nullable', 'string', 'max:200'],
            'consentGiven' => ['required', 'boolean'],
        ]);

        if (! $validated['consentGiven']) {
            return response()->json([
                'message' => 'অনুগ্রহ করে যোগাযোগের সম্মতি দিন।',
            ], 422);
        }

        SupportLead::create([
            'customer_name' => $validated['customerName'],
            'phone' => $validated['phone'],
            'message' => $validated['message'],
            'consent_given' => true,
            'status' => 'new',
        ]);

        if (! empty($validated['requestedProduct'])) {
            $demand = UnmetDemand::firstOrNew([
                'requested_item_name' => $validated['requestedProduct'],
            ]);
            $demand->occurrence_count = $demand->exists ? $demand->occurrence_count + 1 : 1;
            $demand->phone = $validated['phone'];
            $demand->consent_given = true;
            $demand->save();
        }

        return response()->json([
            'message' => 'আপনার অনুরোধটি গ্রহণ করা হয়েছে। আমাদের কৃষি সহায়তা দল দ্রুত যোগাযোগ করবে।',
        ], 201);
    }

    public function recordGuideQuestion(Request $request): JsonResponse
    {
        $raw = (string) ($request->input('queryText') ?? $request->input('query') ?? '');
        $clean = trim($raw);
        if (mb_strlen($clean) < 3 || mb_strlen($clean) > 255) {
            return response()->json([
                'message' => 'প্রশ্নটি কমপক্ষে ৩ অক্ষরের হতে হবে।',
            ], 422);
        }

        $hash = hash('sha256', mb_strtolower($clean));

        $question = GuideQuestion::firstOrNew(['normalized_hash' => $hash]);
        $isNew = ! $question->exists;
        $question->query_text = $clean;
        $question->occurrence_count = $question->exists ? $question->occurrence_count + 1 : 1;
        if ($isNew) {
            $question->status = 'pending';
        }
        $question->save();

        return response()->json([
            'data' => $question,
            'occurrenceCount' => $question->occurrence_count,
        ], $isNew ? 201 : 200);
    }

    private function transformGuide(Guide $g): array
    {
        return [
            'id' => (string) $g->id,
            'slug' => $g->slug,
            'title' => $g->title_bn,
            'summary' => $g->summary_bn,
            'metaTitle' => $g->meta_title_bn,
            'metaDescription' => $g->meta_description_bn,
            'focusKeyword' => $g->focus_keyword_bn,
            'keywords' => $g->keywords_json ?? [],
            'keyTakeaways' => $g->key_takeaways_json ?? [],
            'category' => $g->category_bn,
            'imageUrl' => $g->cover_image_url,
            'imageAlt' => $g->title_bn,
            'imageProvider' => $g->image_provider,
            'publishedAt' => optional($g->published_at)->format('Y-m-d') ?? now()->format('Y-m-d'),
            'readTimeMinutes' => $g->read_time_minutes,
            'contentParagraphs' => $g->content_paragraphs_json ?? [],
            'sections' => $g->sections_json ?? [],
            'tips' => $g->tips_json ?? [],
            'faqs' => $g->faq_json ?? [],
            'status' => $g->status,
        ];
    }
}
