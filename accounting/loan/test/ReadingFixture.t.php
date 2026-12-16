<?php
namespace loan;

/**
 * Le décor commun des tests du document de la banque (`Read.t.php`, `ProofsByLoan.t.php`) : le dépôt tel
 * que la page le fait, la lecture simulée (`$read` de `ReadLib::treatByTask()`, qui rend ce que rendrait
 * `ReaderLib::read()`), les pages jouées par `\Page::execute()` et les droits posés en mémoire. Abstraite,
 * l'exécuteur la saute.
 */
abstract class ReadingFixtureTest extends \account\AccountingTest {

	private \structure\Structure $eStructureInitial;
	private \user\User $eUserInitial;
	private array $cMemberInitial;
	private array $filesInitial;

	/** Les documents déposés par la méthode : le fichier est sur le disque, que l'annulation de la transaction ne défait pas. */
	protected array $hashes = [];

	private array $filepaths = [];

	/** Le PDF déposé par la méthode, écrit une fois par Ghostscript. */
	protected ?string $pdf = NULL;

	public function setUp(): void {

		parent::setUp();

		// Un emprunt créé depuis sa lecture écrit son justificatif sur le disque, que l'annulation de la
		// transaction ne défait pas
		\proof\StoredFileTest::record();

		$this->eUserInitial = \user\ConnectionLib::getOnline();
		$this->eStructureInitial = \structure\Structure::getConnected();
		$this->cMemberInitial = self::getMemberCache()->getValue();
		$this->filesInitial = $_FILES;

		// Une base de dev porte de vraies clés, facturées : aucun appel ne doit pouvoir partir d'un test
		\help\LanguageModelLib::setModels([]);

		// Une lecture déclarée par le décor, que chaque cas remplace par `treat()` : les dépôts partent ainsi
		// dans la file sans dépendre du package qui déclare celle de l'installation
		self::getReaderProperty()->setValue(NULL, array_fill_keys(ReaderLib::OPERATIONS, fn() => throw new \Exception('The reading of the decor is never called')));

		\user\ConnectionLib::setOnline(\user\User::model()->select(\user\User::getSelection())->whereEmail(\structure\FixtureLib::AUTHOR)->get());
		\structure\Structure::setConnected(\structure\StructureLib::getById(static::STRUCTURE));

		$this->setClock('2026-10-22 12:00:00');

	}

	public function tearDown(): void {

		$_FILES = $this->filesInitial;

		\help\LanguageModelLib::setModels(NULL);
		self::getReaderProperty()->setValue(NULL, NULL);

		self::getMemberCache()->setValue(NULL, $this->cMemberInitial);
		\structure\Structure::setConnected($this->eStructureInitial);
		\user\ConnectionLib::setOnline($this->eUserInitial);

		parent::tearDown();

		foreach($this->filepaths as $filepath) {
			if(is_file($filepath)) {
				unlink($filepath);
			}
		}

		$this->filepaths = [];

		foreach($this->hashes as $hash) {
			\media\MediaSetting::$mediaDriver->delete('loan-document/'.$hash.'.'.\media\MediaUi::getExtension($hash));
		}

		$this->hashes = [];

		\proof\StoredFileTest::clear();

	}

	/**
	 * Le cas joué sans comptabilité : le seuil `LoanSetting::acceptProof()` se ferme, et le document reste
	 * dans le stockage des médias. La configuration est mémoïsée par structure, la page la relit donc aussi.
	 */
	protected function withoutAccounting(\Closure $test): void {

		\structure\Structure::getConnected()->conf(\structure\Feature::class)['hasAccounting'] = FALSE;

		try {
			$test();
		} finally {
			\structure\FeatureLib::forget(\structure\Structure::getConnected());
		}

	}

	protected function assertRefused(string $fail, string $message, string $purpose = Reading::CREATE): void {

		$fw = new \FailWatch();

		$eReading = ReadingLib::deposit(\structure\Structure::getConnected(), 'document', $purpose);

		$this->assertTrue($eReading->empty() and $fw->has($fail), $message.', lu : '.json_encode($fw->get()));

	}

	protected function deposit(string $purpose = Reading::CREATE): Reading {

		$this->setFile($this->getPdfOnce());

		return $this->depositFile(purpose: $purpose);

	}

	protected function depositFile(Reading $eReadingReplaced = new Reading(), string $purpose = Reading::CREATE): Reading {

		$eReading = ReadingLib::deposit(\structure\Structure::getConnected(), 'document', $purpose, $eReadingReplaced);

		if($eReading->empty()) {
			return $eReading;
		}

		$this->hashes[] = $eReading['hash'];

		return ReadingLib::getById($eReading['id']);

	}

