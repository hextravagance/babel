<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int|null $user_id
 * @property string $cible_type
 * @property string $cible_id
 * @property string $motif
 * @property string $statut
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['user_id', 'cible_type', 'cible_id', 'motif', 'statut'])]
class Signalement extends Model
{
    protected $table = 'signalements';
}
