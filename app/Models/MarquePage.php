<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $user_id
 * @property string $bibliotheque
 * @property string $adresse
 * @property string|null $titre
 * @property bool $a_convertir
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['user_id', 'bibliotheque', 'adresse', 'titre', 'a_convertir'])]
class MarquePage extends Model
{
    protected $table = 'marque_pages';

    protected function casts(): array
    {
        return ['a_convertir' => 'boolean'];
    }
}
