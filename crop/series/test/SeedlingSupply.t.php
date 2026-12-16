<?php
namespace series;

/**
 * L'Approvisionnement de Semences et plants se lit comme on passe commande. Chaque variété fait acheter une ou deux
 * commandes (`CultivationLib::getSeedlingPurchases()`) : les semences, besoin moins stock, chez son fournisseur de
 * semences, et les plants achetés chez son fournisseur de plants. « Sans fournisseur » dans la recherche
 * (`supplier=-1`, `isSeedlingWithoutSupplier()`) retient les variétés sans fournisseur
 * (`filterSeedlingWithoutSupplier()`), chacune une fois, sur son besoin de la saison moins son stock, les mêmes par
 * espèce et par semaine. Le regroupement par fournisseur (`groupSeedlingBySupplier()`) range ces commandes en trois parts : à choisir, un groupe par fournisseur dans l'ordre
 * de leur nom, rien à acheter.
 *
 * Le regroupement se lit dans `?group=` ; un lien d'avant porte `groupWeek=1`, qui vaut toujours `week`
 * (`getSeedlingGroup()`).
 *
 * Les lignes sont posées à la main : ce qui se prouve ici est le calcul de l'écran, pas la lecture des cultures.
 *
 * Lancement : dev/test package=series file=SeedlingSupply
 */
class SeedlingSupplyTest extends \dev\TransactionTest {

	protected function getTransactionModel(): \ModuleModel {
		return Cultivation::model();
	}

	// Rien ne s'écrit, mais la transaction s'ouvre sur la base d'une structure du décor
	public function init(): void {

		\structure\StructureLib::connectDatabase(\structure\StructureLib::getById(\structure\FixtureLib::F1), migrate: TRUE);

	}

	public function testPurchasesSubtractStockAndSplitSeedsFromPlants(): void {

		$eSupplierSeed = new \work\Supplier(['id' => 1, 'name' => 'Sativa']);
		$eSupplierPlant = new \work\Supplier(['id' => 2, 'name' => 'Agrosemens']);

		$line = $this->line(1000, 50, $this->variety(10, 400, $eSupplierSeed, $eSupplierPlant));

		$this->assertEquals(
			[
				['kind' => 'seed', 'quantity' => 600, 'supplier' => $eSupplierSeed],
				['kind' => 'plant', 'quantity' => 50, 'supplier' => $eSupplierPlant],
			],
			CultivationLib::getSeedlingPurchases($line),
			'les semences à acheter ne valent pas le besoin moins le stock, ou les plants ne forment pas leur propre commande'
		);

		$this->assertEquals(
			[],
			CultivationLib::getSeedlingPurchases($this->line(300, 0, $this->variety(11, 500))),
			'un stock qui couvre le besoin fait encore acheter des semences'
		);

		$purchases = CultivationLib::getSeedlingPurchases($this->line(300, 0, new \plant\Variety()));

		$this->assertEquals(
			[['seed', 300, TRUE]],
			array_map(fn(array $purchase) => [$purchase['kind'], $purchase['quantity'], $purchase['supplier']->empty()], $purchases),
			'une ligne sans variété ne fait pas acheter tout son besoin, sans fournisseur'
		);

	}

	public function testWithoutSupplierCountsEachVarietyOnceWhateverTheGroup(): void {

		$eSupplier = new \work\Supplier(['id' => 1, 'name' => 'Sativa']);

		$items = [
			$this->plant(1, 'Tomate', [
				// Semences et plants sans fournisseur : deux achats, une variété
				$this->line(100, 10, $this->variety(10, NULL)),
				$this->line(100, 0, $this->variety(11, NULL, $eSupplier)),
				// Sans variété : compte pour son espèce
				$this->line(100, 0, new \plant\Variety()),
			]),
			$this->plant(2, 'Ail', [
				// Son stock couvre les deux semaines
				$this->line(100, 0, $this->variety(12, 200)),
				$this->line(100, 0, new \plant\Variety()),
			]),
		];

		$this->assertEquals(3, $this->countWithoutSupplier($items, FALSE), 'le filtre ne retient pas une fois chaque variété sans fournisseur, semences et plants confondus');

		// La même variété semée sur deux semaines
		$this->assertEquals(3, $this->countWithoutSupplier([12 => $items, 13 => $items], TRUE), 'par semaine, le filtre ne retient pas les mêmes variétés que par espèce');

	}

