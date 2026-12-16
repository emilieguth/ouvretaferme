<?php
namespace loan;

require_once __DIR__.'/../../../base/structure/test/AttackBenchFixture.php';

/**
 * Le banc d'attaque des emprunts (`structure\AttackBenchFixture`, qui dit ce que le banc joue et juge) : chaque route
 * d'écriture ou de lecture de `loan` qui désigne un élément, contre un élément de F1 joué par l'administrateur de F2 et
 * par un lecteur qui n'est pas membre de F1.
 *
 * Le dépôt d'un tableau d'emprunt (`reading:doCreate`) est une route `->post()` : rejouée par `POSTS` sur l'emprunt à
 * recaler (`loan`), avec la lecture qu'elle remplace (`replace`). Le témoin s'arrête au fichier absent, avant toute
 * lecture par le modèle de langue. L'envoi à la lecture d'un justificatif du dossier Emprunts
 * (`reading:doCreateFromProof`) se rejoue sur ce justificatif (`proof`), dont le PDF n'a pas de page lisible : le témoin
 * s'arrête sur ce refus, avant tout appel au modèle de langue.
 *
 * Lancement : dev/test package=loan file=AttackBench
 */
class AttackBenchTest extends \account\AccountingTest {

	use \structure\AttackBenchFixture;

	const PAGES = ['accounting/loan/page'];

	const MODULES = [
		Loan::class,
		Reading::class,
		Realignment::class,
	];

	const UNCOVERED = [];

	/** Signer veut un emprunt envisagé, solder un emprunt signé, annuler un solde un emprunt soldé. */
	const ELEMENTS = [
		'loan/index:doSettle' => 'loanSigned',
		'loan/index:doUnsettle' => 'loanSettled',
		'loan/index:settle' => 'loanSigned',
		'loan/index:calculateSettlement' => 'loanSigned',
		'loan/reading:pdf' => 'readingDeposited',
	];

	const INPUTS = [
		'loan/index:doSettle' => ['endedAt' => '2026-10-15'],
		'loan/reading:doCreate' => ['replace' => 'readingRealign'],
	];

	/**
	 * Les routes `->post()` rejouées, route => [élément, champ qui le désigne]. Le calcul d'un recalage lit le recalage
	 * désigné, puis valide `canWrite` et `acceptWrite` ; sans `id`, il lit l'emprunt de `loan` dans la base de la
	 * structure postée et ne juge qu'un recalage neuf, borné par `Loan::canWrite()` sur la structure connectée.
	 */
	const POSTS = [
		'loan/reading:doCreate' => ['loanSigned', 'loan'],
		'loan/realignment:calculate' => [Realignment::class, 'id'],
		'loan/reading:doCreateFromProof' => ['proofLoan', 'proof'],
	];

	const ATTACK_A_ONLY = [
		'loan/reading:doCreate' => 'L\'emprunt et la lecture se lisent dans la base de la structure postée, et un emprunt introuvable y vaut un dépôt sans emprunt : sous F2, la route dépose une lecture de B, ce qu\'il a le droit de faire',
		'loan/index:doCreate' => 'l\'emprunt se crée dans la structure postée, que canCreate borne',
		'loan/index:/@/emprunts' => 'la page ne désigne que la structure postée, la liste des emprunts de la structure ouverte, bornée par le constructeur (Loan::canRead()) : sous F2, B lirait la sienne, ce qu\'il a le droit de faire',
	];

	const EXCEPTIONS = [];

	const OUTSIDE = [
		'Lecture servie en POST qui ne désigne aucun élément (échéance d\'un emprunt neuf calculée sans rien écrire) : elle construit un emprunt de la structure postée, bornée par Loan::canWrite()' => [
			'loan/index:calculate',
		],
	];

	const BREACHES = [];

	const UNJUDGED = [];

	protected static function replaysReads(): bool {
		return TRUE;
	}

	/** Les routes `->get()` rejouées : les pages de la structure postée, sur F1 elle-même (`ATTACK_A_ONLY`). */
	protected static function getGetRoutes(): array {
		return [
			'loan/index:/@/emprunts' => [\structure\Structure::class, 'structure'],
		];
	}

	/** La création d'un emprunt, dans la structure postée, et celle d'un recalage, sur l'emprunt signé de `loan`. */
	protected static function getCreateRoutes(): array {
		return [
			'loan/index:doCreate' => [\structure\Structure::class, 'structure'],
			'loan/realignment:doCreate' => ['loanSigned', 'loan'],
		];
	}

	/** Les créations lisent leur auteur sur la session, et le jour du solde et des recalages se fige. */
	public function setUp(): void {

		parent::setUp();

		\user\ConnectionLib::setOnline(\user\UserLib::getByEmail(\structure\FixtureLib::AUTHOR));

		$this->setClock('2026-10-22 12:00:00');

		\proof\StoredFileTest::record();

		$this->setUpAttackers();

	}

	/** Le fichier d'une lecture ou d'un justificatif, que l'annulation de la transaction ne défait pas, quitte le disque. */
	public function tearDown(): void {

		\user\ConnectionLib::setOnline(new \user\User());

		parent::tearDown();

		\proof\StoredFileTest::clear();

	}

	public function testInventory(): void {
		$this->assertInventory();
	}

