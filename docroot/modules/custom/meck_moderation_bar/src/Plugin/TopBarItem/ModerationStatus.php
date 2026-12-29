<?php

declare(strict_types=1);

namespace Drupal\meck_moderation_bar\Plugin\TopBarItem;

use Drupal\canvas\AutoSave\AutoSaveManager;
use Drupal\content_moderation\ModerationInformationInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Template\Attribute;
use Drupal\Core\Url;
use Drupal\layout_builder\LayoutTempstoreRepositoryInterface;
use Drupal\layout_builder\OverridesSectionStorageInterface;
use Drupal\layout_builder\Plugin\SectionStorage\OverridesSectionStorage;
use Drupal\layout_builder\Section;
use Drupal\layout_builder\SectionComponent;
use Drupal\layout_builder\SectionStorageInterface;
use Drupal\navigation\Attribute\TopBarItem;
use Drupal\navigation\EntityRouteHelper;
use Drupal\navigation\TopBarItemBase;
use Drupal\navigation\TopBarRegion;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Draft status and workflow controls for moderated content in the top bar.
 *
 * Replaces what the classic-toolbar "Tasks" tab of Moderation Sidebar did on
 * the old sites, which the Navigation top bar no longer shows:
 * - "View published" when looking at the newer draft (the red "Draft
 *   available" badge beside the status is MeckPageContext);
 * - "State: <latest state>", which opens Moderation Sidebar in the
 *   off-canvas panel to move the latest revision to the next state;
 * - on Layout Builder, "Unsaved layout changes" while the layout has edits
 *   that have not been saved yet (Layout Builder Plus hides core's message).
 */
#[TopBarItem(
  id: 'meck_moderation_status',
  region: TopBarRegion::Actions,
  label: new TranslatableMarkup('Moderation status'),
  weight: -10,
)]
final class ModerationStatus extends TopBarItemBase implements ContainerFactoryPluginInterface {

  use StringTranslationTrait;

  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    protected EntityRouteHelper $entityRouteHelper,
    protected EntityRepositoryInterface $entityRepository,
    protected ModerationInformationInterface $moderationInformation,
    protected RouteMatchInterface $routeMatch,
    protected AccountInterface $currentUser,
    protected LayoutTempstoreRepositoryInterface $layoutTempstore,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get(EntityRouteHelper::class),
      $container->get(EntityRepositoryInterface::class),
      $container->get('content_moderation.moderation_information'),
      $container->get('current_route_match'),
      $container->get('current_user'),
      $container->get('layout_builder.tempstore_repository'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    $build = [
      '#cache' => [
        'contexts' => ['route', 'user.permissions'],
      ],
    ];
    $cacheability = CacheableMetadata::createFromRenderArray($build);

    $entity = $this->entityRouteHelper->getContentEntityFromRoute();
    if (!$entity instanceof ContentEntityInterface || $entity->isNew() || !$this->moderationInformation->isModeratedEntity($entity)) {
      $cacheability->applyTo($build);
      return $build;
    }

    $type = $entity->getEntityTypeId();
    $route_name = (string) $this->routeMatch->getRouteName();
    $on_latest = $route_name === "entity.$type.latest_version";
    $on_layout = str_starts_with($route_name, "layout_builder.overrides.$type.");

    // The route can hold the published revision (canonical, Layout Builder)
    // or the draft (latest version). Work out both.
    $published = $this->entityRepository->getCanonical($type, $entity->id());
    $latest = $this->entityRepository->getActive($type, $entity->id());
    $cacheability->addCacheableDependency($entity);
    if ($published) {
      $cacheability->addCacheableDependency($published);
    }
    if ($latest) {
      $cacheability->addCacheableDependency($latest);
    }
    if (!$published instanceof ContentEntityInterface || !$latest instanceof ContentEntityInterface) {
      $cacheability->applyTo($build);
      return $build;
    }

    $pending = $this->moderationInformation->hasPendingRevision($published);
    $items = [];

    // 1. View published, on the draft. ("Draft available" is the red badge
    // beside the status since 1.1.0: MeckPageContext.)
    if ($on_latest) {
      $url = $published->toUrl();
      if ($url->access($this->currentUser)) {
        $items['published'] = $this->button(
          (string) $this->t('View published'),
          $url,
          'eye',
          (string) $this->t('View the version of this page visitors see'),
        );
      }
    }

    // 2. Workflow state, opening Moderation Sidebar to change it.
    if ($this->currentUser->hasPermission('use moderation sidebar')) {
      $state = $this->moderationInformation->getWorkflowForEntity($latest)
        ->getTypePlugin()
        ->getState((string) $latest->get('moderation_state')->value)
        ->label();
      $url = Url::fromRoute('moderation_sidebar.sidebar_latest', [
        'entity_type' => $type,
        'entity' => $entity->id(),
      ]);
      $title = $on_layout
        ? (string) $this->t('Change the publishing state of the latest saved version. Save the layout first to include unsaved layout changes.')
        : (string) $this->t('Change the publishing state of the latest version');
      $items['state'] = $this->button(
        (string) $this->t('State: @state', ['@state' => $state]),
        $url,
        'status',
        $title,
        [
          'class' => ['use-ajax', 'toolbar-icon-moderation-sidebar'],
          'data-dialog-type' => 'dialog',
          'data-dialog-renderer' => 'off_canvas',
        ],
      );
    }

    // 3. Newer changes in Canvas: this page shows the last saved version, which
    // on a new page is the sample text of its template.
    if ($route_name === "entity.$type.canonical" && \Drupal::hasService(AutoSaveManager::class)) {
      $cacheability->addCacheTags([AutoSaveManager::CACHE_TAG]);
      $url = Url::fromRoute('canvas.boot.entity', ['entity_type' => $type, 'entity' => $entity->id()]);
      if (!\Drupal::service(AutoSaveManager::class)->getAutoSaveEntity($published, TRUE)->isEmpty() && $this->changedInCanvas($entity) && $url->access($this->currentUser)) {
        $items['canvas'] = $this->button(
          (string) $this->t('Newer draft in Canvas'),
          $url,
          'pencil',
          (string) $this->t('This page shows the last saved version. Your newer changes are in Canvas. Open them there.'),
        );
      }
    }

    // 4. Unsaved Layout Builder changes.
    if ($on_layout) {
      // Depends on the layout tempstore, which has no cache tag.
      $cacheability->setCacheMaxAge(0);
      $storage = $this->routeMatch->getParameter('section_storage');
      if ($storage instanceof SectionStorageInterface && $this->hasUnsavedChanges($storage, $latest)) {
        $items['unsaved'] = [
          '#type' => 'html_tag',
          '#tag' => 'span',
          '#value' => $this->t('Unsaved layout changes'),
          '#attributes' => [
            'class' => ['meck-moderation-bar__unsaved'],
            'title' => $this->t('This layout has changes that are not saved yet. Use Save to keep them.'),
          ],
        ];
      }
    }

    if ($items) {
      $build['bar'] = [
        '#type' => 'container',
        '#attributes' => ['class' => ['meck-moderation-bar']],
      ] + $items;
      $build['#attached']['library'][] = 'meck_moderation_bar/top_bar';
    }
    $cacheability->applyTo($build);
    return $build;
  }

