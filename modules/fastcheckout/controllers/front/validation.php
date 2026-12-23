<?php
/**
 * fastCheckout - contrôleur de validation
 * ---------------------------------------------------------------------------
 * Étape « Passer la commande » :
 *   1. crée la commande PrestaShop en « attente de paiement » ;
 *   2. crée le paiement via le backend (Stripe ou PayPal selon le processeur choisi) ;
 *   3. redirige le client vers la page hébergée du processeur.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class FastCheckoutValidationModuleFrontController extends ModuleFrontController
{
    public $ssl = true;

    public function init()
    {
        parent::init();
        $this->ajax = false;
    }

    public function postProcess()
    {
        $provider = strtolower((string) Tools::getValue('provider', ''));
        if (!in_array($provider, ['stripe', 'paypal'], true)) {
            Tools::redirect('index.php?controller=order');
        }

        $cart = $this->context->cart;
        if (!Validate::isLoadedObject($cart) || !$cart->nbProducts()) {
            Tools::redirect('index.php?controller=order');
        }

        $customer = new Customer((int) $cart->id_customer);
        if (!Validate::isLoadedObject($customer)) {
            Tools::redirect('index.php?controller=order');
        }

        $currency = new Currency((int) $cart->id_currency);
        if (strtoupper($currency->iso_code) !== 'EUR') {
            Tools::redirect('index.php?controller=order');
        }

        $total = (float) $cart->getOrderTotal();
        $awaitingState = (int) Configuration::get('FASTCHECKOUT_AWAITING_STATE', null, null, null, (int) Configuration::get('PS_OS_CHEQUE'));

        // 1. Créer la commande « en attente de paiement »
        $this->module->validateOrder(
            (int) $cart->id,
            $awaitingState,
            $total,
            $this->module->displayName,
            null,
            [],
            (int) $currency->id,
            false,
            $customer->secure_key
        );

        $orderId = Order::getOrderByCartId((int) $cart->id);
        if (!$orderId) {
            $this->errors[] = $this->l('Impossible de créer la commande.');
            $this->redirectWithNotifications('index.php?controller=order');
        }
        $order = new Order((int) $orderId);
        $reference = $order->reference;

        // 2. URL de retour selon le processeur
        $returnBase = $this->context->link->getModuleLink($this->module->name, 'payment_return', [], true);
        $sep = str_contains($returnBase, '?') ? '&' : '?';
        if ($provider === 'stripe') {
            // Stripe remplace {CHECKOUT_SESSION_ID} par l'id de session au retour.
            $successUrl = $returnBase . $sep . 'session_id={CHECKOUT_SESSION_ID}';
        } else {
            // PayPal ajoute ?token={order_id}&PayerID=… au retour.
            $successUrl = $returnBase;
        }
        $cancelUrl = $returnBase . $sep . 'cancel=1';

        // 3. Créer le paiement via le backend
        $result = $this->module->createPayment($provider, $successUrl, $cancelUrl, $reference, $total, $customer->email);

        if (isset($result['error'])) {
            $this->errors[] = 'Erreur de paiement : ' . $result['error'];
            $this->redirectWithNotifications('index.php?controller=order');
        }

        if (!empty($result['url'])) {
            Tools::redirect($result['url']);
        }

        $this->errors[] = 'Aucune URL de paiement renvoyée.';
        $this->redirectWithNotifications('index.php?controller=order');
    }
}
