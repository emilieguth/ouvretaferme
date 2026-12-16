<?php
namespace dev;

/**
 * Une liste reçue d'un formulaire se lit par un lecteur de liste typée, `POST('ids', 'int[]')`
 * (`var_filter()`, `framework/core/Function.php`), jamais par `POST('ids', 'array')` suivi d'un
 * `array_map('intval', …)` ou d'un `array_filter(…, 'is_string')`. Le lecteur refuse la liste entière
 * quand un élément est illisible ; la conversion à la main lit « 7abc » comme 7 et une liste imbriquée
 * comme 1, et chaque page la refait à sa façon.
 *
 * L'existant est déclaré par fichier, en nombre, et ne peut que baisser.
 *
 * Lancement : dev/test package=dev file=TypedListSentinel
 */
class TypedListSentinelTest extends SentinelTest {

	const RULE = 'typedList';

	const HAND_TYPED = [
		'accounting/bank/page/import.p.php' => 1,
		'accounting/bank/page/reconciliation.p.php' => 2,
		'accounting/company/page/accountingHelp.p.php' => 1,
		'accounting/journal/page/operations.p.php' => 1,
		'accounting/loan/page/realignment.p.php' => 1,
		'accounting/preaccounting/page/purchase.p.php' => 2,
		'accounting/proof/page/folder.p.php' => 2,
		'accounting/proof/page/index.p.php' => 3,
		'accounting/proof/page/mine.p.php' => 1,
		'base/dashboard/page/dashboard.p.php' => 1,
		'base/product/page/product.p.php' => 1,
		'base/structure/page/apiKey.p.php' => 1,
		'commercialisation/amap/page/contract.p.php' => 2,
		'commercialisation/amap/page/customerLink.p.php' => 1,
		'commercialisation/amap/page/home.p.php' => 1,
		'commercialisation/amap/page/subscription.p.php' => 3,
		'commercialisation/external/page/document.p.php' => 2,
		'commercialisation/pass/page/pass.p.php' => 1,
		'commercialisation/selling/page/market.p.php' => 1,
		'connector/sumup/page/readerCheckout.p.php' => 1,
		'main/learning/page/course.p.php' => 3,
		'production/map/page/decor.p.php' => 1,
		'production/planning/page/taskDay.p.php' => 1,
		'production/planning/page/taskWeek.p.php' => 1,
		'production/planning/page/taskYear.p.php' => 1,
		'production/plant/page/forecast.p.php' => 2,
		'production/series/page/gardenChairs.p.php' => 1,
		'production/toolbox/page/composition.p.php' => 2,
		'production/work/page/tool.p.php' => 1,
	];

	public static function find(string $line): bool {

		return (
			preg_match('/\b(array_map|array_filter)\(/', $line) === 1 and
			preg_match("/\b(POST|GET|INPUT)\([^)]*'\\??array'/", $line) === 1 and
			preg_match('/intval|\(int\)|is_numeric|ctype_digit|is_string|is_scalar|floatval|\(float\)/', $line) === 1
		);

	}

	public function init() {

		foreach(SentinelLib::getFiles('.php') as $file => $path) {

			if(str_starts_with($file, 'framework/') or str_ends_with($file, '.t.php')) {
				continue;
			}

			$lines = [];

			foreach(file($path) as $number => $line) {
				if(self::find($line)) {
					$lines[] = $number + 1;
				}
			}

			$this->addFound(self::RULE, $file, $lines);

		}

	}

	public function testListsAreReadTyped(): void {
		$this->assertRatchet(self::RULE, self::HAND_TYPED, 'une liste postée se lit par POST(\'<nom>\', \'int[]\') (ou float[], bool[], string[]), pas par \'array\' puis une conversion à la main');
	}

	public function testDetector(): void {

		$this->assertTrue(self::find("\$ids = array_map('intval', POST('ids', 'array', []));"));
		$this->assertTrue(self::find("\$lines = array_map(intval(...), POST('lines', 'array', []));"));
		$this->assertTrue(self::find("\$names = array_filter(GET('names', '?array') ?? [], 'is_string');"));
		$this->assertFalse(self::find("\$ids = POST('ids', 'int[]');"), 'la forme juste');
		$this->assertFalse(self::find("\$ids = array_map('intval', explode(',', POST('ids')));"), 'une chaîne découpée, que le lecteur de liste ne lit pas');
		$this->assertFalse(self::find("\$labels = array_map('trim', POST('labels', 'array'));"), 'aucune conversion de type');

	}

}
?>
