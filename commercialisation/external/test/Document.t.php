<?php
namespace external;

/**
 * Les gestes de la fiche d'un document (bouts 2b et 3b) : déposer de nouveau en gardant des photos
 * (E-c, E-e), les deux refus que `build()` porte sur le client et la date (R-24b, R-33), l'émetteur à
 * confirmer (CL-83) et le client créé depuis la facture (v6).
 *
 * Lancement : dev/test package=external file=Document
 */
class DocumentTest extends ImportFixtureTest {

	/**
	 * « Ajouter une photo » redépose le ticket avec les photos gardées, avant la nouvelle, abandonne
	 * l'ancien dans la même transaction et supprime ses photos.
	 */
	public function testReplace(): void {

		$this->setClock(self::NOW);

		$eDocumentOld = $this->createDocument();

		$cFileOld = FileLib::getByDocument($eDocumentOld);
		$this->assertEquals(3, $cFileOld->count());

		$hashesOld = $cFileOld->getColumn('hash');

		$keep = array_slice($cFileOld->getIds(), 0, 2);

		$fw = new \FailWatch();

		$eDocument = new Document([
			'customer' => $this->getCustomer(),
		]);

		$cFile = new \Collection([FileLib::build(base64_decode(self::PNG), 0)]);

		// Un id qui n'est pas une photo du ticket remplacé est ignoré
		DocumentLib::create($eDocument, $cFile, $eDocumentOld, array_merge($keep, [0]));

		$this->assertTrue($fw->ok(), (string)$fw);

		$this->assertEquals(Document::ABANDONED, $this->getDocument($eDocumentOld)['status'], 'l\'ancien ticket est abandonné');
		$this->assertEquals(Document::READING, $this->getDocument($eDocument)['status']);

		$cFileNew = FileLib::getByDocument($eDocument);

		$this->assertEquals(3, $cFileNew->count(), 'deux photos gardées et une nouvelle');
		$this->assertEquals([0, 1, 2], array_values($cFileNew->getColumn('position')));
		$this->assertEquals(0, FileLib::getByDocument($eDocumentOld)->count(), 'les photos du ticket remplacé sont supprimées');
		$this->assertEquals(3, FileLib::getByDocument($eDocument, withContent: TRUE)->find(fn(File $eFile) => $eFile['content'] !== '')->count(), 'les photos gardées survivent à la suppression des originales');

		$getActive = fn(array $hashes) => \media\Media::model()
			->whereType('external-file')
			->whereHash('IN', $hashes)
			->whereStatus(\media\Media::ACTIVE)
			->count();

		$this->assertEquals(0, $getActive($hashesOld), 'les médias du ticket remplacé sont effacés');
		$this->assertEquals(3, $getActive($cFileNew->getColumn('hash')), 'ceux des photos gardées restent');

		// Un ticket abandonné ne se remplace plus : rien n'est déposé
		$fw = new \FailWatch();

		DocumentLib::create(new Document(['customer' => $this->getCustomer()]), new \Collection([FileLib::build(base64_decode(self::PNG), 0)]), $eDocumentOld);

		$this->assertTrue($fw->has('Document::status'), (string)$fw);

	}

