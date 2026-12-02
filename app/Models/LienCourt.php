<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['slug', 'user_id', 'type', 'bibliotheque', 'adresse', 'niveau', 'collection_id', 'passage', 'visites', 'expire_le', 'masque'])]
class LienCourt extends Model
{
    protected $table = 'liens_courts';

    protected function casts(): array
    {
        return ['expire_le' => 'datetime', 'masque' => 'boolean'];
    }

    /** @return BelongsTo<Collection, $this> */
    public function collection(): BelongsTo
    {
        return $this->belongsTo(Collection::class);
    }

    public function estExpire(): bool
    {
        return $this->expire_le !== null && $this->expire_le->isPast();
    }
}
