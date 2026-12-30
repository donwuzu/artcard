<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('portraits', function (Blueprint $table) {
            $table->json('prices')->nullable();
        });

        Schema::table('portrait_clocks', function (Blueprint $table) {
            $table->string('title')->nullable();
            $table->json('prices')->nullable();
        });

        $currencyDefaults = config('pricing.currencies');

        foreach (DB::table('portraits')->select('id', 'price')->get() as $portrait) {
            $prices = collect($currencyDefaults)->mapWithKeys(fn ($currency, $code) => [$code => $currency['portraits']])->all();
            $prices['KES']['tier1'] = (float) $portrait->price;
            DB::table('portraits')->where('id', $portrait->id)->update(['prices' => json_encode($prices, JSON_THROW_ON_ERROR)]);
        }

        foreach (DB::table('portrait_clocks')->select('id', 'price')->get() as $decor) {
            $prices = collect($currencyDefaults)->mapWithKeys(fn ($currency, $code) => [$code => $currency['decors'] ?? $currency['clocks']])->all();
            $prices['KES']['tier1'] = (float) $decor->price;
            DB::table('portrait_clocks')->where('id', $decor->id)->update(['prices' => json_encode($prices, JSON_THROW_ON_ERROR)]);
        }

        Schema::table('portraits', fn (Blueprint $table) => $table->dropColumn('price'));
        Schema::table('portrait_clocks', fn (Blueprint $table) => $table->dropColumn('price'));
    }

    public function down(): void
    {
        Schema::table('portraits', function (Blueprint $table) {
            $table->decimal('price', 8, 2)->default(0);
        });

        Schema::table('portrait_clocks', function (Blueprint $table) {
            $table->decimal('price', 8, 2)->default(0);
        });

        foreach (DB::table('portraits')->select('id', 'prices')->get() as $portrait) {
            DB::table('portraits')->where('id', $portrait->id)->update(['price' => data_get(json_decode($portrait->prices, true), 'KES.tier1', 0)]);
        }

        foreach (DB::table('portrait_clocks')->select('id', 'prices')->get() as $decor) {
            DB::table('portrait_clocks')->where('id', $decor->id)->update(['price' => data_get(json_decode($decor->prices, true), 'KES.tier1', 0)]);
        }

        Schema::table('portraits', function (Blueprint $table) {
            $table->dropColumn('prices');
        });

        Schema::table('portrait_clocks', function (Blueprint $table) {
            $table->dropColumn(['title', 'prices']);
        });
    }
};
