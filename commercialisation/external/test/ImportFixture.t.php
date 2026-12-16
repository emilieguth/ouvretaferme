<?php
namespace external;

/**
 * Le décor des tests du package : la structure F1, assujettie et française, un point de vente client, les
 * produits du ticket d'exemple, et un ticket lu par une lecture simulée. Rien n'est emprunté à la dev :
 * produits et client sont créés dans la transaction de la méthode, et la structure de décor est semée
 * par `structure/configure/fixtureAi`.
 *
 * Le ticket d'exemple, transcrit de la photo d'un vrai ticket :
 * balance 1, rapport 20261003001, 30 lignes dont 2 à zéro, 1 581,00 € dont 82,40 € de TVA, lu sur
 * trois photos qui se chevauchent.
 *
 * L'horloge est figée au 5 octobre 2026, lendemain du ticket : la date tirée du rapport n'est
 * acceptée que si elle n'est pas à venir.
 *
 * La lecture de l'installation est remplacée par celle du décor, qui lève si un cas l'appelle sans
 * l'avoir posée (`setReader()`) : un dépôt part ainsi dans la file sans dépendre du package qui déclare
 * la lecture de l'installation.
 *
 * Abstraite, donc ignorée par `TestLib::run()`.
 */
abstract class ImportFixtureTest extends \dev\ApiTest {

	const NOW = '2026-10-05 10:00:00';

	/** Un PDF minimal : `FileLib::build()` reconnaît le type à l'en-tête `%PDF-`. */
	const PDF = "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n";

	/** Un PNG d'un pixel : `FileLib::build()` lit le type dans le contenu. */
	const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

	/**
	 * Les articles du ticket d'exemple : numéro, libellé, quantité, unité, montant, TVA, et les photos
	 * où la ligne se lit. Une ligne lue sur deux photos est rendue deux fois par la lecture simulée,
	 * comme le modèle le fait (R-06).
	 */
	const ARTICLES = [
		['', 'Prix direct', 18.990, 'kg', 84.83, 4.41, [1]],
		['', 'Prix direct', 5, 'pcs', 75.00, 3.90, [1]],
		['4', 'Aneth', 0, 'pcs', 0.00, 0.00, [1]],
		['5', 'Aubergine Couleur', 0.000, 'kg', 0.00, 0.00, [1]],
		['6', 'Aubergine Violette', 5.150, 'kg', 28.35, 1.48, [1]],
		['9', 'Betterave Vrac', 8.445, 'kg', 29.11, 1.51, [1]],
		['14', 'Carotte Conservation', 29.705, 'kg', 104.03, 5.44, [1]],
		['19', 'Chicoree Frisee', 10, 'pcs', 20.00, 1.00, [1]],
		['21', 'Chicoree Scarole', 8, 'pcs', 16.00, 0.80, [1]],
		['23', 'Chou Brocoli', 24.185, 'kg', 116.11, 6.04, [1, 2]],
		['24', 'Chou Chinois', 15.235, 'kg', 57.89, 3.02, [1, 2]],
		['26', 'Chou Fleur', 7.020, 'kg', 26.67, 1.40, [2]],
		['30', 'Chou Rave', 8.590, 'kg', 30.08, 1.58, [2]],
		['37', 'Concombre Court', 11.015, 'kg', 42.97, 2.26, [2]],
		['43', 'Courge Potimaron', 19.385, 'kg', 58.18, 3.03, [2]],
		['46', 'Courgette Verte', 26.445, 'kg', 92.61, 4.80, [2]],
		['47', 'Echalote', 1.540, 'kg', 10.47, 0.55, [2]],
		['48', 'Epinard', 16.910, 'kg', 99.43, 5.19, [2]],
		['50', 'Fenouil', 6.250, 'kg', 28.14, 1.47, [2]],
		['58', 'Haricot Vert', 5.605, 'kg', 54.93, 2.87, [2]],
		['67', 'Navet Vrac', 11.515, 'kg', 40.32, 2.10, [2, 3]],
		['68', 'Oignon Vrac', 23.305, 'kg', 81.62, 4.27, [2, 3]],
		['72', 'Pasteque', 3.675, 'kg', 12.86, 0.67, [2, 3]],
		['78', 'Poivron Couleur', 3.950, 'kg', 25.68, 1.35, [2, 3]],
		['79', 'Poivron Vert', 1.995, 'kg', 11.76, 0.62, [2, 3]],
		['84', 'Radis Botte', 23, 'pcs', 41.40, 2.08, [2, 3]],
		['85', 'Radis Rave', 9.195, 'kg', 35.89, 1.88, [3]],
		['91', 'Salade Piece', 67, 'pcs', 86.97, 4.67, [3]],
		['92', 'Tomate Ancienne', 44.775, 'kg', 170.16, 8.83, [3]],
		['95', 'Tomate Ronde', 26.145, 'kg', 99.54, 5.18, [3]],
	];

