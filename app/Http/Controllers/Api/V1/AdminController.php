<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AgriUpdate;
use App\Models\AiGenerationJob;
use App\Models\Banner;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Faq;
use App\Models\Guide;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderReturn;
use App\Models\OrderStatusHistory;
use App\Models\PlantScan;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductReview;
use App\Models\ProductVariant;
use App\Models\Shipment;
use App\Models\ShippingMethod;
use App\Models\SiteSetting;
use App\Models\StockMovement;
use App\Models\SupportLead;
use App\Models\Testimonial;
use App\Models\UnmetDemand;
use App\Services\AutoBlogGeneratorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class AdminController extends Controller
{
    public function dashboard(Request $request): JsonResponse
    {
        $date = $request->string('date')->trim()->toString() ?: now()->toDateString();

        $dailyOrdersQuery = Order::whereDate('created_at', $date);
        $dailySalesBdt = (int) (clone $dailyOrdersQuery)->where('status', '!=', 'cancelled')->sum('total_bdt');
        $dailyOrdersCount = (clone $dailyOrdersQuery)->count();
        $dailyDeliveredCount = (clone $dailyOrdersQuery)->where('status', 'delivered')->count();
        $dailyReturnsCount = OrderReturn::whereDate('created_at', $date)->count();
        $dailyScansCount = PlantScan::whereDate('created_at', $date)->count();

        return response()->json([
            'date' => $date,
            'metrics' => [
                'dailySalesBdt' => $dailySalesBdt,
                'dailyOrdersCount' => $dailyOrdersCount,
                'dailyDeliveredCount' => $dailyDeliveredCount,
                'dailyReturnsCount' => $dailyReturnsCount,
                'dailyScansCount' => $dailyScansCount,
                'totalOrders' => Order::count(),
                'pendingOrders' => Order::where('status', 'pending')->count(),
                'totalProducts' => Product::count(),
                'lowStockProducts' => Product::whereColumn('stock_count', '<=', 'low_stock_threshold')->count(),
                'publishedGuides' => Guide::where('status', 'published')->count(),
                'draftGuides' => Guide::where('status', 'draft')->count(),
                'openReturns' => OrderReturn::whereIn('status', ['requested', 'approved', 'pickup_scheduled'])->count(),
            ],
            'recentOrders' => Order::with(['items', 'shipment'])->latest()->take(6)->get(),
            'lowStockList' => Product::with('category')
                ->whereColumn('stock_count', '<=', 'low_stock_threshold')
                ->orderBy('stock_count')
                ->take(5)
                ->get(),
            'recentMovements' => StockMovement::with('product')->latest('created_at')->take(6)->get(),
        ]);
    }

    public function categories(): JsonResponse
    {
        return response()->json([
            'data' => Category::withCount('products')->orderBy('sort_order')->get(),
        ]);
    }

    public function storeCategory(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name_bn' => ['required', 'string', 'max:150'],
            'slug' => ['nullable', 'string', 'max:120', 'unique:categories,slug'],
            'description_bn' => ['nullable', 'string'],
            'image_url' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);

        $slug = $validated['slug'] ?: Str::slug($validated['name_bn'], '-').'-'.strtolower(Str::random(4));

        $category = Category::create([
            'slug' => $slug,
            'name_bn' => $validated['name_bn'],
            'description_bn' => $validated['description_bn'] ?? null,
            'image_url' => $validated['image_url'] ?: '/images/product-clay-pot.jpg',
            'sort_order' => $validated['sort_order'] ?? (Category::max('sort_order') + 1),
            'is_active' => true,
        ]);

        $this->notifyFrontendRevalidate();
        return response()->json(['data' => $category->loadCount('products')], 201);
    }

    public function updateCategory(Request $request, Category $category): JsonResponse
    {
        $validated = $request->validate([
            'name_bn' => ['sometimes', 'string', 'max:150'],
            'description_bn' => ['nullable', 'string'],
            'image_url' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $category->update($validated);
        $this->notifyFrontendRevalidate();

        return response()->json(['data' => $category->fresh()->loadCount('products')]);
    }

    public function destroyCategory(Category $category): JsonResponse
    {
        if ($category->products()->count() > 0) {
            $category->update(['is_active' => false]);
            $this->notifyFrontendRevalidate();
            return response()->json(['message' => 'Category deactivated because it has products.']);
        }

        $category->delete();
        $this->notifyFrontendRevalidate();
        return response()->json(['message' => 'Category deleted.']);
    }

    public function products(): JsonResponse
    {
        $products = Product::with(['category', 'images', 'variants'])
            ->latest()
            ->get();
        $categories = Category::orderBy('sort_order')->get();

        return response()->json([
            'products' => $products,
            'categories' => $categories,
        ]);
    }

    public function storeProduct(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'category_id' => ['required', 'exists:categories,id'],
            'name_bn' => ['required', 'string', 'max:200'],
            'sku' => ['required', 'string', 'max:80', 'unique:products,sku'],
            'brand' => ['required', 'string', 'max:120'],
            'price_bdt' => ['required', 'integer', 'min:1'],
            'original_price_bdt' => ['nullable', 'integer', 'min:1'],
            'stock_count' => ['required', 'integer', 'min:0'],
            'low_stock_threshold' => ['nullable', 'integer', 'min:0'],
            'unit_label' => ['required', 'string', 'max:80'],
            'short_description_bn' => ['required', 'string'],
            'usage_instructions_bn' => ['nullable', 'string'],
            'is_perishable' => ['nullable', 'boolean'],
            'image_url' => ['nullable', 'string', 'max:255'],
        ]);

        $product = Product::create([
            'category_id' => $validated['category_id'],
            'slug' => Str::slug($validated['name_bn'], '-').'-'.strtolower(Str::random(4)),
            'sku' => $validated['sku'],
            'brand' => $validated['brand'],
            'name_bn' => $validated['name_bn'],
            'short_description_bn' => $validated['short_description_bn'],
            'usage_instructions_bn' => $validated['usage_instructions_bn'] ?? null,
            'price_bdt' => $validated['price_bdt'],
            'original_price_bdt' => $validated['original_price_bdt'] ?? null,
            'stock_count' => $validated['stock_count'],
            'low_stock_threshold' => $validated['low_stock_threshold'] ?? 5,
            'is_perishable' => $validated['is_perishable'] ?? false,
            'unit_label' => $validated['unit_label'],
            'crop_types_json' => ['ছাদবাগান'],
            'care_tags_json' => ['care'],
            'is_active' => true,
        ]);

        ProductImage::create([
            'product_id' => $product->id,
            'url' => $validated['image_url'] ?: '/images/product-clay-pot.jpg',
            'alt_bn' => $validated['name_bn'],
            'sort_order' => 0,
            'is_primary' => true,
        ]);

        if ($product->stock_count > 0) {
            StockMovement::create([
                'product_id' => $product->id,
                'type' => 'restock',
                'quantity_delta' => $product->stock_count,
                'note' => 'নতুন পণ্য যোগ ও প্রাথমিক স্টক',
                'created_by' => $request->user()?->id,
            ]);
        }

        $this->notifyFrontendRevalidate();

        return response()->json(['data' => $product->load('images', 'category')], 201);
    }

    public function updateProduct(Request $request, Product $product): JsonResponse
    {
        $validated = $request->validate([
            'category_id' => ['sometimes', 'exists:categories,id'],
            'name_bn' => ['sometimes', 'string', 'max:200'],
            'brand' => ['sometimes', 'string', 'max:120'],
            'price_bdt' => ['sometimes', 'integer', 'min:1'],
            'original_price_bdt' => ['nullable', 'integer', 'min:1'],
            'stock_count' => ['sometimes', 'integer', 'min:0'],
            'low_stock_threshold' => ['sometimes', 'integer', 'min:0'],
            'unit_label' => ['sometimes', 'string', 'max:80'],
            'is_active' => ['sometimes', 'boolean'],
            'short_description_bn' => ['sometimes', 'string'],
            'usage_instructions_bn' => ['nullable', 'string'],
        ]);

        $oldStock = $product->stock_count;
        $product->update($validated);

        if (array_key_exists('stock_count', $validated) && $validated['stock_count'] !== $oldStock) {
            StockMovement::create([
                'product_id' => $product->id,
                'type' => 'adjustment',
                'quantity_delta' => $validated['stock_count'] - $oldStock,
                'note' => 'পণ্য এডিট থেকে স্টক পরিবর্তন',
                'created_by' => $request->user()?->id,
            ]);
        }

        $this->notifyFrontendRevalidate();

        return response()->json(['data' => $product->fresh(['category', 'images', 'variants'])]);
    }

    public function storeVariant(Request $request, Product $product): JsonResponse
    {
        $validated = $request->validate([
            'sku' => ['required', 'string', 'max:80', 'unique:product_variants,sku'],
            'attribute_type' => ['required', 'in:size,weight,volume_liter,pack,combo'],
            'label_bn' => ['required', 'string', 'max:80'],
            'price_bdt' => ['required', 'integer', 'min:1'],
            'stock_count' => ['required', 'integer', 'min:0'],
        ]);

        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => $validated['sku'],
            'attribute_type' => $validated['attribute_type'],
            'label_bn' => $validated['label_bn'],
            'price_bdt' => $validated['price_bdt'],
            'stock_count' => $validated['stock_count'],
            'is_active' => true,
        ]);

        $this->notifyFrontendRevalidate();
        return response()->json(['data' => $variant], 201);
    }

    public function destroyVariant(Product $product, ProductVariant $variant): JsonResponse
    {
        if ($variant->product_id === $product->id) {
            $variant->delete();
            $this->notifyFrontendRevalidate();
        }
        return response()->json(['message' => 'Variant deleted.']);
    }

    public function uploadImage(Request $request): JsonResponse
    {
        $request->validate([
            'image' => ['required', 'image', 'max:5120'],
        ]);

        $file = $request->file('image');
        $folder = 'uploads/'.now()->format('Y-m');
        $filename = Str::uuid()->toString().'.'.$file->getClientOriginalExtension();
        $file->move(public_path($folder), $filename);

        $appUrl = rtrim((string) config('app.url', 'http://127.0.0.1:8000'), '/');

        return response()->json([
            'url' => "{$appUrl}/{$folder}/{$filename}",
        ], 201);
    }

    public function storeProductImage(Request $request, Product $product): JsonResponse
    {
        $validated = $request->validate([
            'url' => ['required', 'string', 'max:255'],
            'alt_bn' => ['nullable', 'string', 'max:200'],
            'is_primary' => ['nullable', 'boolean'],
        ]);

        if ($validated['is_primary'] ?? false) {
            $product->images()->update(['is_primary' => false]);
        }

        $image = ProductImage::create([
            'product_id' => $product->id,
            'url' => $validated['url'],
            'alt_bn' => ($validated['alt_bn'] ?? null) ?: $product->name_bn,
            'sort_order' => (int) $product->images()->max('sort_order') + 1,
            'is_primary' => $validated['is_primary'] ?? ($product->images()->count() === 0),
        ]);

        $this->notifyFrontendRevalidate();
        return response()->json(['data' => $image], 201);
    }

    public function destroyProductImage(Product $product, ProductImage $image): JsonResponse
    {
        if ($image->product_id === $product->id) {
            $image->delete();
            $this->notifyFrontendRevalidate();
        }
        return response()->json(['message' => 'Image deleted.']);
    }

    public function cmsOverview(): JsonResponse
    {
        return response()->json([
            'banners' => Banner::all(),
            'testimonials' => Testimonial::orderBy('sort_order')->get(),
            'faqs' => Faq::orderBy('sort_order')->get(),
        ]);
    }

    public function updateBanner(Request $request, Banner $banner): JsonResponse
    {
        $validated = $request->validate([
            'badge_text' => ['nullable', 'string', 'max:120'],
            'title_bn' => ['required', 'string', 'max:220'],
            'subtitle_bn' => ['nullable', 'string'],
            'primary_cta_label' => ['nullable', 'string', 'max:80'],
            'primary_cta_href' => ['nullable', 'string', 'max:200'],
            'secondary_cta_label' => ['nullable', 'string', 'max:80'],
            'secondary_cta_href' => ['nullable', 'string', 'max:200'],
            'image_url' => ['required', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $banner->update($validated);
        $this->notifyFrontendRevalidate();
        return response()->json(['data' => $banner->fresh()]);
    }

    public function storeTestimonial(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name_bn' => ['required', 'string', 'max:120'],
            'location_bn' => ['required', 'string', 'max:120'],
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'quote_bn' => ['required', 'string'],
        ]);

        $item = Testimonial::create(array_merge($validated, [
            'sort_order' => (int) Testimonial::max('sort_order') + 1,
            'is_active' => true,
        ]));
        $this->notifyFrontendRevalidate();
        return response()->json(['data' => $item], 201);
    }

    public function destroyTestimonial(Testimonial $testimonial): JsonResponse
    {
        $testimonial->delete();
        $this->notifyFrontendRevalidate();
        return response()->json(['message' => 'Deleted.']);
    }

    public function storeFaq(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'question_bn' => ['required', 'string', 'max:255'],
            'answer_bn' => ['required', 'string'],
        ]);

        $item = Faq::create(array_merge($validated, [
            'sort_order' => (int) Faq::max('sort_order') + 1,
            'is_active' => true,
        ]));
        $this->notifyFrontendRevalidate();
        return response()->json(['data' => $item], 201);
    }

    public function destroyFaq(Faq $faq): JsonResponse
    {
        $faq->delete();
        $this->notifyFrontendRevalidate();
        return response()->json(['message' => 'Deleted.']);
    }

    public function reviews(): JsonResponse
    {
        return response()->json([
            'data' => ProductReview::with('product:id,name_bn,slug')->latest()->get(),
        ]);
    }

    public function updateReviewStatus(Request $request, ProductReview $review): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:pending,approved,hidden'],
        ]);
        $review->update(['status' => $validated['status']]);

        $product = $review->product;
        if ($product) {
            $approved = $product->reviews();
            $product->update([
                'review_count' => $approved->count(),
                'rating_avg' => round((float) ($approved->avg('rating') ?: 4.8), 2),
            ]);
        }

        $this->notifyFrontendRevalidate();
        return response()->json(['data' => $review->fresh('product:id,name_bn,slug')]);
    }

    public function destroyProduct(Product $product): JsonResponse
    {
        $product->update(['is_active' => false]);
        $this->notifyFrontendRevalidate();

        return response()->json(['message' => 'পণ্যটি নিষ্ক্রিয় করা হয়েছে।']);
    }

    public function stock(): JsonResponse
    {
        return response()->json([
            'products' => Product::with(['category', 'variants'])->orderBy('stock_count')->get(),
            'movements' => StockMovement::with('product')->latest('created_at')->take(50)->get(),
        ]);
    }

    public function adjustStock(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'product_id' => ['required', 'exists:products,id'],
            'type' => ['required', 'in:restock,damage,adjustment'],
            'quantity' => ['required', 'integer', 'min:1', 'max:10000'],
            'batch_code' => ['nullable', 'string', 'max:60'],
            'expiry_date' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        return DB::transaction(function () use ($validated, $request) {
            $product = Product::lockForUpdate()->findOrFail($validated['product_id']);
            $delta = $validated['type'] === 'damage'
                ? -min($product->stock_count, (int) $validated['quantity'])
                : (int) $validated['quantity'];

            if ($validated['type'] === 'adjustment') {
                // Adjustment sets new exact stock count or adds positive delta
                $delta = (int) $validated['quantity'] - $product->stock_count;
                $product->update(['stock_count' => (int) $validated['quantity']]);
            } else {
                $product->update(['stock_count' => max(0, $product->stock_count + $delta)]);
            }

            $movement = StockMovement::create([
                'product_id' => $product->id,
                'type' => $validated['type'],
                'quantity_delta' => $delta,
                'batch_code' => $validated['batch_code'] ?? null,
                'expiry_date' => $validated['expiry_date'] ?? null,
                'note' => $validated['note'] ?? 'স্টক মডিউল থেকে আপডেট',
                'created_by' => $request->user()?->id,
            ]);

            $this->notifyFrontendRevalidate();

            return response()->json([
                'product' => $product->fresh('category'),
                'movement' => $movement->load('product'),
            ], 201);
        });
    }

    public function orders(Request $request): JsonResponse
    {
        $query = Order::with(['items', 'shipment', 'statusHistories'])->latest();

        if ($request->filled('status') && $request->string('status')->toString() !== 'all') {
            $query->where('status', $request->string('status')->toString());
        }

        if ($request->filled('date')) {
            $query->whereDate('created_at', $request->string('date')->toString());
        }

        if ($request->filled('q')) {
            $term = $request->string('q')->toString();
            $query->where(function ($q) use ($term) {
                $q->where('order_number', 'like', "%{$term}%")
                    ->orWhere('customer_name', 'like', "%{$term}%")
                    ->orWhere('phone', 'like', "%{$term}%");
            });
        }

        return response()->json(['data' => $query->get()]);
    }

    public function updateOrderStatus(Request $request, Order $order): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:pending,confirmed,packed,shipped,delivered,cancelled,returned'],
            'courier_name' => ['nullable', 'string', 'max:100'],
            'tracking_number' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $from = $order->status;
        $order->update(['status' => $validated['status']]);

        OrderStatusHistory::create([
            'order_id' => $order->id,
            'from_status' => $from,
            'to_status' => $validated['status'],
            'note' => $validated['note'] ?? 'অ্যাডমিন কর্তৃক স্ট্যাটাস পরিবর্তন',
            'changed_by' => $request->user()?->id,
        ]);

        if ($order->shipment) {
            $deliveryStatus = match ($validated['status']) {
                'packed' => 'packed',
                'shipped' => 'in_transit',
                'delivered' => 'delivered',
                'returned' => 'returned',
                default => $order->shipment->delivery_status,
            };

            $order->shipment->update([
                'courier_name' => $validated['courier_name'] ?? $order->shipment->courier_name,
                'tracking_number' => $validated['tracking_number'] ?? $order->shipment->tracking_number,
                'delivery_status' => $deliveryStatus,
                'dispatched_at' => $validated['status'] === 'shipped' ? now() : $order->shipment->dispatched_at,
                'delivered_at' => $validated['status'] === 'delivered' ? now() : $order->shipment->delivered_at,
            ]);
        }

        return response()->json(['data' => $order->fresh(['items', 'shipment', 'statusHistories'])]);
    }

    public function returns(): JsonResponse
    {
        return response()->json([
            'data' => OrderReturn::with('order')->latest()->get(),
            'orders' => Order::select('id', 'order_number', 'customer_name', 'phone', 'total_bdt')->latest()->take(30)->get(),
        ]);
    }

    public function storeReturn(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'order_id' => ['required', 'exists:orders,id'],
            'type' => ['required', 'in:return,exchange'],
            'reason' => ['required', 'string', 'max:200'],
            'customer_note' => ['nullable', 'string'],
            'refund_amount_bdt' => ['nullable', 'integer', 'min:0'],
        ]);

        $order = Order::findOrFail($validated['order_id']);

        $return = OrderReturn::create([
            'return_number' => ($validated['type'] === 'exchange' ? 'EX-' : 'RT-').strtoupper(Str::random(6)),
            'order_id' => $order->id,
            'type' => $validated['type'],
            'reason' => $validated['reason'],
            'customer_note' => $validated['customer_note'] ?? null,
            'status' => 'requested',
            'refund_amount_bdt' => $validated['refund_amount_bdt'] ?? $order->total_bdt,
            'processed_by' => $request->user()?->id,
        ]);

        return response()->json(['data' => $return->load('order')], 201);
    }

    public function updateReturn(Request $request, OrderReturn $orderReturn): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:requested,approved,pickup_scheduled,received,refunded,exchanged,rejected'],
            'restock_items' => ['nullable', 'boolean'],
        ]);

        DB::transaction(function () use ($validated, $orderReturn, $request) {
            $wasCompleted = in_array($orderReturn->status, ['received', 'refunded', 'exchanged'], true);
            $orderReturn->update([
                'status' => $validated['status'],
                'processed_by' => $request->user()?->id,
            ]);

            if (! $wasCompleted && ($validated['restock_items'] ?? false) && in_array($validated['status'], ['received', 'refunded', 'exchanged'], true)) {
                $items = OrderItem::where('order_id', $orderReturn->order_id)->get();
                foreach ($items as $item) {
                    $product = Product::lockForUpdate()->find($item->product_id);
                    if ($product) {
                        $product->increment('stock_count', $item->quantity);
                        StockMovement::create([
                            'product_id' => $product->id,
                            'type' => 'return_restock',
                            'quantity_delta' => $item->quantity,
                            'reference_type' => 'order_return',
                            'reference_id' => $orderReturn->id,
                            'note' => "রিটার্ন/এক্সচেঞ্জ {$orderReturn->return_number} থেকে স্টক ফেরত",
                            'created_by' => $request->user()?->id,
                        ]);
                    }
                }
                $this->notifyFrontendRevalidate();
            }
        });

        return response()->json(['data' => $orderReturn->fresh('order')]);
    }

    public function shippingAndCoupons(): JsonResponse
    {
        return response()->json([
            'shippingMethods' => ShippingMethod::orderBy('sort_order')->get(),
            'coupons' => Coupon::latest()->get(),
        ]);
    }

    public function updateShippingMethod(Request $request, ShippingMethod $shippingMethod): JsonResponse
    {
        $validated = $request->validate([
            'name_bn' => ['sometimes', 'string', 'max:150'],
            'base_fee_bdt' => ['sometimes', 'integer', 'min:0'],
            'free_shipping_min_bdt' => ['nullable', 'integer', 'min:0'],
            'estimated_days_text' => ['sometimes', 'string', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $shippingMethod->update($validated);
        return response()->json(['data' => $shippingMethod->fresh()]);
    }

    public function storeCoupon(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50', 'unique:coupons,code'],
            'type' => ['required', 'in:percent,fixed'],
            'value' => ['required', 'integer', 'min:1'],
            'min_order_bdt' => ['nullable', 'integer', 'min:0'],
            'max_discount_bdt' => ['nullable', 'integer', 'min:0'],
        ]);

        $coupon = Coupon::create([
            'code' => strtoupper($validated['code']),
            'type' => $validated['type'],
            'value' => $validated['value'],
            'min_order_bdt' => $validated['min_order_bdt'] ?? 0,
            'max_discount_bdt' => $validated['max_discount_bdt'] ?? null,
            'is_active' => true,
        ]);

        return response()->json(['data' => $coupon], 201);
    }

    public function toggleCoupon(Coupon $coupon): JsonResponse
    {
        $coupon->update(['is_active' => ! $coupon->is_active]);
        return response()->json(['data' => $coupon->fresh()]);
    }

    public function guides(AutoBlogGeneratorService $autoBlog): JsonResponse
    {
        return response()->json([
            'data' => Guide::latest()->get(),
            'autoBlogSettings' => $autoBlog->getPublicSettings(),
            'autoBlogJobs' => AiGenerationJob::query()
                ->whereIn('job_type', ['guide_from_digest', 'guide_from_question'])
                ->latest('created_at')
                ->limit(15)
                ->get(),
        ]);
    }

    public function storeGuide(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title_bn' => ['required', 'string', 'max:220'],
            'summary_bn' => ['required', 'string'],
            'category_bn' => ['required', 'string', 'max:80'],
            'content' => ['required', 'string'],
            'tips' => ['nullable', 'string'],
            'focus_keyword_bn' => ['nullable', 'string', 'max:160'],
            'meta_title_bn' => ['nullable', 'string', 'max:255'],
            'meta_description_bn' => ['nullable', 'string'],
            'cover_image_url' => ['nullable', 'string', 'max:255'],
            'status' => ['required', 'in:draft,approved,scheduled,published'],
        ]);

        $paragraphs = array_values(array_filter(array_map('trim', explode("\n", $validated['content']))));
        $tips = ! empty($validated['tips'])
            ? array_values(array_filter(array_map('trim', explode("\n", $validated['tips']))))
            : [];

        $baseSlug = Str::slug($validated['title_bn'], '-');
        if ($baseSlug === '') {
            $baseSlug = 'guide-'.now()->format('Ymd-His');
        }

        $guide = Guide::create([
            'author_id' => $request->user()?->id,
            'slug' => $baseSlug.'-'.strtolower(Str::random(4)),
            'title_bn' => $validated['title_bn'],
            'summary_bn' => $validated['summary_bn'],
            'meta_title_bn' => ($validated['meta_title_bn'] ?? null) ?: $validated['title_bn'],
            'meta_description_bn' => ($validated['meta_description_bn'] ?? null) ?: $validated['summary_bn'],
            'focus_keyword_bn' => $validated['focus_keyword_bn'] ?? null,
            'category_bn' => $validated['category_bn'],
            'cover_image_url' => ($validated['cover_image_url'] ?? null) ?: '/images/guide-rooftop-chili.jpg',
            'image_provider' => 'manual',
            'content_paragraphs_json' => $paragraphs,
            'tips_json' => $tips,
            'read_time_minutes' => max(2, count($paragraphs) + 1),
            'status' => $validated['status'],
            'published_at' => $validated['status'] === 'published' ? now() : null,
        ]);

        $this->notifyFrontendRevalidate();

        return response()->json(['data' => $guide], 201);
    }

    public function updateGuide(Request $request, Guide $guide): JsonResponse
    {
        $validated = $request->validate([
            'title_bn' => ['sometimes', 'string', 'max:220'],
            'summary_bn' => ['sometimes', 'string'],
            'meta_title_bn' => ['sometimes', 'nullable', 'string', 'max:255'],
            'meta_description_bn' => ['sometimes', 'nullable', 'string'],
            'focus_keyword_bn' => ['sometimes', 'nullable', 'string', 'max:160'],
            'keywords_json' => ['sometimes', 'nullable', 'array'],
            'key_takeaways_json' => ['sometimes', 'nullable', 'array'],
            'sections_json' => ['sometimes', 'nullable', 'array'],
            'content_paragraphs_json' => ['sometimes', 'nullable', 'array'],
            'tips_json' => ['sometimes', 'nullable', 'array'],
            'faq_json' => ['sometimes', 'nullable', 'array'],
            'cover_image_url' => ['sometimes', 'nullable', 'string', 'max:255'],
            'category_bn' => ['sometimes', 'string', 'max:80'],
            'status' => ['sometimes', 'in:draft,approved,scheduled,published'],
        ]);

        if (($validated['status'] ?? null) === 'published' && ! $guide->published_at) {
            $validated['published_at'] = now();
        }

        if (isset($validated['sections_json']) && is_array($validated['sections_json']) && ! isset($validated['content_paragraphs_json'])) {
            $validated['content_paragraphs_json'] = collect($validated['sections_json'])
                ->filter(fn ($s) => is_array($s) && ! empty($s['body']))
                ->pluck('body')
                ->values()
                ->all();
        }

        $guide->update($validated);
        $this->notifyFrontendRevalidate();

        return response()->json(['data' => $guide->fresh()]);
    }

    public function destroyGuide(Guide $guide): JsonResponse
    {
        $guide->delete();
        $this->notifyFrontendRevalidate();

        return response()->json(['deleted' => true]);
    }

    public function updateAutoBlogSettings(Request $request, AutoBlogGeneratorService $autoBlog): JsonResponse
    {
        $validated = $request->validate([
            'enabled' => ['sometimes', 'boolean'],
            'frequency' => ['sometimes', 'in:daily,every_2_days,weekly'],
            'run_time' => ['sometimes', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'publish_mode' => ['sometimes', 'in:draft,published'],
            'image_provider' => ['sometimes', 'in:auto,gemini,muse,library'],
            'muse_endpoint' => ['sometimes', 'nullable', 'string', 'max:255'],
            'muse_api_key' => ['sometimes', 'nullable', 'string', 'max:255'],
            'clear_muse_api_key' => ['sometimes', 'boolean'],
            'default_category' => ['sometimes', 'string', 'max:80'],
        ]);

        $settings = $autoBlog->saveSettings($validated);

        return response()->json(['autoBlogSettings' => $settings]);
    }

    public function generateAutoBlog(Request $request, AutoBlogGeneratorService $autoBlog): JsonResponse
    {
        $validated = $request->validate([
            'topic' => ['nullable', 'string', 'max:255'],
            'category_bn' => ['nullable', 'string', 'max:80'],
            'publish_mode' => ['nullable', 'in:draft,published'],
            'image_provider' => ['nullable', 'in:auto,gemini,muse,library'],
        ]);

        try {
            $result = $autoBlog->generateBlog([
                'topic' => $validated['topic'] ?? null,
                'category_bn' => $validated['category_bn'] ?? null,
                'publish_mode' => $validated['publish_mode'] ?? null,
                'image_provider' => $validated['image_provider'] ?? null,
                'trigger' => 'manual_dashboard',
            ]);

            $this->notifyFrontendRevalidate();

            return response()->json([
                'data' => $result['guide'],
                'imageNote' => $result['imageNote'],
                'modelUsed' => $result['modelUsed'],
                'job' => $result['job'],
                'autoBlogSettings' => $autoBlog->getPublicSettings(),
            ], 201);
        } catch (\Throwable $e) {
            return response()->json([
                'message' => $e->getMessage() ?: 'AI ব্লগ তৈরি করা যায়নি।',
            ], 422);
        }
    }

    public function regenerateGuideImage(Request $request, Guide $guide, AutoBlogGeneratorService $autoBlog): JsonResponse
    {
        $validated = $request->validate([
            'prompt' => ['nullable', 'string', 'max:1000'],
            'image_provider' => ['nullable', 'in:auto,gemini,muse,library'],
        ]);

        $result = $autoBlog->regenerateGuideImage(
            $guide,
            $validated['prompt'] ?? null,
            $validated['image_provider'] ?? null
        );

        $this->notifyFrontendRevalidate();

        return response()->json([
            'data' => $result['guide'],
            'provider' => $result['provider'],
            'note' => $result['note'],
        ]);
    }

    public function updates(): JsonResponse
    {
        return response()->json([
            'data' => AgriUpdate::latest('published_at')->get(),
        ]);
    }

    public function storeUpdate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'source_name' => ['required', 'string', 'max:60'],
            'title_bn' => ['required', 'string', 'max:220'],
            'summary_bn' => ['required', 'string'],
            'what_changed_bn' => ['required', 'string'],
            'who_it_affects_bn' => ['required', 'string'],
            'practical_takeaway_bn' => ['required', 'string'],
        ]);

        $slug = Str::slug($validated['title_bn'], '-').'-'.strtolower(Str::random(4));
        $update = AgriUpdate::create(array_merge($validated, [
            'slug' => $slug,
            'content_hash' => hash('sha256', $slug.now()->toIso8601String()),
            'status' => 'published',
            'published_at' => now(),
        ]));

        $this->notifyFrontendRevalidate();
        return response()->json(['data' => $update], 201);
    }

    public function scansAndLeads(): JsonResponse
    {
        return response()->json([
            'scans' => PlantScan::latest()->take(30)->get(),
            'leads' => SupportLead::latest()->take(20)->get(),
            'demands' => UnmetDemand::latest()->take(20)->get(),
        ]);
    }

    public function settings(): JsonResponse
    {
        return response()->json([
            'data' => SiteSetting::all(),
        ]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'settings' => ['required', 'array'],
            'settings.*.key' => ['required', 'string', 'max:100'],
            'settings.*.value_text' => ['nullable', 'string'],
        ]);

        foreach ($validated['settings'] as $item) {
            SiteSetting::updateOrCreate(
                ['key' => $item['key']],
                ['value_text' => $item['value_text']]
            );
        }

        $this->notifyFrontendRevalidate();

        return response()->json(['data' => SiteSetting::all()]);
    }

    private function notifyFrontendRevalidate(): void
    {
        $frontendUrl = rtrim((string) env('FRONTEND_URL', ''), '/');
        if (! $frontendUrl) {
            return;
        }

        try {
            Http::timeout(2)->post("{$frontendUrl}/api/revalidate", [
                'secret' => env('REVALIDATE_SECRET', 'chashghor-revalidate'),
            ]);
        } catch (\Throwable) {
            // Do not block admin API if frontend dev server is not running
        }
    }
}
