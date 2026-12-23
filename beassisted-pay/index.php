<?php
/**
 * Beassisted Pay - backend de la plateforme (Stripe Connect + PayPal Commerce Platform)
 * ---------------------------------------------------------------------------
 * API légère, sans framework, qui détient les identifiants de la PLATEFORME
 * Beassisted et prélève une commission sur chaque paiement, quel que soit le
 * processeur choisi.
 *
 * Redondance anti-blocage : les deux processeurs fonctionnent en parallèle.
 *   - Stripe Connect   → CB (carte bancaire), commission via application_fee_amount,
 *                        solde reversé au compte connecté du marchand.
 *   - PayPal Commerce Platform → PayPal + CB, commission via platform_fees,
 *                        fonds versés directement au compte PayPal du marchand.
 * Si l'un des deux processeurs est indisponible ou déconnecté, l'autre continue.
 *
 * Endpoints :
 *   GET  /onboarding/stripe/start?return_url=…&merchant_key=…
 *   GET  /onboarding/stripe/callback
 *   GET  /onboarding/paypal/start?return_url=…&merchant_key=…
 *   GET  /onboarding/paypal/callback
 *   POST /create-payment                    → crée un paiement (provider=stripe|paypal)
 *   GET  /retrieve-payment                  → statut d'un paiement
 *   POST /capture-payment                   → capture un ordre PayPal approuvé
 *   POST /register-webhook                  → le module déclare son URL de notification
 *   POST /webhook/stripe                    → événements Stripe
 *   POST /webhook/paypal                    → événements PayPal
 *   GET  /health                            → monitoring
 *   GET  /admin/merchants                   → liste des marchands (auth)
 *   GET  /admin/payments                    → registre + commissions (auth)
 *   POST /admin/retry-webhooks              → relance les notifications non livrées
 *
 * Sécurité :
 *   - les identifiants de plateforme ne quittent jamais ce serveur ;
 *   - chaque marchand a une clé API dédiée (merchant_key) ;
 *   - les webhooks Stripe (HMAC) et PayPal (RSA + certificat) sont vérifiés ;
 *   - les endpoints /admin/* exigent un jeton Bearer (admin_token).
 */

declare(strict_types=1);

// ── Configuration ───────────────────────────────────────────────────────────
$configFile = __DIR__ . '/config.local.php';
if (!is_file($configFile)) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Backend non configuré (config.local.php manquant).']);
    exit;
}
$config = require $configFile;
$GLOBALS['fastcheckout_config'] = $config;
$storageDir = rtrim((string) $config['storage_dir'], '/');
if (!is_dir($storageDir)) {
    @mkdir($storageDir, 0755, true);
}

// ── Stockage JSON atomique ──────────────────────────────────────────────────
function storageRead(string $storageDir, string $name): array
{
    $file = $storageDir . '/' . $name . '.json';
    if (!is_file($file)) {
        return [];
    }
    $data = json_decode((string) file_get_contents($file), true);

    return is_array($data) ? $data : [];
}

function storageWrite(string $storageDir, string $name, array $data): void
{
    file_put_contents(
        $storageDir . '/' . $name . '.json',
        json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
        LOCK_EX
    );
}

function storageUpdate(string $storageDir, string $name, callable $fn): array
{
    $file = $storageDir . '/' . $name . '.json';
    $fp = fopen($file, 'c+');
    if ($fp === false) {
        return $fn([]);
    }

    flock($fp, LOCK_EX);
    $raw = (string) stream_get_contents($fp);
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        $data = [];
    }
    $data = $fn($data);
    if (!is_array($data)) {
        $data = [];
    }
    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);

    return $data;
}

// ── Helpers HTTP / sécurité ─────────────────────────────────────────────────
function jsonResponse(int $code, array $data): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_SLASHES);
    exit;
}

function appendQuery(string $url, array $params): string
{
    $sep = str_contains($url, '?') ? '&' : '?';

    return $url . $sep . http_build_query($params);
}

function bearerToken(): string
{
    $auth = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';

    return trim((string) preg_replace('/^Bearer\s+/i', '', (string) $auth));
}

function isAdminAuthorized(array $config): bool
{
    $expected = (string) ($config['admin_token'] ?? '');
    if ($expected === '') {
        return false;
    }

    return hash_equals($expected, bearerToken());
}

function commissionCents(array $config, float $amountEur): int
{
    $type = (string) ($config['commission_type'] ?? 'percent');
    $totalCents = (int) round($amountEur * 100);

    if ($type === 'fixed') {
        // Montant fixe en euros
        $value = (float) ($config['commission_value'] ?? 0);
        $fee = (int) round($value * 100);
    } elseif ($type === 'percent_fixed') {
        // Pourcentage + montant fixe (ex. 1,5 % + 0,25 €) sur le montant TTC
        $percent = (float) ($config['commission_value'] ?? 0);
        $fixedEur = (float) ($config['commission_fixed_value'] ?? 0);
        $fee = (int) round($amountEur * $percent + $fixedEur * 100);
    } else {
        // Pourcentage seul
        $value = (float) ($config['commission_value'] ?? 0);
        $fee = (int) round($amountEur * $value);
    }

    if ($fee < 0) {
        $fee = 0;
    }
    if ($fee >= $totalCents) {
        $fee = max(0, $totalCents - 1);
    }

    return $fee;
}

