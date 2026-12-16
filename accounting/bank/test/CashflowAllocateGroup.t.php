<?php
namespace bank;

/**
 * Saisir une écriture comptable en partant de plusieurs opérations bancaires cochées dans le relevé.
 *
 * C'est le miroir du rattachement déjà offert par le livre journal : les écritures naissent d'abord
 * sans contrepartie de trésorerie, puis chaque opération bancaire vient poser la sienne, du montant
 * qui lui reste. Passer par prepareOperations() avec une seule opération bancaire ne le permettrait
 * pas : il en déduit une contrepartie unique et refuse le groupe qu'elle laisse déséquilibré.
 *
 * Le cas d'usage d'origine : les lignes « commission » d'un même mois, qu'une seule écriture de
 * charge doit couvrir.
 *
 * Données : le décor bancaire pose le compte, le relevé et les opérations dans la transaction du test.
 * Ce qui se lit sans être posé reste le décor de la structure hôte, déclaré par `requireAllocationDecor()`.
 *
 * Lancement : dev/test package=bank file=CashflowAllocateGroup
 */
class CashflowAllocateGroupTest extends BankFixtureTest {

	private const AMOUNT_FIRST = 12.50;
	private const AMOUNT_SECOND = 7.30;
	private const AMOUNT_THIRD = 4.20;

	/** Un second compte bancaire de la structure : la classe 512 du décor, sous un autre libellé que sa contrepartie. */
	private const ACCOUNT_LABEL_OTHER_BANK = '51230000';

	private int $cashflowFirst;
	private int $cashflowSecond;
	private int $cashflowThird;
	private int $cashflowCredit;

	public function setUp(): void {

		parent::setUp();

		// `CashflowLib::attach()` refuse tout rattachement à l'engagement
		$this->requalifyAsCash();

		// Dates volontairement désordonnées à l'insertion : le groupe doit se ranger du plus ancien au
		// plus récent, c'est le plus ancien qui donne ses valeurs par défaut au formulaire.
		$this->cashflowSecond = $this->createGroupCashflow('Commission de tenue de compte juillet', -self::AMOUNT_SECOND, '2026-07-15');
		$this->cashflowFirst = $this->createGroupCashflow('Commission de tenue de compte juin', -self::AMOUNT_FIRST, '2026-06-15');
		$this->cashflowThird = $this->createGroupCashflow('Commission de tenue de compte aout', -self::AMOUNT_THIRD, '2026-08-15');
		$this->cashflowCredit = $this->createGroupCashflow('Remise de cheque', 42.00, '2026-07-20');

	}

	/**
	 * Une opération du groupe, sur le compte du décor : la contrepartie de banque tirée par
	 * `createBankOperationFromCashflow()` lit la classe de ce compte.
	 */
	private function createGroupCashflow(string $memo, float $amount, string $date): int {

		$eCashflow = $this->createBankCashflow(($amount < 0) ? Cashflow::DEBIT : Cashflow::CREDIT, $amount, $memo, $date);

		return $eCashflow['id'];

	}

	private function getCashflow(int $id): \bank\Cashflow {

		$eCashflow = \bank\CashflowLib::getById($id);
		\bank\CashflowLib::getImportData($eCashflow);

		return $eCashflow;

	}

	/** Une charge d'un seul poste, sans contrepartie : ce que la saisie groupée produit avant rattachement. */
	private function createChargeOperation(float $amount, float $vatRate = 0.00, string $accountNumber = '627', ?string $accountLabel = NULL): \journal\Operation {

		$eFinancialYear = $this->financialYearByYear('2026');

		return \journal\OperationLib::createFromValues([
			'financialYear' => $eFinancialYear['id'],
			'date' => '2026-08-15',
			'accountNumber' => $accountNumber,
			'accountLabel' => $accountLabel ?? \account\AccountLabelLib::pad($accountNumber),
			'journalCode' => $this->getJournalCode($amount)['id'],
			'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE),
			'description' => 'Commissions bancaires du trimestre (test)',
			'type' => \journal\Operation::DEBIT,
			'vatRate' => $vatRate,
			'amount' => $amount,
		]);

	}

	private function group(int ...$ids): array {
		return $ids;
	}

