<?php

declare(strict_types=1);

namespace Drupal\commerce_swiss_qr\Mail;

use Drupal\commerce_order\Entity\OrderInterface;

/**
 * Sends the invoice on its own, outside the e-mails of Commerce.
 */
interface InvoiceMailInterface {

  /**
   * Sends the invoice of an order to its customer.
   *
   * @param \Drupal\commerce_order\Entity\OrderInterface $order
   *   An order whose invoice is issued.
   *
   * @return bool
   *   TRUE when the e-mail was sent.
   */
  public function send(OrderInterface $order): bool;

}
