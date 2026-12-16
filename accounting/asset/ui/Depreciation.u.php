<?php
namespace asset;

class DepreciationUi {

	public function create(\structure\Structure $eStructure, Asset $eAsset, Depreciation $eDepreciation = new Depreciation()): \Panel {

		$eFinancialYear = $eStructure['eFinancialYear'];
		$netValue = $eAsset['netValueAtClosing'] ?? 0.0;
		$amortizableBase = $eAsset['amortizableBaseAtClosing'] ?? 0.0;

		$eDepreciation['asset'] = $eAsset;
		// Le sens n'est pas saisi, il est celui du panneau : le describer le lit pour choisir ses
		// libellés, et build() pour choisir son plafond.
		$eDepreciation['way'] = Depreciation::DOTATION;

		$form = new \util\FormUi();

		$h = '<div class="util-block">';

			$dialogOpen = $form->openAjax(
				\structure\StructureUi::urlConnected('/asset/depreciation:doCreate', $eStructure),
				['id' => 'panel-asset-depreciate', 'class' => 'panel-dialog']
			);

				$h .= $form->hidden('structure', $eStructure['id']);
				$h .= $form->hidden('asset', $eAsset['id']);

				$h .= $form->asteriskInfo();

				// Le plan repart de la valeur nette moins la valeur résiduelle, borné à zéro (`DepreciationLib::create()`) :
				// la part qui entame la résiduelle n'est jamais amortie, et un plan soldé n'a plus de dotation à changer.
				$date = \util\DateUi::numeric($eFinancialYear['endDate']);
				$residualValue = (float)$eAsset['residualValue'];

				$h .= '<div class="util-block-info">';
					$h .= '<p>';
						if(($eAsset['hasAmortizationPlan'] ?? TRUE) === FALSE) {
							$h .= s("Nous constatons la dépréciation au {date}, à la clôture de l'exercice en cours. Cette immobilisation ne s'amortit pas : la dépréciation est le seul moyen de réduire sa valeur au bilan, et elle s'y applique directement.", ['date' => $date]);
						} else if($amortizableBase <= 0) {
							$h .= s("Nous constatons la dépréciation au {date}, à la clôture de l'exercice en cours. Le plan d'amortissement est terminé, donc la dépréciation ne réduit que la valeur résiduelle et ne change aucune dotation.", ['date' => $date]);
						} else if($residualValue > 0) {
							$h .= s("Nous constatons la dépréciation au {date}, à la clôture de l'exercice en cours, qui garde la dotation qu'il avait prévue. À partir de l'exercice suivant, le plan d'amortissement repart de la valeur nette comptable diminuée de la dépréciation et de la valeur résiduelle.", ['date' => $date]);
						} else {
							$h .= s("Nous constatons la dépréciation au {date}, à la clôture de l'exercice en cours, qui garde la dotation qu'il avait prévue. À partir de l'exercice suivant, le plan d'amortissement repart de la valeur nette comptable diminuée de la dépréciation.", ['date' => $date]);
						}
					$h .= '</p>';
					if(($eAsset['hasAmortizationPlan'] ?? TRUE) and $amortizableBase > 0 and $residualValue > 0) {
						$h .= '<p>';
							$h .= s("Une dépréciation de plus de {base} entame la valeur résiduelle de {residual}. Nous n'amortissons pas cette part, qui réduit seulement la valeur au bilan, et le plan d'amortissement prend fin.", ['base' => \util\TextUi::money($amortizableBase), 'residual' => \util\TextUi::money($residualValue)]);
						$h .= '</p>';
					}
				$h .= '</div>';

				$h .= $form->group(
					s("Valeur nette comptable au {date}", ['date' => $date]),
					'<b>'.\util\TextUi::money($netValue).'</b>'
				);

				if($eDepreciation->exists()) {

					$h .= '<div class="util-block-warning">';
						$h .= '<p>';
							$h .= s("Une dépréciation de {value} a déjà été enregistrée sur cet exercice. Cette nouvelle saisie l'annulera et la remplacera.", \util\TextUi::money(round($eDepreciation['amount'], 2)));
						$h .= '</p>';
					$h .= '</div>';

				}

				// Au-delà de la valeur nette fiscale, la dépréciation n'est pas déductible (BOI-BIC-PROV-40-10-10 § 60). L'écran
				// propose la part non déductible sans la refuser : la valeur nette comptable, plus haute quand le 145 porte du
				// dérogatoire, reste le seul plafond du montant.
				$deductibleCeiling = $eAsset['deductibleCeilingAtClosing'];

				if($deductibleCeiling !== NULL and $deductibleCeiling < $netValue) {

					$h .= '<div class="util-block-warning">';
						$h .= '<p>';
							$h .= s("La valeur nette fiscale du bien au {date} est de {value}, et la part d'une dépréciation qui la dépasse n'est pas déductible. Indiquez au moins ce dépassement en part non déductible.", ['date' => $date, 'value' => \util\TextUi::money(max(0.0, $deductibleCeiling))]);
						$h .= '</p>';
					$h .= '</div>';

				}

				$properties = ($deductibleCeiling === NULL) ? ['amount*', 'type*', 'reason*'] : ['amount*', 'type*', 'nonDeductible', 'reason*'];

				$h .= $form->dynamicGroups($eDepreciation, $properties);

				$h .= $form->group(
					'',
					$form->submit(s("Enregistrer la dépréciation"))
				);

			$h .= $form->close();

		$h .= '</div>';

		return new \Panel(
			id         : 'panel-asset-depreciate',
			title      : s("Dépréciation de <b>{value}</b>", encode($eAsset['description'])),
			dialogOpen : $dialogOpen,
			dialogClose: $form->close(),
			body       : $h,
		);

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Depreciation::model()->describer($property, [
			'amount' => s("Montant"),
			'way' => s("Sens"),
			'type' => s("Nature"),
			'date' => s("Date"),
			'reason' => s("Motif"),
			'nonDeductible' => s("Part non déductible"),
			'recoverDate' => s("Date de reprise"),
		]);

		switch($property) {

			case 'type' :
				$d->values = [
					Depreciation::NORMAL => s("Normale"),
					Depreciation::EXCEPTIONAL => s("Exceptionnelle"),
				];
				$d->after = \util\FormUi::info(s("Une dépréciation exceptionnelle relève d'un événement hors exploitation. Dans le doute, choisir normale."));
				break;

			case 'amount' :
				$d->unit = s("€");
				// Le sens décide de ce qu'on saisit : le describer reçoit l'élément, qui le porte.
				$d->after = fn(\util\FormUi $form, Depreciation $e) => \util\FormUi::info(match($e['way']) {
					Depreciation::DOTATION => s("La valeur que le bien a perdue. Elle ne peut pas dépasser la valeur nette comptable."),
					Depreciation::RECOVERY => s("La valeur que le bien a regagnée. Elle ne peut pas dépasser la reprise possible indiquée ci-dessus."),
				});
				break;

			case 'nonDeductible' :
				$d->unit = s("€");
				$d->default = 0.0;
				$d->after = \util\FormUi::info(s("La part de la dépréciation que vous ne déduisez pas de votre bénéfice imposable. La déclaration de résultats l'ajoute au résultat fiscal de cet exercice, puis la retire au fil de ses reprises."));
				break;

			case 'way' :
				$d->values = [
					Depreciation::DOTATION => s("Dépréciation"),
					Depreciation::RECOVERY => s("Reprise"),
				];
				break;

			case 'reason' :
				$d->field = 'textarea';
				$d->attributes = ['data-limit' => Depreciation::model()->getPropertyRange('reason')[1]];
				$d->after = fn(\util\FormUi $form, Depreciation $e) => \util\FormUi::info(match($e['way']) {
					Depreciation::DOTATION => s("Ce qui justifie la perte de valeur : un événement particulier, une valeur de marché, une expertise. Une simple baisse de rendement ne suffit pas à la rendre déductible."),
					Depreciation::RECOVERY => s("Ce qui justifie que la valeur soit remontée : la fin du sinistre, une nouvelle expertise, un marché qui s'est redressé."),
				});
				break;

		}

		return $d;

	}

}
?>
