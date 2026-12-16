<?php
namespace proof;

/**
 * Un justificatif payé par un associé (lot associe-payeur-401 du chantier pieces-justificatives) :
 * - à l'engagement, la facture s'écrit à la date de la pièce au 401 de son fournisseur, et le paiement à la
 *   date de « Payé le », au journal des opérations diverses, du 401 au compte courant de l'associé, les deux
 *   lignes du 401 lettrées ; un avoir se règle dans l'autre sens, et l'associé peut avoir avancé la somme ;
 * - la TVA d'une prestation payée un autre jour attend au 44589 et passe au 44566 dans le règlement, que la
 *   déclaration lit à sa date ; celle d'un bien se déduit à la facture, et celle d'un avoir réduit la
 *   déduction à la date de l'avoir ;
 * - un paiement dans l'exercice suivant s'y écrit sans lettre, et l'ouverture le lettre avec l'à-nouveau ;
 * - sans fournisseur, la saisie reste au compte courant, à la date de la pièce ;
 * - en trésorerie, une seule écriture, au compte courant de l'associé, datée de « Payé le » ;
 * - « Payé le » dans un exercice clos est refusé ; le livre des recettes ne propose pas de saisie ;
 * - « Payé le » dans un exercice d'une autre forme juridique : la forme de cet exercice décide de l'associé.
 *
 * Les refus se jugent par checkJournal() : celui de l'action annule la transaction du test.
 *
 * Lancement : dev/test package=proof file=AssociatePayer
 */
class AssociatePayerTest extends ProofFixtureTest {

	const DATE = '2026-10-15 10:00:00';
	const DATE_PROOF = '2026-06-10';
	const DATE_OTHER = '2026-07-20';
	const DATE_BEFORE = '2026-05-04';
	const DATE_CLOSED = '2025-12-20';
	const DATE_NEXT = '2027-01-15';
	const DATE_PROOF_NEXT = '2027-02-10';

	const SUPPLIER = \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS;
	const ACCOUNT_SERVICE = '6226';
	const ACCOUNT_GOODS = '602';
	const ACCOUNT_ASSOCIATE = \account\AccountSetting::ASSOCIATE_ACCOUNT_CLASS;

	// Une société de la liste des formes juridiques (`\cash\CashSetting::SOCIETY_LEGAL_CATEGORIES`)
	const LEGAL_CATEGORY_COMPANY = \structure\StructureSetting::CATEGORIE_JURIDIQUE_SARL;

	/** La réponse de la dernière saisie passée par la page, dont l'adresse d'arrivée se lit. */
	private ?\Action $action = NULL;

	public function setUp(): void {
		parent::setUp();
		$this->setClock(self::DATE);
	}

	public function testEachRegime(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->connectAuthor();

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$accountingTypes = ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS)
				? [\financialYear\FinancialYear::CASH]
				: [\financialYear\FinancialYear::ACCRUAL, \financialYear\FinancialYear::CASH];

