<?php

use App\Http\Controllers\Api\V1\AdminAuthController;
use App\Http\Controllers\Api\V1\AdminController;
use App\Http\Controllers\Api\V1\CatalogController;
use App\Http\Controllers\Api\V1\ChatController;
use App\Http\Controllers\Api\V1\ContentController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\PlantCheckController;
use Illuminate\Support\Facades\Route;

// Public Storefront & Content Endpoints
Route::get('/storefront', [ContentController::class, 'storefront']);
Route::get('/categories', [CatalogController::class, 'categories']);
Route::get('/products', [CatalogController::class, 'products']);
Route::get('/products/{slug}', [CatalogController::class, 'showProduct']);
Route::post('/products/{slug}/reviews', [CatalogController::class, 'storeReview']);
Route::get('/shipping-methods', [CatalogController::class, 'shippingMethods']);

Route::get('/guides', [ContentController::class, 'guides']);
Route::get('/guides/{slug}', [ContentController::class, 'showGuide']);
Route::post('/guides/questions', [ContentController::class, 'recordGuideQuestion']);
Route::get('/updates', [ContentController::class, 'updates']);

Route::post('/orders', [OrderController::class, 'store']);
Route::get('/orders/track', [OrderController::class, 'track']);
Route::post('/orders/return-request', [OrderController::class, 'requestReturn']);
Route::post('/plant-check', [PlantCheckController::class, 'analyze']);
Route::post('/support-leads', [ContentController::class, 'storeSupportLead']);
Route::post('/chat', [ChatController::class, 'message']);

// Admin Auth & Dashboard Endpoints
Route::prefix('admin')->group(function () {
    Route::post('/login', [AdminAuthController::class, 'login']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/me', [AdminAuthController::class, 'me']);
        Route::post('/logout', [AdminAuthController::class, 'logout']);

        Route::get('/dashboard', [AdminController::class, 'dashboard']);

        Route::get('/categories', [AdminController::class, 'categories']);
        Route::post('/categories', [AdminController::class, 'storeCategory']);
        Route::put('/categories/{category}', [AdminController::class, 'updateCategory']);
        Route::delete('/categories/{category}', [AdminController::class, 'destroyCategory']);

        Route::get('/products', [AdminController::class, 'products']);
        Route::post('/products', [AdminController::class, 'storeProduct']);
        Route::put('/products/{product}', [AdminController::class, 'updateProduct']);
        Route::delete('/products/{product}', [AdminController::class, 'destroyProduct']);
        Route::post('/products/{product}/variants', [AdminController::class, 'storeVariant']);
        Route::delete('/products/{product}/variants/{variant}', [AdminController::class, 'destroyVariant']);
        Route::post('/products/{product}/images', [AdminController::class, 'storeProductImage']);
        Route::delete('/products/{product}/images/{image}', [AdminController::class, 'destroyProductImage']);
        Route::post('/upload', [AdminController::class, 'uploadImage']);

        Route::get('/cms', [AdminController::class, 'cmsOverview']);
        Route::put('/banners/{banner}', [AdminController::class, 'updateBanner']);
        Route::post('/testimonials', [AdminController::class, 'storeTestimonial']);
        Route::delete('/testimonials/{testimonial}', [AdminController::class, 'destroyTestimonial']);
        Route::post('/faqs', [AdminController::class, 'storeFaq']);
        Route::delete('/faqs/{faq}', [AdminController::class, 'destroyFaq']);

        Route::get('/reviews', [AdminController::class, 'reviews']);
        Route::put('/reviews/{review}', [AdminController::class, 'updateReviewStatus']);

        Route::get('/stock', [AdminController::class, 'stock']);
        Route::post('/stock/adjust', [AdminController::class, 'adjustStock']);

        Route::get('/orders', [AdminController::class, 'orders']);
        Route::put('/orders/{order}/status', [AdminController::class, 'updateOrderStatus']);

        Route::get('/returns', [AdminController::class, 'returns']);
        Route::post('/returns', [AdminController::class, 'storeReturn']);
        Route::put('/returns/{orderReturn}', [AdminController::class, 'updateReturn']);

        Route::get('/shipping', [AdminController::class, 'shippingAndCoupons']);
        Route::put('/shipping/{shippingMethod}', [AdminController::class, 'updateShippingMethod']);
        Route::post('/coupons', [AdminController::class, 'storeCoupon']);
        Route::put('/coupons/{coupon}/toggle', [AdminController::class, 'toggleCoupon']);

        Route::get('/guides', [AdminController::class, 'guides']);
        Route::post('/guides', [AdminController::class, 'storeGuide']);
        Route::put('/guides/auto-blog/settings', [AdminController::class, 'updateAutoBlogSettings']);
        Route::post('/guides/auto-blog/generate', [AdminController::class, 'generateAutoBlog']);
        Route::put('/guides/{guide}', [AdminController::class, 'updateGuide']);
        Route::delete('/guides/{guide}', [AdminController::class, 'destroyGuide']);
        Route::post('/guides/{guide}/regenerate-image', [AdminController::class, 'regenerateGuideImage']);

        Route::get('/updates', [AdminController::class, 'updates']);
        Route::post('/updates', [AdminController::class, 'storeUpdate']);

        Route::get('/scans', [AdminController::class, 'scansAndLeads']);

        Route::get('/settings', [AdminController::class, 'settings']);
        Route::put('/settings', [AdminController::class, 'updateSettings']);
    });
});
