<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'username',
        'oidc_sub',
        'name',
        'email',
        'password',
        'tier',
        'level',
        'platform_groups',
        'is_local',
        'last_login_at',
    ];

    /** Rangfolge der Stufen (community < staff < admin). */
    public const TIER_RANK = ['community' => 0, 'staff' => 1, 'admin' => 2];

    /**
     * Freischaltstufen (aufsteigend, Rechte werden nach rechts vererbt). Kommen aus dem Personendatensatz, sobald das Sekretariat Person und Konto verknüpft hat.
     * Die Gemeindeleitung steht vor den Angestellten: Sie sieht alles, ändert aber nur, was Mitarbeiter ändern; Angestellte haben alles.
     */
    public const LEVELS = ['visitor', 'member', 'staff', 'leader', 'leadership', 'employee'];

    /** Besucher: frisch registriert, nicht (oder noch nicht mit Stufe) als Person verknüpft – nur öffentlicher Kalender und Raumreservierung. */
    public function isVisitor(): bool
    {
        return $this->tier !== 'admin' && ($this->level ?? 'visitor') === 'visitor';
    }

    /** Still angelegtes Konto, mit dem sich noch niemand anmelden kann (kein Passwort, kein SSO): zählt nicht als Login. */
    public function isUnused(): bool
    {
        return (bool) $this->auto_created && ! $this->password && ! $this->oidc_sub;
    }

    public function hasLevel(string $min): bool
    {
        return $this->tier === 'admin' || (array_search($this->level ?? 'visitor', self::LEVELS, true) !== false && array_search($this->level ?? 'visitor', self::LEVELS, true) >= array_search($min, self::LEVELS, true));
    }

    public function hasTier(string $min): bool
    {
        return (self::TIER_RANK[$this->tier] ?? -1) >= (self::TIER_RANK[$min] ?? PHP_INT_MAX);
    }

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_local' => 'boolean',
            'admin_manual' => 'boolean',
            'nda_accepted_at' => 'datetime',
            'platform_groups' => 'array',
            'locked_at' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }
}
