<?php

declare(strict_types=1);

namespace Drupal\Tests\meck_ai_canvas\Unit;

use Drupal\meck_ai_canvas\ComponentRules;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * The County rules for components written in Canvas.
 */
#[Group('meck_ai_canvas')]
final class ComponentRulesTest extends UnitTestCase {

  public static function cases(): array {
    return [
      'good' => [<<<'JS'
        import { Image, FormattedText } from 'drupal-canvas';
        // A red note about https://www.mecknc.gov and #ff0000.
        export default function Card({ heading, body, photo, background, onOpen }) {
          const [open, setOpen] = useState(false);
          return (
            <section className="p-6 rounded-lg bg-white text-black" style={{ backgroundColor: background?.cssColorValue, borderColor: 'var(--meck-county-2027-teal)' }}>
              <h2 className="text-center">{heading}</h2>
              <Image {...photo} />
              <FormattedText>{body}</FormattedText>
              <a href="#faded">More about red wolves</a>
              <button aria-expanded={open} onClick={() => setOpen(!open)} className="focus-visible:outline-2 outline-none">Hours</button>
              <a href="/pay" className="meck-button meck-button--solid meck-button--blue">Pay now</a>
              <svg className="text-center" fill="currentColor"><use href="#abc" /></svg>
            </section>
          );
        }
        JS, '.card { color: var(--meck-county-2027-black); background: transparent; } .card h3 { text-align: center }', []],
      'hex' => ['<div style={{ color: "#283E79" }}>x</div>', '', ['not #283E79']],
      'tailwind' => ['<div className="p-4 hover:bg-blue-500">x</div>', '', ['not bg-blue-500']],
      'arbitrary' => ['<div className="bg-[#fff]">x</div>', '', ['not #fff']],
      'rgb and name' => ['<div>x</div>', '.a { background: rgb(1, 2, 3); } .b { color: darkblue; }', ['rgb(1, 2, 3), darkblue']],
      'centered' => ['<p className="mt-2 text-center">x</p>', '', ['Do not center']],
      'centered box' => ['<div>x</div>', '.card .body { text-align: center; }', ['Do not center']],
      'button' => ['<button className="rounded px-4" onClick={() => go()}>Go</button>', '', ['Buttons use']],
      'link as button' => ['<a href="/x" className="rounded px-4 bg-white">Go</a>', '', ['looks like a button']],
      'image' => ['<Image src={a} width={1} height={2} />', '', ['alt text']],
      'click' => ['<div onClick={() => go()}>x</div>', '', ['Only a button or a link']],
      'h1 and link' => ['<div><h1>x</h1><a className="y">z</a></div>', '', ['needs an address', 'only H1']],
      'focus' => ['<a href="/x" className="outline-none">z</a>', '', ['focus outline']],
    ];
  }

  #[DataProvider('cases')]
  public function testRules(string $js, string $css, array $expected): void {
    $problems = ComponentRules::problems($js, $css);
    $this->assertCount(count($expected), $problems, implode("\n", $problems));
    foreach ($expected as $i => $text) {
      $this->assertStringContainsString($text, $problems[$i]);
    }
  }

  public function testColorChoice(): void {
    $this->assertSame([], ComponentRules::problems('', '', ['a' => ['title' => 'Color', 'x-canvas-color-picker' => 'kit-only']]));
    $this->assertStringContainsString('"Color" must offer County colors only', ComponentRules::problems('', '', ['a' => ['title' => 'Color', 'x-canvas-color-picker' => 'kit-and-free']])[0]);
  }

}
