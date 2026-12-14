<?php

declare(strict_types=1);

namespace Drupal\commerce_swiss_qr\Pdf;

use CommerceGuys\Intl\Formatter\CurrencyFormatterInterface;
use Drupal\commerce_price\Price;
use Drupal\Component\Transliteration\TransliterationInterface;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\commerce_swiss_qr\Invoice\Address;
use Drupal\commerce_swiss_qr\Invoice\Invoice;
use Drupal\commerce_swiss_qr\Invoice\InvoiceException;
use Sprain\SwissQrBill\DataGroup\Element\AdditionalInformation;
use Sprain\SwissQrBill\DataGroup\Element\CreditorInformation;
use Sprain\SwissQrBill\DataGroup\Element\PaymentAmountInformation;
use Sprain\SwissQrBill\DataGroup\Element\PaymentReference;
use Sprain\SwissQrBill\DataGroup\Element\StructuredAddress;
use Sprain\SwissQrBill\PaymentPart\Output\DisplayOptions;
use Sprain\SwissQrBill\PaymentPart\Output\FpdfOutput\FpdfOutput;
use Sprain\SwissQrBill\QrBill;
use Sprain\SwissQrBill\QrCode\QrCode;

/**
 * Draws the invoice with FPDF. Units are millimetres.
 *
 * The text is set in Helvetica, which the style guide of the QR-bill allows and
 * every PDF reader has: no font to install. It covers the Windows-1252
 * characters only, see ::printable().
 */
final class InvoicePdf implements InvoicePdfInterface {

  use StringTranslationTrait;

  /**
   * Where the payment part starts: the bottom 105 mm of an A4 page.
   */
  private const PAYMENT_PART_TOP = 192.0;

  private const FONT = 'Helvetica';
  private const LEFT = 20.0;
  private const RIGHT = 190.0;
  private const INK = [26, 26, 26];
  private const MUTED = [89, 89, 89];
  private const RULE = [200, 200, 200];

  /**
   * The languages the payment part exists in.
   */
  private const LANGUAGES = ['de', 'fr', 'it', 'en'];

  public function __construct(
    private readonly CurrencyFormatterInterface $currencyFormatter,
    private readonly DateFormatterInterface $dateFormatter,
    private readonly TransliterationInterface $transliteration,
    TranslationInterface $stringTranslation,
  ) {
    $this->setStringTranslation($stringTranslation);
  }

