<?php
namespace journal;

/**
 * Régression : rattacher la même écriture à plusieurs opérations bancaires successives.
 *
 * Cause du bug : chaque rattachement crée une contrepartie de banque (512) qui reprend le hash de
 * l'écriture d'origine. getOperationsForAttach() remontant tout le hash, le rattachement suivant
 * réembarquait les contreparties des rattachements précédents et les reliait en plus à la nouvelle
 * opération bancaire, d'où un groupe de 2 écritures, puis de 3, puis de 4.
 * Fix : getOperationsForAttach() écarte les lignes 512 déjà rattachées à une opération bancaire.
 *
 * Le décor bancaire pose le compte, l'import, les mouvements et le tiers du rattachement. Ce qui se
 * lit sans se poser est le décor comptable de la structure hôte, son exercice ouvert, son journal des
 * achats et deux comptes de son plan, que `requireAttachDecor()` déclare au premier geste. La liste
 * proposée au rattachement, qui lit l'index plein texte, est dans OperationAttachFulltext.
 *
 * Lancement : dev/test package=journal file=OperationAttach
 */
class OperationAttachTest extends \bank\BankFixtureTest {

	/** Deux montants distincts : plusieurs assertions vérifient ce qu'il reste après un seul rattachement. */
	private const AMOUNT_FIRST = 120.00;
	private const AMOUNT_SECOND = 80.00;

	/** Le compte de la charge qui se règle en plusieurs fois, et celui que porte chaque écriture posée. */
	private const ACCOUNT_CHARGE = '627';

	private int $cashflowFirst;
	private int $cashflowSecond;

	/** Mot présent dans le libellé des deux opérations bancaires, la recherche étant obligatoire. */
	private string $search;

	/**
	 * Les deux opérations bancaires du test, posées dans la transaction et non cherchées dans celles
	 * de la structure.
	 *
	 * Elles étaient prises parmi les sorties encore libres, dont le nombre baisse à chaque essai manuel
	 * dans le produit. Et leur libellé servait de terme de recherche : il fallait donc qu'il porte un
	 * mot indexable de plus de cinq lettres, ce que rien ne garantissait.
	 *
	 * Créées dans setUp() et non dans init() : la transaction du harnais commence dans setUp(), ce qui
	 * est posé avant resterait en base.
	 */
	public function setUp(): void {

		parent::setUp();

		$this->setAccountingType(\financialYear\FinancialYear::CASH);

		$this->search = 'attachement';

		$this->cashflowFirst = $this->createAttachableCashflow('Frais de test '.$this->search.' premier', self::AMOUNT_FIRST);
		$this->cashflowSecond = $this->createAttachableCashflow('Frais de test '.$this->search.' second', self::AMOUNT_SECOND);

	}

	/**
	 * La tenue de l'exercice du décor, pour la durée de la transaction : à l'engagement,
	 * `Operation::acceptCashflowLinkEdit()` refuse tout rattachement.
	 *
	 * Écrite au modèle et non par `build()` : `FinancialYearLib::getPropertiesUpdate()` ne construit la
	 * tenue qu'avec le régime et le mode, et plus du tout dès que l'exercice porte une écriture. Le test
	 * ne change que la tenue, le temps de sa transaction. L'élément mémorisé par `getFinancialYear()`
	 * suit, puisque les rattachements le lisent.
	 */
	private function setAccountingType(string $accountingType): void {

		$eFinancialYear = $this->getFinancialYear();

		\financialYear\FinancialYear::model()
			->whereId($eFinancialYear['id'])
			->update(['accountingType' => $accountingType]);

		$eFinancialYear['accountingType'] = $accountingType;

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/**
	 * Une sortie de banque en attente, sans écriture rattachée, sur le compte du décor : la
	 * contrepartie de banque que tire le rattachement lit la classe de ce compte.
	 */
	private function createAttachableCashflow(string $memo, float $amount): int {

		return $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, $memo)['id'];

	}

