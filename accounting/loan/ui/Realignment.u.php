<?php
namespace loan;

class RealignmentUi {

	// Le panneau s'ouvre aussi par son adresse, sans la fiche : il charge lui-même ce qui recalcule sa proposition
	public function __construct() {
		\Asset::js('loan', 'loan.js');
	}

	public static function urlCreate(Loan $eLoan, Reading $eReading = new Reading()): string {

		$url = \structure\StructureUi::urlConnected('/loan/realignment:create').'&loan='.$eLoan['id'];

		return $eReading->empty() ? $url : $url.'&reading='.$eReading['id'];

	}

	/** Pendant la lecture du nouveau tableau de la banque, le panneau n'a pas encore de formulaire, comme la saisie. */
	public function create(Realignment $eRealignment, bool $acceptProof, ?\FailWatch $fwDate = NULL, bool $tosFeature = FALSE): \Panel {

		$eReading = $eRealignment['eReading'];

		if($eReading->notEmpty() and $eReading->isProcessing()) {

			return new \Panel(
				id: 'panel-loan-realignment',
				title: s("Recaler l'emprunt"),
				subTitle: encode($eRealignment['loan']['name']),
				body: new ReadingUi()->getDeposit(new \util\FormUi(), $eReading, $acceptProof, $eRealignment['loan']).new ReadingUi()->getProcessing($eReading, $eRealignment['loan']),
			);

		}

		return $this->getForm($eRealignment, \structure\StructureUi::urlConnected('/loan/realignment:doCreate'), s("Recaler l'emprunt"), s("Recaler"), $acceptProof, $fwDate, $tosFeature);

	}

	public function update(Realignment $eRealignment): \Panel {

		return $this->getForm($eRealignment, \structure\StructureUi::urlConnected('/loan/realignment:doUpdate'), s("Modifier le recalage"), s("Enregistrer"));

	}

	/**
	 * À une date, le capital restant dû lu sur le tableau de la banque, et au besoin le nouveau taux ou le
	 * nombre d'échéances qui restent. Le recalage se saisit depuis le nouveau tableau, déposé en tête ; sa
	 * modification n'en dépose pas. Une date lue que l'envoi refuserait porte son refus dès l'ouverture
	 * (`$fwDate`), par la même chaîne que l'envoi (`LoanForm.showErrors()`).
	 */
	protected function getForm(Realignment $eRealignment, string $url, string $title, string $submit, bool $acceptProof = FALSE, ?\FailWatch $fwDate = NULL, bool $tosFeature = FALSE): \Panel {

		$form = new \util\FormUi();

		$dialogOpen = $form->openAjax($url, [
			'id' => 'loan-realignment-form',
			'class' => 'panel-dialog',
			'data-calculate' => \structure\StructureUi::urlConnected('/loan/realignment:calculate'),
		]);

		if($eRealignment->exists()) {

			$h = $form->hidden('id', $eRealignment);

		} else {

			$eReading = $eRealignment['eReading'];

			$h = new ReadingUi()->getDeposit($form, $eReading, $acceptProof, $eRealignment['loan'], $tosFeature);
			$h .= $form->hidden('loan', $eRealignment['loan']);

			if($eReading->notEmpty()) {

				$h .= $form->hidden('reading', $eReading);

				if($eReading->isRead()) {
					$h .= new ReadingUi()->getRealignRead($eRealignment['isRateUnchanged']);
				}

			}

		}

		// La date a son conteneur, sans bouton d'envoi : le contexte du calcul qu'elle déclenche, qui y dit son refus et
		// le verrouille sans fermer « Recaler » (`LoanForm.calculate()`)
		$h .= '<div id="loan-realignment-date">'.$form->dynamicGroup($eRealignment, 'date*').'</div>';
		$h .= $form->dynamicGroups($eRealignment, ['capital*', 'rate', 'dues']);

		if($fwDate !== NULL) {
			$h .= '<div class="hide" '.attr('data-errors', json_encode($fwDate->format())).' onrender="LoanForm.showErrors(this)"></div>';
		}

		$buttons = $form->submit($submit);

		if($eRealignment->exists() and $eRealignment->assertDelete()) {
			$buttons .= ' <a data-ajax="'.\structure\StructureUi::urlConnected('/loan/realignment:doDelete').'" post-id="'.$eRealignment['id'].'" data-confirm="'.s("Supprimer ce recalage ? Le tableau d'amortissement repartira du recalage précédent ou du contrat.").'" class="btn btn-outline-primary">'.\Asset::icon('trash').' '.s("Supprimer le recalage").'</a>';
		}

		$h .= $form->group(content: $buttons);

		return new \Panel(
			id: 'panel-loan-realignment',
			title: $title,
			subTitle: encode($eRealignment['loan']['name']),
			dialogOpen: $dialogOpen,
			dialogClose: $form->close(),
			body: $h,
		);

	}

