<?php
/**
 * Beassisted Pay — backend de la plateforme (Stripe Connect)
 * ---------------------------------------------------------------------------
 * API légère, sans framework, qui détient la clé secrète de la plateforme et
 * prend une commission sur chaque paiement.
 *
 * Endpoints :
 *   GET  /onboarding/start?return_url=…     → redirige vers l'onboarding Stripe
 *   GET  /onboarding/callback?code=…&state=… → échange le code, enregistre le
 *                                              marchand, renvoie vers le BO
 *   POST /create-session                    → crée une Checkout Session (commission
 *                                              + reversement au compte connecté)
 *   GET  /retrieve-session                  → statut d'une session (pour le module)
 *   POST /register-webhook                  → le module déclare son URL de notification
 *   POST /webhook                           → événements Stripe (confirmation)
 *   GET  /health                            → monitoring (marchands, paiements)
 *   GET  /admin/merchants                   → liste des marchands (auth plateforme)
 *   GET  /admin/payments                    → registre des paiements + commissions
 *   POST /admin/retry-webhooks              → relance les notifications non livrées
 *
 * Sécurité :
 *   - la clé secrète de plateforme ne quitte jamais ce serveur ;
 *   - chaque marchand a une clé API dédiée (marchand) pour s'authentifier ;
 *   - le webhook Stripe est vérifié (HMAC-SHA256) ;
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

/** Lit un stockage JSON (marchands / états). */
function storageRead(string $storageDir, string $name): array
{
    $file = $storageDir . '/' . $name . '.json';
    if (!is_file($file)) {
        return [];
    }
    $data = json_decode((string) file_get_contents($file), true);

    return is_array($data) ? $data : [];
}

/** Écrit un stockage JSON. */
function storageWrite(string $storageDir, string $name, array $data): void
{
    file_put_contents(
        $storageDir . '/' . $name . '.json',
        json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
        LOCK_EX
    );
}

/**
 * Lit-modifie-écrit un stockage JSON de façon atomique (verrou exclusif) :
 * évite les écritures perdues quand plusieurs requêtes s'exécutent en parallèle.
 * Retourne le tableau résultant.
 */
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

/** Appel HTTP à l'API Stripe (cURL). */
function stripeApi(string $secretKey, string $method, string $path, array $params = []): array
{
    $base = (string) ($GLOBALS['fpe_config']['stripe_api_base'] ?? 'https://api.stripe.com');
    $url = rtrim($base, '/') . '/v1' . $path;
    $headers = [
        'Authorization: Bearer ' . $secretKey,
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

/** Réponse JSON + arrêt. */
function jsonResponse(int $code, array $data): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_SLASHES);
    exit;
}

/** Ajoute (ou remplace) des paramètres de requête à une URL. */
function appendQuery(string $url, array $params): string
{
    $sep = str_contains($url, '?') ? '&' : '?';

    return $url . $sep . http_build_query($params);
}

/** Jeton Bearer envoyé dans l'en-tête Authorization. */
function bearerToken(): string
{
    $auth = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';

    return trim((string) preg_replace('/^Bearer\s+/i', '', (string) $auth));
}

/** Vérifie l'accès aux endpoints d'administration de la plateforme. */
function isAdminAuthorized(array $config): bool
{
    $expected = (string) ($config['admin_token'] ?? '');
    if ($expected === '') {
        return false;
    }

    return hash_equals($expected, bearerToken());
}

/** Crée ou met à jour une entrée du registre des paiements (atomique). */
function paymentsUpsert(string $storageDir, string $sessionId, array $record): void
{
    storageUpdate($storageDir, 'payments', function (array $payments) use ($sessionId, $record): array {
        $payments[$sessionId] = array_merge($payments[$sessionId] ?? [], $record);

        return $payments;
    });
}

/**
 * Relance une notification signée vers le module du marchand.
 * Retourne le résultat (livré ou non + code HTTP + erreur).
 */
