<?php
namespace bank;

/**
 * À l'engagement, le lien entre une opération bancaire et une écriture ne se monte ni ne se défait à
 * la main : « Rattacher des écritures existantes » et « Dissocier sans supprimer » disparaissent des
 * menus, et le serveur les refuse. En trésorerie, les deux gestes restent ce qu'ils étaient.
 *
 * La raison tient à ce que l'engagement écrit : le règlement y est une pièce à part, née de l'import
 * des règlements et lettrée avec son document. Rattacher une écriture existante à un mouvement
 * fabriquerait une seconde pièce de banque hors de ce circuit, et dissocier sans supprimer laisserait
 * une pièce de règlement sans mouvement, que rien ne relettre.
 *
 * Une reprise FEC fait exception : elle lie le mouvement à la ligne 512 que le fichier porte déjà, sans
 * contrepartie, donc sans seconde pièce (`CashflowLib::attach()`, `FecAttachLib`).
 *
 * Chaque cas parcourt les deux tenues. « Supprimer l'écriture » reste permis partout : c'est la
 * sortie qui existe à l'engagement.
 *
 * Lancement : dev/test package=bank file=CashflowLinkAccrual
 */
class CashflowLinkAccrualTest extends BankFixtureTest {

	private const ACCOUNT_CHARGE = '627';
	private const AMOUNT = 120.00;

	/** La tenue, et ce qu'elle laisse faire des deux gestes. */
	private const TENUES = [
		\financialYear\FinancialYear::CASH => TRUE,
		\financialYear\FinancialYear::ACCRUAL => FALSE,
	];

	public function testTheOperationSaysWhetherItsLinkIsEditable(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		foreach(self::TENUES as $accountingType => $isOpen) {

			$this->setAccountingType($accountingType);

			$eOperation = \journal\OperationLib::getById($this->createChargeOperation()['id']);
			$eOperation['cOperationCashflow'] = new \Collection();

			$this->assertEquals($isOpen, $eOperation->acceptCashflowLinkEdit(), $accountingType.' : le lien d\'une écriture à la banque se modifie à la main');
			$this->assertEquals($isOpen, $eOperation->acceptAttachCashflow(), $accountingType.' : le journal propose « Rattacher à une opération bancaire » sur une écriture libre');

		}

	}

	public function testAttachIsRefusedOnAccrual(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		foreach(self::TENUES as $accountingType => $isOpen) {

			$this->setAccountingType($accountingType);

			$eCashflow = CashflowLib::getById($this->createBankCashflow(Cashflow::DEBIT, -self::AMOUNT, 'Frais du lien '.$accountingType)['id']);
			CashflowLib::getImportData($eCashflow);

			$cOperation = \journal\OperationLib::getOperationsForAttach([$this->createChargeOperation()['id']]);

			$isDone = $this->isDone(fn() => CashflowLib::attach($eCashflow, $cOperation, $this->getLinkThirdParty()));

			$this->assertEquals($isOpen, $isDone, $accountingType.' : le rattachement aboutit');
			$this->assertEquals($isOpen ? 2 : 0, $this->countLinks($eCashflow), $accountingType.' : l\'écriture et sa contrepartie de banque sont liées au mouvement, ou rien ne l\'est');
			$this->assertEquals($isOpen ? Cashflow::ALLOCATED : Cashflow::WAITING, CashflowLib::getById($eCashflow['id'])['status'], $accountingType.' : le statut du mouvement');

		}

	}

