<?php
namespace selling;

/**
 * Le registre des documents de vente tenu par les gestes seuls, sans passe de minuit (décidé le
 * 2026-10-12) : chaque cas qu'elle rattrapait est écrit par le geste qui le cause, sans aucun appel à
 * `ExternalRegisterLib::synchronize()` ni à `synchronizeStructure()`. Et le type qu'un refus garde
 * (R-3).
 *
 * Le décor est celui d'`external`, comme `ExternalRegister.t.php`.
 *
 * Lancement : dev/test package=selling file=ExternalRegisterGesture
 */
class ExternalRegisterGestureTest extends \external\ImportFixtureTest {

	public function setUp(): void {

		parent::setUp();

		$this->setClock(self::NOW);

	}

	public function testADeletedSaleIsWrittenByTheDeletion(): void {

		$eDocument = $this->createDocument();
		$eSale = $this->import($eDocument);

		// Une vente importée est livrée, réglée et sécurisée, ce que `SaleLib::delete()` refuse : le test la
		// remet dans l'état où la structure peut la supprimer, sans les gestes qui y mènent
		Sale::model()->update($eSale, ['preparationStatus' => Sale::CONFIRMED, 'paymentStatus' => Sale::NOT_PAID, 'secured' => FALSE, 'securedAt' => NULL]);

		$this->setClock('2026-10-05 11:00:00');

		SaleLib::delete(SaleLib::getById($eSale['id']));

		$this->assertTrue(SaleLib::getById($eSale['id'])->empty(), 'la vente est supprimée');

		$eExternalRegister = $this->getRegister($eDocument);

		$this->assertEquals(ExternalRegister::SALE_DELETED, $eExternalRegister['status'], 'la suppression écrit la ligne (CL-109)');
		$this->assertEquals('2026-10-05 11:00:00', $eExternalRegister['statusAt'], 'datée du geste');

	}

	public function testACreditNoteIsWrittenByItsCreationAndItsDeletion(): void {

		$eDocument = $this->createDocument();
		$eSale = $this->import($eDocument);

		$eSaleCredit = $this->createCreditNote($eSale);

		$this->assertEquals(ExternalRegister::CREDITED, $this->getRegister($eDocument)['status'], 'l\'avoir écrit la ligne (CL-110)');

		SaleLib::delete(SaleLib::getById($eSaleCredit['id']));

		$this->assertTrue(SaleLib::getById($eSaleCredit['id'])->empty(), 'l\'avoir est supprimé');
		$this->assertEquals(ExternalRegister::IMPORTED, $this->getRegister($eDocument)['status'], 'sa suppression rend la vente importée');

	}

	public function testAnInterruptedReadingIsWrittenByTheRescue(): void {

		$eDocument = new \external\Document(['customer' => $this->getCustomer()]);
		\external\DocumentLib::create($eDocument, new \Collection([\external\FileLib::build(base64_decode(self::PNG), 0)]));

		// La tâche échouée hors du consommateur est ce que `rescue()` rattrape : le test pose son état sans
		// le lanceur qui l'aurait laissée là
		\queue\Task::model()
			->whereAction(\external\ReadLib::TREAT)
			->whereElement($eDocument['id'])
			->whereReference($this->eStructure['id'])
			->update(['status' => \queue\Task::FAILED]);

		\external\ReadLib::rescueStructure($this->eStructure);

		$eExternalRegister = $this->getRegister($eDocument);

		$this->assertEquals(ExternalRegister::FAILED, $eExternalRegister['status'], 'la lecture interrompue écrit la ligne');
		$this->assertEquals(NULL, $eExternalRegister['type'], 'sans type, que rien n\'a lu');

	}

