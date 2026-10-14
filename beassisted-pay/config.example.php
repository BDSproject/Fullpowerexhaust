<?php
/**
 * Beassisted Pay — configuration du backend (plateforme Stripe Connect)
 * ---------------------------------------------------------------------------
 * Ce fichier détient la clé secrète de la PLATEFORME Beassisted. Il ne doit
 * JAMAIS être distribué ni versionné : il reste sur le serveur de Beassisted.
 *
 * Copiez-le en `config.local.php` et renseignez vos valeurs.
 */

return [
    // Clé secrète de la PLATEFORME Beassisted (Dashboard Stripe → Clés API)
    // Attention : ne JAMAIS mettre cette clé dans le module distribué.
    'stripe_secret_key' => 'sk_live_xxxxxxxxxxxxxxxxxxxx',

    // ID client Connect (Standard) : Dashboard → Paramètres → Connect
    // Format : ca_xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx
    'connect_client_id' => 'ca_xxxxxxxxxxxxxxxxxxxx',

    // URL publique de CE backend (ex. https://pay.beassistednow.com)
    'backend_url' => 'https://pay.beassistednow.com',

    // Secret de signature du webhook Stripe (Dashboard → Webhooks)
    'webhook_secret' => 'whsec_xxxxxxxxxxxx',

    // Jeton d'administration de la plateforme (protège /admin/merchants et
    // /admin/payments). Choisissez une valeur longue et aléatoire.
    'admin_token' => 'change-me-xxxxxxxxxxxx',

    // Nombre maximal de tentatives de relance d'une notification « payé »
    // vers le module d'un marchand dont le site est momentanément indisponible.
    'webhook_max_attempts' => 5,

    // Bases d'API Stripe — ne pas modifier en production.
    // Utiles pour pointer vers un Stripe simulé lors des tests d'intégration.
    'stripe_api_base' => 'https://api.stripe.com',
    'stripe_oauth_base' => 'https://connect.stripe.com',

    // Commission par défaut prélevée par Beassisted sur chaque paiement
    'commission_type' => 'percent',   // 'percent' ou 'fixed'
    'commission_value' => 3,          // 3 (%) ou 1.50 (€)

    // Dossier de stockage (marchands + états d'onboarding) — doit être en écriture
    'storage_dir' => __DIR__ . '/data',
];
