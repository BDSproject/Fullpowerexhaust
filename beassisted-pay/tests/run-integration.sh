#!/usr/bin/env bash
# ============================================================================
# Test d'intégration Beassisted Pay — Stripe Connect + PayPal Commerce Platform
# (redondance anti-blocage). Vérifie les DEUX processeurs bout en bout :
#   onboarding (Stripe + PayPal attachés au même marchand), commission sur les
#   deux, paiement direct PayPal, webhooks signés, relance, admin, health.
# ============================================================================
set -u

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
BACKEND="$ROOT/beassisted-pay"
TESTS="$BACKEND/tests"
STRIPE_PORT=9011
PAYPAL_PORT=9012
BACKEND_PORT=9013
PASS=0
FAIL=0
CONF_BAK=""

cleanup() {
  [ -n "${STRIPE_PID:-}" ] && kill "$STRIPE_PID" 2>/dev/null
  [ -n "${PAYPAL_PID:-}" ] && kill "$PAYPAL_PID" 2>/dev/null
  [ -n "${BACKEND_PID:-}" ] && kill "$BACKEND_PID" 2>/dev/null
  if [ -n "$CONF_BAK" ] && [ -f "$CONF_BAK" ]; then
    cp "$CONF_BAK" "$BACKEND/config.local.php"
    rm -f "$CONF_BAK"
  else
    rm -f "$BACKEND/config.local.php"
  fi
}
trap cleanup EXIT

if [ -f "$BACKEND/config.local.php" ]; then
  CONF_BAK="$(mktemp)"
  cp "$BACKEND/config.local.php" "$CONF_BAK"
fi

ok()   { echo "  ✅ $1"; PASS=$((PASS+1)); }
ko()   { echo "  ❌ $1"; FAIL=$((FAIL+1)); }
check() {
  if [ "$2" = "$3" ]; then ok "$1"; else ko "$1 (attendu « $2 », reçu « $3 »)"; fi
}

echo "═══ Préparation ═══"
rm -f "$TESTS/mock-stripe-capture.json" "$TESTS/mock-paypal-capture.json" "$TESTS/module-webhook-received.json" "$TESTS/mock-key.pem" "$TESTS/mock-cert.pem"
rm -f "$BACKEND/data/merchants.json" "$BACKEND/data/states.json" "$BACKEND/data/payments.json"

# Paire de clés RSA + certificat autosigné pour le webhook PayPal
php -r '
$key = openssl_pkey_new(["private_key_bits"=>2048,"private_key_type"=>OPENSSL_KEYTYPE_RSA]);
$csr = openssl_csr_new(["commonName"=>"mock-paypal"], $key, ["digest_alg"=>"sha256"]);
$cert = openssl_csr_sign($csr, null, $key, 365, ["digest_alg"=>"sha256"]);
openssl_pkey_export($key, $keyPem);
openssl_x509_export($cert, $certPem);
file_put_contents("'"$TESTS"'/mock-key.pem", $keyPem);
file_put_contents("'"$TESTS"'/mock-cert.pem", $certPem);
'

cat > "$BACKEND/config.local.php" <<CONF
<?php
return [
    'stripe_secret_key' => 'sk_test_platform_mock',
    'stripe_connect_client_id' => 'ca_mock',
    'stripe_webhook_secret' => 'whsec_test_mock',
    'paypal_client_id' => 'AX_mock',
    'paypal_client_secret' => 'EL_mock',
    'partner_id' => 'PARTNER_MOCK',
    'paypal_webhook_id' => 'mock-webhook-id',
    'backend_url' => 'http://127.0.0.1:$BACKEND_PORT',
    'admin_token' => 'admin-test-token',
    'webhook_max_attempts' => 5,
    'commission_type' => 'percent_fixed',
    'commission_value' => 1.5,
    'commission_fixed_value' => 0.25,
    'storage_dir' => __DIR__ . '/data',
    'stripe_api_base' => 'http://127.0.0.1:$STRIPE_PORT',
    'stripe_oauth_base' => 'http://127.0.0.1:$STRIPE_PORT',
    'paypal_api_base' => 'http://127.0.0.1:$PAYPAL_PORT',
    'paypal_oauth_base' => 'http://127.0.0.1:$PAYPAL_PORT',
];
CONF

echo "═══ Démarrage des serveurs ═══"
php -S 127.0.0.1:$STRIPE_PORT "$TESTS/mock-stripe.php" >/dev/null 2>&1 &
STRIPE_PID=$!
php -S 127.0.0.1:$PAYPAL_PORT "$TESTS/mock-paypal.php" >/dev/null 2>&1 &
PAYPAL_PID=$!
php -S 127.0.0.1:$BACKEND_PORT "$BACKEND/index.php" >/dev/null 2>&1 &
BACKEND_PID=$!
sleep 1

