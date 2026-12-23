<?php
/**
 * Mock Stripe - serveur de test pour l'intégration Beassisted Pay.
 * Simule les endpoints utilisés par le backend, sans compte Stripe réel.
 *
 * Endpoints simulés :
 *   POST /v1/checkout/sessions            → renvoie une URL de checkout fictive
 *   GET  /v1/checkout/sessions/{id}       → renvoie un statut « paid »
 *   POST /oauth/token                     → renvoie un compte connecté fictif
 *
 * Chaque requête reçue est consignée dans `mock-stripe-capture.json` (pour assertions).
 */

$captureFile = __DIR__ . '/mock-stripe-capture.json';
$moduleWebhookFile = __DIR__ . '/module-webhook-received.json';

/** En-têtes de requête portables (getallheaders() est absent sous php -S). */
function requestHeaders(): array
{
    $headers = [];
    foreach ($_SERVER as $k => $v) {
        if (str_starts_with($k, 'HTTP_')) {
            $name = str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr($k, 5)))));
            $headers[$name] = $v;
        }
    }
    return $headers;
}

function capture(string $method, string $uri, array $body): void
{
    $file = $GLOBALS['captureFile'];
    $data = is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];
    $data[] = ['method' => $method, 'uri' => $uri, 'body' => $body, 'headers' => requestHeaders(), 'ts' => time()];
    file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
}

function respond(array $json, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($json);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/';

// Corps (form-encoded ou JSON)
$raw = (string) file_get_contents('php://input');
$parsed = [];
parse_str($raw, $parsed);
if (empty($parsed)) {
    $j = json_decode($raw, true);
    if (is_array($j)) {
        $parsed = $j;
    }
}

// Endpoint simulant le webhook du MODULE marchand : capture la notification relayée
if ($method === 'POST' && $uri === '/module-webhook') {
    capture('MODULE_WEBHOOK', $uri, $parsed);
    file_put_contents($GLOBALS['moduleWebhookFile'], json_encode([
        'body' => $parsed,
        'signature' => $_SERVER['HTTP_X_BEASSISTED_SIGNATURE'] ?? '',
        'raw' => $raw,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    respond(['received' => true]);
}

capture($method, $uri, $parsed);

if ($method === 'POST' && $uri === '/oauth/token') {
    respond([
        'access_token' => 'sk_test_marchand_mock',
        'refresh_token' => 'rt_mock',
        'stripe_user_id' => 'acct_marchand_123',
        'stripe_publishable_key' => 'pk_test_mock',
        'scope' => 'read_write',
    ]);
}

if ($method === 'POST' && $uri === '/v1/checkout/sessions') {
    respond([
        'id' => 'cs_test_mock_123',
        'object' => 'checkout.session',
        'url' => 'https://checkout.stripe.com/c/pay/cs_test_mock_123',
        'payment_status' => 'unpaid',
    ]);
}

if ($method === 'GET' && preg_match('#^/v1/checkout/sessions/([^/]+)$#', $uri, $m)) {
    respond([
        'id' => $m[1],
        'payment_status' => 'paid',
        'client_reference_id' => 'REF-ORDER-MOCK',
        'payment_intent' => [
            'transfer_data' => ['destination' => 'acct_marchand_123'],
        ],
    ]);
}

respond(['error' => ['message' => 'Mock endpoint inconnu : ' . $uri]], 404);
