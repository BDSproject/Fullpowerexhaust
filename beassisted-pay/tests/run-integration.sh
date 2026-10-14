#!/usr/bin/env bash
# ============================================================================
# Test d'intégration Beassisted Pay — bout en bout avec un Stripe simulé.
# Démarre un mock Stripe + le backend, puis vérifie :
#   1. onboarding (start → callback) → création du marchand + clé API
#   2. onboarding annulé → retour BO + message d'erreur (pas de clé)
#   3. create-session → commission (3 %) + reversement au compte connecté
#   4. retrieve-session → statut du paiement
#   5. register-webhook → enregistrement de l'URL de notification
#   6. webhook → signature vérifiée + relais en échec (URL morte)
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
  # Restaure (ou supprime) la config du backend pour ne pas laisser la config de test
  if [ -n "$CONF_BAK" ] && [ -f "$CONF_BAK" ]; then
    cp "$CONF_BAK" "$BACKEND/config.local.php"
    rm -f "$CONF_BAK"
  else
    rm -f "$BACKEND/config.local.php"
  fi
}
trap cleanup EXIT

# Sauvegarde d'une éventuelle config réelle
if [ -f "$BACKEND/config.local.php" ]; then
  CONF_BAK="$(mktemp)"
  cp "$BACKEND/config.local.php" "$CONF_BAK"
fi

ok()   { echo "  ✅ $1"; PASS=$((PASS+1)); }
ko()   { echo "  ❌ $1"; FAIL=$((FAIL+1)); }
check() { # check <label> <expected> <actual>
  if [ "$2" = "$3" ]; then ok "$1"; else ko "$1 (attendu « $2 », reçu « $3 »)"; fi
}

echo "═══ Préparation ═══"
rm -f "$TESTS/mock-capture.json" "$TESTS/module-webhook-received.json"
rm -f "$BACKEND/data/merchants.json" "$BACKEND/data/states.json"

# Configuration de test : Stripe simulé + commission 3 %
cat > "$BACKEND/config.local.php" <<CONF
<?php
return [
    'stripe_secret_key' => 'sk_test_platform_mock',
    'connect_client_id' => 'ca_mock',
    'backend_url' => 'http://127.0.0.1:$BACKEND_PORT',
    'webhook_secret' => 'whsec_test_mock',
    'admin_token' => 'admin-test-token',
    'webhook_max_attempts' => 5,
    'commission_type' => 'percent',
    'commission_value' => 3,
    'storage_dir' => __DIR__ . '/data',
    'stripe_api_base' => 'http://127.0.0.1:$MOCK_PORT',
    'stripe_oauth_base' => 'http://127.0.0.1:$MOCK_PORT',
];
CONF

echo "═══ Démarrage des serveurs ═══"
php -S 127.0.0.1:$MOCK_PORT "$TESTS/mock-stripe.php" >/dev/null 2>&1 &
MOCK_PID=$!
php -S 127.0.0.1:$BACKEND_PORT "$BACKEND/index.php" >/dev/null 2>&1 &
BACKEND_PID=$!
sleep 1

echo ""
echo "═══ 1. Onboarding : /onboarding/start ═══"
LOC=$(curl -s -o /dev/null -w '%{redirect_url}' "http://127.0.0.1:$BACKEND_PORT/onboarding/start?return_url=https%3A%2F%2Fshop.test%2Fadmin%3Fconfigure%3Dfpepayment")
STATE=$(echo "$LOC" | sed -n 's/.*[?&]state=\([a-f0-9]*\).*/\1/p')
check "start redirige vers l'OAuth Stripe" "1" "$(echo "$LOC" | grep -c 'oauth/authorize')"
check "un state est émis" "1" "$( [ -n "$STATE" ] && echo 1 || echo 0 )"

echo ""
echo "═══ 2. Onboarding : /onboarding/callback ═══"
LOC2=$(curl -s -o /dev/null -w '%{redirect_url}' "http://127.0.0.1:$BACKEND_PORT/onboarding/callback?code=mockcode&state=$STATE")
MERCHANT_KEY=$(echo "$LOC2" | sed -n 's/.*[?&]fpe_merchant_key=\([a-f0-9]*\).*/\1/p')
ACCT=$(echo "$LOC2" | sed -n 's/.*[?&]fpe_stripe_account=\(acct_[a-z0-9_]*\).*/\1/p')
check "callback renvoie une clé marchand" "1" "$( [ -n "$MERCHANT_KEY" ] && echo 1 || echo 0 )"
check "callback renvoie l'acct" "acct_marchand_123" "$ACCT"

