<?php
namespace company;

/**
 * L'écran du registre des justificatifs, dans l'administration de Ouvretaferme (R-153). Il montre ce qui
 * transite par les justificatifs du parc, sans rien en dire à la structure : aucun geste n'y écrit.
 */
class ProofRegisterUi {

	const URL = '/company/admin/proofRegister';
	const URL_PROOF = '/company/admin/proof';

	public function getSearchForm(\Search $search, array $counts): string {

		$form = new \util\FormUi();

		$h = $form->openAjax(self::URL, ['method' => 'get', 'class' => 'util-search']);

			$h .= $form->searchField($form->number('id', $search->get('id'), ['placeholder' => s("ID")]));

			$h .= $form->searchField($form->text('name', $search->get('name'), ['placeholder' => s("Nom de structure")]));

			$h .= $form->searchField($form->select('reading', [
				'read' => s("Lu"),
				'reading' => s("En lecture"),
				'unreadable' => s("Illisible"),
				'never' => s("Jamais lu"),
			], $search->get('reading'), ['placeholder' => s("Toutes les lectures")]));

			$outcomes = [];
			foreach($counts['outcomes'] as $outcome => $count) {
				$outcomes[$outcome] = s("{outcome} · {value}", ['outcome' => self::p('outcome')->values[$outcome], 'value' => \util\TextUi::number($count)]);
			}

			$h .= $form->searchField($form->select('outcome', $outcomes, $search->get('outcome'), ['placeholder' => s("Rapprochés ou non")]));

			$h .= $form->searchField($form->select('attachment', [
				'suggestion' => s("Suggestion acceptée · {value}", \util\TextUi::number($counts['attachments']['suggestion'])),
				'manual' => s("Rapprochement à la main · {value}", \util\TextUi::number($counts['attachments']['manual'])),
			], $search->get('attachment'), ['placeholder' => s("Toutes les origines")]));

			$fields = [];
			foreach($counts['corrected'] as $field => $count) {
				$fields[$field] = s("{field} · {value}", ['field' => self::getFieldName($field), 'value' => \util\TextUi::number($count)]);
			}

			$h .= $form->searchField($form->select('corrected', $fields, $search->get('corrected'), ['placeholder' => s("Tous les champs")]));

			$h .= $form->searchSubmit(self::URL, $search->notEmpty(), $counts['total']);

		$h .= $form->close();

		return $h;

	}

	public function getRegister(\Collection $cProofRegister, \Search $search, array $counts, int $page): string {

		if($counts['total'] === 0) {

			// La structure borne ce qui a été déposé, les autres filtres seulement ce qui en est vu
			return \main\DesignUi::getBlockEmpty($search->notEmpty(['id', 'name']) ? s("Aucun justificatif ne correspond à cette recherche") : s("Aucun justificatif déposé"));

		}

		$h = $this->getProgress($counts);

		if($cProofRegister->empty()) {
			$h .= '<div class="util-empty">'.s("Aucun justificatif.").'</div>';
			return $h;
		}

		$h .= $this->getList($cProofRegister);
		$h .= \util\TextUi::pagination($page, $counts['total'] / ProofRegisterLib::PER_PAGE);

		return $h;

	}

