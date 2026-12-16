<?php
namespace fees;

/**
 * Le geste « Compter pour un bénéficiaire » : une écriture sans tiers qui ne se modifie plus est comptée pour un tiers
 * dans la déclaration, l'écriture restant telle qu'elle est.
 */
class AssignmentUi {

	public static function url(\structure\Structure $eStructure, int $year, \journal\Operation $eOperation): string {
		return \structure\StructureUi::urlConnected('/fees/assign', $eStructure).'&year='.$year.'&operation='.$eOperation['id'];
	}

	public function create(\structure\Structure $eStructure, int $year, \journal\Operation $eOperation, array $assignable): \Panel {

		$form = new \util\FormUi();

		$h = '';

		$h .= '<dl class="util-presentation util-presentation-1 mb-2">';
			$h .= '<dt>'.s("Écriture").'</dt>';
			$h .= '<dd>'.encode($eOperation['description']).'</dd>';
			$h .= '<dt>'.s("Date").'</dt>';
			$h .= '<dd>'.\util\DateUi::numeric($eOperation['date']).'</dd>';
			$h .= '<dt>'.s("Compte").'</dt>';
			$h .= '<dd>'.encode($eOperation['accountLabel']).'</dd>';
			$h .= '<dt>'.s("Montant TTC payé en {value}", $year).'</dt>';
			$h .= '<dd>'.\util\TextUi::money($assignable['amount']).'</dd>';
		$h .= '</dl>';

		$h .= \main\DesignUi::getCallout('info', s("L'écriture ne peut plus être modifiée et reste sans tiers dans la comptabilité. La déclaration de {value} compte cette somme pour le bénéficiaire choisi.", $year));

		$h .= $form->openAjax(\structure\StructureUi::urlConnected('/fees/doAssign', $eStructure), ['autocomplete' => 'off']);

			$h .= $form->hidden('year', $year);
			$h .= $form->hidden('operation', $eOperation);

			$h .= $form->dynamicGroup(new Assignment(), 'thirdParty*');

			$h .= $form->group(
				content: $form->submit(s("Compter pour ce bénéficiaire"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-fees-assign',
			title: s("Compter pour un bénéficiaire"),
			body: $h
		);

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Assignment::model()->describer($property, [
			'thirdParty' => s("Bénéficiaire"),
		]);

		switch($property) {

			case 'thirdParty':
				new \thirdParty\ThirdPartyUi()->query($d, \structure\Structure::getConnected());
				break;

		}

		return $d;

	}

}
?>
