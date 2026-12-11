<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['iso_day_of_week', 'opens_at', 'closes_at'])]
class StallOperatingHour extends Model
{
    protected $dateFormat = 'Y-m-d H:i:sP';

    protected function casts(): array
    {
        return [
            'iso_day_of_week' => 'integer',
        ];
    }

    public function stall(): BelongsTo
    {
        return $this->belongsTo(Stall::class)->withTrashed();
    }
}
