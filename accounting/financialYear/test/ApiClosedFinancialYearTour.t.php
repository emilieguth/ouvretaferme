<?php
namespace financialYear;

/**
 * Le tour des routes d'écriture de l'API comptable sur un exercice clos (glaçon G1, gestion#C1 et #C2) :
 * chaque route qui écrit un élément de l'exercice clos, ou une pièce datée dedans, rend 412 et laisse la ligne
 * telle qu'elle était. Le garde vit dans l'élément (`Account::acceptUpdate()`, `Cash::acceptUpdate()`, étape
 * `Account::financialYear.closed`), et vaut donc aussi pour l'écran.
 *
 * L'exercice clos est celui du décor, F1 en 2025, clos par la clôture de l'écran. Ce qui reste ouvert sur lui est
 * ce que l'écran y laisse pour la liasse : `incomeTax`, `gaecFormat` et `associates` (`FinancialYearLib::getPropertiesUpdate()`).
 *
 * Le FEC (gestion#C2) : un libellé qui porte le séparateur `|`, une tabulation ou un saut de ligne se refuse à
 * l'écriture (étape `fec`), et celui que la base porte déjà sort nettoyé, chaque ligne gardant ses 18 séparateurs.
 *
 * Complète `company/ApiAccountingWriteSentinel`, qui dit quelles routes écrivent. Lancement :
 * dev/test package=financialYear file=ApiClosedFinancialYearTour
 */
class ApiClosedFinancialYearTourTest extends \account\AccountingApiTest {

	const LABEL = "Sep|arateur\tTab\nLigne";

	/** Un compte personnalisé de l'exercice, sans `AccountLib::create()` qui le recopierait aux exercices suivants. */
	private function insertAccount(FinancialYear $eFinancialYear, string $class): \account\Account {

		$eAccount = new \account\Account([
			'financialYear' => $eFinancialYear,
			'class' => $class,
			'description' => 'Compte du tour '.$class,
			'custom' => TRUE,
			'visible' => TRUE,
			'createdBy' => (\api\ApiSetting::$devAccessTokenUser)($this->eStructure['id']),
		]);

		\account\Account::model()->insert($eAccount);

		\account\AccountLib::emptyCache($this->eStructure, $eFinancialYear);

		return $eAccount;

	}

	private function readAccount(int $id): array {

		return \account\Account::model()
			->select(['description', 'vatRate', 'status'])
			->whereId($id)
			->get()
			->getArrayCopy();

	}

	private static function getRegimeSuffix(string $accountingMode, bool $hasVat): string {
		return (string)(($accountingMode === FinancialYear::ACCOUNTING ? 1 : 3) + ($hasVat ? 0 : 1));
	}

	/**
	 * Une écriture équilibrée de l'exercice, sans `OperationLib` : le cas ne lit que les libellés que le FEC
	 * reprend, dont le libellé et la pièce d'avant l'étape fec.
	 */
	private function insertOperations(FinancialYear $eFinancialYear, \journal\JournalCode $eJournalCode): void {

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);