function relayToMerchant(array $merchant, array $session, string $merchantKey): array
{
    $body = json_encode([
        'session_id' => $session['id'] ?? '',
        'client_reference_id' => $session['client_reference_id'] ?? '',
        'payment_status' => $session['payment_status'] ?? '',
    ]);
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

/**
 * Réessaie les notifications « payé » non encore livrées au module.
 * Retourne le nombre de tentatives effectuées. (Appelé opportunistiquement à
 * chaque webhook Stripe, ou manuellement via /admin/retry-webhooks.)
 */
function retryPendingDeliveries(string $storageDir, array $config): int
{
    $max = (int) ($config['webhook_max_attempts'] ?? 5);
    $payments = storageRead($storageDir, 'payments');
    $merchants = storageRead($storageDir, 'merchants');
    $retried = 0;

    foreach ($payments as $sessionId => $p) {
        if (($p['status'] ?? '') !== 'paid') {
            continue;
        }
        if (($p['webhook_delivered'] ?? false)) {
            continue;
        }
        if ((int) ($p['webhook_attempts'] ?? 0) >= $max) {
            continue;
        }

        $account = (string) ($p['stripe_account'] ?? '');
        $merchantKey = null;
        $merchant = null;
        foreach ($merchants as $k => $m) {
            if (($m['stripe_account_id'] ?? '') === $account) {
                $merchantKey = $k;
                $merchant = $m;
                break;
            }
        }
        if ($merchant === null || empty($merchant['webhook_url'])) {
            paymentsUpsert($storageDir, $sessionId, [
                'webhook_delivered' => false,
                'webhook_error' => 'Marchand inconnu ou webhook non enregistré',
            ]);
            continue;
        }

        $session = [
            'id' => $sessionId,
            'client_reference_id' => $p['order_ref'] ?? '',
            'payment_status' => 'paid',
        ];
        $result = relayToMerchant($merchant, $session, $merchantKey);

        paymentsUpsert($storageDir, $sessionId, [
            'webhook_delivered' => $result['delivered'],
            'webhook_http_code' => $result['http_code'],
            'webhook_error' => $result['error'],
            'webhook_attempts' => ((int) ($p['webhook_attempts'] ?? 0)) + 1,
        ]);
        $retried++;
    }

    return $retried;
}

/** Calcule la commission de la plateforme en centimes. */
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

// ── Routage ─────────────────────────────────────────────────────────────────
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/';
$base = rtrim(parse_url((string) $config['backend_url'], PHP_URL_PATH) ?? '', '/');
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

    $state = bin2hex(random_bytes(18));
    $states = storageRead($storageDir, 'states');
    $states[$state] = ['return_url' => $returnUrl, 'created_at' => time()];
    storageWrite($storageDir, 'states', $states);

    $redirectUrl = $config['backend_url'] . '/onboarding/callback';
    $oauthBase = (string) ($config['stripe_oauth_base'] ?? 'https://connect.stripe.com');
    $oauth = $oauthBase . '/oauth/authorize?' . http_build_query([
        'response_type' => 'code',
        'client_id' => $config['connect_client_id'],
        'scope' => 'read_write',
        'redirect_uri' => $redirectUrl,
        'state' => $state,
    ]);

    header('Location: ' . $oauth);
    exit;
}

/* ---------------------------------------------------------------------------
 * GET /onboarding/callback?code=…&state=…
 * ------------------------------------------------------------------------- */
if ($method === 'GET' && $path === '/onboarding/callback') {
    $code = (string) ($_GET['code'] ?? '');
    $error = (string) ($_GET['error'] ?? '');
    $errorDesc = (string) ($_GET['error_description'] ?? '');
    $state = (string) ($_GET['state'] ?? '');

    // On consomme l'état dans tous les cas (succès comme échec)
    $states = storageRead($storageDir, 'states');
    $pending = $states[$state] ?? null;
    unset($states[$state]);
    storageWrite($storageDir, 'states', $states);

    $returnUrl = is_array($pending) ? (string) ($pending['return_url'] ?? '') : '';

    // Annulation / refus côté Stripe (l'utilisateur n'a pas validé l'accès) :
    // on le ramène proprement vers son back-office avec un message clair.
    if ($error !== '') {
        $message = $errorDesc !== '' ? $errorDesc : $error;
        if ($returnUrl !== '') {
            header('Location: ' . appendQuery($returnUrl, ['fpe_error' => $message]));
            exit;
        }
        jsonResponse(400, ['error' => $message]);
    }

    if ($returnUrl === '' || $code === '') {
        jsonResponse(400, ['error' => 'État d\'onboarding inconnu ou code manquant.']);
    }

    // Échange du code contre l'identifiant du compte connecté
    // (endpoint OAuth dédié : connect.stripe.com, PAS api.stripe.com)
    $oauthBase = (string) ($config['stripe_oauth_base'] ?? 'https://connect.stripe.com');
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

    // Crée (ou retrouve) le marchand et lui attribue une clé API
    $merchants = storageRead($storageDir, 'merchants');
    $merchantKey = null;
    foreach ($merchants as $key => $m) {
        if (($m['stripe_account_id'] ?? '') === $stripeAccountId) {
            $merchantKey = $key;
            break;
        }
    }
    if ($merchantKey === null) {
        $merchantKey = bin2hex(random_bytes(24));
    }
    $merchants[$merchantKey] = [
        'stripe_account_id' => $stripeAccountId,
        'created_at' => time(),
    ];
    storageWrite($storageDir, 'merchants', $merchants);

    header('Location: ' . appendQuery($returnUrl, [
        'fpe_merchant_key' => $merchantKey,
        'fpe_stripe_account' => $stripeAccountId,
    ]));
    exit;
}

