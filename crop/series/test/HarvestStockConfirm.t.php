<?php
namespace series;

/**
 * Le texte de l'étoile « Ajouter automatiquement les quantités récoltées de … à ce stock » (`TaskUi::getStockInput()`)
 * nomme l'unité où les stocks proposés sont choisis (`\product\StockLib::getCompatibleProducts()`) : celle de la récolte,
 * et, tant que rien n'est récolté, l'unité principale de la culture. Aucun test ne touche la base.
 *
 * Lancement : dev/test package=series file=HarvestStockConfirm
 */
class HarvestStockConfirmTest extends \Test {

	public function testUnitOfTheHarvest(): void {

		$this->assertTrue(str_contains($this->getConfirmText(Task::UNIT, Cultivation::KG), 'Radis (pièce)'), 'une récolte en pièces');
		$this->assertTrue(str_contains($this->getConfirmText(Task::BUNCH, Cultivation::KG), 'Radis (botte)'), 'une récolte en bottes sur une culture au kilo');

	}

	public function testUnitOfTheCultivationBeforeAnyHarvest(): void {

		$this->assertTrue(str_contains($this->getConfirmText(NULL, Cultivation::BUNCH), 'Radis (botte)'), 'une culture en bottes encore sans récolte');
		$this->assertTrue(str_contains($this->getConfirmText(NULL, Cultivation::KG), 'Radis (kg)'), 'une culture au kilo encore sans récolte');

	}

	private function getConfirmText(?string $harvestUnit, string $mainUnit): string {

		$eTask = new Task([
			'plant' => new \plant\Plant(['name' => 'Radis']),
			'variety' => new \plant\Variety(),
			'harvestUnit' => $harvestUnit,
			'cultivation' => new Cultivation(['mainUnit' => $mainUnit]),
		]);

		$cProductStock = new \Collection([
			new \product\Product([
				'id' => 1,
				'vignette' => NULL,
				'profile' => \product\Product::PLANT,
				'name' => 'Radis',
				'variety' => NULL,
				'unit' => new \product\Unit(['singular' => 'botte', 'short' => 'bte']),
			]),
		]);

		$html = new TaskUi()->getStockInput(new \util\FormUi(), $eTask, $cProductStock, new \product\Product());

		$this->assertTrue(preg_match('/data-confirm-text="([^"]*)"/', $html, $match) === 1, 'le texte de l\'étoile est absent');

		return html_entity_decode($match[1] ?? '', ENT_QUOTES | ENT_HTML5);

	}

}
