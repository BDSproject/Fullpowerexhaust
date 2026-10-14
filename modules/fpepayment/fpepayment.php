<?php
/**
 * FPE Paiement (Stripe Connect + PayPal Commerce Platform) — module marchand distribué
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

class FpePayment extends PaymentModule
{
    /** URL par défaut du backend Beassisted (remplaçable dans le BO). */
    const DEFAULT_BACKEND_URL = 'https://pay.beassistednow.com';

    public function __construct()
    {
        $this->name = 'fpepayment';
        $this->tab = 'payments_gateways';
        $this->version = '4.0.0';
        $this->author = 'Beassisted';
        $this->need_instance = 0;
        $this->bootstrap = true;
        $this->currencies = true;
        $this->currencies_mode = 'checkbox';

        parent::__construct();

        $this->displayName = 'Paiement par carte ou PayPal';
        $this->description = 'CB (Stripe Connect) + PayPal, avec bascule automatique en cas de blocage d\'un processeur. Connexion en un clic, aucune clé à saisir.';
        $this->ps_versions_compliancy = ['min' => '1.7.0.0', 'max' => '9.99.99'];
        $this->confirmUninstall = $this->l('Désinstaller le module de paiement ?');
    }

    public function install()
    {
        return parent::install()
            && $this->registerHook('paymentOptions')
            && Configuration::updateValue('FPE_PAY_BACKEND_URL', self::DEFAULT_BACKEND_URL)
            && Configuration::updateValue('FPE_PAY_MERCHANT_KEY', '')
            && Configuration::updateValue('FPE_PAY_STRIPE_ACCOUNT', '')
            && Configuration::updateValue('FPE_PAY_PAYPAL_ACCOUNT', '')
            && Configuration::updateValue('FPE_PAY_AWAITING_STATE', (int) Configuration::get('PS_OS_CHEQUE'));
    }

    public function uninstall()
    {
        return parent::uninstall()
            && Configuration::deleteByName('FPE_PAY_BACKEND_URL')
            && Configuration::deleteByName('FPE_PAY_MERCHANT_KEY')
            && Configuration::deleteByName('FPE_PAY_STRIPE_ACCOUNT')
            && Configuration::deleteByName('FPE_PAY_PAYPAL_ACCOUNT')
            && Configuration::deleteByName('FPE_PAY_AWAITING_STATE');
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
        $key = (string) Tools::getValue('fpe_merchant_key', '');
        $stripeAccount = (string) Tools::getValue('fpe_stripe_account', '');
        if ($key !== '' && $stripeAccount !== '') {
            Configuration::updateValue('FPE_PAY_MERCHANT_KEY', $key);
            Configuration::updateValue('FPE_PAY_STRIPE_ACCOUNT', $stripeAccount);
            $this->registerWebhook();
            $output .= $this->displayConfirmation($this->l('Stripe connecté : ') . $stripeAccount);
        }

        // Retour d'onboarding — PayPal
        $paypalAccount = (string) Tools::getValue('fpe_paypal_account', '');
        if ($key !== '' && $paypalAccount !== '') {
            Configuration::updateValue('FPE_PAY_MERCHANT_KEY', $key);
            Configuration::updateValue('FPE_PAY_PAYPAL_ACCOUNT', $paypalAccount);
            $this->registerWebhook();
            $output .= $this->displayConfirmation($this->l('PayPal connecté : ') . $paypalAccount);
        }

        // Échec / annulation d'un onboarding
        $error = (string) Tools::getValue('fpe_error', '');
        if ($error !== '') {
            $output .= $this->displayError($this->l('Connexion non aboutie : ') . $error);
        }

        if (Tools::isSubmit('submitFpeDisconnectStripe')) {
            Configuration::updateValue('FPE_PAY_STRIPE_ACCOUNT', '');
            $output .= $this->displayConfirmation($this->l('Carte bancaire (Stripe) déconnectée.'));
        }

        if (Tools::isSubmit('submitFpeDisconnectPaypal')) {
            Configuration::updateValue('FPE_PAY_PAYPAL_ACCOUNT', '');
            $output .= $this->displayConfirmation($this->l('PayPal déconnecté.'));
        }

        if (Tools::isSubmit('submitFpeConfig')) {
            Configuration::updateValue('FPE_PAY_BACKEND_URL', rtrim((string) Tools::getValue('FPE_PAY_BACKEND_URL'), '/'));
            Configuration::updateValue('FPE_PAY_AWAITING_STATE', (int) Tools::getValue('FPE_PAY_AWAITING_STATE'));
            if ($this->getMerchantKey() !== '') {
                $this->registerWebhook();
            }
            $output .= $this->displayConfirmation($this->l('Paramètres enregistrés.'));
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
            'fpe' => [
                'backend_url' => $backendUrl,
                'connected_stripe' => $this->isStripeConnected(),
                'connected_paypal' => $this->isPayPalConnected(),
                'stripe_account' => $this->getStripeAccountId(),
                'paypal_account' => $this->getPayPalAccountId(),
                'connect_stripe_url' => $connectStripeUrl,
                'connect_paypal_url' => $connectPayPalUrl,
                'awaiting_state' => (int) Configuration::get('FPE_PAY_AWAITING_STATE'),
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
        $url = (string) Configuration::get('FPE_PAY_BACKEND_URL');

        return $url !== '' ? $url : self::DEFAULT_BACKEND_URL;
    }

    public function getMerchantKey(): string
    {
        return (string) Configuration::get('FPE_PAY_MERCHANT_KEY');
    }

    public function getStripeAccountId(): string
    {
        return (string) Configuration::get('FPE_PAY_STRIPE_ACCOUNT');
    }

    public function getPayPalAccountId(): string
    {
        return (string) Configuration::get('FPE_PAY_PAYPAL_ACCOUNT');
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
     */
    public function registerWebhook(): void
    {
        $this->backendRequest('POST', '/register-webhook', [
            'merchant_key' => $this->getMerchantKey(),
            'webhook_url' => $this->context->link->getModuleLink($this->name, 'webhook', [], true),
        ]);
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
