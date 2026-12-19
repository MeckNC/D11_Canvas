<?php

namespace Drupal\social_media_links\Plugin\Config\Schema;

use Drupal\Core\Config\Schema\Sequence;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\TypedData\DataDefinitionInterface;

/**
 * Defines a configuration element for the platforms of a block.
 *
 * This is a sequence keyed by platform plugin ID. Its only purpose is to set
 * the name of the platform as the label of each item, so that the platforms can
 * be told apart in the configuration translation form.
 */
final class Platforms extends Sequence {

  /**
   * {@inheritdoc}
   */
  protected function getElementDefinition($key): DataDefinitionInterface {
    $value = $this->value[$key] ?? NULL;

    $definition = $this->definition['sequence'];
    $label = $this->getPlatformName((string) $key);
    if ($label !== NULL) {
      $definition['label'] = $label;
    }

    return $this->buildDataDefinition($definition, $value, $key);
  }

  /**
   * Gets the untranslated name of a platform.
   *
   * @param string $platform_id
   *   The platform plugin ID.
   *
   * @return string|null
   *   The platform name, or NULL if there is no platform with this ID. It is
   *   untranslated because schema labels are translated when they are shown.
   */
  private function getPlatformName(string $platform_id): ?string {
    /** @var \Drupal\social_media_links\SocialMediaLinksPlatformManager $platform_manager */
    $platform_manager = \Drupal::service('plugin.manager.social_media_links.platform');
    $name = $platform_manager->getDefinition($platform_id, FALSE)['name'] ?? NULL;

    if ($name instanceof TranslatableMarkup) {
      return $name->getUntranslatedString();
    }
    return $name === NULL ? NULL : (string) $name;
  }

}
