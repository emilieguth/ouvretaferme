<?php
namespace taxReturn;

/**
 * Les saisies de la liasse 2033 (lot 2033, B2b) : une case à renseigner s'enregistre par le même Entry que la
 * 2139, et refreshEntries2033() la relit dans les « dont » qui dépassent leur ligne et dans les contrôles.
 *
 * La correspondance elle-même est couverte sans base par Form2033 ; ce fichier vérifie le trajet d'une saisie,
 * dans la transaction d'AccountingTest.
 *
 * Lancement : dev/test package=taxReturn file=Form2033Entry
 */
class Form2033EntryTest extends \account\AccountingTest {

	const YEAR = '2025';

	/**
	 * Une saisie porte son auteur, et le CLI n'a personne de connecté.
	 */
	public function setUp(): void {

		parent::setUp();

		\user\ConnectionLib::setOnline($this->getAdministrator());

	}

	public function tearDown(): void {

		\user\ConnectionLib::setOnline(new \user\User());

		parent::tearDown();

	}

	/** Chaque case à renseigner ou précalculée de la 2033 et de l'onglet de l'impôt sur les sociétés se construit, une ligne du cadre C aussi, une case qui n'existe dans aucun formulaire est refusée. */
	public function testCodes(): void {

		foreach(array_merge(Form2033_2026Lib::TO_FILL, TaxReturnLib::getPrecomputed2033(), CorporateTaxLib::ENTERED) as $code) {

			$fw = new \FailWatch();
			new Entry()->build(['code', 'value'], ['code' => (string)$code, 'value' => '10']);

			$this->assertEquals(TRUE, $fw->ok(), $code.' se construit');

		}

		$fw = new \FailWatch();
		new Entry()->build(['code', 'value'], ['code' => '999', 'value' => '10']);

		$this->assertEquals(FALSE, $fw->ok(), '999 est refusé');

		$fw = new \FailWatch();
		new Entry()->build(['code', 'label', 'value'], ['code' => Result2033Lib::PROVISIONS, 'label' => 'Provision pour litige', 'value' => '10']);

		$this->assertEquals(TRUE, $fw->ok(), 'une ligne du cadre C du 2033-D se construit');

	}

	/** Sans saisie, chaque case à renseigner l'attend et le dit par un contrôle. */
	public function testToFillWithoutEntry(): void {

		$data = $this->getData();

		$this->assertEquals(count(TaxReturnLib::getPrecomputed2033()) + count(Form2033_2026Lib::TO_FILL) + count(CorporateTaxLib::ENTERED), count($data['toFill']), 'toutes les cases à renseigner et les précalculées, la TVA collectée et le feuillet de l\'impôt sur les sociétés compris');
		$this->assertEquals(NULL, $data['toFill']['193']['value'], '193 vide');
		$this->assertEquals(TRUE, $data['toFill']['193']['isToFill'], '193 à renseigner');
		$this->assertEquals(TRUE, in_array('193', $this->getControlCases($data, 'toFill'), TRUE), 'un contrôle demande 193');
		$this->assertEquals([], array_intersect(['018', '380', '381', '325', '327'], array_map(strval(...), array_keys($data['toFill']))), 'ce qui reste vide à l\'IS ne se demande pas');

	}

	/** Une saisie se relit, lève son contrôle, et un « dont » plus grand que sa ligne est signalé. */
	public function testEntryIsRead(): void {

		$eFinancialYear = $this->financialYearByYear(self::YEAR);
		$data = $this->getData();

		$line = (int)$data['taxReturn']['cases']['040'];

		$this->saveCase($eFinancialYear, '193', $line + 1000);

		$data = TaxReturnLib::refreshEntries2033($eFinancialYear, $data);

		$this->assertEquals($line + 1000, (int)$data['toFill']['193']['value'], '193 relue');
		$this->assertEquals(FALSE, $data['toFill']['193']['isToFill'], '193 n\'est plus à renseigner');
		$this->assertEquals(FALSE, in_array('193', $this->getControlCases($data, 'toFill'), TRUE), 'plus de contrôle qui la demande');
		$this->assertEquals('040', $data['gaps']['parts']['193']['line'] ?? NULL, '193 dépasse sa ligne 040');
		$this->assertEquals(TRUE, in_array('193', $this->getControlCases($data, 'parts'), TRUE), 'et un contrôle le dit');

		EntryLib::reset($eFinancialYear, '193');

		$data = TaxReturnLib::refreshEntries2033($eFinancialYear, $data);

		$this->assertEquals(TRUE, $data['toFill']['193']['isToFill'], '193 effacée redevient à renseigner');
		$this->assertEquals(FALSE, isset($data['gaps']['parts']['193']), 'et ne dépasse plus rien');

	}

