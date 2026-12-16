<?php
namespace taxReturn;

/**
 * La 2065 et la 2065 bis (Form2065_2026Lib::compute()) : le résultat fiscal ventilé entre les deux taux de l'impôt
 * calculé, les cases recopiées du 2033, les salaires du cadre J, le total du cadre G, le cadre H selon la forme
 * juridique et l'identité pré-calculée remplacée. Identité, soldes, cases et saisies posés à la main : aucune
 * requête, l'impôt passant par CorporateTaxLib::compute(), pur lui aussi.
 *
 * Lancement : dev/test package=taxReturn file=Form2065
 */
class Form2065Test extends \Test {

	/** Le bénéfice se ventile entre les deux taux de l'impôt calculé, sans déficit. */
	public function testResult(): void {

		$cases = $this->compute(profit: 100000)['cases'];

		$this->assertEquals([57500, 42500, NULL], $this->getValues($cases, Form2065_2026Lib::RESULT), '42 500 € à 15 %, le reste au taux normal');
		$this->assertEquals(ResultLib::COPIED, $cases[Form2065_2026Lib::NORMAL_BASE]['nature'], 'le résultat se recopie, il ne se saisit pas');

		$form2065 = $this->compute(profit: 0, values: [Form2033_2026Lib::LOSS => 12345.4]);

		$this->assertEquals([NULL, NULL, 12345], $this->getValues($form2065['cases'], Form2065_2026Lib::RESULT), 'un déficit se reporte de la ligne 372, arrondi à l\'euro, et un bénéfice nul laisse les deux taux vides');

		$cases = $this->compute(profit: 30000, values: [Form2033_2026Lib::LOSS => 0.0])['cases'];

		$this->assertEquals([NULL, 30000, NULL], $this->getValues($cases, Form2065_2026Lib::RESULT), 'sous le plafond, rien au taux normal, et une ligne 372 à zéro ne fait pas de déficit');

	}

	/** Sans associé saisi, le partage entre les taux n'est pas connu : les deux cases restent vides, avec la raison. */
	public function testResultWithoutAssociate(): void {

		$form2065 = $this->compute(profit: 100000, cAssociate: new \Collection());

		$this->assertEquals([NULL, NULL, NULL], $this->getValues($form2065['cases'], Form2065_2026Lib::RESULT), 'rien ne se ventile');
		$this->assertEquals([CorporateTaxLib::ASSOCIATES_MISSING], $form2065['corporateTaxReasons'], 'la raison suit, pour la note de l\'écran');

	}

	/** C2 recopie le total des plus-values à 0 % du 2033-C, C3 la ligne 342. */
	public function testGainsAndAllowances(): void {

		$cases = $this->compute(values: [
			Form2033_2026Lib::DISPOSAL_GRAND_TOTALS['long0'] => 2500.0,
			Form2033_2026Lib::ALLOWANCES => 800.0,
		])['cases'];

		$this->assertEquals([2500, 800], [$cases[Form2065_2026Lib::LONG_GAIN_ZERO]['value'], $cases[Form2065_2026Lib::ALLOWANCES]['value']], 'C2 et C3');

		$cases = $this->compute()['cases'];

		$this->assertEquals([NULL, NULL], [$cases[Form2065_2026Lib::LONG_GAIN_ZERO]['value'], $cases[Form2065_2026Lib::ALLOWANCES]['value']], 'vides quand le 2033 ne porte rien');

		$cases = $this->compute(values: [Form2033_2026Lib::DISPOSAL_GRAND_TOTALS['long0'] => -1500.0])['cases'];

		$this->assertEquals(0, $cases[Form2065_2026Lib::LONG_GAIN_ZERO]['value'], 'une moins-value nette ne fait aucune plus-value à 0 %, elle se réintègre en 330');

	}

	/** Les salaires se lisent au débit des comptes 641 et se remplacent, la DSN faisant foi. */
	public function testSalaries(): void {

		$balances = [
			'64110000' => 30000.4,
			'64140000' => 11727.0,
			'64500000' => 9000.0,
			'60100000' => 5000.0,
		];

		$case = $this->compute(balances: $balances)['cases'][Form2065_2026Lib::SALARIES];

		$this->assertEquals([ResultLib::PRECOMPUTED, 41727, 41727, FALSE], [$case['nature'], $case['computed'], $case['value'], $case['isManual']], 'le 641 seul, sans les charges sociales du 645');

		$this->assertEquals(NULL, $this->compute(balances: ['64110000' => -200.0])['cases'][Form2065_2026Lib::SALARIES]['value'], 'un solde créditeur ne fait aucun salaire');

		$case = $this->compute(balances: $balances, entries: [Form2065_2026Lib::SALARIES => $this->amount(42000, 41727)])['cases'][Form2065_2026Lib::SALARIES];

		$this->assertEquals([41727, 42000, TRUE, NULL], [$case['computed'], $case['value'], $case['isManual'], $case['changed']], 'remplacée, la saisie prime et garde son calcul');

	}