	/**
	 * Un rattachement écrit la contrepartie de banque dans l'exercice de l'écriture, donc jamais dans un
	 * exercice clos. L'écran ne cherche que l'exercice ouvert, et une page restée ouverte pendant la
	 * clôture est refusée par le serveur. Le lien sans contrepartie reste permis : une reprise FEC lie les
	 * mouvements d'un exercice que le cabinet a clos.
	 */
	public function testAttachIsRefusedOnClosedFinancialYear(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->setAccountingType(\financialYear\FinancialYear::CASH);

		$eOperationCharge = $this->createChargeOperation();
		$hashPiece = $this->createBankPiece(543.21, new \user\User());

		// Sans build() : la clôture passe par son écran, qui écrit les à-nouveaux dont le cas n'a pas besoin
		\financialYear\FinancialYear::model()->update($this->getFinancialYear(), ['status' => \financialYear\FinancialYear::CLOSE, 'closeDate' => \Clock::date()]);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$eCashflow = CashflowLib::getById($this->createBankCashflow(Cashflow::DEBIT, -self::AMOUNT, 'Frais d\'exercice clos')['id']);
		CashflowLib::getImportData($eCashflow);

		$hash = $eOperationCharge['hash'];
		$nOperation = \journal\Operation::model()->count();

		$isDone = $this->isDone(fn() => CashflowLib::attach($eCashflow, \journal\OperationLib::getOperationsForAttach([$eOperationCharge['id']]), $this->getLinkThirdParty()));

		$this->assertFalse($isDone, 'le rattachement avec contrepartie est refusé');
		$this->assertEquals($nOperation, \journal\Operation::model()->count(), 'aucune contrepartie de banque n\'est écrite dans l\'exercice clos');
		$this->assertEquals($hash, \journal\OperationLib::getById($eOperationCharge['id'])['hash'], 'l\'écriture garde son hash');
		$this->assertEquals(0, $this->countLinks($eCashflow), 'le mouvement n\'est lié à aucune écriture');
		$this->assertEquals(Cashflow::WAITING, CashflowLib::getById($eCashflow['id'])['status'], 'le mouvement attend toujours');

		$eCashflowPiece = CashflowLib::getById($this->createBankCashflow(Cashflow::DEBIT, -543.21, 'Achat repris d\'exercice clos')['id']);
		$cOperationPiece = \journal\OperationLib::getOperationsForAttach(\journal\OperationLib::getByHash($hashPiece)->getIds());

		$isDone = $this->isDone(fn() => CashflowLib::attach($eCashflowPiece, $cOperationPiece, new \thirdParty\ThirdParty(), createBankOperation: FALSE));

		$this->assertTrue($isDone, 'le lien sans contrepartie aboutit dans un exercice clos');

	}

	/**
	 * Une reprise FEC rattache sans contrepartie : la ligne 512 du fichier est déjà la pièce de banque, et
	 * aucune seconde pièce ne naît. C'est le seul rattachement que l'engagement laisse passer, et il ne
	 * passe ni avec une contrepartie, ni sur une écriture saisie dans OTF.
	 */
	public function testFecImportLinkWithoutBankOperationPassesOnAccrual(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->setAccountingType(\financialYear\FinancialYear::ACCRUAL);

		$cases = [
			'ligne d\'import FEC, sans contrepartie' => [\journal\JournalSetting::HASH_LETTER_FEC_IMPORT, FALSE, TRUE],
			'ligne d\'import FEC, avec contrepartie' => [\journal\JournalSetting::HASH_LETTER_FEC_IMPORT, TRUE, FALSE],
			'ligne saisie, sans contrepartie' => [\journal\JournalSetting::HASH_LETTER_WRITE, FALSE, FALSE],
		];

		foreach($cases as $label => [$letter, $createBankOperation, $isOpen]) {

			$eCashflow = CashflowLib::getById($this->createBankCashflow(Cashflow::DEBIT, -self::AMOUNT, 'Frais repris '.$label)['id']);
			CashflowLib::getImportData($eCashflow);

			$eOperation = $this->createChargeOperation($letter);
			$cOperation = \journal\OperationLib::getOperationsForAttach([$eOperation['id']]);

			$isDone = $this->isDone(fn() => CashflowLib::attach($eCashflow, $cOperation, new \thirdParty\ThirdParty(), createBankOperation: $createBankOperation));

			$this->assertEquals($isOpen, $isDone, $label.' : le rattachement aboutit à l\'engagement');
			$this->assertEquals($isOpen ? 1 : 0, $this->countLinks($eCashflow), $label.' : la ligne seule est liée au mouvement, sans seconde pièce de banque');
			$this->assertEquals($isOpen ? Cashflow::ALLOCATED : Cashflow::WAITING, CashflowLib::getById($eCashflow['id'])['status'], $label.' : le statut du mouvement');
			$this->assertEquals($eOperation['hash'], \journal\OperationLib::getById($eOperation['id'])['hash'], $label.' : la pièce garde son hash, et une pièce FEC sa lettre, que vérification, retrait et rejeu de l\'import lisent');

		}

	}

