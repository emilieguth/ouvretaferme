<?php
namespace structure;

class ProductionUi {

	public function __construct() {

		\Asset::css('structure', 'production.css');
		\Asset::js('structure', 'production.js');

	}

	public static function getCategories(): array {

		static $categories = [
			'cultures' => [
				'label' => s("Culture"),
				'productions' => Production::CROP
			],
			'elevage' => [
				'label' => s("Élevage"),
				'productions' => Production::ANIMAL
			],
			'artisanat' => [
				'label' => s("Artisanat"),
				'productions' => Production::CRAFT
			]
		];

		return $categories;

	}

	public static function getCategory(string $category): array {
		return self::getCategories()[$category] ?? throw new \UnsupportedException('Unknown '.$category);
	}

	public function getDetails(Production $eProduction, Structure $eStructure): string {

		$acceptGreenhouse = $eProduction->acceptOption('areaGreenhouse');

		$list = [];

		if(
			$eProduction['startedAt'] !== NULL and
			$eProduction['startedAt'] !== $eStructure['startedAt']
		) {
			$list[] = '<span>'.s("Depuis {value}", $eProduction['startedAt']).'</span>';
		}

		if($eProduction['organic'] !== $eStructure['organic']) {

			$content = '<span>';
				$content .= match($eProduction['organic']) {

					Production::YES => s("Agriculture biologique"),
					Production::CONVERSION => s("En conversion vers l'agriculture biologique"),
					Production::NO => s("Pas en agriculture biologique")

				};
			$content .= '</span>';

			$list[] = $content;

		}

		if($acceptGreenhouse) {

			if($eProduction['area'] !== NULL) {
				$list[] = '<span>'.s("Surface en plein champ <b>{value} ha</b>", \util\TextUi::number($eProduction['area'], NULL)).'</span>';
			}

			if($eProduction['areaGreenhouse'] !== NULL) {
				$list[] = '<span>'.s("Surface sous tunnel <b>{value} m²</b>", \util\TextUi::number($eProduction['areaGreenhouse'], NULL)).'</span>';
			}

		} else {

			if($eProduction['area'] !== NULL) {
				$list[] = '<span>'.s("Surface <b>{value} ha</b>", \util\TextUi::number($eProduction['area'], NULL)).'</span>';
			}

		}

		return implode(' &middot; ', $list);

	}

	public static function getList(): array {

		static $productions = [

			'maraichage' => s("Maraichage diversifié"),
			'legume' => s("Légume de plein champ"),
			'arboriculture' => s("Arboriculture"),
			'grande-culture' => s("Grande culture"),
			'vigne' => s("Vigne"),
			'petit-fruit' => s("Petit fruit"),
			'horticulture' => s("Horticulture"),
			'fleur' => s("Fleur"),
			'semence' => s("Semence"),
			'ppam' => s("Plante aromatique et médicinale"),
			'champignon' => s("Champignon"),

			'bovin' => s("Bovin"),
			'caprin' => s("Caprin"),
			'equin' => s("Équin"),
			'ovin' => s("Ovin"),
			'porcin' => s("Porcin"),
			'volaille' => s("Volaille"),
			'apiculture' => s("Apiculture"),

			'boulangerie' => s("Boulangerie"),
			'brasserie' => s("Brasserie"),
			'conserverie' => s("Conserverie"),
			'cosmetique' => s("Cosmétique"),
			'restauration' => s("Restauration"),
			'transformation' => s("Transformation"),

			'other' => s("Autre production"),

		];

		return $productions;

	}

	public static function get(string $fqn): string {
		return self::getList()[$fqn] ?? throw new \UnsupportedException('Unknown '.$fqn);
	}

