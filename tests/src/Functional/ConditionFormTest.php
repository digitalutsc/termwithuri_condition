<?php

namespace Drupal\Tests\termwithuri_condition\Functional;

use Drupal\Component\Serialization\Json;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\taxonomy\Entity\Term;
use Drupal\taxonomy\Entity\Vocabulary;
use Drupal\taxonomy\TermInterface;
use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the conditions' configuration form and the block form alter.
 *
 * The test module embeds a condition's configuration form the way context_ui
 * does (context isn't available to the CI image).
 *
 * @group termwithuri_condition
 */
#[RunTestsInSeparateProcesses]
class ConditionFormTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'block',
    'node',
    'taxonomy',
    'link',
    'termwithuri_condition',
    'termwithuri_condition_test',
  ];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Terms keyed by name.
   *
   * @var \Drupal\taxonomy\TermInterface[]
   */
  protected array $terms = [];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    Vocabulary::create(['vid' => 'islandora_models', 'name' => 'Models'])
      ->save();
    FieldStorageConfig::create([
      'field_name' => 'field_external_uri',
      'entity_type' => 'taxonomy_term',
      'type' => 'link',
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_external_uri',
      'entity_type' => 'taxonomy_term',
      'bundle' => 'islandora_models',
      'label' => 'External URI',
    ])->save();

    $this->createTerm('Image', 'http://purl.org/coar/resource_type/c_c513');
    $this->createTerm('Collection', 'http://purl.org/dc/dcmitype/Collection');
    $this->createTerm('Imagery without URI');
    $this->createTerm('Hidden image', 'https://example.com/hidden', FALSE);

    $this->drupalLogin($this->drupalCreateUser([
      'administer site configuration',
      'administer blocks',
      'access content',
    ]));
  }

  /**
   * Creates a model term.
   *
   * @param string $name
   *   The term name.
   * @param string|null $uri
   *   The external URI.
   * @param bool $published
   *   Whether the term is published.
   *
   * @return \Drupal\taxonomy\TermInterface
   *   The term.
   */
  protected function createTerm(string $name, ?string $uri = NULL, bool $published = TRUE): TermInterface {
    $term = Term::create([
      'vid' => 'islandora_models',
      'name' => $name,
      'field_external_uri' => $uri ? ['uri' => $uri] : [],
      'status' => $published,
    ]);
    $term->save();
    $this->terms[$name] = $term;
    return $term;
  }

  /**
   * Returns a term's autocomplete label, "Name (tid)".
   *
   * @param string $name
   *   The term name.
   *
   * @return string
   *   The label.
   */
  protected function label(string $name): string {
    return $name . ' (' . $this->terms[$name]->id() . ')';
  }

  /**
   * Sets a condition's stored configuration.
   *
   * @param string $plugin_id
   *   The condition plugin ID.
   * @param array $configuration
   *   The configuration.
   */
  protected function setConfiguration(string $plugin_id, array $configuration): void {
    $this->container->get('state')
      ->set('termwithuri_condition_test.' . $plugin_id, $configuration);
  }

  /**
   * Gets a condition's stored configuration.
   *
   * @param string $plugin_id
   *   The condition plugin ID.
   *
   * @return array
   *   The configuration.
   */
  protected function getConfiguration(string $plugin_id): array {
    $state = $this->container->get('state');
    $state->resetCache();
    return $state->get('termwithuri_condition_test.' . $plugin_id, []);
  }

  /**
   * Picking terms stores their URIs; the form shows them again.
   */
  public function testConfigureCondition(): void {
    foreach (['node_has_term', 'media_has_term', 'parent_node_has_term'] as $plugin_id) {
      $this->drupalGet('termwithuri-condition-test/' . $plugin_id);
      $this->assertSession()->statusCodeEquals(200);
      $this->assertSession()->fieldValueEquals('condition[term]', '');
      $this->assertSession()->checkboxChecked('edit-condition-logic-and');
      $this->submitForm([
        'condition[term]' => $this->label('Image') . ', ' . $this->label('Collection'),
        'condition[logic]' => 'or',
        'condition[negate]' => TRUE,
      ], 'Save');
      $this->assertSession()->pageTextContains('Saved.');

      $configuration = $this->getConfiguration($plugin_id);
      $this->assertSame('http://purl.org/coar/resource_type/c_c513,http://purl.org/dc/dcmitype/Collection', $configuration['uri']);
      $this->assertSame('or', $configuration['logic']);
      $this->assertTrue((bool) $configuration['negate']);

      $this->drupalGet('termwithuri-condition-test/' . $plugin_id);
      $this->assertSession()->fieldValueEquals('condition[term]', $this->label('Image') . ', ' . $this->label('Collection'));
      $this->assertSession()->checkboxChecked('edit-condition-logic-or');
      $this->assertSession()->checkboxChecked('condition[negate]');

      // Clearing the terms clears the URIs.
      $this->submitForm(['condition[term]' => ''], 'Save');
      $this->assertNull($this->getConfiguration($plugin_id)['uri']);
    }
  }

  /**
   * A term without a URI can't be picked.
   */
  public function testTermWithoutUriRejected(): void {
    $this->drupalGet('termwithuri-condition-test/node_has_term');
    $this->submitForm([
      'condition[term]' => $this->label('Imagery without URI'),
    ], 'Save');
    $this->assertSession()->pageTextNotContains('Saved.');
    $this->assertSession()->pageTextContains('The referenced entity (taxonomy_term: ' . $this->terms['Imagery without URI']->id() . ') does not exist.');
    $this->assertSame([], $this->getConfiguration('node_has_term'));
  }

  /**
   * The form opens when a configured URI has no term.
   *
   * Contexts are exported between sites, so a configured URI may have no
   * term on this site (e.g. the Getty AAT "collection" URI of the
   * "collection" context), or its term may have been deleted.
   */
  public function testConfiguredUriWithoutTerm(): void {
    $this->terms['Collection']->delete();
    $missing_uris = [
      'https://example.com/no-such-term',
      'http://purl.org/dc/dcmitype/Collection',
    ];
    foreach ($missing_uris as $missing) {
      $this->setConfiguration('node_has_term', [
        'uri' => $missing . ',http://purl.org/coar/resource_type/c_c513',
        'logic' => 'or',
      ]);
      $this->drupalGet('termwithuri-condition-test/node_has_term');
      $this->assertSession()->statusCodeEquals(200);
      $this->assertSession()->fieldValueEquals('condition[term]', $this->label('Image'));

      $this->setConfiguration('node_has_term', [
        'uri' => 'http://purl.org/coar/resource_type/c_c513,' . $missing,
        'logic' => 'or',
      ]);
      $this->drupalGet('termwithuri-condition-test/node_has_term');
      $this->assertSession()->statusCodeEquals(200);
      $this->assertSession()->fieldValueEquals('condition[term]', $this->label('Image'));
    }

    // Saving the form keeps only the URIs that have a term.
    $this->submitForm([], 'Save');
    $this->assertSame('http://purl.org/coar/resource_type/c_c513', $this->getConfiguration('node_has_term')['uri']);
  }

  /**
   * The term autocomplete offers only published terms with a URI.
   */
  public function testAutocomplete(): void {
    $this->drupalGet('termwithuri-condition-test/node_has_term');
    $path = $this->assertSession()->elementExists('css', 'input[name="condition[term]"]')
      ->getAttribute('data-autocomplete-path');
    $this->assertNotEmpty($path);

    $labels = array_column(Json::decode($this->drupalGet($path, [
      'query' => ['q' => 'Ima'],
    ])), 'label');
    $this->assertSame(['Image'], $labels);
  }

  /**
   * The conditions are not offered in the block visibility settings.
   */
  public function testBlockFormAlter(): void {
    $this->drupalGet('admin/structure/block/add/system_powered_by_block/stark');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->fieldExists('visibility[request_path][pages]');
    foreach (['node_has_term', 'media_has_term', 'parent_node_has_term'] as $plugin_id) {
      $this->assertSession()->fieldNotExists("visibility[$plugin_id][negate]");
    }
  }

}
