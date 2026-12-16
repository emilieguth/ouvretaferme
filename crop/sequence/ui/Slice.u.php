<?php
namespace sequence;

class SliceUi {

	public function __construct() {

		\Asset::js('sequence', 'slice.js');
		\Asset::css('sequence', 'slice.css');

	}

	public function getLine(Crop|\series\Cultivation $eCrop, \Collection $cSlice, bool $withParts = TRUE): string {

		if($cSlice->empty()) {
			return '';
		}

		$output = [];

		// Une variété seule fait toujours 100 % : sa part ne dirait rien.
		$withPart = ($withParts and $cSlice->count() > 1);

		foreach($cSlice as $eSlice) {

			if($eSlice['variety']['id'] !== \plant\PlantSetting::VARIETY_UNKNOWN) {
				$output[] = encode($eSlice['variety']['name']).($withPart ? ' '.$eSlice->formatPart($eCrop) : '');
			}

		}

		return implode(' / ', $output);

	}

	public function choose(\util\FormUi $form, string $suffix, Crop|\series\Cultivation $eCrop, \Collection $cSlice): string {

		$nameVariety = 'varieties'.$suffix;
		$nameUnit = 'varietiesUnit'.$suffix;
		$nameTool = 'varietiesTool'.$suffix;

		if($cSlice->empty()) {

			$cSlice->append(new Slice([
				'partPercent' => 100
			]));

			$varietiesUnit = \series\Cultivation::PERCENT;
			$varietiesTool = new \work\Tool();

		} else {

			if($eCrop instanceof Crop) {

				$varietiesUnit = \series\Cultivation::PERCENT;
				$varietiesTool = new \work\Tool();

			} else {

				$eCrop->expects([
					'series' => ['use', 'area', 'length'],
					'cTray'
				]);

				$varietiesUnit = $eCrop['varietiesUnit'];
				$varietiesTool = $eCrop['varietiesTool'];

			}

		}

		$id = uniqid('slice-select-');

		$h = '<div class="slice-wrapper" id="'.$id.'">';

			$h .= '<div class="slice-items">';

				$h .= $cSlice->makeString(fn($eSlice) => $this->getField($form, $nameVariety, $eCrop, $eSlice));

				$h .= '<div class="slice-item-new">';
					$h .= '<div class="slice-item-actions">';
						$h .= '<button type="button" data-action="slice-add" data-id="#'.$id.'" class="btn btn-sm btn-outline-primary">'.s("Ajouter une variété").'</button> ';

						if($eCrop instanceof \series\Cultivation) {

							$labels = [
								\series\Cultivation::LENGTH => fn() => s("Répartir au mL"),
								\series\Cultivation::AREA => fn() => s("Répartir au m²"),
								\series\Cultivation::PERCENT => fn() => s("Répartir en %"),
								\series\Cultivation::PLANT => fn() => match($eCrop['seedling']) {
									\series\Cultivation::SOWING => s("Répartir à la graine"),
									default => s("Répartir au plant"),
								},
								\series\Cultivation::TRAY => fn() => encode($eCrop['varietiesTool']['name']),
							];

							$h .= '<button type="button" data-dropdown="bottom-start" class="btn btn-sm btn-outline-primary dropdown-toggle slice-unit-dropdown">'.$labels[$eCrop['varietiesUnit']]().'</button>';
							$h .= '<div class="dropdown-list">';
								$h .= '<div class="dropdown-title">'.s("Répartir les variétés").'</div>';

								$h .= '<button type="button" data-action="slice-unit" data-id="#'.$id.'" data-label="'.$labels[\series\Cultivation::PERCENT]().'" data-unit="'.\series\Cultivation::PERCENT.'" class="dropdown-item '.($varietiesUnit === \series\Cultivation::PERCENT ? 'selected' : '').'">'.s("en %").'</button>';

								$h .= '<button type="button" data-action="slice-unit" data-id="#'.$id.'" data-label="'.$labels[\series\Cultivation::LENGTH]().'" data-unit="'.\series\Cultivation::LENGTH.'" class="dropdown-item '.($varietiesUnit === \series\Cultivation::LENGTH ? 'selected' : '').' '.($eCrop['series']['use'] === \series\Series::BED ? '' : 'hide').'">'.s("au mL de planche").'</button>';

								$h .= '<button type="button" data-action="slice-unit" data-id="#'.$id.'" data-label="'.$labels[\series\Cultivation::AREA]().'" data-unit="'.\series\Cultivation::AREA.'" class="dropdown-item '.($varietiesUnit === \series\Cultivation::AREA ? 'selected' : '').' '.($eCrop['series']['use'] === \series\Series::BLOCK ? '' : 'hide').'">'.s("au m²").'</button>';

								$h .= '<button type="button" data-action="slice-unit" data-id="#'.$id.'" data-label="'.$labels[\series\Cultivation::PLANT]().'" data-unit="'.\series\Cultivation::PLANT.'" class="dropdown-item '.($varietiesUnit === \series\Cultivation::PLANT ? 'selected' : '').'">';
									$h .= match($eCrop['seedling']) {
										\series\Cultivation::SOWING => s("au nombre de graines"),
										default => s("au nombre de plants"),
									};
								$h .= '</button>';

								if($eCrop['cTray']->notEmpty()) {

									$h .= '<div class="dropdown-subtitle">'.s("au plateau de semis :").'</div>';

									foreach($eCrop['cTray'] as $eTray) {

										$selected = ($varietiesUnit === \series\Cultivation::TRAY and $eCrop['varietiesTool']->is($eTray)) ? 'selected' : '';

										$h .= '<button type="button" data-action="slice-unit" data-id="#'.$id.'" data-label="'.s("Plateau de {value}", $eTray['routineValue']['value']).'" data-unit="'.\series\Cultivation::TRAY.'" data-tool="'.$eTray['id'].'" class="dropdown-item pl-2 '.$selected.'">'.encode($eTray['name']).'</button>';

									}

								}

							$h .= '</div>';

							$h .= $form->hidden($nameUnit, $varietiesUnit);
							$h .= $form->hidden($nameTool, $varietiesTool);

						} else {
							$h .= $form->hidden($nameUnit, \series\Cultivation::PERCENT);
							$h .= $form->hidden($nameTool, '');
						}

					$h .= '</div>';

					$h .= '<div>';

						$value = $cSlice->sum('partPercent');

						if($varietiesUnit === \series\Cultivation::PERCENT) {
							$color = $this->getColor($value, 100);
						} else {
							$color = '';
						}

						$h .= '<span class="slice-item-limit '.($varietiesUnit === \series\Cultivation::PERCENT ? '' : 'hide').' '.$color.'" data-unit="'.\series\Cultivation::PERCENT.'">';
							$h .= $this->getLimit($value, NULL, s("%"));
						$h .= '</span>';

						if($eCrop instanceof \series\Cultivation) {

							$limit = $eCrop['series']['length'] ?? $eCrop['series']['lengthTarget'];

							if($varietiesUnit === \series\Cultivation::LENGTH) {
								$value = $cSlice->sum('partLength');
								$color = $this->getColor($value, $limit);
							} else {
								$color = '';
								$value = 0;
							}

							$h .= '<span class="slice-item-limit '.$color.' '.($varietiesUnit === \series\Cultivation::LENGTH ? '' : 'hide').'" data-unit="'.\series\Cultivation::LENGTH.'">';
								$h .= $this->getLimit($value, $limit, s("mL"));
							$h.= '</span>';

							$limit = $eCrop['series']['area'] ?? $eCrop['series']['areaTarget'];

							if($varietiesUnit === \series\Cultivation::AREA) {
								$value = $cSlice->sum('partArea');
								$color = $this->getColor($value, $limit);
							} else {
								$color = '';
								$value = 0;
							}

							$h .= '<span class="slice-item-limit '.$color.' '.($varietiesUnit === \series\Cultivation::AREA ? '' : 'hide').'" data-unit="'.\series\Cultivation::AREA.'">';
								$h .= $this->getLimit($value, $limit, s("m²"));
							$h.= '</span>';

							$plantLimit = match($eCrop['seedling']) {
								\series\Cultivation::SOWING => $eCrop->getSeeds() ?: NULL,
								default => $eCrop->getYoungPlants() ?: NULL,
							};

							if($varietiesUnit === \series\Cultivation::PLANT) {
								$value = $cSlice->sum('partPlant');
								$color = $this->getColor($value, $plantLimit);
							} else {
								$value = 0;
								$color = '';
							}

							$h .= '<span class="slice-item-limit '.$color.' '.($varietiesUnit === \series\Cultivation::PLANT ? '' : 'hide').'" data-unit="'.\series\Cultivation::PLANT.'">';
								$h .= $this->getLimit($value, $plantLimit, match($eCrop['seedling']) {
									\series\Cultivation::SOWING => s("graines"),
									default => s("plants"),
								});
							$h.= '</span>';

							if($eCrop['cTray']->notEmpty()) {

								foreach($eCrop['cTray'] as $eTray) {

									$visible = ($eCrop['varietiesUnit'] === \series\Cultivation::TRAY and $eCrop['varietiesTool']->is($eTray));

									if($varietiesUnit === \series\Cultivation::TRAY and $varietiesTool->is($eTray)) {
										$value = $cSlice->sum('partTray');
									} else {
										$value = 0;
									}
									
									$trayLimit = $plantLimit ? (int)ceil($plantLimit / $eTray['routineValue']['value']) : NULL;
									$color = $this->getColor($value, $trayLimit);

									$h .= '<span class="slice-item-limit '.$color.' '.($visible ? '' : 'hide').'" data-unit="'.\series\Cultivation::TRAY.'" data-tool="'.$eTray['id'].'" data-value="'.$eTray['routineValue']['value'].'">';
										$h .= $this->getLimit($value, $trayLimit, s("plateaux"));
									$h .= '</span>';

								}

							}

						}
					$h .= '</div>';
					$h .= '<button type="button" data-action="slice-fair" data-id="#'.$id.'" class="btn btn-only-icon btn-outline-primary">'.\Asset::icon('justify').'</button>';
				$h .= '</div>';

			$h .= '</div>';
			$h .= '<div class="slice-spare">';
				$h .= $this->getField($form, $nameVariety, $eCrop, new Slice(), spare: TRUE);
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	protected function getLimit(float $value, ?int $limit, string $suffix): string {

		$h = '<span class="slice-item-sum">'.$value.'</span>';
		$h .= '<span class="slice-item-by">';
			$h .= '<span class="slice-item-max">'.$limit.'</span>';
			$h .= '<span class="slice-item-unit">'.$suffix.'</span>';
			$h .= '<span class="slice-item-separator">/</span>';
		$h .= '</span>';

		return $h;

	}

	protected function getColor(float $value, ?int $limit): string {

		if($limit === NULL) {
			return '';
		} else if($value > $limit) {
			return 'color-danger';
		} else if($value < $limit) {
			return 'color-todo';
		} else {
			return 'color-success';
		}

	}

	protected function getSelectField(\util\FormUi $form, string $field, Crop|\series\Cultivation $eCrop, Slice|\series\Slice $eSlice): string {

		$eVariety = $eSlice['variety'] ?? new \plant\Variety();

		// Une variété sans id que le formulaire doit créer par son nom (SliceLib, `new` et `varietyCreate`).
		$varietyCreate = self::getVarietyCreate($eVariety);

		$h = $form->hidden($field, $eVariety->exists() ? $eVariety['id'] : (($varietyCreate !== '') ? 'new' : ''), [
			'data-ref' => 'slice-variety-id',
		]);

		$attributes = [
			'placeholder' => s("Choisir une variété"),
			'data-ref' => 'slice-variety-label',
		];

		$ePlant = $eCrop->offsetExists('plant') ? $eCrop['plant'] : new \plant\Plant();

		if($ePlant->notEmpty()) {

			$attributes += [
				'id' => uniqid('slice-variety-'),
				'data-autocomplete-url' => '/plant/variety:query',
				'data-autocomplete-body' => json_encode([
					'plant' => $ePlant['id'],
					'structure' => $eCrop['structure']['id'],
				]),
				'data-autocomplete-field' => $field,
				'data-autocomplete-select' => 'event',
				'data-autocomplete-empty' => s("Tapez le nom d'une variété"),
				'onrender' => 'Slice.startVariety(this); AutocompleteField.start(this);',
			];

		}

		return $h.$form->text(NULL, $eVariety->notEmpty() ? $eVariety['name'] : NULL, $attributes);

	}

	protected static function getVarietyCreate(\plant\Variety $eVariety): string {
		return ($eVariety->notEmpty() and $eVariety->exists() === FALSE) ? $eVariety['name'] : '';
	}

	// Le nom d'une variété à créer voyage caché : c'est le champ visible de sélection qui le porte,
	// et le javascript le recopie ici quand ce qui a été tapé ne correspond à rien de la liste.
	protected function getCreateField(\util\FormUi $form, string $name, bool $spare, \plant\Variety $eVariety): string {

		return $form->hidden($name.'['.($spare ? 'spare' : 'variety').'Create][]', self::getVarietyCreate($eVariety), [
			'data-ref' => 'slice-variety-create',
		]);

	}

	protected function getField(\util\FormUi $form, string $name, Crop|\series\Cultivation $eCrop, Slice|\series\Slice $eSlice, bool $spare = FALSE): string {

		$h = '<div class="slice-item">';

			$h .= '<div class="slice-item-variety">';

				$h .= '<div class="slice-item-select">';
					$h .= $this->getSelectField($form, $name.'['.($spare ? 'spare' : 'variety').'][]', $eCrop, $eSlice);
					$h .= $this->getCreateField($form, $name, $spare, $eSlice['variety'] ?? new \plant\Variety());
				$h .= '</div>';

			$h .= '</div>';

			$h .= '<div class="slice-item-arrow">'.\Asset::icon('arrow-right-short').'</div>';

			$h .= '<div class="slice-item-parts">';
				
				if($eCrop instanceof \series\Cultivation) {
					
					$h .= '<div class="slice-item-part '.($eCrop['varietiesUnit'] === \series\Cultivation::PERCENT ? '' : 'hide').'" data-unit="'.\series\Cultivation::PERCENT.'">';
						$h .= $form->number($name.'[varietyPartPercent][]', $eSlice['partPercent'] ?? 0, ['min' => 0, 'onfocus' => 'this.select()', 'unit' => s("%")]);
					$h .= '</div>';

					$h .= '<div class="slice-item-part '.($eCrop['varietiesUnit'] === \series\Cultivation::AREA ? '' : 'hide').'" data-unit="'.\series\Cultivation::AREA.'">';
						$h .= $form->number($name.'[varietyPartArea][]', $eSlice['partArea'] ?? 0, ['min' => 0, 'onfocus' => 'this.select()', 'unit' => s("m²")]);
					$h .= '</div>';

					$h .= '<div class="slice-item-part '.($eCrop['varietiesUnit'] === \series\Cultivation::LENGTH ? '' : 'hide').'" data-unit="'.\series\Cultivation::LENGTH.'">';
						$h .= $form->number($name.'[varietyPartLength][]', $eSlice['partLength'] ?? 0, ['min' => 0, 'onfocus' => 'this.select()', 'unit' => s("mL")]);
					$h .= '</div>';

					$h .= '<div class="slice-item-part '.($eCrop['varietiesUnit'] === \series\Cultivation::PLANT ? '' : 'hide').'" data-unit="'.\series\Cultivation::PLANT.'">';
						$h .= $form->number($name.'[varietyPartPlant][]', $eSlice['partPlant'] ?? 0, ['min' => 0, 'onfocus' => 'this.select()', 'unit' => match($eCrop['seedling']) {
							\series\Cultivation::SOWING => s("graines"),
							default => s("plants"),
						}]);
					$h .= '</div>';

					if($eCrop['cTray']->notEmpty()) {

						foreach($eCrop['cTray'] as $eTray) {

							$visible = ($eCrop['varietiesUnit'] === \series\Cultivation::TRAY and $eCrop['varietiesTool']->is($eTray));

							$h .= '<div class="slice-item-part '.($visible ? '' : 'hide').'" data-unit="'.\series\Cultivation::TRAY.'" data-tool="'.$eTray['id'].'">';
								$h .= $form->number($name.'[varietyPartTray]['.$eTray['id'].'][]', $eSlice['partTray'] ?? 0, ['min' => 0.0, 'step' => 0.1, 'onfocus' => 'this.select()', 'unit' => s("plateaux")]);
							$h .= '</div>';

						}

					}

				} else {

					$h .= '<div class="slice-item-part" data-unit="'.\series\Cultivation::PERCENT.'">';
						$h .= $form->number($name.'[varietyPartPercent][]', $eSlice['partPercent'] ?? 0, ['min' => 0, 'onfocus' => 'this.select()', 'unit' => s("%")]);
					$h .= '</div>';

				}

			$h .= '</div>';

			$h .= '<button type="button" class="btn btn-only-icon slice-item-remove" data-action="slice-remove">'.\Asset::icon('trash').'</button>';

		$h .= '</div>';


		return $h;

	}


	public static function p(string $property): \PropertyDescriber {

		$d = Slice::model()->describer($property);

		return $d;

	}


}
?>