echo ""
echo "═══ 1. Onboarding Stripe ═══"
LOC=$(curl -s -o /dev/null -w '%{redirect_url}' "http://127.0.0.1:$BACKEND_PORT/onboarding/stripe/start?return_url=https%3A%2F%2Fshop.test%2Fadmin%3Fconfigure%3Dfastcheckout")
check "stripe start → OAuth" "1" "$(echo "$LOC" | grep -c 'oauth/authorize')"
STATE=$(echo "$LOC" | sed -n 's/.*[?&]state=\([a-f0-9]*\).*/\1/p')
LOC2=$(curl -s -o /dev/null -w '%{redirect_url}' "http://127.0.0.1:$BACKEND_PORT/onboarding/stripe/callback?code=mockcode&state=$STATE")
MK=$(echo "$LOC2" | sed -n 's/.*[?&]fastcheckout_merchant_key=\([a-f0-9]*\).*/\1/p')
SACCT=$(echo "$LOC2" | sed -n 's/.*[?&]fastcheckout_stripe_account=\(acct_[a-z0-9_]*\).*/\1/p')
check "stripe callback → clé marchand" "1" "$( [ -n "$MK" ] && echo 1 || echo 0 )"
check "stripe callback → acct" "acct_marchand_123" "$SACCT"

echo ""
echo "═══ 2. Onboarding PayPal (attaché au même marchand) ═══"
LOC3=$(curl -s -o /dev/null -w '%{redirect_url}' "http://127.0.0.1:$BACKEND_PORT/onboarding/paypal/start?return_url=https%3A%2F%2Fshop.test%2Fadmin%3Fconfigure%3Dfastcheckout&merchant_key=$MK")
check "paypal start → bizsignup" "1" "$(echo "$LOC3" | grep -c 'bizsignup/partner/entry')"
RTU=$(echo "$LOC3" | sed -n 's/.*[?&]returnToPartnerUrl=\([^&]*\).*/\1/p')
DEC=$(php -r 'echo urldecode($argv[1]);' "$RTU")
STATE3=$(echo "$DEC" | sed -n 's/.*[?&]state=\([a-f0-9]*\).*/\1/p')
LOC4=$(curl -s -o /dev/null -w '%{redirect_url}' "http://127.0.0.1:$BACKEND_PORT/onboarding/paypal/callback?state=$STATE3&permissionsGranted=true")
MK2=$(echo "$LOC4" | sed -n 's/.*[?&]fastcheckout_merchant_key=\([a-f0-9]*\).*/\1/p')
PACCT=$(echo "$LOC4" | sed -n 's/.*[?&]fastcheckout_paypal_account=\([A-Za-z0-9]*\).*/\1/p')
check "paypal callback → même clé marchand" "$MK" "$MK2"
check "paypal callback → merchant_id" "MOCKMERCHANT123" "$PACCT"

echo ""
echo "═══ 3. Admin : 1 marchand avec les DEUX comptes ═══"
MBODY=$(curl -s -H "Authorization: Bearer admin-test-token" "http://127.0.0.1:$BACKEND_PORT/admin/merchants")
check "admin/merchants : 1 marchand" "1" "$(echo "$MBODY" | php -r '$j=json_decode(file_get_contents("php://stdin"),true); echo count($j["merchants"] ?? []);')"
check "admin/merchants : stripe_account_id listé" "acct_marchand_123" "$(echo "$MBODY" | php -r '$j=json_decode(file_get_contents("php://stdin"),true); echo $j["merchants"][0]["stripe_account_id"] ?? "";')"
check "admin/merchants : paypal_merchant_id listé" "MOCKMERCHANT123" "$(echo "$MBODY" | php -r '$j=json_decode(file_get_contents("php://stdin"),true); echo $j["merchants"][0]["paypal_merchant_id"] ?? "";')"

echo ""
echo "═══ 3bis. connection-status (diagnostic) ═══"
CS=$(curl -s "http://127.0.0.1:$BACKEND_PORT/connection-status?merchant_key=$MK")
check "connection-status : marchand trouvé" "1" "$(echo "$CS" | php -r '$j=json_decode(file_get_contents("php://stdin"),true); echo ($j["merchant_found"] ?? false) ? "1" : "0";')"
check "connection-status : stripe connecté" "1" "$(echo "$CS" | php -r '$j=json_decode(file_get_contents("php://stdin"),true); echo ($j["stripe_connected"] ?? false) ? "1" : "0";')"
check "connection-status : paypal connecté" "1" "$(echo "$CS" | php -r '$j=json_decode(file_get_contents("php://stdin"),true); echo ($j["paypal_connected"] ?? false) ? "1" : "0";')"

