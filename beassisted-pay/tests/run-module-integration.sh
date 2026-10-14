#!/usr/bin/env bash
# ============================================================================
# Test d'intégration DU MODULE fastCheckout : exerce les méthodes réelles du
# module (createPayment, retrievePayment, capturePayment) contre le backend
# Beassisted simulé, en bootstrappant PrestaShop.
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
    cp "$CONF_BAK" "$BACKEND/config.local.php"; rm -f "$CONF_BAK"
  else
    rm -f "$BACKEND/config.local.php"
  fi
}
trap cleanup EXIT
if [ -f "$BACKEND/config.local.php" ]; then CONF_BAK="$(mktemp)"; cp "$BACKEND/config.local.php" "$CONF_BAK"; fi

ok()   { echo "  ✅ $1"; PASS=$((PASS+1)); }
ko()   { echo "  ❌ $1"; FAIL=$((FAIL+1)); }
check() { if [ "$2" = "$3" ]; then ok "$1"; else ko "$1 (attendu « $2 », reçu « $3 »)"; fi }

rm -f "$TESTS/mock-stripe-capture.json" "$TESTS/mock-paypal-capture.json" "$TESTS/module-webhook-received.json" "$TESTS/mock-key.pem" "$TESTS/mock-cert.pem"
rm -f "$BACKEND/data/merchants.json" "$BACKEND/data/states.json" "$BACKEND/data/payments.json"

php -r '
$key = openssl_pkey_new(["private_key_bits"=>2048,"private_key_type"=>OPENSSL_KEYTYPE_RSA]);
$csr = openssl_csr_new(["commonName"=>"mock-paypal"], $key, ["digest_alg"=>"sha256"]);
$cert = openssl_csr_sign($csr, null, $key, 365, ["digest_alg"=>"sha256"]);
openssl_pkey_export($key, $keyPem); openssl_x509_export($cert, $certPem);
file_put_contents("'"$TESTS"'/mock-key.pem", $keyPem); file_put_contents("'"$TESTS"'/mock-cert.pem", $certPem);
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
    'commission_type' => 'percent',
    'commission_value' => 3,
    'storage_dir' => __DIR__ . '/data',
    'stripe_api_base' => 'http://127.0.0.1:$STRIPE_PORT',
    'stripe_oauth_base' => 'http://127.0.0.1:$STRIPE_PORT',
    'paypal_api_base' => 'http://127.0.0.1:$PAYPAL_PORT',
    'paypal_oauth_base' => 'http://127.0.0.1:$PAYPAL_PORT',
];
CONF

php -S 127.0.0.1:$STRIPE_PORT "$TESTS/mock-stripe.php" >/dev/null 2>&1 & STRIPE_PID=$!
php -S 127.0.0.1:$PAYPAL_PORT "$TESTS/mock-paypal.php" >/dev/null 2>&1 & PAYPAL_PID=$!
php -S 127.0.0.1:$BACKEND_PORT "$BACKEND/index.php" >/dev/null 2>&1 & BACKEND_PID=$!
sleep 1

echo "═══ Onboarding (Stripe + PayPal) pour obtenir une clé marchand ═══"
LOC=$(curl -s -o /dev/null -w '%{redirect_url}' "http://127.0.0.1:$BACKEND_PORT/onboarding/stripe/start?return_url=https%3A%2F%2Fshop.test%2Fadmin")
STATE=$(echo "$LOC" | sed -n 's/.*[?&]state=\([a-f0-9]*\).*/\1/p')
LOC2=$(curl -s -o /dev/null -w '%{redirect_url}' "http://127.0.0.1:$BACKEND_PORT/onboarding/stripe/callback?code=mockcode&state=$STATE")
MK=$(echo "$LOC2" | sed -n 's/.*[?&]fastcheckout_merchant_key=\([a-f0-9]*\).*/\1/p')
SACCT=$(echo "$LOC2" | sed -n 's/.*[?&]fastcheckout_stripe_account=\(acct_[a-z0-9_]*\).*/\1/p')