	/**
	 * Au-dessus de la liste des ventes n'attendent que les tickets pas encore importés (P) : en lecture,
	 * illisibles ou lus, ces derniers avec de quoi dire leur état. La vente importée retrouve son ticket
	 * (R-31), une autre vente aucun.
	 */
	public function testWaitingAndSale(): void {

		$this->setClock(self::NOW);

		$eDocumentRead = $this->createDocument();
		$eDocumentImported = $this->createDocument(header: ['rapport' => '20261003002'] + self::HEADER);
		$eDocumentAbandoned = $this->createDocument(header: ['rapport' => '20261003003'] + self::HEADER);

		$eDocumentReading = new Document(['customer' => $this->getCustomer()]);
		DocumentLib::create($eDocumentReading, new \Collection([FileLib::build(base64_decode(self::PNG), 0)]));

		$eSale = ImportLib::import($eDocumentImported, ['deliveredAt' => '2026-10-03'] + $this->getPaymentsInput([\payment\MethodLib::CASH => 1581.00]));
		DocumentLib::abandon($eDocumentAbandoned);

		$cDocument = DocumentLib::getWaiting($this->eStructure);
		$ids = $cDocument->getIds();

		$this->assertTrue(in_array($eDocumentRead['id'], $ids), 'le ticket lu attend');
		$this->assertTrue(in_array($eDocumentReading['id'], $ids), 'le ticket en lecture attend');
		$this->assertFalse(in_array($eDocumentImported['id'], $ids), 'le ticket importé n\'attend plus');
		$this->assertFalse(in_array($eDocumentAbandoned['id'], $ids), 'le ticket abandonné n\'attend plus');

		$cDocumentStatus = DocumentLib::getStatusByIds([$eDocumentRead['id'], $eDocumentReading['id']]);
		$this->assertEquals(Document::READ, $cDocumentStatus[$eDocumentRead['id']]['status'], 'la surveillance lit le statut du ticket lu');
		$this->assertEquals(Document::READING, $cDocumentStatus[$eDocumentReading['id']]['status'], 'et celui du ticket en lecture');

		$eDocumentWaiting = $cDocument->find(fn(Document $eDocument) => $eDocument->is($eDocumentRead), limit: 1);
		$eDocumentWaitingReading = $cDocument->find(fn(Document $eDocument) => $eDocument->is($eDocumentReading), limit: 1);

		$this->assertFalse($eDocumentWaiting['control']['unread'], 'le ticket lu porte son contrôle');
		$this->assertTrue($eDocumentWaiting['eDocumentDuplicate']->empty(), 'et son doublon');
		$this->assertFalse($eDocumentWaitingReading->offsetExists('control'), 'un ticket en lecture n\'a rien à contrôler');

		$stateReady = new DocumentUi()->getState($eDocumentWaiting);

		$eDocumentWaiting['date'] = NULL;
		$this->assertDiffer($stateReady, new DocumentUi()->getState($eDocumentWaiting), 'le ticket qui attend un choix ne se dit pas comme celui que seul le bouton sépare de l\'import');

		$html = new DocumentUi()->getWaitingTable($cDocument);
		$this->assertTrue(str_contains($html, 'id="external-waiting-'.$eDocumentReading['id'].'"') and str_contains($html, 'data-reading="'.$eDocumentReading['id'].'"'), 'le ticket en lecture se remplace par son identifiant et se surveille');
		$this->assertTrue(str_contains($html, 'ExternalRead.watchWaiting(this, \''.DocumentUi::route('/external/document:checkWaiting').'\')'), 'la liste qui porte un ticket en lecture se met à jour à la fin de la lecture');
		$this->assertFalse(str_contains(new DocumentUi()->getWaitingRow($eDocumentWaiting), 'data-reading'), 'un ticket lu ne se surveille plus');

		$html = new DocumentUi()->getWaitingTable($cDocument->find(fn(Document $eDocument) => $eDocument['status'] !== Document::READING));
		$this->assertFalse(str_contains($html, 'watchWaiting'), 'une liste sans ticket en lecture ne surveille rien');

		$eDocumentWaitingReading['cFile'] = FileLib::getByDocument($eDocumentReading);
		$html = new DocumentUi()->display($eDocumentWaitingReading);
		$this->assertTrue(str_contains($html, attr('onrender', 'ExternalRead.watch(this, \''.DocumentUi::route('/external/document:check', $eDocumentReading).'\')')), 'la fiche d\'un ticket en lecture se recharge à la fin de la lecture');

		$this->assertEquals($eDocumentImported['id'], DocumentLib::getBySale($eSale)['id'], 'la vente importée retrouve son ticket');
		$this->assertTrue(DocumentLib::getBySale(new \selling\Sale(['id' => $eSale['id'] + 1]))->empty(), 'une autre vente n\'en a aucun');

	}

