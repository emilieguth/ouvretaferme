<?php
namespace external;

/**
 * Le poids imprimé dans une colonne à part de la quantité (lot poids-net, décidé le 2026-11-13) : un
 * tableur de ventes lu en commande compte un article à la pièce dans « Quantité » et pèse un article au
 * kilo dans « Poids Net », l'autre colonne à 0. Le poids fait alors la quantité, en kg ; une ligne qui
 * imprime les deux garde sa quantité.
 *
 * Les articles sont fictifs, sur les colonnes du tableur reçu d'une structure le 13/11/2026. Lecture
 * simulée, clés vidées par `ImportFixtureTest`.
 *
 * Lancement : dev/test package=external file=ReadNetWeight
 */
class ReadNetWeightTest extends ImportFixtureTest {

	const HEADER_ORDER = [
		'type' => 'commande',
		'nature' => 'vente',
		'base' => 'ht',
		'date_livraison' => '2026-10-06',
		'total' => NULL,
		'tva' => NULL,
		'especes' => NULL,
		'hors_especes' => NULL,
	];

	public function setUp(): void {

		parent::setUp();

		$this->setClock(self::NOW);

	}

	public function testReadsTheNetWeightOfAnOrder(): void {

		$eDocument = $this->readDocument(self::HEADER_ORDER, [
			$this->getArticleWeighed('Courges BIO', 0, 143.567, 476.42),
			$this->getArticleWeighed('Oignons BIO', NULL, 20.5, 61.50),
			$this->getArticleWeighed('Salades BIO', 12, NULL, 14.40),
			$this->getArticleWeighed('Pommes de terre BIO', 0, 0, 0),
		], pdf: TRUE);

		$this->assertEquals(Document::READ, $eDocument['status']);
		$this->assertEquals(3, LineLib::getByDocument($eDocument)->count(), 'une ligne sans quantité ni poids n\'est pas reprise');

		$eLine = $this->getLine($eDocument, 'Courges BIO');

		$this->assertEquals(143.567, $eLine['quantity'], 'le poids remplace une quantité à 0');
		$this->assertEquals('kg', $eLine['unit']['fqn']);
		$this->assertEquals(NULL, $eLine['packaging']);

		$eLine = $this->getLine($eDocument, 'Oignons BIO');

		$this->assertEquals(20.5, $eLine['quantity'], 'le poids remplace une quantité non imprimée');
		$this->assertEquals('kg', $eLine['unit']['fqn']);

		$eLine = $this->getLine($eDocument, 'Salades BIO');

		$this->assertEquals(12.0, $eLine['quantity'], 'une ligne à la pièce sans poids');
		$this->assertTrue($eLine['unit']->empty());

	}

	public function testKeepsTheQuantityPrintedBesideAWeight(): void {

		$eDocument = $this->readDocument(self::HEADER_ORDER, [
			$this->getArticleWeighed('Potimarrons BIO', 2, 3.5, 10.50),
		], pdf: TRUE);

		$eLine = $this->getLine($eDocument, 'Potimarrons BIO');

		$this->assertEquals(2.0, $eLine['quantity'], 'la quantité imprimée l\'emporte sur le poids');
		$this->assertTrue($eLine['unit']->empty());

	}

	/**
	 * Une ligne pesée a sa quantité en kg : le conditionnement imprimé à côté n'en fait pas un nombre de
	 * conditionnements.
	 */
	public function testIgnoresThePackagingOfAWeighedLine(): void {

		$article = $this->getArticleWeighed('Carottes BIO', 0, 9.8, 19.60);
		$article['conditionnement'] = 'Colis 10 kg';
		$article['contenu'] = ['quantite' => 10, 'unite' => 'kg'];

		$eDocument = $this->readDocument(self::HEADER_ORDER, [$article], pdf: TRUE);

		$eLine = $this->getLine($eDocument, 'Carottes BIO');

		$this->assertEquals(9.8, $eLine['quantity']);
		$this->assertEquals('kg', $eLine['unit']['fqn']);
		$this->assertEquals(NULL, $eLine['packaging']);
		$this->assertEquals('kg', $eLine['unitPrinted']);

	}

	public function testReadsTheNetWeightOfATicket(): void {

		$eDocument = $this->readDocument(['type' => 'caisse', 'total' => 7.10, 'tva' => NULL], [
			$this->getArticleWeighed('Tomates', 0, 1.25, 5.00),
			$this->getArticleWeighed('Radis', 1, NULL, 2.10),
		]);

		$eLine = $this->getLine($eDocument, 'Tomates');

		$this->assertEquals(1.25, $eLine['quantity']);
		$this->assertEquals('kg', $eLine['unit']['fqn']);

		$this->assertEquals(1.0, $this->getLine($eDocument, 'Radis')['quantity']);

	}

	/**
	 * Le poids n'est pas exigé d'une lecture : un article qui ne le rend pas se lit comme un article
	 * sans colonne de poids.
	 */
	public function testReadsAnArticleWithoutWeight(): void {

		$article = $this->getArticleWeighed('Salades BIO', 12, NULL, 14.40);
		unset($article['poids']);

		$eDocument = $this->readDocument(self::HEADER_ORDER, [$article], pdf: TRUE);

		$this->assertEquals(Document::READ, $eDocument['status']);
		$this->assertEquals(12.0, $this->getLine($eDocument, 'Salades BIO')['quantity']);

	}

	private function getArticleWeighed(string $label, ?float $quantity, ?float $weight, float $amount): array {

		return [
			'numero' => '',
			'libelle' => $label,
			'quantite' => $quantity,
			'unite' => NULL,
			'pieces' => NULL,
			'poids' => $weight,
			'passages' => NULL,
			'montant' => $amount,
			'montant_ht' => NULL,
			'tva' => NULL,
			'taux' => NULL,
			'conditionnement' => NULL,
			'contenu' => NULL,
			'photo' => 1,
		];

	}

	private function getLine(Document $eDocument, string $label): Line {
		return LineLib::getByDocument($eDocument)->find(fn(Line $eLine) => $eLine['label'] === $label, limit: 1);
	}

}
