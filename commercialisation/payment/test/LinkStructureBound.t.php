<?php
namespace payment;

require_once __DIR__.'/PartnerProviderFixture.php';

/**
 * Un lien de paiement ne vise que la facture ou la vente de la structure dont la page a vérifié le droit.
 *
 * `/payment/link:doCreate` vérifie `canWrite` sur l'élément qu'il lit en premier, la vente quand elle est
 * postée, puis construit le lien depuis la source postée. Une structure qui postait sa propre vente, la
 * source « facture » et la facture d'une autre passait le contrôle, et `LinkLib::create()` reprenait la
 * structure et le client de cette facture (relevé par la passe sécurité du lot G20 le 2026-11-05).
 *
 * Chaque élément visé est d'abord accepté sous sa propre structure, pour que le refus sous une autre
 * vienne de la structure et non d'un état que le lien refuserait de toute façon. Rien ne s'écrit.
 *
 * Décor : une vente livrée et une facture émise de Ferme des Quatre Saisons (`FixtureLib::F1`), posées
 * par le test, et la structure reliée au prestataire des tests (`PartnerProviderFixture`), sans lequel
 * aucun lien ne se crée. Isolation : une transaction par méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=payment file=LinkStructureBound
 */
class LinkStructureBoundTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new PaymentModel();
	}

	public function setUp(): void {

		parent::setUp();

		PartnerProviderFixture::install(Link::SUMUP);
		PartnerProviderFixture::link($this->eStructure);
		PartnerLib::clearCache();

	}

	public function tearDown(): void {

		parent::tearDown();

		PartnerLib::clearCache();

		$this->assertEquals([], PartnerProviderFixture::getRefused(), 'le test n\'appelle le prestataire que pour ce qu\'il sait faire sans lui');
		PartnerProviderFixture::uninstall();

	}

	public function testInvoiceOfAnotherStructureIsRefused(): void {

		$eInvoice = $this->createInvoiceToPay();

		if($this->assertDecorPresent($eInvoice->acceptPaymentLink(), 'une facture qui accepte un lien de paiement') === FALSE) {
			return;
		}

		$input = ['source' => Link::INVOICE, 'invoice' => $eInvoice['id']];

		$this->assertTrue($this->isBuilt($eInvoice['structure'], ['source', 'invoice'], $input), 'sous sa structure, la facture est acceptée');
		$this->assertFalse($this->isBuilt($this->getOtherStructure($eInvoice['structure']), ['source', 'invoice'], $input), 'sous une autre structure, la facture est refusée');

	}

	public function testSaleOfAnotherStructureIsRefused(): void {

		$eSale = $this->createSaleToPay();

		// Comme les écrans d'une vente, qui lisent le mode de règlement des offres avant de proposer le lien
		\pass\PaymentLib::fillPaymentMode(new \Collection([$eSale]));

		if($this->assertDecorPresent($eSale->acceptPaymentLink(), 'une vente qui accepte un lien de paiement') === FALSE) {
			return;
		}

		$input = ['source' => Link::SALE, 'sale' => $eSale['id']];

		$this->assertTrue($this->isBuilt($eSale['structure'], ['source', 'sale'], $input), 'sous sa structure, la vente est acceptée');
		$this->assertFalse($this->isBuilt($this->getOtherStructure($eSale['structure']), ['source', 'sale'], $input), 'sous une autre structure, la vente est refusée');

	}

	/**
	 * Le montant se juge contre l'élément de la source, qu'une étape refusée ne pose pas : il n'est alors pas jugé, et
	 * seule la facture est refusée.
	 */
	public function testAmountIsNotJudgedAgainstARefusedInvoice(): void {

		$eInvoice = $this->createInvoiceToPay();

		if($this->assertDecorPresent($eInvoice->acceptPaymentLink(), 'une facture qui accepte un lien de paiement') === FALSE) {
			return;
		}

		$input = ['source' => Link::INVOICE, 'invoice' => $eInvoice['id'], 'amountIncludingVat' => '1'];

		$fw = $this->build($this->getOtherStructure($eInvoice['structure']), ['source', 'invoice', 'amountIncludingVat'], $input);

		$this->assertTrue($fw->has('Link::invoice.source'), 'sous une autre structure, la facture est refusée');
		$this->assertFalse($fw->has('Link::amountIncludingVat.tooHigh'), 'le montant ne se juge pas contre une facture refusée');

	}

	/** Une source sans son élément posté se refuse par l'étape de l'élément, qui n'a aucun identifiant à relire. */
	public function testSourceWithoutElementIsRefused(): void {

		$eStructure = \structure\StructureLib::getById(\structure\FixtureLib::F2);

		$fw = $this->build($eStructure, ['source', 'invoice', 'sale', 'amountIncludingVat'], ['source' => Link::INVOICE, 'amountIncludingVat' => '1']);
		$this->assertTrue($fw->has('Link::invoice.source'), 'la source facture sans facture est refusée');

		$fw = $this->build($eStructure, ['source', 'invoice', 'sale', 'amountIncludingVat'], ['source' => Link::SALE, 'amountIncludingVat' => '1']);
		$this->assertTrue($fw->has('Link::sale.source'), 'la source vente sans vente est refusée');

	}

	/** Le lien d'une cagnotte se crée par la recharge du client (`LinkLib::createForWallet()`), jamais par le formulaire. */
	public function testWalletSourceIsRefused(): void {

		$eStructure = \structure\StructureLib::getById(\structure\FixtureLib::F2);

		$input = ['source' => Link::WALLET, 'amountIncludingVat' => '1'];

		$fw = $this->build($eStructure, ['source', 'invoice', 'sale', 'amountIncludingVat'], $input);

		$this->assertTrue($fw->has('Link::source.element'), 'la source cagnotte est refusée');

	}

	/** Une vente livrée de 3 €, que rien ne règle encore. */
	private function createSaleToPay(): \selling\Sale {

		$eSale = $this->createSale($this->getCustomer());
		$this->createItem($eSale);

		return \selling\SaleLib::getById($eSale['id']);

	}

	/** Une facture émise de la vente, sans son PDF (forme de `pass\PassFixtureTest::setGenerated()`). */
	private function createInvoiceToPay(): \selling\Invoice {

		$eSale = $this->createSaleToPay();

		$eInvoice = \selling\InvoiceLib::getNew($this->eStructure, \selling\Invoice::FINAL);

		$eInvoice->merge([
			'customer' => $eSale['customer'],
			'status' => \selling\Invoice::CONFIRMED,
			'cSale' => new \Collection([$eSale]),
			'sales' => [$eSale['id']],
			'date' => $eSale['deliveredAt'],
		]);

		\selling\InvoiceLib::create($eInvoice);

		// Sans InvoiceLib::generate(), dont le rendu demande le moteur de PDF
		\selling\Invoice::model()->update($eInvoice, ['status' => \selling\Invoice::GENERATED]);

		return \selling\InvoiceLib::getById($eInvoice['id']);

	}

	private function getOtherStructure(\structure\Structure $eStructure): \structure\Structure {

		$eStructureOther = \structure\StructureLib::getById(\structure\FixtureLib::F1);

		if($eStructureOther->is($eStructure)) {
			$eStructureOther = \structure\StructureLib::getById(\structure\FixtureLib::F2);
		}

		return $eStructureOther;

	}

	private function isBuilt(\structure\Structure $eStructure, array $properties, array $input): bool {
		return $this->build($eStructure, $properties, $input)->ok();
	}

	private function build(\structure\Structure $eStructure, array $properties, array $input): \FailWatch {

		$eLink = new Link([
			'structure' => $eStructure
		]);

		$fw = new \FailWatch();

		$eLink->build($properties, $input, new \PropertyList('create'));

		return $fw;

	}

}
?>
