<?php
namespace external;

/**
 * La feuille de distribution d'AmapJ importée par adhérent (lot amapj, bout 2) : la lecture écrit la vente
 * de chaque adhérent servi en document enfant de la feuille, l'import en fait une vente par adhérent, à son
 * client retrouvé par son nom ou créé, et l'AMAP retient le mode choisi pour sa feuille suivante.
 *
 * La feuille est écrite par le test (`\util\XlsBookTest`) : une AMAP au nom unique, deux produits, trois
 * adhérents fictifs, dont un qui ne prend rien ce jour-là. Aucun fichier réel n'entre dans le test, et
 * aucun nom d'adhérent ne peut désigner un client de la structure : chacun porte un suffixe tiré au hasard.
 *
 * Lancement : dev/test package=external file=ImportSheet
 */
class ImportSheetTest extends ImportFixtureTest {

	const DELIVERY = '2026-10-15';

	private string $amap;
	private string $suffix;
	private bool $fraction = FALSE;
	private bool $added = FALSE;
	private bool $same = FALSE;

	public function setUp(): void {

		parent::setUp();

		$this->setClock(self::NOW);

		$this->suffix = substr(uniqid(), -6);
		$this->amap = 'AMAP des Tilleuls '.$this->suffix;

		// Le même objet joue toutes les méthodes : une feuille posée par l'une ne passe pas à la suivante
		$this->fraction = FALSE;
		$this->added = FALSE;
		$this->same = FALSE;

	}

	// La feuille dans la forme qu'AmapJ exporte, comme dans `ReadAmapjTest::getRows()`
	private function getRows(): array {

		if($this->fraction) {
			return $this->getRowsFraction();
		}

		$rows = [
			0 => [0 => $this->amap.' - Feuille de distribution producteur du 15 octobre 2026'],
			1 => [0 => 'Contrat légumes'],
			2 => [0 => 'Producteur'],
			3 => [0 => 'Extrait le 10/10/2026 02:47:43'],
			5 => [0 => 'Nom', 1 => 'Prénom', 2 => 'Montant total', 3 => '15/10/2026'],
			6 => [3 => 'Panier à 20 €', 4 => 'Oeufs'],
			7 => [3 => 20.0, 4 => 3.5],
			8 => [3 => 'Panier de légumes modifiable', 4 => 'Boîte de six'],
			9 => [0 => 'Cumul', 2 => 63.5, 3 => 3.0, 4 => 1.0],
			11 => [0 => $this->getLastName('Martin'), 1 => 'Jeanne', 2 => 23.5, 3 => 1.0, 4 => 1.0],
			12 => [0 => $this->getLastName('Durand'), 1 => 'Pierre', 2 => 40.0, 3 => 2.0],
			13 => [0 => $this->getLastName('Petit'), 1 => 'Luc', 2 => 0.0],
		];

		// La même feuille corrigée, avec un adhérent de plus
		if($this->added) {
			$rows[9] = [0 => 'Cumul', 2 => 83.5, 3 => 4.0, 4 => 1.0];
			$rows[14] = [0 => $this->getLastName('Leroy'), 1 => 'Marc', 2 => 20.0, 3 => 1.0];
		}

		if($this->same) {
			$rows[6][4] = 'Panier à 20 €';
		}

		return $rows;

	}

	// 0,3 boîte d'oeufs à 2,26 € : 0,68 € chez l'adhérent, soit 2,27 € l'unité, et 2,94 € pour 1,3 boîte sur la ligne de la feuille, soit 2,26 €
	private function getRowsFraction(): array {

		return [
			0 => [0 => $this->amap.' - Feuille de distribution producteur du 15 octobre 2026'],
			1 => [0 => 'Contrat légumes'],
			2 => [0 => 'Producteur'],
			3 => [0 => 'Extrait le 10/10/2026 02:47:43'],
			5 => [0 => 'Nom', 1 => 'Prénom', 2 => 'Montant total', 3 => '15/10/2026'],
			6 => [3 => 'Panier à 20 €', 4 => 'Oeufs'],
			7 => [3 => 20.0, 4 => 2.26],
			8 => [3 => 'Panier de légumes modifiable', 4 => 'Boîte de six'],
			9 => [0 => 'Cumul', 2 => 62.94, 3 => 3.0, 4 => 1.3],
			11 => [0 => $this->getLastName('Martin'), 1 => 'Jeanne', 2 => 20.68, 3 => 1.0, 4 => 0.3],
			12 => [0 => $this->getLastName('Durand'), 1 => 'Pierre', 2 => 42.26, 3 => 2.0, 4 => 1.0],
		];

	}

	private function getLastName(string $name): string {
		return $name.'-'.$this->suffix;
	}

	public function testReadsTheMembers(): void {

		$eDocumentSheet = $this->depositSheet();

		$this->assertEquals(Document::READ, $eDocumentSheet['status']);
		$this->assertTrue($eDocumentSheet->isSheet());

		$cMember = SheetLib::getMembers($eDocumentSheet);

		$this->assertEquals(2, $cMember->count(), 'l\'adhérent qui ne prend rien n\'a pas de vente');
		$this->assertEquals(
			[['Jeanne '.$this->getLastName('Martin'), 'Jeanne', $this->getLastName('Martin')], ['Pierre '.$this->getLastName('Durand'), 'Pierre', $this->getLastName('Durand')]],
			$cMember->makeArray(fn(Document $eMember) => [$eMember['buyer']['name'], $eMember['buyer']['firstName'], $eMember['buyer']['lastName']])
		);

		$eMember = $cMember->first();

		$this->assertEquals([Document::ORDER, ReadAmapjLib::SOFTWARE, $eDocumentSheet['id']], [$eMember['type'], $eMember['software'], $eMember['sheet']['id']]);
		$this->assertEquals([['Panier à 20 €', 1.0, 20.0], ['Oeufs', 1.0, 3.5]], LineLib::getByDocument($eMember)->makeArray(fn(Line $eLine) => [$eLine['label'], $eLine['quantity'], $eLine['amountIncludingVat']]));

		$this->assertFalse($eMember->acceptImportAlone(), 'la vente d\'un adhérent ne s\'importe que par sa feuille');
		$this->assertTrue($eDocumentSheet->acceptUpdateSheet());

		$waiting = DocumentLib::getWaiting($this->eStructure)->getIds();

		$this->assertTrue(in_array($eDocumentSheet['id'], $waiting), 'la feuille attend');
		$this->assertTrue(array_intersect($cMember->getIds(), $waiting) === [], 'ses adhérents n\'attendent pas à part');

		$this->assertEquals(0, \selling\ExternalRegister::model()
			->whereStructure($this->eStructure)
			->whereDocument('IN', $cMember->getIds())
			->count(), 'le registre ne compte que la feuille');

		$this->assertEquals(SheetMapping::MEMBER, SheetLib::getMode($eDocumentSheet)['sales'], 'une AMAP qui n\'a rien choisi reçoit une vente par adhérent');

	}

