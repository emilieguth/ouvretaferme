<?php
namespace util;

class StepsUi {

	public function __construct() {
		\Asset::css('util', 'steps.css');
	}

	/**
	 * La pastille ne dit que l'état de l'étape, par la coche d'une étape faite : la date s'écrit en
	 * entier sous le complément, où elle garde son année.
	 */
	public function display(array $steps): string {

		$h = '<div class="util-steps">';

			foreach($steps as $i => $step) {
				$h .= '<div class="util-steps-step '.$step['class'].'">';
					$h .= '<div class="util-steps-label">'.$step['label'].'</div>';
					$h .= '<div class="util-steps-who">'.$step['who'].'</div>';
					if($step['date']) {
						$h .= '<div class="util-steps-date">'.DateUi::numeric($step['date'], DateUi::DATE).'</div>';
					}
					$h .= '<div class="util-steps-circle">'.($step['class'] === 'done' ? \Asset::icon('check-lg') : '').'</div>';
				$h .= '</div>';
			}

		$h .= '</div>';

		return $h;

	}

}
?>
