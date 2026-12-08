# POS payment gateway structure

The POS tender is enabled only when its checkbox is saved in POS settings and
its matching `external_services` row is active with `module_status.pos=true`.
The external-services row holds provider credentials; it does not create a POS
tile by itself. UPI and Razorpay share the Razorpay integration.
POS settings lists all 16 supported gateway checkboxes and shows whether each
external service is active for POS, inactive, missing, or has its POS module
disabled. A selected but unavailable gateway remains hidden from POS checkout.

| POS gateway | Customer action | Server confirmation before sale |
| --- | --- | --- |
| PayPal | Hosted checkout URL / QR | Capture and read Orders v2 capture |
| Stripe | Hosted checkout URL / QR | Read Checkout Session and payment status |
| Razorpay / UPI | Razorpay checkout | Signed response and provider payment read |
| Paystack | Hosted checkout URL / QR | Verify Transaction API |
| Mollie | Hosted checkout URL / QR | Retrieve Payment API |
| Xendit | Hosted Payment Session URL / QR | Retrieve Payment Session |
| bKash | Hosted checkout URL / QR | Execute and query tokenized payment |
| sslcommerz | Hosted checkout URL / QR | Merchant transaction validation API |
| M-Pesa | STK phone approval | Confirmed, cart-bound M-Pesa attempt |
| Pesapal | Hosted checkout URL / QR | GetTransactionStatus API |
| Moneipoint | Terminal push | Merchant-reference transaction lookup |
| MTN MoMo | Phone approval | Collection request-to-pay status API |
| PayHere | Hosted checkout URL / QR | Signed IPN bound to expected amount |
| Moyasar | Hosted invoice URL / QR | Retrieve Invoice API |
| OPay | Hosted checkout URL / QR | Signed webhook or provider status lookup |
| Paymob Oman | Hosted checkout URL / QR | HMAC-verified callback bound to amount |

The shared POS path creates a durable `pos_payment_attempts` row before a
provider request. The status endpoint is authenticated and checks provider
amount and currency. The final sale transaction locks and consumes a verified
attempt, and compares its user, customer, warehouse, amount, currency, and
canonical checkout fingerprint. A browser return or webhook notification alone
does not mark a new hosted-provider attempt as paid.

The new shared checkout currently initiates one provider payment row per POS
sale. Cash plus gateway and two-gateway split tenders require a separate
multi-attempt checkout flow; the server rejects those combinations before
charging a provider. QR display applies when the provider returns a hosted
checkout URL. Phone and terminal pushes show a waiting prompt instead.

Provider setup still needs real merchant credentials, supported currencies,
public HTTPS callbacks where applicable, and a sandbox or merchant certification
transaction. A timeout during initiation is deliberately retained as uncertain:
reconcile in the gateway dashboard before starting another attempt.
Moniepoint uses its client-credential terminal API and treats API amounts as
NGN minor units; confirm that convention against the assigned merchant terminal
during certification. bKash tokenized checkout also requires an end-to-end
merchant sandbox transaction before it can be claimed operational.

Provider API references: [PayPal Orders](https://developer.paypal.com/api/rest/integration/orders-api),
[Paystack payments](https://paystack.com/docs/payments/accept-payments/),
[Mollie payments](https://docs.mollie.com/reference/create-payment),
[Xendit Payment Sessions](https://docs.xendit.co/apidocs/create-session),
[Pesapal API 3.0](https://developer.pesapal.com/how-to-integrate/e-commerce/api-30-json/submitorderrequest),
[Moniepoint POS API](https://docs.pos.moniepoint.com/), and
[sslcommerz hosted checkout](https://sandbox-gw.sslcommerz.com/docs).