	/**
	 * L'original d'une vente importée (R-56) : le PDF d'une facture, aucun pour une facture en photos ni
	 * pour un ticket même déposé en PDF. La liste des ventes reçoit le document de chaque vente
	 * importée, avec son original, et un document vide pour une vente importée avant le lot 3 ou une
	 * vente ordinaire (R-51).
	 */
	public function testOriginalAndSales(): void {

		$this->setClock(self::NOW);

		$eDocumentInvoice = $this->createWithFiles(Document::INVOICE, [self::PDF]);
		$eDocumentPhotos = $this->createWithFiles(Document::INVOICE, [base64_decode(self::PNG), base64_decode(self::PNG)]);
		$eDocumentReceipt = $this->createWithFiles(Document::RECEIPT, [self::PDF]);

		$eFileOriginal = FileLib::getOriginal($eDocumentInvoice);

		$this->assertEquals(FileLib::getByDocument($eDocumentInvoice)->first()['id'], $eFileOriginal['id'], 'le PDF de la facture');
		$this->assertTrue(FileLib::getOriginal($eDocumentPhotos)->empty(), 'une facture en photos n\'a pas d\'original');
		$this->assertFalse($eFileOriginal->offsetExists('content'), 'le contenu ne se lit que dans la route');
		$this->assertTrue(FileLib::getOriginal($eDocumentReceipt)->empty(), 'un ticket de caisse en PDF n\'a pas d\'original');

		$eSaleBalance = ImportLib::import($this->createDocument(), ['deliveredAt' => '2026-10-03'] + $this->getPaymentsInput([\payment\MethodLib::CASH => 1581.00]));
		$eSaleBalance = \selling\SaleLib::getById($eSaleBalance['id']);

		// Décor : une seconde vente importée d'un ticket, dont la facture prend la place par
		// `DocumentLib::update()` sans `build()` ni import. L'import d'une facture est éprouvé par
		// `Import.t.php` ; seule la lecture de la liste l'est ici
		$eDocumentSecond = $this->createDocument(header: ['rapport' => '20261003002'] + self::HEADER);
		$eSaleInvoice = ImportLib::import($eDocumentSecond, ['deliveredAt' => '2026-10-03'] + $this->getPaymentsInput([\payment\MethodLib::CASH => 1581.00]));
		$eSaleInvoice = \selling\SaleLib::getById($eSaleInvoice['id']);

		$eDocumentSecond = $this->getDocument($eDocumentSecond);
		$eDocumentSecond['sale'] = new \selling\Sale();
		DocumentLib::update($eDocumentSecond, ['sale']);

		$eDocumentInvoice['sale'] = $eSaleInvoice;
		DocumentLib::update($eDocumentInvoice, ['sale']);

		$eSaleWithout = new \selling\Sale(['id' => $eSaleBalance['id'] + 1000000, 'imported' => TRUE]);
		$eSaleOrdinary = new \selling\Sale(['id' => $eSaleBalance['id'] + 1000001, 'imported' => FALSE]);

		$cSale = new \Collection([$eSaleBalance, $eSaleInvoice, $eSaleWithout, $eSaleOrdinary]);

		DocumentLib::fillSales($this->eStructure, $cSale);

		$this->assertEquals(Document::BALANCE, $eSaleBalance['eDocument']['type'], 'le ticket de balance de sa vente');
		$this->assertTrue($eSaleBalance['eDocument']['eFileOriginal']->empty(), 'un ticket n\'a pas d\'original');
		$this->assertEquals(Document::INVOICE, $eSaleInvoice['eDocument']['type'], 'la facture de sa vente');
		$this->assertEquals($eFileOriginal['id'], $eSaleInvoice['eDocument']['eFileOriginal']['id'], 'et son original');
		$this->assertTrue($eSaleWithout['eDocument']->empty(), 'une vente importée avant le lot 3 n\'a pas de document');
		$this->assertTrue($eSaleOrdinary['eDocument']->empty(), 'une vente ordinaire non plus');

		$this->assertEquals($eFileOriginal['id'], DocumentLib::getBySale($eSaleInvoice)['eFileOriginal']['id'], 'la page de la vente lit la même règle');

	}

	/**
	 * Un document déposé avec ces fichiers, puis typé comme si la lecture l'avait reconnu.
	 */
	private function createWithFiles(string $type, array $contents): Document {

		$eDocument = new Document(['customer' => $this->getCustomer()]);

		$cFile = new \Collection();

		foreach($contents as $position => $content) {
			$cFile[] = FileLib::build($content, $position);
		}

		DocumentLib::create($eDocument, $cFile);

		// Décor : le type posé par `DocumentLib::update()` sans `build()`, comme la lecture l'aurait rendu
		$eDocument['type'] = $type;
		DocumentLib::update($eDocument, ['type']);

		return $this->getDocument($eDocument);

	}

	/**
	 * Sur un ticket lu qui a encaissé de la TVA, un client exonéré se refuse au changement de client,
	 * sous le champ (S10, E2). Un ticket en lecture n'a pas encore de lignes : le refus attendra l'import.
	 */
	public function testCustomerExempt(): void {

		$this->setClock(self::NOW);

		$eCustomer = $this->createCustomer(\selling\Customer::PRO, NULL, vatApplication: \selling\Customer::INTRACOM);

		$eDocument = $this->createDocument();

		$fw = new \FailWatch();

		$eDocument->build(['customer'], ['customer' => $eCustomer['id']]);

		$this->assertTrue($fw->has('Document::customer.exempt'), (string)$fw);

		$fw = new \FailWatch();

		$eDocument = new Document(['status' => Document::READING]);
		$eDocument->build(['customer'], ['customer' => $eCustomer['id']]);

		$this->assertTrue($fw->ok(), 'en lecture : '.$fw);

	}

