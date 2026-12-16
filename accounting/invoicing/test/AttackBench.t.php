<?php
namespace invoicing;

require_once __DIR__.'/../../../base/structure/test/AttackBenchFixture.php';
require_once __DIR__.'/UploadedFileFixture.php';

/**
 * Le banc d'attaque des factures électroniques (`structure\AttackBenchFixture`, qui dit ce que le banc joue et juge) :
 * chaque route d'écriture ou de lecture de `invoicing` qui désigne un élément, contre un élément de F1 joué par
 * l'administrateur de F2 et par un lecteur qui n'est pas membre de F1.
 *
 * Aucune plateforme agréée n'est appelée : le banc pose la sienne (`setPlatform()`), qui retient les statuts envoyés et
 * refuse toute opération qui sortirait du poste. Elle connecte F1 à un partenaire qu'elle seule connaît
 * (`connectPartner()`, `getInstalledOperations()`) : le banc joue sans connecteur, dans la copie publique comme ici.
 * Le connecteur de la plateforme rejoue le même banc avec son propre partenaire, dans une classe qui étend celle-ci
 * et ne remplace que ces deux méthodes.
 *
 * Lancement : dev/test package=invoicing file=AttackBench
 */
class AttackBenchTest extends \account\AccountingTest {

	use \structure\AttackBenchFixture;

	const PAGES = ['accounting/invoicing/page'];

	const MODULES = [
		Invoicing::class,
		Line::class,
	];

	const UNCOVERED = [
		Event::class => 'sa seule route, downloadAttachment, ne s\'ouvre qu\'à un événement qui porte une pièce jointe (acceptDownloadAttachment) : le témoin passerait alors les contrôles et lirait la pièce sur le stockage (EventLib::getAttachmentContent(), file_get_contents d\'un fichier que le banc ne pose pas)',
	];

	/**
	 * Le règlement ne se saisit que sur une facture émise. Les gestes du cycle de vie demandent une facture passée par la
	 * plateforme connectée : reçue pour la prise en charge, l'approbation et le paiement transmis, émise pour
	 * l'encaissement, émise et suspendue par l'acheteur pour le complément, seul statut qui porte une pièce jointe. Le PDF
	 * et l'UBL se lisent sur une facture qui les porte, sans les demander à personne.
	 */
	const ELEMENTS = [
		'invoicing/invoicing:/@/invoicing/invoicing:doUpdatePaymentCollection' => 'invoicingOut',
		'invoicing/invoicing:/@/invoicing/invoicing:updatePayment' => 'invoicingOut',
		'invoicing/invoicing:changeStatus' => 'invoicingConnected',
		'invoicing/invoicing:contentPdf' => 'invoicingPdf',
		'invoicing/invoicing:doAddEvent' => 'invoicingSuspended',
		'invoicing/invoicing:doApprove' => 'invoicingConnected',
		'invoicing/invoicing:doPaymentSend' => 'invoicingConnected',
		'invoicing/invoicing:doSupport' => 'invoicingConnected',
		'invoicing/invoicing:downloadPdf' => 'invoicingPdf',
		'invoicing/invoicing:downloadUbl' => 'invoicingUbl',
	];

	const INPUTS = [
		'invoicing/invoicing:changeStatus' => ['status' => InvoicingSetting::STATUS_DISPUTE],
		'invoicing/invoicing:doAddEvent' => ['statusCode' => InvoicingSetting::STATUS_COMPLETED],
		'invoicing/line:doUpdateAccountNumberCollection' => ['accountNumber' => '6068'],
	];

	/**
	 * Les routes `->post()` rejouées, route => [élément, champ qui le désigne] : les lignes dont le compte se corrige en
	 * lot, et la synchronisation de toute la structure postée, rejouée sur F1 elle-même. Le décor de F1 ne porte aucune
	 * connexion à la plateforme : le témoin s'arrête sur le jeton absent, sans rien lui demander.
	 */
	const POSTS = [
		'invoicing/invoicing:doSynchronize' => [\structure\Structure::class, 'id'],
		'invoicing/line:doUpdateAccountNumberCollection' => [Line::class, 'ids'],
	];

	const ATTACK_A_ONLY = [
		'invoicing/invoicing:doSynchronize' => 'la synchronisation porte sur la structure postée entière : en (b), B synchroniserait la sienne, ce qu\'il a le droit de faire, et parlerait à la plateforme si F2 y était connectée',
		'invoicing/csv:exportInvoicings' => 'la page ne désigne que la structure postée, les factures d\'une année de la structure ouverte, bornées dans la route (canPersonalData) : sous F2, B lirait la sienne, ce qu\'il a le droit de faire',
		'invoicing/reporting:/@/facturation-electronique/e-reporting/' => 'la page ne désigne que la structure postée, la page de la structure ouverte, bornée par la garde du constructeur (canObserveAccounting) : sous F2, B lirait la sienne, ce qu\'il a le droit de faire',
	];

