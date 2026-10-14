<?php
/**
 * Beassisted Pay — backend de la plateforme (PayPal Commerce Platform)
 * ---------------------------------------------------------------------------
 * API légère, sans framework, qui détient les identifiants de la PLATEFORME
 * Beassisted (partenaire PayPal) et prélève une commission sur chaque paiement.
 *
 * Modèle « multiparty » : le marchand (vendeur) est le bénéficiaire direct
 * (payee.merchant_id) et reçoit ses fonds sur son compte PayPal ; la plateforme
 * prélève sa commission via `platform_fees`. Le client peut payer par PayPal
 * ou par carte (CB) via la page hébergée PayPal.
 *
 * Endpoints :
 *   GET  /onboarding/start?return_url=…     → redirige vers l'onboarding PayPal
 *   GET  /onboarding/callback               → échange le sellerNonce → merchant_id
 *   POST /create-order                      → crée un ordre PayPal (commission +
 *                                              paiement direct au marchand)
 *   GET  /retrieve-order                    → statut d'un ordre (pour le module)
 *   POST /capture-order                     → capture un ordre approuvé
 *   POST /register-webhook                  → le module déclare son URL de notification
 *   POST /webhook                           → événements PayPal (confirmation)
 *   GET  /health                            → monitoring (marchands, paiements)
 *   GET  /admin/merchants                   → liste des marchands (auth plateforme)
 *   GET  /admin/payments                    → registre des paiements + commissions
 *   POST /admin/retry-webhooks              → relance les notifications non livrées
 *
 * Sécurité :
 *   - les identifiants de plateforme ne quittent jamais ce serveur ;
 *   - chaque marchand a une clé API dédiée (marchand) pour s'authentifier ;
 *   - le webhook PayPal est vérifié (signature PAYPAL-TRANSMISSION-* + certificat) ;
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
$GLOBALS['fpe_config'] = $config;   // rendu accessible aux fonctions ci-dessous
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
    $value = (float) ($config['commission_value'] ?? 0);
    $totalCents = (int) round($amountEur * 100);

    $fee = $type === 'fixed' ? (int) round($value * 100) : (int) round($amountEur * $value);
    if ($fee < 0) {
        $fee = 0;
    }
    if ($fee >= $totalCents) {
        $fee = max(0, $totalCents - 1);
    }

    return $fee;
}

// ── Client PayPal ───────────────────────────────────────────────────────────
/** Récupère un jeton d'accès de la plateforme (client credentials). */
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

/** Construit l'en-tête PayPal-Auth-Assertion (JWT alg=none) pour agir au nom du vendeur. */
function paypalAuthAssertion(string $clientId, string $payerId): string
{
    $b64 = fn (string $s): string => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    $header = $b64('{"alg":"none"}');
    $payload = $b64(json_encode(['iss' => $clientId, 'payer_id' => $payerId]));

    return $header . '.' . $payload . '.';
}

/** Appel JSON à l'API PayPal (optionnellement au nom d'un vendeur). */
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
function paymentsUpsert(string $storageDir, string $sessionId, array $record): void
{
    storageUpdate($storageDir, 'payments', function (array $payments) use ($sessionId, $record): array {
        $payments[$sessionId] = array_merge($payments[$sessionId] ?? [], $record);

        return $payments;
    });
}

/**
 * Retrouve un paiement « en attente » déjà créé pour une même commande marchand
 * (idempotence : évite de créer deux ordres PayPal / deux débits pour la même
 * référence de commande).
 */
function findPendingPaymentByOrderRef(string $storageDir, string $merchantId, string $orderRef): ?array
{
    foreach (storageRead($storageDir, 'payments') as $id => $p) {
        if (($p['paypal_merchant_id'] ?? '') === $merchantId
            && ($p['order_ref'] ?? '') === $orderRef
            && ($p['status'] ?? '') === 'pending') {
            return ['id' => $id, 'payment' => $p];
        }
    }

    return null;
}

/** Relance une notification signée vers le module du marchand. */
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

