<?php

declare(strict_types=1);

namespace Drupal\commerce_swiss_qr\EventSubscriber;

use Drupal\commerce_payment\Entity\PaymentGatewayInterface;
use Drupal\commerce_payment\Event\FilterPaymentGatewaysEvent;
use Drupal\commerce_payment\Event\PaymentEvents;
use Drupal\commerce_swiss_qr\Plugin\Commerce\PaymentGateway\QrBillInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Offers the QR-bill only for the two currencies it exists in.
 */
final class CurrencyGatewayFilter implements EventSubscriberInterface {

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [PaymentEvents::FILTER_PAYMENT_GATEWAYS => 'filter'];
  }

  /**
   * Removes the QR-bill from orders in another currency.
   *
   * @param \Drupal\commerce_payment\Event\FilterPaymentGatewaysEvent $event
   *   The event.
   */
  public function filter(FilterPaymentGatewaysEvent $event): void {
    $currency = $event->getOrder()->getTotalPrice()?->getCurrencyCode();
    if ($currency === NULL || in_array($currency, ['CHF', 'EUR'], TRUE)) {
      return;
    }
    $event->setPaymentGateways(array_filter(
      $event->getPaymentGateways(),
      static fn (PaymentGatewayInterface $gateway): bool => !$gateway->getPlugin() instanceof QrBillInterface,
    ));
  }

}
