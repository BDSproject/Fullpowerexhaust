<?php
/**
 * Beassisted Pay - configuration du backend (Stripe Connect + PayPal)
 * ---------------------------------------------------------------------------
 * Ce fichier détient les identifiants de la PLATEFORME Beassisted. Il ne doit
 * JAMAIS être distribué ni versionné : il reste sur le serveur de Beassisted.
 *
 * Copiez-le en `config.local.php` et renseignez vos valeurs. Les deux
 * processeurs fonctionnent en parallèle (redondance anti-blocage).
 */

return [
    // ── Stripe Connect (CB) ────────────────────────────────────────────────
    'stripe_secret_key' => 'sk_live_xxxxxxxxxxxxxxxxxxxx',
    'stripe_connect_client_id' => 'ca_xxxxxxxxxxxxxxxxxxxx',
    'stripe_webhook_secret' => 'whsec_xxxxxxxxxxxx',   // Dashboard Stripe → Webhooks

    // Moyens de paiement proposés dans Stripe Checkout (EUR).
    // 'card' active aussi Apple Pay / Google Pay / Link automatiquement.
    // Chaque méthode locale doit être activée dans le Dashboard Stripe
    // (Paramètres → Moyens de paiement) ; retirer celles qui ne sont pas
    // souhaitées ou non activées.
    'stripe_payment_methods' => ['card', 'sepa_debit', 'ideal', 'bancontact', 'klarna', 'giropay', 'sofort', 'eps', 'p24'],

    // ── PayPal Commerce Platform ───────────────────────────────────────────
    // Nécessite d'être approuvé au programme « plateforme » de PayPal.
    'paypal_client_id' => 'AXxxxxxxxxxxxxxxxxxxxxxxxx',
    'paypal_client_secret' => 'ELxxxxxxxxxxxxxxxxxxxxxxxx',
    'partner_id' => 'Pxxxxxxxxxxxxx',
    'paypal_webhook_id' => '',                          // Dashboard PayPal → Webhooks

    // URL publique de CE backend (ex. https://pay.beassistednow.com)
    'backend_url' => 'https://pay.beassistednow.com',

    // Jeton d'administration (protège /admin/merchants et /admin/payments)
    'admin_token' => 'change-me-xxxxxxxxxxxx',

    // Relances de notification « payé » si le site d'un marchand est indisponible
    'webhook_max_attempts' => 5,

    // Commission prélevée par Beassisted sur chaque paiement.
    // Modèle « boutique offerte » : la boutique est fournie gratuitement et la
    // rémunération de Beassisted provient exclusivement de cette commission.
    // Pourcentage + part fixe, calculés sur le montant TTC total.
    'commission_type' => 'percent_fixed',  // 'percent' | 'fixed' | 'percent_fixed'
    'commission_value' => 0.5,             // 0,5 (%) - pourcentage
    'commission_fixed_value' => 0.30,      // 0,30 € - part fixe par transaction

    // Bases d'API - ne pas modifier en production (utiles pour les tests).
    'stripe_api_base' => 'https://api.stripe.com',
    'stripe_oauth_base' => 'https://connect.stripe.com',
    'paypal_api_base' => 'https://api-m.paypal.com',
    'paypal_oauth_base' => 'https://www.paypal.com',

    // Dossier de stockage (marchands + états d'onboarding) - doit être en écriture
    'storage_dir' => __DIR__ . '/data',
];