	/** Le dépôt lu, `$values` étant ce que la lecture rend : NULL pour un document qui n'est pas un prêt. */
	protected function read(?array $values, string $purpose = Reading::CREATE): Reading {

		$eReading = $this->deposit($purpose);

		$this->treat($eReading, fn() => $values);

		return ReadingLib::getById($eReading['id']);

	}

	protected function treat(Reading $eReading, \Closure $read, int $tries = 0): void {

		$eTask = new \queue\Task([
			'reference' => static::STRUCTURE,
			'element' => $eReading['id'],
			'tries' => $tries,
		]);

		ReadLib::treatByTask($eTask, fn(string $pdf, string $purpose, \structure\Structure $eStructure, int $deadline) => $read());

	}

	/** Ce que `ReaderLib::read()` rend d'un tableau d'amortissement lu le 22/10/2026, dans les valeurs de `Loan`. */
	protected function getValues(array $values = []): array {

		return $values + [
			'capital' => 20000.0,
			'releasedAt' => '2024-03-01',
			'rate' => 4.5,
			'firstDueAt' => '2024-04-15',
			'dues' => 96,
			'frequency' => Loan::MONTHLY,
			'method' => Loan::CONSTANT_PAYMENT,
			'deferral' => 0,
			'deferralType' => NULL,
			'insurance' => 8.5,
			'fees' => 300.0,
			'knownAt' => '2026-10-15',
			'knownCapital' => 11520.12,
			'iban' => NULL,
			'banque' => NULL,
		];

	}

	/**
	 * Ce que `ReaderLib::read()` rend du nouveau tableau de la banque pour le prêt de `input()`, refait le
	 * 15/10/2026 : 11 400 € restant dus sur 30 mensualités à 3,9 %.
	 */
	protected function getRealignValues(array $values = []): array {

		return $values + [
			'date' => '2026-10-15',
			'capital' => 11400.0,
			'rate' => 3.9,
			'dues' => 30,
		];

	}

	/** Le prêt posté comme le formulaire le poste. */
	protected function input(array $input = []): array {

		return $input + [
			'name' => 'Prêt du tracteur',
			'status' => Loan::SIGNED,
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
		];

	}

	/** L'emprunt créé par la page, à la main ou depuis une lecture. */
	protected function createLoan(array $input = []): Loan {

		$this->assertEquals(\RedirectAction::class, $this->executePage('POST', 'loan/index:doCreate', $this->input($input)), 'l\'emprunt se crée');

		return LoanLib::getById(Loan::model()->sort(['id' => SORT_DESC])->getValue('id'));

	}

	/** Le recalage posté depuis une lecture comme le formulaire le poste, prérempli par la page `create`. */
	protected function realignFromReading(Loan $eLoan, Reading $eReading): Realignment {

		$dataView = new \stdClass();
		$this->assertEquals(\ViewAction::class, $this->executePage('GET', 'loan/realignment:create', ['loan' => $eLoan['id'], 'reading' => $eReading['id']], $dataView), 'le recalage s\'ouvre sur la lecture');

		$e = $dataView->e;

		$this->assertEquals(\RedirectAction::class, $this->executePage('POST', 'loan/realignment:doCreate', [
			'loan' => $eLoan['id'],
			'reading' => $eReading['id'],
			'date' => $e['date'],
			'capital' => $e['capital'],
			'rate' => $e['rate'],
			'dues' => $e['dues'],
		]), 'le recalage se crée depuis la lecture, et mène à la fiche');

		// Recharger la page d'où le recalage est parti la rouvrirait sur une lecture prise, que le recalage refuse
		$this->assertEquals(\NotExpectedAction::class, $this->executePage('GET', 'loan/realignment:create', ['loan' => $eLoan['id'], 'reading' => $eReading['id']]), 'la lecture prise ne rouvre plus le recalage');

		return RealignmentLib::getById(Realignment::model()->whereLoan($eLoan)->sort(['id' => SORT_DESC])->getValue('id'));

	}

	protected function getPdfOnce(): string {
		return $this->pdf ??= self::getPdf();
	}

	protected function setFile(string $content, string $name = 'tableau.pdf'): void {

		$_FILES = ['document' => ['name' => $name, 'tmp_name' => $this->writeFile($content), 'error' => UPLOAD_ERR_OK, 'size' => strlen($content)]];

	}

	/** Un fichier temporaire, retiré par `tearDown()`. */
	protected function writeFile(string $content): string {

		$filepath = tempnam(sys_get_temp_dir(), 'pdf');
		file_put_contents($filepath, $content);

		$this->filepaths[] = $filepath;

		return $filepath;

	}