	/**
	 * L'en-tête du ticket d'exemple, dans la forme complète du relevé (`ReadLib::KEYS`).
	 */
	const HEADER = [
		'type' => 'balance',
		'conversation' => FALSE,
		'depot_vente' => FALSE,
		'releve_ventes' => FALSE,
		'nature' => 'vente',
		'balance' => '1',
		'rapport' => '20261003001',
		'numero' => NULL,
		'logiciel' => NULL,
		'date_document' => NULL,
		'date_livraison' => NULL,
		'date_phrase' => NULL,
		'date_echeance' => NULL,
		'base' => 'ttc',
		'total' => 1581.00,
		'tva' => 82.40,
		'tva_par_taux' => [],
		'especes' => 1581.00,
		'hors_especes' => 0.00,
		'tickets' => 183,
		'tickets_vendeurs' => [],
		'commission' => NULL,
		'acquittee' => NULL,
		'cloture' => NULL,
		'emetteur' => NULL,
		'client' => NULL,
	];

	/**
	 * Un rapport qui n'imprime aucune TVA, ni au total ni par ligne, comme le rapport PLU d'une balance
	 * qui connaît le taux de chaque article sans l'imprimer : 35,05 €, sans numéro de rapport.
	 */
	const HEADER_WITHOUT_VAT = [
		'rapport' => NULL,
		'total' => 35.05,
		'tva' => NULL,
		'especes' => 35.05,
		'tickets' => NULL,
	] + self::HEADER;

	/** Les articles de `HEADER_WITHOUT_VAT`, sans TVA. */
	const ARTICLES_WITHOUT_VAT = [
		['14', 'Carotte Conservation', 2.500, 'kg', 10.55, NULL, [1]],
		['26', 'Chou Fleur', 2.000, 'kg', 12.00, NULL, [1]],
		['', 'Fraises', 1.000, 'kg', 12.50, NULL, [1]],
	];

	protected function getTransactionModel(): \ModuleModel {
		return new DocumentModel();
	}

	/** Le client des tickets de la méthode, créé à la première demande. */
	private \selling\Customer $eCustomer;

	/** Les fichiers du stockage `external-file` avant la méthode : ceux d'après, elle les a déposés. */
	private array $filesBefore = [];

	public function setUp(): void {

		// Les clés de la dev sont facturées : un test ne les emploie jamais. Sans modèle déclaré, tout
		// appel qui échapperait à la lecture simulée lève avant de partir.
		\help\LanguageModelLib::setModels([]);

		parent::setUp();

		$this->setReader(fn() => throw new \Exception('The reading of the decor is never called'));

		$this->eCustomer = new \selling\Customer();

		$this->filesBefore = $this->getFilesStored();

		// `createdBy` vaut l'utilisateur connecté, que la ligne de commande n'a pas ; la caisse le lit aussi.
		\user\ConnectionLib::setOnline($this->getAdmin());

	}

	/**
	 * Un fichier déposé est écrit sur le disque, que le retour arrière de la transaction n'efface pas,
	 * alors qu'il efface son média : celui d'une méthode qui annule sa propre transaction disparaît avant
	 * ce `tearDown()`. Le fichier se retrouve donc par le disque, et seulement s'il est apparu pendant la
	 * méthode sans média qui le cite : celui qu'une autre session vient de déposer en dev a le sien.
	 */
	public function tearDown(): void {

		\help\LanguageModelLib::setModels(NULL);

		new \ReflectionProperty(ReaderLib::class, 'reader')->setValue(NULL, NULL);

		parent::tearDown();

		$files = array_diff($this->getFilesStored(), $this->filesBefore);

		if($files !== []) {

			$hashesKept = \media\Media::model()
				->whereType('external-file')
				->whereHash('IN', array_map(fn(string $file) => substr($file, 0, 20), $files))
				->getColumn('hash');

			foreach($files as $file) {
				if(in_array(substr($file, 0, 20), $hashesKept, TRUE) === FALSE) {
					\media\MediaSetting::$mediaDriver->delete('external-file/'.$file);
				}
			}

		}

		\user\ConnectionLib::setOnline(new \user\User());

	}

