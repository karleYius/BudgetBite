# Deploy BudgetBite to Railway

## Before deployment

1. After GitHub approval, push the reviewed commit to `karleYius/BudgetBite` on `main`.
2. After Storage approval, open Supabase project `zpkfsaamwfynjplgtpqb`. In **Storage**, create a public bucket named `food-images`. Set its size limit to 5 MB and allow JPEG, PNG and WebP. Public access is used for downloading images by URL. Keep browser roles without write and listing policies. In **Storage → Configuration → S3**, enable S3 and store the generated access credentials securely. [Supabase bucket access](https://supabase.com/docs/guides/storage/buckets/fundamentals) · [Supabase S3 authentication](https://supabase.com/docs/guides/storage/s3/authentication)
3. After Railway approval, create a Railway service from the GitHub repository and select `main`. The root Dockerfile builds TypeScript and Vite assets and runs Laravel through Apache. Leave the default start command and configure `/up` as the healthcheck if Railway has not loaded it from `railway.toml`. [Railway Docker builds](https://docs.railway.com/builds/dockerfiles) · [Railway healthchecks](https://docs.railway.com/deployments/healthchecks)
4. Under **Settings → Networking → Public Networking**, generate a domain. Set `APP_URL` to its exact HTTPS origin. Railway supplies `PORT`; Apache binds to it. Finish entering the variables below before starting or redeploying. [Railway public networking](https://docs.railway.com/networking/public-networking)

## Railway variables

| Variable | Value or source |
| --- | --- |
| `APP_ENV`, `APP_DEBUG` | `production`, `false` |
| `APP_KEY` | Generate once using `php artisan key:generate --show` in a private local terminal and enter it directly in Railway. Keep it stable across releases. |
| `APP_URL` | Public Railway HTTPS origin, with no trailing slash |
| `DB_CONNECTION`, `DB_PORT`, `DB_DATABASE`, `DB_SSLMODE` | `pgsql`, `5432`, `postgres`, `require` |
| `DB_HOST`, `DB_USERNAME`, `DB_PASSWORD` | Existing Supabase session-pooler settings from **Connect** and the stored database password |
| `SESSION_DRIVER`, `SESSION_SECURE_COOKIE`, `SESSION_ENCRYPT`, `SESSION_SAME_SITE` | `database`, `true`, `true`, `lax` |
| `CACHE_STORE`, `QUEUE_CONNECTION` | `database`, `sync` |
| `LOG_CHANNEL`, `LOG_LEVEL` | `stderr`, `warning` |
| `FOOD_IMAGE_DISK`, `AWS_BUCKET`, `AWS_USE_PATH_STYLE_ENDPOINT` | `s3`, `food-images`, `true` |
| `AWS_ENDPOINT`, `AWS_DEFAULT_REGION` | S3 endpoint and region from the Supabase Storage configuration page |
| `AWS_URL` | Public bucket base URL, ending in `/storage/v1/object/public/food-images` |
| `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY` | Server-only Supabase S3 credentials |
| `MAIL_MAILER`, `MAIL_SCHEME` | `smtp` and the provider's TLS scheme |
| `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD` | Approved SMTP provider configuration |
| `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | Verified sender address and `BudgetBite` |

Use Railway's service variables to hold secrets. Leave `DB_URL`, `VITE_DEV_SERVER_URL`, and `SESSION_DOMAIN` unset. Laravel reads its DB configuration on the server and uses the existing Supabase session pooler. The release does not require a worker, scheduler, or Railway volume. [Supabase Laravel connection](https://supabase.com/docs/guides/getting-started/quickstarts/laravel)

## Verification after the approved deployment

1. Open `/up` over HTTPS, then verify the homepage, static assets, a page refresh, and a mobile viewport. Check the HTTP origin redirects to HTTPS.
2. Confirm that the public catalog shows database listings, categories and eligible food within the entered budget. Check stock, remaining budget, closing boundaries and temporary closures.
3. Verify Laravel login for approved operator accounts and securely save any credentials in your password manager. Check that a vendor can access only the assigned stall and cannot open administrator pages.
4. Verify persistent vendor, administrator and image writes only after separate approval for production test records. Test closure and reopening, listing stock and price approvals, assistance, and image upload, replacement and removal. Verify that a public image can be read by URL.
5. In the Railway service shell, `php artisan migrate:status` is a read-only check. No migration is pending for this release. If a later release proposes a migration, review and approve it separately before using `php artisan migrate --force` in that environment.
6. Check Railway logs for exceptions and verify no credentials or internal error details appear. Keep public access closed until the approved smoke checks pass.
