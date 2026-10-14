# Application — PayPal Partner Program (Commerce Platform)

> Use this dossier for: (1) the PayPal partner contact form, (2) the cover
> email, (3) the call with the partnerships team.
> Fields in `[brackets]` must be completed by Beassisted.
> **All content is provided in English.**

---

## 1. Company identity (to be completed)

| Field | Value |
|---|---|
| Legal name | **Beassisted** |
| Legal form | `[SAS / SARL / sole trader / …]` |
| Company registration no. (SIRET) | `[to be completed]` |
| Activity code (NAF/APE) | `[to be completed]` |
| Registered address | `[to be completed]` |
| Legal representative | `[Name, title]` |
| Contact email | `[to be completed]` |
| Phone | `[to be completed]` |
| Website | `[beassisted… / fullpowerexhaust.com]` |

---

## 2. About the company

Beassisted is a **web & e-commerce agency** that builds and operates **online
stores for its clients**. As part of that service, Beassisted provides its own
**in-house payment solution** to those merchants, so they can accept **PayPal
and credit/debit cards** with zero technical setup — a one-click connection.

Beassisted also develops **payment modules for all major CMS platforms**
(PrestaShop, WooCommerce, and others), so the same solution can be offered to a
broad range of merchants regardless of their e-commerce stack.

---

## 3. The product / solution

**A multiparty payment platform with CMS modules (PrestaShop, WooCommerce, and more).**

- A **distributed plugin/module** installed on the merchant's CMS (minimal
  admin, one-click **"Connect with PayPal"** onboarding, no keys to enter).
- A **backend API** hosted by Beassisted that orchestrates payments on behalf
  of the merchants.

Payment flow:
```
Buyer (PayPal or card) → Beassisted backend → PayPal order
    → payee.merchant_id = merchant's PayPal account (funds go directly to the merchant)
    → platform_fees = Beassisted commission
    → PAYMENT.CAPTURE.COMPLETED webhook → order confirmation
```

**Key points for PayPal:**
- **Multiparty model**: the merchant (seller) is *merchant of record* — it
  collects funds and invoices its customers; Beassisted takes a commission
  (`platform_fees`).
- Buyers pay **by PayPal or credit/debit card** on the PayPal-hosted page
  (guest checkout, no PayPal account required).
- **Currency: EUR only** initially.
- **Compliance**: no illegal card surcharging (PSD2/DSP2 compliant), charge
  amounts always match the order total exactly.

---

## 4. Business model

| Item | Detail |
|---|---|
| Activity type | Payment platform / marketplace (B2B) |
| Beassisted's customers | E-commerce merchants (built/operated by Beassisted or third-party) |
| Beassisted revenue | Percentage commission (`platform_fees`) on each payment |
| Funds recipient | Merchant's PayPal account (direct payment) |
| Who invoices the end buyer | The merchant (merchant of record) |

---

## 5. PayPal product requested

**PayPal Commerce Platform — "Platform / Partner" program (multiparty).**

Technical capabilities already implemented:
- **Seller onboarding**: partner sign-up link (`bizsignup/partner/entry`) +
  `sellerNonce` exchange → `merchant_id` / `payer_id`.
- **Order creation**: `POST /v2/checkout/orders` with
  `purchase_units[].payee.merchant_id` (merchant) and
  `purchase_units[].payment_instruction.platform_fees[]` (commission).
- **Capture**: `POST /v2/checkout/orders/{id}/capture`.
- **Webhooks**: `PAYMENT.CAPTURE.COMPLETED` with signature verification
  (`PAYPAL-TRANSMISSION-*` + certificate).

---

## 6. Technical readiness (key selling point)

The solution is **already built and tested end-to-end** against a simulated
PayPal environment (34 integration assertions: onboarding, commission, direct
payout, capture, signed webhook, retry, idempotency).

Once the partner credentials are provided (`partner_id`, `client_id`,
`client_secret` + **partner sandbox**), Beassisted can:
1. connect the **sandbox** and validate the real flow within a few days;
2. go live and onboard its first merchants.

---

## 7. Projected volumes (to be completed)

| Indicator | Estimate |
|---|---|
| Target number of merchants (12 months) | `[to be completed]` |
| Estimated monthly transaction volume | `[to be completed] €` |
| Average order value | `[to be completed] €` |
| Merchant sectors | `[e.g. auto/moto spare parts — FullPowerExhaust]` |

---

## 8. Compliance & documents to prepare

Documents commonly requested by PayPal for business onboarding (confirm with the
partnerships team):

- [ ] Company registration extract / certificate of incorporation (recent)
- [ ] Articles of association
- [ ] ID of the legal representative
- [ ] Bank account proof (RIB/IBAN)
- [ ] Description of the website/solution (this document)
- [ ] Proof of domain name ownership

Compliance points to mention:
- **PSD2 / DSP2** compliant (no card surcharge, SCA handled by PayPal).
- **GDPR**: only payment-necessary data is processed.
- **Refund / dispute** policy handled through PayPal.

---

## 9. Where to apply

1. **PayPal partner contact form (France)**:
   `https://www.paypal.com/fr/webapps/mpp/partner-program/contact-us`
   (or "Become a partner" on paypal.com → Business).
2. Select the **"Platform / Marketplace"** profile (or "Payment solution
   provider").
3. Attach this dossier + the documents from section 8.

Expected process (per the official program page):
1. Submit the form describing the business and the solution.
2. PayPal contacts you to discuss requirements.
3. Integration, possible certification, then partner credentials + sandbox access.

---

## 10. Cover email (ready-to-send template)

```
Subject: PayPal Partner Program application — E-commerce payment platform (PrestaShop, WooCommerce)

Hello,

We are Beassisted, a web & e-commerce agency that builds online stores for our
clients and provides them our own payment solution. We would like to join the
PayPal "Platform / Partner" program (PayPal Commerce Platform) so that the
merchants we serve can accept PayPal and credit/debit cards, with funds paid
directly into their PayPal account and a platform commission collected on our
side (platform_fees).

Our solution is already developed and tested end-to-end (one-click seller
onboarding, order creation/capture, PAYMENT.CAPTURE.COMPLETED webhooks). We
only need the partner credentials (partner_id, client_id, client_secret) and
access to the partner sandbox to validate the real flow and go live.

Please find the full application dossier attached:
- company presentation and business model;
- technical description of the integration;
- projected volumes;
- compliance documents.

We remain available for a call at your convenience.

Best regards,
[First and last name]
Beassisted — [title]
[email] — [phone]
```

---

## 11. Next technical steps (once approved)

1. Fill `beassisted-pay/config.local.php` with the partner sandbox credentials
   (`partner_id`, `paypal_client_id`, `paypal_client_secret`).
2. Test the real onboarding + a payment in **sandbox**.
3. Create the `PAYMENT.CAPTURE.COMPLETED` webhook.
4. Switch to production (`paypal_api_base`/`paypal_oauth_base` live) and onboard
   the first merchants.