	/** Les noms des fichiers du stockage `external-file`, vide tant que rien n'y a été déposé. */
	private function getFilesStored(): array {

		$directory = \storage\DriverLib::directory().'/external-file';

		if(is_dir($directory) === FALSE) {
			return [];
		}

		return array_values(array_diff(scandir($directory), ['.', '..']));

	}

	/**
	 * Un ticket déposé puis lu par la lecture simulée, qui rend `$header` et `$articles` tels quels.
	 * Chaque article est rendu une fois par photo où il se lit, comme le fait le modèle sur des photos
	 * qui se chevauchent.
	 *
	 * Une ligne à associer bloque l'import (R-15b) : `$settled` règle chaque ligne lue en « sans
	 * produit », le choix que l'utilisateur ferait sur l'écran de vérification. `associate()` en
	 * associe ensuite certaines ; un test des lignes à associer passe `$settled` à `FALSE`.
	 */
	protected function createDocument(array $articles = self::ARTICLES, array $header = self::HEADER, int $files = 3, bool $settled = TRUE, \selling\Customer $eCustomer = new \selling\Customer()): Document {

		$cFile = new \Collection();

		for($position = 0; $position < $files; $position++) {
			$cFile[] = FileLib::build(base64_decode(self::PNG), $position);
		}

		$eDocument = new Document([
			'customer' => $eCustomer->notEmpty() ? $eCustomer : $this->getCustomer(),
		]);

		DocumentLib::create($eDocument, $cFile);

		$reading = $header + ['articles' => []];

		foreach($articles as [$number, $label, $quantity, $unit, $amount, $vat, $onPhotos]) {
			foreach($onPhotos as $photo) {
				$reading['articles'][] = [
					'numero' => $number,
					'libelle' => $label,
					'quantite' => $quantity,
					'unite' => $unit,
					'pieces' => NULL,
					'passages' => NULL,
					'montant' => $amount,
					'montant_ht' => NULL,
					'tva' => $vat,
					'taux' => NULL,
					'conditionnement' => NULL,
					'contenu' => NULL,
					'photo' => $photo,
				];
			}
		}

		$this->read($eDocument, fn() => $reading);

		if($settled) {

			foreach(LineLib::getByDocument($eDocument) as $eLine) {
				$eLine['free'] = TRUE;
				LineLib::update($eLine, ['free']);
			}

		}

		return $this->getDocument($eDocument);

	}

	/**
	 * Un document lu d'un autre type que le ticket de balance, avec le numéro et la date qu'il imprime.
	 * Le type se pose après la lecture simulée, dont la réponse est celle d'un ticket de balance : seuls
	 * le type, le numéro et la date distinguent un document d'un autre pour le doublon (R-50).
	 */
	protected function createTyped(string $type, string $number, string $documentDate): Document {

		$eDocument = $this->createDocument();
		$eDocument->merge([
			'type' => $type,
			'number' => $number,
			'documentDate' => $documentDate,
		]);

		DocumentLib::update($eDocument, ['type', 'number', 'documentDate']);

		return $this->getDocument($eDocument);

	}

	/**
	 * Fait lire le ticket par la file, la lecture du décor rendant le relevé de `$read` et sa relecture
	 * entière ne donnant rien, comme une relecture qui lève. `$tries` est le nombre d'essais que la file a
	 * déjà consommés sur la tâche.
	 */
	protected function read(Document $eDocument, \Closure $read, int $tries = 0): void {

		$this->setReader($read);

		$eTask = new \queue\Task([
			'reference' => $this->eStructure['id'],
			'element' => $eDocument['id'],
			'tries' => $tries,
		]);

		ReadLib::treatByTask($eTask, fn() => NULL);

	}

	/**
	 * La lecture de l'installation remplacée par celle du décor, qui reçoit les arguments de
	 * `ReaderLib::read()` et rend le relevé ; `$readWhole` de même pour `ReaderLib::readWhole()`.
	 */
	protected function setReader(\Closure $read, ?\Closure $readWhole = NULL): void {

		new \ReflectionProperty(ReaderLib::class, 'reader')->setValue(NULL, [
			'read' => $read,
			'readWhole' => $readWhole ?? fn() => NULL,
		]);

	}