echo ""
echo "═══ 4. create-payment — Stripe (CB) ═══"
RESP=$(curl -s -X POST "http://127.0.0.1:$BACKEND_PORT/create-payment" \
  -H 'Content-Type: application/json' \
  -d "{\"merchant_key\":\"$MK\",\"provider\":\"stripe\",\"amount_eur\":100.00,\"currency\":\"eur\",\"order_ref\":\"REF-S\",\"customer_email\":\"c@t.fr\",\"success_url\":\"https://shop.test/pr\",\"cancel_url\":\"https://shop.test/o\"}")
SURL=$(echo "$RESP" | php -r 'echo json_decode(file_get_contents("php://stdin"), true)["url"] ?? "";')
check "stripe create-payment → URL" "https://checkout.stripe.com/c/pay/cs_test_mock_123" "$SURL"
SFEE=$(php -r '
  $d = json_decode(file_get_contents("'"$TESTS"'/mock-stripe-capture.json"), true);
  foreach ($d as $r) { if ($r["method"] === "POST" && $r["uri"] === "/v1/checkout/sessions") {
    echo $r["body"]["payment_intent_data"]["application_fee_amount"] ?? ""; break; } }
')
SDEST=$(php -r '
  $d = json_decode(file_get_contents("'"$TESTS"'/mock-stripe-capture.json"), true);
  foreach ($d as $r) { if ($r["method"] === "POST" && $r["uri"] === "/v1/checkout/sessions") {
    echo $r["body"]["payment_intent_data"]["transfer_data"]["destination"] ?? ""; break; } }
')
check "stripe commission = 175 centimes (1,5 % + 0,25 €)" "175" "$SFEE"
check "stripe reversement → acct marchand" "acct_marchand_123" "$SDEST"

echo ""
echo "═══ 4bis. Idempotence Stripe (pas de double session) ═══"
RESP3=$(curl -s -X POST "http://127.0.0.1:$BACKEND_PORT/create-payment" \
  -H 'Content-Type: application/json' \
  -d "{\"merchant_key\":\"$MK\",\"provider\":\"stripe\",\"amount_eur\":100.00,\"currency\":\"eur\",\"order_ref\":\"REF-S\",\"customer_email\":\"c@t.fr\",\"success_url\":\"https://shop.test/pr\",\"cancel_url\":\"https://shop.test/o\"}")
check "stripe 2e appel → même payment_id" "cs_test_mock_123" "$(echo "$RESP3" | php -r 'echo json_decode(file_get_contents("php://stdin"), true)["payment_id"] ?? "";')"
SCOUNT=$(php -r '
  $d = json_decode(file_get_contents("'"$TESTS"'/mock-stripe-capture.json"), true);
  $n = 0; foreach ($d as $r) { if ($r["method"] === "POST" && $r["uri"] === "/v1/checkout/sessions") $n++; }
  echo $n;
')
check "stripe : 1 seule session créée" "1" "$SCOUNT"

echo ""
echo "═══ 5. create-payment — PayPal ═══"
RESP2=$(curl -s -X POST "http://127.0.0.1:$BACKEND_PORT/create-payment" \
  -H 'Content-Type: application/json' \
  -d "{\"merchant_key\":\"$MK\",\"provider\":\"paypal\",\"amount_eur\":100.00,\"currency\":\"eur\",\"order_ref\":\"REF-P\",\"customer_email\":\"c@t.fr\",\"success_url\":\"https://shop.test/pr\",\"cancel_url\":\"https://shop.test/o\"}")
PURL=$(echo "$RESP2" | php -r 'echo json_decode(file_get_contents("php://stdin"), true)["url"] ?? "";')
check "paypal create-payment → URL" "https://www.paypal.com/checkoutnow?token=ORDER_MOCK_123" "$PURL"
PFEE=$(php -r '
  $d = json_decode(file_get_contents("'"$TESTS"'/mock-paypal-capture.json"), true);
  foreach ($d as $r) { if ($r["method"] === "POST" && $r["uri"] === "/v2/checkout/orders") {
    echo $r["body"]["purchase_units"][0]["payment_instruction"]["platform_fees"][0]["amount"]["value"] ?? ""; break; } }
')
PPAYEE=$(php -r '
  $d = json_decode(file_get_contents("'"$TESTS"'/mock-paypal-capture.json"), true);
  foreach ($d as $r) { if ($r["method"] === "POST" && $r["uri"] === "/v2/checkout/orders") {
    echo $r["body"]["purchase_units"][0]["payee"]["merchant_id"] ?? ""; break; } }
')
check "paypal commission = 1.75 €" "1.75" "$PFEE"
check "paypal bénéficiaire = compte du marchand" "MOCKMERCHANT123" "$PPAYEE"

echo ""
echo "═══ 5bis. Idempotence PayPal (pas de double ordre) ═══"
RESP4=$(curl -s -X POST "http://127.0.0.1:$BACKEND_PORT/create-payment" \
  -H 'Content-Type: application/json' \
  -d "{\"merchant_key\":\"$MK\",\"provider\":\"paypal\",\"amount_eur\":100.00,\"currency\":\"eur\",\"order_ref\":\"REF-P\",\"customer_email\":\"c@t.fr\",\"success_url\":\"https://shop.test/pr\",\"cancel_url\":\"https://shop.test/o\"}")
check "paypal 2e appel → même payment_id" "ORDER_MOCK_123" "$(echo "$RESP4" | php -r 'echo json_decode(file_get_contents("php://stdin"), true)["payment_id"] ?? "";')"
PCOUNT=$(php -r '
  $d = json_decode(file_get_contents("'"$TESTS"'/mock-paypal-capture.json"), true);
  $n = 0; foreach ($d as $r) { if ($r["method"] === "POST" && $r["uri"] === "/v2/checkout/orders") $n++; }
  echo $n;
')
check "paypal : 1 seul ordre créé" "1" "$PCOUNT"

echo ""
echo "═══ 6. retrieve / capture ═══"
RSS=$(curl -s "http://127.0.0.1:$BACKEND_PORT/retrieve-payment?merchant_key=$MK&provider=stripe&payment_id=cs_test_mock_123")
check "retrieve stripe = paid" "paid" "$(echo "$RSS" | php -r 'echo json_decode(file_get_contents("php://stdin"), true)["status"] ?? "";')"
RSP=$(curl -s "http://127.0.0.1:$BACKEND_PORT/retrieve-payment?merchant_key=$MK&provider=paypal&payment_id=ORDER_MOCK_123")
check "retrieve paypal = APPROVED" "APPROVED" "$(echo "$RSP" | php -r 'echo json_decode(file_get_contents("php://stdin"), true)["status"] ?? "";')"
CP=$(curl -s -X POST "http://127.0.0.1:$BACKEND_PORT/capture-payment" \
  -H 'Content-Type: application/json' \
  -d "{\"merchant_key\":\"$MK\",\"provider\":\"paypal\",\"payment_id\":\"ORDER_MOCK_123\"}")
check "capture paypal = COMPLETED" "COMPLETED" "$(echo "$CP" | php -r 'echo json_decode(file_get_contents("php://stdin"), true)["status"] ?? "";')"

echo ""
echo "═══ 7. register-webhook (URL morte) ═══"
RW=$(curl -s -X POST "http://127.0.0.1:$BACKEND_PORT/register-webhook" \
  -H 'Content-Type: application/json' \
  -d "{\"merchant_key\":\"$MK\",\"webhook_url\":\"http://127.0.0.1:9/dead\"}")
check "register-webhook OK" "1" "$(echo "$RW" | php -r 'echo json_decode(file_get_contents("php://stdin"), true)["ok"] ?? "";')"

echo ""
echo "═══ 8. Webhooks (mauvaise puis bonne signature) ═══"
STS=$(date +%s)
SPAYLOAD='{"type":"checkout.session.completed","data":{"object":{"id":"cs_test_mock_123","payment_status":"paid","client_reference_id":"REF-S","metadata":{"merchant":"'"$MK"'"}}}}'
SSIG=$(php -r '$s=$argv[1].".".$argv[2]; echo hash_hmac("sha256",$s,"whsec_test_mock");' "$STS" "$SPAYLOAD")
SBAD=$(curl -s -o /dev/null -w '%{http_code}' -X POST "http://127.0.0.1:$BACKEND_PORT/webhook/stripe" -H "Stripe-Signature: t=$STS,v1=deadbeef" -d "$SPAYLOAD")
check "webhook stripe mauvaise signature → 400" "400" "$SBAD"
SGOOD=$(curl -s -o /dev/null -w '%{http_code}' -X POST "http://127.0.0.1:$BACKEND_PORT/webhook/stripe" -H "Stripe-Signature: t=$STS,v1=$SSIG" -d "$SPAYLOAD")
check "webhook stripe signé → 200" "200" "$SGOOD"

PBAD=$(curl -s -o /dev/null -w '%{http_code}' -X POST "http://127.0.0.1:$BACKEND_PORT/webhook/paypal" \
  -H 'Content-Type: application/json' \
  -H 'PAYPAL-TRANSMISSION-ID: bad' \
  -H 'PAYPAL-TRANSMISSION-TIME: 2026-01-01T00:00:00Z' \
  -H 'PAYPAL-TRANSMISSION-SIG: aW52YWxpZA==' \
  -H 'PAYPAL-CERT-URL: http://127.0.0.1:9/nope' \
  -d '{"event_type":"PAYMENT.CAPTURE.COMPLETED"}')
check "webhook paypal mauvaise signature → 400" "400" "$PBAD"
PGOOD=$(php "$TESTS/fire-webhook.php" "http://127.0.0.1:$BACKEND_PORT" "mock-webhook-id" "ORDER_MOCK_123" "http://127.0.0.1:$PAYPAL_PORT/cert.pem")
check "webhook paypal signé → 200" "200" "$PGOOD"

echo ""
echo "═══ 9. Admin : 2 payés, relais en échec ═══"
P2=$(curl -s -H "Authorization: Bearer admin-test-token" "http://127.0.0.1:$BACKEND_PORT/admin/payments")
check "registre : 2 paiements payés" "2" "$(echo "$P2" | php -r '$j=json_decode(file_get_contents("php://stdin"),true); echo $j["summary"]["paid_count"] ?? "";')"
check "registre : commission totale = 350 centimes" "350" "$(echo "$P2" | php -r '$j=json_decode(file_get_contents("php://stdin"),true); echo $j["summary"]["total_fee_cents"] ?? "";')"
check "registre : relais échoués (URL morte)" "0" "$(echo "$P2" | php -r '$j=json_decode(file_get_contents("php://stdin"),true); $p=$j["payments"][0] ?? []; echo ($p["webhook_delivered"] ?? false) ? "1" : "0";')"

echo ""
echo "═══ 10. Relance des notifications ═══"
RW2=$(curl -s -X POST "http://127.0.0.1:$BACKEND_PORT/register-webhook" \
  -H 'Content-Type: application/json' \
  -d "{\"merchant_key\":\"$MK\",\"webhook_url\":\"http://127.0.0.1:$PAYPAL_PORT/module-webhook\"}")
check "ré-enregistrement webhook OK" "1" "$(echo "$RW2" | php -r 'echo json_decode(file_get_contents("php://stdin"), true)["ok"] ?? "";')"
RT=$(curl -s -X POST -H "Authorization: Bearer admin-test-token" "http://127.0.0.1:$BACKEND_PORT/admin/retry-webhooks")
check "relance : 2 notifications retentées" "2" "$(echo "$RT" | php -r 'echo json_decode(file_get_contents("php://stdin"), true)["retried"] ?? "";')"
RELAY=$(php -r '
  $f = "'"$TESTS"'/module-webhook-received.json";
  if (!is_file($f)) { echo "0"; exit; }
  $d = json_decode(file_get_contents($f), true);
  echo ($d["signature"] !== "" ? "1" : "0");
')
check "notifications livrées au module (signées)" "1" "$RELAY"
P3=$(curl -s -H "Authorization: Bearer admin-test-token" "http://127.0.0.1:$BACKEND_PORT/admin/payments")
check "registre : relais désormais livrés" "1" "$(echo "$P3" | php -r '$j=json_decode(file_get_contents("php://stdin"),true); $p=$j["payments"][0] ?? []; echo ($p["webhook_delivered"] ?? false) ? "1" : "0";')"

echo ""
echo "═══ 11. Health ═══"
H=$(curl -s "http://127.0.0.1:$BACKEND_PORT/health")
check "health : ok" "1" "$(echo "$H" | php -r '$j=json_decode(file_get_contents("php://stdin"),true); echo ($j["ok"] ?? false) ? "1" : "0";')"
check "health : 1 marchand" "1" "$(echo "$H" | php -r '$j=json_decode(file_get_contents("php://stdin"),true); echo $j["merchants"] ?? "";')"
check "health : 2 paiements" "2" "$(echo "$H" | php -r '$j=json_decode(file_get_contents("php://stdin"),true); echo $j["payments"] ?? "";')"

echo ""
echo "════════════════════════════════════════════"
echo "Résultat : $PASS réussite(s), $FAIL échec(s)"
[ "$FAIL" -eq 0 ] && echo "✅ INTÉGRATION VALIDÉE" || echo "❌ ÉCHECS PRÉSENTS"
exit "$FAIL"