echo ""
echo "═══ 2bis. Onboarding annulé : /onboarding/callback?error=… ═══"
LOC3=$(curl -s -o /dev/null -w '%{redirect_url}' "http://127.0.0.1:$BACKEND_PORT/onboarding/start?return_url=https%3A%2F%2Fshop.test%2Fadmin%3Fconfigure%3Dfpepayment")
STATE2=$(echo "$LOC3" | sed -n 's/.*[?&]state=\([a-f0-9]*\).*/\1/p')
LOC_CANCEL=$(curl -s -o /dev/null -w '%{redirect_url}' "http://127.0.0.1:$BACKEND_PORT/onboarding/callback?error=access_denied&error_description=User%20denied%20access&state=$STATE2")
check "annulation → retour vers le BO" "1" "$(echo "$LOC_CANCEL" | grep -c 'shop.test/admin')"
check "annulation → message d'erreur relayé (fpe_error)" "1" "$(echo "$LOC_CANCEL" | grep -c 'fpe_error=')"
check "annulation → aucune clé marchand émise" "0" "$(echo "$LOC_CANCEL" | grep -c 'fpe_merchant_key=')"

echo ""
echo "═══ 2ter. Admin : /admin/merchants (auth plateforme) ═══"
M401=$(curl -s -o /dev/null -w '%{http_code}' "http://127.0.0.1:$BACKEND_PORT/admin/merchants")
check "admin/merchants sans jeton → 401" "401" "$M401"
MBODY=$(curl -s -H "Authorization: Bearer admin-test-token" "http://127.0.0.1:$BACKEND_PORT/admin/merchants")
check "admin/merchants liste 1 marchand" "1" "$(echo "$MBODY" | php -r '$j=json_decode(file_get_contents("php://stdin"),true); echo count($j["merchants"] ?? []);')"
check "admin/merchants → acct listé" "acct_marchand_123" "$(echo "$MBODY" | php -r '$j=json_decode(file_get_contents("php://stdin"),true); echo $j["merchants"][0]["stripe_account"] ?? "";')"

echo ""
echo "═══ 3. create-session (commission + reversement) ═══"
RESP=$(curl -s -X POST "http://127.0.0.1:$BACKEND_PORT/create-session" \
  -H 'Content-Type: application/json' \
  -d "{\"merchant_key\":\"$MERCHANT_KEY\",\"amount_eur\":100.00,\"currency\":\"eur\",\"order_ref\":\"REF-TEST-1\",\"customer_email\":\"client@test.fr\",\"success_url\":\"https://shop.test/payment_return\",\"cancel_url\":\"https://shop.test/order\"}")
URL=$(echo "$RESP" | php -r 'echo json_decode(file_get_contents("php://stdin"), true)["url"] ?? "";')
check "create-session renvoie une URL" "https://checkout.stripe.com/c/pay/cs_test_mock_123" "$URL"