/**
 * Liste des moyens de paiement Stripe Checkout (cartes + wallets + méthodes
 * locales). 'card' active aussi Apple Pay / Google Pay / Link. Retombe sur
 * ['card'] si rien n'est configuré.
 */
function stripePaymentMethods(array $config): array
{
    $methods = (array) ($config['stripe_payment_methods'] ?? ['card']);
    $methods = array_values(array_filter(array_map('trim', $methods), static fn (string $m): bool => $m !== ''));

    return $methods !== [] ? $methods : ['card'];
}

// ── Client Stripe ───────────────────────────────────────────────────────────
function stripeApi(array $config, string $method, string $path, array $params = []): array
{
    $base = rtrim((string) ($config['stripe_api_base'] ?? 'https://api.stripe.com'), '/');
    $url = $base . '/v1' . $path;
    $headers = [
        'Authorization: Bearer ' . (string) $config['stripe_secret_key'],
        'Content-Type: application/x-www-form-urlencoded',
    ];

    $ch = curl_init();
    $opts = [
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_CONNECTTIMEOUT => 10,
    ];
    if ($method === 'POST') {
        $opts[CURLOPT_POST] = true;
        $opts[CURLOPT_POSTFIELDS] = http_build_query($params);
    } elseif ($method === 'GET' && $params) {
        $opts[CURLOPT_URL] = $url . '?' . http_build_query($params);
    }
    curl_setopt_array($ch, $opts);
    $body = (string) curl_exec($ch);
    $err = curl_error($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

    $json = json_decode($body, true);
    if ($err) {
        return ['error' => $err];
    }
    if ($code >= 400 || !is_array($json)) {
        return ['error' => $json['error']['message'] ?? ('HTTP ' . $code)];
    }

    return $json;
}

// ── Client PayPal ───────────────────────────────────────────────────────────
function paypalToken(array $config): string
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }

    $id = (string) $config['paypal_client_id'];
    $secret = (string) $config['paypal_client_secret'];
    $base = rtrim((string) $config['paypal_api_base'], '/');
    $ch = curl_init($base . '/v1/oauth2/token');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => 'grant_type=client_credentials',
        CURLOPT_HTTPHEADER => [
            'Authorization: Basic ' . base64_encode($id . ':' . $secret),
            'Content-Type: application/x-www-form-urlencoded',
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_CONNECTTIMEOUT => 10,
    ]);
    $body = (string) curl_exec($ch);
    $err = curl_error($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $json = json_decode($body, true);
    if ($err || $code >= 400 || !is_array($json) || empty($json['access_token'])) {
        return '';
    }
    $cache = (string) $json['access_token'];

    return $cache;
}

function paypalAuthAssertion(string $clientId, string $payerId): string
{
    $b64 = fn (string $s): string => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    $header = $b64('{"alg":"none"}');
    $payload = $b64(json_encode(['iss' => $clientId, 'payer_id' => $payerId]));

    return $header . '.' . $payload . '.';
}

function paypalApi(array $config, string $method, string $path, ?array $json = null, string $payerId = ''): array
{
    $token = paypalToken($config);
    if ($token === '') {
        return ['error' => 'Échec de l\'authentification PayPal.'];
    }

    $base = rtrim((string) $config['paypal_api_base'], '/');
    $headers = ['Authorization: Bearer ' . $token, 'Content-Type: application/json'];
    if ($payerId !== '') {
        $headers[] = 'PayPal-Auth-Assertion: ' . paypalAuthAssertion((string) $config['paypal_client_id'], $payerId);
    }

    $ch = curl_init($base . $path);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_CONNECTTIMEOUT => 10,
    ];
    if ($method === 'POST') {
        $opts[CURLOPT_POST] = true;
        if ($json !== null) {
            $opts[CURLOPT_POSTFIELDS] = json_encode($json);
        }
    }
    curl_setopt_array($ch, $opts);
    $body = (string) curl_exec($ch);
    $err = curl_error($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

    $data = json_decode($body, true);
    if ($err) {
        return ['error' => $err];
    }
    if ($code >= 400 || !is_array($data)) {
        return ['error' => $data['message'] ?? $data['name'] ?? ('HTTP ' . $code)];
    }

    return $data;
}

// ── Registre des paiements + relance ────────────────────────────────────────
function paymentsUpsert(string $storageDir, string $paymentId, array $record): void
{
    storageUpdate($storageDir, 'payments', function (array $payments) use ($paymentId, $record): array {
        $payments[$paymentId] = array_merge($payments[$paymentId] ?? [], $record);

        return $payments;
    });
}

function relayNotification(array $merchant, array $notification, string $merchantKey): array
{
    $body = json_encode($notification);
    $sig = hash_hmac('sha256', $body, $merchantKey);

    $ch = curl_init($merchant['webhook_url']);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $body,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Beassisted-Signature: ' . $sig],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 10,
    ]);
    curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = (string) curl_error($ch);

    return [
        'delivered' => $code >= 200 && $code < 300,
        'http_code' => $code,
        'error' => $err !== '' ? $err : null,
    ];
}

/** Retrouve le marchand propriétaire d'un paiement à partir du registre. */
function findMerchantForPayment(array $merchants, array $payment): ?array
{
    $provider = (string) ($payment['provider'] ?? '');
    $account = (string) ($payment['account_ref'] ?? '');

    foreach ($merchants as $k => $m) {
        if ($provider === 'stripe' && ($m['stripe_account_id'] ?? '') === $account) {
            return [$k, $m];
        }
        if ($provider === 'paypal' && ($m['paypal_merchant_id'] ?? '') === $account) {
            return [$k, $m];
        }
    }

    return null;
}

