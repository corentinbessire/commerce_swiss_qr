<?php

declare(strict_types=1);

namespace Drupal\commerce_swiss_qr\Invoice;

/**
 * An order that cannot be invoiced with a QR-bill.
 */
final class InvoiceException extends \RuntimeException {}