LOC3=$(curl -s -o /dev/null -w '%{redirect_url}' "http://127.0.0.1:$BACKEND_PORT/onboarding/paypal/start?return_url=https%3A%2F%2Fshop.test%2Fadmin&merchant_key=$MK")
RTU=$(echo "$LOC3" | sed -n 's/.*[?&]returnToPartnerUrl=\([^&]*\).*/\1/p')
DEC=$(php -r 'echo urldecode($argv[1]);' "$RTU")
STATE3=$(echo "$DEC" | sed -n 's/.*[?&]state=\([a-f0-9]*\).*/\1/p')
LOC4=$(curl -s -o /dev/null -w '%{redirect_url}' "http://127.0.0.1:$BACKEND_PORT/onboarding/paypal/callback?state=$STATE3&permissionsGranted=true")
PACCT=$(echo "$LOC4" | sed -n 's/.*[?&]fastcheckout_paypal_account=\([A-Za-z0-9]*\).*/\1/p')
check "onboarding → clé marchand" "1" "$( [ -n "$MK" ] && echo 1 || echo 0 )"
check "onboarding → compte Stripe" "acct_marchand_123" "$SACCT"
check "onboarding → compte PayPal" "MOCKMERCHANT123" "$PACCT"

echo ""
echo "═══ Test des méthodes réelles du module ═══"
cat > /tmp/fc_module_test.php <<PHP
<?php
require '$ROOT/config/config.inc.php';
\$ctx = Context::getContext();
\$sid = (int) Configuration::get('PS_SHOP_DEFAULT');
\$ctx->shop = new Shop(\$sid);
\$ctx->language = new Language((int) Configuration::get('PS_LANG_DEFAULT'));
Shop::setContext(Shop::CONTEXT_SHOP, \$sid);

// Simule un marchand déjà connecté (Stripe + PayPal)
Configuration::updateValue('FASTCHECKOUT_BACKEND_URL', 'http://127.0.0.1:$BACKEND_PORT');
Configuration::updateValue('FASTCHECKOUT_MERCHANT_KEY', '$MK');
Configuration::updateValue('FASTCHECKOUT_STRIPE_ACCOUNT', '$SACCT');
Configuration::updateValue('FASTCHECKOUT_PAYPAL_ACCOUNT', '$PACCT');

\$m = Module::getInstanceByName('fastcheckout');
echo "module=" . \$m->displayName . " v" . \$m->version . "\n";
echo "stripeConnected=" . (\$m->isStripeConnected() ? "1" : "0") . "\n";
echo "paypalConnected=" . (\$m->isPayPalConnected() ? "1" : "0") . "\n";

\$stripe = \$m->createPayment('stripe', 'https://shop.test/pr', 'https://shop.test/o', 'REF-MOD-S', 100.00, 'client@test.fr');
echo "stripe_url=" . (\$stripe['url'] ?? '') . "\n";
echo "stripe_err=" . (\$stripe['error'] ?? '') . "\n";

\$paypal = \$m->createPayment('paypal', 'https://shop.test/pr', 'https://shop.test/o', 'REF-MOD-P', 100.00, 'client@test.fr');
echo "paypal_url=" . (\$paypal['url'] ?? '') . "\n";
echo "paypal_err=" . (\$paypal['error'] ?? '') . "\n";

\$ret = \$m->retrievePayment('stripe', 'cs_test_mock_123');
echo "retrieve_stripe_status=" . (\$ret['status'] ?? '') . "\n";

\$cap = \$m->capturePayment('paypal', 'ORDER_MOCK_123');
echo "capture_paypal_status=" . (\$cap['status'] ?? '') . "\n";
PHP
OUT=$(php -d memory_limit=512M -d display_errors=1 /tmp/fc_module_test.php 2>&1)
echo "$OUT" | grep -E 'module=|stripeConnected=|paypalConnected='
check "module chargé" "1" "$(echo "$OUT" | grep -c 'module=fastCheckout')"
check "Stripe connecté (module)" "1" "$(echo "$OUT" | sed -n 's/^stripeConnected=//p')"
check "PayPal connecté (module)" "1" "$(echo "$OUT" | sed -n 's/^paypalConnected=//p')"
check "createPayment stripe → URL" "https://checkout.stripe.com/c/pay/cs_test_mock_123" "$(echo "$OUT" | sed -n 's/^stripe_url=//p')"
check "createPayment paypal → URL" "https://www.paypal.com/checkoutnow?token=ORDER_MOCK_123" "$(echo "$OUT" | sed -n 's/^paypal_url=//p')"
check "retrievePayment stripe → paid" "paid" "$(echo "$OUT" | sed -n 's/^retrieve_stripe_status=//p')"
check "capturePayment paypal → COMPLETED" "COMPLETED" "$(echo "$OUT" | sed -n 's/^capture_paypal_status=//p')"

echo ""
echo "Résultat : $PASS réussite(s), $FAIL échec(s)"
[ "$FAIL" -eq 0 ] && echo "✅ INTÉGRATION MODULE VALIDÉE" || echo "❌ ÉCHECS PRÉSENTS"
exit "$FAIL"
