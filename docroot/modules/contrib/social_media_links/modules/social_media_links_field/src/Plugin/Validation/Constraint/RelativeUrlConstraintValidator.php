<?php

declare(strict_types=1);

namespace Drupal\social_media_links_field\Plugin\Validation\Constraint;

use Drupal\Component\Utility\UrlHelper;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Field\FieldItemInterface;
use Drupal\Core\Render\RenderContext;
use Drupal\Core\Render\RendererInterface;
use Drupal\social_media_links\PlatformInterface;
use Drupal\social_media_links\SocialMediaLinksPlatformManager;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

/**
 * Validates the social_media_relative_url constraint.
 */
final class RelativeUrlConstraintValidator extends ConstraintValidator implements ContainerInjectionInterface {

  /**
   * The URL prefix of each platform, keyed by platform ID.
   *
   * @var string[]|null
   */
  private ?array $urlPrefixes = NULL;

  /**
   * Constructs a RelativeUrlConstraintValidator object.
   *
   * @param \Drupal\social_media_links\SocialMediaLinksPlatformManager $platformManager
   *   The platform plugin manager.
   * @param \Drupal\Core\Render\RendererInterface $renderer
   *   The renderer.
   */
  public function __construct(
    private SocialMediaLinksPlatformManager $platformManager,
    private RendererInterface $renderer,
  ) {
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new self(
      $container->get('plugin.manager.social_media_links.platform'),
      $container->get('renderer'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function validate(mixed $item, Constraint $constraint): void {
    if (!$item instanceof FieldItemInterface || !$constraint instanceof RelativeUrlConstraint) {
      return;
    }

    // A field item stores its values in one of two ways: a single platform
    // and value pair (select widget), or a list of values keyed by platform
    // (default widget).
    if ($this->isAbsoluteUrl($item->get('platform')->getValue(), $item->get('value')->getValue())) {
      $this->context->buildViolation($constraint->message, ['%value' => $item->get('value')->getValue()])
        ->atPath('value')
        ->addViolation();
    }

    $platform_values = $item->get('platform_values')->getValue();
    if (!is_array($platform_values)) {
      return;
    }
    foreach ($platform_values as $platform_id => $platform_value) {
      $value = is_array($platform_value) ? ($platform_value['value'] ?? NULL) : NULL;
      if ($this->isAbsoluteUrl($platform_id, $value)) {
        $this->context->buildViolation($constraint->message, ['%value' => $value])
          ->atPath('platform_values')
          ->addViolation();
      }
    }
  }

  /**
   * Checks whether a value is a full URL for a platform with a URL prefix.
   *
   * Mirrors PlatformBase::validateValue(). Platforms without a URL prefix,
   * such as the website platform, expect a full URL and are not checked.
   *
   * @param mixed $platform_id
   *   The platform ID.
   * @param mixed $value
   *   The value entered for the platform.
   *
   * @return bool
   *   TRUE if the value is a URL and the platform prepends a URL prefix.
   */
  private function isAbsoluteUrl(mixed $platform_id, mixed $value): bool {
    if (!is_string($value) || $value === '' || (!is_string($platform_id) && !is_int($platform_id))) {
      return FALSE;
    }
    return !empty($this->getUrlPrefixes()[$platform_id]) && UrlHelper::isExternal($value);
  }

  /**
   * Gets the URL prefix of every platform.
   *
   * @return string[]
   *   The URL prefixes, keyed by platform ID.
   */
  private function getUrlPrefixes(): array {
    if ($this->urlPrefixes === NULL) {
      // Some platforms generate their prefix (the contact platform uses the
      // site URL). Collect the prefixes in their own render context, so that
      // the cacheability metadata of a generated URL does not leak into the
      // response of an API request.
      $this->urlPrefixes = $this->renderer->executeInRenderContext(new RenderContext(), function (): array {
        $prefixes = [];
        foreach ($this->platformManager->getPlatforms() as $platform_id => $platform) {
          if (($platform['instance'] ?? NULL) instanceof PlatformInterface) {
            $prefixes[$platform_id] = (string) $platform['instance']->getUrlPrefix();
          }
        }
        return $prefixes;
      });
    }
    return $this->urlPrefixes;
  }

}
