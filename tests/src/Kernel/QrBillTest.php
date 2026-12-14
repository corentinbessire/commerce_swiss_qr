<?php

declare(strict_types=1);

namespace Drupal\Tests\commerce_swiss_qr\Kernel;

use Drupal\commerce_order\Adjustment;
use Drupal\commerce_order\Entity\Order;
use Drupal\commerce_order\Entity\OrderInterface;
use Drupal\commerce_order\Entity\OrderItem;
use Drupal\commerce_order\Entity\OrderType;
use Drupal\commerce_payment\Entity\Payment;
use Drupal\commerce_payment\Entity\PaymentGateway;
use Drupal\commerce_payment\Entity\PaymentInterface;
use Drupal\commerce_payment\PaymentGatewayStorageInterface;
use Drupal\commerce_payment\Plugin\Commerce\PaymentGateway\ManualPaymentGatewayInterface;
use Drupal\commerce_price\Price;
use Drupal\commerce_swiss_qr\Invoice\Invoice;
use Drupal\commerce_swiss_qr\Invoice\InvoiceLine;
use Drupal\commerce_swiss_qr\InvoiceDeskInterface;
use Drupal\commerce_swiss_qr\Plugin\Commerce\PaymentGateway\QrBillInterface;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Form\FormState;
use Drupal\Core\StringTranslation\PluralTranslatableMarkup;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Test\AssertMailTrait;
use Drupal\Core\Url;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\locale\Gettext;
use Drupal\profile\Entity\Profile;
use Drupal\Tests\commerce_order\Kernel\OrderKernelTestBase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tests the Swiss QR-bill on an ordinary shop order.
 */
#[Group('commerce_swiss_qr')]
#[RunTestsInSeparateProcesses]
final class QrBillTest extends OrderKernelTestBase {

  use AssertMailTrait;

  /**
   * An IBAN and a QR-IBAN from the Swiss payment standards.
   */
  private const IBAN = 'CH9300762011623852957';
  private const QR_IBAN = 'CH4431999123000889012';

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['commerce_payment', 'commerce_swiss_qr'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('commerce_payment');
    $this->installEntitySchema('commerce_payment_method');
    $this->installConfig(['commerce_payment']);
    $this->container->get('commerce_price.currency_importer')->import('CHF');
    $this->store->set('name', 'The shop')->set('default_currency', 'CHF')->set('address', [
      'country_code' => 'CH',
      'address_line1' => 'Chemin de la Ferme 4',
      'postal_code' => '1000',
      'locality' => 'Lausanne',
    ])->save();
  }

  /**
   * Places an order paid by QR-bill: two T-shirts, shipping, VAT included.
   *
   * @param array<string, mixed> $configuration
   *   Settings of the gateway.
   * @param string $workflow
   *   The workflow of the order type.
   *
   * @return \Drupal\commerce_order\Entity\OrderInterface
   *   The placed order.
   */
  private function order(array $configuration = [], string $workflow = 'order_default'): OrderInterface {
    OrderType::load('default')?->setWorkflowId($workflow)->save();
    $gateway = PaymentGateway::create([
      'id' => 'qr_bill',
      'label' => 'Invoice',
      'plugin' => 'commerce_swiss_qr',
      'configuration' => $configuration + ['iban' => self::IBAN, 'payment_delay' => 30],
    ]);
    $gateway->save();
    $profile = Profile::create([
      'type' => 'customer',
      'address' => [
        'country_code' => 'CH',
        'given_name' => 'Zoé',
        'family_name' => 'Müller',
        'address_line1' => 'Rue du Lac 1',
        'postal_code' => '1400',
        'locality' => 'Yverdon-les-Bains',
      ],
    ]);
    $profile->save();
    $item = OrderItem::create([
      'type' => 'test',
      'title' => 'T-shirt',
      'quantity' => 2,
      'unit_price' => new Price('25', 'CHF'),
    ]);
    $item->save();
    $order = Order::create([
      'type' => 'default',
      'mail' => 'zoe@example.com',
      'store_id' => $this->store,
      'order_items' => [$item],
      'payment_gateway' => $gateway,
      'billing_profile' => $profile,
      'adjustments' => [
        // Locked: kept as they are when Commerce refreshes the order.
        new Adjustment([
          'type' => 'custom',
          'label' => 'Shipping',
          'amount' => new Price('9', 'CHF'),
          'locked' => TRUE,
        ]),
        $this->vat('3.75', '0.081'),
        $this->vat('0.23', '0.026'),
      ],
    ]);
    $order->save();
    // What the last step of the checkout does: the order has no number yet.
    $plugin = $gateway->getPlugin();
    $this->assertInstanceOf(QrBillInterface::class, $plugin);
    $plugin->createPayment(Payment::create([
      'type' => 'payment_manual',
      'payment_gateway' => $gateway->id(),
      'order_id' => $order,
      'amount' => $order->getBalance(),
      'state' => 'new',
    ]));
    $order->getState()->applyTransitionById('place');
    $order->save();
    return $order;
  }

