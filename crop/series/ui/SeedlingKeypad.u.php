<?php
namespace series;

/**
 * Le pavé du stock de semences de l'Approvisionnement (`main\KeypadUi`) : une feuille par page, que la cellule En stock
 * d'une variété ouvre sur elle (`SeriesSeedlingKeypad.open()`). OK poste le stock par le champ rapide de la variété
 * (`/@module/plant/Variety/doQuick`, propriété `stock`), qui le convertit en graines quand il est tapé en grammes, et la
 * page se recharge. La touche de la quatrième colonne, Vider, retire le stock.
 */
class SeedlingKeypadUi extends \main\KeypadUi {

	/**
	 * `SeriesSeedlingKeypad` prolonge `MainKeypad` : son script vient après celui du socle.
	 */
	public function __construct() {

		parent::__construct();

		\Asset::js('series', 'seedlingKeypad.js');

	}

	/**
	 * La feuille, vide : `SeriesSeedlingKeypad.open()` y pose la variété, son espèce, sa valeur, ses unités et
	 * l'élément que le formulaire poste.
	 */
	public function getSheet(\structure\Structure $eStructure): string {

		$form = new \util\FormUi();

		$h = '<div class="util-sheet util-sheet-modal-sm-up" id="series-seedling-keypad" onrender="SeriesSeedlingKeypad.init(this)" hidden>';
			$h .= '<div class="util-sheet-scrim" onclick="SeriesSeedlingKeypad.close()"></div>';
			$h .= '<div class="util-sheet-panel" tabindex="-1">';
				$h .= '<div class="util-sheet-grab"></div>';
				$h .= '<div class="util-sheet-head">';
					$h .= '<div>';
						$h .= '<h3 class="text-break" data-keypad-name></h3>';
						$h .= '<span class="util-annotation" data-keypad-plant></span>';
					$h .= '</div>';
					$h .= '<a class="util-sheet-close" onclick="SeriesSeedlingKeypad.close()">'.\Asset::icon('x-lg').'</a>';
				$h .= '</div>';
				$h .= '<div class="util-sheet-body util-sheet-body-inset">';

					$h .= $form->openAjax('/@module/plant/Variety/doQuick', ['class' => 'util-keypad']);

						$h .= $form->hidden('structure', $eStructure);
						$h .= $form->hidden('property', 'stock');
						$h .= $form->hidden('id', NULL, ['data-keypad-id' => '']);
						$h .= $form->hidden('unit', \plant\Variety::UNIT_SEED, ['data-keypad-unit-value' => '']);

						$h .= '<div class="util-keypad-fields">';
							$h .= self::getField(
								s("En stock"),
								'<div class="util-keypad-group">'.
									// Un stock en grammes porte des décimales, que la conversion en graines arrondit
									$form->number('stock', NULL, ['class' => 'util-keypad-input', 'step' => 'any', 'min' => 0, 'placeholder' => '0', 'data-keypad-number' => '']).
									// L'unité est un bouton : un clic passe des graines aux grammes, quand la variété porte son poids de mille graines
									'<button type="button" class="btn btn-sm btn-outline-secondary util-keypad-unit" data-keypad-unit onmousedown="event.preventDefault()" onclick="SeriesSeedlingKeypad.nextUnit()"></button>'.
									// Sans poids de mille graines, l'unité est figée : du texte, comme le socle l'écrit
									'<span class="util-keypad-unit hide" data-keypad-unit-text></span>'.
								'</div>',
								'util-keypad-field-wide',
								['data-wrapper' => 'stock']
							);
						$h .= '</div>';

						$h .= $this->getKeys('SeriesSeedlingKeypad', ['empty' => s("Vider")]);

					$h .= $form->close();

				$h .= '</div>';
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Ce qui ouvre le pavé sur une variété : `$content` est la valeur du stock, ou le « + » d'un stock vide. Les grammes
	 * ne se proposent qu'avec le poids de mille graines, sans lequel ils ne se convertiraient pas.
	 */
	public static function getOpener(\plant\Variety $eVariety, string $plant, string $content, string $class): string {

		$units = [[\plant\Variety::UNIT_SEED, s("graines")]];

		if($eVariety['weightSeed1000'] !== NULL) {
			$units[] = [\plant\Variety::UNIT_GRAM, s("grammes")];
		}

		return '<a class="'.$class.'" onclick="SeriesSeedlingKeypad.open(this)" data-keypad-id="'.$eVariety['id'].'" data-keypad-name="'.encode($eVariety['name']).'" data-keypad-plant="'.encode($plant).'" data-keypad-value="'.($eVariety['stock'] ?? '').'" data-keypad-units="'.encode(json_encode($units)).'">'.$content.'</a>';

	}

}
?>
