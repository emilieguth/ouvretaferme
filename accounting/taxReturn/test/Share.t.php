<?php
namespace taxReturn;

/**
 * Le cadre F de la 2139-Ter (ShareLib), depuis des associés, une page 1 et des saisies posés
 * à la main : aucune requête.
 *
 * Les montants reprennent la planche de l'incrément 4 :
 * un bénéfice de 32 700 € en ligne 5, FM de 22 000 € et deux associés.
 *
 * Ni la tenue ni l'assujettissement n'entrent dans le cadre F, qui ne lit que la page 1 et FM : pas de
 * parcours des quatre régimes ici, Declaration le fait pour la page 1.
 *
 * Lancement : dev/test package=taxReturn file=Share
 */
class ShareTest extends \Test {

	private function associate(int $id, float $profitShare, ?int $compensation = NULL, float $capitalShare = 50.0, ?int $youngFarmerAllowance = NULL, ?int $interest = NULL): Associate {

		return new Associate([
			'id' => $id,
			'type' => Associate::NATURAL,
			'firstNames' => 'Associé',
			'lastName' => (string)$id,
			'usageName' => NULL,
			'capitalShare' => $capitalShare,
			'profitShare' => $profitShare,
			'compensation' => $compensation,
			'interest' => $interest,
			'youngFarmerAllowance' => $youngFarmerAllowance,
		]);

	}

	private function associates(Associate ...$associates): \Collection {

		$cAssociate = new \Collection();

		foreach($associates as $eAssociate) {
			$cAssociate[$eAssociate['id']] = $eAssociate;
		}

		return $cAssociate;

	}

	private function declaration(?int $profit, ?int $loss = NULL, ?int $income = NULL, ?int $longNet = NULL, ?int $youngFarmer = NULL, ?int $resultProfit = NULL): array {

		return ShareLib::getBases2139([
			'cases' => [
				DeclarationLib::RESULT_PROFIT => ['value' => $resultProfit ?? $profit],
				DeclarationLib::RESULT_LOSS => ['value' => $loss],
				DeclarationLib::PROFIT => ['value' => $profit],
				DeclarationLib::LOSS => ['value' => $loss],
				DeclarationLib::INCOME_GROSS => ['value' => $income],
				DeclarationLib::LONG_NET => ['value' => $longNet],
				DeclarationLib::YOUNG_FARMER => ['value' => $youngFarmer],
			],
		]);

	}

	private function result(int $fm, array $reintegrations = []): array {
		return ['cases' => ['FM' => ['value' => $fm]], 'lines' => [ResultLib::REINTEGRATIONS => $reintegrations]];
	}

	private function entry(?int $value, ?int $computed): array {
		return ['value' => $value, 'text' => NULL, 'computed' => $computed, 'computedText' => NULL, 'updatedAt' => '2026-09-27 10:00:00', 'updatedBy' => new \user\User()];
	}

	private function value(array $shares, int $associate, string $code): ?int {
		return $shares['associates'][$associate][$code]['value'];
	}

	/** R97 : chacun reçoit sa rémunération statutaire, puis sa part de ce qui reste du résultat. */
	public function testResultShares(): void {

		$cAssociate = $this->associates(
			$this->associate(1, 50, 12000),
			$this->associate(2, 50, 10000),
		);

		$shares = ShareLib::compute($cAssociate, $this->result(22000), $this->declaration(32701), [], NULL);

		$this->assertEquals(32701, $shares['bases'][ShareLib::RESULT], 'la base est g');
		$this->assertEquals(22000, $shares['bases']['compensations'], 'les rémunérations statutaires');

		// 10 701 à partager à 50 % : l'arrondi se fait sur le cumul, et le premier prend l'euro impair
		$this->assertEquals(17351, $this->value($shares, 1, ShareLib::RESULT), 'le premier associé');
		$this->assertEquals(15350, $this->value($shares, 2, ShareLib::RESULT), 'le second associé');
		$this->assertEquals(32701, $shares['totals'][ShareLib::RESULT], 'le total retombe sur la base');
		$this->assertEquals([ShareLib::PROFIT => 32701, ShareLib::DEFICIT => NULL], $shares['resultColumns']['totals'], 'e7 : tout en sous-colonne bénéfice');

		$this->assertEquals([], $shares['gaps']['result'], 'aucun écart de résultat');
		$this->assertEquals([], $shares['gaps']['compensation'], 'les rémunérations valent FM');
		$this->assertEquals([], $shares['gaps']['profitShare'], 'les droits font 100 %');

	}

