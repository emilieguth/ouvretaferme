<?php
namespace vat;

class DeclarationHistoryUi {

	public function getList(\Collection $cDeclarationHistory): string {

		$h = '<h3 class="mt-2">'.s("Historique").'</h3>';

		$h .= '<div class="util-overflow-sm">';
			$h .= '<table class="tr-even">';

				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th>'.self::p('doneAt')->label.'</th>';
						$h .= '<th>'.self::p('action')->label.'</th>';
						$h .= '<th>'.self::p('doneBy')->label.'</th>';
					$h .= '</tr>';
				$h .= '</thead>';

				$h .= '<tbody>';

					foreach($cDeclarationHistory as $eDeclarationHistory) {

						$h .= '<tr>';
							$h .= '<td>'.\util\DateUi::numeric($eDeclarationHistory['doneAt'], \util\DateUi::DATE).'</td>';
							$h .= '<td>'.self::p('action')->values[$eDeclarationHistory['action']].'</td>';
							$h .= '<td>'.($eDeclarationHistory['doneBy']->empty() ? \util\TextUi::none() : \user\UserUi::name($eDeclarationHistory['doneBy'])).'</td>';
						$h .= '</tr>';

					}

				$h .= '</tbody>';

			$h .= '</table>';
		$h .= '</div>';

		return $h;

	}

	public static function p(string $property): \PropertyDescriber {

		$d = DeclarationHistory::model()->describer($property, [
			'action' => s("Action"),
			'doneAt' => s("Date"),
			'doneBy' => s("Par"),
		]);

		switch($property) {

			case 'action':
				$d->values = [
					DeclarationHistory::DECLARE => s("Déclarée"),
					DeclarationHistory::PAY => s("Paiement indiqué"),
					DeclarationHistory::REOPEN => s("Déclaration rouverte pour être corrigée"),
				];
				break;

		}

		return $d;

	}

}
?>
