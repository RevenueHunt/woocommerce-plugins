# WordPress / WooCommerce Plugin Deploy — Quick Reference

Two plugins, two pipelines, one source: this repo builds both. Keep this short. The full
single-source flow is [`README.md`](README.md) in this folder.

## The two plugins

| | WP Plugin (eCommerce) | WooCommerce Extension |
|---|---|---|
| Slug | `product-recommendation-quiz-for-ecommerce` | `product-recommendation-quiz-for-woocommerce` |
| Distribution | wordpress.org (free) | woocommerce.com marketplace (free) |
| Source | this repo (`src/`, `shared/`, `targets/ecommerce/`) → `composer build` → `build/product-recommendation-quiz-for-ecommerce/` | this repo (`src/`, `shared/`, `targets/woocommerce/`) → `composer build` → `build/product-recommendation-quiz-for-woocommerce/` |
| Deploy target | `~/Projects/RevenueHunt/v1/svn-wporg/` (SVN checkout of `https://plugins.svn.wordpress.org/product-recommendation-quiz-for-ecommerce/`) | ZIP of the build folder, uploaded to the vendor dashboard |
| Deploy mechanism | SVN trunk + tag | ZIP upload to vendor dashboard |
| Listing URL | https://wordpress.org/plugins/product-recommendation-quiz-for-ecommerce/ | https://woocommerce.com/products/product-recommendation-quiz-for-woocommerce/ |
| Vendor dashboard | n/a (auto from SVN tag) | https://woocommerce.com/wp-admin/edit.php?post_type=product&page=view-product&post=6046806 |
| Credentials | SVN user/pass in KeePassXC | wordpress.com `revenuehunt` user, pass in KeePassXC |

## Files to update for ANY release (both plugins, lockstep version)

1. `src/product-recommendation-quiz-for-ecommerce.php` (both builds inherit it):
   - `* Version:           X.X.X` (header)
   - `define( 'PRQ_PLUGIN_VERSION', 'X.X.X' );`
2. `targets/ecommerce/README.txt` (+ `README.md`) and `targets/woocommerce/readme.txt`:
   - `Stable tag: X.X.X`
   - After testing a new WordPress version, update `Tested up to:` in both text readmes, `Tested up to WP version:` in the Markdown readme and the expected version in `tests/Characterization/BuildRuntimeGuardTest.php` (not the PHP header).
   - `WC tested up to:` (woo only) lives in `targets/woocommerce/target.json` `wcHeaders`
3. `targets/<key>/changelog.txt`: **prepend** new entry at the TOP. Never remove old entries.
4. Readmes: the `== Changelog ==` entry (same lines as `changelog.txt`, ending in a period) and,
   when stores should know why to update, an `== Upgrade Notice ==` entry (300 characters at most).
5. `shared/languages/*.pot`: `Project-Id-Version` (or `composer i18n:pot`). Changelog date = release day.

Then `composer check`, `composer build && bash tools/verify-build.sh`.

## Quick deploy — WP Plugin (wordpress.org)

```bash
SVN=~/Projects/RevenueHunt/v1/svn-wporg
svn update "$SVN"   # first: pull what was committed on wp.org since (readme edits land there too)
rsync -a --delete --exclude='.svn' build/product-recommendation-quiz-for-ecommerce/ "$SVN/trunk/"
rsync -a build/product-recommendation-quiz-for-ecommerce/assets/ "$SVN/assets/"   # screenshots live in repo-root /assets/
cd "$SVN"
svn add --force trunk assets >/dev/null
svn st | awk '/^!/{print $2}' | xargs -r svn rm   # files the build no longer has
svn ci -m "Bump X.X.X: <summary>"
# tag the release (required for the public listing to publish the new version)
svn cp ^/product-recommendation-quiz-for-ecommerce/trunk \
       ^/product-recommendation-quiz-for-ecommerce/tags/X.X.X -m "Tag X.X.X release"
# wait 5-15 min for wp.org build queue
```

The listing page caches; a hard refresh (Cmd+Shift+R) after ~15 min should show the new version.

## Quick deploy — WooCommerce Extension (woocommerce.com)

```bash
# from this repo, after composer build — build/ already names the folder exactly the slug
( cd build && zip -rq ~/Desktop/product-recommendation-quiz-for-woocommerce.zip product-recommendation-quiz-for-woocommerce )
# upload via dashboard: Version > Add Version > Version Number + ZIP + Changes in release
```

