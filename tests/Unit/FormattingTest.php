<?php

namespace Tests\Unit;

use App\Exports\ReportExport;
use App\Services\ReportService;
use App\Services\ShippingService;
use PHPUnit\Framework\TestCase;

/** Small functions on their own: no database, no browser, runs in seconds. */
class FormattingTest extends TestCase
{
    public function test_rupiah_uses_dots_for_thousands(): void
    {
        $this->assertSame('Rp 1.250.000', rupiah(1250000));
        $this->assertSame('Rp 0', rupiah(null));
    }

    public function test_search_wildcards_are_escaped(): void
    {
        $this->assertSame('50\\% \\_a', escape_like('  50% _a  '));
        $this->assertSame(100, mb_strlen(escape_like(str_repeat('x', 300))));
    }

    public function test_courier_estimate_is_readable(): void
    {
        $this->assertSame('2-3 days', ShippingService::formatEstimate('2-3 hari'));
        $this->assertSame('1 day', ShippingService::formatEstimate('1'));
        $this->assertNull(ShippingService::formatEstimate(''));
    }

    public function test_courier_name_is_not_repeated_in_the_service_label(): void
    {
        $this->assertSame('JNE Reguler', ShippingService::formatServiceLabel('jne', 'REG'));
    }

    public function test_spreadsheet_formulas_are_neutralized(): void
    {
        $this->assertSame("'=1+1", ReportExport::neutralize('=1+1'));
        $this->assertSame('Rose', ReportExport::neutralize('Rose'));
    }

    public function test_cash_difference_is_described(): void
    {
        $this->assertSame('Exact', ReportService::format('difference', 0));
        $this->assertSame('Short by Rp 5.000', ReportService::format('difference', -5000));
        $this->assertSame('Over by Rp 5.000', ReportService::format('difference', 5000));
    }
}