	/** Le total du cadre G additionne a à e, sans les « dont » i et j. */
	public function testDistributions(): void {

		$this->assertEquals(NULL, $this->compute()['cases'][Form2065_2026Lib::DISTRIBUTED_TOTAL]['value'], 'rien de saisi, rien au total');

		$cases = $this->compute(entries: [
			Form2065_2026Lib::DISTRIBUTED => $this->amount(10000),
			Form2065_2026Lib::LOANS => $this->amount(2000),
			Form2065_2026Lib::ELIGIBLE => $this->amount(10000),
		])['cases'];

		$this->assertEquals(12000, $cases[Form2065_2026Lib::DISTRIBUTED_TOTAL]['value'], 'a et d, sans i');
		$this->assertEquals(FALSE, $cases[Form2065_2026Lib::DISTRIBUTED_BRANCH]['isToFill'], 'une distribution vide n\'est pas réclamée');

	}

	/** Le cadre H vise la famille des SARL, la société créée de fait et la SEP, ni la SCEA, ni l'EARL, ni le GAEC. */
	public function testPartners(): void {

		foreach([5410, 2200, 2300] as $legalCategory) {
			$this->assertEquals(TRUE, $this->compute(legalCategory: $legalCategory)['isPartners'], 'la catégorie '.$legalCategory);
		}

		foreach([\structure\StructureSetting::CATEGORIE_GAEC, 6597, 6598, NULL] as $legalCategory) {
			$this->assertEquals(FALSE, $this->compute(legalCategory: $legalCategory)['isPartners'], 'pas la catégorie '.var_export($legalCategory, TRUE));
		}

		$form2065 = $this->compute(legalCategory: 5410, shares: [
			1 => [Form2065_2026Lib::PARTNER_SALARY => $this->amount(24000)],
		]);

		$this->assertEquals([24000, NULL, NULL], $this->getValues($form2065['partners'][1], Form2065_2026Lib::PARTNER_CODES), 'les montants d\'un associé');
		$this->assertEquals([NULL, NULL, NULL], $this->getValues($form2065['partners'][2], Form2065_2026Lib::PARTNER_CODES), 'un associé sans saisie');

	}

	/** L'identité se pré-calcule de la structure, se remplace, et signale un calcul qui a changé depuis la saisie. */
	public function testIdentity(): void {

		$cases = $this->compute()['cases'];

		$this->assertEquals(['SARL du Pré Haut', NULL, ResultLib::PRECOMPUTED], [$cases[Form2065_2026Lib::NAME]['value'], $cases[Form2065_2026Lib::EMAIL]['value'], $cases[Form2065_2026Lib::NAME]['nature']], 'la dénomination de la structure, pas d\'adresse électronique');
		$this->assertEquals(['00000000000000', '2026-01-01', 1, 1], [$cases[Form2065_2026Lib::SIRET]['value'], $cases[Form2065_2026Lib::START]['value'], $cases[Form2065_2026Lib::SIMPLIFIED]['value'], $cases[Form2065_2026Lib::COMPUTERIZED]['value']], 'le SIRET, les dates, le régime et la comptabilité se recopient');

		$case = $this->compute(entries: [Form2065_2026Lib::NAME => $this->text('SARL Le Pré Haut', 'SARL du Pré Haut')])['cases'][Form2065_2026Lib::NAME];

		$this->assertEquals(['SARL Le Pré Haut', TRUE, NULL], [$case['value'], $case['isManual'], $case['changed']], 'remplacée, même calcul qu\'à la saisie');

		$case = $this->compute(entries: [Form2065_2026Lib::NAME => $this->text('SARL Le Pré Haut', 'SARL du Bourg')])['cases'][Form2065_2026Lib::NAME];

		$this->assertEquals(['from' => 'SARL du Bourg', 'to' => 'SARL du Pré Haut'], $case['changed'], 'la structure a changé de nom depuis la saisie');

	}

	/** Seuls les montants entrent dans la comparaison d'un dépôt, et une case recopiée ne se saisit pas. */
	public function testCaseValues(): void {

		$values = Form2065_2026Lib::getCaseValues($this->compute(profit: 100000));

		$this->assertEquals(FALSE, array_key_exists(Form2065_2026Lib::NAME, $values), 'pas la dénomination');
		$this->assertEquals(FALSE, array_key_exists(Form2065_2026Lib::START, $values), 'pas une date');
		$this->assertEquals(57500, $values[Form2065_2026Lib::NORMAL_BASE], 'le résultat au taux normal');

		$this->assertEquals([FALSE, FALSE, TRUE, TRUE], [
			Form2065_2026Lib::isEditable(Form2065_2026Lib::NORMAL_BASE),
			Form2065_2026Lib::isEditable(Form2065_2026Lib::DISTRIBUTED_TOTAL),
			Form2065_2026Lib::isEditable(Form2065_2026Lib::SALARIES),
			Form2065_2026Lib::isEditable(Form2065_2026Lib::NAME),
		], 'ce que la liasse recopie ne se saisit pas');

		$before = $this->compute(profit: 100000);
		$after = $this->compute(profit: 100000, cAssociate: new \Collection());

		$this->assertEquals([Form2065_2026Lib::NORMAL_BASE, Form2065_2026Lib::REDUCED_BASE], Form2065_2026Lib::getChanged($before, $after), 'les cases qui changent entre deux calculs');

	}

