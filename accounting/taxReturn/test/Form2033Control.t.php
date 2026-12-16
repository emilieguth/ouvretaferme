<?php
namespace taxReturn;

/**
 * Les contrôles de la 2033 que l'audit du 03/11/2026 a ajoutés (ControlLib::getForm2033()) : le SIRET de la 2065, la
 * somme des parts du 2033-F, l'impôt non calculé sur un bénéfice, le capital porté au 101 nu sous le taux réduit, et
 * les associés personnes morales qui feraient atteindre le seuil de 75 %. Une liasse posée à la main, l'impôt calculé par
 * CorporateTaxLib::compute(), pur lui aussi : aucune requête.
 *
 * Lancement : dev/test package=taxReturn file=Form2033Control
 */
class Form2033ControlTest extends \Test {

	const SIRET = '00000005900014';

	/** Les contrôles 07B et 08B rejettent la 2065 comme la 2139 : absent ou à clé fausse bloque, juste ne dit rien. */
	public function testSiret(): void {

		$this->assertEquals([], $this->find($this->getControls(), 'siret'), 'un SIRET juste ne se signale pas');

		$control = $this->expect($this->getControls(siret: '00000005900015'), 'siret');
		$this->assertEquals([ControlLib::BLOCKING, Form2065_2026Lib::SIRET, '00000005900015'], [$control['level'], $control['case'], $control['gap']], 'une clé fausse bloque, sur la case de la 2065');

		$this->assertEquals(ControlLib::BLOCKING, $this->expect($this->getControls(siret: NULL), 'siret')['level'], 'un SIRET absent bloque');

	}

	/** Des parts qui ne font pas 100 % alertent, comme à la 2139 ; une société sans associé n'a que son alerte. */
	public function testShares(): void {

		$cAssociate = new \Collection([
			1 => $this->associate(1, Associate::NATURAL, 60.0, 60.0),
			2 => $this->associate(2, Associate::NATURAL, 30.0, 40.0),
		]);

		$controls = $this->getControls(cAssociate: $cAssociate);

		$this->assertEquals(['sum' => 90.0], $this->expect($controls, 'sharesCapitalShare')['gap'], 'le capital ne fait que 90 %');
		$this->assertEquals([], $this->find($controls, 'sharesProfitShare'), 'les droits font 100 %');
		$this->assertEquals([], $this->find($controls, 'sharesCorporateTax'), 'l\'alerte de l\'article 238 bis K reste à l\'impôt sur le revenu');

		$controls = $this->getControls(cAssociate: new \Collection());

		$this->assertEquals([[], []], [$this->find($controls, 'sharesCapitalShare'), $this->find($controls, 'sharesProfitShare')], 'sans associé, aucune somme');
		$this->assertEquals(1, count($this->find($controls, 'associatesMissing')), 'seulement l\'absence d\'associé');

	}

	/** Un bénéfice sans impôt calculé laisse C1 vide : une alerte, avec la raison ; un déficit n'en a pas besoin. */
	public function testCorporateTaxUncomputed(): void {

		$control = $this->expect($this->getControls(cAssociate: new \Collection()), 'corporateTaxUncomputed');
		$this->assertEquals([ControlLib::ALERT, Form2065_2026Lib::NORMAL_BASE, CorporateTaxLib::ASSOCIATES_MISSING], [$control['level'], $control['case'], $control['gap']], 'sur C1, avec la raison');

		$this->assertEquals([], $this->find($this->getControls(profit: 0, cAssociate: new \Collection()), 'corporateTaxUncomputed'), 'sans bénéfice, rien à répartir');
		$this->assertEquals([], $this->find($this->getControls(), 'corporateTaxUncomputed'), 'l\'impôt calculé ne dit rien');

	}

