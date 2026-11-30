<?php

namespace Drupal\termwithuri_condition_test\Form;

use Drupal\Core\Condition\ConditionManager;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Form\SubformState;
use Drupal\Core\State\StateInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Embeds a condition's configuration form, the way context_ui does.
 *
 * The configuration is kept in state under
 * "termwithuri_condition_test.<plugin id>".
 */
class ConditionConfigForm extends FormBase {

  /**
   * The condition plugin manager.
   *
   * @var \Drupal\Core\Condition\ConditionManager
   */
  protected $conditionManager;

  /**
   * The state service.
   *
   * @var \Drupal\Core\State\StateInterface
   */
  protected $state;

  /**
   * The condition being configured.
   *
   * @var \Drupal\Core\Condition\ConditionInterface
   */
  protected $condition;

  /**
   * Constructs the form.
   *
   * @param \Drupal\Core\Condition\ConditionManager $condition_manager
   *   The condition plugin manager.
   * @param \Drupal\Core\State\StateInterface $state
   *   The state service.
   */
  public function __construct(ConditionManager $condition_manager, StateInterface $state) {
    $this->conditionManager = $condition_manager;
    $this->state = $state;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('plugin.manager.condition'),
      $container->get('state')
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'termwithuri_condition_test_condition_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, $plugin_id = 'node_has_term') {
    $configuration = $this->state->get('termwithuri_condition_test.' . $plugin_id, []);
    $this->condition = $this->conditionManager->createInstance($plugin_id, $configuration);

    $form['#tree'] = TRUE;
    $form['condition'] = [];
    $subform_state = SubformState::createForSubform($form['condition'], $form, $form_state);
    $form['condition'] = $this->condition->buildConfigurationForm($form['condition'], $subform_state);
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Save'),
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state) {
    $subform_state = SubformState::createForSubform($form['condition'], $form, $form_state);
    $this->condition->validateConfigurationForm($form['condition'], $subform_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $subform_state = SubformState::createForSubform($form['condition'], $form, $form_state);
    $this->condition->submitConfigurationForm($form['condition'], $subform_state);
    $configuration = $this->condition->getConfiguration();
    $this->state->set('termwithuri_condition_test.' . $configuration['id'], $configuration);
    $this->messenger()->addStatus($this->t('Saved.'));
  }

}
