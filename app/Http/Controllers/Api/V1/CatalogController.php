<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\ShippingMethod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CatalogController extends Controller
{
    public function categories(): JsonResponse
    {
        $categories = Category::query()
            ->where('is_active', true)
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

        return response()->json(['data' => $categories]);
    }

    public function products(Request $request): JsonResponse
    {
        $query = Product::query()
            ->with(['category', 'images', 'variants' => fn ($q) => $q->where('is_active', true)])
            ->where('is_active', true);

        if ($request->filled('category') && $request->string('category')->toString() !== 'all') {
            $slug = $request->string('category')->toString();
            $query->whereHas('category', fn ($q) => $q->where('slug', $slug));
        }

        if ($request->boolean('in_stock')) {
            $query->where('stock_count', '>', 0);
        }

        if ($request->filled('q')) {
            $term = $request->string('q')->toString();
            $query->where(function ($q) use ($term) {
                $q->where('name_bn', 'like', "%{$term}%")
                    ->orWhere('short_description_bn', 'like', "%{$term}%")
                    ->orWhere('brand', 'like', "%{$term}%");
            });
        }

        $sort = $request->string('sort', 'popular')->toString();
        match ($sort) {
            'price-asc' => $query->orderBy('price_bdt'),
            'price-desc' => $query->orderByDesc('price_bdt'),
            'rating' => $query->orderByDesc('rating_avg'),
            default => $query->orderByDesc('review_count'),
        };

        $products = $query->get()->map(fn (Product $p) => $this->transformProduct($p));

        return response()->json(['data' => $products]);
    }

    public function showProduct(string $slug): JsonResponse
    {
        $product = Product::query()
            ->with([
                'category',
                'images',
                'variants' => fn ($q) => $q->where('is_active', true),
                'reviews' => fn ($q) => $q->latest(),
            ])
            ->where('slug', $slug)
            ->where('is_active', true)
            ->firstOrFail();

        $data = $this->transformProduct($product);
        $data['reviews'] = $product->reviews->map(fn (ProductReview $r) => [
            'id' => (string) $r->id,
            'reviewerName' => $r->reviewer_name,
            'rating' => $r->rating,
            'comment' => $r->comment_bn,
            'isVerified' => $r->is_verified_purchase,
            'createdAt' => $r->created_at->format('Y-m-d'),
        ])->values()->all();

        return response()->json(['data' => $data]);
    }

    public function storeReview(Request $request, string $slug): JsonResponse
    {
        $product = Product::where('slug', $slug)->where('is_active', true)->firstOrFail();

        $validated = $request->validate([
            'reviewerName' => ['required', 'string', 'min:2', 'max:120'],
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'comment' => ['required', 'string', 'min:4', 'max:1000'],
        ]);

        $review = ProductReview::create([
            'product_id' => $product->id,
            'reviewer_name' => $validated['reviewerName'],
            'rating' => $validated['rating'],
            'comment_bn' => $validated['comment'],
            'is_verified_purchase' => false,
            'status' => 'pending',
        ]);

        return response()->json([
            'data' => $review,
            'message' => 'আপনার রিভিউ জমা হয়েছে। অ্যাডমিন অনুমোদনের পর এটি প্রকাশিত হবে।',
        ], 201);
    }

    public function shippingMethods(): JsonResponse
    {
        $methods = ShippingMethod::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();

        return response()->json(['data' => $methods]);
    }

    private function transformProduct(Product $p): array
    {
        $images = $p->images->map(fn ($img) => [
            'url' => $img->url,
            'alt' => $img->alt_bn,
        ])->values()->all();

        $primaryImage = $images[0] ?? [
            'url' => '/images/product-clay-pot.jpg',
            'alt' => $p->name_bn,
        ];

        return [
            'id' => (string) $p->id,
            'slug' => $p->slug,
            'sku' => $p->sku,
            'brand' => $p->brand,
            'name' => $p->name_bn,
            'categorySlug' => $p->category?->slug ?? '',
            'cropTypes' => $p->crop_types_json ?? [],
            'priceBdt' => $p->price_bdt,
            'originalPriceBdt' => $p->original_price_bdt,
            'stockCount' => $p->stock_count,
            'rating' => (float) $p->rating_avg,
            'reviewCount' => $p->review_count,
            'imageUrl' => $primaryImage['url'],
            'imageAlt' => $primaryImage['alt'],
            'galleryImages' => $images,
            'variants' => $p->variants->pluck('label_bn')->values()->all(),
            'variantItems' => $p->variants->map(fn ($v) => [
                'id' => (string) $v->id,
                'sku' => $v->sku,
                'attributeType' => $v->attribute_type,
                'label' => $v->label_bn,
                'priceBdt' => $v->price_bdt,
                'stockCount' => $v->stock_count,
            ])->values()->all(),
            'shortDescription' => $p->short_description_bn,
            'details' => $p->details_json ?? [],
            'unitLabel' => $p->unit_label,
        ];
    }
}