	public function testImportsOneSalePerMember(): void {

		$eCustomer = $this->createMember('Pierre', $this->getLastName('Durand'));

		$eDocumentSheet = $this->depositSheet();
		$this->associateSheet($eDocumentSheet);

		$cSale = ImportLib::importSheet($this->getSheet($eDocumentSheet));

		$this->assertEquals(2, $cSale->count());

		$cSale = \selling\SaleLib::getByIds($cSale->getIds(), ['id', 'customer' => ['name', 'firstName', 'lastName', 'type'], 'deliveredAt', 'preparationStatus']);

		$this->assertEquals(
			[['Jeanne', $this->getLastName('Martin'), \selling\Customer::PRIVATE], ['Pierre', $this->getLastName('Durand'), \selling\Customer::PRIVATE]],
			$cSale->makeArray(fn(\selling\Sale $eSale) => [$eSale['customer']['firstName'], $eSale['customer']['lastName'], $eSale['customer']['type']]),
			'un client créé au nom lu sur la feuille, et un client retrouvé par son nom'
		);
		$this->assertEquals($eCustomer['id'], $cSale->last()['customer']['id'], 'le client du même nom reçoit la vente, sans doublon');
		$this->assertEquals([self::DELIVERY, self::DELIVERY], $cSale->makeArray(fn(\selling\Sale $eSale) => $eSale['deliveredAt']));

		$this->assertEquals(
			[['Panier', 2.0, 20.0]],
			$this->getItems($cSale->last()),
			'au prix de la feuille, au produit choisi sur sa ligne'
		);

		$eDocumentSheet = $this->getDocument($eDocumentSheet);

		$this->assertEquals(Document::IMPORTED, $eDocumentSheet['status']);
		$this->assertTrue($eDocumentSheet['sale']->empty(), 'la feuille n\'a pas de vente à elle');

		$cMember = SheetLib::getMembers($eDocumentSheet, Document::IMPORTED);

		$this->assertEquals($cSale->getIds(), $cMember->makeArray(fn(Document $eMember) => $eMember['sale']['id']), 'chaque adhérent porte sa vente');

		$eRegister = \selling\ExternalRegister::model()
			->select(['status'])
			->whereStructure($this->eStructure)
			->whereDocument($eDocumentSheet['id'])
			->get();

		$this->assertEquals(\selling\ExternalRegister::IMPORTED, $eRegister['status'], 'la feuille reste importée au registre, sans vente');

		$this->assertEquals(SheetMapping::MEMBER, SheetLib::getMode($eDocumentSheet)['sales'], 'le mode est retenu pour l\'AMAP');

	}

	// Déposée de nouveau, la feuille ne refait pas une vente importée, ni une vente annulée depuis
	public function testDoesNotImportTwice(): void {

		$eDocumentSheet = $this->depositSheet();
		$this->associateSheet($eDocumentSheet);

		$cSale = ImportLib::importSheet($this->getSheet($eDocumentSheet));

		$eSaleCanceled = \selling\SaleLib::getById($cSale->first()['id']);
		\selling\SaleLib::updatePreparationStatus($eSaleCanceled, \selling\Sale::CANCELED);

		$eDocumentAgain = $this->depositSheet();

		$this->assertEquals([], $this->getDuplicateIds($eDocumentAgain), 'les adhérents de la feuille précédente n\'en font pas un doublon');

		$eDocumentAgain = $this->getSheet($eDocumentAgain);
		SheetLib::fillMembers($eDocumentAgain, $this->eStructure);

		$this->assertEquals([SheetLib::CANCELED, SheetLib::IMPORTED], $eDocumentAgain['cMember']->makeArray(fn(Document $eMember) => $eMember['sheetState']));
		$this->assertEquals($cSale->getIds(), $eDocumentAgain['cMember']->makeArray(fn(Document $eMember) => $eMember['eSaleSheet']['id']), 'chacun avec la vente qui le retient');

		$fw = new \FailWatch();

		try {
			ImportLib::importSheet($eDocumentAgain);
			$this->assertTrue(FALSE, 'l\'import est refusé');
		} catch(\FailAction) {
		}

		$this->assertTrue($fw->has('Document::sheetNothing'), (string)$fw);
		$this->assertEquals(Document::READ, $this->getDocument($eDocumentAgain)['status']);

	}

	// Le prix relu par montant et quantité arrondis ne désigne plus la ligne de la feuille
	public function testImportsAFractionalQuantity(): void {

		$this->fraction = TRUE;

		$eDocumentSheet = $this->depositSheet();
		$this->associateSheet($eDocumentSheet);

		$cSale = ImportLib::importSheet($this->getSheet($eDocumentSheet));

		$this->assertEquals(2, $cSale->count());
		$this->assertEquals([['Panier', 1.0], ['Oeufs', 0.3]], array_map(fn(array $item) => array_slice($item, 0, 2), $this->getItems($cSale->first())), 'la ligne d\'oeufs reçoit le produit de la feuille');

	}

	// Une vente pour la feuille ne s'ajoute pas aux ventes déjà faites pour ses adhérents
	public function testRefusesOneSaleAfterTheMembers(): void {

		$eDocumentSheet = $this->depositSheet();
		$this->associateSheet($eDocumentSheet);

		ImportLib::importSheet($this->getSheet($eDocumentSheet));

		$eDocumentAgain = $this->depositSheet();

		SheetLib::updateMode($eDocumentAgain, SheetMapping::AMAP);

		$fw = new \FailWatch();

		try {
			ImportLib::import($this->getDocument($eDocumentAgain), ['deliveredAt' => self::DELIVERY]);
			$this->assertTrue(FALSE, 'l\'import est refusé');
		} catch(\FailAction) {
		}

		$this->assertTrue($fw->has('Document::sheetMembers'), (string)$fw);
		$this->assertEquals(Document::READ, $this->getDocument($eDocumentAgain)['status']);

	}

