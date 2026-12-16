<?php
namespace bank;

/**
 * L'annulation d'un rapprochement bancaire ne détruit plus un règlement qui existait avant lui.
 *
 * `ReconciliationLib::create()` prend le règlement de la suggestion, sinon un règlement déjà enregistré
 * sur le document, sinon en crée un ; jusqu'ici rien ne notait lequel des trois, et `delete()` supprimait
 * le règlement dans tous les cas sur une vente hors marché, une facture et une facture électronique
 * morte. Un règlement saisi à la main, importé ou désigné par la précomptabilité disparaissait avec le
 * rapprochement, et son document revenait non réglé (une structure, règlements 117942 et 117944, le
 * 23/09/2026). La colonne `Reconciliation.isPaymentCreated`, posée par `create()`, dit désormais si le
 * rapprochement a créé son règlement : `delete()` supprime celui-là et détache l'autre, comme la branche
 * marché l'a toujours fait (`PaymentTransactionLib::updateCashflow($ePayment, new Cashflow())`).
 *
 * Le détachement rend au règlement la liberté de modification qu'il avait : `updateCashflow()` remet
 * `updatable` à ce que le rapprochement a mémorisé en le trouvant (`Reconciliation.isPaymentUpdatable`),
 * quand ni le cahier de caisse ni une facture électronique ne le tiennent, les deux autres raisons pour
 * lesquelles le produit le pose à FALSE. Le rattachement verrouille sans distinguer, et rien ne dit
 * après coup qu'un règlement l'était déjà (recette du 23/09/2026).
 *
 * Et le rapprochement bancaire refuse un règlement que le cahier de caisse a déjà pointé, ou qui porte
 * une cagnotte : `Payment::acceptReconciliate()` porte la règle entière, `cashflow`, `cash` et `wallet`
 * vides, là où `getPendingPayment()` ne regardait que le mouvement.
 *
 * Lancement : dev/test package=bank file=ReconciliationCancel
 */
class ReconciliationCancelTest extends ReconciliationFixtureTest {

	/**
	 * Le rapprochement d'une vente ou d'une facture sur un virement du même montant, relu en base avec la
	 * sélection complète, celle que tous les appelants de `delete()` chargent.
	 */
	private function reconciliate(string $source, \selling\Sale|\selling\Invoice $eElement, \payment\Payment $ePayment = new \payment\Payment()): Reconciliation {

		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, self::AMOUNT, 'Virement du décor', \Clock::date());

		$eReconciliation = new Reconciliation([
			'cashflow' => $eCashflow,
			'source' => $source,
			'payment' => $ePayment,
			'paymentMethod' => $this->getMethod(),
			$source => $eElement,
			'amount' => self::AMOUNT,
		]);

		ReconciliationLib::create($eReconciliation);

