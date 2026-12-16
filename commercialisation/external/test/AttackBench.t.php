<?php
namespace external;

require_once __DIR__.'/../../../base/structure/test/AttackBenchFixture.php';

/**
 * Le banc d'attaque de `external` (`structure\AttackBenchFixture`, qui dit ce que le banc joue et juge) : chaque route
 * d'écriture du paquet qui désigne un élément, contre un document de F1 joué par l'administrateur de F2 et par un
 * lecteur qui n'est pas membre de F1. Les documents vivent dans la base de la structure, que `AccountingTest` ouvre
 * sur F1 et couvre de sa transaction.
 *
 * Lancement : dev/test package=external file=AttackBench
 */
class AttackBenchTest extends \account\AccountingTest {

	// Le banc surcharge getInput() pour le justificatif qu'il poste et rend la main au trait pour les autres
	use \structure\AttackBenchFixture {
		getInput as getInputOfBench;
	}

	const PAGES = ['commercialisation/external/page'];

	const MODULES = [
		Document::class,
		File::class,
		Line::class,
	];

	const UNCOVERED = [];

	/** Chaque geste de la fiche répond à un état de la lecture, que la fabrique pose par variante. */
	const ELEMENTS = [
		'external/document:importSheet' => 'documentSheetMembers',
		'external/document:doImportSheet' => 'documentSheet',
		'external/document:doUpdateSheet' => 'documentSheet',
		'external/document:doConfirmSeller' => 'documentSeller',
		'external/document:doRefuseSeller' => 'documentSeller',
		'external/document:doConfirmDate' => 'documentDateDeduced',
		'external/document:doRereadAsSingle' => 'documentSeveral',
		'external/document:doUpdatePricing' => 'documentPricing',
		'external/line:doUpdatePrice' => 'lineOrder',
	];

	/** La vente d'un justificatif part d'un justificatif de vente de F1, et le prix d'une ligne se saisit. */
	const INPUTS = [
		'external/line:doUpdatePrice' => ['unitPrice' => '4.5'],
		'external/document:doCreateFromProof' => ['proof' => 'proofForSale'],
	];

	/** Les dépôts d'un document, de ses fichiers ou d'un justificatif, dans la structure postée. */
	const POSTS = [
		'external/document:doCreate' => ['structureA', 'structure'],
		'external/document:doCreateFromProof' => ['structureA', 'structure'],
	];

	/**
	 * Avec `structure` à B, B lit ses propres documents en attente, et dépose chez lui. Le dépôt d'un justificatif y
	 * désigne aussi le justificatif de A : `getStructureFields()` l'attaque sur la structure de B.
	 */
	const ATTACK_A_ONLY = [
		'external/waiting:/@/ventes-a-importer' => 'les documents en attente de la structure postée, que canSelling et ExternalSetting::isEnabled() bornent',
		'external/document:doCreate' => 'le document se dépose dans la structure postée, que canSelling du constructeur borne',
	];

	const EXCEPTIONS = [];

	const OUTSIDE = [];

	const BREACHES = [];

	const UNJUDGED = [
		'external/line:updateVat' => 'acceptUpdateVat : une ligne sans produit d\'une feuille AmapJ importée par adhérent, avec ses documents d\'adhérents et le mode retenu (SheetMapping), que le décor de F1 ne pose pas',
		'external/line:doUpdateVat' => 'acceptUpdateVat : une ligne sans produit d\'une feuille AmapJ importée par adhérent, avec ses documents d\'adhérents et le mode retenu (SheetMapping), que le décor de F1 ne pose pas',
	];

	protected static function replaysReads(): bool {
		return TRUE;
	}

	/**
	 * Les routes `->get()` rejouées : la sonde des documents en lecture, désignés par `ids`, et la page des ventes à
	 * importer de F1, désignée par la structure.
	 */
	protected static function getGetRoutes(): array {
		return [
			'external/document:checkWaiting' => [Document::class, 'ids'],
			'external/waiting:/@/ventes-a-importer' => ['structureA', 'structure'],
		];
	}