	/**
	 * Y15 : les intérêts statutaires font partie de la rémunération statutaire (BOI-BIC-BASE-10-20-10 § 30).
	 * Ils se retirent de la base à répartir et reviennent à leur associé, comme la rémunération, mais FM ne
	 * les réintègre pas : ils restent hors de la comparaison avec FM.
	 */
	public function testInterest(): void {

		$cAssociate = $this->associates(
			$this->associate(1, 50, 12000, interest: 3000),
			$this->associate(2, 50, 10000),
		);

		$shares = ShareLib::compute($cAssociate, $this->result(22000), $this->declaration(32701), [], NULL);

		$this->assertEquals([22000, 3000], [$shares['bases']['compensations'], $shares['bases']['interests']], 'rémunérations et intérêts sont comptés à part');
		$this->assertEquals(7701, $shares['bases']['remainder'], 'le reste à répartir retire rémunérations et intérêts');

		// 32 701 − 22 000 − 3 000 = 7 701 à partager à 50 %, le premier prend l'euro impair
		$this->assertEquals(18851, $this->value($shares, 1, ShareLib::RESULT), 'le premier associé : 3 851 + 12 000 + 3 000');
		$this->assertEquals(13850, $this->value($shares, 2, ShareLib::RESULT), 'le second associé : 3 850 + 10 000');
		$this->assertEquals([], $shares['gaps']['result'], 'la somme vaut g');
		$this->assertEquals([], $shares['gaps']['compensation'], 'les intérêts ne s\'ajoutent pas aux rémunérations comparées à FM');

		// FM qui réintégrerait aussi les intérêts s'écarte des rémunérations seules
		$shares = ShareLib::compute($cAssociate, $this->result(25000), $this->declaration(32701), [], NULL);

		$this->assertEquals(['compensations' => 22000, 'fm' => 25000], $shares['gaps']['compensation'], 'l\'écart ne compte pas les intérêts');

		// BOI-BIC-BASE-10-20-10 § 20 : passés en charge, les intérêts se réintègrent en FP, que seule une ligne libre peut porter
		$this->assertEquals(['interests' => 3000], $shares['gaps']['interest'], 'des intérêts saisis et FP sans ligne libre');

		$shares = ShareLib::compute($cAssociate, $this->result(22000, [
			['key' => ResultLib::SHORT_REPORTED, 'value' => 1000],
		]), $this->declaration(32701), [], NULL);

		$this->assertEquals(['interests' => 3000], $shares['gaps']['interest'], 'une ligne fixe de FP ne porte pas les intérêts');

		$shares = ShareLib::compute($cAssociate, $this->result(22000, [
			['key' => NULL, 'value' => 3000],
		]), $this->declaration(32701), [], NULL);

		$this->assertEquals([], $shares['gaps']['interest'], 'une ligne libre de FP, l\'alerte se tait');

		$shares = ShareLib::compute($this->associates($this->associate(1, 50, 12000), $this->associate(2, 50, 10000)), $this->result(22000), $this->declaration(32701), [], NULL);

		$this->assertEquals([], $shares['gaps']['interest'], 'sans intérêts saisis, rien à réintégrer');

	}

