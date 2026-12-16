<?php
namespace external;

/**
 * Les chiffres d'un ticket de balance dont la lecture fait douter, que l'écran marque d'un « ! » orange
 * (`LineLib::fillStates()`, `figures`) : un poids non lu, un prix unitaire loin de son prix habituel sur
 * les rapports déjà importés de la même balance, un numéro qui recule, le « Divers » ajouté par la
 * lecture. Les tickets sont ceux du décor (`ImportFixtureTest`), sur des balances que la structure de
 * décor n'a jamais importées.
 *
 * Lancement : dev/test package=external file=DoubtFigure
 */
class DoubtFigureTest extends ImportFixtureTest {

	/** Aubergine Violette, 5,150 kg pour 28,35 €, soit 5,50 € le kg */
	const AUBERGINE = 4;

	/** Betterave Vrac, 8,445 kg pour 29,11 €, soit 3,45 € le kg */
	const BETTERAVE = 5;

	public function testAPriceFarFromTheUsualOneIsMarked(): void {

		$this->setClock(self::NOW);

		$this->createImported('91', 3);

		$articles = self::ARTICLES;
		$articles[self::AUBERGINE][2] = 51.5;
		$articles[self::BETTERAVE][2] = 6.5;

		$eDocument = $this->createScale('91', '20261004001', $articles);
		$cLine = $this->fillStates($eDocument);

		$eLineAubergine = $this->getLine($cLine, 'Aubergine Violette');
		$this->assertEquals(['quantity' => ['doubt' => 'price']], $eLineAubergine['figures'], 'dix fois sous son prix habituel');

		$eLineBetterave = $this->getLine($cLine, 'Betterave Vrac');
		$this->assertEquals([], $eLineBetterave['figures'], 'un prix de saison, 4,48 € le kg pour 3,45 €, reste dans les bornes');

		$this->assertEquals(1, $cLine->find(fn(Line $eLine) => $eLine['figures'] !== [])->count(), 'seule l\'aubergine est marquée');
		$this->assertTrue(DocumentLib::getControl($eDocument, LineLib::getByDocument($eDocument), $this->eStructure)['ready'], 'un prix inhabituel ne retient pas l\'import');

	}

	public function testOnlyTheImportedReportsOfTheSameScaleCount(): void {

		$this->setClock(self::NOW);

		$this->createImported('92', 2);
		$this->createScale('93', '20261002001');

		$articles = self::ARTICLES;
		$articles[self::AUBERGINE][2] = 51.5;

		$eDocument = $this->createScale('93', '20261004002', $articles);

		$this->assertEquals([], LineLib::getPricesUsualByDocument($eDocument, LineLib::getByDocument($eDocument)), 'un rapport lu mais pas importé, ni ceux d\'une autre balance, ne donnent de prix habituel');
		$this->assertEquals([], $this->getLine($this->fillStates($eDocument), 'Aubergine Violette')['figures']);

	}

	public function testTheMedianOfTheReportsIsTheUsualPrice(): void {

		$this->setClock(self::NOW);

		$this->createImported('94', 2);

		$articles = self::ARTICLES;
		$articles[self::AUBERGINE][2] = 0.515;

		$this->createImported('94', 1, $articles);

		$articles = self::ARTICLES;
		$articles[self::AUBERGINE][2] = 1.705;

		$eDocument = $this->createScale('94', '20261004003', $articles);

		$this->assertEquals(['quantity' => ['doubt' => 'price']], $this->getLine($this->fillStates($eDocument), 'Aubergine Violette')['figures'], 'un peu plus de trois fois au-dessus de la médiane, qu\'un rapport à 55 € le kg ne déplace pas');

	}

	public function testAWeightNotReadIsMarkedAndHoldsTheImport(): void {

		$this->setClock(self::NOW);

		$this->createImported('95', 1);

		$articles = self::ARTICLES;
		$articles[self::AUBERGINE][2] = 0.0;

		$eDocument = $this->createScale('95', '20261004004', $articles);

		$this->assertEquals(['quantity' => ['doubt' => 'weight']], $this->getLine($this->fillStates($eDocument), 'Aubergine Violette')['figures'], 'le poids et non le prix, qui ne se calcule pas');
		$this->assertFalse(DocumentLib::getControl($eDocument, LineLib::getByDocument($eDocument), $this->eStructure)['ready']);

	}

	public function testANumberGoingBackIsMarked(): void {

		$this->setClock(self::NOW);

		$articles = self::ARTICLES;
		[$articles[self::AUBERGINE], $articles[self::BETTERAVE]] = [$articles[self::BETTERAVE], $articles[self::AUBERGINE]];

		$eDocument = $this->createScale('96', '20261004005', $articles);
		$cLine = $this->fillStates($eDocument);

		$this->assertEquals(['number' => ['doubt' => 'numbers', 'previous' => 9]], $this->getLine($cLine, 'Aubergine Violette')['figures']);
		$this->assertEquals([], $this->getLine($cLine, 'Betterave Vrac')['figures'], 'le numéro qui précède n\'est pas en cause');

	}

	public function testTheRemainderAddedByTheReadingIsMarked(): void {

		$this->setClock(self::NOW);

		$articles = self::ARTICLES;
		unset($articles[self::AUBERGINE]);

		$eDocument = $this->createScale('97', '20261004006', $articles);
		$cLine = $this->fillStates($eDocument);

		$cLineMarked = $cLine->find(fn(Line $eLine) => $eLine['figures'] !== []);

		$this->assertEquals(1, $cLineMarked->count());
		$this->assertTrue(DocumentLib::isRemainder($cLineMarked->first()));
		$this->assertEquals(['amount' => ['doubt' => 'remainder']], $cLineMarked->first()['figures']);
		$this->assertEquals(28.35, $cLineMarked->first()['amountIncludingVat'], 'le « Divers » reprend l\'aubergine perdue');

	}

	/**
	 * Les rapports déjà importés d'une balance. Le statut s'écrit en direct : l'import passe par la vente
	 * entière (client, date, produits), dont ce test n'éprouve rien, et seul le statut fait d'un rapport
	 * un repère de prix.
	 */
	private function createImported(string $scale, int $count, array $articles = self::ARTICLES): void {

		for($index = 0; $index < $count; $index++) {

			$eDocument = $this->createScale($scale, '2026092'.$scale.$count.$index, $articles);
			$eDocument['status'] = Document::IMPORTED;

			Document::model()->select(['status'])->update($eDocument);

		}

	}

	private function createScale(string $scale, string $report, array $articles = self::ARTICLES): Document {

		return $this->createDocument($articles, ['balance' => $scale, 'rapport' => $report] + self::HEADER, files: 1);

	}

	private function fillStates(Document $eDocument): \Collection {

		$cLine = LineLib::getByDocument($eDocument);
		$control = DocumentLib::getControl($eDocument, $cLine, $this->eStructure);

		LineLib::fillStates($cLine, $control, $control['suggestions'], LineLib::getPricesUsualByDocument($eDocument, $cLine));

		return $cLine;

	}

	private function getLine(\Collection $cLine, string $label): Line {

		return $cLine->find(fn(Line $eLine) => $eLine['label'] === $label)->first();

	}

}
