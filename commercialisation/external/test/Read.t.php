<?php
namespace external;

/**
 * La lecture des trois documents (R-40, R-43) : ce que le PHP tire de ce que le modèle relève, sur des
 * réponses simulées. Une facture se lit en PDF, en hors taxes, avec sa ventilation de TVA par taux ;
 * chaque cause de refus (R-41, R-41b, R-42, R-42b, CL-74) arrête le document avant ses lignes.
 *
 * Lancement : dev/test package=external file=Read
 */
class ReadTest extends ImportFixtureTest {

	const HENRRI_SPECIMEN = [
		'type' => 'facture',
		'conversation' => FALSE,
		'depot_vente' => FALSE,
		'releve_ventes' => FALSE,
		'nature' => 'specimen',
		'balance' => NULL,
		'rapport' => NULL,
		'numero' => '26-10-1',
		'logiciel' => 'Henrri',
		'date_document' => '2026-10-06',
		'date_livraison' => NULL,
		'date_phrase' => NULL,
		'date_echeance' => '2026-10-06',
		'base' => 'ht',
		'total' => 168.0,
		'tva' => 28.0,
		'tva_par_taux' => [
			['taux' => 20, 'base' => 140.0, 'tva' => 28.0],
		],
		'especes' => NULL,
		'hors_especes' => NULL,
		'tickets' => NULL,
		'tickets_vendeurs' => [],
		'commission' => NULL,
		'acquittee' => NULL,
		'cloture' => NULL,
		'emetteur' => ['nom' => 'SAS OTF', 'siren' => NULL, 'tva' => NULL, 'adresse' => '63450 SAINT-AMANT-TALLENDE', 'email' => 'facturation@example.org'],
		'client' => ['nom' => 'MON CLIENT PRO', 'siren' => NULL, 'tva' => '0123456789', 'adresse' => '1 RUE DE LA FIBRE, 68000 HENRIVILLE', 'email' => NULL],
		'articles' => [
			['numero' => '', 'libelle' => 'Test produit', 'quantite' => 1.0, 'unite' => NULL, 'pieces' => NULL, 'passages' => NULL, 'montant' => 20.0, 'montant_ht' => NULL, 'tva' => NULL, 'taux' => 20.0, 'conditionnement' => NULL, 'contenu' => NULL, 'photo' => 1],
			['numero' => '', 'libelle' => 'Test service', 'quantite' => 1.0, 'unite' => NULL, 'pieces' => NULL, 'passages' => NULL, 'montant' => 120.0, 'montant_ht' => NULL, 'tva' => NULL, 'taux' => 20.0, 'conditionnement' => NULL, 'contenu' => NULL, 'photo' => 1],
		],
	];

	const HENRRI_PROVISIONAL = [
		'type' => NULL,
		'conversation' => FALSE,
		'depot_vente' => FALSE,
		'releve_ventes' => FALSE,
		'nature' => 'brouillon',
		'balance' => NULL,
		'rapport' => NULL,
		'numero' => 'I-26-10-4 (PROVISOIRE)',
		'logiciel' => 'Henrri',
		'date_document' => '2026-10-06',
		'date_livraison' => NULL,
		'date_phrase' => NULL,
		'date_echeance' => NULL,
		'base' => 'ht',
		'total' => 0.0,
		'tva' => 0.0,
		'tva_par_taux' => [],
		'especes' => NULL,
		'hors_especes' => NULL,
		'tickets' => NULL,
		'tickets_vendeurs' => [],
		'commission' => NULL,
		'acquittee' => NULL,
		'cloture' => NULL,
		'emetteur' => ['nom' => 'SAS OTF', 'siren' => NULL, 'tva' => NULL, 'adresse' => '63450 SAINT-AMANT-TALLENDE', 'email' => 'facturation@example.org'],
		'client' => ['nom' => 'MON CLIENT PRO', 'siren' => NULL, 'tva' => '0123456789', 'adresse' => '1 RUE DE LA FIBRE, 68000 HENRIVILLE', 'email' => NULL],
		'articles' => [],
	];

