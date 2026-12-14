<?php

declare(strict_types=1);

namespace Drupal\commerce_swiss_qr\Hook;

use Drupal\commerce_order\Entity\OrderInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\Core\Url;
use Drupal\Core\Utility\Error;
use Drupal\commerce_swiss_qr\Invoice\InvoiceException;
use Drupal\commerce_swiss_qr\InvoiceDeskInterface;

/**
 * Puts the invoice where customers and the shop look for it.
 */
final class CommerceSwissQrHooks {

  use StringTranslationTrait;

  public function __construct(
    private readonly InvoiceDeskInterface $desk,
    private readonly LoggerChannelFactoryInterface $loggerFactory,
    TranslationInterface $stringTranslation,
  ) {
    $this->setStringTranslation($stringTranslation);
  }

  /**
   * Implements hook_theme().
   */
  #[Hook('theme')]
  public function theme(): array {
    return [
      'commerce_swiss_qr_instructions' => [
        'variables' => [
          'instructions' => [],
          'available' => FALSE,
          'url' => NULL,
          'delay' => 0,
        ],
      ],
      'commerce_swiss_qr_mail' => [
        'variables' => [
          'order' => NULL,
          'url' => NULL,
          'delay' => 0,
        ],
      ],
    ];
  }

  /**
   * Implements hook_entity_operation().
   */
  #[Hook('entity_operation')]
  public function entityOperation(EntityInterface $entity, CacheableMetadata $cacheability): array {
    if (!$entity instanceof OrderInterface || !$this->desk->isQrBill($entity)) {
      return [];
    }
    $access = $entity->access('update', NULL, TRUE);
    $cacheability->addCacheableDependency($access);
    if (!$access->isAllowed()) {
      return [];
    }
    return [
      'commerce_swiss_qr' => [
        'title' => $this->t('Invoice (PDF)', [], ['context' => 'QR-bill']),
        'url' => Url::fromRoute('commerce_swiss_qr.admin_download', ['commerce_order' => $entity->id()]),
        'weight' => 30,
      ],
    ];
  }

  /**
   * Implements hook_mail_alter().
   *
   * Attaches the invoice to the order e-mails of Commerce, once it is
   * issued. Core's mail backend drops attachments: keep a link in the text.
   */
  #[Hook('mail_alter')]
  public function mailAlter(array &$message): void {
    $order = $message['params']['order'] ?? NULL;
    if (($message['module'] ?? '') !== 'commerce' || !$order instanceof OrderInterface || !$this->desk->isIssued($order)) {
      return;
    }
    try {
      $file = $this->desk->getFile($order);
      $message['params']['attachments'][] = [
        'filename' => $file['filename'],
        'filecontent' => $file['content'],
        'filemime' => 'application/pdf',
      ];
    }
    catch (InvoiceException $exception) {
      Error::logException($this->loggerFactory->get('commerce_swiss_qr'), $exception);
    }
  }

}
