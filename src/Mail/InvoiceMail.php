<?php

declare(strict_types=1);

namespace Drupal\commerce_swiss_qr\Mail;

use Drupal\commerce\MailHandlerInterface;
use Drupal\commerce_order\Entity\OrderInterface;
use Drupal\commerce_swiss_qr\InvoiceDeskInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslationInterface;

/**
 * The invoice e-mail. hook_mail_alter() attaches the PDF.
 *
 * @see \Drupal\commerce_swiss_qr\Hook\CommerceSwissQrHooks::mailAlter()
 */
final class InvoiceMail implements InvoiceMailInterface {

  use StringTranslationTrait;

  public function __construct(
    private readonly MailHandlerInterface $mailHandler,
    private readonly InvoiceDeskInterface $desk,
    TranslationInterface $stringTranslation,
  ) {
    $this->setStringTranslation($stringTranslation);
  }

  /**
   * {@inheritdoc}
   */
  public function send(OrderInterface $order): bool {
    $to = $order->getEmail();
    if (!$to) {
      return FALSE;
    }
    $params = [
      'id' => 'swiss_qr_invoice',
      'from' => (string) $order->getStore()?->getEmailFromHeader(),
      'order' => $order,
    ];
    $customer = $order->getCustomer();
    if (!$customer->isAnonymous()) {
      $params['langcode'] = $customer->getPreferredLangcode();
    }
    $body = [
      '#theme' => 'commerce_swiss_qr_mail',
      '#order' => $order,
      '#url' => $this->desk->getDownloadUrl($order),
      '#delay' => $this->desk->getPaymentDelay($order),
    ];
    $subject = (string) $this->t('Invoice for order #@number', ['@number' => $order->getOrderNumber()], ['context' => 'QR-bill']);
    return (bool) $this->mailHandler->sendMail($to, $subject, $body, $params);
  }

}
