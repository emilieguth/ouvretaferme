<?php
namespace selling;

/**
 * Un avoir créé sur une vente facturée laisse une ligne « Création d'un avoir » dans l'historique de la facture de la
 * vente d'origine, qui désigne la vente d'avoir (portage, facture-historique-avoir, décidé le 2026-11-28).
 * Ce qui est éprouvé :
 * - la ligne porte la facture d'origine, la vente d'avoir, l'auteur, et vient avec le montant de l'avoir ;
 * - l'historique de la vente d'avoir ne la montre pas ;
 * - un avoir sur une vente qui n'est pas facturée n'écrit aucune ligne de facture ;
 * - l'avoir supprimé emporte la ligne.
 *
 * Isolation : une transaction par méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=selling file=CreditNoteInvoiceHistory
 */
class CreditNoteInvoiceHistoryTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new ItemModel();
	}

	private function createSaleWithItem(): Sale {

		$eSale = $this->createSale();
		$this->createItem($eSale, number: 2.0, unitPrice: 10.0);

		return SaleLib::getById($eSale['id']);

	}

	/**
	 * Une facture confirmée sur la vente. `InvoiceLib::generate()` fabrique le PDF et valide sa propre transaction, ce
	 * qui romprait l'isolation : la facture s'arrête à `create()`, qui la rattache déjà à la vente.
	 */
	private function createInvoice(Sale $eSale, string $status = Invoice::CONFIRMED): Invoice {

		$eInvoice = InvoiceLib::getNew($this->eStructure, Invoice::FINAL);

		$eInvoice->merge([
			'customer' => $eSale['customer'],
			'status' => $status,
			'cSale' => new \Collection([$eSale]),
			'sales' => [$eSale['id']],
			'date' => $eSale['deliveredAt'],
		]);

		InvoiceLib::create($eInvoice);

		return InvoiceLib::getById($eInvoice['id']);

	}

	/** L'avoir du premier article de la vente, à la quantité `$number` et à l'état `$preparationStatus`, tel que le panneau le poste. */
	private function createCreditNote(Sale $eSale, float $number, string $preparationStatus = Sale::DELIVERED): Sale {

		$eSale['cItem'] = ItemLib::getBySaleForCreditNote($eSale);
		$eItem = $eSale['cItem']->first();

		$input = [
			'deliveredAt' => \Clock::date(),
			'preparationStatus' => $preparationStatus,
		];

		$properties = [
			'product' => '',
			'nature' => $eItem['nature'],
			'organic' => \product\Product::NO,
			'qualities' => [],
			'name' => $eItem['name'],
			'packaging' => '',
			'locked' => Item::PRICE,
			'unit' => '',
			'unitPrice' => $eItem['unitPrice'],
			'unitPriceDiscount' => '',
			'number' => $number,
			'price' => '',
			'vatRate' => $eItem['vatRate'],
		];

		foreach($properties as $property => $value) {
			$input[$property][$eItem['id']] = $value;
		}

		$fw = new \FailWatch();

		$eSaleCreditNote = SaleLib::buildCreditNote($eSale, $input);
		SaleLib::creditNote($eSaleCreditNote);

		$this->assertTrue($fw->ok(), 'l\'avoir s\'écrit : '.json_encode($fw->get()));

		return $eSaleCreditNote;

	}

	private function getCreditNoteRows(Invoice $eInvoice): \Collection {

		return HistoryLib::getByInvoice($eInvoice)
			->find(fn(History $eHistory) => $eHistory['event']['fqn'] === 'invoice-credit-note-created');

	}

	public function testCreditNoteIsTracedOnInvoice(): void {

		$eSale = $this->createSaleWithItem();
		$eInvoice = $this->createInvoice($eSale);

		$eSaleCreditNote = $this->createCreditNote(SaleLib::getById($eSale['id']), 1.0);

		$cHistory = $this->getCreditNoteRows($eInvoice);

		if($this->assertEquals(1, $cHistory->count(), 'une ligne « Création d\'un avoir » dans l\'historique de la facture') === FALSE) {
			return;
		}

		$eHistory = $cHistory->first();

		$this->assertTrue($eHistory['sale']->is($eSaleCreditNote), 'la ligne désigne la vente d\'avoir');
		$this->assertEquals(-10.0, (float)$eHistory['sale']['priceIncludingVat'], 'la ligne vient avec le montant de l\'avoir, un article à 10 €');

		$eHistoryRead = History::model()
			->select(['source', 'invoice', 'user'])
			->whereId($eHistory['id'])
			->get();

		$this->assertEquals(History::INVOICE, $eHistoryRead['source'], 'la ligne appartient à la facture');
		$this->assertTrue($eHistoryRead['invoice']->is($eInvoice), 'la ligne est celle de la facture d\'origine');
		$this->assertTrue($eHistoryRead['user']->is(\user\ConnectionLib::getOnline()), 'la ligne est signée du compte connecté');

		$this->assertFalse(
			HistoryLib::getBySale($eSaleCreditNote)->contains(fn(History $eHistory) => $eHistory['event']['fqn'] === 'invoice-credit-note-created'),
			'l\'historique de la vente d\'avoir ne montre pas la ligne de la facture'
		);

	}

	/**
	 * L'avoir nomme la facture de sa vente d'origine (`InvoiceLib::getCorrectedBySales()`), que sa création, sa fiche et le
	 * BT-25 du document électronique lisent, sauf quand c'est un proforma : sans valeur légale, aucun avoir ne le corrige.
	 */
	public function testProformaIsNotCorrected(): void {

		$eSale = $this->createSaleWithItem();
		$eInvoice = $this->createInvoice($eSale);
		$eSaleCreditNote = $this->createCreditNote(SaleLib::getById($eSale['id']), 1.0);

		$this->assertEquals([$eInvoice['id']], InvoiceLib::getCorrectedBySales([$eSaleCreditNote['id']])->getIds(), 'la facture confirmée est corrigée');

		$eSale = $this->createSaleWithItem();
		$this->createInvoice($eSale, Invoice::DRAFT);
		$eSaleCreditNote = $this->createCreditNote(SaleLib::getById($eSale['id']), 1.0);

		$this->assertEquals([], InvoiceLib::getCorrectedBySales([$eSaleCreditNote['id']])->getIds(), 'un proforma n\'est pas une facture corrigée');

	}

	/**
	 * L'échéance d'une facture d'avoir est facultative, et celle que la création reçoit est gardée (étape `dueDate.credit`
	 * de `Invoice::properties()`, décidé le 2026-11-30).
	 */
	public function testCreditNoteKeepsDueDate(): void {

		$eSale = $this->createSaleWithItem();
		$eSaleCreditNote = $this->createCreditNote(SaleLib::getById($eSale['id']), 1.0);

		foreach([\Clock::date() => \Clock::date(), '' => NULL] as $input => $expected) {

			$eInvoice = InvoiceLib::getNew($this->eStructure, Invoice::FINAL);
			$eInvoice['customer'] = $eSaleCreditNote['customer'];

			$fw = new \FailWatch();

			$eInvoice->build(['sales', 'date', 'dueDate'], [
				'sales' => [$eSaleCreditNote['id']],
				'date' => \Clock::date(),
				'dueDate' => $input,
			], new \PropertyList('create'));

			$this->assertTrue($fw->ok(), 'l\'avoir se construit avec l\'échéance « '.$input.' » : '.json_encode($fw->get()));
			$this->assertEquals($expected, $eInvoice['dueDate'], 'l\'échéance « '.$input.' » de l\'avoir est gardée');

		}

	}

	/**
	 * « Facturer un client » pré-remplit l'échéance du délai de la configuration avant de savoir si la sélection fait un
	 * avoir, et poste `dueDateEntered` à 0 tant que l'échéance n'est pas saisie : un avoir n'en garde alors aucune
	 * (décidé le 2026-11-30). Une facture ordinaire garde l'échéance pré-remplie.
	 */
	public function testCreditNoteDropsPrefilledDueDate(): void {

		$eSale = $this->createSaleWithItem();
		$eSaleCreditNote = $this->createCreditNote(SaleLib::getById($eSale['id']), 1.0);
		$eSaleOrdinary = $this->createSaleWithItem();

		$build = function(Sale $eSale, string $entered): ?string {

			$eInvoice = InvoiceLib::getNew($this->eStructure, Invoice::FINAL);
			$eInvoice['customer'] = $eSale['customer'];

			$_POST['dueDateEntered'] = $entered;

			$fw = new \FailWatch();

			$eInvoice->build(['sales', 'date', 'dueDate'], [
				'sales' => [$eSale['id']],
				'date' => \Clock::date(),
				'dueDate' => '2026-12-30',
			], new \PropertyList('create'));

			unset($_POST['dueDateEntered']);

			$this->assertTrue($fw->ok(), 'la facture se construit : '.json_encode($fw->get()));

			return $eInvoice['dueDate'];

		};

		$this->assertEquals(NULL, $build($eSaleCreditNote, '0'), 'un avoir ne garde pas l\'échéance pré-remplie par la configuration');
		$this->assertEquals('2026-12-30', $build($eSaleCreditNote, '1'), 'un avoir garde l\'échéance saisie');
		$this->assertEquals('2026-12-30', $build($eSaleOrdinary, '0'), 'une facture ordinaire garde l\'échéance pré-remplie');

	}

	/**
	 * Le champ d'échéance de la création d'une facture d'avoir est vide, sans le délai de la configuration que le script
	 * y recalculerait ; celui d'une facture ordinaire le reprend (`InvoiceUi::getGenerateBody()`, décidé le 2026-11-30).
	 */
	public function testCreditNoteDueDateIsNotPrefilled(): void {

		ConfigurationLib::updateProperty($this->eStructure, 'invoiceDue', TRUE);
		ConfigurationLib::updateProperty($this->eStructure, 'invoiceDueDays', 30);

		$eSale = $this->createSaleWithItem();

		$read = function(bool $creditNote) use($eSale): array {

			$eInvoice = InvoiceLib::getNew($this->eStructure, Invoice::FINAL);
			$eInvoice->merge([
				'customer' => $eSale['customer'],
				'date' => '2026-11-30',
				'lastDate' => NULL,
			]);

			$html = new InvoiceUi()->getGenerateBody($eInvoice, '/selling/invoice:doCreate', creditNote: $creditNote);

			$this->assertEquals(1, preg_match('/<input[^>]*name="dueDate"[^>]*>/', $html, $match), 'le champ d\'échéance est là');

			return [
				preg_match('/value="([^"]*)"/', $match[0], $value) ? $value[1] : '',
				str_contains($match[0], 'data-due-days'),
				preg_match('/\srequired[\s=>]/', $match[0]) === 1,
				preg_match('/<input[^>]*name="dueDateEntered"[^>]*value="0"/', $html) === 1,
			];

		};

		$this->assertEquals(['2026-12-30', TRUE, TRUE, TRUE], $read(FALSE), 'une facture ordinaire reprend le délai de la configuration, demande son échéance et dit qu\'elle n\'est pas encore saisie');
		$this->assertEquals(['', FALSE, FALSE, FALSE], $read(TRUE), 'une facture d\'avoir n\'a pas d\'échéance pré-remplie et peut partir sans');

		// À la régénération d'une facture d'avoir sans échéance, le champ reste vide et facultatif
		$eSaleCreditNote = $this->createCreditNote(SaleLib::getById($eSale['id']), 1.0);
		$eInvoice = $this->createInvoice(SaleLib::getById($eSaleCreditNote['id']));
		$eInvoice['structure'] = $this->eStructure;

		$html = new InvoiceUi()->regenerate($eInvoice)->body;

		$this->assertEquals(1, preg_match('/<input[^>]*name="dueDate"[^>]*>/', $html, $match), 'le champ d\'échéance est là à la régénération');
		$this->assertEquals(0, preg_match('/\srequired[\s=>]/', $match[0]), 'une facture d\'avoir se régénère sans échéance');

	}

	/**
	 * La facturation mensuelle construit une échéance commune à toutes les factures du mois, que son formulaire pré-remplit
	 * du délai de la configuration : la facture d'un client dont les ventes font un avoir part sans échéance, même saisie
	 * (`InvoiceLib::buildCollectionForInvoice()`, décidé le 2026-11-30). Hors de la facturation mensuelle, un avoir garde
	 * l'échéance saisie. Les conditions de paiement suivent la même règle (décidé le 2026-12-10).
	 */
	public function testMonthlyCreditNoteHasNoDueDate(): void {

		$eSale = $this->createSaleWithItem();
		$eSaleCreditNote = $this->createCreditNote(SaleLib::getById($eSale['id']), 1.0);
		$eSaleOrdinary = $this->createSaleWithItem();

		// Comme `doCreateMonthly` : l'échéance sans les ventes, puis une facture par liste de ventes
		$build = function(array $sales, ?string $entered): \Collection {

			if($entered !== NULL) {
				$_POST['dueDateEntered'] = $entered;
			}

			$eInvoiceBase = new Invoice(['structure' => $this->eStructure]);

			$fw = new \FailWatch();

			$eInvoiceBase->build(['date', 'dueDate', 'paymentCondition', 'status'], [
				'date' => \Clock::date(),
				'dueDate' => '2026-12-30',
				'paymentCondition' => '<p>Texte du décor</p>',
				'status' => Invoice::CONFIRMED,
			]);

			$cInvoice = InvoiceLib::buildCollectionForInvoice($this->eStructure, $eInvoiceBase, $sales);

			unset($_POST['dueDateEntered']);

			$this->assertTrue($fw->ok(), 'les factures du mois se construisent : '.json_encode($fw->get()));

			return $cInvoice;

		};

		foreach(['0', '1', NULL] as $entered) {

			// Un même envoi : l'avoir d'un client, la facture ordinaire d'un autre
			$cInvoice = $build([(string)$eSaleCreditNote['id'], (string)$eSaleOrdinary['id']], $entered);

			$this->assertEquals(NULL, $cInvoice->find(fn(Invoice $eInvoice) => $eInvoice['cSale']->first()['id'] === $eSaleCreditNote['id'])->first()['dueDate'], 'un avoir du mois part sans échéance (dueDateEntered '.var_export($entered, TRUE).')');
			$this->assertEquals(NULL, $cInvoice->find(fn(Invoice $eInvoice) => $eInvoice['cSale']->first()->is($eSaleCreditNote))->first()['paymentCondition'], 'et sans conditions de paiement');
			$this->assertEquals('Texte du décor', strip_tags($cInvoice->find(fn(Invoice $eInvoice) => $eInvoice['cSale']->first()->is($eSaleOrdinary))->first()['paymentCondition']), 'la facture ordinaire garde les siennes');
			$this->assertEquals('2026-12-30', $cInvoice->find(fn(Invoice $eInvoice) => $eInvoice['cSale']->first()['id'] === $eSaleOrdinary['id'])->first()['dueDate'], 'la facture ordinaire du même envoi garde l\'échéance (dueDateEntered '.var_export($entered, TRUE).')');

		}

		// Hors de la facturation mensuelle, l'étape `dueDate.credit` garde l'échéance saisie d'un avoir
		$_POST['dueDateEntered'] = '1';

		$eInvoice = InvoiceLib::getNew($this->eStructure, Invoice::FINAL);
		$eInvoice['customer'] = $eSaleCreditNote['customer'];

		$fw = new \FailWatch();

		$eInvoice->build(['sales', 'date', 'dueDate'], [
			'sales' => [$eSaleCreditNote['id']],
			'date' => \Clock::date(),
			'dueDate' => '2026-12-30',
		], new \PropertyList('create'));

		unset($_POST['dueDateEntered']);

		$this->assertTrue($fw->ok(), 'l\'avoir se construit : '.json_encode($fw->get()));
		$this->assertEquals('2026-12-30', $eInvoice['dueDate'], 'un avoir hors facturation mensuelle garde l\'échéance saisie');

	}

	/**
	 * « Facturer un client » pré-remplit les conditions de la configuration et poste `paymentConditionEntered` à 0 tant que
	 * le vendeur n'a rien écrit pour un avoir : l'avoir n'en garde alors aucune (étape `paymentCondition.credit` de
	 * `Invoice::properties()`, décidé le 2026-12-10). Absent, comme par l'API, le texte reçu est gardé.
	 */
	public function testCreditNoteDropsPrefilledPaymentCondition(): void {

		$eSaleOrdinary = $this->createSaleWithItem();
		$eSaleCreditNote = $this->createCreditNote($this->createSaleWithItem(), 1.0);

		$build = function(Sale $eSale, ?string $entered): ?string {

			$eInvoice = InvoiceLib::getNew($this->eStructure, Invoice::FINAL);
			$eInvoice['customer'] = $eSale['customer'];

			if($entered !== NULL) {
				$_POST['paymentConditionEntered'] = $entered;
			}

			$fw = new \FailWatch();

			$eInvoice->build(['sales', 'date', 'dueDate', 'paymentCondition'], [
				'sales' => [$eSale['id']],
				'date' => \Clock::date(),
				'dueDate' => \Clock::date(),
				'paymentCondition' => '<p>Texte du décor</p>',
			], new \PropertyList('create'));

			unset($_POST['paymentConditionEntered']);

			$this->assertTrue($fw->ok(), 'la facture se construit : '.json_encode($fw->get()));

			return ($eInvoice['paymentCondition'] === NULL) ? NULL : strip_tags($eInvoice['paymentCondition']);

		};

		$this->assertEquals(NULL, $build($eSaleCreditNote, '0'), 'un avoir ne garde pas les conditions pré-remplies');
		$this->assertEquals('Texte du décor', $build($eSaleCreditNote, '1'), 'un avoir garde celles que le vendeur a écrites');
		$this->assertEquals('Texte du décor', $build($eSaleCreditNote, NULL), 'et celles que l\'API envoie');
		$this->assertEquals('Texte du décor', $build($eSaleOrdinary, '0'), 'une facture ordinaire garde les conditions pré-remplies');

		Sale::model()->update($eSaleOrdinary, ['priceExcludingVat' => 0.0]);

		$this->assertEquals('Texte du décor', $build($eSaleOrdinary, '0'), 'une facture au total nul aussi');

	}

	/**
	 * Le témoin et le brouillon des conditions de paiement selon le formulaire : « Facturer un client » et la facture d'une
	 * vente portent le témoin et rangent le brouillon sous le client ; l'avoir créé depuis sa vente et la facture recréée
	 * après un refus gardent leur texte, sans témoin, et le brouillon laissé par une autre facture du client n'y revient pas.
	 */
	public function testPaymentConditionForm(): void {

		$eSale = $this->createSaleWithItem();
		$eInvoiceCanceled = $this->createInvoice($eSale);
		$eSaleCreditNote = SaleLib::getById($this->createCreditNote(SaleLib::getById($eSale['id']), 1.0)['id']);
		$eCustomer = $eSale['customer'];

		$eSale['cInvoiceCorrected'] = new \Collection();
		$eSaleCreditNote['cInvoiceCorrected'] = new \Collection();

		$getNew = fn(): Invoice => InvoiceLib::getNew($this->eStructure, Invoice::FINAL)->merge(['customer' => $eCustomer]);

		$read = function(\Panel $panel): array {

			preg_match('/<div[^>]*data-draft="selling-Invoice-paymentCondition-([^"]*)"[^>]*>/', $panel->body, $match);

			$this->assertTrue(str_contains($match[0] ?? '', 'data-draft-fields="paymentConditionEntered"'), 'le brouillon emporte le témoin');

			return [
				preg_match('/<input[^>]*name="paymentConditionEntered"[^>]*value="0"/', $panel->body) === 1,
				$match[1] ?? NULL,
			];

		};

		$eInvoiceRecreated = $getNew();
		InvoiceLib::prepareFromCanceled($eInvoiceRecreated, $eInvoiceCanceled);

		$in = 'in-selling-Customer-'.$eCustomer['id'];

		$this->assertEquals([TRUE, $in], $read(new InvoiceUi()->createCollection($getNew(), new \Collection(), new \Collection([$eSale]), 90)), '« Facturer un client »');
		$this->assertEquals([TRUE, $in], $read(new InvoiceUi()->create($getNew(), $eSale, new \Collection())), 'la facture d\'une vente');
		$this->assertEquals([FALSE, 'in-selling-Sale-'.$eSaleCreditNote['id']], $read(new InvoiceUi()->create($getNew(), $eSaleCreditNote, new \Collection())), 'l\'avoir créé depuis sa vente');
		$this->assertEquals([FALSE, 'in-selling-Invoice-'.$eInvoiceCanceled['id']], $read(new InvoiceUi()->createCollection($eInvoiceRecreated, new \Collection([$eSale]), new \Collection(), 90)), 'la facture recréée');

		$eInvoiceCreditNote = $this->createInvoice($eSaleCreditNote);
		$eInvoiceCreditNote['structure'] = $this->eStructure;

		$this->assertEquals([FALSE, (string)$eInvoiceCreditNote['id']], $read(new InvoiceUi()->regenerate($eInvoiceCreditNote)), '« Modifier » un avoir');

	}

	/**
	 * Le XML d'un avoir garde l'indemnité (PMT), les pénalités (PMD) et l'escompte (AAB), que BR-FR-05 demande sans
	 * condition de type, pour un professionnel comme pour un particulier, dont le PDF ne les imprime plus. Sans échéance, il
	 * se construit sans BT-9.
	 */
	public function testXmlKeepsPaymentNotes(): void {

		foreach([$this->getCustomer(), $this->getCustomerPro()] as $eCustomer) {

			// L'adresse que le XML exige (BR-11), que le client du décor n'a pas
			Customer::model()->update($eCustomer, [
				'invoiceStreet1' => '1 rue du décor',
				'invoicePostcode' => '63000',
				'invoiceCity' => 'Clermont-Ferrand',
			]);

			$eSale = $this->createSale($eCustomer);
			$this->createItem($eSale, number: 2.0, unitPrice: 10.0);
			$eInvoice = $this->createInvoice(SaleLib::getById($eSale['id']));
			InvoiceLib::associateDocument($eInvoice);

			$eInvoiceCreditNote = $this->createInvoice(SaleLib::getById($this->createCreditNote(SaleLib::getById($eSale['id']), 1.0)['id']));
			InvoiceLib::associateDocument($eInvoiceCreditNote);

			$arguments = new \ReflectionMethod(InvoicingLib::class, 'getForElectronicInvoice')->invoke(NULL, InvoiceLib::getById($eInvoiceCreditNote['id']));

			$xml = new \invoicing\CiiBuilderLib(...$arguments)->build();

			preg_match_all('#<ram:SubjectCode>(PMT|PMD|AAB)</ram:SubjectCode>#', $xml, $matches);
			sort($matches[1]);

			$this->assertEquals(['AAB', 'PMD', 'PMT'], $matches[1], 'Factur-X d\'un avoir, '.$eCustomer['type']);
			$this->assertFalse(str_contains($xml, 'DueDateDateTime'), 'sans échéance, '.$eCustomer['type']);

			// L'UBL, dont l'adresse électronique du vendeur manque au décor, écrit les mêmes notes
			$this->assertEquals([], array_diff(['PMT', 'PMD', 'AAB'], array_keys(array_filter(\invoicing\UblBuilderLib::getNotes(...$arguments)))), 'UBL, '.$eCustomer['type']);

		}

	}

	public function testUninvoicedSaleWritesNoInvoiceRow(): void {

		$eSale = $this->createSaleWithItem();

		$eSaleCreditNote = $this->createCreditNote($eSale, 1.0);

		$this->assertFalse(
			History::model()
				->whereSource(History::INVOICE)
				->whereSale($eSaleCreditNote)
				->exists(),
			'un avoir sur une vente non facturée n\'écrit aucune ligne de facture'
		);

	}

	public function testDeletedCreditNoteRemovesRow(): void {

		$eSale = $this->createSaleWithItem();
		$eInvoice = $this->createInvoice($eSale);

		$eSaleCreditNote = $this->createCreditNote(SaleLib::getById($eSale['id']), 1.0, Sale::DRAFT);

		$eSaleCreditNote = SaleLib::getById($eSaleCreditNote['id']);

		$this->assertEquals(1, $this->getCreditNoteRows($eInvoice)->count(), 'l\'avoir en brouillon a sa ligne dans l\'historique de la facture');

		if($this->assertDecorPresent($eSaleCreditNote->acceptDelete(), 'l\'avoir en brouillon, sans facture ni règlement, se supprime') === FALSE) {
			return;
		}

		SaleLib::delete($eSaleCreditNote);

		$this->assertEquals(0, $this->getCreditNoteRows($eInvoice)->count(), 'l\'avoir supprimé emporte sa ligne dans l\'historique de la facture');

	}

}
?>
