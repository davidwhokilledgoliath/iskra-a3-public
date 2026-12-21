# A3 release preparation and rollback

The Assignment 3 technical implementation is frozen on the existing staging environments. OpenAPI v0.4 is the final technical contract for the demonstration. The subsequent preparation notes describe historical checkpoints. Current tests, contributions and limitations are recorded in the [technical closure summary](A3-TECHNICAL-CLOSURE.md). Production promotion is a separate release.

## Required confirmation

Confirm OpenAPI v0.4 (exactly four partner operations), recipe context/import, 20 ingredients/100 servings, exact metric conversions, five-minute single-use codes, 24-hour current-teacher grants, directional application keys, code-possession identity assumption and one immutable analysis per activity. Legacy seven-day workshop codes remain Cláudia's contribution but are NOT integration credentials. Use the secure cooking-page code instead. Recipe edits after import can cause a version conflict; create a new activity for a replacement confirmed analysis. No SSO or student data exchange is claimed.

## Security and source baseline

Cláudia's two branch heads are preserved as ancestors of the integration branch; her PRs and main are not merged or changed. The new schema is structure-only. The older two SQL exports contain user/student records and password hashes. Historic database configuration also had literal connection settings; the feature branch replaces that file with environment-only configuration. Git history is not rewritten: the owner must review/rotate any historical credential that was real, before release. Never publish those dumps or copy them into the web root. No claim is made that historical records are fictitious.

Role routes now require a live database-backed identity/role; legacy role-only login is disabled, cookies are secure/HttpOnly/SameSite=Lax and login rotates the session ID. Integration teacher actions have CSRF checks. This is focused hardening, not certification of every legacy student/profile workflow. Keep the staging environment isolated and use fictitious accounts/data.

## Alwaysdata staging sequence — NOT executed

