# BudgetBite production readiness

## Initial audit

| Area | Initial status | Evidence and implementation plan |
| --- | --- | --- |
| Guest homepage, categories and budget | Complete | The Inertia catalog uses Laravel queries. The recommendation engine uses integer cents and excludes unavailable items and closed stalls. Preserve the homepage and add persistent images. |
| Student images and catalog error recovery | Partially complete | The menu renders placeholders and refreshes the catalog. Supply public image URLs and make failed loads retryable. |
| Login and vendor registration | Complete | Breeze sessions, rate limiting, Laravel password hashing, role checks and administrator review routes are in place. |
| Vendor and administrator mail | Needs production configuration | Invitations and resets use the configured TLS mailer. Delivery needs a real sender and production smoke test. |
| Stall accounts and assignments | Complete | Assignment writes lock the stall and vendor. Both must be free before assigning. |
| Vendor dashboard | Partially complete | The assigned-stall page exists. Add menu, availability, schedule and closure controls. |
| Staff listings, closures, hours, price approval and assistance | Missing | Models and schema are present. Add authorized routes and transactional writes. |
| Stall registration review and administrator summary | Missing | Add vendor applications, an atomic approval and first assignment, and an administrator operations dashboard. |
| Food image storage | Missing | Complete the existing Laravel S3 configuration, validate uploads, and use public read URLs. |
| Supabase PostgreSQL | Needs production configuration | Verify the live schema and browser-role grants read-only. Keep secrets server-side and use the existing session pooler. |
| Railway deployment | Missing | Add a Docker build, Apache entry point, health route configuration, and deployment runbook. |

The catalog write path and session authorization run server-side. The obsolete meal-time model was removed and the historical schema is retained. The listing path shares a stall authorization and transaction helper. Runtime storage failures are returned as generic upload errors without including access keys or endpoint exception details.

## Read-only production inspection

Project `zpkfsaamwfynjplgtpqb` returned all seven repository migrations, five demo stalls, 40 demo listings, and six demo accounts in a read-only PostgreSQL transaction. Foreign keys and indexes were present on the inspected business tables. The inspected tables had no SELECT, INSERT, UPDATE, or DELETE grants to `anon` or `authenticated`. Row-level security was off on those tables. The Storage catalog contained zero buckets. No migration or reseeding is required for this release.

The updated Laravel catalog response also returned all 40 live listings across Meals, Snacks, and Drinks with demo mode disabled.

Public deployment still requires an approved Storage bucket, production variables and mail, and live verification. The session pooler uses a privileged database role in the existing configuration. A separately approved least-privilege Laravel runtime role would reduce the impact of an application credential disclosure.