	/** Un 101 nu ne dit pas si le capital est libéré : une alerte sous le taux réduit, rien sous le taux normal. */
	public function testCapitalUnsubdivided(): void {

		$balances = ['10100000' => -10000.0, '51200000' => 10000.0];

		$this->assertEquals(['10100000'], $this->expect($this->getControls(balances: $balances), 'capitalUnsubdivided')['gap'], 'le compte est nommé');
		$this->assertEquals([], $this->find($this->getControls(balances: ['10130000' => -10000.0]), 'capitalUnsubdivided'), 'un 1013 dit le capital versé');
		$this->assertEquals([], $this->find($this->getControls(balances: $balances + ['45620000' => 2000.0]), 'capitalUnsubdivided'), 'un capital non libéré n\'a pas le taux réduit, rien à vérifier');
		$this->assertEquals([], $this->find($this->getControls(balances: $balances, isCompany: FALSE), 'capitalUnsubdivided'), 'une entreprise individuelle n\'a pas la condition');
		$this->assertEquals([], $this->find($this->getControls(profit: -5000, balances: $balances), 'capitalUnsubdivided'), 'un déficit n\'a pas d\'impôt à réduire');

	}

	/** Les associés personnes morales qui, ensemble, feraient atteindre 75 % en capital et en droits sont nommés dans une seule alerte. */
	public function testNaturalSharesLegal(): void {

		$cAssociate = new \Collection([
			1 => $this->associate(1, Associate::NATURAL, 60.0, 60.0),
			2 => $this->associate(2, Associate::LEGAL, 30.0, 30.0),
			3 => $this->associate(3, Associate::LEGAL, 10.0, 10.0),
		]);

		$controls = $this->find($this->getControls(cAssociate: $cAssociate), 'naturalSharesLegal');

		$this->assertEquals([['Associé 2', 'Associé 3']], array_column($controls, 'gap'), 'une seule alerte nomme toutes les sociétés associées');
		$this->assertEquals([], $this->find($this->getControls(profit: -5000, cAssociate: $cAssociate), 'naturalSharesLegal'), 'un déficit n\'a pas d\'impôt à réduire');
		$this->assertEquals([], $this->find($this->getControls(cAssociate: $cAssociate, balances: ['45620000' => 2000.0]), 'naturalSharesLegal'), 'un capital non libéré n\'aurait pas le taux réduit, même au seuil');
		$this->assertEquals([], $this->find($this->getControls(turnover: 11000000, cAssociate: $cAssociate), 'naturalSharesLegal'), 'au-delà du plafond de chiffre d\'affaires, le seuil ne rendrait pas le taux réduit');

		$cAssociate = new \Collection([
			1 => $this->associate(1, Associate::NATURAL, 60.0, 60.0),
			2 => $this->associate(2, Associate::LEGAL, 30.0, 30.0),
		]);

		$this->assertEquals([], $this->find($this->getControls(cAssociate: $cAssociate), 'naturalSharesLegal'), 'des parts à 90 % laissent l\'impôt non calculé, l\'alerte des sommes suffit');

		$cAssociate = new \Collection([
			1 => $this->associate(1, Associate::NATURAL, 80.0, 80.0),
			2 => $this->associate(2, Associate::LEGAL, 20.0, 20.0),
		]);

		$this->assertEquals([], $this->find($this->getControls(cAssociate: $cAssociate), 'naturalSharesLegal'), 'le seuil atteint sans lui, rien à dire');

		$cAssociate = new \Collection([
			1 => $this->associate(1, Associate::NATURAL, 60.0, 60.0),
			2 => $this->associate(2, Associate::LEGAL, 20.0, 20.0),
			3 => $this->associate(3, Associate::LEGAL, 20.0, 20.0),
		]);

		$this->assertEquals([['Associé 2', 'Associé 3']], array_column($this->find($this->getControls(cAssociate: $cAssociate), 'naturalSharesLegal'), 'gap'), 'deux sociétés à 20 % sont nommées ensemble');

		$cAssociate = new \Collection([
			1 => $this->associate(1, Associate::NATURAL, 55.0, 55.0),
			2 => $this->associate(2, Associate::LEGAL, 15.0, 15.0),
			3 => $this->associate(3, Associate::LEGAL, 15.0, 15.0),
			4 => $this->associate(4, Associate::LEGAL, 15.0, 15.0),
		]);

		$this->assertEquals([['Associé 2', 'Associé 3', 'Associé 4']], array_column($this->find($this->getControls(cAssociate: $cAssociate), 'naturalSharesLegal'), 'gap'), 'trois sociétés dont aucune n\'atteint le seuil seule l\'atteignent ensemble');

		$cAssociate = new \Collection([
			1 => $this->associate(1, Associate::NATURAL, 60.0, 80.0),
			2 => $this->associate(2, Associate::LEGAL, 10.0, 20.0),
			3 => $this->associate(3, Associate::NATURAL, 30.0, 0.0),
		]);

		$this->assertEquals([], $this->find($this->getControls(cAssociate: $cAssociate), 'naturalSharesLegal'), 'les droits atteints sans lui et le capital à 90 % : la condition est déjà remplie');

	}

