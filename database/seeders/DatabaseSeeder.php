<?php

namespace Database\Seeders;

use App\Models\AgriUpdate;
use App\Models\Banner;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Faq;
use App\Models\Guide;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\ShippingMethod;
use App\Models\SiteSetting;
use App\Models\StockMovement;
use App\Models\Testimonial;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::updateOrCreate(
            ['email' => 'admin@krishisheva.example'],
            [
                'name' => 'কৃষিসেবা অ্যাডমিন',
                'phone' => '01700000000',
                'role' => 'admin',
                'password' => Hash::make('Admin@1234'),
            ]
        );

        $categories = [
            [
                'slug' => 'pots',
                'name_bn' => 'টব ও প্ল্যান্টার',
                'description_bn' => 'ছাদ ও বারান্দার জন্য বাতাস চলাচল-উপযোগী পোড়ামাটির টব ও প্ল্যান্টার সেট।',
                'image_url' => '/images/product-clay-pot.jpg',
                'sort_order' => 1,
            ],
            [
                'slug' => 'soil',
                'name_bn' => 'মাটি ও মিক্স',
                'description_bn' => 'হালকা, ঝরঝরে রেডি পটিং মিক্স, ভার্মি কম্পোস্ট ও জৈব সার।',
                'image_url' => '/images/product-potting-soil.jpg',
                'sort_order' => 2,
            ],
            [
                'slug' => 'tools',
                'name_bn' => 'বাগানের টুল',
                'description_bn' => 'ডাল ও পাতা ছাঁটাইয়ের জন্য মরিচারোধী কাঁচি ও বাগানের সরঞ্জাম।',
                'image_url' => '/images/product-pruning-shears.jpg',
                'sort_order' => 3,
            ],
            [
                'slug' => 'care-kits',
                'name_bn' => 'যত্নের কীট',
                'description_bn' => 'নতুন বাগানীদের জন্য স্প্রে বোতল, গ্লাভস ও জৈব পরিচর্যার কীট।',
                'image_url' => '/images/category-care-kits.jpg',
                'sort_order' => 4,
            ],
            [
                'slug' => 'seeds',
                'name_bn' => 'বীজ ও চারা',
                'description_bn' => 'ছাদ ও বারান্দার জন্য যাচাইকৃত সবজি, মরিচ, টমেটো ও ভেষজ বীজ।',
                'image_url' => '/images/guide-rooftop-chili.jpg',
                'sort_order' => 5,
            ],
            [
                'slug' => 'combos',
                'name_bn' => 'কম্বো ও প্যাকেজ',
                'description_bn' => 'নতুন বাগান শুরু করার জন্য টব, মাটি ও যত্নের সম্পূর্ণ প্যাকেজ।',
                'image_url' => '/images/category-care-kits.jpg',
                'sort_order' => 6,
            ],
        ];

        $categoryMap = [];
        foreach ($categories as $cat) {
            $model = Category::updateOrCreate(['slug' => $cat['slug']], $cat);
            $categoryMap[$cat['slug']] = $model;
        }

        $productsData = [
            [
                'slug' => 'matir-tob',
                'category_slug' => 'pots',
                'sku' => 'KS-POT-101',
                'brand' => 'কৃষিসেবা মৃৎশিল্প',
                'name_bn' => '১০ ইঞ্চি পোড়ামাটির টব',
                'short_description_bn' => 'ছাদবাগান ও বারান্দার গাছের শিকড়ে বাতাস চলাচলের জন্য উপযোগী পোড়ামাটির টব।',
                'usage_instructions_bn' => 'ব্যবহারের আগে টবের নিচের ছিদ্রে খোলামকুচি দিয়ে পানি নিকাশের পথ খোলা রাখুন।',
                'details_json' => [
                    'প্রাকৃতিক পোড়ামাটি হওয়ায় অতিরিক্ত পানি সহজে বাষ্পীভূত হয় এবং শিকড় পচা রোধ করে।',
                    'নিচে পানি নিষ্কাশনের জন্য সঠিক মাপের ছিদ্র রয়েছে।',
                    'মরিচ, টমেটো, ফুল ও ভেষজ গাছের জন্য অত্যন্ত উপযোগী।',
                ],
                'crop_types_json' => ['ছাদবাগান', 'বারান্দা', 'সবজি ও মরিচ', 'ফুলের গাছ'],
                'care_tags_json' => ['root_rot', 'drainage', 'pot'],
                'price_bdt' => 180,
                'original_price_bdt' => 220,
                'stock_count' => 24,
                'is_perishable' => false,
                'unit_label' => 'প্রতি পিস',
                'rating_avg' => 4.8,
                'review_count' => 24,
                'images' => [
                    ['url' => '/images/product-clay-pot.jpg', 'alt_bn' => '১০ ইঞ্চি পোড়ামাটির টবের সম্মুখ দৃশ্য'],
                    ['url' => '/images/guide-rooftop-chili.jpg', 'alt_bn' => 'ছাদবাগানে মাটির টবে রোপণকৃত মরিচ গাছ'],
                    ['url' => '/images/product-potting-soil.jpg', 'alt_bn' => 'মাটির টবের উপযোগী জৈব পটিং মিক্স'],
                ],
                'variants' => [
                    ['sku' => 'KS-POT-101-8', 'attribute_type' => 'size', 'label_bn' => '৮ ইঞ্চি', 'unit_value' => 8, 'unit_code' => 'inch', 'price_bdt' => 140, 'stock_count' => 10],
                    ['sku' => 'KS-POT-101-10', 'attribute_type' => 'size', 'label_bn' => '১০ ইঞ্চি', 'unit_value' => 10, 'unit_code' => 'inch', 'price_bdt' => 180, 'stock_count' => 24],
                    ['sku' => 'KS-POT-101-12', 'attribute_type' => 'size', 'label_bn' => '১২ ইঞ্চি', 'unit_value' => 12, 'unit_code' => 'inch', 'price_bdt' => 250, 'stock_count' => 8],
                ],
            ],
            [
                'slug' => 'potting-mix',
                'category_slug' => 'soil',
                'sku' => 'KS-SOL-204',
                'brand' => 'কৃষিসেবা অর্গানিক',
                'name_bn' => 'রেডি জৈব পটিং মিক্স (৫ কেজি)',
                'short_description_bn' => 'দোআঁশ মাটি, ভার্মি কম্পোস্ট ও কোকোপিট মিশ্রিত ঝরঝরে প্রস্তুত মাটি।',
                'usage_instructions_bn' => 'টবে ভর্তি করে হালকা পানি দিন এবং ২ ঘণ্টা পর চারা রোপণ করুন।',
                'details_json' => [
                    'হালকা ও ঝরঝরে মিশ্রণ, যা ছাদের ওজন কম রাখে এবং পানি ধরে রাখে।',
                    'উন্নত মানের ভার্মি কম্পোস্ট, কোকোপিট ও হাড়ের গুঁড়ার সুষম অনুপাত।',
                ],
                'crop_types_json' => ['ছাদবাগান', 'বারান্দা', 'সবজি ও মরিচ', 'ফুলের গাছ', 'ইনডোর প্ল্যান্ট'],
                'care_tags_json' => ['soil', 'root_rot', 'yellow_leaf', 'nutrient'],
                'price_bdt' => 280,
                'original_price_bdt' => 320,
                'stock_count' => 18,
                'is_perishable' => false,
                'unit_label' => '৫ কেজি প্যাকেট',
                'rating_avg' => 4.9,
                'review_count' => 31,
                'images' => [
                    ['url' => '/images/product-potting-soil.jpg', 'alt_bn' => 'প্রস্তুত জৈব পটিং মিক্স ও প্যাকেট'],
                    ['url' => '/images/product-clay-pot.jpg', 'alt_bn' => 'টবে ভর্তির উপযোগী হালকা মাটি'],
                ],
                'variants' => [
                    ['sku' => 'KS-SOL-204-5KG', 'attribute_type' => 'weight', 'label_bn' => '৫ কেজি', 'unit_value' => 5, 'unit_code' => 'kg', 'price_bdt' => 280, 'stock_count' => 18],
                    ['sku' => 'KS-SOL-204-10KG', 'attribute_type' => 'weight', 'label_bn' => '১০ কেজি', 'unit_value' => 10, 'unit_code' => 'kg', 'price_bdt' => 520, 'stock_count' => 12],
                ],
            ],
            [
                'slug' => 'chatai-kachi',
                'category_slug' => 'tools',
                'sku' => 'KS-TOL-302',
                'brand' => 'কৃষিসেবা টুলস',
                'name_bn' => 'স্টেইনলেস স্টিল ছাঁটাই কাঁচি',
                'short_description_bn' => 'শুকনো ডাল ও রোগাক্রান্ত পাতা ছাঁটাইয়ের জন্য ধারালো স্টেইনলেস স্টিল প্রুনিং কাঁচি।',
                'usage_instructions_bn' => 'রোগাক্রান্ত পাতা কাটার পর ব্লেড পরিষ্কার কাপড়ে মুছে জীবাণুমুক্ত রাখুন।',
                'details_json' => [
                    'মরিচারোধী স্টেইনলেস স্টিল ব্লেড ও নিরাপদ লকিং সিস্টেম।',
                    'নরম গ্রিপযুক্ত হাতল, দীর্ঘক্ষণ ব্যবহারে হাতে চাপ পড়ে না।',
                ],
                'crop_types_json' => ['ছাদবাগান', 'ফুলের গাছ', 'সবজি ও মরিচ'],
                'care_tags_json' => ['leaf_spot', 'pruning', 'fungal'],
                'price_bdt' => 450,
                'original_price_bdt' => null,
                'stock_count' => 12,
                'is_perishable' => false,
                'unit_label' => 'প্রতিটি',
                'rating_avg' => 4.7,
                'review_count' => 18,
                'images' => [
                    ['url' => '/images/product-pruning-shears.jpg', 'alt_bn' => 'স্টেইনলেস স্টিল ছাঁটাই কাঁচি'],
                    ['url' => '/images/guide-leaf-spot.jpg', 'alt_bn' => 'আক্রান্ত পাতা ছাঁটাইয়ের আগে পরীক্ষা'],
                ],
                'variants' => [
                    ['sku' => 'KS-TOL-302-STD', 'attribute_type' => 'pack', 'label_bn' => 'স্ট্যান্ডার্ড', 'unit_value' => 1, 'unit_code' => 'pcs', 'price_bdt' => 450, 'stock_count' => 12],
                ],
            ],
            [
                'slug' => 'gacher-jatner-kit',
                'category_slug' => 'care-kits',
                'sku' => 'KS-KIT-401',
                'brand' => 'কৃষিসেবা কেয়ার',
                'name_bn' => 'হোম গার্ডেন স্টার্টার কেয়ার কীট',
                'short_description_bn' => 'ঘরোয়া বাগানের নিয়মিত পরিচর্যার জন্য মিস্ট স্প্রে, জৈব উপাদান ও বাগানের গ্লাভস সেট।',
                'usage_instructions_bn' => 'বিকালে বা সকালে হালকা রোদে পাতার ওপর ও নিচে মিস্ট স্প্রে ব্যবহার করুন।',
                'details_json' => [
                    '১টি ৫০০ মি.লি. ফাইন মিস্ট স্প্রে বোতল ও ১ জোড়া টেকসই গ্লাভস।',
                    'জৈব পরিচর্যা উপাদান ও সহজ বাংলা ব্যবহার নির্দেশিকা।',
                ],
                'crop_types_json' => ['ছাদবাগান', 'বারান্দা', 'ইনডোর প্ল্যান্ট', 'সবজি ও মরিচ'],
                'care_tags_json' => ['leaf_spot', 'pest', 'mealybug', 'leaf_curl', 'care'],
                'price_bdt' => 520,
                'original_price_bdt' => 600,
                'stock_count' => 9,
                'is_perishable' => true,
                'unit_label' => 'সম্পূর্ণ সেট',
                'rating_avg' => 4.8,
                'review_count' => 14,
                'images' => [
                    ['url' => '/images/category-care-kits.jpg', 'alt_bn' => 'সম্পূর্ণ হোম গার্ডেনিং কেয়ার কীট'],
                    ['url' => '/images/guide-leaf-spot.jpg', 'alt_bn' => 'পাতার প্রাথমিক যত্নে ব্যবহারযোগ্য'],
                ],
                'variants' => [
                    ['sku' => 'KS-KIT-401-500ML', 'attribute_type' => 'volume_liter', 'label_bn' => '৫০০ মি.লি. কীট', 'unit_value' => 500, 'unit_code' => 'ml', 'price_bdt' => 520, 'stock_count' => 9],
                    ['sku' => 'KS-KIT-401-1L', 'attribute_type' => 'volume_liter', 'label_bn' => '১ লিটার ফ্যামিলি কীট', 'unit_value' => 1, 'unit_code' => 'L', 'price_bdt' => 890, 'stock_count' => 5],
                ],
            ],
            [
                'slug' => 'vermi-compost-3kg',
                'category_slug' => 'soil',
                'sku' => 'KS-SOL-209',
                'brand' => 'কৃষিসেবা অর্গানিক',
                'name_bn' => 'খাঁটি ভার্মি কম্পোস্ট (কেঁচো সার)',
                'short_description_bn' => 'গাছের দ্রুত বৃদ্ধি ও মাটির উর্বরতা বাড়াতে ১০০% প্রাকৃতিক ও গন্ধহীন কেঁচো সার।',
                'usage_instructions_bn' => 'প্রতি ১৫ দিন পরপর টবের ওপরের মাটি খুঁচিয়ে ২–৩ মুঠো সার মিশিয়ে দিন।',
                'details_json' => [
                    'সঠিক আর্দ্রতায় প্রস্তুতকৃত ও চালনিতে চালা ঝরঝরে জৈব সার।',
                    'ফুল ও ফল ধরা গাছে নিয়মিত ব্যবহার করা যায়।',
                ],
                'crop_types_json' => ['ছাদবাগান', 'বারান্দা', 'সবজি ও মরিচ', 'ফুলের গাছ'],
                'care_tags_json' => ['nutrient', 'yellow_leaf', 'soil'],
                'price_bdt' => 160,
                'original_price_bdt' => null,
                'stock_count' => 30,
                'is_perishable' => false,
                'unit_label' => '৩ কেজি ব্যাগ',
                'rating_avg' => 4.9,
                'review_count' => 42,
                'images' => [
                    ['url' => '/images/product-potting-soil.jpg', 'alt_bn' => 'ভার্মি কম্পোস্ট জৈব সার'],
                ],
                'variants' => [
                    ['sku' => 'KS-SOL-209-3KG', 'attribute_type' => 'weight', 'label_bn' => '৩ কেজি', 'unit_value' => 3, 'unit_code' => 'kg', 'price_bdt' => 160, 'stock_count' => 30],
                    ['sku' => 'KS-SOL-209-5KG', 'attribute_type' => 'weight', 'label_bn' => '৫ কেজি', 'unit_value' => 5, 'unit_code' => 'kg', 'price_bdt' => 250, 'stock_count' => 15],
                ],
            ],
            [
                'slug' => 'terracotta-pot-set-3',
                'category_slug' => 'pots',
                'sku' => 'KS-POT-108',
                'brand' => 'কৃষিসেবা মৃৎশিল্প',
                'name_bn' => 'বারান্দা প্ল্যান্টার টব সেট (৩ পিস)',
                'short_description_bn' => 'বারান্দা বা জানালার পাশে ফুল ও ইনডোর গাছ সাজানোর জন্য ৩টি মাঝারি মাপের মাটির টব।',
                'usage_instructions_bn' => 'ইনডোর ব্যবহারের জন্য নিচে ট্রে রাখুন।',
                'details_json' => [
                    'মানি প্ল্যান্ট, পুদিনা, ধনেপাতা ও মৌসুমি ফুলের জন্য উপযোগী।',
                    'মসৃণ ফিনিশ ও মজবুত বডি।',
                ],
                'crop_types_json' => ['বারান্দা', 'ইনডোর প্ল্যান্ট', 'ফুলের গাছ'],
                'care_tags_json' => ['pot', 'indoor'],
                'price_bdt' => 490,
                'original_price_bdt' => 540,
                'stock_count' => 15,
                'is_perishable' => false,
                'unit_label' => '৩ পিস সেট',
                'rating_avg' => 4.7,
                'review_count' => 19,
                'images' => [
                    ['url' => '/images/product-clay-pot.jpg', 'alt_bn' => '৩টি মাটির টবের সেট'],
                ],
                'variants' => [
                    ['sku' => 'KS-POT-108-3PCS', 'attribute_type' => 'combo', 'label_bn' => '৩ পিস সেট', 'unit_value' => 3, 'unit_code' => 'pcs', 'price_bdt' => 490, 'stock_count' => 15],
                ],
            ],
            [
                'slug' => 'rooftop-vegetable-seed-pack',
                'category_slug' => 'seeds',
                'sku' => 'KS-SED-501',
                'brand' => 'কৃষিসেবা বীজ',
                'name_bn' => 'ছাদবাগান সবজি বীজ কম্বো (৫ প্যাকেট)',
                'short_description_bn' => 'মরিচ, টমেটো, লালশাক, পালংশাক ও ধনেপাতার অঙ্কুরোদগম-পরীক্ষিত বীজ প্যাক।',
                'usage_instructions_bn' => 'হালকা ঝরঝরে মাটিতে আধা ইঞ্চি গভীরে বীজ বপন করে হালকা স্প্রে করে পানি দিন।',
                'details_json' => [
                    'টব ও গ্রো-ব্যাগে চাষের উপযোগী ৫টি মৌসুমি সবজির বীজ।',
                    'আর্দ্রতা-রোধী প্যাকেজিং।',
                ],
                'crop_types_json' => ['ছাদবাগান', 'বারান্দা', 'সবজি ও মরিচ'],
                'care_tags_json' => ['seeds', 'kitchen_garden'],
                'price_bdt' => 220,
                'original_price_bdt' => 260,
                'stock_count' => 35,
                'is_perishable' => false,
                'unit_label' => '৫ প্যাকেট কম্বো',
                'rating_avg' => 4.9,
                'review_count' => 27,
                'images' => [
                    ['url' => '/images/guide-rooftop-chili.jpg', 'alt_bn' => 'ছাদবাগান সবজি বীজ কম্বো'],
                ],
                'variants' => [
                    ['sku' => 'KS-SED-501-5PK', 'attribute_type' => 'pack', 'label_bn' => '৫ প্যাকেট', 'unit_value' => 5, 'unit_code' => 'pcs', 'price_bdt' => 220, 'stock_count' => 35],
                    ['sku' => 'KS-SED-501-10PK', 'attribute_type' => 'pack', 'label_bn' => '১০ প্যাকেট ফ্যামিলি', 'unit_value' => 10, 'unit_code' => 'pcs', 'price_bdt' => 390, 'stock_count' => 20],
                ],
            ],
            [
                'slug' => 'cocopeat-block-5kg',
                'category_slug' => 'soil',
                'sku' => 'KS-SOL-215',
                'brand' => 'কৃষিসেবা অর্গানিক',
                'name_bn' => 'ওয়াশড কোকোপিট ব্লক (হালকা মাধ্যম)',
                'short_description_bn' => 'ছাদ ও বারান্দার টবের ওজন কমাতে এবং মাটিতে আর্দ্রতা ধরে রাখতে লো-EC কোকোপিট।',
                'usage_instructions_bn' => 'ব্লকটি পানিতে ২০ মিনিট ভিজিয়ে ঝরঝরে করে মাটি ও কম্পোস্টের সাথে মিশিয়ে নিন।',
                'details_json' => [
                    'ছাদের ওপর অতিরিক্ত চাপ কমাতে হালকা গ্রোয়িং মিডিয়া।',
                    'বীজতলা ও ইনডোর প্ল্যান্টের জন্য বিশেষ উপযোগী।',
                ],
                'crop_types_json' => ['ছাদবাগান', 'বারান্দা', 'ইনডোর প্ল্যান্ট'],
                'care_tags_json' => ['soil', 'indoor', 'seeds'],
                'price_bdt' => 240,
                'original_price_bdt' => null,
                'stock_count' => 22,
                'is_perishable' => false,
                'unit_label' => '৫ কেজি ব্লক',
                'rating_avg' => 4.8,
                'review_count' => 16,
                'images' => [
                    ['url' => '/images/product-potting-soil.jpg', 'alt_bn' => 'ওয়াশড কোকোপিট ব্লক'],
                ],
                'variants' => [
                    ['sku' => 'KS-SOL-215-1KG', 'attribute_type' => 'weight', 'label_bn' => '১ কেজি ব্লক', 'unit_value' => 1, 'unit_code' => 'kg', 'price_bdt' => 140, 'stock_count' => 25],
                    ['sku' => 'KS-SOL-215-5KG', 'attribute_type' => 'weight', 'label_bn' => '৫ কেজি ব্লক', 'unit_value' => 5, 'unit_code' => 'kg', 'price_bdt' => 240, 'stock_count' => 22],
                ],
            ],
            [
                'slug' => 'beginner-balcony-starter-combo',
                'category_slug' => 'combos',
                'sku' => 'KS-CMB-601',
                'brand' => 'কৃষিসেবা',
                'name_bn' => 'বারান্দা ও ছাদবাগান স্টার্টার কম্বো',
                'short_description_bn' => 'নতুন বাগান শুরু করার জন্য ২টি মাটির টব, ৫ কেজি পটিং মিক্স, বীজ ও স্প্রে বোতল।',
                'usage_instructions_bn' => 'টবে পটিং মিক্স ভরে বীজ রোপণ করুন এবং প্রতিদিন সকালে গোড়ায় পানি দিন।',
                'details_json' => [
                    'নতুন বাগানীদের জন্য সবকিছু এক প্যাকেজে সাশ্রয়ী মূল্যে।',
                    'সহজ বাংলা পরিচর্যা নির্দেশিকা অন্তর্ভুক্ত।',
                ],
                'crop_types_json' => ['বারান্দা', 'ছাদবাগান', 'সবজি ও মরিচ'],
                'care_tags_json' => ['pot', 'soil', 'care', 'seeds'],
                'price_bdt' => 850,
                'original_price_bdt' => 980,
                'stock_count' => 10,
                'is_perishable' => false,
                'unit_label' => 'সম্পূর্ণ কম্বো',
                'rating_avg' => 4.9,
                'review_count' => 21,
                'images' => [
                    ['url' => '/images/category-care-kits.jpg', 'alt_bn' => 'বারান্দা ও ছাদবাগান স্টার্টার কম্বো'],
                    ['url' => '/images/product-clay-pot.jpg', 'alt_bn' => 'কম্বো প্যাকেজের মাটির টব'],
                ],
                'variants' => [
                    ['sku' => 'KS-CMB-601-STD', 'attribute_type' => 'combo', 'label_bn' => 'স্ট্যান্ডার্ড কম্বো', 'unit_value' => 1, 'unit_code' => 'set', 'price_bdt' => 850, 'stock_count' => 10],
                    ['sku' => 'KS-CMB-601-PRO', 'attribute_type' => 'combo', 'label_bn' => 'ফ্যামিলি কম্বো', 'unit_value' => 2, 'unit_code' => 'set', 'price_bdt' => 1450, 'stock_count' => 6],
                ],
            ],
        ];

        foreach ($productsData as $item) {
            $category = $categoryMap[$item['category_slug']];
            $product = Product::updateOrCreate(
                ['slug' => $item['slug']],
                [
                    'category_id' => $category->id,
                    'sku' => $item['sku'],
                    'brand' => $item['brand'],
                    'name_bn' => $item['name_bn'],
                    'short_description_bn' => $item['short_description_bn'],
                    'usage_instructions_bn' => $item['usage_instructions_bn'],
                    'details_json' => $item['details_json'],
                    'crop_types_json' => $item['crop_types_json'],
                    'care_tags_json' => $item['care_tags_json'],
                    'price_bdt' => $item['price_bdt'],
                    'original_price_bdt' => $item['original_price_bdt'],
                    'stock_count' => $item['stock_count'],
                    'is_perishable' => $item['is_perishable'],
                    'unit_label' => $item['unit_label'],
                    'rating_avg' => $item['rating_avg'],
                    'review_count' => $item['review_count'],
                    'is_active' => true,
                ]
            );

            $product->images()->delete();
            foreach ($item['images'] as $idx => $img) {
                ProductImage::create([
                    'product_id' => $product->id,
                    'url' => $img['url'],
                    'alt_bn' => $img['alt_bn'],
                    'sort_order' => $idx,
                    'is_primary' => $idx === 0,
                ]);
            }

            foreach ($item['variants'] as $v) {
                ProductVariant::updateOrCreate(
                    ['sku' => $v['sku']],
                    [
                        'product_id' => $product->id,
                        'attribute_type' => $v['attribute_type'],
                        'label_bn' => $v['label_bn'],
                        'unit_value' => $v['unit_value'],
                        'unit_code' => $v['unit_code'],
                        'price_bdt' => $v['price_bdt'],
                        'stock_count' => $v['stock_count'],
                        'is_active' => true,
                    ]
                );
            }

            if ($product->stockMovements()->count() === 0) {
                StockMovement::create([
                    'product_id' => $product->id,
                    'type' => 'restock',
                    'quantity_delta' => $item['stock_count'],
                    'batch_code' => 'INIT-2026',
                    'note' => 'প্রাথমিক স্টক এন্ট্রি',
                    'created_by' => $admin->id,
                ]);
            }
        }

        ShippingMethod::updateOrCreate(
            ['code' => 'dhaka_express'],
            [
                'name_bn' => 'ঢাকা সিটি এক্সপ্রেস',
                'base_fee_bdt' => 60,
                'free_shipping_min_bdt' => 1500,
                'estimated_days_text' => '২৪–৪৮ ঘণ্টা',
                'is_cod_supported' => true,
                'is_active' => true,
                'sort_order' => 1,
            ]
        );

        ShippingMethod::updateOrCreate(
            ['code' => 'nationwide_courier'],
            [
                'name_bn' => 'সারা বাংলাদেশ কুরিয়ার',
                'base_fee_bdt' => 120,
                'free_shipping_min_bdt' => 2000,
                'estimated_days_text' => '২–৪ কার্যদিবস',
                'is_cod_supported' => true,
                'is_active' => true,
                'sort_order' => 2,
            ]
        );

        Coupon::updateOrCreate(
            ['code' => 'KRISHI10'],
            [
                'type' => 'percent',
                'value' => 10,
                'min_order_bdt' => 200,
                'max_discount_bdt' => 300,
                'is_active' => true,
            ]
        );

        $guides = [
            [
                'slug' => 'lotar-patay-dag',
                'title_bn' => 'লতার পাতায় দাগ কেন হয়?',
                'summary_bn' => 'সম্ভাব্য কারণ ও সহজ যত্ন',
                'category_bn' => 'রোগবালাই',
                'care_tags_json' => ['leaf_spot', 'fungal', 'pruning'],
                'cover_image_url' => '/images/guide-leaf-spot.jpg',
                'content_paragraphs_json' => [
                    'মরিচ, শসা, লাউ বা লতানো গাছের পাতায় হলুদ বা বাদামি দাগ দেখা দিলে তা সাধারণত ছত্রাকজনিত সংক্রমণ, অতিরিক্ত আর্দ্রতা অথবা পুষ্টির ঘাটতির প্রাথমিক লক্ষণ হতে পারে।',
                    'বিকেলে বা সন্ধ্যায় সরাসরি পাতায় পানি দিলে রাতে পাতা ভেজা থাকে, যা দাগ ছড়াতে সাহায্য করে। তাই সবসময় সকালের দিকে গাছের গোড়ায় পানি দেওয়া উত্তম।',
                    'আক্রান্ত পাতা বেশি হলে পরিষ্কার কাঁচি দিয়ে সেগুলো কেটে বাগান থেকে সরিয়ে ফেলুন।',
                ],
                'tips_json' => [
                    'সকালে রোদ ওঠার পর শুধু গাছের গোড়ায় পানি দিন, পাতা ভেজাবেন না।',
                    'দুটি টবের মাঝে পর্যাপ্ত দূরত্ব রাখুন যাতে বাতাস চলাচল করতে পারে।',
                ],
                'read_time_minutes' => 4,
                'status' => 'published',
                'published_at' => '2026-01-10 09:00:00',
            ],
            [
                'slug' => 'tobe-gacher-mati',
                'title_bn' => 'টবে গাছের মাটি কেমন হবে?',
                'summary_bn' => 'দ্রুত নিকাশ ও জৈব সার তৈরি',
                'category_bn' => 'মাটি ও সার',
                'care_tags_json' => ['soil', 'root_rot', 'nutrient'],
                'cover_image_url' => '/images/product-potting-soil.jpg',
                'content_paragraphs_json' => [
                    'টবের গাছ সুস্থ রাখতে হলে মাটি অবশ্যই হালকা, ঝরঝরে এবং পানি নিষ্কাশন-উপযোগী হতে হবে।',
                    'আদর্শ টবের মাটির জন্য ২ ভাগ বেলে-দোআঁশ মাটি, ১ ভাগ ভালোভাবে পচানো ভার্মি কম্পোস্ট এবং ১ ভাগ কোকোপিট মিশিয়ে নিতে পারেন।',
                ],
                'tips_json' => [
                    'টবের নিচের ছিদ্রের ওপর খোলামকুচি দিয়ে পানি নিকাশের পথ খোলা রাখুন।',
                    'প্রতি ১৫-২০ দিন পরপর টবের ওপরের মাটি হালকা খুঁচিয়ে দিন।',
                ],
                'read_time_minutes' => 5,
                'status' => 'published',
                'published_at' => '2026-01-08 09:00:00',
            ],
            [
                'slug' => 'chadbagane-morich-chash',
                'title_bn' => 'ছোট বারান্দায় ও ছাদে মরিচ চাষ',
                'summary_bn' => 'টব নির্বাচন, রোদ ও নিয়মিত পানি দেওয়ার সহজ নিয়ম',
                'category_bn' => 'ছাদবাগান',
                'care_tags_json' => ['pot', 'leaf_curl', 'care'],
                'cover_image_url' => '/images/guide-rooftop-chili.jpg',
                'content_paragraphs_json' => [
                    'ছোট বারান্দা বা ছাদে মরিচ চাষ সবচেয়ে সহজ ও লাভজনক। ১০ থেকে ১২ ইঞ্চি মাটির টবে একটি সুস্থ মরিচ গাছ থেকেই কয়েক মাস ধরে ফলন পাওয়া যায়।',
                    'মরিচ গাছের ভালো ফুল ও ফল ধরার জন্য দিনে অন্তত ৫-৬ ঘণ্টা সরাসরি সূর্যের আলো প্রয়োজন।',
                ],
                'tips_json' => [
                    'গাছ কিছুটা বড় হলে ডগা সামান্য ছাঁটাই করলে নতুন শাখা বাড়ে ও ফলন বেশি হয়।',
                ],
                'read_time_minutes' => 5,
                'status' => 'published',
                'published_at' => '2026-01-05 09:00:00',
            ],
            [
                'slug' => 'indoor-plant-care-guide',
                'title_bn' => 'ইনডোর প্ল্যান্টের সহজ পরিচর্যা ও আলো ব্যবস্থাপনা',
                'summary_bn' => 'ঘরের ভেতরে মানি প্ল্যান্ট, স্নেক প্ল্যান্ট ও পাতাবাহার সুস্থ রাখার নিয়ম',
                'category_bn' => 'ইনডোর প্ল্যান্ট',
                'care_tags_json' => ['indoor', 'soil', 'care'],
                'cover_image_url' => '/images/product-clay-pot.jpg',
                'content_paragraphs_json' => [
                    'ঘরের ভেতরে থাকা গাছগুলোর জন্য সরাসরি রোদের বদলে জানালার পাশের উজ্জ্বল পরোক্ষ আলো সবচেয়ে ভালো।',
                    'ইনডোর গাছে প্রতিদিন পানি দেওয়ার প্রয়োজন নেই; আঙুল দিয়ে ওপরের ১ ইঞ্চি মাটি শুকনো মনে হলে তবেই পানি দিন।',
                ],
                'tips_json' => [
                    'মাসে অন্তত ১ বার পাতার ধুলো ভেজা নরম কাপড় দিয়ে মুছে দিন।',
                    'ইনডোর টবের মাটিতে কোকোপিট ও ভার্মি কম্পোস্ট বেশি রাখলে পানি জমে না।',
                ],
                'read_time_minutes' => 4,
                'status' => 'published',
                'published_at' => '2026-01-11 09:00:00',
            ],
            [
                'slug' => 'yellow-leaf-causes-and-care',
                'title_bn' => 'গাছের পাতা হলুদ হওয়ার কারণ ও প্রাথমিক করণীয়',
                'summary_bn' => 'অতিরিক্ত পানি, শিকড় পচা ও পুষ্টির ঘাটতি চেনার সহজ উপায়',
                'category_bn' => 'রোগবালাই',
                'care_tags_json' => ['yellow_leaf', 'root_rot', 'nutrient'],
                'cover_image_url' => '/images/guide-leaf-spot.jpg',
                'content_paragraphs_json' => [
                    'টবের গাছের নিচের দিকের পুরোনো পাতা হলুদ হয়ে ঝরে পড়া অনেক সময় অতিরিক্ত পানি জমে শিকড় দুর্বল হয়ে যাওয়ার লক্ষণ।',
                    'আবার কচি পাতা হালকা হলুদ হয়ে গেলে মাটিতে নাইট্রোজেন বা জৈব সারের ঘাটতি থাকতে পারে।',
                ],
                'tips_json' => [
                    'টবের নিচের পানি নিকাশের ছিদ্র খোলা আছে কি না পরীক্ষা করুন।',
                    'প্রতি ১৫ দিনে টবের মাটিতে সামান্য ভার্মি কম্পোস্ট মিশিয়ে দিন।',
                ],
                'read_time_minutes' => 4,
                'status' => 'published',
                'published_at' => '2026-01-12 09:00:00',
            ],
            [
                'slug' => 'auto-draft-tomato-care',
                'title_bn' => 'টমেটো গাছের খসড়া গাইড (অপ্রকাশিত)',
                'summary_bn' => 'স্বয়ংক্রিয়ভাবে তৈরি খসড়া — পর্যালোচনা না হওয়া পর্যন্ত প্রদর্শিত হবে না।',
                'category_bn' => 'খসড়া',
                'care_tags_json' => ['draft'],
                'cover_image_url' => '/images/guide-rooftop-chili.jpg',
                'content_paragraphs_json' => ['খসড়া অনুচ্ছেদ।'],
                'tips_json' => ['খসড়া টিপস।'],
                'read_time_minutes' => 3,
                'status' => 'draft',
                'is_ai_generated' => true,
                'published_at' => null,
            ],
        ];

        foreach ($guides as $guide) {
            Guide::updateOrCreate(
                ['slug' => $guide['slug']],
                array_merge($guide, ['author_id' => $admin->id])
            );
        }

        $updates = [
            [
                'slug' => 'shohore-shobujayon-fao',
                'source_name' => 'FAO',
                'title_bn' => 'শহরে সবুজায়ন ও ছাদবাগানে স্মার্ট পানি ব্যবস্থাপনা',
                'summary_bn' => 'নগর ও ছাদবাগানে নিরাপদ সবজি উৎপাদনে পরিমিত সেচ ও জৈব সার ব্যবহারের নতুন নির্দেশিকা প্রকাশ করেছে FAO।',
                'what_changed_bn' => 'ছাদ ও বারান্দার টবে অতিরিক্ত সেচ কমিয়ে আর্দ্রতা ধরে রাখার সহজ ড্রিপ ও মালচিং পদ্ধতির ওপর গুরুত্ব দেওয়া হয়েছে।',
                'who_it_affects_bn' => 'ঢাকা ও অন্যান্য শহরের ছাদবাগানী, বারান্দার বাগানী এবং ক্ষুদ্র নার্সারি।',
                'practical_takeaway_bn' => 'সকালে গাছের গোড়ায় পরিমিত পানি দিন এবং মাটির ওপরে শুকনো পাতা বা কোকোপিটের হালকা স্তর রাখুন।',
                'published_at' => '2026-01-12 08:00:00',
            ],
            [
                'slug' => 'jolobayu-shohonsheel-shobji-cgiar',
                'source_name' => 'CGIAR',
                'title_bn' => 'জলবায়ু ও তাপ-সহনশীল সবজি চাষে নতুন গবেষণা',
                'summary_bn' => 'তাপমাত্রা ও আর্দ্রতার পরিবর্তনেও ভালো ফলন দেয় এমন মরিচ ও টমেটোর জাত নিয়ে নতুন তথ্য প্রকাশ করেছে CGIAR।',
                'what_changed_bn' => 'হঠাৎ গরম বা বর্ষায় ফুল ঝরে যাওয়া রোধে সহনশীল জাত ও হালকা ছায়াজালের কার্যকারিতা তুলে ধরা হয়েছে।',
                'who_it_affects_bn' => 'বসতবাড়ি ও ছাদে মরিচ, টমেটো ও শিম জাতীয় সবজি চাষিরা।',
                'practical_takeaway_bn' => 'অতিরিক্ত রোদে দুপুরে টবের গাছের ওপর হালকা গ্রিন-শেড নেট ব্যবহার করলে ফুল ঝরা কমে।',
                'published_at' => '2026-01-11 08:00:00',
            ],
            [
                'slug' => 'dae-winter-vegetable-care',
                'source_name' => 'DAE',
                'title_bn' => 'শীতকালীন সবজি ও মরিচ গাছের পাতা কুঁকড়ানো প্রতিরোধ',
                'summary_bn' => 'আবহাওয়া পরিবর্তনের সময় রস-শোষক পোকা ও পাতার দাগ নিয়ন্ত্রণে প্রাথমিক সতর্কতা জানিয়েছে কৃষি সম্প্রসারণ অধিদপ্তর।',
                'what_changed_bn' => 'রাসায়নিক স্প্রের আগে আক্রান্ত পাতা আলাদা করা এবং নিয়মিত পাতার নিচের অংশ পর্যবেক্ষণের পরামর্শ দেওয়া হয়েছে।',
                'who_it_affects_bn' => 'ছাদবাগানী ও মৌসুমি সবজি চাষি।',
                'practical_takeaway_bn' => 'সপ্তাহে অন্তত ২ দিন কচি পাতার নিচের দিক পরীক্ষা করুন এবং প্রয়োজনে ছবি তুলে প্রাথমিক লক্ষণ যাচাই করুন।',
                'published_at' => '2026-01-09 08:00:00',
            ],
            [
                'slug' => 'bamis-agro-weather-advisory',
                'source_name' => 'BAMIS',
                'title_bn' => 'কুয়াশা ও আর্দ্র আবহাওয়ায় বাগান পরিচর্যায় সতর্কতা',
                'summary_bn' => 'সকালের ঘন কুয়াশা ও উচ্চ আর্দ্রতায় ছত্রাকজনিত রোগ এড়াতে সেচ ও ছাঁটাইয়ের সময়সূচি সমন্বয়ের পরামর্শ।',
                'what_changed_bn' => 'সন্ধ্যার বদলে রোদ ওঠার পর পানি দেওয়া এবং ঘন ডালপালা হালকা ছাঁটাই করার নির্দেশনা দেওয়া হয়েছে।',
                'who_it_affects_bn' => 'সারা দেশের ঘরোয়া বাগানী ও নার্সারি উদ্যোক্তা।',
                'practical_takeaway_bn' => 'কুয়াশাচ্ছন্ন দিনে গাছে অতিরিক্ত পানি দেবেন না এবং টবের মাঝে বাতাস চলাচলের জায়গা রাখুন।',
                'published_at' => '2026-01-07 08:00:00',
            ],
        ];

        foreach ($updates as $upd) {
            AgriUpdate::updateOrCreate(
                ['slug' => $upd['slug']],
                array_merge($upd, [
                    'content_hash' => hash('sha256', $upd['slug']),
                    'status' => 'draft',
                ])
            );
        }

        $settings = [
            ['key' => 'support_phone', 'value_text' => '+৮৮০ ১৭০০-০০০০০০', 'group_name' => 'contact'],
            ['key' => 'support_email', 'value_text' => 'support@krishisheva.example', 'group_name' => 'contact'],
            ['key' => 'support_address', 'value_text' => 'মিরপুর-২, ঢাকা-১২১৬', 'group_name' => 'contact'],
            ['key' => 'cod_enabled', 'value_text' => '1', 'group_name' => 'commerce'],
            ['key' => 'announcement_text', 'value_text' => 'ঢাকায় ২৪–৪৮ ঘণ্টায় ক্যাশ অন ডেলিভারি (COD) · ৭ দিনের সহজ রিটার্ন', 'group_name' => 'commerce'],
            ['key' => 'digest_time_dhaka', 'value_text' => '08:00', 'group_name' => 'automation'],
        ];

        foreach ($settings as $setting) {
            SiteSetting::updateOrCreate(['key' => $setting['key']], $setting);
        }

        Banner::updateOrCreate(
            ['key' => 'hero'],
            [
                'badge_text' => 'আপনার শখের বাগানের যত্নে, সবকিছু এক জায়গায়',
                'title_bn' => 'আপনার ছাদেই গড়ে উঠুক সবুজের পৃথিবী।',
                'subtitle_bn' => 'টব, বীজ, মাটি থেকে শুরু করে গাছের পরিচর্যার প্রয়োজনীয় সবকিছু এখন এক জায়গায়।',
                'primary_cta_label' => 'কেনাকাটা করুন',
                'primary_cta_href' => '/shop',
                'secondary_cta_label' => 'গাছের সমস্যা জানুন',
                'secondary_cta_href' => '#plant-check',
                'image_url' => '/images/hero-leaf-scan.jpg',
                'is_active' => true,
            ]
        );

        Banner::updateOrCreate(
            ['key' => 'balcony_promo'],
            [
                'badge_text' => 'ছাদ ও বারান্দা বাগান',
                'title_bn' => 'ছোট বারান্দা থেকেই সবুজ শুরু',
                'subtitle_bn' => 'অল্প জায়গায়ও ঘরে বসে শাকসবজি ও ফুলের বাগান করা যায়। সঠিক মাটি, টব ও নিয়মিত পরিচর্যার গাইড পড়ুন।',
                'primary_cta_label' => 'নতুন গাইড পড়ুন',
                'primary_cta_href' => '/guides/chadbagane-morich-chash',
                'secondary_cta_label' => null,
                'secondary_cta_href' => null,
                'image_url' => '/images/guide-rooftop-chili.jpg',
                'is_active' => true,
            ]
        );

        $testimonials = [
            [
                'name_bn' => 'তানজিনা আক্তার',
                'location_bn' => 'মিরপুর, ঢাকা',
                'rating' => 5,
                'quote_bn' => 'ছাদের মরিচ গাছের পাতায় দাগ দেখে ছবি তুলেছিলাম। প্রাথমিক করণীয়গুলো মেনে চলায় গাছগুলো আবার সুস্থ হয়ে উঠেছে।',
                'sort_order' => 1,
            ],
            [
                'name_bn' => 'মাহমুদুল হাসান',
                'location_bn' => 'হালিশহর, চট্টগ্রাম',
                'rating' => 5,
                'quote_bn' => 'রেডি পটিং মিক্স আর মাটির টব অর্ডার করেছিলাম। প্যাকেজিং খুব ভালো ছিল এবং ৩ দিনের মধ্যেই হাতে পেয়েছি।',
                'sort_order' => 2,
            ],
            [
                'name_bn' => 'নুসরাত জাহান',
                'location_bn' => 'উত্তরা, ঢাকা',
                'rating' => 5,
                'quote_bn' => 'সহজ বাংলায় কৃষি গাইডগুলো পড়ে নতুন বারান্দা বাগান শুরু করেছি। বিশেষ করে মাটি তৈরির নিয়মটা খুব কাজে লেগেছে।',
                'sort_order' => 3,
            ],
        ];

        foreach ($testimonials as $t) {
            Testimonial::updateOrCreate(['name_bn' => $t['name_bn']], $t);
        }

        $faqs = [
            [
                'question_bn' => 'গাছের পাতার ছবি স্ক্যান করতে কি কোনো খরচ হয়?',
                'answer_bn' => 'না, পাতার ছবি দিয়ে সম্ভাব্য সমস্যা ও প্রাথমিক করণীয় দেখা সম্পূর্ণ ফ্রি।',
                'sort_order' => 1,
            ],
            [
                'question_bn' => 'ঢাকা ও ঢাকার বাইরে ডেলিভারি পেতে কত দিন লাগে?',
                'answer_bn' => 'ঢাকা সিটির ভেতরে সাধারণত ২৪–৪৮ ঘণ্টায় (ডেলিভারি চার্জ ৳ ৬০) এবং ঢাকার বাইরে ২–৪ কার্যদিবসে (৳ ১২০) পণ্য পৌঁছে যায়।',
                'sort_order' => 2,
            ],
            [
                'question_bn' => 'পণ্য হাতে পেয়ে টাকা পরিশোধ (Cash on Delivery) করা যাবে?',
                'answer_bn' => 'হ্যাঁ, বর্তমানে আমাদের সব পণ্যই ক্যাশ অন ডেলিভারি সুবিধায় অর্ডার করা যায়। পণ্য হাতে পেয়ে যাচাই করে মূল্য পরিশোধ করতে পারবেন।',
                'sort_order' => 3,
            ],
            [
                'question_bn' => 'পছন্দের কোনো বাগান পণ্য খুঁজে না পেলে কী করবো?',
                'answer_bn' => 'সহায়তা পেজ বা চ্যাট বাটনের মাধ্যমে আমাদের জানালে আমরা স্টকে যুক্ত করার চেষ্টা করবো এবং আপনাকে জানাবো।',
                'sort_order' => 4,
            ],
        ];

        foreach ($faqs as $f) {
            Faq::updateOrCreate(['question_bn' => $f['question_bn']], $f);
        }
    }
}