	/**
	 * La carte de l'émetteur (v1, CL-83) : « Oui, c'est ma structure » le confirme, « Non, c'est un
	 * achat » refuse la facture et efface ses lignes, en gardant `sellerConfirmed` à FALSE (r1b). Le
	 * second clic, venu d'un écran resté ouvert, ne fait rien.
	 */
	public function testSeller(): void {

		$this->setClock(self::NOW);

		$eDocument = $this->readDocument(['type' => 'facture', 'numero' => 'F-2026-40'], [$this->getArticle('Carottes', 1581.00, 5.5)], pdf: TRUE);

		$this->assertEquals(FALSE, $eDocument['sellerConfirmed'], 'une facture sans émetteur lisible');
		$this->assertTrue($eDocument->acceptSeller());

		DocumentLib::confirmSeller($eDocument);

		$eDocument = $this->getDocument($eDocument);

		$this->assertEquals(TRUE, $eDocument['sellerConfirmed']);
		$this->assertEquals(Document::READ, $eDocument['status']);
		$this->assertFalse($eDocument->acceptSeller(), 'confirmé, l\'émetteur ne se redemande pas');
		$this->assertTrue($this->isUnsupported(fn() => DocumentLib::confirmSeller($eDocument)), 'le second clic');

		$eDocument = $this->readDocument(['type' => 'facture', 'numero' => 'F-2026-41'], [$this->getArticle('Carottes', 1581.00, 5.5)], pdf: TRUE);
		$eDocumentStale = clone $eDocument;

		DocumentLib::refuseSeller($eDocument);

		$eDocument = $this->getDocument($eDocument);

		$this->assertEquals(Document::REFUSED, $eDocument['status']);
		$this->assertEquals(Document::PURCHASE, $eDocument['refusal']);
		$this->assertEquals(FALSE, $eDocument['sellerConfirmed'], 'le refus déclaré se distingue de celui de la lecture');
		$this->assertEquals(0, LineLib::getByDocument($eDocument)->count(), 'rien ne s\'importera');
		$this->assertTrue($this->isUnsupported(fn() => DocumentLib::refuseSeller($eDocumentStale)), 'le second clic, relu sous verrou');
		$this->assertTrue($this->isUnsupported(fn() => DocumentLib::confirmSeller($eDocumentStale)), 'une confirmation après le refus');

		$this->assertFalse($this->createDocument()->acceptSeller(), 'un ticket n\'a pas d\'émetteur à confirmer');

	}

	/**
	 * « Créer ce client » (v6) : le formulaire du client se pré-remplit de ce que la facture imprime,
	 * le SIRET seulement sur quatorze chiffres, le SIREN seul étant dit sous le champ. Le client créé
	 * se rattache au document par le même `build()` que la carte.
	 */
	public function testFillCustomer(): void {

		$this->setClock(self::NOW);

		$eDocument = $this->readDocument([
			'type' => 'facture',
			'client' => ['nom' => 'Épicerie du coin', 'siren' => '000 000 018', 'tva' => 'FR66000000018', 'adresse' => '1 rue Haute', 'code_postal' => '43000', 'ville' => 'Le Puy-en-Velay', 'email' => 'epicerie@example.org'],
		], [$this->getArticle('Carottes', 1581.00, 5.5)], pdf: TRUE);

		$eCustomer = new \selling\Customer();
		DocumentLib::fillCustomer($eDocument, $eCustomer);

		$this->assertEquals(\selling\Customer::PRO, $eCustomer['type']);
		$this->assertEquals('Épicerie du coin', $eCustomer['commercialName']);
		$this->assertEquals('1 rue Haute', $eCustomer['invoiceStreet1']);
		$this->assertEquals('43000', $eCustomer['invoicePostcode']);
		$this->assertEquals('Le Puy-en-Velay', $eCustomer['invoiceCity']);
		$this->assertEquals('FR66000000018', $eCustomer['vatNumber']);
		$this->assertEquals('epicerie@example.org', $eCustomer['email']);
		$this->assertEquals(NULL, $eCustomer['siret'], 'un SIREN ne remplit pas le SIRET');
		$this->assertEquals('000000018', $eCustomer['sirenPrinted'], 'il se dit sous le champ');

		$eCustomerCreated = $this->createCustomer(\selling\Customer::PRO, NULL);

		$fw = new \FailWatch();

		$eDocument->build(['customer'], ['customer' => $eCustomerCreated['id']], new \PropertyList('update'));
		DocumentLib::update($eDocument, ['customer']);

		$this->assertTrue($fw->ok(), (string)$fw);
		$this->assertEquals($eCustomerCreated['id'], $this->getDocument($eDocument)['customer']['id'], 'le client créé est celui de la vente');

		$eDocumentEmpty = $this->readDocument(['type' => 'facture'], [$this->getArticle('Carottes', 1581.00, 5.5)], pdf: TRUE);

		$eCustomer = new \selling\Customer();
		DocumentLib::fillCustomer($eDocumentEmpty, $eCustomer);

		$this->assertEquals(\selling\Customer::PRO, $eCustomer['type'], 'sans client imprimé, un client professionnel vide');
		$this->assertEquals(NULL, $eCustomer['sirenPrinted']);

	}

