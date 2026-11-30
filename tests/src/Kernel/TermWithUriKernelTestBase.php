<?php

namespace Drupal\Tests\termwithuri_condition\Kernel;

use Drupal\Core\Entity\EntityInterface;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\media\Entity\Media;
use Drupal\media\MediaInterface;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\node\NodeInterface;
use Drupal\taxonomy\Entity\Term;
use Drupal\taxonomy\Entity\Vocabulary;
use Drupal\taxonomy\TermInterface;
use Drupal\Tests\field\Traits\EntityReferenceFieldCreationTrait;
use Drupal\Tests\media\Traits\MediaTypeCreationTrait;
use Drupal\Tests\user\Traits\UserCreationTrait;

/**
 * Base class for termwithuri_condition kernel tests.
 *
 * Builds a small Islandora-like data model:
 * - Vocabularies "islandora_models" and "islandora_display" with a
 *   field_external_uri link field, "subject" with a multi-value
 *   field_authority_link (an "authority_link" field, as controlled_access_terms
 *   provides), and "tags" with no URI field.
 * - Content type "islandora_object" with field_model, field_display_hints
 *   and field_tags (term references) and field_islandora_object_media.
 * - Media type "document" with field_media_of (node) and field_media_use
 *   (term), and media type "plain" with neither.
 */
abstract class TermWithUriKernelTestBase extends KernelTestBase {

  use EntityReferenceFieldCreationTrait;
  use MediaTypeCreationTrait;
  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'file',
    'image',
    'link',
    'text',
    'filter',
    'taxonomy',
    'node',
    'media',
    'media_test_source',
    'termwithuri_condition',
    'termwithuri_condition_test',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('taxonomy_term');
    $this->installEntitySchema('file');
    $this->installEntitySchema('media');
    $this->installSchema('file', ['file_usage']);
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['field', 'filter', 'node', 'media', 'system']);

    // A user who can see published content, but is not an administrator.
    $this->setUpCurrentUser(['uid' => 2], ['access content']);

    foreach (['islandora_models', 'islandora_display', 'subject', 'tags'] as $vid) {
      Vocabulary::create(['vid' => $vid, 'name' => $vid])->save();
    }
    FieldStorageConfig::create([
      'field_name' => 'field_external_uri',
      'entity_type' => 'taxonomy_term',
      'type' => 'link',
    ])->save();
    foreach (['islandora_models', 'islandora_display'] as $vid) {
      FieldConfig::create([
        'field_name' => 'field_external_uri',
        'entity_type' => 'taxonomy_term',
        'bundle' => $vid,
        'label' => 'External URI',
      ])->save();
    }
    FieldStorageConfig::create([
      'field_name' => 'field_authority_link',
      'entity_type' => 'taxonomy_term',
      'type' => 'authority_link',
      'cardinality' => -1,
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_authority_link',
      'entity_type' => 'taxonomy_term',
      'bundle' => 'subject',
      'label' => 'Authority link',
    ])->save();

    NodeType::create(['type' => 'islandora_object', 'name' => 'Object'])
      ->save();
    foreach (['field_model', 'field_display_hints', 'field_tags'] as $field) {
      $this->createEntityReferenceField('node', 'islandora_object', $field, $field, 'taxonomy_term', 'default', [], -1);
    }

    $this->createMediaType('test', ['id' => 'document', 'label' => 'Document']);
    $this->createMediaType('test', ['id' => 'plain', 'label' => 'Plain']);
    $this->createEntityReferenceField('media', 'document', 'field_media_of', 'Media of', 'node', 'default', [], -1);
    $this->createEntityReferenceField('media', 'document', 'field_media_use', 'Media use', 'taxonomy_term', 'default', [], -1);
    $this->createEntityReferenceField('node', 'islandora_object', 'field_islandora_object_media', 'Media', 'media', 'default', [], -1);
  }

  /**
   * Creates a term.
   *
   * @param string $vid
   *   The vocabulary.
   * @param string $name
   *   The term name.
   * @param string|string[]|null $uri
   *   The URI(s) to store, or NULL for none.
   * @param bool $published
   *   Whether the term is published.
   *
   * @return \Drupal\taxonomy\TermInterface
   *   The saved term.
   */
  protected function createTerm(string $vid, string $name, $uri = NULL, bool $published = TRUE): TermInterface {
    $values = [
      'vid' => $vid,
      'name' => $name,
      'status' => $published,
    ];
    if ($uri !== NULL) {
      $field = $vid === 'subject' ? 'field_authority_link' : 'field_external_uri';
      $values[$field] = array_map(fn ($u) => ['uri' => $u], (array) $uri);
    }
    $term = Term::create($values);
    $term->save();
    return $term;
  }

  /**
   * Creates an object node.
   *
   * @param array $values
   *   Field values, e.g. ['field_model' => [$term]].
   *
   * @return \Drupal\node\NodeInterface
   *   The saved node.
   */
  protected function createObject(array $values = []): NodeInterface {
    $node = Node::create($values + [
      'type' => 'islandora_object',
      'title' => $this->randomMachineName(),
    ]);
    $node->save();
    return $node;
  }

  /**
   * Creates a media item.
   *
   * @param string $bundle
   *   The media type.
   * @param array $values
   *   Field values.
   *
   * @return \Drupal\media\MediaInterface
   *   The saved media.
   */
  protected function createMedia(string $bundle, array $values = []): MediaInterface {
    $media = Media::create($values + [
      'bundle' => $bundle,
      'name' => $this->randomMachineName(),
      'field_media_test' => $this->randomMachineName(),
    ]);
    $media->save();
    return $media;
  }

  /**
   * Executes a condition plugin against an entity, as context does.
   *
   * @param string $plugin_id
   *   The condition plugin ID.
   * @param array $configuration
   *   The condition configuration (uri, logic, negate).
   * @param string $context_name
   *   The context name, "node" or "media".
   * @param \Drupal\Core\Entity\EntityInterface $entity
   *   The entity to evaluate.
   *
   * @return bool
   *   The result of execute(), negation applied.
   */
  protected function executeCondition(string $plugin_id, array $configuration, string $context_name, EntityInterface $entity): bool {
    /** @var \Drupal\Core\Condition\ConditionInterface $condition */
    $condition = $this->container->get('plugin.manager.condition')
      ->createInstance($plugin_id, $configuration);
    $condition->setContextValue($context_name, $entity);
    return (bool) $condition->execute();
  }

}