/* ---------------------------------------------------------------------------
 * POST /create-session
 * JSON : merchant_key, amount_eur, currency, order_ref, customer_email,
 *        success_url, cancel_url
 * ------------------------------------------------------------------------- */
if ($method === 'POST' && $path === '/create-session') {
    $body = json_decode((string) file_get_contents('php://input'), true) ?: [];

    $merchantKey = (string) ($body['merchant_key'] ?? '');
    $amountEur = (float) ($body['amount_eur'] ?? 0);
    $currency = strtolower((string) ($body['currency'] ?? 'eur'));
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

    $session = stripeApi((string) $config['stripe_secret_key'], 'POST', '/checkout/sessions', [
        'mode' => 'payment',
        'line_items[0][price_data][currency]' => $currency,
        'line_items[0][price_data][unit_amount]' => $totalCents,
        'line_items[0][price_data][product_data][name]' => 'Commande ' . $orderRef,
        'line_items[0][quantity]' => 1,
        'customer_email' => $email,
        'client_reference_id' => $orderRef,
        'success_url' => $successUrl,
        'cancel_url' => $cancelUrl,
        // Commission plateforme + reversement au marchand
        'payment_intent_data[application_fee_amount]' => $fee,
        'payment_intent_data[transfer_data][destination]' => $merchant['stripe_account_id'],
        'payment_intent_data[metadata][merchant]' => $merchantKey,
    ]);

    if (isset($session['error']) || empty($session['url'])) {
        jsonResponse(502, ['error' => $session['error'] ?? 'Session non créée']);
    }

    // Registre des paiements : commission prélevée + montant, statut « en attente »
    paymentsUpsert($storageDir, (string) $session['id'], [
        'stripe_account' => $merchant['stripe_account_id'],
        'order_ref' => $orderRef,
        'amount_cents' => $totalCents,
        'fee_cents' => $fee,
        'currency' => $currency,
        'status' => 'pending',
        'webhook_attempts' => 0,
        'created_at' => time(),
    ]);

    jsonResponse(200, ['url' => $session['url'], 'session_id' => $session['id']]);
}

/* ---------------------------------------------------------------------------
 * GET /retrieve-session?merchant_key=…&session_id=…
 * ------------------------------------------------------------------------- */
if ($method === 'GET' && $path === '/retrieve-session') {
    $merchantKey = (string) ($_GET['merchant_key'] ?? '');
    $sessionId = (string) ($_GET['session_id'] ?? '');

    $merchants = storageRead($storageDir, 'merchants');
    $merchant = $merchants[$merchantKey] ?? null;
    if ($merchant === null || $sessionId === '') {
        jsonResponse(401, ['error' => 'Accès refusé.']);
    }

    $session = stripeApi((string) $config['stripe_secret_key'], 'GET', '/checkout/sessions/' . rawurlencode($sessionId));
    if (isset($session['error'])) {
        jsonResponse(502, ['error' => $session['error']]);
    }

    // Vérifie que la session appartient bien à ce marchand
    $destination = $session['payment_intent']['transfer_data']['destination'] ?? '';
    if ($destination !== $merchant['stripe_account_id']) {
        jsonResponse(403, ['error' => 'Session étrangère.']);
    }

    jsonResponse(200, [
        'payment_status' => $session['payment_status'] ?? '',
        'client_reference_id' => $session['client_reference_id'] ?? '',
    ]);
}

