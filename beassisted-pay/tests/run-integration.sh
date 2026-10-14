#!/usr/bin/env bash
# ============================================================================
# Test d'intégration Beassisted Pay (PayPal Commerce Platform) — bout en bout
# avec un PayPal simulé. Démarre un mock PayPal + le backend, puis vérifie :
#   1. onboarding (start → callback) → création du marchand + clé API
#   2. onboarding annulé → retour BO + message d'erreur (pas de clé)
#   3. create-order → commission (3 %) + paiement direct au compte PayPal du marchand
#   4. retrieve-order → statut APPROVED
#   5. capture-order → statut COMPLETED
#   6. webhook PayPal → signature vérifiée + relais en échec (URL morte)
#   7. /admin/retry-webhooks → relance et livraison de la notification
#   8. admin (/admin/merchants, /admin/payments) + registre des paiements
#   9. /health → monitoring
# ============================================================================
set -u

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
BACKEND="$ROOT/beassisted-pay"
TESTS="$BACKEND/tests"
MOCK_PORT=9011
BACKEND_PORT=9012
PASS=0
FAIL=0
CONF_BAK=""

cleanup() {
  [ -n "${MOCK_PID:-}" ] && kill "$MOCK_PID" 2>/dev/null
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
rm -f "$TESTS/mock-capture.json" "$TESTS/module-webhook-received.json" "$TESTS/mock-key.pem" "$TESTS/mock-cert.pem"
rm -f "$BACKEND/data/merchants.json" "$BACKEND/data/states.json" "$BACKEND/data/payments.json"

# Génère la paire de clés RSA + certificat autosigné pour le webhook PayPal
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
    'paypal_client_id' => 'AX_mock',
    'paypal_client_secret' => 'EL_mock',
    'partner_id' => 'PARTNER_MOCK',
    'backend_url' => 'http://127.0.0.1:$BACKEND_PORT',
    'webhook_id' => 'mock-webhook-id',
    'admin_token' => 'admin-test-token',
    'webhook_max_attempts' => 5,
    'commission_type' => 'percent',
    'commission_value' => 3,
    'storage_dir' => __DIR__ . '/data',
    'paypal_api_base' => 'http://127.0.0.1:$MOCK_PORT',
    'paypal_oauth_base' => 'http://127.0.0.1:$MOCK_PORT',
];
CONF

echo "═══ Démarrage des serveurs ═══"
php -S 127.0.0.1:$MOCK_PORT "$TESTS/mock-paypal.php" >/dev/null 2>&1 &
MOCK_PID=$!
php -S 127.0.0.1:$BACKEND_PORT "$BACKEND/index.php" >/dev/null 2>&1 &
BACKEND_PID=$!
sleep 1

echo ""
echo "═══ 1. Onboarding : /onboarding/start ═══"
LOC=$(curl -s -o /dev/null -w '%{redirect_url}' "http://127.0.0.1:$BACKEND_PORT/onboarding/start?return_url=https%3A%2F%2Fshop.test%2Fadmin%3Fconfigure%3Dfpepayment")
check "start redirige vers l'onboarding PayPal" "1" "$(echo "$LOC" | grep -c 'bizsignup/partner/entry')"
RTU=$(echo "$LOC" | sed -n 's/.*[?&]returnToPartnerUrl=\([^&]*\).*/\1/p')
DEC=$(php -r 'echo urldecode($argv[1]);' "$RTU")
STATE=$(echo "$DEC" | sed -n 's/.*[?&]state=\([a-f0-9]*\).*/\1/p')
check "un state est émis" "1" "$( [ -n "$STATE" ] && echo 1 || echo 0 )"

echo ""
echo "═══ 2. Onboarding : /onboarding/callback ═══"
LOC2=$(curl -s -o /dev/null -w '%{redirect_url}' "http://127.0.0.1:$BACKEND_PORT/onboarding/callback?state=$STATE&permissionsGranted=true")
MERCHANT_KEY=$(echo "$LOC2" | sed -n 's/.*[?&]fpe_merchant_key=\([a-f0-9]*\).*/\1/p')
ACCT=$(echo "$LOC2" | sed -n 's/.*[?&]fpe_paypal_account=\([A-Za-z0-9]*\).*/\1/p')
check "callback renvoie une clé marchand" "1" "$( [ -n "$MERCHANT_KEY" ] && echo 1 || echo 0 )"
check "callback renvoie le merchant_id PayPal" "MOCKMERCHANT123" "$ACCT"