	const EXCEPTIONS = [
		'invoicing/admin/index:log' => 'ne désigne aucun élément d\'une structure : le journal des échanges avec la plateforme de tout le site, ouvert à l\'équipe seule par validateSuper() du constructeur',
	];

	const OUTSIDE = [];

	const BREACHES = [];

	const UNJUDGED = [];

	/** Les statuts que le témoin envoie, un par geste du cycle de vie, dans l'ordre des routes. */
	const SENT = [
		InvoicingSetting::STATUS_SUPPORTED,
		InvoicingSetting::STATUS_APPROVED,
		InvoicingSetting::STATUS_PAYMENT_SENT,
		InvoicingSetting::STATUS_COMPLETED,
	];

	/** Le partenaire connecté de F1, un seul par méthode : une nouvelle connexion invalide la précédente. */
	private ?int $partner = NULL;

	/** Ce que la plateforme du banc a reçu, dans l'ordre. */
	private array $sent = [];

	/**
	 * Les opérations que la plateforme du banc a refusées, relues vides en `tearDown()` : un refus attrapé par la page
	 * arrêterait une requête à la place de la borne qu'elle éprouve, sans que rien le dise.
	 */
	private array $refused = [];

	/** Le fichier que `doAddEvent` reçoit en pièce jointe, seul que `is_uploaded_file()` admet en plus d'un envoi. */
	private static string $attachment = '';

	protected static function replaysReads(): bool {
		return TRUE;
	}

	/**
	 * Les routes `->get()` rejouées : les factures reçues ou émises filtrées sur un tiers, et le formulaire du compte de
	 * lignes désignées par leurs identifiants. Les deux listes lisent chacune l'acheteur et le vendeur, le banc ne poste
	 * que le vendeur des achats et l'acheteur des ventes : la garde du constructeur et la base de la structure postée
	 * bornent l'autre de la même façon.
	 */
	protected static function getGetRoutes(): array {
		return [
			'invoicing/index:/@/facturation-electronique/achats/' => [\thirdParty\ThirdParty::class, 'seller'],
			'invoicing/index:/@/facturation-electronique/ventes/' => [\thirdParty\ThirdParty::class, 'buyer'],
			'invoicing/line:updateAccountNumber' => [Line::class, 'ids'],
			// Les pages de la structure postée, rejouées sur F1 elle-même (ATTACK_A_ONLY)
			'invoicing/csv:exportInvoicings' => [\structure\Structure::class, 'structure'],
			'invoicing/reporting:/@/facturation-electronique/e-reporting/' => [\structure\Structure::class, 'structure'],
		];
	}

	/**
	 * Le tiers et les lignes se lisent dans la base ouverte, celle de B en (b), où ceux de A n'existent pas : le filtre y
	 * retombe sur un tiers vide et la liste des factures de B, le formulaire du compte refuse une liste vide par son
	 * propre échec, qui n'est pas un contrôle. Seules (a) et (c) éprouvent ces routes, par la garde du constructeur
	 * (`canObserveAccounting`, `canManageAccounting`).
	 */
	protected function getBoundedInAttackB(): array {
		return [
			'invoicing/index:/@/facturation-electronique/achats/' => 'tiers lu dans la base de B, où celui de A n\'existe pas : la page montre les factures reçues de B sans filtre',
			'invoicing/index:/@/facturation-electronique/ventes/' => 'tiers lu dans la base de B, où celui de A n\'existe pas : la page montre les factures émises de B sans filtre',
			'invoicing/line:updateAccountNumber' => 'lignes lues dans la base de B, où celles de A n\'existent pas : la route refuse la liste vide (NotExpectedAction)',
		];
	}

	public function setUp(): void {

		parent::setUp();

		\proof\StoredFileTest::record();

		$this->partner = NULL;

		$this->setPlatform();
		$this->setAttachment();

		$this->setUpAttackers();

	}

	/** Les fichiers d'`invoicingPdf` et de la pièce jointe, que l'annulation de la transaction ne défait pas, quittent le disque. */
	public function tearDown(): void {

		$this->assertEquals([], $this->refused, 'la plateforme du banc n\'a rien refusé');

		// La plateforme de l'installation se relit à la prochaine question
		new \ReflectionProperty(PlatformLib::class, 'platform')->setValue(NULL, NULL);

		unlink(self::$attachment);
		self::$attachment = '';
		UploadedFileFixture::forget();
		$_FILES = [];

		parent::tearDown();

		\proof\StoredFileTest::clear();

	}

