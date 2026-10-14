# PayPal Partner Program - Application

Beassisted

Everything below is in English. Fields between [brackets] are for you to fill
in before sending.

---

## Questions from PayPal, and our answers

**Q1. Can you please provide a deeper background on your business model?**

We are a web and e-commerce agency. We build online stores for our clients and
run them. Along the way we built our own payment solution: a plugin for
PrestaShop and WooCommerce, plus a small backend we host. Our merchants connect
PayPal in one click and can then accept PayPal and cards. We earn a commission
(platform_fees) on each payment. We are not the seller of the goods, just the
one moving the payment along.

**Q2. How do payments flow through your platform?**

Here is how a payment flows. The customer picks PayPal or card at checkout. Our
plugin calls our backend to create a PayPal order (POST /v2/checkout/orders),
with the merchant as the payee and our commission in platform_fees. The
customer is sent to PayPal's page and approves. The order is captured, the
money lands on the merchant's PayPal account, and our commission comes to us
through platform_fees. PayPal then sends us PAYMENT.CAPTURE.COMPLETED. We check
the signature and tell the store to confirm the order.

**Q3. Who is the Merchant of Record in the use-case of your platform?**

The merchant is the Merchant of Record. They sell the goods, they invoice the
customer, and they are the payee on every transaction. We are not the seller.
We just handle the payment and take our commission.

**Q4. Have you done any testing through PayPal's sandbox / developer pages?**

Not yet on PayPal's sandbox, because we do not have the partner sandbox
credentials yet. What we have done is build the whole integration and test it
end to end against a local simulation of the PayPal API: onboarding, order
creation with platform_fees, capture, webhook signature checks, retries,
idempotency. As soon as we have the credentials, we can run the real sandbox
test quickly.

**Q5. Will you accept a commission from your merchants through this integration?**

Yes. We take a commission on every payment through platform_fees: 1.5% plus a
fixed 0.25 EUR per transaction, calculated on the tax-included order total.
It is set per platform.

**Q6. Are you leveraging a 3rd-party (Dokan / WooCommerce Plugin) to host your platform?**

No. It is all our own code, the backend we host and the plugins we wrote. We do
not use Dokan or any third party marketplace plugin.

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

The integration is already built and tested end to end. What we are missing are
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