	/**
	 * Le tiers que chaque rattachement porte sur sa contrepartie de banque, posé par le test : le
	 * premier tiers de la structure hôte n'a aucun lien avec les écritures montées ici, et sa présence
	 * n'est pas une prémisse de ce que le fichier mesure.
	 */
	private function getAttachThirdParty(): \thirdParty\ThirdParty {

		return $this->once('attachThirdParty', function() {

			$eThirdParty = new \thirdParty\ThirdParty([
				'name' => 'Tiers du rattachement '.uniqid(),
			]);

			\thirdParty\ThirdPartyLib::create($eThirdParty);

			return \thirdParty\ThirdPartyLib::getById($eThirdParty['id']);

		});

	}

	/**
	 * Ce que le rattachement lit sans le poser : l'exercice ouvert qui porte les écritures, le journal
	 * des achats qu'elles citent, et les deux comptes du plan que la charge et sa contrepartie de
	 * banque prennent.
	 */
	private function requireAttachDecor(): bool {

		return (
			$this->requireAccount(\account\AccountSetting::BANK_ACCOUNT_CLASS) and
			$this->requireAccount(self::ACCOUNT_CHARGE) and
			$this->assertTrue($this->getJournalCode(-1.0)->notEmpty(), 'la structure '.static::STRUCTURE.' porte le journal des achats')
		);

	}

	/**
	 * Une écriture de charge d'un seul poste, sans contrepartie : c'est le cas qui se règle en
	 * plusieurs opérations bancaires (commissions bancaires du mois, par exemple).
	 *
	 * Elle est datée du jour comme les mouvements du décor, et non d'une date fixe : le rattachement
	 * n'apparie que ce que porte le même exercice.
	 */
	private function createChargeOperation(float $amount): Operation {

		return OperationLib::createFromValues([
			'financialYear' => $this->getFinancialYear()['id'],
			'date' => \Clock::date(),
			'accountNumber' => self::ACCOUNT_CHARGE,
			'accountLabel' => \account\AccountLabelLib::pad(self::ACCOUNT_CHARGE),
			'journalCode' => $this->getJournalCode(-$amount)['id'],
			'hash' => OperationLib::generateHash(JournalSetting::HASH_LETTER_WRITE),
			'description' => 'Commissions bancaires du mois (test)',
			'type' => Operation::DEBIT,
			'amount' => $amount,
		]);

	}

	/** Le hash courant d'une écriture : il change au premier rattachement, on ne peut pas le mémoriser. */
	private function hashOf(int $operationId): string {

		return OperationLib::getById($operationId)['hash'];

	}

	private function countAttachedOperations(int $cashflowId): int {

		return OperationCashflow::model()
			->whereCashflow($cashflowId)
			->count();

	}

	/** Le second rattachement ne doit pas embarquer la contrepartie de banque du premier. */
	public function testSecondAttachIgnoresPreviousBankCounterpart(): void {

		if($this->requireAttachDecor() === FALSE) {
			return;
		}

		$eCashflowFirst = \bank\CashflowLib::getById($this->cashflowFirst);
		$eCashflowSecond = \bank\CashflowLib::getById($this->cashflowSecond);

		$this->assertTrue($eCashflowFirst->notEmpty(), 'opération bancaire #'.$this->cashflowFirst.' existe');
		$this->assertTrue($eCashflowSecond->notEmpty(), 'opération bancaire #'.$this->cashflowSecond.' existe');

		\bank\CashflowLib::getImportData($eCashflowFirst);
		\bank\CashflowLib::getImportData($eCashflowSecond);

		$amount = round(abs($eCashflowFirst['amount']) + abs($eCashflowSecond['amount']), 2);
		$eOperation = $this->createChargeOperation($amount);

		$eThirdParty = $this->getAttachThirdParty();

		// Premier rattachement : l'écriture seule.
		$cOperationFirst = OperationLib::getOperationsForAttach([$eOperation['id']]);
		$this->assertEquals(1, $cOperationFirst->count(), 'premier rattachement : la seule écriture d\'origine');

		\bank\CashflowLib::attach($eCashflowFirst, $cOperationFirst, $eThirdParty);

		$this->assertEquals(2, $this->countAttachedOperations($this->cashflowFirst), 'première opération bancaire : écriture + sa contrepartie de banque');

		// Second rattachement : la contrepartie née du premier ne doit plus remonter.
		$cOperationSecond = OperationLib::getOperationsForAttach([$eOperation['id']]);
		$this->assertEquals(1, $cOperationSecond->count(), 'second rattachement : toujours la seule écriture d\'origine');
		$this->assertEquals([$eOperation['id']], array_values($cOperationSecond->getIds()), 'second rattachement : c\'est bien l\'écriture d\'origine');

		\bank\CashflowLib::attach($eCashflowSecond, $cOperationSecond, $eThirdParty);

		$this->assertEquals(2, $this->countAttachedOperations($this->cashflowSecond), 'seconde opération bancaire : écriture + sa contrepartie de banque, pas celle de la première');
		$this->assertEquals(2, $this->countAttachedOperations($this->cashflowFirst), 'première opération bancaire : inchangée');

	}