	/**
	 * Une facture hors taxes, sans colonne de TVA par ligne : la TVA imprimée par taux se répartit sur
	 * les lignes de ce taux au prorata de leur montant, le reste du centime sur la dernière (R-45), et
	 * chaque ligne est ramenée à son montant TTC.
	 */
	public function testReadInvoice(): void {

		$this->setClock(self::NOW);

		$siren = $this->getSiren();

		$eDocument = $this->readDocument([
			'type' => 'facture',
			'numero' => 'F-2026-12',
			'logiciel' => 'Henrri',
			'date_document' => '2026-10-01',
			'date_livraison' => '2026-09-30',
			'date_echeance' => '2026-10-31',
			'base' => 'ht',
			'total' => 117.50,
			'tva' => NULL,
			'tva_par_taux' => [
				['taux' => 5.5, 'base' => 100.00, 'tva' => 5.50],
				['taux' => 20, 'base' => 10.00, 'tva' => 2.00],
			],
			'acquittee' => FALSE,
			'emetteur' => ['nom' => 'GAEC du Pré', 'siren' => $siren.'00017', 'tva' => NULL, 'adresse' => NULL, 'email' => NULL],
			'client' => ['nom' => 'Épicerie du coin', 'siren' => '000000018', 'tva' => NULL, 'adresse' => '1 rue Haute', 'email' => NULL],
		], [
			$this->getArticle('Carottes', 33.33, 5.5),
			$this->getArticle('Poireaux', 33.33, 5.5),
			$this->getArticle('Navets', 33.34, 5.5),
			$this->getArticle('Confiture', 10.00, 20),
		], pdf: TRUE);

		$this->assertEquals(Document::READ, $eDocument['status']);
		$this->assertEquals(Document::INVOICE, $eDocument['type']);
		$this->assertEquals(Document::EXCLUDING, $eDocument['taxes']);
		$this->assertEquals('F-2026-12', $eDocument['number']);
		$this->assertEquals(NULL, $eDocument['scale'], 'une facture ne porte pas de numéro de balance');
		$this->assertEquals('Henrri', $eDocument['software']);
		$this->assertEquals('2026-10-01', $eDocument['documentDate']);
		$this->assertEquals('2026-09-30', $eDocument['date'], 'la date de livraison fait la date de la vente (R-52)');
		$this->assertEquals('2026-10-31', $eDocument['dueDate']);
		$this->assertEquals(FALSE, $eDocument['paid'], 'une facture reste à payer quand elle le dit (R-54)');
		$this->assertEquals(7.50, $eDocument['vat'], 'la TVA totale se lit dans sa ventilation');
		$this->assertEquals($siren, $eDocument['seller']['siren'], 'le SIREN se tire du SIRET');
		$this->assertEquals($siren.'00017', $eDocument['seller']['siret'], 'le SIRET imprimé se garde entier');
		$this->assertEquals(NULL, $eDocument['sellerConfirmed'], 'un émetteur au SIREN de la structure n\'a rien à confirmer');
		$this->assertEquals('Épicerie du coin', $eDocument['buyer']['name']);
		$this->assertEquals(NULL, $eDocument['buyer']['siret'], 'un SIREN seul ne fait pas un SIRET');
		$this->assertEquals(2, count($eDocument['vatRates']));

		$cLine = LineLib::getByDocument($eDocument);

		$this->assertEquals([1.83, 1.83, 1.84, 2.00], $cLine->getColumn('vatAmount'), 'la TVA de chaque taux, répartie au prorata');
		$this->assertEquals([35.16, 35.16, 35.18, 12.00], $cLine->getColumn('amountIncludingVat'), 'chaque ligne ramenée au TTC');
		$this->assertEquals([5.50, 5.50, 5.50, 20.00], $cLine->getColumn('vatRate'));
		$this->assertEquals([TRUE, TRUE, TRUE, TRUE], $cLine->getColumn('vatDeduced'), 'une TVA répartie est déduite');

	}

	/**
	 * L'émetteur d'une facture que la lecture ne reconnaît pas comme la structure reste à confirmer
	 * (CL-83) : sans nom ni SIREN, ou sous un autre nom sans SIREN. Le nom de la structure, comparé sans
	 * casse ni accents, n'a rien à confirmer, ni un ticket, que la structure n'émet pas sous son nom. Le
	 * client imprimé garde son code postal et sa ville, que « Créer ce client » reprend.
	 */
	public function testSellerConfirmed(): void {

		$this->setClock(self::NOW);

		$articles = [$this->getArticle('Carottes', 1581.00, 5.5)];

		$eDocument = $this->readDocument(['type' => 'facture'], $articles, pdf: TRUE);

		$this->assertEquals(Document::READ, $eDocument['status']);
		$this->assertEquals(FALSE, $eDocument['sellerConfirmed'], 'une facture sans émetteur');

		$eDocument = $this->readDocument([
			'type' => 'facture',
			'emetteur' => $this->getParty('Une autre structure', NULL),
		], $articles, pdf: TRUE);

		$this->assertEquals(FALSE, $eDocument['sellerConfirmed'], 'un autre nom, sans SIREN');

		$name = \structure\StructureLib::getById($this->eStructure['id'])['name'];

		$eDocument = $this->readDocument([
			'type' => 'facture',
			'emetteur' => $this->getParty(mb_strtoupper($name), NULL),
			'client' => ['nom' => 'Épicerie du coin', 'siren' => '00000001800036', 'tva' => NULL, 'adresse' => '1 rue Haute', 'code_postal' => '43000', 'ville' => 'Le Puy-en-Velay', 'email' => NULL],
		], $articles, pdf: TRUE);

		$this->assertEquals(NULL, $eDocument['sellerConfirmed'], 'le nom de la structure, en capitales');
		$this->assertEquals('00000001800036', $eDocument['buyer']['siret']);
		$this->assertEquals('000000018', $eDocument['buyer']['siren']);
		$this->assertEquals('43000', $eDocument['buyer']['postcode']);
		$this->assertEquals('Le Puy-en-Velay', $eDocument['buyer']['city']);

		$eDocument = $this->readDocument(['type' => 'caisse'], $articles);

		$this->assertEquals(NULL, $eDocument['sellerConfirmed'], 'un ticket de caisse');

		// Une structure sans SIRET ne se monte pas dans la base de décor : la règle ne lit que le
		// SIRET et les noms de la structure, un élément construit suffit à la poser
		$eStructureWithoutSiret = new \structure\Structure(['siret' => NULL, 'name' => 'Les Jardins', 'legalName' => NULL]);
		$eDocumentPrinted = new Document([
			'type' => Document::INVOICE,
			'seller' => ['name' => 'Les Jardins', 'siren' => '000000018'],
		]);

		$this->assertEquals(FALSE, ReadLib::getSellerConfirmed($eDocumentPrinted, $eStructureWithoutSiret), 'un SIREN imprimé que la structure ne peut pas comparer, même sous son nom');

		$eDocumentPrinted['seller'] = ['name' => 'Les Jardins', 'siren' => NULL];

		$this->assertEquals(NULL, ReadLib::getSellerConfirmed($eDocumentPrinted, $eStructureWithoutSiret), 'le même nom sans SIREN se reconnaît');

	}

