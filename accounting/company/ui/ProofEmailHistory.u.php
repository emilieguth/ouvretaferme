<?php
namespace company;

/**
 * L'écran du journal des e-mails reçus sur les adresses de dépôt, dans l'administration de Ouvretaferme. Il dit
 * pourquoi un e-mail n'est pas arrivé dans une structure, et l'expéditeur et la note de spam de ceux qui y sont
 * arrivés.
 */
class ProofEmailHistoryUi {

	const URL = '/company/admin/proofEmail';

	public function getSearchForm(\Search $search, array $counts): string {

		$form = new \util\FormUi();

		$h = $form->openAjax(self::URL, ['method' => 'get', 'class' => 'util-search']);

			$h .= $form->searchField($form->number('id', $search->get('id'), ['placeholder' => s("ID")]));

			$reasons = [];
			foreach($counts['reasons'] as $reason => $count) {
				$reasons[$reason] = s("{reason} · {value}", ['reason' => self::getReason($reason), 'value' => $count]);
			}

			$h .= $form->searchField($form->select('reason', $reasons, $search->get('reason'), ['placeholder' => s("Acceptés ou écartés")]));

			$h .= $form->searchSubmit(self::URL, $search->notEmpty(), $counts['total']);

		$h .= $form->close();

		return $h;

	}

	public function getList(\Collection $cProofEmailHistory, \Search $search, array $counts, int $page): string {

		if($counts['total'] === 0) {
			return \main\DesignUi::getBlockEmpty($search->notEmpty() ? s("Aucun e-mail ne correspond à cette recherche") : s("Aucun e-mail reçu"));
		}

		if($cProofEmailHistory->empty()) {
			return '<div class="util-empty">'.s("Aucun e-mail.").'</div>';
		}

		$h = '<table class="tr-even tr-hover">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th class="hide-sm-down">'.s("Reçu le").'</th>';
					$h .= '<th>'.s("Structure").'</th>';
					$h .= '<th class="hide-sm-down">'.s("Expéditeur").'</th>';
					$h .= '<th class="text-end">'.s("Note de spam").'</th>';
					$h .= '<th>'.s("Motif").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				// L'expéditeur et l'adresse visée sont le texte d'un tiers, qui choisit l'adresse et peut falsifier l'expéditeur : ni lien ni mailto
				foreach($cProofEmailHistory as $eProofEmailHistory) {

					$createdAt = \util\DateUi::numeric($eProofEmailHistory['createdAt'], \util\DateUi::DATE_HOUR_MINUTE);

					$h .= '<tr>';

						$h .= '<td class="td-min-content hide-sm-down">'.$createdAt.'</td>';

						$h .= '<td>';
							if($eProofEmailHistory['structure']->empty()) {
								$h .= '<span class="color-muted">'.s("Aucune structure").'</span>';
								$h .= '<div class="util-annotation hide-md-up">'.$createdAt.'</div>';
							} else {
								$h .= '<a href="/structure/admin/?id='.$eProofEmailHistory['structure']['id'].'"><b>'.\structure\StructureUi::getAdminName($eProofEmailHistory['structure']).'</b></a>';
								$h .= '<div class="util-annotation">'.s("#{value}", $eProofEmailHistory['structure']['id']).'<span class="hide-md-up"> · '.$createdAt.'</span></div>';
							}
							if($eProofEmailHistory['fromEmail'] !== NULL) {
								$h .= '<div class="util-annotation text-break hide-md-up">'.encode($eProofEmailHistory['fromEmail']).'</div>';
							}
							if($eProofEmailHistory['recipient'] !== NULL) {
								$h .= '<div class="util-annotation text-break hide-md-up">'.s("à {value}", encode($eProofEmailHistory['recipient'])).'</div>';
							}
						$h .= '</td>';

						$h .= '<td class="hide-sm-down text-break">';
							$h .= encode($eProofEmailHistory['fromEmail'] ?? '');
							if($eProofEmailHistory['recipient'] !== NULL) {
								$h .= '<div class="util-annotation">'.s("à {value}", encode($eProofEmailHistory['recipient'])).'</div>';
							}
						$h .= '</td>';

						$h .= '<td class="text-end">';
							$h .= ($eProofEmailHistory['spamScore'] === NULL) ? '' : \util\TextUi::number($eProofEmailHistory['spamScore'], 2);
						$h .= '</td>';

						$h .= '<td class="td-min-content">'.$this->getBadge($eProofEmailHistory['reason']).'</td>';

					$h .= '</tr>';

				}

			$h .= '</tbody>';

		$h .= '</table>';

		$h .= \util\TextUi::pagination($page, $counts['total'] / ProofEmailHistoryLib::PER_PAGE);

		return $h;

	}

	protected function getBadge(?string $reason): string {

		return match($reason) {
			NULL => '<span class="badge badge-success">'.self::getReason(ProofEmailHistoryLib::ACCEPTED).'</span>',
			ProofEmailHistory::SPAM => '<span class="badge badge-warning">'.self::getReason($reason).'</span>',
			ProofEmailHistory::UNKNOWN_ADDRESS, ProofEmailHistory::NO_RECIPIENT, ProofEmailHistory::CLOSED, ProofEmailHistory::NO_SENDER => '<span class="badge badge-danger">'.self::getReason($reason).'</span>',
		};

	}

	/**
	 * Le motif, et « accepté » qui n'en est pas un en base (`reason` vide).
	 */
	public static function getReason(string $reason): string {

		return match($reason) {
			ProofEmailHistoryLib::ACCEPTED => s("Accepté"),
			default => self::p('reason')->values[$reason],
		};

	}

	public static function p(string $property): \PropertyDescriber {

		$d = ProofEmailHistory::model()->describer($property, [
			'reason' => s("Motif"),
		]);

		switch($property) {

			case 'reason' :
				$d->values = [
					ProofEmailHistory::SPAM => s("Note de spam trop haute"),
					ProofEmailHistory::UNKNOWN_ADDRESS => s("Adresse inconnue"),
					ProofEmailHistory::NO_RECIPIENT => s("Aucune adresse de dépôt"),
					ProofEmailHistory::CLOSED => s("Structure sans justificatifs"),
					ProofEmailHistory::NO_SENDER => s("Sans expéditeur"),
				];
				break;

		}

		return $d;

	}

}
?>
