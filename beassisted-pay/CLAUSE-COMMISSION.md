# Clause contractuelle — Rémunération Beassisted (commission fastCheckout)

> Modèle à intégrer au contrat de prestation / aux CGV entre **Beassisted** et
> chaque **Marchand** utilisateur de la solution « fastCheckout ».
> ⚠️ Document à faire valider par un avocat ou un expert-comptable. Les champs
> entre `[crochets]` sont à compléter.

---

## 1. Objet du service

Dans le cadre du modèle « **boutique offerte** », Beassisted conçoit, met en
ligne et maintient la boutique en ligne du Marchand, et met à sa disposition la
solution de paiement dénommée « fastCheckout », permettant l'encaissement des
paiements par carte bancaire (via Stripe Connect) et par PayPal (via PayPal
Commerce Platform).

La boutique et la solution de paiement sont fournies **sans frais de mise en
place ni abonnement**. La rémunération de Beassisted provient exclusivement de
la commission définie à l'article 2.

## 2. Commission

En contrepartie de la conception, de la mise en ligne, de l'hébergement et de la
maintenance de la boutique ainsi que de la solution de paiement, le Marchand
accepte que Beassisted perçoive une commission composée :
- d'un **pourcentage de `[1,5] %`**, et
- d'une **part fixe de `[0,25] €` par transaction**,

le tout calculé sur le **montant total TTC de chaque transaction** encaissée via
fastCheckout.

Le barème applicable est celui indiqué au Marchand lors de la souscription. Il
peut être consulté à tout moment auprès de Beassisted.

## 3. Prélèvement automatique et reversement

La commission est **prélevée automatiquement par le processeur de paiement**
(Stripe via `application_fee_amount`, PayPal via `platform_fees`) au moment de
chaque encaissement, puis reversée à Beassisted.

Le Marchand reçoit directement, sur son compte connecté Stripe et/ou son compte
PayPal, le **solde net** correspondant au montant encaissé, déduction faite :
- de la commission Beassisted (article 2),
- des éventuels frais du processeur de paiement (article 6).

Aucune action manuelle n'est requise du Marchand pour le règlement de la
commission.

## 4. Absence de surcharge du client final

La commission n'est **jamais répercutée ni ajoutée** au prix payé par
l'acheteur. Elle est exclusivement déduite des sommes encaissées par le
Marchand, conformément à la réglementation DSP2/PSD2 interdisant la surcharge
sur les paiements par carte.

## 5. Transparence et droit d'accès

Le Marchand peut consulter à tout moment le détail de chaque commission :
- dans son tableau de bord Stripe (ligne `application_fee`) et/ou PayPal
  (ligne `platform_fees`),
- ainsi que dans le relevé de commissions fourni par Beassisted.

Sur simple demande, Beassisted communique au Marchand un relevé récapitulatif
des commissions prélevées sur une période donnée.

## 6. Frais du processeur de paiement

Les frais de traitement facturés par Stripe et PayPal sont **distincts** de la
commission Beassisted. Ils sont supportés par `[le Marchand / Beassisted —
à préciser]` selon les conditions communiquées lors de la souscription.

## 7. Facturation

Beassisted émet, le cas échéant, une facture récapitulative `[mensuelle]` des
commissions prélevées, dans le respect de la réglementation TVA applicable.
Les modalités précises de facturation sont arrêtées avec l'expert-comptable.

## 8. Modification du taux de commission

Beassisted se réserve la possibilité de modifier le taux de commission sous
réserve d'un **préavis écrit de trente (30) jours**. Le Marchand est informé de
toute modification par `[email / espace client]`.

À défaut d'acceptation, le Marchand peut résilier le service sans pénalité dans
le délai de préavis.

## 9. Durée et résiliation

`[À compléter selon le contrat de prestation applicable.]`

La résiliation du service entraîne la cessation du prélèvement de la commission
à compter de la date d'effet de la résiliation. Les commissions afférentes aux
transactions antérieures restent dues.

---

## Note d'utilisation

- **Remplacer `[1,5] %` et `[0,25] €`** par le barème effectivement convenu
  (1,5 % + 0,25 € par défaut, modèle « boutique offerte »). La commission est
  calculée sur le **montant TTC total**.
- **Trancher l'article 6** : qui supporte les frais Stripe/PayPal (le plus
  courant : le Marchand).
- **Faire valider** les articles 7 (TVA/facturation) et 9 (durée) par
  l'expert-comptable, car ils dépendent du modèle fiscal retenu :
  - **Stripe** : Beassisted est *merchant of record* (encaisse puis reverse).
  - **PayPal** : le Marchand est *merchant of record* (encaisse directement,
    Beassisted prélève `platform_fees`).