/** Réessaie les notifications « payé » non encore livrées au module. */
function retryPendingDeliveries(string $storageDir, array $config): int
{
    $max = (int) ($config['webhook_max_attempts'] ?? 5);
    $payments = storageRead($storageDir, 'payments');
    $merchants = storageRead($storageDir, 'merchants');
    $retried = 0;

    foreach ($payments as $orderId => $p) {
        if (($p['status'] ?? '') !== 'paid') {
            continue;
        }
        if (($p['webhook_delivered'] ?? false)) {
            continue;
        }
        if ((int) ($p['webhook_attempts'] ?? 0) >= $max) {
            continue;
        }

        $account = (string) ($p['paypal_merchant_id'] ?? '');
        $merchantKey = null;
        $merchant = null;
        foreach ($merchants as $k => $m) {
            if (($m['paypal_merchant_id'] ?? '') === $account) {
                $merchantKey = $k;
                $merchant = $m;
                break;
            }
        }
        if ($merchant === null || empty($merchant['webhook_url'])) {
            paymentsUpsert($storageDir, $orderId, [
                'webhook_delivered' => false,
                'webhook_error' => 'Marchand inconnu ou webhook non enregistré',
            ]);
            continue;
        }

        $result = relayNotification($merchant, [
            'order_id' => $orderId,
            'client_reference_id' => $p['order_ref'] ?? '',
            'payment_status' => 'paid',
        ], $merchantKey);

        paymentsUpsert($storageDir, $orderId, [
            'webhook_delivered' => $result['delivered'],
            'webhook_http_code' => $result['http_code'],
            'webhook_error' => $result['error'],
            'webhook_attempts' => ((int) ($p['webhook_attempts'] ?? 0)) + 1,
        ]);
        $retried++;
    }

    return $retried;
}

/** Vérifie la signature d'un webhook PayPal (transmission-sig + certificat). */
function verifyPaypalWebhook(array $config, string $payload): bool
{
    $webhookId = (string) ($config['webhook_id'] ?? '');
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

// ── Routage ─────────────────────────────────────────────────────────────────
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/';
$base = rtrim((string) (parse_url((string) $config['backend_url'], PHP_URL_PATH) ?? ''), '/');
if ($base !== '' && str_starts_with($path, $base)) {
    $path = substr($path, strlen($base));
}
$path = '/' . trim($path, '/');

/* ---------------------------------------------------------------------------
 * GET /onboarding/start?return_url=…
 * ------------------------------------------------------------------------- */
if ($method === 'GET' && $path === '/onboarding/start') {
    $returnUrl = (string) ($_GET['return_url'] ?? '');
    if ($returnUrl === '' || !preg_match('#^https?://#', $returnUrl)) {
        jsonResponse(400, ['error' => 'return_url invalide']);
    }

    $sellerNonce = bin2hex(random_bytes(16));
    $state = bin2hex(random_bytes(18));
    $states = storageRead($storageDir, 'states');
    $states[$state] = ['seller_nonce' => $sellerNonce, 'return_url' => $returnUrl, 'created_at' => time()];
    storageWrite($storageDir, 'states', $states);

    $callbackUrl = $config['backend_url'] . '/onboarding/callback?state=' . $state;
    $oauthBase = rtrim((string) $config['paypal_oauth_base'], '/');
    $signup = $oauthBase . '/bizsignup/partner/entry?' . http_build_query([
        'partnerId' => $config['partner_id'],
        'product' => 'ppcp',
        'integrationType' => 'FO',
        'features' => 'PAYMENT,REFUND',
        'partnerClientId' => $config['paypal_client_id'],
        'sellerNonce' => $sellerNonce,
        'returnToPartnerUrl' => $callbackUrl,
    ]);

    header('Location: ' . $signup);
    exit;
}

/* ---------------------------------------------------------------------------
 * GET /onboarding/callback
 * ------------------------------------------------------------------------- */
if ($method === 'GET' && $path === '/onboarding/callback') {
    $state = (string) ($_GET['state'] ?? '');

    $states = storageRead($storageDir, 'states');
    $pending = $states[$state] ?? null;
    unset($states[$state]);
    storageWrite($storageDir, 'states', $states);

    $returnUrl = is_array($pending) ? (string) ($pending['return_url'] ?? '') : '';
    $sellerNonce = is_array($pending) ? (string) ($pending['seller_nonce'] ?? '') : '';

    // Annulation / refus du marchand
    $permissionsGranted = (string) ($_GET['permissionsGranted'] ?? '') === 'true';
    if ($returnUrl !== '' && !$permissionsGranted) {
        $message = (string) ($_GET['returnMessage'] ?? 'Onboarding PayPal annulé');
        header('Location: ' . appendQuery($returnUrl, ['fpe_error' => $message]));
        exit;
    }
    if ($returnUrl === '' || $sellerNonce === '') {
        jsonResponse(400, ['error' => 'État d\'onboarding inconnu.']);
    }

    // Échange du sellerNonce → merchant_id + payer_id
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
    $merchantKey = null;
    foreach ($merchants as $k => $m) {
        if (($m['paypal_merchant_id'] ?? '') === $merchantId) {
            $merchantKey = $k;
            break;
        }
    }
    if ($merchantKey === null) {
        $merchantKey = bin2hex(random_bytes(24));
    }
    $merchants[$merchantKey] = [
        'paypal_merchant_id' => $merchantId,
        'paypal_payer_id' => $payerId,
        'created_at' => time(),
    ];
    storageWrite($storageDir, 'merchants', $merchants);

    header('Location: ' . appendQuery($returnUrl, [
        'fpe_merchant_key' => $merchantKey,
        'fpe_paypal_account' => $merchantId,
    ]));
    exit;
}

/* ---------------------------------------------------------------------------
 * POST /create-order
 * JSON : merchant_key, amount_eur, currency, order_ref, customer_email,
 *        success_url, cancel_url
 * ------------------------------------------------------------------------- */
if ($method === 'POST' && $path === '/create-order') {
    $body = json_decode((string) file_get_contents('php://input'), true) ?: [];

    $merchantKey = (string) ($body['merchant_key'] ?? '');
    $amountEur = (float) ($body['amount_eur'] ?? 0);
    $currency = strtoupper((string) ($body['currency'] ?? 'EUR'));
    $orderRef = (string) ($body['order_ref'] ?? '');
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

    // Idempotence : si un ordre PayPal « en attente » existe déjà pour cette
    // référence de commande, on le réutilise (pas de double débit).
    $existing = findPendingPaymentByOrderRef($storageDir, $merchant['paypal_merchant_id'], $orderRef);
    if ($existing !== null && !empty($existing['payment']['url'])) {
        jsonResponse(200, ['url' => $existing['payment']['url'], 'order_id' => $existing['id']]);
    }

    $totalCents = (int) round($amountEur * 100);
    $fee = commissionCents($config, $amountEur);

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
        'paypal_merchant_id' => $merchant['paypal_merchant_id'],
        'order_ref' => $orderRef,
        'url' => $approve,
        'amount_cents' => $totalCents,
        'fee_cents' => $fee,
        'currency' => $currency,
        'status' => 'pending',
        'webhook_attempts' => 0,
        'created_at' => time(),
    ]);

    jsonResponse(200, ['url' => $approve, 'order_id' => $order['id']]);
}