	/** Le groupe se solde une fois toutes les opérations bancaires rattachées. */
	public function testHashIsBalancedOnceEveryCashflowAttached(): void {

		if($this->requireAttachDecor() === FALSE) {
			return;
		}

		$eCashflowFirst = \bank\CashflowLib::getById($this->cashflowFirst);
		$eCashflowSecond = \bank\CashflowLib::getById($this->cashflowSecond);

		\bank\CashflowLib::getImportData($eCashflowFirst);
		\bank\CashflowLib::getImportData($eCashflowSecond);

		$amount = round(abs($eCashflowFirst['amount']) + abs($eCashflowSecond['amount']), 2);
		$eOperation = $this->createChargeOperation($amount);

		$eThirdParty = $this->getAttachThirdParty();

		$cOperation = OperationLib::getOperationsForAttach([$eOperation['id']]);
		$this->assertEquals(round(-1 * $amount, 2), OperationLib::getAmountLeftToAttach($cOperation), 'avant tout rattachement : tout reste à rattacher');

		\bank\CashflowLib::attach($eCashflowFirst, $cOperation, $eThirdParty);

		$cOperation = OperationLib::getOperationsForAttach([$eOperation['id']]);
		$this->assertEquals(round($eCashflowSecond['amount'], 2), OperationLib::getAmountLeftToAttach($cOperation), 'après le premier rattachement : reste le montant de la seconde opération bancaire');

		\bank\CashflowLib::attach($eCashflowSecond, $cOperation, $eThirdParty);

		$cOperation = OperationLib::getOperationsForAttach([$eOperation['id']]);
		$this->assertEquals(0.0, OperationLib::getAmountLeftToAttach($cOperation), 'après le second rattachement : le groupe est soldé');

		$cOperationHash = OperationLib::getByHash($this->hashOf($eOperation['id']));
		$this->assertEquals(3, $cOperationHash->count(), 'le groupe porte la charge et les deux contreparties de banque');

	}

	/** Rien n'est proposé tant que l'utilisateur n'a pas cherché. */
	public function testNothingIsProposedWithoutSearch(): void {

		$eFinancialYear = $this->getFinancialYear();

		$this->assertTrue(\bank\CashflowLib::getForAttachQuery('', $eFinancialYear)->empty(), 'sans mots-clés, aucune opération bancaire n\'est proposée');
		$this->assertTrue(\bank\CashflowLib::getForAttachQuery('   ', $eFinancialYear)->empty(), 'des espaces ne valent pas une recherche');

		$cCashflow = \bank\CashflowLib::getForAttachQuery('', $eFinancialYear, [$this->cashflowFirst]);
		$this->assertTrue($cCashflow->offsetExists($this->cashflowFirst), 'une opération bancaire cochée reste proposée sans recherche');

	}

