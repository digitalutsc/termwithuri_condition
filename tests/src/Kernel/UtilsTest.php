<?php

namespace Drupal\Tests\termwithuri_condition\Kernel;

use Drupal\field\Entity\FieldStorageConfig;
use Drupal\termwithuri_condition\Utils;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests \Drupal\termwithuri_condition\Utils.
 *
 * Besides the conditions, islandora_iiif's IIIF manifest views style uses
 * getTermForUri(), getUriForTerm() and getMediaReferencingNodeAndTerm() to
 * find the structured text (OCR) media of each page.
 *
 * @group termwithuri_condition
 */
#[RunTestsInSeparateProcesses]
class UtilsTest extends TermWithUriKernelTestBase {

  const EXTRACTED = 'http://pcdm.org/use#ExtractedText';
  const ORIGINAL = 'http://pcdm.org/use#OriginalFile';

  /**
   * URI field names: authority_link fields, then field_external_uri.
   */
  public function testGetUriFieldNamesForTerms(): void {
    $this->assertSame(['field_authority_link', 'field_external_uri'], Utils::getUriFieldNamesForTerms());
  }

  /**
   * The URI of a term is its first URI field value.
   */
  public function testGetUriForTerm(): void {
    $external = $this->createTerm('islandora_models', 'Image', 'http://purl.org/coar/resource_type/c_c513');
    $authority = $this->createTerm('subject', 'Books', [
      'http://id.loc.gov/authorities/subjects/sh85010480',
      'http://www.wikidata.org/entity/Q571',
    ]);
    $empty = $this->createTerm('islandora_models', 'No URI');
    $plain = $this->createTerm('tags', 'Plain');

    $this->assertSame('http://purl.org/coar/resource_type/c_c513', Utils::getUriForTerm($external));
    $this->assertSame('http://id.loc.gov/authorities/subjects/sh85010480', Utils::getUriForTerm($authority));
    $this->assertNull(Utils::getUriForTerm($empty));
    $this->assertNull(Utils::getUriForTerm($plain));
  }

  /**
   * A term is found by any of its URI fields.
   */
  public function testGetTermForUri(): void {
    $external = $this->createTerm('islandora_models', 'Image', 'http://purl.org/coar/resource_type/c_c513');
    $authority = $this->createTerm('subject', 'Books', [
      'http://id.loc.gov/authorities/subjects/sh85010480',
      'http://www.wikidata.org/entity/Q571',
    ]);

    $this->assertEquals($external->id(), Utils::getTermForUri('http://purl.org/coar/resource_type/c_c513')->id());
    $this->assertEquals($authority->id(), Utils::getTermForUri('http://id.loc.gov/authorities/subjects/sh85010480')->id());
    $this->assertEquals($authority->id(), Utils::getTermForUri('http://www.wikidata.org/entity/Q571')->id());
    $this->assertNull(Utils::getTermForUri('https://example.com/none'));
  }

  /**
   * Without a field_external_uri field, lookups still work.
   *
   * The module only depends on taxonomy, so a site may have authority links
   * and no field_external_uri at all.
   */
  public function testGetTermForUriWithoutExternalUriField(): void {
    $authority = $this->createTerm('subject', 'Books', 'http://id.loc.gov/authorities/subjects/sh85010480');
    FieldStorageConfig::loadByName('taxonomy_term', 'field_external_uri')->delete();

    $this->assertEquals($authority->id(), Utils::getTermForUri('http://id.loc.gov/authorities/subjects/sh85010480')->id());
    $this->assertNull(Utils::getTermForUri('https://example.com/none'));

    // With no URI field left, nothing is found (rather than any term).
    FieldStorageConfig::loadByName('taxonomy_term', 'field_authority_link')->delete();
    $this->assertNull(Utils::getTermForUri('http://id.loc.gov/authorities/subjects/sh85010480'));
  }

  /**
   * The parent node of a media is its first field_media_of target.
   */
  public function testGetParentNode(): void {
    $node = $this->createObject();
    $other = $this->createObject();
    $media = $this->createMedia('document', [
      'field_media_of' => [$node, $other],
    ]);

    $this->assertEquals($node->id(), Utils::getParentNode($media)->id());
    $this->assertNull(Utils::getParentNode($this->createMedia('document')));
    $this->assertNull(Utils::getParentNode($this->createMedia('plain')));
  }

  /**
   * Media of a node that have a given media use are listed.
   */
  public function testGetMediaReferencingNodeAndTerm(): void {
    $extracted = $this->createTerm('islandora_models', 'Extracted text', self::EXTRACTED);
    $original = $this->createTerm('islandora_models', 'Original file', self::ORIGINAL);
    $ocr = $this->createMedia('document', [
      'field_media_use' => [$extracted],
    ]);
    $file = $this->createMedia('document', [
      'field_media_use' => [$original],
    ]);
    $node = $this->createObject([
      'field_islandora_object_media' => [$file, $ocr],
    ]);

    $this->assertEquals([$ocr->id()], Utils::getMediaReferencingNodeAndTerm($node, $extracted));
    $this->assertEquals([$file->id()], Utils::getMediaReferencingNodeAndTerm($node, $original));
    $this->assertSame([], Utils::getMediaReferencingNodeAndTerm($this->createObject(), $original));

    // A media of a type without field_media_use is skipped, not the end of
    // the search.
    $plain = $this->createMedia('plain');
    $node->set('field_islandora_object_media', [$plain, $ocr])->save();
    $this->assertEquals([$ocr->id()], Utils::getMediaReferencingNodeAndTerm($node, $extracted));
  }

}
