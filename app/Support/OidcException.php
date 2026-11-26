<?php

namespace App\Support;

use RuntimeException;

/** Fehler beim Austausch mit dem SSO-Anbieter: Die Meldung ist für Benutzer, `detail` (Status, Fehlercode des Anbieters) nur fürs Protokoll. */
class OidcException extends RuntimeException
{
    public function __construct(string $message, public readonly string $detail = '')
    {
        parent::__construct($message);
    }
}
