<?php

namespace App\Filament\Admin\Widgets;

use App\Models\DecorOrder;
use App\Models\Order;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Carbon;

class RevenueChartWidget extends ChartWidget
{
    protected ?string $heading = 'Order activity · last 14 days';

    protected static ?int $sort = 2;

    protected function getData(): array
    {
        $start = Carbon::today()->subDays(13)->startOfDay();
        $end = Carbon::today()->endOfDay();
        $labels = collect(range(13, 0))->map(fn (int $days) => Carbon::today()->subDays($days));
        $keys = $labels->map(fn (Carbon $day) => $day->format('Y-m-d'));

        $portraitCounts = Order::query()->whereBetween('created_at', [$start, $end])->get(['created_at'])
            ->countBy(fn (Order $order) => $order->created_at->format('Y-m-d'));
        $decorCounts = DecorOrder::query()->whereBetween('created_at', [$start, $end])->get(['created_at'])
            ->countBy(fn (DecorOrder $order) => $order->created_at->format('Y-m-d'));

        return [
            'datasets' => [
                ['label' => 'Portrait orders', 'data' => $keys->map(fn (string $key) => $portraitCounts->get($key, 0))->all(), 'borderColor' => '#059669', 'backgroundColor' => 'rgba(5, 150, 105, .12)', 'fill' => true, 'tension' => .35],
                ['label' => 'Decor orders', 'data' => $keys->map(fn (string $key) => $decorCounts->get($key, 0))->all(), 'borderColor' => '#7c3aed', 'backgroundColor' => 'rgba(124, 58, 237, .08)', 'fill' => true, 'tension' => .35],
            ],
            'labels' => $labels->map(fn (Carbon $day) => $day->format('M j'))->all(),
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }
}