  /**
   * A VAT amount, included in the prices.
   *
   * @param string $amount
   *   The amount in francs.
   * @param string $percentage
   *   The rate.
   *
   * @return \Drupal\commerce_order\Adjustment
   *   The adjustment.
   */
  private function vat(string $amount, string $percentage): Adjustment {
    return new Adjustment([
      'type' => 'tax',
      'label' => 'VAT',
      'amount' => new Price($amount, 'CHF'),
      'percentage' => $percentage,
      'included' => TRUE,
      'locked' => TRUE,
      'source_id' => 'ch|default|' . $percentage,
    ]);
  }

  /**
   * The payment of the order.
   */
  private function payment(): PaymentInterface {
    $payments = Payment::loadMultiple();
    $this->assertCount(1, $payments);
    return reset($payments);
  }

  /**
   * Installs the translation modules of core.
   */
  private function installTranslation(): void {
    $this->container->get('module_installer')->install(['language', 'locale']);
    $container = \Drupal::getContainer();
    $this->assertInstanceOf(ContainerBuilder::class, $container);
    $this->container = $container;
  }

  /**
   * The invoice service.
   */
  private function desk(): InvoiceDeskInterface {
    return $this->container->get('commerce_swiss_qr.desk');
  }

  /**
   * The invoice of an order.
   *
   * @param \Drupal\commerce_order\Entity\OrderInterface $order
   *   The order.
   *
   * @return \Drupal\commerce_swiss_qr\Invoice\Invoice
   *   The invoice.
   */
  private function invoice(OrderInterface $order): Invoice {
    return $this->container->get('commerce_swiss_qr.invoice_builder')->build($order);
  }

  /**
   * Requests a page as a visitor.
   *
   * @param \Drupal\Core\Url $url
   *   The page.
   *
   * @return \Symfony\Component\HttpFoundation\Response
   *   The response.
   */
  private function request(Url $url): Response {
    return $this->container->get('http_kernel')->handle(Request::create($url->setAbsolute(FALSE)->toString()));
  }

  /**
   * The invoice holds what the order says, and prints as a PDF.
   */
  #[DataProvider('accounts')]
  public function testInvoice(string $iban, string $langcode): void {
    $order = $this->order(['iban' => $iban]);
    if ($langcode !== 'en') {
      $this->installTranslation();
      ConfigurableLanguage::createFromLangcode($langcode)->save();
      $this->config('system.site')->set('default_langcode', $langcode)->save();
    }
    $invoice = $this->invoice($order);
    $this->assertSame($order->getOrderNumber(), $invoice->number);
    $this->assertSame('Zoé Müller', $invoice->debtor?->name);
    $this->assertSame('The shop', $invoice->creditor->name);
    $this->assertEquals(59, $invoice->due->getNumber());
    $this->assertSame(['T-shirt, 2'], array_map(fn (InvoiceLine $line): string => $line->description . ', ' . $line->quantity, $invoice->lines));
    $this->assertSame(['Shipping', 'VAT 8.1% *', 'VAT 2.6% *'], array_keys($invoice->adjustments));

    $file = $this->desk()->getFile($order);
    $this->assertStringStartsWith('%PDF-', $file['content']);
    $this->assertStringEndsWith($order->getOrderNumber() . '.pdf', $file['filename']);
  }

  /**
   * Accounts and languages.
   */
  public static function accounts(): array {
    return [
      'IBAN, creditor reference' => [self::IBAN, 'en'],
      'QR-IBAN, QR reference' => [self::QR_IBAN, 'en'],
      'in French' => [self::IBAN, 'fr'],
    ];
  }

  /**
   * Letters Helvetica does not have are replaced, in print and in the QR code.
   */
  public function testLettersOutsideHelvetica(): void {
    $order = $this->order();
    $order->getBillingProfile()?->set('address', [
      'country_code' => 'CH',
      'given_name' => 'Đorđe Łukasz',
      'family_name' => 'Petrović-Müller',
      'address_line1' => 'Rue de l’Œuvre 1',
      'postal_code' => '1400',
      'locality' => 'Yverdon-les-Bains',
    ])->save();
    $invoice = $this->invoice($order);
    $this->assertSame('Đorđe Łukasz Petrović-Müller', $invoice->debtor?->name);
    $pdf = $this->container->get('commerce_swiss_qr.invoice_pdf');
    $debtor = $pdf->qrBill($invoice)->getUltimateDebtor();
    $this->assertSame('Dorde Lukasz Petrovic-Müller', $debtor?->getName());
    $this->assertStringContainsString("Rue de l'Œuvre 1", (string) $debtor->getFullAddress());

    $content = $pdf->render($invoice);
    preg_match_all('/stream\n(.*?)\nendstream/s', $content, $streams);
    $text = implode('', array_map(fn (string $stream): string => (string) @gzuncompress($stream), $streams[1]));
    $expected = mb_convert_encoding('(Dorde Lukasz Petrovic-Müller)', 'Windows-1252', 'UTF-8');
    // The address on the invoice, the receipt and the payment part.
    $this->assertSame(3, substr_count($text, $expected));
  }

