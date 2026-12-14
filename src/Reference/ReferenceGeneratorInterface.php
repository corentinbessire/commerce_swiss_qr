<?php

declare(strict_types=1);

namespace Drupal\commerce_swiss_qr\Reference;

/**
 * Makes the references that link a payment to its invoice.
 */
interface ReferenceGeneratorInterface {

  /**
   * Makes the reference of an order.
   *
   * @param string $iban
   *   The account to pay. A QR-IBAN gets a QR reference (27 digits), an IBAN a
   *   creditor reference (ISO 11649).
   * @param string $prefix
   *   What the reference starts with. May be empty.
   * @param string $order_id
   *   The order ID: known before the order has a number, and never reused.
   *
   * @return string
   *   The reference, without spaces.
   *
   * @throws \Drupal\commerce_swiss_qr\Invoice\InvoiceException
   *   When the prefix does not suit the account.
   */
  public function generate(string $iban, string $prefix, string $order_id): string;

  /**
   * Whether a reference is of the kind an account requires.
   *
   * @param string $reference
   *   The reference.
   * @param string $iban
   *   The account.
   *
   * @return bool
   *   TRUE when both go together on a QR-bill.
   */
  public function fits(string $reference, string $iban): bool;

}