	public function testACorrectedLineIsWrittenByTheCorrection(): void {

		$eDocument = $this->createDocument();

		$eLine = \external\LineLib::getByDocument($eDocument)->find(fn(\external\Line $eLine) => $eLine['number'] === '14', limit: 1);
		$eLine['label'] = 'Carotte Nouvelle';
		\external\LineLib::update($eLine, ['label']);

		$this->assertTrue($this->getRegister($eDocument)['corrected']->value(ExternalRegister::LINES), 'un libellé corrigé est une correction des lignes');

		$eLine['label'] = 'Carotte Conservation';
		\external\LineLib::update($eLine, ['label']);

		$this->assertFalse($this->getRegister($eDocument)['corrected']->value(ExternalRegister::LINES), 'remis comme lu, il ne l\'est plus');

		$eLineAdded = new \external\Line([
			'document' => $eDocument,
			'number' => NULL,
			'label' => 'Fraises',
			'quantity' => 1.0,
			'unit' => new \product\Unit(),
			'amountIncludingVat' => 5.00,
			'vatAmount' => 0.00,
		]);

		\external\LineLib::create($eLineAdded);

		$this->assertTrue($this->getRegister($eDocument)['corrected']->value(ExternalRegister::LINES), 'une ligne ajoutée est une correction des lignes');

		\external\LineLib::delete($eLineAdded);

		$this->assertFalse($this->getRegister($eDocument)['corrected']->value(ExternalRegister::LINES), 'retirée, plus rien n\'est corrigé');

	}

	public function testTheCleaningWritesAndPurges(): void {

		$eDocument = $this->createDocument();

		$this->setClock(date('Y-m-d H:i:s', strtotime(self::NOW.' +1 year +1 day')));

		\external\DocumentLib::cleanStructure($this->eStructure);

		$eExternalRegister = $this->getRegister($eDocument);

		$this->assertEquals(ExternalRegister::DELETED, $eExternalRegister['status'], 'le ménage écrit la ligne');
		$this->assertEquals(\Clock::datetime(), $eExternalRegister['deletedAt'], 'datée du ménage');
		$this->assertEquals(0, $eExternalRegister['files'], 'sans fichiers');

		$this->setClock(date('Y-m-d H:i:s', strtotime(self::NOW.' +2 years +2 days')));

		ExternalRegisterLib::purge();

		$this->assertTrue($this->getRegister($eDocument)->empty(), 'la ligne part douze mois après (G-4)');

	}

	public function testARefusalKeepsTheTypeItWasReadWith(): void {

		$eDocumentUntyped = $this->readDocument(['type' => NULL, 'nature' => 'devis'] + self::HEADER, []);

		$this->assertEquals(\external\Document::REFUSED, $eDocumentUntyped['status']);
		$this->assertEquals(NULL, $this->getRegister($eDocumentUntyped)['type'], 'un devis lu sans type n\'en a pas (R-3)');

		$eDocumentTyped = $this->readDocument(['type' => 'facture', 'nature' => 'devis'] + self::HEADER, [], pdf: TRUE);

		$this->assertEquals(\external\Document::REFUSED, $eDocumentTyped['status']);
		$this->assertEquals(ExternalRegister::INVOICE, $this->getRegister($eDocumentTyped)['type'], 'un devis lu comme une facture garde son type (R-3)');

		$this->setClock('2026-10-05 11:00:00');

		\selling\ExternalRegisterLib::synchronizeDocument($this->eStructure, $eDocumentTyped['id']);

		$this->assertEquals(ExternalRegister::INVOICE, $this->getRegister($eDocumentTyped)['type'], 'un geste suivant ne l\'efface pas');

		// La fiche d'un refus pour plusieurs ventes se dit d'après ce type, le document gardant celui du dépôt
		$eDocumentSeveralUntyped = $this->readDocument(['type' => NULL, 'nature' => 'plusieurs'] + self::HEADER, []);

		$this->assertEquals(\external\Document::SEVERAL, $eDocumentSeveralUntyped['refusal']);
		$this->assertEquals(\external\Document::BALANCE, $eDocumentSeveralUntyped['type'], 'le document lu sans type garde le type du dépôt');
		$eExternalRegisterUntyped = $this->getRegister($eDocumentSeveralUntyped);

		$this->assertTrue($eExternalRegisterUntyped->notEmpty(), 'la lecture écrit la ligne du refus');
		$this->assertEquals(NULL, $eExternalRegisterUntyped['type'], 'plusieurs ventes lues sans type n\'en ont pas (R-3)');

		$eDocumentSeveralTyped = $this->readDocument(['type' => 'commande', 'nature' => 'plusieurs'] + self::HEADER, []);

		$this->assertEquals(\external\Document::SEVERAL, $eDocumentSeveralTyped['refusal']);
		$this->assertEquals(ExternalRegister::ORDER, $this->getRegister($eDocumentSeveralTyped)['type'], 'plusieurs commandes gardent leur type (R-3)');

		$cDocumentSeveral = new \Collection([$eDocumentSeveralUntyped, $eDocumentSeveralTyped]);

		$this->assertEquals([$eDocumentSeveralTyped['id']], ExternalRegisterLib::getTypedByDocuments($this->eStructure, $cDocumentSeveral), 'le registre ne rend pas les seuls documents typés');
		$this->assertEquals([], ExternalRegisterLib::getTypedByDocuments(new \structure\Structure(['id' => 2147483646]), $cDocumentSeveral), 'le même numéro de document dans une autre structure n\'est pas le sien');

	}