	/**
	 * Aucun code de la 2065 ne croise un code de la page 1 de la 2139 ni du 2033, et aucun ne dépasse la colonne
	 * `code` de Entry.
	 */
	public function testCodes(): void {

		$codes = array_merge(array_keys(Form2065_2026Lib::CASES), Form2065_2026Lib::PARTNER_CODES);

		$this->assertEquals([], array_intersect($codes, array_keys(DeclarationLib::CASES)), 'aucun code de la 2139');
		$this->assertEquals([], array_intersect($codes, TaxReturnLib::getEntered()), 'aucun code saisi du 2033');
		$this->assertEquals([], array_filter($codes, fn(string $code) => mb_strlen($code) > 20), '20 caractères au plus');

	}

	/**
	 * La carte des écarts depuis le dépôt nomme chaque montant que la 2065 et l'impôt sur les sociétés versent à la
	 * comparaison (TaxReturnLib::getCaseValues2033()) : un code qu'elle ne saurait pas libeller ferait tomber l'écran
	 * de la liasse déposée.
	 */
	public function testDepositLabels(): void {

		$corporateTaxCodes = array_keys($this->computeCorporateTax(100000, $this->getAssociates())['cases']);

		$this->assertEquals(CorporateTaxLib::CASES, $corporateTaxCodes, 'CorporateTaxLib::CASES nomme toutes les cases de l\'impôt');

		$uiControl = new Form2033ControlUi();
		$missing = [];

		foreach(array_merge(array_keys(Form2065_2026Lib::getCaseValues($this->compute(profit: 100000))), $corporateTaxCodes) as $code) {

			if($uiControl->getCaseLabel($code, NULL) === '' or $uiControl->getCaseWhere($code, NULL) === '') {
				$missing[] = $code;
			}

		}

		$this->assertEquals([], $missing, 'chaque montant comparé au dépôt a un libellé et un cadre');

	}

	private function compute(int $profit = 0, array $balances = [], array $values = [], ?\Collection $cAssociate = NULL, ?int $legalCategory = 6598, array $entries = [], array $shares = []): array {

		$cAssociate ??= $this->getAssociates();

		$corporateTax = $this->computeCorporateTax($profit, $cAssociate);

		return Form2065_2026Lib::compute(
			identity: [
				'name' => 'SARL du Pré Haut',
				'address' => '4 chemin des Saules, 00000 Ailleurs',
				'oldAddress' => NULL,
				'email' => NULL,
				'siret' => '00000000000000',
				'startDate' => '2026-01-01',
				'endDate' => '2026-12-31',
			],
			balances: $balances,
			values: $values + [
				Form2033_2026Lib::LOSS => NULL,
				Form2033_2026Lib::DISPOSAL_GRAND_TOTALS['long0'] => NULL,
				Form2033_2026Lib::ALLOWANCES => NULL,
			],
			corporateTax: $corporateTax,
			legalCategory: $legalCategory,
			cAssociate: $cAssociate,
			entries: $entries,
			shares: $shares
		);

	}

	private function getAssociates(): \Collection {

		return new \Collection([
			1 => new Associate(['id' => 1, 'type' => Associate::NATURAL, 'capitalShare' => 60.0, 'profitShare' => 60.0]),
			2 => new Associate(['id' => 2, 'type' => Associate::NATURAL, 'capitalShare' => 40.0, 'profitShare' => 40.0]),
		]);

	}

	private function computeCorporateTax(int $profit, \Collection $cAssociate): array {

		return CorporateTaxLib::compute(
			profit: $profit,
			startDate: '2026-01-01',
			endDate: '2026-12-31',
			turnover: 500000,
			isCompany: TRUE,
			isPaidUp: TRUE,
			cAssociate: $cAssociate,
			paid: 0,
			credits: 0,
			annualPrevious: NULL,
			isPreviousIncomeTax: FALSE,
			previous: NULL
		);

	}

	private function getValues(array $cases, array $codes): array {
		return array_map(fn(string $code) => $cases[$code]['value'], $codes);
	}

	/** Une saisie de montant, telle que EntryLib::getByFinancialYear() la rend. */
	private function amount(int $value, ?int $computed = NULL): array {
		return ['value' => $value, 'computed' => $computed, 'text' => NULL, 'computedText' => NULL];
	}

	private function text(string $text, string $computedText): array {
		return ['value' => NULL, 'computed' => NULL, 'text' => $text, 'computedText' => $computedText];
	}

}
?>