  /**
   * The payment keeps the reference printed in the QR code.
   */
  #[DataProvider('references')]
  public function testReference(string $iban, string $prefix, string $pattern): void {
    $order = $this->order(['iban' => $iban, 'reference_prefix' => $prefix]);
    $reference = (string) $this->payment()->getRemoteId();
    $this->assertMatchesRegularExpression($pattern, $reference);
    $qr_bill = $this->container->get('commerce_swiss_qr.invoice_pdf')->qrBill($this->invoice($order));
    $this->assertSame($reference, $qr_bill->getPaymentReference()->getReference());

    // Another prefix is for the next orders: a printed invoice does not change.
    $gateway = PaymentGateway::load('qr_bill');
    $gateway?->setPluginConfiguration(['reference_prefix' => '77'] + $gateway->getPluginConfiguration())->save();
    $this->container->get('entity_type.manager')->getStorage('commerce_order')->resetCache();
    $this->assertSame($reference, $this->invoice(Order::load($order->id()))->reference);

    // An account of the other kind needs a reference of the other kind.
    $other = $iban === self::IBAN ? self::QR_IBAN : self::IBAN;
    $gateway?->setPluginConfiguration(['iban' => $other] + $gateway->getPluginConfiguration())->save();
    $this->container->get('entity_type.manager')->getStorage('commerce_order')->resetCache();
    $invoice = $this->invoice(Order::load($order->id()));
    $this->assertNotSame($reference, $invoice->reference);
    $this->assertTrue($this->container->get('commerce_swiss_qr.invoice_pdf')->qrBill($invoice)->isValid());
  }

  /**
   * Accounts, the start of the reference and what it gives.
   */
  public static function references(): array {
    return [
      'IBAN' => [self::IBAN, '', '/^RF\d{2}1$/'],
      'IBAN, with a start' => [self::IBAN, 'SHOP', '/^RF\d{2}SHOP1$/'],
      'QR-IBAN' => [self::QR_IBAN, '', '/^0{25}1\d$/'],
      'QR-IBAN, with a start' => [self::QR_IBAN, '123456', '/^1234560{19}1\d$/'],
    ];
  }

  /**
   * The settings form refuses accounts and references banks would refuse.
   */
  public function testSettings(): void {
    $plugin = PaymentGateway::create(['id' => 'x', 'plugin' => 'commerce_swiss_qr'])->getPlugin();
    $cases = [
      [self::IBAN, 'SHOP', []],
      [self::QR_IBAN, '123 456', []],
      [self::QR_IBAN, 'SHOP', ['reference_prefix']],
      [self::IBAN, 'SHOP-1', ['reference_prefix']],
      ['CH00', '', ['iban']],
    ];
    foreach ($cases as [$iban, $prefix, $expected]) {
      $form_state = new FormState();
      $form = ['#parents' => []];
      $form = $plugin->buildConfigurationForm($form, $form_state);
      $form['#parents'] = [];
      foreach (['iban', 'reference_prefix'] as $key) {
        $form[$key]['#parents'] = [$key];
      }
      $form_state->setValues(['iban' => $iban, 'reference_prefix' => $prefix]);
      $plugin->validateConfigurationForm($form, $form_state);
      $this->assertSame($expected, array_keys($form_state->getErrors()), $iban . ' ' . $prefix);
    }
  }

  /**
   * Without validation, the invoice leaves with the order receipt.
   */
  public function testIssuedAtOnce(): void {
    $order = $this->order();
    $this->assertTrue($this->desk()->isIssued($order));
    $mails = $this->getMails();
    $this->assertCount(1, $mails);
    $this->assertSame('commerce_order_receipt', $mails[0]['id']);
    $this->assertSame('application/pdf', $mails[0]['params']['attachments'][0]['filemime']);
  }