	/**
	 * Une pièce importée puis déverrouillée porte la lettre de saisie, sans auteur. FecAttachLib ne la
	 * prend qu'avec `unlocked`, et la rattache sans contrepartie en lui laissant sa lettre, comme une
	 * saisie faite à la main. Une pièce saisie par un utilisateur reste hors d'atteinte dans les deux cas.
	 */
	public function testUnlockedFecPieceIsMatchedOnlyWhenAsked(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->setAccountingType(\financialYear\FinancialYear::ACCRUAL);

		$amount = 987.65;

		$eCashflow = CashflowLib::getById($this->createBankCashflow(Cashflow::DEBIT, -$amount, 'Achat repris puis déverrouillé')['id']);
		$eCashflowTyped = CashflowLib::getById($this->createBankCashflow(Cashflow::DEBIT, -($amount + 1), 'Achat saisi')['id']);

		$hashUnlocked = $this->createBankPiece($amount, new \user\User());
		$hashTyped = $this->createBankPiece($amount + 1, \user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get());

		$findHash = fn(array $matching, Cashflow $eCashflowSearched) => isset($matching['matched'][$eCashflowSearched['id']]) ? $matching['matched'][$eCashflowSearched['id']]['eOperation']['hash'] : NULL;

		$matching = FecAttachLib::match($this->getFinancialYear());

		$this->assertEquals(NULL, $findHash($matching, $eCashflow), 'sans unlocked, une pièce déverrouillée n\'est pas candidate');

		$matching = FecAttachLib::match($this->getFinancialYear(), unlocked: TRUE);

		$this->assertEquals($hashUnlocked, $findHash($matching, $eCashflow), 'avec unlocked, la pièce déverrouillée est appariée à son mouvement');
		$this->assertEquals(NULL, $findHash($matching, $eCashflowTyped), 'une pièce saisie par un utilisateur n\'est jamais candidate');

		$matching['matched'] = array_intersect_key($matching['matched'], [$eCashflow['id'] => TRUE]);

		FecAttachLib::attach($matching);

		$cOperation = \journal\OperationCashflow::model()
			->select(['hash'])
			->whereCashflow($eCashflow['id'])
			->getCollection();

		$hash = $cOperation->first()['hash'];

		$this->assertEquals(2, $cOperation->count(), 'les deux lignes de la pièce sont liées au mouvement');
		$this->assertEquals(2, \journal\Operation::model()->whereHash($hash)->count(), 'aucune contrepartie de banque ne s\'ajoute à la ligne 512 du cabinet');
		$this->assertEquals($hashUnlocked, $hash, 'la pièce garde son hash et sa lettre de saisie');
		$this->assertEquals(Cashflow::ALLOCATED, CashflowLib::getById($eCashflow['id'])['status'], 'le mouvement est attribué');
		$this->assertEquals(Cashflow::WAITING, CashflowLib::getById($eCashflowTyped['id'])['status'], 'le mouvement de la pièce saisie attend toujours');

	}

