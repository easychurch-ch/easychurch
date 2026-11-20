<?php

namespace Tests\Unit;

use App\Support\CustomFields\FieldValue;
use App\Support\Import\Csv;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class FieldValueTest extends TestCase
{
    private function f(string $type, array $options = [], bool $required = false): object
    {
        return (object) ['label' => 'Feld', 'type' => $type, 'options' => $options, 'required' => $required];
    }

    public function test_kurzname_aus_bezeichnung(): void
    {
        $this->assertSame('taufe_am', FieldValue::keyFromLabel('Taufe am'));
        $this->assertSame('groesse_in_m', FieldValue::keyFromLabel('Grösse (in m)'));
        $this->assertSame('field_2_zweitname', FieldValue::keyFromLabel('2. Zweitname'));
    }

    public function test_werte_werden_normalisiert(): void
    {
        $this->assertSame('2020-03-05', FieldValue::validate($this->f('date'), '5.3.2020'));
        $this->assertSame('1234.5', FieldValue::validate($this->f('number'), "1'234,5"));
        $this->assertSame('1', FieldValue::validate($this->f('boolean'), 'ja'));
        $this->assertNull(FieldValue::validate($this->f('boolean'), ''));
        $this->assertSame('anna@example.ch', FieldValue::validate($this->f('email'), 'Anna@Example.CH'));
        $this->assertSame('["A","C"]', FieldValue::validate($this->f('multiselect', ['A', 'B', 'C']), ['C', 'A', 'A']));
    }

    public function test_ungueltige_werte(): void
    {
        foreach ([['date', '31.02.2020'], ['number', 'zwölf'], ['email', 'kein@'], ['select', 'X']] as [$type, $v]) {
            try {
                FieldValue::validate($this->f($type, ['A']), $v);
                $this->fail("{$type}: {$v} hätte abgelehnt werden müssen");
            } catch (InvalidArgumentException $e) {
                $this->assertStringStartsWith('Feld:', $e->getMessage());
            }
        }
        $this->expectException(InvalidArgumentException::class);
        FieldValue::validate($this->f('text', [], true), '  ');
    }

    public function test_entfernte_auswahl_bleibt_erlaubt_solange_unveraendert(): void
    {
        $this->assertSame('Alt', FieldValue::validate($this->f('select', ['Neu']), 'Alt', 'Alt'));
    }

    public function test_csv_mit_anfuehrungszeichen_und_zeilenumbruch(): void
    {
        $csv = "\xEF\xBB\xBFNr;Name;Notiz\r\n1;\"Muster; Anna\";\"Zeile 1\nZeile 2\"\r\n2;Meier;\"Sagt \"\"Hallo\"\"\"\r\n";
        $r = Csv::records($csv);
        $this->assertSame(['Nr', 'Name', 'Notiz'], $r['header']);
        $this->assertCount(2, $r['records']);
        $this->assertSame('Muster; Anna', $r['records'][0]['Name']);
        $this->assertSame("Zeile 1\nZeile 2", $r['records'][0]['Notiz']);
        $this->assertSame('Sagt "Hallo"', $r['records'][1]['Notiz']);
        $this->assertSame(',', Csv::guessDelimiter("a,b,c\n1,2,3"));
    }
}
