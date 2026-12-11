# BudgetBite database decisions

## Accounts and authority

Students are anonymous. Laravel Breeze continues to handle login and password reset for approved vendors and administrators. A checked role on `users` and Laravel policies are sufficient for two staff roles. Public vendor registration is a request with an approval history. Approval or direct administrator creation establishes the vendor account. Suspension is an independent account state and applies to existing sessions as well as new logins. The initial administrator must come from a trusted setup path.

Each stall may have one current vendor account, and each vendor account may be assigned to one stall at a time. Workers at a stall use the same account, so activity is attributed to that account. Suspension removes access while leaving the assignment in place. An administrator can end that assignment and assign a replacement.

Menu assistance is a lightweight request with a handler and resolution. For price edits by an administrator, record an explicit, expiring, single-use vendor authorization that names the administrator, listing, old price and proposed price. This adds one table and preserves evidence of consent. The application must enforce grant consumption, account eligibility and concurrent price-edit behavior. Initial publication of a priced listing remains a vendor action.

## Publication and history

Permanent and temporary listings share catalog and availability fields. Permanent rows have no publication window. Each temporary row contains a complete copy of the values needed for its own period. Reusing a permanent item or archived temporary offering copies its editable content and meal times into a new row with a new ID, a new time window and independently set stock and price. The source link records provenance. Edits to an original menu item cannot change a copied publication.

An archive is a query over expired temporary rows. The publication window controls when an offering drops out of recommendations, even if there is no scheduled job. Preserve only the final state of each period, including its price, images, labels, classifications and stock verification. Editing a still-current period replaces its current details.

An enabled temporary publication within its date window replaces its same-stall permanent ancestor in recommendations. It contributes its own values, including stock and price. The permanent row returns to ordinary eligibility checks at expiry if no other active replacement applies. Both records are preserved. Source lineage determines replacement. Genuinely distinct listings with the same name can still be recommended independently after vendor confirmation.

Food availability changes persist. Changing the stock status updates `availability_verified_at`. A separate **Confirm Availability** action refreshes it even when the stock status stays the same. Price, description and image edits leave verification intact. Treat 72 elapsed hours since verification as stale. Items with no verification are unverified. Both can remain candidates if available and otherwise eligible. Out-of-stock items are excluded regardless of verification age.

## Classification, operating hours and recommendations

Food categories are administrator-managed and describe what a food is. Fixed meal-time labels describe when it fits and are stored as a small relational mapping so a listing can suit both breakfast and lunch. The two uses of “snacks” can coexist independently.

The campus timezone is `Asia/Manila` and prices use Philippine pesos (`PHP`), displayed as ₱. The design assumes a single campus. Store weekly hours as local wall-clock windows and period and closure boundaries as time-zone-aware instants. Schedule rows describe regular hours. Closure records override those hours until they end or are manually reopened. Reopening returns control to the weekly schedule and leaves stock as recorded. The design uses indexed candidate lookups and avoids a precomputed open flag that could drift.

Rank combinations containing only recently verified listings first. The proposed two-group ranking puts any combination with a stale or unverified listing in the second group. Sort each group by ascending total price and then by sorted listing IDs. Apply the same ordering across the first five results and subsequent pages. Keep same-stall mode as the default and make multi-stall an explicit request option. Compute combinations using current prices when the feature is implemented.

## Approval before Phase 3

1. Confirm the one-time authorization workflow for administrator price edits and vendor publication of newly priced offerings.
2. Confirm the overlap edge cases. The proposal uses the latest start, then greatest listing ID, when multiple active copies share a permanent ancestor. It selects the replacement before applying stock and student filters. If that replacement is out of stock or filtered out, the original stays suppressed for the replacement period.
3. The proposal uses two freshness groups and one campus. Confirm whether stale and unverified combinations need separate groups or whether multiple campuses are in scope.

Review the [schema](DATABASE_DESIGN.md) and [ERD](ERD.md) together before approving implementation.
