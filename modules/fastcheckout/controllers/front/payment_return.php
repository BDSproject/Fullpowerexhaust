<?php
/**
 * fastCheckout - retour du client depuis la page hébergée du processeur.
 *   - Stripe : session_id={CHECKOUT_SESSION_ID} (remplacé par Stripe) ;
 *   - PayPal : ?token={order_id}&PayerID=… ;
 *   - annulation : renvoie vers le tunnel.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class FastCheckoutPaymentReturnModuleFrontController extends ModuleFrontController
{
    public $ssl = true;

    public function postProcess()
    {
        $cancel = (bool) Tools::getValue('cancel', false);
        if ($cancel) {
            $this->context->smarty->assign('fastcheckout_canceled', true);
            $this->setTemplate('module:fastcheckout/views/templates/front/payment_return.tpl');

            return;
        }

        $sessionId = (string) Tools::getValue('session_id', '');
        $token = (string) Tools::getValue('token', '');

        // ── Stripe ──
        if ($sessionId !== '' && $sessionId !== '{CHECKOUT_SESSION_ID}') {
            $session = $this->module->retrievePayment('stripe', $sessionId);
            $paid = (string) ($session['status'] ?? '') === 'paid';
            $reference = (string) ($session['order_ref'] ?? '');

            if ($paid) {
                $this->redirectToConfirmation($reference);
            }

            $this->context->smarty->assign(['fastcheckout_paid' => false, 'fastcheckout_pending' => true]);
            $this->setTemplate('module:fastcheckout/views/templates/front/payment_return.tpl');

            return;
        }

        // ── PayPal ──
        if ($token !== '') {
            $session = $this->module->retrievePayment('paypal', $token);
            $status = (string) ($session['status'] ?? '');
            $reference = (string) ($session['order_ref'] ?? '');

            if ($status === 'APPROVED') {
                $capture = $this->module->capturePayment('paypal', $token);
                $status = (string) ($capture['status'] ?? $status);
            }

            if ($status === 'COMPLETED') {
                $this->redirectToConfirmation($reference);
            }

            $this->context->smarty->assign(['fastcheckout_paid' => false, 'fastcheckout_pending' => true]);
            $this->setTemplate('module:fastcheckout/views/templates/front/payment_return.tpl');

            return;
        }

        Tools::redirect('index.php?controller=order');
    }

    /** Confirme la commande et redirige vers la page de confirmation officielle. */
    private function redirectToConfirmation(string $reference): void
    {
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

        $this->context->smarty->assign(['fastcheckout_paid' => false, 'fastcheckout_pending' => true]);
        $this->setTemplate('module:fastcheckout/views/templates/front/payment_return.tpl');
    }
}