			foreach($accountingTypes as $accountingType) {

				$this->setRegime($accountingMode, $accountingType, $hasVat);

				$regime = $accountingMode.', '.$accountingType.($hasVat ? ', assujettie' : ', non assujettie');

				if($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) {
					$this->checkCashReceipts($regime, $hasVat);
				} else if($accountingType === \financialYear\FinancialYear::ACCRUAL) {
					$this->checkAccrualSameDay($regime, $hasVat);
					$this->checkAccrualOtherDay($regime, $hasVat, self::ACCOUNT_SERVICE);
					$this->checkAccrualOtherDay($regime, $hasVat, self::ACCOUNT_GOODS);
					$this->checkAccrualCreditNote($regime, $hasVat);
					$this->checkAccrualAdvance($regime, $hasVat);
					$this->checkAccrualAdvanceService($regime, $hasVat);
					$this->checkAccrualAdvancePreviousYear($regime, $hasVat);
					$this->checkAccrualWithoutSupplierAccount($regime, $hasVat);
					$this->checkAccrualAssociateAccountMissing($regime, $hasVat);
					$this->checkAccrualNextYear($regime, $hasVat);
					$this->checkAccrualWithoutSupplier($regime, $hasVat);
					$this->checkAccrualRefusals($regime, $hasVat);
					$this->checkPaidInAnotherForm($regime, $hasVat);
				} else {
					$this->checkCash($regime, $hasVat);
					$this->checkCashNextYear($regime, $hasVat);
					$this->checkCashRefusals($regime, $hasVat);
					$this->checkPaidInAnotherForm($regime, $hasVat);
				}

			}

		});

	}

	/** Le même jour : la facture au 401, le règlement du 401 au compte courant, lettrés ; rien n'attend. */
	private function checkAccrualSameDay(string $regime, bool $hasVat): void {

		[$eProof, $eThirdParty, $amount] = $this->createProof($hasVat, number: TRUE);
		$eAccountAssociate = $this->createAssociateAccount();

		$this->assertEquals([], $this->create($eProof, $eThirdParty, (string)$eAccountAssociate['class'], self::ACCOUNT_SERVICE, $hasVat, self::DATE_PROOF), $regime.' : payée le jour de la pièce, la saisie passe');

		[$cOperationInvoice, $cOperationSettlement] = $this->readGroups($eProof, $eThirdParty);

		$this->assertEquals([self::DATE_PROOF, \journal\Operation::CREDIT, $amount['ttc']], $this->readLine($cOperationInvoice, self::SUPPLIER, ['date', 'type', 'amount']), $regime.' : la facture est due au 401 du fournisseur, à la date de la pièce');
		$this->assertEquals([self::DATE_PROOF, \journal\JournalSetting::JOURNAL_CODE_OD], [$cOperationSettlement->first()['date'], $cOperationSettlement->first()['journalCode']['code']], $regime.' : le règlement est au journal des opérations diverses, à la date du paiement');
		$this->assertEquals([\journal\Operation::DEBIT, $amount['ttc'], $eThirdParty['id']], $this->readLine($cOperationSettlement, self::SUPPLIER, ['type', 'amount', 'thirdParty']), $regime.' : il solde le 401 du fournisseur');
		$this->assertEquals([\journal\Operation::CREDIT, $amount['ttc']], $this->readLine($cOperationSettlement, self::ACCOUNT_ASSOCIATE, ['type', 'amount']), $regime.' : contre le compte courant de l\'associé');
		$this->assertLettered($cOperationInvoice, $cOperationSettlement, $regime.' : les deux lignes du 401 sont lettrées');

		$this->assertRedirectShowsGroups([$cOperationInvoice->first()['hash'], $cOperationSettlement->first()['hash']], $regime);

		$this->assertEquals([], $this->getLines($cOperationInvoice, \account\AccountSetting::VAT_BUY_PENDING_CLASS), $regime.' : le même jour, la TVA n\'attend pas');
		$this->assertEquals($hasVat ? 1 : 0, count($this->getLines($cOperationInvoice, \account\AccountSetting::VAT_BUY_CLASS_ACCOUNT)), $regime.' : elle est déductible à la facture');
		$this->assertEquals([], $this->getLines($cOperationSettlement, \account\AccountSetting::VAT_BUY_CLASS_ACCOUNT), $regime.' : le règlement ne porte pas de TVA');

	}

	/**
	 * Un autre jour, par « Un associé », dont le compte courant se crée : une prestation attend au 44589 et bascule
	 * au 44566 dans le règlement, un bien se déduit à la facture.
	 */
	private function checkAccrualOtherDay(string $regime, bool $hasVat, string $charge): void {

		$isService = ($charge === self::ACCOUNT_SERVICE);
		$label = $regime.($isService ? ', prestation' : ', bien');

		[$eProof, $eThirdParty, $amount] = $this->createProof($hasVat);
		$eThirdPartyAssociate = $this->createThirdPartyByName('Associé nouveau '.uniqid());

		$this->assertEquals([], $this->create($eProof, $eThirdParty, WritingLib::ASSOCIATE, $charge, $hasVat, self::DATE_OTHER, $eThirdPartyAssociate), $label.' : payée un autre jour par un nouvel associé, la saisie passe');

		$eAccountAssociate = \account\AccountLib::getAssociate($eThirdPartyAssociate, $this->getFinancialYear());
		$this->assertTrue($eAccountAssociate->notEmpty(), $label.' : son compte courant est créé');

		[$cOperationInvoice, $cOperationSettlement] = $this->readGroups($eProof, $eThirdParty);

		$this->assertEquals([self::DATE_PROOF, \journal\Operation::CREDIT, $amount['ttc']], $this->readLine($cOperationInvoice, self::SUPPLIER, ['date', 'type', 'amount']), $label.' : la facture reste à la date de la pièce, due au fournisseur');
		$this->assertEquals([self::DATE_OTHER, \journal\Operation::CREDIT, $amount['ttc'], $eThirdPartyAssociate['id']], $this->readLine($cOperationSettlement, (string)$eAccountAssociate['class'], ['date', 'type', 'amount', 'thirdParty']), $label.' : le règlement crédite le compte courant de l\'associé, à la date du paiement');
		$this->assertLettered($cOperationInvoice, $cOperationSettlement, $label.' : les deux lignes du 401 sont lettrées');

		$isPending = ($hasVat and $isService);

		$this->assertEquals($isPending ? [[\journal\Operation::DEBIT, $amount['vat']]] : [], $this->getLines($cOperationInvoice, \account\AccountSetting::VAT_BUY_PENDING_CLASS), $label.' : la TVA attend au 44589 pour une prestation seulement');
		$this->assertEquals(($hasVat and $isService === FALSE) ? [[\journal\Operation::DEBIT, $amount['vat']]] : [], $this->getLines($cOperationInvoice, \account\AccountSetting::VAT_BUY_CLASS_ACCOUNT), $label.' : un bien se déduit à la facture');

		if($hasVat) {
			$this->assertEquals($isPending ? \account\AccountSetting::VAT_BUY_PENDING_CLASS : \account\AccountSetting::VAT_BUY_CLASS_ACCOUNT, $this->readLine($cOperationInvoice, $charge, ['vatAccountNumber'])[0], $label.' : la charge désigne ce compte de TVA');
		}

		$this->assertEquals($isPending ? [[\journal\Operation::DEBIT, $amount['vat']]] : [], $this->getLines($cOperationSettlement, \account\AccountSetting::VAT_BUY_CLASS_ACCOUNT), $label.' : le règlement porte la TVA devenue déductible');
		$this->assertEquals($isPending ? [[\journal\Operation::CREDIT, $amount['vat']]] : [], $this->getLines($cOperationSettlement, \account\AccountSetting::VAT_BUY_PENDING_CLASS), $label.' : et solde le 44589');

		if($isPending) {

			$eOperationFlip = $cOperationSettlement->find(fn(\journal\Operation $eOperation) => $eOperation['accountNumber'] === \account\AccountSetting::VAT_BUY_CLASS_ACCOUNT)->first();

			$this->assertEquals([TRUE, 20.0, \journal\Operation::VAT_STD_DEDUCTIBLE], [$eOperationFlip['operation']->empty(), (float)$eOperationFlip['vatRate'], $eOperationFlip['vatRule']], $label.' : la bascule n\'a pas d\'écriture liée et garde son taux');
			$this->assertEquals(0, $cOperationSettlement->find(fn(\journal\Operation $eOperation) => $eOperation['operation']->notEmpty())->count(), $label.' : aucune ligne de TVA n\'est née de la bascule');
			$this->assertEquals([1, 0], [$this->countFlip('2026-07-01', '2026-07-31', $amount['vat']), $this->countFlip('2026-06-01', '2026-06-30', $amount['vat'])], $label.' : la déclaration lit la bascule en juillet, rien en juin');

		}

	}

	/**
	 * Un avoir remboursé à l'associé un autre jour : le règlement va dans l'autre sens, et la TVA de l'avoir
	 * réduit la déduction à sa date, sans attendre le remboursement (CGI art. 271, II, 3).
	 */
	private function checkAccrualCreditNote(string $regime, bool $hasVat): void {

		[$eProof, $eThirdParty, $amount] = $this->createProof($hasVat, credit: TRUE);
		$eAccountAssociate = $this->createAssociateAccount();

		$this->assertEquals([], $this->create($eProof, $eThirdParty, (string)$eAccountAssociate['class'], self::ACCOUNT_SERVICE, $hasVat, self::DATE_OTHER, credit: TRUE), $regime.' : l\'avoir remboursé à l\'associé passe');

		[$cOperationInvoice, $cOperationSettlement] = $this->readGroups($eProof, $eThirdParty);

		$this->assertEquals([\journal\Operation::DEBIT], $this->readLine($cOperationInvoice, self::SUPPLIER, ['type']), $regime.' : l\'avoir est au débit du 401');
		$this->assertEquals([[\journal\Operation::CREDIT, $amount['ttc']]], $this->getLines($cOperationSettlement, self::SUPPLIER), $regime.' : le règlement crédite le 401');
		$this->assertEquals([[\journal\Operation::DEBIT, $amount['ttc']]], $this->getLines($cOperationSettlement, self::ACCOUNT_ASSOCIATE), $regime.' : et débite le compte courant de l\'associé');
		$this->assertLettered($cOperationInvoice, $cOperationSettlement, $regime.' : lettrés');
		$this->assertEquals($hasVat ? [[\journal\Operation::CREDIT, $amount['vat']]] : [], $this->getLines($cOperationInvoice, \account\AccountSetting::VAT_BUY_CLASS_ACCOUNT), $regime.' : la TVA de l\'avoir crédite le 44566 à la date de l\'avoir');
		$this->assertEquals([[], []], [$this->getLines($cOperationInvoice, \account\AccountSetting::VAT_BUY_PENDING_CLASS), $this->getLines($cOperationSettlement, \account\AccountSetting::VAT_BUY_PENDING_CLASS)], $regime.' : rien n\'attend au 44589');
		$this->assertEquals([], $this->getLines($cOperationSettlement, \account\AccountSetting::VAT_BUY_CLASS_ACCOUNT), $regime.' : le remboursement ne porte pas de TVA');

	}

	/** L'associé a avancé la somme avant la pièce : le règlement le dit, lettré avec la facture. */
	private function checkAccrualAdvance(string $regime, bool $hasVat): void {

		[$eProof, $eThirdParty] = $this->createProof($hasVat);
		$eAccountAssociate = $this->createAssociateAccount();

		$this->assertEquals([], $this->create($eProof, $eThirdParty, (string)$eAccountAssociate['class'], self::ACCOUNT_GOODS, $hasVat, self::DATE_BEFORE), $regime.' : un paiement avant la pièce passe');

		[$cOperationInvoice, $cOperationSettlement] = $this->readGroups($eProof, $eThirdParty);

		$this->assertEquals(self::DATE_BEFORE, $cOperationSettlement->first()['date'], $regime.' : le règlement est daté de l\'avance');
		$this->assertLettered($cOperationInvoice, $cOperationSettlement, $regime.' : lettré avec la facture');

	}

	/**
	 * L'avance d'une prestation : la TVA de la facture attend au 44589, et le règlement, daté avant elle, la
	 * passe au 44566, que la déclaration lit au mois de l'avance.
	 */
	private function checkAccrualAdvanceService(string $regime, bool $hasVat): void {

		[$eProof, $eThirdParty, $amount] = $this->createProof($hasVat);
		$eAccountAssociate = $this->createAssociateAccount();

		$this->assertEquals([], $this->create($eProof, $eThirdParty, (string)$eAccountAssociate['class'], self::ACCOUNT_SERVICE, $hasVat, self::DATE_BEFORE), $regime.' : l\'avance d\'une prestation passe');

		[$cOperationInvoice, $cOperationSettlement] = $this->readGroups($eProof, $eThirdParty);

		$this->assertEquals(self::DATE_BEFORE, $cOperationSettlement->first()['date'], $regime.' : le règlement est daté de l\'avance');
		$this->assertLettered($cOperationInvoice, $cOperationSettlement, $regime.' : lettré avec la facture');
		$this->assertEquals($hasVat ? [[\journal\Operation::DEBIT, $amount['vat']]] : [], $this->getLines($cOperationInvoice, \account\AccountSetting::VAT_BUY_PENDING_CLASS), $regime.' : la TVA de la facture attend au 44589');
		$this->assertEquals($hasVat ? [[\journal\Operation::DEBIT, $amount['vat']]] : [], $this->getLines($cOperationSettlement, \account\AccountSetting::VAT_BUY_CLASS_ACCOUNT), $regime.' : le règlement la passe au 44566');

		if($hasVat) {
			$this->assertEquals([1, 0], [$this->countFlip('2026-05-01', '2026-05-31', $amount['vat']), $this->countFlip('2026-06-01', '2026-06-30', $amount['vat'])], $regime.' : la déclaration lit la bascule au mois de l\'avance, rien au mois de la facture');
		}

	}

	/**
	 * L'associé a avancé la somme dans l'exercice qui précède celui de la pièce, encore ouvert : le règlement s'y
	 * écrit sans lettre, et l'ouverture de l'exercice de la pièce lettre son à-nouveau avec la facture.
	 */
	private function checkAccrualAdvancePreviousYear(string $regime, bool $hasVat): void {

		$eFinancialYearNext = $this->getFinancialYearNext();

		[$eProof, $eThirdParty, $amount, $number] = $this->createProof($hasVat, number: TRUE, date: self::DATE_PROOF_NEXT);
		$eAccountAssociate = $this->createAssociateAccount();

		$this->assertTrue(WritingLib::getFinancialYearForJournal(WritingLib::getProof($eProof['id']), $this->getFinancialYear())->is($eFinancialYearNext), 'contrôle du décor : la pièce est dans l\'exercice suivant');

		$this->assertEquals([], $this->create($eProof, $eThirdParty, (string)$eAccountAssociate['class'], self::ACCOUNT_GOODS, $hasVat, self::DATE_OTHER), $regime.' : une avance dans l\'exercice antérieur passe');

		[$cOperationInvoice, $cOperationSettlement] = $this->readGroups($eProof, $eThirdParty);

		$this->assertEquals([TRUE, TRUE], [$cOperationInvoice->first()['financialYear']->is($eFinancialYearNext), $cOperationSettlement->first()['financialYear']->is($this->getFinancialYear())], $regime.' : la facture est dans l\'exercice de la pièce, le règlement dans celui de l\'avance');
		$this->assertEquals([NULL, NULL], [$this->readLine($cOperationInvoice, self::SUPPLIER, ['lettering'])[0], $this->readLine($cOperationSettlement, self::SUPPLIER, ['lettering'])[0]], $regime.' : sans lettre avant l\'ouverture');

		// L'à-nouveau du règlement que l'ouverture reporte, par le modèle : la clôture n'est pas l'objet du cas
		$eOperationOpening = new \journal\Operation([
			'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE),
			'financialYear' => $eFinancialYearNext,
			'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD),
			'accountNumber' => self::SUPPLIER,
			'accountLabel' => $this->readLine($cOperationSettlement, self::SUPPLIER, ['accountLabel'])[0],
			'thirdParty' => $eThirdParty,
			'date' => $eFinancialYearNext['startDate'],
			'description' => 'À-nouveau',
			'document' => $number,
			'amount' => $amount['ttc'],
			'type' => \journal\Operation::DEBIT,
			'isOpening' => TRUE,
		]);
		$eOperationOpening['occurredAt'] ??= $eOperationOpening['date'];
		\journal\Operation::model()->insert($eOperationOpening);

		\journal\LetteringLib::letterOpening($eFinancialYearNext);

		$this->assertTrue($this->readLine($cOperationInvoice = $this->readGroup($cOperationInvoice->first()['hash']), self::SUPPLIER, ['lettering'])[0] !== NULL, $regime.' : l\'ouverture lettre la facture avec l\'à-nouveau de l\'avance');

	}

	/**
	 * Un compte courant sans tiers, au plan de l'exercice de la pièce et absent de celui du paiement : rien ne
	 * dit quel compte le règlement créditerait, et le règlement est refusé. Le refus tombe après l'écriture de
	 * la facture, que l'action défait avec la transaction : il se joue donc sur les deux méthodes, hors de
	 * l'action, dont le rollBack() fermerait la transaction du test.
	 */
	private function checkAccrualAssociateAccountMissing(string $regime, bool $hasVat): void {

		$eFinancialYearNext = $this->getFinancialYearNext();

		[$eProof, $eThirdParty] = $this->createProof($hasVat, date: self::DATE_PROOF_NEXT);
		$eThirdPartyAssociate = $this->createThirdPartyByName('Associé du décor '.uniqid());
		$eAccountAssociate = \account\AccountLib::getOrCreateAssociate($eThirdPartyAssociate, $eFinancialYearNext);

		// Un numéro libre à chaque régime et sans tiers, par le modèle : aucun geste du plan ne retire le tiers d'un compte courant
		static $index = 0;
		$class = '45519'.(90 + $index++);
		\account\Account::model()->update($eAccountAssociate, ['class' => $class, 'thirdParty' => NULL]);
		\account\AccountLib::emptyCache($this->eStructure, $eFinancialYearNext);
		\account\AccountLib::emptyCache($this->eStructure, $this->getFinancialYear());

		$this->assertTrue(\account\AccountLib::askByClass($class, $this->getFinancialYear())->empty(), 'contrôle du décor : le compte n\'est pas au plan de l\'exercice du paiement');

		$checked = [
			'eFinancialYear' => $eFinancialYearNext,
			'eFinancialYearPaid' => $this->getFinancialYear(),
			'paidAt' => self::DATE_OTHER,
		];

		$eAccountPaid = WritingLib::getAssociateAccount($class, [], $checked);
		$this->assertTrue($eAccountPaid->empty(), $regime.' : aucun compte courant dans l\'exercice du paiement');

		$fw = new \FailWatch();
		$cOperationSettlement = WritingLib::createAssociateSettlement($this->getStructureFull(), new \Collection(), WritingLib::getProof($eProof['id']), $eAccountPaid, $checked);

		$this->assertEquals([['Operation::paidAt.associateAccount', [FALSE]]], array_map(fn(array $fail) => [$fail[1], $fail[2]], $fw->get()), $regime.' : le règlement est refusé, sur le compte qui manque, avec l\'argument que lit le message');
		$this->assertTrue($cOperationSettlement->empty(), $regime.' : rien ne s\'écrit');

	}

	/**
	 * Payée dans l'exercice suivant : le règlement s'y écrit, sans lettre, puis l'ouverture le lettre avec
	 * l'à-nouveau du 401, par la pièce.
	 */
	private function checkAccrualNextYear(string $regime, bool $hasVat): void {

		$eFinancialYearNext = $this->getFinancialYearNext();

		[$eProof, $eThirdParty, $amount, $number] = $this->createProof($hasVat, number: TRUE);
		$eAccountAssociate = $this->createAssociateAccount();

		$this->assertEquals([], $this->create($eProof, $eThirdParty, (string)$eAccountAssociate['class'], self::ACCOUNT_SERVICE, $hasVat, self::DATE_NEXT), $regime.' : payée dans l\'exercice suivant, la saisie passe');

		[$cOperationInvoice, $cOperationSettlement] = $this->readGroups($eProof, $eThirdParty);

		$this->assertTrue($cOperationSettlement->first()['financialYear']->is($eFinancialYearNext), $regime.' : le règlement est dans l\'exercice du paiement');
		$this->assertEquals([NULL, NULL], [$this->readLine($cOperationInvoice, self::SUPPLIER, ['lettering'])[0], $this->readLine($cOperationSettlement, self::SUPPLIER, ['lettering'])[0]], $regime.' : sans lettre avant l\'ouverture');
		$this->assertTrue(\account\AccountLib::getAssociate($eAccountAssociate['thirdParty'], $eFinancialYearNext)->notEmpty(), $regime.' : le compte courant de l\'associé est au plan de l\'exercice du paiement');

		// L'à-nouveau que l'ouverture reporte, par le modèle : la clôture n'est pas l'objet du cas
		$eOperationOpening = new \journal\Operation([
			'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE),
			'financialYear' => $eFinancialYearNext,
			'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD),
			'accountNumber' => self::SUPPLIER,
			'accountLabel' => $this->readLine($cOperationInvoice, self::SUPPLIER, ['accountLabel'])[0],
			'thirdParty' => $eThirdParty,
			'date' => $eFinancialYearNext['startDate'],
			'description' => 'À-nouveau',
			'document' => $number,
			'amount' => $amount['ttc'],
			'type' => \journal\Operation::CREDIT,
			'isOpening' => TRUE,
		]);
		$eOperationOpening['occurredAt'] ??= $eOperationOpening['date'];
		\journal\Operation::model()->insert($eOperationOpening);

		\journal\LetteringLib::letterOpening($eFinancialYearNext);

		$this->assertTrue($this->readLine($this->readGroup($cOperationSettlement->first()['hash']), self::SUPPLIER, ['lettering'])[0] !== NULL, $regime.' : l\'ouverture lettre le règlement avec l\'à-nouveau');

	}

	/** Sans fournisseur : la ligne du payeur reste au compte courant, à la date de la pièce, sans règlement. */
	private function checkAccrualWithoutSupplier(string $regime, bool $hasVat): void {

		[$eProof] = $this->createProof($hasVat, withThirdParty: FALSE);
		$eAccountAssociate = $this->createAssociateAccount();

		$this->assertEquals(['Operation::paidAt.thirdParty'], $this->check($eProof, new \thirdParty\ThirdParty(), (string)$eAccountAssociate['class'], self::ACCOUNT_SERVICE, $hasVat, self::DATE_OTHER), $regime.' : sans fournisseur, un autre jour est refusé');
		$this->assertEquals(['Operation::paidAt.thirdParty'], $this->check($eProof, new \thirdParty\ThirdParty(), (string)$eAccountAssociate['class'], self::ACCOUNT_SERVICE, $hasVat, self::DATE_OTHER, dateGrid: self::DATE_OTHER), $regime.' : même quand la grille est postée à la date du paiement');
		$this->assertEquals([], $this->create($eProof, new \thirdParty\ThirdParty(), (string)$eAccountAssociate['class'], self::ACCOUNT_SERVICE, $hasVat, self::DATE_PROOF), $regime.' : le même jour, la saisie passe');

		$cOperation = $this->readGroup(Operation::model()->select('hash')->whereProof($eProof)->get()['hash']);

		$this->assertEquals([self::DATE_PROOF, \journal\Operation::CREDIT], $this->readLine($cOperation, self::ACCOUNT_ASSOCIATE, ['date', 'type']), $regime.' : la contrepartie est au compte courant de l\'associé');
		$this->assertEquals([], $this->getLines($cOperation, self::SUPPLIER), $regime.' : sans 401');

	}

	/** Un fournisseur, mais pas de 401 au plan : la grille reste au compte courant, à la date de la pièce. */
	private function checkAccrualWithoutSupplierAccount(string $regime, bool $hasVat): void {

		[$eProof, $eThirdParty] = $this->createProof($hasVat);
		$eAccountAssociate = $this->createAssociateAccount();

		// Le 401 sort du plan de l'exercice pour la durée du cas, par le modèle : le plan n'offre aucun geste qui le retire
		$eFinancialYear = $this->getFinancialYear();
		$eAccountSupplier = \account\AccountLib::askByClass(self::SUPPLIER, $eFinancialYear);
		\account\Account::model()->update($eAccountSupplier, ['class' => '4019999']);
		\account\AccountLib::emptyCache($this->eStructure, $eFinancialYear);

		$this->assertEquals(['Operation::paidAt.supplierAccount'], $this->check($eProof, $eThirdParty, (string)$eAccountAssociate['class'], self::ACCOUNT_SERVICE, $hasVat, self::DATE_OTHER, payerLine: (string)$eAccountAssociate['class']), $regime.' : sans 401 au plan, un autre jour est refusé, sur le compte qui manque');
		$this->assertEquals([], $this->check($eProof, $eThirdParty, (string)$eAccountAssociate['class'], self::ACCOUNT_SERVICE, $hasVat, self::DATE_PROOF, payerLine: (string)$eAccountAssociate['class']), $regime.' : le même jour, la saisie passe');

		\account\Account::model()->update($eAccountSupplier, ['class' => self::SUPPLIER]);
		\account\AccountLib::emptyCache($this->eStructure, $eFinancialYear);

	}

	private function checkAccrualRefusals(string $regime, bool $hasVat): void {

		[$eProof, $eThirdParty] = $this->createProof($hasVat);
		$eAccountAssociate = $this->createAssociateAccount();
		$class = (string)$eAccountAssociate['class'];

		$this->assertEquals(['Operation::paidAt.financialYear'], $this->check($eProof, $eThirdParty, $class, self::ACCOUNT_SERVICE, $hasVat, self::DATE_CLOSED), $regime.' : un paiement dans un exercice clos est refusé');
		$this->assertEquals(['Operation::paidAt.check'], $this->check($eProof, $eThirdParty, $class, self::ACCOUNT_SERVICE, $hasVat, '2026-13-45'), $regime.' : une date impossible est refusée');
		$this->assertEquals(['Operation::paidAt.supplier'], $this->check($eProof, $eThirdParty, $class, self::ACCOUNT_SERVICE, $hasVat, self::DATE_OTHER, payerLine: $class), $regime.' : le compte courant dans la grille est refusé');

		// Un payeur que « Payé par » ne propose pas : le 455 lui-même, sans associé
		try {
			$this->check($eProof, $eThirdParty, self::ACCOUNT_ASSOCIATE, self::ACCOUNT_SERVICE, $hasVat, self::DATE_OTHER);
			$this->assertTrue(FALSE, $regime.' : un payeur forgé est refusé');
		} catch(\NotExpectedAction) {
			$this->assertTrue(TRUE, $regime.' : un payeur forgé est refusé');
		}

		$this->assertEquals([['Operation::paidAt.financialYear', [FALSE]]], $this->checkArguments($eProof, $eThirdParty, $class, self::DATE_CLOSED, FALSE), $regime.' : une facture dit que l\'associé a payé');

		[$eProofCredit, $eThirdPartyCredit] = $this->createProof($hasVat, credit: TRUE);
		$this->assertEquals([['Operation::paidAt.financialYear', [TRUE]]], $this->checkArguments($eProofCredit, $eThirdPartyCredit, $class, self::DATE_CLOSED, TRUE), $regime.' : un avoir dit que le fournisseur a remboursé l\'associé');

		// Le choix rebâtit la ligne du payeur au 401 du fournisseur, sans compte courant à choisir
		$data = $this->selectPaidBy($eProof, WritingLib::ASSOCIATE);
		$this->assertEquals([FALSE, $eThirdParty->getSupplierAccountLabel(), $eThirdParty['id']], [$data->isAssociate, $data->eOperation['accountLabel'], $data->eOperation['thirdParty']['id']], $regime.' : « Un associé » garde la facture au 401');

		$proofWriting = WritingLib::prepareJournal(WritingLib::getProof($eProof['id']), $this->getFinancialYear());
		$this->assertEquals([TRUE, TRUE], [$proofWriting['associateSettlement'], in_array(WritingLib::ASSOCIATE, $proofWriting['associatePayers'], TRUE)], $regime.' : « Payé le » est proposé à l\'associé, avec son règlement');

	}

	/** En trésorerie : une écriture, datée du paiement, au compte courant de l'associé créé avec elle. */
	private function checkCash(string $regime, bool $hasVat): void {

		[$eProof, $eThirdParty, $amount] = $this->createProof($hasVat);
		$eThirdPartyAssociate = $this->createThirdPartyByName('Associé nouveau '.uniqid());

		$data = $this->selectPaidBy($eProof, WritingLib::ASSOCIATE);
		$this->assertTrue($data->isAssociate, $regime.' : « Un associé » garde le compte courant dans la grille');

		$this->assertEquals([], $this->create($eProof, $eThirdParty, WritingLib::ASSOCIATE, self::ACCOUNT_SERVICE, $hasVat, self::DATE_OTHER, $eThirdPartyAssociate), $regime.' : payée un autre jour, la saisie passe');

		$cOperation = $this->readGroup(Operation::model()->select('hash')->whereProof($eProof)->get()['hash']);
		$eAccountAssociate = \account\AccountLib::getAssociate($eThirdPartyAssociate, $this->getFinancialYear());

		$this->assertEquals([self::DATE_OTHER], array_values(array_unique($cOperation->getColumn('date'))), $regime.' : toutes les lignes sont datées du paiement');
		$this->assertEquals([[\journal\Operation::CREDIT, $amount['ttc']]], $this->getLines($cOperation, (string)$eAccountAssociate['class']), $regime.' : la contrepartie est au compte courant de l\'associé');
		$this->assertEquals([], $this->getLines($cOperation, self::SUPPLIER), $regime.' : sans 401');
		$this->assertEquals($hasVat ? [[\journal\Operation::DEBIT, $amount['vat']]] : [], $this->getLines($cOperation, \account\AccountSetting::VAT_BUY_CLASS_ACCOUNT), $regime.' : la TVA est déductible au paiement');
		$this->assertEquals(1, \journal\Operation::model()->whereThirdParty($eThirdPartyAssociate)->count(), $regime.' : aucun règlement à part');


	}

	/** En trésorerie, payée dans l'exercice suivant : l'écriture entière s'y range. */
	private function checkCashNextYear(string $regime, bool $hasVat): void {

		$eFinancialYearNext = $this->getFinancialYearNext();

		[$eProof, $eThirdParty] = $this->createProof($hasVat);
		$eAccountAssociate = $this->createAssociateAccount();

		$this->assertEquals([], $this->create($eProof, $eThirdParty, (string)$eAccountAssociate['class'], self::ACCOUNT_SERVICE, $hasVat, self::DATE_NEXT), $regime.' : payée dans l\'exercice suivant, la saisie passe');

		$cOperation = $this->readGroup(Operation::model()->select('hash')->whereProof($eProof)->get()['hash']);

		$this->assertEquals([[self::DATE_NEXT], [$eFinancialYearNext['id']]], [array_values(array_unique($cOperation->getColumn('date'))), array_values(array_unique($cOperation->getColumnCollection('financialYear')->getIds()))], $regime.' : l\'écriture est dans l\'exercice du paiement, à sa date');

	}

	/**
	 * Le compte courant de l'associé s'écrit dans l'exercice de « Payé le », et c'est la forme de cet exercice qui
	 * l'admet (PCG, art. 1214-45), à l'engagement pour le règlement comme en trésorerie pour l'écriture entière :
	 * - une pièce d'un exercice en société payée dans l'exercice suivant, tenu en entreprise individuelle, est
	 *   refusée, que l'associé soit choisi ou nouveau ;
	 * - une pièce d'un exercice en entreprise individuelle payée par un nouvel associé dans l'exercice suivant, tenu
	 *   en société, passe, et le compte courant est crédité dans cet exercice ; payée le jour de la pièce, elle reste
	 *   refusée.
	 */
	private function checkPaidInAnotherForm(string $regime, bool $hasVat): void {

		$eFinancialYear = $this->getFinancialYear();
		$eFinancialYearNext = $this->getFinancialYearNext();

		$legalCategories = [$eFinancialYear['legalCategory'], $eFinancialYearNext['legalCategory']];

		try {

			$this->setLegalCategories(self::LEGAL_CATEGORY_COMPANY, \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL);

			[$eProof, $eThirdParty] = $this->createProof($hasVat);
			$eAccountAssociate = $this->createAssociateAccount();
			$eThirdPartyAssociate = $this->createThirdPartyByName('Associé nouveau '.uniqid());

			$this->assertEquals(['Operation::paidAt.legalCategory'], $this->check($eProof, $eThirdParty, (string)$eAccountAssociate['class'], self::ACCOUNT_SERVICE, $hasVat, self::DATE_NEXT), $regime.' : pièce en société, payée dans un exercice en entreprise individuelle, le compte courant choisi est refusé');
			$this->assertEquals(['Operation::paidAt.legalCategory'], $this->check($eProof, $eThirdParty, WritingLib::ASSOCIATE, self::ACCOUNT_SERVICE, $hasVat, self::DATE_NEXT, eThirdPartyAssociate: $eThirdPartyAssociate), $regime.' : de même pour un nouvel associé');

			$this->setLegalCategories(\structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL, self::LEGAL_CATEGORY_COMPANY);

			[$eProof, $eThirdParty] = $this->createProof($hasVat);

			$refused = FALSE;

			try {
				$this->check($eProof, $eThirdParty, WritingLib::ASSOCIATE, self::ACCOUNT_SERVICE, $hasVat, self::DATE_PROOF, eThirdPartyAssociate: $eThirdPartyAssociate);
			} catch(\NotExpectedAction) {
				$refused = TRUE;
			}

			$this->assertTrue($refused, $regime.' : pièce en entreprise individuelle payée le même jour, « Un associé » est refusé');

			$this->assertEquals([], $this->create($eProof, $eThirdParty, WritingLib::ASSOCIATE, self::ACCOUNT_SERVICE, $hasVat, self::DATE_NEXT, $eThirdPartyAssociate), $regime.' : pièce en entreprise individuelle, payée par un nouvel associé dans un exercice en société, la saisie passe');

			$cOperationAssociate = \journal\Operation::model()
				->select(['financialYear', 'date'])
				->whereThirdParty($eThirdPartyAssociate)
				->whereAccountLabel('LIKE', self::ACCOUNT_ASSOCIATE.'%')
				->getCollection();

			$this->assertEquals([[$eFinancialYearNext['id'], self::DATE_NEXT]], $cOperationAssociate->makeArray(fn($eOperation) => [$eOperation['financialYear']['id'], $eOperation['date']]), $regime.' : le compte courant est crédité une fois, dans l\'exercice en société, à la date du paiement');

		} finally {
			$this->setLegalCategories(...$legalCategories);
		}

	}

	/** La forme de l'exercice du décor et de l'exercice suivant, pour la durée de la transaction, sans build(), comme setRegime(). */
	private function setLegalCategories(int $legalCategory, int $legalCategoryNext): void {

		\financialYear\FinancialYear::model()->update($this->getFinancialYear(), ['legalCategory' => $legalCategory]);
		\financialYear\FinancialYear::model()->update(\financialYear\FinancialYearLib::getOpenFinancialYearByDate(self::DATE_NEXT), ['legalCategory' => $legalCategoryNext]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	private function checkCashRefusals(string $regime, bool $hasVat): void {

		[$eProof, $eThirdParty] = $this->createProof($hasVat);
		$eAccountAssociate = $this->createAssociateAccount();

		$this->assertEquals(['Operation::paidAt.date'], $this->check($eProof, $eThirdParty, (string)$eAccountAssociate['class'], self::ACCOUNT_SERVICE, $hasVat, self::DATE_OTHER, dateGrid: self::DATE_PROOF), $regime.' : une grille datée d\'un autre jour que « Payé le » est refusée, pas redatée');
		$this->assertEquals([], $this->check($eProof, $eThirdParty, (string)$eAccountAssociate['class'], self::ACCOUNT_SERVICE, $hasVat, self::DATE_OTHER, dateGrid: self::DATE_OTHER), $regime.' : datée de « Payé le », elle passe');

		$this->assertEquals(['Operation::paidAt.financialYear'], $this->check($eProof, $eThirdParty, (string)$eAccountAssociate['class'], self::ACCOUNT_SERVICE, $hasVat, self::DATE_CLOSED), $regime.' : un paiement dans un exercice clos est refusé');

	}

	private function checkCashReceipts(string $regime, bool $hasVat): void {

		[$eProof] = $this->createProof($hasVat);

		$this->assertFalse(WritingLib::isWritable($this->getStructureFull(), WritingLib::getProof($eProof['id']), $this->getFinancialYear()), $regime.' : le livre des recettes ne propose pas de saisie');

	}

	private function requireDecor(): bool {

		return (
			$this->requireAccount(self::SUPPLIER) and
			$this->requireAccount(self::ACCOUNT_SERVICE) and
			$this->requireAccount(self::ACCOUNT_GOODS) and
			$this->requireAccount(\account\AccountSetting::VAT_BUY_PENDING_CLASS) and
			$this->assertTrue(WithoutProofLib::getKind($this->getFinancialYear()) !== WithoutProofLib::INDIVIDUAL, 'l\'exercice de la structure '.static::STRUCTURE.' a des associés') and
			$this->assertTrue(\financialYear\FinancialYearLib::getOpenFinancialYearByDate(self::DATE_CLOSED)->empty(), 'l\'exercice de '.self::DATE_CLOSED.' est clos')
		);

	}

	/**
	 * Le régime de l'exercice du décor et de l'exercice suivant, pour la durée de la transaction, sans build() :
	 * l'écran de l'exercice refuserait de changer la tenue d'un exercice qui porte des écritures.
	 */
	private function setRegime(string $accountingMode, string $accountingType, bool $hasVat): void {

		$values = ['accountingMode' => $accountingMode, 'accountingType' => $accountingType];

		foreach([$this->getFinancialYear(), \financialYear\FinancialYearLib::getOpenFinancialYearByDate(self::DATE_NEXT)] as $eFinancialYear) {

			if($eFinancialYear->notEmpty()) {
				\financialYear\FinancialYear::model()->update($eFinancialYear, $values);
				$eFinancialYear->merge($values);
			}

		}

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$this->setStructureHasVat($hasVat);

	}

	/**
	 * L'exercice qui suit celui du décor, ouvert, au régime de celui-ci et avec son plan. Hors Lib et hors build() :
	 * `FinancialYearLib::create()` ouvrirait l'exercice par ses écritures d'ouverture, que le cas pose lui-même.
	 */
	private function getFinancialYearNext(): \financialYear\FinancialYear {

		$eFinancialYearNext = \financialYear\FinancialYearLib::getOpenFinancialYearByDate(self::DATE_NEXT);

		if($eFinancialYearNext->notEmpty()) {
			return $eFinancialYearNext;
		}

		$eFinancialYear = $this->getFinancialYear();

		$this->assertEquals('2026-12-31', $eFinancialYear['endDate'], 'contrôle du décor : l\'exercice du décor finit avec l\'année');

		$eFinancialYearNext = new \financialYear\FinancialYear(
			[
				'startDate' => '2027-01-01',
				'endDate' => '2027-12-31',
				'status' => \financialYear\FinancialYear::OPEN,
			]
			+ $eFinancialYear->extracts(['accountingType', 'accountingMode', 'taxSystem', 'plan', 'legalCategory'])
			+ ['createdBy' => \user\ConnectionLib::getOnline()]
		);

		\financialYear\FinancialYear::model()->insert($eFinancialYearNext);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		\account\AccountLib::duplicateForFinancialYear($eFinancialYearNext);

		return \financialYear\FinancialYearLib::getOpenFinancialYearByDate(self::DATE_NEXT);

	}

	/**
	 * Une facture lue de 120 € TTC, dont 20 € de TVA à 20 % pour une structure assujettie, d'un montant propre au cas
	 * pour que la déclaration ne confonde pas deux cas.
	 *
	 * @return array{Proof, \thirdParty\ThirdParty, array{ttc: float, ht: float, vat: float}, ?string}
	 */
	private function createProof(bool $hasVat, bool $credit = FALSE, bool $withThirdParty = TRUE, bool $number = FALSE, string $date = self::DATE_PROOF): array {

		$ht = round(100 + mt_rand(1, 9999) / 100, 2);
		$vat = $hasVat ? round($ht * 0.2, 2) : 0.0;
		$ttc = round($ht + $vat, 2);
		$sign = $credit ? -1 : 1;

		$eThirdParty = $withThirdParty ? $this->createThirdPartyByName('Fournisseur de l\'associé '.uniqid()) : new \thirdParty\ThirdParty();
		$document = $number ? 'FA-'.mt_rand(10000, 99999) : NULL;

		$eProof = $this->depositOk();
		$eProof['reading'] = Proof::READ;
		$eProof['nature'] = $credit ? Proof::CREDIT_NOTE : Proof::INVOICE;
		$eProof['direction'] = Proof::IN;
		$eProof['number'] = $document;
		$eProof['date'] = $date;
		$eProof['amount'] = $sign * $ttc;
		$eProof['vatByRate'] = $hasVat ? [['rate' => 20, 'base' => $sign * $ht, 'amount' => $sign * $vat]] : [];
		$eProof['currency'] = 'EUR';
		$eProof['thirdParty'] = $eThirdParty;

		// Sans build() : ce que la lecture écrit (ReadLib::write()), qui n'est pas l'objet de ces cas
		ProofLib::update($eProof, ['reading', 'nature', 'direction', 'number', 'date', 'amount', 'vatByRate', 'currency', 'thirdParty']);

		return [$eProof, $eThirdParty, ['ttc' => $ttc, 'ht' => $hasVat ? $ht : $ttc, 'vat' => $vat], $document];

	}

	/** Un associé qui a déjà son compte courant, que « Payé par » propose par son numéro. */
	private function createAssociateAccount(): \account\Account {

		$eThirdParty = $this->createThirdPartyByName('Associé du décor '.uniqid());

		return \account\AccountLib::getOrCreateAssociate($eThirdParty, $this->getFinancialYear());

	}

	/**
	 * La grille que poste la saisie : la charge, puis la ligne du payeur. À l'engagement, avec un fournisseur, elle
	 * est au 401 (WritingLib::getPayerColumn()) ; sinon au compte courant choisi, ou absente sous « Un associé »,
	 * désactivée tant que l'enregistrement ne crée pas le compte.
	 */
	private function getInput(Proof $eProof, \thirdParty\ThirdParty $eThirdParty, string $paidBy, string $charge, bool $hasVat, string $paidAt, \thirdParty\ThirdParty $eThirdPartyAssociate = new \thirdParty\ThirdParty(), bool $credit = FALSE, ?string $payerLine = NULL, ?string $dateGrid = NULL): array {

		$eProofRead = WritingLib::getProof($eProof['id']);
		$ttc = abs($eProofRead['amount']);
		$vat = $hasVat ? abs((float)$eProofRead['vatByRate'][0]['amount']) : 0.0;
		$ht = round($ttc - $vat, 2);

		$typeCharge = $credit ? \journal\Operation::CREDIT : \journal\Operation::DEBIT;
		$typePayer = $credit ? \journal\Operation::DEBIT : \journal\Operation::CREDIT;

		$eFinancialYear = WritingLib::getFinancialYearForJournal($eProofRead, $this->getFinancialYear());
		$isSettlement = WritingLib::isAssociateSettlement($eFinancialYear, $eProofRead, $paidBy);

		// Comme l'écran (`ProofWriting.applyPaidAt()`) : en trésorerie, la grille suit « Payé le » ; à l'engagement, elle reste à la date de la pièce
		$dateGrid ??= $eFinancialYear->isAccrualEnabled() ? $eProofRead['date'] : $paidAt;
		$payerLine ??= $isSettlement ? self::SUPPLIER : $paidBy;

		$input = [
			'proof' => (string)$eProof['id'],
			'paidBy' => $paidBy,
			'paidAt' => $paidAt,
			'financialYear' => (string)$eFinancialYear['id'],
			'journalCode' => (string)$this->getJournalCode(-1.0)['id'],
			'date' => [0 => $dateGrid, 1 => $dateGrid],
			'accountNumber' => [0 => $payerLine, 1 => $charge],
			'accountLabel' => [
				0 => ($payerLine === self::SUPPLIER) ? $eThirdParty->getSupplierAccountLabel() : \account\AccountLabelLib::pad($payerLine),
				1 => \account\AccountLabelLib::pad($charge),
			],
			'description' => [0 => 'Facture', 1 => 'Facture'],
			'document' => [0 => (string)$eProofRead['number'], 1 => (string)$eProofRead['number']],
			'thirdParty' => [0 => ($payerLine === self::SUPPLIER) ? (string)$eThirdParty['id'] : '', 1 => ''],
			'type' => [0 => $typePayer, 1 => $typeCharge],
			'amount' => [0 => (string)$ttc, 1 => (string)$ht],
			'vatRate' => [0 => '0', 1 => $hasVat ? '20' : '0'],
			'vatValue' => [0 => '0', 1 => (string)$vat],
			'vatRule' => [0 => NULL, 1 => \journal\Operation::VAT_STD],
		];

		if($paidBy === WritingLib::ASSOCIATE) {

			$input['associate'] = [0 => (string)$eThirdPartyAssociate['id']];

			if($isSettlement === FALSE) {
				unset($input['accountNumber'][0], $input['accountLabel'][0], $input['thirdParty'][0]);
			}

		}

		return $input;

	}

	/** La saisie par l'action de la page, quand elle doit passer : les refus, vide quand elle passe. */
	private function create(Proof $eProof, \thirdParty\ThirdParty $eThirdParty, string $paidBy, string $charge, bool $hasVat, string $paidAt, \thirdParty\ThirdParty $eThirdPartyAssociate = new \thirdParty\ThirdParty(), bool $credit = FALSE): array {

		$action = $this->runPage('doCreate', 'POST', $this->getInput($eProof, $eThirdParty, $paidBy, $charge, $hasVat, $paidAt, $eThirdPartyAssociate, $credit));
		$this->action = $action;

		if(($action instanceof \FailAction) === FALSE) {
			return [];
		}

		return $this->getFailNames(new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action));

	}

	/** Les refus de la saisie, par checkJournal(), qui la juge avant d'écrire, dans la transaction du test. */
	private function check(Proof $eProof, \thirdParty\ThirdParty $eThirdParty, string $paidBy, string $charge, bool $hasVat, string $paidAt, ?string $payerLine = NULL, ?string $dateGrid = NULL, bool $credit = FALSE, \thirdParty\ThirdParty $eThirdPartyAssociate = new \thirdParty\ThirdParty()): array {

		$eStructure = $this->getStructureFull();
		$eStructure['eFinancialYear'] = $this->getFinancialYear();

		$fw = new \FailWatch();

		WritingLib::checkJournal($eStructure, $eProof['id'], $paidBy, $this->getInput($eProof, $eThirdParty, $paidBy, $charge, $hasVat, $paidAt, $eThirdPartyAssociate, credit: $credit, payerLine: $payerLine, dateGrid: $dateGrid));

		return $this->getFailNames($fw);

	}

	private function selectPaidBy(Proof $eProof, string $paidBy): \stdClass {

		$action = $this->runPage('selectPaidBy', 'POST', ['proof' => (string)$eProof['id'], 'index' => '0', 'paidBy' => $paidBy], 'proof/writing');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	private function getFailNames(\FailWatch $fw): array {
		return array_values(array_unique(array_column($fw->get(), 1)));
	}

	/** Les refus avec leurs arguments, que le message lit (l'avoir dit « rembourse »). */
	private function checkArguments(Proof $eProof, \thirdParty\ThirdParty $eThirdParty, string $paidBy, string $paidAt, bool $credit): array {

		$eStructure = $this->getStructureFull();
		$eStructure['eFinancialYear'] = $this->getFinancialYear();

		$fw = new \FailWatch();

		WritingLib::checkJournal($eStructure, $eProof['id'], $paidBy, $this->getInput($eProof, $eThirdParty, $paidBy, self::ACCOUNT_SERVICE, FALSE, $paidAt, credit: $credit));

		return array_map(fn(array $fail) => [$fail[1], $fail[2]], $fw->get());

	}

	/**
	 * L'arrivée au livre journal après la saisie désigne la facture et son règlement (décidé le 2026-12-14), et le
	 * livre journal les montre tous deux, par le même chemin que l'écran : `applySearch()` sur le `hash` de l'adresse.
	 */
	private function assertRedirectShowsGroups(array $hashes, string $regime): void {

		sort($hashes);

		$this->assertEquals(TRUE, $this->action instanceof \RedirectAction, $regime.' : la saisie renvoie au livre journal');

		parse_str((string)parse_url(new \ReflectionProperty(\RedirectAction::class, 'url')->getValue($this->action), PHP_URL_QUERY), $query);

		$hashesUrl = explode(',', $query['hash'] ?? '');
		sort($hashesUrl);

		$this->assertEquals($hashes, $hashesUrl, $regime.' : l\'adresse d\'arrivée désigne la facture et son règlement');

		$hashesShown = \journal\OperationLib::applySearch(new \Search([
				'financialYear' => new \financialYear\FinancialYear(),
				'hash' => $query['hash'],
			]))
			->select(['hash'])
			->getCollection()
			->getColumn('hash');

		$hashesShown = array_values(array_unique($hashesShown));
		sort($hashesShown);

		$this->assertEquals($hashes, $hashesShown, $regime.' : le livre journal montre les deux groupes, le 401/455 compris');

	}

	/**
	 * Le groupe de la facture, qui porte le justificatif, et celui de son règlement, l'autre groupe où paraît le
	 * 401 du fournisseur.
	 *
	 * @return \Collection[]
	 */
	private function readGroups(Proof $eProof, \thirdParty\ThirdParty $eThirdParty): array {

		$hash = Operation::model()->select('hash')->whereProof($eProof)->get()['hash'];

		$hashSettlement = \journal\Operation::model()
			->select('hash')
			->whereThirdParty($eThirdParty)
			->whereHash('!=', $hash)
			->whereIsOpening(FALSE)
			->get()['hash'] ?? '';

		return [$this->readGroup($hash), $this->readGroup($hashSettlement)];

	}

	private function readGroup(string $hash): \Collection {

		return \journal\Operation::model()
			->select([
				'id', 'hash', 'date', 'financialYear', 'journalCode' => ['code'], 'accountNumber', 'accountLabel', 'thirdParty',
				'type', 'amount', 'vatRate', 'vatRule', 'vatAccountNumber', 'operation', 'lettering',
			])
			->whereHash($hash)
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	/** Les valeurs de la ligne du compte, l'élément délégué par son identifiant. */
	private function readLine(\Collection $cOperation, string $class, array $properties): array {

		$eOperation = $cOperation->find(fn(\journal\Operation $eOperation) => \account\AccountLabelLib::isFromClass($eOperation['accountLabel'], $class))->first();

		if($eOperation === NULL) {
			return [];
		}

		$values = [];

		foreach($properties as $property) {

			if($eOperation[$property] instanceof \Element) {
				$values[] = $eOperation[$property]->empty() ? NULL : $eOperation[$property]['id'];
			} else if($property === 'amount') {
				$values[] = (float)$eOperation[$property];
			} else {
				$values[] = $eOperation[$property];
			}

		}

		return $values;

	}

	/** Le sens et le montant des lignes du compte. */
	private function getLines(\Collection $cOperation, string $class): array {

		return array_values($cOperation
			->find(fn(\journal\Operation $eOperation) => \account\AccountLabelLib::isFromClass($eOperation['accountLabel'], $class))
			->makeArray(fn(\journal\Operation $eOperation) => [$eOperation['type'], (float)$eOperation['amount']]));

	}

	private function assertLettered(\Collection $cOperationInvoice, \Collection $cOperationSettlement, string $message): void {

		$letteringInvoice = $this->readLine($cOperationInvoice, self::SUPPLIER, ['lettering'])[0] ?? NULL;
		$letteringSettlement = $this->readLine($cOperationSettlement, self::SUPPLIER, ['lettering'])[0] ?? NULL;

		$this->assertTrue($letteringInvoice !== NULL and $letteringInvoice === $letteringSettlement, $message);

	}

	/** Les bascules de TVA du montant, dans la période que lit la déclaration. */
	private function countFlip(string $from, string $to, float $amount): int {

		return \vat\VatLib::getPendingFlipOperations(new \Search(['financialYear' => $this->getFinancialYear(), 'vatPendingFrom' => $from, 'maxDate' => $to]))
			->find(fn(\journal\Operation $eOperation) => round((float)$eOperation['amount'], 2) === $amount)
			->count();

	}

}
?>
