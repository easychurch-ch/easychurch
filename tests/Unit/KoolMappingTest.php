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

    public function test_datum_in_verschiedenen_schreibweisen(): void
    {
        foreach (['2002-06-30', '2002-6-30', '2002/06/30', '2002.06.30', '20020630', '2002-06-30 00:00:00', '2002-06-30T10:00',
            '30.06.2002', '30.6.2002', '30.6.02', '30. 06. 2002', '30/06/2002', '30-06-2002'] as $v) {
            $this->assertSame(['2002-06-30', null], K::parseDate($v), $v);
        }
    }

    public function test_vertauschter_tag_und_monat_wird_korrigiert_und_gemeldet(): void
    {
        [$d, $note] = K::parseDate('2002-30-06');
        $this->assertSame('2002-06-30', $d);
        $this->assertNotNull($note);
        $this->assertSame('2002-06-30', K::parseDate('06.30.2002')[0]);
        $this->assertSame('2002-06-05', K::parseDate('2002-06-05')[0]);   // eindeutig nicht vertauscht: bleibt
    }

    public function test_ungueltige_daten_werden_leer(): void
    {
        foreach (['2002-02-31', '31.02.2002', '2002-13-13', '1980-00-00', '2002', '06.2002', 'im Kindesalter', '0202-06-30', '99.99.9999'] as $v) {
            $this->assertNull(K::parseDate($v)[0], $v);
        }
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
