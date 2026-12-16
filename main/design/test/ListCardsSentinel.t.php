<?php
namespace design;

/**
 * Test-sentinelle : une liste au téléphone se lit dans un bloc blanc. Toute `util-table-stack` porte
 * aussi `util-list-cards`, qui la pose sous 768 px en blocs blancs d'un bord à l'autre de
 * l'écran, un par groupe, bordés et filetés d'un trait plein. Jusqu'au 2026-11-29, la classe séparait
 * ces rangs en cartes blanches ; elle le fait encore pour les listes qui ne portent pas
 * `util-table-stack`, hors du champ de ce relevé.
 *
 * La règle vient de la décision du 2026-11-10 (« Règle + sentinelle + lot »), après que les migrations
 * G90 à G97 du chantier groupe ont repris des listes au téléphone sans leurs cartes : la variante
 * existait depuis la piste B du 2026-11-08 (`1e1da0fb79`), mais aucune règle ni aucun contrôle ne la
 * demandait. Le skill `ui` la porte sous « Une liste au téléphone se lit en cartes ».
 *
 * Le relevé lit les fichiers PHP suivis par git que lisent toutes les sentinelles, hors tests et hors
 * des fichiers qui nomment la classe pour la présenter ou la poser pour un appelant : la page du
 * design system et celle de ses jetons, et `\main\DesignUi::getStack()`, qui reçoit sa variante de qui
 * l'appelle. Il prend
 * chaque chaîne qui écrit le mot `util-table-stack` seul, sans suffixe (`util-table-stack-line` n'en
 * est pas un), et la retient quand l'instruction qui la porte, jusqu'à son `;`, n'écrit nulle part
 * `util-list-cards`. Chaque cas se nomme par `chemin:fonction`.
 *
 * `DECLARED` porte deux sortes d'entrées, chacune avec sa raison :
 * - la dette relevée sur `origin/main` à `6b0bfd7d4a` le 2026-11-10, avant la règle, que chaque
 *   chantier redresse en posant `util-list-cards` et en retirant l'entrée ;
 * - les cas où le bloc serait faux, qui restent : une `util-table-stack` posée dans un conteneur qui
 *   est déjà une carte au téléphone (`util-block`, `util-tile`, une fiche en carte, la carte d'une
 *   liste en cartes), où un bloc d'un bord à l'autre de l'écran sortirait de la carte.
 *
 * Ce qu'elle ne voit pas, et qui reste à la relecture :
 * - une classe passée par une variable assemblée dans une autre instruction (`$class .= …`), ou par
 *   un argument, comme les appelants de `getStack()` ;
 * - un second cas dans une fonction déjà déclarée, que sa clé `chemin:fonction` couvre ;
 * - une liste rendue sans `util-table-stack`, que `util-list-cards` ne pose pas en bloc au téléphone.
 *
 * Lancement : dev/test package=design file=ListCardsSentinel
 */
class ListCardsSentinelTest extends \dev\SentinelTest {

	const RULE = 'listCards';

	const EXCLUDED = [
		'main/design/ui/Design.u.php',
		'main/design/ui/ThemeToken.u.php',
		'main/main/ui/Design.u.php',
	];

	const DEBT = 'dette relevée le 2026-11-10, avant la règle : la liste se redresse en util-list-cards dans son chantier';

	const DECLARED = [
		'base/structure/ui/Role.u.php:getRightsFold' => self::DEBT,
		'accounting/financialYear/ui/ClosingAccrual.u.php:listByGroup' => 'posée en saisie dans la carte util-card du point des dettes et créances de l\'écran de clôture, et une carte ne contient jamais de cartes : les pièces gardent leurs rangs',
		'accounting/financialYear/ui/ClosingAccrual.u.php:listForClosing' => 'posée en saisie dans la carte util-card du point des factures non parvenues de l\'écran de clôture, et une carte ne contient jamais de cartes : les pièces gardent leurs rangs',
		'accounting/financialYear/ui/ClosingDeferral.u.php:listForClosing' => 'posée en saisie dans la carte util-card du point des reports de l\'écran de clôture, et une carte ne contient jamais de cartes : les reports gardent leurs rangs',
		'accounting/financialYear/ui/ClosingSelection.u.php:getEntryTable' => 'posée dans la carte util-card d\'un point de l\'écran de clôture, et une carte ne contient jamais de cartes : l\'écriture garde ses rangs',
		'accounting/financialYear/ui/FinancialYear.u.php:closeCheckCashLedger' => 'posée dans la carte util-card d\'un point de l\'écran de clôture, et une carte ne contient jamais de cartes : les cahiers en écart gardent leurs rangs',
		'accounting/financialYear/ui/FinancialYear.u.php:getReconciliationEntryTable' => 'posée dans la carte util-card d\'un point de l\'écran de clôture, et une carte ne contient jamais de cartes : l\'écriture de régularisation garde ses rangs',
		'accounting/financialYear/ui/FinancialYear.u.php:showGainLossOnDisposalAsset' => 'posée dans la carte util-deck des sorties d\'immobilisation de l\'écran de clôture, et une carte ne contient jamais de cartes : les sorties gardent leurs rangs',
		'commercialisation/amap/ui/Balance.u.php:getOpenTable' => 'dette relevée le 2026-11-29 : posée dans le panneau « Archiver ce contrat », elle peut prendre la classe, qui la lit dans un panneau en blocs séparés par des traits pleins depuis le 2026-11-29 ; elle se redresse avec le lot qui reprend ce panneau',
		'commercialisation/amap/ui/Contract.u.php:getRenewForm' => 'dette relevée le 2026-11-10 : les deux listes du panneau d\'invitation, les adhérents à inviter et les écartés, peuvent prendre la classe, qui les lit dans un panneau en blocs séparés par des traits pleins depuis le 2026-11-29 ; elles se redressent avec le lot qui reprend ce panneau',
		'commercialisation/amap/ui/ContractProduct.u.php:getTunnelLines' => 'posée dans la carte util-card de la marche du tunnel (Contract.u.php, onboarding-panel), et une carte ne contient jamais de cartes : la liste garde ses rangs',
		'commercialisation/quotation/ui/Collect.u.php:getPreview' => 'posée dans la carte util-card de l\'aperçu des réglages d\'une collecte, et une carte ne contient jamais de cartes : la liste garde ses rangs',
		'commercialisation/quotation/ui/Community.u.php:getPreview' => 'posée dans la carte util-card de l\'aperçu des réglages du groupe, et une carte ne contient jamais de cartes : la liste garde ses rangs',
		'commercialisation/selling/ui/Campaign.u.php:getList' => self::DEBT,
		'framework/api/ui/ClientRequest.u.php:getTable' => self::DEBT,
	];

