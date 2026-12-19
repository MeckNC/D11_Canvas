<?php

namespace Drupal\asset_injector\Hook;

use Drupal\Core\Asset\LibrariesDirectoryFileFinder;
use Drupal\Core\Asset\LibraryDiscoveryInterface;
use Drupal\Core\Extension\Requirement\RequirementSeverity;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Hook implementations for the Ace editor library.
 *
 * The Ace editor is loaded from a libraries directory when the site has it
 * there, and otherwise from the CDN, with Sub-resource Integrity, as defined
 * in asset_injector.libraries.yml.
 */
class AceEditorHooks {

  use StringTranslationTrait;

  /**
   * Local Ace editor scripts, relative to a libraries directory.
   *
   * The first script that exists is used:
   * - ace-builds/src-min-noconflict/ace.js: ajaxorg/ace-builds, in the
   *   version the site needs.
   * - ace/src-min-noconflict/ace.js: the vardot/ace Composer package, or
   *   ajaxorg/ace-builds installed as "ace".
   * - ace/ace.js: the contents of src-min-noconflict copied to /libraries/ace,
   *   as for the ace_editor module.
   */
  const LOCAL_SCRIPTS = [
    'ace-builds/src-min-noconflict/ace.js',
    'ace/src-min-noconflict/ace.js',
    'ace/ace.js',
  ];

  /**
   * Constructs the hook implementations.
   *
   * @param \Drupal\Core\Asset\LibrariesDirectoryFileFinder $librariesDirectoryFileFinder
   *   The libraries directory file finder.
   * @param \Drupal\Core\Asset\LibraryDiscoveryInterface $libraryDiscovery
   *   The library discovery service.
   * @param string $appRoot
   *   The Drupal root.
   */
  public function __construct(
    protected LibrariesDirectoryFileFinder $librariesDirectoryFileFinder,
    protected LibraryDiscoveryInterface $libraryDiscovery,
    #[Autowire(param: 'app.root')]
    protected string $appRoot,
  ) {}

  /**
   * Implements hook_library_info_alter().
   *
   * Replaces the Ace editor files from the CDN with a local copy, if the site
   * has one. Libraries are cached, so caches must be rebuilt after the local
   * copy is added or removed.
   */
  #[Hook('library_info_alter')]
  public function libraryInfoAlter(array &$libraries, string $extension): void {
    if ($extension !== 'asset_injector' || !isset($libraries['ace-editor'])) {
      return;
    }
    $script = $this->findLocalScript();
    if ($script === NULL) {
      return;
    }

    $library = &$libraries['ace-editor'];
    // Ace loads its modes and its worker from the same directory as needed,
    // so the local copy only needs its main script. It must load before the
    // module's script that uses it.
    $library['js'] = ['/' . $script => ['minified' => TRUE]] + array_filter(
      $library['js'] ?? [],
      fn(array $options) => ($options['type'] ?? 'file') !== 'external',
    );
    // The version is added to the file URLs, so it must change when the local
    // file does. A hash is the same on every web server; a modification time
    // might not be.
    $hash = hash_file('xxh128', $this->appRoot . '/' . $script);
    if ($hash) {
      $library['version'] = substr($hash, 0, 12);
    }
    // The base path is relative to the Drupal base path, which only the
    // browser knows.
    $library['drupalSettings']['assetInjector']['ace'] = [
      'basePath' => dirname($script),
      'useWorker' => TRUE,
    ];
  }

  /**
   * Implements hook_runtime_requirements().
   */
  #[Hook('runtime_requirements')]
  public function runtimeRequirements(): array {
    $library = $this->libraryDiscovery->getLibraryByName('asset_injector', 'ace-editor');
    $base_path = $library['drupalSettings']['assetInjector']['ace']['basePath'] ?? NULL;

    return [
      'asset_injector_ace' => [
        'title' => $this->t('Asset Injector: Ace editor'),
        'value' => $base_path ? $this->t('Local library') : $this->t('CDN'),
        'description' => $base_path
          ? $this->t('Loaded from %path.', ['%path' => '/' . $base_path])
          : $this->t('Loaded from cdnjs.cloudflare.com, without syntax checking. To load the Ace editor from this site, install it in the libraries directory as described in the Asset Injector README.'),
        'severity' => RequirementSeverity::Info,
      ],
    ];
  }

  /**
   * Finds the local Ace editor script.
   *
   * @return string|null
   *   The script path relative to the Drupal root, or NULL if there is none.
   */
  protected function findLocalScript(): ?string {
    foreach (static::LOCAL_SCRIPTS as $candidate) {
      $script = $this->librariesDirectoryFileFinder->find($candidate);
      if ($script !== FALSE) {
        return $script;
      }
    }
    return NULL;
  }

}
