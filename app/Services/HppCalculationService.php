<?php

namespace App\Services;

use App\Models\HppAdditionalCost;
use App\Models\HppCalculationDetail;
use App\Models\HppDocumentNote;
use App\Models\HppLogisticsItem;
use App\Models\HppMaterialItem;
use App\Models\HppRevision;
use App\Models\HppRevisionShippingCondition;
use App\Models\HppShippingAlternative;
use Illuminate\Support\Facades\DB;

class HppCalculationService
{
    /**
     * Round a numeric value up cleanly according to decimal/place digits (Excel ROUNDUP semantics).
     * Examples: digits=0 -> integer ceil, digits=2 -> 2 decimal places up, digits=-2 -> hundreds up.
     */
    public function roundUp(float $value, int $digits = 0): float|int
    {
        $clamped = max(-4, min(4, $digits));
        if ($clamped === 0) {
            return (int) ceil(round($value, 6));
        }

        $factor = 10 ** $clamped;
        $scaled = round($value * $factor, 6);
        $ceiled = ceil($scaled) / $factor;

        return $clamped < 0 ? (int) round($ceiled) : round($ceiled, $clamped);
    }

    /**
     * Compute normalized calculation outputs from a form payload without persisting to database.
     *
     * @param array<string, mixed> $payload
     * @return array{
     *     logistics_items: array<int, array<string, mixed>>,
     *     logistics_total: float,
     *     material_items: array<int, array<string, mixed>>,
     *     shipping_conditions: array<int, array<string, mixed>>,
     *     alternatives: array<int, array<string, mixed>>,
     *     additional_cost_percent: float
     * }
     */
    public function calculateFromPayload(array $payload): array
    {
        $rawLogistics = $payload['logistics_items'] ?? [];
        $logisticsItems = [];
        $logisticsByOption = [];
        $logisticsTotal = 0.0;

        $optCounter = 1;
        foreach (array_values($rawLogistics) as $index => $item) {
            $itemName = trim((string) ($item['item_name'] ?? ''));
            if ($itemName === '') {
                continue;
            }

            $optionNumber = $optCounter++;
            $price = max(0.0, (float) ($item['price'] ?? 0));
            $qtyFactor = (float) ($item['qty_factor'] ?? 1);
            if ($qtyFactor <= 0) {
                $qtyFactor = 1.0;
            }
            $conversionQuantity = (float) ($item['conversion_quantity'] ?? 1);
            if ($conversionQuantity <= 0) {
                $conversionQuantity = 1.0;
            }

            $hpp1Amount = round(($price * $qtyFactor) / $conversionQuantity, 4);
            $logisticsTotal += $hpp1Amount;

            $row = [
                'hpp_item_id' => !empty($item['hpp_item_id']) ? (int) $item['hpp_item_id'] : null,
                'option_number' => $optionNumber,
                'item_name' => $itemName,
                'hpp_supplier_id' => !empty($item['hpp_supplier_id']) ? (int) $item['hpp_supplier_id'] : null,
                'supplier_name' => trim((string) ($item['supplier_name'] ?? '')),
                'offer_month' => trim((string) ($item['offer_month'] ?? '')),
                'offer_date' => !empty($item['offer_date']) ? (string) $item['offer_date'] : null,
                'price' => $price,
                'price_unit' => trim((string) ($item['price_unit'] ?? '')) ?: (trim((string) ($payload['unit'] ?? '')) ?: 'SAK'),
                'qty_factor' => $qtyFactor,
                'conversion_quantity' => $conversionQuantity,
                'hpp1_amount' => $hpp1Amount,
                'hpp1_unit' => trim((string) ($item['hpp1_unit'] ?? ($payload['unit'] ?? 'sak'))) ?: 'sak',
                'price_condition' => trim((string) ($item['price_condition'] ?? '')),
                'tax_inclusion' => trim((string) ($item['tax_inclusion'] ?? '')),
                'additional_note' => trim((string) ($item['additional_note'] ?? '')),
                'sort_order' => $index + 1,
            ];

            $logisticsItems[] = $row;
            $logisticsByOption[$optionNumber] = $row;
        }

        $rawMaterials = $payload['material_items'] ?? [];
        $materialItems = [];
        $materialByOption = [];
        $matCounter = 1;

        foreach (array_values($rawMaterials) as $index => $mat) {
            $matName = trim((string) ($mat['item_name'] ?? ''));
            if ($matName === '') {
                continue;
            }

            $optionNumber = !empty($mat['option_number']) ? (int) $mat['option_number'] : $matCounter;
            while (isset($materialByOption[$optionNumber])) {
                $optionNumber++;
            }
            $matCounter = max($matCounter, $optionNumber) + 1;

            $price = max(0.0, (float) ($mat['price'] ?? 0));
            $vendorUnit = trim((string) ($mat['unit'] ?? ($payload['unit'] ?? 'sak'))) ?: 'sak';
            $targetUnit = trim((string) ($mat['hpp1_unit'] ?? $vendorUnit)) ?: $vendorUnit;
            $convFactor = (float) ($mat['conversion_factor'] ?? 1);
            if ($convFactor <= 0) {
                $convFactor = 1.0;
            }
            $convQty = (float) ($mat['conversion_quantity'] ?? 1);
            if ($convQty <= 0) {
                $convQty = 1.0;
            }
            $hpp1Price = round(($price * $convFactor) / $convQty, 4);

            $row = [
                'hpp_item_id' => !empty($mat['hpp_item_id']) ? (int) $mat['hpp_item_id'] : null,
                'option_number' => $optionNumber,
                'item_name' => $matName,
                'hpp_supplier_id' => !empty($mat['hpp_supplier_id']) ? (int) $mat['hpp_supplier_id'] : null,
                'supplier_name' => trim((string) ($mat['supplier_name'] ?? '')),
                'price' => $price,
                'unit' => $vendorUnit,
                'hpp1_unit' => $targetUnit,
                'conversion_factor' => $convFactor,
                'conversion_quantity' => $convQty,
                'hpp1_price' => $hpp1Price,
                'price_condition' => trim((string) ($mat['price_condition'] ?? '')),
                'so_destination' => trim((string) ($mat['so_destination'] ?? '')),
                'note' => trim((string) ($mat['note'] ?? '')),
                'sort_order' => $index + 1,
            ];

            $materialItems[] = $row;
            $materialByOption[$optionNumber] = $row;
        }

        $rawConditions = $payload['shipping_conditions'] ?? [];
        $shippingConditions = [];
        $conditionByKey = [];

        foreach (array_values($rawConditions) as $index => $cond) {
            $condName = trim((string) ($cond['name'] ?? ''));
            if ($condName === '') {
                continue;
            }

            $codeKey = trim((string) ($cond['code_key'] ?? '')) ?: ('cond_' . ($index + 1));
            $selectedOptions = array_values(array_unique(array_filter(array_map(
                static fn ($v): int => (int) $v,
                (array) ($cond['selected_logistics_options'] ?? [])
            ), static fn (int $v): bool => $v > 0 && isset($logisticsByOption[$v]))));

            $itemsSum = 0.0;
            foreach ($selectedOptions as $optNum) {
                $itemsSum += (float) $logisticsByOption[$optNum]['hpp1_amount'];
            }

            $extraFee = max(0.0, (float) ($cond['extra_fee'] ?? 0));
            $divisor = (float) ($cond['unit_divisor'] ?? 1);
            if ($divisor <= 0) {
                $divisor = 1.0;
            }

            $subtotal = round($itemsSum + $extraFee, 4);
            $perUnit = round($subtotal / $divisor, 4);

            $formulaLabel = trim((string) ($cond['formula_label'] ?? ''));
            if ($formulaLabel === '') {
                $optList = count($selectedOptions) > 0 ? implode(', ', $selectedOptions) : '-';
                $formulaLabel = "Penjumlahan item no ({$optList})";
                if ($extraFee > 0) {
                    $formulaLabel .= ' + tambahan Rp ' . number_format($extraFee, 0, ',', '.');
                }
            }

            $row = [
                'hpp_shipping_condition_id' => !empty($cond['hpp_shipping_condition_id']) ? (int) $cond['hpp_shipping_condition_id'] : null,
                'code_key' => $codeKey,
                'name' => $condName,
                'selected_logistics_options' => $selectedOptions,
                'formula_label' => $formulaLabel,
                'extra_fee' => $extraFee,
                'unit_divisor' => $divisor,
                'unit_label' => trim((string) ($cond['unit_label'] ?? ($payload['unit'] ?? 'sak'))) ?: 'sak',
                'logistics_subtotal' => $subtotal,
                'logistics_hpp1_per_unit' => $perUnit,
                'sort_order' => $index + 1,
            ];

            $shippingConditions[] = $row;
            $conditionByKey[$codeKey] = $row;
        }

        $hasHeaderMatPct = array_key_exists('material_additional_cost_percent', $payload)
            && $payload['material_additional_cost_percent'] !== null
            && $payload['material_additional_cost_percent'] !== '';
        $hasHeaderLogPct = array_key_exists('logistics_additional_cost_percent', $payload)
            && $payload['logistics_additional_cost_percent'] !== null
            && $payload['logistics_additional_cost_percent'] !== '';
        $headerMatPercent = $hasHeaderMatPct ? max(0.0, (float) $payload['material_additional_cost_percent']) : null;
        $headerLogPercent = $hasHeaderLogPct ? max(0.0, (float) $payload['logistics_additional_cost_percent']) : null;

        $additionalCostPercent = max(0.0, (float) ($payload['additional_cost_percent'] ?? 0));
        $roundupDigits = max(-3, min(4, (int) ($payload['roundup_digits'] ?? 0)));
        $taxNote = trim((string) ($payload['tax_note'] ?? 'EXCLUDE PPN 11%')) ?: 'EXCLUDE PPN 11%';
        $rawAlternatives = $payload['alternatives'] ?? [];

        // Only auto-generate combinations when `alternatives` key was not explicitly sent (e.g. API/initial callers).
        if (!array_key_exists('alternatives', $payload) && empty($rawAlternatives) && count($materialItems) > 0 && count($shippingConditions) > 0) {
            foreach ($materialItems as $mat) {
                foreach ($shippingConditions as $cond) {
                    $rawAlternatives[] = [
                        'material_option_number' => $mat['option_number'],
                        'condition_code_key' => $cond['code_key'],
                        'so_destination' => $mat['so_destination'],
                        'is_selected_for_final' => true,
                        'is_manual_composition' => false,
                    ];
                }
            }
        }

        $alternatives = [];
        foreach (array_values($rawAlternatives) as $index => $alt) {
            $matOpt = isset($alt['material_option_number']) && $alt['material_option_number'] !== '' ? (int) $alt['material_option_number'] : null;
            $condKey = isset($alt['condition_code_key']) && trim((string) $alt['condition_code_key']) !== '' ? trim((string) $alt['condition_code_key']) : null;
            $isManual = filter_var($alt['is_manual_composition'] ?? false, FILTER_VALIDATE_BOOLEAN);

            $matchedMat = ($matOpt !== null && isset($materialByOption[$matOpt])) ? $materialByOption[$matOpt] : null;
            $matchedCond = ($condKey !== null && isset($conditionByKey[$condKey])) ? $conditionByKey[$condKey] : null;

            $manualMatName = trim((string) ($alt['material_name'] ?? ''));
            $manualCondName = trim((string) ($alt['shipping_condition_name'] ?? ''));

            $matName = $manualMatName !== '' ? $manualMatName : ($matchedMat['item_name'] ?? '');
            $condName = $manualCondName !== '' ? $manualCondName : ($matchedCond['name'] ?? '');

            $hasManualMatPrice = array_key_exists('material_unit_price', $alt) && $alt['material_unit_price'] !== null && $alt['material_unit_price'] !== '';
            $hasManualLogPrice = array_key_exists('logistics_unit_price', $alt) && $alt['logistics_unit_price'] !== null && $alt['logistics_unit_price'] !== '';

            if ($matName === '' && $condName === '' && !$isManual) {
                continue;
            }
            if ($isManual && $matName === '' && $condName === '' && (float) ($alt['material_unit_price'] ?? 0) <= 0 && (float) ($alt['logistics_unit_price'] ?? 0) <= 0) {
                continue;
            }

            $matName = $matName !== '' ? $matName : 'Komposisi Manual';
            $condName = $condName !== '' ? $condName : '-';

            if ($isManual) {
                $matPrice = $hasManualMatPrice
                    ? max(0.0, (float) $alt['material_unit_price'])
                    : ($matchedMat !== null ? (float) ($matchedMat['hpp1_price'] ?? $matchedMat['price']) : 0.0);
                $logPrice = $hasManualLogPrice
                    ? max(0.0, (float) $alt['logistics_unit_price'])
                    : ($matchedCond !== null ? (float) $matchedCond['logistics_hpp1_per_unit'] : 0.0);
            } else {
                $matPrice = $matchedMat !== null
                    ? (float) ($matchedMat['hpp1_price'] ?? $matchedMat['price'])
                    : max(0.0, (float) ($alt['material_unit_price'] ?? 0));
                $logPrice = $matchedCond !== null
                    ? (float) $matchedCond['logistics_hpp1_per_unit']
                    : max(0.0, (float) ($alt['logistics_unit_price'] ?? 0));
            }

            $subtotalHpp1 = round($matPrice + $logPrice, 4);

            $hasAltMatPct = array_key_exists('material_additional_cost_percent', $alt)
                && $alt['material_additional_cost_percent'] !== null
                && $alt['material_additional_cost_percent'] !== '';
            $hasAltLogPct = array_key_exists('logistics_additional_cost_percent', $alt)
                && $alt['logistics_additional_cost_percent'] !== null
                && $alt['logistics_additional_cost_percent'] !== '';
            $hasAltCombinedPct = array_key_exists('additional_cost_percent', $alt)
                && $alt['additional_cost_percent'] !== null
                && $alt['additional_cost_percent'] !== '';

            // When unified header additional_cost_percent is used without split overrides, apply uniformly to Material + Logistik.
            $useSplit = ($hasAltMatPct || $hasAltLogPct || $hasHeaderMatPct || $hasHeaderLogPct)
                && ($additionalCostPercent === 0.0 || ($hasHeaderMatPct && $hasHeaderLogPct && abs((float) $headerMatPercent - (float) $headerLogPercent) > 0.0001) || ($hasAltMatPct && $hasAltLogPct && abs((float) $alt['material_additional_cost_percent'] - (float) $alt['logistics_additional_cost_percent']) > 0.0001));

            if ($useSplit) {
                $matPct = $hasAltMatPct
                    ? max(0.0, (float) $alt['material_additional_cost_percent'])
                    : ($headerMatPercent ?? ($hasAltCombinedPct ? max(0.0, (float) $alt['additional_cost_percent']) : $additionalCostPercent));
                $logPct = $hasAltLogPct
                    ? max(0.0, (float) $alt['logistics_additional_cost_percent'])
                    : ($headerLogPercent ?? ($hasAltCombinedPct ? max(0.0, (float) $alt['additional_cost_percent']) : $additionalCostPercent));

                $matAddAmount = round($matPrice * ($matPct / 100.0), 4);
                $logAddAmount = round($logPrice * ($logPct / 100.0), 4);
                $additionalCostAmount = round($matAddAmount + $logAddAmount, 4);
                $altPercent = $subtotalHpp1 > 0
                    ? round(($additionalCostAmount / $subtotalHpp1) * 100.0, 4)
                    : ($matPct === $logPct ? $matPct : 0.0);
            } else {
                $altPercent = $additionalCostPercent > 0
                    ? $additionalCostPercent
                    : ($hasAltCombinedPct ? max(0.0, (float) $alt['additional_cost_percent']) : ($headerMatPercent ?? $headerLogPercent ?? 0.0));
                $matPct = $altPercent;
                $logPct = $altPercent;
                $matAddAmount = round($matPrice * ($matPct / 100.0), 4);
                $logAddAmount = round($logPrice * ($logPct / 100.0), 4);
                $additionalCostAmount = round($matAddAmount + $logAddAmount, 4);
            }

            $matFinalPrice = $this->roundUp(round($matPrice + $matAddAmount, 6), $roundupDigits);
            $logFinalPrice = $this->roundUp(round($logPrice + $logAddAmount, 6), $roundupDigits);
            $rawTotal = round($matFinalPrice + $logFinalPrice, 6);
            $roundedTotal = $this->roundUp($rawTotal, $roundupDigits);

            $alternatives[] = [
                'material_option_number' => $matOpt,
                'condition_code_key' => $condKey,
                'material_name' => $matName,
                'material_price_condition' => trim((string) ($alt['material_price_condition'] ?? '')) ?: ($matchedMat['price_condition'] ?? ''),
                'shipping_condition_name' => $condName,
                'so_destination' => trim((string) ($alt['so_destination'] ?? ($matchedMat['so_destination'] ?? ''))),
                'material_unit_price' => $matPrice,
                'logistics_unit_price' => $logPrice,
                'subtotal_hpp1' => $subtotalHpp1,
                'additional_cost_percent' => $altPercent,
                'material_additional_cost_percent' => $matPct,
                'material_additional_cost_amount' => $matAddAmount,
                'logistics_additional_cost_percent' => $logPct,
                'logistics_additional_cost_amount' => $logAddAmount,
                'additional_cost_amount' => $additionalCostAmount,
                'raw_total_hpp1' => $rawTotal,
                'total_hpp1' => $roundedTotal,
                'unit' => trim((string) ($alt['unit'] ?? '')) ?: ($matchedMat['hpp1_unit'] ?? $matchedMat['unit'] ?? ($payload['unit'] ?? 'sak')),
                'tax_note' => trim((string) ($alt['tax_note'] ?? $taxNote)) ?: $taxNote,
                'marketing_note' => trim((string) ($alt['marketing_note'] ?? '')),
                'is_selected_for_final' => filter_var($alt['is_selected_for_final'] ?? true, FILTER_VALIDATE_BOOLEAN),
                'is_manual_composition' => $isManual,
                'sort_order' => $index + 1,
            ];
        }

        return [
            'logistics_items' => $logisticsItems,
            'logistics_total' => round($logisticsTotal, 4),
            'material_items' => $materialItems,
            'shipping_conditions' => $shippingConditions,
            'alternatives' => $alternatives,
            'additional_cost_percent' => $additionalCostPercent,
            'material_additional_cost_percent' => $headerMatPercent,
            'logistics_additional_cost_percent' => $headerLogPercent,
            'roundup_digits' => $roundupDigits,
        ];
    }

