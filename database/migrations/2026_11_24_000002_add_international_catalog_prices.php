<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $currencies = config('pricing.currencies', []);

        foreach (['portraits' => 'portraits', 'portrait_clocks' => 'decors'] as $table => $category) {
            DB::table($table)->select(['id', 'prices'])->orderBy('id')->chunkById(500, function ($records) use ($table, $category, $currencies): void {
                foreach ($records as $record) {
                    $prices = is_array($record->prices) ? $record->prices : (json_decode($record->prices ?? '{}', true) ?: []);

                    foreach ($currencies as $code => $settings) {
                        if (isset($prices[$code])) {
                            continue;
                        }

                        $prices[$code] = $category === 'portraits'
                            ? $settings['portraits']
                            : ($settings['decors'] ?? $settings['clocks']);
                    }

                    DB::table($table)->where('id', $record->id)->update(['prices' => json_encode($prices, JSON_THROW_ON_ERROR)]);
                }
            });
        }
    }

    public function down(): void
    {
        // Removing market prices could erase admin-entered catalog data.
    }
};