	/**
	 * BOI-BA-BASE-30-10-30 § 120 et 130 : l'abattement en faveur des jeunes agriculteurs ne réduit que la
	 * part de l'associé qui a reçu les aides. Un GAEC à deux associés à 50 %, 80 000 € de résultat et
	 * 30 000 € d'abattement : g vaut 50 000 €, la part de l'un 10 000 €, celle de l'autre 40 000 €.
	 */
	public function testYoungFarmerAllowance(): void {

		$cAssociate = $this->associates(
			$this->associate(1, 50, youngFarmerAllowance: 30000),
			$this->associate(2, 50),
		);

		$shares = ShareLib::compute($cAssociate, $this->result(0), $this->declaration(50000, youngFarmer: 30000), [], NULL);

		$this->assertEquals(30000, $shares['bases']['allowances'], 'les abattements des associés');
		$this->assertEquals(10000, $this->value($shares, 1, ShareLib::RESULT), 'le jeune agriculteur : 40 000 − 30 000');
		$this->assertEquals(40000, $this->value($shares, 2, ShareLib::RESULT), 'son associé garde sa moitié du résultat avant abattement');
		$this->assertEquals(50000, $shares['totals'][ShareLib::RESULT], 'le total retombe sur g');
		$this->assertEquals([[], []], [$shares['gaps']['result'], $shares['gaps']['youngFarmerExcess']], 'aucun écart');

		// Avec des rémunérations statutaires : 50 000 + 30 000 − 22 000 = 58 000 à répartir
		$cAssociate = $this->associates(
			$this->associate(1, 50, 12000, youngFarmerAllowance: 30000),
			$this->associate(2, 50, 10000),
		);

		$shares = ShareLib::compute($cAssociate, $this->result(22000), $this->declaration(50000, youngFarmer: 30000), [], NULL);

		$this->assertEquals([11000, 39000], [$this->value($shares, 1, ShareLib::RESULT), $this->value($shares, 2, ShareLib::RESULT)], '29 000 + 12 000 − 30 000, et 29 000 + 10 000');
		$this->assertEquals([], $shares['gaps']['result'], 'la somme vaut g');

		// § 50 : l'abattement ne rend pas déficitaire la part de son bénéficiaire
		$cAssociate = $this->associates(
			$this->associate(1, 20, youngFarmerAllowance: 30000),
			$this->associate(2, 80),
		);

		$shares = ShareLib::compute($cAssociate, $this->result(0), $this->declaration(50000, youngFarmer: 30000), [], NULL);

		$this->assertEquals(-14000, $this->value($shares, 1, ShareLib::RESULT), 'rien ne se corrige seul : 16 000 − 30 000');
		$this->assertEquals([1 => ['allowance' => 30000, 'before' => 16000]], $shares['gaps']['youngFarmerExcess'], 'l\'abattement dépasse la part avant abattement');

	}

	/** R97 : un déficit se répartit en négatif, depuis h. */
	public function testLossShares(): void {

		$cAssociate = $this->associates(
			$this->associate(1, 60),
			$this->associate(2, 40),
		);

		$shares = ShareLib::compute($cAssociate, $this->result(0), $this->declaration(NULL, 3937), [], NULL);

		$this->assertEquals(-3937, $shares['bases'][ShareLib::RESULT], 'la base est h, en négatif');
		$this->assertEquals(-2362, $this->value($shares, 1, ShareLib::RESULT), 'la part de déficit du premier');
		$this->assertEquals(-1575, $this->value($shares, 2, ShareLib::RESULT), 'celle du second');
		$this->assertEquals(-3937, $shares['totals'][ShareLib::RESULT], 'le total');
		$this->assertEquals([ShareLib::PROFIT => NULL, ShareLib::DEFICIT => 3937], $shares['resultColumns']['totals'], 'e7 : tout en sous-colonne déficit, en positif');

		$shares = ShareLib::compute($cAssociate, $this->result(0), $this->declaration(NULL, 3937), [1 => [ShareLib::RESULT => $this->entry(500, -2362)]], NULL);

		$this->assertEquals([ShareLib::PROFIT => 500, ShareLib::DEFICIT => 1575], $shares['resultColumns']['totals'], 'une part positive saisie passe en sous-colonne bénéfice, chacune a son total');
		$this->assertEquals(-1075, $shares['totals'][ShareLib::RESULT], 'le total signé reste celui que l\'écart compare à h');
		$this->assertEquals(ShareLib::DEFICIT, $shares['resultColumns']['gap'], 'l\'écart à h se marque en déficit, le signe de la ligne 5');

	}

