<?php
namespace financialYear;

/**
 * Les deux réels hors bénéfice agricole (`REEL_SIMPLIFIE_GENERAL`, `REEL_NORMAL_GENERAL`), par la route de l'exercice et
 * par `build()`, que le formulaire et l'API partagent :
 * - le régime de TVA de droit commun, réel simplifié ou réel normal, jamais le simplifié agricole (CGI, art. 298 bis),
 *   le simplifié fermé aux exercices ouverts après le 31/12/2026 (loi n° 2025-127) ;
 * - l'impôt exigé, création comprise (`incomeTax.general`) ;
 * - la correction d'un réel agricole en réel général, et l'inverse, sur un exercice qui porte des écritures, fermée
 *   par une liasse déposée (`taxSystem.deposited`), quand le passage du micro au réel reste fermé (`taxSystem.operations`) ;
 * - la trésorerie admise au réel simplifié, l'engagement imposé au réel normal.
 *
 * Structure F5 du décor : exercices 2026 et 2027 ouverts, au réel simplifié agricole. Chaque cas pose l'état qu'il
 * éprouve, et la transaction l'annule. Lancement : dev/test package=financialYear file=TaxSystemGeneralApi
 */
class TaxSystemGeneralApiTest extends \account\AccountingApiTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	const DESCRIPTION = 'Écriture du décor du réel général';

	/**
	 * Les réels hors bénéfice agricole n'existent que pour les structures de leur liste
	 * (`FinancialYearSetting::TAX_SYSTEM_GENERAL_STRUCTURE_BETA`) : chaque cas y pose la structure du décor, sans
	 * l'écrire dans la constante, et `testTheListClosesTheGeneralRegimes()` la referme.
	 */
	private function setTaxSystemGeneralStructures(array $structures): void {
		new \ReflectionProperty(FinancialYear::class, 'taxSystemGeneralStructures')->setValue(NULL, $structures);
	}

	public function setUp(): void {

		parent::setUp();

		$this->setTaxSystemGeneralStructures([$this->eStructure['id']]);

	}

	public function tearDown(): void {

		$this->setTaxSystemGeneralStructures(FinancialYearSetting::TAX_SYSTEM_GENERAL_STRUCTURE_BETA);

		parent::tearDown();

	}

	/** L'exercice dans l'état de départ du cas. Sans `build()` : c'est l'état que la route doit ensuite faire évoluer. */
	private function setFinancialYear(string $year, array $values): FinancialYear {

		$eFinancialYear = $this->financialYearByYear($year);

		FinancialYear::model()->update($eFinancialYear, $values);

		FinancialYearLib::deleteCache($this->eStructure);

		return $eFinancialYear;

	}

	private function put(FinancialYear $eFinancialYear, array $values): array {

		return $this->callApi('PUT', 'financialYear/{id}', ['properties' => array_keys($values)] + $values, ['id' => $eFinancialYear['id']]);

	}

	private function read(FinancialYear $eFinancialYear): array {

		return FinancialYear::model()
			->select(['taxSystem', 'incomeTax', 'accountingType'])
			->whereId($eFinancialYear)
			->get()
			->getArrayCopy();

	}

	private static function getCodes(array $response): array {
		return array_column($response['body'], 'code');
	}

	/**
	 * Une écriture dans l'exercice, sans OperationLib : le cas ne veut que le compte que la route relit, et une saisie
	 * complète demanderait sa contrepartie, qui n'est pas son objet.
	 */
	private function createOperation(FinancialYear $eFinancialYear): void {

		$eOperation = new \journal\Operation([
			'financialYear' => $eFinancialYear,
			'date' => $eFinancialYear['startDate'],
			'accountNumber' => '70111',
			'accountLabel' => \account\AccountLabelLib::pad('70111'),
			'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD),
			'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE),
			'description' => self::DESCRIPTION,
			'type' => \journal\Operation::CREDIT,
			'amount' => 100.0,
			'vatRate' => 0.0,
			'isOpening' => FALSE,
			'thirdParty' => new \thirdParty\ThirdParty(),
			'paymentMethod' => new \payment\Method(),
		]);

		$eOperation['occurredAt'] ??= $eOperation['date'];
		\journal\Operation::model()->insert($eOperation);

	}

	/**
	 * Une liasse déposée, sans DepositLib : le cas ne veut que le dépôt en vigueur que `taxSystem.deposited` relit, et
	 * un dépôt complet demanderait la photo d'une liasse calculée.
	 */
	private function createDeposit(FinancialYear $eFinancialYear, ?string $withdrawnAt): void {

		$eDeposit = new \taxReturn\Deposit([
			'financialYear' => $eFinancialYear,
			'depositedOn' => $eFinancialYear['endDate'],
			'photo' => ['form' => \taxReturn\TaxReturnLib::FORM_2139],
			'withdrawnAt' => $withdrawnAt,
		]);

		\taxReturn\Deposit::model()->insert($eDeposit);

	}

	/**
	 * Hors de la liste, un réel hors bénéfice agricole est refusé à la création comme à la modification, API comprise,
	 * et ne paraît pas dans le formulaire ; l'exercice qui porte déjà l'un d'eux le garde, sans pouvoir passer à l'autre.
	 */
	public function testTheListClosesTheGeneralRegimes(): void {

		$this->assertTrue(FinancialYear::isTaxSystemGeneralOpen(), 'la structure du décor, posée par le test, est dans la liste');

		$this->setTaxSystemGeneralStructures(FinancialYearSetting::TAX_SYSTEM_GENERAL_STRUCTURE_BETA);

		// La copie publique du dépôt reçoit la constante vide (`#[\ClosedSource]`) : aucune structure n'y ouvre les réels
		if(FinancialYearSetting::TAX_SYSTEM_GENERAL_STRUCTURE_BETA !== []) {
			$this->assertTrue(FinancialYear::isTaxSystemGeneralOpenForStructure(new \structure\Structure(['id' => FinancialYearSetting::TAX_SYSTEM_GENERAL_STRUCTURE_BETA[0]])), 'la liste refermée est celle de la constante');
		}
		$this->assertFalse(FinancialYear::isTaxSystemGeneralOpen(), 'la structure du décor est hors de la constante');

		foreach(FinancialYear::REAL_GENERAL as $taxSystem) {

			$fw = new \FailWatch();
			new FinancialYear()->build(['taxSystem', 'incomeTax'], ['taxSystem' => $taxSystem, 'incomeTax' => FinancialYear::IS], new \PropertyList('create'));
			$this->assertTrue($fw->has('FinancialYear::taxSystem.general'), $taxSystem.' créé hors de la liste : refusé');

		}

		$eFinancialYear = $this->setFinancialYear('2027', ['taxSystem' => FinancialYear::BA_REEL_SIMPLIFIE, 'incomeTax' => FinancialYear::IS, 'accountingType' => FinancialYear::ACCRUAL]);

		$this->assertEquals([], array_intersect(FinancialYear::REAL_GENERAL, array_keys(FinancialYearUi::getTaxSystemRadios($eFinancialYear))), 'le formulaire ne les propose pas');
		$this->assertEquals([], array_intersect(FinancialYear::REAL_GENERAL, array_keys(FinancialYearUi::getTaxSystemRadios(new FinancialYear()))), 'ni à la création');
		$this->assertFalse(str_contains(implode('', FinancialYearUi::getTaxSystemRadios($eFinancialYear)), 'util-annotation'), 'ni ne nomme le bénéfice agricole');

		$response = $this->put($eFinancialYear, ['taxSystem' => FinancialYear::REEL_SIMPLIFIE_GENERAL]);
		$this->assertEquals(400, $response['status'], 'par l\'API hors de la liste, refusé');
		$this->assertTrue(in_array('FinancialYear::taxSystem.general', self::getCodes($response), TRUE), 'refusé par son nom');
		$this->assertEquals(FinancialYear::BA_REEL_SIMPLIFIE, $this->read($eFinancialYear)['taxSystem'], 'le régime enregistré n\'a pas bougé');

		// Un exercice qui porte déjà un réel général le garde, et le formulaire le montre avec le réel agricole annoté
		$eFinancialYear = $this->setFinancialYear('2027', ['taxSystem' => FinancialYear::REEL_SIMPLIFIE_GENERAL]);
		$eFinancialYear = FinancialYearLib::getById($eFinancialYear['id']);

		$radios = FinancialYearUi::getTaxSystemRadios($eFinancialYear);
		$this->assertTrue(isset($radios[FinancialYear::REEL_SIMPLIFIE_GENERAL]) and isset($radios[FinancialYear::REEL_NORMAL_GENERAL]) === FALSE, 'le formulaire montre le régime de l\'exercice, et lui seul');

		$response = $this->put($eFinancialYear, ['taxSystem' => FinancialYear::REEL_SIMPLIFIE_GENERAL, 'incomeTax' => FinancialYear::IR]);
		$this->assertEquals(200, $response['status'], 'l\'exercice garde son régime');

		$response = $this->put($eFinancialYear, ['taxSystem' => FinancialYear::REEL_NORMAL_GENERAL]);
		$this->assertEquals(400, $response['status'], 'mais ne passe pas à l\'autre réel général');
		$this->assertTrue(in_array('FinancialYear::taxSystem.general', self::getCodes($response), TRUE), 'refusé par son nom');

		$response = $this->put($eFinancialYear, ['taxSystem' => FinancialYear::BA_REEL_SIMPLIFIE]);
		$this->assertEquals(200, $response['status'], 'et revient au réel agricole');

	}

	public function testTheVatSystemsOfTheGeneralRegimes(): void {

		foreach(FinancialYear::REAL_GENERAL as $taxSystem) {
			$this->assertEquals([FinancialYear::REEL_SIMPLIFIE, FinancialYear::REEL_NORMAL], FinancialYear::getVatSystems($taxSystem), $taxSystem.' ouvre les deux régimes de droit commun');
		}

		// Un exercice décalé qui comprend le 31/12/2026 garde le simplifié jusqu'à sa clôture (loi n° 2025-127, VI)
		$cases = [
			['2026-01-01', FinancialYear::REEL_SIMPLIFIE, FinancialYear::ANNUALLY, NULL],
			['2026-10-01', FinancialYear::REEL_SIMPLIFIE, FinancialYear::ANNUALLY, NULL],
			['2027-01-01', FinancialYear::REEL_SIMPLIFIE, FinancialYear::ANNUALLY, 'FinancialYear::vatSystem.abolished'],
			['2027-01-01', FinancialYear::REEL_NORMAL, FinancialYear::QUARTERLY, NULL],
			['2027-01-01', FinancialYear::REEL_NORMAL, FinancialYear::MONTHLY, NULL],
			['2026-01-01', FinancialYear::SIMPLIFIE_AGRICOLE, FinancialYear::ANNUALLY, 'FinancialYear::vatSystem.allowed'],
		];

		foreach(FinancialYear::REAL_GENERAL as $taxSystem) {

			foreach($cases as [$startDate, $vatSystem, $vatFrequency, $refusal]) {

				$eFinancialYear = new FinancialYear([
					'id' => 1,
					'taxSystem' => $taxSystem,
					'startDate' => $startDate,
					'endDate' => date('Y-m-d', strtotime($startDate.' + 1 year - 1 day')),
					'plan' => FinancialYear::GENERAL,
					'vatSystem' => NULL,
					'vatFrequency' => NULL,
					// Ce que FinancialYearLib::prepareForVatSettings() pose sur un exercice sans aucun dépôt dans ses dates
					'eDeclarationVatReopened' => new \vat\Declaration(),
					'vatFrequencyLocked' => NULL,
					'vatFrequenciesUncut' => [FinancialYear::MONTHLY, FinancialYear::QUARTERLY, FinancialYear::ANNUALLY],
					'vatOptionFinancialYear' => NULL,
					'vatOptionsFinancialYearUncut' => [FALSE, TRUE],
					'eFinancialYearPrevious' => new FinancialYear(),
					'status' => FinancialYear::OPEN,
					'closeDate' => NULL,
				]);

				$fw = new \FailWatch();

				$eFinancialYear->build(['vatSystem', 'vatFrequency'], ['vatSystem' => $vatSystem, 'vatFrequency' => $vatFrequency], new \PropertyList('update'));

				$label = $taxSystem.', ouvert le '.$startDate.', '.$vatSystem.' '.$vatFrequency;

				if($refusal === NULL) {
					$this->assertTrue($fw->ok(), $label.' : admis ('.$fw.')');
				} else {
					$this->assertTrue($fw->has($refusal), $label.' : refusé par '.$refusal);
				}

			}

		}

	}

	/**
	 * La création sans l'impôt dans la liste, comme le parcours d'accueil (`getPropertiesCreate('onboarding')`) :
	 * l'étape le refuse avant la sortie qui laisse passer un exercice neuf.
	 */
	public function testTheCreationRequiresTheIncomeTax(): void {

		foreach(FinancialYear::REAL_GENERAL as $taxSystem) {

			$fw = new \FailWatch();
			new FinancialYear()->build(['taxSystem'], ['taxSystem' => $taxSystem], new \PropertyList('create'));
			$this->assertTrue($fw->has('FinancialYear::incomeTax.general'), $taxSystem.' créé sans impôt : refusé');

			$fw = new \FailWatch();
			new FinancialYear()->build(['taxSystem', 'incomeTax'], ['taxSystem' => $taxSystem, 'incomeTax' => FinancialYear::IS], new \PropertyList('create'));
			$this->assertFalse($fw->has('FinancialYear::incomeTax.general'), $taxSystem.' créé avec son impôt : admis ('.$fw.')');

		}

		$fw = new \FailWatch();
		new FinancialYear()->build(['taxSystem'], ['taxSystem' => FinancialYear::BA_REEL_SIMPLIFIE], new \PropertyList('create'));
		$this->assertFalse($fw->has('FinancialYear::incomeTax.general'), 'le réel agricole n\'est pas concerné');

	}

	public function testThePassageRequiresTheIncomeTax(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = self::getRegimeLabel($accountingMode, $hasVat);

			$this->setRegime($accountingMode, $hasVat);

			$taxSystem = ($accountingMode === FinancialYear::CASH_RECEIPTS) ? FinancialYear::MICRO_BA : FinancialYear::BA_REEL_SIMPLIFIE;
			$eFinancialYear = $this->setFinancialYear('2027', ['taxSystem' => $taxSystem, 'incomeTax' => NULL, 'accountingType' => FinancialYear::CASH]);

			if($this->assertDecorPresent(\journal\OperationLib::countByFinancialYear($eFinancialYear) === 0, 'l\'exercice 2027 sans écriture') === FALSE) {
				return;
			}

			$response = $this->put($eFinancialYear, ['taxSystem' => FinancialYear::REEL_SIMPLIFIE_GENERAL]);
			$this->assertEquals(400, $response['status'], $label.'sans impôt, refusé');

			if($accountingMode === FinancialYear::CASH_RECEIPTS) {
				// Le livre des recettes ne se tient qu'au micro : le réel général le refuse comme le réel agricole
				$this->assertTrue(in_array('FinancialYear::taxSystem.cashReceipts', self::getCodes($response), TRUE), $label.'le livre des recettes refusé par son nom');
				return;
			}

			$this->assertTrue(in_array('FinancialYear::incomeTax.general', self::getCodes($response), TRUE), $label.'refusé par son nom');

			$response = $this->put($eFinancialYear, ['taxSystem' => FinancialYear::REEL_SIMPLIFIE_GENERAL, 'incomeTax' => FinancialYear::IS]);
			$this->assertEquals(200, $response['status'], $label.'avec son impôt, admis');
			$this->assertEquals([
				'taxSystem' => FinancialYear::REEL_SIMPLIFIE_GENERAL,
				'incomeTax' => FinancialYear::IS,
				'accountingType' => FinancialYear::CASH,
			], $this->read($eFinancialYear), $label.'réel simplifié général en trésorerie (CGI, art. 302 septies A ter A)');

		});

	}

	public function testTheCorrectionWithOperations(): void {

		$eFinancialYear = $this->setFinancialYear('2026', ['taxSystem' => FinancialYear::BA_REEL_SIMPLIFIE, 'incomeTax' => FinancialYear::IS, 'accountingType' => FinancialYear::CASH]);
		$this->createOperation($eFinancialYear);

		$response = $this->put($eFinancialYear, ['taxSystem' => FinancialYear::REEL_SIMPLIFIE_GENERAL]);
		$this->assertEquals(200, $response['status'], 'le réel agricole se corrige en réel général avec une écriture');
		$this->assertEquals(FinancialYear::REEL_SIMPLIFIE_GENERAL, $this->read($eFinancialYear)['taxSystem'], 'et l\'écrit');

		$response = $this->put($eFinancialYear, ['taxSystem' => FinancialYear::BA_REEL_SIMPLIFIE]);
		$this->assertEquals(200, $response['status'], 'et l\'inverse');

		$response = $this->put($eFinancialYear, ['taxSystem' => FinancialYear::MICRO_BA, 'incomeTax' => NULL]);
		$this->assertEquals(400, $response['status'], 'le micro reste fermé avec une écriture');
		$this->assertTrue(in_array('FinancialYear::taxSystem.operations', self::getCodes($response), TRUE), 'refusé par son nom');

		$this->assertEquals(1, \journal\Operation::model()->whereFinancialYear($eFinancialYear)->whereDescription(self::DESCRIPTION)->count(), 'aucune écriture réécrite');

	}

	/** Une déclaration de TVA déposée, sans DeclarationLib : le cas ne veut que ce que la correction pourrait réécrire. */
	private function createDeclaration(FinancialYear $eFinancialYear): \vat\Declaration {

		$eDeclaration = new \vat\Declaration([
			'financialYear' => $eFinancialYear,
			'from' => '2026-01-01',
			'to' => '2026-03-31',
			'limit' => '2026-05-05',
			'status' => \vat\Declaration::DECLARED,
			'cerfa' => \vat\Declaration::CA3,
			'cerfaYear' => 2026,
			'data' => ['0979' => 120],
			'declaredAt' => '2026-04-20 10:00:00',
		]);

		\vat\Declaration::model()->insert($eDeclaration);

		return $eDeclaration;

	}

	private function readVat(FinancialYear $eFinancialYear): array {

		return FinancialYear::model()
			->select(['vatSystem', 'vatFrequency', 'vatOptionDate', 'vatOptionFinancialYear'])
			->whereId($eFinancialYear)
			->get()
			->getArrayCopy();

	}

	private function readDeclaration(\vat\Declaration $eDeclaration): array {

		return \vat\Declaration::model()
			->select(['from', 'to', 'status', 'cerfa', 'cerfaYear', 'data'])
			->whereId($eDeclaration)
			->get()
			->getArrayCopy();

	}

	/**
	 * Le régime de TVA suit la correction : un régime que le nouveau régime d'imposition n'admet plus retombe à NULL avec
	 * sa fréquence et ses options, dans les deux sens, et une déclaration déposée garde son formulaire et son millésime.
	 */
	public function testTheCorrectionResetsTheVatSystem(): void {

		$eFinancialYear = $this->setFinancialYear('2026', [
			'taxSystem' => FinancialYear::BA_REEL_SIMPLIFIE,
			'incomeTax' => FinancialYear::IS,
			'accountingType' => FinancialYear::CASH,
			'vatSystem' => FinancialYear::SIMPLIFIE_AGRICOLE,
			'vatFrequency' => FinancialYear::MONTHLY,
			'vatOptionDate' => '2026-03-15',
			'vatOptionFinancialYear' => NULL,
		]);
		$this->createOperation($eFinancialYear);
		$eDeclaration = $this->createDeclaration($eFinancialYear);
		$before = $this->readDeclaration($eDeclaration);

		$reset = ['vatSystem' => NULL, 'vatFrequency' => NULL, 'vatOptionDate' => NULL, 'vatOptionFinancialYear' => NULL];

		$response = $this->put($eFinancialYear, ['taxSystem' => FinancialYear::REEL_SIMPLIFIE_GENERAL]);
		$this->assertEquals(200, $response['status'], 'vers le réel général, admis');
		$this->assertEquals($reset, $this->readVat($eFinancialYear), 'le simplifié agricole, sa fréquence et son option retombent à NULL');
		$this->assertEquals($before, $this->readDeclaration($eDeclaration), 'la déclaration déposée garde son formulaire et son millésime');

		// Le droit commun posé sur le réel général, puis le retour au réel agricole
		FinancialYear::model()->update($eFinancialYear, ['vatSystem' => FinancialYear::REEL_NORMAL, 'vatFrequency' => FinancialYear::QUARTERLY]);
		FinancialYearLib::deleteCache($this->eStructure);

		$response = $this->put($eFinancialYear, ['taxSystem' => FinancialYear::BA_REEL_SIMPLIFIE]);
		$this->assertEquals(200, $response['status'], 'vers le réel agricole, admis');
		$this->assertEquals($reset, $this->readVat($eFinancialYear), 'le réel normal de TVA retombe à NULL au réel agricole');
		$this->assertEquals($before, $this->readDeclaration($eDeclaration), 'la déclaration déposée reste intacte au retour');

		// Entre deux réels généraux, le régime de TVA de droit commun tient (à l'engagement, que le réel normal impose)
		$response = $this->put($eFinancialYear, ['taxSystem' => FinancialYear::REEL_SIMPLIFIE_GENERAL]);
		$this->assertEquals(200, $response['status'], 'de nouveau au réel simplifié général');
		FinancialYear::model()->update($eFinancialYear, ['vatSystem' => FinancialYear::REEL_NORMAL, 'vatFrequency' => FinancialYear::QUARTERLY, 'accountingType' => FinancialYear::ACCRUAL]);
		FinancialYearLib::deleteCache($this->eStructure);

		$response = $this->put($eFinancialYear, ['taxSystem' => FinancialYear::REEL_NORMAL_GENERAL]);
		$this->assertEquals(200, $response['status'], 'du simplifié au normal général, admis');
		$this->assertEquals(['vatSystem' => FinancialYear::REEL_NORMAL, 'vatFrequency' => FinancialYear::QUARTERLY, 'vatOptionDate' => NULL, 'vatOptionFinancialYear' => NULL], $this->readVat($eFinancialYear), 'un régime de TVA admis par les deux reste');

	}

	public function testTheCorrectionStopsAtADepositedReturn(): void {

		$eFinancialYear = $this->setFinancialYear('2026', ['taxSystem' => FinancialYear::BA_REEL_SIMPLIFIE, 'incomeTax' => FinancialYear::IR, 'accountingType' => FinancialYear::CASH]);
		$this->createOperation($eFinancialYear);

		$this->createDeposit($eFinancialYear, '2026-06-01 00:00:00');

		$response = $this->put($eFinancialYear, ['taxSystem' => FinancialYear::REEL_SIMPLIFIE_GENERAL]);
		$this->assertEquals(200, $response['status'], 'une liasse remise au brouillon ne ferme rien');

		$response = $this->put($eFinancialYear, ['taxSystem' => FinancialYear::BA_REEL_SIMPLIFIE]);
		$this->assertEquals(200, $response['status'], 'retour au réel agricole');

		$this->createDeposit($eFinancialYear, NULL);

		$response = $this->put($eFinancialYear, ['taxSystem' => FinancialYear::REEL_SIMPLIFIE_GENERAL]);
		$this->assertEquals(400, $response['status'], 'une liasse déposée ferme la correction');
		$this->assertTrue(in_array('FinancialYear::taxSystem.deposited', self::getCodes($response), TRUE), 'refusée par son nom');
		$this->assertEquals(FinancialYear::BA_REEL_SIMPLIFIE, $this->read($eFinancialYear)['taxSystem'], 'le régime enregistré n\'a pas bougé');

	}

	public function testTheGeneralNormalRequiresTheAccrualBasis(): void {

		$eFinancialYear = $this->setFinancialYear('2027', ['taxSystem' => FinancialYear::BA_REEL_SIMPLIFIE, 'incomeTax' => FinancialYear::IS, 'accountingType' => FinancialYear::CASH]);

		if($this->assertDecorPresent(\journal\OperationLib::countByFinancialYear($eFinancialYear) === 0, 'l\'exercice 2027 sans écriture') === FALSE) {
			return;
		}

		$response = $this->put($eFinancialYear, ['taxSystem' => FinancialYear::REEL_NORMAL_GENERAL, 'accountingType' => FinancialYear::CASH]);
		$this->assertEquals(200, $response['status'], 'sans écriture, le réel normal général est admis');
		$this->assertEquals(FinancialYear::ACCRUAL, $this->read($eFinancialYear)['accountingType'], 'à l\'engagement (C. com. L123-12)');

		$eFinancialYear = $this->setFinancialYear('2026', ['taxSystem' => FinancialYear::BA_REEL_SIMPLIFIE, 'incomeTax' => FinancialYear::IS, 'accountingType' => FinancialYear::CASH]);
		$this->createOperation($eFinancialYear);

		$response = $this->put($eFinancialYear, ['taxSystem' => FinancialYear::REEL_NORMAL_GENERAL]);
		$this->assertEquals(400, $response['status'], 'avec une écriture en trésorerie, refusé');
		$this->assertTrue(in_array('FinancialYear::taxSystem.accrualFrozen', self::getCodes($response), TRUE), 'refusé par son nom');

	}

}
?>
