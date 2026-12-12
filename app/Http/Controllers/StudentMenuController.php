<?php

namespace App\Http\Controllers;

use App\Models\Stall;
use App\Services\FoodImages;
use Illuminate\Contracts\Filesystem\FileNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Inertia\Inertia;
use Inertia\Response;
use JsonException;
use PDOException;

class StudentMenuController extends Controller
{
    public function __construct(private FoodImages $images) {}

    public function __invoke(Request $request): Response
    {
        $demo = app()->environment('local', 'testing') && $request->boolean('demo');

        return Inertia::render('Student/Home', [
            'demo' => $demo,
            'demoAvailable' => app()->environment('local', 'testing'),
            'stalls' => fn () => $this->loadCatalog($demo),
        ]);
    }

    private function loadCatalog(bool $demo): ?array
    {
        try {
            if ($demo) {
                return json_decode(File::get(database_path('data/student-demo.json')), true, flags: JSON_THROW_ON_ERROR);
            }

            return $this->catalog();
        } catch (PDOException|FileNotFoundException|JsonException) {
            // Connection errors can contain connection details.
            logger()->warning('Student catalog could not be loaded.');

            return null;
        }
    }

    private function catalog(): array
    {
        $now = now('Asia/Manila');
        $instant = $now->copy()->utc()->format('Y-m-d H:i:sP');
        $categories = ['meals', 'snacks', 'drinks'];

        return Stall::query()->where('is_active', true)
            ->with([
                'currentVendorAssignment.vendor' => fn ($query) => $query->select('id', 'role', 'suspended_at', 'deleted_at'),
                'operatingHours' => fn ($query) => $query->orderBy('iso_day_of_week')->orderBy('opens_at'),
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
                $availability = $this->availability($stall, $now, $vendor?->role === 'vendor' && $vendor->canAuthenticate());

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
                    ...$availability,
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

    private function availability(Stall $stall, Carbon $now, bool $hasVendor): array
    {
        $hours = $stall->operatingHours->groupBy('iso_day_of_week');
        $today = $hours->get($now->isoWeekday(), collect());
        $clock = $now->format('H:i:s');
        $insideHours = $today->contains(fn ($window) => $window->opens_at <= $clock && $clock < $window->closes_at);
        $status = match (true) {
            $stall->closures->isNotEmpty() => 'temporary_closure',
            $today->isEmpty() => 'no_hours_today',
            $clock < $today->first()->opens_at => 'before_opening',
            $clock >= $today->max('closes_at') => 'after_closing',
            ! $insideHours => 'between_hours',
            ! $hasVendor => 'unavailable',
            default => 'open',
        };
        $nextOpening = null;
        if ($hasVendor && $status !== 'open') {
            $resumeAt = $now;
            foreach ($stall->closures as $closure) {
                $end = collect([$closure->ends_at, $closure->reopened_at])->filter()->min();
                if ($end === null) {
                    $resumeAt = null;
                    break;
                }
                if ($end > $resumeAt) {
                    $resumeAt = $end->setTimezone('Asia/Manila');
                }
            }

            if ($resumeAt !== null) {
                $day = $resumeAt->copy()->startOfDay();
                for ($offset = 0; $offset <= 7; $offset++, $day->addDay()) {
                    $resumeClock = $offset === 0 ? $resumeAt->format('H:i:s') : '00:00:00';
                    $window = $hours->get($day->isoWeekday())?->first(fn ($window) => $window->closes_at > $resumeClock);
                    if ($window) {
                        $time = max($window->opens_at, $resumeClock);
                        $nextOpening = $day->toDateString().'T'.$time.$day->format('P');
                        break;
                    }
                }
            }
        }

        return [
            'canRecommend' => $status === 'open',
            'status' => $status,
            'operatingToday' => $today->isNotEmpty(),
            'hours' => $stall->operatingHours->map(fn ($window) => [
                'day' => $window->iso_day_of_week,
                'opensAt' => $window->opens_at,
                'closesAt' => $window->closes_at,
            ])->all(),
            'nextOpening' => $nextOpening,
        ];
    }
}