	/** R97, R98 : sans ligne 1 ni bénéfice ni déficit, sans revenu ni plus-value, il n'y a rien à répartir. */
	public function testNothingToShare(): void {

		$cAssociate = $this->associates($this->associate(1, 100));

		$shares = ShareLib::compute($cAssociate, $this->result(0), $this->declaration(NULL), [], NULL);

		foreach(array_keys(ShareLib::CODES) as $code) {
			$this->assertEquals(NULL, $this->value($shares, 1, $code), $code.' reste vide');
			$this->assertEquals(NULL, $shares['totals'][$code], 'son total aussi');
		}

		$this->assertEquals([], $shares['gaps']['result'], 'aucun écart sans base');
		$this->assertEquals([ShareLib::PROFIT => NULL, ShareLib::DEFICIT => NULL], $shares['resultColumns']['totals'], 'ni total de sous-colonne');

	}

	/** R97 corrigée le 29/09, R112 : un résultat exactement nul se répartit, les rémunérations font des parts de signes opposés. */
	public function testNullResultShares(): void {

		$cAssociate = $this->associates(
			$this->associate(1, 50, 12000),
			$this->associate(2, 50, 10000),
		);

		$shares = ShareLib::compute($cAssociate, $this->result(22000), $this->declaration(NULL, resultProfit: 0), [], NULL);

		$this->assertEquals(0, $shares['bases'][ShareLib::RESULT], 'la base est 0, pas une absence de valeur');
		$this->assertEquals(1000, $this->value($shares, 1, ShareLib::RESULT), '12 000 + 50 % × (0 − 22 000)');
		$this->assertEquals(-1000, $this->value($shares, 2, ShareLib::RESULT), '10 000 + 50 % × (0 − 22 000)');
		$this->assertEquals(0, $shares['totals'][ShareLib::RESULT], 'la somme des parts vaut le résultat');
		$this->assertEquals([], $shares['gaps']['result'], 'sans écart');

	}

	/** R98 : les revenus de capitaux mobiliers et la plus-value se répartissent selon les droits. */
	public function testIncomeAndLongGain(): void {

		$cAssociate = $this->associates(
			$this->associate(1, 50),
			$this->associate(2, 50),
		);

		$shares = ShareLib::compute($cAssociate, $this->result(0), $this->declaration(10000, NULL, 90, 4000), [], NULL);

		$this->assertEquals(45, $this->value($shares, 1, ShareLib::INCOME), 'la moitié des revenus');
		$this->assertEquals(2000, $this->value($shares, 2, ShareLib::LONG_GAIN), 'la moitié de la plus-value');
		$this->assertEquals(NULL, $this->value($shares, 1, ShareLib::CREDIT), 'le crédit d\'impôt est à renseigner (R70)');

	}

