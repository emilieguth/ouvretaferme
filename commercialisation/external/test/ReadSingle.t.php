<?php
namespace external;

/**
 * « C'est une seule vente » : un document refusé pour plusieurs ventes repart en lecture
 * (`DocumentLib::rereadAsSingle()`), une seule fois, et seulement sur un refus pour plusieurs ventes.
 * La lecture est celle du décor.
 *
 * Lancement : dev/test package=external file=ReadSingle
 */
class ReadSingleTest extends ImportFixtureTest {

	const DELIVERY = '2026-10-03';

	const HEADER_ORDER = [
		'type' => 'commande',
		'nature' => 'plusieurs',
		'rapport' => NULL,
		'balance' => NULL,
		'date_livraison' => self::DELIVERY,
		'total' => 30.00,
		'tva' => NULL,
		'especes' => NULL,
		'hors_especes' => NULL,
		'tickets' => NULL,
	] + self::HEADER;

	public function setUp(): void {

		parent::setUp();

		$this->setClock(self::NOW);

	}

	public function testAcceptRereadAsSingle(): void {

		$this->assertTrue(new Document(['status' => Document::REFUSED, 'refusal' => Document::SEVERAL])->acceptRereadAsSingle());
		$this->assertFalse(new Document(['status' => Document::REFUSED, 'refusal' => Document::QUOTE])->acceptRereadAsSingle());
		$this->assertFalse(new Document(['status' => Document::READ, 'refusal' => NULL])->acceptRereadAsSingle());
		$this->assertFalse(new Document(['status' => Document::READING, 'refusal' => NULL])->acceptRereadAsSingle());

	}

	public function testSecondClickRefused(): void {

		$reading = self::HEADER_ORDER + ['articles' => [$this->getArticle('Carottes', 30.00, 5.5)]];

		$eDocument = $this->deposit($reading);

		DocumentLib::rereadAsSingle($eDocument);

		$this->assertEquals(Document::READING, $this->getDocument($eDocument)['status']);

		// Le second clic part d'une page qui montrait encore le refus
		$eDocument['status'] = Document::REFUSED;
		$eDocument['refusal'] = Document::SEVERAL;

		$refused = FALSE;

		try {
			DocumentLib::rereadAsSingle($eDocument);
		} catch(\UnsupportedException) {
			$refused = TRUE;
		}

		$this->assertTrue($refused, 'le document relu sous verrou est déjà en lecture');

	}

	/** Dépose un document d'une photo, lu par la lecture du décor qui rend `$reading`. */
	private function deposit(array $reading): Document {

		$eDocument = new Document(['customer' => $this->getCustomer()]);

		DocumentLib::create($eDocument, new \Collection([FileLib::build(base64_decode(self::PNG), 0)]));

		$this->read($eDocument, fn() => $reading);

		return $this->getDocument($eDocument);

	}

}
?>
