<?php

declare(strict_types=1);

namespace Drupal\commerce_swiss_qr\Plugin\Commerce\PaymentGateway;

use Drupal\commerce_payment\Attribute\CommercePaymentGateway;
use Drupal\commerce_payment\Entity\PaymentInterface;
use Drupal\commerce_payment\Plugin\Commerce\PaymentGateway\Manual;
use Drupal\commerce_payment\PluginForm\ManualPaymentAddForm;
use Drupal\commerce_payment\PluginForm\PaymentReceiveForm;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\commerce_swiss_qr\InvoiceDeskInterface;
use Drupal\commerce_swiss_qr\Reference\ReferenceGeneratorInterface;
use Sprain\SwissQrBill\DataGroup\Element\CreditorInformation;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Swiss QR-bill: Commerce's manual payment with an invoice in PDF.
 *
 * The payment is pending from the order on; the shop confirms it once the
 * money has arrived.
 */
#[CommercePaymentGateway(
  id: 'commerce_swiss_qr',
  label: new TranslatableMarkup('Swiss QR-bill'),
  display_label: new TranslatableMarkup('Invoice (QR-bill)'),
  modes: [
    'n/a' => new TranslatableMarkup('N/A'),
  ],
  forms: [
    'add-payment' => ManualPaymentAddForm::class,
    'receive-payment' => PaymentReceiveForm::class,
  ],
  payment_type: 'payment_manual',
  requires_billing_information: TRUE,
)]
final class QrBill extends Manual implements QrBillInterface {

  /**
   * Tells when an invoice is issued and where to download it.
   */
  protected InvoiceDeskInterface $invoiceDesk;

  /**
   * Makes the payment references.
   */
  protected ReferenceGeneratorInterface $referenceGenerator;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->invoiceDesk = $container->get('commerce_swiss_qr.desk');
    $instance->referenceGenerator = $container->get('commerce_swiss_qr.reference_generator');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration() {
    return [
      'iban' => '',
      'vat_number' => '',
      'payment_delay' => 30,
      'available_from' => self::FROM_VALIDATED,
      'reference_prefix' => '',
      'send_when_validated' => TRUE,
    ] + parent::defaultConfiguration();
  }