	/** Sans sélection, le groupe se réduit à l'opération d'où part la saisie : les deux chemins n'en font qu'un. */
	public function testEmptySelectionKeepsSingleCashflow(): void {

		$eCashflow = $this->getCashflow($this->cashflowFirst);

		$cCashflow = \bank\CashflowLib::getForAllocateGroup([], $eCashflow);

		$this->assertEquals(1, $cCashflow->count(), 'sélection vide : la seule opération de départ');
		$this->assertTrue($cCashflow->offsetExists($this->cashflowFirst), 'et c\'est bien elle');
		$this->assertEquals(-self::AMOUNT_FIRST, \bank\CashflowLib::getGroupAmount($cCashflow), 'son montant est celui du groupe');

	}

	/** Le groupe se range du plus ancien au plus récent, quel que soit l'ordre des identifiants reçus. */
	public function testGroupIsSortedByDate(): void {

		$eCashflow = $this->getCashflow($this->cashflowThird);

		$cCashflow = \bank\CashflowLib::getForAllocateGroup(
			$this->group($this->cashflowThird, $this->cashflowSecond, $this->cashflowFirst),
			$eCashflow
		);

		$this->assertEquals(3, $cCashflow->count(), 'les trois opérations sont retenues');
		$this->assertEquals(
			[$this->cashflowFirst, $this->cashflowSecond, $this->cashflowThird],
			array_values($cCashflow->getIds()),
			'de la plus ancienne à la plus récente'
		);
		$this->assertEquals('2026-06-15', $cCashflow->first()['date'], 'la première donne la date de départ');
		$this->assertEquals('2026-08-15', $cCashflow->last()['date'], 'la dernière donne la date de règlement');

		$this->assertEquals(
			round(-1 * (self::AMOUNT_FIRST + self::AMOUNT_SECOND + self::AMOUNT_THIRD), 2),
			\bank\CashflowLib::getGroupAmount($cCashflow),
			'le total du groupe additionne les trois'
		);

	}

	/** Une opération de l'autre sens est écartée, et le panneau doit pouvoir le dire. */
	public function testOppositeDirectionIsDiscarded(): void {

		$eCashflow = $this->getCashflow($this->cashflowFirst);

		$group = $this->group($this->cashflowFirst, $this->cashflowSecond, $this->cashflowCredit);

		$cCashflow = \bank\CashflowLib::getForAllocateGroup($group, $eCashflow);

		$this->assertEquals(2, $cCashflow->count(), 'l\'encaissement n\'entre pas dans un groupe de décaissements');
		$this->assertFalse($cCashflow->offsetExists($this->cashflowCredit), 'et c\'est bien lui qui est écarté');

		$this->assertEquals(3, count(\bank\CashflowLib::parseGroup($group, $eCashflow)), 'trois opérations étaient demandées');
		$this->assertEquals(
			1,
			count(\bank\CashflowLib::parseGroup($group, $eCashflow)) - $cCashflow->count(),
			'une seule a été écartée, c\'est ce que le panneau annonce'
		);

	}

	/** Une opération qui porte déjà des écritures est écartée : sa contrepartie ne se déduirait plus. */
	public function testAlreadyAllocatedCashflowIsDiscarded(): void {

		$eCashflowSecond = $this->getCashflow($this->cashflowSecond);

		$eOperation = $this->createChargeOperation(self::AMOUNT_SECOND);
		\bank\CashflowLib::attach($eCashflowSecond, \journal\OperationLib::getOperationsForAttach([$eOperation['id']]), new \thirdParty\ThirdParty());

		$eCashflowFirst = $this->getCashflow($this->cashflowFirst);

		$cCashflow = \bank\CashflowLib::getForAllocateGroup($this->group($this->cashflowFirst, $this->cashflowSecond), $eCashflowFirst);

		$this->assertEquals(1, $cCashflow->count(), 'une opération déjà comptabilisée n\'entre pas dans un groupe');
		$this->assertFalse($this->getCashflow($this->cashflowSecond)->acceptAllocateGroup(), 'et elle le dit elle-même');
		$this->assertTrue($eCashflowFirst->acceptAllocateGroup(), 'là où une opération libre l\'accepte');

	}