	/** Le groupe prend la lettre de rattachement, et la garde sur les rattachements suivants. */
	public function testHashCarriesAttachLetter(): void {

		if($this->requireAttachDecor() === FALSE) {
			return;
		}

		$eCashflowFirst = \bank\CashflowLib::getById($this->cashflowFirst);
		$eCashflowSecond = \bank\CashflowLib::getById($this->cashflowSecond);

		\bank\CashflowLib::getImportData($eCashflowFirst);
		\bank\CashflowLib::getImportData($eCashflowSecond);

		$amount = round(abs($eCashflowFirst['amount']) + abs($eCashflowSecond['amount']), 2);
		$eOperation = $this->createChargeOperation($amount);

		$this->assertTrue(str_ends_with($eOperation['hash'], JournalSetting::HASH_LETTER_WRITE), 'à la saisie, le groupe porte la lettre de saisie directe');

		$eThirdParty = $this->getAttachThirdParty();

		\bank\CashflowLib::attach($eCashflowFirst, OperationLib::getOperationsForAttach([$eOperation['id']]), $eThirdParty);

		$hashAttach = OperationLib::getById($eOperation['id'])['hash'];
		$this->assertTrue(str_ends_with($hashAttach, JournalSetting::HASH_LETTER_ATTACH), 'après rattachement, le groupe porte la lettre de rattachement');
		$this->assertEquals(20, mb_strlen($hashAttach), 'le hash garde sa longueur');
		$this->assertEquals(2, OperationLib::getByHash($hashAttach)->count(), 'tout le groupe a suivi le nouveau hash');
		$this->assertEquals(2, OperationCashflow::model()->whereHash($hashAttach)->count(), 'les liens aux opérations bancaires ont suivi');

		// Le second rattachement ne doit pas renommer une nouvelle fois : le groupe éclaterait.
		\bank\CashflowLib::attach($eCashflowSecond, OperationLib::getOperationsForAttach([$eOperation['id']]), $eThirdParty);

		$this->assertEquals($hashAttach, OperationLib::getById($eOperation['id'])['hash'], 'le second rattachement conserve le hash');
		$this->assertEquals(3, OperationLib::getByHash($hashAttach)->count(), 'le groupe reste d\'un seul tenant');

	}

	/**
	 * Un groupe reste modifiable après un rattachement, et cesse de l'être au second.
	 *
	 * Le rattachement interdisait toute modification, et le motif écrit était le mécanisme lui-même :
	 * modifier détruisait le groupe pour le recréer, ce qui n'aurait laissé ni les contreparties de
	 * banque ni les rattachements. Depuis que les écritures survivent, ce motif est caduc, mesuré le
	 * 2026-08-23 : 42 des 45 groupes rattachés du parc ne le sont qu'à une seule opération bancaire, et
	 * sont structurellement indiscernables d'une allocation ordinaire.
	 *
	 * Ce qui reste vrai vaut pour les groupes réglés par plusieurs opérations bancaires : chacune y a
	 * posé sa contrepartie, le formulaire n'en ouvre qu'une, et les autres seraient recalculées depuis
	 * le mauvais relevé.
	 */
	public function testGroupSharedBetweenCashflowsIsNotUpdatable(): void {

		if($this->requireAttachDecor() === FALSE) {
			return;
		}

		$eCashflowFirst = \bank\CashflowLib::getById($this->cashflowFirst);
		$eCashflowSecond = \bank\CashflowLib::getById($this->cashflowSecond);
		\bank\CashflowLib::getImportData($eCashflowFirst);
		\bank\CashflowLib::getImportData($eCashflowSecond);

		// Un montant supérieur au premier relevé : le groupe reste non soldé, donc rattachable une
		// seconde fois. C'est ce second rattachement qui le rend non modifiable.
		$eOperation = $this->createChargeOperation(round(abs($eCashflowFirst['amount']) + abs($eCashflowSecond['amount']), 2));

		$this->assertTrue(OperationLib::getById($eOperation['id'])->acceptUpdate(), 'une écriture saisie est modifiable');

		$eThirdParty = $this->getAttachThirdParty();

		\bank\CashflowLib::attach($eCashflowFirst, OperationLib::getOperationsForAttach([$eOperation['id']]), $eThirdParty);

		foreach(OperationLib::getByHash($this->hashOf($eOperation['id'])) as $eOperationAttached) {
			$this->assertTrue($eOperationAttached->acceptUpdate(), 'écriture #'.$eOperationAttached['id'].' : un seul rattachement ne l\'interdit plus');
		}

		\bank\CashflowLib::attach($eCashflowSecond, OperationLib::getOperationsForAttach([$eOperation['id']]), $eThirdParty);

		foreach(OperationLib::getByHash($this->hashOf($eOperation['id'])) as $eOperationShared) {
			$this->assertFalse($eOperationShared->acceptUpdate(), 'écriture #'.$eOperationShared['id'].' : deux opérations bancaires, plus modifiable');
		}

		// Le serveur refuse aussi, l'interface n'étant pas la seule barrière.
		$fw = new \FailWatch();
		$cOperationUpdated = OperationLib::prepareOperations($this->eStructure, ['hash' => $this->hashOf($eOperation['id'])], 'update');
		$this->assertTrue($fw->ko(), 'prepareOperations refuse de modifier un groupe partagé');
		$this->assertTrue($cOperationUpdated->empty(), 'aucune écriture n\'est reconstruite');
		unset($fw); // Le destructeur du watcher purge l'échec attendu, il ne doit pas polluer la suite.

	}

