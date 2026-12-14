<?php

declare(strict_types=1);

namespace Drupal\commerce_swiss_qr\Pdf;

use Drupal\commerce_swiss_qr\Invoice\Invoice;
use Sprain\SwissQrBill\QrBill;

/**
 * Renders an invoice with its Swiss QR payment part.
 */
interface InvoicePdfInterface {

  /**
   * Renders the invoice.
   *
   * @param \Drupal\commerce_swiss_qr\Invoice\Invoice $invoice
   *   The invoice.
   *
   * @return string
   *   The PDF, A4. The payment part is left out when nothing is due.
   *
   * @throws \Drupal\commerce_swiss_qr\Invoice\InvoiceException
   *   When the payment data is not valid for a QR-bill.
   */
  public function render(Invoice $invoice): string;

  /**
   * The payment data behind the QR code.
   *
   * @param \Drupal\commerce_swiss_qr\Invoice\Invoice $invoice
   *   The invoice.
   *
   * @return \Sprain\SwissQrBill\QrBill
   *   The validated QR-bill.
   *
   * @throws \Drupal\commerce_swiss_qr\Invoice\InvoiceException
   *   When the payment data is not valid for a QR-bill.
   */
  public function qrBill(Invoice $invoice): QrBill;

  /**
   * The file name of an invoice.
   *
   * @param \Drupal\commerce_swiss_qr\Invoice\Invoice $invoice
   *   The invoice.
   *
   * @return string
   *   For instance "invoice-2027-0012.pdf".
   */
  public function filename(Invoice $invoice): string;

}