  /**
   * With validation, the customer gets the invoice once the shop has said yes.
   */
  public function testIssuedWhenValidated(): void {
    $order = $this->order([], 'order_fulfillment_validation');
    $this->assertFalse($this->desk()->isIssued($order));
    $this->assertArrayNotHasKey('attachments', $this->getMails()[0]['params']);
    $url = $this->desk()->getDownloadUrl($order);
    $this->assertSame(403, $this->request($url)->getStatusCode());

    $order->getState()->applyTransitionById('validate');
    $order->save();
    $this->assertTrue($this->desk()->isIssued($order));
    $response = $this->request($url);
    $this->assertSame(200, $response->getStatusCode());
    $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
    $wrong = Url::fromRoute('commerce_swiss_qr.download', ['commerce_order' => $order->id(), 'token' => 'wrong']);
    $this->assertSame(403, $this->request($wrong)->getStatusCode());
    $shop = Url::fromRoute('commerce_swiss_qr.admin_download', ['commerce_order' => $order->id()]);
    $this->assertSame(403, $this->request($shop)->getStatusCode());

    $mails = $this->getMails();
    $this->assertCount(2, $mails);
    $this->assertSame('zoe@example.com', $mails[1]['to']);
    $this->assertSame('Invoice for order #' . $order->getOrderNumber(), (string) $mails[1]['subject']);
    $this->assertSame('application/pdf', $mails[1]['params']['attachments'][0]['filemime']);
    $this->assertStringContainsString('/qr-bill/' . $order->id() . '/', (string) $mails[1]['body']);

    $order->getState()->applyTransitionById('cancel');
    $order->save();
    $this->assertFalse($this->desk()->isIssued($order));
  }

  /**
   * A shop can send the invoice before it validates, or send it itself.
   */
  #[DataProvider('silentSettings')]
  public function testNoInvoiceMail(array $configuration, bool $issued): void {
    $order = $this->order($configuration, 'order_default_validation');
    $this->assertSame($issued, $this->desk()->isIssued($order));
    $order->getState()->applyTransitionById('validate');
    $order->save();
    $this->assertTrue($this->desk()->isIssued($order));
    $this->assertCount(1, $this->getMails());
  }

  /**
   * Settings without an e-mail at the validation.
   */
  public static function silentSettings(): array {
    return [
      'issued with the order' => [['available_from' => QrBillInterface::FROM_PLACED], TRUE],
      'sent by the site' => [['send_when_validated' => FALSE], FALSE],
    ];
  }

  /**
   * Once the money is received, the order is paid and nothing is due.
   */
  public function testReceive(): void {
    $order = $this->order();
    $plugin = PaymentGateway::load('qr_bill')?->getPlugin();
    $this->assertInstanceOf(ManualPaymentGatewayInterface::class, $plugin);
    $operation = $plugin->buildPaymentOperations($this->payment())['receive'];
    $this->assertTrue($operation['access']);
    $this->assertSame('Confirm payment', (string) $operation['title']);
    $plugin->receivePayment($this->payment());
    // Commerce updates the order at the end of the request.
    $this->container->get('commerce_payment.order_updater')->updateOrders();
    $order = Order::load($order->id());
    $this->assertTrue($order?->isPaid());
    $this->assertTrue($this->invoice($order)->due->isZero());
    $this->assertStringStartsWith('%PDF-', $this->desk()->getFile($order)['content']);
  }

  /**
   * The gateway is offered in francs and euros only.
   */
  public function testCurrencies(): void {
    $order = $this->order();
    $storage = $this->container->get('entity_type.manager')->getStorage('commerce_payment_gateway');
    $this->assertInstanceOf(PaymentGatewayStorageInterface::class, $storage);
    $this->assertArrayHasKey('qr_bill', $storage->loadMultipleForOrder($order));

    $order->setAdjustments([]);
    $item = $order->getItems()[0];
    $item->setUnitPrice(new Price('100', 'USD'), TRUE);
    $order->setItems([$item]);
    $this->assertArrayNotHasKey('qr_bill', $storage->loadMultipleForOrder($order));
  }

  /**
   * The interface in French.
   */
  public function testFrench(): void {
    $this->installTranslation();
    ConfigurableLanguage::createFromLangcode('fr')->save();
    $file = $this->container->get('extension.list.module')->getPath('commerce_swiss_qr') . '/translations/fr.po';
    $report = Gettext::fileToDatabase((object) ['uri' => $file, 'langcode' => 'fr'], [
      'langcode' => 'fr',
      'overwrite_options' => ['not_customized' => TRUE, 'customized' => TRUE],
      'customized' => LOCALE_NOT_CUSTOMIZED,
    ]);
    $this->assertGreaterThan(35, $report['additions']);
    $context = ['context' => 'QR-bill', 'langcode' => 'fr'];
    $this->assertSame('Reste à payer', (string) new TranslatableMarkup('Left to pay', [], $context));
    $this->assertSame('Confirmer le paiement', (string) new TranslatableMarkup('Confirm payment', [], $context));
    $this->assertSame('Payable dans les 30 jours.', (string) new PluralTranslatableMarkup(30, 'Payable within one day.', 'Payable within @count days.', [], $context));
  }

}
