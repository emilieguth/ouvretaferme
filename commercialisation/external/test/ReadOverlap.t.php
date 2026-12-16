<?php
namespace external;

/**
 * Le ticket de balance de la structure 7 du 12/10/2026 (document 89), photographié en deux photos qui se
 * chevauchent. Le modèle a lu la même ligne de deux façons : sur la photo 1, le numéro encadré de tirets
 * (« - 52 - »), le nombre de pièces collé au libellé et le poids en quantité ; sur la photo 2, le numéro
 * nu, sans libellé, et le nombre de pièces en quantité. Rien ne se rattachait : 30 lignes au lieu de 22.
 *
 * Lancement : dev/test package=external file=ReadOverlap
 */
class ReadOverlapTest extends ImportFixtureTest {

	/** Les articles tels que la lecture les a rendus : numéro, libellé, quantité, unité, montant, TVA, photo. */
	const ARTICLES = [
		['- 3 -', 'Aromatique 4', 0, NULL, 4.80, 0.20, 1],
		['- 4 -', 'Aubergine 18', 11.85, 'kg', 51.10, 2.11, 1],
		['- 6 -', 'Betterave Cuite 10', 3.865, 'kg', 23.39, 0.97, 1],
		['- 8 -', 'Blette 6', 3.46, 'kg', 15.57, 0.64, 1],
		['- 23 -', 'Choux Rave 3', 1.85, 'kg', 8.78, 0.36, 1],
		['- 26 -', 'Courgette 24', 26.285, 'kg', 78.92, 3.27, 1],
		['- 27 -', 'Courgette grosse 5', 8.5, 'kg', 12.75, 0.53, 1],
		['- 29 -', 'Echalote 4', 0.495, 'kg', 6.45, 0.27, 1],
		['- 32 -', 'Fenouil 5', 3.185, 'kg', 14.38, 0.59, 1],
		['- 36 -', 'Fraises 250g 6', 0, NULL, 24.00, 0.99, 1],
		['- 45 -', 'Melon 4', 3.785, 'kg', 12.90, 0.53, 1],
		['- 52 -', 'Oignons 8', 2.465, 'kg', 17.75, 0.73, 1],
		['- 54 -', 'P. de terre Nouvelle 13', 18.14, 'kg', 54.45, 2.25, 1],
		['- 58 -', 'Patisson 3', 1.78, 'kg', 13.36, 0.55, 1],
		['- 71 -', 'Poivron 13', 3.71, 'kg', 21.90, 0.91, 1],
		['- 74 -', 'COURGE 11', 13.785, 'kg', 35.88, 1.48, 1],
		['- 77 -', 'Radix Rose Dotte 6', 0, NULL, 13.20, 0.55, 1],
		['- 80 -', 'Salade Pièce 5', 0, NULL, 55.20, 2.28, 1],
		['4', '', 8.785, NULL, 12.90, 0.53, 2],
		['52', '', 0, NULL, 17.75, 0.73, 2],
		['54', '', 18, NULL, 54.45, 2.25, 2],
		['58', '', 8, NULL, 13.36, 0.55, 2],
		['71', '', 18, NULL, 21.90, 0.91, 2],
		['74', '', 11, NULL, 35.88, 1.48, 2],
		['77', '', 6, NULL, 13.20, 0.55, 2],
		['80', '', 8, NULL, 55.20, 2.28, 2],
		['85', '', 47, NULL, 300.59, 12.44, 2],
		['240', '', 17, NULL, 25.50, 1.05, 2],
		['710', '', 8, NULL, 33.68, 1.39, 2],
		['860', '', 10, NULL, 38.76, 1.64, 2],
	];

	/** Le total imprimé, que les 22 articles du ticket atteignent. */
	const TOTAL = 863.31;

	/**
	 * Les huit lignes vues sur les deux photos n'en font qu'une chacune, sous le libellé de la photo 1.
	 * Le Melon coupé en haut de la photo 2, lu « 4 » au lieu de « 45 », se rattache au Melon de la photo
	 * 1 par son montant, et non à l'Aubergine, qui porte le numéro 4.
	 */
	public function testTheTicketOfTheStructure7(): void {

		$cLine = ReadLib::getLines(ReadLib::repairNumbersCut(array_map(fn(array $article) => $this->getArticleRead(...$article), self::ARTICLES)), \product\UnitLib::getByStructure($this->eStructure));

		$this->assertEquals(22, $cLine->count());
		$this->assertEquals(self::TOTAL, round($cLine->sum('amountIncludingVat'), 2));
		$this->assertEquals(NULL, DocumentLib::getNumberDisorder($cLine), 'les numéros ne reculent plus de 80 à 4');

		$labelByNumber = [];

		foreach($cLine as $eLine) {
			$labelByNumber[$eLine['number']] ??= $eLine['label'];
		}

		$this->assertEquals('Aubergine 18', $labelByNumber['4']);
		$this->assertEquals('Melon 4', $labelByNumber['45']);
		$this->assertEquals('Oignons 8', $labelByNumber['52'], 'le libellé lu l\'emporte sur une ligne lue sans libellé');
		$this->assertEquals('P. de terre Nouvelle 13', $labelByNumber['54']);
		$this->assertEquals(new LineUi()->getLabelEmpty(), $labelByNumber['85'], 'une ligne que seule la photo 2 porte garde « Article sans libellé »');

	}

