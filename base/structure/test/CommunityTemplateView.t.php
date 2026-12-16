<?php
namespace structure;

/**
 * Une vue typée `StructureTemplate` ne s'ouvre jamais sur un groupe, dont le gabarit hérite de celui
 * d'une ferme (`CommunityTemplate`). Une `ViewAction` simple instancie le type que la vue
 * déclare (`View::getTemplate()`) : la garde de `StructureTemplate::build()` doit lever sur un groupe,
 * et ne laisser passer que le gabarit du groupe, que seul `CommunityAction` donne.
 *
 * Les vues éprouvées sont les cinq des fichiers qui mêlent les deux types de gabarit. Chacune est rendue
 * par le gabarit que la vue en tire, sans jouer la page : les validations en amont (`acceptImportExport()`,
 * `acceptUpdateVat()`) n'y entrent pas, et le test vaut pour une page qu'aucune d'elles ne fermerait.
 *
 * Lancement : dev/test package=structure file=CommunityTemplateView
 */
class CommunityTemplateViewTest extends \Test {

	/** Le fichier de vue, puis le nom de chaque vue typée `StructureTemplate` qu'il déclare à côté de vues de groupe. */
	const VIEWS = [
		'structure/configuration' => ['updateVat'],
		'structure/structure' => ['export', 'import'],
		'selling/csv' => ['importPrices', 'importPriceFile'],
	];

	public function testGuard(): void {

		$eStructure = Structure::model()
			->select(Structure::getSelection())
			->whereId(FixtureLib::G3)
			->get();

		if($this->assertDecorPresent(($eStructure->notEmpty() and $eStructure['type'] === Structure::COMMUNITY), 'le réseau G3 du décor') === FALSE) {
			return;
		}

		foreach(self::VIEWS as $file => $names) {

			require_once \Package::getFileFromUri($file, 'view');

			foreach($names as $name) {

				$view = \View::get($name, new \ViewAction());
				$template = new \ReflectionMethod(\View::class, 'getTemplate')->invoke($view);

				$this->assertTrue(($template instanceof \StructureTemplate and ($template instanceof \CommunityTemplate) === FALSE), $name.' se rend sous le gabarit d\'une ferme');

				$data = new \stdClass();
				$data->eStructure = $eStructure;

				$template->setData($data);

				try {
					$template->build(fn() => '');
					$this->assertTrue(FALSE, $name.' aurait dû refuser un groupe');
				} catch(\NotExpectedAction $e) {
					// Le message d'une `NotAction` ne vit que dans sa trace de débogage (`NotAction::__construct()`).
					$wrong = new \ReflectionProperty(\NotAction::class, 'wrong')->getValue($e);
					$this->assertTrue(str_contains($wrong, 'Unexpected community'), $name.' refuse le groupe par la garde du gabarit');
				}

			}

		}

	}

	/**
	 * La tête d'un écran de structure garde ses gestes, celle d'un groupe les range en barre, comme en
	 * production : le groupe hérite du gabarit d'une ferme, et seule sa redéfinition de
	 * `hasMastheadGestures()` l'en distingue. Le test lit la tête que le gabarit rend
	 * (`getMastheadElement()`) et non la seule valeur du crochet : c'est ce passage du crochet à la tête
	 * qu'un oubli casserait, et la boîte où vont les gestes n'est pas un libellé d'écran mais le
	 * contrat lui-même.
	 */
	public function testMastheadGestures(): void {

		$header = \main\DesignUi::getPageHeader(
			'Titre',
			tools: '<a class="btn">Outil</a>',
			create: '<a class="btn">Créer</a>',
			settings: '<a class="btn">Réglages</a>'
		);

		$cases = [
			[new \CommunityTemplate(), 1, 'la tête d\'écran d\'un groupe ne range plus ses outils et sa roue en barre'],
			[new \StructureTemplate(), 0, 'la tête d\'écran d\'une ferme sort ses gestes de la tête'],
		];

		foreach($cases as [$template, $bars, $message]) {

			$element = new \ReflectionMethod($template, 'getMastheadElement')->invoke($template, $header, '', '');
			$masthead = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><html><body>'.$element.'</body></html>', LIBXML_NOERROR)->body->firstElementChild;

			$this->assertEquals($bars, $masthead->querySelectorAll('.util-masthead-actions > .util-masthead-bar')->length, $message);
			$this->assertEquals(1 - $bars, $masthead->querySelectorAll('.util-page-header > .util-page-header-aside')->length, $message);

		}

	}