/* ---------------------------------------------------------------------------
 * POST /register-webhook  (le module enregistre son URL de notification)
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
 * POST /webhook  (événements Stripe de la plateforme)
 * ------------------------------------------------------------------------- */
if ($method === 'POST' && $path === '/webhook') {
    $payload = (string) file_get_contents('php://input');
    $sig = $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '';
    $secret = (string) $config['webhook_secret'];

    if ($secret === '' || !preg_match('/t=(\d+),v1=([a-f0-9]+)/', $sig, $m)) {
        jsonResponse(400, ['error' => 'Signature manquante.']);
    }
    $expected = hash_hmac('sha256', $m[1] . '.' . $payload, $secret);
    if (!hash_equals($expected, $m[2])) {
        jsonResponse(400, ['error' => 'Signature invalide.']);
    }

    // Réessaie opportunistiquement les notifications « payé » non livrées.
    retryPendingDeliveries($storageDir, $config);

    $event = json_decode($payload, true);
    $type = (string) ($event['type'] ?? '');
    $session = $event['data']['object'] ?? [];
    $sessionId = (string) ($session['id'] ?? '');

    // Mise à jour du registre des paiements selon l'événement Stripe
    if ($type === 'checkout.session.completed' && $sessionId !== '') {
        paymentsUpsert($storageDir, $sessionId, ['status' => 'paid', 'paid_at' => time()]);
    } elseif (in_array($type, ['checkout.session.expired', 'checkout.session.async_payment_failed'], true) && $sessionId !== '') {
        paymentsUpsert($storageDir, $sessionId, ['status' => 'failed', 'failed_at' => time()]);
    }

    // Seul « completed » confirme la commande côté module
    if ($type !== 'checkout.session.completed') {
        jsonResponse(200, ['received' => true]);
    }

    $merchantKey = (string) ($session['metadata']['merchant'] ?? '');
    $merchants = storageRead($storageDir, 'merchants');
    $merchant = $merchants[$merchantKey] ?? null;

    // Le module ne peut pas vérifier la signature Stripe (clé plateforme) :
    // on lui transfère une notification signée avec SA clé marchand.
    if ($merchant !== null && !empty($merchant['webhook_url'])) {
        $result = relayToMerchant($merchant, $session, $merchantKey);

        paymentsUpsert($storageDir, $sessionId, [
            'webhook_delivered' => $result['delivered'],
            'webhook_http_code' => $result['http_code'],
            'webhook_error' => $result['error'],
            'webhook_attempts' => 1,
        ]);
    } else {
        // Marchand introuvable ou URL non déclarée : on trace quand même l'incident.
        paymentsUpsert($storageDir, $sessionId, [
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
 * GET /admin/merchants  (liste des marchands connectés — auth plateforme)
 * ------------------------------------------------------------------------- */
if ($method === 'GET' && $path === '/admin/merchants') {
    if (!isAdminAuthorized($config)) {
        jsonResponse(401, ['error' => 'Non autorisé.']);
    }

    $rows = [];
    foreach (storageRead($storageDir, 'merchants') as $key => $m) {
        $rows[] = [
            'merchant_key' => $key,
            'stripe_account' => $m['stripe_account_id'] ?? '',
            'webhook_url' => $m['webhook_url'] ?? '',
            'created_at' => $m['created_at'] ?? 0,
        ];
    }

    jsonResponse(200, ['merchants' => $rows]);
}

/* ---------------------------------------------------------------------------
 * GET /admin/payments  (registre des paiements + totaux de commission)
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
 * POST /admin/retry-webhooks  (relance les notifications « payé » non livrées)
 * ────────────────────────────────────────────────────────────────────────────
 * À déclencher manuellement ou par cron pour rattraper un site marchand
 * momentanément indisponible.
 * ------------------------------------------------------------------------- */
if ($method === 'POST' && $path === '/admin/retry-webhooks') {
    if (!isAdminAuthorized($config)) {
        jsonResponse(401, ['error' => 'Non autorisé.']);
    }

    jsonResponse(200, ['retried' => retryPendingDeliveries($storageDir, $config)]);
}

jsonResponse(404, ['error' => 'Endpoint inconnu.']);