	private function getControls(int $profit = 50000, int $turnover = 300000, ?string $siret = self::SIRET, ?\Collection $cAssociate = NULL, array $balances = [], bool $isCompany = TRUE): array {

		// Une collection vide veut dire « aucun associé », le défaut en porte un seul à 100 %
		$cAssociate ??= new \Collection([1 => $this->associate(1, Associate::NATURAL, 100.0, 100.0)]);

		$corporateTax = CorporateTaxLib::compute(
			profit: $profit,
			startDate: '2026-01-01',
			endDate: '2026-12-31',
			turnover: $turnover,
			isCompany: $isCompany,
			isPaidUp: CorporateTaxLib::isPaidUp($balances),
			cAssociate: $cAssociate,
			paid: 0,
			credits: 0,
			annualPrevious: NULL,
			isPreviousIncomeTax: FALSE,
			previous: NULL
		);

		$gaps = array_fill_keys(['balance', 'bondPremium', 'unclassified', 'bare', 'liaison', 'register', 'excess', 'amortizationUnmatched', 'parts', 'carryBack', 'valueAddedDisposals', 'disposals', 'disposalTitles', 'subsidiaryMissing'], [])
			+ array_fill_keys(['unpriced', 'participationUndated', 'disposalTitlesUnread'], 0)
			+ ShareLib::getSumGaps2033($isCompany, $cAssociate);

		$taxReturnData = [
			'gaps' => $gaps,
			'isCompany' => $isCompany,
			'cAssociate' => $cAssociate,
			'balances' => $balances,
			'corporateTax' => $corporateTax,
			'taxReturn' => ['cases' => [Form2033_2026Lib::PROFIT => $profit]],
			'form2065' => ['cases' => [Form2065_2026Lib::SIRET => ['value' => $siret]]],
			'toFill' => [],
		];

		// Un exercice clos en engagement : ni la tenue de trésorerie ni la date du jour n'ajoutent de contrôle
		$eFinancialYear = new \financialYear\FinancialYear(['status' => \financialYear\FinancialYear::CLOSE, 'closeDate' => '2027-03-31', 'accountingType' => \financialYear\FinancialYear::ACCRUAL]);

		return ControlLib::getForm2033($eFinancialYear, $taxReturnData, Form2033_2026Lib::class);

	}

	private function associate(int $id, string $type, float $capitalShare, float $profitShare): Associate {
		return new Associate(['id' => $id, 'type' => $type, 'legalName' => 'Associé '.$id, 'capitalShare' => $capitalShare, 'profitShare' => $profitShare]);
	}

	private function find(array $controls, string $code): array {
		return array_values(array_filter($controls, fn(array $control) => $control['code'] === $code));
	}

	private function expect(array $controls, string $code): array {

		$found = $this->find($controls, $code);
		$this->assertEquals(1, count($found), 'un seul contrôle '.$code);

		return $found[0] ?? [];

	}

}
?>
