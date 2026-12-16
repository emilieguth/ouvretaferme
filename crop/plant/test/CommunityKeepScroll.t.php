<?php
namespace plant;

/**
 * Un filtre de la bibliothèque change l'adresse, pas l'endroit de la page. La moitié du contrat se tient ici :
 * le lien demande de garder le défilement, et le gabarit ne le remet à zéro que si personne ne l'a demandé.
 * L'autre moitié, `Ajax.Navigation.keepScroll()`, est du JS et se juge au clic dans Chrome.
 */
class CommunityKeepScrollTest extends \Test {

	public function testFilterOptionAsksToKeepScroll(): void {

		$method = new \ReflectionMethod(CommunityUi::class, 'getFilterOption');

		foreach([TRUE, FALSE] as $selected) {
			$link = $method->invoke(new CommunityUi(), '1,20 m', '/ferme/1/bibliotheque', $selected);
			$this->assertTrue(str_contains($link, 'data-ajax-keep-scroll'), 'le lien de la largeur de planche garde le défilement');
		}

	}

	/**
	 * Les filtres de l'arrivée : un jeton par critère, dont chaque valeur mène à l'adresse que `urlCropPlan()`
	 * bâtit pour elle et garde le défilement.
	 */
	public function testFilterOptionsKeepScrollAndAddresses(): void {

		$eStructure = new \structure\Structure(['id' => 77]);
		$filters = $this->getFilters([]);

		$html = new CommunityUi()->getFilters($eStructure, $filters, withActionAll: TRUE);

		$links = $this->getLinks($html);

		$this->assertEquals(16, count($links), 'cinq altitudes, cinq climats, trois modes et trois implantations');

		foreach($links as [$url, $keepScroll]) {
			$this->assertTrue($keepScroll, 'le lien de filtre garde le défilement : '.$url);
		}

		$urls = array_column($links, 0);

		foreach([
			['altitude' => '400-700'],
			['altitude' => NULL],
			['climate' => PlantSetting::COMMUNITY_CLIMATE_ALL],
			['climate' => \aggregate\Calendar::MEDITERRANEAN],
			['mode' => \series\Series::GREENHOUSE],
			['mode' => NULL],
			['action' => \series\Cultivation::SOWING],
			['action' => NULL],
		] as $changes) {
			$this->assertTrue(in_array(CommunityUi::urlCropPlan($eStructure, $filters, $changes), $urls, TRUE), 'une option mène à '.json_encode($changes));
		}

	}

	/**
	 * Sur une espèce, l'implantation n'a que ses deux valeurs : aucun lien ne mène à la page qui les mêlerait.
	 */
	public function testFilterOptionsOfAPlantHaveNoActionAll(): void {

		$eStructure = new \structure\Structure(['id' => 77]);

		$filters = $this->getFilters([
			'altitude' => '700-1000',
			'climate' => \aggregate\Calendar::MOUNTAIN,
			'climateRequested' => \aggregate\Calendar::MOUNTAIN,
			'mode' => \series\Series::OPEN_FIELD,
			'action' => \series\Cultivation::PLANTING,
			// Choisie par la personne : les liens des autres filtres la portent, et aucun ne mène à l'adresse sans implantation.
			'actionRequested' => \series\Cultivation::PLANTING,
		]);

		$urls = array_column($this->getLinks(new CommunityUi()->getFilters($eStructure, $filters)), 0);

		$this->assertEquals(5 + 5 + 3 + 2, count($urls), 'cinq altitudes, cinq climats, trois modes et deux implantations');
		$this->assertFalse(in_array(CommunityUi::urlCropPlan($eStructure, $filters, ['action' => NULL]), $urls, TRUE), 'aucune valeur « toutes » pour l\'implantation');
		$this->assertTrue(in_array(CommunityUi::urlCropPlan($eStructure, $filters, ['action' => \series\Cultivation::SOWING]), $urls, TRUE), 'le semis direct se choisit');

	}

	/**
	 * Les liens du rendu : [adresse, garde le défilement].
	 */
	private function getLinks(string $html): array {

		$document = new \DOMDocument();
		@$document->loadHTML('<?xml encoding="utf-8"?><div>'.$html.'</div>');

		$links = [];

		foreach($document->getElementsByTagName('a') as $node) {
			if($node->hasAttribute('href')) {
				$links[] = [$node->getAttribute('href'), $node->hasAttribute('data-ajax-keep-scroll')];
			}
		}

		return $links;

	}

	private function getFilters(array $values): array {

		return $values + [
			'altitude' => NULL,
			'climate' => NULL,
			'climateRequested' => NULL,
			'mode' => NULL,
			'action' => NULL,
			'actionRequested' => NULL,
			'harvest' => 1,
		];

	}

	public function testRootResetsScrollUnlessAsked(): void {

		unset($_SERVER['HTTP_X_REQUESTED_HISTORY']);
		$this->assertTrue($this->hasResetScroll(), 'sans en-tête, une navigation repart du haut de la page, partout sur le site');

		$_SERVER['HTTP_X_REQUESTED_HISTORY'] = '1';

		try {
			$this->assertFalse($this->hasResetScroll(), 'avec l\'en-tête, le gabarit ne touche pas au défilement');
		} finally {
			unset($_SERVER['HTTP_X_REQUESTED_HISTORY']);
		}

	}

	private function hasResetScroll(): bool {

		$template = new \AjaxTemplate();

		new \ReflectionMethod(\RootTemplate::class, 'buildAjaxScroll')->invoke(new \RootTemplate(), $template);

		return str_contains(json_encode($template->formatInstructions()), 'resetScroll');

	}

}
