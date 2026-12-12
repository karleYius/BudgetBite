<?php

namespace Tests\Feature;

use App\Models\FoodCategory;
use App\Models\Stall;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\UsesAuthenticationDatabase;
use Tests\TestCase;

class StaffOperationsTest extends TestCase
{
    use UsesAuthenticationDatabase;

    public function test_vendors_can_change_only_their_assigned_stalls_weekly_hours(): void
    {
        [, $vendor, $stall] = $this->assignedStall();
        $outsider = User::factory()->create(['role' => 'vendor']);
        $stall->operatingHours()->createMany([
            ['iso_day_of_week' => 2, 'opens_at' => '07:00:00', 'closes_at' => '17:00:00'],
            ['iso_day_of_week' => 4, 'opens_at' => '07:00:00', 'closes_at' => '17:00:00'],
        ]);
        $url = route('staff.stalls.hours', $stall);
        $hours = [['iso_day_of_week' => 3, 'opens_at' => '09:00', 'closes_at' => '13:00']];

        $this->app['auth']->forgetGuards();
        $this->putJson($url, ['hours' => $hours])->assertUnauthorized();
        $this->actingAs($outsider)->putJson($url, ['hours' => $hours])->assertForbidden();
        $this->assertSame([2, 4], $stall->operatingHours()->orderBy('iso_day_of_week')->pluck('iso_day_of_week')->all());

        $this->actingAs($vendor)->put($url, ['hours' => $hours])->assertSessionHasNoErrors();
        $this->assertSame([3], $stall->operatingHours()->pluck('iso_day_of_week')->all());

        foreach (['15' => 'no_hours_today', '16' => 'open', '17' => 'no_hours_today'] as $day => $status) {
            $this->travelTo(Carbon::parse("2026-12-{$day} 10:00:00", 'Asia/Manila'));
            $this->get('/')->assertInertia(fn (Assert $page) => $page->reloadOnly('stalls',
                fn (Assert $page) => $page->where('stalls.0.status', $status)
                    ->where('stalls.0.canRecommend', $status === 'open')));
        }

        $this->put($url, ['hours' => []])->assertSessionHasNoErrors();
        $this->assertFalse($stall->operatingHours()->exists());
    }

    public function test_stall_audit_is_optional_and_only_administrators_can_review_changes(): void
    {
        [$admin, $vendor, $stall] = $this->assignedStall();
        $history = route('admin.operations.audit');
        $this->get($history)->assertNotFound();

        $migration = require database_path('migrations/2026_12_12_000001_create_stall_audit_entries_table.php');
        $migration->up();
        config(['audit.enabled' => true]);

        $category = FoodCategory::create(['name' => 'Meals', 'slug' => 'meals']);
        $listing = [
            'name' => 'Grilled fish', 'food_category_id' => $category->id, 'price' => '75.00', 'availability_status' => 'available',
        ];
        $this->actingAs($vendor)->get($history)->assertForbidden();
        $this->post(route('staff.stalls.listings.store', $stall), $listing)->assertSessionHasNoErrors();
        $record = $stall->foodListings()->sole();
        $params = [$stall, $record];
        $this->assertDatabaseCount('stall_audit_entries', 0);

        $this->actingAs($admin)->postJson(route('staff.stalls.listings.update', $params), array_replace($listing, ['price' => '80.00']))
            ->assertUnprocessable()->assertJsonValidationErrors('price');
        $this->assertDatabaseCount('stall_audit_entries', 0);

        $this->actingAs($vendor)->post(route('staff.stalls.listings.authorize', $params), [
            'administrator_id' => $admin->id, 'price' => '80.00',
        ])->assertSessionHasNoErrors();
        $this->actingAs($admin)->postJson(route('staff.stalls.listings.update', $params), array_replace($listing, ['price' => '81.00']))
            ->assertUnprocessable()->assertJsonValidationErrors('price');
        $this->post(route('staff.stalls.listings.update', $params), array_replace($listing, ['price' => '80.00']))
            ->assertSessionHasNoErrors();
        $this->patch(route('staff.stalls.listings.availability', $params), ['availability_status' => 'out_of_stock'])
            ->assertSessionHasNoErrors();

        $hours = [['iso_day_of_week' => 6, 'opens_at' => '09:00', 'closes_at' => '13:00']];
        $this->put(route('admin.stalls.hours', $stall), ['hours' => $hours])->assertSessionHasNoErrors();
        $this->put(route('admin.stalls.hours', $stall), ['hours' => $hours])->assertSessionHasNoErrors();
        $this->delete(route('staff.stalls.listings.archive', $params))->assertRedirect();

        $this->get($history)->assertInertia(fn (Assert $page) => $page
            ->component('Admin/StallAudit')->has('entries.data', 4)
            ->where('entries.data.0.action', 'Listing archived')
            ->where('entries.data.1.before_values', [])
            ->where('entries.data.1.after_values.0.iso_day_of_week', 6)
            ->where('entries.data.2.before_values.availability_status', 'available')
            ->where('entries.data.2.after_values.availability_status', 'out_of_stock')
            ->where('entries.data.3.administrator_id', $admin->id)
            ->where('entries.data.3.record_id', $record->id)
            ->where('entries.data.3.before_values.price', '75.00')
            ->where('entries.data.3.after_values.price', '80.00')
            ->where('entries.data.3.after_values.price_authorization_id', $record->priceAuthorizations()->sole()->id)
            ->has('entries.data.3.occurred_at'));

        $this->app['auth']->forgetGuards();
        $this->get($history)->assertRedirect(route('login'));
    }

