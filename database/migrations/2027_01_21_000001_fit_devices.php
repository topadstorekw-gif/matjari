<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** «شنو جهازك؟» أعلى صفحة القسم: أنواع الأجهزة (اسم وصورة) وأي منتج يناسب أي جهاز (App\Services\FitDevices) */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('fit_devices')) {
            Schema::create('fit_devices', function (Blueprint $t) {
                $t->id();
                $t->string('name', 80);
                $t->string('name_en', 80)->nullable();
                $t->foreignId('media_id')->nullable()->constrained('media')->nullOnDelete();
                $t->string('image_url')->nullable();
                $t->boolean('is_active')->default(true);
                $t->unsignedInteger('sort_order')->default(0);
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('fit_device_product')) {
            Schema::create('fit_device_product', function (Blueprint $t) {
                $t->foreignId('fit_device_id')->constrained('fit_devices')->cascadeOnDelete();
                $t->foreignId('product_id')->constrained()->cascadeOnDelete();
                $t->primary(['fit_device_id', 'product_id']);
                $t->index('product_id');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('fit_device_product');
        Schema::dropIfExists('fit_devices');
    }
};
