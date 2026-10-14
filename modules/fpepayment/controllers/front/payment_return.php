<?php
/**
 * FPE Paiement — retour du client depuis la page hébergée PayPal.
 *   - succès : vérifie/capture l'ordre, confirme la commande, redirige vers la
 *     confirmation de commande ;
 *   - annulation : renvoie vers le tunnel.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class FpePaymentPaymentReturnModuleFrontController extends ModuleFrontController
{
    public $ssl = true;

    public function postProcess()
    {
        $cancel = (bool) Tools::getValue('cancel', false);

        if ($cancel) {
            $this->context->smarty->assign('fpe_canceled', true);
            $this->setTemplate('module:fpepayment/views/templates/front/payment_return.tpl');

            return;
        }

        // PayPal renvoie ?token={order_id}&PayerID=…
        $orderId = (string) Tools::getValue('token', '');
        if ($orderId === '') {
            Tools::redirect('index.php?controller=order');
        }

        $session = $this->module->retrievePayPalOrder($orderId);
        $status = (string) ($session['status'] ?? '');

        // Ordre approuvé par l'acheteur → capture (encaisse) maintenant
        if ($status === 'APPROVED') {
            $capture = $this->module->capturePayPalOrder($orderId);
            $status = (string) ($capture['status'] ?? $status);
        }

        if ($status === 'COMPLETED') {
            $reference = (string) ($session['order_ref'] ?? '');
            $order = $reference !== '' ? $this->module->getOrderByReference($reference) : null;

            if ($order) {
                $this->module->markOrderAsPaid($order);

                $customer = new Customer((int) $order->id_customer);
                $cart = new Cart((int) $order->id_cart);

                Tools::redirect(
                    'index.php?controller=order-confirmation&id_cart=' . (int) $cart->id
                    . '&id_module=' . (int) $this->module->id
                    . '&id_order=' . (int) $order->id
                    . '&key=' . $customer->secure_key
                );
            }
        }

        // Paiement pas encore confirmé (le webhook peut être en retard) : page
        // de confirmation « en cours », rafraîchie automatiquement.
        $this->context->smarty->assign([
            'fpe_paid' => $status === 'COMPLETED',
            'fpe_pending' => $status !== 'COMPLETED',
        ]);
        $this->setTemplate('module:fpepayment/views/templates/front/payment_return.tpl');
    }
}
