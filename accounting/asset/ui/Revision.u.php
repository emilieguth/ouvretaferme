<?php
namespace asset;

class RevisionUi {

	public function create(\structure\Structure $eStructure, Asset $eAsset, Revision $eRevision = new Revision()): \Panel {

		$eFinancialYear = $eStructure['eFinancialYear'];
		$netValue = $eAsset['netValueAtStart'] ?? 0.0;
		$amortizableBase = $eAsset['amortizableBaseAtStart'] ?? 0.0;

		// La durée d'origine est celle d'avant toute révision de cet exercice : quand une révision
		// existe déjà, la durée portée par la fiche est la sienne, pas celle du plan initial.
		//
		// Le test d'existence se fige avant de poser la fiche sur l'élément : un Element devient
		// « non vide » dès qu'il porte une clé, et l'avertissement de remplacement s'afficherait
		// pour une révision qui n'existe pas — en lisant des durées absentes.
		$hasRevision = $eRevision->notEmpty();
		$durationOrigin = $hasRevision ? $eRevision['durationOld'] : $eAsset['economicDuration'];
		$eRevision['asset'] = $eAsset;

		$form = new \util\FormUi();

		$h = '<div class="util-block">';

			$dialogOpen = $form->openAjax(
				\structure\StructureUi::urlConnected('/asset/revision:doCreate', $eStructure),
				['id' => 'panel-asset-revise', 'class' => 'panel-dialog']
			);

				$h .= $form->hidden('structure', $eStructure['id']);
				$h .= $form->hidden('asset', $eAsset['id']);

				$h .= $form->asteriskInfo();

				$h .= '<div class="util-block-info">';
					$h .= '<p>';
						$h .= s("Le changement prend effet au {date}, premier jour de l'exercice en cours. Nous ne modifions pas les exercices déjà clôturés. Le plan repart de ce qui reste à amortir à cette date, étalé sur la durée qu'il reste à courir.", ['date' => \util\DateUi::numeric($eFinancialYear['startDate'])]);
					$h .= '</p>';
				$h .= '</div>';

				$h .= $form->group(
					s("Valeur nette comptable au {date}", ['date' => \util\DateUi::numeric($eFinancialYear['startDate'])]),
					'<b>'.\util\TextUi::money($netValue).'</b>'
				);

				// La valeur résiduelle reste au bilan sans être amortie : la base qui repart s'en distingue.
				if((float)$eAsset['residualValue'] > 0) {
					$h .= $form->group(
						s("Reste à amortir"),
						'<b>'.\util\TextUi::money($amortizableBase).'</b>'
					);
				}

				if($hasRevision) {

					$h .= '<div class="util-block-warning">';
						$h .= '<p>';
							$h .= s("La durée a déjà été modifiée sur cet exercice, de {old} à {new} mois. Ce changement remplacera le précédent : un exercice n'en garde qu'un.", ['old' => $eRevision['durationOld'], 'new' => $eRevision['durationNew']]);
							$h .= ' '.s("Revenir à {value} mois, la durée d'origine, rend au plan sa forme initiale.", $durationOrigin);
						$h .= '</p>';
					$h .= '</div>';

				}

				$h .= $form->group(
					$hasRevision ? s("Durée d'origine") : s("Durée actuelle"),
					'<b>'.s("{value} mois", $durationOrigin).'</b>'
				);

				// Le champ part de la durée courante : on modifie une durée, on n'en saisit pas une
				// depuis rien. L'annotation dépend de la fiche, donc elle se pose ici et non dans le
				// describer, qui ne connaît que la révision.
				$eRevision['durationNew'] = $eAsset['economicDuration'];

				$h .= $form->dynamicGroups($eRevision, ['durationNew*', 'reason']);

				$h .= $form->group(
					'',
					$form->submit(s("Modifier la durée"))
				);

			$h .= $form->close();

		$h .= '</div>';

		return new \Panel(
			id         : 'panel-asset-revise',
			title      : s("Durée d'amortissement de <b>{value}</b>", encode($eAsset['description'])),
			dialogOpen : $dialogOpen,
			dialogClose: $form->close(),
			body       : $h,
		);

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Revision::model()->describer($property, [
			'date' => s("Date de la révision"),
			'type' => s("Nature"),
			'amortizableBase' => s("Nouvelle base amortissable"),
			'durationOld' => s("Durée précédente"),
			'durationNew' => s("Nouvelle durée totale, depuis la mise en service"),
			'reason' => s("Motif"),
		]);

		switch($property) {

			case 'type' :
				$d->values = [
					Revision::DURATION => s("Durée d'amortissement"),
					Revision::VALUE => s("Valeur de l'immobilisation"),
					Revision::RESIDUAL_VALUE => s("Valeur résiduelle"),
					Revision::DEPRECIATION => s("Dépréciation"),
				];
				break;

			case 'durationNew':
				$d->attributes += ['min' => 1, 'max' => AssetSetting::AMORTIZATION_DURATION_MAX, 'step' => 1];
				$d->after = fn(\util\FormUi $form, Revision $e) => \util\FormUi::info(s("Nombre de mois comptés depuis la date de mise en service du {date}.", ['date' => \util\DateUi::numeric($e['asset']['startDate'])]));
				$d->unit = s("mois");
				break;

			case 'reason':
				$d->field = 'textarea';
				$d->attributes = ['data-limit' => Revision::model()->getPropertyRange('reason')[1]];
				$d->after = \util\FormUi::info(s("Ce qui justifie le changement : une durée de vie réévaluée, un usage plus intensif que prévu. Il figurera sur la fiche."));
				break;

		}

		return $d;

	}

}
?>
