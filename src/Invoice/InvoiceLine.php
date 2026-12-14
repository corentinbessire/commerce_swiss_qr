<?php

declare(strict_types=1);

namespace Drupal\commerce_swiss_qr\Invoice;

use Drupal\commerce_price\Price;

/**
 * One line of an invoice.
 */
final class InvoiceLine {

  /**
   * Constructs an InvoiceLine.
   *
   * @param string $description
   *   What is invoiced.
   * @param string $quantity
   *   How many, with a unit when there is one: "2", "4 nights".
   * @param \Drupal\commerce_price\Price $unitPrice
   *   The price of one.
   * @param \Drupal\commerce_price\Price $total
   *   The line total.
   * @param string $detail
   *   A second, smaller line under the description. May be empty.
   */
  public function __construct(
    public string $description,
    public string $quantity,
    public Price $unitPrice,
    public Price $total,
    public string $detail = '',
  ) {}

}
