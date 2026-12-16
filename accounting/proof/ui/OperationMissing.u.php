<?php
namespace proof;

/**
 * La marque « justificatif manquant » d'un groupe d'écritures au livre journal (lot 6, L6f, formes 1 à
 * 5 de la planche 8) : le badge sur la ligne porteuse, le geste de la roue et le panneau du motif.
 */
class OperationMissingUi {

	public function __construct() {

		\Asset::css('proof', 'proof.css');
		\Asset::js('main', 'listPress.js');
		\Asset::js('proof', 'proof.js');

	}

	/**
	 * Le geste de la roue d'une écriture (forme 2), présent sur chaque ligne du groupe puisque ses
	 * voisins de la roue portent déjà sur le groupe.
	 */
	public function getActions(\journal\Operation $eOperation): string {

		if(
			$eOperation['isMissingMarkable'] === FALSE or
			new OperationMissing()->canCreate() === FALSE
		) {
			return '';
		}

		return '<a href="'.\structure\StructureUi::urlConnected('/proof/operationMissing:create').'&hash='.$eOperation['hash'].'" class="dropdown-item">'.s("Marquer le justificatif manquant").'</a>';

	}

	/**
	 * Le badge du groupe marqué (forme 1), comme celui d'une opération bancaire : il se change et se
	 * retire tant que l'exercice est ouvert (CL-74).
	 */
	public function getTag(OperationMissing $eOperationMissing, bool $gestures): string {

		$label = ProofUi::getMissingName($eOperationMissing['reason']);

		if(
			$gestures === FALSE or
			$eOperationMissing->assertUpdate() === FALSE
		) {
			return '<span class="btn btn-badge btn-xs badge badge-warning btn-readonly">'.$label.'</span>';
		}

		$h = '<a class="btn btn-badge btn-xs badge badge-warning dropdown-toggle" data-dropdown="bottom-start">'.$label.'</a>';
		$h .= '<div class="dropdown-list">';
			$h .= $this->getTagTitle($label, $eOperationMissing['reason'], $eOperationMissing['reasonText']);
			$h .= '<a href="'.\structure\StructureUi::urlConnected('/proof/operationMissing:update').'&id='.$eOperationMissing['id'].'" class="dropdown-item">'.s("Changer le motif").'</a>';
			$h .= '<a data-ajax="'.\structure\StructureUi::urlConnected('/proof/operationMissing:doDelete').'" post-id="'.$eOperationMissing['id'].'" class="dropdown-item">'.s("Retirer la marque").'</a>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * La marque d'une opération bancaire ou d'une ligne de caisse, vue sur le groupe qui en est issu
	 * (forme 5, R-102) : elle se lit ici et se change là-bas. Sans geste, elle ne se lit qu'en badge,
	 * comme `getTag()`.
	 */
	public function getSourceTag(\bank\Cashflow|\cash\Cash $eElement, bool $gestures): string {

		$label = ProofUi::getMissingName($eElement['proofReason']);

		if($gestures === FALSE) {
			return '<span class="btn btn-badge btn-xs badge badge-warning btn-readonly">'.$label.'</span>';
		}

		$more = ($eElement instanceof \bank\Cashflow) ?
			s("(Passez par l'opération bancaire)") :
			s("(Passez par la ligne de caisse)");

		$h = '<a class="btn btn-badge btn-xs badge badge-warning dropdown-toggle" data-dropdown="bottom-start">'.$label.'</a>';
		$h .= '<div class="dropdown-list">';
			$h .= $this->getTagTitle($label, $eElement['proofReason'], $eElement['proofReasonText']);
			$h .= '<a class="dropdown-item inactive">'.s("Changer le motif").' <div class="operations-action-more">'.$more.'</div></a>';
		$h .= '</div>';

		return $h;

	}

	protected function getTagTitle(string $label, string $reason, ?string $reasonText): string {

		$h = '<div class="dropdown-title">';
			$h .= $label;
			if($reason === OperationMissing::OTHER) {
				$h .= '<br /><span class="font-xs color-muted">'.encode($reasonText).'</span>';
			}
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le panneau du motif (formes 3 et 4) : celui d'une opération bancaire, sous l'en-tête du groupe, et
	 * la TVA que le groupe ne déduit plus sans facture (CL-75), dite sans rien corriger (R-103).
	 */
	public function update(OperationMissing $eOperationMissing): \Panel {

		$form = new \util\FormUi();

		$isChange = $eOperationMissing->exists();

		$h = $this->getHeader($eOperationMissing);

		if($eOperationMissing['vatDeductible'] > 0.0) {
			$h .= new ProofUi()->getDeductibleVatWarning(s("Cette écriture déduit {value} de TVA sans facture.", \util\TextUi::money($eOperationMissing['vatDeductible'])), $eOperationMissing['eOperationVat']);
		}

		if($isChange) {
			$h .= $form->openAjax(\structure\StructureUi::urlConnected('/proof/operationMissing:doUpdate'));
			$h .= $form->hidden('id', $eOperationMissing);
		} else {
			$h .= $form->openAjax(\structure\StructureUi::urlConnected('/proof/operationMissing:doCreate'));
			$h .= $form->hidden('hash', $eOperationMissing['hash']);
		}

			$h .= $form->dynamicGroup($eOperationMissing, 'reason*');
			$h .= $form->dynamicGroup($eOperationMissing, 'reasonText*');

			$h .= $form->group(content: $form->submit($isChange ? s("Enregistrer") : s("Marquer")));

		$h .= $form->close();

		return new \Panel(
			id: 'panel-proof-missing',
			title: s("Justificatif manquant"),
			body: $h
		);

	}

	protected function getHeader(OperationMissing $eOperationMissing): string {

		$cOperation = $eOperationMissing['cOperation'];
		$eOperation = $cOperation->first();

		$h = '<div class="util-block stick-xs">';
			$h .= '<dl class="util-presentation util-presentation-2">';
				$h .= '<dt>'.s("Date").'</dt>';
				$h .= '<dd>'.\util\DateUi::numeric($eOperation['date']).'</dd>';
				$h .= '<dt>'.s("Libellé").'</dt>';
				$h .= '<dd>'.encode($eOperation['description']).'</dd>';
				$h .= '<dt>'.s("Montant").'</dt>';
				$h .= '<dd>'.\util\TextUi::money($eOperationMissing['amount']).'</dd>';
				$h .= '<dt>'.p("Écriture comptable", "Écritures comptables", $cOperation->count()).'</dt>';
				$h .= '<dd>';

					$values = [];

					foreach($cOperation as $eOperation) {
						$values[] = encode($eOperation['accountLabel']).' · '.\util\TextUi::money($eOperation['amount']).' '.match($eOperation['type']) {
							\journal\Operation::DEBIT => s("au débit"),
							\journal\Operation::CREDIT => s("au crédit"),
						};
					}

					$h .= implode('<br />', $values);

				$h .= '</dd>';
			$h .= '</dl>';
		$h .= '</div>';

		return $h;

	}

	public static function p(string $property): \PropertyDescriber {

		$d = OperationMissing::model()->describer($property, [
			'reason' => s("Motif"),
			'reasonText' => s("Raison"),
		]);

		switch($property) {

			case 'reason' :
				$d->field = 'radio';
				$d->values = [
					OperationMissing::LOST => s("Perdu"),
					OperationMissing::NOT_RECEIVED => s("Pas reçu"),
					OperationMissing::OTHER => s("Autre"),
				];
				$d->attributes['columns'] = 3;
				$d->attributes['required'] = TRUE;
				$d->attributes['data-reason-other'] = OperationMissing::OTHER;
				$d->attributes['onchange'] = 'ProofMissing.changeReason(this)';
				break;

			case 'reasonText' :
				$d->group = fn(OperationMissing $e) => ($e['reason'] === OperationMissing::OTHER) ? [] : ['class' => 'hide'];
				break;

		}

		return $d;

	}

}
?>
