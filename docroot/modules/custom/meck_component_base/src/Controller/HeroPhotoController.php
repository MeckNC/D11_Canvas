<?php

declare(strict_types=1);

namespace Drupal\meck_component_base\Controller;

use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\meck_component_base\HeroPhoto;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Sends a hero photo the first time a browser asks for it (1.10.0).
 *
 * After that the file is there and the web server sends it.
 */
final class HeroPhotoController implements ContainerInjectionInterface {

  public function __construct(protected HeroPhoto $photo) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self($container->get('meck_component_base.hero_photo'));
  }

  /**
   * The photo; from Acquia DAM itself when it cannot be copied.
   */
  public function send(Request $request, string $name): Response {
    $address = $request->query->all()['from'] ?? '';
    $token = $request->query->all()['token'] ?? '';
    if (!is_string($address) || !is_string($token) || !$this->photo->valid($name, $address, $token)) {
      throw new NotFoundHttpException();
    }
    $photo = $this->photo->get($name, $address);
    return $photo === NULL
      ? new Response('', 302, ['Location' => $address, 'Cache-Control' => 'no-cache, private'])
      : new Response($photo, 200, ['Content-Type' => 'image/webp', 'Cache-Control' => 'public, max-age=1209600']);
  }

}