	public function init() {

		foreach($this->getPhpTokens(['util-table-stack']) as $file => $tokens) {

			if(in_array($file, self::EXCLUDED, TRUE) or str_ends_with($file, '.t.php')) {
				continue;
			}

			foreach(self::findWithoutCards($tokens) as [$function, $line]) {
				$this->addFoundKey(self::RULE, $file, $function, $line);
			}

		}

	}

	/**
	 * Les instructions qui écrivent `util-table-stack` sans `util-list-cards`, par la fonction de premier
	 * niveau qui les porte et la ligne de la chaîne. Une vue est une closure, nommée `{closure}`, et une
	 * chaîne hors de toute fonction est nommée `{fichier}`.
	 *
	 * @return array<array{string, int}>
	 */
	private static function findWithoutCards(array $tokens): array {

		$functions = self::getFunctions($tokens);
		$strings = [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML];
		$found = [];
		$statement = [];

		foreach($tokens as $position => $token) {

			if($token[0] === ';' or $token[0] === '{' or $token[0] === '}') {
				$found = array_merge($found, self::judge($statement, $tokens, $functions));
				$statement = [];
				continue;
			}

			if(in_array($token[0], $strings, TRUE)) {
				$statement[] = $position;
			}

		}

		return array_merge($found, self::judge($statement, $tokens, $functions));

	}

	private static function judge(array $statement, array $tokens, array $functions): array {

		$text = implode(' ', array_map(fn(int $position) => $tokens[$position][1], $statement));

		if(str_contains($text, 'util-list-cards')) {
			return [];
		}

		foreach($statement as $position) {

			if(preg_match('/(?<![\w-])util-table-stack(?![\w-])/', $tokens[$position][1]) !== 1) {
				continue;
			}

			$function = '{fichier}';

			foreach($functions as [$start, $end]) {
				if($position > $start and $position < $end) {
					$function = self::getFunctionName($tokens, $start);
				}
			}

			return [[$function, $tokens[$position][2]]];

		}

		return [];

	}

	public function testDetector(): void {

		$tokens = \dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			new AdaptativeView('index', function($data, $t) {
				$t->main = '<div class="util-table util-table-stack">'.$rows.'</div>';
			});
			class A {
				public function getList() {
					$h = '<table class="tr-even util-table-stack util-list-cards">';
					$h = '<div class="util-table util-table-even amap-list'.($select ? ' amap-list-batch' : '').' util-table-stack">';
				}
				public function getCards() {
					$h = '<div class="util-table util-table-stack'.($cards ? ' util-list-cards' : '').'">';
					$class = 'util-table util-table-stack-line util-table-stack-compact';
				}
				public function getHelp() {
					$h = '<p>'.s("util-table-stack se lit en cartes avec util-list-cards").'</p>';
					$h = "<table class=\"util-table-stack {$class}\">";
				}
			}
			echo '<table class=\'util-table-stack\'>';
			PHP);

		$this->assertEquals([['{closure}', 3], ['getList', 8], ['getHelp', 16], ['{fichier}', 19]], self::findWithoutCards($tokens));

	}

	public function testListCards(): void {

		$this->assertDeclared(self::RULE, self::DECLARED, 'liste util-table-stack sans util-list-cards (le code fait foi : poser util-list-cards sur la liste, qui la lit au téléphone en un bloc blanc d\'un bord à l\'autre de l\'écran, ou déclarer dans DECLARED, avec sa raison, une util-table-stack posée dans un conteneur qui est déjà une carte au téléphone, util-block, util-tile, fiche en carte ou carte d\'une liste en cartes)');

	}

}
?>
