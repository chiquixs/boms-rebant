<?php

namespace App\Services;

use App\Models\ProductionLogMaterial;
use App\Models\RawMaterial;
use App\Models\RawMaterialRemnant;
use Illuminate\Support\Collection;

class SheetStockAllocator
{
    /**
     * Simulasikan pemotongan bahan bertipe SHEET menggunakan daftar potongan sisa (remnants)
     * yang terpisah (tanpa menggabungkan potongan terpisah), plus papan utuh tambahan bila ada.
     *
     * Seluruh perhitungan memakai satuan integer per-seribu (1 lembar = 1000) agar bebas drift float.
     *
     * @param  iterable<RawMaterialRemnant|float|int|array<string, mixed>>  $existingRemnants
     * @return array{
     *     sufficient: bool,
     *     sheets_for_consumption: int,
     *     extra_sheets: int,
     *     total_sheets_from_warehouse: int,
     *     used_from_remnants: float,
     *     before_whole: float,
     *     after_whole: float,
     *     before_opened: float,
     *     after_opened: float,
     *     remaining_pieces: list<array{id: int|null, remaining_milli: int, remaining_qty: float}>,
     *     updated_remnants: list<array{id: int, remaining_qty: float}>,
     *     deleted_remnant_ids: list<int>,
     *     new_remnant_qtys: list<float>
     * }
     */
    public function simulate(
        float $currentWholeStock,
        iterable $existingRemnants,
        float $qtyUsed,
        int $qtyProduced = 1,
        int $extraSheets = 0
    ): array {
        $wholeAvailable = (int) floor(max(0.0, round($currentWholeStock, 3)) + 0.000001);
        $fractionalWholeCarry = round(max(0.0, round($currentWholeStock, 3)) - $wholeAvailable, 3);
        $extraWhole = max(0, $extraSheets);
        $qtyMilli = (int) round(max(0.0, $qtyUsed) * 1000);

        $pieces = [];
        $beforeOpenedMilli = 0;

        foreach ($existingRemnants as $item) {
            if ($item instanceof RawMaterialRemnant) {
                $id = (int) $item->id;
                $milli = (int) round((float) $item->remaining_qty * 1000);
            } elseif (is_array($item)) {
                $id = isset($item['id']) ? (int) $item['id'] : null;
                $milli = (int) round((float) ($item['remaining_qty'] ?? 0) * 1000);
            } else {
                $id = null;
                $milli = (int) round((float) $item * 1000);
            }

            if ($milli <= 0) {
                continue;
            }

            $beforeOpenedMilli += $milli;
            $pieces[] = [
                'id' => $id,
                'initial_milli' => $milli,
                'remaining_milli' => $milli,
            ];
        }

        $this->sortPiecesBestFit($pieces);

        $sheetsForConsumption = 0;
        $usedFromExistingMilli = 0;

        foreach ($this->buildCutGroups($qtyMilli, $qtyProduced, $sheetsForConsumption) as $group) {
            $cut = $group['cut'];
            $remainingCount = $group['count'];

            if ($cut <= 0 || $remainingCount <= 0) {
                continue;
            }

            // 1. Prioritaskan potongan sisa yang sudah terbuka (best-fit ascending) tanpa menggabung sisa terpisah
            foreach ($pieces as $idx => $piece) {
                if ($piece['remaining_milli'] < $cut) {
                    continue;
                }

                $fit = min($remainingCount, intdiv($piece['remaining_milli'], $cut));
                if ($fit <= 0) {
                    continue;
                }

                $consumed = $fit * $cut;
                $pieces[$idx]['remaining_milli'] -= $consumed;
                $remainingCount -= $fit;

                if ($piece['id'] !== null || $piece['initial_milli'] > 0) {
                    // Hanya hitung pengurangan dari sisa yang memang ada sebelum panggilan (atau biarkan total akurat)
                    if ($piece['initial_milli'] > 0) {
                        $usedFromExistingMilli += $consumed;
                    }
                }

                if ($remainingCount === 0) {
                    break;
                }
            }

            // 2. Jika sisa tidak cukup, baru buka lembar utuh baru dari gudang
            if ($remainingCount > 0) {
                $perSheet = intdiv(1000, $cut);
                $newSheets = intdiv($remainingCount + $perSheet - 1, $perSheet);
                $sheetsForConsumption += $newSheets;

                $fullSheets = intdiv($remainingCount, $perSheet);
                $fullLeftover = 1000 - ($perSheet * $cut);

                if ($fullSheets > 0 && $fullLeftover > 0) {
                    for ($i = 0; $i < $fullSheets; $i++) {
                        $pieces[] = [
                            'id' => null,
                            'initial_milli' => 0,
                            'remaining_milli' => $fullLeftover,
                        ];
                    }
                }

                $tailCount = $remainingCount % $perSheet;
                if ($tailCount > 0) {
                    $tailLeftover = 1000 - ($tailCount * $cut);
                    if ($tailLeftover > 0) {
                        $pieces[] = [
                            'id' => null,
                            'initial_milli' => 0,
                            'remaining_milli' => $tailLeftover,
                        ];
                    }
                }
            }

            $this->sortPiecesBestFit($pieces);
        }

        $totalSheetsFromWarehouse = $sheetsForConsumption + $extraWhole;
        $sufficient = $totalSheetsFromWarehouse <= $wholeAvailable;
        $afterWhole = round(max(0, $wholeAvailable - $totalSheetsFromWarehouse) + $fractionalWholeCarry, 3);

        $updatedRemnants = [];
        $deletedRemnantIds = [];
        $newRemnantQtys = [];
        $remainingPieces = [];
        $afterOpenedMilli = 0;

        foreach ($pieces as $piece) {
            $remMilli = $piece['remaining_milli'];

            if ($piece['id'] !== null) {
                if ($remMilli <= 0) {
                    $deletedRemnantIds[] = $piece['id'];
                } elseif ($remMilli !== $piece['initial_milli']) {
                    $updatedRemnants[] = [
                        'id' => $piece['id'],
                        'remaining_qty' => round($remMilli / 1000, 3),
                    ];
                }
            } elseif ($remMilli > 0) {
                $newRemnantQtys[] = round($remMilli / 1000, 3);
            }

            if ($remMilli > 0) {
                $afterOpenedMilli += $remMilli;
                $remainingPieces[] = [
                    'id' => $piece['id'],
                    'remaining_milli' => $remMilli,
                    'remaining_qty' => round($remMilli / 1000, 3),
                ];
            }
        }

        return [
            'sufficient' => $sufficient,
            'sheets_for_consumption' => $sheetsForConsumption,
            'extra_sheets' => $extraWhole,
            'total_sheets_from_warehouse' => $totalSheetsFromWarehouse,
            'used_from_remnants' => round($usedFromExistingMilli / 1000, 3),
            'before_whole' => round($currentWholeStock, 3),
            'after_whole' => $afterWhole,
            'before_opened' => round($beforeOpenedMilli / 1000, 3),
            'after_opened' => round($afterOpenedMilli / 1000, 3),
            'remaining_pieces' => $remainingPieces,
            'updated_remnants' => $updatedRemnants,
            'deleted_remnant_ids' => $deletedRemnantIds,
            'new_remnant_qtys' => $newRemnantQtys,
        ];
    }

