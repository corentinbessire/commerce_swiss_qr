# Commerce Swiss QR

Payment by Swiss QR-bill for Drupal Commerce. Customers choose "Invoice" at
checkout, receive an invoice in PDF with the QR payment part, and pay it from
their banking app. The shop marks the payment as received.

The invoice is made by Drupal. There is no payment provider, no contract and
no fee per transaction: you need a bank account in Switzerland or
Liechtenstein.

## Features

- A payment gateway based on the manual payment of Commerce.
- An A4 invoice with the lines, the discounts, the shipping, the VAT, the
  total and the payment part, in English, French, German or Italian for the
  payment part.
- An IBAN or a QR-IBAN, in francs or euros. The gateway is not offered for
  other currencies.
- The payment reference (QR reference or ISO 11649 creditor reference) is kept
  on the payment as its remote ID: look it up when the money arrives.
- The invoice is attached to the order e-mails of Commerce, and can be
  downloaded through a signed link, without an account.
- For orders you validate by hand, the invoice leaves when you validate.

It does not read bank files or match payments by itself. The invoice number is
the order number, and the PDF is made again at each download.

The PDF uses Helvetica, which every PDF reader has, so there is no font to
install. Helvetica covers the languages of Western Europe. Other letters are
replaced by the closest ones, on the invoice and in the QR code: "Petrović" is
printed "Petrovic".

## Requirements

- Drupal 11.3 or later, PHP 8.3 or later
- [Drupal Commerce](https://www.drupal.org/project/commerce) 3: Order and
  Payment
- `sprain/swiss-qr-bill` and `fpdf/fpdf`, installed by Composer

To attach the PDF to e-mails, the site needs a mailer that sends attachments,
such as [Symfony Mailer Lite](https://www.drupal.org/project/symfony_mailer_lite).
The default mailer of Drupal drops them. The page shown after checkout has the
download link in any case, and so does the e-mail sent at the validation.

## Installation

The module is not on Drupal.org yet. Add its repository first:

```bash
composer config repositories.commerce_swiss_qr vcs https://github.com/corentinbessire/commerce_swiss_qr
composer require drupal/commerce_swiss_qr:^0.1
drush pm:install commerce_swiss_qr
```

## Configuration

1. Fill in the name and address of the store: they are the creditor on the
   QR-bill. The account must belong to that name.
2. In Commerce > Configuration > Payment > Payment gateways, add a gateway
   with the plugin "Swiss QR-bill".
3. Type the IBAN or QR-IBAN, the VAT number if you have one, and the days to
   pay.
4. Choose when the invoice is issued: with the order, or once you have
   validated it. This matters only for order types with a validation workflow.
5. If other invoices are paid into the same account, set the start of the
   payment reference. Some banks give you a customer number to use there.

When the money arrives, open the payments of the order and choose "Confirm
payment".

Keep the IBAN out of exported configuration if your repository is public: set
it in `settings.php` with a configuration override.

If you replace an IBAN by a QR-IBAN, or the reverse, invoices that are still
unpaid get a new reference when they are downloaded again. The payment keeps
the former one.

## For developers

- `hook_commerce_swiss_qr_invoice_alter()` changes the invoice before it is
  printed: subject, lines, addresses. See `commerce_swiss_qr.api.php`.
- The services are behind interfaces: `InvoiceDeskInterface` (is there an
  invoice, its link, its file), `InvoiceBuilderInterface`,
  `InvoicePdfInterface`, `ReferenceGeneratorInterface`.
- `commerce-swiss-qr-instructions.html.twig` and
  `commerce-swiss-qr-mail.html.twig` can be overridden in a theme.

To run the checks on a site that has the module in
`web/modules/contrib/commerce_swiss_qr`:

```bash
web/modules/contrib/commerce_swiss_qr/tests/ci.sh . all
```

## Licence

GPL-2.0-or-later.
