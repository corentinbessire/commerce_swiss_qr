<?php

declare(strict_types=1);

namespace Drupal\commerce_swiss_qr\Reference;

use Drupal\commerce_swiss_qr\Invoice\InvoiceException;
use Sprain\SwissQrBill\DataGroup\Element\CreditorInformation;
use Sprain\SwissQrBill\Reference\QrPaymentReferenceGenerator;
use Sprain\SwissQrBill\Reference\RfCreditorReferenceGenerator;
use Sprain\SwissQrBill\Validator\Exception\InvalidCreditorReferenceException;
use Sprain\SwissQrBill\Validator\Exception\InvalidQrPaymentReferenceException;

/**
 * Makes references with the generators of sprain/swiss-qr-bill.
 */
final class ReferenceGenerator implements ReferenceGeneratorInterface {

  /**
   * {@inheritdoc}
   */
  public function generate(string $iban, string $prefix, string $order_id): string {
    try {
      return $this->isQrIban($iban)
        ? QrPaymentReferenceGenerator::generate($prefix === '' ? NULL : $prefix, $order_id)
        : RfCreditorReferenceGenerator::generate($prefix . $order_id);
    }
    catch (InvalidQrPaymentReferenceException | InvalidCreditorReferenceException $exception) {
      throw new InvoiceException('The payment reference cannot be made: check its first characters in the payment gateway.', 0, $exception);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function fits(string $reference, string $iban): bool {
    return (bool) preg_match($this->isQrIban($iban) ? '/^\d{27}$/' : '/^RF\d{2}[A-Z0-9]{1,21}$/', $reference);
  }

  /**
   * Whether an account is a QR-IBAN.
   *
   * @param string $iban
   *   The account.
   *
   * @return bool
   *   FALSE for an ordinary IBAN.
   */
  private function isQrIban(string $iban): bool {
    return CreditorInformation::create($iban)->containsQrIban();
  }

}