	/**
	 * La barre va du plus rassurant au plus urgent, et sa piste nue est ce qui n'a jamais été lu.
	 */
	protected function getProgress(array $counts): string {

		$h = '<div class="mb-2">';

			$h .= '<p class="mb-1">';

				$h .= p("{value} justificatif déposé par {structures}.", "{value} justificatifs déposés par {structures}.", $counts['total'], ['value' => \util\TextUi::number($counts['total']), 'structures' => $this->getStructures($counts['structures'])]);

				if($counts['readMedian'] !== NULL) {
					$h .= ' '.s("La moitié des justificatifs lus l'ont été en moins de {value}.", \util\DateUi::secondToDuration($counts['readMedian'], \util\DateUi::SHORT, 'HM'));
				}

			$h .= '</p>';

			$parts = [
				'read' => ['success', p("{value} lu", "{value} lus", $counts['read'], ['value' => \util\TextUi::number($counts['read'])])],
				'reading' => ['info', p("{value} en lecture", "{value} en lecture", $counts['reading'], ['value' => \util\TextUi::number($counts['reading'])])],
				'unreadable' => ['danger', p("{value} illisible", "{value} illisibles", $counts['unreadable'], ['value' => \util\TextUi::number($counts['unreadable'])])],
			];

			$h .= \main\DesignUi::getProgress(array_map(fn(string $part) => [$counts['percents'][$part], $parts[$part][0]], array_keys($parts)));

			$entries = [];
			foreach($parts as [$color, $label]) {
				$entries[] = \main\DesignUi::getLegendItem($label, \main\DesignUi::getLegendMark('bg-'.$color));
			}
			$entries[] = \main\DesignUi::getLegendItem(p("{value} jamais lu", "{value} jamais lus", $counts['never'], ['value' => \util\TextUi::number($counts['never'])]), \main\DesignUi::getLegendMark('bg-background-even'));
			$h .= \main\DesignUi::getLegend($entries, class: 'mt-1');

		$h .= '</div>';

		return $h;

	}

	protected function getStructures(int $structures): string {
		return p("{value} structure", "{value} structures", $structures, ['value' => \util\TextUi::number($structures)]);
	}