	// Une autre commande importée le même jour pour le client d'un adhérent ne retient pas la vente de l'AMAP
	public function testImportsOneSaleBesidesAnotherOrder(): void {

		$eCustomerMember = $this->createMember('Jeanne', $this->getLastName('Martin'));

		// Une commande du même jour à ce client, ici la feuille d'une autre AMAP importée en une vente
		$amap = $this->amap;
		$this->amap = 'AMAP des Peupliers '.$this->suffix;

		$eDocumentOther = $this->depositSheet(\selling\CustomerLib::getById($eCustomerMember['id']));
		SheetLib::updateMode($eDocumentOther, SheetMapping::AMAP);
		$this->associateSheet($eDocumentOther);
		ImportLib::import($this->getDocument($eDocumentOther), ['deliveredAt' => self::DELIVERY]);

		$this->amap = $amap;

		$eDocumentSheet = $this->depositSheet();
		SheetLib::updateMode($eDocumentSheet, SheetMapping::AMAP);
		$this->associateSheet($eDocumentSheet);

		$eSale = ImportLib::import($this->getDocument($eDocumentSheet), ['deliveredAt' => self::DELIVERY]);

		$this->assertTrue($eSale->notEmpty(), 'la vente de l\'AMAP est créée');
		$this->assertEquals(Document::IMPORTED, $this->getDocument($eDocumentSheet)['status']);

	}

	// La vente d'un adhérent née de la feuille d'une autre AMAP du même jour ne retient pas non plus la vente de l'AMAP
	public function testImportsOneSaleBesidesAnotherAmap(): void {

		$amap = $this->amap;
		$this->amap = 'AMAP des Peupliers '.$this->suffix;

		$eDocumentOther = $this->depositSheet();
		$this->associateSheet($eDocumentOther);
		ImportLib::importSheet($this->getSheet($eDocumentOther));

		$this->amap = $amap;

		$eDocumentSheet = $this->depositSheet();
		SheetLib::updateMode($eDocumentSheet, SheetMapping::AMAP);
		$this->associateSheet($eDocumentSheet);

		$eSale = ImportLib::import($this->getDocument($eDocumentSheet), ['deliveredAt' => self::DELIVERY]);

		$this->assertTrue($eSale->notEmpty(), 'la vente de l\'AMAP est créée');

		// La même AMAP, elle, est retenue
		$this->amap = 'AMAP des Peupliers '.$this->suffix;
		$eDocumentPeupliers = $this->depositSheet();
		SheetLib::updateMode($eDocumentPeupliers, SheetMapping::AMAP);
		$this->associateSheet($eDocumentPeupliers);

		$fw = new \FailWatch();

		try {
			ImportLib::import($this->getDocument($eDocumentPeupliers), ['deliveredAt' => self::DELIVERY]);
			$this->assertTrue(FALSE, 'l\'import est refusé');
		} catch(\FailAction) {
		}

		$this->assertTrue($fw->has('Document::sheetMembers'), (string)$fw);

		$this->amap = $amap;

	}

	// Un adhérent de deux AMAP le même jour reçoit une vente par AMAP
	public function testImportsTheMembersOfTwoAmaps(): void {

		$amap = $this->amap;
		$this->amap = 'AMAP des Peupliers '.$this->suffix;

		$eDocumentOther = $this->depositSheet();
		$this->associateSheet($eDocumentOther);
		$cSaleOther = ImportLib::importSheet($this->getSheet($eDocumentOther));

		$this->amap = $amap;

		$eDocumentSheet = $this->getSheet($this->depositSheet());
		SheetLib::fillMembers($eDocumentSheet, $this->eStructure);

		$this->assertEquals([SheetLib::TODO, SheetLib::TODO], $eDocumentSheet['cMember']->makeArray(fn(Document $eMember) => $eMember['sheetState']), 'la vente née de la feuille de l\'autre AMAP ne retient pas l\'adhérent');

		$cSale = ImportLib::importSheet($eDocumentSheet);

		$this->assertEquals(2, $cSale->count());
		$this->assertEquals([], array_intersect($cSale->getIds(), $cSaleOther->getIds()), 'deux ventes de plus');
		$this->assertEquals(\selling\SaleLib::getByIds($cSaleOther->getIds(), ['customer'])->getColumnCollection('customer')->getIds(), \selling\SaleLib::getByIds($cSale->getIds(), ['customer'])->getColumnCollection('customer')->getIds(), 'aux mêmes clients');

	}

	// Le client choisi à la main pour un adhérent reste le sien, même si le nom d'un autre le désigne
	public function testKeepsTheCustomerChosen(): void {

		$eCustomer = $this->createMember('Jeanne', $this->getLastName('Martin'));

		$eDocumentSheet = $this->depositSheet();
		$this->associateSheet($eDocumentSheet);

		$eMember = SheetLib::getMembers($eDocumentSheet)->last();
		$eMember['customer'] = \selling\CustomerLib::getById($eCustomer['id']);
		DocumentLib::update($eMember, ['customer']);

		$eDocumentSheet = $this->getSheet($eDocumentSheet);
		SheetLib::fillMembers($eDocumentSheet, $this->eStructure);

		$this->assertEquals([NULL, $eCustomer['id']], $eDocumentSheet['cMember']->makeArray(fn(Document $eMember) => $eMember['eCustomerSheet']->empty() ? NULL : $eMember['eCustomerSheet']['id']), 'le choix de Pierre l\'emporte, Jeanne aura un client créé');

		$cSale = ImportLib::importSheet($eDocumentSheet);

		$this->assertEquals($eCustomer['id'], \selling\SaleLib::getById($cSale->last()['id'])['customer']['id'], 'la vente de Pierre va au client choisi');

	}

	// Déposée de nouveau, la feuille reconnaît l'adhérent importé à son nom, et non au client que le nom désigne
	public function testDoesNotImportTwiceTheCustomerChosen(): void {

		$eCustomer = $this->createMember('Jeanne', $this->getLastName('Martin'));

		$eDocumentSheet = $this->depositSheet();
		$this->associateSheet($eDocumentSheet);

		$eMember = SheetLib::getMembers($eDocumentSheet)->last();
		$eMember['customer'] = \selling\CustomerLib::getById($eCustomer['id']);
		DocumentLib::update($eMember, ['customer']);

		$cSale = ImportLib::importSheet($this->getSheet($eDocumentSheet));

		$customers = \selling\Customer::model()->whereStructure($this->eStructure)->count();

		$eDocumentAgain = $this->getSheet($this->depositSheet());
		SheetLib::fillMembers($eDocumentAgain, $this->eStructure);

		$this->assertEquals([SheetLib::IMPORTED, SheetLib::IMPORTED], $eDocumentAgain['cMember']->makeArray(fn(Document $eMember) => $eMember['sheetState']), 'Pierre est reconnu à son nom');
		$this->assertEquals($cSale->getIds(), $eDocumentAgain['cMember']->makeArray(fn(Document $eMember) => $eMember['eSaleSheet']['id']), 'chacun avec sa vente');
		$this->assertEquals(\selling\SaleLib::getByIds($cSale->getIds(), ['customer'])->getColumnCollection('customer')->getIds(), $eDocumentAgain['cMember']->makeArray(fn(Document $eMember) => $eMember['eCustomerSheet']['id']), 'chacun avec le client de sa vente');

		$fw = new \FailWatch();

		try {
			ImportLib::importSheet($eDocumentAgain);
			$this->assertTrue(FALSE, 'l\'import est refusé');
		} catch(\FailAction) {
		}

		$this->assertTrue($fw->has('Document::sheetNothing'), (string)$fw);
		$this->assertEquals($customers, \selling\Customer::model()->whereStructure($this->eStructure)->count(), 'aucun client créé en double');

	}

