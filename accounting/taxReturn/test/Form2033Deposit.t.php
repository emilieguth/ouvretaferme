<?php
namespace taxReturn;

/**
 * Le dépôt de la liasse 2033 (lot 2033, B5) : sa photo garde son formulaire dans la colonne et se relit sans case à
 * renseigner, le déficit restant à reporter (870) d'une 2033 déposée devient le déficit antérieur (982) de l'exercice
 * suivant (CL-03), la carte « Aujourd'hui » compare ses cases au calcul du jour, et ses cessions déposées se lisent
 * comme celles de la 2139.
 *
 * Tout s'écrit dans la transaction d'AccountingTest, sur les exercices 2024 et 2025 de F1, clos, que le décor ne
 * dépose jamais. Les photos sont posées par le test plutôt que calculées par le geste : le décor ne choisit ni le
 * déficit d'un exercice, ni ses cessions.
 *
 * Lancement : dev/test package=taxReturn file=Form2033Deposit
 */
class Form2033DepositTest extends \account\AccountingTest {

	/**
	 * Un dépôt et une saisie portent leur auteur, et le CLI n'a personne de connecté.
	 */
	public function setUp(): void {

		parent::setUp();

		\user\ConnectionLib::setOnline($this->getAdministrator());

	}

	public function tearDown(): void {

		\user\ConnectionLib::setOnline(new \user\User());

		parent::tearDown();

	}

	/** Sans liasse déposée l'exercice précédent, 982 se renseigne ; une 2033 déposée la pré-calcule depuis sa case 870, et une saisie l'emporte sur ce calcul. */
	public function testDeficitFromThePrevious2033(): void {

		$eFinancialYear2024 = $this->financialYearByYear('2024');
		$eFinancialYear2025 = $this->financialYearByYear('2025');

		$this->assertEquals(TRUE, DepositLib::getCurrent($eFinancialYear2024)->empty(), 'l\'exercice 2024 de F1 n\'est pas déposé');

		$case = $this->getData($eFinancialYear2025)['toFill'][Form2033_2026Lib::DEFICIT_PREVIOUS];

		$this->assertEquals([ResultLib::ENTRY, NULL, TRUE], [$case['nature'], $case['value'], $case['isToFill']], 'sans liasse précédente, 982 se renseigne');

		$this->insertDeposit2033($eFinancialYear2024, 4321);

		$data = $this->getData($eFinancialYear2025);
		$case = $data['toFill'][Form2033_2026Lib::DEFICIT_PREVIOUS];

		$this->assertEquals([ResultLib::PRECOMPUTED, 4321, 4321, FALSE], [$case['nature'], $case['computed'], $case['value'], $case['isToFill']], 'la 2033 de 2024 dit le déficit antérieur de 2025');

		$this->saveCase($eFinancialYear2025, Form2033_2026Lib::DEFICIT_PREVIOUS, 1000, 4321);
		$case = TaxReturnLib::refreshEntries2033($eFinancialYear2025, $data)['toFill'][Form2033_2026Lib::DEFICIT_PREVIOUS];

		$this->assertEquals([1000, 4321, TRUE, NULL], [$case['value'], $case['computed'], $case['isManual'], $case['changed']], 'une saisie remplace le calcul');

	}

	/** Une saisie de 982 faite avant le dépôt de l'exercice précédent n'a pas vu son calcul : elle le signale. */
	public function testEntryBeforeThePreviousDeposit(): void {

		$eFinancialYear2024 = $this->financialYearByYear('2024');
		$eFinancialYear2025 = $this->financialYearByYear('2025');

		$this->saveCase($eFinancialYear2025, Form2033_2026Lib::DEFICIT_PREVIOUS, 1000, NULL);
		$this->insertDeposit2033($eFinancialYear2024, 4321);

		$case = $this->getData($eFinancialYear2025)['toFill'][Form2033_2026Lib::DEFICIT_PREVIOUS];

		$this->assertEquals([1000, TRUE, ['from' => NULL, 'to' => 4321]], [$case['value'], $case['isManual'], $case['changed']], 'la saisie reste, et le calcul apparu depuis est signalé');

	}

	/** La 2139 n'a pas de case 870 : déposée l'exercice précédent, elle ne reporte rien. Une 2033 revenue au brouillon non plus. */
	public function testNoDeficitWithoutA2033InForce(): void {

		$eStructure = $this->getStructure();
		$eFinancialYear2024 = $this->financialYearByYear('2024');
		$eFinancialYear2025 = $this->financialYearByYear('2025');

		$eDeposit = $this->insertDeposit($eFinancialYear2024, TaxReturnLib::FORM_2139, DepositLib::getPhoto($eStructure, $eFinancialYear2024, TaxReturnLib::FORM_2139));

		$this->assertEquals(TRUE, $this->getData($eFinancialYear2025)['toFill'][Form2033_2026Lib::DEFICIT_PREVIOUS]['isToFill'], 'une 2139 déposée en 2024 laisse 982 à renseigner');

		DepositLib::withdraw($eDeposit);
		$eDeposit = $this->insertDeposit2033($eFinancialYear2024, 4321);
		DepositLib::withdraw($eDeposit);

		$this->assertEquals(TRUE, $this->getData($eFinancialYear2025)['toFill'][Form2033_2026Lib::DEFICIT_PREVIOUS]['isToFill'], 'une 2033 revenue au brouillon non plus');

	}