	/**
	 * Le taux imprimé sur une ligne prime sur son taux apparent, que l'arrondi d'une petite ligne
	 * éloigne : 0,02 € de TVA sur 0,20 € hors taxes paraissent 10 %, la ligne imprime 5,5 %.
	 */
	public function testRatePrinted(): void {

		$eStructure = \structure\StructureLib::getById($this->eStructure['id']);

		$eLine = new Line(['vatRate' => 5.5, 'vatAmount' => 0.02, 'amountIncludingVat' => 0.22, 'vatDeduced' => FALSE, 'product' => new \product\Product()]);

		$this->assertEquals(5.5, DocumentLib::getRate($eStructure, $eLine), 'le taux imprimé');

		$eLine['vatRate'] = NULL;

		$this->assertEquals(10.0, DocumentLib::getRate($eStructure, $eLine), 'sans taux imprimé, le taux apparent');

		$eLine['vatRate'] = 7.0;

		$this->assertEquals(10.0, DocumentLib::getRate($eStructure, $eLine), 'un taux imprimé que la structure ne connaît pas ne désigne rien');

		// Une TVA ni imprimée ni répartie : la TVA nulle de la lecture ne désigne aucun taux, celui du
		// produit le donne (décidé le 2026-10-12)
		$eLine->merge(['vatRate' => NULL, 'vatAmount' => 0.0, 'vatDeduced' => TRUE]);

		$this->assertEquals(NULL, DocumentLib::getRate($eStructure, $eLine), 'sans produit, aucun taux');
		$this->assertEquals(5.5, DocumentLib::getRate($eStructure, $eLine, new \product\Product(['profile' => \product\Product::FOOD, 'vat' => 2])), 'le taux du produit suggéré');

		$eLine['product'] = new \product\Product(['profile' => \product\Product::FOOD, 'vat' => 4]);

		$this->assertEquals(20.0, DocumentLib::getRate($eStructure, $eLine, new \product\Product(['profile' => \product\Product::FOOD, 'vat' => 2])), 'le produit associé passe avant la suggestion');

	}

	/**
	 * Un ticket de caisse TTC qui n'imprime qu'un taux : il vaut pour toutes ses lignes. Une date de
	 * livraison à venir ne fait pas la date de la vente, celle du document la remplace (R-52).
	 */
	public function testReadReceipt(): void {

		$this->setClock(self::NOW);

		$eDocument = $this->readDocument([
			'type' => 'caisse',
			'numero' => '000123',
			'date_document' => '2026-10-04',
			'date_livraison' => '2026-10-10',
			'total' => 21.10,
			'tva' => 1.10,
			'tva_par_taux' => [
				['taux' => 5.5, 'base' => 20.00, 'tva' => 1.10],
			],
			'acquittee' => TRUE,
		], [
			$this->getArticle('Carottes', 10.55, NULL),
			$this->getArticle('Poireaux', 10.55, NULL),
		]);

		$this->assertEquals(Document::READ, $eDocument['status']);
		$this->assertEquals(Document::RECEIPT, $eDocument['type']);
		$this->assertEquals('000123', $eDocument['number']);
		$this->assertEquals('2026-10-04', $eDocument['date']);
		$this->assertEquals(NULL, $eDocument['paid'], 'un ticket de caisse ne dit pas s\'il est payé');

		$cLine = LineLib::getByDocument($eDocument);

		$this->assertEquals([0.55, 0.55], $cLine->getColumn('vatAmount'));
		$this->assertEquals([10.55, 10.55], $cLine->getColumn('amountIncludingVat'), 'une ligne TTC garde son montant');
		$this->assertEquals([5.50, 5.50], $cLine->getColumn('vatRate'), 'le seul taux imprimé vaut pour toutes les lignes');

	}

	/**
	 * Un rapport de ventes par article de Square imprime chaque article puis, en retrait, ses variantes,
	 * que la lecture rend « Article, Variante », une ligne par variante. La variante qui ne distingue
	 * rien tombe, celle qui distingue reste, et deux variantes d'un même article aux mêmes chiffres
	 * restent deux lignes. Une ligne relue sur la photo suivante avec l'article seul se reconnaît à son
	 * libellé recomposé et ne compte qu'une fois.
	 */
	public function testReadVariants(): void {

		$this->setClock(self::NOW);

		$eDocument = $this->readDocument([
			'type' => 'caisse',
			'logiciel' => 'Square',
			'date_document' => '2026-10-04',
			'total' => 130.10,
			'tva' => NULL,
		], [
			$this->getArticle('Ail, Standard', 9.94, 5.5),
			$this->getArticle('Ail', 9.94, 5.5, photo: 2),
			$this->getArticle('Butternut,standard', 26.43, 5.5),
			$this->getArticle('Chou pommé, Blanc', 3.60, 5.5),
			$this->getArticle('Chou pommé, Rouge', 3.60, 5.5),
			$this->getArticle('Pomme de terre, Chair ferme', 49.22, 5.5),
			$this->getArticle('Potimarron, Article de base', 29.56, 5.5),
			$this->getArticle('Oignon, oignon', 0.25, 5.5),
			$this->getArticle('Persil', 7.50, 5.5),
		]);

		$cLine = LineLib::getByDocument($eDocument);

		$this->assertEquals(
			['Ail', 'Butternut', 'Chou pommé, Blanc', 'Chou pommé, Rouge', 'Pomme de terre, Chair ferme', 'Potimarron', 'Oignon', 'Persil'],
			$cLine->getColumn('label'),
			'une variante générique ou qui répète l\'article tombe, une variante qui distingue reste'
		);
		$this->assertEquals(0.0, DocumentLib::getControl($eDocument, $cLine, \structure\StructureLib::getById($this->eStructure['id']))['amountGap'], 'la ligne relue sur la seconde photo ne compte qu\'une fois');

	}

