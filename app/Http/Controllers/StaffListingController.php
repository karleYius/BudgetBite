<?php

namespace App\Http\Controllers;

use App\Models\FoodCategory;
use App\Models\FoodListing;
use App\Models\FoodPriceAuthorization;
use App\Models\Stall;
use App\Models\User;
use App\Services\FoodImages;
use App\Services\StaffStall;
use App\Services\StallAudit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class StaffListingController extends Controller
{
    public function __construct(private StaffStall $staff, private FoodImages $images) {}

    public function store(Request $request, Stall $stall): RedirectResponse
    {
        abort_unless($request->user()->role === 'vendor', 403);

        return $this->save($request, $stall);
    }

    public function update(Request $request, Stall $stall, int $listing): RedirectResponse
    {
        return $this->save($request, $stall, $listing);
    }

    private function save(Request $request, Stall $stall, ?int $listingId = null): RedirectResponse
    {
        abort_unless($request->user()->can('update', $stall), 403);
        abort_if($request->user()->role === 'vendor' && ! $stall->is_active, 403);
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
                $audit = StallAudit::enabledFor($actor);
                $before = $audit ? StallAudit::listing($listing) : null;
                $category = FoodCategory::query()->where('is_active', true)->whereIn('slug', ['meals', 'snacks', 'drinks'])
                    ->find($data['food_category_id']);
                if (! $category) {
                    throw ValidationException::withMessages(['food_category_id' => 'Choose Meals, Snacks, or Drinks.']);
                }

                $now = now();
                $price = $this->decimal($data['price']);
                $grant = null;
                if ($listing->exists && $listing->price !== $price && $actor->isEligibleAdministrator()) {
                    $vendor = $stall->currentVendorAssignment()->first()?->vendor()->lockForUpdate()->first();
                    $now = now();
                    $grant = $listing->priceAuthorizations()
                        ->where('administrator_user_id', $actor->id)->where('vendor_user_id', $vendor?->id)
                        ->where('expected_price', $listing->price)->where('authorized_price', $price)
                        ->whereNull('used_at')->whereNull('revoked_at')->where('expires_at', '>', $now)
                        ->orderByDesc('id')->lockForUpdate()->first();
                    if (! $stall->is_active || ! $vendor?->canAuthenticate() || $vendor->role !== 'vendor' || ! $grant) {
                        throw ValidationException::withMessages(['price' => 'Ask the assigned vendor to authorize this exact price first.']);
                    }
                }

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
                    if ($overlaps && (empty($data['confirm_duplicate']) || $actor->role !== 'vendor')) {
                        throw ValidationException::withMessages(['confirm_duplicate' => 'Another listing with this name overlaps this publication. Ask the vendor to confirm the duplicate.']);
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
                $priceChanged = $listing->exists && $listing->isDirty('price');
                $listing->save();
                if ($grant) {
                    $grant->used_at = $now;
                    $grant->save();
                }
                if ($priceChanged) {
                    $this->revokeGrants($listing, $now);
                }

                if ($audit) {
                    $after = StallAudit::listing($listing);
                    if ($grant) {
                        $after['price_authorization_id'] = $grant->id;
                    }
                    StallAudit::record($actor, $stall, 'food_listing', $listing->id, 'Listing edited', $before, $after);
                }

                return $oldKey !== $listing->image_object_key ? $oldKey : null;
            });
        } catch (Throwable $error) {
            $this->images->removeUnused($imageKey, $stall->id);
            throw $error;
        }
        $this->images->removeUnused($oldKey, $stall->id);

        return back()->with('staff_feedback', 'Listing saved.');
    }

    public function availability(Request $request, Stall $stall, int $listing): RedirectResponse
    {
        $data = $request->validate(['availability_status' => ['required', Rule::in(['available', 'out_of_stock'])]]);
        $this->staff->write($request->user(), $stall, function (User $actor, Stall $stall) use ($data, $listing) {
            $record = $this->editable($stall, $listing);
            $fields = ['availability_status', 'availability_verified_at'];
            $before = $record->only($fields);
            $record->availability_status = $data['availability_status'];
            $record->availability_verified_at = now();
            $record->save();
            StallAudit::record($actor, $stall, 'food_listing', $record->id, 'Availability updated', $before, $record->only($fields));
        });

        return back()->with('staff_feedback', 'Availability confirmed.');
    }

    public function archive(Request $request, Stall $stall, int $listing): RedirectResponse
    {
        $this->staff->write($request->user(), $stall, function (User $actor, Stall $stall) use ($listing) {
            $record = $this->editable($stall, $listing);
            $before = StallAudit::listing($record);
            $this->revokeGrants($record, now());
            if ($record->listing_type === 'temporary') {
                $record->is_active = false;
                $record->save();
            } else {
                $record->delete();
            }
            StallAudit::record($actor, $stall, 'food_listing', $record->id, 'Listing archived', $before, StallAudit::listing($record));
        });

        return back()->with('staff_feedback', 'Listing archived.');
    }

    public function authorizePrice(Request $request, Stall $stall, int $listing): RedirectResponse
    {
        abort_unless($request->user()->role === 'vendor', 403);
        $data = $request->validate([
            'administrator_id' => ['required', 'integer'],
            'price' => ['required', 'regex:/^\d{1,8}(?:\.\d{1,2})?$/D', 'numeric', 'gt:0'],
        ]);
        $this->staff->write($request->user(), $stall, function (User $vendor, Stall $stall) use ($data, $listing) {
            abort_unless($vendor->role === 'vendor', 403);
            $record = $this->editable($stall, $listing);
            $admin = User::query()->find($data['administrator_id']);
            $price = $this->decimal($data['price']);
            if (! $admin?->isEligibleAdministrator() || $price === $record->price) {
                throw ValidationException::withMessages(['price' => 'Choose an active administrator and a different price.']);
            }
            $now = now();
            $this->revokeGrants($record, $now);
            $grant = new FoodPriceAuthorization;
            $grant->vendor()->associate($vendor);
            $grant->administrator()->associate($admin);
            $grant->expected_price = $record->price;
            $grant->authorized_price = $price;
            $grant->expires_at = $now->copy()->addHour();
            $record->priceAuthorizations()->save($grant);
        });

        return back()->with('staff_feedback', 'Price change authorized for one hour.');
    }

    public function revokePrice(Request $request, Stall $stall, int $listing): RedirectResponse
    {
        abort_unless($request->user()->role === 'vendor', 403);
        $this->staff->write($request->user(), $stall, function (User $vendor, Stall $stall) use ($listing) {
            abort_unless($vendor->role === 'vendor', 403);
            $this->editable($stall, $listing)->priceAuthorizations()->where('vendor_user_id', $vendor->id)
                ->whereNull('used_at')->whereNull('revoked_at')->where('expires_at', '>', now())
                ->update(['revoked_at' => now()]);
        });

        return back()->with('staff_feedback', 'Outstanding price authorization revoked.');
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

    private function revokeGrants(FoodListing $record, $now): void
    {
        $record->priceAuthorizations()->whereNull('used_at')->whereNull('revoked_at')
            ->where('expires_at', '>', $now)->update(['revoked_at' => $now]);
    }
}