/* ---------------------------------------------------------------------------
 * GET /retrieve-order?merchant_key=…&order_id=…
 * ------------------------------------------------------------------------- */
if ($method === 'GET' && $path === '/retrieve-order') {
    $merchantKey = (string) ($_GET['merchant_key'] ?? '');
    $orderId = (string) ($_GET['order_id'] ?? '');

    $merchants = storageRead($storageDir, 'merchants');
    $merchant = $merchants[$merchantKey] ?? null;
    if ($merchant === null || $orderId === '') {
        jsonResponse(401, ['error' => 'Accès refusé.']);
    }

    $order = paypalApi($config, 'GET', '/v2/checkout/orders/' . rawurlencode($orderId), null, $merchant['paypal_payer_id']);
    if (isset($order['error'])) {
        jsonResponse(502, ['error' => $order['error']]);
    }

    $payee = (string) ($order['purchase_units'][0]['payee']['merchant_id'] ?? '');
    if ($payee !== '' && $payee !== $merchant['paypal_merchant_id']) {
        jsonResponse(403, ['error' => 'Ordre étranger.']);
    }

    $unit = $order['purchase_units'][0] ?? [];

    jsonResponse(200, [
        'status' => (string) ($order['status'] ?? ''),
        'order_ref' => (string) ($unit['custom_id'] ?? $unit['reference_id'] ?? ''),
    ]);
}

/* ---------------------------------------------------------------------------
 * POST /capture-order
 * JSON : merchant_key, order_id
 * ------------------------------------------------------------------------- */
if ($method === 'POST' && $path === '/capture-order') {
    $body = json_decode((string) file_get_contents('php://input'), true) ?: [];
    $merchantKey = (string) ($body['merchant_key'] ?? '');
    $orderId = (string) ($body['order_id'] ?? '');

    $merchants = storageRead($storageDir, 'merchants');
    $merchant = $merchants[$merchantKey] ?? null;
    if ($merchant === null || $orderId === '') {
        jsonResponse(401, ['error' => 'Accès refusé.']);
    }

    $capture = paypalApi($config, 'POST', '/v2/checkout/orders/' . rawurlencode($orderId) . '/capture', null, $merchant['paypal_payer_id']);
    if (isset($capture['error'])) {
        jsonResponse(502, ['error' => $capture['error']]);
    }

    $status = (string) ($capture['status'] ?? '');
    if ($status === 'COMPLETED') {
        paymentsUpsert($storageDir, $orderId, ['status' => 'paid', 'paid_at' => time()]);
    }

    jsonResponse(200, ['status' => $status]);
}

