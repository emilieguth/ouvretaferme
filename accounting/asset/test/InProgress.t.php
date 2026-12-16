<?php
namespace asset;

/**
 * Flux « immobilisation en cours » (compte 23x) → mise en service → suppression.
 *
 * On vérifie, sur la structure de référence #7 (transaction annulée en tearDown) :
 * - la mise en service solde l'immo en cours (23x) par une OD équilibrée débit 2x / crédit 23x,
 *   passe l'immo en cours en ENDED et crée la fiche définitive liée (assetInProgress) ;
 * - la suppression de la fiche définitive réouvre l'immo en cours (WAITING, endedDate NULL)
 *   ET supprime intégralement les deux écritures de solde + leurs operationAsset (pas d'orphelin) ;
 * - les garde-fous : montant identique obligatoire, exercice ouvert obligatoire,
 *   et l'immo source doit bien être une immo en cours WAITING.
 *
 * Lancement : dev/test package=asset file=InProgress
 */
class InProgressTest extends AssetFixtureTest {

	private const VALUE = 5000.0;

	public function setUp(): void {
		parent::setUp();
		$_POST = [];
	}

	public function tearDown(): void {
		$_POST = [];
		parent::tearDown();
	}

	/** Premier exercice ouvert (non clôturé) ; vide si la structure n'en a aucun. */
	private function eOpenFinancialYear(): \financialYear\FinancialYear {

		foreach(\financialYear\FinancialYearLib::getAll() as $eFinancialYear) {
			if($eFinancialYear->isClosed() === FALSE) {
				return $eFinancialYear;
			}
		}

		return new \financialYear\FinancialYear();
	}

	/** Premier exercice clôturé ; vide s'il n'y en a aucun. */
	private function eClosedFinancialYear(): \financialYear\FinancialYear {

		foreach(\financialYear\FinancialYearLib::getAll() as $eFinancialYear) {
			if($eFinancialYear->isClosed()) {
				return $eFinancialYear;
			}
		}

		return new \financialYear\FinancialYear();
	}

	/**
	 * Première classe du plan comptable de l'exercice commençant par $class ; NULL si aucune.
	 * Le plan varie d'une structure à l'autre : aucun compte n'est écrit en dur dans ce test.
	 */
	private function accountClass(\financialYear\FinancialYear $eFinancialYear, int $class): ?string {

		foreach(\account\AccountLib::askLikeClass((string)$class) as $eAccount) {

			if(\account\AccountLib::askByClass($eAccount['class'], eFinancialYear: $eFinancialYear)->notEmpty()) {
				return $eAccount['class'];
			}

		}

		return NULL;
	}

	private function requireFinancialYear(\financialYear\FinancialYear $eFinancialYear, string $expected): bool {
		return $this->assertDecorPresent($eFinancialYear->notEmpty(), $expected.' sur la structure '.static::STRUCTURE);
	}

	private function requireAccountClass(?string $accountClass, int $class): bool {
		return $this->assertDecorPresent($accountClass !== NULL, 'un compte de la classe '.$class.' au plan comptable de la structure '.static::STRUCTURE);
	}

	/** Crée (insert direct) une immo en cours 23x au statut WAITING. */
	private function createInProgress(float $value, string $accountClass): Asset {

		$e = new Asset([
			'accountNumber' => $accountClass,
			'accountLabel' => \account\AccountLabelLib::pad($accountClass),
			'value' => $value,
			'residualValue' => 0.0,
			'description' => 'TEST immo en cours',
			'economicMode' => Asset::WITHOUT,
			'economicDuration' => NULL,
			'fiscalMode' => Asset::WITHOUT,
			'fiscalDuration' => NULL,
			'isExcess' => FALSE,
			'isGrant' => FALSE,
			'acquisitionVat' => TRUE,
			'status' => Asset::WAITING,
			'createdBy' => $this->getUser(),
		]);

		Asset::model()->insert($e);

		return $e;
	}

	/** Fiche définitive 2x à mettre en service depuis l'immo en cours. */
	private function eNewAsset(float $value, string $acquisitionDate, string $accountClass): Asset {

		return new Asset([
			'accountNumber' => $accountClass,
			'accountLabel' => \account\AccountLabelLib::pad($accountClass),
			'value' => $value,
			'residualValue' => 0.0,
			'description' => 'TEST immo mise en service',
			'economicMode' => Asset::WITHOUT,
			'economicDuration' => NULL,
			'fiscalMode' => Asset::WITHOUT,
			'fiscalDuration' => NULL,
			'isExcess' => FALSE,
			'isGrant' => FALSE,
			'resumeDate' => NULL,
			'acquisitionDate' => $acquisitionDate,
			'startDate' => $acquisitionDate,
			'createdBy' => $this->getUser(),
		]);
	}

