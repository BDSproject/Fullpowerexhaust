# Beassisted Pay — Guide de mise en production (Stripe + PayPal)

Ce guide couvre, dans l'ordre, tout ce qu'il faut faire **une seule fois** côté
Beassisted pour mettre la plateforme en service (deux processeurs en parallèle),
puis connecter un marchand.

> Prérequis : PHP 8.0+, HTTPS, et les deux comptes plateforme (Stripe Connect +
> PayPal partenaire).

---

## 1. Obtenir les identifiants des deux plateformes

### Stripe Connect (CB)
1. Activer **Stripe Connect (Standard)** sur le compte Beassisted.
2. Noter : `stripe_secret_key` (`sk_live_…`), `stripe_connect_client_id`
   (`ca_…`, Dashboard → Paramètres → Connect).

### PayPal Commerce Platform
1. Faire approuver Beassisted au programme **plateforme** PayPal (partenaire).
2. Obtenir : `partner_id`, `paypal_client_id`, `paypal_client_secret` + sandbox.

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

**Ne jamais uploader** : `config.local.php` ni `data/*.json`.

```bash
chmod -R u+rwX beassisted-pay/data
```

---

## 3. Créer `config.local.php`

```bash
cp config.example.php config.local.php
```

Renseignez les **deux** blocs :

| Clé | Valeur |
|---|---|
| `stripe_secret_key` / `stripe_connect_client_id` / `stripe_webhook_secret` | Stripe |
| `paypal_client_id` / `paypal_client_secret` / `partner_id` / `paypal_webhook_id` | PayPal |
| `backend_url` | `https://pay.beassistednow.com` |
| `admin_token` | valeur longue et aléatoire |
| `webhook_max_attempts` | `5` |
| `commission_type` / `commission_value` / `commission_fixed_value` | `percent_fixed` / `0.5` / `0.30` (0,5 % + 0,30 € sur le TTC) |

```bash
php -r 'echo bin2hex(random_bytes(24)), PHP_EOL;'   # génère admin_token
```

---

## 4. Créer les webhooks

- **Stripe** : `https://pay.beassistednow.com/webhook/stripe` → événement
  `checkout.session.completed` → copier `whsec_…`.
- **PayPal** : `https://pay.beassistednow.com/webhook/paypal` → événement
  `PAYMENT.CAPTURE.COMPLETED` → copier l'ID du webhook.

---

## 5. Vérifier le backend

```bash
curl -s https://pay.beassistednow.com/health
# → {"ok":true,"merchants":0,"payments":0}

curl -s -H "Authorization: Bearer VOTRE_ADMIN_TOKEN" https://pay.beassistednow.com/admin/merchants
```

---

## 6. Mettre à jour l'URL par défaut du module

Dans `modules/fastcheckout/fastcheckout.php`, remplacez `DEFAULT_BACKEND_URL` par
votre URL réelle si elle diffère du placeholder.

---

## 7. Connecter un marchand (test réel)

1. Installer `modules/fastcheckout/` chez le marchand.
2. BO → **Paiement par carte ou PayPal** → boutons **« Se connecter à Stripe »**
   et **« Se connecter à PayPal »**.
3. Après chaque connexion, vérifier dans `/admin/merchants` que le marchand
   apparaît avec son `stripe_account_id` et/ou `paypal_merchant_id`.
4. Passer des commandes test par CB (Stripe) et par PayPal : les fonds partent
   respectivement vers le compte connecté Stripe et le compte PayPal du marchand ;
   `/admin/payments` montre les commissions perçues.

---

## 8. Test d'intégration local (sans comptes réels)

Simule les DEUX processeurs et vérifie commission + routage + webhooks signés
(Stripe HMAC + PayPal RSA) + annulation + relance :

```bash
bash beassisted-pay/tests/run-integration.sh
# → « ✅ INTÉGRATION VALIDÉE » (33 assertions)
```

---

## Rappels

- **Redondance** : si un processeur est bloqué, l'autre continue (l'option
  correspondante reste visible au checkout).
- **Commission** : Stripe → Beassisted *merchant of record* (encaisse puis
  reverse) ; PayPal → le marchand *merchant of record* (encaisse directement,
  Beassisted prélève `platform_fees`). Valider avec un comptable.
- **Relance des notifications** : rejouées automatiquement jusqu'à
  `webhook_max_attempts`, ou manuellement / par cron :
  `curl -X POST -H "Authorization: Bearer $ADMIN_TOKEN" https://pay.beassistednow.com/admin/retry-webhooks`.
- **Devise** : EUR uniquement.
- **Échelle** : stockage JSON suffisant au démarrage ; migrer vers SQL avant un
  fort volume.