	/**
	 * Un document déposé puis lu par la lecture simulée, qui rend `$header` complété par l'en-tête
	 * d'exemple, sans ventilation ni parties, et `$articles` tels quels.
	 */
	protected function readDocument(array $header, array $articles, bool $pdf = FALSE, \selling\Customer $eCustomer = new \selling\Customer()): Document {

		$eDocument = new Document(['customer' => $eCustomer->notEmpty() ? $eCustomer : $this->getCustomer()]);

		$content = $pdf ? self::PDF : base64_decode(self::PNG);

		DocumentLib::create($eDocument, new \Collection([FileLib::build($content, 0)]));

		$reading = $header + [
			'balance' => NULL,
			'rapport' => NULL,
			'numero' => NULL,
			'date_document' => NULL,
			'date_livraison' => NULL,
			'date_echeance' => NULL,
			'tva_par_taux' => [],
			'especes' => NULL,
			'hors_especes' => NULL,
			'tickets' => NULL,
			'emetteur' => NULL,
			'client' => NULL,
		] + self::HEADER + ['articles' => $articles];

		$this->read($eDocument, fn() => $reading);

		return $this->getDocument($eDocument);

	}

	protected function getArticle(string $label, float $amount, ?float $rate, ?float $vat = NULL, int $photo = 1): array {

		return [
			'numero' => '',
			'libelle' => $label,
			'quantite' => 1,
			'unite' => NULL,
			'pieces' => NULL,
			'passages' => NULL,
			'montant' => $amount,
			'montant_ht' => NULL,
			'tva' => $vat,
			'taux' => $rate,
			'conditionnement' => NULL,
			'contenu' => NULL,
			'photo' => $photo,
		];

	}

	protected function getParty(string $name, ?string $siren): array {
		return ['nom' => $name, 'siren' => $siren, 'tva' => NULL, 'adresse' => NULL, 'email' => NULL];
	}

	/**
	 * Le SIREN de la structure de décor, sans lequel aucun achat ne se reconnaît.
	 */
	protected function getSiren(): string {

		$siren = \structure\StructureLib::getById($this->eStructure['id'])->siren();

		$this->assertTrue($siren !== NULL, 'la structure de décor porte un SIRET');

		return (string)$siren;

	}

	protected function getDocument(Document $eDocument): Document {

		return Document::model()
			->select(Document::getSelection())
			->whereId($eDocument['id'])
			->get();

	}

	/**
	 * Associe chaque ligne du ticket dont le libellé est une clé de `$products` au produit donné, comme
	 * l'écran de vérification le fera.
	 */
	protected function associate(Document $eDocument, array $products): \Collection {

		$cLine = LineLib::getByDocument($eDocument);

		foreach($cLine as $eLine) {

			if(array_key_exists($eLine['label'], $products) === FALSE) {
				continue;
			}

			// Un produit vide rouvre la ligne : ni produit ni « sans produit » choisi
			$eLine['product'] = $products[$eLine['label']];
			$eLine['free'] = FALSE;

			LineLib::update($eLine, ['product', 'free']);

		}

		return LineLib::getByDocument($eDocument);

	}

	/**
	 * Un produit vendable de la structure, vendu dans l'unité `$unit` de la structure (`kg`, `one`,
	 * `bunch`) ou sans unité, à la TVA de clé `$vat` dans `ProductSetting::getVatRates()`, 5,5 % par
	 * défaut, au prix particulier `$privatePrice` et à ses paliers `$privatePriceSteps`.
	 */
	protected function createProduct(string $name, ?string $unit = 'kg', int $vat = 2, ?float $privatePrice = 3.0, array $privatePriceSteps = []): \product\Product {

		$eProduct = new \product\Product([
			'structure' => $this->eStructure,
			'status' => \product\Product::ACTIVE,
			'profile' => \product\Product::PLANT,
			'name' => $name,
			'unit' => ($unit === NULL) ? new \product\Unit() : \product\UnitLib::getOneByStructure($this->eStructure, $unit),
			'plant' => new \plant\Plant(),
			'duplicateOf' => new \product\Product(),
			'vat' => $vat,
			'organic' => \product\Product::NO,
			'qualities' => new \Set([]),
			'private' => TRUE,
			'privatePrice' => $privatePrice,
			'privatePriceSteps' => $privatePriceSteps,
			'pro' => FALSE,
			'proPrice' => NULL,
		]);

		// Sans build() : il jugerait la saisie du formulaire produit (prix, unité, espèce), que le test fixe
		// à des valeurs valides ; le test éprouve ce que l'import fait du produit, pas sa création
		\product\ProductLib::create($eProduct);

		return \product\Product::model()
			->select(['id', 'name', 'variety', 'frozen', 'variants', 'status', 'profile', 'vat', 'organic', 'qualities', 'unit' => ['fqn', 'type']])
			->whereId($eProduct['id'])
			->get();

	}