	/**
	 * Un PDF de pages blanches écrit par Ghostscript, que `\bank\ImportLib::countPages()` sait compter ;
	 * `$locked` le chiffre avec un mot de passe d'ouverture.
	 */
	protected static function getPdf(int $pages = 2, bool $locked = FALSE): string {

		$filepath = tempnam(sys_get_temp_dir(), 'pdf');

		$passwords = '';

		if($locked) {
			$passwords = '-sOwnerPassword=proprietaire -sUserPassword=lecture ';
		}

		shell_exec('gs -q -dNOPAUSE -dBATCH -dSAFER -sDEVICE=pdfwrite '.$passwords.'-sOutputFile='.escapeshellarg($filepath).' -c '.escapeshellarg(str_repeat('showpage ', $pages)).' 2>/dev/null');

		$content = file_get_contents($filepath);

		unlink($filepath);

		return $content;

	}

	/**
	 * Un justificatif déposé comme `ResultAllocationLib::prepareProofFile()` le dépose, et que rien ne lit : le PDF
	 * de `getPdfOnce()`, ou `$content`. `$folder` est un dossier fixe ou l'id d'un dossier libre.
	 */
	protected function createProof(string $fileName, ?string $folder = NULL, ?string $content = NULL): \proof\Proof {

		$l = new \PropertyList('create', 'attach');

		$fw = new \FailWatch();

		$eFile = new \proof\File();
		$eFile->build(['content'], ['content' => $content ?? $this->getPdfOnce()], $l);

		$eProof = new \proof\Proof([
			'eStructure' => \structure\Structure::getConnected(),
		]);
		$eProof->build(\proof\ProofLib::getPropertiesCreate(), ['fileName' => $fileName, 'folder' => $folder], new \PropertyList('create'));

		$fw->validate();

		\proof\ProofLib::create($eProof, $eFile, read: FALSE);

		return $eProof;

	}

	protected function getMediaStatus(string $hash): ?string {

		return \media\Media::model()
			->whereType('loan-document')
			->whereHash($hash)
			->getValue('status');

	}

	protected static function getReaderProperty(): \ReflectionProperty {
		return new \ReflectionProperty(ReaderLib::class, 'reader');
	}

	protected static function getMemberCache(): \ReflectionProperty {
		return new \ReflectionProperty(\structure\MemberLib::class, 'cMemberOnline');
	}

	/** Le compte de l'auteur du décor, que `setUp()` connecte. */
	protected function connectAuthor(): void {

		self::getMemberCache()->setValue(NULL, $this->cMemberInitial);
		\user\ConnectionLib::setOnline(\user\User::model()->select(\user\User::getSelection())->whereEmail(\structure\FixtureLib::AUTHOR)->get());

	}

	/** La requête jouée par `\\Page::execute()`, comme `LoanTest::executePage()`. */
	protected function executePage(string $method, string $path, array $input, \stdClass &$dataView = new \stdClass()): string {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, $method);

		$input = array_map(strval(...), $input);
		$request = $input + ['structure' => (string)static::STRUCTURE];

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];

		if($method === 'GET') {
			[$_GET, $_POST] = [$request, []];
		} else {
			[$_GET, $_POST] = [[], $request];
		}
		$_REQUEST = $request;

		ob_start();

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, $path), new \stdClass());
			return 'aucune action';
		} catch(\ViewAction $action) {
			$dataView = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);
			return \ViewAction::class;
		} catch(\Action $action) {
			return get_class($action);
		} catch(\Throwable $exception) {
			return get_class($exception).' '.$exception->getMessage();
		} finally {
			ob_end_clean();
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

	}

	/** Un membre au rôle donné, posé dans le cache de `MemberLib` comme `LoanTest::connectAs()`. */
	protected function connectAs(string $accounting): void {

		$eUser = new \user\User(['id' => 910600]);
		\user\ConnectionLib::setOnline($eUser);

		$eMember = new \structure\Member([
			'structure' => static::STRUCTURE,
			'visitedAt' => \Clock::datetime(),
			'role' => new \structure\Role([
				'admin' => FALSE,
				'accounting' => $accounting,
				'accountingAnalyze' => FALSE,
				'selling' => FALSE,
				'planning' => \structure\Role::FULL,
				'productionAnalyze' => FALSE,
				'productionObserve' => FALSE,
				'commercialisationAnalyze' => FALSE,
			]),
		]);

		$property = self::getMemberCache();
		$property->setValue(NULL, [$eUser['id'] => new \Collection([static::STRUCTURE => $eMember])] + $property->getValue());

	}

}
?>
