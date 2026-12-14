<?php

declare(strict_types=1);

namespace Drupal\commerce_swiss_qr\Pdf;

/**
 * TCPDF with the module's own fonts.
 *
 * TCPDF 7 ships no font: it expects the project to generate them after each
 * install. The module brings Liberation Sans, one of the four typefaces the
 * Swiss QR-bill style guide allows, and the two symbols of the cutting line.
 * They stand in for the Helvetica and FreeSerif that swiss-qr-bill asks for,
 * which also prints names outside Latin-1 (Đorđević, Łukasz).
 */
final class UnicodeTcpdf extends \TCPDF {

  /**
   * The font the facade starts with.
   *
   * @var string
   */
  protected string $fontfamily = 'liberationsans';

  /**
   * Selects a font, with Helvetica and FreeSerif replaced.
   *
   * @param string $_family
   *   The font family.
   * @param string $_style
   *   The font style.
   * @param float|null $_size
   *   The size in points.
   * @param string $_fontfile
   *   The font definition file.
   * @param mixed $_subset
   *   Whether to subset the font.
   * @param bool $_out
   *   Whether to write the change to the page.
   *
   * @return mixed
   *   What TCPDF returns.
   */
  // phpcs:ignore Drupal.NamingConventions.ValidVariableName.LowerCamelName
  public function setFont($_family, $_style = '', $_size = NULL, $_fontfile = '', $_subset = 'default', $_out = TRUE) {
    $family = match (strtolower((string) $_family)) {
      'helvetica', '' => 'liberationsans',
      'freeserif' => 'qrbillsymbols',
      default => $_family,
    };
    return parent::setFont($family, $_style, $_size, $_fontfile, $_subset, $_out);
  }

}