	public function testWithoutSupplierReadsStockOnceOverTheSeason(): void {

		// 150 graines en stock, 100 semées chaque semaine : 200 sur la saison, il en manque 50
		$eVarietyShort = $this->variety(20, 150);

		// 250 graines en stock pour 200 : la saison est couverte
		$eVarietyCovered = $this->variety(21, 250);

		$week = fn(\plant\Variety $eVariety) => [$this->plant(1, 'Tomate', [$this->line(100, 0, $eVariety)])];

		$this->assertEquals(
			1,
			$this->countWithoutSupplier([12 => $week($eVarietyShort), 13 => $week($eVarietyShort)], TRUE),
			'par semaine, une variété à qui son stock ne suffit pas sur la saison n\'est pas retenue'
		);

		$this->assertEquals(
			0,
			$this->countWithoutSupplier([12 => $week($eVarietyCovered), 13 => $week($eVarietyCovered)], TRUE),
			'par semaine, une variété que son stock couvre sur la saison est retenue'
		);

		$this->assertEquals(
			0,
			$this->countWithoutSupplier([$this->plant(1, 'Tomate', [$this->line(200, 0, $eVarietyCovered)])], FALSE),
			'par espèce, la même variété couverte est retenue'
		);

	}

	public function testNoSupplierFilterKeepsTheSameVarietiesByWeek(): void {

		// 150 graines en stock, 100 semées chaque semaine : la saison en manque 50, chaque semaine seule non
		$eVarietyShort = $this->variety(20, 150);

		// 250 graines en stock pour 200 : la saison est couverte
		$eVarietyCovered = $this->variety(21, 250);

		$week = fn() => [$this->plant(1, 'Tomate', [$this->line(100, 0, $eVarietyShort), $this->line(100, 0, $eVarietyCovered)])];

		$items = CultivationLib::filterSeedlingWithoutSupplier([12 => $week(), 13 => $week()], TRUE);

		$this->assertEquals([12, 13], array_keys($items), 'par semaine, le filtre retire une semaine de la variété qui attend un fournisseur');

		$this->assertEquals(
			[[20], [20]],
			array_map(fn(array $itemsWeek) => array_map(fn(array $line) => $line['variety']['id'], array_values($itemsWeek[0]['seeds'])), array_values($items)),
			'par semaine, le filtre ne retient pas la seule variété à qui le stock ne suffit pas sur la saison'
		);

		$this->assertEquals(1, $this->countWithoutSupplier($items, TRUE), 'la liste filtrée, filtrée de nouveau, perd une variété');

		$itemsByPlant = CultivationLib::filterSeedlingWithoutSupplier([$this->plant(1, 'Tomate', [$this->line(200, 0, $eVarietyShort), $this->line(200, 0, $eVarietyCovered)])], FALSE);

		$this->assertEquals([20], array_map(fn(array $line) => $line['variety']['id'], array_values($itemsByPlant[0]['seeds'])), 'par espèce, le filtre ne retient pas les mêmes variétés que par semaine');

	}