	/**
	 * La sonde lit les documents désignés dans la base de la structure postée, sans garde sur eux : en (b), l'identifiant
	 * de A n'est pas dans la base de B, et la route rend la liste d'attente de B. (a) et (c) se jugent sur la garde du
	 * constructeur (canSelling).
	 */
	protected function getBoundedInAttackB(): array {
		return [
			'external/document:checkWaiting' => 'les documents se lisent dans la base de la structure postée, bornée par canSelling du constructeur',
		];
	}

	/** La création d'une ligne, sur un document de A. */
	protected static function getCreateRoutes(): array {
		return [
			'external/line:doCreate' => [Document::class, 'document'],
		];
	}

	/** Les modèles de langue sont facturés : un geste qui relit un document lève avant de les appeler. */
	public function setUp(): void {

		\help\LanguageModelLib::setModels([]);

		parent::setUp();

		\proof\StoredFileTest::record();

		$this->setUpAttackers();

	}

	/** Le fichier d'un document, que l'annulation de la transaction ne défait pas, quitte le disque. */
	public function tearDown(): void {

		\help\LanguageModelLib::setModels(NULL);

		parent::tearDown();

		\proof\StoredFileTest::clear();

	}

	public function testInventory(): void {
		$this->assertInventory();
	}

	public function testDocument(): void {
		$this->attackModule(Document::class);
	}

	public function testFile(): void {
		$this->attackModule(File::class);
	}

	public function testLine(): void {
		$this->attackModule(Line::class);
	}

	public function testPosts(): void {
		$this->attackPosts();
	}

	/** Le justificatif de vente que poste `doCreateFromProof`, posé dans la base de F1 juste avant le rejeu. */
	protected function getInput(string $name, mixed $value): mixed {

		if($value === 'proofForSale') {
			return $this->fabricate($value)['id'];
		}

		return $this->getInputOfBench($name, $value);

	}

	/**
	 * Le dépôt d'un justificatif sur F2, la structure de B, depuis le justificatif de A : la page le cherche dans la base
	 * de la structure postée, où il n'existe pas.
	 */
	protected static function getStructureFields(): array {
		return [
			'external/document:doCreateFromProof' => 'structure',
		];
	}

	protected function createElement(string $element): \Element {

		return match($element) {
			Document::class => $this->createDocument(),
			'documentSheet' => $this->createDocument(['software' => ReadAmapjLib::SOFTWARE, 'type' => Document::ORDER]),
			'documentSheetMembers' => $this->createDocumentSheetMembers(),
			'documentSeller' => $this->createDocument(['type' => Document::INVOICE, 'sellerConfirmed' => FALSE]),
			'documentDateDeduced' => $this->createDocument(['type' => Document::ORDER, 'dateDeduced' => TRUE]),
			'documentSeveral' => $this->createDocument(['status' => Document::REFUSED, 'refusal' => Document::SEVERAL]),
			'documentPricing' => $this->createDocument(['type' => Document::ORDER, 'pricing' => Document::DOCUMENT]),
			File::class => $this->createFile(),
			Line::class => $this->createLine($this->createDocument()),
			'lineOrder' => $this->createLine($this->createDocument(['type' => Document::ORDER, 'customer' => $this->createCustomer()])),
			'proofForSale' => $this->createProofForSale(),
			'structureA' => $this->eStructure,
		};

	}

	private function createDocument(array $values = []): Document {

		$eDocument = new Document($values + [
			'type' => Document::BALANCE,
			'status' => Document::READ,
			'date' => '2026-10-03',
			'amountIncludingVat' => 12.0,
			'vat' => 0.63,
		]);

		// Insertion directe : un document naît du dépôt de ses fichiers, écrits sur le disque hors de la transaction, puis
		// de leur lecture par un modèle de langue ; les gestes rejoués ne lisent ni l'un ni l'autre
		Document::model()->insert($eDocument);

		return $eDocument;

	}

