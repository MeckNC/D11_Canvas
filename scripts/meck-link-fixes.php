<?php

/**
 * @file
 * Replaces links that are broken on this site with the address that works.
 *
 * Usage:
 *   drush php:script scripts/meck-link-fixes.php -- --dry-run
 *   drush php:script scripts/meck-link-fixes.php
 *   drush cr
 *
 * The list is scripts/data/meck-link-fixes.yml: for this site, broken
 * address => the address to use, or "~unlink" to remove a dead link with no
 * replacement and keep its text ("(empty)" => "~unlink" for href=""). The site is the first part of the address
 * (aq-mecklenburgmeostage... is "aq"); --site=aq picks another entry.
 *
 * It reads the default revision of nodes, custom blocks, taxonomy terms and
 * menu links (text, link and Layout Builder fields, block settings inside
 * layouts included) and placed blocks' settings. Only the whole address is
 * replaced (with or without a closing slash), never part of a longer one.
 * It also updates links to pages that stay behind (1.2, Dec. 31, 2026;
 * lib/MeckImportRules.php): the policy pages go to www, and news and events
 * from before July 1, 2026 (scripts/data/meck-retired-pages.json, made by
 * meck-retired-pages.php) to the news or calendar site.
 *
 * No new revision is made. Safe to run again: a second run finds nothing.
 */

use Drupal\Core\Serialization\Yaml;
use Drupal\layout_builder\Section;

require_once __DIR__ . '/lib/MeckImportRules.php';
$rules = MeckImportRules::load();

$args = (array) ($extra ?? []);
$dry = in_array('--dry-run', $args, TRUE);
$site = explode('-', \Drupal::request()->getHost())[0];
foreach ($args as $arg) {
  if (str_starts_with((string) $arg, '--site=')) {
    $site = substr((string) $arg, 7);
  }
}
// 1.1: every data/meck-link-fixes*.yml list (later files add to earlier).
$list = [];
foreach (glob(__DIR__ . '/data/meck-link-fixes*.yml') ?: [] as $file) {
  $data = Yaml::decode(file_get_contents($file));
  $list = array_merge($list, (array) ($data['sites'][$site] ?? []));
}
// This site's live address, for links written as a path.
$live = ['county' => 'www.mecknc.gov', 'parks' => 'parkandrec.mecknc.gov', 'hlc' => 'hl.mecknc.gov', 'afm' => 'afm.mecknc.gov'];
foreach (json_decode((string) file_get_contents(__DIR__ . '/data/meo-sites.json'), TRUE)['sites'] as $s) {
  $live[$s['key']] = MeckImportRules::host($s['source']);
}
$host = $live[$site] ?? "$site.mecknc.gov";
$moved = 0;
$patterns = [];
foreach ($list as $from => $to) {
  $from = rtrim((string) $from, '/');
  // The whole address: not after more of an address, not before more of one.
  $patterns[$from] = ['~(?<![\w/.:-])' . preg_quote($from, '~') . '/?(?=["\'\s<>)]|$)~i', (string) $to];
}
$counts = array_fill_keys(array_keys($patterns), 0);

