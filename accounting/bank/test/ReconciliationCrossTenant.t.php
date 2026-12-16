<?php
namespace bank;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';

/**
 * Le rapprochement bancaire accepte-t-il une facture ou une vente d'une autre structure ?
 *
 * Un rapprochement vit dans la base de sa structure, les ventes et factures qu'il cite vivent dans la
 * base commune. Les étapes de `Reconciliation::properties()` relisaient le document désigné par son
 * seul identifiant et ne contrôlaient que `exists()` : un identifiant posté à la main rattachait au
 * mouvement bancaire d'une structure la facture d'une autre, sans qu'aucune erreur ne le signale.
 * `ReconciliationLib::getSaleForStructure()` et ses deux jumelles bornent désormais la relecture à la
 * structure connectée.
 *
 * Les cas éprouvent les trois portes que le formulaire ouvre : la facture, la vente, et l'avoir de la
 * liste `creditNotes`, dont l'identifiant arrive découpé d'une chaîne `<source>-<id>`. Chacun se joue
 * deux fois, sur le document de la structure puis sur le même document déplacé chez une autre : sans
 * le témoin, un refus ne prouverait pas que la borne mord, seulement que le décor est incomplet.
 *
 * Le déplacement se fait par le modèle, la seule écriture que ces cas se permettent hors d'un Lib :
 * aucun Lib n'accepte de poser une structure qui n'est pas la sienne, et c'est précisément l'état
 * qu'un attaquant fabrique. La transaction de la méthode l'emporte.
 *
 * Lancement : dev/test package=bank file=ReconciliationCrossTenant
 */
class ReconciliationCrossTenantTest extends ReconciliationFixtureTest {

	use \structure\StructureConnectionFixture;

	/**
	 * Une structure du décor qui n'est pas celle qui tourne. Aucun cas n'écrit dans sa base : elle ne sert qu'à
	 * donner à la colonne `structure` une valeur que la structure connectée ne reconnaît pas.
	 *
	 * G3 est un réseau, que `Structure::acceptCommercialisation()` tient hors de la vente : le
	 * déplacement garde le numéro de la vente ou du client, que les clés uniques `(structure, document)`
	 * et `(structure, number)` refuseraient chez une structure qui l'a déjà.
	 */
	private function getOtherStructure(): \structure\Structure {

		return new \structure\Structure(['id' => \structure\FixtureLib::G3]);

	}

	/** Déplace une ligne de la base commune sous une autre structure, et rend l'identifiant inchangé. */
	private function moveToOtherStructure(\selling\Sale|\selling\Invoice|\selling\Customer $e): int {

		$eStructureOther = $this->getOtherStructure();

		$e->getModule()::model()
			->whereId($e['id'])
			->update(['structure' => $eStructureOther]);

		return $e['id'];

	}

	/** Le rapprochement tel que le panneau le poste, rendu par son `FailWatch`. */
	private function buildReconciliationFrom(string $source, array $input): \FailWatch {

		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, self::AMOUNT, 'Virement du cas inter-structures', \Clock::date());
		$ePaymentMethod = $this->getMethod();

		$fw = new \FailWatch();

		new Reconciliation(['source' => $source])->build(ReconciliationLib::getPropertiesCreate(), [
			'source' => $source,
			'cashflow' => $eCashflow['id'],
			'paymentMethod' => $ePaymentMethod['id'],
			'amount' => self::AMOUNT,
		] + $input);