	/**
	 * La plateforme du banc, à la place de celle de l'installation : la connexion se lit dans la base ouverte sans
	 * renouveler de jeton, l'envoi d'un statut se retient et répond comme la plateforme, et ce qu'elle en garde sur la
	 * facture s'écrit en base par le connecteur. Toute autre opération lève, qu'elle appelle la plateforme ou non : une
	 * route qui en emploie une nouvelle rougit avant de rien envoyer.
	 */
	private function setPlatform(): void {

		$this->sent = [];
		$this->refused = [];

		$operations = [];

		foreach(PlatformLib::OPERATIONS as $operation) {
			$operations[$operation] = function() use($operation) {
				$this->refused[] = $operation;
				throw new \LogicException('le banc n\'appelle pas la plateforme agréée : '.$operation);
			};
		}

		$operations = $this->getInstalledOperations() + $operations;

		$operations['sendEvent'] = function(int $partnerId, string $status, array $options, ?string $attachmentHash, ?string $attachmentFilename): array {
			$this->sent[] = ['status' => $status, 'attachmentHash' => $attachmentHash];
			return ['id' => random_int(990000000, 999999999), 'httpCode' => 200, 'message' => NULL];
		};

		// La relecture qui suit un envoi : la plateforme du banc n'a rien de neuf à rendre
		$operations['synchronizeWithoutFail'] = fn() => NULL;

		new \ReflectionProperty(PlatformLib::class, 'platform')->setValue(NULL, $operations);

	}

	/**
	 * La pièce jointe de `doAddEvent`, postée par les attaques comme par le témoin. Sans `\Upload::simulate()` :
	 * `EventLib::storeAttachment()` lit `$_FILES` et `is_uploaded_file()` sans passer par `\Upload`.
	 */
	private function setAttachment(): void {

		self::$attachment = tempnam(sys_get_temp_dir(), 'banc-');
		file_put_contents(self::$attachment, '%PDF-1.4'."\n".'% justificatif du banc'."\n".'%%EOF');

		$_FILES = ['attachment' => ['name' => 'justificatif.pdf', 'type' => 'application/pdf', 'tmp_name' => self::$attachment, 'error' => UPLOAD_ERR_OK, 'size' => filesize(self::$attachment)]];

		UploadedFileFixture::admit(self::$attachment);

	}

	public function testInventory(): void {
		$this->assertInventory();
	}

	public function testInvoicing(): void {

		$this->attackModule(Invoicing::class);

		// Un envoi manqué finirait sur un `FailAction` ou en file d'attente, que le trait ne compte pas pour un arrêt
		$this->assertEquals(self::SENT, array_column($this->sent, 'status'), 'chaque geste envoie un statut, un seul');
		$this->assertEquals([InvoicingSetting::STATUS_COMPLETED], array_column(array_filter($this->sent, fn(array $sent) => $sent['attachmentHash'] !== NULL), 'status'), 'le complément seul part avec une pièce jointe');

	}

	public function testLine(): void {
		$this->attackModule(Line::class);
	}

	public function testPosts(): void {
		$this->attackPosts();
	}

	protected function createElement(string $element): \Element {

		return match($element) {
			Invoicing::class => $this->createInvoicing(Invoicing::IN),
			'invoicingOut' => $this->createInvoicing(Invoicing::OUT),
			'invoicingConnected' => $this->createInvoicing(Invoicing::IN, ['partner' => $this->getPartner()]),
			'invoicingSuspended' => $this->createInvoicing(Invoicing::OUT, ['partner' => $this->getPartner(), 'pdpStatus' => InvoicingSetting::STATUS_SUSPENDED]),
			'invoicingPdf' => $this->createInvoicingPdf(),
			'invoicingUbl' => $this->createInvoicing(Invoicing::IN, ['rawUbl' => '<Invoice/>']),
			Line::class => $this->createLine(),
			\structure\Structure::class => \structure\StructureLib::getById(\structure\FixtureLib::F1),
			\thirdParty\ThirdParty::class => $this->createThirdParty(),
		};

	}

	private function getPartner(): int {

		return $this->partner ??= $this->connectPartner();

	}

	/**
	 * Connecte F1, la structure ouverte quand la fabrique pose son élément, à un partenaire de la plateforme, et rend
	 * l'identifiant que ses factures portent dans `partner`. Celui du banc n'existe que pour sa plateforme.
	 */
	protected function connectPartner(): int {

		return random_int(990000000, 999999999);

	}