	/** Une dissociation complète rend le groupe à la saisie directe. */
	public function testHashReturnsToWriteLetterOnFullUnlink(): void {

		if($this->requireAttachDecor() === FALSE) {
			return;
		}

		$eCashflowFirst = \bank\CashflowLib::getById($this->cashflowFirst);
		\bank\CashflowLib::getImportData($eCashflowFirst);

		$eOperation = $this->createChargeOperation(round(abs($eCashflowFirst['amount']), 2));

		\bank\CashflowLib::attach($eCashflowFirst, OperationLib::getOperationsForAttach([$eOperation['id']]), $this->getAttachThirdParty());

		$eCashflowFirst = \bank\CashflowLib::getById($this->cashflowFirst);
		OperationLib::unlinkCashflow($eCashflowFirst, 'dissociate');

		$hash = OperationLib::getById($eOperation['id'])['hash'];
		$this->assertTrue(str_ends_with($hash, JournalSetting::HASH_LETTER_WRITE), 'dissocié, le groupe redevient une saisie directe');

	}

	/** L'écriture reste rattachable tant que son groupe n'est pas soldé. */
	public function testOperationStaysAttachableUntilBalanced(): void {

		if($this->requireAttachDecor() === FALSE) {
			return;
		}

		$eCashflowFirst = \bank\CashflowLib::getById($this->cashflowFirst);
		$eCashflowSecond = \bank\CashflowLib::getById($this->cashflowSecond);

		\bank\CashflowLib::getImportData($eCashflowFirst);
		\bank\CashflowLib::getImportData($eCashflowSecond);

		$amount = round(abs($eCashflowFirst['amount']) + abs($eCashflowSecond['amount']), 2);
		$eOperation = $this->createChargeOperation($amount);
		$eThirdParty = $this->getAttachThirdParty();

		$this->assertTrue(OperationLib::getByHash($this->hashOf($eOperation['id']))->first()->acceptAttachCashflow(), 'une écriture jamais rattachée est rattachable');

		\bank\CashflowLib::attach($eCashflowFirst, OperationLib::getOperationsForAttach([$eOperation['id']]), $eThirdParty);

		// Le premier rattachement ne couvre qu'une partie : il doit rester possible d'en ajouter.
		$eOperationReloaded = OperationLib::getByHash($this->hashOf($eOperation['id']))[$eOperation['id']];
		$this->assertTrue($eOperationReloaded->acceptAttachCashflow(), 'une écriture partiellement rattachée reste rattachable');

		\bank\CashflowLib::attach($eCashflowSecond, OperationLib::getOperationsForAttach([$eOperation['id']]), $eThirdParty);

		$eOperationReloaded = OperationLib::getByHash($this->hashOf($eOperation['id']))[$eOperation['id']];
		$this->assertEquals(0.0, $eOperationReloaded->hashBalance(), 'le groupe est soldé');
		$this->assertFalse($eOperationReloaded->acceptAttachCashflow(), 'une écriture soldée n\'est plus rattachable');

	}

