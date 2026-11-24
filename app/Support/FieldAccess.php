<?php

namespace App\Support;

use App\Models\User;

/**
 * Feldrechte pro Freischaltstufe (Matrix unter Rollen & Rechte). Sehen/Ändern eines Feldes ist ein Eintrag der Stufe
 * (`field.<entity>.<feld>.read|write`); Ändern schliesst Sehen ein. Administratoren dürfen alles.
 * Sensible Felder bleiben zusätzlich über das bisherige Recht freigegeben (Permissions::can → legacy).
 */
class FieldAccess
{
    public static function key(string $entity, string $field, string $mode = 'read'): string
    {
        return "field.{$entity}.{$field}.{$mode}";
    }

    /** @return array<string, array{label: string, sensitive?: bool}> */
    public static function fields(string $entity): array
    {
        return config('field_access')[$entity]['fields'] ?? [];
    }

    public static function read(string $entity, string $field, ?User $user = null): bool
    {
        $user ??= auth()->user();

        return Permissions::can($user, self::key($entity, $field, 'read')) || Permissions::can($user, self::key($entity, $field, 'write'));
    }

    public static function write(string $entity, string $field, ?User $user = null): bool
    {
        return Permissions::can($user ?? auth()->user(), self::key($entity, $field, 'write'));
    }

    /** Bisherige Freigabe sensibler Felder über ein Recht: erlaubt Sehen und Ändern. */
    public static function legacy(?User $user, string $key): bool
    {
        if (! preg_match('/^field\.([a-z]+\.[a-z]+)\.([a-z_]+)\.(read|write)$/', $key, $m)) {
            return false;
        }
        $def = config('field_access')[$m[1]] ?? null;
        if (! $def || ! (($def['fields'][$m[2]]['sensitive'] ?? false))) {
            return false;
        }

        return Permissions::can($user, $def['sensitive_right']);
    }
}
