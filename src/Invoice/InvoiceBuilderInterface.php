<?php

declare(strict_types=1);

namespace Drupal\commerce_swiss_qr\Invoice;

use Drupal\commerce_order\Entity\OrderInterface;

/**
 * Builds the invoice of an order paid by QR-bill.
 */
interface InvoiceBuilderInterface {

  /**
   * Builds the invoice.
   *
   * @param \Drupal\commerce_order\Entity\OrderInterface $order
   *   An order whose payment gateway is a QR-bill.
   *
   * @return \Drupal\commerce_swiss_qr\Invoice\Invoice
   *   The invoice, after hook_commerce_swiss_qr_invoice_alter().
   *
   * @throws \Drupal\commerce_swiss_qr\Invoice\InvoiceException
   *   When the order is not paid by QR-bill, or has no store or total.
   */
  public function build(OrderInterface $order): Invoice;

}
