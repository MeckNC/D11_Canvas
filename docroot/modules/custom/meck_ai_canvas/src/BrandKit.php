<?php

declare(strict_types=1);

namespace Drupal\meck_ai_canvas;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\meck_colors\Palette;

/**
 * Puts the site's Meck palette in the Canvas Brand Kit (A04).
 *
 * The variable names are the palette's own (--meck-county-2027-teal), so a
 * component is right with either stylesheet. Colors that a developer added
 * by hand are left alone, and none is deleted: a component may use it.
 */
final class BrandKit {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly Palette $palette,
  ) {}

  /**
   * Adds and updates the colors.
   *
   * @return int
   *   How many changed.
   */
  public function sync(): int {
    $group = $this->palette->defaultGroupId();
    if ($group === NULL || !$this->entityTypeManager->hasDefinition('color')) {
      return 0;
    }
    $storage = $this->entityTypeManager->getStorage('color');
    $have = $names = [];
    foreach ($storage->loadMultiple() as $color) {
      $have[$color->get('cssVariable')] = $color;
      $names[$color->get('name')] = $color->get('cssVariable');
    }
    $changed = 0;
    $weight = 0;
    foreach ($this->palette->colors($group) as $key => $color) {
      $variable = substr((string) $this->palette->cssVar("$group/$key"), 4, -1);
      $hex = strtolower($color->getHex());
      if (!preg_match('/^#[0-9a-f]{6}$/', $hex) || !str_starts_with($variable, '--')) {
        continue;
      }
      $name = (string) $color->label();
      if (($names[$name] ?? $variable) !== $variable) {
        $name .= ' (County)';
      }
      $values = [
        'name' => $name,
        'cssVariable' => $variable,
        'value' => [
          'colorSpace' => 'srgb',
          'components' => array_map(static fn(string $c): float => round(hexdec($c) / 255, 4), str_split(substr($hex, 1), 2)),
          'alpha' => 1.0,
          'hex' => $hex,
        ],
        'displayFormat' => 'hex',
        'weight' => $weight++,
      ];
      $entity = $have[$variable] ?? NULL;
      if ($entity && $entity->get('name') === $name && ($entity->get('value')['hex'] ?? '') === $hex) {
        continue;
      }
      $entity ??= $storage->create($values);
      foreach ($values as $property => $value) {
        $entity->set($property, $value);
      }
      $entity->save();
      $changed++;
    }
    return $changed;
  }

}