    /**
     * Persist calculated items, shipping conditions, alternatives, calculation ledger, and notes for a revision.
     *
     * @param array<string, mixed> $payload
     */
    public function syncRevisionItemsAndCalculations(HppRevision $revision, array $payload): HppRevision
    {
        $calculated = $this->calculateFromPayload($payload);

        DB::transaction(function () use ($revision, $payload, $calculated): void {
            $revision->calculationDetails()->delete();
            $revision->shippingAlternatives()->delete();
            $revision->shippingConditions()->delete();
            $revision->materialItems()->delete();
            $revision->logisticsItems()->delete();
            $revision->additionalCosts()->delete();
            $revision->documentNotes()->delete();

            foreach ($calculated['logistics_items'] as $row) {
                HppLogisticsItem::create(array_merge($row, [
                    'hpp_revision_id' => $revision->id,
                ]));
            }

            $materialModelsByOption = [];
            foreach ($calculated['material_items'] as $row) {
                $model = HppMaterialItem::create(array_merge($row, [
                    'hpp_revision_id' => $revision->id,
                ]));
                $materialModelsByOption[(int) $row['option_number']] = $model;
            }

            $conditionModelsByKey = [];
            foreach ($calculated['shipping_conditions'] as $row) {
                $model = HppRevisionShippingCondition::create(array_merge($row, [
                    'hpp_revision_id' => $revision->id,
                ]));
                $conditionModelsByKey[(string) $row['code_key']] = $model;
            }

            // Record logistics total & per-condition breakdown in calculation ledger
            HppCalculationDetail::create([
                'hpp_revision_id' => $revision->id,
                'component_type' => 'logistics_total',
                'label' => 'HPP 1 Logistik Total',
                'formula_expression' => 'SUM(hpp1_amount seluruh item logistik)',
                'base_amount' => $calculated['logistics_total'],
                'calculated_amount' => $calculated['logistics_total'],
                'rounded_amount' => $this->roundUp($calculated['logistics_total']),
            ]);

            foreach ($calculated['shipping_conditions'] as $cond) {
                HppCalculationDetail::create([
                    'hpp_revision_id' => $revision->id,
                    'component_type' => 'shipping_condition',
                    'label' => $cond['name'],
                    'formula_expression' => "{$cond['formula_label']} / {$cond['unit_divisor']} {$cond['unit_label']}",
                    'base_amount' => $cond['logistics_subtotal'],
                    'calculated_amount' => $cond['logistics_hpp1_per_unit'],
                    'rounded_amount' => $this->roundUp($cond['logistics_hpp1_per_unit']),
                ]);
            }

            HppAdditionalCost::create([
                'hpp_revision_id' => $revision->id,
                'name' => $revision->additional_cost_label ?: 'Biaya Tambahan',
                'percentage' => $calculated['additional_cost_percent'],
                'notes' => $payload['additional_cost_note'] ?? null,
                'applies_to_all' => true,
            ]);

            foreach ($calculated['alternatives'] as $alt) {
                $matModel = $alt['material_option_number'] !== null
                    ? ($materialModelsByOption[(int) $alt['material_option_number']] ?? null)
                    : null;
                $condModel = $alt['condition_code_key'] !== null
                    ? ($conditionModelsByKey[(string) $alt['condition_code_key']] ?? null)
                    : null;

                $altModel = HppShippingAlternative::create(array_merge($alt, [
                    'hpp_revision_id' => $revision->id,
                    'hpp_material_item_id' => $matModel?->id,
                    'hpp_revision_shipping_condition_id' => $condModel?->id,
                ]));

                HppCalculationDetail::create([
                    'hpp_revision_id' => $revision->id,
                    'hpp_shipping_alternative_id' => $altModel->id,
                    'component_type' => 'alternative_total',
                    'label' => "{$alt['material_name']} — Biaya Logistik ({$alt['shipping_condition_name']})",
                    'formula_expression' => "ROUNDUP({$alt['material_unit_price']} * (1 + {$alt['material_additional_cost_percent']}%)) + ROUNDUP({$alt['logistics_unit_price']} * (1 + {$alt['logistics_additional_cost_percent']}%))",
                    'base_amount' => $alt['subtotal_hpp1'],
                    'rate_percent' => $alt['additional_cost_percent'],
                    'calculated_amount' => $alt['raw_total_hpp1'],
                    'rounded_amount' => $alt['total_hpp1'],
                ]);
            }

            $notes = $payload['document_notes'] ?? [];
            foreach (array_values($notes) as $index => $noteContent) {
                $sanitized = HppDocumentNote::sanitizeRichHtml((string) $noteContent);
                if (!HppDocumentNote::hasPlainContent($sanitized)) {
                    continue;
                }

                HppDocumentNote::create([
                    'hpp_revision_id' => $revision->id,
                    'content' => $sanitized,
                    'sort_order' => $index + 1,
                ]);
            }
        });

        return $revision->fresh([
            'logisticsItems',
            'materialItems',
            'shippingConditions',
            'shippingAlternatives',
            'additionalCosts',
            'calculationDetails',
            'documentNotes',
        ]);
    }

