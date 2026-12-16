<?php
namespace design;

/**
 * Test-sentinelle : un fichier qui écrit un rang `util-list-row` écrit aussi `util-list-cards-rows`, la classe de
 * la table qui lit ses rangs en cartes au téléphone (`component.css`). La table la porte à la place d'un
 * `:has(> tbody > .util-list-row)`, qui ferait recalculer la liste entière à chaque rang ajouté ; sans elle, les
 * rangs restent en table sous 768 px, sans que rien ne casse à l'écran du bureau.
 *
 * Le relevé est par fichier : un rang et sa table s'écrivent toujours dans le même. Il ne voit pas une table qui
 * porterait la classe sans que ses rangs portent `util-list-row`, ni un fichier qui écrirait deux tables en rangs
 * et la classe sur une seule : ces deux cas restent à la relecture. La page du design system est lue comme les
 * autres, ses démonstrations étant des rangs écrits à la main.
 *
 * Lancement : dev/test package=design file=ListCardsRowsSentinel
 */
class ListCardsRowsSentinelTest extends \dev\SentinelTest {

	const RULE = 'listRowWithoutTableClass';

	const ROW = '/(?<![\w.-])util-list-row(?![\w-])/';

	const TABLE = '/(?<![\w.-])util-list-cards-rows(?![\w-])/';

	const WITHOUT_TABLE_CLASS = [];

	private int $read = 0;

	public function init() {

		foreach($this->getPhpTokens(['util-list-row']) as $file => $tokens) {

			if(str_ends_with($file, '.t.php')) {
				continue;
			}

			$this->read++;

			[$rows, $tables] = self::findLines($tokens);

			if($rows !== [] and $tables === []) {
				$this->addFound(self::RULE, $file, $rows);
			}

		}

	}

	/**
	 * Les lignes des chaînes qui écrivent un rang `util-list-row`, puis celles qui écrivent `util-list-cards-rows`.
	 *
	 * @return int[][]
	 */
	protected static function findLines(array $tokens): array {

		$rows = [];
		$tables = [];

		foreach($tokens as [$type, $text, $line]) {

			if($type !== T_CONSTANT_ENCAPSED_STRING and $type !== T_ENCAPSED_AND_WHITESPACE) {
				continue;
			}

			// Une chaîne de balisage, et non un texte qui nomme la classe (une annotation de la page du design system).
			if((str_contains($text, '<tr') or str_contains($text, 'class="')) and preg_match(self::ROW, $text) === 1) {
				$rows[] = $line;
			}

			if(preg_match(self::TABLE, $text) === 1) {
				$tables[] = $line;
			}

		}

		return [$rows, $tables];

	}

	public function testDetector(): void {

		$this->assertEquals([[3, 5, 9], [4]], self::findLines(\dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			$h = '<table class="util-list-cards">';
			$h .= '<tr class="util-list-row">';
			$h .= '<table class="tr-bordered util-list-cards util-list-cards-rows">';
			$h .= '<tr class="util-list-row'.$class.'">';
			$h .= '<tr class="util-list-row-open">';
			$h .= $this->getListRow($e);
			// <tr class="util-list-row">
			$h .= '<tr id="row-'.$id.'" class="util-list-row '.$classes.'">';
			$h .= s("util-list-row complète util-list-cards");
			PHP)));

	}

	public function testRowsHaveTableClass(): void {

		$this->assertTrue($this->read > 0, 'aucun fichier PHP lu : le relevé n\'a rien regardé');
		$this->assertRatchet(self::RULE, self::WITHOUT_TABLE_CLASS, 'rang util-list-row dans un fichier qui n\'écrit pas util-list-cards-rows : la table de ces rangs porte util-list-cards-rows, sans quoi elle reste en table au téléphone');

	}

}
?>