		return $fw;

	}

	public function testAnInvoiceOfTheStructureIsAccepted(): void {

		$eInvoice = $this->createSellingInvoice(self::AMOUNT);

		$this->assertTrue($this->buildReconciliationFrom(Reconciliation::INVOICE, ['invoice' => $eInvoice['id']])->ok(), 'la facture de la structure se rapproche');

	}

	public function testAnInvoiceOfAnotherStructureIsRefused(): void {

		$eInvoice = $this->createSellingInvoice(self::AMOUNT);
		$invoiceId = $this->moveToOtherStructure($eInvoice);

		$this->assertFalse($this->buildReconciliationFrom(Reconciliation::INVOICE, ['invoice' => $invoiceId])->ok(), 'la facture d\'une autre structure ne se rapproche pas');

	}

	public function testASaleOfTheStructureIsAccepted(): void {

		$eSale = $this->createSaleForExport(self::AMOUNT, \Clock::date(), withPayment: FALSE);

		$this->assertTrue($this->buildReconciliationFrom(Reconciliation::SALE, ['sale' => $eSale['id']])->ok(), 'la vente de la structure se rapproche');

	}

	public function testASaleOfAnotherStructureIsRefused(): void {

		$eSale = $this->createSaleForExport(self::AMOUNT, \Clock::date(), withPayment: FALSE);
		$saleId = $this->moveToOtherStructure($eSale);

		$this->assertFalse($this->buildReconciliationFrom(Reconciliation::SALE, ['sale' => $saleId])->ok(), 'la vente d\'une autre structure ne se rapproche pas');

	}

	/**
	 * La liste des avoirs, dont chaque entrée arrive en `<source>-<id>` et repart en relecture.
	 *
	 * La facture vaut le double du mouvement : `Reconciliation::amount.tooHigh` ajoute l'avoir au montant
	 * rapproché et le borne par ce qui reste dû sur la facture, qu'un avoir de même hauteur dépasserait.
	 */
	public function testACreditNoteOfAnotherStructureIsRefused(): void {

		$eInvoice = $this->createSellingInvoice(2 * self::AMOUNT);
		$eInvoiceCreditNote = $this->createSellingInvoice(-1 * self::AMOUNT);

		$this->assertTrue(
			$this->buildReconciliationFrom(Reconciliation::INVOICE, ['invoice' => $eInvoice['id'], 'creditNotes' => [Reconciliation::INVOICE.'-'.$eInvoiceCreditNote['id']]])->ok(),
			'l\'avoir de la structure entre dans la liste'
		);

		$invoiceCreditNoteId = $this->moveToOtherStructure($eInvoiceCreditNote);

		$this->assertFalse(
			$this->buildReconciliationFrom(Reconciliation::INVOICE, ['invoice' => $eInvoice['id'], 'creditNotes' => [Reconciliation::INVOICE.'-'.$invoiceCreditNoteId]])->ok(),
			'l\'avoir d\'une autre structure n\'y entre pas'
		);

	}

	/**
	 * La vente est-elle dans la liste proposée au rapprochement ?
	 *
	 * `getDocumentsForReconciliation()` empile ses trois sources par `mergeCollection()`, qui réindexe :
	 * les clés sont des rangs, et la liste mêle des ventes, des factures et des factures électroniques,
	 * dont les identifiants se recoupent. La recherche porte donc sur le couple module et identifiant.
	 */
	private function containsSale(\Collection $cElement, mixed $saleId): bool {

		foreach($cElement as $eElement) {

			if($eElement instanceof \selling\Sale and $eElement['id'] === $saleId) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/**
	 * Le client, que le panneau relit d'un identifiant d'URL pour savoir quoi proposer au rapprochement.
	 *
	 * Il n'entre pas dans le `build()` comme la facture et la vente : c'est la page qui le lit, et c'est
	 * de lui que descendent les documents listés. Une borne de moins ici en vaut plusieurs plus loin.
	 */
	public function testACustomerOfAnotherStructureIsNotRead(): void {

		$eCustomer = $this->getCustomer();

		$this->assertTrue(ReconciliationLib::getCustomerForStructure($eCustomer['id'])->exists(), 'le client de la structure se relit');

		$customerId = $this->moveToOtherStructure($eCustomer);

		$this->assertFalse(ReconciliationLib::getCustomerForStructure($customerId)->exists(), 'celui d\'une autre structure ne se relit pas');
		$this->assertTrue(\selling\CustomerLib::getById($customerId)->exists(), 'alors qu\'il est bien en base, et que getById() le rend');

	}

	/**
	 * Ce que la borne du client ferme à elle seule : la liste des documents à rapprocher suit sa colonne
	 * `customer` sans repasser par la structure (`getDocumentsForReconciliation()`), donc un client lu sans
	 * borne amenait avec lui les ventes impayées de son parc.
	 *
	 * Le client et sa vente sont déplacés ensemble, comme ils le sont dans la réalité qu'un identifiant
	 * d'URL désigne : déplacer le seul client ferait remonter une vente restée ici, et ne dirait rien.
	 */
	public function testTheDocumentsOfAnotherStructureDoNotReachTheList(): void {

		$eSale = $this->createSaleForExport(self::AMOUNT, \Clock::date(), withPayment: FALSE);
		$eCustomer = $this->getCustomer();
		$eReconciliation = $this->buildReconciliation(Cashflow::CREDIT);

		$cElement = ReconciliationLib::getCollectionForReconciliation($eCustomer, new \thirdParty\ThirdParty(), $eReconciliation);

		$this->assertTrue($this->containsSale($cElement, $eSale['id']), 'la vente impayée du client est proposée');

		$this->moveToOtherStructure($eSale);
		$customerId = $this->moveToOtherStructure($eCustomer);

		$cElementBound = ReconciliationLib::getCollectionForReconciliation(
			ReconciliationLib::getCustomerForStructure($customerId),
			new \thirdParty\ThirdParty(),
			$eReconciliation
		);

		$this->assertTrue($cElementBound->empty(), 'le client borné ne rend plus rien');

		// Sous la structure qui porte désormais le client et sa vente : la liste joint les règlements de la structure
		// ouverte (`getDocumentsForReconciliation()`)
		$cElementUnbound = $this->asConnected($this->getOtherStructure(), fn() => ReconciliationLib::getCollectionForReconciliation(
			\selling\CustomerLib::getById($customerId),
			new \thirdParty\ThirdParty(),
			$eReconciliation
		));

		$this->assertTrue($this->containsSale($cElementUnbound, $eSale['id']), 'quand le client lu sans borne rend la vente d\'une autre structure');

	}

	/** La méthode elle-même, hors du build : la borne tient à la requête, pas à l'étape qui l'appelle. */
	public function testTheStructureBoundIsOnTheQuery(): void {

		$eInvoice = $this->createSellingInvoice(self::AMOUNT);

		$this->assertTrue(ReconciliationLib::getInvoiceForStructure($eInvoice['id'])->exists(), 'la facture de la structure se relit');

		$invoiceId = $this->moveToOtherStructure($eInvoice);

		$this->assertFalse(ReconciliationLib::getInvoiceForStructure($invoiceId)->exists(), 'celle d\'une autre structure ne se relit pas');
		$this->assertTrue(\selling\Invoice::model()->whereId($invoiceId)->whereStructure($this->getOtherStructure())->exists(), 'alors qu\'elle est bien en base, sous l\'autre structure');

	}

}
?>