	/**
	 * Les ateliers en tuiles, et sous la grille les champs de la tuile choisie. Les champs de toutes
	 * les tuiles restent dans le formulaire, seule la choisie se montre : le POST garde la forme que
	 * lit `ProductionLib::buildFromInput()`. Un atelier s'indexe par son métier, qui ne se prend
	 * qu'une fois : un index de rang se rejouerait après un retrait au milieu de la liste.
	 */
	public function choose(\util\FormUi $form, Structure $eStructure, \Collection $cProduction): string {

		$eProductionNew = new Production([
			'fqn' => '__fqn__',
			'startedAt' => $eStructure['startedAt'],
			'organic' => $eStructure['organic']
		]);

		$h = $this->getOptionsStyle();

		$tiles = '';
		$details = '';
		$first = TRUE;

		foreach($cProduction as $eProduction) {

			$tiles .= $this->getTile($eProduction, $first, $this->getDetails($eProduction, $eStructure));
			$details .= $this->getDetail($form, $eProduction, $first);

			$first = FALSE;

		}

		// Sans atelier, il n'y a que l'ajout à faire : il s'ouvre d'office.
		$tile = '<span class="util-icon util-icon-round util-icon-muted">'.\Asset::icon('plus-lg').'</span>';
		$tile .= s("Ajouter un atelier");

		$tiles .= \main\DesignUi::getTileLink('a', $tile, 'production-tile', ['data-action' => 'production-open'], selected: $first, add: TRUE);

		$details .= '<div class="production-detail production-detail-add mt-2'.($first ? ' selected' : '').'">';
			$details .= self::getDomains($form, $cProduction->getColumn('fqn'));
		$details .= '</div>';

		$content = '<div class="production-tiles-wrapper">';
			$content .= '<div data-wrapper="general"></div>';
			$content .= \main\DesignUi::getTiles($tiles, ['links'], 'production-tiles');
			$content .= $details;
			$content .= '<template class="production-spare">';
				$content .= $this->getTile($eProductionNew, FALSE, '');
				$content .= $this->getDetail($form, $eProductionNew, FALSE);
			$content .= '</template>';
		$content .= '</div>';

		$h .= $form->group(content: $content);

		return $h;

	}

	/**
	 * Les champs d'un atelier dépendent de son métier, que le CSS lit sur le champ caché `fqn[…]` :
	 * un atelier ajouté dans la page reçoit ainsi les mêmes champs qu'un atelier enregistré, sans
	 * aller-retour. Une tuile dont les champs portent une erreur se marque, et ses champs s'ouvrent
	 * même quand une autre tuile est choisie.
	 */
	protected function getOptionsStyle(): string {

		$h = '<style>';

			foreach(Production::getAll() as $fqn) {

				$h .= 'form.system-update-form .production-detail:has(input[name^="fqn"][value="'.$fqn.'"]) [data-for~="'.$fqn.'"] { display: initial; }'."\n";
				$h .= 'form.system-update-form:has(.production-detail input[name^="fqn"][value="'.$fqn.'"]) [data-for-global~="'.$fqn.'"] { display: initial; }'."\n";
				$h .= '.production-tiles-wrapper:has(.production-detail[data-fqn="'.$fqn.'"] .form-error-wrapper) .production-tile[data-fqn="'.$fqn.'"] { box-shadow: inset 0 0 0 2px var(--danger); }'."\n";

			}

		$h .= '</style>';

		return $h;

	}

	protected function getTile(Production $eProduction, bool $selected, string $summary): string {

		$fqn = $eProduction['fqn'];

		$h = '<span class="util-icon util-icon-round util-icon-production">'.self::getImage($fqn).'</span>';
		$h .= $this->getName($eProduction);
		$h .= '<span>'.$summary.'</span>';

		return \main\DesignUi::getTileLink('a', $h, 'production-tile', [
			'data-action' => 'production-select',
			'data-fqn' => $fqn,
			'data-wrapper' => 'fqn['.$fqn.']'
		], selected: $selected);

	}