	/**
	 * Les opérations que la plateforme du banc tient comme le ferait un connecteur. La connexion vit dans la base de
	 * chaque structure : seule F1 a un partenaire, connecté et valide, une fois `connectPartner()` appelée, et une autre
	 * structure n'en a aucun. Sa synchronisation est celle d'une connexion neuve, et le statut envoyé reste en attente
	 * sur la facture jusqu'à ce que la plateforme le confirme.
	 *
	 * @return array<string, \Closure> `getValidPartner`, `isConnectedPartner`, `getSynchronization` et `afterSendEvent`
	 */
	protected function getInstalledOperations(): array {

		$isConnected = fn(): bool => (
			$this->partner !== NULL and
			\structure\Structure::getConnected()->is(\structure\StructureLib::getById(\structure\FixtureLib::F1))
		);

		return [
			'getValidPartner' => fn(): ?int => $isConnected() ? $this->partner : NULL,
			'isConnectedPartner' => fn(int $partner): bool => ($isConnected() and $partner === $this->partner),
			'getSynchronization' => fn(): ?array => $isConnected() ? ['status' => PlatformLib::WAITING, 'at' => NULL] : NULL,
			'afterSendEvent' => function(Invoicing $eInvoicing, string $status): void {

				$eInvoicing['pdpPendingStatus'] = $status;
				$eInvoicing['pdpPendingStatusAt'] = \Clock::datetime();

				InvoicingLib::update($eInvoicing, ['pdpPendingStatus', 'pdpPendingStatusAt']);

			},
		];

	}

	/** Une facture dont le PDF est déjà généré : la page rend le fichier enregistré, sans appel distant. */
	private function createInvoicingPdf(): Invoicing {

		$eInvoicing = $this->createInvoicing(Invoicing::IN);

		$eInvoicing['content'] = PdfLib::generateDocument('%PDF-1.4'."\n".'% facture du banc'."\n".'%%EOF');
		$eInvoicing['generation'] = Invoicing::SUCCESS;
		$eInvoicing['generationAt'] = \Clock::datetime();

		// Sans build() : la fin d'`InvoicingLib::generatePdf()`, dont le banc ne joue pas le rendu distant
		InvoicingLib::update($eInvoicing, ['content', 'generation', 'generationAt']);

		return $eInvoicing;

	}

	private function createInvoicing(string $direction, array $properties = []): Invoicing {

		$partnerId = random_int(990000000, 999999999);

		$eInvoicing = new Invoicing($properties + [
			'partnerId' => $partnerId,
			// Un partenaire qu'aucune connexion de F1 ne porte : les gestes du cycle de vie restent fermés
			'partner' => random_int(990000000, 999999999),
			'direction' => $direction,
			'profile' => Invoicing::FINAL,
			'number' => 'BANC-'.$partnerId,
			'type' => 380,
			'date' => '2026-03-15',
			'status' => Invoicing::SYNCHRONIZED,
			'seller' => new \thirdParty\ThirdParty(),
			'buyer' => new \thirdParty\ThirdParty(),
			'invoice' => new \selling\Invoice(),
			'priceExcludingVat' => 100.0,
			'priceIncludingVat' => 120.0,
			'netPriceIncludingVat' => 120.0,
			'amountDueForPayment' => 120.0,
			'hasVat' => TRUE,
			'vat' => 20.0,
			'vatByRate' => [['vatRate' => 20.0, 'amount' => 100.0, 'vat' => 20.0]],
			'pdpStatus' => InvoicingSetting::STATUS_RECEIVED,
			'createdAt' => date('Y-m-d H:i:s'),
		]);

		// Sans build() : une facture naît de la synchronisation avec la plateforme, qui la recopie telle qu'elle la
		// reçoit ; `InvoicingLib` ne déclare aucune propriété de création à vérifier
		InvoicingLib::create($eInvoicing);

		return $eInvoicing;

	}

	private function createThirdParty(): \thirdParty\ThirdParty {

		$eThirdParty = new \thirdParty\ThirdParty();

		$fw = new \FailWatch();
		$eThirdParty->build(['name'], ['name' => 'Tiers du banc '.uniqid()]);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		\thirdParty\ThirdPartyLib::create($eThirdParty);

		return $eThirdParty;

	}

	private function createLine(): Line {

		$eLine = new Line([
			'invoicing' => $this->createInvoicing(Invoicing::IN),
			'identifier' => '1',
			'name' => 'Fournitures du banc',
			'description' => '',
			'netPriceExcludingVat' => 100.0,
			'netPriceIncludingVat' => 120.0,
			'vatRate' => 20.0,
			'accountNumber' => NULL,
		]);

		// Sans build() : une ligne naît avec sa facture de la synchronisation, seul son compte se saisit
		LineLib::createIgnore($eLine);

		return $eLine;

	}

}
?>