	/**
	 * Sans `util-overflow-*`, qui sortirait « Ouvrir » du champ sur un téléphone : les colonnes masquées
	 * suffisent, et la date avec ce qui en est fait passent sous la structure.
	 */
	protected function getList(\Collection $cProofRegister): string {

		\Asset::css('company', 'company.css');

		$h = '<table class="company-proof-register tr-even tr-hover">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th class="hide-sm-down">'.s("Déposé le").'</th>';
					$h .= '<th>'.s("Structure").'</th>';
					$h .= '<th class="hide-md-down">'.s("Par").'</th>';
					$h .= '<th class="hide-sm-down">'.s("Fichier").'</th>';
					$h .= '<th>'.s("Lecture").'</th>';
					$h .= '<th class="hide-md-down">'.s("Tiers").'</th>';
					$h .= '<th class="text-end">'.s("Montant").'</th>';
					$h .= '<th class="hide-sm-down">'.s("Corrigés à la main").'</th>';
					$h .= '<th class="hide-sm-down">'.s("Ce qui en est fait").'</th>';
					$h .= '<th></th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($cProofRegister as $eProofRegister) {

					$depositedAt = \util\DateUi::numeric($eProofRegister['depositedAt'], \util\DateUi::DATE_HOUR_MINUTE);
					$outcome = self::p('outcome')->values[$eProofRegister['outcome']];

					$h .= '<tr'.($eProofRegister['outcome'] === ProofRegister::DELETED ? ' class="company-proof-register-deleted"' : '').'>';

						$h .= '<td class="td-min-content hide-sm-down">'.$depositedAt.'</td>';

						$h .= '<td>';
							$h .= '<a href="/structure/admin/?id='.$eProofRegister['structure']['id'].'"><b>'.\structure\StructureUi::getAdminName($eProofRegister['structure']).'</b></a>';
							$h .= '<div class="util-annotation">'.s("#{structure} · justificatif {value}", ['structure' => $eProofRegister['structure']['id'], 'value' => $eProofRegister['proof']]).'</div>';
							$h .= '<div class="util-annotation hide-md-up">'.$depositedAt.' · '.$outcome.'</div>';
						$h .= '</td>';

						$h .= '<td class="td-min-content hide-md-down">'.($eProofRegister['depositedBy']->empty() ? \util\TextUi::none() : \user\UserUi::name($eProofRegister['depositedBy'])).'</td>';

						$h .= '<td class="td-min-content hide-sm-down">';
							$h .= \Asset::icon(\proof\ProofUi::getIconName($eProofRegister['type'], $eProofRegister['files'])).' '.self::p('type')->values[$eProofRegister['type']];
							$h .= '<div class="util-annotation">';
								$h .= ($eProofRegister['erasedAt'] === NULL) ? \proof\ProofUi::getWeight($eProofRegister['size']) : s("fichier effacé le {value}", \util\DateUi::numeric($eProofRegister['erasedAt'], \util\DateUi::DATE));
							$h .= '</div>';
						$h .= '</td>';

						$h .= '<td>';
							$h .= $this->getReading($eProofRegister);
						$h .= '</td>';

						$h .= '<td class="hide-md-down">';
							if($eProofRegister->isCashMovement()) {
								$h .= \proof\ProofUi::p('nature')->values[$eProofRegister['nature']];
							} else if($eProofRegister['thirdPartyName'] === NULL) {
								$h .= '<span class="color-muted">'.s("Tiers non identifié").'</span>';
							} else {
								$h .= encode($eProofRegister['thirdPartyName']);
							}
						$h .= '</td>';

						$h .= '<td class="text-end td-min-content">';
							if($eProofRegister['amount'] !== NULL) {
								$h .= \util\TextUi::money($eProofRegister['amount'], $eProofRegister->getCurrency());
							} else if($eProofRegister['reading'] !== ProofRegister::READING) {
								$h .= \util\TextUi::none();
							}
						$h .= '</td>';

						$h .= '<td class="font-sm hide-sm-down">'.$this->getCorrected($eProofRegister['corrected']).'</td>';
						$h .= '<td class="td-min-content hide-sm-down">';
							$h .= $outcome;
							if($eProofRegister['suggestionAccepted']) {
								$h .= '<div class="util-annotation">'.s("suggestion acceptée").'</div>';
							}
						$h .= '</td>';

						$h .= '<td class="td-min-content">';
							$h .= '<a href="'.self::urlProof($eProofRegister).'" class="btn btn-xs btn-outline-primary">'.s("Ouvrir").'</a>';
						$h .= '</td>';

					$h .= '</tr>';

				}

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	protected function getReading(ProofRegister $eProofRegister): string {

		$h = match($eProofRegister['reading']) {
			ProofRegister::READ => '<span class="badge badge-success">'.s("Lu").'</span>',
			ProofRegister::READING => '<span class="badge badge-info">'.s("En lecture").'</span>',
			ProofRegister::UNREADABLE => '<span class="badge badge-danger">'.s("Illisible").'</span>',
			NULL => '<span class="badge badge-neutral">'.s("Jamais lu").'</span>',
		};

		if(
			$eProofRegister['reading'] === ProofRegister::READ and
			$eProofRegister['readDelay'] !== NULL and
			$eProofRegister['readDelay'] >= 0
		) {
			$h .= '<div class="util-annotation">';
				$h .= ($eProofRegister['readDelay'] < 60) ? s("en moins d'une minute") : s("en {value}", \util\DateUi::secondToDuration($eProofRegister['readDelay'], \util\DateUi::SHORT, 'HM'));
			$h .= '</div>';
		}

		return $h;

	}

	/**
	 * « Montant et date corrigés » : les champs corrigés à la main dont la valeur lue n'est plus celle
	 * d'aujourd'hui.
	 */
	protected function getCorrected(\Set $corrected): string {

		$fields = [];

		foreach(ProofRegisterLib::CORRECTED as $field => $bit) {
			if($corrected->value($bit)) {
				$fields[] = self::getFieldName($field);
			}
		}

		if($fields === []) {
			return '';
		}

		$last = array_pop($fields);

		return ($fields === []) ?
			s("{value} corrigé", $last) :
			s("{list} et {value} corrigés", ['list' => implode(', ', $fields), 'value' => mb_strtolower($last)]);

	}

	protected static function getFieldName(string $field): string {

		return match($field) {
			'amount' => s("Montant"),
			'date' => s("Date"),
			'number' => s("Référence"),
			'direction' => s("Sens"),
			'siren' => s("SIREN"),
			'currency' => s("Devise"),
		};

	}

