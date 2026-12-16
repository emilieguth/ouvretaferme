<?php
namespace asset;

class AllocationUi {

	public function create(\structure\Structure $eStructure, Asset $eGrant, Allocation $eAllocation): \Panel {

		$cAsset = $eGrant['cAssetAllocatable'] ?? new \Collection();
		$remaining = (float)($eGrant['remainingAmount'] ?? 0);

		$eAllocation['cAssetAllocatable'] = $cAsset;
		$eAllocation['remainingAmount'] = $remaining;

		$form = new \util\FormUi();

		$h = '<div class="util-block">';

			$dialogOpen = $form->openAjax(
				\structure\StructureUi::urlConnected('/asset/allocation:doCreate', $eStructure),
				['id' => 'panel-asset-allocate', 'class' => 'panel-dialog']
			);

				$h .= $form->hidden('structure', $eStructure['id']);
				$h .= $form->hidden('grant', $eGrant['id']);

				$h .= $form->asteriskInfo();

				$h .= '<div class="util-block-info">';
					$h .= '<p>';
						$h .= s("Choisissez le bien que cette subvention a financé. Chaque année, elle sera reprise au même rythme que l'amortissement de ce bien. Si vous vendez le bien, le reste de la subvention sera repris en une fois.");
					$h .= '</p>';
				$h .= '</div>';

				$h .= $form->group(
					s("Reste à affecter sur cette subvention"),
					'<b>'.\util\TextUi::money($remaining).'</b>'
					.' <span class="color-muted">'.s("sur {value}", \util\TextUi::money($eGrant['value'])).'</span>'
				);

				if($cAsset->empty()) {

					$h .= '<div class="util-block-info">';
						$h .= '<p>';
							$h .= s("Aucune immobilisation amortissable n'est disponible.");
						$h .= '</p>';
					$h .= '</div>';

				} else {

					$h .= $form->group(
						self::p('asset')->label.' '.\util\FormUi::asterisk(),
						$form->dynamicField($eAllocation, 'asset', function($d) use($eStructure, $eGrant) {
							new AssetUi()->query($d, $eStructure, query: ['grant' => $eGrant['id']], action: 'allocate');
						})
					);

					$h .= $form->dynamicGroups($eAllocation, ['amount*']);

					$h .= $form->group(
						'',
						$form->submit(s("Rattacher"))
					);

				}

			$h .= $form->close();

		$h .= '</div>';

		return new \Panel(
			id         : 'panel-asset-allocate',
			title      : s("Rattacher <b>{value}</b> à une immobilisation", encode($eGrant['description'])),
			dialogOpen : $dialogOpen,
			dialogClose: $form->close(),
			body       : $h,
		);

	}

	/** Les biens financés, tels qu'ils s'affichent sur la fiche de la subvention. */
	public function getAllocations(\structure\Structure $eStructure, Asset $eGrant, \Collection $cAllocation): string {

		if($cAllocation->empty()) {
			return '';
		}

		$h = '<div class="util-block stick-xs">';

			$h .= '<h3>'.s("Immobilisations financées").'</h3>';

			$h .= '<div class="util-overflow-sm">';
				$h .= '<table class="tr-even tr-hover">';

					$h .= '<thead><tr>';
						$h .= '<th>'.s("Immobilisation").'</th>';
						$h .= '<th class="text-end">'.s("Valeur du bien").'</th>';
						$h .= '<th class="text-end">'.s("Montant affecté").'</th>';
						$h .= '<th class="text-end">'.s("Taux").'</th>';
						$h .= '<th></th>';
					$h .= '</tr></thead>';

					$h .= '<tbody>';

						foreach($cAllocation as $eAllocation) {

							$eAsset = $eAllocation['asset'];

							$h .= '<tr>';
								$h .= '<td>';
									$h .= '<a href="'.\structure\StructureUi::urlConnected('/immobilisation/'.$eAsset['id'], $eStructure).'">'.encode($eAsset['description']).'</a>';
									if($eAllocation->isSettled()) {
										$h .= '<div class="util-annotation">'.AssetUi::p('status')->values[$eAsset['status']].'</div>';
									}
								$h .= '</td>';
								$h .= '<td class="text-end">'.\util\TextUi::money($eAsset['disposedValue'] ?? $eAsset['value']).'</td>';
								$h .= '<td class="text-end t-highlight">'.\util\TextUi::money($eAllocation['amount']).'</td>';
								$h .= '<td class="text-end">';
									if($eAllocation->isSettled() === FALSE) {
										$h .= \util\TextUi::pc(($eAllocation['rate'] ?? 0) * 100, 1);
									}
								$h .= '</td>';
								$h .= '<td class="td-min-content">';
									if($eAllocation['canDelete']) {
										$h .= \main\DesignUi::getGear('<a data-ajax="'.\structure\StructureUi::urlConnected('/asset/allocation:doDelete', $eStructure).'" post-id="'.$eAllocation['id'].'" data-confirm="'.s("Supprimer le rattachement de cette immobilisation à la subvention ?").'" class="dropdown-item">'.s("Supprimer le rattachement").'</a>');
									}
								$h .= '</td>';
							$h .= '</tr>';

						}

					$h .= '</tbody>';

				$h .= '</table>';
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Allocation::model()->describer($property, [
			'grant' => s("Subvention"),
			'asset' => s("Immobilisation financée"),
			'amount' => s("Montant affecté"),
		]);

		switch($property) {

			case 'asset' :
				$d->after = \util\FormUi::info(s("Seules les immobilisations qui s'amortissent apparaissent"));
				break;

			case 'amount' :
				$d->unit = s("€");
				$d->after = fn(\util\FormUi $form, Allocation $e) => \util\FormUi::info(s("La part de la subvention qui finance ce bien. Elle ne peut dépasser ni sa base amortissable, ni les {value} qui restent à affecter.", \util\TextUi::money($e['remainingAmount'] ?? 0)));
				break;

		}

		return $d;

	}

}
?>