	// Un adhérent ajouté à la feuille ne reçoit pas la vente d'un autre, faite sur son client choisi à la main
	public function testKeepsTheMemberAdded(): void {

		$eCustomer = $this->createMember('Marc', $this->getLastName('Leroy'));

		$eDocumentSheet = $this->depositSheet();
		$this->associateSheet($eDocumentSheet);

		$eMember = SheetLib::getMembers($eDocumentSheet)->last();
		$eMember['customer'] = \selling\CustomerLib::getById($eCustomer['id']);
		DocumentLib::update($eMember, ['customer']);

		$cSale = ImportLib::importSheet($this->getSheet($eDocumentSheet));

		$this->added = TRUE;

		$eDocumentAgain = $this->getSheet($this->depositSheet());
		SheetLib::fillMembers($eDocumentAgain, $this->eStructure);

		$this->assertEquals([SheetLib::IMPORTED, SheetLib::IMPORTED, SheetLib::TODO], $eDocumentAgain['cMember']->makeArray(fn(Document $eMember) => $eMember['sheetState']), 'Marc reste à importer');
		$this->assertEquals([...$cSale->getIds(), NULL], $eDocumentAgain['cMember']->makeArray(fn(Document $eMember) => $eMember['eSaleSheet']->empty() ? NULL : $eMember['eSaleSheet']['id']), 'la vente de Pierre reste à Pierre');

	}

	// Et l'inverse : une feuille déjà importée en une vente ne fait pas en plus une vente par adhérent
	public function testRefusesTheMembersAfterOneSale(): void {

		$eCustomer = $this->createCustomer(\selling\Customer::PRIVATE, \selling\Customer::COLLECTIVE);

		$eDocumentSheet = $this->depositSheet($eCustomer);

		SheetLib::updateMode($eDocumentSheet, SheetMapping::AMAP);
		$this->associateSheet($eDocumentSheet);

		$eSale = ImportLib::import($this->getDocument($eDocumentSheet), ['deliveredAt' => self::DELIVERY]);

		$eDocumentAgain = $this->depositSheet();

		SheetLib::updateMode($eDocumentAgain, SheetMapping::MEMBER);

		$this->assertEquals($eSale['id'], SheetLib::getSaleImportedAsOne($this->getDocument($eDocumentAgain))['id']);

		$fw = new \FailWatch();

		try {
			ImportLib::importSheet($this->getSheet($eDocumentAgain));
			$this->assertTrue(FALSE, 'l\'import est refusé');
		} catch(\FailAction) {
		}

		$this->assertTrue($fw->has('Document::duplicate'), (string)$fw);

		// La vente annulée ne retient plus la feuille
		\selling\SaleLib::updatePreparationStatus(\selling\SaleLib::getById($eSale['id']), \selling\Sale::CANCELED);

		$this->assertTrue(SheetLib::getSaleImportedAsOne($this->getDocument($eDocumentAgain))->empty());

	}

	// L'import par adhérent n'a lieu que dans ce mode, quelle que soit la requête
	public function testRefusesTheMembersInTheOtherMode(): void {

		$eDocumentSheet = $this->depositSheet();
		$this->associateSheet($eDocumentSheet);

		SheetLib::updateMode($eDocumentSheet, SheetMapping::AMAP);

		$fw = new \FailWatch();

		try {
			ImportLib::importSheet($this->getSheet($eDocumentSheet));
			$this->assertTrue(FALSE, 'l\'import est refusé');
		} catch(\FailAction) {
		}

		$this->assertTrue($fw->has('Document::status'), (string)$fw);

	}

	public function testImportsOneSaleForTheSheet(): void {

		$eCustomer = $this->createCustomer(\selling\Customer::PRIVATE, \selling\Customer::COLLECTIVE);

		$eDocumentSheet = $this->depositSheet($eCustomer);

		SheetLib::updateMode($eDocumentSheet, SheetMapping::AMAP);
		$this->assertEquals(SheetMapping::AMAP, SheetLib::getMode($eDocumentSheet)['sales'], 'le choix est retenu au clic');

		$this->associateSheet($eDocumentSheet);

		$eSale = ImportLib::import($this->getDocument($eDocumentSheet), ['deliveredAt' => self::DELIVERY]);

		$this->assertEquals($eCustomer['id'], $eSale['customer']['id']);
		$this->assertEquals(0, SheetLib::getMembers($eDocumentSheet)->count(), 'aucun adhérent n\'attend plus');
		$this->assertEquals(2, Document::model()->whereSheet($eDocumentSheet)->whereStatus(Document::ABANDONED)->count(), 'les adhérents sont abandonnés avec la feuille');
		$this->assertEquals(0, Line::model()->whereDocument('IN', Document::model()->whereSheet($eDocumentSheet)->getColumn('id'))->count(), 'sans leurs lignes');

		$eSheetMapping = SheetLib::getMode($eDocumentSheet);

		$this->assertEquals([SheetMapping::AMAP, $eCustomer['id']], [$eSheetMapping['sales'], $eSheetMapping['customer']['id']]);

		// La feuille suivante de l'AMAP retrouve le client
		$eDocumentNext = $this->depositSheet($this->getCustomer());

		$this->assertEquals($eCustomer['id'], $eDocumentNext['customer']['id'], 'le client retenu pour l\'AMAP');

	}