After upload, on the vendor dashboard product page: the new version shows as current with its
date, and no flags or warnings (missing files, wrong folder structure, version mismatch); fix and
re-upload if any. Processing takes a few minutes.

## 3.0.0 release: end-to-end test and update gate

3.0.0 carries the never-released 2.6.0 work (bundled embed.js, operator captured on open, update
gate) and V2 mode for the new admin. Both listings serve 2.5.6. The monolith side is on `master`:
`task/wp-plugin-260` is merged, `WoocommerceShop::MIN_PLUGIN_VERSION` is `nil` (nobody gated) and
`MIN_NEW_ADMIN_PLUGIN_VERSION = 3.0.0` (the new admin needs 3.0.0). Before release, the
[V2 lifecycle release gate](../tests/V2-LIFECYCLE-PROOF.md) must pass and
`scripts/release-readiness.sh` (workspace) must show the bundled runtime current.

In this order. Each step needs the one before it.

1. **Monolith**: check the production monolith carries the `master` above.
2. **End-to-end test against production**, with the 3.0.0 build:
   `tools/e2e-store.sh up 7jHv3Vz GrHLzo` (our own quizzes: custom JS, Meta pixel) prints a public
   HTTPS store with three products. In its wp-admin (password in `tools/e2e-store/.state/`):
   - Product Quiz → connect: WooCommerce authorizes, RevenueHunt opens in the frame, signed in.
     The admin appears as a contact of the new shop (source `woocommerce_admin`).
   - Put a product in a quiz result, take the quiz on the store, Add to cart: the cart has it.
   - The inline quiz pages show the quizzes; the pixel page loads nothing from connect.facebook.net.
   - Keep the store up for step 4.
3. **Upload**: wordpress.org SVN and woocommerce.com (Quick deploy, above), from `composer build`.
4. **Update gate (owner's decision)**: raising `MIN_PLUGIN_VERSION` to `"3.0.0"` in the monolith
   makes every older plugin show only "Update the plugin to continue" in the admin (storefronts
   keep working). Only once 3.0.0 is live on both listings and checked. Check it on the test store:
   `docker compose -f tools/e2e-store/compose.yml exec -T cli wp plugin install product-recommendation-quiz-for-ecommerce --version=2.5.6 --force`,
   open Product Quiz: only the update notice, and Go to Plugins opens the Plugins page.
   Then `tools/e2e-store.sh down` and uninstall the test shop in our admin.

Later releases that change embed.js: regenerate `src/front/js/embed.js` (README "Bundled embed.js")
and raise `MIN_PLUGIN_VERSION` only when every store must have the change.

## Gotchas (learned the hard way)

1. **`[youtube ...]` shortcode brackets are required** in readme.txt for the video embed to render on the wp.org listing. Bare URL (autoembed) does NOT reliably work in plugin readme. Form: `[youtube https://www.youtube.com/watch?v=VIDEO_ID]`.
2. **Woo zip folder name must be exactly `product-recommendation-quiz-for-woocommerce/`** — vendor dashboard validates this. Different from the wp.org slug (`...-for-ecommerce`).
3. **wp.org needs the SVN tag** (`tags/X.X.X/`) for the public listing to publish a new version. Just bumping `Stable tag:` in `trunk/README.txt` is not enough — without a matching tag, the listing keeps serving the previous version.
4. **wp.org listing display reads `trunk/README.txt`**, but the **downloaded zip is served from `tags/X.X.X/`**. If you edit README after tagging, edit BOTH or the zip and the listing will disagree.
5. **Dev files never reach a zip**: `tools/build.php` assembles only `src/` + `shared/` + the target's files. Zip `build/`, never the repo or an install.
6. **wp.org propagation: 5-15 min** after the tag commit. Browser cache too — hard refresh.
7. **A readme edit made straight on wp.org SVN must also go into `targets/`**, or the next `rsync --delete` from `build/` undoes it (the 22 Oct 2026 TasteWP removal reached git only on 15 Dec 2026).

## Cross-references

- [`README.md`](README.md) in this folder — the single-source release checklist
- [`I18N.md`](I18N.md) — translations and the build/CI i18n gates
- Repo `README.md` — V2 mode, bundled embed.js, the bundled V2 runtime for a release
