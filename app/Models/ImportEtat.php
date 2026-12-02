<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $user_id
 * @property CarbonImmutable|null $derniere_tentative_le
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['user_id', 'derniere_tentative_le'])]
class ImportEtat extends Model
{
    protected $table = 'imports';

    protected function casts(): array
    {
        return ['derniere_tentative_le' => 'datetime'];
    }
}