	/**
	 * Le contrôle que pose doAllocateGroup avant d'écrire : ce que les écritures laissent à rattacher
	 * doit valoir exactement le total des opérations bancaires du groupe, signe compris.
	 */
	public function testAmountLeftMatchesGroupAmount(): void {

		$eCashflow = $this->getCashflow($this->cashflowFirst);

		$cCashflow = \bank\CashflowLib::getForAllocateGroup($this->group($this->cashflowFirst, $this->cashflowSecond), $eCashflow);

		$total = round(self::AMOUNT_FIRST + self::AMOUNT_SECOND, 2);
		$eOperation = $this->createChargeOperation($total);

		$cOperation = \journal\OperationLib::getOperationsForAttach([$eOperation['id']]);

		$this->assertEquals(
			\bank\CashflowLib::getGroupAmount($cCashflow),
			\journal\OperationLib::getAmountLeftToAttach($cOperation),
			'la saisie couvre exactement le groupe'
		);

		$eOperationShort = $this->createChargeOperation(round($total - 1, 2));

		$this->assertDiffer(
			\bank\CashflowLib::getGroupAmount($cCashflow),
			\journal\OperationLib::getAmountLeftToAttach(\journal\OperationLib::getOperationsForAttach([$eOperationShort['id']])),
			'une saisie incomplète est bien vue comme telle'
		);

	}

	/** Le cœur : après rattachement, chaque opération bancaire porte sa contrepartie et le groupe est soldé. */
	public function testEveryCashflowGetsItsOwnCounterpart(): void {

		$eCashflow = $this->getCashflow($this->cashflowFirst);

		$cCashflow = \bank\CashflowLib::getForAllocateGroup(
			$this->group($this->cashflowFirst, $this->cashflowSecond, $this->cashflowThird),
			$eCashflow
		);

		$total = round(self::AMOUNT_FIRST + self::AMOUNT_SECOND + self::AMOUNT_THIRD, 2);
		$eOperation = $this->createChargeOperation($total);

		\bank\CashflowLib::attachOperations($cCashflow, [$eOperation['id']], new \thirdParty\ThirdParty());

		$hash = \journal\OperationLib::getById($eOperation['id'])['hash'];
		$cOperationHash = \journal\OperationLib::getByHash($hash);

		$this->assertEquals(4, $cOperationHash->count(), 'la charge et les trois contreparties de banque');
		$this->assertTrue(str_ends_with($hash, \journal\JournalSetting::HASH_LETTER_ATTACH), 'le groupe porte la lettre de rattachement');

		$this->assertEquals(
			0.0,
			\journal\OperationLib::getAmountLeftToAttach(\journal\OperationLib::getOperationsForAttach([$eOperation['id']])),
			'plus rien ne reste à rattacher'
		);

		foreach ([$this->cashflowFirst, $this->cashflowSecond, $this->cashflowThird] as $cashflowId) {

			$eCashflowAllocated = $this->getCashflow($cashflowId);

			$this->assertEquals(\bank\Cashflow::ALLOCATED, $eCashflowAllocated['status'], 'opération bancaire #'.$cashflowId.' comptabilisée');
			$this->assertEquals(0.0, $eCashflowAllocated->getReconciliationMissing(), 'opération bancaire #'.$cashflowId.' entièrement couverte');

			$this->assertEquals(
				2,
				\journal\OperationCashflow::model()->whereCashflow($cashflowId)->count(),
				'opération bancaire #'.$cashflowId.' : la charge et sa propre contrepartie, pas celles des autres'
			);

		}

	}