echo ""
echo "═══ 2bis. Onboarding annulé ═══"
LOC3=$(curl -s -o /dev/null -w '%{redirect_url}' "http://127.0.0.1:$BACKEND_PORT/onboarding/start?return_url=https%3A%2F%2Fshop.test%2Fadmin%3Fconfigure%3Dfpepayment")
RTU3=$(echo "$LOC3" | sed -n 's/.*[?&]returnToPartnerUrl=\([^&]*\).*/\1/p')
DEC3=$(php -r 'echo urldecode($argv[1]);' "$RTU3")
STATE3=$(echo "$DEC3" | sed -n 's/.*[?&]state=\([a-f0-9]*\).*/\1/p')
LOC_CANCEL=$(curl -s -o /dev/null -w '%{redirect_url}' "http://127.0.0.1:$BACKEND_PORT/onboarding/callback?state=$STATE3&permissionsGranted=false&returnMessage=Annul%C3%A9")
check "annulation → retour vers le BO" "1" "$(echo "$LOC_CANCEL" | grep -c 'shop.test/admin')"
check "annulation → message d'erreur relayé (fpe_error)" "1" "$(echo "$LOC_CANCEL" | grep -c 'fpe_error=')"
check "annulation → aucune clé marchand émise" "0" "$(echo "$LOC_CANCEL" | grep -c 'fpe_merchant_key=')"

echo ""
echo "═══ 2ter. Admin : /admin/merchants (auth plateforme) ═══"
M401=$(curl -s -o /dev/null -w '%{http_code}' "http://127.0.0.1:$BACKEND_PORT/admin/merchants")
check "admin/merchants sans jeton → 401" "401" "$M401"
MBODY=$(curl -s -H "Authorization: Bearer admin-test-token" "http://127.0.0.1:$BACKEND_PORT/admin/merchants")
check "admin/merchants liste 1 marchand" "1" "$(echo "$MBODY" | php -r '$j=json_decode(file_get_contents("php://stdin"),true); echo count($j["merchants"] ?? []);')"
check "admin/merchants → merchant_id listé" "MOCKMERCHANT123" "$(echo "$MBODY" | php -r '$j=json_decode(file_get_contents("php://stdin"),true); echo $j["merchants"][0]["paypal_merchant_id"] ?? "";')"

echo ""
echo "═══ 3. create-order (commission + paiement direct au marchand) ═══"
RESP=$(curl -s -X POST "http://127.0.0.1:$BACKEND_PORT/create-order" \
  -H 'Content-Type: application/json' \
  -d "{\"merchant_key\":\"$MERCHANT_KEY\",\"amount_eur\":100.00,\"currency\":\"eur\",\"order_ref\":\"REF-TEST-1\",\"customer_email\":\"client@test.fr\",\"success_url\":\"https://shop.test/payment_return\",\"cancel_url\":\"https://shop.test/order\"}")
URL=$(echo "$RESP" | php -r 'echo json_decode(file_get_contents("php://stdin"), true)["url"] ?? "";')
check "create-order renvoie le lien d'approbation" "https://www.paypal.com/checkoutnow?token=ORDER_MOCK_123" "$URL"