	/** R66 à R68 : une part saisie remplace le calcul, et signale le calcul qui a changé depuis. */
	public function testManualShare(): void {

		$cAssociate = $this->associates(
			$this->associate(1, 50, 12000),
			$this->associate(2, 50, 10000),
		);

		$entries = [
			1 => [
				ShareLib::RESULT => $this->entry(20000, 17000),
				ShareLib::CREDIT => $this->entry(150, NULL),
			],
		];

		$shares = ShareLib::compute($cAssociate, $this->result(22000), $this->declaration(32701), $entries, NULL);

		$case = $shares['associates'][1][ShareLib::RESULT];

		$this->assertEquals(TRUE, $case['isManual'], 'la part est saisie manuellement');
		$this->assertEquals(20000, $case['value'], 'elle vaut la saisie');
		$this->assertEquals(17351, $case['computed'], 'le calcul du moment');
		$this->assertEquals(['from' => 17000, 'to' => 17351], $case['changed'], 'le calcul a changé depuis la saisie');

		$this->assertEquals(150, $this->value($shares, 1, ShareLib::CREDIT), 'le crédit d\'impôt saisi');
		$this->assertEquals(150, $shares['totals'][ShareLib::CREDIT], 'son total ne compte que les saisies');
		$this->assertEquals([NULL, FALSE], [$this->value($shares, 2, ShareLib::CREDIT), $shares['associates'][2][ShareLib::CREDIT]['isToFill']], 'vide, il vaut zéro sans marque (R114)');

		$this->assertEquals(['total' => 35350, 'base' => 32701], $shares['gaps']['result'], 'la somme des parts ne vaut plus g (R99)');

		$this->assertEquals(1, count($shares['gaps']['changed']), 'une part dont le calcul a changé');
		$this->assertEquals(ShareLib::RESULT, $shares['gaps']['changed'][0]['code'], 'la part du résultat');
		$this->assertEquals(1, $shares['gaps']['changed'][0]['associate']['id'], 'de son associé');

		$this->assertEquals(17351, ShareLib::getComputed($shares, $cAssociate[1], ShareLib::RESULT), 'l\'enregistrement garde le calcul (R67)');
		$this->assertEquals(NULL, ShareLib::getComputed($shares, $cAssociate[1], ShareLib::CREDIT), 'et rien pour le crédit d\'impôt');

	}

	/**
	 * Une part saisie garde son calcul à côté, et un calcul vide (page 1 sans g ni h) n'est pas un calcul nul :
	 * le détail ne compare alors la saisie à rien (brief B7, Y8).
	 */
	public function testManualShareDetail(): void {

		$cAssociate = $this->associates($this->associate(1, 100));
		$eUser = new \user\User(['firstName' => 'Anatole', 'lastName' => 'Recette']);

		$entries = [
			1 => [
				ShareLib::RESULT => ['updatedBy' => $eUser] + $this->entry(-5000, NULL),
				ShareLib::INCOME => ['updatedBy' => $eUser] + $this->entry(1234, NULL),
			],
		];

		$shares = fn(array $declaration) => ShareLib::compute($cAssociate, $this->result(0), $declaration, $entries, NULL);
		$case = function(array $declaration, string $code) use($shares): array {
			$case = $shares($declaration)['associates'][1][$code];
			return [$case['isManual'], $case['value'], $case['computed']];
		};

		$this->assertEquals([TRUE, -5000, NULL], $case($this->declaration(NULL), ShareLib::RESULT), 'sans g ni h, la saisie ne se compare à aucun calcul');
		$this->assertEquals([TRUE, 1234, NULL], $case($this->declaration(NULL), ShareLib::INCOME), 'sans ligne 2 a, une autre part ne se compare à aucun calcul');

		$this->assertEquals(0, $case($this->declaration(0), ShareLib::RESULT)[2], 'un calcul qui vaut zéro reste un calcul');
		$this->assertEquals(42632, $case($this->declaration(42632), ShareLib::RESULT)[2], 'un déficit saisi contre un bénéfice calculé');
		$this->assertEquals(-800, $case($this->declaration(NULL, 800), ShareLib::RESULT)[2], 'un déficit calculé');
		$this->assertEquals(2000, $case($this->declaration(NULL, income: 2000), ShareLib::INCOME)[2], 'une autre part contre son calcul');

		$detail = fn(array $declaration) => new ShareUi()->getDetail(new \structure\Structure(), new \financialYear\FinancialYear(['startDate' => '2025-01-01', 'endDate' => '2025-12-31']), TaxReturnLib::FORM_2139, $cAssociate[1], ShareLib::RESULT, $shares($declaration))->body;
		$this->assertDiffer($detail($this->declaration(0)), $detail($this->declaration(NULL)), 'un calcul vide ne se rend pas comme un calcul nul');
		$this->assertDiffer($detail($this->declaration(2000)), $detail($this->declaration(NULL, 800)), 'la phrase suit le signe du calcul');

	}

