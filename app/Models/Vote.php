<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 *  Le vote (+1 ou -1) d'un membre pour une page d'ici ou d'ailleurs.
 *
 * @property int $id
 * @property int $user_id
 * @property string $bibliotheque
 * @property string $adresse
 * @property int $valeur
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['user_id', 'bibliotheque', 'adresse', 'valeur'])]
class Vote extends Model {}
