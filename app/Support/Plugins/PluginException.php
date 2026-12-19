<?php

namespace App\Support\Plugins;

use RuntimeException;

/** Fehler beim Laden, Installieren oder Aufrufen eines Plugins. Die Meldung ist für die Systemadministration gedacht (Deutsch, ohne Geheimnisse). */
class PluginException extends RuntimeException {}