/**
 * Idempotence : retrouve un paiement « en attente » déjà créé pour la même
 * commande (même processeur + même compte + même référence), pour réutiliser
 * l'ordre au lieu d'en créer un second (pas de double débit).
 */
function findPendingPaymentByRef(string $storageDir, string $provider, string $accountRef, string $orderRef): ?array
{
    foreach (storageRead($storageDir, 'payments') as $id => $p) {
        if (($p['provider'] ?? '') === $provider
            && ($p['account_ref'] ?? '') === $accountRef
            && ($p['order_ref'] ?? '') === $orderRef
            && ($p['status'] ?? '') === 'pending') {
            return ['id' => $id, 'payment' => $p];
        }
    }

    return null;
}

function retryPendingDeliveries(string $storageDir, array $config): int
{
    $max = (int) ($config['webhook_max_attempts'] ?? 5);
    $payments = storageRead($storageDir, 'payments');
    $merchants = storageRead($storageDir, 'merchants');
    $retried = 0;

    foreach ($payments as $paymentId => $p) {
        if (($p['status'] ?? '') !== 'paid') {
            continue;
        }
        if (($p['webhook_delivered'] ?? false)) {
            continue;
        }
        if ((int) ($p['webhook_attempts'] ?? 0) >= $max) {
            continue;
        }

        $found = findMerchantForPayment($merchants, $p);
        if ($found === null) {
            paymentsUpsert($storageDir, $paymentId, [
                'webhook_delivered' => false,
                'webhook_error' => 'Marchand inconnu ou webhook non enregistré',
            ]);
            continue;
        }
        [$merchantKey, $merchant] = $found;
        if (empty($merchant['webhook_url'])) {
            paymentsUpsert($storageDir, $paymentId, [
                'webhook_delivered' => false,
                'webhook_error' => 'Marchand inconnu ou webhook non enregistré',
            ]);
            continue;
        }

        $result = relayNotification($merchant, [
            'payment_id' => $paymentId,
            'provider' => $p['provider'] ?? '',
            'client_reference_id' => $p['order_ref'] ?? '',
            'payment_status' => 'paid',
        ], $merchantKey);

        paymentsUpsert($storageDir, $paymentId, [
            'webhook_delivered' => $result['delivered'],
            'webhook_http_code' => $result['http_code'],
            'webhook_error' => $result['error'],
            'webhook_attempts' => ((int) ($p['webhook_attempts'] ?? 0)) + 1,
        ]);
        $retried++;
    }

    return $retried;
}

// ── Vérification des webhooks ───────────────────────────────────────────────
function verifyStripeWebhook(array $config, string $payload): bool
{
    $secret = (string) $config['stripe_webhook_secret'];
    $sig = $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '';
    if ($secret === '' || !preg_match('/^t=(\d+)(?:,v1=[a-f0-9]+)+$/', $sig, $m)) {
        return false;
    }

    // Tolérance anti-rejeu : 5 minutes autour du timestamp émis par Stripe.
    if (abs((int) $m[1] - time()) > 300) {
        return false;
    }

    $signedPayload = $m[1] . '.' . $payload;
    preg_match_all('/v1=([a-f0-9]+)/', $sig, $matches);
    foreach ($matches[1] as $v1) {
        // Accepte n'importe laquelle des signatures v1 (secrets qui se chevauchent).
        if (hash_equals(hash_hmac('sha256', $signedPayload, $secret), $v1)) {
            return true;
        }
    }

    return false;
}

function verifyPaypalWebhook(array $config, string $payload): bool
{
    $webhookId = (string) ($config['paypal_webhook_id'] ?? '');
    if ($webhookId === '') {
        return false;
    }

    $transmissionId = $_SERVER['HTTP_PAYPAL_TRANSMISSION_ID'] ?? '';
    $transmissionTime = $_SERVER['HTTP_PAYPAL_TRANSMISSION_TIME'] ?? '';
    $transmissionSig = $_SERVER['HTTP_PAYPAL_TRANSMISSION_SIG'] ?? '';
    $certUrl = $_SERVER['HTTP_PAYPAL_CERT_URL'] ?? '';
    if ($transmissionId === '' || $transmissionTime === '' || $transmissionSig === '' || $certUrl === '') {
        return false;
    }

    $crc = sprintf('%08X', crc32($payload));
    $message = $transmissionId . '|' . $transmissionTime . '|' . $webhookId . '|' . $crc;
    $sig = base64_decode($transmissionSig);
    if ($sig === false) {
        return false;
    }

    $cert = @file_get_contents($certUrl);
    if ($cert === false) {
        return false;
    }
    $pubkey = openssl_pkey_get_public($cert);
    if ($pubkey === false) {
        return false;
    }

    return openssl_verify($message, $sig, $pubkey, OPENSSL_ALGO_SHA256) === 1;
}