	/**
	 * La fiche d'un justificatif (R-154) : aucun lien vers un écran de la structure (R-158), et un seul
	 * geste, la relance de la lecture, que `$readAgainRefusal` interdit en disant pourquoi
	 * (`\proof\ReadLib::getAgainRefusal()`, NULL quand le bouton se montre). Sans détail à lire, seul le
	 * résumé du registre se montre, et la phrase dit pourquoi (CL-66, CL-67).
	 */
	public function getProof(ProofRegister $eProofRegister, \proof\Proof $eProof, array $values, ?string $readAgainRefusal, bool $readable, string $origin): string {

		// L'aperçu prend les règles de la colonne de côté de la fiche de la structure
		\Asset::css('proof', 'proof.css');

		$h = \main\DesignUi::getPageHeader(
			title: \structure\StructureUi::getAdminName($eProofRegister['structure']),
			context: s("#{structure} · justificatif {value}", ['structure' => $eProofRegister['structure']['id'], 'value' => $eProofRegister['proof']]),
			back: $origin,
			tools: ($eProof->notEmpty() and $readAgainRefusal === NULL) ? '<a data-ajax="'.self::URL_PROOF.':doReadAgain" post-id="'.$eProofRegister['id'].'" class="btn btn-primary" data-confirm="'.s("Relancer la lecture de ce justificatif ?").'">'.\Asset::icon('arrow-repeat').' '.s("Relancer la lecture").'</a>' : ''
		);

		if($eProof->empty()) {

			$h .= '<div class="util-block-info">';
				$h .= $readable ?
					s("Ce justificatif n'existe plus dans la base de la structure. Le registre n'en garde que ce résumé.") :
					s("La base de {value} n'est pas à jour, le détail ne peut pas s'y lire. Le registre n'en garde que ce résumé.", encode($eProofRegister['structure']['name']));
			$h .= '</div>';

			$h .= '<dl class="util-presentation util-presentation-1">';
				$h .= '<dt>'.self::p('type')->label.'</dt>';
				$h .= '<dd>'.\Asset::icon(\proof\ProofUi::getIconName($eProofRegister['type'], $eProofRegister['files'])).' '.s("{type}, {weight}", ['type' => self::p('type')->values[$eProofRegister['type']], 'weight' => \proof\ProofUi::getWeight($eProofRegister['size'])]).'</dd>';
				$h .= '<dt>'.self::p('reading')->label.'</dt>';
				$h .= '<dd>'.$this->getReading($eProofRegister).'</dd>';
				$h .= $this->getDates($eProofRegister, $eProof);
			$h .= '</dl>';

			return $h;

		}

		$content = '<h3>'.s("Lecture").'</h3>';

		if($readAgainRefusal !== NULL) {
			$content .= '<p class="color-muted">'.\proof\AlertUi::getError('Proof::readAgain.'.$readAgainRefusal).'</p>';
		}

		$content .= $this->getReadingValues($eProof, $values);
		$content .= $this->getLinks($eProof);
		$content .= '<h3 class="mt-2">'.s("Dates").'</h3>';
		$content .= '<dl class="util-presentation util-presentation-1">'.$this->getDates($eProofRegister, $eProof).'</dl>';

		$h .= \main\DesignUi::getLayoutAside($content, $this->getFiles($eProofRegister, $eProof), NULL, sideAttributes: ['data-proof-side' => '']);

		return $h;

	}

