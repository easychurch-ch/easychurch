<?php

namespace App\Modules\People\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Haushalt: trägt die gemeinsame Adresse, Anschrift „Familie Muster“. */
class Household extends Model
{
    use HasUuids, SoftDeletes;

    protected $table = 'people_households';

    protected $guarded = ['id'];

    public function members(): HasMany
    {
        return $this->hasMany(Person::class);
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(Address::class);
    }
}
