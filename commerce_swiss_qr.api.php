<?php

/**
 * @file
 * Hooks provided by Commerce Swiss QR.
 */

use Drupal\commerce_order\Entity\OrderInterface;
use Drupal\commerce_swiss_qr\Invoice\Invoice;

/**
 * @addtogroup hooks
 * @{
 */

/**
 * Changes an invoice before it is printed.
 *
 * @param \Drupal\commerce_swiss_qr\Invoice\Invoice $invoice
 *   The invoice.
 * @param \Drupal\commerce_order\Entity\OrderInterface $order
 *   The order it comes from.
 */
function hook_commerce_swiss_qr_invoice_alter(Invoice $invoice, OrderInterface $order): void {
  $invoice->subject = 'Your order of 12 August';
  $invoice->lines[0]->detail = 'Blue, size M';
}

/**
 * @} End of "addtogroup hooks".
 */