	public function testANumberLosesItsDashes(): void {

		$cLine = ReadLib::getLines([
			$this->getArticleRead('- 52 -', 'Oignons', 2.465, 'kg', 17.75, NULL, 1),
			$this->getArticleRead('-7', 'Ail', 1, NULL, 3.00, NULL, 1),
			$this->getArticleRead('A-12', 'Courge', 1, NULL, 4.00, NULL, 1),
			$this->getArticleRead(' - ', 'Prix direct', 1, NULL, 2.00, NULL, 1),
		], \product\UnitLib::getByStructure($this->eStructure));

		$this->assertEquals(['52', '7', 'A-12', NULL], $cLine->makeArray(fn(Line $eLine) => $eLine['number']), 'les tirets d\'un numéro composé restent');

	}

	/** Pièces sur une photo, poids sur l'autre : la quantité de la première lecture reste. */
	public function testTheSameAmountWithAnotherQuantityIsTheSameLine(): void {

		$cLine = ReadLib::getLines([
			$this->getArticleRead('54', 'P. de terre Nouvelle', 18.14, 'kg', 54.45, NULL, 1),
			$this->getArticleRead('54', '', 13, NULL, 54.45, NULL, 2),
			$this->getArticleRead('54', '', 2, NULL, 6.00, NULL, 2),
		], \product\UnitLib::getByStructure($this->eStructure));

		$this->assertEquals([18.14, 2.0], $cLine->getColumn('quantity'), 'un autre montant est une autre vente');
		$this->assertEquals(['P. de terre Nouvelle', new LineUi()->getLabelEmpty()], $cLine->getColumn('label'));

	}

	/**
	 * Le même ticket déposé par glisser-déposer, la photo du bas en premier (document 92) : les photos
	 * reprennent l'ordre du ticket, sans quoi les numéros reculent de 860 à 3 et la lecture se reprend.
	 */
	public function testThePhotosFollowTheTicket(): void {

		$articles = [
			$this->getArticleRead('52', '', 0, NULL, 17.75, NULL, 1),
			$this->getArticleRead('80', '', 8, NULL, 55.20, NULL, 1),
			$this->getArticleRead('85', '', 47, NULL, 300.59, NULL, 1),
			$this->getArticleRead('860', '', 10, NULL, 38.76, NULL, 1),
			$this->getArticleRead('- 3 -', 'Aromatique', 0, NULL, 4.80, NULL, 2),
			$this->getArticleRead('- 52 -', 'Oignons', 2.465, 'kg', 17.75, NULL, 2),
			$this->getArticleRead('- 80 -', 'Salade Pièce', 0, NULL, 55.20, NULL, 2),
		];

		$cLine = ReadLib::getLines(ReadLib::sortPhotos($articles), \product\UnitLib::getByStructure($this->eStructure));

		$this->assertEquals(['3', '52', '80', '85', '860'], $cLine->getColumn('number'));
		$this->assertEquals(['Aromatique', 'Oignons', 'Salade Pièce'], array_slice($cLine->getColumn('label'), 0, 3), 'la photo du haut est la première lecture');
		$this->assertEquals(NULL, DocumentLib::getNumberDisorder($cLine), 'les numéros ne reculent plus');

	}

	/**
	 * La balance de la structure 7 finit son rapport à rebours (« 85, 500, 860, 700, 100 », documents 71,
	 * 72 et 74) : une dernière photo qui ne porte que 700 et 100 reste la dernière.
	 */
	public function testTheLastPhotoKeepsItsPlaceWhenTheNumbersGoBack(): void {

		$articles = [
			$this->getArticleRead('3', 'Aromatique', 4, NULL, 4.80, NULL, 1),
			$this->getArticleRead('45', 'Melon', 3.785, 'kg', 12.90, NULL, 1),
			$this->getArticleRead('80', 'Salade', 46, NULL, 55.20, NULL, 1),
			$this->getArticleRead('85', 'Tomate', 61.345, 'kg', 300.59, NULL, 2),
			$this->getArticleRead('500', 'Panier', 2, NULL, 30.00, NULL, 2),
			$this->getArticleRead('860', 'Tomate cerise', 4.845, 'kg', 38.76, NULL, 2),
			$this->getArticleRead('700', 'Oeufs', 3, NULL, 9.00, NULL, 3),
			$this->getArticleRead('100', 'Fleurs', 1, NULL, 5.00, NULL, 3),
		];

		$this->assertEquals($articles, ReadLib::sortPhotos($articles));
		$this->assertEquals($articles, ReadLib::sortPhotos([...array_slice($articles, 6), ...array_slice($articles, 0, 6)]), 'déposée en premier, la photo de la fin reprend sa place');

	}