	/** La photo garde son formulaire et sa version dans la colonne, se lit dans son formulaire seul, et relue elle n'a plus rien à renseigner. */
	public function testPhoto(): void {

		$eFinancialYear = $this->financialYearByYear('2025');

		$photo = DepositLib::getPhoto($this->getStructure(), $eFinancialYear, TaxReturnLib::FORM_2065_2033);

		$this->assertEquals(FALSE, array_key_exists('balances', $photo['taxReturnData']), 'les soldes ne servent qu\'au détail d\'une case, qu\'une liasse déposée n\'ouvre pas');
		$this->assertEquals(TRUE, array_filter(array_column($photo['taxReturnData']['toFill'], 'isToFill')) !== [], 'le calcul porte des cases à renseigner, que la lecture doit éteindre');

		$eDeposit = $this->insertDeposit($eFinancialYear, TaxReturnLib::FORM_2065_2033, $photo);

		$column = Deposit::model()
			->select('photo')
			->whereId($eDeposit['id'])
			->getValue('photo');

		$this->assertEquals([TaxReturnLib::FORM_2065_2033, TaxReturnLib::getPhotoVersion(TaxReturnLib::FORM_2065_2033)], [$column['form'], $column['version']], 'le formulaire et sa version sont dans la colonne');
		$this->assertEquals(FALSE, array_key_exists('form', json_decode($column['values'], TRUE)), 'et pas dans les valeurs');

		$eDepositCurrent = DepositLib::getCurrent($eFinancialYear);

		$this->assertEquals(TaxReturnLib::FORM_2065_2033, $eDepositCurrent->getForm(), 'le dépôt en vigueur dit son formulaire sans décoder la photo');
		$this->assertEquals([1, 0], [DepositLib::getByFinancialYear($eFinancialYear, TaxReturnLib::FORM_2065_2033)->count(), DepositLib::getByFinancialYear($eFinancialYear, TaxReturnLib::FORM_2139)->count()], 'l\'écran de la 2139 ne liste pas une 2033 (CL-08)');
		$this->assertEquals(NULL, DepositLib::getCurrentPhoto($eFinancialYear, TaxReturnLib::FORM_2139), 'ni ne la relit');

		$read = DepositLib::getFromPhoto(DepositLib::getByIdForFinancialYear($eDeposit['id'], $eFinancialYear));

		$this->assertEquals([], array_filter(array_column($read['taxReturnData']['toFill'], 'isToFill')), 'relue, aucune case n\'y reste à renseigner');
		$this->assertEquals($photo['taxReturnData']['taxReturn']['cases'], $read['taxReturnData']['taxReturn']['cases'], 'relue, ses cases sont celles du calcul');

	}

	/** Le refus du geste ne dépend pas du formulaire : un contrôle bloquant de la 2033 l'arrête, une alerte demande confirmation, une liasse en vigueur le ferme. */
	public function testRefusal(): void {

		$eFinancialYear = $this->financialYearByYear('2025');

		$this->assertEquals('blocking', DepositLib::getRefusal($eFinancialYear, [['level' => ControlLib::BLOCKING], ['level' => ControlLib::ALERT]], TRUE), 'un contrôle bloquant');
		$this->assertEquals('confirm', DepositLib::getRefusal($eFinancialYear, [['level' => ControlLib::ALERT]], FALSE), 'une alerte non confirmée');

		$this->insertDeposit2033($eFinancialYear, 0);

		$this->assertEquals('deposited', DepositLib::getRefusal($eFinancialYear, [], TRUE), 'une 2033 déjà en vigueur');

	}

