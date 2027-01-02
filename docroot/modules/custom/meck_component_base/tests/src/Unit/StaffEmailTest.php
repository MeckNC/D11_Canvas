<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_component_base\Unit;

use Drupal\meck_component_base\StaffEmail;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * County emails are First.Last@MeckNC.gov (Mike's rule, Jan. 1, 2027).
 */
#[Group('meck_component_base')]
final class StaffEmailTest extends UnitTestCase {

  public function testFormat(): void {
    foreach ([
      'emmy.hayes@mecklenburgCountyNC.gov' => 'Emmy.Hayes@MeckNC.gov',
      'Leslie.Rhodes@MeckNC.gov' => 'Leslie.Rhodes@MeckNC.gov',
      'DanielleM.Jones@mecknc.gov' => 'DanielleM.Jones@MeckNC.gov',
      'JANE.SMITH@MECKNC.GOV' => 'Jane.Smith@MeckNC.gov',
      'theresa.mcmanus@mecknc.gov' => 'Theresa.McManus@MeckNC.gov',
      'ann.smith-jones2@mecknc.gov' => 'Ann.Smith-Jones2@MeckNC.gov',
      'susan.rodriguez-mcdowell@mecknc.gov' => 'Susan.Rodriguez-McDowell@MeckNC.gov',
      'AQ@mecknc.gov' => 'AQ@MeckNC.gov',
      'woodardcenter@mecknc.gov' => 'woodardcenter@MeckNC.gov',
      '<a href="mailto:jane.smith@mecknc.gov?subject=Hi">jane.smith@mecknc.gov</a>.' => '<a href="mailto:Jane.Smith@MeckNC.gov?subject=Hi">Jane.Smith@MeckNC.gov</a>.',
      'jane.smith@charlottenc.gov and https://www.mecknc.gov/a' => 'jane.smith@charlottenc.gov and https://www.mecknc.gov/a',
    ] as $old => $new) {
      $this->assertSame($new, StaffEmail::format($old));
      $this->assertSame($new, StaffEmail::format($new));
    }
    $this->assertSame('Pedro.PerezRodriguez@MeckNC.gov', StaffEmail::format('pedro.perezrodriguez@mecknc.gov', 'Pedro Perez-Rodriguez'));
    $this->assertSame('Charles.DeLoach@MeckNC.gov', StaffEmail::format('charles.deloach@mecknc.gov', 'Charles DeLoach'));
  }

}