/** Confirme un paiement + relance la notification signée au module. */
function confirmPaymentAndRelay(string $storageDir, array $config, string $paymentId): void
{
    paymentsUpsert($storageDir, $paymentId, ['status' => 'paid', 'paid_at' => time()]);

    $payments = storageRead($storageDir, 'payments');
    $payment = $payments[$paymentId] ?? null;
    if ($payment === null) {
        return;
    }

    $merchants = storageRead($storageDir, 'merchants');
    $found = findMerchantForPayment($merchants, $payment);
    if ($found === null) {
        paymentsUpsert($storageDir, $paymentId, [
            'webhook_delivered' => false,
            'webhook_error' => 'Marchand inconnu ou webhook non enregistré',
        ]);

        return;
    }
    [$merchantKey, $merchant] = $found;

    if (!empty($merchant['webhook_url'])) {
        $result = relayNotification($merchant, [
            'payment_id' => $paymentId,
            'provider' => $payment['provider'] ?? '',
            'client_reference_id' => $payment['order_ref'] ?? '',
            'payment_status' => 'paid',
        ], $merchantKey);

        paymentsUpsert($storageDir, $paymentId, [
            'webhook_delivered' => $result['delivered'],
            'webhook_http_code' => $result['http_code'],
            'webhook_error' => $result['error'],
            'webhook_attempts' => 1,
        ]);
    } else {
        paymentsUpsert($storageDir, $paymentId, [
            'webhook_delivered' => false,
            'webhook_error' => 'Marchand inconnu ou webhook non enregistré',
        ]);
    }
}

// ── Routage ─────────────────────────────────────────────────────────────────
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/';
$base = rtrim((string) (parse_url((string) $config['backend_url'], PHP_URL_PATH) ?? ''), '/');
if ($base !== '' && str_starts_with($path, $base)) {
    $path = substr($path, strlen($base));
}
$path = '/' . trim($path, '/');

/* ---------------------------------------------------------------------------
 * Onboarding - Stripe
 * ------------------------------------------------------------------------- */
if ($method === 'GET' && $path === '/onboarding/stripe/start') {
    $returnUrl = (string) ($_GET['return_url'] ?? '');
    if ($returnUrl === '' || !preg_match('#^https?://#', $returnUrl)) {
        jsonResponse(400, ['error' => 'return_url invalide']);
    }

    $state = bin2hex(random_bytes(18));
    $states = storageRead($storageDir, 'states');
    $states['stripe:' . $state] = [
        'return_url' => $returnUrl,
        'merchant_key' => (string) ($_GET['merchant_key'] ?? ''),
        'created_at' => time(),
    ];
    storageWrite($storageDir, 'states', $states);

    $redirectUrl = $config['backend_url'] . '/onboarding/stripe/callback';
    $oauthBase = rtrim((string) ($config['stripe_oauth_base'] ?? 'https://connect.stripe.com'), '/');
    header('Location: ' . $oauthBase . '/oauth/authorize?' . http_build_query([
        'response_type' => 'code',
        'client_id' => $config['stripe_connect_client_id'],
        'scope' => 'read_write',
        'redirect_uri' => $redirectUrl,
        'state' => $state,
    ]));
    exit;
}

if ($method === 'GET' && $path === '/onboarding/stripe/callback') {
    $code = (string) ($_GET['code'] ?? '');
    $error = (string) ($_GET['error'] ?? '');
    $errorDesc = (string) ($_GET['error_description'] ?? '');
    $state = (string) ($_GET['state'] ?? '');

    $states = storageRead($storageDir, 'states');
    $pending = $states['stripe:' . $state] ?? null;
    unset($states['stripe:' . $state]);
    storageWrite($storageDir, 'states', $states);

    $returnUrl = is_array($pending) ? (string) ($pending['return_url'] ?? '') : '';
    $existingKey = is_array($pending) ? (string) ($pending['merchant_key'] ?? '') : '';

    if ($error !== '') {
        $message = $errorDesc !== '' ? $errorDesc : $error;
        if ($returnUrl !== '') {
            header('Location: ' . appendQuery($returnUrl, ['fastcheckout_error' => $message]));
            exit;
        }
        jsonResponse(400, ['error' => $message]);
    }
    if ($returnUrl === '' || $code === '') {
        jsonResponse(400, ['error' => 'État d\'onboarding inconnu ou code manquant.']);
    }

    $oauthBase = rtrim((string) ($config['stripe_oauth_base'] ?? 'https://connect.stripe.com'), '/');
    $ch = curl_init($oauthBase . '/oauth/token');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query([
            'client_secret' => $config['stripe_secret_key'],
            'code' => $code,
            'grant_type' => 'authorization_code',
        ]),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
    ]);
    $oauthBody = (string) curl_exec($ch);
    $res = json_decode($oauthBody, true) ?: [];

    if (isset($res['error']) || empty($res['stripe_user_id'])) {
        jsonResponse(502, ['error' => 'Échec de l\'échange du code : ' . ($res['error_description'] ?? $res['error'] ?? 'inconnu')]);
    }
    $stripeAccountId = (string) $res['stripe_user_id'];

    $merchants = storageRead($storageDir, 'merchants');
    $merchantKey = $existingKey !== '' && isset($merchants[$existingKey]) ? $existingKey : null;
    if ($merchantKey === null) {
        foreach ($merchants as $k => $m) {
            if (($m['stripe_account_id'] ?? '') === $stripeAccountId) {
                $merchantKey = $k;
                break;
            }
        }
    }
    if ($merchantKey === null) {
        $merchantKey = bin2hex(random_bytes(24));
    }
    $merchants[$merchantKey]['stripe_account_id'] = $stripeAccountId;
    if (!isset($merchants[$merchantKey]['created_at'])) {
        $merchants[$merchantKey]['created_at'] = time();
    }
    storageWrite($storageDir, 'merchants', $merchants);

    header('Location: ' . appendQuery($returnUrl, [
        'fastcheckout_merchant_key' => $merchantKey,
        'fastcheckout_stripe_account' => $stripeAccountId,
    ]));
    exit;
}

