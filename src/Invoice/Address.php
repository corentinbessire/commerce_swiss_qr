<?php

declare(strict_types=1);

namespace Drupal\commerce_swiss_qr\Invoice;

use Drupal\address\AddressInterface;

/**
 * A name and postal address, for the creditor and the debtor.
 */
final readonly class Address {

  /**
   * Constructs an Address.
   *
   * @param string $name
   *   The person or organisation.
   * @param string $street
   *   Street and number.
   * @param string $postalCode
   *   Postal code.
   * @param string $city
   *   Town.
   * @param string $country
   *   Two-letter country code.
   * @param string $email
   *   Contact e-mail. May be empty.
   */
  public function __construct(
    public string $name,
    public string $street,
    public string $postalCode,
    public string $city,
    public string $country,
    public string $email = '',
  ) {}

  /**
   * Builds one from an Address field value.
   *
   * @param \Drupal\address\AddressInterface $address
   *   The field value.
   * @param string $name
   *   The name to use; taken from the address when empty.
   * @param string $email
   *   The contact e-mail.
   *
   * @return self
   *   The address.
   */
  public static function fromField(AddressInterface $address, string $name = '', string $email = ''): self {
    $person = trim($address->getGivenName() . ' ' . $address->getFamilyName());
    return new self(
      $name ?: ($address->getOrganization() ?: $person),
      trim((string) $address->getAddressLine1()),
      trim((string) $address->getPostalCode()),
      trim((string) $address->getLocality()),
      (string) ($address->getCountryCode() ?: 'CH'),
      $email,
    );
  }

  /**
   * The lines to print, without the name.
   *
   * @return list<string>
   *   Street, town and e-mail, those that are filled in.
   */
  public function lines(): array {
    $town = trim($this->postalCode . ' ' . $this->city);
    if ($this->country !== 'CH' && $town !== '') {
      $town = $this->country . '-' . $town;
    }
    return array_values(array_filter([$this->street, $town, $this->email], static fn (string $line): bool => $line !== ''));
  }

}
