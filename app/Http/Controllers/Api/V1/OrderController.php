<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderReturn;
use App\Models\OrderStatusHistory;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Shipment;
use App\Models\ShippingMethod;
use App\Models\StockMovement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OrderController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'customerName' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['required', 'string', 'regex:/^01[3-9]\d{8}$/'],
            'city' => ['required', 'string', 'max:80'],
            'address' => ['required', 'string', 'min:5', 'max:500'],
            'note' => ['nullable', 'string', 'max:255'],
            'couponCode' => ['nullable', 'string', 'max:50'],
            'idempotencyKey' => ['nullable', 'string', 'max:100'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.productId' => ['required'],
            'items.*.variantId' => ['nullable'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:50'],
        ]);

        if (! empty($validated['idempotencyKey'])) {
            $existing = Order::where('idempotency_key', $validated['idempotencyKey'])->first();
            if ($existing) {
                return response()->json([
                    'orderId' => $existing->order_number,
                    'totalBdt' => $existing->total_bdt,
                    'message' => 'আপনার অর্ডার ইতিমধ্যেই গৃহীত হয়েছে।',
                ]);
            }
        }

        return DB::transaction(function () use ($validated) {
            $subtotal = 0;
            $resolvedItems = [];

            foreach ($validated['items'] as $line) {
                $product = Product::query()
                    ->where('id', $line['productId'])
                    ->orWhere('slug', $line['productId'])
                    ->lockForUpdate()
                    ->first();

                if (! $product || ! $product->is_active) {
                    abort(422, 'নির্বাচিত একটি পণ্য পাওয়া যায়নি।');
                }

                $qty = (int) $line['quantity'];
                $variant = null;

                if (! empty($line['variantId'])) {
                    $variant = ProductVariant::query()
                        ->where('product_id', $product->id)
                        ->where('id', $line['variantId'])
                        ->where('is_active', true)
                        ->lockForUpdate()
                        ->first();
                }

                $unitPrice = $variant ? $variant->price_bdt : $product->price_bdt;
                $availableStock = $variant ? $variant->stock_count : $product->stock_count;

                if ($availableStock < $qty) {
                    abort(422, "{$product->name_bn}-এর পর্যাপ্ত স্টক নেই।");
                }

                $lineTotal = $unitPrice * $qty;
                $subtotal += $lineTotal;

                $resolvedItems[] = [
                    'product' => $product,
                    'variant' => $variant,
                    'unitPrice' => $unitPrice,
                    'quantity' => $qty,
                    'lineTotal' => $lineTotal,
                ];
            }

            $shippingCode = $validated['city'] === 'ঢাকা' ? 'dhaka_express' : 'nationwide_courier';
            $shippingMethod = ShippingMethod::where('code', $shippingCode)->first();
            $deliveryFee = $shippingMethod
                ? $shippingMethod->base_fee_bdt
                : ($validated['city'] === 'ঢাকা' ? 60 : 120);

            if ($shippingMethod && $shippingMethod->free_shipping_min_bdt && $subtotal >= $shippingMethod->free_shipping_min_bdt) {
                $deliveryFee = 0;
            }

            $discount = 0;
            $appliedCoupon = null;
            if (! empty($validated['couponCode'])) {
                $coupon = Coupon::where('code', strtoupper($validated['couponCode']))
                    ->where('is_active', true)
                    ->first();

                if ($coupon && $subtotal >= $coupon->min_order_bdt) {
                    $discount = $coupon->type === 'percent'
                        ? (int) round($subtotal * ($coupon->value / 100))
                        : $coupon->value;

                    if ($coupon->max_discount_bdt) {
                        $discount = min($discount, $coupon->max_discount_bdt);
                    }

                    $coupon->increment('used_count');
                    $appliedCoupon = $coupon->code;
                }
            }

            $total = max(0, $subtotal - $discount + $deliveryFee);
            $orderNumber = 'KS-'.strtoupper(Str::random(6));

            $order = Order::create([
                'order_number' => $orderNumber,
                'idempotency_key' => $validated['idempotencyKey'] ?? null,
                'shipping_method_id' => $shippingMethod?->id,
                'customer_name' => $validated['customerName'],
                'phone' => $validated['phone'],
                'city' => $validated['city'],
                'area' => $validated['city'],
                'address' => $validated['address'],
                'note' => $validated['note'] ?? null,
                'coupon_code' => $appliedCoupon,
                'subtotal_bdt' => $subtotal,
                'delivery_fee_bdt' => $deliveryFee,
                'discount_bdt' => $discount,
                'total_bdt' => $total,
                'payment_method' => 'cod',
                'status' => 'pending',
            ]);

            foreach ($resolvedItems as $entry) {
                /** @var Product $product */
                $product = $entry['product'];
                /** @var ProductVariant|null $variant */
                $variant = $entry['variant'];
                $qty = $entry['quantity'];

                OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $product->id,
                    'variant_id' => $variant?->id,
                    'variant_label' => $variant ? $variant->label_bn : $product->unit_label,
                    'product_name_snapshot' => $product->name_bn,
                    'unit_price_bdt' => $entry['unitPrice'],
                    'quantity' => $qty,
                    'line_total_bdt' => $entry['lineTotal'],
                ]);

                if ($variant) {
                    $variant->decrement('stock_count', $qty);
                }
                if ($product->stock_count >= $qty) {
                    $product->decrement('stock_count', $qty);
                }

                StockMovement::create([
                    'product_id' => $product->id,
                    'variant_id' => $variant?->id,
                    'type' => 'sale',
                    'quantity_delta' => -$qty,
                    'reference_type' => 'order',
                    'reference_id' => $order->id,
                    'note' => "অর্ডার {$orderNumber}",
                ]);
            }

            OrderStatusHistory::create([
                'order_id' => $order->id,
                'from_status' => null,
                'to_status' => 'pending',
                'note' => 'গ্রাহক কর্তৃক COD অর্ডার তৈরি হয়েছে',
            ]);

            Shipment::create([
                'order_id' => $order->id,
                'shipping_method_id' => $shippingMethod?->id,
                'delivery_status' => 'pending',
            ]);

            return response()->json([
                'orderId' => $order->order_number,
                'totalBdt' => $order->total_bdt,
                'message' => 'আপনার COD অর্ডারটি সফলভাবে ডাটাবেসে সংরক্ষিত হয়েছে।',
            ], 201);
        });
    }

    public function track(Request $request): JsonResponse
    {
        $orderNumberInput = trim((string) ($request->input('orderNumber') ?? $request->input('order_number') ?? ''));
        $phoneInput = trim((string) $request->input('phone', ''));

        if ($orderNumberInput === '' || ! preg_match('/^01[3-9]\d{8}$/', $phoneInput)) {
            return response()->json([
                'message' => 'সঠিক অর্ডার নম্বর এবং ১১ সংখ্যার মোবাইল নম্বর দিন।',
            ], 422);
        }

        $order = Order::query()
            ->with(['items', 'shipment', 'statusHistories', 'returns'])
            ->where('order_number', strtoupper($orderNumberInput))
            ->where('phone', $phoneInput)
            ->first();

        if (! $order) {
            return response()->json([
                'message' => 'প্রদত্ত অর্ডার নম্বর ও মোবাইল নম্বরের সাথে মিল পাওয়া যায়নি।',
            ], 404);
        }

        return response()->json([
            'order' => [
                'orderNumber' => $order->order_number,
                'customerName' => $order->customer_name,
                'city' => $order->city,
                'address' => $order->address,
                'status' => $order->status,
                'paymentStatus' => $order->payment_status,
                'subtotalBdt' => $order->subtotal_bdt,
                'deliveryFeeBdt' => $order->delivery_fee_bdt,
                'discountBdt' => $order->discount_bdt,
                'totalBdt' => $order->total_bdt,
                'courierName' => $order->shipment?->courier_name,
                'trackingCode' => $order->shipment?->tracking_code,
                'createdAt' => $order->created_at?->toIso8601String(),
                'items' => $order->items->map(fn (OrderItem $item) => [
                    'id' => (string) $item->id,
                    'productName' => $item->product_name_snapshot,
                    'variantLabel' => $item->variant_label,
                    'quantity' => $item->quantity,
                    'unitPriceBdt' => $item->unit_price_bdt,
                    'lineTotalBdt' => $item->line_total_bdt,
                ])->values(),
                'returns' => $order->returns->map(fn (OrderReturn $ret) => [
                    'id' => (string) $ret->id,
                    'returnType' => $ret->type,
                    'reason' => $ret->reason,
                    'status' => $ret->status,
                    'createdAt' => $ret->created_at?->toIso8601String(),
                ])->values(),
            ],
        ]);
    }

    public function requestReturn(Request $request): JsonResponse
    {
        $orderNumberInput = trim((string) ($request->input('orderNumber') ?? $request->input('order_number') ?? ''));
        $returnTypeInput = (string) ($request->input('returnType') ?? $request->input('type') ?? '');
        $phoneInput = trim((string) $request->input('phone', ''));
        $reasonInput = trim((string) $request->input('reason', ''));
        $customerNote = $request->input('customer_note');

        if (
            $orderNumberInput === '' ||
            ! preg_match('/^01[3-9]\d{8}$/', $phoneInput) ||
            ! in_array($returnTypeInput, ['return', 'exchange'], true) ||
            mb_strlen($reasonInput) < 4
        ) {
            return response()->json([
                'message' => 'অর্ডার নম্বর, মোবাইল নম্বর, ধরন এবং কারণ সঠিকভাবে পূরণ করুন।',
            ], 422);
        }

        $order = Order::query()
            ->where('order_number', strtoupper($orderNumberInput))
            ->where('phone', $phoneInput)
            ->first();

        if (! $order) {
            return response()->json([
                'message' => 'অর্ডারটি খুঁজে পাওয়া যায়নি। সঠিক অর্ডার নম্বর ও ফোন দিন।',
            ], 404);
        }

        $return = OrderReturn::create([
            'return_number' => ($returnTypeInput === 'exchange' ? 'EX-' : 'RT-').strtoupper(Str::random(6)),
            'order_id' => $order->id,
            'type' => $returnTypeInput,
            'reason' => $reasonInput,
            'customer_note' => is_string($customerNote) ? $customerNote : null,
            'status' => 'requested',
            'refund_amount_bdt' => $order->total_bdt,
        ]);

        return response()->json([
            'data' => $return,
            'message' => "আপনার অনুরোধ ({$return->return_number}) গৃহীত হয়েছে। আমাদের দল দ্রুত যোগাযোগ করবে।",
        ], 201);
    }
}