	/**
	 * Une commande de boutique en ligne imprime un acheteur sans identifiant d'entreprise : le
	 * formulaire s'ouvre sur un particulier, et les champs des deux catégories sont remplis pour que
	 * changer de catégorie ne fasse rien ressaisir.
	 */
	public function testFillCustomerPrivate(): void {

		$this->setClock(self::NOW);

		$eDocument = $this->readDocument([
			'type' => 'facture',
			'client' => ['nom' => 'Lucie Moreau', 'adresse' => '3 chemin des Prés', 'code_postal' => '43000', 'ville' => 'Le Puy-en-Velay', 'email' => 'client@example.org'],
		], [$this->getArticle('Carottes', 12.00, 5.5)], pdf: TRUE);

		// Comme la page de création, qui pose l'adresse de facturation vide avant de remplir
		$eCustomer = new \selling\Customer(['invoiceStreet1' => NULL, 'invoiceCity' => NULL]);
		DocumentLib::fillCustomer($eDocument, $eCustomer);

		$this->assertEquals(\selling\Customer::PRIVATE, $eCustomer['type'], 'sans identifiant d\'entreprise, un particulier');
		$this->assertEquals('Lucie Moreau', $eCustomer['lastName'], 'le nom imprimé en entier');
		$this->assertEquals('3 chemin des Prés', $eCustomer['deliveryStreet1']);
		$this->assertEquals('43000', $eCustomer['deliveryPostcode']);
		$this->assertEquals('Le Puy-en-Velay', $eCustomer['deliveryCity']);
		$this->assertEquals('client@example.org', $eCustomer['email']);
		$this->assertEquals('Lucie Moreau', $eCustomer['commercialName'], 'la raison sociale aussi, si elle passe en professionnel');
		$this->assertEquals(NULL, $eCustomer['invoiceCity'], 'pas d\'adresse de facturation pour un particulier');

	}

	/**
	 * Le client professionnel confirmé sur un ticket reçoit son tiers comptable, au SIREN de sa fiche
	 * (`thirdParty\ExternalObserverLib::customerConfirmed()`), et un particulier n'en reçoit aucun.
	 */
	public function testCustomerConfirmedCreatesThirdParty(): void {

		if($this->assertDecorPresent($this->eStructure->hasAccounting(), 'la structure du décor tient sa comptabilité') === FALSE) {
			return;
		}

		$this->setClock(self::NOW);

		$eDocument = $this->readDocument(['type' => 'facture'], [$this->getArticle('Carottes', 1581.00, 5.5)], pdf: TRUE);

		$eCustomer = $this->createCustomer(\selling\Customer::PRO, NULL);

		// Sans build() : le SIRET d'un client du décor, que le formulaire client demanderait avec son adresse
		\selling\Customer::model()->update($eCustomer, ['siret' => '00000006700017']);

		$fw = new \FailWatch();

		$eDocument->build(['customer'], ['customer' => $eCustomer['id']], new \PropertyList('update'));
		DocumentLib::update($eDocument, ['customer']);

		$this->assertTrue($fw->ok(), (string)$fw);

		$eThirdParty = \selling\CustomerLib::getById($eCustomer['id'])['thirdParty'];

		$this->assertTrue($eThirdParty->notEmpty(), 'le client confirmé est rattaché à un tiers');
		$this->assertEquals('000000067', \thirdParty\ThirdPartyLib::getById($eThirdParty['id'])->getSiren(), 'qui porte son SIREN');

		$eCustomerPrivate = $this->getCustomer();

		$eDocument->build(['customer'], ['customer' => $eCustomerPrivate['id']], new \PropertyList('update'));
		DocumentLib::update($eDocument, ['customer']);

		$this->assertTrue(\selling\CustomerLib::getById($eCustomerPrivate['id'])['thirdParty']->empty(), 'un particulier confirmé ne reçoit pas de tiers');

	}

