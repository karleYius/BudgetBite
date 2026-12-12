<?php

namespace App\Http\Controllers;

use App\Models\FoodCategory;
use App\Models\FoodListing;
use App\Models\Stall;
use App\Models\User;
use App\Services\FoodImages;
use App\Services\StaffStall;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class StaffListingController extends Controller
{
    public function __construct(private StaffStall $staff, private FoodImages $images) {}

    public function store(Request $request, Stall $stall): RedirectResponse
    {
        return $this->save($request, $stall);
    }

    public function update(Request $request, Stall $stall, int $listing): RedirectResponse
    {
        return $this->save($request, $stall, $listing);
    }

    private function save(Request $request, Stall $stall, ?int $listingId = null): RedirectResponse
    {
        Gate::authorize('manageListings', $stall);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:4000'],
            'food_category_id' => ['required', 'integer'],
            'price' => ['required', 'regex:/^\d{1,8}(?:\.\d{1,2})?$/D', 'numeric', 'gt:0'],
            'availability_status' => ['required', Rule::in(['available', 'out_of_stock'])],
            'image' => ['nullable', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'image', 'max:5120', 'dimensions:max_width=4096,max_height=4096'],
            'remove_image' => ['sometimes', 'boolean'],
            'starts_on' => [$listingId ? 'prohibited' : 'nullable', 'required_with:ends_on', 'date_format:Y-m-d'],
            'ends_on' => [$listingId ? 'prohibited' : 'nullable', 'required_with:starts_on', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'source_listing_id' => [$listingId ? 'prohibited' : 'nullable', 'integer'],
            'confirm_duplicate' => ['sometimes', 'boolean'],
        ]);
        $imageKey = $request->hasFile('image') ? $this->images->store($request->file('image'), $stall->id) : null;

        try {
            $oldKey = $this->staff->write($request->user(), $stall, function (User $actor, Stall $stall) use ($data, $listingId, $imageKey) {
                $listing = $listingId ? $this->editable($stall, $listingId) : $stall->foodListings()->make();
                $category = FoodCategory::query()->where('is_active', true)->whereIn('slug', ['meals', 'snacks', 'drinks'])
                    ->find($data['food_category_id']);
                if (! $category) {
                    throw ValidationException::withMessages(['food_category_id' => 'Choose Meals, Snacks, or Drinks.']);
                }

                $now = now();
                $price = $this->decimal($data['price']);

                if (! $listing->exists) {
                    $listing->creator()->associate($actor);
                    $listing->listing_type = 'permanent';
                    if (isset($data['starts_on'], $data['ends_on'])) {
                        $listing->listing_type = 'temporary';
                        $listing->starts_at = Carbon::parse($data['starts_on'], 'Asia/Manila')->startOfDay()->utc();
                        $listing->ends_at = Carbon::parse($data['ends_on'], 'Asia/Manila')->startOfDay()->addDay()->utc();
                        $listing->category_name_snapshot = $category->name;
                        $listing->stall_name_snapshot = $stall->name;
                        if ($listing->ends_at <= $now) {
                            throw ValidationException::withMessages(['ends_on' => 'The final publication day must be today or later.']);
                        }
                    }

                    if (isset($data['source_listing_id'])) {
                        if ($listing->listing_type !== 'temporary') {
                            throw ValidationException::withMessages(['starts_on' => 'Choose a publication period for a copied listing.']);
                        }
                        $source = $stall->foodListings()->withTrashed()->find($data['source_listing_id']);
                        if (! $source || ($source->listing_type === 'temporary' && $source->ends_at > $now)) {
                            throw ValidationException::withMessages(['source_listing_id' => 'Choose a permanent listing or an expired publication from this stall.']);
                        }
                        $listing->sourceListing()->associate($source);
                    }
                }

                if ($listing->listing_type === 'temporary' && (! $listing->exists || $data['name'] !== $listing->name)) {
                    $ancestor = $listing->sourceListing;
                    $visited = [];
                    while ($ancestor && $ancestor->listing_type === 'temporary' && ! isset($visited[$ancestor->id])) {
                        $visited[$ancestor->id] = true;
                        $ancestor = $ancestor->sourceListing;
                    }
                    $overlaps = $stall->foodListings()->where('is_active', true)
                        ->when($listing->exists, fn ($query) => $query->whereKeyNot($listing->id))
                        ->when($ancestor?->stall_id === $stall->id, fn ($query) => $query->whereKeyNot($ancestor->id))
                        ->whereRaw('lower(trim(name)) = lower(trim(?))', [$data['name']])
                        ->where(fn ($query) => $query->where('listing_type', 'permanent')->orWhere(fn ($query) => $query
                            ->where('starts_at', '<', $listing->ends_at)->where('ends_at', '>', $listing->starts_at)))
                        ->exists();
                    if ($overlaps && empty($data['confirm_duplicate'])) {
                        throw ValidationException::withMessages(['confirm_duplicate' => 'Another listing with this name overlaps this publication. Confirm that you want to publish both listings.']);
                    }
                    $listing->duplicate_confirmed_at = $overlaps ? $now : null;
                }

                $oldKey = $listing->image_object_key;
                $listing->fill([
                    'name' => $data['name'],
                    'description' => $data['description'] ?? null,
                    'image_object_key' => $imageKey ?? (empty($data['remove_image']) ? $oldKey : null),
                ]);
                $listing->category()->associate($category);
                $listing->price = $price;
                $listing->availability_status = $data['availability_status'];
                if ($listing->isDirty('availability_status')) {
                    $listing->availability_verified_at = $now;
                }
                $listing->save();

                return $oldKey !== $listing->image_object_key ? $oldKey : null;
            }, 'manageListings');
        } catch (Throwable $error) {
            $this->images->removeUnused($imageKey, $stall->id);
            throw $error;
        }
        $this->images->removeUnused($oldKey, $stall->id);

        return back()->with('staff_feedback', 'Listing saved.');
    }

    public function availability(Request $request, Stall $stall, int $listing): RedirectResponse
    {
        Gate::authorize('manageListings', $stall);
        $data = $request->validate(['availability_status' => ['required', Rule::in(['available', 'out_of_stock'])]]);
        $this->staff->write($request->user(), $stall, function (User $actor, Stall $stall) use ($data, $listing) {
            $record = $this->editable($stall, $listing);
            $record->availability_status = $data['availability_status'];
            $record->availability_verified_at = now();
            $record->save();
        }, 'manageListings');

        return back()->with('staff_feedback', 'Availability confirmed.');
    }

    public function archive(Request $request, Stall $stall, int $listing): RedirectResponse
    {
        $this->staff->write($request->user(), $stall, function (User $actor, Stall $stall) use ($listing) {
            $record = $this->editable($stall, $listing);
            if ($record->listing_type === 'temporary') {
                $record->is_active = false;
                $record->save();
            } else {
                $record->delete();
            }
        }, 'manageListings');

        return back()->with('staff_feedback', 'Listing archived.');
    }

    private function editable(Stall $stall, int $listing): FoodListing
    {
        $record = $stall->foodListings()->lockForUpdate()->findOrFail($listing);
        abort_unless($record->is_active && ($record->ends_at === null || now() < $record->ends_at), 409, 'This listing is archived.');

        return $record;
    }

    private function decimal(string|int|float $price): string
    {
        return number_format((float) $price, 2, '.', '');
    }
}