	protected function getDetail(\util\FormUi $form, Production $eProduction, bool $selected): string {

		$fqn = $eProduction['fqn'];

		$h = '<div class="production-detail util-block mt-2'.($selected ? ' selected' : '').'" data-fqn="'.$fqn.'">';

			$h .= $form->hidden('fqn['.$fqn.']', $fqn);

			$h .= \main\DesignUi::getTitle(NULL, '<h4 class="production-detail-name">'.$this->getName($eProduction).'</h4>', '<a class="btn btn-outline-primary" data-action="production-remove">'.\Asset::icon('trash').' '.s("Retirer").'</a>');

			$h .= '<div class="util-fields util-fields-fill">';
				$h .= $this->getAreaOption($form, $eProduction, $fqn);
				$h .= $this->getAreaGreenhouseOption($form, $eProduction, $fqn);
				$h .= $this->getMechanisationOption($form, $eProduction, $fqn);
				$h .= $this->getStartedAtOption($form, $eProduction, $fqn);
				$h .= $this->getOrganicOption($form, $eProduction, $fqn);
				$h .= $this->getDescriptionOption($form, $eProduction, $fqn);
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/** Le nom d'un atelier, que la page pose elle-même sur un atelier ajouté dans le gabarit. */
	protected function getName(Production $eProduction): string {
		return ($eProduction['fqn'] === '__fqn__') ? '' : encode(self::get($eProduction['fqn']));
	}

	public static function getImage(string $fqn, array $attributes = []): string {
		return ($fqn === '__fqn__') ? '<img/>' : \Asset::image('structure', 'logo/'.$fqn.'.svg', $attributes);
	}

	/**
	 * Les ateliers rangés par domaine, chaque domaine un deck dépliable, le premier ouvert. Les cases ne
	 * postent rien : elles ajoutent un atelier à la page. Un atelier déjà pris a sa tuile au-dessus, et
	 * sa case reste dans la page, masquée, pour revenir quand sa tuile se retire.
	 *
	 * @param string[] $taken Les métiers déjà pris
	 */
	public static function getDomains(\util\FormUi $form, array $taken): string {

		return self::getDecks(
			fn(array $productions) => self::getChoices($form, $productions, $taken),
			Production::CROP,
			fn(array $productions) => '',
			$taken
		);

	}

	/**
	 * Le choix des ateliers de l'inscription : les mêmes domaines, dont chaque case poste son atelier
	 * sous la forme `fqn[<métier>]` que lit `ProductionLib::buildFromInput()`, sans ses champs. Une
	 * case décochée ne poste rien. Replié, un domaine garde en vue ses ateliers cochés.
	 *
	 * @param string[] $productionsOpen Les métiers du domaine ouvert
	 * @param string[] $properties Les champs d'un atelier, qu'un atelier déjà pris poste tels quels
	 */
	public function chooseDomains(\util\FormUi $form, Structure $eStructure, \Collection $cProduction, array $productionsOpen, array $properties): string {

		$chosen = [];

		foreach($cProduction as $eProduction) {
			$chosen[$eProduction['fqn']] = $eProduction;
		}

		$choices = function(array $productions) use($form, $eStructure, $chosen, $properties) {

			$values = [];

			foreach(self::getLabels($productions) as $fqn => $label) {
				$values[$fqn] = [
					'label' => encode($label),
					'image' => self::getImage($fqn),
					'content' => array_key_exists($fqn, $chosen) ?
						implode('', array_map(fn(string $property) => $form->hidden($property.'['.$fqn.']', $chosen[$fqn][$property]), $properties)) :
						$form->hidden('organic['.$fqn.']', $eStructure['organic'])
				];
			}

			return $form->choices('fqn', $values, array_keys($chosen), ['multiple' => TRUE, 'class' => 'util-choices-fill']);

		};

		$summary = function(array $productions) use($chosen) {

			$h = '<div class="util-deck-summary util-vignettes">';

				foreach(self::getLabels($productions) as $fqn => $label) {

					if(array_key_exists($fqn, $chosen)) {
						$h .= \main\DesignUi::getVignette('span', self::getImage($fqn, ['class' => 'util-logo-md']), '<span>'.encode($label).'</span>');
					}

				}

			$h .= '</div>';

			return $h;

		};

		$h = '<div class="production-domains">';
			$h .= '<div data-wrapper="general"></div>';
			$h .= self::getDecks($choices, $productionsOpen, $summary);
		$h .= '</div>';

		return $h;

	}

	/**
	 * « Autre production » n'appartient à aucun domaine : elle prend un dépliable à elle, sous les autres.
	 *
	 * @param string[] $productionsOpen Les métiers du domaine ouvert
	 * @param string[] $taken Les métiers déjà pris, dont le choix se masque : un domaine qui n'a plus rien à offrir ne s'affiche pas
	 */
	protected static function getDecks(\Closure $choices, array $productionsOpen, \Closure $summary, array $taken = []): string {

		$h = '<div class="util-cards util-cards-1 util-cards-start">';

			$categories = array_values(self::getCategories());
			$categories[] = ['label' => s("Autre"), 'productions' => Production::OTHER];

			foreach($categories as ['label' => $label, 'productions' => $productions]) {

				if(array_diff($productions, $taken) === []) {
					continue;
				}

				$h .= '<div class="util-deck'.(($productions === $productionsOpen) ? ' util-deck-open' : '').'">';

					$h .= \main\DesignUi::getDeckHeadVisual('', $label, more: $summary($productions), toggle: \main\DesignUi::getDeckToggle());

					$h .= '<div class="util-deck-fold">';
						$h .= '<div class="util-deck-content">'.$choices($productions).'</div>';
					$h .= '</div>';

				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	protected static function getChoices(\util\FormUi $form, array $productions, array $taken): string {

		$h = '<div class="util-choices util-choices-fill">';

			foreach(self::getLabels($productions) as $fqn => $label) {

				$isTaken = in_array($fqn, $taken, TRUE);

				$h .= '<label class="util-choice'.($isTaken ? ' hide' : '').'">';
					$h .= $form->inputCheckbox(NULL, $fqn, ['data-action' => 'production-add']);
					$h .= self::getImage($fqn);
					$h .= '<span>'.encode($label).'</span>';
				$h .= '</label>';

			}

		$h .= '</div>';

		return $h;

	}

	/** Les noms des ateliers, dans l'ordre alphabétique. */
	protected static function getLabels(array $productions): array {

		$labels = [];

		foreach($productions as $fqn) {
			$labels[$fqn] = self::get($fqn);
		}

		\L::getCollator()->asort($labels);

		return $labels;

	}

	protected function getAreaOption(\util\FormUi $form, Production $eProduction, string $fqn): string {

		return $form->dynamicGroup($eProduction, 'area['.$fqn.']', function($d) {

			$d->label = '<span data-for="'.implode(' ', array_diff(Production::getOptions('area'), Production::getOptions('areaGreenhouse'))).'">'.s("Surface cultivée").'</span>';
			$d->label .= '<span data-for="'.implode(' ', Production::getOptions('areaGreenhouse')).'">'.s("Surface en plein champ").'</span>';

			$d->group = ['data-for' => implode(' ', Production::getOptions('area'))];

		}, nested: TRUE);

	}

	protected function getAreaGreenhouseOption(\util\FormUi $form, Production $eProduction, string $fqn): string {

		return $form->dynamicGroup($eProduction, 'areaGreenhouse['.$fqn.']', function($d) {
			$d->group = ['data-for' => implode(' ', Production::getOptions('areaGreenhouse'))];
		}, nested: TRUE);

	}

	protected function getMechanisationOption(\util\FormUi $form, Production $eProduction, string $fqn): string {

		return $form->dynamicGroup($eProduction, 'mechanisation['.$fqn.']', function($d) {
			$d->group = ['data-for' => implode(' ', Production::getOptions('mechanisation'))];
		}, nested: TRUE);

	}

	protected function getStartedAtOption(\util\FormUi $form, Production $eProduction, string $fqn): string {
		return $form->dynamicGroup($eProduction, 'startedAt['.$fqn.']', nested: TRUE);
	}

	protected function getOrganicOption(\util\FormUi $form, Production $eProduction, string $fqn): string {
		return $form->dynamicGroup($eProduction, 'organic['.$fqn.']', nested: TRUE);
	}

	protected function getDescriptionOption(\util\FormUi $form, Production $eProduction, string $fqn): string {

		return $form->dynamicGroup($eProduction, 'description['.$fqn.']', function($d) {
			$d->group = ['class' => 'util-fields-wide'];
		}, nested: TRUE);

	}

	public function update(Production $eProduction): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/structure/production:doUpdate');

			$h .= $form->hidden('id', $eProduction['id']);

			$h .= $form->group(
				content: $form->submit(s("Enregistrer"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-production-update',
			title: s("Modifier les productions"),
			body: $h
		);

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Production::model()->describer($property, [
			'place' => s("Lieu de production"),
			'startedAt' => s("Année de démarrage"),
			'description' => s("Description"),
			'area' => s("Surface en plein champ"),
			'areaGreenhouse' => s("Surface sous tunnel"),
			'organic' => s("Agriculture biologique"),
			'mechanisation' => s("Mécanisation"),
		]);

		switch($property) {

			case 'fqn' :

				$d->field = 'select';
				$d->attributes = ['group' => TRUE];

				$d->values = function() {

					$values = [];

					foreach(self::getCategories() as ['label' => $label, 'productions' => $productions]) {

						$productionsValues = [];

						foreach($productions as $production) {
							$productionsValues[$production] = self::get($production);
						}

						\L::getCollator()->asort($productionsValues);

						$values[] = [
							'label' => $label,
							'values' => $productionsValues
						];

					}

					$otherValues = [];

					foreach(Production::OTHER as $production) {
						$otherValues[$production] = self::get($production);
					}

					$values[] = [
						'label' => '* * *',
						'values' => $otherValues
					];

					return $values;

				};

				break;

			case 'place' :
				$d->autocompleteBody = function(\util\FormUi $form, Structure $e) {
					return [
						'structure' => $e['id']
					];
				};
				new \main\PlaceUi()->query($d);
				break;

			case 'placeLngLat' :
				$d->field = NULL;
				break;

			case 'area' :
				$d->unit = s("ha");
				break;

			case 'areaGreenhouse' :
				$d->unit = s("m²");
				break;

			case 'description' :
				$d->placeholder = s("Description de la production");
				break;

			case 'organic' :
				$d->field = 'select';
				$d->values = StructureUi::getOrganic();
				$d->required = TRUE;
				break;

			case 'mechanisation' :
				$d->field = 'select';
				$d->values = [
					Production::MANUAL => 'Travail manuel',
					Production::WALKING_TRACTOR => 'Motoculteur',
					Production::TRACTOR => 'Tracteur'
				];
				break;

		}

		return $d;

	}

}
