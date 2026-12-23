# fastCheckout (Stripe Connect + PayPal) - plateforme Beassisted

Module de paiement **distribué** pour PrestaShop, branché sur la plateforme
**Beassisted**. Connexion en un clic, aucune clé à saisir, back-office minimal.
**Deux processeurs en parallèle (redondance anti-blocage)** :

- **Stripe Connect** → carte bancaire (CB), commission via `application_fee_amount`,
  solde reversé au compte connecté du marchand.
- **PayPal Commerce Platform** → PayPal + CB, commission via `platform_fees`,
  fonds versés **directement sur le compte PayPal du marchand**.

Si l'un des deux processeurs est bloqué ou déconnecté, l'autre continue
d'accepter les paiements.

## Architecture (2 composants)

```
┌─ beassisted-pay/  (backend, hébergé par Beassisted) ──────────────┐
│  détient les identifiants des deux plateformes (Stripe + PayPal)  │
│  prélève la commission, route les fonds vers le marchand          │
└───────────────────────────────────────────────────────────────────┘
        ▲  API (clé marchand)          │  onboarding Stripe + PayPal
        │                              ▼
┌─ modules/fastcheckout/ (chez chaque marchand) ──────────────────────┐
│  deux boutons « Se connecter » (Stripe / PayPal), aucune clé      │
└───────────────────────────────────────────────────────────────────┘
```

## Sécurité

- Les identifiants de plateforme **ne quittent jamais** le backend Beassisted.
- Chaque marchand a une **clé API dédiée** (`merchant_key`), commune aux deux processeurs.
- Les notifications backend → module sont signées en HMAC-SHA256.
- Les webhooks sont vérifiés : Stripe (HMAC `whsec_`) et PayPal (RSA + certificat).

## Installation côté Beassisted (une seule fois)

1. **Stripe** : activer Stripe Connect (Standard) → `stripe_secret_key`,
   `stripe_connect_client_id` (`ca_…`), `stripe_webhook_secret` (`whsec_…`).
2. **PayPal** : être approuvé au programme « plateforme » → `partner_id`,
   `paypal_client_id`, `paypal_client_secret`, `paypal_webhook_id`.
3. Copier `beassisted-pay/config.example.php` → `config.local.php` et renseigner
   les deux blocs + `backend_url`, `admin_token`, `webhook_max_attempts`,
   `commission_type` / `commission_value` / `commission_fixed_value`.
4. Héberger `beassisted-pay/` sur un serveur PHP (8.0+) HTTPS, dossier `data/` en écriture.
5. Créer les webhooks :
   - Stripe → `{backend_url}/webhook/stripe` (événement `checkout.session.completed`).
   - PayPal → `{backend_url}/webhook/paypal` (événement `PAYMENT.CAPTURE.COMPLETED`).

## Installation côté marchand (très simple)

1. Installer `modules/fastcheckout/`.
2. Cliquer **« Se connecter à Stripe »** et/ou **« Se connecter à PayPal »** →
   onboarding hébergé → retour automatique au BO. (Annulation → message clair.)
3. C'est prêt : les options « Payer par carte bancaire » et « Payer par PayPal »
   apparaissent à l'étape paiement selon les comptes connectés.

## Endpoints du backend

| Endpoint | Rôle |
|---|---|
| `GET /onboarding/stripe/start` / `callback` | Onboarding Stripe |
| `GET /onboarding/paypal/start` / `callback` | Onboarding PayPal |
| `POST /create-payment` | Crée un paiement (`provider=stripe\|paypal`) |
| `GET /retrieve-payment` | Statut d'un paiement |
| `POST /capture-payment` | Capture un ordre PayPal approuvé |
| `POST /register-webhook` | Le module déclare son URL de notification |
| `GET /connection-status` | Diagnostic : comptes connectés + webhook enregistré |
| `POST /webhook/stripe` | Événements Stripe |
| `POST /webhook/paypal` | Événements PayPal |
| `GET /health` | Monitoring |
| `GET /admin/merchants` | Liste des marchands (Bearer `admin_token`) |
| `GET /admin/payments` | Registre + commissions (Bearer `admin_token`) |
| `POST /admin/retry-webhooks` | Relance les notifications non livrées |

## Registre des paiements

Chaque paiement (Stripe ou PayPal) est consigné dans `data/payments.json` :
`provider`, compte du marchand, référence commande, montant, **commission** et
statut. Le backend est **idempotent** : rappeler `/create-payment` avec la même
référence de commande renvoie le même ordre (aucun double débit), sur les deux
processeurs. Le webhook fait passer le statut à `paid`. Les relais sont tracés et
rejoués automatiquement (`webhook_max_attempts`) ou manuellement via
`POST /admin/retry-webhooks`. `/admin/payments` agrège le **total des
commissions** perçues par Beassisted.

## Limites

- Devise **EUR** uniquement.
- Un seul article de ligne (le total TTC).
- Stockage JSON (`merchants.json` / `payments.json`) avec écritures atomiques -
  suffisant pour un démarrage ; migrer vers SQL avant un fort volume.

## Note fiscale

- **Stripe** : Beassisted est *merchant of record* (encaisse puis reverse).
- **PayPal** : le **marchand** est *merchant of record* (encaisse directement).
Valider les deux schémas de facturation avec un comptable.