	/**
	 * Détacher une opération bancaire d'un groupe partagé emporte le groupe entier.
	 *
	 * Le groupe est indivisible : n'en retirer que la contrepartie de banque de l'opération qu'on
	 * détache laisserait la charge face aux seules contreparties restantes, donc un groupe
	 * déséquilibré du montant retiré. Toutes les opérations bancaires du groupe repassent en attente.
	 */
	public function testUnlinkOnSharedGroupTakesWholeGroup(): void {

		if($this->requireAttachDecor() === FALSE) {
			return;
		}

		$eCashflowFirst = \bank\CashflowLib::getById($this->cashflowFirst);
		$eCashflowSecond = \bank\CashflowLib::getById($this->cashflowSecond);

		\bank\CashflowLib::getImportData($eCashflowFirst);
		\bank\CashflowLib::getImportData($eCashflowSecond);

		$amount = round(abs($eCashflowFirst['amount']) + abs($eCashflowSecond['amount']), 2);
		$eOperation = $this->createChargeOperation($amount);

		$eThirdParty = $this->getAttachThirdParty();

		\bank\CashflowLib::attach($eCashflowFirst, OperationLib::getOperationsForAttach([$eOperation['id']]), $eThirdParty);
		\bank\CashflowLib::attach($eCashflowSecond, OperationLib::getOperationsForAttach([$eOperation['id']]), $eThirdParty);

		$hash = $this->hashOf($eOperation['id']);

		// L'écran de confirmation annonce le groupe entier, et l'autre opération bancaire qu'il emporte.
		$eCashflowSecond = \bank\CashflowLib::getById($this->cashflowSecond);

		$cCashflowOther = OperationLib::getCashflowsForUnlink($eCashflowSecond);
		$this->assertEquals(1, $cCashflowOther->count(), 'une autre opération bancaire sera détachée');
		$this->assertTrue($cCashflowOther->offsetExists($this->cashflowFirst), 'c\'est la première opération bancaire');

		// La charge et les deux contreparties de banque, celle de chaque opération bancaire.
		$this->assertEquals(3, OperationLib::getOperationsForUnlink($eCashflowSecond)->count(), 'tout le groupe disparaîtra');

		OperationLib::unlinkCashflow($eCashflowSecond, 'delete');

		$this->assertTrue(OperationLib::getByHash($hash)->empty(), 'le groupe entier est supprimé');

		$this->assertEquals(0, $this->countAttachedOperations($this->cashflowFirst), 'la première opération bancaire est détachée');
		$this->assertEquals(0, $this->countAttachedOperations($this->cashflowSecond), 'la seconde opération bancaire est détachée');

		$this->assertEquals(\bank\Cashflow::WAITING, \bank\CashflowLib::getById($this->cashflowFirst)['status'], 'la première opération bancaire repasse en attente');
		$this->assertEquals(\bank\Cashflow::WAITING, \bank\CashflowLib::getById($this->cashflowSecond)['status'], 'la seconde opération bancaire repasse en attente');

	}