	// Le client retenu pour l'AMAP suit la fusion de clients
	public function testFollowsTheMerge(): void {

		$eCustomer = $this->createCustomer(\selling\Customer::PRIVATE, \selling\Customer::COLLECTIVE);
		$eCustomerKept = $this->createCustomer(\selling\Customer::PRIVATE, \selling\Customer::COLLECTIVE);

		$eDocumentSheet = $this->depositSheet($eCustomer);

		SheetLib::updateMode($eDocumentSheet, SheetMapping::AMAP);
		$this->associateSheet($eDocumentSheet);

		ImportLib::import($this->getDocument($eDocumentSheet), ['deliveredAt' => self::DELIVERY]);

		$this->assertTrue(\external\ExternalSetting::acceptStructure(\structure\StructureLib::getById($this->eStructure['id'])), 'l\'import de ventes est ouvert à la structure du test');

		$fw = new \FailWatch();

		\selling\CustomerMergeLib::merge(
			\selling\CustomerLib::getById($eCustomerKept['id'], \selling\CustomerMergeLib::getSelection()),
			\selling\CustomerLib::getById($eCustomer['id'], \selling\CustomerMergeLib::getSelection())
		);

		$this->assertTrue($fw->ok(), (string)$fw);
		$this->assertEquals($eCustomerKept['id'], SheetLib::getMode($eDocumentSheet)['customer']['id'], 'le client retenu est la fiche conservée');

	}

	public function testRefusesAWrongMode(): void {

		$eDocumentSheet = $this->depositSheet();

		$fw = new \FailWatch();

		SheetLib::updateMode($eDocumentSheet, 'other');

		$this->assertTrue($fw->has('SheetMapping::sales.check'), (string)$fw);
		$this->assertEquals(SheetMapping::MEMBER, SheetLib::getMode($eDocumentSheet)['sales']);

	}

	public function testAbandonsTheMembers(): void {

		$eDocumentSheet = $this->depositSheet();

		DocumentLib::abandon($this->getDocument($eDocumentSheet));

		$this->assertEquals(2, Document::model()->whereSheet($eDocumentSheet)->whereStatus(Document::ABANDONED)->count(), 'abandonnés avec leur feuille');

	}

	/**
	 * Par adhérent, les ventes se font des lignes des adhérents : la feuille n'ouvre plus que l'association
	 * de ses lignes, et celles d'un adhérent ne s'écrivent que par l'import.
	 */
	public function testClosesTheLinesByMember(): void {

		$eDocumentSheet = $this->depositSheet();
		$this->associateSheet($eDocumentSheet);

		SheetLib::fillMode($eDocumentSheet);
		$this->assertEquals(SheetMapping::MEMBER, $eDocumentSheet['sheetMode']);

		$eLine = $this->getLineSheet($eDocumentSheet, 'Oeufs');

		$this->assertFalse($eLine->acceptCreate(), 'aucun article ajouté');
		$this->assertFalse($eLine->acceptDelete(), 'aucune ligne supprimée');
		$this->assertFalse($eLine->acceptUpdateLine(), 'ni libellé, ni quantité, ni unité, ni montant');
		$this->assertFalse($eLine->acceptUpdateSale(), 'ni prix, ni quantité vendue');
		$this->assertFalse($eLine->acceptUpdateVat(), 'l\'article d\'une ligne associée prend la TVA du produit');
		$this->assertTrue($eLine->acceptUpdate(), 'son produit se choisit');

		$eMember = SheetLib::getMembers($eDocumentSheet)->first();
		SheetLib::fillMode($eMember);

		$eLineMember = LineLib::getByDocument($eMember)->first();

		$this->assertEquals(NULL, $eMember['sheetMode'], 'le mode est celui de la feuille');
		$this->assertEquals(
			[FALSE, FALSE, FALSE, FALSE, FALSE, FALSE],
			[$eLineMember->acceptCreate(), $eLineMember->acceptUpdate(), $eLineMember->acceptUpdateLine(), $eLineMember->acceptUpdateVat(), $eLineMember->acceptUpdateSale(), $eLineMember->acceptDelete()],
			'les lignes d\'un adhérent suivent celles de la feuille'
		);
		$this->assertFalse($eMember->acceptUpdatePricing(), 'il se vend au prix de la feuille');
		$this->assertFalse($eMember->acceptAbandon(), 'il s\'abandonne avec sa feuille');
		$this->assertTrue($eDocumentSheet->acceptAbandon());

		$eDocumentSheet['status'] = Document::IMPORTED;

		$this->assertFalse($eLine->acceptUpdate(), 'la feuille importée ne s\'associe plus');

	}

	public function testKeepsTheLinesOpenForTheSheet(): void {

		$eDocumentSheet = $this->depositSheet();
		$this->associateSheet($eDocumentSheet);

		SheetLib::updateMode($eDocumentSheet, SheetMapping::AMAP);
		SheetLib::fillMode($eDocumentSheet);

		$eLine = $this->getLineSheet($eDocumentSheet, 'Oeufs');

		$this->assertEquals(
			[TRUE, TRUE, TRUE, FALSE, TRUE, TRUE],
			[$eLine->acceptCreate(), $eLine->acceptUpdate(), $eLine->acceptUpdateLine(), $eLine->acceptUpdateVat(), $eLine->acceptUpdateSale(), $eLine->acceptDelete()],
			'une vente pour la feuille garde tous ses gestes'
		);

	}

	/**
	 * La feuille n'imprime pas de TVA : celle d'un article sans produit se saisit sur sa ligne, et atteint
	 * chaque adhérent par son taux, sur le montant de l'adhérent.
	 */
	public function testGivesTheRateOfTheSheetToTheMembers(): void {

		$hasVat = $this->eStructure->conf()['hasVat'];
		$this->eStructure->conf()['hasVat'] = TRUE;

		$eDocumentSheet = $this->depositSheet();
		$eLine = $this->freeLine($eDocumentSheet, 'Panier à 20 €');

		$this->assertTrue($eLine->acceptUpdateVat());
		$this->assertFalse($eLine->acceptUpdateLine(), 'le reste de la ligne est fermé');

		$this->assertRefused($eDocumentSheet, 'Document::rateMissing', 'sans TVA saisie, la feuille le dit');

		// Ni libellé ni quantité : le geste n'écrit que la TVA, 3,13 € à 5,5 % sur les 60 € de la feuille
		$this->updateVat($eDocumentSheet, 'Panier à 20 €', ['vatAmount' => '3.13', 'label' => 'Autre', 'quantity' => '9', 'amountIncludingVat' => '1']);

		$eLine = $this->getLineSheet($eDocumentSheet, 'Panier à 20 €');
		$this->assertEquals([3.0, 60.0, 3.13, FALSE], [$eLine['quantity'], $eLine['amountIncludingVat'], $eLine['vatAmount'], $eLine['vatDeduced']]);

		$cSale = ImportLib::importSheet($this->getSheet($eDocumentSheet));

		$this->assertEquals([
			['Panier à 20 €', 1.0, 20.0, 5.5],
			['Oeufs', 1.0, 3.5, 5.5],
			['Panier à 20 €', 2.0, 20.0, 5.5],
		], $this->getRates($cSale));

		$cMember = SheetLib::getMembers($eDocumentSheet, Document::IMPORTED);
		$this->assertEquals([1.04, 2.09], $cMember->makeArray(fn(Document $eMember) => LineLib::getByDocument($eMember)->first()['vatAmount']), 'la TVA de chaque adhérent, et non celle de la feuille');

		$this->eStructure->conf()['hasVat'] = $hasVat;

	}