/* ---------------------------------------------------------------------------
 * Onboarding - PayPal
 * ------------------------------------------------------------------------- */
if ($method === 'GET' && $path === '/onboarding/paypal/start') {
    $returnUrl = (string) ($_GET['return_url'] ?? '');
    if ($returnUrl === '' || !preg_match('#^https?://#', $returnUrl)) {
        jsonResponse(400, ['error' => 'return_url invalide']);
    }

    $sellerNonce = bin2hex(random_bytes(16));
    $state = bin2hex(random_bytes(18));
    $states = storageRead($storageDir, 'states');
    $states['paypal:' . $state] = [
        'seller_nonce' => $sellerNonce,
        'return_url' => $returnUrl,
        'merchant_key' => (string) ($_GET['merchant_key'] ?? ''),
        'created_at' => time(),
    ];
    storageWrite($storageDir, 'states', $states);

    $callbackUrl = $config['backend_url'] . '/onboarding/paypal/callback?state=' . $state;
    $oauthBase = rtrim((string) $config['paypal_oauth_base'], '/');
    header('Location: ' . $oauthBase . '/bizsignup/partner/entry?' . http_build_query([
        'partnerId' => $config['partner_id'],
        'product' => 'ppcp',
        'integrationType' => 'FO',
        'features' => 'PAYMENT,REFUND',
        'partnerClientId' => $config['paypal_client_id'],
        'sellerNonce' => $sellerNonce,
        'returnToPartnerUrl' => $callbackUrl,
    ]));
    exit;
}

if ($method === 'GET' && $path === '/onboarding/paypal/callback') {
    $state = (string) ($_GET['state'] ?? '');

    $states = storageRead($storageDir, 'states');
    $pending = $states['paypal:' . $state] ?? null;
    unset($states['paypal:' . $state]);
    storageWrite($storageDir, 'states', $states);

    $returnUrl = is_array($pending) ? (string) ($pending['return_url'] ?? '') : '';
    $sellerNonce = is_array($pending) ? (string) ($pending['seller_nonce'] ?? '') : '';
    $existingKey = is_array($pending) ? (string) ($pending['merchant_key'] ?? '') : '';

    $permissionsGranted = (string) ($_GET['permissionsGranted'] ?? '') === 'true';
    if ($returnUrl !== '' && !$permissionsGranted) {
        $message = (string) ($_GET['returnMessage'] ?? 'Onboarding PayPal annulé');
        header('Location: ' . appendQuery($returnUrl, ['fastcheckout_error' => $message]));
        exit;
    }
    if ($returnUrl === '' || $sellerNonce === '') {
        jsonResponse(400, ['error' => 'État d\'onboarding inconnu.']);
    }

    $integration = paypalApi(
        $config,
        'GET',
        '/v1/customer/partners/' . rawurlencode((string) $config['partner_id']) . '/merchant-integrations/' . rawurlencode($sellerNonce)
    );
    if (isset($integration['error']) || empty($integration['merchant_id'])) {
        jsonResponse(502, ['error' => 'Échec de l\'échange du nonce : ' . ($integration['error'] ?? 'inconnu')]);
    }

    $merchantId = (string) $integration['merchant_id'];
    $payerId = (string) ($integration['payer_id'] ?? $merchantId);

    $merchants = storageRead($storageDir, 'merchants');
    $merchantKey = $existingKey !== '' && isset($merchants[$existingKey]) ? $existingKey : null;
    if ($merchantKey === null) {
        foreach ($merchants as $k => $m) {
            if (($m['paypal_merchant_id'] ?? '') === $merchantId) {
                $merchantKey = $k;
                break;
            }
        }
    }
    if ($merchantKey === null) {
        $merchantKey = bin2hex(random_bytes(24));
    }
    $merchants[$merchantKey]['paypal_merchant_id'] = $merchantId;
    $merchants[$merchantKey]['paypal_payer_id'] = $payerId;
    if (!isset($merchants[$merchantKey]['created_at'])) {
        $merchants[$merchantKey]['created_at'] = time();
    }
    storageWrite($storageDir, 'merchants', $merchants);

    header('Location: ' . appendQuery($returnUrl, [
        'fastcheckout_merchant_key' => $merchantKey,
        'fastcheckout_paypal_account' => $merchantId,
    ]));
    exit;
}

/* ---------------------------------------------------------------------------
 * POST /create-payment
 * JSON : merchant_key, provider ('stripe'|'paypal'), amount_eur, currency,
 *        order_ref, customer_email, success_url, cancel_url
 * ------------------------------------------------------------------------- */
