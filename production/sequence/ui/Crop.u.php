<?php
namespace sequence;

class CropUi {

	public function __construct() {
		\Asset::css('sequence', 'crop.css');
		\Asset::js('sequence', 'crop.js');
	}

	public static function start(Crop|\series\Cultivation $eCrop, \Collection $cAction = new \Collection(), bool $displayYear = FALSE, bool $displayPrefix = TRUE, ?string $fontSize = NULL, ?string $class = NULL): string {

		if($eCrop->empty()) {
			return '';
		}

		$eCrop->expects([
			'startWeek', 'startAction'
		]);

		if($eCrop['startWeek'] === NULL) {
			return '';
		}

		$week = ($eCrop['startWeek'] + 100) % 100;

		if($displayPrefix) {
			$text = s("s{value}", $week);
		} else {
			$text = $week;
		}

		if($displayYear) {

			$years = SequenceUi::getTextualYear();

			if($eCrop['startWeek'] < 0) {
				$text .= ' '.$years[-1];
			}

			if($eCrop['startWeek'] > 100) {
				$text .= ' '.$years[1];
			}

		}

		if($cAction->notEmpty()) {

			$css = match($eCrop['startAction']) {
				Crop::SOWING => 'background-color: '.$cAction[ACTION_SEMIS_DIRECT]['color'].'; color: white;',
				Crop::PLANTING => 'background-color: '.$cAction[ACTION_PLANTATION]['color'].'; color: white;'
			};

			$h = '<span class="'.($class ?? 'plant-start plant-start-background').'" style="'.$css.'; '.($fontSize ? 'font-size: '.$fontSize : '').'">';
				$h .= $text;
			$h .= '</span>';


		} else {

			$h = '<span class="'.($class ?? 'plant-start plant-start-border').'" style="'.($fontSize ? 'font-size: '.$fontSize : '').'">';
				$h .= $text;
			$h .= '</span>';

		}
		return $h;

	}

	public static function startText(Crop|\series\Cultivation $eCrop, bool $displayYear = FALSE): string {

		$eCrop->expects([
			'startWeek', 'startAction'
		]);

		if($eCrop['startWeek'] === NULL) {
			return '';
		}

		$week = ($eCrop['startWeek'] + 100) % 100;

		$text = match($eCrop['startAction']) {
			Crop::SOWING => s("Semis direct"),
			Crop::PLANTING => s("Plantation")
		};

		$text .= ' '.s("s{value}", $week);

		if($displayYear) {

			$years = SequenceUi::getTextualYear();

			if($eCrop['startWeek'] < 0) {
				$text .= ' '.$years[-1];
			}

			if($eCrop['startWeek'] > 100) {
				$text .= ' '.$years[1];
			}

		}

		return $text;

	}