	// Vidée, la TVA reste à saisir ; 0 dit qu'il n'y en a pas
	public function testReadsAnEmptyVatAndAZeroVat(): void {

		$hasVat = $this->eStructure->conf()['hasVat'];
		$this->eStructure->conf()['hasVat'] = TRUE;

		$eDocumentSheet = $this->depositSheet();
		$this->freeLine($eDocumentSheet, 'Panier à 20 €');

		$this->updateVat($eDocumentSheet, 'Panier à 20 €', ['vatAmount' => '3.13']);
		$this->updateVat($eDocumentSheet, 'Panier à 20 €', ['vatAmount' => '']);

		$this->assertTrue(DocumentLib::isVatUnprinted($this->getLineSheet($eDocumentSheet, 'Panier à 20 €')));
		$this->assertRefused($eDocumentSheet, 'Document::rateMissing', 'une TVA vidée n\'est pas un taux nul');

		$this->updateVat($eDocumentSheet, 'Panier à 20 €', ['vatAmount' => '0']);

		$this->assertEquals([0.0, 5.5, 0.0], array_column($this->getRates(ImportLib::importSheet($this->getSheet($eDocumentSheet))), 3));

		$this->eStructure->conf()['hasVat'] = $hasVat;

	}

	public function testRefusesAVatOverTheAmount(): void {

		$hasVat = $this->eStructure->conf()['hasVat'];
		$this->eStructure->conf()['hasVat'] = TRUE;

		$eDocumentSheet = $this->depositSheet();
		$this->freeLine($eDocumentSheet, 'Oeufs');

		$fw = $this->updateVat($eDocumentSheet, 'Oeufs', ['vatAmount' => '3.51']);

		$this->assertTrue($fw->has('Line::vatAmount.amount'), (string)$fw);
		$this->assertTrue($this->updateVat($eDocumentSheet, 'Oeufs', ['vatAmount' => '0.18'])->ok());

		$this->eStructure->conf()['hasVat'] = $hasVat;

	}

	public function testWritesNoRateWithoutVat(): void {

		$hasVat = $this->eStructure->conf()['hasVat'];
		$this->eStructure->conf()['hasVat'] = FALSE;

		$eDocumentSheet = $this->depositSheet();
		$eLine = $this->freeLine($eDocumentSheet, 'Panier à 20 €');

		$this->assertFalse($eLine->acceptUpdateVat(), 'aucune TVA à saisir');

		ImportLib::importSheet($this->getSheet($eDocumentSheet));

		$eLineMember = LineLib::getByDocument(SheetLib::getMembers($eDocumentSheet, Document::IMPORTED)->first())->first();

		$this->assertEquals([TRUE, NULL], [$eLineMember['free'], $eLineMember['vatRate']]);

		$this->eStructure->conf()['hasVat'] = $hasVat;

	}

	// Modifiée pour une vente de toute la feuille, la feuille ne s'importe plus par adhérent
	public function testRefusesAChangedSheet(): void {

		$update = fn(array $values) => function(Document $eDocumentSheet) use($values) {

			$eLine = $this->getLineSheet($eDocumentSheet, 'Oeufs');
			$eLine->merge($values);

			LineLib::update($eLine, array_keys($values));

		};

		$changes = [
			'une ligne supprimée' => fn(Document $eDocumentSheet) => LineLib::delete($this->getLineSheet($eDocumentSheet, 'Oeufs')),
			'toutes les lignes supprimées' => fn(Document $eDocumentSheet) => LineLib::getByDocument($eDocumentSheet)->makeArray(fn(Line $eLine) => LineLib::delete($eLine)),
			'une ligne ajoutée' => fn(Document $eDocumentSheet) => LineLib::create(new Line([
				'document' => $eDocumentSheet,
				'label' => 'Miel',
				'quantity' => 1.0,
				'unit' => new \product\Unit(),
				'amountIncludingVat' => 8.0,
				'vatAmount' => 0.0,
				'product' => $this->getLineSheet($eDocumentSheet, 'Oeufs')['product'],
			])),
			'une ligne renommée' => $update(['label' => 'Oeufs de poule']),
			'une quantité' => $update(['quantity' => 2.0]),
			'un montant' => $update(['amountIncludingVat' => 3.6]),
			'une unité' => $update(['unit' => \product\UnitLib::getOneByStructure($this->eStructure, 'kg')]),
			'un prix de vente' => $update(['unitPrice' => 4.0]),
			'une quantité vendue' => $update(['quantitySale' => 2.0]),
		];

		foreach($changes as $change => $callback) {

			$eDocumentSheet = $this->depositSheet();
			$this->associateSheet($eDocumentSheet);

			SheetLib::updateMode($eDocumentSheet, SheetMapping::AMAP);

			$callback($eDocumentSheet);

			SheetLib::updateMode($eDocumentSheet, SheetMapping::MEMBER);

			$this->assertRefused($eDocumentSheet, 'Document::sheetChanged', $change);

		}

	}

	// La fiche lit le refus d'une feuille modifiée par la même méthode que l'import, et l'annonce avant le clic
	public function testAnnouncesAChangedSheet(): void {

		$eDocumentSheet = $this->depositSheet();
		$this->associateSheet($eDocumentSheet);

		// Ce que la page `document` prépare d'une feuille par adhérent
		$prepare = function() use($eDocumentSheet): Document {

			$eDocument = $this->getDocument($eDocumentSheet);

			SheetLib::fillMode($eDocument);
			SheetLib::fillMembers($eDocument, $this->eStructure);
			SheetLib::fillChanged($eDocument, LineLib::getByDocument($eDocument));

			return $eDocument;

		};

		$this->assertFalse($prepare()['sheetChanged'], 'la feuille telle que lue');

		SheetLib::updateMode($eDocumentSheet, SheetMapping::AMAP);

		$eLine = $this->getLineSheet($eDocumentSheet, 'Oeufs');
		$eLine['quantity'] = 2.0;
		LineLib::update($eLine, ['quantity']);

		SheetLib::updateMode($eDocumentSheet, SheetMapping::MEMBER);

		$this->assertTrue($prepare()['sheetChanged'], 'la fiche annonce le refus');
		$this->assertRefused($eDocumentSheet, 'Document::sheetChanged', 'l\'import le dit au clic');

	}