	/**
	 * Un rapport de balance réduit à ses totaux, sans article (lecture réelle d'une balance CAS CT100,
	 * le 08/10/2026) : un « Divers » sans produit par taux de sa ventilation, au montant TTC du taux. Les
	 * groupes à zéro que la balance imprime ne sont pas des ventes, et une base absente se déduit de la
	 * TVA, sauf à 0 % où rien ne la donne.
	 */
	public function testReadBalanceWithoutArticles(): void {

		$this->setClock(self::NOW);

		$eDocument = $this->readDocument([
			'type' => 'balance',
			'rapport' => '00235',
			'total' => 1342.79,
			'tva' => 71.38,
			'tva_par_taux' => [
				['taux' => 0, 'base' => 0.00, 'tva' => 0.00],
				['taux' => 5.5, 'base' => 1261.41, 'tva' => 69.38],
				['taux' => 10, 'base' => 0.00, 'tva' => 0.00],
				['taux' => 20, 'base' => NULL, 'tva' => 2.00],
				['taux' => 0, 'base' => NULL, 'tva' => 0.00],
			],
		], []);

		$this->assertEquals(Document::READ, $eDocument['status']);

		$cLine = LineLib::getByDocument($eDocument);

		$this->assertEquals(2, $cLine->count(), 'une ligne par taux qui porte une vente');
		$this->assertEquals([1330.79, 12.00], $cLine->getColumn('amountIncludingVat'), 'la base du taux augmentée de sa TVA');
		$this->assertEquals([69.38, 2.00], $cLine->getColumn('vatAmount'));
		$this->assertEquals([5.50, 20.00], $cLine->getColumn('vatRate'));
		$this->assertEquals([TRUE, TRUE], $cLine->getColumn('free'), 'une ligne de taux est sans produit');
		$this->assertEquals([new LineUi()->getLabelRemainder(5.5), new LineUi()->getLabelRemainder(20)], $cLine->getColumn('label'));

	}

	/**
	 * Un rapport qui détaille ses tickets par vendeur (Z 00497 de la structure 7, 89 et 85 clients) en
	 * compte la somme, même quand la lecture rend le premier vendeur pour le rapport entier. Un nombre
	 * imprimé pour le rapport entier reste le sien, et une liste de vendeurs hors du schéma ne coûte
	 * que le nombre de tickets.
	 */
	public function testReadBalanceTicketsByOperator(): void {

		$this->setClock(self::NOW);

		foreach([
			[89, [89, 85], 174, 'le premier vendeur lu pour le rapport cède la somme'],
			[NULL, [89, 85], 174, 'un rapport qui ne l\'imprime que par vendeur en prend la somme'],
			[NULL, [89], 89, 'un seul vendeur'],
			[174, [89, 85], 174, 'la somme imprimée'],
			[183, [], 183, 'un rapport sans vendeur'],
			[NULL, [89, '85'], NULL, 'une liste hors du schéma'],
			[183, [89, '85'], 183, 'une liste hors du schéma laisse le nombre imprimé'],
			[NULL, 'deux vendeurs', NULL, 'une liste qui n\'en est pas une'],
		] as [$tickets, $ticketsOperators, $expected, $message]) {

			$eDocument = $this->readDocument([
				'type' => 'balance',
				'tickets' => $tickets,
				'tickets_vendeurs' => $ticketsOperators,
			], []);

			$this->assertEquals(Document::READ, $eDocument['status'], $message.' : le rapport se lit');
			$this->assertEquals($expected, $eDocument['tickets'], $message);

		}

	}

	/**
	 * Un ticket dont les articles lus n'atteignent pas le total se complète d'un « Divers » par taux qui
	 * ne tombe pas juste, au reste de ce taux, et son contrôle des totaux passe. Une facture ne se
	 * complète pas : l'écart s'y corrige.
	 */
	public function testReadRemainder(): void {

		$this->setClock(self::NOW);

		$reading = [
			'type' => 'caisse',
			'numero' => '000124',
			'date_document' => '2026-10-04',
			'total' => 43.65,
			'tva' => 3.65,
			'tva_par_taux' => [
				['taux' => 5.5, 'base' => 30.00, 'tva' => 1.65],
				['taux' => 20, 'base' => 10.00, 'tva' => 2.00],
			],
		];

		// Un article offert, sans taux, ne pèse dans aucun reste
		$eDocument = $this->readDocument($reading, [
			$this->getArticle('Carottes', 10.55, 5.5),
			$this->getArticle('Persil offert', 0.00, NULL),
		]);

		$cLine = LineLib::getByDocument($eDocument);

		$this->assertEquals(['Carottes', 'Persil offert', new LineUi()->getLabelRemainder(5.5), new LineUi()->getLabelRemainder(20)], $cLine->getColumn('label'));
		$this->assertEquals([10.55, 0.00, 21.10, 12.00], $cLine->getColumn('amountIncludingVat'), 'le reste de chaque taux');
		$this->assertEquals([0.55, 0.00, 1.10, 2.00], $cLine->getColumn('vatAmount'));
		$this->assertEquals([FALSE, FALSE, TRUE, TRUE], $cLine->getColumn('free'), 'un « Divers » est sans produit');
		$this->assertEquals(0.0, DocumentLib::getControl($eDocument, $cLine, \structure\StructureLib::getById($this->eStructure['id']))['amountGap'], 'le ticket complété tombe juste');

		$eInvoice = $this->readDocument(['type' => 'facture', 'numero' => 'F-124'] + $reading, [
			$this->getArticle('Carottes', 10.55, 5.5),
		], pdf: TRUE);

		$this->assertEquals(Document::READ, $eInvoice['status']);

		$this->assertEquals(['Carottes'], LineLib::getByDocument($eInvoice)->getColumn('label'), 'une facture ne se complète pas');

		// Un article dont le taux reste inconnu n'est décompté d'aucun taux : le ticket ne se complète pas
		$eDocumentUnknown = $this->readDocument(['numero' => '000125'] + $reading, [
			$this->getArticle('Carottes', 10.55, NULL),
		]);

		$this->assertEquals(['Carottes'], LineLib::getByDocument($eDocumentUnknown)->getColumn('label'), 'aucun « Divers » ne refait l\'article au taux inconnu');

	}

	/**
	 * Un document que le modèle ne reconnaît pas comme une vente est illisible, pas refusé.
	 */
	public function testReadUnknown(): void {

		$this->setClock(self::NOW);

		$eDocument = $this->readDocument(['type' => NULL, 'autre' => NULL], [$this->getArticle('Carottes', 10.00, 5.5)]);

		$this->assertEquals(Document::UNREADABLE, $eDocument['status']);
		$this->assertEquals(0, LineLib::getByDocument($eDocument)->count());

	}