	/**
	 * Une pièce qui porte déjà sa ligne de banque, au compte, au montant et dans le sens du mouvement, se
	 * rattache sans contrepartie et garde sa lettre, à l'engagement comme en trésorerie. Dissociée, elle reste
	 * entière : sa ligne 512 est la sienne, pas celle d'un rattachement.
	 */
	public function testPieceCarryingItsBankLineKeepsItOnDissociation(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		foreach([\financialYear\FinancialYear::ACCRUAL, \financialYear\FinancialYear::CASH] as $accountingType) {

			$this->setAccountingType($accountingType);

			$amount = 543.21;

			$eCashflow = CashflowLib::getById($this->createBankCashflow(Cashflow::DEBIT, -$amount, 'Achat saisi avec sa banque '.$accountingType)['id']);

			$hash = $this->createBankPiece($amount, new \user\User());
			$cOperation = \journal\OperationLib::getOperationsForAttach(\journal\OperationLib::getByHash($hash)->getIds());

			$isDone = $this->isDone(fn() => CashflowLib::attach($eCashflow, $cOperation, new \thirdParty\ThirdParty(), createBankOperation: FALSE));

			$this->assertTrue($isDone, $accountingType.' : le rattachement aboutit');
			$this->assertEquals(2, $this->countLinks($eCashflow), $accountingType.' : les deux lignes de la pièce sont liées au mouvement');
			$this->assertEquals(2, \journal\Operation::model()->whereHash($hash)->count(), $accountingType.' : la pièce garde son hash, sans contrepartie ajoutée');

			if($accountingType === \financialYear\FinancialYear::CASH) {

				\journal\OperationLib::unlinkCashflow(CashflowLib::getById($eCashflow['id']), 'dissociate');

				$this->assertEquals(0, $this->countLinks($eCashflow), 'la dissociation défait les liens');
				$this->assertEquals(2, \journal\Operation::model()->whereId('IN', $cOperation->getIds())->count(), 'la dissociation laisse la ligne de banque de la pièce');

			}

		}

	}

	/**
	 * Une écriture importée d'un FEC sur un exercice ouvert se modifie et se supprime comme une saisie. Ses
	 * à-nouveaux restent fermés : ils reportent la clôture du cabinet.
	 */
	public function testFecImportIsLockedOnlyOnOpening(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eOperation = \journal\OperationLib::getById($this->createChargeOperation(\journal\JournalSetting::HASH_LETTER_FEC_IMPORT)['id']);

		$this->assertEquals(NULL, $eOperation->getWriteRefusal(), 'une écriture importée sur un exercice ouvert est modifiable');

		$eOperation['isOpening'] = TRUE;

		$this->assertEquals('fecImport', $eOperation->getWriteRefusal(), 'un à-nouveau importé reste fermé');

		$eOperation['hash'] = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);