    /**
     * Compute structured differences between an older revision and a newer revision.
     *
     * @return array{
     *     header_changes: array<int, array{field: string, label: string, old: mixed, new: mixed}>,
     *     logistics_changes: array<int, array{type: string, label: string, old: mixed, new: mixed}>,
     *     material_changes: array<int, array{type: string, label: string, old: mixed, new: mixed}>,
     *     alternative_changes: array<int, array{type: string, label: string, old: mixed, new: mixed}>
     * }
     */
    public function computeRevisionDiff(HppRevision $previous, HppRevision $current): array
    {
        $previous->loadMissing(['logisticsItems', 'materialItems', 'shippingAlternatives']);
        $current->loadMissing(['logisticsItems', 'materialItems', 'shippingAlternatives']);

        $headerFields = [
            'customer_name' => 'Nama Customer',
            'project_name' => 'Nama Proyek',
            'project_location' => 'Lokasi Proyek',
            'loading_origin' => 'Asal Pemuatan',
            'item_name' => 'Nama Barang',
            'quantity' => 'Quantity / QTY',
            'unit' => 'Satuan',
            'additional_cost_percent' => 'Persentase Biaya Tambahan (%)',
            'tax_note' => 'Ketentuan Pajak',
            'header_note' => 'Catatan Dokumen',
        ];

        $headerChanges = [];
        foreach ($headerFields as $field => $label) {
            $oldVal = $previous->{$field};
            $newVal = $current->{$field};
            if ((string) $oldVal !== (string) $newVal) {
                $headerChanges[] = [
                    'field' => $field,
                    'label' => $label,
                    'old' => $oldVal,
                    'new' => $newVal,
                ];
            }
        }

        $logisticsChanges = $this->diffNamedPriceCollection(
            $previous->logisticsItems,
            $current->logisticsItems,
            static fn (HppLogisticsItem $item): string => "#{$item->option_number} {$item->item_name}",
            static fn (HppLogisticsItem $item): string => 'Rp ' . number_format((float) $item->hpp1_amount, 0, ',', '.') . ' (' . ($item->supplier_name ?: '-') . ')'
        );

        $materialChanges = $this->diffNamedPriceCollection(
            $previous->materialItems,
            $current->materialItems,
            static fn (HppMaterialItem $item): string => "Op.{$item->option_number} {$item->item_name} ({$item->so_destination})",
            static fn (HppMaterialItem $item): string => 'Rp ' . number_format((float) $item->price, 2, ',', '.') . '/' . $item->unit
        );

        $alternativeChanges = $this->diffNamedPriceCollection(
            $previous->shippingAlternatives,
            $current->shippingAlternatives,
            static fn (HppShippingAlternative $alt): string => "{$alt->material_name} | {$alt->shipping_condition_name} | " . ($alt->so_destination ?: '-'),
            static fn (HppShippingAlternative $alt): string => 'Rp ' . number_format((float) $alt->total_hpp1, 0, ',', '.') . '/' . $alt->unit
        );

        return [
            'header_changes' => $headerChanges,
            'logistics_changes' => $logisticsChanges,
            'material_changes' => $materialChanges,
            'alternative_changes' => $alternativeChanges,
        ];
    }