	/**
	 * Dissocier un groupe partagé le rend à la saisie directe, et rend toutes ses opérations bancaires.
	 *
	 * Pendant de testUnlinkOnSharedGroupTakesWholeGroup() pour l'autre action : la dissociation retire
	 * les contreparties de banque, celles des autres opérations bancaires comprises, et ce qui reste
	 * repart sous un hash de saisie. N'en retirer qu'une laisserait là aussi un groupe déséquilibré.
	 */
	public function testDissociateOnSharedGroupTakesWholeGroup(): void {

		if($this->requireAttachDecor() === FALSE) {
			return;
		}

		$eCashflowFirst = \bank\CashflowLib::getById($this->cashflowFirst);
		$eCashflowSecond = \bank\CashflowLib::getById($this->cashflowSecond);

		\bank\CashflowLib::getImportData($eCashflowFirst);
		\bank\CashflowLib::getImportData($eCashflowSecond);

		$amount = round(abs($eCashflowFirst['amount']) + abs($eCashflowSecond['amount']), 2);
		$eOperation = $this->createChargeOperation($amount);

		$eThirdParty = $this->getAttachThirdParty();

		\bank\CashflowLib::attach($eCashflowFirst, OperationLib::getOperationsForAttach([$eOperation['id']]), $eThirdParty);
		\bank\CashflowLib::attach($eCashflowSecond, OperationLib::getOperationsForAttach([$eOperation['id']]), $eThirdParty);

		OperationLib::unlinkCashflow(\bank\CashflowLib::getById($this->cashflowSecond), 'dissociate');

		$hash = OperationLib::getById($eOperation['id'])['hash'];
		$this->assertTrue(str_ends_with($hash, JournalSetting::HASH_LETTER_WRITE), 'dissocié, le groupe redevient une saisie directe');

		// La charge seule : les deux contreparties de banque sont parties avec la dissociation.
		//
		// Le compte de banque du décor est ouvert sur la classe 512 et non sur le 5121 par défaut du
		// plan, ce qui est le cas de la majorité des comptes : la dissociation cherchait ses
		// contreparties en `LIKE '5121%'` et laissait les leurs dans le groupe.
		$cOperationHash = OperationLib::getByHash($hash);
		$this->assertEquals(1, $cOperationHash->count(), 'seule la charge subsiste');
		$this->assertEquals($amount, $cOperationHash->first()['amount'], 'la charge est intacte');

		$this->assertEquals(0, $this->countAttachedOperations($this->cashflowFirst), 'la première opération bancaire est détachée');
		$this->assertEquals(0, $this->countAttachedOperations($this->cashflowSecond), 'la seconde opération bancaire est détachée');

		$this->assertEquals(\bank\Cashflow::WAITING, \bank\CashflowLib::getById($this->cashflowFirst)['status'], 'la première opération bancaire repasse en attente');
		$this->assertEquals(\bank\Cashflow::WAITING, \bank\CashflowLib::getById($this->cashflowSecond)['status'], 'la seconde opération bancaire repasse en attente');

	}

	/** Sur un groupe non partagé, le détachement supprime tout le groupe, comme avant. */
	public function testUnlinkOnSingleCashflowDeletesWholeGroup(): void {

		if($this->requireAttachDecor() === FALSE) {
			return;
		}

		$eCashflowFirst = \bank\CashflowLib::getById($this->cashflowFirst);
		\bank\CashflowLib::getImportData($eCashflowFirst);

		$eOperation = $this->createChargeOperation(round(abs($eCashflowFirst['amount']), 2));

		\bank\CashflowLib::attach($eCashflowFirst, OperationLib::getOperationsForAttach([$eOperation['id']]), $this->getAttachThirdParty());

		$hash = $this->hashOf($eOperation['id']);
		$eCashflowFirst = \bank\CashflowLib::getById($this->cashflowFirst);

		$this->assertTrue(OperationLib::getCashflowsForUnlink($eCashflowFirst)->empty(), 'le groupe n\'est rattaché qu\'à une opération bancaire');
		$this->assertEquals(2, OperationLib::getOperationsForUnlink($eCashflowFirst)->count(), 'tout le groupe disparaîtra');

		OperationLib::unlinkCashflow($eCashflowFirst, 'delete');

		$this->assertTrue(OperationLib::getByHash($hash)->empty(), 'le groupe entier est supprimé');
		$this->assertEquals(0, $this->countAttachedOperations($this->cashflowFirst), 'l\'opération bancaire est détachée');

	}

	/** Une opération bancaire cochée reste dans la liste même si la recherche ne la ramène plus. */
	public function testSelectedCashflowSurvivesSearch(): void {

		$eFinancialYear = $this->getFinancialYear();

		$cCashflow = \bank\CashflowLib::getForAttachQuery('zzzzintrouvable', $eFinancialYear, [$this->cashflowFirst]);

		$this->assertTrue($cCashflow->offsetExists($this->cashflowFirst), 'l\'opération bancaire cochée survit à la recherche');

	}

}
?>