    public function test_vendor_ownership_admin_price_grants_and_listing_lifecycle(): void
    {
        [$admin, $vendor, $stall] = $this->assignedStall();
        $outsider = User::factory()->create();
        $category = FoodCategory::create(['name' => 'Meals', 'slug' => 'meals']);
        $payload = ['name' => 'Grilled fish', 'food_category_id' => $category->id, 'price' => '75.00', 'availability_status' => 'available'];

        $this->actingAs($outsider)->post(route('staff.stalls.listings.store', $stall), $payload)->assertForbidden();
        $this->actingAs($admin)->post(route('staff.stalls.listings.store', $stall), $payload)->assertForbidden();
        $this->actingAs($vendor)->post(route('staff.stalls.listings.store', $stall), $payload)->assertRedirect()->assertSessionHasNoErrors();
        $listing = $stall->foodListings()->sole();
        $params = [$stall, $listing];
        $this->assertSame('75.00', $listing->price);

        $changed = array_replace($payload, ['price' => '80.00']);
        $this->actingAs($admin)->postJson(route('staff.stalls.listings.update', $params), $changed)
            ->assertUnprocessable()->assertJsonValidationErrors('price');
        $this->actingAs($vendor)->post(route('staff.stalls.listings.authorize', $params), [
            'administrator_id' => $admin->id, 'price' => '80.00',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('staff.stalls.listings.update', $params), $changed)
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('80.00', $listing->refresh()->price);
        $this->assertNotNull($listing->priceAuthorizations()->sole()->used_at);
        $this->postJson(route('staff.stalls.listings.update', $params), $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('price');
        $this->patch(route('staff.stalls.listings.availability', $params), ['availability_status' => 'out_of_stock'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('out_of_stock', $listing->refresh()->availability_status);
        $this->delete(route('staff.stalls.listings.archive', $params))->assertRedirect();
        $this->assertSoftDeleted($listing);
    }

    public function test_authorized_listing_images_can_be_replaced_and_removed(): void
    {
        [, $vendor, $stall] = $this->assignedStall();
        config(['filesystems.food_images' => 'public']);
        $disk = Storage::fake('public');
        $category = FoodCategory::create(['name' => 'Snacks', 'slug' => 'snacks']);
        $payload = ['name' => 'Turon', 'food_category_id' => $category->id, 'price' => '25.00', 'availability_status' => 'available'];
        $image = fn () => new UploadedFile(resource_path('js/Pages/Student/budgetbite-hero.jpg'), 'food.jpg', 'image/jpeg', null, true);

        $this->actingAs($vendor)->post(route('staff.stalls.listings.store', $stall), $payload + [
            'image' => UploadedFile::fake()->createWithContent('fake.svg', '<svg/>'),
        ])->assertSessionHasErrors('image');
        $this->post(route('staff.stalls.listings.store', $stall), $payload + ['image' => $image()])
            ->assertRedirect()->assertSessionHasNoErrors();
        $listing = $stall->foodListings()->sole();
        $key = $listing->image_object_key;
        $disk->assertExists($key);

        $this->post(route('staff.stalls.listings.update', [$stall, $listing]), $payload + ['image' => $image()])
            ->assertRedirect()->assertSessionHasNoErrors();
        $replacement = $listing->refresh()->image_object_key;
        $this->assertNotSame($key, $replacement);
        $disk->assertMissing($key);
        $disk->assertExists($replacement);

        $this->post(route('staff.stalls.listings.update', [$stall, $listing]), $payload + ['remove_image' => true])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNull($listing->refresh()->image_object_key);
        $disk->assertMissing($replacement);
    }

    public function test_closure_and_reopening_change_recommendations_without_changing_weekly_hours(): void
    {
        [$admin, $vendor, $stall] = $this->assignedStall();
        $this->travelTo(Carbon::parse('2026-12-14 11:00:00', 'Asia/Manila'));
        $hours = ['iso_day_of_week' => 1, 'opens_at' => '07:00:00', 'closes_at' => '17:00:00'];
        $stall->operatingHours()->create($hours);
        $route = route('staff.stalls.close', $stall);

        $this->actingAs(User::factory()->create())->post($route)->assertForbidden();
        $this->actingAs($vendor)->post($route, ['reason' => 'Equipment maintenance'])->assertRedirect();
        $this->get('/')->assertInertia(fn (Assert $page) => $page->reloadOnly('stalls',
            fn (Assert $page) => $page->where('stalls.0.canRecommend', false)
                ->where('stalls.0.status', 'temporary_closure')
                ->where('stalls.0.nextOpening', null)));

        $this->travel(2)->seconds();
        $this->actingAs($admin)->post(route('staff.stalls.reopen', $stall))->assertRedirect();
        $this->get('/')->assertInertia(fn (Assert $page) => $page->reloadOnly('stalls',
            fn (Assert $page) => $page->where('stalls.0.canRecommend', true)));
        $this->assertDatabaseHas('stall_operating_hours', $hours + ['stall_id' => $stall->id]);
        $this->assertDatabaseCount('stall_operating_hours', 1);
    }

    public function test_student_menu_exposes_manila_hours_and_the_next_operating_window(): void
    {
        [, , $stall] = $this->assignedStall();
        $stall->operatingHours()->createMany([
            ['iso_day_of_week' => 1, 'opens_at' => '08:15:00', 'closes_at' => '11:45:00'],
            ['iso_day_of_week' => 1, 'opens_at' => '13:30:00', 'closes_at' => '16:20:00'],
            ['iso_day_of_week' => 3, 'opens_at' => '09:10:00', 'closes_at' => '15:00:00'],
            ['iso_day_of_week' => 6, 'opens_at' => '09:00:00', 'closes_at' => '13:00:00'],
        ]);

        $scenarios = [
            ['2026-12-14 08:14:59', 'before_opening', true, '2026-12-14T08:15:00+08:00'],
            ['2026-12-14 08:15:00', 'open', true, null],
            ['2026-12-14 11:45:00', 'between_hours', true, '2026-12-14T13:30:00+08:00'],
            ['2026-12-14 16:20:00', 'after_closing', true, '2026-12-16T09:10:00+08:00'],
            ['2026-12-15 12:00:00', 'no_hours_today', false, '2026-12-16T09:10:00+08:00'],
            ['2026-12-19 08:59:59', 'before_opening', true, '2026-12-19T09:00:00+08:00'],
            ['2026-12-19 09:00:00', 'open', true, null],
            ['2026-12-19 13:00:00', 'after_closing', true, '2026-12-21T08:15:00+08:00'],
            ['2026-12-20 10:00:00', 'no_hours_today', false, '2026-12-21T08:15:00+08:00'],
        ];
        foreach ($scenarios as [$time, $status, $operatingToday, $nextOpening]) {
            $this->travelTo(Carbon::parse($time, 'Asia/Manila')->utc());
            $this->get('/')->assertInertia(fn (Assert $page) => $page->reloadOnly('stalls',
                fn (Assert $page) => $page->where('stalls.0.status', $status)
                    ->where('stalls.0.operatingToday', $operatingToday)
                    ->where('stalls.0.canRecommend', $status === 'open')
                    ->where('stalls.0.nextOpening', $nextOpening)
                    ->has('stalls.0.hours', 4)
                    ->where('stalls.0.hours.2.opensAt', '09:10:00')));
        }
    }

    public function test_menu_assistance_enforces_administrator_permissions(): void
    {
        [$admin, $vendor, $stall] = $this->assignedStall();
        $this->actingAs($vendor)->post(route('staff.stalls.assistance', $stall), ['details' => 'Please review our menu.'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $assistance = DB::table('menu_assistance_requests')->sole();
        $resolve = route('admin.operations.assistance', $assistance->id);
        $this->patch($resolve, ['status' => 'resolved'])->assertForbidden();
        $this->actingAs($admin)->patch($resolve, ['status' => 'resolved'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('menu_assistance_requests', ['id' => $assistance->id, 'status' => 'resolved', 'handled_by_user_id' => $admin->id]);
        $this->get(route('admin.operations.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Operations')->missing('applications')
            ->missing('summary.Pending stall applications')->missing('summary.Pending vendor applications')
            ->where('summary.Unresolved assistance requests', 0));
    }

    public function test_temporary_copy_replaces_the_permanent_listing_only_during_the_manila_publication_day(): void
    {
        [, $vendor, $stall] = $this->assignedStall();
        $this->travelTo(Carbon::parse('2026-12-13 23:59:59', 'Asia/Manila'));
        $category = FoodCategory::create(['name' => 'Meals', 'slug' => 'meals']);
        $base = ['name' => 'Fish', 'food_category_id' => $category->id, 'price' => '60.00', 'availability_status' => 'available'];
        $url = route('staff.stalls.listings.store', $stall);
        $this->actingAs($vendor)->post($url, $base)->assertSessionHasNoErrors();
        $original = $stall->foodListings()->sole();
        $this->post($url, array_replace($base, [
            'price' => '55.00', 'source_listing_id' => $original->id,
            'starts_on' => '2026-12-14', 'ends_on' => '2026-12-14',
        ]))->assertSessionHasNoErrors();

        foreach (['2026-12-13 23:59:59' => 6000, '2026-12-14 00:00:00' => 5500, '2026-12-15 00:00:00' => 6000] as $time => $price) {
            $this->travelTo(Carbon::parse($time, 'Asia/Manila'));
            $this->get('/')->assertInertia(fn (Assert $page) => $page->reloadOnly('stalls',
                fn (Assert $page) => $page->has('stalls.0.items', 1)->where('stalls.0.items.0.price', $price)));
        }
        $this->assertDatabaseCount('food_listings', 2);
    }

    private function assignedStall(): array
    {
        $admin = User::factory()->create(['role' => 'administrator']);
        $vendor = User::factory()->create();
        $stall = Stall::create(['name' => 'Campus Cafe', 'location' => 'Campus']);
        $this->actingAs($admin)->post(route('admin.stalls.assignments.store', $stall), ['vendor_id' => $vendor->id])
            ->assertRedirect()->assertSessionHasNoErrors();

        return [$admin, $vendor, $stall];
    }
}
