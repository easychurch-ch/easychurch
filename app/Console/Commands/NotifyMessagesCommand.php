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
        if ($n > 0) {
            $this->info("{$n} Sammelmail(s) verschickt.");
        }

        return self::SUCCESS;
    }
}