	/**
	 * « En faire un article sans référence de produit » s'ouvre dans la roue d'une ligne de la feuille, dans les
	 * deux modes, et fait de la ligne un article sans produit comme le champ du produit vidé.
	 */
	public function testOffersTheFreeLineInTheGear(): void {

		$eDocumentSheet = $this->depositSheet();
		$this->associateSheet($eDocumentSheet);

		foreach([SheetMapping::MEMBER, SheetMapping::AMAP] as $mode) {
			SheetLib::updateMode($eDocumentSheet, $mode);
			$this->assertTrue($this->getLineSheet($eDocumentSheet, 'Oeufs')->acceptUpdateFree(), $mode);
		}

		// La ligne d'un adhérent, avec son montant et son produit, suit celle de la feuille : sa roue ne l'ouvre pas
		$eLineMember = LineLib::getByDocument(SheetLib::getMembers($eDocumentSheet)->first())->first();

		$this->assertEquals([FALSE, TRUE], [$eLineMember['free'], $eLineMember->acceptFree()]);
		$this->assertFalse($eLineMember->acceptUpdateFree(), 'la ligne d\'un adhérent');

		// Ce que `line:doAssociate` écrit du geste
		$eLine = $this->getLineSheet($eDocumentSheet, 'Oeufs');

		$fw = new \FailWatch();

		$eLine->build(LineLib::getPropertiesUpdate('free'), ['free' => '1'], new \PropertyList('update'));

		$this->assertTrue($fw->ok(), (string)$fw);

		LineLib::associate($eLine, 'free');

		$eLine = $this->getLineSheet($eDocumentSheet, 'Oeufs');

		$this->assertEquals([TRUE, TRUE], [$eLine['free'], $eLine['product']->empty()], 'un article sans produit');
		$this->assertFalse($eLine->acceptUpdateFree(), 'la roue ne le propose plus');

	}

	/**
	 * Le prix unitaire que la fiche montre avant le produit : HT au taux du produit associé, et TTC, tel que la
	 * feuille le lit, pour une ligne sans produit.
	 */
	public function testShowsTheUnitPriceOfTheLines(): void {

		$eDocumentSheet = $this->depositSheet();
		$this->associateSheet($eDocumentSheet);

		$prepare = function() use($eDocumentSheet): Line {
			$eDocument = $this->getDocument($eDocumentSheet);
			$eDocument['customer'] = \selling\CustomerLib::getById($eDocument['customer']);
			DocumentLib::fillRead($eDocument, $this->eStructure, LineLib::getByDocument($eDocument));
			return $eDocument['cLine']->find(fn(Line $eLine) => $eLine['label'] === 'Panier à 20 €')->first();
		};

		$this->assertTrue($this->eStructure->hasVat());

		// 60 € pour 3 paniers, au taux réduit du panier, 5,5 %
		$this->assertEquals(
			['unitPriceShown' => 18.96, 'unitPriceTaxes' => \selling\Sale::EXCLUDING],
			$prepare()->extracts(['unitPriceShown', 'unitPriceTaxes']),
			'HT au taux du produit'
		);

		LineLib::associate($this->getLineSheet($eDocumentSheet, 'Panier à 20 €'), 'free');

		$this->assertEquals(
			['unitPriceShown' => 20.0, 'unitPriceTaxes' => \selling\Sale::INCLUDING],
			$prepare()->extracts(['unitPriceShown', 'unitPriceTaxes']),
			'sans produit, TTC tel que la feuille le lit'
		);

	}

	// Le panneau « Créer un produit » ouvert depuis une ligne de la feuille la situe sur la feuille, pas sur une commande
	public function testNamesTheSheetWhenCreatingAProduct(): void {

		$eDocumentSheet = $this->depositSheet();

		$eLine = $this->getLineSheet($eDocumentSheet, 'Oeufs');
		$eLine['document'] = $this->getDocument($eDocumentSheet);

		$eProduct = new \product\Product([
			'structure' => $this->eStructure,
			'status' => \product\Product::ACTIVE,
			'variantOf' => new \product\Product(),
			'cCategory' => \product\CategoryLib::getByStructure($this->eStructure),
			'cUnit' => \product\UnitLib::getByStructure($this->eStructure),
			'cProductVariant' => new \Collection(),
			'duplicateOf' => new \product\Product(),
			'profile' => NULL,
			'organic' => $this->eStructure['organic'],
			'qualities' => $this->eStructure['qualities'],
			'vat' => $this->eStructure->conf(\selling\Configuration::class)['defaultVat'],
			'private' => TRUE,
			'pro' => TRUE,
		]);

		LineLib::prepareProduct($eLine, $eProduct);

		$subTitle = new LineUi()->createProduct($eLine, $eProduct)->subTitle;

		$this->assertTrue(str_contains($subTitle, 'de la feuille du '), $subTitle);
		$this->assertFalse(str_contains($subTitle, 'commande'), $subTitle);

	}

	// L'écart d'arrondi admis entre la feuille et ses adhérents, au centime : une modification de quelques euros passerait sous une marge qui croîtrait avec le prix de chaque adhérent
	public function testKeepsTheMarginOfTheRounding(): void {

		$changed = fn(int $members, float $price, float $gap) => SheetLib::isChanged(
			new \Collection([$this->getLineMemory($members, $members * $price + $gap)]),
			new \Collection(array_map(fn() => new Document(['cLine' => new \Collection([$this->getLineMemory(1.0, $price)])]), range(1, $members)))
		);

		// 30 adhérents à 20 € : 31 lignes au demi-centime, 0,155 €, et 0,005 panier sur le cumul, 0,10 €
		$this->assertFalse($changed(30, 20.0, 0.0));
		$this->assertFalse($changed(30, 20.0, 0.25));
		$this->assertTrue($changed(30, 20.0, 0.26));
		$this->assertTrue($changed(30, 20.0, -0.26));

		// 300 adhérents à 100 € : 1,505 € et 0,50 €
		$this->assertFalse($changed(300, 100.0, 2.0));
		$this->assertTrue($changed(300, 100.0, 2.01));

	}

