<?php

declare(strict_types=1);

namespace Drupal\commerce_swiss_qr\Pdf;

use Fpdf\Fpdf;
use Fpdf\Traits\MemoryImageSupport\MemImageTrait;
use Sprain\SwissQrBill\PaymentPart\Output\FpdfOutput\FpdfTrait;

/**
 * FPDF with what swiss-qr-bill needs.
 *
 * One trait draws the dashed cutting line and its vertical scissors. The other
 * prints the QR code on servers where allow_url_fopen is off.
 */
final class InvoiceDocument extends Fpdf {

  use FpdfTrait;
  use MemImageTrait;

}