	/**
	 * La phrase sous le capital restant dû, que `calculate` remplace ; cachée, pas même son filet, tant que la
	 * date n'est pas valide. Elle suit le champ sans conteneur, pour en prendre le filet et le retrait (`form.css`).
	 */
	public function getRemaining(?float $remaining): string {

		if($remaining === NULL) {
			return \util\FormUi::info('', 'hide', 'loan-realignment-remaining');
		}

		return \util\FormUi::info(s("À cette date, le tableau actuel indique {value}.", \util\TextUi::money($remaining)), id: 'loan-realignment-remaining');

	}

	/**
	 * La phrase sous les échéances restantes, l'échéance du tableau recalé (`RealignmentLib::getPayment()`),
	 * que `calculate` remplace ; cachée tant que le recalage n'est pas complet, comme `getRemaining()`.
	 */
	public function getPayment(array $payment): string {

		if($payment === []) {
			return \util\FormUi::info('', 'hide', 'loan-realignment-payment');
		}

		$values = [
			'value' => \util\TextUi::money($payment['payment']),
			'date' => \util\DateUi::numeric($payment['lastDueAt'], \util\DateUi::DATE),
		];

		return \util\FormUi::info(match($payment['method']) {
			Loan::CONSTANT_PAYMENT => $payment['isDeferral'] ?
				s("Soit {value} par échéance après le différé, jusqu'au {date}.", $values) :
				s("Soit {value} par échéance, jusqu'au {date}.", $values),
			Loan::CONSTANT_PRINCIPAL => $payment['isDeferral'] ?
				s("Soit {value} à la première échéance après le différé, puis de moins en moins jusqu'au {date}.", $values) :
				s("Soit {value} à la prochaine échéance, puis de moins en moins jusqu'au {date}.", $values),
			Loan::BULLET => s("Soit {value} d'intérêts par échéance, et le capital à la dernière, le {date}.", $values),
		}, id: 'loan-realignment-payment');

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Realignment::model()->describer($property, [
			'date' => s("Date"),
			'capital' => s("Capital restant dû"),
			'rate' => s("Taux annuel"),
			'dues' => s("Échéances restantes"),
		]);

		switch($property) {

			case 'date' :
				$d->after = \util\FormUi::info(s("Après l'échéance de ce jour."));
				// Seule la date repropose le taux et les échéances (`calculate`) : les autres champs effaceraient ce qu'on vient d'y taper
				$d->attributes['onchange'] = 'LoanForm.propose(this.form)';
				break;

			case 'capital' :
				$d->unit = s("€");
				$d->after = fn(\util\FormUi $form, Realignment $e) => new RealignmentUi()->getRemaining($e['remaining']);
				$d->attributes['onchange'] = 'LoanForm.calculate(this.form)';
				break;

			case 'rate' :
				$d->attributes['step'] = 0.001;
				$d->unit = s("%");
				$d->labelAfter = \util\FormUi::info(s("À changer pour un taux variable."));
				$d->attributes['onchange'] = 'LoanForm.calculate(this.form)';
				break;

			case 'dues' :
				$d->after = fn(\util\FormUi $form, Realignment $e) => new RealignmentUi()->getPayment($e['payment']);
				$d->attributes['onchange'] = 'LoanForm.calculate(this.form)';
				break;

		}

		return $d;

	}

}
?>