	/**
	 * Une lecture qui lève à chaque essai (CL-33) : le document reste en lecture tant que la file
	 * retente, passe à « lecture interrompue » au dernier essai, l'exception remontant toujours pour que
	 * la tâche finisse en échec. Il attend alors dans les ventes, et s'abandonne ou se redépose.
	 */
	public function testReadFailed(): void {

		$this->setClock(self::NOW);

		$failing = fn() => throw new \Exception('Lecture indisponible');

		$eDocument = $this->depositFailing($failing);

		$this->assertEquals(Document::FAILED, $this->getDocument($eDocument)['status'], 'lecture interrompue au dernier essai');
		$this->assertEquals(0, LineLib::getByDocument($eDocument)->count(), 'aucune ligne');
		$this->assertTrue(in_array($eDocument['id'], DocumentLib::getWaiting($this->eStructure)->getIds()), 'il attend dans les ventes');

		$eDocumentFailed = $this->getDocument($eDocument);
		$this->assertTrue($eDocumentFailed->acceptAbandon(), 'il s\'abandonne, et se redépose par le même chemin');

		DocumentLib::abandon($eDocumentFailed);
		$this->assertEquals(Document::ABANDONED, $this->getDocument($eDocument)['status'], 'abandonné');

		$eDocument = $this->depositFailing($failing);

		$eDocumentNew = new Document();
		DocumentLib::create($eDocumentNew, new \Collection([FileLib::build(self::PDF, 0)]), $this->getDocument($eDocument));

		$this->assertEquals(Document::READING, $this->getDocument($eDocumentNew)['status'], 'le document redéposé part en lecture');
		$this->assertEquals(Document::ABANDONED, $this->getDocument($eDocument)['status'], 'celui qu\'il remplace est abandonné');

	}

	/**
	 * Un document abandonné pendant la dernière lecture le reste : l'échec ne le ramène pas.
	 */
	public function testReadFailedAfterAbandon(): void {

		$this->setClock(self::NOW);

		$eDocument = $this->deposit();

		$abandoning = function() use($eDocument) {
			DocumentLib::abandon($this->getDocument($eDocument));
			throw new \Exception('Lecture indisponible');
		};

		$this->assertTrue($this->readThrows($eDocument, $abandoning, \queue\QueueLib::TRIES - 1), 'le dernier essai lève');
		$this->assertEquals(Document::ABANDONED, $this->getDocument($eDocument)['status'], 'toujours abandonné');

	}

	/**
	 * Le rattrapage du jour : un document dont la tâche a échoué hors du consommateur, ou a disparu,
	 * passe en lecture interrompue ; celui dont la tâche attend encore est laissé à la file.
	 */
	public function testRescue(): void {

		$this->setClock(self::NOW);

		$eDocumentFailed = $this->deposit();
		$eDocumentLost = $this->deposit();
		$eDocumentPending = $this->deposit();

		// La file seule met une tâche en échec ou la purge : le décor pose ces deux états à la main,
		// `TaskLib` n'ayant aucun chemin qui les fabrique hors d'un passage de la file
		\queue\Task::model()
			->whereReference($this->eStructure['id'])
			->whereAction(ReadLib::TREAT)
			->whereElement($eDocumentFailed['id'])
			->update(['status' => \queue\Task::FAILED, 'tries' => \queue\QueueLib::TRIES]);

		\queue\Task::model()
			->whereReference($this->eStructure['id'])
			->whereAction(ReadLib::TREAT)
			->whereElement($eDocumentLost['id'])
			->delete();

		ReadLib::rescueStructure($this->eStructure);

		$this->assertEquals(Document::FAILED, $this->getDocument($eDocumentFailed)['status'], 'tâche échouée : lecture interrompue');
		$this->assertEquals(Document::FAILED, $this->getDocument($eDocumentLost)['status'], 'tâche disparue : lecture interrompue');
		$this->assertEquals(Document::READING, $this->getDocument($eDocumentPending)['status'], 'tâche en attente : laissée à la file');

	}

	private function deposit(): Document {

		$eDocument = new Document(['customer' => $this->getCustomer()]);
		DocumentLib::create($eDocument, new \Collection([FileLib::build(self::PDF, 0)]));

		return $eDocument;

	}

	// Un document déposé, lu par la file jusqu'à son dernier essai, chacun levant
	private function depositFailing(\Closure $failing): Document {

		$eDocument = $this->deposit();

		for($tries = 0; $tries < \queue\QueueLib::TRIES - 1; $tries++) {
			$this->assertTrue($this->readThrows($eDocument, $failing, $tries), 'l\'essai '.($tries + 1).' lève, pour que la file le retente');
			$this->assertEquals(Document::READING, $this->getDocument($eDocument)['status'], 'toujours en lecture après l\'essai '.($tries + 1));
		}

		$this->assertTrue($this->readThrows($eDocument, $failing, \queue\QueueLib::TRIES - 1), 'le dernier essai lève aussi, pour que la tâche finisse en échec');

		return $eDocument;

	}

	private function readThrows(Document $eDocument, \Closure $read, int $tries): bool {

		try {
			$this->read($eDocument, $read, $tries);
		} catch(\Exception) {
			return TRUE;
		}

		return FALSE;

	}