	/**
	 * Un justificatif de vente de F1, lu, que `acceptCreateSale()` admet, sans fichier : le document qu'il crée n'a rien
	 * à recopier ni à faire lire, et `DocumentLib::create()` refuse (`files.count`) avant tout envoi au stockage.
	 */
	private function createProofForSale(): \proof\Proof {

		$eProof = new \proof\Proof([
			'fileName' => 'ticket-du-banc.png',
			'type' => \proof\Proof::PNG,
			'size' => 1,
			'retentionDate' => \Clock::date(),
			'expiresAt' => \Clock::date(),
			'reading' => \proof\Proof::READ,
			'direction' => \proof\Proof::OUT,
			'nature' => \proof\Proof::RECEIPT,
		]);

		// Insertion directe : ProofLib::create() dépose un fichier sur le stockage, hors de la transaction, et la lecture qui
		// pose `reading`, `direction` et `nature` vient du modèle de langue, que le banc n'appelle pas
		\proof\Proof::model()->insert($eProof);

		return $eProof;

	}

	/**
	 * Une feuille de distribution AmapJ déposée comme par la page, puis lue : la vente de son adhérent naît avec elle, et
	 * elle s'importe par adhérent, le mode d'une AMAP qui n'a rien choisi (`SheetLib::getMode()`). Ce logiciel se lit sans
	 * OCR ni modèle de langue. Sa ligne est réglée sans produit, comme sur l'écran de vérification.
	 */
	private function createDocumentSheetMembers(): Document {

		$eDocument = new Document();

		DocumentLib::create($eDocument, new \Collection([FileLib::build(\util\XlsBookTest::getBook([
			0 => [0 => 'AMAP du banc '.uniqid().' - Feuille de distribution producteur du 15 octobre 2026'],
			1 => [0 => 'Contrat légumes'],
			2 => [0 => 'Producteur'],
			3 => [0 => 'Extrait le 10/10/2026 02:47:43'],
			5 => [0 => 'Nom', 1 => 'Prénom', 2 => 'Montant total', 3 => '15/10/2026'],
			6 => [3 => 'Panier à 20 €'],
			7 => [3 => 20.0],
			8 => [3 => 'Panier de légumes'],
			9 => [0 => 'Cumul', 2 => 20.0, 3 => 1.0],
			11 => [0 => 'Martin '.uniqid(), 1 => 'Jeanne', 2 => 20.0, 3 => 1.0],
		]), 0)]));

		ReadLib::treatByTask(new \queue\Task([
			'reference' => $this->eStructure['id'],
			'element' => $eDocument['id'],
			'tries' => 0,
		]));

		foreach(LineLib::getByDocument($eDocument) as $eLine) {
			$eLine['free'] = TRUE;
			LineLib::associate($eLine, 'free');
			$eLine['vatAmount'] = 1.04;
			LineLib::updateVat($eLine);
		}

		return DocumentLib::getById($eDocument['id']);

	}

	private function createFile(): File {

		$eFile = FileLib::build(base64_decode(ImportFixtureTest::PNG), 0);
		$eFile['document'] = $this->createDocument();

		FileLib::create($eFile);

		return $eFile;

	}

	private function createCustomer(): \selling\Customer {

		$eCustomer = new \selling\Customer([
			'structure' => $this->eStructure,
			'type' => \selling\Customer::PRIVATE,
			'destination' => \selling\Customer::COLLECTIVE,
			'name' => 'Client du banc '.uniqid(),
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR'),
		]);

		// Sans build() : le formulaire client exige l'adresse et le contact, que le prix d'une ligne ne lit pas
		\selling\CustomerLib::create($eCustomer);

		return $eCustomer;

	}

	private function createLine(Document $eDocument): Line {

		$eLine = new Line([
			'document' => $eDocument,
		]);

		$fw = new \FailWatch();

		$eLine->build(LineLib::getPropertiesCreate(), [
			'label' => 'Carotte du banc',
			'number' => '14',
			'quantity' => '2.5',
			'unit' => '',
			'amountIncludingVat' => '12',
			'vatAmount' => '0.63',
			'free' => '1',
		]);

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		LineLib::create($eLine);

		return $eLine;

	}

}
?>