		$this->assertEquals(NULL, $eOperation->getWriteRefusal(), 'le verrou tient à l\'import, pas à l\'à-nouveau');

	}

	/**
	 * La liste des opérations bancaires juge chaque écriture rattachée par acceptWrite(), sur la sélection de
	 * OperationCashflow : une écriture importée d'un FEC y est lue sans lever, et garde son verrou d'à-nouveau.
	 */
	public function testFecImportIsJudgedFromCashflowSelection(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eOperationCreated = $this->createChargeOperation(\journal\JournalSetting::HASH_LETTER_FEC_IMPORT);

		$read = fn() => \journal\Operation::model()
			->select(\journal\OperationCashflow::getSelection()['operation'])
			->whereId($eOperationCreated['id'])
			->get();

		$this->assertTrue($read()->acceptWrite(), 'une écriture importée sur un exercice ouvert reste modifiable depuis la banque');

		// Sans build() : le décor veut un à-nouveau importé, que seule la reprise d'un FEC écrit.
		\journal\Operation::model()->update($eOperationCreated, ['isOpening' => TRUE]);

		$this->assertFalse($read()->acceptWrite(), 'un à-nouveau importé reste fermé depuis la banque');

	}

	public function testDissociateIsRefusedOnAccrualAndDeleteRemains(): void {

		if($this->requireAllocationDecor(-self::AMOUNT) === FALSE) {
			return;
		}

		foreach(self::TENUES as $accountingType => $isOpen) {

			$this->setAccountingType($accountingType);

			$eCashflow = $this->createAllocatedCashflow(-self::AMOUNT);
			$operationIds = \journal\OperationLib::getByHash($this->getAllocationHash($eCashflow))->getIds();

			$isDone = $this->isDone(fn() => \journal\OperationLib::unlinkCashflow($eCashflow, 'dissociate'));

			$this->assertEquals($isOpen, $isDone, $accountingType.' : la dissociation aboutit');
			$this->assertEquals($isOpen ? 0 : 2, $this->countLinks($eCashflow), $accountingType.' : les liens du mouvement après la dissociation');
			$this->assertEquals($isOpen ? 1 : 2, \journal\Operation::model()->whereId('IN', $operationIds)->count(), $accountingType.' : la charge reste, et sa contrepartie de banque ne part qu\'avec la dissociation');

			$eCashflowDeleted = $this->createAllocatedCashflow(-self::AMOUNT);
			$hashDeleted = $this->getAllocationHash($eCashflowDeleted);

			$isDeleted = $this->isDone(fn() => \journal\OperationLib::unlinkCashflow($eCashflowDeleted, 'delete'));

			$this->assertTrue($isDeleted, $accountingType.' : « Supprimer l\'écriture » reste permis');
			$this->assertEquals(0, $this->countLinks($eCashflowDeleted), $accountingType.' : la suppression défait les liens');
			$this->assertEquals(0, \journal\OperationLib::getByHash($hashDeleted)->count(), $accountingType.' : la suppression emporte les écritures');

		}

	}

	/** Le menu d'un mouvement : ce que l'écran propose suit ce que le serveur accepte. */
	public function testTheMenuFollowsTheTenue(): void {

		if($this->requireAllocationDecor(-self::AMOUNT) === FALSE) {
			return;
		}

		foreach(self::TENUES as $accountingType => $isOpen) {

			$this->setAccountingType($accountingType);

			$eCashflowWaiting = CashflowLib::getById($this->createBankCashflow(Cashflow::DEBIT, -self::AMOUNT, 'Frais du menu '.$accountingType)['id']);
			$menuWaiting = $this->renderMenu($eCashflowWaiting);

			$this->assertTrue(str_contains($menuWaiting, '/bank/cashflow:allocate'), $accountingType.' : « Créer de nouvelles écritures » est proposé');
			$this->assertEquals($isOpen, str_contains($menuWaiting, '/bank/cashflow:attach'), $accountingType.' : « Rattacher des écritures existantes » est proposé');

			$eCashflowAllocated = $this->createAllocatedCashflow(-self::AMOUNT);
			$menuAllocated = $this->renderMenu($eCashflowAllocated);

			$this->assertEquals($isOpen, str_contains($menuAllocated, 'action=dissociate'), $accountingType.' : « Dissocier sans supprimer » est proposé');
			$this->assertTrue(str_contains($this->renderOperationIcon($eCashflowAllocated), '/journal/'), $accountingType.' : le repère des écritures les ouvre');

		}

	}

	/** Le geste a-t-il abouti, ou le serveur l'a-t-il refusé ? */
	private function isDone(\Closure $action): bool {

		try {
			$action();
		} catch(\NotExpectedAction) {
			return FALSE;
		}

		return TRUE;

	}

	/**
	 * La cellule « Ajouter » ou « Actions » d'un mouvement, telle que la liste la rend. La méthode est
	 * protégée : la classe anonyme l'ouvre sans rien réécrire du rendu.
	 */
	private function renderMenu(Cashflow $eCashflow): string {

		// Ce que la page pose sur chaque ligne avant le rendu : la date du mouvement est dans l'exercice du décor.
		$eCashflow['nOperationGroup'] = 2;
		$eCashflow['eFinancialYearDate'] = $this->getFinancialYear();
		$eCashflow['isFinancialYearMissing'] = FALSE;

		$ui = new class extends CashflowUi {

			// La cellule Comptabilité, et les gestes des écritures déjà posées que la colonne d'état et la roue portent
			public function renderAccountingMenu(\structure\Structure $eStructure, Cashflow $eCashflow, \Collection $cFinancialYear): string {
				return implode('', $this->getAccounting($eStructure, $eCashflow, $cFinancialYear)).$this->getOperationGestures($eCashflow, FALSE);
			}

		};

		// Ce que la page pose sur chaque exercice avant le rendu. Une charge sans contrepartie lui donne un groupe
		// à solder : sans elle, une tenue en comptabilité ne proposerait aucun rattachement, quelle que soit la tenue.
		$this->createChargeOperation();

		$cFinancialYear = new \Collection([$this->getFinancialYear()]);
		\journal\OperationLib::fillForAttach($cFinancialYear);

		return $ui->renderAccountingMenu($this->eStructure, $eCashflow, $cFinancialYear);

	}

	private function renderOperationIcon(Cashflow $eCashflow): string {

		$ui = new class extends CashflowUi {

			public function renderOperationIcon(\structure\Structure $eStructure, \Collection $cOperationCashflow): string {
				return $this->getOperationLink($eStructure, $cOperationCashflow)['url'];
			}

		};

		return $ui->renderOperationIcon($this->eStructure, $eCashflow['cOperationCashflow']);

	}

	private function countLinks(Cashflow $eCashflow): int {

		return \journal\OperationCashflow::model()
			->whereCashflow($eCashflow['id'])
			->count();

	}

	private function requireDecor(): bool {

		return (
			$this->requireFinancialYear() and
			$this->requireAccount(\account\AccountSetting::BANK_ACCOUNT_CLASS) and
			$this->requireAccount(self::ACCOUNT_CHARGE) and
			$this->assertTrue($this->getJournalCode(-1.0)->notEmpty(), 'la structure '.static::STRUCTURE.' porte le journal des achats')
		);

	}

	/** Une charge d'un seul poste, sans contrepartie : ce que « Rattacher » vient lier à un mouvement. */
	private function createChargeOperation(string $letter = \journal\JournalSetting::HASH_LETTER_WRITE): \journal\Operation {

		return \journal\OperationLib::createFromValues([
			'financialYear' => $this->getFinancialYear()['id'],
			'date' => \Clock::date(),
			'accountNumber' => self::ACCOUNT_CHARGE,
			'accountLabel' => \account\AccountLabelLib::pad(self::ACCOUNT_CHARGE),
			'journalCode' => $this->getJournalCode(-self::AMOUNT)['id'],
			'hash' => \journal\OperationLib::generateHash($letter),
			'description' => 'Commissions bancaires du mois (test)',
			'type' => \journal\Operation::DEBIT,
			'amount' => self::AMOUNT,
		]);

	}

	/**
	 * Une pièce de banque à deux lignes, charge et 512, en lettre de saisie : celle d'un import FEC
	 * déverrouillé quand elle n'a pas d'auteur. L'auteur se pose en base après la création, comme le
	 * déverrouillage qui ne touche que la lettre : createFromValues() le prend de l'utilisateur connecté,
	 * et un test n'en a pas.
	 */
	private function createBankPiece(float $amount, \user\User $eUser): string {

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);

		foreach([[self::ACCOUNT_CHARGE, \journal\Operation::DEBIT], [\account\AccountSetting::BANK_ACCOUNT_CLASS, \journal\Operation::CREDIT]] as [$account, $type]) {

			\journal\OperationLib::createFromValues([
				'financialYear' => $this->getFinancialYear()['id'],
				'date' => \Clock::date(),
				'accountNumber' => $account,
				'accountLabel' => \account\AccountLabelLib::pad($account),
				'journalCode' => $this->getJournalCode(-$amount)['id'],
				'hash' => $hash,
				'description' => 'Achat repris (test)',
				'type' => $type,
				'amount' => $amount,
			]);

		}

		// Écriture de masse sur les deux lignes de la pièce : c'est l'état que laisse le déverrouillage
		\journal\Operation::model()
			->whereHash($hash)
			->update(['createdBy' => $eUser->empty() ? NULL : $eUser['id']]);

		return $hash;

	}

	private function getLinkThirdParty(): \thirdParty\ThirdParty {

		return $this->once('linkThirdParty', function() {

			$eThirdParty = new \thirdParty\ThirdParty([
				'name' => 'Tiers du lien '.uniqid(),
			]);

			\thirdParty\ThirdPartyLib::create($eThirdParty);

			return \thirdParty\ThirdPartyLib::getById($eThirdParty['id']);

		});

	}

	/**
	 * La tenue de l'exercice du décor, écrite en base pour la durée de la transaction : c'est ce que
	 * lisent les sélections des écritures. En tableau, l'élément portant un id que
	 * `getUpdateCondition()` ajouterait à la condition ; l'élément du décor suit, le menu le recevant
	 * tel quel.
	 */
	private function setAccountingType(string $accountingType): void {

		$eFinancialYear = $this->getFinancialYear();

		\financialYear\FinancialYear::model()
			->whereId($eFinancialYear['id'])
			->update(['accountingType' => $accountingType]);

		$eFinancialYear['accountingType'] = $accountingType;

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

}
?>
