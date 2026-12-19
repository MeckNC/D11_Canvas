<?php

declare(strict_types=1);

namespace Drupal\Tests\linkit_convert\Kernel;

use Drupal\file\Entity\File;
use Drupal\filter\Entity\FilterFormat;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\linkit_convert\LinkConverterInterface;
use Drupal\node\Entity\Node;
use Drupal\path_alias\Entity\PathAlias;
use Drupal\user\Entity\Role;
use Drupal\user\RoleInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the conversion of plain internal links to Linkit links.
 */
#[Group('linkit')]
#[RunTestsInSeparateProcesses]
class LinkConverterTest extends LinkConvertKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['language'];

  /**
   * Tests which links are converted in a text.
   */
  public function testConvertText(): void {
    $id = $this->target->id();
    $attributes = $this->linkitAttributes('node', $this->target->uuid());
    $aliasedAttributes = $this->linkitAttributes('node', $this->aliasedTarget->uuid());

    $cases = [
      'root-relative path' => ["/node/$id", TRUE, $attributes],
      'path without leading slash' => ["node/$id", TRUE, $attributes],
      'URL alias' => ['/about-us', TRUE, $aliasedAttributes],
      'encoded URL alias' => ['/about%2Dus', TRUE, $aliasedAttributes],
      'query and fragment' => ["/node/$id?page=2#comments", TRUE, $attributes],
      'absolute URL to this site' => ["http://localhost/node/$id", TRUE, $attributes],
      'protocol-relative URL to this site' => ["//localhost/node/$id", TRUE, $attributes],
      'absolute URL to another site' => ["https://example.com/node/$id", FALSE, ''],
      'missing entity' => ['/node/999', FALSE, ''],
      'path without entity' => ['/user/login', FALSE, ''],
      'non-canonical entity route' => ["/node/$id/edit", FALSE, ''],
      'front page' => ['/', FALSE, ''],
      'fragment only' => ['#top', FALSE, ''],
      'query only' => ['?page=1', FALSE, ''],
      'empty href' => ['', FALSE, ''],
      'mail link' => ['mailto:info@example.com', FALSE, ''],
      'phone link' => ['tel:+4912345', FALSE, ''],
      'javascript link' => ['javascript:alert(1)', FALSE, ''],
      'FTP link' => ["ftp://localhost/node/$id", FALSE, ''],
    ];
    foreach ($cases as $label => [$href, $converted, $expectedAttributes]) {
      $text = '<p><a href="' . $href . '">Link</a></p>';
      $result = $this->converter->convertText($text);
      if ($converted) {
        $this->assertSame('<p><a href="' . $href . '" ' . $expectedAttributes . '>Link</a></p>', $result['text'], $label);
        $this->assertCount(1, $result['links'], $label);
        $this->assertSame($href, $result['links'][0]['href'], $label);
        $this->assertNull($result['links'][0]['new_href'], $label);
      }
      else {
        $this->assertSame($text, $result['text'], $label);
        $this->assertSame([], $result['links'], $label);
      }
    }

    // Texts without links are returned as they are.
    $this->assertSame(['text' => 'No <b>links</b>', 'links' => []], $this->converter->convertText('No <b>links</b>'));

    // The other attributes and the content of a link are kept.
    $result = $this->converter->convertText('<a class="button" href="/node/' . $id . '" target="_blank"><strong>Link</strong></a>');
    $this->assertSame('<a class="button" href="/node/' . $id . '" target="_blank" ' . $attributes . '><strong>Link</strong></a>', $result['text']);
    $this->assertSame([
      'href' => '/node/' . $id,
      'new_href' => NULL,
      'entity_type' => 'node',
      'entity_id' => $id,
      'label' => 'Target page',
      'substitution' => 'canonical',
    ], $result['links'][0]);
  }

  /**
   * Tests additional URLs of the site.
   */
  public function testLocalUrls(): void {
    $id = $this->target->id();
    $attributes = $this->linkitAttributes('node', $this->target->uuid());
    $cases = [
      'host name' => [['www.example.com'], "https://www.example.com/node/$id", TRUE],
      'host name, other case' => [['www.example.com'], "https://WWW.Example.COM/node/$id", TRUE],
      'host name, protocol-relative' => [['www.example.com'], "//www.example.com/node/$id", TRUE],
      'host name with a suffix' => [['www.example.com'], "https://www.example.com.example.org/node/$id", FALSE],
      'host name in the path' => [['www.example.com'], "https://example.org/www.example.com/node/$id", FALSE],
      'base URL' => [['https://old.example.com/drupal/'], "https://old.example.com/drupal/node/$id", TRUE],
      'base URL, outside the base path' => [
        ['https://old.example.com/drupal/'],
        "https://old.example.com/node/$id",
        FALSE,
      ],
      'base URL, relative link' => [['https://old.example.com/drupal/'], "/drupal/node/$id", TRUE],
      'base path' => [['/drupal/'], "/drupal/node/$id", TRUE],
      'base path, similar prefix' => [['/drupal/'], "/drupal8/node/$id", FALSE],
      'longest base path wins' => [['/drupal', '/drupal/sub'], "/drupal/sub/node/$id", TRUE],
      'empty lines' => [['', '  '], "/node/$id", TRUE],
    ];
    foreach ($cases as $label => [$localUrls, $href, $converted]) {
      $text = '<a href="' . $href . '">Link</a>';
      $result = $this->converter->convertText($text, NULL, ['local_urls' => $localUrls]);
      $this->assertSame($converted ? '<a href="' . $href . '" ' . $attributes . '>Link</a>' : $text, $result['text'], $label);
    }
  }

  /**
   * Tests that excluded links and existing Linkit links are not changed.
   */
  public function testExcludedLinks(): void {
    $id = $this->target->id();
    $texts = [
      'existing Linkit link' => '<a href="/node/' . $id . '" data-entity-type="node" data-entity-uuid="' . $this->target->uuid() . '">Link</a>',
      'only entity type' => '<a href="/node/' . $id . '" data-entity-type="node">Link</a>',
      'ignore attribute' => '<a href="/node/' . $id . '" data-linkit-ignore>Link</a>',
      'ignored class' => '<a class="button no-linkit" href="/node/' . $id . '">Link</a>',
      'ignored attribute value' => '<a href="/node/' . $id . '" target="_blank">Link</a>',
      'inside an ignored element' => '<div class="external"><p><a href="/node/' . $id . '">Link</a></p></div>',
      'no href' => '<a name="anchor">Link</a>',
    ];
    $options = ['ignore_selector' => '.no-linkit, [target="_blank"], .external a'];
    foreach ($texts as $label => $text) {
      $result = $this->converter->convertText($text, NULL, $options);
      $this->assertSame($text, $result['text'], $label);
      $this->assertSame([], $result['links'], $label);
    }

    // Links not matching the selector are converted, e.g. a class that only
    // contains the ignored class.
    $texts = [
      '<a class="no-linkit-button" href="/node/' . $id . '">Link</a>',
      '<a href="/node/' . $id . '" target="_self">Link</a>',
    ];
    foreach ($texts as $text) {
      $this->assertCount(1, $this->converter->convertText($text, NULL, $options)['links'], $text);
    }

    // With an invalid selector, no link is converted.
    $this->assertNotNull($this->converter->validateSelector('a[href'));
    $this->assertNull($this->converter->validateSelector($options['ignore_selector']));
    $text = '<a href="/node/' . $id . '">Link</a>';
    $this->assertSame(['text' => $text, 'links' => []], $this->converter->convertText($text, NULL, ['ignore_selector' => 'a[href']));

    // Only the link that is not excluded is converted.
    $text = '<p><a href="/node/' . $id . '" data-linkit-ignore>Ignored</a> and <a href="/about-us">converted</a></p>';
    $result = $this->converter->convertText($text);
    $this->assertCount(1, $result['links']);
    $this->assertStringContainsString('<a href="/node/' . $id . '" data-linkit-ignore>Ignored</a>', $result['text']);
    $this->assertStringContainsString('<a href="/about-us" ' . $this->linkitAttributes('node', $this->aliasedTarget->uuid()) . '>converted</a>', $result['text']);
  }

  /**
   * Tests that links to managed files use the file substitution.
   */
  public function testFileLinks(): void {
    $file = File::create(['uri' => 'public://document.pdf']);
    $file->save();
    $href = $this->container->get('file_url_generator')->generateString('public://document.pdf');

    $result = $this->converter->convertText('<a href="' . $href . '">Document</a>');
    $this->assertSame('<a href="' . $href . '" ' . $this->linkitAttributes('file', $file->uuid(), 'file') . '>Document</a>', $result['text']);

    // Private files.
    $privateFile = File::create(['uri' => 'private://secret.pdf']);
    $privateFile->save();
    $result = $this->converter->convertText('<a href="/system/files/secret.pdf">Document</a>');
    $this->assertSame('<a href="/system/files/secret.pdf" ' . $this->linkitAttributes('file', $privateFile->uuid(), 'file') . '>Document</a>', $result['text']);

    // Files that are not managed are not converted.
    $href = $this->container->get('file_url_generator')->generateString('public://unmanaged.pdf');
    $result = $this->converter->convertText('<a href="' . $href . '">Document</a>');
    $this->assertSame([], $result['links']);
  }

  /**
   * Tests converting the text fields of an entity.
   */
  public function testConvertEntity(): void {
    $id = $this->target->id();
    $value = '<p>See <a href="/node/' . $id . '">the target</a>.</p>';
    $summary = '<p><a href="/about-us">About</a></p>';
    $node = Node::create([
      'type' => 'page',
      'title' => 'Source',
      'body' => [
        ['value' => $value, 'summary' => $summary, 'format' => 'linkit_html'],
        ['value' => $value, 'format' => 'other_html'],
      ],
    ]);
    $node->save();
    $revisionId = $node->getRevisionId();

    $this->assertSame(['page'], $this->converter->getTextFields()['node']['body']);
    $this->assertSame(['page'], $this->converter->getFieldBundles('node', ['body']));
    $this->assertSame([], $this->converter->getFieldBundles('node', ['missing_field']));
    $this->assertSame([(int) $this->target->id(), (int) $this->aliasedTarget->id(), (int) $node->id()], array_map('intval', $this->converter->getEntityIds('node')));
    $this->assertSame([(int) $node->id()], array_map('intval', $this->converter->getEntityIds('node', ['page'], $this->aliasedTarget->id())));
    $this->assertSame([], $this->converter->getEntityIds('node', ['article']));
    $this->assertCount(1, $this->converter->getEntityIds('node', [], NULL, 1));

    // A dry run reports the links without changing the entity.
    $rows = $this->converter->convertEntity($node, ['body'], ['linkit_html'], [], TRUE);
    $this->assertSame([
      [
        'entity_type' => 'node',
        'entity_id' => $node->id(),
        'label' => 'Source',
        'revision' => 'default',
        'langcode' => 'en',
        'field' => 'body',
        'href' => '/node/' . $id,
        'new_href' => NULL,
        'target' => 'node:' . $id,
        'target_label' => 'Target page',
        'status' => LinkConverterInterface::STATUS_CONVERT,
      ],
      [
        'entity_type' => 'node',
        'entity_id' => $node->id(),
        'label' => 'Source',
        'revision' => 'default',
        'langcode' => 'en',
        'field' => 'body',
        'href' => '/about-us',
        'new_href' => NULL,
        'target' => 'node:' . $this->aliasedTarget->id(),
        'target_label' => 'About us',
        'status' => LinkConverterInterface::STATUS_CONVERT,
      ],
    ], $rows);
    $node = $this->reloadNode($node);
    $this->assertSame($value, $node->get('body')->value);
    $this->assertSame($revisionId, $node->getRevisionId());

    // Fields that are not selected are not converted.
    $this->assertSame([], $this->converter->convertEntity($node, ['field_other'], ['linkit_html'], [], TRUE));

    // The conversion saves a new revision. Only the item with a text format
    // that has the Linkit filter enabled is changed.
    $rows = $this->converter->convertEntities('node', [$node->id()], ['body'], ['linkit_html']);
    $this->assertCount(2, $rows);
    $node = $this->reloadNode($node);
    $this->assertNotSame($revisionId, $node->getRevisionId());
    $this->assertSame('Converted internal links to Linkit links.', $node->getRevisionLogMessage());
    $this->assertSame('<p>See <a href="/node/' . $id . '" ' . $this->linkitAttributes('node', $this->target->uuid()) . '>the target</a>.</p>', $node->get('body')->value);
    $this->assertSame('<p><a href="/about-us" ' . $this->linkitAttributes('node', $this->aliasedTarget->uuid()) . '>About</a></p>', $node->get('body')->summary);
    $this->assertSame($value, $node->get('body')->get(1)->value);

    // Running it again changes nothing.
    $revisionId = $node->getRevisionId();
    $this->assertSame([], $this->converter->convertEntities('node', [$node->id()], ['body'], ['linkit_html']));
    $this->assertSame($revisionId, $this->reloadNode($node)->getRevisionId());

    // Text formats without the Linkit filter can be converted, too.
    $rows = $this->converter->convertEntities('node', [$node->id()], ['body'], ['linkit_html', 'other_html']);
    $this->assertCount(1, $rows);
    $this->assertStringContainsString($this->linkitAttributes('node', $this->target->uuid()), $this->reloadNode($node)->get('body')->get(1)->value);

    // The Linkit filter now renders the converted link with the URL alias
    // and the title of the linked entity.
    $this->installConfig(['user']);
    Role::load(RoleInterface::ANONYMOUS_ID)->grantPermission('access content')->save();
    $rendered = FilterFormat::load('linkit_html')->filters('linkit')
      ->process($this->reloadNode($node)->get('body')->summary, 'en')
      ->getProcessedText();
    $this->assertStringContainsString('href="/about-us"', $rendered);
    $this->assertStringContainsString('title="About us"', $rendered);
  }

  /**
   * Tests that all translations are converted with their URL aliases.
   */
  public function testTranslations(): void {
    $this->installConfig(['language']);
    ConfigurableLanguage::createFromLangcode('de')->save();
    PathAlias::create([
      'path' => '/node/' . $this->target->id(),
      'alias' => '/target-de',
      'langcode' => 'de',
    ])->save();

    $body = '<p><a href="/target-de">Target</a> <a href="/about-us">About</a></p>';
    $node = $this->createPage($body);
    $node->addTranslation('de', [
      'title' => 'Source DE',
      'body' => ['value' => $body, 'format' => 'linkit_html'],
    ])->save();

    $rows = $this->converter->convertEntity($this->reloadNode($node), ['body'], ['linkit_html']);
    $this->assertSame([
      ['en', 'Source', '/about-us', 'node:' . $this->aliasedTarget->id()],
      ['de', 'Source DE', '/target-de', 'node:' . $this->target->id()],
      ['de', 'Source DE', '/about-us', 'node:' . $this->aliasedTarget->id()],
    ], array_map(static fn (array $row): array => [$row['langcode'], $row['label'], $row['href'], $row['target']], $rows));

    $node = $this->reloadNode($node);
    // The German alias is no alias in English.
    $this->assertStringContainsString('<a href="/target-de">Target</a>', $node->get('body')->value);
    $this->assertStringContainsString('<a href="/target-de" ' . $this->linkitAttributes('node', $this->target->uuid()) . '>Target</a>', $node->getTranslation('de')->get('body')->value);
  }

  /**
   * Tests links with a URL language prefix.
   */
  public function testLanguagePrefix(): void {
    $this->installConfig(['language']);
    ConfigurableLanguage::createFromLangcode('de')->save();
    PathAlias::create([
      'path' => '/node/' . $this->target->id(),
      'alias' => '/target-de',
      'langcode' => 'de',
    ])->save();

    $id = $this->target->id();
    $cases = [
      'German alias in German' => ['/de/target-de', 'de', $this->target],
      'German alias in English' => ['/de/target-de', 'en', $this->target],
      'German alias, absolute URL' => ['http://localhost/de/target-de', 'en', $this->target],
      'German alias without prefix in English' => ['/target-de', 'en', NULL],
      'system path' => ["/de/node/$id", 'en', $this->target],
      'alias for all languages' => ['/de/about-us', 'de', $this->aliasedTarget],
      'front page' => ['/de', 'de', NULL],
      'unknown prefix' => ['/fr/target-de', 'de', NULL],
    ];
    foreach ($cases as $label => [$href, $langcode, $expected]) {
      $result = $this->converter->convertText('<a href="' . $href . '">Link</a>', $langcode);
      $this->assertSame($expected ? ['node:' . $expected->id()] : [], array_map(static fn (array $link): string => $link['entity_type'] . ':' . $link['entity_id'], $result['links']), $label);
    }

    // Without language detection from the URL, there is no prefix.
    $this->config('language.types')->set('negotiation.language_interface.enabled', ['language-selected' => 0])->save();
    $this->assertSame([], $this->converter->convertText('<a href="/de/target-de">Link</a>', 'de')['links']);
  }

  /**
   * Tests that the "changed" date is kept, unless disabled.
   */
  public function testKeepChanged(): void {
    $link = '<a href="/node/' . $this->target->id() . '">Link</a>';
    $node = $this->createPage($link, ['changed' => 1000]);
    $this->assertSame(1000, (int) $this->reloadNode($node)->getChangedTime());

    $node = $this->reloadNode($node);
    $this->converter->convertEntity($node, ['body'], ['linkit_html']);
    // The entity is no longer flagged as syncing after the save.
    $this->assertFalse($node->isSyncing());
    $node = $this->reloadNode($node);
    $this->assertStringContainsString('data-entity-uuid', $node->get('body')->value);
    $this->assertSame(1000, (int) $node->getChangedTime());

    $other = $this->createPage($link, ['changed' => 1000]);
    $this->converter->convertEntities('node', [$other->id()], ['body'], ['linkit_html'], ['keep_changed' => FALSE]);
    $this->assertSame((int) $this->container->get('datetime.time')->getRequestTime(), (int) $this->reloadNode($other)->getChangedTime());
  }

  /**
   * Tests that entities with a pending revision are reported, not changed.
   *
   * Without Content Moderation, the pending_revisions option has no effect.
   */
  public function testPendingRevision(): void {
    $value = '<p><a href="/node/' . $this->target->id() . '">Link</a></p>';
    $node = $this->createPage($value);
    $defaultRevisionId = $node->getRevisionId();

    // Create a pending (non-default) revision, like a draft of Content
    // Moderation.
    $node->setNewRevision();
    $node->isDefaultRevision(FALSE);
    $node->set('title', 'Source draft');
    $node->save();
    $pendingRevisionId = $node->getRevisionId();

    foreach ([[], ['pending_revisions' => TRUE]] as $options) {
      $rows = $this->converter->convertEntities('node', [$node->id()], ['body'], ['linkit_html'], $options);
      $this->assertCount(1, $rows);
      $this->assertSame(LinkConverterInterface::STATUS_SKIPPED_PENDING_REVISION, $rows[0]['status']);
      $this->assertSame('default', $rows[0]['revision']);
    }

    $storage = $this->container->get('entity_type.manager')->getStorage('node');
    $this->assertSame((string) $defaultRevisionId, (string) $this->reloadNode($node)->getRevisionId());
    $this->assertSame($value, $this->reloadNode($node)->get('body')->value);
    $this->assertSame((string) $pendingRevisionId, (string) $storage->getLatestRevisionId($node->id()));
  }

  /**
   * Tests the conversion when content is saved.
   */
  public function testConvertOnSave(): void {
    $id = $this->target->id();
    $link = '<a href="/node/' . $id . '">Link</a>';
    $converted = '<a href="/node/' . $id . '" ' . $this->linkitAttributes('node', $this->target->uuid()) . '>Link</a>';

    // The conversion is enabled by default.
    $this->installConfig(['linkit_convert']);
    $this->assertTrue($this->config('linkit_convert.settings')->get('convert_on_save'));

    $node = Node::create([
      'type' => 'page',
      'title' => 'Source',
      'body' => [
        ['value' => $link, 'summary' => $link, 'format' => 'linkit_html'],
        ['value' => $link, 'format' => 'other_html'],
        ['value' => '<a class="keep" href="/node/' . $id . '">Link</a>', 'format' => 'linkit_html'],
      ],
    ]);
    $node->save();
    // The entity is changed before it is saved, so no extra revision is
    // created.
    $this->assertSame($converted, $node->get('body')->value);
    $node = $this->reloadNode($node);
    $this->assertSame($converted, $node->get('body')->value);
    $this->assertSame($converted, $node->get('body')->summary);
    // Only text formats with the Linkit filter are converted.
    $this->assertSame($link, $node->get('body')->get(1)->value);
    $this->assertStringContainsString('data-entity-uuid', $node->get('body')->get(2)->value);

    // The settings are used.
    $this->config('linkit_convert.settings')
      ->set('ignore_selector', '.keep')
      ->set('local_urls', ['www.example.com'])
      ->save();
    $node = $this->createPage('<a class="keep" href="/node/' . $id . '">Link</a> <a href="https://www.example.com/node/' . $id . '">Link</a>');
    $this->assertSame('<a class="keep" href="/node/' . $id . '">Link</a> <a href="https://www.example.com/node/' . $id . '" ' . $this->linkitAttributes('node', $this->target->uuid()) . '>Link</a>', $this->reloadNode($node)->get('body')->value);

    // Existing content is converted when it is saved again.
    $this->setConvertOnSave(FALSE);
    $node = $this->createPage($link);
    $this->assertSame($link, $this->reloadNode($node)->get('body')->value);
    $this->setConvertOnSave(TRUE);
    $node = $this->reloadNode($node);
    $node->setTitle('Changed')->save();
    $this->assertSame($converted, $this->reloadNode($node)->get('body')->value);

    // Synchronized content, e.g. of a migration, is not changed.
    $node = Node::create([
      'type' => 'page',
      'title' => 'Migrated',
      'body' => ['value' => $link, 'format' => 'linkit_html'],
    ]);
    $node->setSyncing(TRUE);
    $node->save();
    $this->assertSame($link, $this->reloadNode($node)->get('body')->value);

    // The conversion of the bulk tool is not repeated on save.
    $this->assertSame(0, $this->converter->convertOnSave($this->reloadNode($node)->setSyncing(TRUE)));
    $this->assertSame(1, $this->converter->convertOnSave($this->reloadNode($node)));

    // Without a text format with the Linkit filter, nothing is converted.
    FilterFormat::load('linkit_html')->setFilterConfig('linkit', ['status' => FALSE])->save();
    $node = $this->createPage($link);
    $this->assertSame($link, $this->reloadNode($node)->get('body')->value);
  }

  /**
   * Tests the lists of text formats and supported modules.
   */
  public function testFormatsAndIntegrations(): void {
    $this->assertSame(['linkit_html' => 'Linkit HTML'], $this->converter->getLinkitFormats());
    $formats = $this->converter->getTextFormats();
    $this->assertArrayHasKey('linkit_html', $formats);
    $this->assertArrayHasKey('other_html', $formats);

    // Disabled text formats are not listed.
    FilterFormat::load('other_html')->disable()->save();
    $this->assertArrayNotHasKey('other_html', $this->converter->getTextFormats());

    $integrations = $this->converter->getIntegrations();
    $this->assertSame(['path_alias', 'file', 'redirect', 'content_moderation', 'pathologic'], array_keys($integrations));
    $this->assertTrue($integrations['path_alias']['installed']);
    $this->assertTrue($integrations['file']['installed']);
    $this->assertFalse($integrations['redirect']['installed']);
    $this->assertFalse($integrations['content_moderation']['installed']);
    $this->assertFalse($integrations['pathologic']['installed']);
    foreach ($integrations as $integration) {
      $this->assertNotEmpty($integration['label']);
      $this->assertNotEmpty($integration['description']);
    }
  }

}
