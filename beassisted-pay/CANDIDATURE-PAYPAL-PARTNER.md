# Candidature — Programme Partenaire PayPal (Commerce Platform)

> Dossier à utiliser pour : (1) le formulaire de contact partenaire PayPal,
> (2) l'email d'accompagnement, (3) l'appel avec l'équipe partenariats.
> Les champs entre `[crochets]` sont à compléter par Beassisted.

---

## 1. Identité de l'entreprise (à compléter)

| Champ | Valeur |
|---|---|
| Raison sociale | **Beassisted** |
| Forme juridique | `[SAS / SARL / EI / …]` |
| SIRET | `[à compléter]` |
| Code APE/NAF | `[à compléter]` |
| Adresse du siège | `[à compléter]` |
| Représentant légal | `[Nom, fonction]` |
| Email de contact | `[à compléter]` |
| Téléphone | `[à compléter]` |
| Site web | `[fullpowerexhaust.com / beassisted…]` |

---

## 2. Présentation de l'entreprise

Beassisted est un **prestataire de services de paiement** qui développe et
distribue des solutions d'encaissement pour les boutiques en ligne **PrestaShop**.
Nous fournissons à des marchands (e-commerçants) un module de paiement « clé en
main » qui leur permet d'encaisser **PayPal et carte bancaire** sans aucune
compétence technique, via un branchement en un clic.

---

## 3. Le produit / la solution

**« FPE Paiement » — plateforme de paiement multiparty pour PrestaShop.**

- Un **module PrestaShop distribué** installé chez chaque marchand (back-office
  minimal, onboarding **« Se connecter à PayPal » en un clic**, aucune clé à
  saisir côté marchand).
- Un **backend API** hébergé par Beassisted qui orchestre les paiements pour le
  compte des marchands.

Flux d'un paiement :
```
Client (PayPal ou CB) → Backend Beassisted → Ordre PayPal
    → payee.merchant_id = compte PayPal du marchand (fonds directs)
    → platform_fees = commission Beassisted
    → webhook PAYMENT.CAPTURE.COMPLETED → confirmation de la commande
```

**Points clés pour PayPal :**
- Modèle **multiparty** : le marchand (vendeur) est *merchant of record* — il
  encaisse et facture ses clients ; Beassisted prélève une commission
  (`platform_fees`).
- Le client paie **par PayPal ou par carte bancaire (CB)** sur la page hébergée
  PayPal (paiement invité), sans compte PayPal requis.
- **Devise : EUR uniquement** dans un premier temps.
- **Conformité** : pas de surcharge illégale sur les cartes (conforme DSP2),
  montants toujours identiques au total de la commande.

---

## 4. Modèle d'affaires

| Élément | Détail |
|---|---|
| Type d'activité | Plateforme / marketplace de paiement (B2B) |
| Client de Beassisted | Marchands PrestaShop (e-commerçants) |
| Rémunération Beassisted | Commission en % (`platform_fees`) sur chaque paiement |
| Bénéficiaire des fonds | Compte PayPal du marchand (paiement direct) |
| Qui facture le client final | Le marchand (merchant of record) |

---

## 5. Produit PayPal demandé

**PayPal Commerce Platform — programme « plateforme / partenaire » (multiparty).**

Fonctionnalités techniques utilisées (déjà implémentées) :
- **Onboarding vendeur** : lien d'inscription partenaire (`bizsignup/partner/entry`)
  + échange `sellerNonce` → `merchant_id` / `payer_id`.
- **Création d'ordre** : `POST /v2/checkout/orders` avec
  `purchase_units[].payee.merchant_id` (marchand) et
  `purchase_units[].payment_instruction.platform_fees[]` (commission).
- **Capture** : `POST /v2/checkout/orders/{id}/capture`.
- **Webhooks** : `PAYMENT.CAPTURE.COMPLETED` avec vérification de signature
  (`PAYPAL-TRANSMISSION-*` + certificat).

---

## 6. État d'avancement technique (argument fort)

La solution est **déjà développée et testée de bout en bout** avec un PayPal
simulé (34 assertions d'intégration : onboarding, commission, paiement direct,
capture, webhook signé, relance, idempotence).

