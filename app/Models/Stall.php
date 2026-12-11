<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['name', 'location'])]
class Stall extends Model
{
    use SoftDeletes;

    protected $dateFormat = 'Y-m-d H:i:sP';

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function registrationRequest(): HasOne
    {
        return $this->hasOne(StallRegistrationRequest::class, 'approved_stall_id');
    }

    public function vendorAssignments(): HasMany
    {
        return $this->hasMany(StallVendorAssignment::class);
    }

    public function currentVendorAssignment(): HasOne
    {
        return $this->hasOne(StallVendorAssignment::class)->whereNull('ended_at')->orderBy('id');
    }

    public function vendors(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'stall_vendor_assignments', 'stall_id', 'vendor_user_id')
            ->withPivot('id', 'assigned_by_user_id', 'assigned_at', 'ended_by_user_id', 'ended_at')
            ->wherePivotNull('ended_at');
    }

    public function operatingHours(): HasMany
    {
        return $this->hasMany(StallOperatingHour::class);
    }

    public function closures(): HasMany
    {
        return $this->hasMany(StallClosure::class);
    }

    public function foodListings(): HasMany
    {
        return $this->hasMany(FoodListing::class);
    }

    public function menuAssistanceRequests(): HasMany
    {
        return $this->hasMany(MenuAssistanceRequest::class);
    }
}