		return $this->getReconciliation($eReconciliation['id']);

	}

	/** Une facture de commercialisation réglée d'avance, par le chemin du produit : la facture prend le règlement de sa vente. */
	private function createSellingInvoicePaid(): \selling\Invoice {

		$eInvoice = $this->createSellingInvoice(self::AMOUNT);

		\payment\PaymentTransactionLib::createForTransaction($eInvoice, new \payment\Payment([
			'method' => $this->getMethod(),
			'status' => \payment\Payment::PAID,
			'amountIncludingVat' => self::AMOUNT,
			'paidAt' => \Clock::date(),
		]));

		return \selling\InvoiceLib::getById($eInvoice['id']);

	}

	private function reloadPayment(mixed $id): \payment\Payment {

		return \payment\Payment::model()
			->select(\payment\Payment::getSelection())
			->whereId($id)
			->get();

	}

	/** Le document, relu, est-il réglé ? Les deux enums portent la même valeur `paid`, chacun sa constante. */
	private function isPaid(\selling\Sale|\selling\Invoice $eElement): bool {

		if($eElement instanceof \selling\Sale) {
			return \selling\SaleLib::getById($eElement['id'])['paymentStatus'] === \selling\Sale::PAID;
		} else {
			return \selling\InvoiceLib::getById($eElement['id'])['paymentStatus'] === \selling\Invoice::PAID;
		}

	}

	/**
	 * Ce que l'annulation doit laisser d'un règlement préexistant : sa ligne, sans mouvement, toujours
	 * encaissé, et son document toujours réglé. L'échec nomme le règlement plutôt que de planter sur une
	 * clé absente.
	 */
	private function assertDetached(Reconciliation $eReconciliation, \payment\Payment $ePayment, \selling\Sale|\selling\Invoice $eElement): void {

		$ePaymentAfter = $this->reloadPayment($ePayment['id']);

		$this->assertTrue($ePaymentAfter->exists(), 'le règlement préexistant n° '.$ePayment['id'].' a été supprimé avec le rapprochement');

		if($ePaymentAfter->exists() === FALSE) {
			return;
		}

		$this->assertFalse(Reconciliation::model()->whereId($eReconciliation['id'])->exists(), 'le rapprochement a disparu');
		$this->assertTrue($ePaymentAfter['cashflow']->empty(), 'le règlement ne porte plus le mouvement');
		$this->assertEquals(\payment\Payment::PAID, $ePaymentAfter['status'], 'le règlement est toujours encaissé');
		$this->assertEquals($ePayment['paidAt'], $ePaymentAfter['paidAt'], 'à sa date d\'avant');
		$this->assertTrue($this->isPaid($eElement), 'le document reste réglé');
		$this->assertEquals(NULL, CashflowLib::getById($eReconciliation['cashflow']['id'])['reconciliationStatus'], 'le mouvement est de nouveau à rapprocher');

	}

	/** Et d'un règlement que le rapprochement avait créé : rien, le document revenant non réglé. */
	private function assertDeleted(Reconciliation $eReconciliation, \selling\Sale|\selling\Invoice $eElement): void {

		$this->assertFalse(Reconciliation::model()->whereId($eReconciliation['id'])->exists(), 'le rapprochement a disparu');
		$this->assertFalse(\payment\Payment::model()->whereId($eReconciliation['payment']['id'])->exists(), 'le règlement créé par le rapprochement n° '.$eReconciliation['payment']['id'].' est resté en base');
		$this->assertFalse($this->isPaid($eElement), 'le document n\'est plus réglé');

	}

	/** (a) Une vente sans règlement : le rapprochement crée le sien, et l'annulation l'emporte. */
	public function testACreatedPaymentIsDeletedWithTheSaleReconciliation(): void {

		$eSale = $this->createSaleForExport(self::AMOUNT, \Clock::date(), withPayment: FALSE);

		$eReconciliation = $this->reconciliate(Reconciliation::SALE, $eSale);

		$this->assertTrue($eReconciliation['isPaymentCreated'], 'le rapprochement sait qu\'il a créé le règlement');
		$this->assertTrue($this->isPaid($eSale), 'contrôle du contrôle : la vente est réglée par le règlement créé');

		ReconciliationLib::delete($eReconciliation);

		$this->assertDeleted($eReconciliation, $eSale);

	}

	/** (b) Une vente réglée d'avance : le rapprochement prend son règlement, l'annulation le lui laisse. */
	public function testAPreexistingPaymentSurvivesTheSaleReconciliationCancel(): void {

		$eSale = $this->createSaleForExport(self::AMOUNT, \Clock::date(), withPayment: TRUE);
		$ePayment = $this->getPaymentForReconciliation($eSale);

		$eReconciliation = $this->reconciliate(Reconciliation::SALE, $eSale, $ePayment);

		$this->assertFalse($eReconciliation['isPaymentCreated'], 'le rapprochement sait qu\'il n\'a pas créé le règlement');
		$this->assertEquals($ePayment['id'], $eReconciliation['payment']['id'], 'et porte bien le règlement d\'avant');

		ReconciliationLib::delete($eReconciliation);

		$this->assertDetached($eReconciliation, $ePayment, $eSale);

	}

	/** (c) Même chose sur une facture de commercialisation : le règlement créé disparaît. */
	public function testACreatedPaymentIsDeletedWithTheInvoiceReconciliation(): void {

		$eInvoice = $this->createSellingInvoice(self::AMOUNT);

		$eReconciliation = $this->reconciliate(Reconciliation::INVOICE, $eInvoice);

		$this->assertTrue($eReconciliation['isPaymentCreated'], 'le rapprochement sait qu\'il a créé le règlement');

		ReconciliationLib::delete($eReconciliation);

		$this->assertDeleted($eReconciliation, $eInvoice);

	}

	/** (d) Et le règlement d'une facture réglée d'avance survit, détaché. */
	public function testAPreexistingPaymentSurvivesTheInvoiceReconciliationCancel(): void {

		$eInvoice = $this->createSellingInvoicePaid();
		$ePayment = $this->getPaymentForReconciliation($eInvoice);

		$eReconciliation = $this->reconciliate(Reconciliation::INVOICE, $eInvoice, $ePayment);

		$this->assertFalse($eReconciliation['isPaymentCreated'], 'le rapprochement sait qu\'il n\'a pas créé le règlement');

		ReconciliationLib::delete($eReconciliation);

		$this->assertDetached($eReconciliation, $ePayment, $eInvoice);

	}

	/**
	 * (d') Un règlement créé par le rapprochement puis clos, la plateforme ayant constaté la facture
	 * encaissée (`PaymentTransactionLib::closeAll()`), ne peut plus se supprimer : l'annulation le garde,
	 * détaché du mouvement, et la facture reste réglée. Sans ça, le rapprochement ne s'annulait plus du
	 * tout (une structure, mouvement 75, facture FA100, le 08/10/2026).
	 */
	public function testAClosedCreatedPaymentSurvivesTheInvoiceReconciliationCancel(): void {

		$eInvoice = $this->createSellingInvoice(self::AMOUNT);

		$eReconciliation = $this->reconciliate(Reconciliation::INVOICE, $eInvoice);

		\payment\PaymentTransactionLib::closeAll($eInvoice);

		$eReconciliation = $this->getReconciliation($eReconciliation['id']);

		$this->assertTrue($eReconciliation['isPaymentCreated'], 'le rapprochement sait qu\'il a créé le règlement');
		$this->assertTrue($eReconciliation['payment']['closed'], 'contrôle du contrôle : le règlement est clos');
		$this->assertTrue($eReconciliation->acceptDelete(), 'le rapprochement s\'annule malgré le règlement clos');

		ReconciliationLib::delete($eReconciliation);

		$this->assertDetached($eReconciliation, $eReconciliation['payment'], $eInvoice);

	}

	/**
	 * (e) Un rapprochement écrit avant la migration ne dit pas s'il a créé son règlement : la colonne y
	 * vaut 0, et l'annulation détache, même si le règlement avait été créé par lui. C'est la décision
	 * prise pour l'existant, qui ne détruit rien.
	 *
	 * La ligne d'avant la migration se fabrique par une écriture directe de la colonne, seule façon
	 * d'obtenir un rapprochement qui a créé son règlement sans le savoir.
	 */
	public function testAReconciliationFromBeforeTheMigrationDetaches(): void {

		$eSale = $this->createSaleForExport(self::AMOUNT, \Clock::date(), withPayment: FALSE);

		$eReconciliation = $this->reconciliate(Reconciliation::SALE, $eSale);

		Reconciliation::model()->update($eReconciliation, ['isPaymentCreated' => FALSE]);

		$eReconciliation = $this->getReconciliation($eReconciliation['id']);
		$ePayment = $this->reloadPayment($eReconciliation['payment']['id']);

		$this->assertFalse($eReconciliation['isPaymentCreated'], 'contrôle du contrôle : la ligne est bien celle d\'avant la migration');

		ReconciliationLib::delete($eReconciliation);

		$this->assertDetached($eReconciliation, $ePayment, $eSale);

	}

	/**
	 * (f) Un règlement que le cahier de caisse a pointé n'a plus de rapprochement bancaire à offrir : la
	 * règle vit sur l'élément (`acceptReconciliate()`), et `getPaymentNotReconciliated()`, par lequel
	 * `create()` reprend un règlement du document, ne le rend plus. `getPendingPayment()`, l'autre
	 * appelant, ajoute `canRead()`, qui demande un membre connecté : il ne s'éprouve pas ici.
	 *
	 * Le pointage s'écrit comme `cash\SuggestionLib::importCreate()` l'écrit, sur la ligne d'ouverture
	 * d'un cahier du décor : seul l'identifiant de la ligne de caisse compte pour la règle.
	 */
	public function testAPaymentPointedAtTheCashRegisterIsRefused(): void {

		$eSale = $this->createSaleForExport(self::AMOUNT, \Clock::date(), withPayment: TRUE);
		$ePayment = $this->getPaymentForReconciliation($eSale);

		$this->assertEquals($ePayment['id'], ReconciliationLib::getPaymentNotReconciliated($eSale)['id'], 'contrôle du contrôle : le règlement libre est repris');

		$eRegister = $this->createRegisterOpen();
		$eCash = \cash\Cash::model()
			->select(\cash\Cash::getSelection())
			->whereRegister($eRegister)
			->get();

		\payment\Payment::model()->update($ePayment, [
			'cash' => $eCash,
			'register' => $eRegister,
			'cashStatus' => \payment\Payment::VALID,
		]);

		$ePaymentPointed = $this->reloadPayment($ePayment['id']);

		$this->assertTrue($ePaymentPointed['cash']->notEmpty(), 'contrôle du contrôle : le règlement porte la ligne de caisse');
		$this->assertFalse($ePaymentPointed->acceptReconciliate(), 'un règlement pointé au cahier est proposé au rapprochement bancaire');
		$this->assertTrue(ReconciliationLib::getPaymentNotReconciliated($eSale)->empty(), 'le rapprochement reprend un règlement pointé au cahier');

	}

	/** (j) Un règlement de cagnotte sans mouvement, que rien ne proposait, est refusé par la règle elle-même. */
	public function testAWalletPaymentIsRefused(): void {

		$ePayment = new \payment\Payment([
			'source' => \payment\Payment::WALLET,
			'cashflow' => new Cashflow(),
			'cash' => new \cash\Cash(),
			'wallet' => new \payment\Wallet(['id' => 1]),
		]);

		$this->assertFalse($ePayment->acceptReconciliate(), 'un règlement de cagnotte est proposé au rapprochement bancaire');

		$ePayment['wallet'] = new \payment\Wallet();

		$this->assertTrue($ePayment->acceptReconciliate(), 'contrôle du contrôle : sans cagnotte, sans cahier ni mouvement, le règlement se rapproche');

	}

	/** (g) Un règlement saisi à la main ne se modifie plus une fois rapproché, et se modifie de nouveau une fois détaché. */
	public function testADetachedManualPaymentIsUpdatableAgain(): void {

		$eSale = $this->createSaleForExport(self::AMOUNT, \Clock::date(), withPayment: TRUE);
		$ePayment = $this->getPaymentForReconciliation($eSale);

		$this->assertTrue($ePayment->acceptUpdate(), 'contrôle du contrôle : le règlement saisi à la main se modifie');

		$eReconciliation = $this->reconciliate(Reconciliation::SALE, $eSale, $ePayment);

		$this->assertTrue($eReconciliation['isPaymentUpdatable'], 'le rapprochement a mémorisé un règlement verrouillé');
		$this->assertFalse($this->reloadPayment($ePayment['id'])->acceptUpdate(), 'rapproché, il ne se modifie plus');

		ReconciliationLib::delete($eReconciliation);

		$this->assertTrue($this->reloadPayment($ePayment['id'])->acceptUpdate(), 'le règlement détaché ne se modifie toujours pas');

	}

	/**
	 * (k) Un règlement verrouillé avant son rapprochement le reste une fois détaché. Le rattachement pose
	 * `updatable` à FALSE sans distinguer ce qu'il trouve, donc c'est le rapprochement qui retient l'état
	 * d'avant, et le détachement le lui rend.
	 */
	public function testAPaymentLockedBeforeStaysLockedOnceDetached(): void {

		$eSale = $this->createSaleForExport(self::AMOUNT, \Clock::date(), withPayment: TRUE);
		$ePayment = $this->getPaymentForReconciliation($eSale);

		\payment\Payment::model()->update($ePayment, ['updatable' => FALSE]);
		$ePayment = $this->getPaymentForReconciliation($eSale);

		$this->assertFalse($ePayment['updatable'], 'contrôle du contrôle : le règlement est verrouillé avant son rapprochement');

		$eReconciliation = $this->reconciliate(Reconciliation::SALE, $eSale, $ePayment);

		$this->assertFalse($eReconciliation['isPaymentUpdatable'], 'le rapprochement a mémorisé un règlement modifiable');

		ReconciliationLib::delete($eReconciliation);

		$ePaymentAfter = $this->reloadPayment($ePayment['id']);

		$this->assertTrue($ePaymentAfter['cashflow']->empty(), 'le règlement ne porte plus le mouvement');
		$this->assertFalse($ePaymentAfter['updatable'], 'le règlement verrouillé avant son rapprochement se modifie de nouveau');

	}

	/**
	 * (l) Un règlement que le rapprochement construit naît verrouillé, mais la colonne le retient modifiable :
	 * si l'annulation le garde, le détachement le rend aussi libre qu'un règlement saisi au marché.
	 *
	 * Le décor de la seconde moitié est une vente de caisse rapprochée deux fois, comme une ligne bancaire
	 * découpée : son règlement d'origine est pris par le premier rapprochement, le second n'en trouve plus
	 * et construit le sien, que l'annulation garde parce que la vente est une vente de marché.
	 */
	public function testACreatedPaymentIsRememberedUpdatable(): void {

		$eSale = $this->createSaleForExport(self::AMOUNT, \Clock::date(), withPayment: FALSE);

		$eReconciliation = $this->reconciliate(Reconciliation::SALE, $eSale);

		$this->assertTrue($eReconciliation['isPaymentCreated'], 'contrôle du contrôle : le rapprochement a créé son règlement');
		$this->assertFalse($this->reloadPayment($eReconciliation['payment']['id'])['updatable'], 'contrôle du contrôle : le règlement que le rapprochement construit naît verrouillé');
		$this->assertTrue($eReconciliation['isPaymentUpdatable'], 'un règlement créé par le rapprochement est mémorisé verrouillé');

		$eSaleMarket = $this->createMarketSale(self::AMOUNT, \Clock::date(), $this->getMethod());

		$this->reconciliate(Reconciliation::SALE, $eSaleMarket, $this->getPaymentForReconciliation($eSaleMarket));

		$eReconciliationMarket = $this->reconciliate(Reconciliation::SALE, \selling\SaleLib::getById($eSaleMarket['id']));

		$this->assertTrue($eReconciliationMarket['isPaymentCreated'], 'contrôle du contrôle : le second rapprochement de la vente de caisse construit son règlement');

		ReconciliationLib::delete($eReconciliationMarket);

		$ePaymentKept = $this->reloadPayment($eReconciliationMarket['payment']['id']);

		$this->assertTrue($ePaymentKept->notEmpty(), 'le règlement construit survit à l\'annulation sur une vente de caisse');
		$this->assertTrue($ePaymentKept['cashflow']->empty(), 'et il est détaché du mouvement');
		$this->assertTrue($ePaymentKept['updatable'], 'le règlement construit puis gardé se modifie comme tout règlement de marché');

	}

	/**
	 * (m) Un rapprochement écrit avant la migration ne dit pas si son règlement se modifiait : la colonne
	 * y vaut 1, et le détachement rend le règlement modifiable, même s'il était verrouillé. C'est la
	 * décision prise pour l'existant (seul le rattachement bancaire verrouille un règlement libre, 4
	 * verrouillés d'avance sur 558 bases de dev le 23/09/2026), fabriquée ici par l'écriture directe de la colonne.
	 */
	public function testAReconciliationFromBeforeTheMigrationRendersUpdatable(): void {

		$eSale = $this->createSaleForExport(self::AMOUNT, \Clock::date(), withPayment: TRUE);
		$ePayment = $this->getPaymentForReconciliation($eSale);

		\payment\Payment::model()->update($ePayment, ['updatable' => FALSE]);
		$ePayment = $this->getPaymentForReconciliation($eSale);

		$eReconciliation = $this->reconciliate(Reconciliation::SALE, $eSale, $ePayment);

		$this->assertFalse($eReconciliation['isPaymentUpdatable'], 'contrôle du contrôle : le rapprochement a mémorisé le verrou');

		Reconciliation::model()->update($eReconciliation, ['isPaymentUpdatable' => TRUE]);
		$eReconciliation = $this->getReconciliation($eReconciliation['id']);

		ReconciliationLib::delete($eReconciliation);

		$this->assertTrue($this->reloadPayment($ePayment['id'])['updatable'], 'la ligne d\'avant la migration laisse le règlement verrouillé');

	}

	/**
	 * (i) Un règlement que le cahier de caisse tient reste figé au détachement : c'est le cahier qui l'a
	 * figé, pas la banque. Appel direct, le rapprochement bancaire refusant désormais un tel règlement.
	 */
	public function testADetachedPaymentHeldByTheCashRegisterStaysFrozen(): void {

		$eSale = $this->createSaleForExport(self::AMOUNT, \Clock::date(), withPayment: TRUE);
		$ePayment = $this->getPaymentForReconciliation($eSale);

		$eReconciliation = $this->reconciliate(Reconciliation::SALE, $eSale, $ePayment);

		$eRegister = $this->createRegisterOpen();
		$eCash = \cash\Cash::model()
			->select(\cash\Cash::getSelection())
			->whereRegister($eRegister)
			->get();

		\payment\Payment::model()->update($ePayment, ['cash' => $eCash, 'register' => $eRegister, 'cashStatus' => \payment\Payment::VALID]);

		$ePaymentPointed = $this->reloadPayment($ePayment['id']);
		$ePaymentPointed['sale'] = \selling\SaleLib::getById($eSale['id']);

		\payment\PaymentTransactionLib::updateCashflow($ePaymentPointed, new Cashflow());

		$ePaymentAfter = $this->reloadPayment($ePayment['id']);

		$this->assertTrue($ePaymentAfter['cashflow']->empty(), 'le règlement ne porte plus le mouvement');
		$this->assertFalse($ePaymentAfter['updatable'], 'le règlement que le cahier tient se modifie de nouveau');

		$logs = fn() => \securing\Log::model()->whereEvent(\securing\LogSetting::EVENT_RECONCILIATION_CANCEL)->count();
		$logsBefore = $logs();

		ReconciliationLib::deleteByPayment($ePaymentAfter);

		$this->assertFalse(Reconciliation::model()->whereId($eReconciliation['id'])->exists(), 'le rapprochement du décor est rendu');
		$this->assertEquals($logsBefore + 1, $logs(), 'le rapprochement supprimé par son règlement laisse sa ligne au journal');

	}

	/**
	 * (h) Le règlement préexistant d'une facture électronique morte, rapproché puis détaché : il survit, et
	 * reste figé, la facture électronique le tenant (`PaymentTransactionLib::replaceCollection()`).
	 *
	 * Le décor est celui de `ReconciliationDeadInvoicing::testUndoDeadInvoicingReconciliation()`, la
	 * colonne `isPaymentCreated` laissée à sa valeur par défaut : un rapprochement qui n'a pas créé son
	 * règlement.
	 */
	public function testAPreexistingPaymentOfADeadInvoicingSurvivesDetached(): void {

		if($this->requirePartner() === FALSE) {
			return;
		}

		$eInvoicing = $this->createInvoicing(\invoicing\Invoicing::IN, 380, self::AMOUNT);

		\invoicing\Invoicing::model()->update($eInvoicing, ['pdpStatus' => \invoicing\InvoicingSetting::STATUS_REJECTED_BY_PLATFORM]);

		$eCashflow = $this->createBankCashflow(Cashflow::DEBIT, -1 * self::AMOUNT, 'PRLV '.$eInvoicing['number'], \Clock::date());

		$ePayment = new \payment\Payment([
			'source' => \payment\Payment::INVOICING,
			'invoicing' => $eInvoicing,
			'structure' => $this->eStructure,
			'cashflow' => $eCashflow,
			'amountIncludingVat' => self::AMOUNT,
			'method' => $this->getMethod(),
			'methodName' => $this->getMethod()['name'],
			'status' => \payment\Payment::PAID,
			'paidAt' => \Clock::date(),
			'updatable' => FALSE,
		]);

		\payment\Payment::model()->insert($ePayment);

		$eReconciliation = new Reconciliation([
			'cashflow' => $eCashflow,
			'source' => Reconciliation::INVOICING,
			'payment' => $ePayment,
			'paymentMethod' => $this->getMethod(),
			'invoicing' => $eInvoicing,
			'amount' => -1 * self::AMOUNT,
			'paidAt' => \Clock::date(),
		]);

		Reconciliation::model()->insert($eReconciliation);

		$eReconciliation = $this->getReconciliation($eReconciliation['id']);

		$this->assertTrue($eReconciliation['invoicing']->isDead(), 'contrôle du contrôle : la facture électronique est morte');
		$this->assertFalse($eReconciliation['isPaymentCreated'], 'contrôle du contrôle : le rapprochement n\'a pas créé son règlement');

		ReconciliationLib::delete($eReconciliation);

		$ePaymentAfter = $this->reloadPayment($ePayment['id']);

		$this->assertTrue($ePaymentAfter->exists(), 'le règlement préexistant n° '.$ePayment['id'].' a été supprimé avec le rapprochement');

		if($ePaymentAfter->exists() === FALSE) {
			return;
		}

		$this->assertTrue($ePaymentAfter['cashflow']->empty(), 'le règlement ne porte plus le mouvement');
		$this->assertFalse($ePaymentAfter['updatable'], 'le règlement d\'une facture électronique reste figé');
		$this->assertFalse(Reconciliation::model()->whereId($eReconciliation['id'])->exists(), 'le rapprochement a disparu');

	}

	/**
	 * (i) Le cahier de caisse du mode de règlement ne propose plus, ni n'importe, le règlement qu'un
	 * rapprochement bancaire a déjà pris : il l'écrivait une seconde fois, et le verrouillait. Le cas de
	 * production, sur une structure : rapprochement 100 d'une facture réglée par chèque le 08/10/2026, puis
	 * le même règlement 367860 importé au cahier des chèques le lendemain.
	 */
	public function testACashRegisterLeavesAPaymentReconciledAtTheBank(): void {

		$eInvoice = $this->createSellingInvoice(self::AMOUNT);

		$eReconciliation = $this->reconciliate(Reconciliation::INVOICE, $eInvoice);
		$ePayment = $this->reloadPayment($eReconciliation['payment']['id']);

		$this->assertTrue($ePayment['cashflow']->notEmpty(), 'contrôle du contrôle : le règlement porte le mouvement');

		$eInvoiceFree = $this->createSellingInvoicePaid();
		$ePaymentFree = $this->getPaymentForReconciliation($eInvoiceFree);

		// Le cahier ne propose que les factures dont le PDF est généré, ce que le décor ne fait pas : le
		// statut se pose donc ici, sans `build()`, puisqu'aucun formulaire ne l'écrit
		\selling\Invoice::model()
			->whereId('IN', [$eInvoice['id'], $eInvoiceFree['id']])
			->update(['status' => \selling\Invoice::GENERATED]);

		$eRegister = $this->createRegisterOpen(eMethod: $this->getMethod());

		// Une suggestion se désigne par `reference`, l'identifiant de son règlement
		$references = \cash\SuggestionLib::getForInvoice($eRegister, \cash\CashUi::getFirstDate(), \Clock::date())->getColumn('reference');

		$this->assertTrue(in_array($ePaymentFree['id'], $references), 'contrôle du contrôle : le cahier propose le règlement d\'une facture du même mode, libre');
		$this->assertFalse(in_array($ePayment['id'], $references), 'le cahier ne propose pas le règlement rapproché en banque');
		$this->assertTrue(\cash\SuggestionLib::import($eRegister, \cash\Cash::SELL_INVOICE, $ePayment['id'])->empty(), 'ni ne l\'importe sur un POST forgé');

		$ePaymentAfter = $this->reloadPayment($ePayment['id']);

		$this->assertFalse($ePaymentAfter['locked'], 'le règlement reste libre');
		$this->assertTrue($ePaymentAfter['cash']->empty(), 'et hors du cahier');

	}

	/**
	 * (j) Le règlement que le rapprochement a créé, puis qu'un cahier a pris et verrouillé avant que (i)
	 * l'en empêche : l'annulation du rapprochement le laisse au cahier, qui l'écrit, au lieu de lever
	 * sur sa suppression (`PaymentLib::deleteInternal()`). L'état se pose par écriture directe, comme
	 * `SuggestionLib::import()` le posait : le chemin du produit ne le produit plus.
	 */
	public function testACreatedPaymentHeldByTheCashRegisterSurvivesTheCancel(): void {

		$eInvoice = $this->createSellingInvoice(self::AMOUNT);

		$eReconciliation = $this->reconciliate(Reconciliation::INVOICE, $eInvoice);

		$eRegister = $this->createRegisterOpen(eMethod: $this->getMethod());
		$eCash = \cash\Cash::model()
			->select(\cash\Cash::getSelection())
			->whereRegister($eRegister)
			->get();

		\payment\Payment::model()->update($eReconciliation['payment'], ['cash' => $eCash, 'register' => $eRegister, 'cashStatus' => \payment\Payment::VALID, 'locked' => TRUE]);

		$eReconciliation = $this->getReconciliation($eReconciliation['id']);

		$this->assertTrue($eReconciliation['isPaymentCreated'], 'contrôle du contrôle : le rapprochement a créé son règlement');
		$this->assertTrue($eReconciliation['payment']['locked'], 'contrôle du contrôle : le cahier le tient');

		ReconciliationLib::delete($eReconciliation);

		$ePaymentAfter = $this->reloadPayment($eReconciliation['payment']['id']);

		$this->assertTrue($ePaymentAfter->exists(), 'le règlement tenu par le cahier n° '.$eReconciliation['payment']['id'].' a été supprimé avec le rapprochement');

		if($ePaymentAfter->exists() === FALSE) {
			return;
		}

		$this->assertTrue($ePaymentAfter['cashflow']->empty(), 'le règlement ne porte plus le mouvement');
		$this->assertTrue($ePaymentAfter['locked'], 'le cahier le tient toujours');
		$this->assertTrue($this->isPaid($eInvoice), 'la facture reste réglée');
		$this->assertFalse(Reconciliation::model()->whereId($eReconciliation['id'])->exists(), 'le rapprochement a disparu');
		$this->assertEquals(NULL, CashflowLib::getById($eReconciliation['cashflow']['id'])['reconciliationStatus'], 'le mouvement est de nouveau à rapprocher');

	}

}
?>
