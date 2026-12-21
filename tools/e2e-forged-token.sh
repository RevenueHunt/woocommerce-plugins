#!/usr/bin/env bash
#
# Release check: a store that has not connected yet refuses token writes from anyone without
# credentials, and still connects through the call RevenueHunt makes. Run against a fresh store
# that tools/e2e-store.sh up started, before connecting it:
#
#   tools/e2e-forged-token.sh
#
# Then RevenueHunt's own call (an admin's read_write REST keys as query parameters over HTTPS:
# GET products, then POST wc/v3/prq_set_token) must set the credentials. It leaves the store
# connected to a made-up shop with an extra REST key: rebuild it (tools/e2e-store.sh down, then up)
# before the production end-to-end test. Exit 0 = pass, anything else = fail.
set -euo pipefail
cd "$(dirname "$0")/.."

compose=(docker compose -f tools/e2e-store/compose.yml)
wp() { "${compose[@]}" exec -T cli wp "$@"; }
url=$(wp option get home)
creds() { for o in rh_shop_hashid rh_api_key prq_v2_connection; do printf '%s=%s ' "$o" "$(wp option get "$o" 2>/dev/null || true)"; done; }

before=$(creds)
[ "$before" = "rh_shop_hashid= rh_api_key= prq_v2_connection= " ] ||
    { echo "Not a fresh store (credentials already set): $before"; exit 1; }
echo "Plugin $(wp plugin get product-recommendation-quiz-for-ecommerce --field=version) at $url"

fail=0
attempt() {
    local name=$1 path=$2; shift 2
    local status
    status=$(curl -s -o /dev/null -w '%{http_code}' -X POST "$url/wp-json/$path" "$@")
    if [[ "$status" == 2* ]]; then echo "FAIL $name: accepted (HTTP $status)"; fail=1; else echo "ok   $name: refused (HTTP $status)"; fi
}
attempt 'signed route, forged signature' prq/v1/settoken \
    -d signature=forged -d token=forged -d shop_hashid=Attacker1 -d api_key=attacker-key
attempt 'signed route, forged signature, mode=v2' prq/v1/settoken \
    -d signature=forged -d token=forged -d shop_hashid=Attacker2 -d api_key=attacker-key -d mode=v2
attempt 'WooCommerce route without keys' wc/v3/prq_set_token \
    -d shop_hashid=Attacker3 -d api_key=attacker-key

after=$(creds)
if [ "$after" != "$before" ]; then echo "FAIL credentials changed: $after"; fail=1; else echo "ok   credentials still empty"; fi

# RevenueHunt's call, with keys made for the admin.
read -r ck cs < <(wp eval '$ck = "ck_" . wc_rand_hash(); $cs = "cs_" . wc_rand_hash();
    $GLOBALS["wpdb"]->insert( $GLOBALS["wpdb"]->prefix . "woocommerce_api_keys", array( "user_id" => 1,
        "description" => "release check", "permissions" => "read_write", "consumer_key" => wc_api_hash( $ck ),
        "consumer_secret" => $cs, "truncated_key" => substr( $ck, -7 ) ) ); echo "$ck $cs\n";')
keys="consumer_key=$ck&consumer_secret=$cs"
https=(-H 'X-Forwarded-Proto: https')
status=$(curl -s -o /dev/null -w '%{http_code}' "${https[@]}" "$url/wp-json/wc/v3/products?$keys")
[ "$status" = 200 ] && echo "ok   monolith's key check (GET products): HTTP 200" || { echo "FAIL monolith's key check: HTTP $status"; fail=1; }
status=$(curl -s -o /dev/null -w '%{http_code}' -X POST "${https[@]}" "$url/wp-json/wc/v3/prq_set_token?$keys" \
    -d shop_hashid=Monolith1 -d api_key=monolith-key)
connected=$(creds)
if [[ "$status" == 2* ]] && [ "$connected" = "rh_shop_hashid=Monolith1 rh_api_key=monolith-key prq_v2_connection= " ]; then
    echo "ok   monolith's connect (prq_set_token with keys): HTTP $status, credentials set"
else echo "FAIL monolith's connect: HTTP $status, $connected"; fail=1; fi

[ "$fail" = 0 ] && echo PASS || echo FAIL
exit "$fail"