Dès l'obtention des identifiants partenaire (`partner_id`, `client_id`,
`client_secret` + **sandbox partenaire**), Beassisted peut :
1. brancher le **sandbox** et valider le flux réel en quelques jours ;
2. basculer en production et connecter ses premiers marchands.

---

## 7. Volumes prévisionnels (à compléter)

| Indicateur | Estimation |
|---|---|
| Nombre de marchands ciblés (12 mois) | `[à compléter]` |
| Volume mensuel de transactions estimé | `[à compléter] €` |
| Panier moyen | `[à compléter] €` |
| Secteurs d'activité des marchands | `[ex. pièces détachées auto/moto — FullPowerExhaust]` |

---

## 8. Conformité & documents à préparer

Documents généralement demandés par PayPal pour l'onboarding d'un compte
business (à confirmer avec l'équipe partenariats) :

- [ ] Extrait Kbis / justificatif d'immatriculation (moins de 3 mois)
- [ ] Statuts de la société
- [ ] Pièce d'identité du représentant légal
- [ ] Justificatif de domiciliation bancaire (RIB/IBAN)
- [ ] Description du site / de la solution (ce document)
- [ ] Preuve de propriété du/des nom(s) de domaine

Points de conformité à mentionner :
- Respect **DSP2 / PSD2** (pas de surcharge carte, SCA géré par PayPal).
- **RGPD** : seules les données nécessaires au paiement transitent.
- Politique de **remboursement / litiges** gérée via PayPal.

---

## 9. Où déposer la candidature

1. **Formulaire de contact partenaire PayPal (France)** :
   `https://www.paypal.com/fr/webapps/mpp/partner-program/contact-us`
   (ou rubrique « Devenir partenaire » sur paypal.com/fr → Business).
2. Choisir le profil **« Plateforme / Marketplace »** (ou « Fournisseur de
   solution de paiement »).
3. Joindre ce dossier + les documents de l'étape 8.

Processus attendu (d'après la page officielle du programme) :
1. Envoi du formulaire avec la description de l'activité et de la solution.
2. PayPal vous recontacte pour discuter des exigences.
3. Intégration, certification éventuelle, puis obtention des identifiants
   partenaire + accès au sandbox.

---

## 10. Email d'accompagnement (modèle prêt à envoyer)

```
Objet : Candidature Programme Partenaire PayPal — Plateforme de paiement PrestaShop

Bonjour,

Nous sommes Beassisted, prestataire de solutions de paiement pour boutiques
PrestaShop. Nous souhaitons intégrer le programme « plateforme / partenaire »
de PayPal (PayPal Commerce Platform) afin de permettre à nos marchands
d'encaisser PayPal et carte bancaire, avec versement direct des fonds sur leur
compte PayPal et prélèvement d'une commission côté plateforme (platform_fees).

Notre solution est d'ores et déjà développée et testée de bout en bout
(onboarding vendeur en un clic, création/capture d'ordres, webhooks
PAYMENT.CAPTURE.COMPLETED). Il nous manque uniquement les identifiants
partenaire (partner_id, client_id, client_secret) et l'accès au sandbox
partenaire pour valider le flux réel et passer en production.

Détails dans le dossier ci-joint :
- présentation de la société et du modèle d'affaires ;
- description technique de l'intégration ;
- volumes prévisionnels ;
- documents de conformité.

Nous restons à votre disposition pour un échange téléphonique.

Cordialement,
[Nom, prénom]
Beassisted — [fonction]
[email] — [téléphone]
```

---

## 11. Prochaines étapes techniques (dès l'approbation)

1. Renseigner `beassisted-pay/config.local.php` avec les identifiants
   sandbox partenaire (`partner_id`, `paypal_client_id`, `paypal_client_secret`).
2. Tester l'onboarding réel + un paiement en **sandbox**.
3. Créer le webhook `PAYMENT.CAPTURE.COMPLETED`.
4. Basculer en production (`paypal_api_base`/`paypal_oauth_base` live) et
   connecter les premiers marchands.