  /**
   * {@inheritdoc}
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state) {
    $form = parent::buildConfigurationForm($form, $form_state);
    $context = ['context' => 'QR-bill'];
    $form['iban'] = [
      '#type' => 'textfield',
      '#title' => $this->t('IBAN or QR-IBAN', [], $context),
      '#description' => $this->t('The account customers pay into, in Switzerland or Liechtenstein. Its holder is the store: check the name and address of the store too.', [], $context),
      '#default_value' => $this->configuration['iban'],
      '#required' => TRUE,
      '#maxlength' => 34,
    ];
    $form['vat_number'] = [
      '#type' => 'textfield',
      '#title' => $this->t('VAT number', [], $context),
      '#description' => $this->t('Printed on the invoice. Leave empty without VAT.', [], $context),
      '#default_value' => $this->configuration['vat_number'],
      '#maxlength' => 64,
    ];
    $form['payment_delay'] = [
      '#type' => 'number',
      '#title' => $this->t('Days to pay', [], $context),
      '#default_value' => $this->configuration['payment_delay'],
      '#min' => 0,
      '#max' => 365,
      '#required' => TRUE,
    ];
    $form['available_from'] = [
      '#type' => 'radios',
      '#title' => $this->t('When the invoice is issued', [], $context),
      '#options' => [
        self::FROM_VALIDATED => $this->t('When you have validated the order', [], $context),
        self::FROM_PLACED => $this->t('As soon as the order is placed', [], $context),
      ],
      '#description' => $this->t('Orders that need no validation are invoiced at once in both cases.', [], $context),
      '#default_value' => $this->configuration['available_from'],
      '#required' => TRUE,
    ];
    $form['send_when_validated'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Send the invoice by e-mail when the order is validated', [], $context),
      '#description' => $this->t('For orders that wait for your validation. Untick it when your shop already sends an e-mail at that moment: the invoice is attached to it.', [], $context),
      '#default_value' => $this->configuration['send_when_validated'],
    ];
    $form['reference_prefix'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Start of the payment reference', [], $context),
      '#description' => $this->t('Optional. It keeps the references of this shop apart from other invoices paid into the same account. Some banks give you a customer number to use here. Digits only with a QR-IBAN, 11 at most; up to 10 letters and digits with an IBAN.', [], $context),
      '#default_value' => $this->configuration['reference_prefix'],
      '#maxlength' => 11,
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateConfigurationForm(array &$form, FormStateInterface $form_state): void {
    parent::validateConfigurationForm($form, $form_state);
    $values = $form_state->getValue($form['#parents']);
    $iban = self::normaliseIban((string) ($values['iban'] ?? ''));
    if ($iban !== '' && !CreditorInformation::create($iban)->isValid()) {
      $form_state->setError($form['iban'], $this->t('This is not a valid IBAN of Switzerland or Liechtenstein.', [], ['context' => 'QR-bill']));
      return;
    }
    $prefix = self::normaliseIban((string) ($values['reference_prefix'] ?? ''));
    $pattern = CreditorInformation::create($iban)->containsQrIban() ? '/^\d{0,11}$/' : '/^[A-Z0-9]{0,10}$/';
    if (!preg_match($pattern, $prefix)) {
      $form_state->setError($form['reference_prefix'], $this->t('The start of the reference takes up to 11 digits with a QR-IBAN, up to 10 letters and digits with an IBAN.', [], ['context' => 'QR-bill']));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitConfigurationForm(array &$form, FormStateInterface $form_state) {
    parent::submitConfigurationForm($form, $form_state);
    if (!$form_state->getErrors()) {
      $values = $form_state->getValue($form['#parents']);
      $this->configuration['iban'] = self::normaliseIban((string) $values['iban']);
      $this->configuration['vat_number'] = trim((string) $values['vat_number']);
      $this->configuration['payment_delay'] = (int) $values['payment_delay'];
      $this->configuration['available_from'] = $values['available_from'];
      $this->configuration['send_when_validated'] = (bool) $values['send_when_validated'];
      $this->configuration['reference_prefix'] = self::normaliseIban((string) $values['reference_prefix']);
    }
  }

  /**
   * {@inheritdoc}
   *
   * The payment keeps its reference as remote ID: the bank sends it back with
   * the money.
   */
  public function createPayment(PaymentInterface $payment, $received = FALSE) {
    if (!$payment->getRemoteId()) {
      $payment->setRemoteId($this->referenceGenerator->generate($this->getIban(), $this->getReferencePrefix(), (string) $payment->getOrderId()));
    }
    parent::createPayment($payment, $received);
  }

  /**
   * {@inheritdoc}
   *
   * Commerce calls it "Receive", which does not say that the shop confirms
   * something.
   */
  public function buildPaymentOperations(PaymentInterface $payment) {
    $operations = parent::buildPaymentOperations($payment);
    $title = $this->t('Confirm payment', [], ['context' => 'QR-bill']);
    $operations['receive'] = ['title' => $title, 'page_title' => $title] + $operations['receive'];
    return $operations;
  }

  /**
   * {@inheritdoc}
   */
  public function buildPaymentInstructions(PaymentInterface $payment) {
    $order = $payment->getOrder();
    return [
      '#theme' => 'commerce_swiss_qr_instructions',
      '#instructions' => parent::buildPaymentInstructions($payment),
      '#available' => $order && $this->invoiceDesk->isIssued($order),
      '#url' => $order ? $this->invoiceDesk->getDownloadUrl($order) : NULL,
      '#delay' => $this->getPaymentDelay(),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getIban(): string {
    return (string) $this->configuration['iban'];
  }

  /**
   * {@inheritdoc}
   */
  public function getVatNumber(): string {
    return (string) $this->configuration['vat_number'];
  }

  /**
   * {@inheritdoc}
   */
  public function getPaymentDelay(): int {
    return (int) $this->configuration['payment_delay'];
  }

  /**
   * {@inheritdoc}
   */
  public function getAvailableFrom(): string {
    return (string) $this->configuration['available_from'];
  }

  /**
   * {@inheritdoc}
   */
  public function getReferencePrefix(): string {
    return (string) $this->configuration['reference_prefix'];
  }

  /**
   * {@inheritdoc}
   */
  public function sendsWhenValidated(): bool {
    return (bool) $this->configuration['send_when_validated'];
  }

  /**
   * Removes the spaces of an IBAN or a reference.
   *
   * @param string $iban
   *   The value as typed.
   *
   * @return string
   *   The value in upper case, without spaces.
   */
  private static function normaliseIban(string $iban): string {
    return strtoupper((string) preg_replace('/\s+/', '', $iban));
  }

}
