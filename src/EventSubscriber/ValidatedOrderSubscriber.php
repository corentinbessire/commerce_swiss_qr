<?php

declare(strict_types=1);

namespace Drupal\commerce_swiss_qr\EventSubscriber;

use Drupal\commerce_order\Entity\OrderInterface;
use Drupal\commerce_swiss_qr\InvoiceDeskInterface;
use Drupal\commerce_swiss_qr\Mail\InvoiceMailInterface;
use Drupal\state_machine\Event\WorkflowTransitionEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Sends the invoice once the shop has validated the order.
 *
 * Commerce sends its receipt when the order is placed, and nothing at the
 * validation.
 */
final class ValidatedOrderSubscriber implements EventSubscriberInterface {

  public function __construct(
    private readonly InvoiceDeskInterface $desk,
    private readonly InvoiceMailInterface $mail,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return ['commerce_order.validate.post_transition' => ['send', -100]];
  }

  /**
   * Sends the invoice.
   *
   * @param \Drupal\state_machine\Event\WorkflowTransitionEvent $event
   *   The transition.
   */
  public function send(WorkflowTransitionEvent $event): void {
    $order = $event->getEntity();
    if ($order instanceof OrderInterface && $this->desk->isSentWhenValidated($order) && $order->getBalance()?->isPositive()) {
      $this->mail->send($order);
    }
  }

}
