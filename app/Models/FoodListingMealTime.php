<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;

#[Fillable(['meal_time'])]
class FoodListingMealTime extends Pivot
{
    protected $table = 'food_listing_meal_times';

    protected $foreignKey = 'food_listing_id';

    protected $relatedKey = 'meal_time';

    public $timestamps = false;

    public function foodListing(): BelongsTo
    {
        return $this->belongsTo(FoodListing::class)->withTrashed();
    }
}
