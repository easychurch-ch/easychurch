<?php

namespace App\Console\Commands;

use App\Support\PrivateChat;
use Illuminate\Console\Command;

/** Sammelmails für neue private Nachrichten verschicken (jede Minute im Scheduler; der Abstand je Person steht im Profil). */
class NotifyMessagesCommand extends Command
{
    protected $signature = 'easychurch:notify-messages';

    protected $description = 'Sammelmails für neue private Nachrichten verschicken';

    public function handle(): int
    {
        $n = PrivateChat::sendDigests();
        $this->info($n === 0 ? 'Keine E-Mail fällig.' : ($n === 1 ? '1 Sammelmail verschickt.' : "{$n} Sammelmails verschickt."));

        return self::SUCCESS;
    }
}
