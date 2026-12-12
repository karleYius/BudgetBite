<?php

namespace App\Services;

use App\Models\FoodCategory;
use App\Models\Stall;
use App\Models\User;
use App\Models\VendorRegistrationRequest;
use DomainException;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class StudentDemoImport
{
    public const CATEGORIES = ['meals' => 'Meals', 'snacks' => 'Snacks', 'drinks' => 'Drinks'];

    public const ADMIN_EMAIL = 'administrator@budgetbite-demo.invalid';

    private const VENDORS = [
        'Rice & Roots (Demo)' => 'rice-and-roots',
        'Silog Corner (Demo)' => 'silog-corner',
        'Bahay Ulam (Demo)' => 'bahay-ulam',
        'Merienda Lane (Demo)' => 'merienda-lane',
        'Isla Grill (Demo)' => 'isla-grill',
    ];

    private const LOCATION = 'Fictional demonstration';

    public const OPENS_AT = '07:00:00';

    public const CLOSES_AT = '17:00:00';

    public const DEFAULT_DAYS = [1, 2, 3, 4, 5, 6];

    public function catalog(): array
    {
        $source = json_decode(file_get_contents(database_path('data/student-demo.json')), true, flags: JSON_THROW_ON_ERROR);
        $validated = Validator::make(['stalls' => $source], [
            'stalls' => ['required', 'array', 'list', 'size:5'],
            'stalls.*.name' => ['required', 'string', 'distinct', 'in:'.implode(',', array_keys(self::VENDORS))],
            'stalls.*.items' => ['required', 'array', 'list', 'min:10', 'max:15'],
            'stalls.*.items.*.name' => ['required', 'string', 'max:150'],
            'stalls.*.items.*.category' => ['required', 'in:meals,snacks,drinks'],
            'stalls.*.items.*.price' => ['required', 'integer', 'min:1', 'max:9999999999'],
            'stalls.*.items.*.available' => ['required', 'boolean'],
            'stalls.*.items.*.description' => ['present', 'nullable', 'string'],
        ])->validate();

        return array_map(function (array $stall): array {
            $seen = [];
            $items = [];
            foreach ($stall['items'] as $item) {
                $name = trim($item['name']);
                $key = Str::lower($name);
                if ($key === '' || isset($seen[$key])) {
                    throw new DomainException('The demo catalog contains a blank or duplicate listing name.');
                }
                $seen[$key] = true;
                $items[] = [
                    'name' => $name,
                    'description' => $item['description'],
                    'category' => $item['category'],
                    'price' => sprintf('%d.%02d', intdiv((int) $item['price'], 100), $item['price'] % 100),
                    'availability_status' => $item['available'] ? 'available' : 'out_of_stock',
                ];
            }

            return [
                'name' => $stall['name'],
                'vendor_email' => self::VENDORS[$stall['name']].'@budgetbite-demo.invalid',
                'items' => $items,
            ];
        }, $validated['stalls']);
    }

    /** @return array<string, string> Temporary passwords for newly created accounts */
    public function run(Connection $connection, array $catalog): array
    {
        return $connection->transaction(function () use ($connection, $catalog): array {
            if ($connection->getDriverName() === 'pgsql') {
                // Protect name checks and assignment rules that aren't enforced by unique constraints.
                $connection->statement("SET LOCAL lock_timeout = '5s'");
                $connection->statement('SET LOCAL search_path TO public, pg_temp');
                $connection->statement(<<<'SQL'
                    LOCK TABLE public.users, public.vendor_registration_requests, public.food_categories,
                        public.stalls, public.stall_vendor_assignments, public.stall_operating_hours,
                        public.food_listings IN SHARE ROW EXCLUSIVE MODE
                    SQL);
            }

            $database = $connection->getName();
            $passwords = [];
            $admin = $this->account($database, self::ADMIN_EMAIL, 'BudgetBite Demo Administrator', 'administrator', $passwords);
            $categories = $this->categories($database);

            foreach ($catalog as $entry) {
                $stall = $this->stall($database, $entry['name']);
                $vendor = $this->account($database, $entry['vendor_email'], $entry['name'].' Vendor', 'vendor', $passwords);
                $this->assign($stall, $vendor, $admin);
                $this->hours($stall);

                foreach ($entry['items'] as $item) {
                    $this->listing($stall, $admin, $categories[$item['category']], $item);
                }
            }

            return $passwords;
        });
    }

    private function account(string $database, string $email, string $name, string $role, array &$passwords): User
    {
        $user = User::on($database)->withTrashed()->where('email', $email)->first();
        if ($user !== null) {
            if (! $user->canAuthenticate() || $user->role !== $role || $user->name !== $name) {
                throw new DomainException('An existing account conflicts with demo account '.$email.'.');
            }

            return $user;
        }

        if (VendorRegistrationRequest::on($database)->where('email', $email)->where('status', 'pending')->exists()) {
            throw new DomainException('A pending vendor application conflicts with demo account '.$email.'.');
        }

        $password = bin2hex(random_bytes(24));
        $user = User::on($database)->make(compact('email', 'name', 'password'));
        $user->role = $role;
        $user->save();
        $passwords[$email] = $password;

        return $user;
    }

    private function categories(string $database): array
    {
        $categories = [];
        foreach (self::CATEGORIES as $slug => $name) {
            $matches = FoodCategory::on($database)->where('slug', $slug)
                ->orWhereRaw('lower(trim(name)) = ?', [$slug])->get();
            $category = $matches->first();
            if ($matches->count() > 1 || ($category && ($category->slug !== $slug
                || Str::lower(trim($category->name)) !== $slug || ! $category->is_active))) {
                throw new DomainException('An existing category conflicts with '.$name.'.');
            }

            $categories[$slug] = $category ?? FoodCategory::on($database)->create(compact('name', 'slug'));
        }

        return $categories;
    }

    private function stall(string $database, string $name): Stall
    {
        $matches = Stall::on($database)->withTrashed()->whereRaw('lower(trim(name)) = lower(?)', [$name])->get();
        $stall = $matches->first();
        if ($matches->count() > 1 || ($stall && ($stall->name !== $name || $stall->location !== self::LOCATION
            || $stall->trashed() || ! $stall->is_active))) {
            throw new DomainException('An existing stall conflicts with '.$name.'.');
        }

        return $stall ?? Stall::on($database)->create(['name' => $name, 'location' => self::LOCATION]);
    }

    private function assign(Stall $stall, User $vendor, User $admin): void
    {
        $matches = $stall->vendorAssignments()->get();
        $assignment = $matches->first();
        if ($matches->count() > 1 || ($assignment && ($assignment->ended_at !== null
            || $assignment->vendor_user_id !== $vendor->id || $assignment->assigned_by_user_id !== $admin->id))
            || $vendor->stallAssignments()->whereNull('ended_at')->where('stall_id', '<>', $stall->id)->exists()) {
            throw new DomainException('An existing vendor assignment conflicts with '.$stall->name.'.');
        }

        if ($assignment === null) {
            $assignment = $stall->vendorAssignments()->make();
            $assignment->vendor()->associate($vendor);
            $assignment->assignedBy()->associate($admin);
            $assignment->assigned_at = now();
            $stall->vendorAssignments()->save($assignment);
        }
    }

    private function hours(Stall $stall): void
    {
        $hours = $stall->operatingHours()->get()->groupBy('iso_day_of_week');
        foreach (self::DEFAULT_DAYS as $day) {
            if ($hours->has($day)) {
                continue;
            }

            $windows = $day === 6 && $hours->has(5)
                ? $hours->get(5)->map(fn ($window) => $window->only(['opens_at', 'closes_at']))->all()
                : [['opens_at' => self::OPENS_AT, 'closes_at' => self::CLOSES_AT]];

            foreach ($windows as $window) {
                $stall->operatingHours()->create($window + [
                    'iso_day_of_week' => $day,
                ]);
            }
        }
    }

    private function listing(Stall $stall, User $admin, FoodCategory $category, array $item): void
    {
        $matches = $stall->foodListings()->withTrashed()
            ->whereRaw('lower(trim(name)) = lower(?)', [$item['name']])->get();
        $listing = $matches->first();
        $attributes = [
            'name' => $item['name'],
            'description' => $item['description'],
            'food_category_id' => $category->id,
            'created_by_user_id' => $admin->id,
            'listing_type' => 'permanent',
            'price' => $item['price'],
            'availability_status' => $item['availability_status'],
            'is_active' => true,
        ];

        if ($matches->count() > 1 || ($listing && ($listing->trashed() || $listing->only(array_keys($attributes)) !== $attributes))) {
            throw new DomainException('An existing listing conflicts with '.$item['name'].' at '.$stall->name.'.');
        }

        if ($listing === null) {
            $listing = $stall->foodListings()->make();
            $listing->forceFill($attributes);
            $stall->foodListings()->save($listing);
        }

    }
}