if ($method === 'POST' && $path === '/create-payment') {
    $body = json_decode((string) file_get_contents('php://input'), true) ?: [];

    $merchantKey = (string) ($body['merchant_key'] ?? '');
    $provider = strtolower((string) ($body['provider'] ?? ''));
    $amountEur = (float) ($body['amount_eur'] ?? 0);
    $currency = strtoupper((string) ($body['currency'] ?? 'EUR'));
    $orderRef = (string) ($body['order_ref'] ?? '');
    $email = (string) ($body['customer_email'] ?? '');
    $successUrl = (string) ($body['success_url'] ?? '');
    $cancelUrl = (string) ($body['cancel_url'] ?? '');

    $merchants = storageRead($storageDir, 'merchants');
    $merchant = $merchants[$merchantKey] ?? null;
    if ($merchant === null) {
        jsonResponse(401, ['error' => 'Clé marchand invalide.']);
    }
    if ($amountEur <= 0 || $orderRef === '' || !preg_match('#^https?://#', $successUrl)) {
        jsonResponse(400, ['error' => 'Paramètres manquants ou invalides.']);
    }

    $totalCents = (int) round($amountEur * 100);
    $fee = commissionCents($config, $amountEur);

    if ($provider === 'stripe') {
        if (empty($merchant['stripe_account_id'])) {
            jsonResponse(409, ['error' => 'Stripe non connecté pour ce marchand.']);
        }
        $existing = findPendingPaymentByRef($storageDir, 'stripe', $merchant['stripe_account_id'], $orderRef);
        if ($existing !== null && !empty($existing['payment']['url'])) {
            jsonResponse(200, ['url' => $existing['payment']['url'], 'payment_id' => $existing['id'], 'provider' => 'stripe']);
        }
        $session = stripeApi($config, 'POST', '/checkout/sessions', [
            'mode' => 'payment',
            'payment_method_types' => stripePaymentMethods($config),
            'line_items[0][price_data][currency]' => strtolower($currency),
            'line_items[0][price_data][unit_amount]' => $totalCents,
            'line_items[0][price_data][product_data][name]' => 'Commande ' . $orderRef,
            'line_items[0][quantity]' => 1,
            'customer_email' => $email,
            'client_reference_id' => $orderRef,
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
            'payment_intent_data[application_fee_amount]' => $fee,
            'payment_intent_data[transfer_data][destination]' => $merchant['stripe_account_id'],
            'payment_intent_data[metadata][merchant]' => $merchantKey,
        ]);

        if (isset($session['error']) || empty($session['url'])) {
            jsonResponse(502, ['error' => $session['error'] ?? 'Session non créée']);
        }

        paymentsUpsert($storageDir, (string) $session['id'], [
            'provider' => 'stripe',
            'account_ref' => $merchant['stripe_account_id'],
            'order_ref' => $orderRef,
            'url' => $session['url'],
            'amount_cents' => $totalCents,
            'fee_cents' => $fee,
            'currency' => $currency,
            'status' => 'pending',
            'webhook_attempts' => 0,
            'created_at' => time(),
        ]);

        jsonResponse(200, ['url' => $session['url'], 'payment_id' => $session['id'], 'provider' => 'stripe']);
    }

    if ($provider === 'paypal') {
        if (empty($merchant['paypal_merchant_id'])) {
            jsonResponse(409, ['error' => 'PayPal non connecté pour ce marchand.']);
        }
        $existing = findPendingPaymentByRef($storageDir, 'paypal', $merchant['paypal_merchant_id'], $orderRef);
        if ($existing !== null && !empty($existing['payment']['url'])) {
            jsonResponse(200, ['url' => $existing['payment']['url'], 'payment_id' => $existing['id'], 'provider' => 'paypal']);
        }
        $order = paypalApi($config, 'POST', '/v2/checkout/orders', [
            'intent' => 'CAPTURE',
            'purchase_units' => [[
                'reference_id' => $orderRef,
                'custom_id' => $orderRef,
                'amount' => ['currency_code' => $currency, 'value' => number_format($amountEur, 2, '.', '')],
                'payee' => ['merchant_id' => $merchant['paypal_merchant_id']],
                'payment_instruction' => [
                    'platform_fees' => [[
                        'amount' => ['currency_code' => $currency, 'value' => number_format($fee / 100, 2, '.', '')],
                    ]],
                ],
            ]],
            'application_context' => [
                'return_url' => $successUrl,
                'cancel_url' => $cancelUrl,
                'brand_name' => 'Beassisted Pay',
            ],
        ], $merchant['paypal_payer_id']);

        if (isset($order['error']) || empty($order['id'])) {
            jsonResponse(502, ['error' => $order['error'] ?? 'Ordre non créé']);
        }

        $approve = '';
        foreach (($order['links'] ?? []) as $l) {
            if (($l['rel'] ?? '') === 'approve') {
                $approve = (string) $l['href'];
                break;
            }
        }
        if ($approve === '') {
            jsonResponse(502, ['error' => 'Pas de lien d\'approbation renvoyé par PayPal']);
        }

        paymentsUpsert($storageDir, (string) $order['id'], [
            'provider' => 'paypal',
            'account_ref' => $merchant['paypal_merchant_id'],
            'order_ref' => $orderRef,
            'url' => $approve,
            'amount_cents' => $totalCents,
            'fee_cents' => $fee,
            'currency' => $currency,
            'status' => 'pending',
            'webhook_attempts' => 0,
            'created_at' => time(),
        ]);

        jsonResponse(200, ['url' => $approve, 'payment_id' => $order['id'], 'provider' => 'paypal']);
    }

    jsonResponse(400, ['error' => 'provider invalide (attendu stripe ou paypal).']);
}

