# Deploy BudgetBite to Railway

## Before deployment

1. After GitHub approval, push the reviewed commit to `karleYius/BudgetBite` on `main`.
2. Use the existing `food-images` bucket in Supabase project `zpkfsaamwfynjplgtpqb`. Its expected settings are public downloads, a 5 MiB limit (5,242,880 bytes), and `image/jpeg`, `image/png`, and `image/webp`. Keep browser roles without write and listing policies. In **Storage → Configuration → S3**, copy the displayed endpoint and region. After credential approval, generate an S3 Access Key ID and Secret Access Key and save them in a password manager. Add both directly to Railway's server variables. These keys are separate from the database password and Supabase API keys. [Supabase bucket access](https://supabase.com/docs/guides/storage/buckets/fundamentals) · [Supabase S3 authentication](https://supabase.com/docs/guides/storage/s3/authentication)
3. After Railway approval, create a Railway service from the GitHub repository and select `main`. The root Dockerfile builds TypeScript and Vite assets and runs Laravel through Apache. Leave the default start command and configure `/up` as the healthcheck if Railway has not loaded it from `railway.toml`. [Railway Docker builds](https://docs.railway.com/builds/dockerfiles) · [Railway healthchecks](https://docs.railway.com/deployments/healthchecks)
4. Under **Settings → Networking → Public Networking**, generate a domain. Set `APP_URL` to its exact HTTPS origin. Railway supplies `PORT`; Apache binds to it. Finish entering the variables below before starting or redeploying. [Railway public networking](https://docs.railway.com/networking/public-networking)

## Railway variables

In Railway, open the BudgetBite service and select **Variables** to add the entries below. Keep the service on GitHub branch `main` and leave the pre-deploy command empty. Use the **Deployments** tab to inspect the build and runtime logs after the approved rollout.

### Configuration values

| Variable | Value or source |
| --- | --- |
| `APP_ENV`, `APP_DEBUG` | `production`, `false` |
| `APP_URL` | Public Railway HTTPS origin, with no trailing slash |
| `DB_CONNECTION`, `DB_PORT`, `DB_DATABASE`, `DB_SSLMODE` | `pgsql`, `5432`, `postgres`, `require` |
| `DB_HOST`, `DB_USERNAME` | Copy the existing Supabase session-pooler host and username from **Connect → Session pooler** |
| `SESSION_DRIVER`, `SESSION_SECURE_COOKIE`, `SESSION_ENCRYPT`, `SESSION_SAME_SITE` | `database`, `true`, `true`, `lax` |
| `CACHE_STORE`, `QUEUE_CONNECTION` | `database`, `sync` |
| `LOG_CHANNEL`, `LOG_LEVEL` | `stderr`, `warning` |
| `FOOD_IMAGE_DISK`, `AWS_BUCKET`, `AWS_USE_PATH_STYLE_ENDPOINT` | `s3`, `food-images`, `true` |
| `AWS_ENDPOINT`, `AWS_DEFAULT_REGION` | S3 endpoint and region from the Supabase Storage configuration page |
| `AWS_URL` | `https://zpkfsaamwfynjplgtpqb.supabase.co/storage/v1/object/public/food-images` |
| `MAIL_MAILER`, `MAIL_SCHEME` | `smtp` and the provider's TLS scheme |
| `MAIL_HOST`, `MAIL_PORT` | Approved SMTP provider's host and port |
| `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | Verified sender address and `BudgetBite` |

### Server-only secrets

| Variable | Value or source |
| --- | --- |
| `APP_KEY` | Keep the existing Railway key if already set. For a new service, generate it once with `php artisan key:generate --show` in a private terminal and enter it directly in Railway. |
| `DB_PASSWORD` | Existing Supabase database password |
| `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY` | Supabase S3 key pair created in **Storage → Configuration → S3** |
| `MAIL_USERNAME`, `MAIL_PASSWORD` | Approved SMTP provider login |

Leave `DB_URL`, `VITE_DEV_SERVER_URL`, and `SESSION_DOMAIN` unset. Laravel reads its DB configuration on the server and uses the existing Supabase session pooler. The release does not require a worker, scheduler, or Railway volume. [Railway variables](https://docs.railway.com/variables) · [Supabase Laravel connection](https://supabase.com/docs/guides/getting-started/quickstarts/laravel)

## Verification after the approved deployment

1. Open `/up` over HTTPS, then verify the homepage, static assets, a page refresh, and a mobile viewport. Check the HTTP origin redirects to HTTPS.
2. Confirm that the public catalog shows database listings, categories and eligible food within the entered budget. Check stock, remaining budget, closing boundaries and temporary closures.
3. Verify Laravel login for approved operator accounts and securely save any credentials in your password manager. Check that a vendor can access only the assigned stall and cannot open administrator pages.
4. Verify persistent vendor, administrator and image writes only after separate approval for production test records. Test closure and reopening, vendor listing stock and price updates, assistance, and image upload, replacement and removal. Verify that a public image can be read by URL.
5. In the Railway service shell, `php artisan migrate:status` is a read-only check. Review and approve pending migrations separately before using `php artisan migrate --force` in that environment.

### Stall change history

Stall change history defaults to disabled. After separately approving and applying the migration that creates `stall_audit_entries`, set `STALL_AUDIT_ENABLED=true` on the web service and deploy the variable change. Administrators can then review newly recorded schedule changes and temporary closures from **Cafeteria operations → Review stall change history**. Earlier edits are outside the history.
6. Check Railway logs for exceptions and verify no credentials or internal error details appear. Keep public access closed until the approved smoke checks pass.