	/**
	 * Chaque cause de refus : le document garde ce qui le nomme, mais aucune ligne.
	 */
	public function testRefusals(): void {

		$this->setClock(self::NOW);

		$siren = $this->getSiren();

		$articles = [$this->getArticle('Carottes', 10.55, 5.5)];

		foreach(ReadLib::REFUSALS as $nature => $refusal) {

			$eDocument = $this->readDocument(['type' => 'caisse', 'nature' => $nature], $articles);

			$this->assertEquals(Document::REFUSED, $eDocument['status'], $nature);
			$this->assertEquals($refusal, $eDocument['refusal'], $nature);
			$this->assertEquals(0, LineLib::getByDocument($eDocument)->count(), $nature);

		}

		$eDocument = $this->readDocument(['type' => 'facture', 'numero' => 'F-1'], $articles);

		$this->assertEquals(Document::PHOTO_INVOICE, $eDocument['refusal'], 'une facture en photos (R-41b)');
		$this->assertEquals('F-1', $eDocument['number'], 'le document refusé garde son numéro');

		$eDocument = $this->readDocument([
			'type' => 'facture',
			'emetteur' => $this->getParty('Grossiste', '000000018'),
		], $articles, pdf: TRUE);

		$this->assertEquals(Document::PURCHASE, $eDocument['refusal'], 'un émetteur dont le SIREN n\'est pas celui de la structure (R-42)');
		$this->assertEquals('Grossiste', $eDocument['seller']['name']);

		$eDocument = $this->readDocument([
			'type' => 'caisse',
			'client' => $this->getParty('Nous', $siren),
		], $articles);

		$this->assertEquals(Document::PURCHASE, $eDocument['refusal'], 'un client qui est la structure (R-42)');

		$eDocument = $this->readDocument([
			'type' => 'caisse',
			'emetteur' => $this->getParty('Un nom sans SIREN', NULL),
		], $articles);

		$this->assertEquals(Document::READ, $eDocument['status'], 'un émetteur sans SIREN ne se reconnaît pas comme autre');

		$eDocument = $this->readDocument(['type' => NULL, 'nature' => 'devis'], $articles);

		$this->assertEquals(Document::QUOTE, $eDocument['refusal'], 'un devis, que la lecture rend sans type');

		$eDocument = $this->readDocument([
			'type' => 'facture',
			'emetteur' => $this->getParty('Grossiste', '000000018'),
		], $articles);

		$this->assertEquals(Document::PURCHASE, $eDocument['refusal'], 'une facture d\'achat en photos est un achat, pas une facture à redéposer en PDF');

		$eDocument = $this->readDocument(['type' => 'balance', 'cloture' => FALSE], $articles);

		$this->assertEquals(Document::NOT_CLOSED, $eDocument['refusal'], 'un rapport imprimé sans remise à zéro');
		$this->assertEquals(0, LineLib::getByDocument($eDocument)->count(), 'un rapport non clôturé n\'a aucune ligne');

		$eDocument = $this->readDocument([
			'type' => 'balance',
			'cloture' => FALSE,
			'emetteur' => $this->getParty('Grossiste', '000000018'),
		], $articles);

		$this->assertEquals(Document::PURCHASE, $eDocument['refusal'], 'un rapport d\'un autre émetteur est un achat avant d\'être un rapport non clôturé');

		foreach([TRUE, NULL] as $closed) {

			$eDocument = $this->readDocument(['type' => 'balance', 'cloture' => $closed], $articles);

			$this->assertEquals(Document::READ, $eDocument['status'], 'un rapport remis à zéro, ou qui n\'en dit rien, se lit');

		}

		$eDocument = $this->readDocument(['type' => 'caisse', 'cloture' => FALSE], $articles);

		$this->assertEquals(Document::NOT_CLOSED, $eDocument['refusal'], 'un rapport X de caisse enregistreuse se refuse comme celui d\'une balance');

	}

	/**
	 * Un SIREN ou un SIRET lu dont la clé de Luhn est fausse est un chiffre mal lu, pas un autre
	 * émetteur : le ticket de balance se lit au lieu d'être refusé comme un achat. Le cas s'est vu le
	 * 19/10/2026, sur un rapport de balance dont deux chiffres du SIRET avaient été mal lus.
	 */
	public function testSirenKey(): void {

		$this->setClock(self::NOW);

		$siren = $this->getSiren();
		$articles = [$this->getArticle('Carottes', 10.55, 5.5)];

		$eDocument = $this->readDocument([
			'type' => 'balance',
			'cloture' => TRUE,
			'emetteur' => $this->getParty('Les Jardins', '00000001900001'),
		], $articles);

		$this->assertEquals(Document::READ, $eDocument['status'], 'un SIRET à clé fausse ne fait pas un achat');
		$this->assertEquals(NULL, $eDocument['seller']['siren']);
		$this->assertEquals(NULL, $eDocument['seller']['siret']);

		$eDocument = $this->readDocument([
			'type' => 'balance',
			'cloture' => TRUE,
			'emetteur' => $this->getParty('Les Jardins', '00000001900000'),
		], $articles);

		$this->assertEquals(NULL, $eDocument['seller']['siret'], 'un SIRET à clé juste dont le SIREN est faux');

		$eDocument = $this->readDocument([
			'type' => 'facture',
			'emetteur' => $this->getParty('GAEC du Pré', $siren.'00018'),
		], $articles, pdf: TRUE);

		$this->assertEquals(Document::READ, $eDocument['status']);
		$this->assertEquals($siren, $eDocument['seller']['siren'], 'un SIRET dont seul l\'établissement est faux garde son SIREN');
		$this->assertEquals(NULL, $eDocument['seller']['siret']);

		$eDocument = $this->readDocument([
			'type' => 'facture',
			'emetteur' => $this->getParty('Grossiste', '000000018'),
		], $articles, pdf: TRUE);

		$this->assertEquals(Document::PURCHASE, $eDocument['refusal'], 'un SIREN à clé juste qui n\'est pas celui de la structure reste un achat');

	}