	private function isUnsupported(\Closure $callback): bool {

		try {
			$callback();
		} catch(\UnsupportedException) {
			return TRUE;
		}

		return FALSE;

	}

	public function testDateFuture(): void {

		$this->setClock(self::NOW);

		$eDocument = $this->createDocument();

		$fw = new \FailWatch();

		$eDocument->build(['date'], ['date' => '2026-10-06']);

		$this->assertTrue($fw->has('Document::date.future'), (string)$fw);

		$fw = new \FailWatch();

		$eDocument->build(['date'], ['date' => '2026-10-05']);

		$this->assertTrue($fw->ok(), 'le jour même : '.$fw);

	}

	/**
	 * Ce qui fait douter de la lecture d'une balance (lot fiabilité du 11/10/2026) : un écart au total,
	 * un numéro qui recule, un article pesé sans quantité, une ventilation de TVA qui ne tombe pas juste.
	 * Un doute ne bloque pas l'import, et un ticket de caisse n'en a pas.
	 */
	public function testDoubts(): void {

		$cUnit = \product\UnitLib::getByStructure($this->eStructure);

		$getLines = fn(array $articles) => ReadLib::getLines(array_map(fn(array $article) => [
			'numero' => $article[0],
			'libelle' => $article[1],
			'quantite' => $article[2],
			'unite' => $article[3],
			'pieces' => NULL,
			'passages' => NULL,
			'montant' => $article[4],
			'montant_ht' => NULL,
			'tva' => NULL,
			'taux' => 5.5,
			'conditionnement' => NULL,
			'contenu' => NULL,
			'photo' => 1,
		], $articles), $cUnit);

		$getDocument = fn(?array $vatRates, float $total = 105.5) => new Document([
			'type' => Document::BALANCE,
			'taxes' => Document::INCLUDING,
			'amountIncludingVat' => $total,
			'vatRates' => $vatRates,
		]);

		$vatRates = [['rate' => 5.5, 'base' => 100.0, 'vat' => 5.5]];

		$cLine = $getLines([
			['1', 'Carotte', 2.5, 'kg', 50.0],
			['2', 'Salade', 10, 'pcs', 30.0],
			['2', 'Salade', 5, 'pcs', 15.0],
			['3', 'Radis', 3, 'pcs', 10.5],
		]);

		$this->assertEquals([], DocumentLib::getDoubts($getDocument($vatRates), $cLine, 0.0), 'un ticket juste, le numéro répété vendant sous deux quantités');
		$this->assertEquals(['amount' => 0.5], DocumentLib::getDoubts($getDocument($vatRates), $cLine, 0.5));
		$this->assertEquals([], DocumentLib::getDoubts($getDocument($vatRates), $cLine, NULL), 'un total non lu se signale ailleurs');

		// Le « Divers » que la lecture ajoute pour retomber sur le total (doc 74 : 0,11 €)
		$getRemainder = fn(int $position, float $amount) => new Line([
			'position' => $position,
			'number' => NULL,
			'label' => new LineUi()->getLabelRemainder(NULL),
			'quantity' => 1.0,
			'unit' => new \product\Unit(),
			'amountIncludingVat' => $amount,
			'vatRate' => NULL,
			'quantityPassages' => FALSE,
			'free' => TRUE,
		]);

		$cLine = $getLines([
			['1', 'Carotte', 2.5, 'kg', 105.39],
		]);
		$cLine[] = $getRemainder(1, 0.11);

		$this->assertEquals(['remainder' => 0.11], DocumentLib::getDoubts($getDocument($vatRates), $cLine, 0.0));
		$this->assertEquals([], DocumentLib::getDoubts($getDocument($vatRates), new \Collection([$getRemainder(0, 105.5)]), 0.0), 'un ticket réduit à ses totaux se vend en « Divers » sans doute');

		$cLine = $getLines([
			['10', 'Carotte', 2.5, 'kg', 50.0],
			['18', 'Salade', 10, 'pcs', 30.0],
			['13', 'Radis', 3, 'pcs', 10.5],
			['', 'Prix direct', 0, NULL, 10.0],
			['5', 'Persil', 2, 'pcs', 5.0],
		]);

		$this->assertEquals(['numbers' => ['from' => 18, 'to' => 13, 'position' => 2]], DocumentLib::getDoubts($getDocument($vatRates), $cLine, 0.0), 'le premier recul, la ligne sans numéro coupant la suite');

		$cLine = $getLines([
			['1', 'Carotte', 0, 'kg', 50.0],
			['2', 'Courge', 0, 'kg', 40.5],
			['3', 'Radis', 0, 'pcs', 5.0],
			['', 'Prix direct', 0, NULL, 10.0],
		]);

		$this->assertEquals(['weight' => ['Carotte', 'Courge']], DocumentLib::getDoubts($getDocument($vatRates), $cLine, 0.0), 'seuls les articles pesés ont une quantité imprimée à coup sûr');

		$cLine = $getLines([
			['1', 'Carotte', 2.5, 'kg', 105.5],
		]);

		$this->assertEquals(['vat' => TRUE], DocumentLib::getDoubts($getDocument([['rate' => 5.5, 'base' => 100.0, 'vat' => 6.5]], 106.5), $cLine, 0.0), 'la TVA ne suit pas le taux');
		$this->assertEquals(['vat' => TRUE], DocumentLib::getDoubts($getDocument($vatRates, 107.0), $cLine, 0.0), 'la ventilation ne fait pas le total');
		$this->assertEquals([], DocumentLib::getDoubts($getDocument([['rate' => 5.5, 'base' => 100.0, 'vat' => 5.52]], 105.52), $cLine, 0.0), 'l\'arrondi d\'une balance qui déduit la TVA du TTC');
		$this->assertEquals([], DocumentLib::getDoubts($getDocument([['rate' => 5.5, 'base' => NULL, 'vat' => 6.5]]), $cLine, 0.0), 'sans base imprimée, rien ne se contrôle');
		$this->assertEquals([], DocumentLib::getDoubts($getDocument(NULL), $cLine, 0.0));

		$eDocument = $this->createDocument();

		$control = DocumentLib::getControl($this->getDocument($eDocument), LineLib::getByDocument($eDocument), $this->eStructure);
		$this->assertEquals([], $control['doubts'], 'le ticket du décor se lit sans doute');
		$this->assertTrue($control['ready']);

		$eDocumentDoubt = $this->getDocument($eDocument);
		$eDocumentDoubt['vatRates'] = [['rate' => 5.5, 'base' => 1.0, 'vat' => 1.0]];

		$controlDoubt = DocumentLib::getControl($eDocumentDoubt, LineLib::getByDocument($eDocument), $this->eStructure);
		$this->assertEquals(['vat' => TRUE], $controlDoubt['doubts']);
		$this->assertTrue($controlDoubt['ready'], 'un doute de TVA se marque sans retenir l\'import, les totaux tombant juste');

		$eDocumentReceipt = $this->getDocument($eDocument);
		$eDocumentReceipt['type'] = Document::RECEIPT;
		$eDocumentReceipt['amountIncludingVat'] += 1.0;

		$control = DocumentLib::getControl($eDocumentReceipt, LineLib::getByDocument($eDocument), $this->eStructure);
		$this->assertEquals([], $control['doubts'], 'un ticket de caisse n\'a pas de doute');

		$eDocumentBalance = $this->getDocument($eDocument);
		$eDocumentBalance['amountIncludingVat'] += 1.0;

		$control = DocumentLib::getControl($eDocumentBalance, LineLib::getByDocument($eDocument), $this->eStructure);
		$this->assertEquals(['amount' => 1.0], $control['doubts']);
		$this->assertFalse($control['ready']);

	}