// 1.1 (Dec. 9, 2026): "~unlink" as the new address removes the link and
// keeps its text (a dead link with no replacement), and "(empty)" as the
// broken address means links with href="" (they go nowhere).
$unlinks = [];
foreach ($list as $from => $to) {
  if ((string) $to === '~unlink') {
    $from = (string) $from;
    $unlinks[$from] = $from === '(empty)'
      ? '~<a\b(?=[^>]*\shref=(["\'])\1)[^>]*>(.*?)</a>~is'
      : '~<a\b(?=[^>]*\shref=(["\'])' . preg_quote(htmlspecialchars($from, ENT_QUOTES | ENT_HTML5), '~') . '/?\1)[^>]*>(.*?)</a>~is';
    unset($patterns[rtrim($from, '/')]);
  }
}
$fix = static function (string $value, bool $link_field) use ($patterns, $unlinks, &$counts, $rules, $host, &$moved): string {
  $new = $rules->text($value, $host);
  if ($new !== $value) {
    $moved++;
    $value = $new;
  }
  foreach ($unlinks as $from => $pattern) {
    if (!$link_field && str_contains($value, '<a')) {
      $value = preg_replace_callback($pattern, static function (array $m) use ($from, &$counts): string {
        $counts[$from] = ($counts[$from] ?? 0) + 1;
        return $m[2];
      }, $value);
    }
  }
  foreach ($patterns as $from => [$pattern, $to]) {
    if (stripos($value, $from) === FALSE) {
      continue;
    }
    // A link field stores a path on this site as internal:/path.
    $new = ($link_field && str_starts_with($to, '/')) ? 'internal:' . $to : $to;
    $value = preg_replace_callback($pattern, static function () use ($new, $from, &$counts): string {
      $counts[$from]++;
      return $new;
    }, $value);
  }
  return $value;
};
$walk = static function ($item, bool $link_field = FALSE) use (&$walk, $fix) {
  if (is_string($item)) {
    return $fix($item, $link_field);
  }
  if (is_array($item)) {
    foreach ($item as $key => $child) {
      $item[$key] = $walk($child, $link_field && $key === 'uri' || $link_field && is_int($key));
    }
  }
  return $item;
};

$changed = [];
$manager = \Drupal::entityTypeManager();
foreach (['node', 'block_content', 'taxonomy_term', 'menu_link_content'] as $type) {
  if (!$manager->hasDefinition($type)) {
    continue;
  }
  $storage = $manager->getStorage($type);
  foreach (array_chunk($storage->getQuery()->accessCheck(FALSE)->execute(), 50) as $ids) {
    foreach ($storage->loadMultiple($ids) as $entity) {
      $dirty = FALSE;
      foreach ($entity->getTranslationLanguages() as $langcode => $language) {
        $translation = $entity->getTranslation($langcode);
        foreach ($translation->getFieldDefinitions() as $name => $definition) {
          $field_type = $definition->getType();
          if ($field_type === 'layout_section') {
            $sections = [];
            $touched = FALSE;
            foreach ($translation->get($name)->getSections() as $section) {
              $before = $section->toArray();
              $after = $walk($before);
              $touched = $touched || $after !== $before;
              $sections[] = Section::fromArray($after);
            }
            if ($touched) {
              $translation->set($name, $sections);
              $dirty = TRUE;
            }
          }
          elseif (in_array($field_type, ['text', 'text_long', 'text_with_summary', 'string', 'string_long', 'link'], TRUE)) {
            $before = $translation->get($name)->getValue();
            $after = $walk($before, $field_type === 'link');
            if ($after !== $before) {
              $translation->set($name, $after);
              $dirty = TRUE;
            }
          }
        }
      }
      if ($dirty) {
        $changed[] = "$type " . $entity->id() . ': ' . $entity->label();
        if (!$dry) {
          if ($entity instanceof \Drupal\Core\Entity\RevisionableInterface) {
            $entity->setNewRevision(FALSE);
          }
          $entity->setSyncing(TRUE);
          $entity->save();
        }
      }
    }
    $storage->resetCache($ids);
  }
}
foreach ($manager->getStorage('block')->loadMultiple() as $block) {
  $before = $block->get('settings');
  $after = $walk($before);
  if ($after !== $before) {
    $changed[] = 'placed block ' . $block->id();
    if (!$dry) {
      $block->set('settings', $after);
      $block->save();
    }
  }
}

foreach ($changed as $line) {
  echo '  ' . ($dry ? 'would fix ' : 'fixed ') . $line . "\n";
}
foreach ($counts as $from => $n) {
  echo "  $n x $from" . ($n ? '' : ' (not found: already fixed, or only in an unpublished draft)') . "\n";
}
echo "  $moved text(s) or link(s) with links to pages that stay behind\n";
echo ($dry ? 'Dry run: ' : 'Done: ') . count($changed) . ' item(s)' . ($dry ? ' would be fixed.' : ' fixed.') . "\n";
