<?php

namespace Drupal\Tests\termwithuri_condition\Kernel;

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the "node_has_term" condition.
 *
 * The configurations mirror the contexts on the DSU sites, e.g.
 * mirador_single_image_viewer (two URIs, "and"), collection (two URIs, "or")
 * and default_media_display (six display hint URIs, "or", negated).
 *
 * @group termwithuri_condition
 */
#[RunTestsInSeparateProcesses]
class NodeHasTermTest extends TermWithUriKernelTestBase {

  const IMAGE = 'http://purl.org/coar/resource_type/c_c513';
  const COLLECTION = 'http://purl.org/dc/dcmitype/Collection';
  const MIRADOR = 'https://projectmirador.org';
  const PDFJS = 'http://mozilla.github.io/pdf.js';
  const AAT_COLLECTION = 'http://vocab.getty.edu/aat/300242735';

  /**
   * Model and display hint terms, keyed by URI.
   *
   * @var \Drupal\taxonomy\TermInterface[]
   */
  protected array $terms = [];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    foreach ([self::IMAGE, self::COLLECTION] as $uri) {
      $this->terms[$uri] = $this->createTerm('islandora_models', $uri, $uri);
    }
    foreach ([self::MIRADOR, self::PDFJS] as $uri) {
      $this->terms[$uri] = $this->createTerm('islandora_display', $uri, $uri);
    }
  }

  /**
   * Executes node_has_term against a node.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The node.
   * @param string|null $uri
   *   The configured URIs, comma-separated.
   * @param string $logic
   *   The logic, "and" or "or".
   * @param bool $negate
   *   Whether the condition is negated.
   *
   * @return bool
   *   The result.
   */
  protected function nodeHasTerm($node, ?string $uri, string $logic = 'and', bool $negate = FALSE): bool {
    return $this->executeCondition('node_has_term', [
      'uri' => $uri,
      'logic' => $logic,
      'negate' => $negate,
    ], 'node', $node);
  }

  /**
   * A single URI matches a node that has the term, in any reference field.
   */
  public function testSingleUri(): void {
    $image = $this->createObject([
      'field_model' => [$this->terms[self::IMAGE]],
    ]);
    $collection = $this->createObject([
      'field_model' => [$this->terms[self::COLLECTION]],
    ]);
    $tagged = $this->createObject([
      'field_tags' => [$this->terms[self::IMAGE]],
    ]);
    $none = $this->createObject();

    $this->assertTrue($this->nodeHasTerm($image, self::IMAGE));
    $this->assertFalse($this->nodeHasTerm($collection, self::IMAGE));
    $this->assertTrue($this->nodeHasTerm($tagged, self::IMAGE));
    $this->assertFalse($this->nodeHasTerm($none, self::IMAGE));
  }

  /**
   * With "and" logic, every configured URI must be on the node.
   */
  public function testAndLogic(): void {
    $uri = self::IMAGE . ',' . self::MIRADOR;
    $both = $this->createObject([
      'field_model' => [$this->terms[self::IMAGE]],
      'field_display_hints' => [$this->terms[self::MIRADOR]],
    ]);
    $model_only = $this->createObject([
      'field_model' => [$this->terms[self::IMAGE]],
    ]);
    $hint_only = $this->createObject([
      'field_display_hints' => [$this->terms[self::MIRADOR]],
    ]);
    $other_hint = $this->createObject([
      'field_model' => [$this->terms[self::IMAGE]],
      'field_display_hints' => [$this->terms[self::PDFJS]],
    ]);

    $this->assertTrue($this->nodeHasTerm($both, $uri, 'and'));
    $this->assertFalse($this->nodeHasTerm($model_only, $uri, 'and'));
    $this->assertFalse($this->nodeHasTerm($hint_only, $uri, 'and'));
    $this->assertFalse($this->nodeHasTerm($other_hint, $uri, 'and'));
  }

  /**
   * With "or" logic, one configured URI on the node is enough.
   */
  public function testOrLogic(): void {
    // A URI that no term on the site has, as in the "collection" context.
    $uri = self::COLLECTION . ',' . self::AAT_COLLECTION;
    $collection = $this->createObject([
      'field_model' => [$this->terms[self::COLLECTION]],
    ]);
    $image = $this->createObject([
      'field_model' => [$this->terms[self::IMAGE]],
    ]);

    $this->assertTrue($this->nodeHasTerm($collection, $uri, 'or'));
    $this->assertFalse($this->nodeHasTerm($image, $uri, 'or'));
    // The same configuration with "and" needs both.
    $this->assertFalse($this->nodeHasTerm($collection, $uri, 'and'));
  }

  /**
   * A negated "or" condition is TRUE only when none of the URIs is present.
   */
  public function testNegate(): void {
    $uri = self::PDFJS . ',' . self::MIRADOR;
    $mirador = $this->createObject([
      'field_model' => [$this->terms[self::IMAGE]],
      'field_display_hints' => [$this->terms[self::MIRADOR]],
    ]);
    $no_hint = $this->createObject([
      'field_model' => [$this->terms[self::IMAGE]],
    ]);
    $no_terms = $this->createObject();

    $this->assertFalse($this->nodeHasTerm($mirador, $uri, 'or', TRUE));
    $this->assertTrue($this->nodeHasTerm($no_hint, $uri, 'or', TRUE));
    $this->assertTrue($this->nodeHasTerm($no_terms, $uri, 'or', TRUE));
  }

  /**
   * Without configured URIs the condition doesn't restrict anything.
   */
  public function testEmptyUri(): void {
    $image = $this->createObject([
      'field_model' => [$this->terms[self::IMAGE]],
    ]);
    $none = $this->createObject();
    foreach ([NULL, ''] as $uri) {
      $this->assertTrue($this->nodeHasTerm($image, $uri));
      $this->assertTrue($this->nodeHasTerm($none, $uri));
      // Negated, it is TRUE as well: no node has a term with no URI.
      $this->assertTrue($this->nodeHasTerm($image, $uri, 'and', TRUE));
      $this->assertTrue($this->nodeHasTerm($none, $uri, 'or', TRUE));
    }
  }

  /**
   * Terms without a URI, or in vocabularies without a URI field, are ignored.
   */
  public function testTermsWithoutUri(): void {
    $no_uri = $this->createTerm('islandora_models', 'No URI');
    $plain = $this->createTerm('tags', 'Plain tag');
    $node = $this->createObject([
      'field_model' => [$no_uri],
      'field_tags' => [$plain],
    ]);

    $this->assertFalse($this->nodeHasTerm($node, self::IMAGE));
    $this->assertFalse($this->nodeHasTerm($node, self::IMAGE, 'or'));
    $this->assertTrue($this->nodeHasTerm($node, self::IMAGE, 'and', TRUE));

    // A term with a URI alongside them still matches.
    $node->field_model[] = $this->terms[self::IMAGE];
    $node->save();
    $this->assertTrue($this->nodeHasTerm($node, self::IMAGE));
  }

  /**
   * An authority_link field counts as a URI field (first value only).
   */
  public function testAuthorityLink(): void {
    $lcsh = 'http://id.loc.gov/authorities/subjects/sh85010480';
    $subject = $this->createTerm('subject', 'Books', [
      $lcsh,
      'http://www.wikidata.org/entity/Q571',
    ]);
    $node = $this->createObject(['field_tags' => [$subject]]);

    $this->assertTrue($this->nodeHasTerm($node, $lcsh));
    $this->assertTrue($this->nodeHasTerm($node, $lcsh . ',' . self::IMAGE, 'or'));
  }

  /**
   * A reference to a deleted term is ignored without errors.
   */
  public function testDeletedTerm(): void {
    $node = $this->createObject([
      'field_model' => [$this->terms[self::IMAGE]],
      'field_display_hints' => [$this->terms[self::MIRADOR]],
    ]);
    $this->terms[self::MIRADOR]->delete();
    $node = $this->container->get('entity_type.manager')
      ->getStorage('node')->loadUnchanged($node->id());

    $this->assertTrue($this->nodeHasTerm($node, self::IMAGE));
    $this->assertFalse($this->nodeHasTerm($node, self::MIRADOR));
    $this->assertFalse($this->nodeHasTerm($node, self::IMAGE . ',' . self::MIRADOR));
    $this->assertTrue($this->nodeHasTerm($node, self::MIRADOR, 'or', TRUE));
  }

  /**
   * An unpublished term still counts: the condition doesn't check status.
   */
  public function testUnpublishedTerm(): void {
    $hidden = $this->createTerm('islandora_display', 'Hidden', 'https://example.com/hidden', FALSE);
    $node = $this->createObject(['field_display_hints' => [$hidden]]);

    $this->assertTrue($this->nodeHasTerm($node, 'https://example.com/hidden'));
  }

  /**
   * The summary names the URIs and the negation.
   */
  public function testSummary(): void {
    $manager = $this->container->get('plugin.manager.condition');
    $condition = $manager->createInstance('node_has_term', [
      'uri' => self::IMAGE,
    ]);
    $this->assertSame('The node is associated with taxonomy term with uri ' . self::IMAGE . '.', (string) $condition->summary());
    $condition = $manager->createInstance('node_has_term', [
      'uri' => self::IMAGE,
      'negate' => TRUE,
    ]);
    $this->assertSame('The node is not associated with taxonomy term with uri ' . self::IMAGE . '.', (string) $condition->summary());
  }

}