	/**
	 * Un virement depuis un autre compte bancaire de la structure : la ligne saisie est en 512, sur un
	 * autre compte que celui des opérations du groupe. Elle était prise pour la contrepartie du premier
	 * rattachement, si bien que le second ne trouvait plus aucune écriture et levait (une structure,
	 * 30/09/2026, virements entre 5121 et 5123).
	 */
	public function testTransferFromAnotherBankAccountFollowsEveryCashflow(): void {

		$eCashflow = $this->getCashflow($this->cashflowFirst);

		$cCashflow = \bank\CashflowLib::getForAllocateGroup($this->group($this->cashflowFirst, $this->cashflowSecond), $eCashflow);

		$eOperation = $this->createChargeOperation(round(self::AMOUNT_FIRST + self::AMOUNT_SECOND, 2), accountNumber: \account\AccountSetting::BANK_ACCOUNT_CLASS, accountLabel: self::ACCOUNT_LABEL_OTHER_BANK);

		\bank\CashflowLib::attachOperations($cCashflow, [$eOperation['id']], new \thirdParty\ThirdParty());

		$this->assertEquals(
			3,
			\journal\OperationLib::getByHash(\journal\OperationLib::getById($eOperation['id'])['hash'])->count(),
			'la ligne du compte d\'origine et les deux contreparties de banque'
		);

		$this->assertEquals(
			0.0,
			\journal\OperationLib::getAmountLeftToAttach(\journal\OperationLib::getOperationsForAttach([$eOperation['id']])),
			'le groupe est soldé'
		);

		foreach([$this->cashflowFirst, $this->cashflowSecond] as $cashflowId) {

			$this->assertEquals(\bank\Cashflow::ALLOCATED, $this->getCashflow($cashflowId)['status'], 'opération bancaire #'.$cashflowId.' comptabilisée');

			$this->assertEquals(
				2,
				\journal\OperationCashflow::model()->whereCashflow($cashflowId)->count(),
				'opération bancaire #'.$cashflowId.' : la ligne du compte d\'origine et sa propre contrepartie'
			);

		}

	}

	/**
	 * Une ligne saisie sur le compte de la banque du groupe : liée à la première opération bancaire, rien ne la
	 * distinguait plus de sa contrepartie, et le rattachement de la deuxième ne trouvait plus aucune écriture
	 * (une structure, 17/11/2026, TypeError dans replaceHash()). La saisie est refusée avant tout rattachement.
	 */
	public function testLineOnTheGroupBankAccountIsRefused(): void {

		$eCashflow = $this->getCashflow($this->cashflowFirst);

		$cCashflow = \bank\CashflowLib::getForAllocateGroup($this->group($this->cashflowFirst, $this->cashflowSecond), $eCashflow);

		$eOperation = $this->createChargeOperation(round(self::AMOUNT_FIRST + self::AMOUNT_SECOND, 2), accountNumber: \account\AccountSetting::BANK_ACCOUNT_CLASS);

		$fw = new \FailWatch();

		\journal\OperationLib::validateAttachBankAccount($cCashflow, \journal\OperationLib::getGroupsForAttach([$eOperation['id']]));

		$this->assertTrue($fw->has('Operation::attach.bankAccount'), 'une écriture sur le compte de la banque du groupe est refusée');

	}

	/** Le refus ne vise que le compte de la banque du groupe : un virement depuis un autre compte bancaire passe. */
	public function testLineOnAnotherBankAccountIsAccepted(): void {

		$eCashflow = $this->getCashflow($this->cashflowFirst);

		$cCashflow = \bank\CashflowLib::getForAllocateGroup($this->group($this->cashflowFirst, $this->cashflowSecond), $eCashflow);

		$eOperation = $this->createChargeOperation(round(self::AMOUNT_FIRST + self::AMOUNT_SECOND, 2), accountNumber: \account\AccountSetting::BANK_ACCOUNT_CLASS, accountLabel: self::ACCOUNT_LABEL_OTHER_BANK);

		$fw = new \FailWatch();

		\journal\OperationLib::validateAttachBankAccount($cCashflow, \journal\OperationLib::getGroupsForAttach([$eOperation['id']]));

		$this->assertTrue($fw->ok(), 'une écriture sur un autre compte bancaire est acceptée');

	}

	/** La contrepartie de chaque opération bancaire vaut son propre montant, pas le total du groupe. */
	public function testCounterpartsCarryTheirOwnAmount(): void {

		$eCashflow = $this->getCashflow($this->cashflowFirst);

		$cCashflow = \bank\CashflowLib::getForAllocateGroup($this->group($this->cashflowFirst, $this->cashflowSecond), $eCashflow);

		$eOperation = $this->createChargeOperation(round(self::AMOUNT_FIRST + self::AMOUNT_SECOND, 2));

		\bank\CashflowLib::attachOperations($cCashflow, [$eOperation['id']], new \thirdParty\ThirdParty());

		$cOperationBank = \journal\OperationLib::getByHash(\journal\OperationLib::getById($eOperation['id'])['hash'])
			->find(fn(\journal\Operation $e) => \account\AccountLabelLib::isFromClass($e['accountLabel'], \account\AccountSetting::BANK_ACCOUNT_CLASS));

		$this->assertEquals(2, $cOperationBank->count(), 'une contrepartie de banque par opération bancaire');
		$this->assertEquals(
			[self::AMOUNT_FIRST, self::AMOUNT_SECOND],
			array_map(fn($amount) => round((float)$amount, 2), array_values($cOperationBank->getColumn('amount'))),
			'chacune du montant de son opération bancaire'
		);

	}

