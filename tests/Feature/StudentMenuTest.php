<?php

namespace Tests\Feature;

use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StudentMenuTest extends TestCase
{
    public function test_public_demo_contains_five_stalls_and_exactly_three_categories_without_a_database(): void
    {
        config(['database.connections' => []]);
        $this->withoutVite();

        $this->get('/?demo=1')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Student/Home')->where('demo', true)->missing('stalls')
            ->reloadOnly('stalls', function (Assert $page): void {
                $page->has('stalls', 5);
                $categories = [];
                $unavailable = false;

                foreach ($page->toArray()['props']['stalls'] as $stall) {
                    $this->assertStringEndsWith('(Demo)', $stall['name']);
                    foreach ($stall['items'] as $item) {
                        $this->assertIsInt($item['price']);
                        $this->assertGreaterThan(0, $item['price']);
                        $categories[$item['category']] = true;
                        $unavailable = $unavailable || ! $item['available'];
                    }
                }
                $this->assertEqualsCanonicalizing(['meals', 'snacks', 'drinks'], array_keys($categories));
                $this->assertTrue($unavailable);
            }));

        $this->assertGuest();
    }
}
