# Checklist - Mise en production fastCheckout (Stripe + PayPal)

Checklist complète pour passer la plateforme Beassisted de « prête à coder » à
« en production ». Cochez chaque case.

---

## 1. Prérequis techniques

- [ ] Serveur PHP **8.0 ou plus** (recommandé 8.1+), HTTPS obligatoire.
- [ ] Boutiques en **PrestaShop 8.0 à 9.x** (testé sur 9.1.5).
- [ ] Un domaine dédié au backend, ex. `https://pay.beassistednow.com`.
- [ ] Compte Stripe **plateforme** (pour Connect).
- [ ] Compte PayPal **partenaire / plateforme** (programme approuvé).

---

## 2. Stripe Connect (CB)

- [ ] Activer **Stripe Connect (Standard)** sur le compte Beassisted
      (Dashboard → Paramètres → Connect).
- [ ] Récupérer `stripe_secret_key` (`sk_live_…`).
- [ ] Récupérer `stripe_connect_client_id` (`ca_…`).
- [ ] Créer le webhook Stripe (étape 6) et noter `whsec_…`.

---

## 3. PayPal Commerce Platform (PayPal + CB)

- [ ] Envoyer la **candidature partenaire** :
      `https://www.paypal.com/fr/webapps/mpp/partner-program/contact-us`
      (dossier : `beassisted-pay/CANDIDATURE-PAYPAL-PARTNER.md`).
- [ ] Obtenir `partner_id`, `paypal_client_id`, `paypal_client_secret`.
- [ ] Obtenir l'accès au **sandbox partenaire**.
- [ ] Créer le webhook PayPal (étape 6) et noter son **ID**.

---

## 4. Déployer le backend `beassisted-pay/`

- [ ] Uploader sur le domaine HTTPS :
      `index.php`, `.htaccess`, `config.example.php`, `data/index.php`.
- [ ] **Ne pas** uploader `config.local.php` ni `data/*.json`.
- [ ] `chmod -R u+rwX beassisted-pay/data` (dossier en écriture).
- [ ] Vérifier que `https://…/health` répond (sans config → message clair).

---

## 5. Créer `config.local.php`

```bash
cp config.example.php config.local.php
```

- [ ] Bloc **Stripe** : `stripe_secret_key`, `stripe_connect_client_id`,
      `stripe_webhook_secret`.
- [ ] Bloc **PayPal** : `paypal_client_id`, `paypal_client_secret`,
      `partner_id`, `paypal_webhook_id`.
- [ ] `backend_url` = URL publique réelle.
- [ ] `admin_token` (générer : `php -r 'echo bin2hex(random_bytes(24));'`).
- [ ] `webhook_max_attempts` = 5.
- [ ] `commission_type` / `commission_value` / `commission_fixed_value` (ex. `percent_fixed` / `0.5` / `0.30` = 0,5 % + 0,30 € sur le TTC).

---

## 6. Créer les webhooks

- [ ] **Stripe** : endpoint `{backend_url}/webhook/stripe`,
      événement `checkout.session.completed`.
- [ ] **PayPal** : endpoint `{backend_url}/webhook/paypal`,
      événement `PAYMENT.CAPTURE.COMPLETED`.

---

## 7. Vérifier le backend

- [ ] `curl -s {backend_url}/health` → `{"ok":true,...}`.
- [ ] `curl -s -H "Authorization: Bearer $ADMIN_TOKEN" {backend_url}/admin/merchants` → `{"merchants":[]}`.
- [ ] Lancer le test d'intégration local (sans comptes réels) :
      `bash beassisted-pay/tests/run-integration.sh` → **40/40**.

---

## 8. Installer le module chez un marchand

- [ ] Installer `modules/fastcheckout/` (PrestaShop 8.0+).
- [ ] BO → **fastCheckout** → deux boutons « Connecter » visibles
      (aucune saisie d'URL).
- [ ] Cliquer « Connecter » (Stripe) → onboarding → badge **Actif**.
- [ ] Cliquer « Connecter » (PayPal) → onboarding → badge **Actif**.
- [ ] Badge **« Webhook enregistré »** vert.
- [ ] Optionnel : bouton **« Vérifier la connexion »** → « Tout est opérationnel ».

---

## 9. Tests en sandbox

- [ ] **Stripe** : passer une commande test en mode test
      (clés `sk_test_…` / `ca_…` + webhook de test).
- [ ] **PayPal** : passer une commande test en sandbox partenaire
      (cartes de test + compte acheteur sandbox).
- [ ] Vérifier dans `/admin/payments` que la **commission** est enregistrée.
- [ ] Vérifier que la commande PrestaShop passe bien à « paiement accepté ».

---

## 10. Passage en production

- [ ] Remplacer les clés **sandbox** par les clés **live** dans `config.local.php`.
- [ ] Re-créer les webhooks en **live** (Stripe + PayPal) avec les bons secrets.
- [ ] Vérifier à nouveau `health` + `/admin/merchants`.
- [ ] Vérifier côté marchand : « PayPal Account Optional » activé
      (pour encaisser les CB sans compte PayPal).

---

## 11. Surveillance continue

- [ ] `/admin/payments` → suivi des **commissions** perçues.
- [ ] `/health` → alerte si le backend tombe.
- [ ] Relance webhook : cron quotidien
      `POST {backend_url}/admin/retry-webhooks` (Bearer `admin_token`).
- [ ] Surveiller les litiges / chargebacks (Stripe + PayPal).

---

## 12. Fiscal (à valider avec l'expert-comptable)

- [ ] **Stripe** : Beassisted = *merchant of record* (encaisse puis reverse).
- [ ] **PayPal** : le marchand = *merchant of record* (encaisse directement,
      Beassisted prélève `platform_fees`).
- [ ] Confirmer le schéma de facturation (commission facturée au marchand).
