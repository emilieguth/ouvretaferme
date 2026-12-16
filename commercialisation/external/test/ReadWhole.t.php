<?php
namespace external;

/**
 * Une photo que la lecture ordinaire laisse illisible ou prend pour un spécimen se relit entière, une fois
 * (`ReadLib::treatByTask()`, `ReaderLib::readWhole()`), et l'issue de la première lecture reste quand la
 * relecture ne vaut pas mieux. Les deux lectures sont celles du décor et comptent leurs appels.
 *
 * Lancement : dev/test package=external file=ReadWhole
 */
class ReadWholeTest extends ImportFixtureTest {

	/** Une lecture qui ne rend rien : le document est illisible. */
	const UNREADABLE = NULL;

	/** Les appels du décor : `first` la lecture, `whole` la relecture entière. */
	private array $calls = [];

	public function setUp(): void {

		parent::setUp();

		$this->setClock(self::NOW);

		$this->calls = ['first' => 0, 'whole' => 0];

	}

	public function testUnreadableThenRead(): void {

		$eDocument = $this->deposit(self::UNREADABLE, $this->getReading());

		$this->assertEquals(Document::READ, $eDocument['status'], 'la relecture lisible écrit la vente');
		$this->assertEquals(Document::BALANCE, $eDocument['type']);
		$this->assertEquals(2, LineLib::getByDocument($eDocument)->count());
		$this->assertEquals(['first' => 1, 'whole' => 1], $this->calls);

	}

	public function testUnreadableTwice(): void {

		$eDocument = $this->deposit(self::UNREADABLE, self::UNREADABLE);

		$this->assertEquals(Document::UNREADABLE, $eDocument['status']);
		$this->assertTrue(LineLib::getByDocument($eDocument)->empty());
		$this->assertEquals(['first' => 1, 'whole' => 1], $this->calls, 'une seule relecture');

	}

	public function testSpecimenThenRead(): void {

		$eDocument = $this->deposit($this->getReading('specimen'), $this->getReading());

		$this->assertEquals(Document::READ, $eDocument['status']);
		$this->assertEquals(NULL, $eDocument['refusal'], 'le refus de la première lecture ne s\'est pas écrit');
		$this->assertEquals(2, LineLib::getByDocument($eDocument)->count());
		$this->assertEquals(['first' => 1, 'whole' => 1], $this->calls);

	}

	public function testSpecimenThenUnreadable(): void {

		$eDocument = $this->deposit($this->getReading('specimen'), self::UNREADABLE);

		$this->assertEquals(Document::REFUSED, $eDocument['status'], 'la relecture qui ne vaut pas mieux laisse l\'issue de la première');
		$this->assertEquals(Document::SPECIMEN, $eDocument['refusal']);
		$this->assertEquals(Document::BALANCE, $eDocument['type']);
		$this->assertEquals(['first' => 1, 'whole' => 1], $this->calls);

	}

	public function testUnreadableThenSpecimen(): void {

		$eDocument = $this->deposit(self::UNREADABLE, $this->getReading('specimen'));

		$this->assertEquals(Document::UNREADABLE, $eDocument['status'], 'un spécimen à la relecture ne vaut pas mieux qu\'un illisible');
		$this->assertEquals(NULL, $eDocument['refusal'], 'le refus de la relecture ne s\'est pas écrit');
		$this->assertEquals(NULL, $eDocument['amountIncludingVat'], 'le total de la relecture ne s\'est pas écrit');
		$this->assertEquals(['first' => 1, 'whole' => 1], $this->calls);

	}

	public function testReadAtOnce(): void {

		$eDocument = $this->deposit($this->getReading(), self::UNREADABLE);

		$this->assertEquals(Document::READ, $eDocument['status']);
		$this->assertEquals(['first' => 1, 'whole' => 0], $this->calls, 'un document lu ne se relit pas');

	}

	public function testOtherRefusalNotReread(): void {

		$eDocument = $this->deposit($this->getReading('devis'), $this->getReading());

		$this->assertEquals(Document::REFUSED, $eDocument['status']);
		$this->assertEquals(Document::QUOTE, $eDocument['refusal']);
		$this->assertEquals(0, $this->calls['whole'], 'seuls un illisible et un spécimen se relisent');

	}

	public function testPdfNotReread(): void {

		$eDocument = $this->deposit(self::UNREADABLE, $this->getReading(), pdf: TRUE);

		$this->assertEquals(Document::UNREADABLE, $eDocument['status']);
		$this->assertEquals(['first' => 1, 'whole' => 0], $this->calls, 'un PDF ne se relit pas');

	}

	public function testAbandonedNotReread(): void {

		$eDocument = new Document(['customer' => $this->getCustomer()]);

		DocumentLib::create($eDocument, new \Collection([FileLib::build(base64_decode(self::PNG), 0)]));

		// Le document abandonné pendant la lecture : écrit en direct, `DocumentLib` n'offrant l'abandon
		// qu'au geste de l'écran, dont le test n'éprouve pas les droits
		$read = function() use($eDocument): ?array {
			$this->calls['first']++;
			Document::model()->update($eDocument, ['status' => Document::ABANDONED]);
			return self::UNREADABLE;
		};

		$this->setReader($read, $this->getReadWhole($this->getReading()));

		ReadLib::treatByTask($this->getTask($eDocument), fn() => NULL);

		$this->assertEquals(Document::ABANDONED, $this->getDocument($eDocument)['status']);
		$this->assertEquals(0, $this->calls['whole'], 'un document abandonné ne se relit pas');

	}

	/** Le ticket de balance d'exemple, de nature `$nature`, dont les articles tombent sur le total. */
	private function getReading(string $nature = 'vente'): array {

		return ['nature' => $nature] + self::HEADER + ['articles' => [
			$this->getArticle('Carottes', 1000.00, NULL, 52.12),
			$this->getArticle('Poireaux', 581.00, NULL, 30.28),
		]];

	}

	/**
	 * Dépose un document d'une photo, ou d'un PDF sans Factur-X, et le fait lire : la lecture rend
	 * `$first`, la relecture entière `$whole`.
	 */
	private function deposit(?array $first, ?array $whole, bool $pdf = FALSE): Document {

		$eDocument = new Document(['customer' => $this->getCustomer()]);

		DocumentLib::create($eDocument, new \Collection([FileLib::build($pdf ? self::PDF : base64_decode(self::PNG), 0)]));

		$this->setReader(function() use($first): ?array {
			$this->calls['first']++;
			return $first;
		}, $this->getReadWhole($whole));

		ReadLib::treatByTask($this->getTask($eDocument), fn() => NULL);

		return $this->getDocument($eDocument);

	}

	private function getTask(Document $eDocument): \queue\Task {

		return new \queue\Task([
			'reference' => $this->eStructure['id'],
			'element' => $eDocument['id'],
			'tries' => 0,
		]);

	}

	private function getReadWhole(?array $whole): \Closure {

		return function() use($whole): ?array {
			$this->calls['whole']++;
			return $whole;
		};

	}

}
