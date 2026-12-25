# RevenueHunt WordPress / WooCommerce Plugins — Single Source

One source of truth for both distributions of the **Product Recommendation Quiz**:

| Artifact | Slug | Distribution |
|---|---|---|
| WP Plugin (eCommerce) | `product-recommendation-quiz-for-ecommerce` | wordpress.org (free) |
| WooCommerce Extension | `product-recommendation-quiz-for-woocommerce` | woocommerce.com (free) |

Both plugins are ~identical thin wrappers that enqueue `embed.js` and drive the
WooCommerce OAuth/token flow. They used to be maintained as two drifting copies;
this repo collapses them into **one source that builds two artifacts**.

## Layout

```
src/                 # canonical PHP source (authored in the eCommerce identity)
shared/              # changelog, LICENSE, languages (.pot)
targets/<key>/       # per-distribution config (target.json) + readme + listing assets
tools/build.php      # one source -> build/<slug>/ artifacts
tests/               # PHPUnit characterization suite (Brain Monkey, no Docker needed)
deploy/              # deploy SOPs for each pipeline
```

The eCommerce artifact is a near-identity copy of `src/`. The WooCommerce
artifact is a deterministic transform: a few scoped token substitutions
(slug, class prefix, function prefix, `channel`, plugin name) plus the two
WC-only plugin headers. See `targets/*/target.json`.

## Commands

The test and lint tooling needs PHP 8.4.1 or later (PHPUnit 13); CI runs PHP 8.5. That is only
for development: the plugins themselves still run on PHP 7.4+ and WordPress 6.0+, and the
build (`tools/build.php`) needs no Composer packages.

```bash
composer install      # dev deps (phpunit, brain/monkey)
composer test         # run the characterization suite (before AND after every change)
composer build        # build both artifacts into build/<slug>/
php tools/build.php woocommerce   # build a single target
```

## V2 mode (3.0.0)

The monolith selects the mode at first connect; the `prq_v2_connection` option is
absent for V1 stores. The monolith can switch an existing V1 store only by matching
its stored shop hashid. Switching back removes the V2 connection and its order
webhooks, retaining the V1 options, published V2 content and picked metafields.
The shared wire specification is [CONTRACT.md](../../v2/docs/woocommerce/CONTRACT.md).

V2 provisioning uses the WooCommerce-authenticated `wc/v3/prq_set_token` route and
requires a store administrator (`manage_options`, `PRQ_ADMIN_CAPABILITY`), not a Shop
Manager's `manage_woocommerce`. V1 uses the same route. The admin iframe
receives a server-minted, 60-second HS256 launch token.

V2 WordPress submenus come from the public `<admin_url>/api/admin-nav` endpoint,
with `platform=woocommerce` and the WordPress locale. Validated paths and plain-text
labels are kept in an option until the next fetch replaces them, so every wp-admin
screen shows the same submenu. Only the plugin's own page fetches, a day after the
last fetch (five minutes after a failure, which keeps the last menu; with none yet,
only the main Product Quiz item shows). Results are also memoized per request, so
repeated lookups never repeat the HTTP request. Menu clicks launch
only exact advertised destinations. Origin- and iframe-source-checked
`rh:navigate` messages keep the selected submenu and reload URL aligned with
in-iframe navigation. Once the app has sent its first `rh:navigate`, plain clicks on
the plugin's own menu entries post `rh:navigate` into the iframe instead of loading a
new wp-admin page, so the app routes in place. `rh:fullscreen` (`open: true|false`)
fixes the iframe over the whole admin while the app's full-screen window is open.
V1 keeps its original Display submenu. Both modes accept `rh:reload` only from
the admin iframe at its configured origin, reloading WordPress after a switch.

V2 exports use WooCommerce's bundled Action Scheduler (group `prq`), 100 products
per batch, nightly at 03:00 in the site's timezone or on signed Sync now requests.
Private random `.php` files in uploads start with an exit/compiler guard; only the
signed, one-use REST download removes that guard and streams neutral JSONL.
Export failures are visible in WooCommerce → Status → Scheduled Actions. Failed
export files/manifests are cleaned up after one hour, and ready downloads expire
one hour after readiness. The `catalog_ready.expires_at` value is a Unix timestamp.

In V2 mode, deactivation pauses the plugin's native webhooks, cancels its queued
webhook deliveries and Action Scheduler group `prq`, and removes canceled export
files/manifests/locks. The connection and picked fields remain; reactivation
resumes the webhooks and schedules the next 03:00 export. Uninstall deletes those
webhooks, export state, picked fields and the connection (including its secret),
then attempts a signed uninstall notice with a 3-second timeout and no redirects.
Order webhooks carry only the order ID, plus the total and attribution IDs when a quiz or
assistant led to the order. Webhooks that WooCommerce disabled after failed deliveries
resume by themselves (nightly, or when the plugin page opens); one the merchant paused does not.
Network-wide actions reach every site, and shared data stays while the other edition is
active (deactivation) or installed (uninstall). The [V2 lifecycle release gate](tests/V2-LIFECYCLE-PROOF.md)
must pass before releasing either artifact.

