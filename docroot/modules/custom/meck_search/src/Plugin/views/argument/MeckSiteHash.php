<?php

namespace Drupal\meck_search\Plugin\views\argument;

use Drupal\meck_search\SiteScope;
use Drupal\search_api\Plugin\views\argument\SearchApiStandard;

/**
 * Defines a contextual filter for site hashes.
 *
 * @ingroup views_argument_handlers
 *
 * @ViewsArgument("meck_site_hash")
 */
class MeckSiteHash extends SearchApiStandard {

  /**
   * 1.8.3 (Mike, Dec. 8, 2026): "all" is never Views' skip value here.
   *
   * The default value for "every site" is "all", Views' exception value,
   * so Views skipped query() and none of its filters reached the search:
   * not "This site only", not the current-sites filter, not the term-page
   * filter. query() decides the sites itself (SiteScope), so it always runs.
   */
  public function isException($arg = NULL) {
    return FALSE;
  }

  /**
   * {@inheritdoc}
   */
  public function query($group_by = FALSE) {
    // 1.9.1 (Mike, Dec. 10, 2026): an events block's Event Categories, handed
    // over here (not as the view's category argument) so its Departments add
    // Calendar events to them rather than narrowing them.
    $categories = SiteScope::categoriesFor($this->view);
    $field = SiteScope::categoryField((string) $this->view->id());
    if ($this->view->id() === 'search') {
      // 1.8.0 (Mike, Dec. 7, 2026): bare taxonomy term pages are not search
      // results (the same terms were listed once per site).
      $this->query->addCondition('search_api_datasource', 'entity:taxonomy_term', '<>');
      // "Search this site only": the site's own pages.
      if (SiteScope::searchThisSite() && ($own = SiteScope::own()) !== '') {
        $this->query->addCondition('hash', [$own], 'IN');
        $this->addCategories($categories, $field);
        return;
      }
    }
    // Which sites: Listing settings, through \Drupal\meck_search\SiteScope.
    // 1.9.5: a caller that sorts out the sites itself (the services listing's
    // saved copy) asks for every site, whatever Listing settings say.
    $sites = !empty($this->view->meck_all_sites) ? NULL : SiteScope::forView($this->view->id());
    if ($sites === NULL) {
      // 1.8.2: every site means the sites on this platform, so old items
      // left in the index under earlier site ids never show.
      $current = SiteScope::currentSites();
      if ($current) {
        $this->query->addCondition('hash', $current, 'IN');
      }
      $this->addCategories($categories, $field);
      return;
    }
    // Dec. 5, 2026: on a department site, County News and Calendar items
    // only when tagged with the site's (or the block's) departments.
    $departments = SiteScope::departmentsFor($this->view);
    $index = method_exists($this->query, 'getIndex') ? $this->query->getIndex() : NULL;
    if ($departments && $index && $index->getField(SiteScope::DEPARTMENTS_FIELD)) {
      [$full, $shared] = SiteScope::splitForDepartments($sites);
      if ($shared) {
        $or = $this->query->createConditionGroup('OR');
        if ($full) {
          // This site's own items (and other included sites): in full, or
          // only in the block's categories when it has some.
          $own = $this->query->createConditionGroup('AND');
          $own->addCondition('hash', $full, 'IN');
          // 1.9.2 (Mike, Dec. 10, 2026): filters are inclusive. With
          // categories, this site's items are listed when they have one of
          // them OR one of the departments; a block whose departments
          // include this site's own department lists all of them (the
          // site's content is its department's).
          $site_department = SiteScope::siteDepartment();
          if ($categories && !($site_department !== '' && in_array($site_department, $departments, TRUE))) {
            $any = $this->query->createConditionGroup('OR');
            $any->addCondition($field, $categories, 'IN');
            $any->addCondition(SiteScope::DEPARTMENTS_FIELD, $departments, 'IN');
            $own->addConditionGroup($any);
          }
          $or->addConditionGroup($own);
        }
        $kept = $this->query->createConditionGroup('AND');
        $kept->addCondition('hash', $shared, 'IN');
        // 1.8.8 (Mike, Dec. 8, 2026): a County News story also counts when
        // one of its news categories is the department's name ("Asset and
        // Facility Management"), not only when its Departments field has it.
        $match = $this->query->createConditionGroup('OR');
        $match->addCondition(SiteScope::DEPARTMENTS_FIELD, $departments, 'IN');
        $names = SiteScope::departmentNames($departments);
        if ($names && $index->getField(SiteScope::NEWS_CATEGORY_FIELD)) {
          $match->addCondition(SiteScope::NEWS_CATEGORY_FIELD, $names, 'IN');
        }
        // 1.9.1: Calendar events in the block's categories count too, with
        // or without a department: categories and departments add up.
        if ($categories) {
          $match->addCondition($field, $categories, 'IN');
        }
        $kept->addConditionGroup($match);
        $or->addConditionGroup($kept);
        $this->query->addConditionGroup($or);
        return;
      }
    }
    $this->query->addCondition('hash', $sites, 'IN');
    $this->addCategories($categories, $field);
  }

  /**
   * Keeps every item to the categories when no department rule applies.
   *
   * @param string[]|null $categories
   *   Event Category IDs, or NULL for none.
   */
  protected function addCategories(?array $categories, string $field = SiteScope::EVENT_CATEGORY_FIELD): void {
    if ($categories) {
      $this->query->addCondition($field, $categories, 'IN');
    }
  }

}
