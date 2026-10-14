# Beassisted Pay — Guide de mise en production (PayPal Commerce Platform)

Ce guide couvre, dans l'ordre, tout ce qu'il faut faire **une seule fois** côté
Beassisted pour mettre la plateforme en service, puis connecter un marchand.

> Prérequis : PHP 8.0+, HTTPS, et un compte **plateforme** PayPal (programme
> « plateforme » / partenaire).

---

## 1. Obtenir les identifiants de plateforme (PayPal Partner)

Contrairement à Stripe Connect, PayPal exige une approbation au programme
**plateforme**. Contactez PayPal (programme « Marketplace / Platform ») pour :

1. Être approuvé en tant que **partenaire**.
2. Obtenir : **`partner_id`**, **`client_id`** et **`client_secret`** (dashboard
   PayPal Developer), ainsi qu'un accès au **sandbox partenaire**.

Ces identifiants correspondent dans `config.local.php` à `partner_id`,
`paypal_client_id` et `paypal_client_secret`.

---

## 2. Déployer le backend `beassisted-pay/`

Hébergez le dossier sur un domaine Beassisted (ex. `https://pay.beassistednow.com`).

À uploader :

```
beassisted-pay/
├── index.php            (toute l'API)
├── .htaccess            (routage → index.php)
├── config.example.php   (modèle de config)
└── data/
    └── index.php        (garde anti-listage)
```

**Ne jamais uploader** : `config.local.php` ni `data/*.json` (données/secrets).

```bash
chmod -R u+rwX beassisted-pay/data   # dossier data/ en écriture
```

Vérifiez le HTTPS (obligatoire pour PayPal et l'onboarding).

---

## 3. Créer `config.local.php`

```bash
cp config.example.php config.local.php
```

Renseignez :

| Clé | Valeur |
|---|---|
| `paypal_client_id` | `client_id` de la plateforme |
| `paypal_client_secret` | `secret` de la plateforme |
| `partner_id` | `partner_id` PayPal |
| `backend_url` | `https://pay.beassistednow.com` |
| `webhook_id` | ID du webhook (créé à l'étape 4) |
| `admin_token` | valeur longue et aléatoire |
| `webhook_max_attempts` | `5` (relances de notification) |
| `commission_type` / `commission_value` | `percent` / `3` (3 %) |

Générez `admin_token` :

```bash
php -r 'echo bin2hex(random_bytes(24)), PHP_EOL;'
```

---

## 4. Créer le webhook PayPal

1. Dashboard PayPal Developer → **Webhooks** → ajouter un endpoint.
2. URL : `https://pay.beassistednow.com/webhook`.
3. Événements : `PAYMENT.CAPTURE.COMPLETED`.
4. Copiez l'**ID du webhook** → `webhook_id`.

---

## 5. Vérifier le backend

```bash
curl -s https://pay.beassistednow.com/health
# → {"ok":true,"merchants":0,"payments":0}

curl -s -H "Authorization: Bearer VOTRE_ADMIN_TOKEN" \
     https://pay.beassistednow.com/admin/merchants
# → {"merchants":[]}
```

---

## 6. Mettre à jour l'URL par défaut du module

Dans `modules/fpepayment/fpepayment.php`, remplacez la constante
`DEFAULT_BACKEND_URL` par votre URL réelle si elle diffère du placeholder
`https://pay.beassistednow.com`.

---

## 7. Connecter un marchand (test réel)

1. Chez le marchand : installez `modules/fpepayment/`.
2. Back-office → **Paiement par PayPal ou carte bancaire** → bouton
   **« Se connecter à PayPal »**.
3. PayPal ouvre l'onboarding → le marchand connecte son compte PayPal → retour
   automatique au BO → badge **« Connecté à PayPal »**.
4. Vérifiez dans `/admin/merchants` que le marchand apparaît.
5. Passez une commande test : l'option apparaît à l'étape paiement, PayPal
   encaisse, le marchand reçoit les fonds sur son PayPal, la commande est
   confirmée automatiquement, et `/admin/payments` montre la commission perçue.

---

## 8. Test d'intégration local (sans compte réel)

Le test bout-en-bout simule PayPal et vérifie commission + paiement direct +
webhook (signature RSA vérifiée) + annulation :

```bash
bash beassisted-pay/tests/run-integration.sh
# → « ✅ INTÉGRATION VALIDÉE » (31 assertions)
```

---

## Rappels

- **Commission** : dans ce schéma multiparty, le **marchand** est *merchant of
  record* (il encaisse et facture le client) ; Beassisted prélève sa commission
  via `platform_fees`. Valider la facturation avec un comptable.
- **Relance des notifications** : si le site d'un marchand est indisponible au
  moment du webhook PayPal, la notification « payé » est conservée et rejouée
  (jusqu'à `webhook_max_attempts`) — automatiquement à chaque webhook suivant,
  ou manuellement / par cron :
  `curl -X POST -H "Authorization: Bearer $ADMIN_TOKEN" https://pay.beassistednow.com/admin/retry-webhooks`.
- **Devise** : EUR uniquement.
- **Échelle** : le stockage JSON (`merchants.json` / `payments.json`) convient
  au démarrage ; migrer vers SQL avant un fort volume.
