<?php

declare(strict_types=1);

namespace App\Core\View;

/**
 * Server-rendered single-series column chart (inline SVG, no JavaScript,
 * CSP-safe). Follows the chart rules used across the app: columns ≤ 24px,
 * 4px rounded data-end and square baseline, recessive grid on clean ticks,
 * only the peak labelled, every column hoverable/focusable with its value.
 */
final class BarChart
{
    private const WIDTH = 720;
    private const HEIGHT = 240;
    private const PAD_TOP = 22;
    private const PAD_BOTTOM = 28;
    private const PAD_START = 48;
    private const PAD_END = 8;
    private const MAX_BAR = 24;

    /**
     * @param list<array{label: string, value: int, tip: string}> $points value in minor units or counts
     * @param callable(int): string                               $formatTick
     */
    public static function render(array $points, callable $formatTick, string $ariaLabel, int $labelEvery = 1): string
    {
        $count = count($points);
        if ($count === 0) {
            return '';
        }

        $max = max(1, max(array_column($points, 'value')));
        [$ticks, $top] = self::ticks($max);
        $plotW = self::WIDTH - self::PAD_START - self::PAD_END;
        $plotH = self::HEIGHT - self::PAD_TOP - self::PAD_BOTTOM;
        $slot = $plotW / $count;
        $barW = min(self::MAX_BAR, max(4, $slot * 0.6));
        $baseline = self::PAD_TOP + $plotH;
        $peak = array_search($max, array_column($points, 'value'), true);

        $svg = sprintf(
            '<svg class="chart" viewBox="0 0 %d %d" role="img" aria-label="%s">',
            self::WIDTH, self::HEIGHT, e($ariaLabel),
        );

        foreach ($ticks as $tick) {
            $y = $baseline - ($tick / $top) * $plotH;
            $svg .= sprintf('<line class="chart__grid" x1="%d" x2="%d" y1="%.1f" y2="%.1f"/>', self::PAD_START, self::WIDTH - self::PAD_END, $y, $y);
            $svg .= sprintf('<text class="chart__tick" x="%d" y="%.1f">%s</text>', self::PAD_START - 8, $y + 4, e($formatTick($tick)));
        }

        foreach ($points as $i => $point) {
            $h = $point['value'] <= 0 ? 0 : max(2, ($point['value'] / $top) * $plotH);
            $x = self::PAD_START + $slot * $i + ($slot - $barW) / 2;
            $y = $baseline - $h;
            $svg .= '<g class="chart__bar" tabindex="0" aria-label="' . e($point['tip']) . '">';
            $svg .= '<title>' . e($point['tip']) . '</title>';
            // Invisible full-height hit target, bigger than the mark.
            $svg .= sprintf('<rect class="chart__hit" x="%.1f" y="%d" width="%.1f" height="%d"/>', self::PAD_START + $slot * $i, self::PAD_TOP, $slot, $plotH);
            if ($h > 0) {
                $svg .= sprintf('<path class="chart__col" d="%s"/>', self::column($x, $y, $barW, $h));
            }
            if ($i === $peak) {
                $svg .= sprintf('<text class="chart__peak" x="%.1f" y="%.1f">%s</text>', $x + $barW / 2, $y - 6, e($formatTick($point['value'])));
            }
            $svg .= '</g>';
            if ($i % $labelEvery === 0) {
                $svg .= sprintf('<text class="chart__label" x="%.1f" y="%d">%s</text>', $x + $barW / 2, self::HEIGHT - 8, e($point['label']));
            }
        }

        $svg .= sprintf('<line class="chart__axis" x1="%d" x2="%d" y1="%.1f" y2="%.1f"/>', self::PAD_START, self::WIDTH - self::PAD_END, $baseline, $baseline);

        return $svg . '</svg>';
    }

    /** Column with a 4px rounded data-end and a square baseline. */
    private static function column(float $x, float $y, float $w, float $h): string
    {
        $r = min(4.0, $w / 2, $h);

        return sprintf(
            'M%.1f %.1fV%.1fQ%.1f %.1f %.1f %.1fH%.1fQ%.1f %.1f %.1f %.1fV%.1fZ',
            $x, $y + $h, $y + $r, $x, $y, $x + $r, $y, $x + $w - $r, $x + $w, $y, $x + $w, $y + $r, $y + $h,
        );
    }

    /**
     * Clean ticks (1, 2, 2.5, 5 × 10^n) with the axis top on a tick.
     *
     * @return array{0: list<int>, 1: int}
     */
    public static function ticks(int $max, int $target = 4): array
    {
        $rough = $max / $target;
        $magnitude = 10 ** floor(log10(max(1, $rough)));
        $step = $magnitude;
        foreach ([1, 2, 2.5, 5, 10] as $factor) {
            if ($factor * $magnitude >= $rough) {
                $step = $factor * $magnitude;
                break;
            }
        }
        $step = max(1, (int) round($step));
        $top = (int) (ceil($max / $step) * $step);

        return [range(0, $top, $step), max($top, 1)];
    }
}
