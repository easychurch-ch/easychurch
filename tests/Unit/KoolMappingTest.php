<?php

namespace Tests\Unit;

use App\Modules\Kool\KoolPeopleMigration as K;
use PHPUnit\Framework\TestCase;

class KoolMappingTest extends TestCase
{
    public function test_leere_kool_werte_werden_leer(): void
    {
        $this->assertSame('', K::clean('-'));
        $this->assertSame('', K::clean('0000-00-00 00:00:00'));
        $this->assertSame('', K::clean(null));
        $this->assertSame('Bern', K::clean('  Bern '));
    }

    public function test_datum_nur_wenn_vollstaendig(): void
    {
        $this->assertSame('1980-05-17', K::isoDate('1980-05-17 00:00:00'));
        $this->assertNull(K::isoDate('1980-00-00'));
        $this->assertNull(K::isoDate('0000-00-00'));
    }

    public function test_laendernamen_werden_iso_codes(): void
    {
        $this->assertSame('CH', K::country('Schweiz'));
        $this->assertSame('AT', K::country('Österreich'));
        $this->assertSame('FR', K::country('fr'));
        $this->assertNull(K::country('Atlantis'));
        $this->assertNull(K::country(''));
    }
}
