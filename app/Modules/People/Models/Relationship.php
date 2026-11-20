<?php

namespace App\Modules\People\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Relationship extends Model
{
    use HasUuids;

    protected $table = 'people_relationships';

    protected $guarded = ['id'];
}