	/**
	 * Sans tiers, le rattachement écrit quand même.
	 *
	 * Le rattachement venu du livre journal exige un tiers et pose donc toujours une valeur ; la saisie
	 * partie du relevé, elle, peut n'en désigner aucun, et la condition SQL se retrouvait sans valeur à
	 * comparer.
	 */
	public function testAttachWithoutThirdParty(): void {

		$eCashflow = $this->getCashflow($this->cashflowFirst);

		$cCashflow = \bank\CashflowLib::getForAllocateGroup($this->group($this->cashflowFirst, $this->cashflowSecond), $eCashflow);

		$eOperation = $this->createChargeOperation(round(self::AMOUNT_FIRST + self::AMOUNT_SECOND, 2));

		\bank\CashflowLib::attachOperations($cCashflow, [$eOperation['id']], new \thirdParty\ThirdParty());

		$eOperationAttached = \journal\OperationLib::getById($eOperation['id']);

		$this->assertTrue($eOperationAttached['thirdParty']->empty(), 'aucun tiers n\'a été inventé');
		$this->assertEquals('2026-07-15', $eOperationAttached['paymentDate'], 'la date de règlement est celle de la dernière opération bancaire du groupe');

	}

	/**
	 * Le groupe se solde aussi quand les écritures portent de la TVA : la contrepartie de banque se
	 * calcule sur le montant de l'opération bancaire, sans rien savoir de la ventilation en face.
	 */
	public function testGroupBalancesWithVatLines(): void {

		$eCashflow = $this->getCashflow($this->cashflowFirst);

		$cCashflow = \bank\CashflowLib::getForAllocateGroup($this->group($this->cashflowFirst, $this->cashflowSecond), $eCashflow);

		$total = round(self::AMOUNT_FIRST + self::AMOUNT_SECOND, 2);
		$amountExcludingVat = round($total / 1.2, 2);

		$eOperation = $this->createChargeOperation($amountExcludingVat, 20.00);
		$eOperationVat = $this->createVatOperation($eOperation, round($total - $amountExcludingVat, 2));

		$this->assertEquals(
			\bank\CashflowLib::getGroupAmount($cCashflow),
			\journal\OperationLib::getAmountLeftToAttach(\journal\OperationLib::getOperationsForAttach([$eOperation['id']])),
			'HT et TVA réunis couvrent le groupe'
		);

		\bank\CashflowLib::attachOperations($cCashflow, [$eOperation['id']], new \thirdParty\ThirdParty());

		$this->assertEquals(
			0.0,
			\journal\OperationLib::getAmountLeftToAttach(\journal\OperationLib::getOperationsForAttach([$eOperation['id']])),
			'le groupe est soldé'
		);

		$this->assertEquals(
			4,
			\journal\OperationLib::getByHash(\journal\OperationLib::getById($eOperationVat['id'])['hash'])->count(),
			'la charge, sa TVA et les deux contreparties de banque'
		);

	}

	/** La ligne de TVA du groupe, posée à la main : le test n'a pas à rejouer la saisie du formulaire. */
	private function createVatOperation(\journal\Operation $eOperation, float $vatAmount): \journal\Operation {

		return \journal\OperationLib::createFromValues([
			'financialYear' => $eOperation['financialYear']['id'],
			'date' => $eOperation['date'],
			'accountNumber' => \account\AccountSetting::VAT_BUY_CLASS_ACCOUNT,
			'accountLabel' => \account\AccountLabelLib::pad(\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT),
			'journalCode' => $eOperation['journalCode']['id'],
			'hash' => $eOperation['hash'],
			'description' => $eOperation['description'],
			'type' => \journal\Operation::DEBIT,
			'amount' => $vatAmount,
		]);

	}

}
?>
