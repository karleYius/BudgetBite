<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, SoftDeletes;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'suspended_at' => 'immutable_datetime',
        ];
    }

    protected function email(): Attribute
    {
        return Attribute::make(set: fn (string $value): string => Str::lower(trim($value)));
    }

    public function canAuthenticate(): bool
    {
        return ! $this->trashed() && $this->suspended_at === null
            && in_array($this->role, ['administrator', 'vendor'], true);
    }

    public function isEligibleAdministrator(): bool
    {
        return $this->role === 'administrator' && $this->canAuthenticate();
    }

    public function sessionFingerprint(): string
    {
        return hash('sha256', $this->getKey().'|'.$this->role.'|'.$this->getRememberToken());
    }

    public function assignedStalls(): BelongsToMany
    {
        return $this->belongsToMany(Stall::class, 'stall_vendor_assignments', 'vendor_user_id', 'stall_id')
            ->withPivot('id', 'assigned_by_user_id', 'assigned_at', 'ended_by_user_id', 'ended_at')
            ->wherePivotNull('ended_at');
    }

    public function stallAssignments(): HasMany
    {
        return $this->hasMany(StallVendorAssignment::class, 'vendor_user_id');
    }

    public function grantedStallAssignments(): HasMany
    {
        return $this->hasMany(StallVendorAssignment::class, 'assigned_by_user_id');
    }

    public function endedStallAssignments(): HasMany
    {
        return $this->hasMany(StallVendorAssignment::class, 'ended_by_user_id');
    }

    public function approvedRegistrationRequest(): HasOne
    {
        return $this->hasOne(VendorRegistrationRequest::class, 'approved_vendor_user_id');
    }

    public function reviewedVendorRegistrationRequests(): HasMany
    {
        return $this->hasMany(VendorRegistrationRequest::class, 'reviewed_by_user_id');
    }

    public function stallRegistrationRequests(): HasMany
    {
        return $this->hasMany(StallRegistrationRequest::class, 'vendor_user_id');
    }

    public function reviewedStallRegistrationRequests(): HasMany
    {
        return $this->hasMany(StallRegistrationRequest::class, 'reviewed_by_user_id');
    }

    public function menuAssistanceRequests(): HasMany
    {
        return $this->hasMany(MenuAssistanceRequest::class, 'vendor_user_id');
    }

    public function handledMenuAssistanceRequests(): HasMany
    {
        return $this->hasMany(MenuAssistanceRequest::class, 'handled_by_user_id');
    }

    public function createdStallClosures(): HasMany
    {
        return $this->hasMany(StallClosure::class, 'created_by_user_id');
    }

    public function reopenedStallClosures(): HasMany
    {
        return $this->hasMany(StallClosure::class, 'reopened_by_user_id');
    }

    public function createdFoodListings(): HasMany
    {
        return $this->hasMany(FoodListing::class, 'created_by_user_id');
    }

    public function grantedFoodPriceAuthorizations(): HasMany
    {
        return $this->hasMany(FoodPriceAuthorization::class, 'vendor_user_id');
    }

    public function receivedFoodPriceAuthorizations(): HasMany
    {
        return $this->hasMany(FoodPriceAuthorization::class, 'administrator_user_id');
    }
}
