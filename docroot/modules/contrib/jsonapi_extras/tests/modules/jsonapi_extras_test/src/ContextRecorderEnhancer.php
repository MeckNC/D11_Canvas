<?php

declare(strict_types=1);

namespace Drupal\jsonapi_extras_test;

use Drupal\jsonapi_extras\Plugin\ResourceFieldEnhancerBase;
use Shaper\Util\Context;

/**
 * Test enhancer that records the context passed to transform().
 *
 * This is instantiated directly by tests (rather than discovered as a plugin)
 * so it can assert that ContentEntityDenormalizer forwards the field context to
 * enhancers during denormalization, for both single- and multi-value fields.
 */
class ContextRecorderEnhancer extends ResourceFieldEnhancerBase {

  /**
   * The context received by transform(), keyed by internal field name.
   *
   * @var array
   */
  public array $received = [];

  /**
   * {@inheritdoc}
   */
  public function getOutputJsonSchema() {
    return ['type' => 'object'];
  }

  /**
   * {@inheritdoc}
   */
  protected function doTransform($data, Context $context) {
    $field_name = $context->offsetExists('field_name') ? $context->offsetGet('field_name') : '_unknown';
    $this->received[$field_name] = [
      'entity_type' => $context->offsetExists('entity_type') ? $context->offsetGet('entity_type') : NULL,
      'bundle' => $context->offsetExists('bundle') ? $context->offsetGet('bundle') : NULL,
      'field_name' => $context->offsetExists('field_name') ? $context->offsetGet('field_name') : NULL,
    ];
    return $data;
  }

  /**
   * {@inheritdoc}
   */
  protected function doUndoTransform($data, Context $context) {
    return $data;
  }

}