	/** Un autre montant, ou une ligne qui n'ouvre pas sa photo, garde son numéro. */
	public function testANumberIsRepairedOnlyAtTheTopOfAPhoto(): void {

		$articles = ReadLib::repairNumbersCut([
			$this->getArticleRead('45', 'Melon', 3.785, 'kg', 12.90, NULL, 1),
			$this->getArticleRead('4', '', 2, NULL, 7.00, NULL, 2),
			$this->getArticleRead('5', '', 1, NULL, 12.90, NULL, 2),
		]);

		$this->assertEquals(['45', '4', '5'], array_column($articles, 'numero'));

	}

	/** Sur un ticket qui monte, « 80 » après « 8 » est l'article suivant, pas « 8 » coupé. */
	public function testALongerNumberIsAnotherArticle(): void {

		$articles = ReadLib::repairNumbersCut([
			$this->getArticleRead('8', 'Carottes', 2, NULL, 6.00, NULL, 1),
			$this->getArticleRead('80', '', 3, NULL, 6.00, NULL, 2),
		]);

		$this->assertEquals(['8', '80'], array_column($articles, 'numero'));

	}

	/** Deux lignes de même montant contiennent le numéro coupé : la plus basse est celle que la photo suivante répète. */
	public function testTheLowestLineOfThePhotoBeforeIsRepeated(): void {

		$articles = ReadLib::repairNumbersCut([
			$this->getArticleRead('14', 'Basilic', 1, NULL, 3.00, NULL, 1),
			$this->getArticleRead('45', 'Melon', 1, NULL, 3.00, NULL, 1),
			$this->getArticleRead('4', '', 1, NULL, 3.00, NULL, 2),
		]);

		$this->assertEquals('45', $articles[2]['numero']);

	}

	/** Une photo sans numéro ne dit pas sa place : le dépôt reste dans son ordre. */
	public function testThePhotosWithoutNumberKeepTheirOrder(): void {

		$articles = [
			$this->getArticleRead('80', 'Salade', 8, NULL, 55.20, NULL, 1),
			$this->getArticleRead('', 'Prix direct', 1, NULL, 2.00, NULL, 2),
		];

		$this->assertEquals($articles, ReadLib::sortPhotos($articles));

	}

	/** Trois pièces sans unité d'un côté, 1,25 kg de l'autre : jamais « 3 kg ». */
	public function testTheUnitFollowsTheQuantityKept(): void {

		$cLine = ReadLib::getLines([
			$this->getArticleRead('7', 'Melon', 3, NULL, 9.00, NULL, 1),
			$this->getArticleRead('7', 'Melon', 1.25, 'kg', 9.00, NULL, 2),
			$this->getArticleRead('8', 'Fenouil', 0, NULL, 4.50, NULL, 1),
			$this->getArticleRead('8', 'Fenouil', 1.5, 'kg', 4.50, NULL, 2),
		], \product\UnitLib::getByStructure($this->eStructure));

		$this->assertEquals([3.0, 1.5], $cLine->getColumn('quantity'));
		$this->assertEquals([NULL, 'kg'], $cLine->makeArray(fn(Line $eLine) => $eLine['unitPrinted']), 'l\'unité vient de la lecture dont la quantité est gardée');

	}

	/** Sans poids imprimé, un article se vend en pièces : la colonne du poids ne lui prête plus son kilo. */
	public function testAnArticleWithoutWeightIsSoldInPieces(): void {

		$cUnit = \product\UnitLib::getByStructure($this->eStructure);

		$cLine = ReadLib::getLines([
			['pieces' => 4.0] + $this->getArticleRead('3', 'Aromatique', 0, 'kg', 4.80, NULL, 1),
			['pieces' => 19.0] + $this->getArticleRead('4', 'Aubergine', 11.85, 'kg', 51.10, NULL, 1),
		], $cUnit);

		$this->assertEquals([4.0, 11.85], $cLine->getColumn('quantity'));
		$this->assertTrue($cLine->first()['unit']->empty(), 'l\'aromatique se vend à la pièce');
		$this->assertEquals('kg', $cLine->last()['unit']['fqn'], 'l\'aubergine reste pesée');

		$eDocument = new Document(['vatRates' => NULL, 'amountIncludingVat' => 55.90, 'taxes' => Document::INCLUDING]);
		$this->assertEquals([], DocumentLib::getDoubts($eDocument, $cLine, 0.0), 'aucun poids à reprendre');

	}

	/** Le libellé d'une ligne coupée en haut d'une photo est lu de travers comme son numéro : celui de la photo précédente l'emporte. */
	public function testACutLineTakesTheLabelOfThePhotoBefore(): void {

		$cLine = ReadLib::getLines(ReadLib::repairNumbersCut([
			$this->getArticleRead('45', 'Melon', 3.785, 'kg', 12.90, NULL, 1),
			$this->getArticleRead('4', 'Avocat', 9.795, 'kg', 12.90, NULL, 2),
		]), \product\UnitLib::getByStructure($this->eStructure));

		$this->assertEquals(['Melon'], $cLine->getColumn('label'));

	}

	private function getArticleRead(string $number, string $label, float $quantity, ?string $unit, float $amount, ?float $vat, int $photo): array {

		return [
			'numero' => $number,
			'libelle' => $label,
			'quantite' => $quantity,
			'unite' => $unit,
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

	}

}