/* ---------------------------------------------------------------------------
 * GET /retrieve-payment?merchant_key=…&provider=…&payment_id=…
 * ------------------------------------------------------------------------- */
if ($method === 'GET' && $path === '/retrieve-payment') {
    $merchantKey = (string) ($_GET['merchant_key'] ?? '');
    $provider = strtolower((string) ($_GET['provider'] ?? ''));
    $paymentId = (string) ($_GET['payment_id'] ?? '');

    $merchants = storageRead($storageDir, 'merchants');
    $merchant = $merchants[$merchantKey] ?? null;
    if ($merchant === null || $paymentId === '') {
        jsonResponse(401, ['error' => 'Accès refusé.']);
    }

    if ($provider === 'stripe') {
        $session = stripeApi($config, 'GET', '/checkout/sessions/' . rawurlencode($paymentId));
        if (isset($session['error'])) {
            jsonResponse(502, ['error' => $session['error']]);
        }
        $destination = (string) ($session['payment_intent']['transfer_data']['destination'] ?? '');
        if ($destination !== '' && $destination !== ($merchant['stripe_account_id'] ?? '')) {
            jsonResponse(403, ['error' => 'Session étrangère.']);
        }
        jsonResponse(200, [
            'status' => (string) ($session['payment_status'] ?? ''),
            'order_ref' => (string) ($session['client_reference_id'] ?? ''),
        ]);
    }

    if ($provider === 'paypal') {
        $order = paypalApi($config, 'GET', '/v2/checkout/orders/' . rawurlencode($paymentId), null, $merchant['paypal_payer_id'] ?? '');
        if (isset($order['error'])) {
            jsonResponse(502, ['error' => $order['error']]);
        }
        $payee = (string) ($order['purchase_units'][0]['payee']['merchant_id'] ?? '');
        if ($payee !== '' && $payee !== ($merchant['paypal_merchant_id'] ?? '')) {
            jsonResponse(403, ['error' => 'Ordre étranger.']);
        }
        $unit = $order['purchase_units'][0] ?? [];
        jsonResponse(200, [
            'status' => (string) ($order['status'] ?? ''),
            'order_ref' => (string) ($unit['custom_id'] ?? $unit['reference_id'] ?? ''),
        ]);
    }

    jsonResponse(400, ['error' => 'provider invalide.']);
}

/* ---------------------------------------------------------------------------
 * POST /capture-payment  (PayPal : capture d'un ordre approuvé)
 * JSON : merchant_key, provider, payment_id
 * ------------------------------------------------------------------------- */
if ($method === 'POST' && $path === '/capture-payment') {
    $body = json_decode((string) file_get_contents('php://input'), true) ?: [];
    $merchantKey = (string) ($body['merchant_key'] ?? '');
    $provider = strtolower((string) ($body['provider'] ?? ''));
    $paymentId = (string) ($body['payment_id'] ?? '');

    $merchants = storageRead($storageDir, 'merchants');
    $merchant = $merchants[$merchantKey] ?? null;
    if ($merchant === null || $paymentId === '') {
        jsonResponse(401, ['error' => 'Accès refusé.']);
    }
    if ($provider !== 'paypal') {
        jsonResponse(400, ['error' => 'La capture ne concerne que PayPal.']);
    }

    $capture = paypalApi($config, 'POST', '/v2/checkout/orders/' . rawurlencode($paymentId) . '/capture', null, $merchant['paypal_payer_id'] ?? '');
    if (isset($capture['error'])) {
        jsonResponse(502, ['error' => $capture['error']]);
    }

    $status = (string) ($capture['status'] ?? '');
    if ($status === 'COMPLETED') {
        paymentsUpsert($storageDir, $paymentId, ['status' => 'paid', 'paid_at' => time()]);
    }

    jsonResponse(200, ['status' => $status]);
}

/* ---------------------------------------------------------------------------
 * POST /register-webhook
 * ------------------------------------------------------------------------- */
if ($method === 'POST' && $path === '/register-webhook') {
    $body = json_decode((string) file_get_contents('php://input'), true) ?: [];
    $merchantKey = (string) ($body['merchant_key'] ?? '');
    $webhookUrl = (string) ($body['webhook_url'] ?? '');

    $merchants = storageRead($storageDir, 'merchants');
    if (!isset($merchants[$merchantKey])) {
        jsonResponse(401, ['error' => 'Clé marchand invalide.']);
    }
    if ($webhookUrl === '' || !preg_match('#^https?://#', $webhookUrl)) {
        jsonResponse(400, ['error' => 'webhook_url invalide']);
    }

    storageUpdate($storageDir, 'merchants', function (array $merchants) use ($merchantKey, $webhookUrl): array {
        if (isset($merchants[$merchantKey])) {
            $merchants[$merchantKey]['webhook_url'] = $webhookUrl;
        }

        return $merchants;
    });

    jsonResponse(200, ['ok' => true]);
}

/* ---------------------------------------------------------------------------
 * GET /connection-status?merchant_key=…
 * Renvoie l'état de la connexion du marchand (comptes + webhook enregistré),
 * pour que le module puisse vérifier que tout est opérationnel.
 * ------------------------------------------------------------------------- */