	/**
	 * Deux lignes identiques sur la même photo sont deux ventes ; la même ligne sur deux photos qui se
	 * chevauchent n'en est qu'une (R-06).
	 */
	public function testLinesRepeated(): void {

		$cUnit = \product\UnitLib::getByStructure($this->eStructure);

		$cLine = ReadLib::getLines([
			$this->getArticle('Baguette', 1.20, 5.5, 0.06, photo: 1),
			$this->getArticle('Baguette', 1.20, 5.5, 0.06, photo: 1),
			$this->getArticle('Baguette', 1.20, 5.5, 0.06, photo: 2),
			$this->getArticle('Baguette', 1.20, 5.5, 0.06, photo: 2),
			$this->getArticle('Croissant', 1.10, 5.5, 0.06, photo: 2),
			$this->getArticle('Baguette', 1.20, 5.5, 0.06, photo: 3),
			$this->getArticle('Baguette', 1.20, 5.5, 0.06, photo: 3),
			$this->getArticle('Baguette', 1.20, 5.5, 0.06, photo: 3),
		], $cUnit);

		$this->assertEquals(['Baguette', 'Baguette', 'Croissant', 'Baguette'], $cLine->getColumn('label'), 'deux baguettes sur la photo 1, les mêmes sur la photo 2, une troisième sur la photo 3');

	}

	/**
	 * Un ticket de balance reçu le 10/10/2026 : l'article 40 coupé au bas de la
	 * photo 1 se lit « Corandre », entier en haut de la photo 2 « Coriandre ». Une seule ligne, au libellé
	 * le plus complet, et la TVA que seule la seconde ligne lue donne. Le même numéro lu avec une autre
	 * quantité est une autre vente.
	 */
	public function testLinesSameNumber(): void {

		$cUnit = \product\UnitLib::getByStructure($this->eStructure);

		$getArticle = fn(string $number, string $label, float $quantity, float $amount, ?float $vat, int $photo) => [
			'numero' => $number,
			'libelle' => $label,
			'quantite' => $quantity,
			'unite' => 'pcs',
			'pieces' => NULL,
			'passages' => NULL,
			'montant' => $amount,
			'montant_ht' => NULL,
			'tva' => $vat,
			'taux' => 5.5,
			'conditionnement' => NULL,
			'contenu' => NULL,
			'photo' => $photo,
		];

		$cLine = ReadLib::getLines([
			$getArticle('37', 'Concombre Court', 7.795, 30.05, 1.54, 1),
			$getArticle('40', 'Corandre', 6, 7.20, NULL, 1),
			$getArticle('37', 'Concombre Court', 7.795, 30.05, 1.54, 2),
			$getArticle('40', 'Coriandre', 6, 7.20, 0.36, 2),
			$getArticle('41', 'Courge Butternut', 14.105, 42.33, 2.20, 2),
			$getArticle('41', 'Courge Butternut', 2.5, 7.50, 0.39, 3),
		], $cUnit);

		$this->assertEquals(['Concombre Court', 'Coriandre', 'Courge Butternut', 'Courge Butternut'], $cLine->getColumn('label'));
		$this->assertEquals([1.54, 0.36, 2.20, 0.39], $cLine->getColumn('vatAmount'), 'la TVA de la lecture qui la donne');
		$this->assertEquals([7.795, 6.0, 14.105, 2.5], $cLine->getColumn('quantity'), 'une autre quantité est une autre vente');

	}

	/**
	 * Un ticket de balance reçu le 11/10/2026 vend sous les numéros 0 et 100 sans libellé. Ces deux lignes
	 * sont reprises sous « Article sans libellé », chacune sous son numéro, sinon leur montant finit en « Divers ».
	 */
	public function testLinesWithoutLabel(): void {

		$cUnit = \product\UnitLib::getByStructure($this->eStructure);

		$getArticle = fn(string $number, string $label, float $quantity, float $amount) => [
			'numero' => $number,
			'libelle' => $label,
			'quantite' => $quantity,
			'unite' => 'kg',
			'pieces' => NULL,
			'passages' => NULL,
			'montant' => $amount,
			'montant_ht' => NULL,
			'tva' => NULL,
			'taux' => 5.5,
			'conditionnement' => NULL,
			'contenu' => NULL,
			'photo' => 1,
		];

		$cLine = ReadLib::getLines([
			$getArticle('0', '', 16.175, 32.76),
			$getArticle('1', 'Ail', 0.655, 5.94),
			$getArticle('100', ' ', 0.615, 4.98),
		], $cUnit);

		$labelEmpty = new LineUi()->getLabelEmpty();

		$this->assertEquals([$labelEmpty, 'Ail', $labelEmpty], $cLine->getColumn('label'));
		$this->assertEquals(['0', '1', '100'], $cLine->getColumn('number'));
		$this->assertEquals([32.76, 5.94, 4.98], $cLine->getColumn('amountIncludingVat'));

	}

	/**
	 * Ticket de balance du 11/10/2026 : 68,60 de TVA lu pour 63,60 imprimé. La base, le taux et le total
	 * s'accordent sur 63,60, qui remplace la lecture. Sans cet accord, ou sur plusieurs taux, rien n'est réparé.
	 */
	public function testRepairVatRates(): void {

		$vatRates = [['rate' => 5.5, 'base' => 1156.27, 'vat' => 68.60]];

		$this->assertEquals([['rate' => 5.5, 'base' => 1156.27, 'vat' => 63.60]], ReadLib::repairVatRates($vatRates, 1219.87, Document::INCLUDING));

		$this->assertEquals($vatRates, ReadLib::repairVatRates($vatRates, 1250.00, Document::INCLUDING), 'le total ne confirme pas le taux');
		$this->assertEquals($vatRates, ReadLib::repairVatRates($vatRates, 1219.87, Document::EXCLUDING), 'hors taxes');
		$this->assertEquals($vatRates, ReadLib::repairVatRates($vatRates, NULL, Document::INCLUDING), 'sans total');

		$vatRatesWithoutBase = [['rate' => 5.5, 'base' => NULL, 'vat' => 68.60]];
		$this->assertEquals($vatRatesWithoutBase, ReadLib::repairVatRates($vatRatesWithoutBase, 1219.87, Document::INCLUDING), 'sans base');

		$vatRatesTwo = [['rate' => 5.5, 'base' => 100.00, 'vat' => 5.50], ['rate' => 20, 'base' => 100.00, 'vat' => 25.00]];
		$this->assertEquals($vatRatesTwo, ReadLib::repairVatRates($vatRatesTwo, 225.50, Document::INCLUDING), 'deux taux');

		$vatRatesRight = [['rate' => 5.5, 'base' => 1156.27, 'vat' => 63.60]];
		$this->assertEquals($vatRatesRight, ReadLib::repairVatRates($vatRatesRight, 1219.87, Document::INCLUDING), 'juste');

		// Par la lecture : la ventilation réparée fait la TVA du document et celle que se partagent les lignes
		$eDocument = $this->readDocument([
			'total' => 1219.87,
			'tva' => 68.60,
			'tva_par_taux' => [['taux' => 5.5, 'base' => 1156.27, 'tva' => 68.60]],
		], [
			$this->getArticle('Carotte', 1000.00, 5.5),
			$this->getArticle('Courge', 219.87, 5.5),
		]);

		$this->assertEquals(63.60, $eDocument['vat']);
		$this->assertEquals(63.60, $eDocument['vatRates'][0]['vat']);
		$this->assertEquals(63.60, round(LineLib::getByDocument($eDocument)->sum('vatAmount'), 2));

	}