	/** Sous le seuil du 2033-E, ses cases ne se demandent pas ; au-delà, ses effectifs se demandent et ses autres saisies jamais, et un effectif saisi se relit dans sa valeur ajoutée. */
	public function testValueAddedThreshold(): void {

		$eFinancialYear = $this->financialYearByYear(self::YEAR);
		$data = $this->getData();

		$codes = array_merge(Form2033_2026Lib::HEADCOUNTS, Form2033_2026Lib::VALUE_ADDED_TO_FILL);

		// Le décor ne choisit pas son chiffre d'affaires : il se pose sur la case, que le seuil lit
		$data['taxReturn']['cases'] = array_replace($data['taxReturn']['cases'], ['210' => 0, '214' => 0, '218' => Form2033_2026Lib::VALUE_ADDED_THRESHOLD]);
		$data = TaxReturnLib::refreshEntries2033($eFinancialYear, $data);

		$this->assertEquals(FALSE, $data['valueAdded']['isRequired'], 'au seuil, le 2033-E n\'est pas dû');
		$this->assertEquals([], array_intersect($codes, $this->getControlCases($data, 'toFill')), 'aucune de ses cases ne se demande');

		$data['taxReturn']['cases']['218'] = Form2033_2026Lib::VALUE_ADDED_THRESHOLD + 1;
		$data = TaxReturnLib::refreshEntries2033($eFinancialYear, $data);

		$this->assertEquals(TRUE, $data['valueAdded']['isRequired'], 'au-delà, il est dû');
		$this->assertEquals(Form2033_2026Lib::HEADCOUNTS, array_values(array_intersect($codes, $this->getControlCases($data, 'toFill'))), 'ses effectifs se demandent, ses autres saisies jamais, une case vide y valant zéro');

		$this->saveCase($eFinancialYear, '376', 3);
		$this->saveCase($eFinancialYear, '657', 4);
		$this->saveCase($eFinancialYear, '310E', 1200);

		$before = (int)$data['taxReturn']['cases']['152'];
		$subsidies = $data['taxReturn']['cases']['137'];
		$profit = $data['taxReturn']['cases']['310'];

		$data = TaxReturnLib::refreshEntries2033($eFinancialYear, $data);

		$this->assertEquals(3, (int)$data['toFill']['376']['value'], 'l\'effectif moyen se relit');
		$this->assertEquals('376', $data['gaps']['parts']['657']['line'] ?? NULL, 'des apprentis plus nombreux que l\'effectif sont signalés');
		$this->assertEquals($before + 1200, (int)$data['taxReturn']['cases']['152'], 'les loyers saisis entrent dans le total 3');
		$this->assertEquals([$subsidies, $profit], [$data['taxReturn']['cases']['137'], $data['taxReturn']['cases']['310']], 'la valeur ajoutée et les loyers du 2033-E laissent les subventions du 2033-A et le bénéfice du 2033-B');

	}

	/** Un « dont » égal à sa ligne n'est pas signalé. */
	public function testPartEqualToItsLine(): void {

		$eFinancialYear = $this->financialYearByYear(self::YEAR);
		$data = $this->getData();

		$this->saveCase($eFinancialYear, '193', (int)$data['taxReturn']['cases']['040']);

		$data = TaxReturnLib::refreshEntries2033($eFinancialYear, $data);

		$this->assertEquals(FALSE, isset($data['gaps']['parts']['193']), '193 égal à 040 ne dépasse rien');

	}

	/** 374 reprend la TVA collectée des déclarations, vaut zéro sans assujettissement, se renseigne quand les déclarations ne la disent pas, un 0 compris, et une saisie remplace le calcul. */
	public function testCollectedVat(): void {

		$eFinancialYear = $this->financialYearByYear(self::YEAR);
		$data = $this->getData();

		$data['collectedVat']['value'] = 1234;
		$case = TaxReturnLib::refreshEntries2033($eFinancialYear, $data)['toFill'][Form2033_2026Lib::COLLECTED_VAT];

		$this->assertEquals([1234, FALSE, FALSE], [$case['value'], $case['isManual'], $case['isToFill']], 'les déclarations disent la TVA collectée');

		$data['collectedVat'] = VatLib::compute([], $eFinancialYear['startDate'], $eFinancialYear['endDate'], FALSE);
		$case = TaxReturnLib::refreshEntries2033($eFinancialYear, $data)['toFill'][Form2033_2026Lib::COLLECTED_VAT];

		$this->assertEquals([0, FALSE], [$case['value'], $case['isToFill']], 'non assujettie et sans déclaration, rien n\'est collecté');

		$data['collectedVat'] = VatLib::compute([], $eFinancialYear['startDate'], $eFinancialYear['endDate'], TRUE);
		$case = TaxReturnLib::refreshEntries2033($eFinancialYear, $data)['toFill'][Form2033_2026Lib::COLLECTED_VAT];

		$this->assertEquals([NULL, TRUE], [$case['value'], $case['isToFill']], 'assujettie, sans déclaration qui couvre l\'exercice, 374 se renseigne');

		$this->saveCase($eFinancialYear, Form2033_2026Lib::COLLECTED_VAT, 0);
		$case = TaxReturnLib::refreshEntries2033($eFinancialYear, $data)['toFill'][Form2033_2026Lib::COLLECTED_VAT];

		$this->assertEquals([0, FALSE, FALSE], [$case['value'], $case['isManual'], $case['isToFill']], 'un 0 saisi sans calcul renseigne la case, sans rien remplacer');

		$data['collectedVat']['value'] = 1234;
		$this->saveCase($eFinancialYear, Form2033_2026Lib::COLLECTED_VAT, 500);
		$case = TaxReturnLib::refreshEntries2033($eFinancialYear, $data)['toFill'][Form2033_2026Lib::COLLECTED_VAT];

		$this->assertEquals([500, 1234, TRUE], [$case['value'], $case['computed'], $case['isManual']], 'une saisie remplace le calcul des déclarations');

	}

