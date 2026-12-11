<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['name', 'description', 'image_object_key'])]
class FoodListing extends Model
{
    use SoftDeletes;

    protected $dateFormat = 'Y-m-d H:i:sP';

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'is_active' => 'boolean',
            'availability_verified_at' => 'immutable_datetime',
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'duplicate_confirmed_at' => 'immutable_datetime',
        ];
    }

    public function stall(): BelongsTo
    {
        return $this->belongsTo(Stall::class)->withTrashed();
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(FoodCategory::class, 'food_category_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id')->withTrashed();
    }

    public function sourceListing(): BelongsTo
    {
        return $this->belongsTo(FoodListing::class, 'source_listing_id')->withTrashed();
    }

    public function copiedListings(): HasMany
    {
        return $this->hasMany(FoodListing::class, 'source_listing_id');
    }

    public function mealTimes(): HasMany
    {
        return $this->hasMany(FoodListingMealTime::class);
    }

    public function priceAuthorizations(): HasMany
    {
        return $this->hasMany(FoodPriceAuthorization::class);
    }
}
