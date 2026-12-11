# Authentication and account operations

## Vendor applications and review

Students can browse without an account. Administrators create vendor accounts from **Vendor accounts** at `/admin/vendors`, using the vendor's name and email. The password setup link is sent after the account is committed. Public vendor applications are closed. The existing review route remains available to administrators for historical applications.

An eligible administrator signs in at `/login` and opens **Vendor applications** at `/admin/vendor-applications`. Approval rechecks the request under a database row lock, creates one vendor account and records the reviewing administrator and time. An email conflict requires manual review. Rejection keeps the request and decision record. The administrator can resend setup mail from the Approved tab when the vendor has yet to complete setup and the mailbox still matches the application.

Password setup and recovery use Laravel's password broker. The current configuration allows 60 minutes to redeem a link and has a 60-second issuance cooldown. The token is stored as a hash and is consumed after a successful password update. Use the setup link to choose a password, then sign in. Completing setup confirms the approved vendor's application mailbox. There is no additional email-verification gate on staff sign-in.

## Provision the first administrator

After the approved schema is available and mail is configured, an authorized deployment operator can run:

```powershell
php artisan budgetbite:provision-administrator operator@example.invalid --name="Campus Operator"
```

Replace the example address with the operator-approved mailbox. The command creates one explicit administrator account and sends a password setup link. Accounts already using the address are left intact, including soft-deleted records. The command refuses to provision another administrator while a non-deleted administrator exists. Keep access to the server console and deployment credentials limited to trusted operators.

If the command reports that the administrator was created but email was unavailable, correct the mail configuration and request a link through **Forgot password** after the broker cooldown. The account already exists. The provisioning command never prints a password or a setup link. The default database seeder provisions no accounts.

If a pre-Phase 3A database has users, review their identities and assign valid roles as part of an approved migration or transfer plan. Audit canonical email collisions before applying the Phase 3A constraints.

## Suspend and reactivate vendors

Administrators can suspend and reactivate vendors from **Vendor accounts**. The page uses the CSRF-protected POST endpoints `/admin/vendors/{vendor}/suspend` and `/admin/vendors/{vendor}/reactivate`. Each action can be repeated safely. Suspension records `suspended_at`, revokes the vendor's current sessions, remember-me cookies and password setup tokens, and revokes outstanding unexpired price authorizations granted by that vendor. Reactivation clears the suspension and requires a fresh login. Existing vendor accounts, applications and assignments are preserved.

Server-side account checks apply to password login and authenticated web requests. Sessions created before this release require a fresh sign-in. Logout invalidates the current session, rotates the CSRF token and rotates the remember token, which also revokes older staff sessions for that account.

Use the `StallPolicy` when adding stall features. Eligible vendors can manage an assigned, undeleted stall while their assignment is current. Each vendor's eligibility is evaluated independently. Administrators can manage assignments. Future mutations should recheck eligibility and assignment inside the transaction when concurrent changes are possible.

## Deployment and verification

Use a trusted public HTTPS `APP_URL`, secure session cookies, a strong app key, production debug settings, and a direct mail transport with an authorized sender. See [Project setup](PROJECT_SETUP.md) for configuration names. Ensure proxies and access logs redact or omit reset URLs. Use a trusted mail transport that does not capture message contents in application logs.

Run the full PHPUnit suite locally with `pdo_sqlite` enabled. The tests use in-memory fixtures and faked notifications. For production readiness, verify the original PostgreSQL migrations on an isolated deployment-equivalent database after migration approval. With two independent PostgreSQL connections, test competing approve/approve and approve/reject requests, user email insertion racing approval, duplicate pending inserts through the partial index, parallel first-administrator commands with different addresses, and parallel token redemption or resend. Check final row counts, audit fields, and notification counts. Exercise mail delivery and password setup against a controlled staging mailbox.
