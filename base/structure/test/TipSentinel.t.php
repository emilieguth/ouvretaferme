<?php
namespace structure;

/**
 * Une astuce n'existe que si `TipLib::getList()` la nomme : `/structure/tip:close` et
 * `/structure/tip:click` lisent leur identifiant par `GET('id', TipLib::getList())`, et un identifiant
 * absent de la liste fait lever « Masquer » comme le bouton d'aide. Le bouton d'aide, lui, mène à
 * `TipLib::getLink()` : une astuce qui montre le bouton sans avoir de lien lève au clic, une astuce
 * qui a un lien sans montrer le bouton garde une cible morte.
 *
 * Lancement : dev/test package=structure file=TipSentinel
 */
class TipSentinelTest extends \dev\SentinelTest {

	/**
	 * @var array<int, array{0: string, 1: string, 2: int}> fichier, astuce, ligne
	 */
	private array $picks = [];

	public function init() {

		foreach(['.p.php', '.v.php', '.u.php'] as $suffix) {

			foreach(\dev\SentinelLib::getFiles($suffix) as $file => $path) {

				foreach(self::findPicks(file_get_contents($path)) as [$tip, $line]) {
					$this->picks[] = [$file, $tip, $line];
				}

			}

		}

	}

	public function testPickedTipsAreListed(): void {

		$this->assertTrue(count($this->picks) > 0, 'aucun appel à TipLib::pickOne() relevé : le motif de findPicks() ne lit plus le code');

		$unlisted = [];

		foreach($this->picks as [$file, $tip, $line]) {

			if(in_array($tip, TipLib::getList(), TRUE) === FALSE) {
				$unlisted[] = $file.':'.$line.' ('.$tip.')';
			}

		}

		$this->assertEquals([], $unlisted, 'astuce choisie par pickOne() et absente de TipLib::getList(), que « Masquer » ferait lever : l\'ajouter à getList(), le code qui la choisit fait foi');

	}

	/**
	 * Le contenu se lit dans le source et non en rendant l'astuce, que plusieurs `case` composent
	 * d'après la structure (campagnes, cagnottes) : sans `case`, `getContent()` lève sur la page.
	 */
	public function testListedTipsHaveContent(): void {

		$source = file_get_contents(\dev\SentinelLib::getRoot().'/base/structure/ui/Tip.u.php');
		$missing = [];

		foreach(TipLib::getList() as $tip) {

			if(str_contains($source, 'case \''.$tip.'\'') === FALSE) {
				$missing[] = $tip;
			}

		}

		$this->assertEquals([], $missing, 'astuce de TipLib::getList() sans case dans TipUi::getContent(), qui lèverait sur la page qui la choisit : écrire son contenu');

	}

	public function testHelpButtonAndLinkGoTogether(): void {

		$mismatch = [];

		foreach(TipLib::getList() as $tip) {

			$hasHelp = (new TipUi()->getHelp($tip) !== NULL);
			$hasLink = (TipLib::getLink($tip) !== NULL);

			if($hasHelp !== $hasLink) {
				$mismatch[] = $tip.($hasHelp ? ' (bouton sans lien)' : ' (lien sans bouton)');
			}

		}

		$this->assertEquals([], $mismatch, 'astuce dont le bouton d\'aide de TipUi::getHelp() et la cible de TipLib::getLink() ne vont pas ensemble : poser les deux ou retirer les deux');

	}

	public function testDetector(): void {

		$code = <<<'PHP'
<?php
$data->tip = \structure\TipLib::pickOne($data->eUserOnline, 'selling-wallet');
$data->tip = \structure\TipLib::pickOne(
	$data->eUserOnline,
	'selling-photo',
	closedByUser: FALSE
);
$data->tip = TipLib::pickOne($eUser, $tip);
PHP;

		$this->assertEquals([['selling-wallet', 2], ['selling-photo', 5]], self::findPicks($code));

	}

	/**
	 * La dernière méthode, parce qu'une copie publiée l'arrête et que les suivantes ne partiraient pas : la copie retire
	 * des pages qui choisissent une astuce, et la liste se juge dans le dépôt de l'équipe.
	 */
	public function testListedTipsArePicked(): void {

		if(\dev\SentinelLib::isExport()) {
			$this->notApplicable('copie publiée : des pages qui choisissent une astuce n\'y sont pas');
		}

		$picked = array_column($this->picks, 1);
		$unpicked = array_values(array_diff(TipLib::getList(), $picked));

		$this->assertEquals([], $unpicked, 'astuce de TipLib::getList() qu\'aucun pickOne() ne choisit plus : la retirer de getList(), de getLink() et de TipUi, le code qui choisit fait foi');

	}

	/**
	 * Les identifiants écrits en littéral en second argument de `TipLib::pickOne()`, avec leur ligne.
	 * Un identifiant passé par une variable ne se lit pas ici.
	 *
	 * @return array<int, array{0: string, 1: int}>
	 */
	private static function findPicks(string $code): array {

		preg_match_all('/TipLib::pickOne\(\s*[^,]+,\s*\'([a-z0-9-]+)\'/', $code, $matches, PREG_OFFSET_CAPTURE);

		$picks = [];

		foreach($matches[1] as [$tip, $offset]) {
			$picks[] = [$tip, substr_count($code, "\n", 0, $offset) + 1];
		}

		return $picks;

	}

}
?>
