<?php

namespace Database\Seeders;

use App\Models\FoodCategory;
use App\Models\FoodListing;
use App\Models\Stall;
use App\Models\User;
use App\Services\StudentDemoImport;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class StudentDemoSeeder extends Seeder
{
    public function run(): void
    {
        $connection = DB::connection();

        if (! app()->environment('local')
            || ($connection->getDriverName() === 'pgsql'
                && (! in_array($connection->getConfig('host'), ['localhost', '127.0.0.1', '::1'], true)
                    || $connection->getConfig('url') || ! preg_match('/(?:_demo|_rehearsal)$/', $connection->getDatabaseName())))
            || ! in_array($connection->getDriverName(), ['sqlite', 'pgsql'], true)) {
            throw new RuntimeException('Use the student demo seeder only with an isolated local database.');
        }

        $creator = User::query()->where('role', 'administrator')->orderBy('id')->first();
        if (! $creator) {
            throw new RuntimeException('An existing local administrator is required for listing attribution.');
        }

        $catalog = json_decode(file_get_contents(database_path('data/student-demo.json')), true, flags: JSON_THROW_ON_ERROR);

        $connection->transaction(function () use ($catalog, $creator): void {
            $categories = [];
            foreach (['Meals', 'Snacks', 'Drinks'] as $name) {
                $slug = strtolower($name);
                $categories[$slug] = FoodCategory::firstOrCreate(['slug' => $slug], ['name' => $name]);
            }

            foreach ($catalog as $entry) {
                $stall = Stall::withTrashed()->firstOrCreate(['name' => $entry['name'], 'location' => 'Fictional demonstration']);
                if ($stall->trashed()) {
                    continue;
                }

                if ($stall->wasRecentlyCreated) {
                    $stall->operatingHours()->createMany(array_map(static fn (int $day): array => [
                        'iso_day_of_week' => $day,
                        'opens_at' => StudentDemoImport::OPENS_AT,
                        'closes_at' => StudentDemoImport::CLOSES_AT,
                    ], StudentDemoImport::DEFAULT_DAYS));
                }

                foreach ($entry['items'] as $item) {
                    FoodListing::withTrashed()->firstOrCreate(
                        ['stall_id' => $stall->id, 'name' => $item['name'], 'listing_type' => 'permanent'],
                        [
                            'food_category_id' => $categories[$item['category']]->id,
                            'created_by_user_id' => $creator->id,
                            'price' => number_format($item['price'] / 100, 2, '.', ''),
                            'availability_status' => $item['available'] ? 'available' : 'out_of_stock',
                            'description' => $item['description'],
                        ],
                    );
                }
            }
        });
    }
}