	/** Écriture journal 23x d'un type donné (insert direct). */
	private function createOperation(string $type, float $amount, string $date, \financialYear\FinancialYear $eFinancialYear, string $accountClass): \journal\Operation {

		$e = new \journal\Operation([
			'accountNumber' => $accountClass,
			'accountLabel' => \account\AccountLabelLib::pad($accountClass),
			'date' => $date,
			'paymentDate' => $date,
			'description' => 'TEST op '.$type,
			'document' => 'TEST',
			'documentDate' => $date,
			'amount' => $amount,
			'type' => $type,
			'financialYear' => $eFinancialYear,
			'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_ASSETS),
			'journalCode' => \journal\JournalCodeLib::getByCode(\journal\JournalSetting::JOURNAL_CODE_OD),
		]);

		$e['occurredAt'] ??= $e['date'];
		\journal\Operation::model()->insert($e);

		return $e;
	}

	/** Rattache une écriture à une immo, comme le fait doAttach : un OperationAsset en mode ADD. */
	private function attach(\journal\Operation $eOperation, Asset $eAsset, float $amount): void {

		AssetLib::attach(new \journal\OperationAsset([
			'operation' => $eOperation,
			'asset' => $eAsset,
			'amount' => $amount,
			'mode' => \journal\OperationAsset::ADD,
		]));

	}

	/**
	 * Rattachement à une immo en cours : un débit AUGMENTE la valeur, un crédit la DIMINUE,
	 * et unattach() inverse exactement (symétrie).
	 */
	public function testAttachDebitAddsCreditSubtracts(): void {

		$eFinancialYear = $this->eOpenFinancialYear();
		if($this->requireFinancialYear($eFinancialYear, 'un exercice ouvert') === FALSE) { return; }

		$inProgressClass = $this->accountClass($eFinancialYear, \account\AccountSetting::IN_PROGRESS_ASSETS_CLASS);
		if($this->requireAccountClass($inProgressClass, \account\AccountSetting::IN_PROGRESS_ASSETS_CLASS) === FALSE) { return; }

		$date = $eFinancialYear['startDate'];
		$eInProgress = $this->createInProgress(self::VALUE, $inProgressClass);

		// Débit +1000 → 6000
		$eDebit = $this->createOperation(\journal\Operation::DEBIT, 1000.0, $date, $eFinancialYear, $inProgressClass);
		$this->attach($eDebit, $eInProgress, 1000.0);
		$this->assertEquals(6000.0, AssetLib::getById($eInProgress['id'])['value'], 'débit rattaché → +1000');

		// Crédit -300 → 5700
		$eCredit = $this->createOperation(\journal\Operation::CREDIT, 300.0, $date, $eFinancialYear, $inProgressClass);
		$this->attach($eCredit, $eInProgress, 300.0);
		$this->assertEquals(5700.0, AssetLib::getById($eInProgress['id'])['value'], 'crédit rattaché → -300 (au lieu de gonfler)');

		// Réversion : détacher le crédit rajoute, détacher le débit retire
		AssetLib::unattach($eCredit, AssetLib::getById($eInProgress['id']));
		$this->assertEquals(6000.0, AssetLib::getById($eInProgress['id'])['value'], 'détache crédit → +300');

		AssetLib::unattach($eDebit, AssetLib::getById($eInProgress['id']));
		$this->assertEquals(5000.0, AssetLib::getById($eInProgress['id'])['value'], 'détache débit → -1000 (retour valeur initiale)');
	}

