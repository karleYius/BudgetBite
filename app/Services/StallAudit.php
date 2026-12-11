<?php

namespace App\Services;

use App\Models\FoodListing;
use App\Models\Stall;
use App\Models\User;

class StallAudit
{
    public static function enabledFor(User $actor): bool
    {
        return config('audit.enabled') && $actor->isEligibleAdministrator();
    }

    public static function listing(FoodListing $listing): array
    {
        return array_intersect_key($listing->attributesToArray(), array_flip([
            'name', 'description', 'food_category_id', 'price', 'availability_status',
            'availability_verified_at', 'image_object_key', 'is_active', 'deleted_at',
        ]));
    }

    public static function hours(Stall $stall): array
    {
        return $stall->operatingHours()->orderBy('iso_day_of_week')->orderBy('opens_at')
            ->get(['iso_day_of_week', 'opens_at', 'closes_at'])->toArray();
    }

    public static function record(
        User $actor, Stall $stall, string $type, int $id, string $action,
        ?array $before, ?array $after,
    ): void {
        if (! self::enabledFor($actor) || $before === $after) {
            return;
        }

        $stall->getConnection()->table('stall_audit_entries')->insert([
            'administrator_id' => $actor->id,
            'stall_id' => $stall->id,
            'record_type' => $type,
            'record_id' => $id,
            'action' => $action,
            'before_values' => $before === null ? null : json_encode($before, JSON_THROW_ON_ERROR),
            'after_values' => $after === null ? null : json_encode($after, JSON_THROW_ON_ERROR),
            'occurred_at' => now(),
        ]);
    }
}