	// Deux produits du même nom, à deux prix, additionnés des deux côtés
	public function testImportsTwoProductsOfTheSameName(): void {

		$this->same = TRUE;

		$eDocumentSheet = $this->depositSheet();

		$eProduct = $this->createProduct('Panier', 'one', privatePrice: 18.0);
		$cLine = LineLib::getByDocument($eDocumentSheet);

		foreach($cLine as $eLine) {
			$eLine['product'] = $eProduct;
			LineLib::update($eLine, ['product']);
		}

		$cSale = ImportLib::importSheet($this->getSheet($eDocumentSheet));

		$this->assertEquals([[['Panier', 1.0, 20.0], ['Panier', 1.0, 3.5]], [['Panier', 2.0, 20.0]]], $cSale->makeArray(fn(\selling\Sale $eSale) => $this->getItems($eSale)));

	}

	// Le prix du catalogue choisi pour une vente de toute la feuille ne vaut pas par adhérent
	public function testImportsTheMembersAtTheSheetPrice(): void {

		$eDocumentSheet = $this->depositSheet();

		$this->associate($eDocumentSheet, [
			'Panier à 20 €' => $this->createProduct('Panier', 'kg', privatePrice: 18.0),
			'Oeufs' => $this->createProduct('Oeufs', 'one', privatePrice: 3.0),
		]);

		$eDocumentSheet['pricing'] = Document::CATALOG;
		DocumentLib::update($eDocumentSheet, ['pricing']);

		$eDocumentWaiting = DocumentLib::getWaiting($this->eStructure)->find(fn(Document $eDocument) => $eDocument->is($eDocumentSheet))->first();

		$this->assertEquals([], $eDocumentWaiting['control']['quantityMissing'], 'la liste des ventes à importer lit le prix de la feuille');
		$this->assertTrue($eDocumentWaiting['control']['ready'], 'la feuille y est à importer');

		$cSale = ImportLib::importSheet($this->getSheet($eDocumentSheet));

		$this->assertEquals([['Panier', 1.0, 20.0], ['Oeufs', 1.0, 3.5]], $this->getItems($cSale->first()));
		$this->assertEquals(Document::CATALOG, $this->getDocument($eDocumentSheet)['pricing'], 'le choix reste pour une vente de toute la feuille');

	}

	private function assertRefused(Document $eDocumentSheet, string $fail, string $message): void {

		$sales = \selling\Sale::model()->whereStructure($this->eStructure)->count();

		$fw = new \FailWatch();

		try {
			ImportLib::importSheet($this->getSheet($eDocumentSheet));
			$this->assertTrue(FALSE, $message.' : l\'import est refusé');
		} catch(\FailAction) {
		}

		$this->assertTrue($fw->has($fail), $message.' '.$fw);
		$this->assertEquals(Document::READ, $this->getDocument($eDocumentSheet)['status'], $message);
		$this->assertEquals($sales, \selling\Sale::model()->whereStructure($this->eStructure)->count(), $message);

	}

	// La TVA saisie sur une ligne de la feuille, comme `line:doUpdateVat` l'écrit
	private function updateVat(Document $eDocumentSheet, string $label, array $input): \FailWatch {

		$eLine = $this->getLineSheet($eDocumentSheet, $label);

		$fw = new \FailWatch();

		$eLine->build(LineLib::getPropertiesUpdate('vat'), $input, new \PropertyList('update'));

		if($fw->ok()) {
			LineLib::updateVat($eLine);
		}

		return $fw;

	}

	// La feuille associée, sauf une ligne, sans produit
	private function freeLine(Document $eDocumentSheet, string $label): Line {

		$this->associateSheet($eDocumentSheet);

		$eLine = $this->getLineSheet($eDocumentSheet, $label);
		$eLine['free'] = TRUE;

		LineLib::associate($eLine, 'free');

		SheetLib::fillMode($eDocumentSheet);

		return $this->getLineSheet($eDocumentSheet, $label);

	}

	private function getRates(\Collection $cSale): array {

		return \selling\Item::model()
			->select(['name', 'number', 'unitPrice', 'vatRate'])
			->whereSale('IN', $cSale)
			->sort(['id' => SORT_ASC])
			->getCollection()
			->makeArray(fn(\selling\Item $eItem) => [$eItem['name'], $eItem['number'], $eItem['unitPrice'], $eItem['vatRate']]);

	}

	private function getLineMemory(float $quantity, float $amount): Line {

		return new Line([
			'label' => 'Panier',
			'unit' => new \product\Unit(),
			'quantity' => $quantity,
			'amountIncludingVat' => $amount,
			'unitPrice' => NULL,
			'quantitySale' => NULL,
		]);

	}

	private function getLineSheet(Document $eDocumentSheet, string $label): Line {
		return LineLib::getByDocument($eDocumentSheet)->find(fn(Line $eLine) => $eLine['label'] === $label)->first();
	}

	private function depositSheet(\selling\Customer $eCustomer = new \selling\Customer()): Document {

		$eDocument = new Document(['customer' => $eCustomer->notEmpty() ? $eCustomer : $this->getCustomer()]);

		DocumentLib::create($eDocument, new \Collection([FileLib::build(\util\XlsBookTest::getBook($this->getRows()), 0)]));

		$this->read($eDocument, fn() => throw new \Exception('Une feuille AmapJ ne part pas à la lecture'));

		return $this->getDocument($eDocument);

	}

	private function associateSheet(Document $eDocumentSheet): void {

		$this->associate($eDocumentSheet, [
			'Panier à 20 €' => $this->createProduct('Panier', 'one', privatePrice: 18.0),
			'Oeufs' => $this->createProduct('Oeufs', 'one', privatePrice: 3.0),
		]);

	}

	private function getSheet(Document $eDocumentSheet): Document {
		return $this->getDocument($eDocumentSheet);
	}

	private function createMember(string $firstName, string $lastName): \selling\Customer {

		$eCustomer = new \selling\Customer([
			'structure' => $this->eStructure,
			'user' => new \user\User(),
			'type' => \selling\Customer::PRIVATE,
			'destination' => \selling\Customer::INDIVIDUAL,
			'firstName' => $firstName,
			'lastName' => $lastName,
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR'),
		]);

		\selling\CustomerLib::create($eCustomer);

		return $eCustomer;

	}

	private function getItems(\selling\Sale $eSale): array {

		return \selling\Item::model()
			->select(['name', 'number', 'unitPrice'])
			->whereSale($eSale)
			->sort(['id' => SORT_ASC])
			->getCollection()
			->makeArray(fn(\selling\Item $eItem) => [$eItem['name'], $eItem['number'], $eItem['unitPrice']]);

	}

	private function getDuplicateIds(Document $eDocument): array {

		$eDocumentDuplicate = DocumentLib::getDuplicate($this->getDocument($eDocument));

		return $eDocumentDuplicate->empty() ? [] : [$eDocumentDuplicate['id']];

	}

}
?>
