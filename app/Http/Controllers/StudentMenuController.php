<?php

namespace App\Http\Controllers;

use App\Models\Stall;
use App\Services\FoodImages;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class StudentMenuController extends Controller
{
    public function __construct(private FoodImages $images) {}

    public function __invoke(Request $request): Response
    {
        $demo = app()->environment('local', 'testing') && $request->boolean('demo');

        return Inertia::render('Student/Home', [
            'demo' => $demo,
            'demoAvailable' => app()->environment('local', 'testing'),
            'stalls' => Inertia::optional(fn () => $demo
                ? json_decode(file_get_contents(database_path('data/student-demo.json')), true, flags: JSON_THROW_ON_ERROR)
                : $this->catalog()),
        ]);
    }

    private function catalog(): array
    {
        $now = now('Asia/Manila');
        $instant = $now->copy()->utc()->format('Y-m-d H:i:sP');
        $categories = ['meals', 'snacks', 'drinks'];

        return Stall::query()->where('is_active', true)
            ->with([
                'currentVendorAssignment.vendor' => fn ($query) => $query->select('id', 'role', 'suspended_at', 'deleted_at'),
                'operatingHours' => fn ($query) => $query->where('iso_day_of_week', $now->isoWeekday()),
                'closures' => fn ($query) => $query->where('starts_at', '<=', $instant)
                    ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', $instant))
                    ->where(fn ($query) => $query->whereNull('reopened_at')->orWhere('reopened_at', '>', $instant)),
                'foodListings' => fn ($query) => $query->where('is_active', true)
                    ->where(fn ($query) => $query->where('listing_type', 'permanent')
                        ->orWhere(fn ($query) => $query->where('listing_type', 'temporary')
                            ->where('starts_at', '<=', $instant)->where('ends_at', '>', $instant)))
                    ->with('category:id,slug')->orderBy('id'),
            ])->orderBy('name')->orderBy('id')->get()
            ->map(function (Stall $stall) use ($now, $categories): array {
                $vendor = $stall->currentVendorAssignment?->vendor;
                $clock = $now->format('H:i:s');
                $open = $stall->closures->isEmpty() && $stall->operatingHours->contains(
                    fn ($hours) => $hours->opens_at <= $clock && $clock < $hours->closes_at
                );

                $replacements = [];
                foreach ($stall->foodListings->where('listing_type', 'temporary')->sortBy([
                    ['starts_at', 'desc'], ['id', 'desc'],
                ]) as $temporary) {
                    $source = $temporary->sourceListing;
                    $visited = [$temporary->id => true];

                    while ($source && $source->stall_id === $stall->id && ! isset($visited[$source->id])) {
                        if ($source->listing_type === 'permanent') {
                            if (array_key_exists($source->id, $replacements)) {
                                $replacements[$temporary->id] = null;
                            } else {
                                $replacements[$source->id] = $temporary->id;
                            }
                            break;
                        }
                        $visited[$source->id] = true;
                        $source = $source->sourceListing;
                    }
                }

                return [
                    'id' => $stall->id,
                    'name' => $stall->name,
                    'canRecommend' => $open && $vendor?->role === 'vendor' && $vendor->canAuthenticate(),
                    'items' => $stall->foodListings
                        ->reject(fn ($listing) => array_key_exists($listing->id, $replacements))
                        ->filter(fn ($listing) => in_array($listing->category?->slug, $categories, true))
                        ->map(fn ($listing) => [
                            'id' => $listing->id,
                            'name' => $listing->name,
                            'description' => $listing->description,
                            'category' => $listing->category->slug,
                            'price' => (int) str_replace('.', '', $listing->price),
                            'available' => $listing->availability_status === 'available',
                            'image_url' => $this->images->url($listing->image_object_key),
                        ])->values()->all(),
                ];
            })->all();
    }
}
