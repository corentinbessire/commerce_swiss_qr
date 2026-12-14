<?php

declare(strict_types=1);

namespace Drupal\commerce_swiss_qr\Invoice;

use Drupal\commerce_price\Price;

/**
 * Everything the invoice prints.
 *
 * Mutable on purpose: hook_commerce_swiss_qr_invoice_alter() receives it.
 */
final class Invoice {

  /**
   * Constructs an Invoice.
   *
   * @param string $number
   *   The order number, printed on the invoice and in the payment message.
   * @param \DateTimeImmutable $date
   *   The invoice date.
   * @param string $langcode
   *   The language of the invoice.
   * @param \Drupal\commerce_swiss_qr\Invoice\Address $creditor
   *   Who is paid.
   * @param \Drupal\commerce_swiss_qr\Invoice\Address|null $debtor
   *   Who pays. NULL leaves the field blank on the payment part.
   * @param string $iban
   *   The IBAN or QR-IBAN.
   * @param string $vatNumber
   *   The creditor's VAT number. May be empty.
   * @param int $paymentDelay
   *   Days to pay.
   * @param list<\Drupal\commerce_swiss_qr\Invoice\InvoiceLine> $lines
   *   The order items.
   * @param array<string, \Drupal\commerce_price\Price> $adjustments
   *   Amounts added after the lines (tax, discount), keyed by label.
   * @param \Drupal\commerce_price\Price $total
   *   The order total.
   * @param \Drupal\commerce_price\Price $due
   *   What is left to pay.
   * @param string $reference
   *   The payment reference, which comes back with the payment: a QR reference
   *   with a QR-IBAN, a creditor reference (ISO 11649) or nothing with an
   *   IBAN.
   * @param string $subject
   *   A line under the addresses: the project, the period. May be empty.
   */
  public function __construct(
    public string $number,
    public \DateTimeImmutable $date,
    public string $langcode,
    public Address $creditor,
    public ?Address $debtor,
    public string $iban,
    public string $vatNumber,
    public int $paymentDelay,
    public array $lines,
    public array $adjustments,
    public Price $total,
    public Price $due,
    public string $reference,
    public string $subject = '',
  ) {}

}
