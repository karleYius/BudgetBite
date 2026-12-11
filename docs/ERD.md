# BudgetBite ERD

The diagrams share the `users` and `stalls` tables. Role names on edges describe the purpose of the indicated foreign key. See [Database design](DATABASE_DESIGN.md) for full column definitions, defaults and constraints.

## Accounts, assignments and requests

```mermaid
erDiagram
    users |o..o{ vendor_registration_requests : reviews
    users |o..o| vendor_registration_requests : approved_account
    users ||..o{ stall_vendor_assignments : assigned_vendor
    users ||..o{ stall_vendor_assignments : assigns
    users |o..o{ stall_vendor_assignments : ends_assignment
    stalls ||..o{ stall_vendor_assignments : has
    users ||..o{ stall_registration_requests : submits_stall_request
    users |o..o{ stall_registration_requests : reviews_stall_request
    stalls |o..o| stall_registration_requests : approved_stall
    users ||..o{ menu_assistance_requests : requests_assistance
    users |o..o{ menu_assistance_requests : handles
    stalls ||..o{ menu_assistance_requests : concerns

    users {
        bigint id PK
        varchar email UK
        varchar role
        timestamptz suspended_at
    }
    vendor_registration_requests {
        bigint id PK
        bigint reviewed_by_user_id FK
        bigint approved_vendor_user_id FK, UK
        varchar status
    }
    stalls {
        bigint id PK
        varchar name
        varchar location
        boolean is_active
    }
    stall_vendor_assignments {
        bigint id PK
        bigint stall_id FK
        bigint vendor_user_id FK
        bigint assigned_by_user_id FK
        bigint ended_by_user_id FK
        timestamptz ended_at
    }
    stall_registration_requests {
        bigint id PK
        bigint vendor_user_id FK
        bigint reviewed_by_user_id FK
        bigint approved_stall_id FK, UK
        varchar status
    }
    menu_assistance_requests {
        bigint id PK
        bigint vendor_user_id FK
        bigint stall_id FK
        bigint handled_by_user_id FK
        varchar status
    }
```

## Operating hours, listings and price authorization

```mermaid
erDiagram
    stalls ||..o{ stall_operating_hours : schedules
    stalls ||..o{ stall_closures : closes
    users ||..o{ stall_closures : records_closure
    users |o..o{ stall_closures : reopens
    stalls ||..o{ food_listings : offers
    food_categories ||..o{ food_listings : classifies
    users ||..o{ food_listings : creates_listing
    food_listings |o..o{ food_listings : copied_from
    food_listings ||--|{ food_listing_meal_times : suits
    food_listings ||..o{ food_price_authorizations : applies_to
    users ||..o{ food_price_authorizations : authorizes
    users ||..o{ food_price_authorizations : receives_authority

    users {
        bigint id PK
        varchar email UK
        varchar role
        timestamptz suspended_at
    }
    stalls {
        bigint id PK
        varchar name
        varchar location
        boolean is_active
    }
    stall_operating_hours {
        bigint id PK
        bigint stall_id FK
        smallint iso_day_of_week
        time opens_at
        time closes_at
    }
    stall_closures {
        bigint id PK
        bigint stall_id FK
        bigint created_by_user_id FK
        bigint reopened_by_user_id FK
        timestamptz starts_at
        timestamptz ends_at
        text reason
        timestamptz reopened_at
        timestamptz created_at
        timestamptz updated_at
    }
    food_categories {
        bigint id PK
        varchar slug UK
        varchar name
    }
    food_listings {
        bigint id PK
        bigint stall_id FK
        bigint food_category_id FK
        bigint created_by_user_id FK
        bigint source_listing_id FK
        varchar name
        text description
        text image_object_key
        varchar listing_type
        numeric price
        varchar availability_status
        boolean is_active
        timestamptz availability_verified_at
        timestamptz starts_at
        timestamptz ends_at
        varchar category_name_snapshot
        varchar stall_name_snapshot
        timestamptz duplicate_confirmed_at
        timestamptz created_at
        timestamptz updated_at
        timestamptz deleted_at
    }
    food_listing_meal_times {
        bigint food_listing_id PK, FK
        varchar meal_time PK
    }
    food_price_authorizations {
        bigint id PK
        bigint food_listing_id FK
        bigint vendor_user_id FK
        bigint administrator_user_id FK
        numeric expected_price
        numeric authorized_price
        timestamptz expires_at
        timestamptz used_at
        timestamptz revoked_at
        timestamptz created_at
        timestamptz updated_at
    }
```

A listing has at least one meal-time classification at publication. That minimum is a transactional application rule. The unique approval links permit an independently created account or stall to exist without a registration request.

The `source_listing_id` relationship identifies the permanent offering that an active temporary publication replaces for recommendations, including through earlier copied periods. Both listing rows survive expiry. The `users` and assignment statuses let Laravel check whether at least one eligible vendor remains assigned to a stall. These rules use the fields shown here and the [database design](DATABASE_DESIGN.md).