	/**
	 * Cycle complet : création immo en cours → mise en service → suppression.
	 * Invariants : solde équilibré, transitions de statut, et zéro résidu après suppression.
	 */
	public function testActivationAndDeletion(): void {

		$eFinancialYear = $this->eOpenFinancialYear();
		if($this->requireFinancialYear($eFinancialYear, 'un exercice ouvert') === FALSE) { return; }

		$inProgressClass = $this->accountClass($eFinancialYear, \account\AccountSetting::IN_PROGRESS_ASSETS_CLASS);
		$assetClass = $this->accountClass($eFinancialYear, \account\AccountSetting::TANGIBLE_ASSETS_CLASS);
		if(
			$this->requireAccountClass($inProgressClass, \account\AccountSetting::IN_PROGRESS_ASSETS_CLASS) === FALSE
			or $this->requireAccountClass($assetClass, \account\AccountSetting::TANGIBLE_ASSETS_CLASS) === FALSE
		) {
			return;
		}

		$date = $eFinancialYear['startDate'];

		// --- création de l'immo en cours ---
		$eInProgress = $this->createInProgress(self::VALUE, $inProgressClass);
		$this->assertEquals(Asset::WAITING, $eInProgress['status'], 'immo en cours créée au statut WAITING');

		// --- mise en service ---
		$eAsset = $this->eNewAsset(self::VALUE, $date, $assetClass);
		$eAsset['eAssetInProgress'] = $eInProgress;
		AssetLib::create($eAsset);

		$eInProgressReloaded = AssetLib::getById($eInProgress['id']);
		$this->assertEquals(Asset::ENDED, $eInProgressReloaded['status'], 'immo en cours soldée → ENDED');
		$this->assertEquals($date, $eInProgressReloaded['endedDate'], 'endedDate = date de mise en service');

		$eAssetReloaded = AssetLib::getById($eAsset['id']);
		$this->assertEquals($eInProgress['id'], $eAssetReloaded['assetInProgress']['id'], 'lien assetInProgress posé sur la fiche définitive');
		$this->assertEquals(TRUE, $eAssetReloaded['acquisitionVat'], 'TVA reprise de l\'immo en cours');

		// --- écritures de solde ---
		$cOperationAsset = \journal\OperationAsset::model()
			->select(['operation' => ['id', 'accountNumber', 'type', 'amount', 'hash'], 'amount'])
			->whereAsset('IN', [$eInProgress['id'], $eAsset['id']])
			->getCollection();

		$this->assertEquals(2, $cOperationAsset->count(), 'deux operationAsset de solde (débit 2x + crédit 23x)');

		$debit = 0.0;
		$credit = 0.0;
		$hashes = [];

		foreach($cOperationAsset as $eOperationAsset) {

			$eOperation = $eOperationAsset['operation'];
			$hashes[$eOperation['hash']] = TRUE;

			if($eOperation['type'] === \journal\Operation::DEBIT) {
				$debit += $eOperation['amount'];
			} else {
				$credit += $eOperation['amount'];
			}

		}

		$this->assertEquals(self::VALUE, $debit, 'débit total = valeur de l\'immo');
		$this->assertEquals(self::VALUE, $credit, 'crédit total = valeur de l\'immo (OD équilibrée)');
		$this->assertEquals(1, count($hashes), 'les deux écritures partagent le même hash');
		$this->assertTrue(
			str_ends_with(array_key_first($hashes), \journal\JournalSetting::HASH_LETTER_ASSETS),
			'hash de solde immo (HASH_LETTER_ASSETS)'
		);

		$soldeOperationIds = $cOperationAsset->getColumnCollection('operation')->getIds();

		// --- suppression de la fiche définitive ---
		AssetLib::delete(AssetLib::getById($eAsset['id']));

		$this->assertTrue(AssetLib::getById($eAsset['id'])->empty(), 'fiche définitive supprimée');

		$eReopened = AssetLib::getById($eInProgress['id']);
		$this->assertEquals(Asset::WAITING, $eReopened['status'], 'immo en cours réouverte → WAITING');
		$this->assertEquals(NULL, $eReopened['endedDate'], 'endedDate de l\'immo en cours remise à NULL');

		$this->assertEquals(
			0,
			\journal\Operation::model()->whereId('IN', $soldeOperationIds)->count(),
			'écritures de solde (débit + crédit) supprimées'
		);
		$this->assertEquals(
			0,
			\journal\OperationAsset::model()->whereOperation('IN', $soldeOperationIds)->count(),
			'aucun operationAsset orphelin (le crédit lié à l\'immo en cours est bien supprimé)'
		);
	}

