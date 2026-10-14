# Beassisted Pay — Guide de mise en production

Ce guide couvre, dans l'ordre, tout ce qu'il faut faire **une seule fois** côté
Beassisted pour mettre la plateforme en service, puis connecter un marchand.

> Prérequis : PHP 8.0+, HTTPS, et un compte Stripe **plateforme** avec
> **Stripe Connect (Standard)** activé.

---

## 1. Activer Stripe Connect (Dashboard Stripe)

1. Connectez-vous au compte Stripe de **Beassisted**.
2. Dans le Dashboard : **Paramètres → Connect** (ou « Réglages Connect »).
3. Activez **Connect (Standard)** et complétez le profil de la plateforme
   (raison sociale, RIB, etc. — c'est ici qu'arriveront les commissions).
4. Notez l'**ID client** au format `ca_xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx`
   (= `connect_client_id`).
5. Le `client_secret` OAuth est la **clé secrète** de la plateforme
   (`sk_live_…`) : elle sert aussi de `stripe_secret_key`.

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

Puis :

```bash
chmod -R u+rwX beassisted-pay/data   # dossier data/ en écriture
```

Vérifiez le HTTPS (obligatoire pour Stripe et l'onboarding).

---

## 3. Créer `config.local.php`

```bash
cp config.example.php config.local.php
```

Renseignez :

| Clé | Valeur |
|---|---|
| `stripe_secret_key` | `sk_live_…` (plateforme) |
| `connect_client_id` | `ca_…` (Connect) |
| `backend_url` | `https://pay.beassistednow.com` (URL publique) |
| `webhook_secret` | `whsec_…` (créée à l'étape 4) |
| `admin_token` | une valeur longue et aléatoire |
| `webhook_max_attempts` | `5` (relances de notification si site marchand indisponible) |
| `commission_type` / `commission_value` | `percent` / `3` (3 %) par exemple |

Générez `admin_token` :

```bash
php -r 'echo bin2hex(random_bytes(24)), PHP_EOL;'
```

**Sécurité** : `config.local.php` et `data/*.json` ne doivent jamais être
servis ni versionnés (déjà couverts par `.htaccess` + `.gitignore`).

---

## 4. Créer le webhook Stripe

1. Dashboard Stripe → **Développeurs → Webhooks → Ajouter un endpoint**.
2. URL : `https://pay.beassistednow.com/webhook`.
3. Événement : `checkout.session.completed` (ajoutez aussi
   `checkout.session.expired` et `checkout.session.async_payment_failed` pour
   un suivi précis du registre).
4. Copiez la **clé de signature** (`whsec_…`) → mettez-la dans
   `webhook_secret`.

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
2. Back-office → **Paiement par carte (Stripe Connect)** → bouton
   **« Se connecter à Stripe »**.
3. Stripe ouvre l'onboarding (inscription/connexion + RIB) → retour
   automatique au BO → badge **« Connecté à Stripe »**.
4. Vérifiez dans `/admin/merchants` que le marchand apparaît.
5. Passez une commande test : l'option « Payer par carte bancaire » apparaît
   à l'étape paiement, Stripe encaisse, la commande est confirmée
   automatiquement, et `/admin/payments` montre la commission perçue.

---

## 8. Test d'intégration local (sans compte réel)

Le test bout-en-bout simule Stripe et vérifie commission + reversement +
webhook + annulation :

```bash
bash beassisted-pay/tests/run-integration.sh
# → « ✅ INTÉGRATION VALIDÉE » (24 assertions)
```

---

## Rappels

- **Commission** : la plateforme est *merchant of record* ; Beassisted encaisse
  puis reverse le solde au compte connecté du marchand. Valider la facturation
  avec un comptable.
- **Relance des notifications** : si le site d'un marchand est indisponible au
  moment du webhook Stripe, la notification « payé » est conservée et rejouée
  (jusqu'à `webhook_max_attempts`) — automatiquement à chaque webhook suivant,
  ou manuellement / par cron :
  `curl -X POST -H "Authorization: Bearer $ADMIN_TOKEN" https://pay.beassistednow.com/admin/retry-webhooks`.
- **Devise** : EUR uniquement.
- **Échelle** : le stockage JSON (`merchants.json` / `payments.json`) convient
  au démarrage ; migrer vers SQL avant un fort volume.
