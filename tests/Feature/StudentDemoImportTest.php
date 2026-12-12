<?php

namespace Tests\Feature;

use App\Models\Stall;
use App\Models\User;
use App\Services\FoodImages;
use App\Services\StudentDemoImport;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use PDOException;
use Tests\Concerns\UsesAuthenticationDatabase;
use Tests\TestCase;

class StudentDemoImportTest extends TestCase
{
    use UsesAuthenticationDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        DB::statement(<<<'SQL'
            CREATE TABLE food_listing_meal_times (
                food_listing_id INTEGER NOT NULL REFERENCES food_listings(id), meal_time TEXT NOT NULL,
                PRIMARY KEY (food_listing_id, meal_time)
            )
            SQL);
    }

    public function test_import_adds_missing_rows_and_preserves_existing_passwords_and_real_records(): void
    {
        $realUser = User::factory()->create()->refresh();
        $realStall = Stall::create(['name' => 'Main Cafeteria', 'location' => 'Campus']);
        $import = app(StudentDemoImport::class);
        $catalog = $import->catalog();

        $originalCatalog = array_map(static function (array $entry): array {
            $entry['items'] = array_slice($entry['items'], 0, 8);

            return $entry;
        }, $catalog);
        $passwords = $import->run(DB::connection(), $originalCatalog);
        $this->assertCount(6, $passwords);
        foreach ($passwords as $email => $password) {
            $account = User::where('email', $email)->sole();
            $this->assertTrue(Hash::check($password, $account->password));
        }

        $admin = User::where('email', StudentDemoImport::ADMIN_EMAIL)->sole();
        $this->assertSame('administrator', $admin->role);
        $this->assertSame(40, $admin->createdFoodListings()->count());
        $originalListings = $admin->createdFoodListings()->orderBy('id')->get()->keyBy('id');
        $this->assertSame([], $import->run(DB::connection(), $catalog));
        foreach ($originalListings as $listing) {
            $this->assertSame($listing->getRawOriginal(), $listing->fresh()->getRawOriginal());
        }
        $this->assertSame(90, $admin->createdFoodListings()->count());
        foreach ($catalog as $entry) {
            $stall = Stall::where('name', $entry['name'])->sole();
            $vendor = User::where('email', $entry['vendor_email'])->sole();
            $this->assertSame('vendor', $vendor->role);
            $this->assertSame($stall->id, $vendor->assignedStalls()->sole()->id);
            $this->assertSame(18, $stall->foodListings()->count());
            $this->assertSame($vendor->id, $stall->currentVendorAssignment()->sole()->vendor_user_id);
            $hours = $stall->operatingHours()->orderBy('iso_day_of_week')->get();
            $this->assertSame([1, 2, 3, 4, 5, 6], $hours->pluck('iso_day_of_week')->all());
            $this->assertSame(['07:00:00'], $hours->pluck('opens_at')->unique()->values()->all());
            $this->assertSame(['17:00:00'], $hours->pluck('closes_at')->unique()->values()->all());
        }

        $stall = Stall::where('name', $catalog[0]['name'])->sole();
        $stall->operatingHours()->where('iso_day_of_week', 6)->delete();
        $friday = $stall->operatingHours()->where('iso_day_of_week', 5)->sole();
        $friday->update(['opens_at' => '08:30:00', 'closes_at' => '14:00:00']);
        $this->assertDatabaseCount('food_listing_meal_times', 0);
        DB::table('food_listing_meal_times')->insert(['food_listing_id' => 1, 'meal_time' => 'lunch']);
        $this->assertSame([], $import->run(DB::connection(), $catalog));

        $this->assertDatabaseCount('users', 7);
        $this->assertDatabaseCount('stalls', 6);
        $this->assertDatabaseCount('food_categories', 3);
        $this->assertDatabaseCount('food_listings', 90);
        $this->assertDatabaseCount('food_listing_meal_times', 1);
        $this->assertDatabaseHas('food_listing_meal_times', ['food_listing_id' => 1, 'meal_time' => 'lunch']);
        $this->assertDatabaseCount('stall_vendor_assignments', 5);
        $this->assertDatabaseCount('stall_operating_hours', 30);
        $this->assertSame($friday->getAttributes(), $friday->fresh()->getAttributes());
        $this->assertDatabaseHas('stall_operating_hours', [
            'stall_id' => $stall->id, 'iso_day_of_week' => 6, 'opens_at' => '08:30:00', 'closes_at' => '14:00:00',
        ]);
        $this->assertSame([], $import->run(DB::connection(), $catalog));
        $this->assertDatabaseCount('stall_operating_hours', 30);
        $this->assertSame($realUser->getRawOriginal(), $realUser->fresh()->getRawOriginal());
        $this->assertSame('Campus', $realStall->fresh()->location);
        $this->assertSame($admin->password, $admin->fresh()->password);
    }

    public function test_a_stall_conflict_rolls_back_earlier_inserts(): void
    {
        Stall::create(['name' => 'Isla Grill (Demo)', 'location' => 'Campus']);
        $import = app(StudentDemoImport::class);

        try {
            $import->run(DB::connection(), $import->catalog());
            $this->fail('The same-name stall should have caused a conflict.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('Isla Grill (Demo)', $exception->getMessage());
        }

        $this->assertDatabaseCount('stalls', 1);
        foreach (['users', 'food_categories', 'food_listings', 'food_listing_meal_times', 'stall_vendor_assignments', 'stall_operating_hours'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->assertDatabaseHas('stalls', ['name' => 'Isla Grill (Demo)', 'location' => 'Campus']);
    }

    public function test_preview_refuses_a_different_database(): void
    {
        $this->artisan('budgetbite:import-student-demo', ['--preview' => true])
            ->expectsOutput('The configured connection does not match the approved BudgetBite Supabase endpoint and TLS settings.')
            ->assertFailed();
    }

    public function test_initial_anonymous_page_includes_the_catalog_and_partial_refreshes_return_it(): void
    {
        $import = app(StudentDemoImport::class);
        $import->run(DB::connection(), $import->catalog());
        $this->travelTo(Carbon::parse('2026-12-14 12:00:00', 'Asia/Manila'));

        $this->get('/')->assertOk()->assertInertia(function (Assert $page): void {
            $page->component('Student/Home')->where('demo', false)->has('stalls', 5)
                ->has('stalls.0.hours')->has('stalls.0.status')->has('stalls.0.items', 18)
                ->has('stalls.0.items.0', fn (Assert $item) => $item
                    ->hasAll(['id', 'name', 'description', 'category', 'price', 'available', 'image_url']));
            $stalls = $page->toArray()['props']['stalls'];
            $this->assertSame(90, array_sum(array_map(fn (array $stall) => count($stall['items']), $stalls)));
            $page->reloadOnly('stalls', fn (Assert $refresh) => $refresh->where('stalls', $stalls));
        });

        $this->get('/?demo=1')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('demo', true)->has('stalls', 5)->has('stalls.0.items', 18));
    }

    public function test_catalog_failure_is_distinct_from_an_empty_catalog_on_initial_and_partial_requests(): void
    {
        $import = app(StudentDemoImport::class);
        $import->run(DB::connection(), $import->catalog());
        $this->travelTo(Carbon::parse('2026-12-14 12:00:00', 'Asia/Manila'));
        $fail = false;
        $this->mock(FoodImages::class)->shouldReceive('url')->andReturnUsing(function () use (&$fail): ?string {
            if ($fail) {
                throw new PDOException('fixture connection error');
            }

            return null;
        });

        $this->get('/')->assertInertia(function (Assert $page) use (&$fail): void {
            $page->has('stalls', 5);
            $fail = true;
            $page->reloadOnly('stalls', fn (Assert $refresh) => $refresh->where('stalls', null));
        });

        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page->where('stalls', null));
    }

    public function test_the_live_menu_offers_the_same_food_throughout_open_hours_regardless_of_legacy_meal_times(): void
    {
        $import = app(StudentDemoImport::class);
        $import->run(DB::connection(), $import->catalog());
        $listings = DB::table('food_listings')->whereIn('name', [
            'Tapsilog', 'Chicken adobo rice meal', 'Grilled pork skewer',
        ])->pluck('id', 'name');
        DB::table('food_listing_meal_times')->insert([
            ['food_listing_id' => $listings['Tapsilog'], 'meal_time' => 'breakfast'],
            ['food_listing_id' => $listings['Chicken adobo rice meal'], 'meal_time' => 'lunch'],
        ]);
        // Extend this test's Monday hours to cover the evening.
        DB::table('stall_operating_hours')->where('iso_day_of_week', 1)->update(['closes_at' => '20:00:00']);

        foreach (['08:00:00', '12:00:00', '19:00:00', '20:00:00'] as $time) {
            $this->travelTo(Carbon::parse('2026-12-14 '.$time, 'Asia/Manila'));

            $this->get('/')->assertInertia(fn (Assert $page) => $page->component('Student/Home')
                ->reloadOnly('stalls', function (Assert $page) use ($listings, $time): void {
                    $stalls = collect($page->toArray()['props']['stalls']);
                    $this->assertCount(5, $stalls);
                    $this->assertSame($time !== '20:00:00', $stalls->every(fn (array $stall) => $stall['canRecommend']));
                    $items = $stalls->pluck('items')->collapse()->keyBy('id');
                    foreach ($listings as $id) {
                        $this->assertTrue($items[$id]['available']);
                        $this->assertSame('meals', $items[$id]['category']);
                    }
                    $this->assertFalse($items->firstWhere('name', 'Fried egg')['available']);
                }));
        }
    }
}
