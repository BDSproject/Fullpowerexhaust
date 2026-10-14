<?php
/**
 * FPE Paiement (PayPal Commerce Platform) — module marchand distribué
 * ---------------------------------------------------------------------------
 * Ce module est destiné à être installé chez des marchands. Il est volontairement
 * LÉGER et ne contient AUCUN identifiant de la plateforme :
 *
 *   - le marchand clique « Se connecter à PayPal » → onboarding hébergé PayPal ;
 *   - le backend Beassisted détient les identifiants de la plateforme, prélève
 *     sa commission (platform_fees) et le marchand reçoit ses fonds directement
 *     sur son compte PayPal (payee.merchant_id) ;
 *   - ce module ne fait qu'appeler le backend (clé API « marchand ») et
 *     confirmer les commandes.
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
        $this->version = '3.0.0';
        $this->author = 'Beassisted';
        $this->need_instance = 0;
        $this->bootstrap = true;
        $this->currencies = true;
        $this->currencies_mode = 'checkbox';

        parent::__construct();

        $this->displayName = 'Paiement par PayPal ou carte bancaire';
        $this->description = 'Encaissement via PayPal (PayPal ou CB), fonds versés directement sur le compte PayPal du marchand. Connexion en un clic, aucune clé à saisir.';
        $this->ps_versions_compliancy = ['min' => '1.7.0.0', 'max' => '9.99.99'];
        $this->confirmUninstall = $this->l('Désinstaller le module de paiement ?');
    }

    public function install()
    {
        return parent::install()
            && $this->registerHook('paymentOptions')
            && Configuration::updateValue('FPE_PAY_BACKEND_URL', self::DEFAULT_BACKEND_URL)
            && Configuration::updateValue('FPE_PAY_MERCHANT_KEY', '')
            && Configuration::updateValue('FPE_PAY_ACCOUNT', '')
            && Configuration::updateValue('FPE_PAY_AWAITING_STATE', (int) Configuration::get('PS_OS_CHEQUE'));
    }

    public function uninstall()
    {
        return parent::uninstall()
            && Configuration::deleteByName('FPE_PAY_BACKEND_URL')
            && Configuration::deleteByName('FPE_PAY_MERCHANT_KEY')
            && Configuration::deleteByName('FPE_PAY_ACCOUNT')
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
        if ($this->getMerchantKey() === '' || $this->getBackendUrl() === '') {
            return [];
        }

        $option = new PaymentOption();
        $option->setModuleName($this->name)
            ->setCallToActionText($this->l('Payer par PayPal ou carte bancaire'))
            ->setAction($this->context->link->getModuleLink($this->name, 'validation', [], true));

        return [$option];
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

        // Retour de l'onboarding PayPal : le backend renvoie la clé + le merchant_id
        $key = (string) Tools::getValue('fpe_merchant_key', '');
        $account = (string) Tools::getValue('fpe_paypal_account', '');
        if ($key !== '' && $account !== '') {
            Configuration::updateValue('FPE_PAY_MERCHANT_KEY', $key);
            Configuration::updateValue('FPE_PAY_ACCOUNT', $account);
            $this->registerWebhook();
            $output .= $this->displayConfirmation($this->l('PayPal connecté : ') . $account);
        }

        // Échec / annulation de l'onboarding PayPal
        $error = (string) Tools::getValue('fpe_error', '');
        if ($error !== '') {
            $output .= $this->displayError($this->l('Connexion PayPal non aboutie : ') . $error);
        }

        if (Tools::isSubmit('submitFpeDisconnect')) {
            Configuration::updateValue('FPE_PAY_MERCHANT_KEY', '');
            Configuration::updateValue('FPE_PAY_ACCOUNT', '');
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
        $connected = $this->getMerchantKey() !== '' && $this->getAccountId() !== '';

        $returnUrl = $this->context->link->getAdminLink('AdminModules', true, [], ['configure' => $this->name]);
        $connectUrl = $backendUrl !== ''
            ? rtrim($backendUrl, '/') . '/onboarding/start?' . http_build_query(['return_url' => $returnUrl])
            : '';

        $this->context->smarty->assign([
            'fpe' => [
                'backend_url' => $backendUrl,
                'connected' => $connected,
                'account' => $this->getAccountId(),
                'connect_url' => $connectUrl,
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

    public function getAccountId(): string
    {
        return (string) Configuration::get('FPE_PAY_ACCOUNT');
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
     * Crée un ordre PayPal via le backend (commission + paiement direct au marchand).
     */
    public function createPayPalOrder(string $successUrl, string $cancelUrl, string $orderReference, float $totalEur, string $customerEmail): array
    {
        return $this->backendRequest('POST', '/create-order', [
            'merchant_key' => $this->getMerchantKey(),
            'amount_eur' => round($totalEur, 2),
            'currency' => 'eur',
            'order_ref' => $orderReference,
            'customer_email' => $customerEmail,
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
        ]);
    }

    /**
     * Récupère le statut d'un ordre PayPal via le backend.
     */
    public function retrievePayPalOrder(string $orderId): array
    {
        return $this->backendRequest('GET', '/retrieve-order?' . http_build_query([
            'merchant_key' => $this->getMerchantKey(),
            'order_id' => $orderId,
        ]));
    }

    /**
     * Capture un ordre PayPal approuvé via le backend.
     */
    public function capturePayPalOrder(string $orderId): array
    {
        return $this->backendRequest('POST', '/capture-order', [
            'merchant_key' => $this->getMerchantKey(),
            'order_id' => $orderId,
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