	public function testLoan(): void {
		$this->attackModule(Loan::class);
	}

	public function testReading(): void {
		$this->attackModule(Reading::class);
	}

	public function testRealignment(): void {
		$this->attackModule(Realignment::class);
	}

	public function testPosts(): void {
		$this->attackPosts();
	}

	/** La lecture qu'un dépôt de recalage remplace : une lecture de recalage de F1, sans emprunt rattaché. */
	protected function getInput(string $name, mixed $value): mixed {

		if($value === 'readingRealign') {
			return $this->createReading(Reading::REALIGN)['id'];
		}

		return $value;

	}

	protected function createElement(string $element): \Element {

		return match($element) {
			Loan::class => $this->createLoan(Loan::PLANNED),
			'loanSigned' => $this->createLoan(Loan::SIGNED),
			'loanSettled' => $this->createLoanSettled(),
			Reading::class => $this->createReading(Reading::CREATE),
			'readingDeposited' => $this->createReadingDeposited(),
			Realignment::class => $this->createRealignment(),
			'proofLoan' => $this->createProofLoan(),
			\structure\Structure::class => \structure\StructureLib::getById(\structure\FixtureLib::F1),
		};

	}

	private function createLoan(string $status): Loan {

		$eLoan = new Loan([
			'eFinancialYear' => LoanLib::getFinancialYear(\structure\Structure::getConnected()),
		]);

		$fw = new \FailWatch();

		$eLoan->build(LoanLib::getPropertiesCreate()($eLoan), [
			'name' => 'Prêt du banc',
			'status' => $status,
			'accountLabel' => '164',
			'capital' => '20000',
			'releasedAt' => '2024-03-01',
			'firstDueAt' => '2024-04-15',
			'frequency' => Loan::MONTHLY,
			'dues' => '96',
			'rate' => '4.5',
			'method' => Loan::CONSTANT_PAYMENT,
			'deferral' => '0',
			'deferralType' => '',
			'insurance' => '',
			'fees' => '',
			'knownAt' => '',
			'knownCapital' => '',
		]);

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		LoanLib::create($eLoan);

		return $eLoan;

	}

	private function createLoanSettled(): Loan {

		$eLoan = LoanLib::getById($this->createLoan(Loan::SIGNED)['id']);

		$fw = new \FailWatch();
		$eLoan->build(['endedAt'], ['endedAt' => '2026-10-15']);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		LoanLib::update($eLoan, ['endedAt']);

		return $eLoan;

	}

	private function createReading(string $purpose): Reading {

		$eReading = new Reading([
			'loan' => new Loan(),
			'purpose' => $purpose,
			'filename' => 'tableau.pdf',
			'hash' => NULL,
			'proof' => new \proof\Proof(),
			'status' => Reading::READ,
			'values' => [],
		]);

		// Insertion directe : une lecture naît du dépôt d'un fichier lu par le modèle de langue, que le banc n'appelle
		// pas ; son annulation ne lit ni le fichier ni ce qui a été lu
		Reading::model()->insert($eReading);

		return $eReading;

	}

	/** Un tableau déposé comme par la page, dont la lecture reste en file : la tâche disparaît avec la transaction. */
	private function createReadingDeposited(): Reading {

		$filepath = tempnam(sys_get_temp_dir(), 'pdf');
		file_put_contents($filepath, "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 72 72]>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF");

		$filesInitial = $_FILES;
		$_FILES = ['document' => ['name' => 'tableau.pdf', 'tmp_name' => $filepath, 'error' => UPLOAD_ERR_OK]];

		$fw = new \FailWatch();

		try {
			$eReading = ReadingLib::deposit(\structure\Structure::getConnected(), 'document', Reading::CREATE);
		} finally {
			$_FILES = $filesInitial;
			unlink($filepath);
		}

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		return $eReading;

	}

	/** Un justificatif de F1 rangé dans le dossier Emprunts, que rien ne lit au dépôt : un PDF se reconnaît à ses octets. */
	private function createProofLoan(): \proof\Proof {

		$fw = new \FailWatch();

		$eFile = new \proof\File();
		$eFile->build(['content'], ['content' => '%PDF-1.4'."\n".'% tableau du banc '.bin2hex(random_bytes(16))."\n".'%%EOF'], new \PropertyList('create', 'attach'));

		$eProof = new \proof\Proof([
			'eStructure' => \structure\Structure::getConnected(),
		]);
		$eProof->build(\proof\ProofLib::getPropertiesCreate(), ['fileName' => 'tableau.pdf', 'folder' => \proof\Proof::LOAN], new \PropertyList('create'));

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		\proof\ProofLib::create($eProof, $eFile, read: FALSE);

		return $eProof;

	}

	private function createRealignment(): Realignment {

		$eRealignment = new Realignment([
			'id' => NULL,
			'loan' => LoanLib::getById($this->createLoan(Loan::SIGNED)['id']),
		]);

		$fw = new \FailWatch();
		$eRealignment->build(RealignmentLib::getPropertiesCreate(), ['date' => '2025-06-15', 'capital' => '14000', 'rate' => '4.5', 'dues' => '']);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		RealignmentLib::create($eRealignment);

		return $eRealignment;

	}

}
?>
