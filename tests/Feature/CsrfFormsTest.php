<?php

namespace Tests\Feature;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/** Jedes POST-Formular in den Ansichten braucht ein CSRF-Token (sonst «419 Page Expired»). Die Tests umgehen die Prüfung, deshalb prüfen wir die Vorlagen direkt. */
class CsrfFormsTest extends TestCase
{
    public function test_alle_post_formulare_haben_ein_csrf_token(): void
    {
        $missing = [];
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('views')));
        foreach ($it as $f) {
            if (! str_ends_with($f->getFilename(), '.blade.php')) {
                continue;
            }
            $s = file_get_contents($f->getPathname());
            preg_match_all('~<form\b[^>]*>.*?</form>~s', $s, $m, PREG_OFFSET_CAPTURE);
            foreach ($m[0] as [$form, $off]) {
                if (preg_match('~method=["\']post["\']~i', $form) && ! str_contains($form, '@csrf') && ! str_contains($form, 'csrf_field') && ! str_contains($form, '_token')) {
                    $missing[] = $f->getFilename().':'.(substr_count(substr($s, 0, $off), "\n") + 1);
                }
            }
        }
        $this->assertSame([], $missing, 'POST-Formulare ohne @csrf');
    }
}
