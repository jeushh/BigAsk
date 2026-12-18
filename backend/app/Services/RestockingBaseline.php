<?php

namespace App\Services;

/**
 * Pure baseline calculator. Callers must verify seven complete local sales days.
 * All quantities are grams; all arithmetic stays integer until display.
 */
final class RestockingBaseline
{
    public function calculate(array $dailySales, bool $reliable, int $leadDays, int $safetyGrams, int $physicalGrams, int $reservedOutsideGrams, int $confirmedDueGrams, int $incomingGrams, int $sackGrams): array
    {
        if (count($dailySales) !== 7 || ! $reliable) {
            return ['status' => 'manual_review', 'suggested_sacks' => null, 'reason' => 'Seven complete, reliable days without stockout distortion are required.'];
        }
        foreach ($dailySales as $sales) {
            if (! is_int($sales) || $sales < 0 || $sales > 1000000000) {
                throw new \InvalidArgumentException('Daily sales must be integer grams between 0 and 1,000,000,000.');
            }
        }
        if ($leadDays < 0 || $leadDays > 365 || min($safetyGrams, $physicalGrams, $reservedOutsideGrams, $confirmedDueGrams, $incomingGrams) < 0 || max($safetyGrams, $physicalGrams, $reservedOutsideGrams, $confirmedDueGrams, $incomingGrams) > 1000000000000 || $sackGrams < 1 || $sackGrams > 1000000000 || $reservedOutsideGrams > $physicalGrams) {
            throw new \InvalidArgumentException('Invalid restocking inputs.');
        }
        $horizon = $leadDays + 1;
        $salesTotal = array_sum($dailySales);
        // Work in seventh-grams to avoid truncating daily average before sack rounding.
        $demandNumerator = max($salesTotal * $horizon, $confirmedDueGrams * 7);
        $usable = $physicalGrams - $reservedOutsideGrams + $incomingGrams;
        $gapNumerator = max(0, $demandNumerator + ($safetyGrams - $usable) * 7);
        $denominator = $sackGrams * 7;

        return [
            'status' => 'owner_review', 'suggested_sacks' => intdiv($gapNumerator + $denominator - 1, $denominator),
            'inputs' => ['daily_sales_grams' => $dailySales, 'horizon_days' => $horizon, 'safety_grams' => $safetyGrams, 'physical_grams' => $physicalGrams, 'reserved_outside_grams' => $reservedOutsideGrams, 'confirmed_due_grams' => $confirmedDueGrams, 'incoming_grams' => $incomingGrams, 'sack_grams' => $sackGrams],
            'daily_demand' => ['numerator' => $salesTotal, 'denominator' => 7],
            'gap_grams' => ['numerator' => $gapNumerator, 'denominator' => 7],
            'assumption' => 'Confirmed demand replaces baseline up to its amount; owner review is required.',
        ];
    }
}
