<?php

namespace Drupal\Tests\termwithuri_condition\Kernel;

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the "media_has_term" and "parent_node_has_term" conditions.
 *
 * @group termwithuri_condition
 */
#[RunTestsInSeparateProcesses]
class MediaConditionsTest extends TermWithUriKernelTestBase {

  const ORIGINAL = 'http://pcdm.org/use#OriginalFile';
  const SERVICE = 'http://pcdm.org/use#ServiceFile';
  const IMAGE = 'http://purl.org/coar/resource_type/c_c513';
  const BOOK = 'https://schema.org/Book';

  /**
   * Terms keyed by URI.
   *
   * @var \Drupal\taxonomy\TermInterface[]
   */
  protected array $terms = [];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    foreach ([self::ORIGINAL, self::SERVICE, self::IMAGE, self::BOOK] as $uri) {
      $this->terms[$uri] = $this->createTerm('islandora_models', $uri, $uri);
    }
  }

  /**
   * Executes a media condition.
   *
   * @param string $plugin_id
   *   The condition plugin ID.
   * @param \Drupal\media\MediaInterface $media
   *   The media.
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
  protected function mediaCondition(string $plugin_id, $media, ?string $uri, string $logic = 'and', bool $negate = FALSE): bool {
    return $this->executeCondition($plugin_id, [
      'uri' => $uri,
      'logic' => $logic,
      'negate' => $negate,
    ], 'media', $media);
  }

  /**
   * The media's own terms are matched by media_has_term.
   */
  public function testMediaHasTerm(): void {
    $original = $this->createMedia('document', [
      'field_media_use' => [$this->terms[self::ORIGINAL]],
    ]);
    $both = $this->createMedia('document', [
      'field_media_use' => [
        $this->terms[self::ORIGINAL],
        $this->terms[self::SERVICE],
      ],
    ]);
    $none = $this->createMedia('document');
    $plain = $this->createMedia('plain');
    $uris = self::ORIGINAL . ',' . self::SERVICE;

    $this->assertTrue($this->mediaCondition('media_has_term', $original, self::ORIGINAL));
    $this->assertFalse($this->mediaCondition('media_has_term', $original, self::SERVICE));
    $this->assertFalse($this->mediaCondition('media_has_term', $original, $uris));
    $this->assertTrue($this->mediaCondition('media_has_term', $original, $uris, 'or'));
    $this->assertTrue($this->mediaCondition('media_has_term', $both, $uris));
    $this->assertFalse($this->mediaCondition('media_has_term', $none, self::ORIGINAL));
    $this->assertFalse($this->mediaCondition('media_has_term', $plain, self::ORIGINAL));

    // Negated.
    $this->assertFalse($this->mediaCondition('media_has_term', $original, self::ORIGINAL, 'and', TRUE));
    $this->assertTrue($this->mediaCondition('media_has_term', $none, self::ORIGINAL, 'and', TRUE));
    $this->assertTrue($this->mediaCondition('media_has_term', $plain, self::ORIGINAL, 'and', TRUE));

    // No URI configured.
    $this->assertTrue($this->mediaCondition('media_has_term', $none, NULL));

    // The parent node's terms don't count for media_has_term.
    $parent = $this->createObject([
      'field_model' => [$this->terms[self::IMAGE]],
    ]);
    $child = $this->createMedia('document', ['field_media_of' => [$parent]]);
    $this->assertFalse($this->mediaCondition('media_has_term', $child, self::IMAGE));
  }

  /**
   * The parent node's terms are matched by parent_node_has_term.
   */
  public function testParentNodeHasTerm(): void {
    $image = $this->createObject([
      'field_model' => [$this->terms[self::IMAGE]],
    ]);
    $book = $this->createObject([
      'field_model' => [$this->terms[self::BOOK]],
    ]);
    $media = $this->createMedia('document', [
      'field_media_of' => [$image],
      'field_media_use' => [$this->terms[self::SERVICE]],
    ]);

    $this->assertTrue($this->mediaCondition('parent_node_has_term', $media, self::IMAGE));
    $this->assertFalse($this->mediaCondition('parent_node_has_term', $media, self::BOOK));
    $this->assertTrue($this->mediaCondition('parent_node_has_term', $media, self::BOOK . ',' . self::IMAGE, 'or'));
    $this->assertFalse($this->mediaCondition('parent_node_has_term', $media, self::BOOK . ',' . self::IMAGE, 'and'));
    $this->assertFalse($this->mediaCondition('parent_node_has_term', $media, self::IMAGE, 'and', TRUE));
    $this->assertTrue($this->mediaCondition('parent_node_has_term', $media, self::BOOK, 'and', TRUE));
    // The media's own terms don't count.
    $this->assertFalse($this->mediaCondition('parent_node_has_term', $media, self::SERVICE));

    // Only the first parent is checked.
    $media->set('field_media_of', [$book, $image])->save();
    $this->assertTrue($this->mediaCondition('parent_node_has_term', $media, self::BOOK));
    $this->assertFalse($this->mediaCondition('parent_node_has_term', $media, self::IMAGE));
  }

  /**
   * Media without a parent never match, and match when negated.
   */
  public function testParentNodeMissing(): void {
    $orphan = $this->createMedia('document');
    $plain = $this->createMedia('plain');
    $parent = $this->createObject([
      'field_model' => [$this->terms[self::IMAGE]],
    ]);
    $deleted_parent = $this->createMedia('document', [
      'field_media_of' => [$parent],
    ]);
    $parent->delete();
    $deleted_parent = $this->container->get('entity_type.manager')
      ->getStorage('media')->loadUnchanged($deleted_parent->id());

    foreach ([$orphan, $plain, $deleted_parent] as $media) {
      $this->assertFalse($this->mediaCondition('parent_node_has_term', $media, self::IMAGE));
      $this->assertTrue($this->mediaCondition('parent_node_has_term', $media, self::IMAGE, 'and', TRUE));
      $this->assertTrue($this->mediaCondition('parent_node_has_term', $media, NULL));
    }
  }

  /**
   * The summaries name the media or the parent node.
   */
  public function testSummaries(): void {
    $manager = $this->container->get('plugin.manager.condition');
    $config = ['uri' => self::IMAGE];
    $negated = ['uri' => self::IMAGE, 'negate' => TRUE];
    $this->assertSame('The media is associated with taxonomy term with uri ' . self::IMAGE . '.', (string) $manager->createInstance('media_has_term', $config)->summary());
    $this->assertSame('The media is not associated with taxonomy term with uri ' . self::IMAGE . '.', (string) $manager->createInstance('media_has_term', $negated)->summary());
    $this->assertSame('The parent node is associated with taxonomy term with uri ' . self::IMAGE . '.', (string) $manager->createInstance('parent_node_has_term', $config)->summary());
    $this->assertSame('The parent node is not associated with taxonomy term with uri ' . self::IMAGE . '.', (string) $manager->createInstance('parent_node_has_term', $negated)->summary());
  }

}
