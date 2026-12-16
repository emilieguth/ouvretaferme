<?php
namespace shop;

/**
 * P4 (chantier AMAP, I2 morceau 3) : l'export des ventes d'une date (« Exporter les ventes », gabarits
 * `grid` et `line`, `selling\PdfUi::getSalesByDate()`) nomme l'AMAP et la distribution quand la date
 * est celle d'une AMAP, sans nouvel imprimé.
 *
 * Ce qui s'y prouve :
 * - exporté par un producteur, le bloc de tête porte le producteur, le titre dit « Distribution du »
 *   suivi du jour, et la ligne de détail nomme l'AMAP et le point de retrait ;
 * - exporté par l'AMAP (toutes les ventes), le bloc porte l'AMAP, que la ligne de détail ne répète pas ;
 * - un pied ferme le récapitulatif de la première page, avec l'AMAP et la date de la distribution.
 *   Il ne va pas en fin de document : les étiquettes qui suivent occupent chacune une page entière,
 *   et il y serait seul sur la dernière (vu sur le PDF réel, 3 pages au lieu de 2) ;
 * - témoin : une date sans distribution garde le titre « Livraison du » et n'a pas de pied ;
 * - les étiquettes prennent la grille de la structure qui exporte : celle du producteur pour sa part,
 *   celle de l'AMAP quand elle exporte toutes les ventes ;
 * - le tri naturel n'ajoute aucune page de cases vides à une grille déjà pleine (4 étiquettes en 2x2,
 *   9 en 3x3).
 *
 * La date est préparée comme `page/date.p.php` (`getSales`) la prépare : la distribution, l'AMAP qui
 * la porte et son point de retrait. La page elle-même ne se rend pas depuis un test, elle a été vérifiée
 * sur le HTML signé que lit `pdf.js`.
 *
 * Décor : `\amap\SubscriptionFixtureTest`. Le producteur de la scène est `structureFirst`.
 *
 * Lancement : dev/test package=shop file=DateSalesPdf
 */
class DateSalesPdfTest extends \amap\SubscriptionFixtureTest {

	public function testAnAmapDateExportNamesTheAmapAndTheDistribution(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eDate, $eStructureProducer] = $this->amapDate();

		$h = $this->render($eDate, $eStructureProducer);

		$this->assertEquals(encode($eStructureProducer['name']), $this->read($h, 'pdf-structure-name'), 'le bloc de tête ne porte pas le producteur qui exporte');
		$this->assertTrue(str_starts_with($this->read($h, 'pdf-structure-heading'), s("Distribution du {value}", '')), 'le titre ne dit pas la distribution');
		$this->assertTrue(str_contains($this->read($h, 'pdf-structure-meta'), encode($eStructureAmap['name'])), 'la ligne de détail ne nomme pas l\'AMAP');
		$this->assertTrue(str_contains($this->read($h, 'pdf-structure-meta'), encode($eDate['eDistribution']['cPoint']->first()['name'])), 'la ligne de détail ne nomme pas le point de retrait');

