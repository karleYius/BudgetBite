# Authentication and account operations

## In-person vendor onboarding

Students can browse without an account. Prospective vendors contact an administrator in person. The administrator creates the account from **Vendor accounts** at `/admin/vendors` using the vendor's name and Gmail address, then creates or assigns the stall at `/admin/stalls`. Only administrators can perform these actions. The setup email is requested after account creation, and administrators can resend it from **Vendor accounts**. Historical application records remain in the database.

Password setup and recovery use Laravel's password broker. Links expire after 60 minutes and have a 60-second issuance cooldown. Laravel stores the token as a hash and consumes it after a successful password update. Completing setup confirms the vendor's mailbox.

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

### Mailtrap Email Sandbox

Use a local or staging BudgetBite instance with a test database. In Mailtrap, open **Email Sandbox → Sandboxes**, select the existing sandbox, then open **Integration → API**. Copy the inbox ID from the sample send URL. Obtain a token with access to that sandbox from **Settings → API Tokens**. Keep it in your password manager and enter it directly in the test environment's variables. [Mailtrap Sandbox setup](https://docs.mailtrap.io/email-sandbox/setup/sandbox-api-integration) · [Mailtrap API send example](https://github.com/mailtrap/mailtrap-docs/blob/main/api-docs/README.md#testing-with-email-sandbox)

| Variable | Value |
| --- | --- |
| `MAIL_MAILER` | `mailtrap_sandbox` |
| `MAILTRAP_SANDBOX_API_TOKEN` | Private sandbox API token |
| `MAILTRAP_SANDBOX_INBOX_ID` | Numeric inbox ID from Mailtrap |
| `MAILTRAP_SANDBOX_ENDPOINT` | Optional. Default: `https://sandbox.api.mailtrap.io/api/send`. For an EU sandbox, use `https://sandbox.api.eu.mailtrap.io/api/send`. |
| `MAIL_FROM_ADDRESS` | Test sender address, for example `staff@example.test` |
| `MAIL_FROM_NAME` | `BudgetBite` |
| `APP_URL` | Base URL of the test instance so the links point to that instance |

These names work in a local environment or a dedicated Railway test service. Use the Sandbox API integration screen to confirm which host your inbox uses. BudgetBite appends the inbox ID to the endpoint and accepts only the two Sandbox HTTPS endpoints above. SMTP variables are unused by this transport. If the existing mailer stays selected, BudgetBite continues to use it.

1. Create a test vendor from **Vendor accounts**. Open the Sandbox inbox and confirm the captured message uses the test vendor's address and points to the test instance.
2. Submit **Forgot your password?** for a different existing test account, or wait for the existing 60-second resend cooldown. Open the captured message and use the link to set a password for that test account.

The Sandbox captures both messages in Mailtrap. Use it for test accounts because the captured messages contain usable password links for the test environment. The public reset page gives a generic response to protect account privacy. If no message appears, check for a sanitized `Mailtrap Sandbox delivery failed` warning or use the administrator's **Resend setup link** action to confirm whether the transport accepted the request.

Run the full PHPUnit suite locally with `pdo_sqlite` enabled. The tests use in-memory fixtures and faked notifications. Verify concurrent duplicate vendor creation, competing assignments, parallel first-administrator commands, and parallel token redemption or resend on an isolated PostgreSQL database. Exercise mail delivery and password setup against a controlled staging mailbox.
