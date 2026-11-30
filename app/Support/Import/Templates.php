<?php

namespace App\Support\Import;

use App\Support\CustomFields\CustomFields;

/**
 * Leere CSV-Vorlagen je Importziel (nur Kopfzeile = Satzformat) und ein Readme.txt, das die Spalten erklärt.
 * Die Spaltennamen entsprechen den Feldschlüsseln, so schlägt der Assistent die Zuordnung selbst vor.
 */
final class Templates
{
    /** Dateiname ohne Endung, z. B. people.person → person. */
    public static function slug(Target $t): string
    {
        return str_replace('.', '-', substr($t->entity(), strpos($t->entity(), '.') + 1));
    }

    /** @return list<string> Spaltennamen: id, Felder, Zusatzfelder (cf.<schlüssel>) */
    public static function columns(Target $t): array
    {
        $cols = ['id'];
        foreach ($t->fields() as $f) {
            $cols[] = $f['key'];
        }
        if ($t->customFields()) {
            foreach (CustomFields::fields($t->customFields()) as $f) {
                $cols[] = 'cf.'.$f->key;
            }
        }

        return $cols;
    }

    /** Leere CSV: UTF-8 mit BOM (Excel), Semikolon, nur die Kopfzeile. */
    public static function csv(Target $t): string
    {
        return "\xEF\xBB\xBF".implode(';', self::columns($t))."\r\n";
    }

    /** @param  list<Target>  $targets */
    public static function readme(array $targets): string
    {
        $o = [];
        $o[] = 'Import-Vorlagen – so füllst du die CSV-Dateien aus';
        $o[] = str_repeat('=', 52);
        $o[] = '';
        $o[] = 'Jede Datei enthält nur die Kopfzeile (die Spaltennamen). Trage ab der zweiten Zeile pro Datensatz eine Zeile ein.';
        $o[] = 'Die Dateien lassen sich in Excel oder LibreOffice öffnen; speichere sie wieder als «CSV UTF-8» (Trennzeichen Semikolon, Komma oder Tabulator).';
        $o[] = 'Ändere die Spaltennamen in der Kopfzeile nicht, dann ordnet der Assistent «Neue Datei zuordnen» die Spalten automatisch zu.';
        $o[] = 'Spalten, die du nicht brauchst, kannst du leer lassen oder löschen. Leere Zellen ändern bestehende Daten nicht.';
        $o[] = '';
        $o[] = 'Reihenfolge beim Import';
        $o[] = '-----------------------';
        $o[] = 'Zuerst Haushalte, dann Personen, danach Kontakte, Adressen und Beziehungen. Verweise (Spalten «household», «person», «related»)';
        $o[] = 'zeigen auf die Spalte «id» der jeweiligen anderen Datei.';
        $o[] = '';
        $o[] = 'Spalte «id»';
        $o[] = '-----------';
        $o[] = 'Eine eigene, eindeutige Nummer oder ein Kürzel pro Zeile (z. B. 1, 2, 3 oder H-017). Sie muss in der Datei nur einmal vorkommen.';
        $o[] = 'Wer später dieselbe Datei nochmals importiert, aktualisiert damit die bereits importierten Datensätze statt Doppelte anzulegen.';
        $o[] = 'Im Assistenten wählst du «id» als «Fremd-ID».';
        $o[] = '';
        $o[] = 'Werte eintragen';
        $o[] = '---------------';
        $o[] = 'Text:    einfach hineinschreiben. Enthält der Text ein Semikolon oder einen Zeilenumbruch, setzt Excel ihn automatisch in Anführungszeichen.';
        $o[] = 'Datum:   TT.MM.JJJJ (z. B. 14.03.1985) oder JJJJ-MM-TT (1985-03-14). Ungültige Daten wie 31.02.1985 werden beim Prüfen gemeldet.';
        $o[] = 'Ja/Nein: ja, nein, 1, 0, true, false, x (x = ja). Gross-/Kleinschreibung spielt keine Rolle; leer = nicht ändern.';
        $o[] = 'Zahl:    Punkt oder Komma als Dezimaltrennzeichen, keine Tausendertrennzeichen.';
        $o[] = 'Auswahl: genau einen der aufgeführten Werte (englisch, klein geschrieben) eintragen, z. B. «female» oder «married».';
        $o[] = 'Verweis: die «id» des Datensatzes in der anderen Datei (z. B. die id des Haushalts).';
        $o[] = 'Zusatzfelder: Spalten «cf.<schlüssel>» entsprechen den Zusatzfeldern aus Systemadministration → Felder.';
        $o[] = '';

        foreach ($targets as $t) {
            $o[] = __($t->label()).'  ('.self::slug($t).'.csv)';
            $o[] = str_repeat('-', 52);
            $o[] = 'id – eigene eindeutige Nummer (siehe oben), empfohlen';
            foreach ($t->fields() as $f) {
                $o[] = $f['key'].' – '.__($f['label']).'; '.self::typeText($f).(($f['required'] ?? false) ? '; Pflicht' : '');
            }
            if ($t->customFields()) {
                foreach (CustomFields::fields($t->customFields()) as $f) {
                    $o[] = 'cf.'.$f->key.' – '.$f->label.' (Zusatzfeld)';
                }
            }
            $o[] = '';
        }

        return "\xEF\xBB\xBF".str_replace("\n", "\r\n", implode("\n", $o));
    }

    private static function typeText(array $f): string
    {
        return match ($f['type']) {
            'date' => 'Datum (TT.MM.JJJJ oder JJJJ-MM-TT)',
            'boolean' => 'Ja/Nein (ja, nein, 1, 0, x)',
            'number' => 'Zahl',
            'select' => 'Auswahl: '.implode(', ', $f['options'] ?? []),
            'ref' => 'Verweis auf die id in «'.self::slugOf($f['ref']).'.csv»',
            default => 'Text',
        };
    }

    private static function slugOf(string $entity): string
    {
        return str_replace('.', '-', substr($entity, strpos($entity, '.') + 1));
    }

    /** ZIP mit allen Vorlagen und dem Readme; null, wenn die ZIP-Erweiterung fehlt. @param  list<Target>  $targets */
    public static function zip(array $targets): ?string
    {
        if (! class_exists(\ZipArchive::class)) {
            return null;
        }
        $path = tempnam(sys_get_temp_dir(), 'tpl');
        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::OVERWRITE);
        foreach ($targets as $t) {
            $zip->addFromString(self::slug($t).'.csv', self::csv($t));
        }
        $zip->addFromString('Readme.txt', self::readme($targets));
        $zip->close();
        $bytes = (string) file_get_contents($path);
        @unlink($path);

        return $bytes;
    }
}