  /**
   * One Navigation toolbar button rendered as a link.
   */
  protected function button(string $text, Url $url, string $icon, string $title, array $attributes = []): array {
    $attributes += ['title' => $title];
    $generated = $url->toString(TRUE);
    $attributes['href'] = $generated->getGeneratedUrl();
    return [
      '#cache' => [
        'contexts' => $generated->getCacheContexts(),
        'tags' => $generated->getCacheTags(),
        'max-age' => $generated->getCacheMaxAge(),
      ],
      '#type' => 'component',
      '#component' => 'navigation:toolbar-button',
      '#props' => [
        'text' => $text,
        'html_tag' => 'a',
        'icon' => ['icon_id' => $icon],
        'attributes' => new Attribute($attributes),
      ],
    ];
  }


  /**
   * Whether the layout being edited differs from the saved one.
   *
   * Opening Layout Builder always puts a copy of the layout in the tempstore
   * (core's PrepareLayout), so "a copy exists" said "Unsaved layout changes"
   * right after a save (1.1.1: only a copy whose sections differ counts).
   *
   * 1.1.2: Layout Builder Plus swaps in its own storage
   * (NestedAwareOverridesSectionStorage), which implements core's overrides
   * interface but does not extend core's OverridesSectionStorage class, so
   * the 1.1.1 class check failed and every copy counted as changed. The
   * interface is checked now. Layout Builder Plus also gives each section an
   * id of its own (third-party setting lb_plus.uuid) the first time a layout
   * is opened; those ids are left out of the comparison.
   */
  protected function hasUnsavedChanges(SectionStorageInterface $storage, ContentEntityInterface $saved): bool {
    if (!$this->layoutTempstore->has($storage)) {
      return FALSE;
    }
    $field_name = OverridesSectionStorage::FIELD_NAME;
    if (!$storage instanceof OverridesSectionStorageInterface || !$saved->hasField($field_name)) {
      return TRUE;
    }
    $editing = static::normalize($this->layoutTempstore->get($storage)->getSections());
    $stored = static::normalize($saved->get($field_name)->getSections());
    if (!$stored) {
      // Not overridden yet: the copy starts from the content type's default
      // layout (or is still empty). Either is unchanged.
      $defaults = static::normalize($storage->getDefaultSectionStorage()->getSections());
      return $editing && $editing != $defaults;
    }
    return $editing != $stored;
  }

  /**
   * Sections as plain arrays, without Layout Builder Plus section ids.
   *
   * Nested layouts (Layout Builder Plus layout blocks) keep their sections
   * in the block configuration, as Section objects or arrays; those are
   * normalized the same way.
   */
  public static function normalize(mixed $value): mixed {
    if ($value instanceof Section || $value instanceof SectionComponent) {
      $value = $value->toArray();
    }
    if (!is_array($value)) {
      return $value;
    }
    if (isset($value['third_party_settings']['lb_plus']) && is_array($value['third_party_settings']['lb_plus'])) {
      unset($value['third_party_settings']['lb_plus']['uuid']);
      if (!$value['third_party_settings']['lb_plus']) {
        unset($value['third_party_settings']['lb_plus']);
      }
    }
    return array_map(static::normalize(...), $value);
  }

  /**
   * Whether the copy in Canvas reads differently from the saved version.
   *
   * Without the publishing checks nothing can tell, and any copy counts.
   */
  private function changedInCanvas(ContentEntityInterface $entity): bool {
    $runner = 'meck_publish_checks.runner';
    return $entity->getEntityTypeId() !== 'node' || !\Drupal::hasService($runner) || \Drupal::service($runner)->changedInCanvas((int) $entity->id());
  }

}