	/**
	 * Un produit composé de la structure, vendu à l'unité au prix particulier `$privatePrice`, et sa
	 * composition à partir de `$deliveredAt`, trois carottes à 2,00 €, créée par l'API comme le geste réel.
	 */
	protected function createComposition(string $name, float $privatePrice, string $deliveredAt): \product\Product {

		$eProductComposition = new \product\Product([
			'structure' => $this->eStructure,
			'status' => \product\Product::ACTIVE,
			'profile' => \product\Product::COMPOSITION,
			'compositionVisibility' => \product\Product::PRIVATE,
			'name' => $name,
			'unit' => new \product\Unit(),
			'plant' => new \plant\Plant(),
			'duplicateOf' => new \product\Product(),
			'vat' => 2,
			'organic' => \product\Product::NO,
			'qualities' => new \Set([]),
			'private' => TRUE,
			'privatePrice' => $privatePrice,
			'privatePriceSteps' => [],
			'pro' => FALSE,
			'proPrice' => NULL,
		]);

		// Sans build() : il jugerait le formulaire produit, que le cas fixe à des valeurs valides ; le cas
		// éprouve ce que l'import fait du produit composé, pas sa création
		\product\ProductLib::create($eProductComposition);

		$eProductIngredient = $this->createProduct('Carotte de '.$name);

		$response = $this->callApi('POST', 'composition', body: [
			'product' => $eProductComposition['id'],
			'deliveredAt' => $deliveredAt,
			'productsList' => [[
				'product' => $eProductIngredient['id'],
				'nature' => \selling\Item::GOOD,
				'organic' => \selling\Item::NO,
				'qualities' => [],
				'name' => NULL,
				'packaging' => NULL,
				'locked' => \selling\Item::PRICE,
				'unit' => NULL,
				'unitPrice' => 2.0,
				'unitPriceInitial' => NULL,
				'number' => 3,
				'price' => NULL,
				'vatRate' => 5.5,
			]],
		]);

		$this->assertEquals(201, $response['status'], json_encode($response['body']));

		return \product\Product::model()
			->select(['id', 'name', 'variety', 'frozen', 'variants', 'status', 'profile', 'vat', 'organic', 'qualities', 'unit' => ['fqn', 'type']])
			->whereId($eProductComposition['id'])
			->get();

	}

	/**
	 * Le client des tickets de la méthode : un point de vente, le client le plus courant d'un ticket de
	 * balance. Son moyen par défaut est le virement, pour qu'un règlement « non payé » soit posé à la
	 * création de la vente et que l'import ait à le remplacer.
	 */
	protected function getCustomer(): \selling\Customer {

		if($this->eCustomer->empty()) {
			$this->eCustomer = $this->createCustomer(\selling\Customer::PRIVATE, \selling\Customer::COLLECTIVE);
		}

		return $this->eCustomer;

	}

	protected function createCustomer(string $type, ?string $destination, int $discount = 0, string $vatApplication = \selling\Customer::NORMAL): \selling\Customer {

		$name = 'Client des tickets de balance '.uniqid();

		// `CustomerLib::create()` recalcule le nom depuis le nom commercial pour un professionnel
		$eCustomer = new \selling\Customer([
			'structure' => $this->eStructure,
			'type' => $type,
			'destination' => $destination,
			'name' => $name,
			'commercialName' => $name,
			'discount' => $discount,
			'vatApplication' => $vatApplication,
			'email' => 'external-import-'.uniqid().'@example.org',
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR'),
			'defaultPaymentMethod' => \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::TRANSFER),
		]);

		// Sans build() : le formulaire client exige l'adresse et le contact, que la vente importée ne lit pas
		\selling\CustomerLib::create($eCustomer);

		return \selling\CustomerLib::getById($eCustomer['id']);

	}

	/** Le partage des paiements tel que l'écran le poste : un montant par moyen de paiement. */
	protected function getPaymentsInput(array $amounts): array {

		$input = ['method' => [], 'amountIncludingVat' => []];

		foreach($amounts as $fqn => $amount) {
			$input['method'][] = \payment\MethodLib::getByFqn($this->eStructure, $fqn)['id'];
			$input['amountIncludingVat'][] = $amount;
		}

		return $input;

	}

	/** Les articles d'une vente dans leur ordre de création, indexés par leur nom. */
	protected function getSaleItems(\selling\Sale $eSale): array {

		$cItem = \selling\Item::model()
			->select(['id', 'name', 'product', 'number', 'unitPrice', 'locked', 'price', 'vatRate', 'vat' => new \Sql('netPriceIncludingVat - netPriceExcludingVat', 'float')])
			->whereSale($eSale)
			->sort(['id' => SORT_ASC])
			->getCollection();

		$items = [];

		foreach($cItem as $eItem) {
			$items[$eItem['name']] = $eItem;
		}

		return $items;

	}

}
?>
