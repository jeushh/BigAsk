<?php

namespace Tests\Unit;

use App\Services\RestockingBaseline;
use PHPUnit\Framework\TestCase;

class RestockingBaselineTest extends TestCase
{
    public function test_hand_computed_baseline_and_confirmed_demand_do_not_double_count(): void
    {
        $service = new RestockingBaseline;
        $result = $service->calculate(array_fill(0, 7, 10000), true, 2, 5000, 15000, 0, 20000, 0, 25000);
        $this->assertSame(1, $result['suggested_sacks']);
        $this->assertSame(['numerator' => 140000, 'denominator' => 7], $result['gap_grams']);
        $this->assertSame(2, $service->calculate(array_fill(0, 7, 10000), true, 2, 5000, 15000, 0, 40000, 0, 25000)['suggested_sacks']);
    }

    public function test_incoming_stock_and_outside_reservations_affect_gap(): void
    {
        $s = new RestockingBaseline;
        $this->assertSame(0, $s->calculate(array_fill(0, 7, 10000), true, 2, 5000, 15000, 0, 20000, 20000, 25000)['suggested_sacks']);
        $this->assertSame(1, $s->calculate(array_fill(0, 7, 10000), true, 2, 5000, 15000, 10000, 20000, 20000, 25000)['suggested_sacks']);
    }

    public function test_incomplete_and_stockout_history_require_manual_review(): void
    {
        $s = new RestockingBaseline;
        $this->assertNull($s->calculate([1, 2], true, 2, 0, 0, 0, 0, 0, 25000)['suggested_sacks']);
        $this->assertSame('manual_review', $s->calculate(array_fill(0, 7, 10000), false, 2, 0, 0, 0, 0, 0, 25000)['status']);
    }

    public function test_zero_demand_and_fractional_average_are_handled_without_rounding_loss(): void
    {
        $s = new RestockingBaseline;
        $this->assertSame(0, $s->calculate(array_fill(0, 7, 0), true, 2, 0, 0, 0, 0, 0, 25000)['suggested_sacks']);
        $this->assertSame(1, $s->calculate([1, 0, 0, 0, 0, 0, 0], true, 0, 0, 0, 0, 0, 0, 25000)['suggested_sacks']);
    }
}
