<?php

namespace Tests\Feature;

use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ApiSmokeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_public_catalog_and_published_guides_work(): void
    {
        $this->getJson('/api/categories')
            ->assertOk()
            ->assertJsonCount(6, 'data');

        $this->getJson('/api/products')
            ->assertOk()
            ->assertJsonCount(9, 'data');

        // Draft guide must be excluded from public endpoint
        $this->getJson('/api/guides')
            ->assertOk()
            ->assertJsonCount(5, 'data');

        $this->getJson('/api/updates')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_cod_order_validates_price_and_decrements_stock(): void
    {
        $product = Product::where('slug', 'matir-tob')->firstOrFail();
        $initialStock = $product->stock_count;

        $response = $this->postJson('/api/orders', [
            'customerName' => 'রফিকুল ইসলাম',
            'phone' => '01712345678',
            'city' => 'ঢাকা',
            'address' => 'মিরপুর-১০, ঢাকা',
            'couponCode' => 'KRISHI10',
            'idempotencyKey' => 'smoke-idem-key-1',
            'items' => [
                ['productId' => $product->id, 'quantity' => 2],
            ],
        ]);

        $response->assertCreated()
            ->assertJsonStructure(['orderId', 'totalBdt', 'message']);

        $this->assertEquals($initialStock - 2, $product->fresh()->stock_count);

        // Duplicate submission with same idempotencyKey must return existing order without double-deducting stock
        $duplicate = $this->postJson('/api/orders', [
            'customerName' => 'রফিকুল ইসলাম',
            'phone' => '01712345678',
            'city' => 'ঢাকা',
            'address' => 'মিরপুর-১০, ঢাকা',
            'couponCode' => 'KRISHI10',
            'idempotencyKey' => 'smoke-idem-key-1',
            'items' => [
                ['productId' => $product->id, 'quantity' => 2],
            ],
        ]);

        $duplicate->assertOk()
            ->assertJsonPath('orderId', $response->json('orderId'));
        $this->assertEquals($initialStock - 2, $product->fresh()->stock_count);
    }

    public function test_admin_can_login_and_fetch_dashboard(): void
    {
        $login = $this->postJson('/api/admin/login', [
            'email' => 'admin@krishisheva.example',
            'password' => 'Admin@1234',
        ]);

        $login->assertOk()->assertJsonStructure(['token', 'user']);
        $token = $login->json('token');

        $this->withToken($token)
            ->getJson('/api/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('metrics.totalProducts', 9)
            ->assertJsonPath('metrics.draftGuides', 1);
    }

    public function test_admin_can_add_and_remove_product_images_and_variants(): void
    {
        $login = $this->postJson('/api/admin/login', [
            'email' => 'admin@krishisheva.example',
            'password' => 'Admin@1234',
        ]);
        $token = $login->json('token');
        $product = Product::where('slug', 'matir-tob')->firstOrFail();

        $imgRes = $this->withToken($token)
            ->postJson("/api/admin/products/{$product->id}/images", [
                'url' => '/images/guide-rooftop-chili.jpg',
            ]);
        $imgRes->assertCreated();
        $imgId = $imgRes->json('data.id');

        $this->withToken($token)
            ->deleteJson("/api/admin/products/{$product->id}/images/{$imgId}")
            ->assertOk();

        $varRes = $this->withToken($token)
            ->postJson("/api/admin/products/{$product->id}/variants", [
                'sku' => 'KS-TEST-VAR-1',
                'attribute_type' => 'size',
                'label_bn' => '১৪ ইঞ্চি',
                'price_bdt' => 320,
                'stock_count' => 5,
            ]);
        $varRes->assertCreated();
        $varId = $varRes->json('data.id');

        $this->withToken($token)
            ->deleteJson("/api/admin/products/{$product->id}/variants/{$varId}")
            ->assertOk();
    }

    public function test_customer_can_track_order_and_submit_return_request(): void
    {
        $product = Product::where('slug', 'matir-tob')->with('variants')->firstOrFail();
        $variant = $product->variants->firstOrFail();
        $initialVariantStock = $variant->stock_count;

        $orderRes = $this->postJson('/api/orders', [
            'customerName' => 'রাহাত আহমেদ',
            'phone' => '01811112222',
            'city' => 'ঢাকা',
            'address' => 'ধানমন্ডি, ঢাকা',
            'items' => [
                [
                    'productId' => $product->id,
                    'variantId' => (string) $variant->id,
                    'quantity' => 1,
                ],
            ],
        ]);

        $orderRes->assertCreated();
        $orderNumber = $orderRes->json('orderId');
        $this->assertEquals($initialVariantStock - 1, $variant->fresh()->stock_count);

        $this->getJson("/api/orders/track?orderNumber={$orderNumber}&phone=01811112222")
            ->assertOk()
            ->assertJsonPath('order.orderNumber', $orderNumber)
            ->assertJsonPath('order.items.0.variantLabel', $variant->label_bn);

        $this->postJson('/api/orders/return-request', [
            'orderNumber' => $orderNumber,
            'phone' => '01811112222',
            'returnType' => 'exchange',
            'reason' => 'বড় মাপের টব নিতে চাই',
        ])->assertCreated();
    }

    public function test_smart_chat_and_guide_question_recording(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                [
                                    'text' => json_encode([
                                        'reply' => 'মরিচ গাছের পাতায় দাগ ছত্রাক বা পোকার কারণে হতে পারে। আক্রান্ত পাতা ছেঁটে দিন এবং ছবি স্ক্যান করে দেখতে পারেন।',
                                        'links' => [
                                            ['label' => 'ছবি দিয়ে দেখুন', 'href' => '/#plant-check'],
                                        ],
                                    ], JSON_UNESCAPED_UNICODE),
                                ],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $chatRes = $this->postJson('/api/chat', [
            'message' => 'মরিচ গাছের পাতায় দাগ হলে কী করব?',
            'intent' => 'plant_care',
        ])
            ->assertOk()
            ->assertJsonStructure(['sessionToken', 'intent', 'reply', 'links']);

        $sessionToken = $chatRes->json('sessionToken');

        $this->postJson('/api/chat', [
            'message' => 'আজ ঢাকার আবহাওয়া কেমন?',
            'sessionToken' => $sessionToken,
        ])
            ->assertOk()
            ->assertJsonPath('sessionToken', $sessionToken);

        $this->postJson('/api/guides/questions', [
            'query' => 'লেবু গাছে পিঁপড়া হলে কী করণীয়',
        ])
            ->assertCreated()
            ->assertJsonPath('occurrenceCount', 1);

        $this->postJson('/api/guides/questions', [
            'query' => 'লেবু গাছে পিঁপড়া হলে কী করণীয়',
        ])
            ->assertOk()
            ->assertJsonPath('occurrenceCount', 2);
    }
}
