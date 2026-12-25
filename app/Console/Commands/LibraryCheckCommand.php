<?php

namespace App\Console\Commands;

use App\Support\Security\LibraryCheck;
use Illuminate\Console\Command;

/** Sucht bekannte Sicherheitslücken in den installierten Bibliotheken (täglich im Scheduler). */
class LibraryCheckCommand extends Command
{
    protected $signature = 'easychurch:library-check';

    protected $description = 'Installierte Bibliotheken auf bekannte Sicherheitslücken prüfen';

    public function handle(): int
    {
        if (! LibraryCheck::refresh()) {
            $this->warn((string) LibraryCheck::state()['error']);

            return self::FAILURE;
        }
        $n = count(LibraryCheck::hits());
        $this->info($n === 0 ? 'Keine bekannte Lücke.' : ($n === 1 ? '1 Bibliothek mit bekannter Lücke.' : "{$n} Bibliotheken mit bekannter Lücke.").' Einzelheiten unter System → Sicherheitsprüfung.');

        return self::SUCCESS;
    }
}
