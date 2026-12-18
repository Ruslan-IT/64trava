<?php

namespace App\Services;

use App\Models\PackageWeightSetting;
use App\Models\ProductVariant;
use App\Support\PackageWeightResult;
use Illuminate\Support\Collection;

class PackageWeightCalculator
{
    /**
     * @param  array<int|string, array{variant_id?: int, quantity?: int|float|string}>  $cart
     */
    public function calculateFromCart(array $cart, ?PackageWeightSetting $settings = null): PackageWeightResult
    {
        $lines = [];

        foreach ($cart as $row) {
            if (! is_array($row)) {
                continue;
            }

            $variantId = (int) ($row['variant_id'] ?? 0);
            $quantity = (int) ($row['quantity'] ?? 0);

            if ($variantId <= 0 || $quantity <= 0) {
                continue;
            }

            $lines[] = [
                'variant_id' => $variantId,
                'quantity' => $quantity,
            ];
        }

        return $this->calculateLines($lines, $settings);
    }

    /**
     * @param  list<array{variant_id: int, quantity: int}>|Collection<int, array{variant_id: int, quantity: int}>  $lines
     */
    public function calculateLines(iterable $lines, ?PackageWeightSetting $settings = null): PackageWeightResult
    {
        $settings ??= PackageWeightSetting::current();
        $seedWeightMg = PackageWeightResult::gramsToMg($settings->averageSeedWeightGrams());
        $postalMg = PackageWeightResult::gramsToMg($settings->postalPackagingWeightGrams());

        $normalized = [];
        $variantIds = [];

        foreach ($lines as $line) {
            $variantId = (int) ($line['variant_id'] ?? 0);
            $quantity = (int) ($line['quantity'] ?? 0);

            if ($variantId <= 0 || $quantity <= 0) {
                continue;
            }

            $normalized[] = [
                'variant_id' => $variantId,
                'quantity' => $quantity,
            ];
            $variantIds[] = $variantId;
        }

        /** @var Collection<int, ProductVariant> $variants */
        $variants = ProductVariant::query()
            ->with('product')
            ->whereIn('id', array_values(array_unique($variantIds)))
            ->get()
            ->keyBy('id');

        $itemLines = [];
        $itemsMg = 0;
        $complete = true;

        foreach ($normalized as $line) {
            $variant = $variants->get($line['variant_id']);
            $quantity = $line['quantity'];

            if (! $variant) {
                $complete = false;
                $itemLines[] = [
                    'variant_id' => $line['variant_id'],
                    'product_id' => null,
                    'quantity' => $quantity,
                    'mode' => 'missing_variant',
                    'line_weight_mg' => null,
                    'line_weight_g' => null,
                    'complete' => false,
                    'reason' => 'variant_not_found',
                ];

                continue;
            }

            $resolved = $this->resolveUnitWeightMg($variant, $seedWeightMg);

            if ($resolved['weight_mg'] === null) {
                $complete = false;
                $itemLines[] = [
                    'variant_id' => $variant->id,
                    'product_id' => $variant->product_id,
                    'quantity' => $quantity,
                    'mode' => $resolved['mode'],
                    'line_weight_mg' => null,
                    'line_weight_g' => null,
                    'complete' => false,
                    'reason' => $resolved['reason'],
                ];

                continue;
            }

            $lineMg = $resolved['weight_mg'] * $quantity;
            $itemsMg += $lineMg;

            $itemLines[] = [
                'variant_id' => $variant->id,
                'product_id' => $variant->product_id,
                'quantity' => $quantity,
                'mode' => $resolved['mode'],
                'line_weight_mg' => $lineMg,
                'line_weight_g' => PackageWeightResult::mgToGrams($lineMg),
                'complete' => true,
                'reason' => null,
            ];
        }

        return new PackageWeightResult(
            itemsWeightMg: $itemsMg,
            postalPackagingWeightMg: $postalMg,
            totalWeightMg: $itemsMg + $postalMg,
            isComplete: $complete,
            lines: $itemLines,
        );
    }

    /**
     * @return array{weight_mg: int|null, mode: string, reason: string|null}
     */
    private function resolveUnitWeightMg(ProductVariant $variant, int $seedWeightMg): array
    {
        $product = $variant->product;

        $absolute = $this->firstPositiveGrams(
            $variant->weight_g,
            $product?->weight_g,
        );

        if ($absolute !== null) {
            return [
                'weight_mg' => PackageWeightResult::gramsToMg($absolute),
                'mode' => 'absolute',
                'reason' => null,
            ];
        }

        $seedsPerPack = (int) ($variant->package_size ?? 0);
        if ($seedsPerPack <= 0) {
            return [
                'weight_mg' => null,
                'mode' => 'unknown',
                'reason' => 'missing_seed_count_and_weight',
            ];
        }

        if ($seedWeightMg < 0) {
            return [
                'weight_mg' => null,
                'mode' => 'seeds',
                'reason' => 'invalid_seed_weight',
            ];
        }

        $packagingGrams = $this->firstNonNegativeGrams(
            $variant->unit_packaging_weight_g,
            $product?->unit_packaging_weight_g,
        );

        // Packaging defaults to 0 g when unset — not invented seed mass.
        $packagingMg = $packagingGrams !== null
            ? PackageWeightResult::gramsToMg($packagingGrams)
            : 0;

        $unitMg = ($seedsPerPack * $seedWeightMg) + $packagingMg;

        return [
            'weight_mg' => $unitMg,
            'mode' => 'seeds',
            'reason' => null,
        ];
    }

    private function firstPositiveGrams(mixed ...$values): ?string
    {
        foreach ($values as $value) {
            if ($value === null || $value === '') {
                continue;
            }
            if (! is_numeric($value)) {
                continue;
            }
            if ((float) $value <= 0) {
                continue;
            }

            return (string) $value;
        }

        return null;
    }

    private function firstNonNegativeGrams(mixed ...$values): ?string
    {
        foreach ($values as $value) {
            if ($value === null || $value === '') {
                continue;
            }
            if (! is_numeric($value)) {
                continue;
            }
            if ((float) $value < 0) {
                continue;
            }

            return (string) $value;
        }

        return null;
    }
}