	/** Une 2033 déposée ne compte que les cessions de fiche qu'elle porte avec un montant : une ligne sans aucun montant ni une cession lue en comptabilité n'en sont pas. */
	public function testDepositedAssets(): void {

		$eFinancialYear = $this->financialYearByYear('2025');

		$photo = DepositLib::getPhoto($this->getStructure(), $eFinancialYear, TaxReturnLib::FORM_2065_2033);

		$cases = array_fill_keys(array_keys(Form2033_2026Lib::DISPOSAL_TOTALS), NULL);

		$photo['taxReturnData']['fixedAssets2033']['disposals']['disposals'] = [
			['type' => 'asset', 'asset' => 101, 'cases' => ['gross' => 5000, 'amortization' => 5000, 'residual' => 0, 'price' => 0] + $cases],
			['type' => 'asset', 'asset' => 102, 'cases' => ['price' => 800] + $cases],
			['type' => 'asset', 'asset' => 103, 'cases' => $cases],
			['type' => 'operation', 'asset' => NULL, 'cases' => ['residual' => 300, 'price' => 1000] + $cases],
		];

		$this->insertDeposit($eFinancialYear, TaxReturnLib::FORM_2065_2033, $photo);

		$this->assertEquals([101, 102], DepositLib::getDepositedAssets($eFinancialYear), 'les fiches portées avec un montant, une sortie à prix nul comprise');

	}

	/** La carte « Aujourd'hui » rend la forme de NO_CHANGES : rien quand rien n'a bougé, sinon la case, le net et la ligne qui diffèrent. */
	public function testChanges(): void {

		$eFinancialYear = $this->financialYearByYear('2025');

		$deposited = $this->getData($eFinancialYear);

		$this->assertEquals(TaxReturnLib::NO_CHANGES, TaxReturnLib::getChanges2033($deposited, $deposited), 'rien n\'a changé');

		$today = $deposited;
		$today['taxReturn']['cases']['010'] = (int)$deposited['taxReturn']['cases']['010'] + 100;
		$today['toFill']['193']['value'] = 500;
		$today['taxReturn']['net']['010'] = $deposited['taxReturn']['net']['010'] + 100;
		$today['provisions']['total'] = array_map(fn($value) => (int)$value + 1, $deposited['provisions']['total']);

		$changes = TaxReturnLib::getChanges2033($deposited, $today);

		$this->assertEquals([
			'010' => ['deposited' => (int)$deposited['taxReturn']['cases']['010'], 'today' => (int)$deposited['taxReturn']['cases']['010'] + 100],
			'193' => ['deposited' => (int)$deposited['toFill']['193']['value'], 'today' => 500],
		], $changes['cases'], 'une case calculée et une case saisie');
		$this->assertEquals(['010' => $today['taxReturn']['net']['010']], $changes['net'], 'le net de l\'actif');
		$this->assertEquals(['total'], array_keys($changes['provisions']), 'la ligne des provisions');
		$this->assertEquals([], $changes['excess'], 'l\'excédent d\'amortissement n\'a pas bougé');

	}

	/**
	 * Une 2033 déposée, posée telle que l'écran l'aurait déposée, avec le déficit restant à reporter choisi par le test.
	 */
	private function insertDeposit2033(\financialYear\FinancialYear $eFinancialYear, int $deficitRemaining): Deposit {

		$photo = DepositLib::getPhoto($this->getStructure(), $eFinancialYear, TaxReturnLib::FORM_2065_2033);
		$photo['taxReturnData']['taxReturn']['cases'][Form2033_2026Lib::DEFICIT_REMAINING] = $deficitRemaining;

		return $this->insertDeposit($eFinancialYear, TaxReturnLib::FORM_2065_2033, $photo);

	}

	private function insertDeposit(\financialYear\FinancialYear $eFinancialYear, string $form, array $photo): Deposit {

		$eDeposit = new Deposit([
			'financialYear' => $eFinancialYear,
			'depositedOn' => \Clock::date(),
			'withdrawnAt' => NULL,
			'photo' => DepositLib::encodePhoto($photo, $form),
		]);

		// Hors Lib et hors build() : DepositLib::create() calcule lui-même la photo et refuse une liasse qui porte un
		// contrôle bloquant, quand le test pose la photo dont il éprouve la lecture
		Deposit::model()->insert($eDeposit);

		return $eDeposit;

	}

	private function getData(\financialYear\FinancialYear $eFinancialYear): array {

		$eStructure = $this->getStructure();

		return TaxReturnLib::getData2033(
			$eStructure,
			$eFinancialYear,
			\structure\ConfigurationLib::getHasVatByDate($eStructure, $eFinancialYear['startDate'])
		);

	}

	/**
	 * L'identité de la liasse lit le nom et le SIRET de la structure.
	 */
	private function getStructure(): \structure\Structure {

		return \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId($this->eStructure['id'])
			->get();

	}

	private function saveCase(\financialYear\FinancialYear $eFinancialYear, string $code, int $value, ?int $computed): void {

		$eEntry = new Entry(['financialYear' => $eFinancialYear]);

		$fw = new \FailWatch();
		$eEntry->build(['code', 'value'], ['code' => $code, 'value' => (string)$value]);
		$this->assertEquals(TRUE, $fw->ok(), $code.' se construit');

		EntryLib::saveCase($eEntry, $computed);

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

}
?>
