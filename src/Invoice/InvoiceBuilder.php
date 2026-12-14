<?php

declare(strict_types=1);

namespace Drupal\commerce_swiss_qr\Invoice;

use Drupal\address\AddressInterface;
use Drupal\commerce_order\Entity\OrderInterface;
use Drupal\commerce_payment\Entity\PaymentGatewayInterface;
use Drupal\commerce_payment\PaymentStorageInterface;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\commerce_swiss_qr\Plugin\Commerce\PaymentGateway\QrBillInterface;
use Drupal\commerce_swiss_qr\Reference\ReferenceGeneratorInterface;

/**
 * Builds the invoice of an order from the order, its store and its gateway.
 */
final class InvoiceBuilder implements InvoiceBuilderInterface {

  public function __construct(
    private readonly LanguageManagerInterface $languageManager,
    private readonly ModuleHandlerInterface $moduleHandler,
    private readonly TimeInterface $time,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ReferenceGeneratorInterface $referenceGenerator,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function build(OrderInterface $order): Invoice {
    $payment_gateway = $order->get('payment_gateway')->entity;
    $gateway = $payment_gateway instanceof PaymentGatewayInterface ? $payment_gateway->getPlugin() : NULL;
    $store = $order->getStore();
    $total = $order->getTotalPrice();
    if (!$gateway instanceof QrBillInterface || !$store || !$total) {
      throw new InvoiceException('The order has no QR-bill, no store or no total.');
    }

    $lines = [];
    foreach ($order->getItems() as $item) {
      $unit_price = $item->getUnitPrice();
      $line_total = $item->getTotalPrice();
      if (!$unit_price || !$line_total) {
        continue;
      }
      $lines[] = new InvoiceLine(
        (string) $item->label(),
        rtrim(rtrim($item->getQuantity(), '0'), '.') ?: '0',
        $unit_price,
        $line_total,
      );
    }

    $adjustments = [];
    foreach ($order->collectAdjustments() as $adjustment) {
      $label = (string) $adjustment->getLabel();
      if ($adjustment->isIncluded()) {
        // Already in the total: printed for the VAT, not added.
        $percentage = $adjustment->getPercentage();
        $label = $percentage ? $label . ' ' . ((float) $percentage * 100) . '% *' : $label . ' *';
      }
      $adjustments[$label] = isset($adjustments[$label])
        ? $adjustments[$label]->add($adjustment->getAmount())
        : $adjustment->getAmount();
    }

    $profile = $order->getBillingProfile();
    $address = $profile?->hasField('address') ? $profile->get('address')->first() : NULL;
    $invoice = new Invoice(
      number: (string) ($order->getOrderNumber() ?: $order->id()),
      date: (new \DateTimeImmutable('@' . ($order->getPlacedTime() ?: $this->time->getRequestTime())))
        ->setTimezone(new \DateTimeZone($store->getTimezone() ?: date_default_timezone_get())),
      langcode: $this->languageManager->getCurrentLanguage()->getId(),
      creditor: Address::fromField($store->getAddress(), (string) $store->label(), (string) $store->getEmail()),
      debtor: $address instanceof AddressInterface ? Address::fromField($address, '', (string) $order->getEmail()) : NULL,
      iban: $gateway->getIban(),
      vatNumber: $gateway->getVatNumber(),
      paymentDelay: $gateway->getPaymentDelay(),
      lines: $lines,
      adjustments: $adjustments,
      total: $total,
      due: $order->getBalance() ?? $total,
      reference: $this->reference($order, $payment_gateway, $gateway),
    );
    $this->moduleHandler->alter('commerce_swiss_qr_invoice', $invoice, $order);
    return $invoice;
  }

  /**
   * The payment reference of an order.
   *
   * @param \Drupal\commerce_order\Entity\OrderInterface $order
   *   The order.
   * @param \Drupal\commerce_payment\Entity\PaymentGatewayInterface $payment_gateway
   *   Its payment gateway.
   * @param \Drupal\commerce_swiss_qr\Plugin\Commerce\PaymentGateway\QrBillInterface $plugin
   *   The plugin of that gateway.
   *
   * @return string
   *   The reference kept on the payment, so that an invoice printed again
   *   carries the same one. A new one when there is no payment yet, or when
   *   the account has changed between an IBAN and a QR-IBAN.
   */
  private function reference(OrderInterface $order, PaymentGatewayInterface $payment_gateway, QrBillInterface $plugin): string {
    $storage = $this->entityTypeManager->getStorage('commerce_payment');
    assert($storage instanceof PaymentStorageInterface);
    foreach ($storage->loadMultipleByOrder($order) as $payment) {
      $reference = (string) $payment->getRemoteId();
      if ($payment->getPaymentGatewayId() === $payment_gateway->id() && $this->referenceGenerator->fits($reference, $plugin->getIban())) {
        return $reference;
      }
    }
    return $this->referenceGenerator->generate($plugin->getIban(), $plugin->getReferencePrefix(), (string) $order->id());
  }

}
