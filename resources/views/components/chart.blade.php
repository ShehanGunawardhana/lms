@props([
    'id',
    'title' => null,
    'subtitle' => null,
    'type' => 'bar',
    'labels' => [],
    'datasets' => [],
    'options' => [],
    'height' => 240,
])

@php
    $chartConfig = [
        'type' => $type,
        'data' => [
            'labels' => array_values($labels),
            'datasets' => array_values($datasets),
        ],
        'options' => array_replace_recursive([
            'responsive' => true,
            'maintainAspectRatio' => false,
            'plugins' => [
                'legend' => [
                    'position' => 'bottom',
                ],
            ],
        ], $options),
    ];
@endphp

<div
    class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-5 shadow-xs space-y-3"
    wire:ignore
    x-data="{
        config: @js($chartConfig),
        renderChart() {
            if (typeof window.Chart === 'undefined' || !this.$refs.canvas) {
                return;
            }
            const existing = window.Chart.getChart(this.$refs.canvas);
            if (existing) {
                existing.destroy();
            }
            new window.Chart(this.$refs.canvas.getContext('2d'), this.config);
        }
    }"
    x-init="$nextTick(() => renderChart())"
    x-on:livewire:navigated.window="$nextTick(() => renderChart())"
>
    @if ($title || $subtitle)
        <div class="flex items-start justify-between gap-2">
            <div>
                @if ($title)
                    <h3 class="text-sm font-bold text-slate-900 dark:text-white">{{ $title }}</h3>
                @endif
                @if ($subtitle)
                    <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">{{ $subtitle }}</p>
                @endif
            </div>
        </div>
    @endif

    <div class="relative w-full" style="height: {{ (int) $height }}px;">
        <canvas
            id="{{ $id }}"
            x-ref="canvas"
            data-chart-id="{{ $id }}"
            data-chart-type="{{ $type }}"
            data-chart-config='@json($chartConfig)'
            aria-label="{{ $title ?? $id }}"
            role="img"
        ></canvas>
    </div>
</div>