    /**
     * Diff two collections by a derived key and formatted summary value.
     *
     * @param iterable<int, mixed> $oldCollection
     * @param iterable<int, mixed> $newCollection
     * @param callable $keyFn
     * @param callable $valueFn
     * @return array<int, array{type: string, label: string, old: mixed, new: mixed}>
     */
    private function diffNamedPriceCollection(iterable $oldCollection, iterable $newCollection, callable $keyFn, callable $valueFn): array
    {
        $oldMap = [];
        foreach ($oldCollection as $item) {
            $oldMap[$keyFn($item)] = $valueFn($item);
        }

        $newMap = [];
        foreach ($newCollection as $item) {
            $newMap[$keyFn($item)] = $valueFn($item);
        }

        $changes = [];
        foreach ($newMap as $label => $newVal) {
            if (!array_key_exists($label, $oldMap)) {
                $changes[] = ['type' => 'added', 'label' => $label, 'old' => null, 'new' => $newVal];
            } elseif ($oldMap[$label] !== $newVal) {
                $changes[] = ['type' => 'modified', 'label' => $label, 'old' => $oldMap[$label], 'new' => $newVal];
            }
        }

        foreach ($oldMap as $label => $oldVal) {
            if (!array_key_exists($label, $newMap)) {
                $changes[] = ['type' => 'removed', 'label' => $label, 'old' => $oldVal, 'new' => null];
            }
        }

        return $changes;
    }
}
