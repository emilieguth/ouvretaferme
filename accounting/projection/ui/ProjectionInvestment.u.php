<?php
namespace projection;

class ProjectionInvestmentUi {

	public static function urlCreate(Projection $eProjection): string {
		return \structure\StructureUi::urlConnected('/projection/investment:create').'&start='.substr($eProjection['startDate'], 0, 7).self::getMonthlyArgument($eProjection);
	}

	public static function urlUpdate(ProjectionInvestment $eProjectionInvestment, Projection $eProjection): string {
		return \structure\StructureUi::urlConnected('/projection/investment:update').'&id='.$eProjectionInvestment['id'].self::getMonthlyArgument($eProjection);
	}

	/** Le mode du Résultat suit l'action, comme sur chaque action de Paramétrage : la réponse redessine la trésorerie. */
	protected static function getMonthlyArgument(Projection $eProjection): string {
		return ($eProjection['monthly'] === NULL) ? '' : '&monthly='.$eProjection['monthly'];
	}

	public function create(ProjectionInvestment $eProjectionInvestment): \Panel {

		return $this->getForm($eProjectionInvestment, '/projection/investment:doCreate', s("Ajouter un investissement"), s("Ajouter"));

	}

	public function update(ProjectionInvestment $eProjectionInvestment): \Panel {

		return $this->getForm($eProjectionInvestment, '/projection/investment:doUpdate', s("Modifier un investissement"), s("Enregistrer"));

	}

	/** Le taux ne se demande que quand le prévisionnel calcule la TVA (`ProjectionInvestmentLib::getPropertiesCreate()`). */
	protected function getForm(ProjectionInvestment $eProjectionInvestment, string $url, string $title, string $submit): \Panel {

		$eProjection = $eProjectionInvestment['projection'];

		$form = new \util\FormUi();

		$dialogOpen = $form->openAjax(\structure\StructureUi::urlConnected($url), [
			'id' => 'projection-investment-form',
			'class' => 'panel-dialog',
		]);

		if($eProjectionInvestment->exists()) {
			$h = $form->hidden('id', $eProjectionInvestment);
		} else {
			$h = $form->hidden('start', substr($eProjection['startDate'], 0, 7));
		}

		if($eProjection['monthly'] !== NULL) {
			$h .= $form->hidden('monthly', $eProjection['monthly']);
		}

		$h .= $form->dynamicGroups($eProjectionInvestment, $eProjection['vat']['isComputed'] ? ['name*', 'amount*', 'month*', 'vatRate*'] : ['name*', 'amount*', 'month*']);
		$h .= $form->group(content: $form->submit($submit));

		return new \Panel(
			id: 'panel-projection-investment',
			title: $title,
			subTitle: ProjectionUi::getPeriod($eProjection['startDate'], $eProjection['endDate']),
			dialogOpen: $dialogOpen,
			dialogClose: $form->close(),
			body: $h,
		);

	}

	public static function p(string $property): \PropertyDescriber {

		$d = ProjectionInvestment::model()->describer($property, [
			'name' => s("Libellé"),
			'amount' => s("Montant"),
			'month' => s("Mois de l'achat"),
			'vatRate' => s("Taux de TVA"),
		]);

		switch($property) {

			case 'name' :
				$d->placeholder = s("Tracteur, remorque...");
				break;

			// Chez un non redevable, le montant est ce qui sort du compte, sans TVA à part
			case 'amount' :
				$d->label = fn(ProjectionInvestment $e) => ($e['projection']['hasVat'] === FALSE) ? s("Montant payé") : s("Montant");
				$d->field = fn(\util\FormUi $form, ProjectionInvestment $e) => $form->inputGroup(
					$form->number('amount', $e['amount'], ['class' => 'text-end', 'step' => 0.01, 'min' => 0.01]).
					$form->unit(($e['projection']['hasVat'] === FALSE) ? s("€") : s("€ HT"))
				);
				break;

			case 'month' :
				$d->field = fn(\util\FormUi $form, ProjectionInvestment $e) => $form->select(
					'month',
					array_combine(
						range(1, count($e['projection']['months'])),
						array_map(fn(string $month) => ucfirst(\util\DateUi::textual($month.'-01', \util\DateUi::MONTH_YEAR)), $e['projection']['months'])
					),
					$e['month']
				);
				break;

			// Le taux normal de la zone en tête, celui que reçoit un investissement neuf
			case 'vatRate' :
				$d->field = fn(\util\FormUi $form, ProjectionInvestment $e) => $form->radios(
					'vatRate',
					array_map(fn(float $vatRate) => [
						'value' => $vatRate,
						'label' => ($vatRate === 0.0) ? s("Sans TVA") : ProjectionUi::getRate($vatRate),
					], array_reverse($e['projection']['vatRates'])),
					$e['vatRate'],
					['columns' => 3, 'required' => TRUE]
				);
				break;

		}

		return $d;

	}

}
?>