	/**
	 * Lu, puis aujourd'hui. Une valeur que la structure a changée se lit barrée avant la nouvelle, en
	 * gras ; « corrigé à la main » suit `edited`, qui protège la valeur d'une relecture, même quand elle
	 * est restée celle qui avait été lue.
	 */
	protected function getReadingValues(\proof\Proof $eProof, array $values): string {

		$h = '<table class="tr-even">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Champ").'</th>';
					$h .= '<th>'.s("Lu").'</th>';
					$h .= '<th>'.s("Aujourd'hui").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($values as $property => $value) {

					// Comme sur la fiche de la structure (`ProofUi::getPresentation()`), le reste à régler ne se
					// montre que posé : la lecture ne l'écrit que pour une pièce qui déduit un acompte
					if(
						$property === 'amountDueForPayment' and
						($value['current'] === NULL or $eProof->hasNatureProperty('amountDueForPayment') === FALSE)
					) {
						continue;
					}

					$read = $value['known'] ? $this->getValue($eProof, $property, $value['read']) : \util\TextUi::none();
					$current = $this->getValue($eProof, $property, $value['current']);

					$changed = ($value['changed'] and $value['read'] !== NULL);

					$h .= '<tr>';
						$h .= '<td>'.self::getProofFieldName($property).'</td>';
						// `<s>` et non util-strikethrough : la TVA lue tient sur une ligne par taux (getVat()), et le
						// trait unique du composant passerait entre elles.
						$h .= '<td>'.($changed ? '<s class="color-muted">'.$read.'</s>' : $read).'</td>';
						$h .= '<td>';
							$h .= $changed ? '<b>'.$current.'</b>' : $current;
							if($value['edited']) {
								$h .= '<div class="util-annotation">'.s("corrigé à la main").'</div>';
							}
						$h .= '</td>';
					$h .= '</tr>';

				}

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	protected function getValue(\proof\Proof $eProof, string $property, mixed $value): string {

		if($value === NULL) {
			return '';
		}

		return match($property) {
			'direction' => \proof\ProofUi::p('direction')->values[$value],
			'date', 'dueDate' => \util\DateUi::numeric($value, \util\DateUi::DATE),
			'amount', 'amountDueForPayment' => \util\TextUi::money($value, $eProof->getCurrency()),
			'vatByRate' => $this->getVat($eProof, $value),
			'thirdParty' => $value->empty() ? '' : encode($value['name']),
			'thirdPartyName', 'siren', 'vatNumber', 'number', 'currency' => encode($value),
		};

	}

	protected function getVat(\proof\Proof $eProof, array $vatByRate): string {

		if(count($vatByRate) === 1) {
			return \util\TextUi::money($vatByRate[0]['amount'], $eProof->getCurrency());
		}

		$lines = [];

		foreach($vatByRate as $rate) {
			$lines[] = s("{amount} à {rate} %", ['amount' => \util\TextUi::money($rate['amount'], $eProof->getCurrency()), 'rate' => \util\TextUi::number($rate['rate'])]);
		}

		return implode('<br/>', $lines);

	}

	protected static function getProofFieldName(string $property): string {

		return match($property) {
			'direction' => s("Sens"),
			'thirdPartyName' => s("Tiers lu"),
			'siren' => s("SIREN"),
			'vatNumber' => s("Numéro de TVA"),
			'number' => s("Référence"),
			'date' => s("Date"),
			'dueDate' => s("Échéance"),
			'amount' => s("Montant TTC"),
			'vatByRate' => s("dont TVA"),
			'amountDueForPayment' => s("Reste à régler"),
			'currency' => s("Devise"),
			'thirdParty' => s("Tiers reconnu"),
		};

	}

	/**
	 * La forme de `ProofUi::getLinks()`, sans la roue : l'administration ne détache rien. Les
	 * suggestions entrent dans le même tableau, leur état en badge.
	 */
	protected function getLinks(\proof\Proof $eProof): string {

		$state = $eProof['cSuggestion']->notEmpty();

		// Une proposition acceptée est le rattachement qu'elle a fait : son badge va sur la ligne du lien
		$accepted = [];

		foreach($eProof['cSuggestion'] as $eSuggestion) {

			if($eSuggestion['status'] === \proof\Suggestion::ACCEPTED) {
				$accepted[] = match($eSuggestion['source']) {
					\proof\Suggestion::CASHFLOW => 'cashflow-'.$eSuggestion['cashflow']['id'],
					\proof\Suggestion::CASH => 'cash-'.$eSuggestion['cash']['id'],
					\proof\Suggestion::OPERATION => 'hash-'.$eSuggestion['hash'],
				};
			}

		}

		$getBadge = fn(string $target): ?string => in_array($target, $accepted, TRUE) ? '<span class="badge badge-success">'.s("Acceptée").'</span>' : ($state ? '' : NULL);

		$rows = '';

		foreach($eProof['cProofCashflow'] as $eProofCashflow) {
			$eCashflow = $eProofCashflow['cashflow'];
			$rows .= $this->getLinkRow($eCashflow['date'], 'bank', encode($eCashflow->getMemo()), $eCashflow['amount'], $getBadge('cashflow-'.$eCashflow['id']));
		}

		foreach($eProof['cProofCash'] as $eProofCash) {
			$eCash = $eProofCash['cash'];
			$rows .= $this->getLinkRow($eCash['date'], 'cash-coin', $this->getCashLabel($eCash), $eCash->getSignedAmountIncludingVat(), $getBadge('cash-'.$eCash['id']));
		}

		foreach($eProof['cProofOperation'] as $eProofOperation) {
			$eOperation = $eProofOperation['eOperation'];
			$rows .= $this->getLinkRow($eOperation['date'], 'journal-bookmark', encode($eProofOperation['description']), $eOperation['amount'], $getBadge('hash-'.$eProofOperation['hash']));
		}

		foreach($eProof['cProofAsset'] as $eProofAsset) {
			$rows .= $this->getLinkRow(NULL, 'house-door', s("Immobilisation {value}", encode($eProofAsset['asset']['description'])), NULL, $state ? '' : NULL);
		}

		foreach($eProof['cSuggestion'] as $eSuggestion) {

			if($eSuggestion['status'] === \proof\Suggestion::ACCEPTED) {
				continue;
			}

			$badge = match($eSuggestion['status']) {
				\proof\Suggestion::PROPOSED => '<span class="badge badge-accounting">'.s("Proposée").'</span>',
				\proof\Suggestion::REJECTED => '<span class="badge badge-neutral">'.s("Refusée").'</span>',
			};

			$rows .= match($eSuggestion['source']) {
				\proof\Suggestion::CASHFLOW => $this->getLinkRow($eSuggestion['cashflow']['date'], 'bank', encode($eSuggestion['cashflow']->getMemo()), $eSuggestion['cashflow']['amount'], $badge),
				\proof\Suggestion::CASH => $this->getLinkRow($eSuggestion['cash']['date'], 'cash-coin', $this->getCashLabel($eSuggestion['cash']), $eSuggestion['cash']->getSignedAmountIncludingVat(), $badge),
				\proof\Suggestion::OPERATION => $this->getLinkRow($eSuggestion['eOperation']['date'], 'journal-bookmark', encode($eSuggestion['eOperation']['description']), $eSuggestion['eOperation']['signedAmount'], $badge),
			};

		}

		$h = '<h3 class="mt-2">'.s("Rapprochements").'</h3>';

		$h .= '<div class="util-block-info">';
			if($eProof['linked'] === 0) {
				$h .= s("Ce justificatif n'est rapproché d'aucune opération.");
			} else if($eProof['cProofAsset']->notEmpty()) {
				$h .= p("Ce justificatif a <b>{value}</b> rapprochement.", "Ce justificatif a <b>{value}</b> rapprochements.", $eProof['linked']);
			} else {
				$h .= p("Ce justificatif est rapproché de <b>{value}</b> opération.", "Ce justificatif est rapproché de <b>{value}</b> opérations.", $eProof['linked']);
			}
		$h .= '</div>';

		if($rows === '') {
			return $h;
		}

		$h .= '<table class="tr-even">';
			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th class="hide-sm-down">'.s("Date").'</th>';
					$h .= '<th>'.s("Opération").'</th>';
					$h .= '<th class="text-end">'.s("Montant").'</th>';
					if($state) {
						$h .= '<th>'.s("État").'</th>';
					}
				$h .= '</tr>';
			$h .= '</thead>';
			$h .= '<tbody>';

				$h .= $rows;

				if($eProof['amountLinked'] !== NULL) {
					$h .= '<tr class="tr-bold">';
						$h .= '<td class="hide-sm-down"></td>';
						$h .= '<td class="text-end">'.($eProof['cProofOperation']->empty() ? s("Total") : s("Total hors écritures")).'</td>';
						$h .= '<td class="text-end td-min-content">'.\util\TextUi::money($eProof['amountLinked']).'</td>';
						if($state) {
							$h .= '<td></td>';
						}
					$h .= '</tr>';
				}

			$h .= '</tbody>';
		$h .= '</table>';

		return $h;

	}

	/**
	 * `$state` est NULL quand le tableau n'a pas de colonne d'état.
	 */
	protected function getLinkRow(?string $date, string $icon, string $label, ?float $amount, ?string $state): string {

		$date = ($date === NULL) ? '' : \util\DateUi::numeric($date, \util\DateUi::DATE);

		$h = '<tr>';
			$h .= '<td class="td-min-content hide-sm-down">'.$date.'</td>';
			$h .= '<td>';
				$h .= '<span class="badge badge-accounting">'.\Asset::icon($icon).'</span> '.$label;
				if($date !== '') {
					$h .= '<div class="util-annotation hide-md-up">'.$date.'</div>';
				}
			$h .= '</td>';
			$h .= '<td class="text-end td-min-content">'.(($amount === NULL) ? '' : \util\TextUi::money($amount)).'</td>';
			if($state !== NULL) {
				$h .= '<td class="td-min-content">'.$state.'</td>';
			}
		$h .= '</tr>';

		return $h;

	}

	protected function getCashLabel(\cash\Cash $eCash): string {

		if($eCash['description'] !== NULL and $eCash['description'] !== '') {
			return encode($eCash['description']);
		}

		return \cash\CashUi::getText($eCash['source'], $eCash['type'], date: $eCash['date']);

	}

	/**
	 * Les dates de la vie du justificatif, tenues par le registre, sauf celle de la suggestion, qui ne
	 * se lit que dans la base de la structure. Une date absente ne s'écrit pas.
	 */
	protected function getDates(ProofRegister $eProofRegister, \proof\Proof $eProof): string {

		$date = fn(string $value) => s("le {value}", \util\DateUi::numeric($value, \util\DateUi::DATE_HOUR_MINUTE));

		$dates = [];

		$dates[s("Déposé")] = $eProofRegister['depositedBy']->empty() ?
			$date($eProofRegister['depositedAt']) :
			s("le {date} par {user}", ['date' => \util\DateUi::numeric($eProofRegister['depositedAt'], \util\DateUi::DATE_HOUR_MINUTE), 'user' => \user\UserUi::name($eProofRegister['depositedBy'])]);

		// Le schéma permet un justificatif lu sans date de lecture (`proof.yml`, `readAt`)
		if(
			$eProofRegister['reading'] === ProofRegister::READ and
			$eProofRegister['readAt'] !== NULL
		) {
			$dates[s("Lu")] = $date($eProofRegister['readAt']);
		}

		if($eProof->notEmpty() and $eProof['suggestedAt'] !== NULL) {
			$dates[s("Suggestion proposée")] = $date($eProof['suggestedAt']);
		}

		if($eProofRegister['attachedAt'] !== NULL) {
			$dates[s("Rapproché")] = $date($eProofRegister['attachedAt']);
		}

		if(
			in_array($eProofRegister['outcome'], [ProofRegister::DISCARDED, ProofRegister::DUPLICATE]) and
			$eProofRegister['outcomeAt'] !== NULL
		) {
			$dates[s("Écarté")] = $date($eProofRegister['outcomeAt']);
		}

		if($eProofRegister['erasedAt'] !== NULL) {
			$dates[s("Fichier effacé")] = $date($eProofRegister['erasedAt']);
		}

		if($eProofRegister['deletedAt'] !== NULL) {
			$dates[s("Supprimé")] = $date($eProofRegister['deletedAt']);
		}

		$h = '';

		foreach($dates as $label => $value) {
			$h .= '<dt>'.$label.'</dt>';
			$h .= '<dd>'.$value.'</dd>';
		}

		return $h;

	}

	/**
	 * Toutes les pages (R-156), servies par la fiche et non par les adresses de la structure (R-158).
	 * Un PDF s'affiche dans une `iframe`, une photo en grand puis ses pages en vignettes, chacune
	 * s'ouvrant seule. Un fichier effacé laisse sa place, à la même forme, avec sa date (CL-59).
	 */
	protected function getFiles(ProofRegister $eProofRegister, \proof\Proof $eProof): string {

		$kind = match($eProof['type']) {
			\proof\Proof::PDF => 'util-preview-pdf',
			\proof\Proof::JPEG, \proof\Proof::PNG => 'util-preview-photo',
		};

		if($eProof->isErased()) {

			$h = '<div class="util-preview '.$kind.' util-preview-erased">';
				$h .= '<div class="util-empty"><p>'.s("Fichier effacé le {date}", ['date' => \util\DateUi::numeric($eProof['erasedAt'], \util\DateUi::DATE)]).'</p></div>';
			$h .= '</div>';

			return $h;

		}

		$eFileFirst = $eProof['cFile']->first();

		if($eProof['type'] === \proof\Proof::PDF) {
			$h = '<div class="util-preview util-preview-pdf">';
				$h .= '<iframe src="'.self::urlFile($eProofRegister, $eFileFirst).'"></iframe>';
			$h .= '</div>';
		} else {
			$h = '<a href="'.self::urlFile($eProofRegister, $eFileFirst).'" target="_blank" class="util-preview util-preview-photo proof-pages-open">';
				$h .= '<img src="'.self::urlFile($eProofRegister, $eFileFirst).'" alt="'.encode($eProof['fileName']).'"/>';
			$h .= '</a>';
		}

		$weight = \proof\ProofUi::getWeight($eProof['size']);

		if($eProof['files'] > 1) {
			$weight = \proof\ProofUi::getPages($eProof['files']).' · '.$weight;
		}

		$h .= '<p class="mt-1 proof-download">';
			$h .= '<a href="'.self::urlFile($eProofRegister, $eFileFirst).'" target="_blank" class="proof-name">'.\Asset::icon('box-arrow-up-right').' '.encode($eProof['fileName']).'</a> ';
			$h .= '<span class="color-muted">'.$weight.'</span>';
		$h .= '</p>';

		if($eProof['files'] > 1) {

			$pages = '';

			foreach($eProof['cFile'] as $eFile) {
				$pages .= \main\DesignUi::getPreviewsItem('<img src="'.self::urlFile($eProofRegister, $eFile).'" alt=""/>', s("Page {value}", $eFile['position']), url: self::urlFile($eProofRegister, $eFile));
			}

			$h .= \main\DesignUi::getPreviews($pages, class: 'mt-1');

		}

		return $h;

	}

	public static function urlProof(ProofRegister $eProofRegister): string {
		return self::URL_PROOF.'?id='.$eProofRegister['id'].'&origin='.urlencode(LIME_REQUEST);
	}

	public static function urlFile(ProofRegister $eProofRegister, \proof\File $eFile): string {
		return self::URL_PROOF.':file?id='.$eProofRegister['id'].'&file='.$eFile['id'];
	}

	public static function p(string $property): \PropertyDescriber {

		$d = ProofRegister::model()->describer($property, [
			'type' => s("Fichier"),
			'reading' => s("Lecture"),
			'outcome' => s("Ce qui en est fait"),
		]);

		switch($property) {

			case 'type' :
				$d->values = [
					ProofRegister::PDF => s("PDF"),
					ProofRegister::JPEG => s("JPEG"),
					ProofRegister::PNG => s("PNG"),
				];
				break;

			case 'outcome' :
				$d->values = [
					ProofRegister::TO_ATTACH => s("À rapprocher"),
					ProofRegister::SUGGESTED => s("Suggestion proposée"),
					ProofRegister::SUGGESTION_REJECTED => s("Suggestion refusée"),
					ProofRegister::CASHFLOW => s("Opération bancaire"),
					ProofRegister::CASH => s("Ligne de caisse"),
					ProofRegister::OPERATION => s("Écriture"),
					ProofRegister::INVOICING => s("Facture électronique"),
					ProofRegister::DUPLICATE => s("Doublon écarté"),
					ProofRegister::DISCARDED => s("Écarté"),
					ProofRegister::DELETED => s("Supprimé"),
				];
				break;

		}

		return $d;

	}

}
?>