	/**
	 * L'identité légale que l'import d'un ticket demandera (`SaleLib::updatePreparationStatusCollection()`),
	 * dite par la fiche dès l'ouverture, qui nomme ce qui manque. Les structures incomplètes sont des copies passées à `fillRead()` :
	 * la règle se lit sur la structure qu'on lui donne, et la base n'a rien à défaire. Le ticket prêt reste
	 * « À importer » dans la liste des ventes : il n'a rien à paramétrer, seul le bouton d'import cède.
	 */
	public function testLegalMissing(): void {

		$this->setClock(self::NOW);

		$eStructure = \structure\StructureLib::getById($this->eStructure['id']);

		if($this->assertDecorPresent($eStructure->isLegalInfo(), 'une structure de décor qui porte son identité légale') === FALSE) {
			return;
		}

		$eDocument = $this->getDocument($this->createDocument());
		$eDocument['customer'] = \selling\CustomerLib::getById($eDocument['customer']);

		DocumentLib::fillRead($eDocument, $eStructure, LineLib::getByDocument($eDocument));

		$this->assertEquals([], $eDocument['legalMissing'], 'une structure qui porte son identité légale n\'a rien à compléter');

		$stateReady = new DocumentUi()->getState($eDocument);

		$eStructureWithoutCity = clone $eStructure;
		$eStructureWithoutCity['legalCity'] = NULL;

		DocumentLib::fillRead($eDocument, $eStructureWithoutCity, LineLib::getByDocument($eDocument));

		$this->assertEquals(['legalCity'], $eDocument['legalMissing'], 'une structure sans ville légale complète sa seule adresse avant l\'import');
		$this->assertEquals($stateReady, new DocumentUi()->getState($eDocument), 'le ticket prêt garde son état dans la liste des ventes');

		$eStructureEmpty = clone $eStructureWithoutCity;
		$eStructureEmpty['legalName'] = NULL;
		$eStructureEmpty['siret'] = NULL;

		DocumentLib::fillRead($eDocument, $eStructureEmpty, LineLib::getByDocument($eDocument));

		$this->assertEquals(['legalName', 'legalCity', 'siret'], $eDocument['legalMissing'], 'une structure française sans rien les complète tous les trois');

		$eStructureBelgian = clone $eStructureEmpty;
		$eStructureBelgian['legalCountry'] = new \user\Country(['id' => \user\UserSetting::BE]);

		DocumentLib::fillRead($eDocument, $eStructureBelgian, LineLib::getByDocument($eDocument));

		$this->assertEquals(['legalName', 'legalCity'], $eDocument['legalMissing'], 'une structure hors de France n\'a pas de SIRET à donner');

		$eStructureNotLegal = clone $eStructureWithoutCity;
		$eStructureNotLegal['isLegal'] = FALSE;

		DocumentLib::fillRead($eDocument, $eStructureNotLegal, LineLib::getByDocument($eDocument));

		$this->assertEquals([], $eDocument['legalMissing'], 'une structure sans existence juridique n\'a pas d\'identité légale à donner');

	}