    /**
     * Terapkan hasil simulasi ke database (di dalam DB::transaction dengan lockForUpdate).
     *
     * @param  Collection<int, RawMaterialRemnant>  $lockedRemnants
     * @return array<string, mixed>
     */
    public function apply(
        RawMaterial $material,
        Collection $lockedRemnants,
        float $qtyUsed,
        int $qtyProduced,
        int $extraSheets,
        ?ProductionLogMaterial $logMaterial = null
    ): array {
        $result = $this->simulate(
            (float) $material->current_stock,
            $lockedRemnants,
            $qtyUsed,
            $qtyProduced,
            $extraSheets
        );

        if (! $result['sufficient']) {
            return $result;
        }

        if ($result['deleted_remnant_ids'] !== []) {
            RawMaterialRemnant::whereIn('id', $result['deleted_remnant_ids'])->delete();
        }

        foreach ($result['updated_remnants'] as $upd) {
            RawMaterialRemnant::where('id', $upd['id'])->update([
                'remaining_qty' => $upd['remaining_qty'],
            ]);
        }

        if ($result['new_remnant_qtys'] !== []) {
            $now = now();
            $rows = [];
            foreach ($result['new_remnant_qtys'] as $qty) {
                $rows[] = [
                    'raw_material_id' => $material->id,
                    'remaining_qty' => $qty,
                    'production_log_material_id' => $logMaterial?->id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            RawMaterialRemnant::insert($rows);
        }

        $material->update([
            'current_stock' => $result['after_whole'],
            'opened_stock' => $result['after_opened'],
        ]);

        return $result;
    }

    /**
     * Pecah pemakaian sesi menjadi potongan <= 1000 milli per unit produksi.
     *
     * @return list<array{cut: int, count: int}>
     */
    private function buildCutGroups(int $qtyMilli, int $qtyProduced, int &$directWholeSheets): array
    {
        if ($qtyMilli <= 0) {
            return [];
        }

        $groups = [];

        if ($qtyProduced <= 1) {
            $directWholeSheets += intdiv($qtyMilli, 1000);
            $tail = $qtyMilli % 1000;

            if ($tail > 0) {
                $groups[] = ['cut' => $tail, 'count' => 1];
            }

            return $groups;
        }

        $base = intdiv($qtyMilli, $qtyProduced);
        $remainder = $qtyMilli % $qtyProduced;

        if ($remainder > 0) {
            $largerCut = $base + 1;
            $directWholeSheets += $remainder * intdiv($largerCut, 1000);
            $tailLarger = $largerCut % 1000;
            if ($tailLarger > 0) {
                $groups[] = ['cut' => $tailLarger, 'count' => $remainder];
            }
        }

        $normalCount = $qtyProduced - $remainder;
        if ($normalCount > 0 && $base > 0) {
            $directWholeSheets += $normalCount * intdiv($base, 1000);
            $tailBase = $base % 1000;
            if ($tailBase > 0) {
                $groups[] = ['cut' => $tailBase, 'count' => $normalCount];
            }
        }

        return $groups;
    }

    /**
     * Urutkan kepingan sisa secara ascending agar potongan terkecil yang cukup selalu diprioritaskan.
     *
     * @param  list<array{id: int|null, initial_milli: int, remaining_milli: int}>  $pieces
     */
    private function sortPiecesBestFit(array &$pieces): void
    {
        usort(
            $pieces,
            static fn (array $a, array $b): int => $a['remaining_milli'] <=> $b['remaining_milli']
        );
    }
}