	/**
	 * Sur un même taux, la TVA que des lignes impriment déjà sort de la ventilation avant que le reste
	 * se répartisse sur les lignes qui n'en impriment pas. Un ticket TTC garde la TVA de ses lignes ;
	 * une facture hors taxes ventilée l'ignore et répartit sa ventilation (lecture Henrri ci-dessous).
	 */
	public function testFillVatMixed(): void {

		$lines = ReadLib::fillVat([
			['amount' => 105.50, 'vat' => 5.50, 'rate' => 5.5],
			['amount' => 105.50, 'vat' => NULL, 'rate' => 5.5],
		], Document::INCLUDING, [['rate' => 5.5, 'base' => 200.00, 'vat' => 11.00]]);

		$this->assertEquals([5.50, 5.50], array_column($lines, 'vat'));

		$lines = ReadLib::fillVat([
			['amount' => 20.00, 'vat' => 20.0, 'rate' => 20.0],
			['amount' => 120.00, 'vat' => 20.0, 'rate' => 20.0],
		], Document::EXCLUDING, [['rate' => 20.0, 'base' => 140.00, 'vat' => 28.00]]);

		$this->assertEquals([4.00, 24.00], array_column($lines, 'vat'), 'un taux recopié en TVA de ligne ne compte pas');

	}

	/**
	 * Les deux factures d'essai Henrri, lues le 06/10/2026 par la lecture : les réponses sont figées
	 * telles quelles, l'adresse e-mail de l'émetteur seule remplacée par une adresse fictive. Le cas
	 * éprouve `write()` sur ce que le modèle rend vraiment, sans aucun appel. La lecture d'avant sa
	 * correction recopiait le taux de la colonne
	 * « TVA » en TVA de ligne : elle reste éprouvée, la garde de `fillVat()` devant tenir si le modèle
	 * y revient.
	 */
	public function testReadHenrri(): void {

		$this->setClock(self::NOW);

		$eDocument = $this->readResponse(self::HENRRI_SPECIMEN);

		$this->assertEquals(Document::REFUSED, $eDocument['status'], 'le filigrane SPECIMEN (CL-82)');
		$this->assertEquals(Document::SPECIMEN, $eDocument['refusal']);
		$this->assertEquals(Document::INVOICE, $eDocument['type']);
		$this->assertEquals('26-10-1', $eDocument['number']);
		$this->assertEquals('Henrri', $eDocument['software']);
		$this->assertEquals('2026-10-06', $eDocument['documentDate'], 'la date imprimée en toutes lettres');

		$eDocument = $this->readResponse(self::HENRRI_PROVISIONAL);

		$this->assertEquals(Document::REFUSED, $eDocument['status'], 'la facture provisoire, sans ligne et à 0,00 € (CL-81)');
		$this->assertEquals(Document::DRAFT, $eDocument['refusal']);

		// La même facture émise, sans le filigrane : aucune n'a été lue, elle se déduit du spécimen
		$eDocument = $this->readResponse(['nature' => 'vente'] + self::HENRRI_SPECIMEN);

		$this->assertEquals(Document::READ, $eDocument['status'], 'un émetteur sans SIREN n\'est pas refusé (CL-83)');
		$this->assertEquals(Document::EXCLUDING, $eDocument['taxes']);
		$this->assertEquals(NULL, $eDocument['paid'], '« à payer le » ne dit pas si la facture est payée (R-54)');
		$this->assertEquals(28.00, $eDocument['vat']);

		$cLine = LineLib::getByDocument($eDocument);

		$this->assertEquals([4.00, 24.00], $cLine->getColumn('vatAmount'), 'le taux de la colonne « TVA » n\'est pas une TVA');
		$this->assertEquals([24.00, 144.00], $cLine->getColumn('amountIncludingVat'), 'la somme retombe sur les 168,00 € imprimés (R-44)');

		$articles = self::HENRRI_SPECIMEN['articles'];

		foreach($articles as $index => $article) {
			$articles[$index]['tva'] = 20.0;
		}

		$eDocument = $this->readResponse(['nature' => 'vente', 'articles' => $articles] + self::HENRRI_SPECIMEN);

		$this->assertEquals([4.00, 24.00], LineLib::getByDocument($eDocument)->getColumn('vatAmount'), 'la lecture d\'avant sa correction, qui recopiait le taux en TVA');

	}

	/**
	 * Un PDF déposé, lu par une réponse du modèle rendue telle quelle.
	 */
	private function readResponse(array $reading): Document {

		$eDocument = new Document(['customer' => $this->getCustomer()]);

		DocumentLib::create($eDocument, new \Collection([FileLib::build(self::PDF, 0)]));

		$this->read($eDocument, fn() => $reading);

		return $this->getDocument($eDocument);

	}

}
?>
