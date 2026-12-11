<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('food_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100);
            $table->string('slug', 100)->unique();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
        });

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX food_categories_normalized_name_unique ON food_categories (lower(btrim(name)))
            SQL);

        Schema::create('food_listings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stall_id')->constrained('stalls')->restrictOnDelete();
            $table->foreignId('food_category_id')->constrained('food_categories')->restrictOnDelete();
            $table->foreignId('created_by_user_id')->constrained('users')->restrictOnDelete();
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->text('image_object_key')->nullable();
            $table->decimal('price', 10, 2);
            $table->string('listing_type', 12);
            $table->string('availability_status', 20)->default('available');
            $table->boolean('is_active')->default(true);
            $table->timestampTz('availability_verified_at')->nullable();
            $table->timestampTz('starts_at')->nullable();
            $table->timestampTz('ends_at')->nullable();
            $table->foreignId('source_listing_id')->nullable()->constrained('food_listings')->restrictOnDelete();
            $table->string('category_name_snapshot', 100)->nullable();
            $table->string('stall_name_snapshot', 150)->nullable();
            $table->timestampTz('duplicate_confirmed_at')->nullable();
            $table->timestampsTz();
            $table->softDeletesTz();
            $table->index(['stall_id', 'listing_type', 'starts_at', 'ends_at'], 'food_listings_publication_index');
            $table->index('food_category_id');
            $table->index('created_by_user_id');
            $table->index('source_listing_id');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE food_listings ADD CONSTRAINT food_listings_name_check
            CHECK (btrim(name) <> '')
            SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE food_listings ADD CONSTRAINT food_listings_price_check
            CHECK (price > 0 AND price < 'Infinity'::numeric)
            SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE food_listings ADD CONSTRAINT food_listings_stock_check
            CHECK (availability_status IN ('available', 'out_of_stock'))
            SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE food_listings ADD CONSTRAINT food_listings_source_check
            CHECK (source_listing_id <> id)
            SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE food_listings ADD CONSTRAINT food_listings_publication_check
            CHECK ((
                listing_type = 'permanent' AND starts_at IS NULL AND ends_at IS NULL
                AND source_listing_id IS NULL AND category_name_snapshot IS NULL
                AND stall_name_snapshot IS NULL AND duplicate_confirmed_at IS NULL
            ) OR (
                listing_type = 'temporary' AND starts_at IS NOT NULL AND ends_at IS NOT NULL
                AND starts_at < ends_at AND category_name_snapshot IS NOT NULL
                AND stall_name_snapshot IS NOT NULL
            ))
            SQL);

        DB::statement(<<<'SQL'
            CREATE INDEX food_listings_stall_normalized_name_index ON food_listings (stall_id, lower(btrim(name)))
            SQL);

        Schema::create('food_listing_meal_times', function (Blueprint $table): void {
            $table->foreignId('food_listing_id')->constrained('food_listings')->restrictOnDelete();
            $table->string('meal_time', 12);
            $table->primary(['food_listing_id', 'meal_time']);
            $table->index(['meal_time', 'food_listing_id'], 'listing_meal_times_reverse_index');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE food_listing_meal_times ADD CONSTRAINT listing_meal_times_value_check
            CHECK (meal_time IN ('breakfast', 'lunch', 'snacks', 'dinner'))
            SQL);

        Schema::create('food_price_authorizations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('food_listing_id')->constrained('food_listings')->restrictOnDelete();
            $table->foreignId('vendor_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('administrator_user_id')->constrained('users')->restrictOnDelete();
            $table->decimal('expected_price', 10, 2);
            $table->decimal('authorized_price', 10, 2);
            $table->timestampTz('expires_at');
            $table->timestampTz('used_at')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampsTz();
            $table->index(['food_listing_id', 'administrator_user_id', 'expires_at'], 'price_authorizations_listing_admin_expiry_index');
            $table->index('vendor_user_id', 'price_authorizations_vendor_index');
            $table->index('administrator_user_id', 'price_authorizations_admin_index');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE food_price_authorizations ADD CONSTRAINT price_authorizations_prices_check
            CHECK (expected_price > 0 AND expected_price < 'Infinity'::numeric AND authorized_price > 0 AND authorized_price < 'Infinity'::numeric AND expected_price <> authorized_price)
            SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE food_price_authorizations ADD CONSTRAINT price_authorizations_actors_check
            CHECK (vendor_user_id <> administrator_user_id)
            SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE food_price_authorizations ADD CONSTRAINT price_authorizations_resolution_check
            CHECK (used_at IS NULL OR revoked_at IS NULL)
            SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE food_price_authorizations ADD CONSTRAINT price_authorizations_use_time_check
            CHECK (used_at < expires_at)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('food_price_authorizations');
        Schema::dropIfExists('food_listing_meal_times');
        Schema::dropIfExists('food_listings');
        Schema::dropIfExists('food_categories');
    }
};
