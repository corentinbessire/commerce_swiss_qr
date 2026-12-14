<?php

declare(strict_types=1);

namespace Drupal\commerce_swiss_qr\Controller;

use Drupal\commerce_order\Entity\OrderInterface;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Controller\ControllerBase;
use Drupal\commerce_swiss_qr\InvoiceDeskInterface;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serves the invoices, never stored and never cached.
 */
final class InvoiceController extends ControllerBase {

  public function __construct(
    private readonly InvoiceDeskInterface $desk,
  ) {}

  /**
   * The invoice, for the customer who holds the link.
   *
   * @param \Drupal\commerce_order\Entity\OrderInterface $commerce_order
   *   The order.
   *
   * @return \Symfony\Component\HttpFoundation\Response
   *   The PDF.
   */
  public function download(OrderInterface $commerce_order): Response {
    return $this->file($commerce_order);
  }

  /**
   * Access to the customer's link.
   *
   * @param \Drupal\commerce_order\Entity\OrderInterface $commerce_order
   *   The order.
   * @param string $token
   *   The signature.
   *
   * @return \Drupal\Core\Access\AccessResultInterface
   *   Allowed with the right signature, once the invoice is issued.
   */
  public function downloadAccess(OrderInterface $commerce_order, string $token): AccessResultInterface {
    return AccessResult::allowedIf(
      $this->desk->isValidToken($commerce_order, $token) && $this->desk->isIssued($commerce_order)
    )->setCacheMaxAge(0);
  }

  /**
   * The invoice, for the shop: also before it is issued.
   *
   * @param \Drupal\commerce_order\Entity\OrderInterface $commerce_order
   *   The order.
   *
   * @return \Symfony\Component\HttpFoundation\Response
   *   The PDF.
   */
  public function preview(OrderInterface $commerce_order): Response {
    return $this->file($commerce_order);
  }

  /**
   * Access to the shop's copy, beside the right to edit the order.
   *
   * @param \Drupal\commerce_order\Entity\OrderInterface $commerce_order
   *   The order.
   *
   * @return \Drupal\Core\Access\AccessResultInterface
   *   Allowed for orders paid by QR-bill.
   */
  public function previewAccess(OrderInterface $commerce_order): AccessResultInterface {
    return AccessResult::allowedIf($this->desk->isQrBill($commerce_order))
      ->addCacheableDependency($commerce_order);
  }

  /**
   * Builds the response.
   *
   * @param \Drupal\commerce_order\Entity\OrderInterface $order
   *   The order.
   *
   * @return \Symfony\Component\HttpFoundation\Response
   *   The PDF, shown in the browser.
   */
  private function file(OrderInterface $order): Response {
    $file = $this->desk->getFile($order);
    return new Response($file['content'], 200, [
      'Content-Type' => 'application/pdf',
      'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_INLINE, $file['filename'], 'invoice.pdf'),
      'Cache-Control' => 'private, no-store',
      'X-Robots-Tag' => 'noindex, nofollow',
    ]);
  }

}