FEE=$(php -r '
  $d = json_decode(file_get_contents("'"$TESTS"'/mock-capture.json"), true);
  foreach ($d as $r) { if ($r["method"] === "POST" && $r["uri"] === "/v2/checkout/orders") {
    echo $r["body"]["purchase_units"][0]["payment_instruction"]["platform_fees"][0]["amount"]["value"] ?? ""; break; } }
')
PAYEE=$(php -r '
  $d = json_decode(file_get_contents("'"$TESTS"'/mock-capture.json"), true);
  foreach ($d as $r) { if ($r["method"] === "POST" && $r["uri"] === "/v2/checkout/orders") {
    echo $r["body"]["purchase_units"][0]["payee"]["merchant_id"] ?? ""; break; } }
')
check "commission = 3 % de 100 € (3.00 €)" "3.00" "$FEE"
check "bénéficiaire = compte PayPal du marchand" "MOCKMERCHANT123" "$PAYEE"

echo ""
echo "═══ 3ter. Idempotence : même référence → même ordre (pas de double débit) ═══"
RESP3=$(curl -s -X POST "http://127.0.0.1:$BACKEND_PORT/create-order" \
  -H 'Content-Type: application/json' \
  -d "{\"merchant_key\":\"$MERCHANT_KEY\",\"amount_eur\":100.00,\"currency\":\"eur\",\"order_ref\":\"REF-TEST-1\",\"customer_email\":\"client@test.fr\",\"success_url\":\"https://shop.test/payment_return\",\"cancel_url\":\"https://shop.test/order\"}")
check "2e appel → même order_id" "ORDER_MOCK_123" "$(echo "$RESP3" | php -r 'echo json_decode(file_get_contents("php://stdin"), true)["order_id"] ?? "";')"
check "2e appel → même URL" "https://www.paypal.com/checkoutnow?token=ORDER_MOCK_123" "$(echo "$RESP3" | php -r 'echo json_decode(file_get_contents("php://stdin"), true)["url"] ?? "";')"
ORDER_COUNT=$(php -r '
  $d = json_decode(file_get_contents("'"$TESTS"'/mock-capture.json"), true);
  $n = 0; foreach ($d as $r) { if ($r["method"] === "POST" && $r["uri"] === "/v2/checkout/orders") $n++; }
  echo $n;
')
check "un seul ordre créé chez PayPal" "1" "$ORDER_COUNT"

echo ""
echo "═══ 3bis. Admin : registre des paiements (en attente) ═══"
P1=$(curl -s -H "Authorization: Bearer admin-test-token" "http://127.0.0.1:$BACKEND_PORT/admin/payments")
check "registre : 1 paiement en attente" "1" "$(echo "$P1" | php -r '$j=json_decode(file_get_contents("php://stdin"),true); echo $j["summary"]["pending_count"] ?? "";')"

echo ""
echo "═══ 4. retrieve-order ═══"
RS=$(curl -s "http://127.0.0.1:$BACKEND_PORT/retrieve-order?merchant_key=$MERCHANT_KEY&order_id=ORDER_MOCK_123")
check "retrieve renvoie statut APPROVED" "APPROVED" "$(echo "$RS" | php -r 'echo json_decode(file_get_contents("php://stdin"), true)["status"] ?? "";')"

echo ""
echo "═══ 5. capture-order ═══"
CP=$(curl -s -X POST "http://127.0.0.1:$BACKEND_PORT/capture-order" \
  -H 'Content-Type: application/json' \
  -d "{\"merchant_key\":\"$MERCHANT_KEY\",\"order_id\":\"ORDER_MOCK_123\"}")
check "capture renvoie COMPLETED" "COMPLETED" "$(echo "$CP" | php -r 'echo json_decode(file_get_contents("php://stdin"), true)["status"] ?? "";')"

echo ""
echo "═══ 6. register-webhook (vers une URL morte pour tester la relance) ═══"
RW=$(curl -s -X POST "http://127.0.0.1:$BACKEND_PORT/register-webhook" \
  -H 'Content-Type: application/json' \
  -d "{\"merchant_key\":\"$MERCHANT_KEY\",\"webhook_url\":\"http://127.0.0.1:9/dead\"}")
check "register-webhook OK" "1" "$(echo "$RW" | php -r 'echo json_decode(file_get_contents("php://stdin"), true)["ok"] ?? "";')"

echo ""
echo "═══ 6bis. webhook PayPal (signature + relais vers URL morte) ═══"
# Mauvaise signature → 400
BAD=$(curl -s -o /dev/null -w '%{http_code}' -X POST "http://127.0.0.1:$BACKEND_PORT/webhook" \
  -H 'Content-Type: application/json' \
  -H 'PAYPAL-TRANSMISSION-ID: bad' \
  -H 'PAYPAL-TRANSMISSION-TIME: 2026-01-01T00:00:00Z' \
  -H 'PAYPAL-TRANSMISSION-SIG: aW52YWxpZA==' \
  -H 'PAYPAL-CERT-URL: http://127.0.0.1:9/nope' \
  -d '{"event_type":"PAYMENT.CAPTURE.COMPLETED"}')
check "webhook rejette une mauvaise signature (400)" "400" "$BAD"

# Bonne signature (CLI) → 200, relais vers l'URL morte échoue sans bloquer
FW=$(php "$TESTS/fire-webhook.php" "http://127.0.0.1:$BACKEND_PORT" "mock-webhook-id" "ORDER_MOCK_123" "http://127.0.0.1:$MOCK_PORT/cert.pem")
check "webhook signé accepté (200)" "200" "$FW"

echo ""
echo "═══ 6ter. Admin : registre payé, relais en échec ═══"
P2=$(curl -s -H "Authorization: Bearer admin-test-token" "http://127.0.0.1:$BACKEND_PORT/admin/payments")
check "registre : 1 paiement payé" "1" "$(echo "$P2" | php -r '$j=json_decode(file_get_contents("php://stdin"),true); echo $j["summary"]["paid_count"] ?? "";')"
check "registre : commission totale = 300 centimes" "300" "$(echo "$P2" | php -r '$j=json_decode(file_get_contents("php://stdin"),true); echo $j["summary"]["total_fee_cents"] ?? "";')"
check "registre : relais échoué (URL morte)" "0" "$(echo "$P2" | php -r '$j=json_decode(file_get_contents("php://stdin"),true); $p=$j["payments"][0] ?? []; echo ($p["webhook_delivered"] ?? false) ? "1" : "0";')"
check "registre : 1 tentative enregistrée" "1" "$(echo "$P2" | php -r '$j=json_decode(file_get_contents("php://stdin"),true); $p=$j["payments"][0] ?? []; echo $p["webhook_attempts"] ?? "";')"

echo ""
echo "═══ 7. Admin : relance des notifications (/admin/retry-webhooks) ═══"
RW2=$(curl -s -X POST "http://127.0.0.1:$BACKEND_PORT/register-webhook" \
  -H 'Content-Type: application/json' \
  -d "{\"merchant_key\":\"$MERCHANT_KEY\",\"webhook_url\":\"http://127.0.0.1:$MOCK_PORT/module-webhook\"}")
check "ré-enregistrement webhook OK" "1" "$(echo "$RW2" | php -r 'echo json_decode(file_get_contents("php://stdin"), true)["ok"] ?? "";')"

RT=$(curl -s -X POST -H "Authorization: Bearer admin-test-token" "http://127.0.0.1:$BACKEND_PORT/admin/retry-webhooks")
check "relance : 1 notification retentée" "1" "$(echo "$RT" | php -r 'echo json_decode(file_get_contents("php://stdin"), true)["retried"] ?? "";')"

RELAY=$(php -r '
  $f = "'"$TESTS"'/module-webhook-received.json";
  if (!is_file($f)) { echo "0"; exit; }
  $d = json_decode(file_get_contents($f), true);
  echo ($d["signature"] !== "" ? "1" : "0");
')
check "notification finalement livrée au module (signée)" "1" "$RELAY"

P3=$(curl -s -H "Authorization: Bearer admin-test-token" "http://127.0.0.1:$BACKEND_PORT/admin/payments")
check "registre : relais désormais livré" "1" "$(echo "$P3" | php -r '$j=json_decode(file_get_contents("php://stdin"),true); $p=$j["payments"][0] ?? []; echo ($p["webhook_delivered"] ?? false) ? "1" : "0";')"
check "registre : 2 tentatives au total" "2" "$(echo "$P3" | php -r '$j=json_decode(file_get_contents("php://stdin"),true); $p=$j["payments"][0] ?? []; echo $p["webhook_attempts"] ?? "";')"

echo ""
echo "═══ 8. Health ═══"
H=$(curl -s "http://127.0.0.1:$BACKEND_PORT/health")
check "health : ok" "1" "$(echo "$H" | php -r '$j=json_decode(file_get_contents("php://stdin"),true); echo ($j["ok"] ?? false) ? "1" : "0";')"
check "health : 1 marchand" "1" "$(echo "$H" | php -r '$j=json_decode(file_get_contents("php://stdin"),true); echo $j["merchants"] ?? "";')"
check "health : 1 paiement" "1" "$(echo "$H" | php -r '$j=json_decode(file_get_contents("php://stdin"),true); echo $j["payments"] ?? "";')"

echo ""
echo "════════════════════════════════════════════"
echo "Résultat : $PASS réussite(s), $FAIL échec(s)"
[ "$FAIL" -eq 0 ] && echo "✅ INTÉGRATION VALIDÉE" || echo "❌ ÉCHECS PRÉSENTS"
exit "$FAIL"