	/**
	 * Les productions de la fiche d'un itinéraire, chacune avec sa frise à la place des mois de récolte, comme sur la
	 * fiche d'une série (`\series\CultivationUi::getList()`).
	 */
	public function displayBySequence(Sequence $eSequence, \Collection $cActionMain): string {

		\Asset::css('series', 'seriesWrite.css');
		\Asset::css('series', 'seriesPlan.css');

		$h = new \series\CultivationUi()->getMarksLabels();

		$frises = new SequenceUi()->getSheetFrises($eSequence);

		$cCrop = $eSequence['cCrop'];

		$h .= '<div class="crop-items">';

		foreach($cCrop as $eCrop) {

			$ePlant = $eCrop['plant'];

			$h .= '<div class="crop-item">';
				$h .= '<div class="crop-item-header">';
					$h .= '<div class="crop-item-title">';
						$h .= \plant\PlantUi::getVignette($ePlant, '3rem');
						$h .= '<h2>';
							$h .= \plant\PlantUi::link($ePlant);
							$h .= self::start($eCrop, $cActionMain, fontSize: '0.7em');
						$h .= '</h2>';

						if($eSequence->canWrite()) {

							$h .= '<div>';
								$items = '<a href="/sequence/sequence:update?structure='.$eCrop['structure']['id'].'&id='.$eSequence['id'].'&crop='.$eCrop['id'].'" class="dropdown-item">'.s("Modifier la production").'</a>';
								$items .= '<div class="dropdown-divider"></div>';
								$items .= '<a data-ajax="/sequence/crop:doDelete" post-structure="'.$eCrop['structure']['id'].'" post-id="'.$eCrop['id'].'" data-confirm="'.s("Souhaitez-vous réellement supprimer cette production de l'itinéraire technique ?").'" class="dropdown-item">'.s("Supprimer la production").'</a>';
								$h .= \main\DesignUi::getGear($items, encode($ePlant['name']));
							$h .= '</div>';

						}

					$h .= '</div>';
					$h .= $this->getVarieties($eCrop, $eCrop['cSlice']);
				$h .= '</div>';

				$h .= '<div class="crop-item-presentation">';

					$filled = 0;
					$presentation = $this->getPresentation($eSequence, $eCrop, $frises[$eCrop['id']], $filled);

					if($filled > 0) {
						$h .= $presentation;
					} else {
						$h .= '<div class="text-center">';
							$h .= '<a href="/sequence/sequence:update?structure='.$eCrop['structure']['id'].'&id='.$eSequence['id'].'&crop='.$eCrop['id'].'" class="btn btn-outline-primary">'.s("Configurer maintenant").'</a>';
						$h .= '</div>';
					}

				$h .= '</div>';
			$h .= '</div>';

		}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Avec la structure dont la bibliothèque décrit l'espèce, chaque variété qui y a sa fiche y mène. Les variétés
	 * en mélange et non renseignées n'ont pas de référence, donc pas de fiche.
	 */
	public function getVarieties(\Element $eCrop, \Collection $cSlice, \structure\Structure $eStructureLibrary = new \structure\Structure()): string {

		$h = '<div class="crop-item-varieties crop-item-varieties-'.$cSlice->count().'">';

			foreach($cSlice as $eSlice) {

				$name = encode($eSlice['variety']['name']);

				if($eStructureLibrary->notEmpty() and $eSlice['variety']['reference']->notEmpty()) {
					$name = '<a href="'.\plant\CommunityUi::urlVariety($eStructureLibrary, $eSlice['variety']['reference']['id'], []).'" class="color-text">'.$name.'</a>';
				}

				$h .= '<div>';
					$h .= '<span class="crop-item-varieties-label">'.$name.'</span>';
					$h .= '<span class="crop-item-varieties-part">'.$eSlice->formatPart($eCrop).'</span>';
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * `$frise` est la frise de la production (`SequenceUi::getSheetFrises()`), NULL sans intervention datée. Elle compte
	 * parmi ce qui est renseigné, comme les mois de récolte qu'elle remplace.
	 */
	public function getPresentation(\Element $eSequence, \Element $eCrop, ?string $frise, int &$filled): string {

		$eCrop->setQuickAttribute('structure', $eSequence['structure']['id']);

		$h = '<dl class="util-presentation util-presentation-max-content util-presentation-2">';
			$h .= $this->getPresentationYieldExpected($eSequence, $eCrop, $filled);
			$h .= $this->getPresentationDistance($eSequence, $eCrop, $filled);
			$h .= $this->getPresentationSeedling($eSequence, $eCrop, $filled);
			$h .= $this->getPresentationSeedlingSeeds($eSequence, $eCrop);
		$h .= '</dl>';

		// La frise suit la liste sans libellé, comme sur la fiche d'une série : un dd seul se rattacherait au dt d'avant
		if($frise !== NULL) {
			$filled++;
			$h .= '<div class="cultivation-frise-value">'.$frise.'</div>';
		}

		return $h;

	}

	public function getPresentationSeedling(\Element $eSequence, \Element $eCrop, ?int &$filled = 0): string {

		$filled += (int)($eCrop['seedling'] !== NULL);
		return '<dt>'.s("Implantation").'</dt><dd>'.($eCrop['seedling'] ? self::p('seedling')->values[$eCrop['seedling']] : '').'</dd>';

	}

	public function getPresentationSeedlingSeeds(\Element $eSequence, \Element $eCrop): string {

		if($eCrop['seedling'] === Crop::YOUNG_PLANT) {
			return '<dt>'.s("Semences").'</dt><dd>'.s("{value} / plant", $eCrop->quick('seedlingSeeds', $eCrop['seedlingSeeds'])).'</dd>';
		} else if($eCrop['seedling'] === Crop::SOWING and $eCrop['seedlingSeeds'] > 1) {
			return '<dt>'.s("Semences").'</dt><dd>'.s("{value} / trou", $eCrop->quick('seedlingSeeds', $eCrop['seedlingSeeds'])).'</dd>';
		} else {
			return '<dt></dt><dd></dd>';
		}


	}

	public function getPresentationYieldExpected(\Element $eSequence, \Element $eCrop, ?int &$filled = 0): string {

		$filled += (int)($eCrop['yieldExpected'] !== NULL);

		$h = '<dt>'.$this->p('yieldExpected').'</dt>';
		$h .= '<dd>';
			$h .= ($eCrop['yieldExpected'] ? $eCrop->quick('yieldExpected', s("{value} / m²", $eCrop->format('yieldExpected', ['short' => TRUE]))) : '');
		$h .= '</dd>';

		return $h;

	}

	public function getPresentationDistance(\Element $eSequence, \Element $eCrop, ?int &$filled = 0, string $urlDensity = ''): string {

		switch($eCrop['distance']) {

			case Crop::SPACING :
				return $this->getPresentationSpacing($eSequence, $eCrop, $filled, $urlDensity);

			case Crop::DENSITY :
				$filled += (int)($eCrop['density'] !== NULL);
				return '<dt>'.s("Densité").'</dt><dd>'.s("{value} / m²", \util\TextUi::number($eCrop['density'], NULL) ?? '?').'</dd>';

		}

	}

	public function getPresentationSpacing(\Element $eSequence, \Element $eCrop, ?int &$filled = 0, string $urlDensity = ''): string {

		$h = '';

		switch($eSequence['use']) {

			case Sequence::BED :

				$h .= '<dt>'.s("Densité").'</dt>';
				$h .= '<dd>';

					if($eCrop['plantSpacing'] !== NULL or $eCrop['rows'] !== NULL) {

						$filled++;

						$distance = p("{plantSpacing} cm x {rows} rang", "{plantSpacing} cm x {rows} rangs", $eCrop['rows'] ?? 0, ['plantSpacing' => \util\TextUi::number($eCrop['plantSpacing'], NULL) ?? '?', 'rows' => $eCrop['rows'] ?? '?']);

						if($eCrop['density'] !== NULL) {
							$distance .= ' ('.s("{value} / m²", DensityPlanUi::getDensity($eCrop['density'])).')';
						}

						$h .= $this->getPresentationPlans($distance, $urlDensity);

					}

				$h .= '</dd>';

				break;

			case Sequence::BLOCK :

				$h .= '<dt>'.s("Densité").'</dt>';
				$h .= '<dd>';

					if($eCrop['plantSpacing'] !== NULL or $eCrop['rowSpacing'] !== NULL) {

						$filled++;

						$distance = s("{plantSpacing} cm x {rowSpacing} cm", ['plantSpacing' => \util\TextUi::number($eCrop['plantSpacing'], NULL) ?? '?', 'rowSpacing' => \util\TextUi::number($eCrop['rowSpacing'], NULL) ?? '?']);

						if($eCrop['density'] !== NULL) {
							$distance .= ' ('.s("{value} / m²", \util\TextUi::number(round($eCrop['density'], 1), NULL)).')';
						}

						$h .= $this->getPresentationPlans($distance, $urlDensity);

					}

				$h .= '</dd>';

				break;

		}

		return $h;

	}

	/**
	 * Les plans de chaque format de planche s'ouvrent dans leur panneau (`\series\CultivationUi::density()`) : dans un
	 * menu, la piste de sa grille prenait la largeur du dessin et la liste le coupait.
	 */
	protected function getPresentationPlans(string $distance, string $urlDensity): string {

		if($urlDensity === '') {
			return $distance;
		}

		return '<a href="'.$urlDensity.'">'.$distance.'</a>';

	}

	public function getVarietyGroup(\util\FormUi $form, Crop|\series\Cultivation $eCrop, \Collection $cSlice, string $suffix = ''): string {

		return $form->group(
			$this->p('varieties')->label,
			new SliceUi()->choose($form, $suffix, $eCrop, $cSlice),
			['data-wrapper' => 'varieties'.$suffix.' varietyCreate'.$suffix, 'data-ref' => 'crop-field-variety'.$suffix]
		);

	}

	/**
	 * L'espacement des plantes, ou la densité qui le remplace, au choix de l'utilisateur. $after, une note
	 * FormUi::info(), se pose sous l'espacement comme sous la densité, l'une des deux étant toujours cachée. Sans
	 * `$density` (outil des densités), l'espacement seul, sous son libellé ; avec, une sous-rubrique de layout() pour
	 * chacun (getDistanceRubrics()).
	 */
	public function getDistanceField(\util\FormUi $form, Crop|\series\Cultivation $eCrop, string $use, string $suffix = '', bool $density = TRUE, string $after = ''): string {

		// Une section sans titre de layout() rend les rubriques sans carte : rubric() ne se rend que par layout()
		if($density) {
			return $form->layout($eCrop, [
				['fields' => $this->getDistanceRubrics($form, $eCrop, $use, $suffix, $after)],
			]);
		}

		$eCrop->expects(['distance']);

		return $form->group(
			s("Espacement des plantes"),
			'<div class="util-fields util-fields-fill">'.$this->getSpacingFields($form, $eCrop, $use, $suffix, FALSE).'</div>'.$after,
			['class' => 'form-group-row crop-write-spacing '.($eCrop['distance'] === Crop::SPACING ? '' : 'hide'), 'data-wrapper' => '', 'for' => FALSE]
		);

	}

	/**
	 * L'espacement et la densité en deux sous-rubriques de layout(), l'une cachée : le geste qui passe de l'une à l'autre
	 * est au bout du filet de leur titre (Crop.changeSpacing()). Le menu des densités, posé seulement sur un formulaire
	 * ouvert depuis un créneau de la bibliothèque, suit les mesures, et $after le suit, d'où le retrait que
	 * form-info-ancestor lui donne. Le formulaire d'une série donne à l'espacement son propre titre ($title), et pose
	 * ses graines ($seeds, un groupe déjà rendu) avec les mesures, celles de l'espacement ou de la densité qui se
	 * montrent. Crop.changeSpacing() les passe d'une rubrique à l'autre. Il y pose un champ par ligne, libellé à
	 * gauche, et le dessin de la planche à droite des rubriques (getImplantationZone()), sur leur hauteur et celle des
	 * rubriques déjà rendues qui les suivent ($next, la récolte d'une production).
	 */
	public function getDistanceRubrics(\util\FormUi $form, Crop|\series\Cultivation $eCrop, string $use, string $suffix = '', string $after = '', ?string $title = NULL, string $seeds = '', string $next = '', bool $stagger = TRUE): array {

		$eCrop->expects(['distance']);

		$densities = $eCrop['densities'] ?? [];
		$ancestor = ($after === '') ? '' : 'form-info-ancestor';
		$densityMenu = ($densities !== []) ? \util\FormUi::getFieldAction(\plant\CommunityUi::getDensityMenu($densities, $suffix), $ancestor) : '';

		if($seeds !== '') {
			return [
				\util\FormUi::html($form->hidden('distance'.$suffix, $eCrop['distance'])),
				\util\FormUi::html($this->getImplantationZone($form, $eCrop, $use, $suffix, $after, $title, $seeds, $densityMenu, $next, $stagger)),
			];
		}

		$spacing = \util\FormUi::rubric(
			$title ?? s("Espacement des plantes"),
			[
				\util\FormUi::row(
					[\util\FormUi::html($this->getSpacingFields($form, $eCrop, $use, $suffix, TRUE))],
					after: $densityMenu.$after,
					columns: 2
				),
			],
			self::getDistanceAction(Crop::DENSITY, s("Raisonner en densité au m²")),
			['class' => 'crop-write-spacing '.($eCrop['distance'] === Crop::SPACING ? '' : 'hide')]
		);

		$density = \util\FormUi::rubric(
			s("Densité"),
			[
				\util\FormUi::html($form->dynamicGroup($eCrop, 'density'.$suffix, function($d) use($after) {
					$d->after = $after;
				})),
			],
			self::getDistanceAction(Crop::SPACING, s("Raisonner en espacement des plantes")),
			['class' => 'crop-write-density '.($eCrop['distance'] === Crop::DENSITY ? '' : 'hide')]
		);

		return [
			\util\FormUi::html($form->hidden('distance'.$suffix, $eCrop['distance'])),
			$spacing,
			$density,
		];

	}

	// Chaque mesure avec son libellé : la classe qui cache les rangs ou l'inter-rangs selon l'utilisation du sol (series.js,
	// density.js) se pose sur le groupe, pour que le libellé parte avec le champ. La rangée qui les porte n'a pas de
	// data-wrapper : chaque groupe a le sien, et une erreur sur une mesure ne s'affiche qu'une fois, sous son champ
	private function getSpacingFields(\util\FormUi $form, Crop|\series\Cultivation $eCrop, string $use, string $suffix, bool $density, bool $nested = TRUE): string {

		$dCallback = function(\PropertyDescriber $d) use($density) {
			if($density === FALSE) {
				unset($d->attributes['oninput']);
			}
		};

		$h = $form->dynamicGroup($eCrop, 'plantSpacing'.$suffix, $dCallback, nested: $nested);
		$h .= $form->dynamicGroup($eCrop, 'rows'.$suffix, function(\PropertyDescriber $d) use($use, $dCallback) {
			$dCallback($d);
			$d->group['class'] = 'crop-write-rows';
			if($use === Sequence::BLOCK) {
				$d->group['class'] .= ' hide';
			}
		}, nested: $nested);
		$h .= $form->dynamicGroup($eCrop, 'rowSpacing'.$suffix, function(\PropertyDescriber $d) use($use, $dCallback) {
			$dCallback($d);
			$d->group['class'] = 'crop-write-row-spacing';
			if($use === Sequence::BED) {
				$d->group['class'] .= ' hide';
			}
		}, nested: $nested);

		return $h;

	}

	/**
	 * Les rubriques de l'espacement et de la densité du formulaire d'une série, puis celles de $next, dans la colonne de
	 * gauche, et le dessin de la planche à droite, sur toute leur hauteur, que le formulaire relit à chaque saisie
	 * (SeriesWrite.updatePlan()). Une densité au m² n'en a pas : elle ne dit ni rangs ni espacement. Le dessin arrive
	 * par une réponse ajax (series:densityPlan), qui ne doit pas attendre son script pour se mettre en page.
	 */
	private function getImplantationZone(\util\FormUi $form, Crop|\series\Cultivation $eCrop, string $use, string $suffix, string $after, ?string $title, string $seeds, string $densityMenu, string $next, bool $stagger): string {

		$spacing = $form->rubricFieldset(
			$title ?? s("Espacement des plantes"),
			self::getImplantation($this->getSpacingFields($form, $eCrop, $use, $suffix, TRUE, nested: FALSE).(($eCrop['distance'] === Crop::SPACING) ? $seeds : ''), $densityMenu.$after),
			self::getDistanceAction(Crop::DENSITY, s("Raisonner en densité au m²")),
			['class' => 'crop-write-spacing '.($eCrop['distance'] === Crop::SPACING ? '' : 'hide')]
		);

		$density = $form->rubricFieldset(
			s("Densité"),
			self::getImplantation($form->dynamicGroup($eCrop, 'density'.$suffix).(($eCrop['distance'] !== Crop::SPACING) ? $seeds : ''), $after),
			self::getDistanceAction(Crop::SPACING, s("Raisonner en espacement des plantes")),
			['class' => 'crop-write-density '.($eCrop['distance'] === Crop::DENSITY ? '' : 'hide')]
		);

		\Asset::css('sequence', 'densityView.css');
		\Asset::js('sequence', 'densityView.js');

		$h = '<div class="crop-write-implantation-zone">';
			$h .= '<div class="crop-write-implantation-rubrics">'.$spacing.$density.$next.'</div>';
			$h .= '<div class="crop-write-implantation-plan">';
				$h .= '<div class="crop-write-implantation-drawing" data-crop-write-plan></div>';
				// Le choix vit hors du dessin, que chaque saisie remplace : il garde sa valeur et la poste même caché, sur un
				// rang seul ou sans dessin (SeriesWrite.updatePlan())
				if($stagger and $eCrop instanceof \series\Cultivation) {
					$h .= '<div class="crop-write-implantation-stagger hide">';
						$h .= DensityPlanUi::getStaggerChoice('stagger'.$suffix, $eCrop['stagger']);
					$h .= '</div>';
				}
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le dessin de la planche de getImplantationZone(), deux mètres comme les conduites de la bibliothèque
	 * (\plant\CommunityUi::getConductPlot()), et dans son coin haut droit la densité au m² que la culture enregistrerait
	 * (DensityPlanLib::get()), écrite comme sous les figures de la densité d'une série (DensityPlanUi::getDetails()).
	 * $plan vient de \toolbox\DensityLib::getPlan(), et un plan vide n'a ni dessin ni densité.
	 */
	public static function getImplantationPlan(array $plan): string {

		if($plan === []) {
			return '';
		}

		$h = new DensityPlanUi()->get($plan, 200);

		// DensityPlanLib::get() rend un plan vide avant une densité inconnue, que calculateDensity() type pourtant ?float
		if($plan['density'] !== NULL) {
			$h .= '<div class="crop-write-implantation-density">'.s("{value} / m²", DensityPlanUi::getDensity($plan['density'])).'</div>';
		}

		return $h;

	}

	/**
	 * Un champ par ligne, libellé à gauche, et les notes ($after) sous les champs : le contenu d'une rubrique de
	 * getImplantationZone(), la récolte d'une production comprise. Les libellés s'alignent sur ceux des variétés et du
	 * mode d'implantation, au-dessus (crop.css). Crop.changeSpacing() pose les graines à la fin de
	 * [data-crop-write-measures], avant les notes.
	 */
	public static function getImplantation(string $fields, string $after = ''): string {

		$h = '<div class="crop-write-implantation">';
			$h .= '<div data-crop-write-measures>'.$fields.'</div>';
			$h .= $after;
		$h .= '</div>';

		return $h;

	}

	private static function getDistanceAction(string $distance, string $action): string {
		return '<a '.attr('onclick', 'Crop.changeSpacing(this, "'.$distance.'")').'>'.$action.'</a>';
	}

	public static function getYield(\Element $e, string $propertyValue, string $propertyUnit, array $options): ?string {

		$e->expects([$propertyValue, $propertyUnit]);

		if($e[$propertyValue] === NULL) {
			return NULL;
		}

		$short = $options['short'] ?? FALSE;

		return \product\UnitUi::getValue($e[$propertyValue], $e[$propertyUnit], $short);

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Crop::model()->describer($property, [
			'sequence' => s("Itinéraire technique"),
			'plant' => s("Espèce"),
			'density' => s("Densité d'implantation"),
			'rows' => s("Nombre de rangs par planche"),
			'rowSpacing' => s("Espace inter-rangs"),
			'plantSpacing' => s("Espace sur le rang"),
			'seedling' => s("Implantation"),
			'seedlingSeeds' => '<span class="crop-field-young-plant">'.s("Nombre de graines par plant").'</span><span class="crop-field-sowing">'.s("Nombre de graines par trou").'</span>',
			'yieldExpected' => s("Objectif de rendement"),
			'mainUnit' => s("Unité de récolte principale"),
			'varieties' => s("Variété"),
		]);

		switch($property) {

			case 'seedling' :
				$d->values = [
					Crop::SOWING => s("Semis direct"),
					Crop::YOUNG_PLANT => s("Plant autoproduit"),
					Crop::YOUNG_PLANT_BOUGHT => s("Plant acheté"),
				];
				$d->attributes = [
					'columns' => 2,
				];
				$d->required = TRUE;
				break;

			case 'seedlingSeeds' :
				$d->quickTitle = s("Semences");
				$d->unit = '<span class="crop-field-young-plant">'.s("graine(s) / plant").'</span><span class="crop-field-sowing">'.s("graine(s) / trou").'</span>';
				$d->group = fn($e) => [
					'data-action' => $e['seedling'] ?? ''
				];
				$d->attributes = [
					'onfocus' => 'this.select()'
				];
				break;

			case 'rowSpacing' :
				$d->unit = s("cm inter-rangs");
				break;

			case 'plantSpacing' :
				$d->unit = s("cm sur le rang");
				break;

			case 'rows' :
				$d->unit = s("rangs");
				break;

			case 'density' :
				$d->unit = s("Espèces / m²");
				break;

			case 'mainUnit' :
				$d->field = 'select';
				$d->required = TRUE;
				$d->values = \product\UnitUi::getBasicList();
				break;

			case 'yieldExpected' :
				$d->unit = fn(\util\FormUi $form, Crop $e) => s("{value}&nbsp;/ m²", self::p('mainUnit')->values[$e['mainUnit']]);
				break;

			case 'plant' :
				new \plant\PlantUi()->query($d);
				$d->wrapper = 'plant';
				$d->autocompleteBody = function(\util\FormUi $form, Crop $e) {
					$e->expects(['structure']);
					return [
						'structure' => $e['structure']['id'],
						'new' => TRUE
					];
				};
				break;

		}

		return $d;

	}

}
?>