		foreach([['60611', \journal\Operation::DEBIT], ['512', \journal\Operation::CREDIT]] as [$class, $type]) {

			$eOperation = new \journal\Operation([
				'financialYear' => $eFinancialYear,
				'date' => $eFinancialYear['startDate'],
				'accountNumber' => $class,
				'accountLabel' => \account\AccountLabelLib::pad($class),
				'journalCode' => $eJournalCode,
				'hash' => $hash,
				'description' => self::LABEL,
				'document' => "Pi|ece\r",
				'type' => $type,
				'amount' => 12.0,
				'vatRate' => 0.0,
				'isOpening' => FALSE,
				'thirdParty' => new \thirdParty\ThirdParty(),
				'paymentMethod' => new \payment\Method(),
			]);

			$eOperation['occurredAt'] ??= $eOperation['date'];
			\journal\Operation::model()->insert($eOperation); // Sans build() : la saisie refuserait le libellé et la pièce qui portent le séparateur, que le cas veut en base

		}

	}

	public function testAccountRoutesRefuseAClosedFinancialYear(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = self::getRegimeLabel($accountingMode, $hasVat);
			$suffix = self::getRegimeSuffix($accountingMode, $hasVat);

			$this->setRegime($accountingMode, $hasVat);

			$eFinancialYear = $this->getClosedFinancialYear();

			if($eFinancialYear->empty()) {
				return;
			}

			$eAccount = $this->insertAccount($eFinancialYear, '606997'.$suffix);
			$before = $this->readAccount($eAccount['id']);

			$response = $this->callApi('PUT', 'account/{id}', ['properties' => ['description'], 'description' => 'Après clôture'], ['id' => $eAccount['id']]);
			$this->assertEquals(412, $response['status'], $label.'PUT account sur l\'exercice clos');
			$this->assertEquals('accept_update', $response['body'][0]['code'] ?? NULL, $label.'refusé par accept_update');

			$response = $this->callApi('DELETE', 'account/{id}', get: ['id' => $eAccount['id']]);
			$this->assertEquals(412, $response['status'], $label.'DELETE account sur l\'exercice clos');

			$this->assertEquals($before, $this->readAccount($eAccount['id']), $label.'le compte est inchangé');

			$response = $this->callApi('POST', 'account', [
				'financialYear' => $eFinancialYear['id'],
				'class' => '606998'.$suffix,
				'description' => 'Créé dans l\'exercice clos',
				'vatClass' => NULL,
				'vatRate' => NULL,
				'thirdParty' => NULL,
			]);

			$this->assertEquals(400, $response['status'], $label.'POST account sur l\'exercice clos');
			$this->assertEquals('Account::financialYear.closed', $response['body'][0]['code'] ?? NULL, $label.'refusé par son nom');
			$this->assertEquals(0, \account\Account::model()->whereClass('606998'.$suffix)->count(), $label.'aucun compte écrit');

			// Le contrôle sait laisser passer : le même compte sur l'exercice ouvert se modifie
			$eFinancialYearOpen = $this->financialYearByYear('2026');
			$eAccountOpen = $this->insertAccount($eFinancialYearOpen, '606999'.$suffix);

			$response = $this->callApi('PUT', 'account/{id}', ['properties' => ['description'], 'description' => 'Exercice ouvert'], ['id' => $eAccountOpen['id']]);
			$this->assertEquals(200, $response['status'], $label.'PUT account sur l\'exercice ouvert');

		});

	}

	/** L'écran lit les mêmes règles : aucune cellule rapide ni suppression sur un compte de l'exercice clos. */
	public function testScreenRulesFollowTheClosedFinancialYear(): void {

		$eFinancialYear = $this->getClosedFinancialYear();

		if($eFinancialYear->empty()) {
			return;
		}

		$eAccount = \account\AccountLib::getById($this->insertAccount($eFinancialYear, '6069974')['id']);

		$this->assertFalse($eAccount->acceptUpdate(), 'acceptUpdate()');
		$this->assertFalse($eAccount->acceptDelete(), 'acceptDelete()');
		$this->assertFalse($eAccount->acceptUpdateDescription(), 'acceptUpdateDescription()');
		$this->assertFalse($eAccount->acceptUpdateJournalCode(), 'acceptUpdateJournalCode()');
		$this->assertFalse($eAccount->acceptUpdateVatRate(), 'acceptUpdateVatRate()');
		$this->assertFalse($eAccount->acceptUpdateStatus(), 'acceptUpdateStatus()');

	}

	public function testCashRouteRefusesALineOfAClosedFinancialYear(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = self::getRegimeLabel($accountingMode, $hasVat);

			$this->setRegime($accountingMode, $hasVat);

			$eFinancialYear = $this->getClosedFinancialYear();

			if($eFinancialYear->empty()) {
				return;
			}

			$eMethod = new \payment\Method([
				'structure' => $this->eStructure,
				'fqn' => NULL,
				'name' => 'Mode du tour '.uniqid(),
				'online' => FALSE,
				'status' => \payment\Method::ACTIVE,
			]);

			\payment\MethodLib::create($eMethod); // Sans build() : le nom est unique, le cas ne lit pas le mode

			$eRegister = new \cash\Register([
				'paymentMethod' => $eMethod,
				'hasAccounts' => FALSE,
				'accountNumber' => NULL,
				'bankAccountNumber' => NULL,
			]);

			\cash\RegisterLib::create($eRegister); // Sans build() : le cas ne lit que la ligne datée dans l'exercice clos

			// Le solde initial, sans lequel `CashLib::create()` refuse toute écriture
			\cash\CashLib::create(new \cash\Cash([
				'register' => $eRegister,
				'date' => \cash\CashUi::getFirstDate(),
				'type' => \cash\Cash::CREDIT,
				'source' => \cash\Cash::INITIAL,
				'amountIncludingVat' => 100.0,
				'amountExcludingVat' => NULL,
				'hasVat' => FALSE,
				'vat' => NULL,
				'vatRate' => NULL,
			]));

			$dates = [
				'clos' => $eFinancialYear['startDate'],
				'ouvert' => $this->financialYearByYear('2026')['startDate'],
			];

			$ids = [];

			foreach($dates as $key => $date) {

				$eCash = new \cash\Cash([
					'register' => $eRegister,
					'date' => $date,
					'type' => \cash\Cash::DEBIT,
					'source' => \cash\Cash::OTHER,
					'amountIncludingVat' => 10.0,
					'amountExcludingVat' => NULL,
					'hasVat' => FALSE,
					'vat' => NULL,
					'vatRate' => NULL,
					'description' => 'Ligne du tour',
				]);

				\cash\CashLib::create($eCash); // Sans build() : une ligne datée dans l'exercice clos ne se saisit plus, le décor la pose comme une reprise

				$ids[$key] = $eCash['id'];

			}

			$response = $this->callApi('PUT', 'cash/{id}', ['properties' => ['amountIncludingVat'], 'amountIncludingVat' => 555], ['id' => $ids['clos']]);
			$this->assertEquals(412, $response['status'], $label.'PUT cash daté dans l\'exercice clos');
			$this->assertEquals(10.0, \cash\Cash::model()->whereId($ids['clos'])->getValue('amountIncludingVat'), $label.'la ligne est inchangée');

			$response = $this->callApi('DELETE', 'cash/{id}', get: ['id' => $ids['clos']]);
			$this->assertEquals(412, $response['status'], $label.'DELETE cash daté dans l\'exercice clos');

			// Le contrôle sait laisser passer : la même ligne datée dans l'exercice ouvert se modifie
			$response = $this->callApi('PUT', 'cash/{id}', ['properties' => ['description'], 'description' => 'Exercice ouvert'], ['id' => $ids['ouvert']]);
			$this->assertEquals(200, $response['status'], $label.'PUT cash daté dans l\'exercice ouvert');

		});

	}

	/** L'écran garde sur l'exercice clos ce que la liasse demande après la clôture : l'API aussi, et rien d'autre. */
	public function testFinancialYearKeepsWhatTheTaxReturnNeeds(): void {

		$eFinancialYear = $this->getClosedFinancialYear();

		if($eFinancialYear->empty()) {
			return;
		}

		$response = $this->callApi('PUT', 'financialYear/{id}', ['properties' => ['taxSystem'], 'taxSystem' => FinancialYear::BA_REEL_NORMAL], ['id' => $eFinancialYear['id']]);
		$this->assertEquals(400, $response['status'], 'le régime d\'un exercice clos ne se modifie pas');
		$this->assertEquals('property_not_allowed', $response['body'][0]['code'] ?? NULL, 'refusé comme champ lu qui ne se modifie pas');

		$response = $this->callApi('PUT', 'financialYear/{id}', ['properties' => ['associates'], 'associates' => NULL], ['id' => $eFinancialYear['id']]);
		$this->assertEquals(200, $response['status'], 'les associés restent ouverts pour la liasse');

	}

	public function testFecLabelsAreRefusedAtWriting(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = self::getRegimeLabel($accountingMode, $hasVat);
			$suffix = self::getRegimeSuffix($accountingMode, $hasVat);

			$this->setRegime($accountingMode, $hasVat);

			$eJournalCode = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD);

			$response = $this->callApi('PUT', 'journalCode/{id}', ['properties' => ['name'], 'name' => self::LABEL.$suffix], ['id' => $eJournalCode['id']]);
			$this->assertEquals(400, $response['status'], $label.'PUT journalCode avec un séparateur');
			$this->assertEquals('JournalCode::name.fec', $response['body'][0]['code'] ?? NULL, $label.'refusé par son nom');

			$response = $this->callApi('POST', 'journalCode', [
				'name' => 'Journal du tour',
				'code' => 'T|'.$suffix,
				'color' => '#123456',
				'isReversable' => FALSE,
				'isDisplayed' => TRUE,
				'documentNumberAuto' => FALSE,
			]);
			$this->assertEquals(400, $response['status'], $label.'POST journalCode avec un séparateur dans le code');
			$this->assertEquals('JournalCode::code.fec', $response['body'][0]['code'] ?? NULL, $label.'refusé par son nom');

			$response = $this->callApi('POST', 'thirdParty', [
				'name' => self::LABEL.$suffix,
				'legalName' => NULL,
				'siret' => NULL,
				'siren' => NULL,
				'vatNumber' => NULL,
				'country' => NULL,
			]);
			$this->assertEquals(400, $response['status'], $label.'POST thirdParty avec un séparateur');
			$this->assertEquals('ThirdParty::name.fec', $response['body'][0]['code'] ?? NULL, $label.'refusé par son nom');

			$response = $this->callApi('POST', 'account', [
				'financialYear' => $this->financialYearByYear('2026')['id'],
				'class' => '606996'.$suffix,
				'description' => self::LABEL,
				'vatClass' => NULL,
				'vatRate' => NULL,
				'thirdParty' => NULL,
			]);
			$this->assertEquals(400, $response['status'], $label.'POST account avec un séparateur');
			$this->assertEquals('Account::description.fec', $response['body'][0]['code'] ?? NULL, $label.'refusé par son nom');

		});

	}

	/**
	 * Un libellé déjà en base sort nettoyé : chaque ligne du FEC garde ses 18 séparateurs (17 zones de plus que la
	 * première), et le fichier a autant de lignes que d'écritures plus l'en-tête. Le livre des recettes n'a pas de FEC.
	 */
	public function testFecKeepsItsZones(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = self::getRegimeLabel($accountingMode, $hasVat);

			$this->setRegime($accountingMode, $hasVat);

			$eFinancialYear = $this->getClosedFinancialYear();

			if($eFinancialYear->empty()) {
				return;
			}

			$eJournalCode = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD);

			if($this->assertDecorPresent($eJournalCode->notEmpty(), 'le journal des opérations diverses') === FALSE) {
				return;
			}

			// Sans build() : la donnée d'avant l'étape fec, que l'export doit encore rendre lisible
			\journal\JournalCode::model()->update($eJournalCode, ['name' => self::LABEL]);
			\journal\JournalCodeLib::clearCache();

			$this->insertOperations($eFinancialYear, $eJournalCode);

			$response = $this->callApi('GET', 'financialYear/{id}/fec', get: ['id' => $eFinancialYear['id']]);

			if($accountingMode === FinancialYear::CASH_RECEIPTS) {
				$this->assertEquals(412, $response['status'], $label.'le livre des recettes n\'a pas de FEC');
				return;
			}

			$this->assertEquals(200, $response['status'], $label.'le FEC de l\'exercice clos se lit');

			$lines = explode("\n", $response['body']['content'] ?? '');
			$zones = count(explode('|', $lines[0]));

			$this->assertEquals(($response['body']['lines'] ?? -1) + 1, count($lines), $label.'une ligne par écriture, en-tête compris');

			$broken = array_keys(array_filter($lines, fn(string $line) => count(explode('|', $line)) !== $zones));
			$this->assertEquals([], $broken, $label.'chaque ligne garde ses '.$zones.' zones (lignes fautives : '.implode(', ', $broken).')');

			$this->assertFalse(str_contains($response['body']['content'] ?? '', "\t") or str_contains($response['body']['content'] ?? '', "\r"), $label.'ni tabulation ni retour chariot');

		});

	}

}
?>
