# Grille tarifaire — fastCheckout (modèle « boutique offerte »)

> Document **transparent**, remis au Marchand lors de la souscription et intégré
> au contrat. Il détaille précisément ce que le Marchand paie et ce qu'il reçoit.

---

## Le modèle en une phrase

La **boutique en ligne** et la **solution de paiement fastCheckout** (carte
bancaire + PayPal) sont fournies **gratuitement** : pas de frais de création, pas
d'abonnement, pas de coût caché.

La seule rémunération de Beassisted est une **commission par transaction**
(article 2 du contrat), prélevée automatiquement.

---

## Commission Beassisted

| Élément | Montant |
|---|---|
| Pourcentage | **0,5 %** du montant TTC |
| Part fixe | **0,30 €** par transaction |
| Base de calcul | Montant **TTC total** encaissé |

**Exemple sur 100 € TTC** : 0,5 % (0,50 €) + 0,30 € = **0,80 €** de commission.

Cette commission est **déduite automatiquement** du reversement : le Marchand
n'a aucune action à effectuer, et elle n'est **jamais ajoutée** au prix payé par
l'acheteur.

---

## Frais des processeurs de paiement (distincts)

En plus de la commission Beassisted, les **processeurs de paiement** prélèvent
leurs propres frais, directement perçus par eux (Stripe / PayPal), pas par
Beassisted :

| Méthode | Frais processeur (indicatifs) |
|---|---|
| Carte bancaire (Stripe) | ~1,4 % + 0,25 € (carte européenne) |
| Carte bancaire (PayPal) | ~2,9 % + 0,35 € |
| Solde PayPal | inférieur (varie selon le pays) |

Ces frais peuvent évoluer selon les conditions de Stripe et de PayPal.

---

## Ce que le Marchand reçoit (net) — carte bancaire via Stripe

| Montant TTC | Commission Beassisted | Frais Stripe | Coût total | **Reversé au Marchand** |
|---|---:|---:|---:|---:|
| 20 € | 0,40 € | 0,53 € | 0,93 € | **19,07 €** |
| 50 € | 0,55 € | 0,95 € | 1,50 € | **48,50 €** |
| 100 € | 0,80 € | 1,65 € | 2,45 € | **97,55 €** |
| 200 € | 1,30 € | 3,05 € | 4,35 € | **195,65 €** |
| 500 € | 2,80 € | 7,25 € | 10,05 € | **489,95 €** |

---

## Récapitulatif clair pour le Marchand

- **Vous ne payez rien** pour la création et la maintenance de la boutique.
- **Seule charge Beassisted** : 0,5 % + 0,30 € par transaction, déduite
  automatiquement.
- **Frais Stripe / PayPal** : perçus directement par eux, selon leurs tarifs.
- **Vous recevez** le montant encaissé, moins la commission et les frais
  processeur, directement sur votre compte.
- **Aucune surcharge** n'est appliquée à vos clients.

---

## Où consulter le détail

Chaque commission et chaque frais sont visibles à tout moment :
- dans votre tableau de bord **Stripe** (ligne `application_fee`) ;
- dans votre tableau de bord **PayPal** (ligne `platform_fees`) ;
- dans le relevé de commissions fourni par Beassisted sur demande.

---

> Ce document est fourni à titre informatif et fait partie intégrante du contrat
> de prestation. Les montants des frais processeur sont indicatifs et dépendent
> des conditions applicables chez Stripe et PayPal.