	/** Les acomptes versés remplacent leur calcul sur le compte 444, les crédits d'impôt se saisissent, et une saisie effacée rend le calcul. */
	public function testCorporateTaxEntries(): void {

		$eFinancialYear = $this->financialYearByYear(self::YEAR);
		$data = $this->getData();

		$paid = $data['toFill'][CorporateTaxLib::PAID]['value'] + 500;

		$this->saveCase($eFinancialYear, CorporateTaxLib::PAID, $paid);
		$this->saveCase($eFinancialYear, CorporateTaxLib::CREDITS, 120);

		$toFill = TaxReturnLib::refreshEntries2033($eFinancialYear, $data)['toFill'];

		$this->assertEquals([$paid, TRUE], [(int)$toFill[CorporateTaxLib::PAID]['value'], $toFill[CorporateTaxLib::PAID]['isManual']], 'les acomptes saisis remplacent le compte 444');
		$this->assertEquals(120, (int)$toFill[CorporateTaxLib::CREDITS]['value'], 'les crédits d\'impôt se relisent');

		EntryLib::reset($eFinancialYear, CorporateTaxLib::PAID);

		$toFill = TaxReturnLib::refreshEntries2033($eFinancialYear, $data)['toFill'];

		$this->assertEquals([$paid - 500, FALSE], [(int)$toFill[CorporateTaxLib::PAID]['value'], $toFill[CorporateTaxLib::PAID]['isManual']], 'effacés, ils reprennent le compte 444');

	}

	/** Le registre et le compte 145 qui diffèrent font une alerte, comme au 2139-E. */
	public function testExcessGap(): void {

		$data = $this->getData();

		$this->assertEquals(TRUE, is_array($data['gaps']['excess']), 'la 2033 calcule l\'écart du registre');

		$data['gaps']['excess'] = ['dotation' => ['register' => 1200, 'account' => 1000, 'difference' => 200, 'isRounding' => FALSE]];
		$controls = array_values(array_filter(
			TaxReturnLib::refreshEntries2033($this->financialYearByYear(self::YEAR), $data)['controls'],
			fn($control) => $control['code'] === 'excess'
		));

		$this->assertEquals([['dotation', 200]], array_map(fn($control) => [$control['key'], $control['amount']], $controls), 'une alerte sur les dotations, du montant de l\'écart');

	}

	private function getData(): array {

		$eFinancialYear = $this->financialYearByYear(self::YEAR);

		// L'identité de la liasse lit le nom et le SIRET de la structure
		$eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId($this->eStructure['id'])
			->get();

		return TaxReturnLib::getData2033(
			$eStructure,
			$eFinancialYear,
			\structure\ConfigurationLib::getHasVatByDate($eStructure, $eFinancialYear['startDate'])
		);

	}

	private function saveCase(\financialYear\FinancialYear $eFinancialYear, string $code, int $value): void {

		$eEntry = new Entry(['financialYear' => $eFinancialYear]);

		$fw = new \FailWatch();
		$eEntry->build(['code', 'value'], ['code' => $code, 'value' => (string)$value]);
		$this->assertEquals(TRUE, $fw->ok(), $code.' se construit');

		EntryLib::saveCase($eEntry, NULL);

	}

	private function getAdministrator(): \user\User {

		return \structure\Member::model()
			->select(['user'])
			->join(\structure\Role::model(), 'm1.role = m2.id AND m2.admin = 1')
			->where('m1.structure', $this->eStructure['id'])
			->where('m1.status', \structure\Member::IN)
			->sort(['m1.id' => SORT_ASC])
			->get()['user'];

	}

	private function getControlCases(array $data, string $code): array {

		$cases = [];

		foreach($data['controls'] as $control) {
			if($control['code'] === $code) {
				$cases[] = $control['case'];
			}
		}

		return $cases;

	}

}
?>
