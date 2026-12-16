<?php
namespace account;

/**
 * Le déplacement des écritures, des lignes de cahier et des produits d'un compte parent vers son sous-compte de
 * l'activité annexe, et son annulation (`AncillaryMoveLib`, bout 1 du chantier multi-activités).
 *
 * Ce que le fichier tient :
 * - le déplacement complet, puis l'annulation qui remet tout, dans les quatre régimes (`eachRegime()`) : rien n'y
 *   dépend du régime ni de la TVA, et c'est ce que la boucle prouve plutôt que de le supposer ;
 * - les quatre refus d'une écriture (validée, de clôture, liée à une immobilisation, lettrée), qui restent sur le
 *   compte parent même quand un POST les nomme ;
 * - la ligne de cahier non importée, qui suit son seul numéro ; la ligne importée et ses écritures, qui partent et
 *   reviennent ensemble ou restent ensemble (remarque 5 de l'architecte) ;
 * - le produit que la ventilation des ventes refuse, au déplacement comme à l'annulation, qui reste sans rien empêcher ;
 * - le produit que l'annulation ne pourrait pas remettre, qui ne part pas ;
 * - au livre des recettes, le produit qui ne part pas, sans être annoncé, ni ne revient, annoncé alors comme restant,
 *   la règle du produit refusant d'y changer un compte que rien ne lit ;
 * - le déplacement vide, refusé ;
 * - l'annulation partielle, chaque raison d'écart provoquée, la seconde annulation, l'absence de droit et la porte
 *   fermée.
 *
 * Le décor est la structure F1, dans la bêta de la porte en dev. Le compte parent et le sous-compte sont créés par
 * le test, sous un numéro propre à chaque passage de la boucle : les passages partagent la transaction de la méthode,
 * et un compte parent commun verrait les écritures laissées par le passage précédent.
 *
 * Les écritures, lignes de cahier et produits posés ici le sont sans `build()` quand l'état voulu est un état
 * qu'aucun formulaire ne produit (une ligne importée, une écriture validée, lettrée ou de clôture) : c'est l'état
 * que le déplacement rencontre en production, et pas un chemin d'écriture du produit que le test éprouverait.
 *
 * Lancement : dev/test package=account file=AncillaryMove
 */
class AncillaryMoveTest extends \cash\RegisterFixtureTest {

	private array $accountingSaved = [];

	protected function getMethod(): \payment\Method {
		return $this->once('method', fn() => $this->createMethod());
	}

	private function getRegister(): \cash\Register {
		return $this->once('register', fn() => $this->createRegisterOpen(hasAccounts: TRUE));
	}

	public function setUp(): void {

		parent::setUp();

		$eConfiguration = \structure\Structure::getConnected()->conf(Configuration::class);

		$this->accountingSaved = $eConfiguration->extracts(['hasAncillaryActivity']);
		$eConfiguration['hasAncillaryActivity'] = TRUE;

		$this->setAdminOnline();

	}

	public function tearDown(): void {

		$eConfiguration = \structure\Structure::getConnected()->conf(Configuration::class);

		foreach($this->accountingSaved as $property => $value) {
			$eConfiguration[$property] = $value;
		}

		\user\ConnectionLib::setOnline(new \user\User());

		parent::tearDown();

	}

