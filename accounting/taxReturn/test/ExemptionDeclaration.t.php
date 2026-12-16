<?php
namespace taxReturn;

/**
 * L'exonération du 151 septies proposée à la ligne 7 de la page 1, de bout en bout (lot L9c de la liasse fiscale,
 * plan du 20/10/2026, go) : la vente d'une fiche, la liasse lue par `TaxReturnLib::getData()`, et
 * FR qui déduit la plus-value à court terme exonérée telle que la page 1 l'affiche.
 *
 * Décor : F1, un tracteur de 1 200 € acquis le 01/01/2026 et vendu 2 000 € HT le 30/06/2026 (`\asset\SaleFixtureTest`),
 * une plus-value à court terme. Le régime, la forme et l'année de création se posent en mémoire sur les éléments
 * que lit la liasse : seule l'exonération les lit, et chaque cas veut une issue différente.
 *
 * Lancement : dev/test package=taxReturn file=ExemptionDeclaration
 */
class ExemptionDeclarationTest extends \asset\SaleFixtureTest {

	/** Sans aucune ligne au cadre E, les deux cases restent vides et non marquées (Q1). */
	public function testNothingIsProposedWithoutADisposal(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$data = $this->getData(2010);

		$this->assertEquals([], $data['exemption']);

		foreach([DeclarationLib::SHORT_EXEMPT, DeclarationLib::LONG_EXEMPT] as $code) {
			$this->assertEquals([NULL, FALSE], [$data['declaration']['cases'][$code]['value'], $data['declaration']['cases'][$code]['isToFill']], $code);
		}

	}

	/** Cinq ans d'activité et une structure au micro-BA, sous le premier seuil : la plus-value à court terme est exonérée en totalité. */
	public function testAFullExemptionIsProposedAndDeducted(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->sell();

		$data = $this->getData(2010);
		$short = $data['disposalTotals']['short'];

		$this->assertEquals(TRUE, $short > 0, 'le décor vend à plus-value');
		$this->assertEquals([1.0, ExemptionLib::MICRO], [$data['exemption']['rate'], $data['exemption']['reason']]);
		$this->assertEquals($short, $data['declaration']['cases'][DeclarationLib::SHORT_EXEMPT]['value'], 'la plus-value nette à court terme, exonérée en totalité');
		$this->assertEquals($short, $this->getDeduction($data), 'FR la déduit');

		$this->saveCase(DeclarationLib::SHORT_EXEMPT, 100, $short);

		$data = $this->getData(2010);

		$this->assertEquals([100, TRUE], [$data['declaration']['cases'][DeclarationLib::SHORT_EXEMPT]['value'], $data['declaration']['cases'][DeclarationLib::SHORT_EXEMPT]['isManual']], 'le montant reste modifiable');
		$this->assertEquals(100, $this->getDeduction($data), 'FR suit la saisie de la page 1');

	}

	/** Sans année de création, l'exonération ne se tranche pas : la case se renseigne, et FR ne déduit rien. */
	public function testAnExemptionToVerifyIsToFill(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->sell();

		$data = $this->getData(NULL);

		$this->assertEquals(ExemptionLib::STARTED_AT_MISSING, $data['exemption']['reason']);
		$this->assertEquals([NULL, TRUE], [$data['declaration']['cases'][DeclarationLib::SHORT_EXEMPT]['value'], $data['declaration']['cases'][DeclarationLib::SHORT_EXEMPT]['isToFill']]);
		$this->assertEquals(NULL, $this->getDeduction($data));
		$this->assertEquals(TRUE, in_array(DeclarationLib::SHORT_EXEMPT, $this->getToFill($data), TRUE), 'elle entre au contrôle des cases à renseigner');

	}

	/** Une activité commencée en 2024 n'a pas cinq ans à la clôture de 2026 : 0, avec sa raison. */
	public function testOutOfConditionsIsZero(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->sell();

		$data = $this->getData(2024);

		$this->assertEquals([0.0, ExemptionLib::ACTIVITY], [$data['exemption']['rate'], $data['exemption']['reason']]);
		$this->assertEquals([0, FALSE], [$data['declaration']['cases'][DeclarationLib::SHORT_EXEMPT]['value'], $data['declaration']['cases'][DeclarationLib::SHORT_EXEMPT]['isToFill']]);
		$this->assertEquals(NULL, $this->getDeduction($data), 'une ligne à zéro ne s\'affiche pas en FR');

	}

	/**
	 * Une moins-value seule, sous une exonération qui ne se tranche pas : l'absence de plus-value nette passe avant
	 * la condition qui manque, la case vaut 0 et n'est pas à renseigner (décision du 20/10/2026).
	 */
	public function testWithoutANetGainNothingIsToFill(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->sell(500.0);

		$data = $this->getData(NULL);

		$this->assertEquals(TRUE, $data['disposalTotals']['short'] < 0, 'le décor vend à moins-value');
		$this->assertEquals(ExemptionLib::NO_GAIN, $data['exemption']['reason']);

		foreach([DeclarationLib::SHORT_EXEMPT, DeclarationLib::LONG_EXEMPT] as $code) {
			$this->assertEquals([0, FALSE], [$data['declaration']['cases'][$code]['value'], $data['declaration']['cases'][$code]['isToFill']], $code);
		}

	}

	private function sell(float $amountSold = self::AMOUNT): void {

		\asset\AssetLib::disposeFromInput($this->createAsset(), $this->input(['thirdParty' => (string)$this->eThirdParty()['id'], 'amountSold' => (string)$amountSold]), sale: TRUE);

	}

	/**
	 * La liasse de l'exercice de vente, d'une entreprise individuelle au micro-BA à l'impôt sur le revenu, créée
	 * l'année donnée.
	 */
	private function getData(?int $startedAt): array {

		[$eStructure, $eFinancialYear] = $this->getContext($startedAt);

		return TaxReturnLib::getData($eStructure, $eFinancialYear, TRUE, TaxReturnLib::getAncillary($eFinancialYear, \overview\ThresholdLib::getArticle75($eStructure, $eFinancialYear)));

	}

	private function getContext(?int $startedAt): array {

		$eStructure = $this->getStructure();
		$eStructure['startedAt'] = $startedAt;

		$eFinancialYear = $this->eFinancialYear();
		$eFinancialYear['taxSystem'] = \financialYear\FinancialYear::MICRO_BA;
		$eFinancialYear['incomeTax'] = \financialYear\FinancialYear::IR;
		$eFinancialYear['legalCategory'] = \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL;

		return [$eStructure, $eFinancialYear];

	}

	private function getDeduction(array $data): ?int {

		$line = ResultLib::getPrecomputedLine($data['result'], ResultLib::DEDUCTIONS, ResultLib::SHORT_EXEMPT);

		return ($line === NULL) ? NULL : $line['value'];

	}

	private function getToFill(array $data): array {

		return array_keys(array_filter($data['declaration']['cases'], fn(array $case) => $case['isToFill']));

	}

	private function saveCase(string $code, int $value, ?int $computed): void {

		$eEntry = new Entry(['financialYear' => $this->eFinancialYear()]);

		$fw = new \FailWatch();
		$eEntry->build(['code', 'value'], ['code' => $code, 'value' => (string)$value]);
		$this->assertEquals(TRUE, $fw->ok(), $code.' se construit');

		EntryLib::saveCase($eEntry, $computed);

	}

}
?>
