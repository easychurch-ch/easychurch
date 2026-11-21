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
        'platform_groups',
        'is_local',
        'last_login_at',
    ];

    /** Rangfolge der Stufen (community < staff < admin). */
    public const TIER_RANK = ['community' => 0, 'staff' => 1, 'admin' => 2];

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
            'platform_groups' => 'array',
            'locked_at' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }
}
