<?php

namespace App\Modules\People\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Person: schlanker Kern; Gespeicherte Werte englisch, Anzeige über lang/de. */
class Person extends Model
{
    use HasUuids, SoftDeletes;

    public const STATUS = ['prospect', 'friend', 'member', 'former', 'contact', 'anonymized'];

    public const GENDERS = ['female', 'male', 'diverse'];

    protected $table = 'people_persons';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['birth_date' => 'date', 'joined_on' => 'date', 'left_on' => 'date', 'baptized_on' => 'date', 'died_on' => 'date', 'monthly_mailing' => 'boolean'];
    }

    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class);
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(Address::class);
    }
}
