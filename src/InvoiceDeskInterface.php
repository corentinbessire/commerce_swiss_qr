<?php

declare(strict_types=1);

namespace Drupal\commerce_swiss_qr;

use Drupal\commerce_order\Entity\OrderInterface;
use Drupal\Core\Url;

/**
 * Says which orders have an invoice, and hands it out.
 */
interface InvoiceDeskInterface {

  /**
   * Whether the order is paid by QR-bill.
   *
   * @param \Drupal\commerce_order\Entity\OrderInterface $order
   *   The order.
   *
   * @return bool
   *   TRUE when its payment gateway is a QR-bill.
   */
  public function isQrBill(OrderInterface $order): bool;

  /**
   * Whether the customer may have the invoice now.
   *
   * @param \Drupal\commerce_order\Entity\OrderInterface $order
   *   The order.
   *
   * @return bool
   *   FALSE for drafts, cancelled orders, and orders still to be validated
   *   when the gateway waits for that.
   */
  public function isIssued(OrderInterface $order): bool;

  /**
   * Whether the invoice goes out when the shop validates the order.
   *
   * @param \Drupal\commerce_order\Entity\OrderInterface $order
   *   The order.
   *
   * @return bool
   *   FALSE when it went out with the order, or when the site sends it itself.
   */
  public function isSentWhenValidated(OrderInterface $order): bool;

  /**
   * How long the customer has to pay.
   *
   * @param \Drupal\commerce_order\Entity\OrderInterface $order
   *   The order.
   *
   * @return int
   *   Days. 0 when the gateway sets no term.
   */
  public function getPaymentDelay(OrderInterface $order): int;

  /**
   * The customer's download link, signed: no account is needed.
   *
   * @param \Drupal\commerce_order\Entity\OrderInterface $order
   *   A saved order.
   *
   * @return \Drupal\Core\Url
   *   The absolute URL.
   */
  public function getDownloadUrl(OrderInterface $order): Url;

  /**
   * Checks the signature of a download link.
   *
   * @param \Drupal\commerce_order\Entity\OrderInterface $order
   *   The order.
   * @param string $token
   *   The signature in the link.
   *
   * @return bool
   *   TRUE when it belongs to the order.
   */
  public function isValidToken(OrderInterface $order, string $token): bool;

  /**
   * The invoice as a file.
   *
   * @param \Drupal\commerce_order\Entity\OrderInterface $order
   *   The order.
   *
   * @return array{filename: string, content: string}
   *   The file name and the PDF.
   *
   * @throws \Drupal\commerce_swiss_qr\Invoice\InvoiceException
   *   When it cannot be produced.
   */
  public function getFile(OrderInterface $order): array;

}