	public function testAReadOrderIsWrittenByTheReading(): void {

		// Le produit au kilo suggéré à une ligne sans unité imprimée fait demander au contrôle de la commande
		// sa base de prix (`Line::isAmountPricing()`)
		$this->createProduct('Carotte', 'kg');

		$eDocument = $this->readDocument([
			'type' => 'commande',
			'nature' => 'vente',
			'date_livraison' => '2026-10-15',
			'total' => NULL,
			'tva' => NULL,
			'especes' => NULL,
			'hors_especes' => NULL,
		] + self::HEADER, [
			$this->getArticle('Carotte Conservation', 10.55, NULL),
		]);

		$this->assertEquals(\external\Document::ORDER, $eDocument['type']);
		$this->assertEquals(\external\Document::READ, $eDocument['status']);

		$eExternalRegister = $this->getRegister($eDocument);

		$this->assertEquals(ExternalRegister::READ, $eExternalRegister['status'], 'la lecture d\'une commande écrit la ligne');
		$this->assertEquals(ExternalRegister::ORDER, $eExternalRegister['type']);
		$this->assertEquals(\Clock::datetime(), $eExternalRegister['readAt'], 'avec les valeurs lues');

	}

	private function import(\external\Document $eDocument): Sale {

		return \external\ImportLib::import($eDocument, ['deliveredAt' => '2026-10-03'] + $this->getPaymentsInput([\payment\MethodLib::CASH => 1581.00]));

	}

	private function createCreditNote(Sale $eSale): Sale {

		$fw = new \FailWatch();

		$eSaleCredit = SaleLib::buildCreditNote(SaleLib::getById($eSale['id']), [
			'deliveredAt' => '2026-10-04',
			'preparationStatus' => Sale::CONFIRMED,
			'product' => [NULL],
			'nature' => [Item::GOOD],
			'organic' => [Item::NO],
			'qualities' => [[]],
			'name' => ['Retour'],
			'packaging' => [NULL],
			'locked' => [Item::PRICE],
			'unit' => [NULL],
			'unitPrice' => [10.00],
			'unitPriceDiscount' => [NULL],
			'number' => [1],
			'price' => [NULL],
			'vatRate' => [5.5],
		]);

		$this->assertTrue($fw->ok(), (string)$fw);

		SaleLib::creditNote($eSaleCredit);

		return $eSaleCredit;

	}

	private function getRegister(\external\Document $eDocument): ExternalRegister {

		return ExternalRegister::model()
			->select(ExternalRegister::getSelection())
			->whereStructure($this->eStructure)
			->whereDocument($eDocument['id'])
			->get();

	}

}
?>
