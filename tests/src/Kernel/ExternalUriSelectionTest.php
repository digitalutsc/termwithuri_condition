<?php

namespace Drupal\Tests\termwithuri_condition\Kernel;

use Drupal\termwithuri_condition\Plugin\EntityReferenceSelection\ExternalUriSelection;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the "islandora:external_uri" entity reference selection handler.
 *
 * The condition forms use it for their term autocomplete.
 *
 * @group termwithuri_condition
 */
#[RunTestsInSeparateProcesses]
class ExternalUriSelectionTest extends TermWithUriKernelTestBase {

  /**
   * Gets the selection handler, as the condition form's autocomplete does.
   *
   * @return \Drupal\termwithuri_condition\Plugin\EntityReferenceSelection\ExternalUriSelection
   *   The handler.
   */
  protected function getHandler(): ExternalUriSelection {
    $handler = $this->container->get('plugin.manager.entity_reference_selection')
      ->getInstance([
        'target_type' => 'taxonomy_term',
        'handler' => 'islandora:external_uri',
      ]);
    $this->assertInstanceOf(ExternalUriSelection::class, $handler);
    return $handler;
  }

  /**
   * Only terms with a URI are offered, grouped by vocabulary.
   */
  public function testOnlyTermsWithUri(): void {
    $image = $this->createTerm('islandora_models', 'Image', 'http://purl.org/coar/resource_type/c_c513');
    $this->createTerm('islandora_models', 'Image without URI');
    $mirador = $this->createTerm('islandora_display', 'Mirador', 'https://projectmirador.org');
    $subject = $this->createTerm('subject', 'Images', 'http://id.loc.gov/authorities/subjects/sh85064451');
    $this->createTerm('subject', 'Image subject without URI');
    $this->createTerm('tags', 'Image tag');

    $expected = [
      'islandora_display' => [$mirador->id() => 'Mirador'],
      'islandora_models' => [$image->id() => 'Image'],
      'subject' => [$subject->id() => 'Images'],
    ];
    // The whole list (no match, no limit), as a select list would show it.
    $options = $this->getHandler()->getReferenceableEntities();
    ksort($options);
    $this->assertEquals($expected, $options);

    // An autocomplete match.
    $options = $this->getHandler()->getReferenceableEntities('Image', 'CONTAINS', 10);
    ksort($options);
    unset($expected['islandora_display']);
    $this->assertEquals($expected, $options);

    $this->assertSame([], $this->getHandler()->getReferenceableEntities('tag', 'CONTAINS', 10));
  }

  /**
   * Terms without a URI don't use up the autocomplete limit.
   *
   * The autocomplete asks for 10 matches. On a site with many matching terms
   * that have no URI (subjects, tags), the terms with a URI must still be
   * offered.
   */
  public function testLimitCountsOnlyTermsWithUri(): void {
    for ($i = 1; $i <= 12; $i++) {
      $this->createTerm('tags', "Book $i");
    }
    // Sorted by name, it comes after them.
    $book = $this->createTerm('islandora_models', 'Book model', 'https://schema.org/Book');

    $options = $this->getHandler()->getReferenceableEntities('Book', 'CONTAINS', 10);
    $this->assertEquals([
      'islandora_models' => [$book->id() => 'Book model'],
    ], $options);
  }

  /**
   * Unpublished terms are offered only to taxonomy administrators.
   */
  public function testUnpublishedTerms(): void {
    $this->createTerm('islandora_display', 'Hidden viewer', 'https://example.com/hidden', FALSE);
    $this->assertSame([], $this->getHandler()->getReferenceableEntities('Hidden', 'CONTAINS', 10));

    $this->setUpCurrentUser(['uid' => 3], ['access content', 'administer taxonomy']);
    $options = $this->getHandler()->getReferenceableEntities('Hidden', 'CONTAINS', 10);
    $this->assertCount(1, $options['islandora_display']);
  }

}
