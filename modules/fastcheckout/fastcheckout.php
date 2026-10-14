<?php
/**
 * fastCheckout (Stripe Connect + PayPal Commerce Platform) — module marchand distribué
 * ---------------------------------------------------------------------------
 * Ce module est destiné à être installé chez des marchands. Il est volontairement
 * LÉGER et ne contient AUCUN identifiant de la plateforme :
 *
 *   - le marchand connecte Stripe (CB) et/ou PayPal, chacun en un clic ;
 *   - le backend Beassisted détient les identifiants de la plateforme, prélève
 *     sa commission et route les fonds (reversement Stripe / paiement direct PayPal) ;
 *   - REDONDANCE : si l'un des deux processeurs est bloqué/déconnecté, l'autre
 *     continue d'accepter les paiements.
 *
 * Sécurité : les identifiants de plateforme ne transitent JAMAIS par ce module.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

use PrestaShop\PrestaShop\Core\Payment\PaymentOption;

class FastCheckout extends PaymentModule
{
    /** URL par défaut du backend Beassisted (remplaçable dans le BO). */
    const DEFAULT_BACKEND_URL = 'https://pay.beassistednow.com';

    public function __construct()
    {
        $this->name = 'fastcheckout';
        $this->tab = 'payments_gateways';
        $this->version = '4.0.0';
        $this->author = 'Beassisted';
        $this->need_instance = 0;
        $this->bootstrap = true;
        $this->currencies = true;
        $this->currencies_mode = 'checkbox';

        parent::__construct();

        $this->displayName = 'fastCheckout';
        $this->description = 'Module de paiement ultra-léger, sans friction pour vos clients. CB (Stripe) et PayPal en un clic, aucune configuration technique.';
        $this->ps_versions_compliancy = ['min' => '1.7.0.0', 'max' => '9.99.99'];
        $this->confirmUninstall = $this->l('Désinstaller le module de paiement ?');
    }

    public function install()
    {
        return parent::install()
            && $this->registerHook('paymentOptions')
            && Configuration::updateValue('FASTCHECKOUT_BACKEND_URL', self::DEFAULT_BACKEND_URL)
            && Configuration::updateValue('FASTCHECKOUT_MERCHANT_KEY', '')
            && Configuration::updateValue('FASTCHECKOUT_STRIPE_ACCOUNT', '')
            && Configuration::updateValue('FASTCHECKOUT_PAYPAL_ACCOUNT', '')
            && Configuration::updateValue('FASTCHECKOUT_AWAITING_STATE', (int) Configuration::get('PS_OS_CHEQUE'));
    }

    public function uninstall()
    {
        return parent::uninstall()
            && Configuration::deleteByName('FASTCHECKOUT_BACKEND_URL')
            && Configuration::deleteByName('FASTCHECKOUT_MERCHANT_KEY')
            && Configuration::deleteByName('FASTCHECKOUT_STRIPE_ACCOUNT')
            && Configuration::deleteByName('FASTCHECKOUT_PAYPAL_ACCOUNT')
            && Configuration::deleteByName('FASTCHECKOUT_AWAITING_STATE');
    }

    /* --------------------------------------------------------------------- */
    /*  Étape paiement                                                       */
    /* --------------------------------------------------------------------- */
    public function hookPaymentOptions(array $params): array
    {
        if (!$this->active || !isset($params['cart']) || !$this->checkCurrency($params['cart'])) {
            return [];
        }

        $options = [];

        if ($this->isStripeConnected()) {
            $cb = new PaymentOption();
            $cb->setModuleName($this->name)
                ->setCallToActionText($this->l('Payer par carte bancaire'))
                ->setAction($this->context->link->getModuleLink($this->name, 'validation', ['provider' => 'stripe'], true));
            $options[] = $cb;
        }

        if ($this->isPayPalConnected()) {
            $pp = new PaymentOption();
            $pp->setModuleName($this->name)
                ->setCallToActionText($this->l('Payer par PayPal'))
                ->setAction($this->context->link->getModuleLink($this->name, 'validation', ['provider' => 'paypal'], true));
            $options[] = $pp;
        }

        return $options;
    }

    private function checkCurrency(Cart $cart): bool
    {
        $currency = new Currency((int) $cart->id_currency);

        return in_array(strtoupper($currency->iso_code), ['EUR'], true);
    }

    /* --------------------------------------------------------------------- */
    /*  Configuration (BO minimal)                                           */
    /* --------------------------------------------------------------------- */
    public function getContent()
    {
        $output = '';

        // Retour d'onboarding — Stripe
        $key = (string) Tools::getValue('fastcheckout_merchant_key', '');
        $stripeAccount = (string) Tools::getValue('fastcheckout_stripe_account', '');
        if ($key !== '' && $stripeAccount !== '') {
            Configuration::updateValue('FASTCHECKOUT_MERCHANT_KEY', $key);
            Configuration::updateValue('FASTCHECKOUT_STRIPE_ACCOUNT', $stripeAccount);
            $this->registerWebhookAndStoreStatus();
            $output .= $this->displayConfirmation($this->l('Stripe connecté : ') . $stripeAccount);
        }

        // Retour d'onboarding — PayPal
        $paypalAccount = (string) Tools::getValue('fastcheckout_paypal_account', '');
        if ($key !== '' && $paypalAccount !== '') {
            Configuration::updateValue('FASTCHECKOUT_MERCHANT_KEY', $key);
            Configuration::updateValue('FASTCHECKOUT_PAYPAL_ACCOUNT', $paypalAccount);
            $this->registerWebhookAndStoreStatus();
            $output .= $this->displayConfirmation($this->l('PayPal connecté : ') . $paypalAccount);
        }

        // Échec / annulation d'un onboarding
        $error = (string) Tools::getValue('fastcheckout_error', '');
        if ($error !== '') {
            $output .= $this->displayError($this->l('Connexion non aboutie : ') . $error . ' — vous pouvez réessayer.');
        }

        if (Tools::isSubmit('submitFpeDisconnectStripe')) {
            Configuration::updateValue('FASTCHECKOUT_STRIPE_ACCOUNT', '');
            $output .= $this->displayConfirmation($this->l('Carte bancaire (Stripe) déconnectée.'));
        }

        if (Tools::isSubmit('submitFpeDisconnectPaypal')) {
            Configuration::updateValue('FASTCHECKOUT_PAYPAL_ACCOUNT', '');
            $output .= $this->displayConfirmation($this->l('PayPal déconnecté.'));
        }

        if (Tools::isSubmit('submitFpeConfig')) {
            Configuration::updateValue('FASTCHECKOUT_BACKEND_URL', rtrim((string) Tools::getValue('FASTCHECKOUT_BACKEND_URL'), '/'));
            Configuration::updateValue('FASTCHECKOUT_AWAITING_STATE', (int) Tools::getValue('FASTCHECKOUT_AWAITING_STATE'));
            if ($this->getMerchantKey() !== '') {
                $this->registerWebhookAndStoreStatus();
            }
            $output .= $this->displayConfirmation($this->l('Paramètres enregistrés.'));
        }

        // Diagnostic de connexion : vérifie l'état côté backend + ré-enregistre le webhook si besoin
        if (Tools::isSubmit('submitFpeVerify')) {
            $output .= $this->runConnectionCheck();
        }

        $backendUrl = $this->getBackendUrl();
        $returnUrl = $this->context->link->getAdminLink('AdminModules', true, [], ['configure' => $this->name]);

        $connectStripeUrl = $backendUrl !== ''
            ? rtrim($backendUrl, '/') . '/onboarding/stripe/start?' . http_build_query(['return_url' => $returnUrl, 'merchant_key' => $this->getMerchantKey()])
            : '';
        $connectPayPalUrl = $backendUrl !== ''
            ? rtrim($backendUrl, '/') . '/onboarding/paypal/start?' . http_build_query(['return_url' => $returnUrl, 'merchant_key' => $this->getMerchantKey()])
            : '';

        $this->context->smarty->assign([
            'fastcheckout' => [
                'backend_url' => $backendUrl,
                'connected_stripe' => $this->isStripeConnected(),
                'connected_paypal' => $this->isPayPalConnected(),
                'stripe_account' => $this->getStripeAccountId(),
                'paypal_account' => $this->getPayPalAccountId(),
                'connect_stripe_url' => $connectStripeUrl,
                'connect_paypal_url' => $connectPayPalUrl,
                'webhook_ok' => Configuration::get('FASTCHECKOUT_WEBHOOK_OK') === '1',
                'awaiting_state' => (int) Configuration::get('FASTCHECKOUT_AWAITING_STATE'),
                'order_states' => OrderState::getOrderStates((int) $this->context->language->id),
            ],
        ]);

        return $output . $this->display(__FILE__, 'views/templates/admin/configure.tpl');
    }

    /* --------------------------------------------------------------------- */
    /*  Accès config                                                         */
    /* --------------------------------------------------------------------- */
    public function getBackendUrl(): string
    {
        $url = (string) Configuration::get('FASTCHECKOUT_BACKEND_URL');

        return $url !== '' ? $url : self::DEFAULT_BACKEND_URL;
    }

    public function getMerchantKey(): string
    {
        return (string) Configuration::get('FASTCHECKOUT_MERCHANT_KEY');
    }

    public function getStripeAccountId(): string
    {
        return (string) Configuration::get('FASTCHECKOUT_STRIPE_ACCOUNT');
    }

    public function getPayPalAccountId(): string
    {
        return (string) Configuration::get('FASTCHECKOUT_PAYPAL_ACCOUNT');
    }

    public function isStripeConnected(): bool
    {
        return $this->getMerchantKey() !== '' && $this->getStripeAccountId() !== '';
    }

    public function isPayPalConnected(): bool
    {
        return $this->getMerchantKey() !== '' && $this->getPayPalAccountId() !== '';
    }

    /* --------------------------------------------------------------------- */
    /*  Appels au backend Beassisted                                         */
    /* --------------------------------------------------------------------- */
    private function backendRequest(string $method, string $path, array $json = []): array
    {
        $base = $this->getBackendUrl();
        if ($base === '') {
            return ['error' => 'Backend non configuré.'];
        }

        $ch = curl_init($base . $path);
        $headers = ['Content-Type: application/json'];
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => 25,
            CURLOPT_CONNECTTIMEOUT => 10,
        ];
        if ($method === 'POST') {
            $opts[CURLOPT_POST] = true;
            $opts[CURLOPT_POSTFIELDS] = json_encode($json);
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
            return ['error' => $data['error'] ?? ('HTTP ' . $code)];
        }

        return $data;
    }

    /**
     * Crée un paiement via le backend (commission prélevée côté plateforme).
     */
    public function createPayment(string $provider, string $successUrl, string $cancelUrl, string $orderReference, float $totalEur, string $customerEmail): array
    {
        return $this->backendRequest('POST', '/create-payment', [
            'merchant_key' => $this->getMerchantKey(),
            'provider' => $provider,
            'amount_eur' => round($totalEur, 2),
            'currency' => 'eur',
            'order_ref' => $orderReference,
            'customer_email' => $customerEmail,
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
        ]);
    }

    /**
     * Récupère le statut d'un paiement via le backend.
     */
    public function retrievePayment(string $provider, string $paymentId): array
    {
        return $this->backendRequest('GET', '/retrieve-payment?' . http_build_query([
            'merchant_key' => $this->getMerchantKey(),
            'provider' => $provider,
            'payment_id' => $paymentId,
        ]));
    }

    /**
     * Capture un ordre PayPal approuvé via le backend.
     */
    public function capturePayment(string $provider, string $paymentId): array
    {
        return $this->backendRequest('POST', '/capture-payment', [
            'merchant_key' => $this->getMerchantKey(),
            'provider' => $provider,
            'payment_id' => $paymentId,
        ]);
    }

    /**
     * Déclare l'URL du webhook du module au backend.
     * Retourne true si l'enregistrement a réussi.
     */
    public function registerWebhook(): bool
    {
        $result = $this->backendRequest('POST', '/register-webhook', [
            'merchant_key' => $this->getMerchantKey(),
            'webhook_url' => $this->context->link->getModuleLink($this->name, 'webhook', [], true),
        ]);

        return isset($result['ok']) && $result['ok'] === true;
    }

    /**
     * Interroge le backend sur l'état de la connexion du marchand.
     */
    public function getConnectionStatus(): array
    {
        return $this->backendRequest('GET', '/connection-status?' . http_build_query([
            'merchant_key' => $this->getMerchantKey(),
        ]));
    }

    /**
     * Enregistre le webhook et mémorise le résultat (pour l'afficher dans le BO).
     */
    private function registerWebhookAndStoreStatus(): void
    {
        $ok = $this->registerWebhook();
        Configuration::updateValue('FASTCHECKOUT_WEBHOOK_OK', $ok ? '1' : '0');
    }

    /**
     * Diagnostic complet de la connexion : état côté backend + webhook.
     * Ré-enregistre le webhook si nécessaire. Retourne le HTML de résultat.
     */
    private function runConnectionCheck(): string
    {
        if ($this->getMerchantKey() === '') {
            return $this->displayWarning($this->l('Connectez d\'abord Stripe ou PayPal.'));
        }

        $status = $this->getConnectionStatus();
        if (isset($status['error'])) {
            return $this->displayError($this->l('Backend inaccessible : ') . $status['error']);
        }
        if (empty($status['merchant_found'])) {
            return $this->displayError($this->l('Compte marchand introuvable côté plateforme. Déconnectez puis reconnectez.'));
        }

        // Ré-enregistre le webhook s'il manque
        if (empty($status['webhook_url'])) {
            $this->registerWebhookAndStoreStatus();
            $status = $this->getConnectionStatus();
        }

        $webhookOk = !empty($status['webhook_url']);
        Configuration::updateValue('FASTCHECKOUT_WEBHOOK_OK', $webhookOk ? '1' : '0');

        $details = [];
        $details[] = $status['stripe_connected'] ? $this->l('carte bancaire (Stripe) : connectée') : $this->l('carte bancaire (Stripe) : non connectée');
        $details[] = $status['paypal_connected'] ? $this->l('PayPal : connecté') : $this->l('PayPal : non connecté');
        $details[] = $webhookOk ? $this->l('webhook : enregistré') : $this->l('webhook : manquant');

        $message = $this->l('Diagnostic : ') . implode(' · ', $details);

        return $webhookOk
            ? $this->displayConfirmation($this->l('Tout est opérationnel. ') . $message)
            : $this->displayError($this->l('Connexion incomplète. ') . $message);
    }

    /**
     * Vérifie la signature d'une notification envoyée par le backend.
     */
    public function verifyBackendSignature(string $payload, string $signature): bool
    {
        $key = $this->getMerchantKey();
        if ($key === '' || $signature === '') {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $payload, $key), $signature);
    }

    /**
     * Retrouve une commande par sa référence.
     */
    public function getOrderByReference(string $reference): ?Order
    {
        $collection = Order::getByReference($reference);
        $results = $collection->getResults();

        if (empty($results) || !($results[0] instanceof Order)) {
            return null;
        }

        return Validate::isLoadedObject($results[0]) ? $results[0] : null;
    }

    /**
     * Passe une commande en « paiement accepté ».
     */
    public function markOrderAsPaid(Order $order): bool
    {
        if ((int) $order->getCurrentState() === (int) Configuration::get('PS_OS_PAYMENT')) {
            return true;
        }

        $history = new OrderHistory();
        $history->id_order = (int) $order->id;
        $history->changeIdOrderState((int) Configuration::get('PS_OS_PAYMENT'), $order, true);

        return true;
    }
}
