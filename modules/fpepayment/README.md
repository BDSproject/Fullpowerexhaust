# FPE Paiement (PayPal Commerce Platform) — plateforme Beassisted

Module de paiement **distribué** pour PrestaShop, branché sur la plateforme
PayPal de **Beassisted**. Connexion en un clic, aucune clé à saisir, back-office
minimal. Le marchand reçoit ses fonds **directement sur son compte PayPal**, le
client paie par **PayPal ou carte bancaire (CB)**.

## Architecture (2 composants)

```
┌─ beassisted-pay/  (backend, hébergé par Beassisted) ──────────────┐
│  détient les identifiants de la plateforme (partenaire PayPal)    │
│  prélève la commission (platform_fees), le marchand est le payee  │
└───────────────────────────────────────────────────────────────────┘
        ▲  API (clé marchand)          │  onboarding PayPal
        │                              ▼
┌─ modules/fpepayment/ (chez chaque marchand) ──────────────────────┐
│  bouton « Se connecter à PayPal », aucun identifiant plateforme   │
└───────────────────────────────────────────────────────────────────┘
```

Flux d'un paiement :

```
Client paie 100 € (PayPal ou CB)
    │
    ▼
Backend Beassisted → crée l'ordre PayPal (payee = compte PayPal du marchand,
    │                 platform_fees = commission Beassisted)
    ▼
PayPal héberge l'approbation → capture → webhook PAYMENT.CAPTURE.COMPLETED
    → backend → notification signée → module → commande confirmée
```

## Sécurité

- Les identifiants de plateforme **ne quittent jamais** le backend Beassisted.
- Chaque marchand a une **clé API dédiée** (`merchant_key`), générée à l'onboarding.
- Les notifications backend → module sont signées en HMAC-SHA256.
- Le webhook PayPal est vérifié sur le backend (signature `PAYPAL-TRANSMISSION-*`
  + certificat).

## Installation côté Beassisted (une seule fois)

1. Demander l'approbation au programme **plateforme** de PayPal (partner) :
   obtenir `partner_id`, `client_id`, `client_secret` + sandbox partenaire.
2. Copier `beassisted-pay/config.example.php` → `config.local.php` et renseigner :
   - `paypal_client_id` / `paypal_client_secret` / `partner_id`
   - `backend_url` (URL publique de `beassisted-pay/`)
   - `webhook_id` (ID du webhook PayPal)
   - `admin_token` (jeton protégeant `/admin/*`)
   - `webhook_max_attempts` (relances de notification)
   - `commission_type` / `commission_value` (la marge de Beassisted)
3. Héberger `beassisted-pay/` sur un serveur PHP (8.0+) accessible en HTTPS,
   dossier `data/` en écriture.
4. Dans le Dashboard PayPal → Webhooks : créer un endpoint vers
   `{backend_url}/webhook` (événements `PAYMENT.CAPTURE.COMPLETED`), copier
   l'ID du webhook (`webhook_id`).

## Installation côté marchand (très simple)

1. Installer `modules/fpepayment/`.
2. (Optionnel) L'URL du backend Beassisted est déjà pré-remplie par défaut.
3. Cliquer **« Se connecter à PayPal »** → l'onboarding PayPal s'ouvre → le
   marchand connecte son compte PayPal → retour automatique vers le BO.
   (En cas d'annulation, retour au BO avec un message clair, sans clé créée.)
4. C'est prêt : l'option « Payer par PayPal ou carte bancaire » apparaît à
   l'étape paiement, et les fonds arrivent directement sur le compte PayPal
   du marchand.

## Endpoints du backend

| Endpoint | Rôle |
|---|---|
| `GET /onboarding/start?return_url=…` | Lance l'onboarding PayPal |
| `GET /onboarding/callback` | Échange le `sellerNonce` → `merchant_id` |
| `POST /create-order` | Crée l'ordre PayPal (commission + paiement direct) |
| `GET /retrieve-order` | Statut d'un ordre |
| `POST /capture-order` | Capture un ordre approuvé |
| `POST /register-webhook` | Le module déclare son URL de notification |
| `POST /webhook` | Reçoit les événements PayPal |
| `GET /health` | Monitoring (nombre de marchands / paiements) |
| `GET /admin/merchants` | Liste des marchands (Bearer `admin_token`) |
| `GET /admin/payments` | Registre des paiements + commissions (Bearer `admin_token`) |
| `POST /admin/retry-webhooks` | Relance les notifications « payé » non livrées |

## Registre des paiements

À chaque `/create-order`, le backend consigne dans `data/payments.json` :
`order_id`, compte PayPal du marchand, référence commande, montant, **commission
prélevée** et statut (`pending`). La capture ou le webhook
`PAYMENT.CAPTURE.COMPLETED` fait passer le statut à `paid`. Le backend est
**idempotent** : rappeler `/create-order` avec la même référence de commande
renvoie le même ordre PayPal (aucun double débit). Chaque relais vers le module
est tracé (`webhook_delivered`, code HTTP, erreur, tentatives). Si le site d'un
marchand est momentanément indisponible, la notification est rejouée
automatiquement (jusqu'à `webhook_max_attempts`) et manuellement via
`POST /admin/retry-webhooks`. `/admin/payments` agrège le nombre de paiements et
le **total des commissions** perçues par Beassisted.

## Limites

- Devise **EUR** uniquement.
- Un seul article de ligne (le total TTC) sur la page PayPal.
- Le backend stocke les marchands dans `data/merchants.json` et les paiements
  dans `data/payments.json` (écritures atomiques via verrou fichier — suffisant
  pour un démarrage ; passer à une vraie base SQL avant la mise en production à
  grande échelle).

## Note fiscale

Dans ce schéma multiparty, le **marchand** est *merchant of record* : il encaisse
et facture le client ; Beassisted prélève une commission (facturée au marchand).
Valider le schéma de facturation avec un comptable.