1. With delegated access, inspect the existing document root, PHP version/extensions, database schema, backup capability and environment setup. Do not copy the repository wholesale or change other sites.
2. Select an isolated staging directory/site and database, within available free resources. Stop for owner approval if this requires a paid resource. PHP requires PDO PostgreSQL, cURL and mbstring. Keep HTTPS verification enabled and verify both directions, including external callback timing on the hosting plan.
3. For an EMPTY test database only, apply schema_alwaysdata_updated.sql with psql and the required schema-owner prerequisite. The dump includes psql meta-commands and owner statements; do not treat it as an upgrade migration or import it over a live database. For an existing database, inspect structure first and apply only the approved additive migrations, with a backup and ON_ERROR_STOP.
4. Apply data/migrations/0000_application_schema_compatibility.sql (existing PHP's omitted goals/guidelines/materials columns), then 0001_partner_integration.sql. Both are transactional; neither was executed in production. Review the current DB role's least privilege before activation.
5. Populate server environment configuration from .env.example via the hosting controls. If needed, use a private PHP auto_prepend_file based on ops/php-bootstrap.example.php, outside the document root with mode 0600. The sample contains placeholders only. Confirm the settings are available to both web PHP and authorised migration tooling; never use phpinfo on a public site.
6. Configure a separate random secret for each direction: Iskra inbound = NutriFlow ISKRA_OUTBOUND_KEY; Iskra outbound = NutriFlow ISKRA_INBOUND_KEY. Origins are HTTPS origins without a trailing slash/path. Use the same public NutriFlow application origin for the browser fragment handoff and the API origin for callbacks. Do not reuse the database password or OpenAI key. Enable integration only after both migrations/configurations exist.
7. Run node ops/package-release.mjs locally. It prepares output/release and DOES NOT upload anything. Upload only that allowlisted artifact to the approved staging document root; keep SQL/docs/tests/dependencies/runtime/private settings outside it. Test root and API .htaccess rewrites and denial of config, dumps, tests and dotfiles. PHP built-in-server testing does not validate Apache rewrites.
8. Re-run the end-to-end acceptance checklist with fictitious accounts against real staging URLs: login, ownership/role denial, save recipe, fragment launch/import, lookup, review, confirm, results display, feedback, expiry, retry/idempotency and diary isolation. Verify Supabase URLs for the independent staging frontend. Obtain both reviews and explicit production migration/deployment approval before promoting any artifact.

## Rollback — authorisation required

Before release, save both deployed artifact versions, private configuration backup, Worker version and database backup/checksums. If acceptance fails, disable both integration flags first, restore the previous approved PHP artifact and Worker version, and preserve the additive database tables and confirmed records. Do not delete data to roll back UI/code. The new server database configuration must remain securely configured even when reverting a deployment; do not reintroduce a historical credential into source. Any restore/destructive migration needs a separate owner decision and tested backup. Key rotation requires a fresh pair of secrets and fresh codes; expire/revoke previous grants only through an approved operation. Do not roll back other sites.

## Evidence and limits

The committed tests/integration runner executes the actual PHP forms, password login/PDO and NutriFlow service/HTTP adapter over real loopback HTTPS and isolated PostgreSQL engines. It validates v0.4 messages and covers timeout/failure recovery, isolation, duplicate rejection and durable feedback. Existing native PHP assertion scripts also run. No production/native PostgreSQL concurrency, Alwaysdata rewrite behaviour or deployed Supabase identity was verified by those tests.

Platform references checked during preparation: [Alwaysdata PHP configuration](https://help.alwaysdata.com/en/docs/web-hosting/languages/php/configuration/), [Apache .htaccess](https://help.alwaysdata.com/en/docs/web-hosting/sites/http-servers/htaccess-file/), [PHP/session troubleshooting](https://help.alwaysdata.com/en/docs/web-hosting/languages/php/troubleshooting/), and [Cloudflare secret/environment configuration](https://developers.cloudflare.com/workers/wrangler/configuration/).


## Verified hosting preparation — 14 December 2026

- Dedicated SSH access verifies the owner-supplied official ED25519 fingerprint before connecting. No password fallback or host-verification bypass is used.
- Production metadata: document root `/home/iskra/www`, PostgreSQL 17.12; nine existing application tables and no integration tables. CLI PHP 8.5.13 has PDO PostgreSQL, cURL, mbstring and OpenSSL. This does not establish the web PHP version or Apache rewrite behaviour.
- Deployed cooking pages match main after source/EOL normalisation. The deployed root login contains GET-triggered session destruction and corrected role paths. The feature branch preserves password login, nested role redirects and explicit sign-out, without copying implicit logout on GET. Sign-out now requires a CSRF-protected POST; GET presents confirmation.
- The current deployed database password differs from the historical repository literal, compared in memory without exposing either value. This does not prove that the historical credential is revoked everywhere. Existing configuration permissions still require review before a public release; do not copy credentials into the artifact.
- The 14 December backup restored into a private, in-memory local PostgreSQL engine: nine tables, nine COPY blocks and zero orphan ingredients. No backed-up rows were written to disk or uploaded to staging. This verifies logical restoration with PGlite, not a native PostgreSQL disaster-recovery drill or concurrent transaction behaviour.
- Alwaysdata Free capacity was inspected: 1 GB disk, 256 MB RAM, 0.25 CPU; approximately 9.31 MB disk used. A new independent `iskra_a3_staging` database was created and TLS verified. It was checked empty before applying the structure-only schema, then migrations 0000 and 0001 atomically. Result: 12 tables, zero inserted records. The production database was not changed.
- Two independent random directional keys were generated outside Git and encrypted for the local Windows user. They are not yet installed in either hosted application. Do not copy their values into comments, commands or documentation.
- Cloudflare dashboard confirms Workers Free as the current plan; the account has one existing Worker and one Hyperdrive. No A3 Worker, Hyperdrive, deployment or subscription upgrade has been created.
- Supabase dashboard confirms the existing organisation is Free and shows one project. The separate `nutriflow-a3-staging` creation form was prepared; credential entry and final creation are an owner action. Do not reuse the production password, project or Hyperdrive.

### Remaining staging gates

Alwaysdata supports address path prefixes, but the free address restriction has not established a separate staging hostname. Do not activate `/a3-staging` with the current root-scoped session cookie and absolute redirects: prefix-aware routing/cookie isolation and the NutriFlow partner URL require a focused implementation and tests, or an approved independent hostname. No new site configuration was saved. The web PHP runtime, Apache API rewrite/Authorization forwarding, sensitive-path denials, native PostgreSQL concurrent behaviour and reciprocal hosted HTTPS acceptance remain unverified. These require the isolated site/artifact, not changes to production.

After the independent Supabase project exists: securely configure its database and Auth, apply versioned NutriFlow migrations to that staging project only, create a separate Hyperdrive, install directional keys and validate the staging configuration. Application deployment remains a separate release gate. No production migration, application deployment, main merge, A2 change or joint contract approval is implied by preparation.

### Additional regression evidence

The reciprocal local runner now passes 14 scenario groups plus the same 46 native PHP assertions, including authenticated login-page revisits, GET logout confirmation, rejection of forged logout and successful CSRF-protected logout. PHP lint and the 35-file allowlisted artifact package pass. No real OpenAI call or production-service acceptance is claimed.


### Updated isolated URL and prefix support

The empty site `https://iskra.alwaysdata.net/a3-staging/` now exists with independent root `/home/iskra/a3-staging/public/` and integration disabled. HTTPS checks return 403 for the empty site and 200 for the unchanged production login. No application files were uploaded. This supersedes the earlier unsaved-site/address blocker.

Use `ISKRA_BASE_PATH=/a3-staging` only for this site. The focused hosting helper scopes the session cookie and uses a distinct session name, builds role/sign-out redirects and links, and strips the configured prefix at the API boundary. Empty configuration retains root behaviour. NutriFlow uses the unchanged strict HTTPS origin plus optional validated `ISKRA_API_BASE_PATH=/a3-staging`. Both root and prefix runs pass 14 reciprocal scenario groups plus 46 native assertions each; cookie path/name and logout protection are asserted. All PHP lint and the 36-file allowlisted package pass. Configure the private bootstrap with the same base path; do not activate an application before runtime secrets and release approval.

The independent Free Supabase project was created by the owner; database preparation remains unverified. Automatic credential-read/preparation was blocked by the execution approval system without a specific reason. An owner-executed SQL Editor bundle is prepared outside Git. Directional keys remain encrypted locally, not installed. Web PHP/extensions, Apache API rewrites/Authorization forwarding, sensitive-path denials, native concurrent behaviour and hosted reciprocal acceptance still require the isolated deployed artifact and explicit deployment approval.


Supabase follow-up verified: the owner executed the staging-only bundle successfully. The independent project dashboard now shows ten application tables plus meal_totals, both educational tables protected by enabled RLS/worker_owner for nutriflow_app, and an empty educational_recipes table. Schema preparation is complete; dedicated Worker login/Hyperdrive and hosted secrets/application connectivity are still pending. No production operation was performed.
