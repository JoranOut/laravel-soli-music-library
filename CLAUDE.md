# Laravel Soli Music Library

## Deployment

- **Always ask before deploying.** Never trigger the deploy workflow without explicit user confirmation.

The deploy script is the one from `laravel-soli-administration` with `muzitheek.soli.nl` filled in; that repo's `CLAUDE.md` explains it under "Deploy". Keep the two in step. `scripts/deploy/test-deploy-rollback.sh` is identical in both repos and runs first in the tests workflow. In short: back up the database, migrate, swap `staging` to `current`, warm caches, health-check, and roll back the code (never the database) on any failure after the swap. The deploy refuses to start while `CACHE_STORE=file` is set in the shared `.env`, or while `.deploy-state` says an earlier deploy died after the swap; inspect the server, then delete that file.

## In-app updates (Antagonist)

The same mechanism as in `laravel-soli-administration`; that repo's `CLAUDE.md` explains it under "In-app updates". Keep the two in step. `deploy.yml` stays for the Hetzner VPS until the move is done.

- `release.yml` publishes `muzitheek-nightly.<commit count>.zip` as release `nightly.<count>` (named like the WordPress nightlies; releases before this were `r<count>`) after every merge to main, and keeps the newest 14. Nightlies are pre-releases. Auto-merge pushes trigger nothing, so a successful `tests` run on a pull request starts it and it waits for that merge. A nightly run and manual dispatch catch anything missed.
- Stable releases: push a tag `v<major>.<minor>.<patch>` on a commit that is on main, and `release.yml` publishes `muzitheek-v<version>.zip` as release `v<version>`. Stable releases are never pruned.
- `UPDATE_CHANNEL` (`stable`, the default, or `nightly`) picks what a server installs, and `ReleaseOrder` refuses to offer a downgrade. `app:update --tag=` skips that check for a rollback. Admin's `CLAUDE.md` explains both.
- `/admin/updates` is for the `admin` session role only (`EnsureUserIsAdmin`). The button queues an `AppUpdate`, `app:update --pending` installs it, and the page polls its progress.
- Layout under `UPDATE_ROOT`: `releases/<tag>/`, `shared/.env`, `shared/storage/` and `current -> releases/<tag>`, with the web root pointing at `current/public`.
- Cron on the server: `* * * * * cd <UPDATE_ROOT>/current && php artisan schedule:run`. Unlike admin, the scheduler does not drain a queue, because this app queues no jobs.

## PHP version

`.php-version` holds the PHP patch production must run at least. This app shares its Hetzner server, and that server's PHP, with `laravel-soli-administration`, so keep both pins equal; the setup is identical and documented in that repo's `CLAUDE.md` under "PHP version". In short: CI reads the pin, `scripts/check-php-version.sh` keeps Sail, `config.platform.php` and the workflows in line with it, Renovate bumps the patch, and the deploy refuses a server running an older PHP.

## Webhook

`POST /api/webhooks/admin` (`VerifyWebhookSignature`, then `WebhookController`) handles `catalog.updated` and `assignment.changed`. Nothing sends it yet: the administration app has no sender on any branch, and PLAN.md lists the sender as Phase 10.

A sender signs a timestamp together with the body:

- `X-Webhook-Timestamp`: Unix seconds, digits only.
- `X-Webhook-Signature`: `sha256=` + hex `hash_hmac('sha256', "{timestamp}.{raw body}", SOLI_ADMIN_WEBHOOK_SECRET)`.

The receiver rejects a timestamp more than `SOLI_ADMIN_WEBHOOK_TOLERANCE` seconds (default 300) from its own clock, in either direction, and accepts each signature once (`Cache::add`, so the cache store must be shared across workers). A sender that retries must re-sign with a new timestamp.

`SOLI_ADMIN_WEBHOOK_ALLOW_LEGACY_SIGNATURE` (default `true`) keeps the old scheme alive: no timestamp header, signature over the body alone, replayable forever. A request that carries a timestamp header always goes through the new check. The end state is the flag set to `false`. Since nothing sends the old scheme today, you can set it to `false` on the next deploy. Once a sender exists, deploy in this order: this receiver, then the sender with timestamps, then the flag to `false` and `php artisan config:cache`. Then remove the flag and the legacy branch from the code.

## Composer and security updates

Same setup as `laravel-soli-administration`; that repo's `CLAUDE.md` explains it under "Composer cooldown", "Security updates in Renovate" and "Security release not yet on Packagist". In short: Composer and Renovate both withhold versions younger than 3 days, security fixes included. For a fix stuck before Packagist, add a `vcs` repository in one PR and open the revert PR straight away. Any cleanup left over from the wait, such as advisory IDs under `config.audit.ignore`, goes in that revert PR. Never ignore an advisory to get around a stuck release.
