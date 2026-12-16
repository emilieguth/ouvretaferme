<?php
namespace asset;

class RecoveryUi {

	public function create(\structure\Structure $eStructure, Asset $eAsset, Depreciation $eDepreciation = new Depreciation()): \Panel {

		$eFinancialYear = $eStructure['eFinancialYear'];
		$recoverable = $eAsset['recoverableAmount'];
		$balance = $eAsset['depreciationBalance'];

		$eDepreciation['asset'] = $eAsset;
		$eDepreciation['way'] = Depreciation::RECOVERY;

		$form = new \util\FormUi();

		$h = '<div class="util-block">';

			$dialogOpen = $form->openAjax(
				\structure\StructureUi::urlConnected('/asset/recovery:doCreate', $eStructure),
				['id' => 'panel-asset-recover', 'class' => 'panel-dialog']
			);

				$h .= $form->hidden('structure', $eStructure['id']);
				$h .= $form->hidden('asset', $eAsset['id']);

				$h .= $form->asteriskInfo();

				$h .= '<div class="util-block-info">';
					$h .= '<p>';
						if($eAsset['hasAmortizationPlan'] ?? TRUE) {
							$h .= s("La reprise se constate au {date}, à la clôture de l'exercice en cours, et le plan repart d'une valeur nette relevée à partir de l'exercice suivant.", ['date' => \util\DateUi::numeric($eFinancialYear['endDate'])]);
						} else {
							$h .= s("La reprise se constate au {date}, à la clôture de l'exercice en cours. Cette immobilisation ne s'amortit pas : la reprise relève directement sa valeur au bilan.", ['date' => \util\DateUi::numeric($eFinancialYear['endDate'])]);
						}
					$h .= '</p>';
				$h .= '</div>';

				$h .= $form->group(
					s("Dépréciations en cours"),
					'<b>'.\util\TextUi::money($balance).'</b>'
				);

				$h .= $form->group(
					s("Reprise possible"),
					'<b>'.\util\TextUi::money($recoverable).'</b>'
				);

				if($eDepreciation->exists()) {

					$h .= '<div class="util-block-warning">';
						$h .= '<p>';
							$h .= s("Un mouvement de {value} a déjà été enregistré sur cet exercice. Celui-ci le remplacera : un exercice n'en garde qu'un, et le montant saisi est un total, pas un complément.", \util\TextUi::money(round($eDepreciation['amount'], 2)));
						$h .= '</p>';
					$h .= '</div>';

				}

				if($recoverable < $balance) {

					$h .= '<div class="util-block-info">';
						$h .= '<p>';
							$h .= s("La reprise ne peut pas porter la valeur du bien au-dessus de celle que son plan d'amortissement initial prévoyait. Depuis la dépréciation, le plan amortit moins vite qu'à l'origine, et cet écart réduit d'autant ce qui reste reprenable. Les {value} qui ne peuvent pas l'être seront repris à la sortie du bien.", \util\TextUi::money(round($balance - $recoverable, 2)));
						$h .= '</p>';
					$h .= '</div>';

				}

				$h .= $form->dynamicGroups($eDepreciation, ['amount*', 'reason*']);

				$h .= $form->group(
					'',
					$form->submit(s("Enregistrer la reprise"))
				);

			$h .= $form->close();

		$h .= '</div>';

		return new \Panel(
			id         : 'panel-asset-recover',
			title      : s("Reprise de dépréciation de <b>{value}</b>", encode($eAsset['description'])),
			dialogOpen : $dialogOpen,
			dialogClose: $form->close(),
			body       : $h,
		);

	}

}
?>