if ($method === 'GET' && $path === '/connection-status') {
    $merchantKey = (string) ($_GET['merchant_key'] ?? '');
    $merchants = storageRead($storageDir, 'merchants');
    $merchant = $merchants[$merchantKey] ?? null;
    if ($merchant === null) {
        jsonResponse(200, ['merchant_found' => false]);
    }

    jsonResponse(200, [
        'merchant_found' => true,
        'stripe_connected' => !empty($merchant['stripe_account_id']),
        'paypal_connected' => !empty($merchant['paypal_merchant_id']),
        'webhook_url' => (string) ($merchant['webhook_url'] ?? ''),
    ]);
}

/* ---------------------------------------------------------------------------
 * POST /webhook/stripe
 * ------------------------------------------------------------------------- */
if ($method === 'POST' && $path === '/webhook/stripe') {
    $payload = (string) file_get_contents('php://input');
    if (!verifyStripeWebhook($config, $payload)) {
        jsonResponse(400, ['error' => 'Signature invalide.']);
    }

    retryPendingDeliveries($storageDir, $config);

    $event = json_decode($payload, true);
    $type = (string) ($event['type'] ?? '');
    if ($type !== 'checkout.session.completed') {
        jsonResponse(200, ['received' => true]);
    }

    $session = $event['data']['object'] ?? [];
    $sessionId = (string) ($session['id'] ?? '');
    if ($sessionId !== '') {
        confirmPaymentAndRelay($storageDir, $config, $sessionId);
    }

    jsonResponse(200, ['received' => true]);
}

/* ---------------------------------------------------------------------------
 * POST /webhook/paypal
 * ------------------------------------------------------------------------- */
if ($method === 'POST' && $path === '/webhook/paypal') {
    $payload = (string) file_get_contents('php://input');
    if (!verifyPaypalWebhook($config, $payload)) {
        jsonResponse(400, ['error' => 'Signature invalide.']);
    }

    retryPendingDeliveries($storageDir, $config);

    $event = json_decode($payload, true);
    $type = (string) ($event['event_type'] ?? '');
    if ($type !== 'PAYMENT.CAPTURE.COMPLETED') {
        jsonResponse(200, ['received' => true]);
    }

    $resource = is_array($event['resource'] ?? null) ? $event['resource'] : [];
    $orderId = (string) ($resource['supplementary_data']['related_ids']['order_id'] ?? '');
    if ($orderId !== '') {
        confirmPaymentAndRelay($storageDir, $config, $orderId);
    }

    jsonResponse(200, ['received' => true]);
}

/* ---------------------------------------------------------------------------
 * GET /health
 * ------------------------------------------------------------------------- */
if ($method === 'GET' && $path === '/health') {
    jsonResponse(200, [
        'ok' => true,
        'merchants' => count(storageRead($storageDir, 'merchants')),
        'payments' => count(storageRead($storageDir, 'payments')),
    ]);
}

/* ---------------------------------------------------------------------------
 * GET /admin/merchants
 * ------------------------------------------------------------------------- */
if ($method === 'GET' && $path === '/admin/merchants') {
    if (!isAdminAuthorized($config)) {
        jsonResponse(401, ['error' => 'Non autorisé.']);
    }

    $rows = [];
    foreach (storageRead($storageDir, 'merchants') as $key => $m) {
        $rows[] = [
            'merchant_key' => $key,
            'stripe_account_id' => $m['stripe_account_id'] ?? '',
            'paypal_merchant_id' => $m['paypal_merchant_id'] ?? '',
            'webhook_url' => $m['webhook_url'] ?? '',
            'created_at' => $m['created_at'] ?? 0,
        ];
    }

    jsonResponse(200, ['merchants' => $rows]);
}

/* ---------------------------------------------------------------------------
 * GET /admin/payments
 * ------------------------------------------------------------------------- */
if ($method === 'GET' && $path === '/admin/payments') {
    if (!isAdminAuthorized($config)) {
        jsonResponse(401, ['error' => 'Non autorisé.']);
    }

    $payments = storageRead($storageDir, 'payments');
    $summary = ['paid_count' => 0, 'pending_count' => 0, 'failed_count' => 0, 'total_fee_cents' => 0, 'total_amount_cents' => 0];
    foreach ($payments as $p) {
        $status = (string) ($p['status'] ?? '');
        if ($status === 'paid') {
            $summary['paid_count']++;
            $summary['total_fee_cents'] += (int) ($p['fee_cents'] ?? 0);
            $summary['total_amount_cents'] += (int) ($p['amount_cents'] ?? 0);
        } elseif ($status === 'failed') {
            $summary['failed_count']++;
        } else {
            $summary['pending_count']++;
        }
    }

    jsonResponse(200, [
        'payments' => array_values($payments),
        'summary' => $summary,
        'summary_eur' => [
            'total_fee_eur' => $summary['total_fee_cents'] / 100,
            'total_amount_eur' => $summary['total_amount_cents'] / 100,
        ],
    ]);
}

/* ---------------------------------------------------------------------------
 * POST /admin/retry-webhooks
 * ------------------------------------------------------------------------- */
if ($method === 'POST' && $path === '/admin/retry-webhooks') {
    if (!isAdminAuthorized($config)) {
        jsonResponse(401, ['error' => 'Non autorisé.']);
    }

    jsonResponse(200, ['retried' => retryPendingDeliveries($storageDir, $config)]);
}

jsonResponse(404, ['error' => 'Endpoint inconnu.']);