		$this->assertTrue(str_contains($h, 'class="pdf-footer'), 'le document n\'a pas de pied');
		$this->assertTrue(strpos($h, 'class="pdf-footer') < strpos($h, 'pdf-sales-label-wrapper'), 'le pied suit les étiquettes, qui occupent chacune une page : il serait seul sur la dernière');
		$this->assertTrue(str_contains($h, s("{amap}, distribution du {date}", [
			'amap' => encode($eStructureAmap['name']),
			'date' => \util\DateUi::textual($eDate['deliveryDate'], \util\DateUi::DATE)
		])), 'le pied ne nomme pas l\'AMAP et la date de la distribution');

	}

	public function testAnAmapDateExportedByTheAmapCarriesTheAmap(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eDate] = $this->amapDate();

		$h = $this->render($eDate, new \structure\Structure());

		$this->assertEquals(encode($eStructureAmap['name']), $this->read($h, 'pdf-structure-name'), 'le bloc de tête ne porte pas l\'AMAP qui exporte toutes les ventes');
		$this->assertFalse(str_contains($this->read($h, 'pdf-structure-meta'), encode($eStructureAmap['name'])), 'la ligne de détail répète l\'AMAP déjà nommée en tête');

	}

	/**
	 * Deux points aux heures différentes : la ligne de détail les nomme sans l'amplitude de la date,
	 * qui dirait à celui de la halle qu'on l'attend à l'heure où ouvre la cour (G10-05).
	 */
	public function testTwoPointsAtDifferentHoursGiveNoSlotRange(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[, $eDate, $eStructureProducer] = $this->amapDate();

		$ePointCourt = $eDate['eDistribution']['cPoint']->first();
		$ePointCourt['slotStart'] = '10:00:00';
		$ePointCourt['slotEnd'] = '12:00:00';

		// Le second point ne vit qu'en mémoire : seule la ligne de détail qui lit `cPoint` est éprouvée.
		$ePointHall = new \shop\Point([
			'id' => $ePointCourt['id'] + 1,
			'name' => 'zzTest Halle',
			'slotStart' => '09:30:00',
			'slotEnd' => '11:30:00'
		]);

		$eDate['eDistribution']['cPoint'] = new \Collection([
			$ePointCourt['id'] => $ePointCourt,
			$ePointHall['id'] => $ePointHall
		]);

		$meta = $this->read($this->render($eDate, $eStructureProducer), 'pdf-structure-meta');

		$this->assertTrue(str_contains($meta, encode($ePointCourt['name']).', zzTest Halle'), 'la ligne de détail ne nomme pas les deux points');
		$this->assertFalse(str_contains($meta, 'de 09:30 à 12:00'), 'la ligne de détail écrit l\'amplitude de deux points aux heures différentes');

	}

	public function testAnOrdinaryDateKeepsItsTitle(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[, $eDate, $eStructureProducer] = $this->amapDate();

		$eDate['eDistribution'] = new \amap\Distribution();

		$h = $this->render($eDate, $eStructureProducer);

		$this->assertTrue(str_starts_with($this->read($h, 'pdf-structure-heading'), encode($eDate['shop']['name'])), 'le titre d\'une date ordinaire ne porte plus le nom de la boutique');
		$this->assertTrue(str_contains($this->read($h, 'pdf-structure-meta'), s("Livraison du {value}", \util\DateUi::numeric($eDate['deliveryDate']))), 'une date ordinaire ne dit plus « Livraison du »');
		$this->assertFalse(str_contains($h, 'class="pdf-footer'), 'une date ordinaire a reçu un pied');

	}

	/**
	 * Les étiquettes se découpent chez qui les exporte : le producteur reçoit sa grille, l'AMAP qui exporte
	 * toutes les ventes garde la sienne. Les deux réglages sont posés différents, le décor pouvant les rendre
	 * égaux. La grille se lit sur la classe du conteneur, dont dépend la découpe du document imprimé. Le tri
	 * se lit sur la même configuration que la grille (`getSalesGridChunk()`) : prouver la grille le couvre.
	 */
	public function testLabelsFollowTheGridOfTheExportingStructure(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eDate, $eStructureProducer] = $this->amapDate();

		$this->configurePdf($eStructureProducer, \selling\Configuration::GRID_3X3, TRUE);
		$this->configurePdf($eStructureAmap, \selling\Configuration::GRID_2X2, FALSE);

		$hProducer = $this->render($eDate, $eStructureProducer);

		$this->assertTrue(str_contains($hProducer, 'pdf-sales-label-wrapper pdf-sales-label-grid-3x3'), 'le producteur ne reçoit pas sa propre grille');
		$this->assertFalse(str_contains($hProducer, 'pdf-sales-label-grid-2x2'), 'le producteur reçoit la grille de l\'AMAP');

		$hAmap = $this->render($eDate, new \structure\Structure());

		$this->assertTrue(str_contains($hAmap, 'pdf-sales-label-wrapper pdf-sales-label-grid-2x2'), 'l\'AMAP qui exporte toutes les ventes ne garde pas sa grille');

	}

	/**
	 * Le tri naturel complète la dernière page de cases vides pour pouvoir lire les étiquettes en colonnes.
	 * Une page déjà pleine n'a rien à compléter : 4 étiquettes en 2x2 ou 9 en 3x3 tiennent sur une page,
	 * avec ou sans tri, et le nombre de cases reste celui des étiquettes. La découpe se juge sur ce que
	 * rend `getSalesGridChunk()`, une page par bloc, sans dépendre du nombre d'étiquettes d'une vente.
	 */
	public function testNaturalOrderAddsNoPageToAFullGrid(): void {

		$chunk = new \ReflectionMethod(\selling\PdfUi::class, 'getSalesGridChunk');

		$eStructure = $this->getStructure($this->structureFirst);

		foreach([
			[\selling\Configuration::GRID_2X2, 4, 1, 4],
			[\selling\Configuration::GRID_2X2, 8, 2, 8],
			[\selling\Configuration::GRID_3X3, 9, 1, 9],
			[\selling\Configuration::GRID_3X2, 6, 1, 6],
			[\selling\Configuration::GRID_2X2, 3, 1, 4],
			[\selling\Configuration::GRID_3X3, 10, 2, 18],
			[\selling\Configuration::GRID_2X2, 0, 1, 0]
		] as [$pdfGrid, $labels, $pagesExpected, $cellsExpected]) {

			$items = array_fill(0, $labels, '<div>étiquette</div>');

			foreach([TRUE, FALSE] as $pdfNaturalOrder) {

				$this->configurePdf($eStructure, $pdfGrid, $pdfNaturalOrder);

				$pages = $chunk->invoke(new \selling\PdfUi(), $eStructure, $items);

				$case = $labels.' étiquettes en '.$pdfGrid.($pdfNaturalOrder ? ', tri naturel' : ', sans tri');

				$this->assertEquals($pagesExpected, count($pages), $case.' : nombre de pages');

				// Sans tri, la dernière page n'est jamais complétée : seules les étiquettes comptent.
				$this->assertEquals($pdfNaturalOrder ? $cellsExpected : $labels, array_sum(array_map(count(...), $pages)), $case.' : nombre de cases');

			}

		}

	}

	private function configurePdf(\structure\Structure $eStructure, string $pdfGrid, bool $pdfNaturalOrder): void {

		$eConfiguration = $eStructure->conf(\selling\Configuration::class);
		$eConfiguration['pdfGrid'] = $pdfGrid;
		$eConfiguration['pdfNaturalOrder'] = $pdfNaturalOrder;

		// Sans build() : il vérifierait que la grille est une valeur de l'enum et le tri un booléen, ce que
		// les constantes et le type de l'argument garantissent ici. L'écriture est annulée en tearDown().
		\selling\ConfigurationLib::update($eConfiguration, ['pdfGrid', 'pdfNaturalOrder']);

	}

	/**
	 * Une vente du producteur sur la première distribution, et la date préparée comme `getSales`.
	 */
	private function amapDate(): array {

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProduct, $ePoint, $cDistribution);

		\amap\SaleLib::createByDistribution($eProducer, $eDistribution);

		$eDate = DateLib::getById($eDistribution['shopDate']['id']);
		$eDate['shop'] = ShopLib::getById($eDate['shop']);

		$eDate['eDistribution'] = \amap\DistributionLib::getByShopDate($eDate);
		$eDate['eDistribution']['amap'] = \structure\StructureLib::getById($eDate['eDistribution']['amap']);
		\amap\DistributionLib::fillPoints(new \Collection([$eDate['eDistribution']]));

		return [$eStructureAmap, $eDate, $this->getStructure($this->structureFirst)];

	}

	private function render(Date $eDate, \structure\Structure $eStructure): string {

		$cSale = \selling\SaleLib::getForLabelsByDate($eStructure, $eDate, selectItems: TRUE, selectPoint: TRUE);
		$cItem = \selling\ItemLib::getSummaryByDate($eStructure, $eDate);

		\selling\ItemLib::fillSummaryDistribution($cSale, $cItem);

		$this->assertTrue($cSale->notEmpty(), 'témoin : la date ne porte aucune vente à exporter');

		return new \selling\PdfUi()->getSalesByDate($eDate, $cSale, $cItem, 'grid', $eStructure);

	}

	private function read(string $h, string $class): string {

		if(preg_match('/<div class="'.$class.'">(.*?)<\/div>/s', $h, $match) !== 1) {
			return '';
		}

		return $match[1];

	}

}
?>