	/**
	 * Au livre des recettes, aucun produit n'est proposé ni déplacé : la règle du produit refuse d'y changer un compte
	 * qu'aucun code ne lit (`Product::acceptUpdateAccounting()`), et le déplacement laisse le produit où il est sans
	 * l'annoncer. Les écritures et la ligne de cahier partent et reviennent comme dans les autres régimes.
	 */
	public function testMoveThenCancelInEveryRegime(): void {

		// Le régime se lit au jour du déplacement, qui doit tomber dans l'exercice 2026 que la boucle règle
		$this->setClock('2026-08-07 12:00:00');

		$passage = 0;

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use(&$passage) {

			$passage++;
			$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');
			$isCashReceipts = ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS);

			$this->setRegime($accountingMode, $hasVat);

			[$eAccountParent, $eAccount] = $this->createAccounts('709'.(4 + $passage));
			$parent = $eAccountParent['class'];
			$class = $eAccount['class'];

			$eOperationFree = $this->createOperation($parent, 100.0, \journal\Operation::CREDIT);
			$eOperationRefund = $this->createOperation($parent, 20.0, \journal\Operation::DEBIT);
			$eCash = $this->createCash($parent, 30.0);
			$eProduct = $this->createProduct(pro: $parent, private: $parent);

			$movable = AncillaryMoveLib::getMovable($eAccount);

			$this->assertTrue($movable['eAccountParent']->is($eAccountParent), $label.' : le parent du sous-compte est trouvé');
			$this->assertEquals([$eOperationFree['id'], $eOperationRefund['id']], $movable['cOperation']->getIds(), $label.' : les deux écritures du parent sont proposées');
			$this->assertEquals(80.0, AncillaryMoveLib::sumOperations($movable['cOperation'], $class), $label.' : le solde se lit au crédit pour un produit');
			$this->assertEquals($isCashReceipts ? [] : [$eProduct['id']], $movable['cProduct']->getIds(), $label.' : le produit n\'est proposé qu\'au réel');

			// Au livre des recettes, le POST qui nomme le produit ne le fait pas partir
			$eAncillaryMove = AncillaryMoveLib::move($eAccount, $movable['cOperation']->getIds(), [$eCash['id']], [$eProduct['id']]);

			$this->assertEquals($class, $this->readOperation($eOperationFree)['accountNumber'], $label.' : l\'écriture part');
			$this->assertEquals(AccountLabelLib::pad($class), $this->readOperation($eOperationFree)['accountLabel'], $label.' : avec son libellé de compte');
			$this->assertEquals($class, $this->readOperation($eOperationRefund)['accountNumber'], $label.' : la seconde aussi');
			$this->assertEquals($class, $this->readCash($eCash)['accountNumber'], $label.' : la ligne de cahier non importée suit son numéro');

			$productClass = $isCashReceipts ? $parent : $class;

			$this->assertEquals([$productClass, $productClass], [$this->readProduct($eProduct)['proAccountNumber'], $this->readProduct($eProduct)['privateAccountNumber']], $label.' : le produit, en pro et en particulier');

			$eOperationRead = $this->readOperation($eOperationFree);

			$this->assertEquals([100.0, '2026-08-07', \journal\Operation::CREDIT], [$eOperationRead['amount'], $eOperationRead['date'], $eOperationRead['type']], $label.' : montant, date et sens ne changent pas');

			$eAncillaryMoveRead = $this->readMove($eAncillaryMove);

			$this->assertEquals(AncillaryMove::DONE, $eAncillaryMoveRead['status'], $label.' : la trace est posée');
			$this->assertEquals($parent, $eAncillaryMoveRead['parentClass'], $label.' : avec le compte d\'origine');
			$this->assertEquals($isCashReceipts ? [] : [$eProduct['id']], array_keys($eAncillaryMoveRead['products']), $label.' : et les produits partis');

			$this->assertTrue($eAncillaryMoveRead->acceptCancel(), $label.' : et s\'annule');

			$cancellable = AncillaryMoveLib::getCancellable($eAncillaryMoveRead);

			$this->assertEquals([0, 0], [$cancellable['nProductStaying'], $cancellable['nProductCashReceipts']], $label.' : aucun produit n\'est annoncé comme restant');

			AncillaryMoveLib::cancel($eAncillaryMoveRead);

			$this->assertEquals($parent, $this->readOperation($eOperationFree)['accountNumber'], $label.' : l\'annulation remet l\'écriture');
			$this->assertEquals(AccountLabelLib::pad($parent), $this->readOperation($eOperationFree)['accountLabel'], $label.' : et son libellé');
			$this->assertEquals($parent, $this->readOperation($eOperationRefund)['accountNumber'], $label.' : et la seconde');
			$this->assertEquals($parent, $this->readCash($eCash)['accountNumber'], $label.' : la ligne de cahier');
			$this->assertEquals([$parent, $parent], [$this->readProduct($eProduct)['proAccountNumber'], $this->readProduct($eProduct)['privateAccountNumber']], $label.' : et le produit');

			$eAncillaryMoveRead = $this->readMove($eAncillaryMove);

			$this->assertEquals(AncillaryMove::CANCELLED, $eAncillaryMoveRead['status'], $label.' : la trace est annulée');
			$this->assertFalse($eAncillaryMoveRead->acceptCancel(), $label.' : et ne s\'annule pas deux fois');

		});

		$this->assertEquals(4, $passage, 'les quatre régimes ont été joués');

	}

	/**
	 * Un déplacement fait au réel, annulé un jour où la structure tient le livre des recettes : le produit reste sur
	 * le sous-compte, que sa règle refuse de quitter, sans faire échouer l'annulation des écritures. Il est annoncé
	 * à part des produits changés : si la structure repasse au réel, il vendra sur le sous-compte de l'annexe.
	 */
	public function testCancelInCashReceiptsLeavesProducts(): void {

		$this->setClock('2026-08-07 12:00:00');
		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING, TRUE);

		[$eAccountParent, $eAccount] = $this->createAccounts('7092');
		$parent = $eAccountParent['class'];
		$class = $eAccount['class'];

		$eOperation = $this->createOperation($parent, 9.0, \journal\Operation::CREDIT);
		$eProduct = $this->createProduct(pro: $parent, private: NULL);

		$eAncillaryMove = AncillaryMoveLib::move($eAccount, [$eOperation['id']], [], [$eProduct['id']]);

		$this->assertEquals($class, $this->readProduct($eProduct)['proAccountNumber'], 'le décor : le produit est parti au réel');

		$this->setRegime(\financialYear\FinancialYear::CASH_RECEIPTS, TRUE);

		$cancellable = AncillaryMoveLib::getCancellable($this->readMove($eAncillaryMove));

		$this->assertTrue($cancellable['cProduct']->empty(), 'le produit n\'est pas remis');
		$this->assertEquals([1, 0], [$cancellable['nProductCashReceipts'], $cancellable['nProductStaying']], 'il est annoncé comme resté au livre des recettes, pas comme changé');
		$this->assertEquals([0, 0], [$cancellable['gaps'][AncillaryMoveLib::GAP_REFUSED], $cancellable['gaps'][AncillaryMoveLib::GAP_DELETED]], 'sans être compté refusé ni supprimé');

		AncillaryMoveLib::cancel($this->readMove($eAncillaryMove));

		$this->assertEquals($parent, $this->readOperation($eOperation)['accountNumber'], 'l\'écriture revient');
		$this->assertEquals($class, $this->readProduct($eProduct)['proAccountNumber'], 'le produit reste sur le sous-compte');
		$this->assertEquals(AncillaryMove::CANCELLED, $this->readMove($eAncillaryMove)['status'], 'la trace est annulée');

	}

	/** Les quatre refus restent sur le compte parent, même nommés par le POST, et une écriture décochée aussi. */
	public function testLockedOperationsStayOnTheParent(): void {

		[$eAccountParent, $eAccount] = $this->createAccounts('7099');
		$parent = $eAccountParent['class'];

		$eOperationFree = $this->createOperation($parent, 10.0, \journal\Operation::CREDIT);
		$eOperationUnchecked = $this->createOperation($parent, 11.0, \journal\Operation::CREDIT);

		$eOperationValidated = $this->createOperation($parent, 12.0, \journal\Operation::CREDIT);
		$this->decorOperation($eOperationValidated, ['number' => 1234]);

		$eOperationLettered = $this->createOperation($parent, 13.0, \journal\Operation::CREDIT);
		$this->decorOperation($eOperationLettered, ['lettering' => 'AA']);

		$eOperationClosing = $this->createOperation($parent, 14.0, \journal\Operation::CREDIT, \journal\JournalSetting::HASH_LETTER_ACCRUAL);

		$eOperationAsset = $this->createOperation($parent, 15.0, \journal\Operation::CREDIT);

		// Décor : un lien d'immobilisation, sans la fiche, dont le déplacement ne lit que l'existence
		$eOperationAssetLink = new \journal\OperationAsset([
			'operation' => $eOperationAsset,
			'asset' => new \asset\Asset(['id' => PHP_INT_MAX >> 33]),
			'amount' => 15.0,
			'mode' => \journal\OperationAsset::MATCH,
		]);
		\journal\OperationAsset::model()->insert($eOperationAssetLink);

		$movable = AncillaryMoveLib::getMovable($eAccount);

		$refusals = $movable['cOperation']->makeArray(fn($eOperation) => $eOperation['refusal'], preserveKeys: TRUE);

		$this->assertEquals([
			$eOperationFree['id'] => NULL,
			$eOperationUnchecked['id'] => NULL,
			$eOperationValidated['id'] => 'validated',
			$eOperationLettered['id'] => 'lettered',
			$eOperationClosing['id'] => 'closing',
			$eOperationAsset['id'] => 'asset',
		], $refusals, 'chaque écriture porte sa raison de rester');
		$this->assertEquals(NULL, $movable['refusal'], 'quatre raisons différentes ne se disent pas en une seule');

		$this->assertEquals(10.0 + 11.0, AncillaryMoveLib::sumOperations($movable['cOperationMovable'], $eAccount['class']), 'le total ne compte que ce qui peut partir');

		$eAncillaryMove = AncillaryMoveLib::move($eAccount, [
			$eOperationFree['id'],
			$eOperationValidated['id'],
			$eOperationLettered['id'],
			$eOperationClosing['id'],
			$eOperationAsset['id'],
		], [], []);

		$this->assertEquals($eAccount['class'], $this->readOperation($eOperationFree)['accountNumber'], 'l\'écriture libre part');

		foreach([$eOperationUnchecked, $eOperationValidated, $eOperationLettered, $eOperationClosing, $eOperationAsset] as $eOperation) {
			$this->assertEquals($parent, $this->readOperation($eOperation)['accountNumber'], 'l\'écriture de '.$eOperation['amount'].' € reste sur le parent');
		}

		$this->assertEquals([$eOperationFree['id']], $this->readMove($eAncillaryMove)['operations'], 'la trace ne garde que ce qui est parti');

	}

	/**
	 * S4 de la reprise du 06/10 : quand toutes les écritures retenues le sont pour la même raison, la pesée la dit
	 * une fois et le tableau ne la répète pas. Chaque écriture porte aussi ce qu'elle impute au compte, que la pesée
	 * resomme quand la sélection change.
	 */
	public function testASharedRefusalIsSaidOnce(): void {

		[$eAccountParent, $eAccount] = $this->createAccounts('7098');
		$parent = $eAccountParent['class'];

		$eOperationCredit = $this->createOperation($parent, 20.0, \journal\Operation::CREDIT);
		$eOperationDebit = $this->createOperation($parent, 5.0, \journal\Operation::DEBIT);

		foreach([21, 22] as $number) {
			$eOperationValidated = $this->createOperation($parent, 1.0, \journal\Operation::CREDIT);
			$this->decorOperation($eOperationValidated, ['number' => $number]);
		}

		$movable = AncillaryMoveLib::getMovable($eAccount);

		$this->assertEquals('validated', $movable['refusal'], 'les deux écritures validées disent leur raison une fois');
		$this->assertEquals(20.0, $movable['cOperation'][$eOperationCredit['id']]['amountAccount'], 'un crédit compte au produit');
		$this->assertEquals(-5.0, $movable['cOperation'][$eOperationDebit['id']]['amountAccount'], 'un débit s\'en retranche');

	}

	/**
	 * Remarque 5 : une ligne importée a ses écritures dans le journal, sous le même hash. La ligne n'a pas de case :
	 * elle part avec ses écritures quand toutes sont cochées, et les retient toutes sinon, que l'une soit verrouillée ou
	 * seulement décochée. Le cahier et le journal ne disent jamais deux comptes différents, quoi que nomme le POST.
	 */
	public function testAnImportedCashLineAndItsOperationsMoveTogether(): void {

		[$eAccountParent, $eAccount] = $this->createAccounts('7091');
		$parent = $eAccountParent['class'];
		$class = $eAccount['class'];

		$eOperationWhole = $this->createOperation($parent, 40.0, \journal\Operation::CREDIT);
		$eCashWhole = $this->createCash($parent, 40.0, $eOperationWhole['hash']);

		$eOperationLocked = $this->createOperation($parent, 50.0, \journal\Operation::CREDIT);
		$eOperationLockedTwin = $this->createOperation($parent, 5.0, \journal\Operation::CREDIT, hash: $eOperationLocked['hash']);
		$this->decorOperation($eOperationLockedTwin, ['number' => 99]);
		$eCashLocked = $this->createCash($parent, 55.0, $eOperationLocked['hash']);

		$eOperationSplit = $this->createOperation($parent, 60.0, \journal\Operation::CREDIT);
		$eOperationSplitTwin = $this->createOperation($parent, 6.0, \journal\Operation::CREDIT, hash: $eOperationSplit['hash']);
		$eCashSplit = $this->createCash($parent, 66.0, $eOperationSplit['hash']);

		$eCashFree = $this->createCash($parent, 70.0);

		$movable = AncillaryMoveLib::getMovable($eAccount);

		$this->assertTrue($movable['cCash'][$eCashWhole['id']]['followsOperations'], 'la ligne importée suit ses écritures');
		$this->assertFalse($movable['cCash'][$eCashFree['id']]['followsOperations'], 'la ligne non importée suit sa case');
		$this->assertEquals(NULL, $movable['cCash'][$eCashWhole['id']]['refusal'], 'la ligne dont toutes les écritures peuvent partir est proposée');
		$this->assertEquals('operations', $movable['cCash'][$eCashLocked['id']]['refusal'], 'celle dont une écriture est validée ne l\'est pas');
		$this->assertEquals('cash', $movable['cOperation'][$eOperationLocked['id']]['refusal'], 'et retient l\'écriture libre de son groupe, que l\'écran montre verrouillée');

		AncillaryMoveLib::move(
			$eAccount,
			[$eOperationWhole['id'], $eOperationLocked['id'], $eOperationLockedTwin['id'], $eOperationSplit['id']],
			[$eCashLocked['id'], $eCashSplit['id']],
			[]
		);

		$this->assertEquals($class, $this->readOperation($eOperationWhole)['accountNumber'], 'l\'écriture cochée part');
		$this->assertEquals($class, $this->readCash($eCashWhole)['accountNumber'], 'et sa ligne importée avec elle, sans avoir été postée');

		$this->assertEquals($parent, $this->readCash($eCashLocked)['accountNumber'], 'la ligne dont une écriture est validée reste, même postée');
		$this->assertEquals($parent, $this->readOperation($eOperationLocked)['accountNumber'], 'l\'écriture libre de ce groupe reste avec elle, même postée');

		$this->assertEquals($parent, $this->readOperation($eOperationSplit)['accountNumber'], 'une écriture cochée dont la jumelle est décochée reste');
		$this->assertEquals($parent, $this->readCash($eCashSplit)['accountNumber'], 'et sa ligne aussi, même postée');

		$this->assertEquals($parent, $this->readCash($eCashFree)['accountNumber'], 'la ligne non importée et non postée reste');

	}

	/** Une ligne importée revient avec ses écritures, ou reste avec elles si l'une est verrouillée depuis le déplacement. */
	public function testCancelKeepsAnImportedCashLineWithItsOperations(): void {

		[$eAccountParent, $eAccount] = $this->createAccounts('7096');
		$parent = $eAccountParent['class'];
		$class = $eAccount['class'];

		$eOperation = $this->createOperation($parent, 30.0, \journal\Operation::CREDIT);
		$eOperationTwin = $this->createOperation($parent, 3.0, \journal\Operation::CREDIT, hash: $eOperation['hash']);
		$eCash = $this->createCash($parent, 33.0, $eOperation['hash']);

		$eAncillaryMove = AncillaryMoveLib::move($eAccount, [$eOperation['id'], $eOperationTwin['id']], [], []);

		$this->assertEquals($class, $this->readCash($eCash)['accountNumber'], 'le décor : la ligne est partie avec ses écritures');

		$this->decorOperation($eOperationTwin, ['number' => 55]);

		$cancellable = AncillaryMoveLib::getCancellable($this->readMove($eAncillaryMove));

		$this->assertTrue($cancellable['cOperation']->empty(), 'aucune écriture du groupe n\'est remise');
		$this->assertEquals('cash', $cancellable['cOperationStaying'][$eOperation['id']]['refusal'], 'l\'écriture libre reste pour sa ligne');
		$this->assertEquals(NULL, $cancellable['gap'], 'deux verrous de raisons différentes ne se disent pas en une seule');
		$this->assertTrue($cancellable['cCash']->empty(), 'ni la ligne');

		AncillaryMoveLib::cancel($this->readMove($eAncillaryMove));

		$this->assertEquals([$class, $class, $class], [
			$this->readOperation($eOperation)['accountNumber'],
			$this->readOperation($eOperationTwin)['accountNumber'],
			$this->readCash($eCash)['accountNumber'],
		], 'la ligne et ses deux écritures restent ensemble sur le sous-compte');

	}

	/**
	 * Remarque 7, devenue un refus : au plan agricole et au réel, la ventilation des ventes (`SaleBreakdownLib`)
	 * refuse un 7015 sous le 701. Le produit est montré verrouillé et reste, même nommé par le POST, et le reste part.
	 */
	public function testARefusedProductLeavesTheRestToMove(): void {

		$this->assertTrue(SaleBreakdownLib::isRequired(SaleBreakdownLib::getFinancialYear()), 'le décor : le dernier exercice ouvert est au plan agricole et au réel');

		$eAccount = $this->createAccount('7015', Account::COMMERCIAL_SALES);

		$eOperation = $this->createOperation('701', 70.0, \journal\Operation::CREDIT);
		$eCash = $this->createCash('701', 70.0);
		$eProduct = $this->createProduct(pro: '701', private: NULL);

		$movable = AncillaryMoveLib::getMovable($eAccount);

		$this->assertEquals('breakdown', $movable['cProduct'][$eProduct['id']]['refusal'], 'le produit est refusé avant l\'envoi');

		$eAncillaryMove = AncillaryMoveLib::move($eAccount, [$eOperation['id']], [$eCash['id']], [$eProduct['id']]);

		$this->assertEquals('7015', $this->readOperation($eOperation)['accountNumber'], 'l\'écriture part');
		$this->assertEquals('7015', $this->readCash($eCash)['accountNumber'], 'la ligne de cahier aussi');
		$this->assertEquals('701', $this->readProduct($eProduct)['proAccountNumber'], 'le produit reste sur le 701');
		$this->assertEquals([], $this->readMove($eAncillaryMove)['products'], 'et la trace ne le garde pas');

	}

	/** Un produit déplacé hors du réel ne revient pas sur un 701 que le passage au réel lui refuse. */
	public function testCancelLeavesARefusedProductOnTheSubAccount(): void {

		$cFinancialYear = \financialYear\FinancialYear::model()
			->select(['id', 'taxSystem'])
			->getCollection(index: 'id');

		// Décor : le régime fiscal se change ailleurs, le test n'en veut que l'état
		\financialYear\FinancialYear::model()
			->whereId('IN', $cFinancialYear->getIds())
			->update(['taxSystem' => \financialYear\FinancialYear::MICRO_BA]);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$eAccount = $this->createAccount('7016', Account::COMMERCIAL_SALES);
		$eProduct = $this->createProduct(pro: '701', private: NULL);

		$eAncillaryMove = AncillaryMoveLib::move($eAccount, [], [], [$eProduct['id']]);

		$this->assertEquals('7016', $this->readProduct($eProduct)['proAccountNumber'], 'le décor : au micro, le produit part');

		foreach($cFinancialYear as $eFinancialYear) {
			\financialYear\FinancialYear::model()->update($eFinancialYear, ['taxSystem' => $eFinancialYear['taxSystem']]);
		}
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$cancellable = AncillaryMoveLib::getCancellable($this->readMove($eAncillaryMove));

		$this->assertEquals(1, $cancellable['gaps'][AncillaryMoveLib::GAP_REFUSED], 'revenu au réel, le 701 refuse le produit');
		$this->assertTrue($cancellable['cProduct']->empty(), 'qui n\'est pas remis');

		AncillaryMoveLib::cancel($this->readMove($eAncillaryMove));

		$this->assertEquals('7016', $this->readProduct($eProduct)['proAccountNumber'], 'et reste sur le sous-compte');

	}

	/** Rien de coché, ou un second envoi qui ne trouve plus rien : un refus, et aucune trace. */
	public function testAnEmptyMoveIsRefused(): void {

		[$eAccountParent, $eAccount] = $this->createAccounts('7097');

		$this->createOperation($eAccountParent['class'], 9.0, \journal\Operation::CREDIT);

		$fw = new \FailWatch();

		$eAncillaryMove = AncillaryMoveLib::move($eAccount, [], [], []);

		$this->assertTrue($fw->has('AncillaryMove::empty'), 'le déplacement vide est refusé : '.$fw);
		$this->assertTrue($eAncillaryMove->empty(), 'sans trace');
		$this->assertEquals(0, AncillaryMove::model()->whereAccount($eAccount)->count(), 'ni en base');

	}

	/** L'annulation laisse sur le sous-compte ce qui a changé depuis, chaque fois pour sa raison. */
	public function testCancelLeavesWhatChangedSince(): void {

		[$eAccountParent, $eAccount] = $this->createAccounts('7092');
		$parent = $eAccountParent['class'];
		$class = $eAccount['class'];

		$eOperationBack = $this->createOperation($parent, 1.0, \journal\Operation::CREDIT);
		$eOperationDeleted = $this->createOperation($parent, 2.0, \journal\Operation::CREDIT);
		$eOperationLocked = $this->createOperation($parent, 3.0, \journal\Operation::CREDIT);
		$eOperationChanged = $this->createOperation($parent, 4.0, \journal\Operation::CREDIT);

		$eCashBack = $this->createCash($parent, 5.0);
		$eCashImported = $this->createCash($parent, 6.0);
		$eCashChanged = $this->createCash($parent, 7.0);
		$eCashDeleted = $this->createCash($parent, 8.0);

		$eProductBack = $this->createProduct(pro: $parent, private: NULL);
		$eProductChanged = $this->createProduct(pro: $parent, private: NULL);

		$eAncillaryMove = AncillaryMoveLib::move(
			$eAccount,
			[$eOperationBack['id'], $eOperationDeleted['id'], $eOperationLocked['id'], $eOperationChanged['id']],
			[$eCashBack['id'], $eCashImported['id'], $eCashChanged['id'], $eCashDeleted['id']],
			[$eProductBack['id'], $eProductChanged['id']]
		);

		// Décor : ce que d'autres écrans font entre le déplacement et son annulation
		\journal\Operation::model()->delete($eOperationDeleted);
		$this->decorOperation($eOperationLocked, ['number' => 77]);
		$this->decorOperation($eOperationChanged, ['accountNumber' => '7068', 'accountLabel' => AccountLabelLib::pad('7068')]);
		\cash\Cash::model()->update($eCashImported, ['accountingHash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE)]);
		\cash\Cash::model()->update($eCashChanged, ['accountNumber' => '7068']);
		\cash\Cash::model()->update($eCashDeleted, ['status' => \cash\Cash::DELETED]);
		\product\Product::model()->update($eProductChanged, ['proAccountNumber' => '7068']);

		$cancellable = AncillaryMoveLib::getCancellable($this->readMove($eAncillaryMove));

		$this->assertEquals([
			AncillaryMoveLib::GAP_DELETED => 2,
			AncillaryMoveLib::GAP_LOCKED => 1,
			AncillaryMoveLib::GAP_CLOSED => 0,
			AncillaryMoveLib::GAP_CHANGED => 3,
			AncillaryMoveLib::GAP_IMPORTED => 1,
			AncillaryMoveLib::GAP_REFUSED => 0,
		], $cancellable['gaps'], 'chaque écart est compté pour sa raison');
		$this->assertEquals(NULL, $cancellable['gap'], 'une écriture validée et une changée de compte gardent chacune sa raison');

		AncillaryMoveLib::cancel($this->readMove($eAncillaryMove));

		$this->assertEquals($parent, $this->readOperation($eOperationBack)['accountNumber'], 'l\'écriture intacte revient');
		$this->assertEquals($class, $this->readOperation($eOperationLocked)['accountNumber'], 'la validée reste');
		$this->assertEquals('7068', $this->readOperation($eOperationChanged)['accountNumber'], 'celle changée à la main garde son compte');
		$this->assertEquals($parent, $this->readCash($eCashBack)['accountNumber'], 'la ligne de cahier intacte revient');
		$this->assertEquals($class, $this->readCash($eCashImported)['accountNumber'], 'la ligne importée depuis reste avec ses écritures');
		$this->assertEquals('7068', $this->readCash($eCashChanged)['accountNumber'], 'la ligne changée à la main garde son compte');
		$this->assertEquals($parent, $this->readProduct($eProductBack)['proAccountNumber'], 'le produit intact revient');
		$this->assertEquals('7068', $this->readProduct($eProductChanged)['proAccountNumber'], 'le produit changé garde son compte');

	}

	/**
	 * Un exercice clos depuis le déplacement garde ses écritures et ses lignes de cahier sur le sous-compte : au livre
	 * des recettes, la ligne est le livre de l'exercice, elle ne bouge pas plus que l'écriture (remarque 1 de l'architecte).
	 */
	public function testCancelLeavesAClosedYearAlone(): void {

		[$eAccountParent, $eAccount] = $this->createAccounts('7093');

		$eOperation = $this->createOperation($eAccountParent['class'], 9.0, \journal\Operation::CREDIT);
		$eCash = $this->createCash($eAccountParent['class'], 9.0);

		$eAncillaryMove = AncillaryMoveLib::move($eAccount, [$eOperation['id']], [$eCash['id']], []);

		$this->assertEquals($eAccount['class'], $this->readCash($eCash)['accountNumber'], 'le décor : la ligne est partie');

		// Décor : la clôture d'un exercice se joue ailleurs, le test n'en veut que l'état
		\financialYear\FinancialYear::model()->update($this->financialYearByYear('2026'), ['status' => \financialYear\FinancialYear::CLOSE]);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$cancellable = AncillaryMoveLib::getCancellable($this->readMove($eAncillaryMove));

		$this->assertEquals(2, $cancellable['gaps'][AncillaryMoveLib::GAP_CLOSED], 'l\'écriture et la ligne de l\'exercice clos sont comptées');
		$this->assertTrue($cancellable['cOperation']->empty(), 'l\'écriture n\'est pas remise');
		$this->assertTrue($cancellable['cCash']->empty(), 'la ligne non plus');
		$this->assertEquals(AncillaryMoveLib::GAP_CLOSED, $cancellable['gap'], 'la raison commune se dit une fois');
		$this->assertEquals([$this->financialYearByYear('2026')['id']], $cancellable['cFinancialYearClosed']->getIds(), 'et nomme l\'exercice clos');

		// Les comptes que `ancillary.p.php` ajoute avant la vue
		$html = new AncillaryUi()->cancel($this->readMove($eAncillaryMove), $cancellable + [
			'amountOperation' => 0.0,
			'nCashStaying' => 1,
			'nProductRefused' => 0,
			'nOperationDeleted' => 0,
		]);

		$this->assertTrue($html !== '', 'le panneau d\'annulation se rend');

		AncillaryMoveLib::cancel($this->readMove($eAncillaryMove));

		$this->assertEquals($eAccount['class'], $this->readCash($eCash)['accountNumber'], 'et la ligne reste sur le sous-compte');

	}

	/**
	 * R3 du maquetteur : plusieurs exercices clos sont tous rendus à la phrase commune, du plus ancien au plus récent,
	 * comme `getFinancialYears()` les énumère dans la pesée du déplacement.
	 */
	public function testCancelNamesEveryClosedYearInOrder(): void {

		[$eAccountParent, $eAccount] = $this->createAccounts('7090');

		$eOperation = $this->createOperation($eAccountParent['class'], 9.0, \journal\Operation::CREDIT);

		$eAncillaryMove = AncillaryMoveLib::move($eAccount, [$eOperation['id']], [], []);

		// Décor : une écriture de 2025 que la trace nomme comme si elle était partie avec le déplacement. Le sous-compte
		// n'existe qu'en 2026 dans le décor de référence, et `build()` refuse un numéro absent du plan de l'exercice : elle
		// porte donc le 706. Son compte ne compte pas ici, l'exercice clos est jugé avant lui (`getCancellable()`).
		// 2025 est rouvert le temps d'y écrire, `build()` refusant aussi une écriture dans un exercice clos.
		\financialYear\FinancialYear::model()->update($this->financialYearByYear('2025'), ['status' => \financialYear\FinancialYear::OPEN]);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);
		$eOperationOld = $this->createOperation('706', 4.0, \journal\Operation::CREDIT, year: '2025');
		AncillaryMove::model()->update($eAncillaryMove, ['operations' => [$eOperationOld['id'], $eOperation['id']]]);

		// Décor : la clôture d'un exercice se joue ailleurs, le test n'en veut que l'état
		foreach(['2025', '2026'] as $year) {
			\financialYear\FinancialYear::model()->update($this->financialYearByYear($year), ['status' => \financialYear\FinancialYear::CLOSE]);
		}
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$cancellable = AncillaryMoveLib::getCancellable($this->readMove($eAncillaryMove));

		$this->assertEquals(AncillaryMoveLib::GAP_CLOSED, $cancellable['gap'], 'les deux écritures restent pour la même raison');
		$this->assertEquals([$this->financialYearByYear('2025')['id'], $this->financialYearByYear('2026')['id']], $cancellable['cFinancialYearClosed']->getIds(), 'les exercices clos vont du plus ancien au plus récent');

	}

	/** Un produit que l'annulation ne pourrait pas remettre ne part pas (remarque 8 de l'architecte). */
	public function testAProductOutOfReachStays(): void {

		[$eAccountParent, $eAccount] = $this->createAccounts('7095');

		$eProduct = $this->createProduct(pro: $eAccountParent['class'], private: NULL);
		$eProductSpecial = $this->createProduct(pro: $eAccountParent['class'], private: NULL, status: \product\Product::SPECIAL);

		$movable = AncillaryMoveLib::getMovable($eAccount);

		$this->assertTrue($movable['cProduct']->offsetExists($eProduct['id']), 'le produit actif est proposé');
		$this->assertFalse($movable['cProduct']->offsetExists($eProductSpecial['id']), 'le produit spécial ne l\'est pas');

		$eAncillaryMove = AncillaryMoveLib::move($eAccount, [], [], [$eProduct['id'], $eProductSpecial['id']]);

		$this->assertEquals($eAccount['class'], $this->readProduct($eProduct)['proAccountNumber'], 'le produit actif part');
		$this->assertEquals($eAccountParent['class'], $this->readProduct($eProductSpecial)['proAccountNumber'], 'le produit spécial reste, même nommé dans le POST');
		$this->assertEquals([$eProduct['id']], array_keys($this->readMove($eAncillaryMove)['products']), 'et la trace ne garde que le premier');

	}

	/** Sans le droit de gérer la comptabilité, ou porte fermée, ni déplacement ni annulation. */
	public function testRightsAndGate(): void {

		[$eAccountParent, $eAccount] = $this->createAccounts('7094');

		$eOperation = $this->createOperation($eAccountParent['class'], 9.0, \journal\Operation::CREDIT);
		$eAncillaryMove = $this->readMove(AncillaryMoveLib::move($eAccount, [$eOperation['id']], [], []));

		$this->assertTrue($eAccount->canWrite() and $eAccount->acceptMoveAncillary(), 'administrateur en ligne, porte ouverte : le déplacement s\'ouvre');
		$this->assertTrue($eAncillaryMove->canWrite() and $eAncillaryMove->acceptCancel(), 'et l\'annulation');

		\user\ConnectionLib::setOnline(new \user\User());

		$this->assertFalse($eAccount->canWrite(), 'personne en ligne : pas de déplacement');
		$this->assertFalse($eAncillaryMove->canWrite(), 'ni d\'annulation');

		$this->setAdminOnline();

		\structure\Structure::getConnected()->conf(Configuration::class)['hasAncillaryActivity'] = FALSE;

		$this->assertFalse($eAccount->acceptMoveAncillary(), 'case décochée : pas de déplacement');
		$this->assertFalse($eAncillaryMove->acceptCancel(), 'ni d\'annulation');

		\structure\Structure::getConnected()->conf(Configuration::class)['hasAncillaryActivity'] = TRUE;

		$eStructure = \structure\Structure::getConnected();
		\structure\Structure::setConnected(new \structure\Structure(['id' => PHP_INT_MAX]));

		try {
			$this->assertFalse($eAccount->acceptMoveAncillary(), 'porte fermée : pas de déplacement');
			$this->assertFalse($eAncillaryMove->acceptCancel(), 'ni d\'annulation');
		} finally {
			\structure\Structure::setConnected($eStructure);
		}

	}

	private function setRegime(string $accountingMode, bool $hasVat): void {

		\financialYear\FinancialYear::model()->update($this->financialYearByYear('2026'), ['accountingMode' => $accountingMode]);

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/** Un compte parent créé par la structure, et son sous-compte rangé en activité annexe. */
	private function createAccounts(string $parent): array {

		$this->createAccount($parent, NULL);

		return [
			$this->getAccount($parent, $this->financialYearByYear('2026')),
			$this->createAccount($parent.'1', Account::COMMERCIAL_SALES),
		];

	}

	private function createAccount(string $class, ?string $incomeCategory): Account {

		$eAccount = new Account([
			'financialYear' => $this->financialYearByYear('2026'),
			'class' => $class,
			'description' => 'Compte de test '.$class,
			'visible' => TRUE,
			'status' => Account::ACTIVE,
			'incomeCategory' => $incomeCategory,
			// SPECIAL(user) ne se peuple pas hors session web
			'createdBy' => \user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get(),
		]);

		AccountLib::create($eAccount);

		return AccountLib::getById($eAccount['id']);

	}

	private function getAccount(string $class, \financialYear\FinancialYear $eFinancialYear): Account {

		return Account::model()
			->select(Account::getSelection())
			->whereClass($class)
			->whereFinancialYear($eFinancialYear)
			->get();

	}

	private function createOperation(string $accountNumber, float $amount, string $type, string $letter = \journal\JournalSetting::HASH_LETTER_WRITE, ?string $hash = NULL, string $year = '2026'): \journal\Operation {

		$eFinancialYear = $this->financialYearByYear($year);

		return \journal\OperationLib::createFromValues([
			'financialYear' => $eFinancialYear['id'],
			'date' => ($year === '2026') ? '2026-08-07' : $eFinancialYear['startDate'],
			'accountNumber' => $accountNumber,
			'accountLabel' => AccountLabelLib::pad($accountNumber),
			'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD)['id'],
			'hash' => $hash ?? \journal\OperationLib::generateHash($letter),
			'description' => 'Écriture de test',
			'type' => $type,
			'amount' => $amount,
		]);

	}

	/** Décor : une écriture validée, lettrée ou changée de compte, par un geste que le test n'éprouve pas. */
	private function decorOperation(\journal\Operation $eOperation, array $values): void {

		\journal\Operation::model()->update($eOperation, $values);

	}

	/**
	 * Une ligne de cahier validée. Insérée sans `build()` : une ligne importée (`accountingHash`) n'a pas de
	 * formulaire, c'est l'import qui la pose.
	 */
	private function createCash(string $accountNumber, float $amount, ?string $accountingHash = NULL): \cash\Cash {

		$eCash = new \cash\Cash([
			'register' => $this->getRegister(),
			'date' => '2026-08-07',
			'amountIncludingVat' => $amount,
			'type' => \cash\Cash::CREDIT,
			'description' => 'Ligne de test',
			'source' => \cash\Cash::SELL_MANUAL,
			'accountNumber' => $accountNumber,
			'accountingHash' => $accountingHash,
			'status' => \cash\Cash::VALID,
		]);

		\cash\Cash::model()->insert($eCash);

		return $eCash;

	}

	/**
	 * Un produit de la structure en base commune. Inséré sans `build()` : la ventilation des ventes refuse un compte
	 * 701 à la saisie, et le livre des recettes tout compte propre au produit (`Product::acceptUpdateAccounting()`).
	 * C'est un produit configuré avant ces règles, ou sous un autre régime, que le test veut retrouver.
	 */
	private function createProduct(?string $pro, ?string $private, string $status = \product\Product::ACTIVE): \product\Product {

		$eProduct = new \product\Product([
			'name' => 'Produit de test',
			'profile' => \product\Product::OTHER,
			'structure' => $this->eStructure,
			'vat' => 1,
			'organic' => \product\Product::NO,
			'qualities' => new \Set(),
			'proAccountNumber' => $pro,
			'privateAccountNumber' => $private,
			'status' => $status,
		]);

		\product\Product::model()->insert($eProduct);

		return $eProduct;

	}

	private function readOperation(\journal\Operation $eOperation): \journal\Operation {

		return \journal\Operation::model()
			->select(['accountNumber', 'accountLabel', 'amount', 'date', 'type'])
			->whereId($eOperation['id'])
			->get();

	}

	private function readCash(\cash\Cash $eCash): \cash\Cash {

		return \cash\Cash::model()
			->select(['accountNumber'])
			->whereId($eCash['id'])
			->get();

	}

	private function readProduct(\product\Product $eProduct): \product\Product {

		return \product\Product::model()
			->select(['proAccountNumber', 'privateAccountNumber'])
			->whereId($eProduct['id'])
			->get();

	}

	private function readMove(AncillaryMove $eAncillaryMove): AncillaryMove {

		return AncillaryMove::model()
			->select(AncillaryMove::getSelection())
			->whereId($eAncillaryMove['id'])
			->get();

	}

}
?>