	/**
	 * Un ticket qui n'imprime pas la TVA de ses lignes : chaque ligne la tient du taux de son produit, et
	 * compte pour zéro tant qu'elle n'en a pas. L'écart de TVA ne dit l'écart de la lecture qu'une fois
	 * toutes les TVA connues (glaçon du 2026-11-11, constat 5).
	 */
	public function testVatMissing(): void {

		$this->setClock(self::NOW);

		// Même mémo des réglages que `LineTest::testUpdateVatProduct()`, pour la même raison
		$hasVat = $this->eStructure->conf()['hasVat'];
		$this->eStructure->conf()['hasVat'] = TRUE;

		$eProductSquash = $this->createProduct('Potimarron', vat: 2);
		$eProductRadish = $this->createProduct('Rave', vat: 2);
		$eProductLeek = $this->createProduct('Allium', vat: 4);

		$eDocument = $this->readDocument([
			'base' => 'ttc',
			'total' => 43.65,
			'tva' => 3.65,
		], [
			$this->getArticle('Courge', 10.55, NULL),
			$this->getArticle('Radis', 21.10, NULL),
			$this->getArticle('Poireau', 12.00, NULL),
		]);

		$eStructure = \structure\StructureLib::getById($this->eStructure['id']);

		$getControl = fn() => DocumentLib::getControl($eDocument, LineLib::getByDocument($eDocument), $eStructure);

		$control = $getControl();

		$this->assertEquals([0, 1, 2], $control['vatMissing'], 'aucune ligne n\'a encore de produit');
		$this->assertEquals(3.65, $control['vatGap'], 'les trois lignes comptent pour zéro');
		$this->assertFalse($control['ready']);

		$this->associate($eDocument, ['Courge' => $eProductSquash]);

		$control = $getControl();

		$this->assertEquals([1, 2], $control['vatMissing'], 'la ligne associée connaît sa TVA');
		$this->assertEquals(3.10, $control['vatGap'], '0,55 € calculés sur la courge');

		$this->associate($eDocument, ['Radis' => $eProductRadish, 'Poireau' => $eProductLeek]);

		$control = $getControl();

		$this->assertEquals([], $control['vatMissing']);
		$this->assertEquals(0.0, $control['vatGap'], '0,55 €, 1,10 € et 2,00 € font la TVA du ticket');
		$this->assertTrue($control['ready']);

		$this->eStructure->conf()['hasVat'] = $hasVat;

	}
}
?>