	/** R99, R109 : les écarts se signalent, rien ne se corrige seul. */
	public function testGaps(): void {

		// La planche, scène e1 : Léa entre à 10 %, les droits de Jean-Baptiste restent à 50 %
		$cAssociate = $this->associates(
			$this->associate(1, 50, NULL, 40),
			$this->associate(2, 50, NULL, 50),
			$this->associate(3, 10, NULL, 10),
		);

		$shares = ShareLib::compute($cAssociate, $this->result(22000), $this->declaration(32700), [], 2);

		$this->assertEquals(['sum' => 110.0], $shares['gaps']['profitShare'], 'les droits font 110 %');
		$this->assertEquals([], $shares['gaps']['capitalShare'], 'le capital fait 100 %');
		$this->assertEquals(['total' => 35970, 'base' => 32700], $shares['gaps']['result'], 'les parts dépassent g');
		$this->assertEquals(['compensations' => 0, 'fm' => 22000], $shares['gaps']['compensation'], 'FM réintègre des rémunérations qu\'aucun associé ne porte');
		$this->assertEquals(['count' => 3, 'expected' => 2], $shares['gaps']['gaec'], 'le GAEC déclare deux associés');

		$shares = ShareLib::compute($cAssociate, $this->result(0), $this->declaration(32700), [], NULL);

		$this->assertEquals([], $shares['gaps']['gaec'], 'une autre forme ne compte pas ses associés');

		$shares = ShareLib::compute(new \Collection(), $this->result(22000), $this->declaration(32700), [], 2);

		foreach($shares['gaps'] as $gap => $value) {
			$this->assertEquals([], $value, 'sans associé, aucun écart '.$gap.' : le cadre F est à remplir');
		}

	}

	/** La 2139-C (R103) : les totaux par nature d'associé, puis ceux qui détiennent au moins 10 %, par détention décroissante. */
	public function testCapital(): void {

		$capital = ShareLib::getCapital(new \Collection());

		$this->assertEquals(TRUE, $capital['isEmpty'], 'sans associé, la 2139-C est à remplir');
		$this->assertEquals(0, $capital['cAssociateListed']->count(), 'et ne liste personne');

		$eAssociateLegal = $this->associate(4, 0, NULL, 30.0);
		$eAssociateLegal['type'] = Associate::LEGAL;

		$cAssociate = $this->associates(
			$this->associate(1, 0, NULL, 10.0),
			$this->associate(2, 0, NULL, 50.0),
			$this->associate(3, 0, NULL, 9.99),
			$eAssociateLegal,
		);

		foreach([1 => 100, 2 => 500, 3 => 99, 4 => 300] as $id => $shares) {
			$cAssociate[$id]['shares'] = $shares;
		}

		$capital = ShareLib::getCapital($cAssociate);

		$this->assertEquals(FALSE, $capital['isEmpty'], 'la 2139-C a des associés');
		$this->assertEquals(['count' => 3, 'shares' => 699], $capital['totals'][Associate::NATURAL], 'les personnes physiques se totalisent, y compris celle sous le seuil');
		$this->assertEquals(['count' => 1, 'shares' => 300], $capital['totals'][Associate::LEGAL], 'les personnes morales à part');
		$this->assertEquals([2, 4, 1], $capital['cAssociateListed']->getIds(), 'CL-119 : 10 % tout juste est listé, par détention décroissante ; CL-120 : 9,99 % ne l\'est pas');
		$this->assertEquals(4, $cAssociate->count(), 'la liste des associés reste entière');

	}

}
?>
