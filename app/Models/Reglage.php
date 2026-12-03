<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Un réglage de la bibliothèque changé depuis le back-office.
 *
 * @property int $id
 * @property string $cle
 * @property mixed $valeur
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['cle', 'valeur'])]
class Reglage extends Model
{
    protected $table = 'reglages';

    protected function casts(): array
    {
        return ['valeur' => 'json'];
    }
}
