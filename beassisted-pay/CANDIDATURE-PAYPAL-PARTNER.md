# PayPal Partner Program - Application

Beassisted

Everything below is written in English. The fields between [brackets] are for
you to complete before sending.

---

## Who we are

We are Beassisted, a web and e-commerce agency. Our day-to-day job is building
online stores for our clients, and then running them.

One thing kept coming up with every client: payments. They wanted to accept
PayPal and card payments without the hassle of signing up somewhere, copying
API keys, or hiring a developer. So we built our own payment solution and we
ship it with the stores we build.

Today it is a plugin for PrestaShop and WooCommerce, connected to a small
backend that we host ourselves. We plan to release modules for other CMSs as
well, so the same solution can be offered to any merchant we work with, no
matter what their store is built on.

## How a payment actually flows

A customer reaches the checkout and chooses PayPal or card. From there:

1. Our plugin calls our backend, which creates a PayPal order through the
   Orders API. The merchant is set as the payee, and our commission goes in
   platform_fees.
2. The customer is sent to PayPal's hosted page and approves the payment. They
   can pay with their PayPal account or with a card, no PayPal account needed.
3. The order is captured. The money lands on the merchant's PayPal account, and
   our commission is settled to us through platform_fees.
4. PayPal sends us the PAYMENT.CAPTURE.COMPLETED webhook. We check the
   signature, then tell the merchant's store to confirm the order.

## Who is the Merchant of Record

The merchant. They sell the goods, they invoice the customer, and they are the
payee on every transaction. We are not the seller. We just move the payment
along and take our commission.

## Commission

Yes. We take a commission on each payment through platform_fees. It is
configured per platform, and the default is 3% (we can also do a fixed amount).

## Testing so far

Honest answer: we have not yet tested against PayPal's sandbox, because we do
not have the partner sandbox credentials yet. What we have done is build the
full integration and test it end-to-end against a local simulation of the PayPal
API: seller onboarding, order creation with platform_fees, capture, webhook
signature verification, retries, and idempotency. The moment we get the partner
credentials, we can plug in the sandbox and validate the real flow quickly.

## Third-party tools

None. The platform is entirely our own code: the backend we host, plus the
plugins we wrote. We do not use Dokan or any third-party marketplace plugin.

---

## Company details (to complete)

| Field | Value |
|---|---|
| Legal name | Beassisted |
| Legal form | [SAS / SARL / sole trader / ...] |
| Company registration no. (SIRET) | [to complete] |
| Activity code (NAF/APE) | [to complete] |
| Registered address | [to complete] |
| Legal representative | [name, title] |
| Contact email | [to complete] |
| Phone | [to complete] |
| Website | [beassisted... / fullpowerexhaust.com] |

## Projected volumes (to complete)

- Number of merchants targeted over 12 months: [to complete]
- Estimated monthly transaction volume: [to complete] EUR
- Average order value: [to complete] EUR
- Merchant sectors: [e.g. auto and moto spare parts]

## Compliance and documents

Documents we understand PayPal usually asks for (we will confirm with your
team):

- [ ] Certificate of incorporation / company registration extract (recent)
- [ ] Articles of association
- [ ] ID of the legal representative
- [ ] Bank account proof (RIB/IBAN)
- [ ] This description of our solution
- [ ] Proof of domain ownership

A few points worth stating clearly:

- We do not surcharge cards. This keeps us PSD2 / DSP2 compliant.
- SCA is handled on PayPal's side.
- We only process the data needed to complete a payment, in line with GDPR.
- Refunds and disputes go through PayPal.

---

## Where we are applying

The PayPal partner contact form for France is here:

https://www.paypal.com/fr/webapps/mpp/partner-program/contact-us

We will select the "Platform / Marketplace" profile and attach this document
plus the files above.

---

## Cover email

Subject: PayPal Partner Program application - payment solution for the stores we build

Hello,

My name is [your name], I run Beassisted. We are a web and e-commerce agency:
we build online stores for our clients. To make payments easier for them, we
built our own payment solution and we ship it with every store we deliver.

I would like to join the PayPal Platform / Partner program so the merchants we
serve can accept PayPal and cards, with the money going straight to their
PayPal account and a commission collected on our side through platform_fees.

The integration is already built and tested end-to-end. What we are missing are
the partner credentials (partner_id, client_id, client_secret) and access to
the partner sandbox, so we can validate the real flow and go live.

I have attached the full details: who we are, how payments flow, who the
merchant of record is, the volumes we expect, and the compliance documents.

Happy to hop on a call whenever works for you.

Thanks,
[your name]
Beassisted
[email] - [phone]

---

## Next steps once approved

1. Put the sandbox credentials (partner_id, paypal_client_id,
   paypal_client_secret) into beassisted-pay/config.local.php.
2. Run a real onboarding and a test payment in the sandbox.
3. Create the PAYMENT.CAPTURE.COMPLETED webhook.
4. Switch to production and onboard the first merchants.