/* ---------------------------------------------------------------------------
 * POST /register-webhook
 * JSON : merchant_key, webhook_url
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
 * POST /webhook  (événements PayPal de la plateforme)
 * ------------------------------------------------------------------------- */
if ($method === 'POST' && $path === '/webhook') {
    $payload = (string) file_get_contents('php://input');
    if (!verifyPaypalWebhook($config, $payload)) {
        jsonResponse(400, ['error' => 'Signature invalide.']);
    }

    // Réessaie opportunistiquement les notifications « payé » non livrées.
    retryPendingDeliveries($storageDir, $config);

    $event = json_decode($payload, true);
    $type = (string) ($event['event_type'] ?? '');
    $resource = is_array($event['resource'] ?? null) ? $event['resource'] : [];
    $orderId = (string) ($resource['supplementary_data']['related_ids']['order_id'] ?? '');

    if ($type === 'PAYMENT.CAPTURE.COMPLETED' && $orderId !== '') {
        paymentsUpsert($storageDir, $orderId, ['status' => 'paid', 'paid_at' => time()]);
    }

    if ($type !== 'PAYMENT.CAPTURE.COMPLETED') {
        jsonResponse(200, ['received' => true]);
    }

    // Retrouve le paiement et le marchand pour relancer la notification.
    $payments = storageRead($storageDir, 'payments');
    $payment = $payments[$orderId] ?? null;
    if ($payment === null) {
        jsonResponse(200, ['received' => true]);
    }

    $merchants = storageRead($storageDir, 'merchants');
    $merchantKey = null;
    $merchant = null;
    foreach ($merchants as $k => $m) {
        if (($m['paypal_merchant_id'] ?? '') === ($payment['paypal_merchant_id'] ?? '')) {
            $merchantKey = $k;
            $merchant = $m;
            break;
        }
    }

    if ($merchant !== null && !empty($merchant['webhook_url'])) {
        $result = relayNotification($merchant, [
            'order_id' => $orderId,
            'client_reference_id' => $payment['order_ref'] ?? '',
            'payment_status' => 'paid',
        ], $merchantKey);

        paymentsUpsert($storageDir, $orderId, [
            'webhook_delivered' => $result['delivered'],
            'webhook_http_code' => $result['http_code'],
            'webhook_error' => $result['error'],
            'webhook_attempts' => 1,
        ]);
    } else {
        paymentsUpsert($storageDir, $orderId, [
            'webhook_delivered' => false,
            'webhook_error' => 'Marchand inconnu ou webhook non enregistré',
        ]);
    }

    jsonResponse(200, ['received' => true]);
}

/* ---------------------------------------------------------------------------
 * GET /health  (monitoring, sans authentification)
 * ------------------------------------------------------------------------- */
if ($method === 'GET' && $path === '/health') {
    jsonResponse(200, [
        'ok' => true,
        'merchants' => count(storageRead($storageDir, 'merchants')),
        'payments' => count(storageRead($storageDir, 'payments')),
    ]);
}

/* ---------------------------------------------------------------------------
 * GET /admin/merchants  (auth plateforme)
 * ------------------------------------------------------------------------- */
if ($method === 'GET' && $path === '/admin/merchants') {
    if (!isAdminAuthorized($config)) {
        jsonResponse(401, ['error' => 'Non autorisé.']);
    }

    $rows = [];
    foreach (storageRead($storageDir, 'merchants') as $key => $m) {
        $rows[] = [
            'merchant_key' => $key,
            'paypal_merchant_id' => $m['paypal_merchant_id'] ?? '',
            'paypal_payer_id' => $m['paypal_payer_id'] ?? '',
            'webhook_url' => $m['webhook_url'] ?? '',
            'created_at' => $m['created_at'] ?? 0,
        ];
    }

    jsonResponse(200, ['merchants' => $rows]);
}

/* ---------------------------------------------------------------------------
 * GET /admin/payments  (registre + commissions)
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
 * POST /admin/retry-webhooks  (auth plateforme)
 * ------------------------------------------------------------------------- */
if ($method === 'POST' && $path === '/admin/retry-webhooks') {
    if (!isAdminAuthorized($config)) {
        jsonResponse(401, ['error' => 'Non autorisé.']);
    }

    jsonResponse(200, ['retried' => retryPendingDeliveries($storageDir, $config)]);
}

jsonResponse(404, ['error' => 'Endpoint inconnu.']);
