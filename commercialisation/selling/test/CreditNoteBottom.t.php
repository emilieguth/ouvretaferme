<?php
namespace selling;

/**
 * Le bas du PDF d'un avoir n'imprime pas ce qui demande un paiement (`PdfUi::getDocumentBottom()`, décidé le 2026-12-10).
 * Le texte se lit ici parce que le PDF est remis au client. Ce qui est éprouvé :
 * - les blocs d'un avoir et d'une facture, pour un particulier et pour un professionnel, avec et sans l'option pour les
 *   débits ;
 * - le type est celui du client, et non celui de la vente ;
 * - le bon de commande et le bon de livraison.
 *
 * Les factures sont construites en mémoire, la configuration dans la transaction de la méthode, annulée en tearDown().
 * Ce que la création range dans une facture d'avoir est dans `CreditNoteInvoiceHistoryTest`.
 *
 * Lancement : dev/test package=selling file=CreditNoteBottom
 */
class CreditNoteBottomTest extends \catalog\CatalogFixtureTest {

	const VAT = 'Autoliquidation.';
	const DEBITS = 'Option pour le paiement de la TVA d’après les débits.';

	const TEXTS = [
		'invoiceCollection' => 'Indemnité du décor',
		'invoiceLateFees' => 'Pénalités du décor',
		'invoiceDiscount' => 'Escompte du décor',
	];

	protected function getTransactionModel(): \ModuleModel {
		return new ConfigurationModel();
	}

	public function setUp(): void {

		parent::setUp();

		foreach(self::TEXTS as $property => $text) {
			ConfigurationLib::updateProperty($this->eStructure, $property, $text);
		}

		ConfigurationLib::updateProperty($this->eStructure, 'paymentMode', $this->getRich('Modes du décor'));

	}

	public function tearDown(): void {

		parent::tearDown();

		ConfigurationLib::forget($this->eStructure);
		\structure\ConfigurationLib::forget($this->eStructure);

	}

	public function testPrivate(): void {

		$this->assertEquals([self::VAT], $this->read(-10.0, Customer::PRIVATE), 'avoir : la TVA seule');
		$this->assertEquals([self::VAT, self::DEBITS], $this->read(-10.0, Customer::PRIVATE, debits: TRUE), 'avoir : l\'option pour les débits, une fois');
		$this->assertEquals([self::VAT, 'Conditions de paiement', 'Remboursement du décor'], $this->read(-10.0, Customer::PRIVATE, 'Remboursement du décor'), 'avoir : ce que le vendeur a écrit');

	}

	public function testPro(): void {

		$mentions = ['Indemnité du décor', 'Pénalités du décor', 'Escompte du décor'];

		$this->assertEquals([self::VAT, ...$mentions], $this->read(-10.0, Customer::PRO), 'avoir : les trois mentions restent, les modes partent');
		$this->assertEquals([self::VAT, self::DEBITS, ...$mentions], $this->read(-10.0, Customer::PRO, debits: TRUE), 'avoir : l\'option passe au-dessus des 40 €');
		$this->assertEquals([self::VAT, ...$mentions, 'Conditions de paiement', 'Remboursement du décor'], $this->read(-10.0, Customer::PRO, 'Remboursement du décor'), 'avoir : ce que le vendeur a écrit');

	}

	public function testInvoiceUnchanged(): void {

		foreach([Customer::PRIVATE, Customer::PRO] as $type) {

			$this->assertEquals([
				self::VAT, 'Indemnité du décor', 'Pénalités du décor', 'Escompte du décor',
				'Conditions de paiement', 'Paiement du décor', self::DEBITS,
				'Modes de règlement', 'Modes du décor',
			], $this->read(10.0, $type, 'Paiement du décor', debits: TRUE), 'facture, '.$type);

		}

	}

	/**
	 * Une vente de caisse est « particulier » même rattachée à un professionnel : le PDF de son avoir suit le client, comme
	 * son envoi à la plateforme.
	 */
	public function testTypeOfTheCustomer(): void {

		$this->assertTrue(in_array('Indemnité du décor', $this->read(-10.0, Customer::PRO, saleType: Customer::PRIVATE)), 'client professionnel, vente « particulier »');
		$this->assertFalse(in_array('Indemnité du décor', $this->read(-10.0, Customer::PRIVATE, saleType: Customer::PRO)), 'client particulier, vente « professionnel »');

	}

	public function testNoEmptyBlock(): void {

		$eInvoice = $this->getInvoice(-10.0, Customer::PRIVATE);
		$eInvoice['mentionAutoliquidation'] = FALSE;

		$this->assertEquals('', $this->getBottom(Pdf::INVOICE, $eInvoice, NULL), 'un avoir sans mention n\'imprime aucun bloc');

	}

	// Une vente négative a aussi ses bons, que la règle de l'avoir ne touche pas
	public function testOtherDocuments(): void {

		$eSale = new Sale(['priceExcludingVat' => -10.0]);

		\structure\ConfigurationLib::updateProperty($this->eStructure, 'vatDebitsOption', TRUE);

		$this->assertEquals([
			'Conditions de paiement', 'Paiement du décor', self::DEBITS,
			'Modes de règlement', 'Modes du décor',
		], $this->getTexts($this->getBottom(Pdf::ORDER_FORM, $eSale, 'Paiement du décor')), 'bon de commande');

		$this->assertEquals(['Conditions de paiement', self::DEBITS], $this->getTexts($this->getBottom(Pdf::DELIVERY_NOTE, $eSale, NULL)), 'bon de livraison');

	}

	private function read(float $price, string $type, ?string $paymentCondition = NULL, bool $debits = FALSE, ?string $saleType = NULL): array {

		$eInvoice = $this->getInvoice($price, $type, $saleType ?? $type);
		$eInvoice['mentionDebitsOption'] = $debits;

		return $this->getTexts($this->getBottom(Pdf::INVOICE, $eInvoice, $paymentCondition));

	}

	private function getInvoice(float $price, string $type, ?string $saleType = NULL): Invoice {

		return new Invoice([
			'priceExcludingVat' => $price,
			'customer' => new Customer(['type' => $type]),
			'cSale' => new \Collection([new Sale(['type' => $saleType ?? $type])]),
			'mentionArticle293' => FALSE,
			'mentionArticle262' => FALSE,
			'mentionArticle259' => FALSE,
			'mentionAutoliquidation' => TRUE,
			'mentionCashChargeability' => FALSE,
			'mentionDebitsOption' => FALSE,
		]);

	}

	private function getBottom(string $type, Sale|Invoice $e, ?string $paymentCondition): string {

		return new \ReflectionMethod(PdfUi::class, 'getDocumentBottom')->invoke(new PdfUi(), $type, $e, $this->eStructure, ($paymentCondition === NULL) ? NULL : $this->getRich($paymentCondition), NULL);

	}

	// Le texte tel que l'éditeur l'enregistre
	private function getRich(string $text): string {
		return new \editor\XmlLib()->fromHtml('<p>'.$text.'</p>');
	}

	// Les textes imprimés, dans leur ordre
	private function getTexts(string $html): array {
		return array_values(array_filter(array_map(trim(...), preg_split('#<script.*?</script>|<[^>]+>#s', $html)), fn(string $text) => $text !== ''));
	}

}
?>
