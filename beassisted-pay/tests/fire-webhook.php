<?php
/**
 * CLI — signe et envoie un webhook PayPal (PAYMENT.CAPTURE.COMPLETED) au backend.
 * Usage : php fire-webhook.php <backend_url> <webhook_id> <order_id> <cert_url>
 * Affiche le code HTTP renvoyé par le backend.
 */

if ($argc < 5) {
    fwrite(STDERR, "Usage: php fire-webhook.php <backend_url> <webhook_id> <order_id> <cert_url>\n");
    exit(2);
}

[, $backend, $webhookId, $orderId, $certUrl] = $argv;
$keyFile = __DIR__ . '/mock-key.pem';

if (!is_file($keyFile)) {
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    $csr = openssl_csr_new(['commonName' => 'mock-paypal'], $key, ['digest_alg' => 'sha256']);
    $cert = openssl_csr_sign($csr, null, $key, 365, ['digest_alg' => 'sha256']);
    openssl_pkey_export($key, $keyPem);
    openssl_x509_export($cert, $certPem);
    file_put_contents($keyFile, $keyPem);
    file_put_contents(__DIR__ . '/mock-cert.pem', $certPem);
}

$keyPem = (string) file_get_contents($keyFile);

$event = [
    'id' => 'WH-MOCK-1',
    'event_type' => 'PAYMENT.CAPTURE.COMPLETED',
    'resource' => [
        'id' => 'CAP_MOCK_123',
        'status' => 'COMPLETED',
        'supplementary_data' => ['related_ids' => ['order_id' => $orderId]],
    ],
];
$payload = json_encode($event);

$transmissionId = 'tr-mock-' . bin2hex(random_bytes(8));
$transmissionTime = gmdate('Y-m-d\TH:i:s\Z');
$crc = sprintf('%08X', crc32($payload));
$message = $transmissionId . '|' . $transmissionTime . '|' . $webhookId . '|' . $crc;
openssl_sign($message, $sig, $keyPem, OPENSSL_ALGO_SHA256);
$sigB64 = base64_encode($sig);

$ch = curl_init(rtrim($backend, '/') . '/webhook/paypal');
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => $payload,
    CURLOPT_HTTPHEADER => [
        'Content-Type: application/json',
        'PAYPAL-TRANSMISSION-ID: ' . $transmissionId,
        'PAYPAL-TRANSMISSION-TIME: ' . $transmissionTime,
        'PAYPAL-TRANSMISSION-SIG: ' . $sigB64,
        'PAYPAL-CERT-URL: ' . $certUrl,
        'PAYPAL-AUTH-ALGO: SHA256withRSA',
    ],
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 10,
]);
curl_exec($ch);
echo (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