	public function testGroupBySupplierOrdersByNameAndKeepsNothingApart(): void {

		$eSupplierSativa = new \work\Supplier(['id' => 1, 'name' => 'sativa']);
		$eSupplierAgrosemens = new \work\Supplier(['id' => 2, 'name' => 'Agrosemens']);

		$ePlant = new \plant\Plant(['id' => 1, 'name' => 'Tomate']);

		$lineBoth = $this->line(100, 20, $this->variety(10, NULL, $eSupplierSativa, $eSupplierAgrosemens));
		$lineMissing = $this->line(100, 0, $this->variety(11, NULL));
		$lineNothing = $this->line(100, 0, $this->variety(12, 200, $eSupplierSativa));

		$groups = CultivationLib::groupSeedlingBySupplier([
			['plant' => $ePlant, 'seeds' => [$lineBoth, $lineMissing, $lineNothing]],
		]);

		$this->assertEquals([2, 1], array_keys($groups['suppliers']), 'les fournisseurs ne se suivent pas dans l\'ordre de leur nom, sans égard à la casse');
		$this->assertEquals('plant', $groups['suppliers'][2]['entries'][0]['purchase']['kind'], 'les plants ne vont pas chez le fournisseur de plants');
		$this->assertEquals('seed', $groups['suppliers'][1]['entries'][0]['purchase']['kind'], 'les semences ne vont pas chez le fournisseur de semences');
		$this->assertEquals(1, count($groups['missing']), 'la commande sans fournisseur ne paraît pas une fois dans « Fournisseur à choisir »');
		$this->assertEquals(11, $groups['missing'][0]['line']['variety']['id'], 'la commande à choisir n\'est pas celle de la variété sans fournisseur');
		$this->assertEquals(1, count($groups['nothing']), 'la variété dont le stock couvre le besoin ne paraît pas dans « Rien à acheter »');
		$this->assertEquals(NULL, $groups['nothing'][0]['purchase'], 'une ligne de « Rien à acheter » porte une commande');

	}

	public function testGroupReadsOldWeekLink(): void {

		$initial = $_GET;

		try {

			$_GET = ['group' => 'supplier'];
			$this->assertEquals('supplier', CultivationLib::getSeedlingGroup(), 'le regroupement par fournisseur ne se lit pas');

			$_GET = ['groupWeek' => '1'];
			$this->assertEquals('week', CultivationLib::getSeedlingGroup(), 'un lien d\'avant, groupWeek=1, ne se lit plus par semaine');

			$_GET = ['group' => 'other'];
			$this->assertEquals(NULL, CultivationLib::getSeedlingGroup(), 'un regroupement inconnu ne revient pas à l\'espèce');

			$_GET = ['plant' => ''];
			$this->assertEquals(NULL, CultivationLib::getSeedlingText('plant'), 'une recherche vide filtre encore');

			$_GET = ['supplier' => '-1'];
			$this->assertEquals(TRUE, CultivationLib::isSeedlingWithoutSupplier(), '« Sans fournisseur » (supplier=-1) ne se lit pas');

			$_GET = ['supplier' => '12'];
			$this->assertEquals(FALSE, CultivationLib::isSeedlingWithoutSupplier(), 'un fournisseur se lit comme « Sans fournisseur »');

		} finally {
			$_GET = $initial;
		}

	}

	// Les variétés que le filtre « Sans fournisseur » retient, chacune une fois, toutes semaines réunies
	private function countWithoutSupplier(array $items, bool $byWeek): int {

		$keys = [];

		foreach($byWeek ? CultivationLib::filterSeedlingWithoutSupplier($items, TRUE) : [CultivationLib::filterSeedlingWithoutSupplier($items, FALSE)] as $itemsWeek) {
			foreach($itemsWeek as ['plant' => $ePlant, 'seeds' => $seeds]) {
				foreach($seeds as $line) {
					$keys[$ePlant['id'].'-'.($line['variety']->empty() ? '' : $line['variety']['id'])] = TRUE;
				}
			}
		}

		return count($keys);

	}

	private function variety(int $id, ?int $stock, \work\Supplier $eSupplierSeed = new \work\Supplier(), \work\Supplier $eSupplierPlant = new \work\Supplier()): \plant\Variety {

		return new \plant\Variety([
			'id' => $id,
			'name' => 'Variété '.$id,
			'stock' => $stock,
			'supplierSeed' => $eSupplierSeed,
			'supplierPlant' => $eSupplierPlant,
		]);

	}

	private function line(int $seeds, int $youngPlantsBought, \plant\Variety $eVariety): array {

		$line = [
			'variety' => $eVariety,
			'seeds' => $seeds,
			'youngPlantsBought' => $youngPlantsBought,
		];

		$line['purchases'] = CultivationLib::getSeedlingPurchases($line);

		return $line;

	}

	private function plant(int $id, string $name, array $seeds): array {

		return [
			'plant' => new \plant\Plant(['id' => $id, 'name' => $name]),
			'seeds' => $seeds,
		];

	}

}
?>
