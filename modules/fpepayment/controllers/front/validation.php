<?php
/**
 * FPE Paiement — contrôleur de validation
 * ---------------------------------------------------------------------------
 * Étape « Passer la commande » :
 *   1. crée la commande PrestaShop en « attente de paiement » ;
 *   2. crée un ordre PayPal (commission + paiement direct au marchand) ;
 *   3. redirige le client vers la page d'approbation hébergée PayPal.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class FpePaymentValidationModuleFrontController extends ModuleFrontController
{
    public $ssl = true;

    public function init()
    {
        parent::init();
        $this->ajax = false;
    }

    public function postProcess()
    {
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
        $awaitingState = (int) Configuration::get('FPE_PAY_AWAITING_STATE', null, null, null, (int) Configuration::get('PS_OS_CHEQUE'));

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

        // 2. Créer l'ordre PayPal (PayPal renvoie le client avec ?token=…)
        $successUrl = $this->context->link->getModuleLink($this->module->name, 'payment_return', [], true);
        $cancelUrl = $this->context->link->getModuleLink($this->module->name, 'payment_return', ['cancel' => '1'], true);

        $orderResult = $this->module->createPayPalOrder($successUrl, $cancelUrl, $reference, $total, $customer->email);

        if (isset($orderResult['error'])) {
            $this->errors[] = 'Erreur PayPal : ' . $orderResult['error'];
            $this->redirectWithNotifications('index.php?controller=order');
        }

        // 3. Rediriger vers la page d'approbation hébergée PayPal
        if (!empty($orderResult['url'])) {
            Tools::redirect($orderResult['url']);
        }

        $this->errors[] = 'PayPal n\'a pas renvoyé d\'URL de paiement.';
        $this->redirectWithNotifications('index.php?controller=order');
    }
}