# Lecture des paramètres réellement envoyés au Stripe simulé
FEE=$(php -r '
  $d = json_decode(file_get_contents("'"$TESTS"'/mock-capture.json"), true);
  foreach ($d as $r) { if ($r["method"] === "POST" && $r["uri"] === "/v1/checkout/sessions") {
    echo $r["body"]["payment_intent_data"]["application_fee_amount"] ?? ""; break; } }
')
DEST=$(php -r '
  $d = json_decode(file_get_contents("'"$TESTS"'/mock-capture.json"), true);
  foreach ($d as $r) { if ($r["method"] === "POST" && $r["uri"] === "/v1/checkout/sessions") {
    echo $r["body"]["payment_intent_data"]["transfer_data"]["destination"] ?? ""; break; } }
')
check "commission = 3 % de 100 € (300 centimes)" "300" "$FEE"
check "reversement vers le compte connecté" "acct_marchand_123" "$DEST"

echo ""
echo "═══ 3bis. Admin : registre des paiements (en attente) ═══"
P1=$(curl -s -H "Authorization: Bearer admin-test-token" "http://127.0.0.1:$BACKEND_PORT/admin/payments")
check "registre : 1 paiement en attente" "1" "$(echo "$P1" | php -r '$j=json_decode(file_get_contents("php://stdin"),true); echo $j["summary"]["pending_count"] ?? "";')"

echo ""
echo "═══ 4. retrieve-session ═══"
RS=$(curl -s "http://127.0.0.1:$BACKEND_PORT/retrieve-session?merchant_key=$MERCHANT_KEY&session_id=cs_test_mock_123")
check "retrieve renvoie payment_status=paid" "paid" "$(echo "$RS" | php -r 'echo json_decode(file_get_contents("php://stdin"), true)["payment_status"] ?? "";')"

echo ""
echo "═══ 5. register-webhook (vers une URL morte pour tester la relance) ═══"
RW=$(curl -s -X POST "http://127.0.0.1:$BACKEND_PORT/register-webhook" \
  -H 'Content-Type: application/json' \
  -d "{\"merchant_key\":\"$MERCHANT_KEY\",\"webhook_url\":\"http://127.0.0.1:9/dead\"}")
check "register-webhook OK" "1" "$(echo "$RW" | php -r 'echo json_decode(file_get_contents("php://stdin"), true)["ok"] ?? "";')"

echo ""
echo "═══ 6. webhook (signature + relais vers URL morte) ═══"
# On signe comme Stripe le ferait (avec le whsec_ du backend)
PAYLOAD='{"type":"checkout.session.completed","data":{"object":{"id":"cs_test_mock_123","payment_status":"paid","client_reference_id":"REF-TEST-1","metadata":{"merchant":"'"$MERCHANT_KEY"'"}}}}'
TS=$(date +%s)
SIG=$(php -r '$s = $argv[1] . "." . $argv[2]; echo hash_hmac("sha256", $s, "whsec_test_mock");' "$TS" "$PAYLOAD")

# Mauvaise signature → 400
BAD=$(curl -s -o /dev/null -w '%{http_code}' -X POST "http://127.0.0.1:$BACKEND_PORT/webhook" \
  -H "Stripe-Signature: t=$TS,v1=deadbeef" -d "$PAYLOAD")
check "webhook rejette une mauvaise signature (400)" "400" "$BAD"

# Bonne signature → 200 (le relais vers l'URL morte échoue, sans bloquer Stripe)
GOOD=$(curl -s -o /dev/null -w '%{http_code}' -X POST "http://127.0.0.1:$BACKEND_PORT/webhook" \
  -H "Stripe-Signature: t=$TS,v1=$SIG" -d "$PAYLOAD")
check "webhook accepte une bonne signature (200)" "200" "$GOOD"

echo ""
echo "═══ 6bis. Admin : registre payé, relais en échec ═══"
P2=$(curl -s -H "Authorization: Bearer admin-test-token" "http://127.0.0.1:$BACKEND_PORT/admin/payments")
check "registre : 1 paiement payé" "1" "$(echo "$P2" | php -r '$j=json_decode(file_get_contents("php://stdin"),true); echo $j["summary"]["paid_count"] ?? "";')"
check "registre : commission totale = 300 centimes" "300" "$(echo "$P2" | php -r '$j=json_decode(file_get_contents("php://stdin"),true); echo $j["summary"]["total_fee_cents"] ?? "";')"
check "registre : relais échoué (URL morte)" "0" "$(echo "$P2" | php -r '$j=json_decode(file_get_contents("php://stdin"),true); $p=$j["payments"][0] ?? []; echo ($p["webhook_delivered"] ?? false) ? "1" : "0";')"
check "registre : 1 tentative enregistrée" "1" "$(echo "$P2" | php -r '$j=json_decode(file_get_contents("php://stdin"),true); $p=$j["payments"][0] ?? []; echo $p["webhook_attempts"] ?? "";')"

echo ""
echo "═══ 6ter. Admin : relance des notifications (/admin/retry-webhooks) ═══"
# Le marchand rétablit son URL → on ré-enregistre le webhook vers le mock
RW2=$(curl -s -X POST "http://127.0.0.1:$BACKEND_PORT/register-webhook" \
  -H 'Content-Type: application/json' \
  -d "{\"merchant_key\":\"$MERCHANT_KEY\",\"webhook_url\":\"http://127.0.0.1:$MOCK_PORT/module-webhook\"}")
check "ré-enregistrement webhook OK" "1" "$(echo "$RW2" | php -r 'echo json_decode(file_get_contents("php://stdin"), true)["ok"] ?? "";')"

RT=$(curl -s -X POST -H "Authorization: Bearer admin-test-token" "http://127.0.0.1:$BACKEND_PORT/admin/retry-webhooks")
check "relance : 1 notification retentée" "1" "$(echo "$RT" | php -r 'echo json_decode(file_get_contents("php://stdin"), true)["retried"] ?? "";')"

# Le module simulé a-t-il finalement reçu la notification signée ?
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
echo "═══ 7. Health ═══"
H=$(curl -s "http://127.0.0.1:$BACKEND_PORT/health")
check "health : ok" "1" "$(echo "$H" | php -r '$j=json_decode(file_get_contents("php://stdin"),true); echo ($j["ok"] ?? false) ? "1" : "0";')"
check "health : 1 marchand" "1" "$(echo "$H" | php -r '$j=json_decode(file_get_contents("php://stdin"),true); echo $j["merchants"] ?? "";')"
check "health : 1 paiement" "1" "$(echo "$H" | php -r '$j=json_decode(file_get_contents("php://stdin"),true); echo $j["payments"] ?? "";')"

echo ""
echo "════════════════════════════════════════════"
echo "Résultat : $PASS réussite(s), $FAIL échec(s)"
[ "$FAIL" -eq 0 ] && echo "✅ INTÉGRATION VALIDÉE" || echo "❌ ÉCHECS PRÉSENTS"
exit "$FAIL"
