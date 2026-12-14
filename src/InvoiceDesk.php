<?php

declare(strict_types=1);

namespace Drupal\commerce_swiss_qr;

use Drupal\commerce_order\Entity\OrderInterface;
use Drupal\commerce_payment\Entity\PaymentGatewayInterface;
use Drupal\Component\Utility\Crypt;
use Drupal\Core\PrivateKey;
use Drupal\Core\Site\Settings;
use Drupal\Core\Url;
use Drupal\commerce_swiss_qr\Invoice\InvoiceBuilderInterface;
use Drupal\commerce_swiss_qr\Pdf\InvoicePdfInterface;
use Drupal\commerce_swiss_qr\Plugin\Commerce\PaymentGateway\QrBillInterface;

/**
 * Hands out the invoices of orders paid by QR-bill.
 */
final class InvoiceDesk implements InvoiceDeskInterface {

  public function __construct(
    private readonly PrivateKey $privateKey,
    private readonly InvoiceBuilderInterface $invoiceBuilder,
    private readonly InvoicePdfInterface $invoicePdf,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function isQrBill(OrderInterface $order): bool {
    return $this->gateway($order) !== NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function isIssued(OrderInterface $order): bool {
    $gateway = $this->gateway($order);
    $state = $order->getState();
    if (!$gateway || in_array($state->getId(), ['draft', 'canceled'], TRUE)) {
      return FALSE;
    }
    if ($gateway->getAvailableFrom() === QrBillInterface::FROM_PLACED) {
      return TRUE;
    }
    // "Validate" is the transition of Commerce's own validation workflows:
    // while it is still possible, the shop has not decided.
    return !isset($state->getWorkflow()->getPossibleTransitions($state->getId())['validate']);
  }

  /**
   * {@inheritdoc}
   */
  public function isSentWhenValidated(OrderInterface $order): bool {
    $gateway = $this->gateway($order);
    return $gateway !== NULL
      && $gateway->sendsWhenValidated()
      && $gateway->getAvailableFrom() === QrBillInterface::FROM_VALIDATED
      && $this->isIssued($order);
  }

  /**
   * {@inheritdoc}
   */
  public function getPaymentDelay(OrderInterface $order): int {
    return $this->gateway($order)?->getPaymentDelay() ?? 0;
  }

  /**
   * {@inheritdoc}
   */
  public function getDownloadUrl(OrderInterface $order): Url {
    return Url::fromRoute('commerce_swiss_qr.download', [
      'commerce_order' => $order->id(),
      'token' => $this->token($order),
    ], ['absolute' => TRUE]);
  }

  /**
   * {@inheritdoc}
   */
  public function isValidToken(OrderInterface $order, string $token): bool {
    return hash_equals($this->token($order), $token);
  }

  /**
   * {@inheritdoc}
   */
  public function getFile(OrderInterface $order): array {
    $invoice = $this->invoiceBuilder->build($order);
    return [
      'filename' => $this->invoicePdf->filename($invoice),
      'content' => $this->invoicePdf->render($invoice),
    ];
  }

  /**
   * The order's QR-bill gateway.
   *
   * @param \Drupal\commerce_order\Entity\OrderInterface $order
   *   The order.
   *
   * @return \Drupal\commerce_swiss_qr\Plugin\Commerce\PaymentGateway\QrBillInterface|null
   *   The plugin, or NULL when the order is paid another way.
   */
  private function gateway(OrderInterface $order): ?QrBillInterface {
    $gateway = $order->get('payment_gateway')->entity;
    $plugin = $gateway instanceof PaymentGatewayInterface ? $gateway->getPlugin() : NULL;
    return $plugin instanceof QrBillInterface ? $plugin : NULL;
  }

  /**
   * Signs an order.
   *
   * @param \Drupal\commerce_order\Entity\OrderInterface $order
   *   The order.
   *
   * @return string
   *   The signature.
   */
  private function token(OrderInterface $order): string {
    return Crypt::hmacBase64(
      'commerce_swiss_qr:' . $order->id() . ':' . $order->uuid(),
      $this->privateKey->get() . Settings::getHashSalt(),
    );
  }

}
