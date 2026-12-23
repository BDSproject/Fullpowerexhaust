<?php
/**
 * Mock PayPal - serveur de test pour l'intégration Beassisted Pay (PayPal).
 * Simule les endpoints PayPal Commerce Platform utilisés par le backend, sans
 * compte partenaire réel, et signe de vrais webhooks (RSA-SHA256) pour tester
 * la vérification de signature du backend.
 *
 * Endpoints simulés :
 *   POST /v1/oauth2/token                          → jeton d'accès plateforme
 *   GET  /v1/customer/partners/{p}/merchant-integrations/{nonce} → merchant_id
 *   POST /v2/checkout/orders                       → ordre + lien d'approbation
 *   GET  /v2/checkout/orders/{id}                  → statut APPROVED
 *   POST /v2/checkout/orders/{id}/capture          → statut COMPLETED
 *   GET  /cert.pem                                 → certificat public (webhook)
 *   POST /fire-webhook                             → envoie un webhook signé au backend
 *   POST /module-webhook                           → capture la notification relayée
 */

$captureFile = __DIR__ . '/mock-paypal-capture.json';
$moduleWebhookFile = __DIR__ . '/module-webhook-received.json';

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

/** Génère (une seule fois) une paire de clés RSA + certificat autosigné. */
function mockKeypair(): array
{
    $keyFile = __DIR__ . '/mock-key.pem';
    $certFile = __DIR__ . '/mock-cert.pem';
    if (!is_file($keyFile) || !is_file($certFile)) {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $csr = openssl_csr_new(['commonName' => 'mock-paypal'], $key, ['digest_alg' => 'sha256']);
        $cert = openssl_csr_sign($csr, null, $key, 365, ['digest_alg' => 'sha256']);
        openssl_pkey_export($key, $keyPem);
        openssl_x509_export($cert, $certPem);
        file_put_contents($keyFile, $keyPem);
        file_put_contents($certFile, $certPem);
    }

    return [(string) file_get_contents($keyFile), (string) file_get_contents($certFile)];
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/';

$raw = (string) file_get_contents('php://input');
$parsed = [];
$j = json_decode($raw, true);
if (is_array($j)) {
    $parsed = $j;
} else {
    parse_str($raw, $parsed);
}

// Webhook du MODULE marchand : capture la notification relayée
if ($method === 'POST' && $uri === '/module-webhook') {
    capture('MODULE_WEBHOOK', $uri, $parsed);
    file_put_contents($GLOBALS['moduleWebhookFile'], json_encode([
        'body' => $parsed,
        'signature' => $_SERVER['HTTP_X_BEASSISTED_SIGNATURE'] ?? '',
        'raw' => $raw,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    respond(['received' => true]);
}

// Certificat public pour la vérification du webhook (généré par le test si absent)
if ($method === 'GET' && $uri === '/cert.pem') {
    [, $cert] = mockKeypair();
    header('Content-Type: application/x-pem-file');
    echo $cert;
    exit;
}

capture($method, $uri, $parsed);

if ($method === 'POST' && $uri === '/v1/oauth2/token') {
    respond(['access_token' => 'mock_access_token', 'token_type' => 'Bearer', 'expires_in' => 32400, 'app_id' => 'APP-MOCK']);
}

if ($method === 'GET' && preg_match('#^/v1/customer/partners/[^/]+/merchant-integrations/([^/]+)$#', $uri, $m)) {
    respond(['merchant_id' => 'MOCKMERCHANT123', 'payer_id' => 'MOCKPAYER123']);
}

if ($method === 'POST' && $uri === '/v2/checkout/orders') {
    respond([
        'id' => 'ORDER_MOCK_123',
        'status' => 'CREATED',
        'links' => [
            ['rel' => 'approve', 'href' => 'https://www.paypal.com/checkoutnow?token=ORDER_MOCK_123'],
            ['rel' => 'self', 'href' => 'https://api-m.paypal.com/v2/checkout/orders/ORDER_MOCK_123'],
        ],
    ]);
}

if ($method === 'GET' && preg_match('#^/v2/checkout/orders/([^/]+)$#', $uri, $m)) {
    respond([
        'id' => $m[1],
        'status' => 'APPROVED',
        'purchase_units' => [[
            'custom_id' => 'REF-TEST-1',
            'reference_id' => 'REF-TEST-1',
            'payee' => ['merchant_id' => 'MOCKMERCHANT123'],
        ]],
    ]);
}

if ($method === 'POST' && preg_match('#^/v2/checkout/orders/([^/]+)/capture$#', $uri, $m)) {
    respond(['id' => 'CAP_MOCK_123', 'status' => 'COMPLETED']);
}

respond(['error' => 'Mock endpoint inconnu : ' . $uri], 404);