Order delivery uses native WooCommerce webhooks and their native
`X-WC-Webhook-Signature`, not the timestamped PRQ signature used by plugin routes.
Signed `PUT|DELETE /prq/v3/quizzes/<sqid>` pushes keep published HTML artifacts in
`uploads/prq-v2/`; signed `PUT|DELETE /prq/v3/assistants/<sqid>` pushes store only
the public assistant shell (`assistant-<sqid>.html`), never instructions or skills.
During an assistant rollout the push removes the shell but retains its metadata;
the footer gives it `src: null` so V2 chooses each conversation's version.
`PUT|GET /prq/v3/storefront` stores storefront settings and reports local quiz and
assistant versions, per-copy runtime requirements (`quizRuntimes` and
`assistantRuntimes`, maps from SQID to integer), the bundled runtime version, and
placements in published posts/pages, templates, reusable blocks and block widgets.
Uninstall removes the copies and all three small, autoloaded storefront options.
`prq_v2_assistants` is the only source of assistant picker names; storefront pushes
need no assistants list (a redundant list is ignored). Quiz and assistant PUT/DELETE operations share
a MySQL named lock, invalidate the index caches before reading, and return 503 if
the lock cannot be acquired within ten seconds so V2 can retry.

The shortcode and V2 blocks render id-only mounts (an empty id uses the Store
default). Published names are preloaded into the editor's pickers; the editor
shows a card and an Edit in RevenueHunt link, not a live quiz. V1 keeps its existing
editors and Display settings; V2 site-wide pieces come only from V2's Storefront
page, and skip cart and checkout.

Pages with a mount or enabled site-wide piece enqueue only the plugin's bundled
`assets/v2/quiz-renderer.js` module and print one inert `#prq-v2-store` JSON manifest
in the footer. WordPress before 6.5 uses the script enqueue API with a module-tag
filter. No Store API nonce is printed in cached page output.

Build the runtime in frontend_v2 with `npm run build:woocommerce`, then run
`tools/sync-v2-runtime.sh /path/to/frontend_v2` before `composer build`. The build fixes
V2's backend address (`API_URL`) into the runtime: for a release build it with
`ENV_FILE=.env.public.production npm run build:woocommerce` (backend.revenuehunt.com);
a plain build points at the developer's `.env` backend. The sync
replaces the generated `src/assets/v2/` tree (including stale hashed chunks).
**Until that frontend build is integrated, the committed runtime is an explicitly
inert placeholder (`runtime: 1`), not a working shopper renderer.** `composer build`
refuses this marked placeholder or a missing `runtime.json` before producing any
artifacts. CI's existing build steps fail until the real runtime has been synced.

See [the verification record](tests/V2-PROOF.md) for the before/after V1 snapshot
and local-store export proof. WooCommerce stubs are dev-only (not built into either
artifact); PHPStan needs a 2 GB limit with these stubs.

## Bundled embed.js (V1)

`src/front/js/embed.js` is generated, never hand-edited. WordPress.org does not allow
loading scripts from our servers, so the plugin ships a readable copy of the monolith's
embed.js, built from the same source as the hosted one (no remote icons, never loads
Meta's script). Regenerate it in each plugin release that should carry embed changes:

```bash
M=../v1/monolith   # a monolith checkout at the commit to ship
node $M/scripts/build-embed.cjs production --wordpress \
  --commit $(git -C $M rev-parse --short HEAD) --output src/front/js/embed.js
```

The hosted `admin.revenuehunt.com/embed.js` keeps serving older plugin versions, so the
quiz-to-embed messages stay additive only. To make every store update, raise
`WoocommerceShop::MIN_PLUGIN_VERSION` in the monolith: below it, the admin shows only
"Update the plugin to continue" (the storefront keeps working).

## Deploy

Build artifacts feed the existing pipelines (they are **deploy targets**, not
sources — never hand-edit them):

- **wp.org:** `build/product-recommendation-quiz-for-ecommerce/` → `../svn-wporg/trunk/` (`~/Projects/RevenueHunt/v1/svn-wporg`), screenshots → `../svn-wporg/assets/`, then `svn ci` + tag.
- **woocommerce.com:** `build/product-recommendation-quiz-for-woocommerce/` → zip (folder named exactly the slug) → vendor dashboard.

See `deploy/README.md` and `deploy/PLUGIN-DEPLOY.md`.

## Testing discipline

The suite must be **green before and after every change**. Characterization
tests pin current behavior first; new behavior (e.g. security fixes) is added
red→green. CI runs the suite on every push.