	/**
	 * Une immobilisation en cours ne se cède jamais : c'est le bien fini qui sort. Soldée dans le bien
	 * fini, elle passe en ENDED, statut que acceptDispose() admet pour une fiche terminée.
	 */
	public function testInProgressEndedIsNotDisposable(): void {

		$eFinancialYear = $this->eOpenFinancialYear();
		if($this->requireFinancialYear($eFinancialYear, 'un exercice ouvert') === FALSE) { return; }

		$inProgressClass = $this->accountClass($eFinancialYear, \account\AccountSetting::IN_PROGRESS_ASSETS_CLASS);
		$assetClass = $this->accountClass($eFinancialYear, \account\AccountSetting::TANGIBLE_ASSETS_CLASS);
		if(
			$this->requireAccountClass($inProgressClass, \account\AccountSetting::IN_PROGRESS_ASSETS_CLASS) === FALSE
			or $this->requireAccountClass($assetClass, \account\AccountSetting::TANGIBLE_ASSETS_CLASS) === FALSE
		) {
			return;
		}

		$eInProgress = $this->createInProgress(self::VALUE, $inProgressClass);

		$eAsset = $this->eNewAsset(self::VALUE, $eFinancialYear['startDate'], $assetClass);
		$eAsset['eAssetInProgress'] = $eInProgress;
		AssetLib::create($eAsset);

		$eAssetInProgressEnded = AssetLib::getById($eInProgress['id']);

		$this->assertEquals(Asset::ENDED, $eAssetInProgressEnded['status'], 'l\'immobilisation en cours est soldée dans le bien fini');
		$this->assertFalse($eAssetInProgressEnded->acceptDispose(), 'elle ne se cède pas');
		$this->assertTrue(AssetLib::getById($eAsset['id'])->acceptDispose(), 'le bien fini, lui, se cède');

	}

	/**
	 * Le solde de l'immobilisation en cours dans le bien fini ne se dissocie pas, ni d'un côté ni de l'autre :
	 * c'est la suppression du bien fini qui le retire. Un complément rattaché ensuite au bien fini se
	 * dissocie, et sa valeur redescend du montant rattaché.
	 */
	public function testAdditionToAssetFromInProgressIsUnattachable(): void {

		$eFinancialYear = $this->eOpenFinancialYear();
		if($this->requireFinancialYear($eFinancialYear, 'un exercice ouvert') === FALSE) { return; }

		$inProgressClass = $this->accountClass($eFinancialYear, \account\AccountSetting::IN_PROGRESS_ASSETS_CLASS);
		$assetClass = $this->accountClass($eFinancialYear, \account\AccountSetting::TANGIBLE_ASSETS_CLASS);
		if(
			$this->requireAccountClass($inProgressClass, \account\AccountSetting::IN_PROGRESS_ASSETS_CLASS) === FALSE
			or $this->requireAccountClass($assetClass, \account\AccountSetting::TANGIBLE_ASSETS_CLASS) === FALSE
		) {
			return;
		}

		$date = $eFinancialYear['startDate'];
		$eInProgress = $this->createInProgress(self::VALUE, $inProgressClass);

		$eAsset = $this->eNewAsset(self::VALUE, $date, $assetClass);
		$eAsset['eAssetInProgress'] = $eInProgress;
		AssetLib::create($eAsset);

		$eOperationAddition = $this->createOperation(\journal\Operation::DEBIT, 1000.0, $date, $eFinancialYear, $assetClass);
		$this->attach($eOperationAddition, AssetLib::getById($eAsset['id']), 1000.0);
		$this->assertEquals(6000.0, AssetLib::getById($eAsset['id'])['value'], 'le complément augmente le bien fini');

		$cOperationAssetSettlement = \journal\OperationAsset::model()
			->select(\journal\OperationAsset::getSelection())
			->whereAsset('IN', [$eInProgress['id'], $eAsset['id']])
			->whereOperation('!=', $eOperationAddition)
			->getCollection();

		$this->assertEquals(2, $cOperationAssetSettlement->count(), 'deux liens de solde, sur le bien fini et sur l\'immobilisation en cours');

		foreach($cOperationAssetSettlement as $eOperationAsset) {
			$this->assertFalse($eOperationAsset->acceptUnattach(), 'le lien de solde '.$eOperationAsset['mode'].' ne se dissocie pas');
		}

		$eOperationAssetAddition = \journal\OperationAssetLib::getByOperationAndAsset($eOperationAddition, $eAsset);
		$this->assertTrue($eOperationAssetAddition->acceptUnattach(), 'le complément se dissocie');

		AssetLib::unattach($eOperationAddition, AssetLib::getById($eAsset['id']));
		$this->assertEquals(self::VALUE, AssetLib::getById($eAsset['id'])['value'], 'dissocié, le bien fini revient à sa valeur de mise en service');
		$this->assertTrue(\journal\OperationAssetLib::getByOperationAndAsset($eOperationAddition, $eAsset)->empty(), 'le lien du complément est retiré');

		// Le geste attendu : dissocier, corriger l'écriture, puis la rattacher de nouveau
		$this->assertTrue(AssetLib::getById($eAsset['id'])->acceptAttach(), 'le bien fini accepte de nouveau un complément');
		$this->attach($eOperationAddition, AssetLib::getById($eAsset['id']), 1000.0);
		$this->assertEquals(6000.0, AssetLib::getById($eAsset['id'])['value'], 'rattaché de nouveau, le complément compte une fois');

	}

