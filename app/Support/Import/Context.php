<?php

namespace App\Support\Import;

final class Context
{
    public function __construct(public readonly ?int $userId, public readonly int $runId) {}
}
