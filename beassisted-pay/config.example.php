<?php
/**
 * Beassisted Pay — configuration du backend (plateforme PayPal Commerce Platform)
 * ---------------------------------------------------------------------------
 * Ce fichier détient les identifiants de la PLATEFORME Beassisted (partenaire
 * PayPal). Il ne doit JAMAIS être distribué ni versionné : il reste sur le
 * serveur de Beassisted.
 *
 * Copiez-le en `config.local.php` et renseignez vos valeurs.
 */

return [
    // Identifiants de la plateforme (partenaire PayPal) — Dashboard PayPal Developer
    // Nécessite d'être approuvé au programme « plateforme » de PayPal.
    'paypal_client_id' => 'AXxxxxxxxxxxxxxxxxxxxxxxxx',
    'paypal_client_secret' => 'ELxxxxxxxxxxxxxxxxxxxxxxxx',
    'partner_id' => 'Pxxxxxxxxxxxxx',          // ID partenaire (PayPal Partner)

    // URL publique de CE backend (ex. https://pay.beassistednow.com)
    'backend_url' => 'https://pay.beassistednow.com',

    // ID du webhook PayPal (Dashboard → Webhooks). Requis pour vérifier les
    // signatures PAYPAL-TRANSMISSION-*.
    'webhook_id' => '',

    // Jeton d'administration de la plateforme (protège /admin/merchants et
    // /admin/payments). Choisissez une valeur longue et aléatoire.
    'admin_token' => 'change-me-xxxxxxxxxxxx',

    // Nombre maximal de tentatives de relance d'une notification « payé »
    // vers le module d'un marchand dont le site est momentanément indisponible.
    'webhook_max_attempts' => 5,

    // Commission par défaut prélevée par Beassisted sur chaque paiement
    'commission_type' => 'percent',   // 'percent' ou 'fixed'
    'commission_value' => 3,          // 3 (%) ou 1.50 (€)

    // Bases d'API PayPal — ne pas modifier en production.
    // Utiles pour pointer vers un PayPal simulé lors des tests d'intégration.
    'paypal_api_base' => 'https://api-m.paypal.com',
    'paypal_oauth_base' => 'https://www.paypal.com',

    // Dossier de stockage (marchands + états d'onboarding) — doit être en écriture
    'storage_dir' => __DIR__ . '/data',
];