	/**
	 * Sur un groupe, un réseau ou une AMAP, les onglets de la tête ne mènent que d'une page à l'autre : le
	 * filtre de la page ouverte (`mainFilter`) sort de la tête et ouvre le corps (`getMainFilter()`), quand
	 * la tête d'une ferme le garde à droite de ses onglets. Le test lit la tête que chaque gabarit rend et
	 * le bloc qu'il pose en tête du corps : un gabarit de collectif qui rendrait de nouveau le filtre dans
	 * sa tête, ou le perdrait, casse ici. La bande d'un réseau ou d'une AMAP ne peut d'ailleurs pas en
	 * recevoir (`DesignUi::getPageMasthead()` sans argument `filter`).
	 */
	public function testCollectiveFilterLeavesMasthead(): void {

		$header = \main\DesignUi::getPageHeader('Titre');
		$filter = '<div class="util-filter"><div class="util-filter-options"><a class="util-filter-option is-selected">Tous</a></div></div>';

		$parameters = array_map(fn(\ReflectionParameter $parameter) => $parameter->getName(), new \ReflectionMethod(\main\DesignUi::class, 'getPageMasthead')->getParameters());
		$this->assertFalse(in_array('filter', $parameters, TRUE), 'la bande d\'un réseau ou d\'une AMAP reçoit de nouveau un filtre');

		$cases = [
			[new \CommunityTemplate(), 'getMastheadElement', [$header, '', ''], TRUE, 'un groupe'],
			[new \NetworkTemplate(), 'getMastheadBand', [$header, '', ''], TRUE, 'un réseau'],
			[new \AmapTemplate(), 'getMastheadBand', [$header, '', ''], TRUE, 'une AMAP'],
			[new \StructureTemplate(), 'getMastheadElement', [$header, '', ''], FALSE, 'une ferme'],
		];

		foreach($cases as [$template, $method, $arguments, $collective, $name]) {

			$template->mainTabs = '<a class="tab-item selected">Liste</a>';
			$template->mainFilter = $filter;

			$element = new \ReflectionMethod($template, $method)->invokeArgs($template, $arguments);
			$masthead = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><html><body>'.$element.'</body></html>', LIBXML_NOERROR)->body->firstElementChild;

			$body = new \ReflectionMethod($template, 'getMainFilter')->invoke($template);
			$bodyFilter = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><html><body>'.$body.'</body></html>', LIBXML_NOERROR)->body;

			if($collective) {
				$this->assertEquals(0, $masthead->querySelectorAll('.util-filter')->length, 'la tête d\'écran d\''.$name.' porte le filtre de la page');
				$this->assertEquals(1, $bodyFilter->querySelectorAll('.util-page-filter > .util-filter')->length, 'le filtre d\'écran d\''.$name.' ne se pose pas en tête du corps');
			} else {
				$this->assertEquals(1, $masthead->querySelectorAll('.util-masthead-foot > .util-filter')->length, 'la tête d\'écran d\''.$name.' perd son filtre');
				$this->assertEquals('', $body, 'le filtre d\'écran d\''.$name.' se pose aussi dans le corps');
			}

			// Un écran sans filtre ne laisse ni marge ni cadre en tête de son corps.
			$template->mainFilter = '';
			$this->assertEquals('', new \ReflectionMethod($template, 'getMainFilter')->invoke($template), 'un filtre vide laisse un bloc en tête du corps d\''.$name);

		}

	}

}
?>
