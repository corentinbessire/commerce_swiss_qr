<?php

declare(strict_types=1);

namespace Drupal\commerce_swiss_qr\Plugin\Commerce\PaymentGateway;

use Drupal\commerce_payment\Plugin\Commerce\PaymentGateway\ManualPaymentGatewayInterface;

/**
 * A payment by bank transfer, with a Swiss QR-bill.
 */
interface QrBillInterface extends ManualPaymentGatewayInterface {

  /**
   * The invoice is issued when the order is placed.
   */
  public const FROM_PLACED = 'placed';

  /**
   * The invoice is issued when the shop has validated the order.
   */
  public const FROM_VALIDATED = 'validated';

  /**
   * The account to pay.
   *
   * @return string
   *   An IBAN or a QR-IBAN.
   */
  public function getIban(): string;

  /**
   * The VAT number to print.
   *
   * @return string
   *   The number, or an empty string.
   */
  public function getVatNumber(): string;

  /**
   * How long customers have to pay.
   *
   * @return int
   *   Days. 0 prints nothing.
   */
  public function getPaymentDelay(): int;

  /**
   * When the invoice is issued.
   *
   * @return string
   *   One of the FROM_ constants.
   */
  public function getAvailableFrom(): string;

  /**
   * What the payment references start with.
   *
   * @return string
   *   Digits with a QR-IBAN, letters and digits with an IBAN. May be empty.
   */
  public function getReferencePrefix(): string;

  /**
   * Whether the invoice is sent when the shop validates an order.
   *
   * @return bool
   *   FALSE when the site sends its own e-mail at that moment.
   */
  public function sendsWhenValidated(): bool;

}