  /**
   * {@inheritdoc}
   */
  public function filename(Invoice $invoice): string {
    $number = trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '-', $invoice->number), '-');
    return $this->label('invoice') . '-' . $number . '.pdf';
  }

  /**
   * {@inheritdoc}
   */
  public function render(Invoice $invoice): string {
    $qrBill = $invoice->due->isPositive() ? $this->qrBill($invoice) : NULL;
    $pdf = new InvoiceDocument('P', 'mm', 'A4');
    $pdf->SetMargins(self::LEFT, 20, 20);
    $pdf->SetAutoPageBreak(FALSE);
    $pdf->SetTitle($this->label('Invoice') . ' ' . $invoice->number, TRUE);
    $pdf->SetAuthor($invoice->creditor->name, TRUE);
    $pdf->AddPage();

    $this->header($pdf, $invoice);
    $this->debtor($pdf, $invoice);
    $this->lines($pdf, $invoice);

    if ($qrBill) {
      if ($pdf->GetY() > self::PAYMENT_PART_TOP - 6) {
        $pdf->AddPage();
      }
      $language = in_array($invoice->langcode, self::LANGUAGES, TRUE) ? $invoice->langcode : 'en';
      $output = new FpdfOutput($qrBill, $language, $pdf);
      $output->setDisplayOptions((new DisplayOptions())->setDisplayScissors(TRUE));
      $output->getPaymentPart();
    }
    return (string) $pdf->Output('S');
  }

  /**
   * {@inheritdoc}
   */
  public function qrBill(Invoice $invoice): QrBill {
    $creditor = $invoice->creditor;
    $account = CreditorInformation::create(strtoupper((string) preg_replace('/\s+/', '', $invoice->iban)));
    $qrBill = QrBill::create();
    $qrBill->setCreditor($this->structuredAddress($creditor));
    $qrBill->setCreditorInformation($account);
    $qrBill->setPaymentAmountInformation(PaymentAmountInformation::create(
      $invoice->due->getCurrencyCode(),
      round((float) $invoice->due->getNumber(), 2),
    ));
    $qrBill->setPaymentReference($this->reference($invoice, $account));
    $qrBill->setAdditionalInformation(AdditionalInformation::create(
      $this->scannable($this->label('Invoice') . ' ' . $invoice->number),
    ));
    if ($invoice->debtor) {
      // Too long for the standard: left blank for the payer to fill in.
      $debtor = $this->structuredAddress($invoice->debtor);
      if ($debtor->isValid()) {
        $qrBill->setUltimateDebtor($debtor);
      }
    }
    if (!$qrBill->isValid()) {
      $messages = [];
      foreach ($qrBill->getViolations() as $violation) {
        $messages[] = $violation->getPropertyPath() . ': ' . $violation->getMessage();
      }
      throw new InvoiceException('Invalid QR-bill data: ' . implode('; ', $messages));
    }
    return $qrBill;
  }

  /**
   * The reference of the payment part, with the type its account requires.
   *
   * @param \Drupal\commerce_swiss_qr\Invoice\Invoice $invoice
   *   The invoice.
   * @param \Sprain\SwissQrBill\DataGroup\Element\CreditorInformation $account
   *   The creditor's account.
   *
   * @return \Sprain\SwissQrBill\DataGroup\Element\PaymentReference
   *   The payment reference.
   */
  private function reference(Invoice $invoice, CreditorInformation $account): PaymentReference {
    if ($account->containsQrIban()) {
      return PaymentReference::create(PaymentReference::TYPE_QR, $invoice->reference);
    }
    return $invoice->reference === ''
      ? PaymentReference::create(PaymentReference::TYPE_NON)
      : PaymentReference::create(PaymentReference::TYPE_SCOR, $invoice->reference);
  }

  /**
   * Converts an address to the QR-bill's structured form.
   *
   * The QR code must say what is printed beside it: both get the same text.
   *
   * @param \Drupal\commerce_swiss_qr\Invoice\Address $address
   *   The address.
   *
   * @return \Sprain\SwissQrBill\DataGroup\Element\StructuredAddress
   *   The structured address, not validated.
   */
  private function structuredAddress(Address $address): StructuredAddress {
    return StructuredAddress::createWithStreet(
      $this->scannable($address->name),
      $this->scannable($address->street) ?: NULL,
      NULL,
      $address->postalCode,
      $this->scannable($address->city),
      $address->country,
    );
  }

  /**
   * The creditor on the left; title, number and date on the right.
   *
   * @param \Drupal\commerce_swiss_qr\Pdf\InvoiceDocument $pdf
   *   The document.
   * @param \Drupal\commerce_swiss_qr\Invoice\Invoice $invoice
   *   The invoice.
   */
  private function header(InvoiceDocument $pdf, Invoice $invoice): void {
    $this->text($pdf, self::LEFT, 20, 100, $invoice->creditor->name, 14, 'B');
    $y = 27.5;
    $lines = $invoice->creditor->lines();
    if ($invoice->vatNumber !== '') {
      $lines[] = $invoice->vatNumber;
    }
    foreach ($lines as $line) {
      $this->text($pdf, self::LEFT, $y, 100, $line, 9, '', self::MUTED);
      $y += 4.4;
    }
    $this->text($pdf, 120, 20, 70, $this->label('Invoice'), 14, 'B', self::INK, 'R');
    $this->text($pdf, 120, 27.5, 70, $this->label('No.') . ' ' . $invoice->number, 9, '', self::MUTED, 'R');
    $this->text($pdf, 120, 31.9, 70, $this->date($invoice->date, $invoice->langcode), 9, '', self::MUTED, 'R');
    $pdf->SetY(max($y, 40) + 8);
  }

  /**
   * The customer and the subject line.
   *
   * @param \Drupal\commerce_swiss_qr\Pdf\InvoiceDocument $pdf
   *   The document.
   * @param \Drupal\commerce_swiss_qr\Invoice\Invoice $invoice
   *   The invoice.
   */
  private function debtor(InvoiceDocument $pdf, Invoice $invoice): void {
    $y = $pdf->GetY();
    if ($invoice->debtor) {
      $this->text($pdf, self::LEFT, $y, 120, $invoice->debtor->name, 10, 'B');
      $y += 5;
      foreach ($invoice->debtor->lines() as $line) {
        $this->text($pdf, self::LEFT, $y, 120, $line, 9, '', self::MUTED);
        $y += 4.4;
      }
    }
    if ($invoice->subject !== '') {
      $y += 6;
      $this->text($pdf, self::LEFT, $y, 170, $invoice->subject, 11, 'B');
      $y += 6;
    }
    $pdf->SetY($y + 5);
  }

  /**
   * The lines, the adjustments, the total and the terms.
   *
   * @param \Drupal\commerce_swiss_qr\Pdf\InvoiceDocument $pdf
   *   The document.
   * @param \Drupal\commerce_swiss_qr\Invoice\Invoice $invoice
   *   The invoice.
   */
  private function lines(InvoiceDocument $pdf, Invoice $invoice): void {
    $y = $this->linesHeader($pdf, $pdf->GetY());
    foreach ($invoice->lines as $line) {
      $height = $line->detail === '' ? 7.0 : 11.0;
      if ($y + $height > 280) {
        $pdf->AddPage();
        $y = $this->linesHeader($pdf, 20);
      }
      $this->text($pdf, self::LEFT, $y, 76, $line->description, 9);
      if ($line->detail !== '') {
        $this->text($pdf, self::LEFT, $y + 4.2, 76, $line->detail, 8, '', self::MUTED);
      }
      $this->text($pdf, 96, $y, 36, $line->quantity, 9, '', self::INK, 'R');
      $this->text($pdf, 132, $y, 28, $this->price($line->unitPrice), 9, '', self::INK, 'R');
      $this->text($pdf, 160, $y, 30, $this->price($line->total), 9, '', self::INK, 'R');
      $y += $height;
      $this->rule($pdf, $y - 1.2, 0.15, self::RULE);
      $y += 0.8;
    }

    // Keep the total block together.
    $block = 24 + 5.5 * count($invoice->adjustments);
    if ($y + $block > 285) {
      $pdf->AddPage();
      $y = 20.0;
    }
    $y += 1;
    $note = FALSE;
    foreach ($invoice->adjustments as $label => $amount) {
      $note = $note || str_ends_with($label, '*');
      $this->text($pdf, 90, $y, 70, $label, 9, '', self::MUTED, 'R');
      $this->text($pdf, 160, $y, 30, $this->price($amount), 9, '', self::MUTED, 'R');
      $y += 5.5;
    }
    $this->text($pdf, 90, $y, 70, $this->label('Total'), 11, 'B', self::INK, 'R');
    $this->text($pdf, 160, $y, 30, $this->price($invoice->total), 11, 'B', self::INK, 'R');
    $y += 6.5;
    if (!$invoice->due->equals($invoice->total)) {
      $this->text($pdf, 90, $y, 70, $this->label('Left to pay'), 9, 'B', self::INK, 'R');
      $this->text($pdf, 160, $y, 30, $this->price($invoice->due), 9, 'B', self::INK, 'R');
      $y += 6;
    }
    $terms = [];
    if ($note) {
      $terms[] = $this->label('* Included in the total.');
    }
    if (!$invoice->due->isPositive()) {
      $terms[] = $this->label('Paid, thank you.');
    }
    elseif ($invoice->paymentDelay > 0) {
      $terms[] = (string) $this->formatPlural(
        $invoice->paymentDelay,
        'Payable within one day.',
        'Payable within @count days.',
        [],
        ['context' => 'QR-bill'],
      );
    }
    if ($terms) {
      $this->text($pdf, self::LEFT, $y, 170, implode(' ', $terms), 8, '', self::MUTED);
      $y += 5;
    }
    $pdf->SetY($y);
  }

  /**
   * The header row of the lines table.
   *
   * @param \Drupal\commerce_swiss_qr\Pdf\InvoiceDocument $pdf
   *   The document.
   * @param float $y
   *   Where to draw it.
   *
   * @return float
   *   Where the first line goes.
   */
  private function linesHeader(InvoiceDocument $pdf, float $y): float {
    $this->text($pdf, self::LEFT, $y, 76, $this->label('Description'), 8, 'B');
    $this->text($pdf, 96, $y, 36, $this->label('Quantity'), 8, 'B', self::INK, 'R');
    $this->text($pdf, 132, $y, 28, $this->label('Unit price'), 8, 'B', self::INK, 'R');
    $this->text($pdf, 160, $y, 30, $this->label('Amount'), 8, 'B', self::INK, 'R');
    $this->rule($pdf, $y + 5.5, 0.35, self::INK);
    return $y + 7.5;
  }

  /**
   * Prints one line of text.
   *
   * @param \Drupal\commerce_swiss_qr\Pdf\InvoiceDocument $pdf
   *   The document.
   * @param float $x
   *   Left edge.
   * @param float $y
   *   Top edge.
   * @param float $width
   *   Width. Longer text is cut with an ellipsis.
   * @param string $text
   *   The text.
   * @param float $size
   *   Size in points.
   * @param string $style
   *   '' or 'B'.
   * @param array{int, int, int} $colour
   *   RGB colour.
   * @param string $align
   *   'L' or 'R'.
   */
  private function text(InvoiceDocument $pdf, float $x, float $y, float $width, string $text, float $size, string $style = '', array $colour = self::INK, string $align = 'L'): void {
    $pdf->SetFont(self::FONT, $style, $size);
    $pdf->SetTextColor(...$colour);
    // One byte per character from here on.
    $text = $this->encode($this->printable($text));
    $ellipsis = $this->encode('…');
    if ($pdf->GetStringWidth($text) > $width - 2) {
      while (strlen($text) > 1 && $pdf->GetStringWidth($text . $ellipsis) > $width - 2) {
        $text = substr($text, 0, -1);
      }
      $text = rtrim($text) . $ellipsis;
    }
    $pdf->SetXY($x, $y);
    $pdf->Cell($width, $size * 0.45, $text, 0, 0, $align);
  }

  /**
   * Replaces the characters Helvetica does not have by the closest ones.
   *
   * French, German and Italian are kept as they are. "Petrović" becomes
   * "Petrovic", where FPDF would print "Petrovi?".
   *
   * @param string $text
   *   The text.
   *
   * @return string
   *   The text in UTF-8, with Windows-1252 characters only.
   */
  private function printable(string $text): string {
    $text = \Normalizer::normalize($text) ?: $text;
    // The narrow spaces and the minus sign of formatted amounts.
    $text = strtr($text, ["\u{202F}" => "\u{A0}", "\u{2009}" => "\u{A0}", "\u{2212}" => '-']);
    return (string) preg_replace_callback(
      '/[^\x00-\x7F]/u',
      fn (array $match): string => mb_convert_encoding($this->encode($match[0]), 'UTF-8', 'Windows-1252') === $match[0]
        ? $match[0]
        : $this->transliteration->transliterate($match[0]),
      $text,
    );
  }

  /**
   * Also replaces the characters the QR-bill standard does not allow.
   *
   * The library drops them from the QR code, but prints them. With this,
   * "l’Œuvre" is "l'Œuvre" in both places.
   *
   * @param string $text
   *   The text.
   *
   * @return string
   *   The text for the payment part, in UTF-8.
   */
  private function scannable(string $text): string {
    return (string) preg_replace_callback(
      '/[^' . QrCode::SUPPORTED_CHARACTERS . ']/u',
      fn (array $match): string => $this->transliteration->transliterate($match[0]),
      $this->printable($text),
    );
  }

  /**
   * Encodes a text the way FPDF expects it.
   *
   * @param string $text
   *   The text in UTF-8.
   *
   * @return string
   *   The text in Windows-1252.
   */
  private function encode(string $text): string {
    return (string) mb_convert_encoding($text, 'Windows-1252', 'UTF-8');
  }

  /**
   * Draws a horizontal rule across the text width.
   *
   * @param \Drupal\commerce_swiss_qr\Pdf\InvoiceDocument $pdf
   *   The document.
   * @param float $y
   *   Where.
   * @param float $weight
   *   Line weight.
   * @param array{int, int, int} $colour
   *   RGB colour.
   */
  private function rule(InvoiceDocument $pdf, float $y, float $weight, array $colour): void {
    $pdf->SetLineWidth($weight);
    $pdf->SetDrawColor(...$colour);
    $pdf->Line(self::LEFT, $y, self::RIGHT, $y);
  }

  /**
   * Formats an amount.
   *
   * @param \Drupal\commerce_price\Price $price
   *   The amount.
   *
   * @return string
   *   For instance "CHF 1’234.50".
   */
  private function price(Price $price): string {
    return $this->currencyFormatter->format($price->getNumber(), $price->getCurrencyCode());
  }

  /**
   * Formats the invoice date in words.
   *
   * @param \DateTimeImmutable $date
   *   The date.
   * @param string $langcode
   *   The language.
   *
   * @return string
   *   For instance "12 août 2027".
   */
  private function date(\DateTimeImmutable $date, string $langcode): string {
    return $this->dateFormatter->format($date->getTimestamp(), 'custom', 'j F Y', $date->getTimezone()->getName(), $langcode);
  }

  /**
   * A translated label of the invoice.
   *
   * @param string $key
   *   The English label.
   *
   * @return string
   *   The label in the current language.
   */
  private function label(string $key): string {
    $context = ['context' => 'QR-bill'];
    return (string) match ($key) {
      'invoice' => $this->t('invoice', [], $context),
      'Invoice' => $this->t('Invoice', [], $context),
      'No.' => $this->t('No.', [], $context),
      'Description' => $this->t('Description', [], $context),
      'Quantity' => $this->t('Quantity', [], $context),
      'Unit price' => $this->t('Unit price', [], $context),
      'Amount' => $this->t('Amount', [], $context),
      'Total' => $this->t('Total', [], $context),
      'Left to pay' => $this->t('Left to pay', [], $context),
      '* Included in the total.' => $this->t('* Included in the total.', [], $context),
      'Paid, thank you.' => $this->t('Paid, thank you.', [], $context),
      default => $key,
    };
  }

}