	/** Montant différent de l'immo en cours → refus. */
	public function testRejectValueMismatch(): void {

		$eFinancialYear = $this->eOpenFinancialYear();
		if($this->requireFinancialYear($eFinancialYear, 'un exercice ouvert') === FALSE) { return; }

		$inProgressClass = $this->accountClass($eFinancialYear, \account\AccountSetting::IN_PROGRESS_ASSETS_CLASS);
		$assetClass = $this->accountClass($eFinancialYear, \account\AccountSetting::TANGIBLE_ASSETS_CLASS);
		if(
			$this->requireAccountClass($inProgressClass, \account\AccountSetting::IN_PROGRESS_ASSETS_CLASS) === FALSE
			or $this->requireAccountClass($assetClass, \account\AccountSetting::TANGIBLE_ASSETS_CLASS) === FALSE
		) {
			return;
		}

		$eInProgress = $this->createInProgress(self::VALUE, $inProgressClass);

		$eAsset = $this->eNewAsset(self::VALUE - 1000.0, $eFinancialYear['startDate'], $assetClass);
		$eAsset['eAssetInProgress'] = $eInProgress;

		$caught = NULL;
		try {
			AssetLib::create($eAsset);
		} catch(\Throwable $e) {
			$caught = $e;
		}

		$this->assertTrue($caught instanceof \NotExpectedAction, 'un montant différent de l\'immo en cours est refusé');
	}

	/** Date de mise en service dans un exercice clôturé → FailAction. */
	public function testRejectClosedFinancialYear(): void {

		$eClosed = $this->eClosedFinancialYear();
		if($this->requireFinancialYear($eClosed, 'un exercice clos') === FALSE) { return; }

		$inProgressClass = $this->accountClass($eClosed, \account\AccountSetting::IN_PROGRESS_ASSETS_CLASS);
		$assetClass = $this->accountClass($eClosed, \account\AccountSetting::TANGIBLE_ASSETS_CLASS);
		if(
			$this->requireAccountClass($inProgressClass, \account\AccountSetting::IN_PROGRESS_ASSETS_CLASS) === FALSE
			or $this->requireAccountClass($assetClass, \account\AccountSetting::TANGIBLE_ASSETS_CLASS) === FALSE
		) {
			return;
		}

		$eInProgress = $this->createInProgress(self::VALUE, $inProgressClass);

		$eAsset = $this->eNewAsset(self::VALUE, $eClosed['startDate'], $assetClass);
		$eAsset['eAssetInProgress'] = $eInProgress;

		$caught = NULL;
		try {
			AssetLib::create($eAsset);
		} catch(\Throwable $e) {
			$caught = $e;
		}

		$this->assertTrue($caught instanceof \FailAction, 'une mise en service dans un exercice clôturé est refusée');
	}

	/** L'immo source doit être une immo en cours WAITING (pas une fiche déjà soldée / normale). */
	public function testRejectNonWaitingSource(): void {

		$eFinancialYear = $this->eOpenFinancialYear();
		if($this->requireFinancialYear($eFinancialYear, 'un exercice ouvert') === FALSE) { return; }

		$inProgressClass = $this->accountClass($eFinancialYear, \account\AccountSetting::IN_PROGRESS_ASSETS_CLASS);
		$assetClass = $this->accountClass($eFinancialYear, \account\AccountSetting::TANGIBLE_ASSETS_CLASS);
		if(
			$this->requireAccountClass($inProgressClass, \account\AccountSetting::IN_PROGRESS_ASSETS_CLASS) === FALSE
			or $this->requireAccountClass($assetClass, \account\AccountSetting::TANGIBLE_ASSETS_CLASS) === FALSE
		) {
			return;
		}

		$eInProgress = $this->createInProgress(self::VALUE, $inProgressClass);
		Asset::model()->update($eInProgress, ['status' => Asset::ENDED]);

		$eAsset = $this->eNewAsset(self::VALUE, $eFinancialYear['startDate'], $assetClass);
		// Relue, comme le formulaire la relit à chaque envoi : `update()` n'écrit pas le statut sur l'élément.
		$eAsset['eAssetInProgress'] = AssetLib::getById($eInProgress['id']);

		$caught = NULL;
		try {
			AssetLib::create($eAsset);
		} catch(\Throwable $e) {
			$caught = $e;
		}

		$this->assertTrue($caught instanceof \NotExpectedAction, 'une immo source non WAITING est refusée');
	}

}
?>
