<?php
namespace preaccounting;

Class ReconciliateUi {

	/** Les critères de la feuille, les deux qui se lisent en valeurs d'abord, comme sur la planche du lot pj-mobile. */
	const array SHEET_REASONS = [Suggestion::AMOUNT, Suggestion::DATE, Suggestion::THIRD_PARTY, Suggestion::REFERENCE, Suggestion::PAYMENT_METHOD];

	public function __construct() {
		\Asset::css('preaccounting', 'reconciliate.css');
		\Asset::js('preaccounting', 'reconciliate.js');
	}

	/**
	 * La page des rapprochements (PU-1), pivot sur l'opération bancaire et sur la ligne de caisse, dans
	 * l'ordre de `ReconciliateLib::getWaiting()`. Une opération ne paraît qu'une fois (PU-2), sous l'indice de
	 * sa meilleure proposition, et chacun de ses documents garde ses gestes : une facture et un justificatif
	 * du même achat se rapprochent l'un après l'autre. Les opérations bancaires n'ont pas de titre de section,
	 * le titre de la page les nomme ; les lignes de caisse, qui n'en sont pas, ont le leur. Sans justificatifs,
	 * la page reste celle des seules factures (PU-7), sans cahier de caisse.
	 *
	 * Un seul balisage, une table par section : table dès 768 px, cartes du socle au téléphone, comme la liste
	 * des factures. La page n'a qu'une feuille, que `Reconciliate.openSheet()` remplit depuis le `<template>` du rang touché.
	 */
	public function list(\structure\Structure $eStructure, \Collection $cCashflow, \Collection $cCash, int $nInvoicing): string {

		$h = '';

		if($nInvoicing > 0) {
			$h .= '<div class="util-block-info">';
			$h .= \Asset::image('main', 'facturation-electronique-logo.png', ['class' => 'util-block-icon', 'style' => 'padding: 0.25rem;background-color: #fff1; border-radius: var(--radius);']);
				$h .= p(
					"{value} facture est reliée à une facture électronique. En la rapprochant, l'encaissement du montant indiqué sera automatiquement envoyé sur la plateforme agréée et votre client en sera informé.",
					"{value} factures sont reliées à une facture électronique. En les rapprochant, les factures seront automatiquement enregistrées <b>Encaissées</b> sur la plateforme agréée et votre client en sera informé.",
					$nInvoicing,
				);
			$h .= '</div>';
		}

		// Une barre pour les deux sections : elle additionne les cases cochées de toute la page, et non de la seule table du rang
		$h .= '<div class="reconciliate-list" data-batch="#batch-reconciliate">';

			if($eStructure->canProof()) {

				if($cCashflow->notEmpty()) {
					$h .= $this->getTable($eStructure, $cCashflow);
				}

				if($cCash->notEmpty()) {
					$h .= '<h3 class="mt-2 mb-1">'.s("Cahiers de caisse").' '.\main\DesignUi::getCounter($cCash->count()).'</h3>';
					$h .= $this->getTable($eStructure, $cCash);
				}

			} else {
				$h .= $this->getTable($eStructure, $cCashflow);
			}

		$h .= '</div>';

		$h .= '<div class="util-sheet" id="reconciliate-sheet" hidden>';
			$h .= '<div class="util-sheet-scrim" onclick="Reconciliate.closeSheet()"></div>';
			$h .= '<div class="util-sheet-panel" tabindex="-1"></div>';
		$h .= '</div>';

		$h .= $this->getBatch($eStructure);

		return $h;

	}

	/**
	 * Les opérations d'une section, un `tbody` par indice sous sa tête, qui porte la case du groupe : elle ne
	 * coche que les rangs de son `tbody`.
	 */
	protected function getTable(\structure\Structure $eStructure, \Collection $cElement): string {

		$groups = [];

		foreach($cElement as $eElement) {
			$groups[$eElement['reconciliateConfidence']][] = $eElement;
		}

		$h = '<table class="tr-even util-table-stack util-list-cards util-list-cards-check reconciliate-list-table">';

			$h .= '<thead class="thead-sticky">';
				$h .= '<tr>';
					$h .= '<th class="td-checkbox"></th>';
					$h .= '<th class="util-table-stack-table-only">'.\Asset::icon('calendar-range').' '.s("Date").'</th>';
					$h .= '<th>'.s("Tiers").'</th>';
					$h .= '<th># '.s("Référence").'</th>';
					$h .= '<th class="td-min-content text-end t-highlight">'.s("Montant (€)").'</th>';
					$h .= '<th class="util-table-stack-card-only"></th>';
					// L'indice redit le titre du groupe : sa colonne attend 1600 px, pour que le tiers et la référence aient la place
					$h .= '<th class="text-center util-table-stack-table-only hide-xl-down">'.s("Confiance").'</th>';
					foreach(\proof\ProofUi::SUGGESTION_REASONS as $bit) {
						$h .= '<th class="td-min-content util-table-stack-table-only">'.self::getReasonIcon($bit).'</th>';
					}
					$h .= '<th class="util-table-stack-card-only"></th>';
				$h .= '</tr>';
			$h .= '</thead>';

			foreach($groups as $confidence => $elements) {

				$h .= '<tbody>';

					// La case dans sa cellule td-checkbox : au bureau elle tombe dans la colonne des cases, et en carte
					// util-table-stack-title-check la garde en tête de la ligne du titre, dans l'axe des cases des rangs
					// (util-list-cards-check). La colonne du montant reste surlignée au bureau.
					$h .= '<tr class="tr-title util-table-stack-title-inline util-table-stack-title-check">';
						$h .= '<td class="td-checkbox"><label>'.$this->getGroupCheckbox().'</label></td>';
						$h .= '<td colspan="3">'.s("Indice de confiance {value}", '<span class="color-'.self::confidenceClass($confidence).' reconciliate-group-confidence">'.\Asset::icon($confidence.'-circle-fill').'</span>').'</td>';
						$h .= '<td class="t-highlight util-table-stack-table-only"></td>';
						$h .= '<td class="util-table-stack-table-only" colspan="'.(3 + count(\proof\ProofUi::SUGGESTION_REASONS)).'"></td>';
					$h .= '</tr>';

					foreach($elements as $eElement) {
						$h .= $this->getRow($eStructure, $eElement);
					}

				$h .= '</tbody>';

			}

		$h .= '</table>';

		return $h;

	}

	/** L'icône qui nomme un critère en tête de sa colonne, dans l'ordre de `\proof\ProofUi::SUGGESTION_REASONS`. */
	protected static function getReasonIcon(int $bit): string {

		return match($bit) {
			Suggestion::DATE => \Asset::icon('calendar-range'),
			Suggestion::THIRD_PARTY => \Asset::icon('person'),
			Suggestion::REFERENCE => '#',
			Suggestion::AMOUNT => \Asset::icon('currency-euro'),
			Suggestion::PAYMENT_METHOD => \Asset::icon('wallet2'),
		};

	}

	/**
	 * Une opération et le seul document que la répartition lui donne, en un rang. La carte en garde deux
	 * rangées, le tiers et le montant, puis la pièce et l'opération, et sa feuille le reste ; la table garde
	 * les colonnes du bureau, le document au-dessus de son opération dans chaque cellule, le mode de
	 * règlement et les gestes sous l'opération. Le rang porte l'ancre où mène la marque des listes.
	 */
	protected function getRow(\structure\Structure $eStructure, \bank\Cashflow|\cash\Cash $eElement): string {

		$document = $this->getDocument($eStructure, $eElement);

		$h = '<tr id="'.self::getAnchor($eElement).'" class="util-table-stack-lead">';

			$h .= '<td class="td-checkbox util-table-stack-lead-cell"><label>'.$this->getCheckbox($eElement).'</label></td>';

			$h .= '<td class="util-table-stack-table-only">';
				$h .= '<div class="reconciliate-document">'.(($document['date'] === NULL) ? self::getDocumentMissing($document) : \util\DateUi::numeric($document['date'])).'</div>';
				$h .= '<div>'.\util\DateUi::numeric($eElement['date']).'</div>';
			$h .= '</td>';

			$h .= '<td>';
				$h .= '<span class="util-list-subject util-table-stack-card-only">'.$document['thirdParty'].'</span>';
				$h .= '<div class="util-table-stack-table-only">';
					$h .= '<div class="reconciliate-badge-container reconciliate-document">'.$document['thirdPartyBadge'].'</div>';
					$h .= '<div class="reconciliate-badge-container">'.$this->getOperationBadge($eStructure, $eElement).'</div>';
					if($document['form'] !== '') {
						$h .= '<div class="mt-1">'.$document['form'].'</div>';
					}
					$h .= '<div class="flex-buttons mt-1">'.$this->getGestureButtons($document['gestures']).'</div>';
				$h .= '</div>';
			$h .= '</td>';

			$h .= '<td class="util-table-stack-block reconciliate-reference">';
				$h .= '<div class="util-table-stack-card-only util-annotation">'.\Asset::icon($document['icon']).' '.$document['reference'].'</div>';
				$h .= '<div class="util-table-stack-table-only reconciliate-document">'.$document['referenceLink'].'</div>';
			$h .= '</td>';

			// Sans montant lu, la table prend le tiret, vide tant que la lecture court, et la carte ne montre aucun montant. La
			// table montre la pièce au-dessus de l'opération et dit l'unité dans l'en-tête de la colonne ; la carte, sans
			// en-tête, garde l'unité sur sa valeur et montre le montant de l'opération, celui que la barre de sélection additionne.
			$h .= '<td class="text-end t-highlight util-table-stack-action">';
				$h .= '<b class="reconciliate-document">';
					if($document['amount'] !== NULL) {
						if($document['amountGap']) {
							$h .= '<span class="color-warning">'.\Asset::icon('exclamation-triangle').'</span> ';
						}
						$h .= '<span class="util-table-stack-card-only">'.\util\TextUi::money($eElement['reconciliateAmount']).'</span>';
						$h .= '<span class="util-table-stack-table-only">'.\util\TextUi::number($document['amount'], 2).'</span>';
					} else {
						$h .= '<span class="util-table-stack-table-only">'.self::getDocumentMissing($document).'</span>';
					}
				$h .= '</b>';
				// La carte ne montre que l'opération : l'écart, que seule une proposition de facture porte, se lit au montant
				// de la facture, sous elle
				if(
					$document['amount'] !== NULL and
					$document['amountGap']
				) {
					$h .= '<div class="util-annotation util-table-stack-card-only">'.s("Facture {amount}", ['amount' => \util\TextUi::money($document['amount'])]).'</div>';
				}
				if($document['amountDue'] !== NULL) {
					$h .= '<div class="util-annotation util-table-stack-table-only">'.s("Reste à régler {amount}", ['amount' => \util\TextUi::money($document['amountDue'])]).'</div>';
				}
				$h .= '<div class="util-table-stack-table-only">'.\util\TextUi::number($eElement['reconciliateAmount'], 2).'</div>';
			$h .= '</td>';

			$h .= '<td class="util-table-stack-block util-table-stack-card-only util-annotation util-text-ellipsis">'.$this->getOperationLine($eElement).'</td>';

			$h .= '<td class="text-center td-vertical-align-top util-table-stack-table-only hide-xl-down">'.$this->confidence($document['confidence']).'</td>';

			foreach(\proof\ProofUi::SUGGESTION_REASONS as $bit) {
				$h .= '<td class="td-min-content td-vertical-align-top util-table-stack-table-only">'.$document['reasons'][$bit].'</td>';
			}

			$h .= \main\DesignUi::getListSwipe($this->getSwipe($document['gestures']));

			$h .= '<td class="text-end util-table-stack-action util-table-stack-card-only">';
				$h .= '<a href="#reconciliate-sheet" class="util-link-cover">'.\Asset::icon('chevron-right').'</a>';
				$h .= '<template>'.$this->getSheet($eStructure, $eElement, $document).'</template>';
			$h .= '</td>';

		$h .= '</tr>';

		return $h;

	}

	/** Les gestes d'un document en boutons, sous son opération. */
	protected function getGestureButtons(array $gestures): string {

		$h = '';

		foreach($gestures as $gesture) {
			$h .= '<a '.attrs($gesture['attributes'] + ['class' => 'btn btn-sm btn-outline-primary'.($gesture['disabled'] ? ' disabled' : '')]).'>'.\Asset::icon($gesture['icon']).' '.$gesture['label'].'</a>';
		}

		return $h;

	}

	/**
	 * Le document que la répartition donne à une opération bancaire, sur la page de cette opération
	 * (`\bank\CashflowUi::getReadSuggestion()`) : la table des propositions d'une fiche de justificatif
	 * (`\proof\ProofUi::getSuggestionTable()`), le document au-dessus de l'opération, puis l'indice, ses
	 * critères et les gestes de la page, qui rechargent celle où ils sont joués, « Corriger » d'un justificatif
	 * compris (`proof.v.php`, `doComplete`).
	 */
	public function getElementTable(\structure\Structure $eStructure, \bank\Cashflow $eElement): string {

		\Asset::css('preaccounting', 'reconciliate.css');

		$document = $this->getDocument($eStructure, $eElement);

		$documentDate = ($document['date'] === NULL) ? self::getDocumentMissing($document) : \util\DateUi::numeric($document['date']);
		$date = \util\DateUi::numeric($eElement['date']);

		$documentLabel = $document['referenceLink'];
		$documentLabel .= '<div class="util-annotation">'.(($document['customerUrl'] === NULL) ? $document['thirdParty'] : '<a href="'.$document['customerUrl'].'">'.$document['thirdParty'].'</a>').'</div>';

		$h = '<table class="reconciliate-table reconciliate-element-table">';

			$h .= '<colgroup>';
				$h .= '<col class="reconciliate-element-date hide-sm-down"/>';
				$h .= '<col/>';
				$h .= '<col class="reconciliate-element-amount"/>';
				$h .= '<col class="reconciliate-element-confidence"/>';
				$h .= str_repeat('<col class="reconciliate-element-reason hide-sm-down"/>', count(\proof\ProofUi::SUGGESTION_REASONS));
			$h .= '</colgroup>';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th class="hide-sm-down">'.s("Date").'</th>';
					$h .= '<th>'.s("Rapprochement").'</th>';
					$h .= '<th class="text-end">'.s("Montant").'</th>';
					// Sous 576 px, « Confiance » ne tient pas dans sa colonne : la pastille se lit seule
					$h .= '<th class="text-center"><span class="hide-xs-down">'.s("Confiance").'</span></th>';
					foreach(\proof\ProofUi::SUGGESTION_REASONS as $bit) {
						$h .= '<th class="td-min-content hide-sm-down">'.self::getReasonIcon($bit).'</th>';
					}
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				$h .= '<tr class="tr-bold">';
					$h .= '<td class="hide-sm-down">'.$documentDate.'</td>';
					$h .= '<td>'.$this->getElementLabel('<a href="'.$document['url'].'" class="reconciliate-badge badge badge-accounting">'.\Asset::icon($document['icon']).'</a>', $documentLabel, $documentDate).'</td>';
					$h .= '<td class="text-end">';
						if($document['amount'] !== NULL) {
							if($document['amountGap']) {
								$h .= '<span class="color-warning">'.\Asset::icon('exclamation-triangle').'</span> ';
							}
							$h .= \util\TextUi::money($document['amount']);
						} else {
							$h .= self::getDocumentMissing($document);
						}
						if($document['amountDue'] !== NULL) {
							$h .= '<div class="util-annotation">'.s("Reste à régler {amount}", ['amount' => \util\TextUi::money($document['amountDue'])]).'</div>';
						}
					$h .= '</td>';
					$h .= '<td></td>';
					$h .= str_repeat('<td class="hide-sm-down"></td>', count(\proof\ProofUi::SUGGESTION_REASONS));
				$h .= '</tr>';

				$h .= '<tr>';
					$h .= '<td class="hide-sm-down">'.$date.'</td>';
					$h .= '<td>'.$this->getElementLabel('<div class="reconciliate-badge badge badge-accounting">'.\Asset::icon('bank').'</div>', encode($eElement->getMemo()), $date).'</td>';
					$h .= '<td class="text-end">'.\util\TextUi::money($eElement['reconciliateAmount']).'</td>';
					$h .= '<td class="text-center td-vertical-align-top" rowspan="2">'.$this->confidence($document['confidence']).'</td>';
					foreach(\proof\ProofUi::SUGGESTION_REASONS as $bit) {
						$h .= '<td class="td-min-content td-vertical-align-top hide-sm-down" rowspan="2">'.$document['reasons'][$bit].'</td>';
					}
				$h .= '</tr>';

				$h .= '<tr>';
					$h .= '<td class="hide-sm-down"></td>';
					$h .= '<td colspan="2">';
						if($document['form'] !== '') {
							$h .= '<div class="mb-1">'.$document['form'].'</div>';
						}
						$h .= '<div class="flex-buttons">'.$this->getGestureButtons($document['gestures']).'</div>';
					$h .= '</td>';
				$h .= '</tr>';

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	/** Le picto d'une ligne de `getElementTable()` et son libellé, avec sa date au téléphone, où sa colonne n'est pas. */
	protected function getElementLabel(string $badge, string $label, string $date): string {

		$h = '<div class="reconciliate-badge-container">';
			$h .= $badge.' <div>'.$label.'<div class="util-annotation hide-md-up">'.$date.'</div></div>'; // La date de la colonne que le téléphone masque : elle passe d'une cellule du tableau à une autre, ce que le CSS ne sait pas faire.
		$h .= '</div>';

		return $h;

	}

	/** Le plateau du glissé, d'après `getSwipeGestures()`. */
	protected function getSwipe(array $gestures): string {

		$h = '';

		foreach($this->getSwipeGestures($gestures) as $key => $gesture) {

			$tone = match($key) {
				'reject' => 'primary',
				'accept' => 'success',
			};

			$h .= \main\DesignUi::getListSwipeAction($gesture['icon'], $gesture['label'], $tone, attrs($gesture['attributes']));

		}

		return $h;

	}

	/**
	 * Les gestes que le glissé découvre, « Ignorer » puis « Rapprocher » au bord, qu'il découvre en premier.
	 * « Corriger » reste à la feuille, qui porte la pièce, et un geste désactivé n'a pas de place sur le plateau :
	 * il n'y dirait pas pourquoi.
	 */
	protected function getSwipeGestures(array $gestures): array {

		$swipe = [];

		foreach(['reject', 'accept'] as $key) {
			if(isset($gestures[$key]) and $gestures[$key]['disabled'] === FALSE) {
				$swipe[$key] = $gestures[$key];
			}
		}

		return $swipe;

	}

	/**
	 * Ce que la carte, la table et la feuille disent de la pièce proposée, facture ou justificatif, et de ses
	 * gestes, rangés par clé (`accept`, `reject`, `correct`).
	 *
	 * @return array{isReading: bool, thirdParty: string, thirdPartyBadge: string, customerUrl: ?string, reference: string, referenceLink: string, url: string, icon: string, amount: ?float, amountDue: ?float, amountGap: bool, date: ?string, invoice: bool, confidence: ?int, reasons: array<int, string>, form: string, gestures: array}
	 */
	protected function getDocument(\structure\Structure $eStructure, \bank\Cashflow|\cash\Cash $eElement): array {

		if($eElement['cSuggestionPreaccounting']->notEmpty()) {

			$eSuggestion = $eElement['cSuggestionPreaccounting']->first();
			$parts = $this->getPreaccountingParts($eSuggestion);
			$eCustomer = $parts['customer'];

			$reasons = [];
			foreach(\proof\ProofUi::SUGGESTION_REASONS as $bit) {
				$reasons[$bit] = $this->reason($eSuggestion['reason'], $eSuggestion['amountGap'], $bit);
			}

			return [
				'isReading' => FALSE,
				'thirdParty' => encode($eCustomer->getName()),
				'thirdPartyBadge' => '<div class="reconciliate-badge badge'.(($eCustomer->empty() or $eCustomer['type'] === NULL) ? '' : ' badge-'.$eCustomer['type']).'">'.\Asset::icon('person').'</div> '.($parts['customerUrl'] === NULL ? '<span class="util-text-ellipsis">'.encode($eCustomer->getName()).'</span>' : '<a href="'.$parts['customerUrl'].'"><span class="util-text-ellipsis">'.encode($eCustomer->getName()).'</span></a>'),
				'customerUrl' => $parts['customerUrl'],
				'reference' => $parts['name'],
				'referenceLink' => $parts['reference'],
				'url' => $parts['url'],
				'icon' => 'receipt',
				'amount' => $eSuggestion['reconciliateAmount'],
				'amountDue' => NULL,
				'amountGap' => $eSuggestion['amountGap'],
				'date' => $parts['date'],
				'invoice' => TRUE,
				'confidence' => $eSuggestion['confidence'],
				'reasons' => $reasons,
				'form' => $this->getPaymentMethodForm($eStructure, $eSuggestion),
				'gestures' => $this->getPreaccountingGestures($eStructure, $eSuggestion),
			];

		}

		$eSuggestionProof = $eElement['cSuggestionProof']->first();
		$eProof = $eSuggestionProof['proof'];
		$proofUi = new \proof\ProofUi();

		$thirdPartyBadge = '<a class="reconciliate-badge badge badge-accounting" href="'.\proof\ProofUi::url($eProof).'">'.\Asset::icon('paperclip').'</a> <div>';
			$thirdPartyBadge .= '<span class="util-text-ellipsis">'.\proof\ProofUi::getThirdPartyLabel($eProof, withLink: TRUE).'</span>';
			// Le SIREN lu sur la pièce, celui sur lequel le tiers se reconnaît, et « ? » quand la lecture en doute ;
			// aucun sous un mouvement d'espèces, qui n'a pas de tiers (`Proof::isCashMovement()`)
			if($eProof->isCashMovement() === FALSE and ($eProof->getSiren() !== NULL or $eProof->isSirenDoubted())) {
				$thirdPartyBadge .= '<div class="util-annotation">'.\main\DesignUi::getSiren($eProof->getSiren()).'</div>';
			}
		$thirdPartyBadge .= '</div>';

		$reasons = [];
		foreach(\proof\ProofUi::SUGGESTION_REASONS as $bit) {
			$reasons[$bit] = $proofUi->getSuggestionReason($eSuggestionProof, $bit);
		}

		return [
			'isReading' => $eProof->isReading(),
			'thirdParty' => \proof\ProofUi::getThirdPartyLabel($eProof),
			'thirdPartyBadge' => $thirdPartyBadge,
			'customerUrl' => NULL,
			'reference' => encode(\proof\ProofUi::getName($eProof)),
			'referenceLink' => '<a href="'.\proof\ProofUi::url($eProof).'"><span class="util-text-ellipsis">'.encode(\proof\ProofUi::getName($eProof)).'</span></a>',
			'url' => \proof\ProofUi::url($eProof),
			'icon' => 'paperclip',
			// Une proposition se fait aussi sur un justificatif dont la lecture n'a rendu ni date ni montant
			'amount' => $eProof['reconciliateAmount'],
			'amountDue' => $eProof['reconciliateAmountDue'],
			'amountGap' => FALSE,
			'date' => $eProof['reconciliateDate'],
			'invoice' => FALSE,
			'confidence' => $eSuggestionProof['confidence'],
			'reasons' => $reasons,
			'form' => '',
			'gestures' => $proofUi->getSuggestionGestures($eSuggestionProof, 'reconciliate'),
		];

	}

	/**
	 * Ce que montre la case d'une date ou d'un montant que le document proposé n'a pas : vide tant que la lecture
	 * du justificatif court (`\proof\ProofUi::getMissing()`), le tiret sinon.
	 */
	private static function getDocumentMissing(array $document): string {

		return $document['isReading'] ? '' : \util\TextUi::none();

	}

	/** L'opération sur la seconde rangée de la carte, derrière son icône. */
	protected function getOperationLine(\bank\Cashflow|\cash\Cash $eElement): string {

		if($eElement instanceof \bank\Cashflow) {
			return \Asset::icon('bank').' '.\util\DateUi::numeric($eElement['date']).' · '.encode($eElement->getMemo());
		}

		return \Asset::icon('cash-coin').' '.\util\DateUi::numeric($eElement['date']).' · '.\proof\ProofUi::getCashLabel($eElement);

	}

	/**
	 * La feuille d'une proposition : son indice, le tiers et le montant de l'opération en titre, puis, chacune
	 * vers sa page, la pièce, le client d'une facture et l'opération, chaque critère, le mode de règlement d'une
	 * facture, et les gestes en cases au doigt. Une valeur que la feuille a déjà dite ne se répète pas sous son
	 * critère.
	 */
	protected function getSheet(\structure\Structure $eStructure, \bank\Cashflow|\cash\Cash $eElement, array $document): string {

		$reasons = SuggestionUi::p('reason')->values;

		$h = '<div class="util-sheet-grab"></div>';

		$h .= '<div class="util-sheet-head">';
			$h .= '<h4>'.$this->confidence($eElement['reconciliateConfidence']).' '.$document['thirdParty'].($document['amount'] === NULL ? '' : ' · '.\util\TextUi::money($eElement['reconciliateAmount'])).'</h4>';
			$h .= '<a class="util-sheet-close" onclick="Reconciliate.closeSheet()">'.\Asset::icon('x-lg').'</a>';
		$h .= '</div>';

		$h .= '<div class="util-sheet-body">';

			// La date de la pièce se lit sous son critère, une seule fois, et l'opération ne la redit pas
			$piece = \Asset::icon($document['icon']).' '.($document['invoice'] ? $document['reference'] : s("Justificatif"));
			if($document['amountDue'] !== NULL) {
				$piece .= '<div class="util-annotation">'.s("Reste à régler {amount}", ['amount' => \util\TextUi::money($document['amountDue'])]).'</div>';
			}

			$h .= $this->getSheetLink($document['url'], $piece);

			if($document['customerUrl'] !== NULL) {
				$h .= $this->getSheetLink($document['customerUrl'], \Asset::icon('person').' '.$document['thirdParty']);
			}

			$h .= $this->getSheetLink($this->getOperationUrl($eStructure, $eElement), $this->getSheetOperation($eElement, withDate: ($document['date'] === NULL)));

			// Le mode de règlement d'une facture se choisit au lieu de se lire, sous les autres critères
			$bits = $document['invoice'] ? array_diff(self::SHEET_REASONS, [Suggestion::PAYMENT_METHOD]) : self::SHEET_REASONS;

			// Un critère qui a une valeur à dire prend sa rangée ; ceux qui n'ont que leur marque se nomment
			// ensemble sur une seule, plutôt qu'en rangées vides
			$marks = [];

			foreach($bits as $bit) {

				$value = $this->getSheetCriterionValue($bit, $eElement, $document);

				if($value === '') {
					$marks[] = '<span>'.$reasons[$bit].' '.$document['reasons'][$bit].'</span>';
				} else {
					$h .= $this->getSheetCriterion($reasons[$bit], $value, $document['reasons'][$bit]);
				}

			}

			if($marks !== []) {
				$h .= '<div class="util-deck-row"><div class="util-deck-row-name flex-align-center flex-wrap">'.implode('', $marks).'</div></div>';
			}

			if($document['invoice']) {

				$eSuggestion = $eElement['cSuggestionPreaccounting']->first();

				// La marque se centre sur le champ, et non sur le libellé et le champ ensemble
				$h .= '<div class="util-deck-row">';
					$h .= '<div class="util-deck-row-name">';
						$h .= $reasons[Suggestion::PAYMENT_METHOD];
						$h .= '<div class="flex-justify-space-between flex-align-center mt-1">'.$document['form'].$this->reason($eSuggestion['reason'], FALSE, Suggestion::PAYMENT_METHOD).'</div>';
					$h .= '</div>';
				$h .= '</div>';

			}

		$h .= '</div>';

		$tiles = '';

		foreach($document['gestures'] as $gesture) {
			$tiles .= \main\DesignUi::getTileLink('a', \Asset::icon($gesture['icon']).$gesture['label'], attributes: $gesture['attributes'], disabled: $gesture['disabled']);
		}

		$h .= '<div class="util-sheet-foot">';
			$h .= \main\DesignUi::getTiles($tiles, ['touch']);
		$h .= '</div>';

		return $h;

	}

	protected function getSheetLink(string $url, string $content): string {

		return '<a href="'.$url.'" class="util-deck-row"><div class="util-deck-row-name">'.$content.'</div><span class="util-deck-arrow">'.\Asset::icon('chevron-right').'</span></a>';

	}

	/** L'opération, et sa date quand aucune rangée Date ne la dit déjà (une pièce lue sans date). */
	protected function getSheetOperation(\bank\Cashflow|\cash\Cash $eElement, bool $withDate): string {

		if($eElement instanceof \bank\Cashflow) {
			$label = \Asset::icon('bank').' '.s("Opération bancaire");
			$text = encode($eElement->getMemo());
		} else {
			$label = \Asset::icon('cash-coin').' '.s("Ligne de caisse");
			$text = \proof\ProofUi::getCashLabel($eElement);
		}

		return $label.'<div class="util-annotation">'.($withDate ? \util\DateUi::numeric($eElement['date']).' · ' : '').$text.'</div>';

	}

	/**
	 * Ce que la feuille dit sous chaque critère, les deux côtés quand ils se comparent, un seul quand ils sont
	 * égaux. Le tiers est dans le titre, la référence d'une facture sur la rangée de sa pièce. Ce que la lecture
	 * d'un justificatif a trouvé, sa référence et son mode de règlement, se lit sur sa fiche, où mène la rangée de
	 * la pièce : la feuille n'en garde que la marque.
	 */
	protected function getSheetCriterionValue(int $bit, \bank\Cashflow|\cash\Cash $eElement, array $document): string {

		return match($bit) {
			Suggestion::AMOUNT => $this->getSheetAmount($eElement, $document),
			Suggestion::DATE => $this->getSheetDate($eElement, $document),
			Suggestion::THIRD_PARTY, Suggestion::REFERENCE, Suggestion::PAYMENT_METHOD => '',
		};

	}

	protected function getSheetDate(\bank\Cashflow|\cash\Cash $eElement, array $document): string {

		if($document['date'] === NULL) {
			return '';
		}

		if(substr($document['date'], 0, 10) === substr($eElement['date'], 0, 10)) {
			return \util\DateUi::numeric($document['date']);
		}

		return s("{document} et {operation}", ['document' => \util\DateUi::numeric($document['date']), 'operation' => \util\DateUi::numeric($eElement['date'])]);

	}

	protected function getSheetAmount(\bank\Cashflow|\cash\Cash $eElement, array $document): string {

		if($document['amount'] === NULL) {
			return '';
		}

		if(round($document['amount'], 2) === round($eElement['reconciliateAmount'], 2)) {
			return s("{amount} des deux côtés", ['amount' => \util\TextUi::money($document['amount'])]);
		}

		$values = ['document' => \util\TextUi::money($document['amount']), 'operation' => \util\TextUi::money($eElement['reconciliateAmount'])];

		return $document['invoice'] ? s("Facture {document}, opération {operation}", $values) : s("Justificatif {document}, opération {operation}", $values);

	}

	protected function getSheetCriterion(string $label, string $value, string $mark): string {

		$h = '<div class="util-deck-row">';
			$h .= '<div class="util-deck-row-name">'.$label;
				if($value !== '') {
					$h .= '<div class="util-annotation">'.$value.'</div>';
				}
			$h .= '</div>';
			$h .= $mark;
		$h .= '</div>';

		return $h;

	}

	/** L'ancre d'une opération bancaire ou d'une ligne de caisse sur la page, `reconciliate-cashflow-<id>` ou `reconciliate-cash-<id>`. */
	public static function getAnchor(\bank\Cashflow|\cash\Cash $eElement): string {

		return 'reconciliate-'.self::getType($eElement).'-'.$eElement['id'];

	}

	/**
	 * La case d'une opération, qui coche le document que la répartition lui donne. `data-batch-name` dit
	 * sous quel nom la barre l'envoie : `ids[]` pour une facture, `proofs[]` pour un justificatif. Celui-ci
	 * offre les deux gestes, comme les boutons « Rapprocher » et « Ignorer » de son rang, et la route
	 * revalide `acceptAttach()` sur chaque justificatif coché.
	 */
	protected function getCheckbox(\bank\Cashflow|\cash\Cash $eElement): string {

		if($eElement['cSuggestionPreaccounting']->notEmpty()) {

			$eSuggestionPreaccounting = $eElement['cSuggestionPreaccounting']->first();
			$id = $eSuggestionPreaccounting['id'];
			$name = 'ids[]';

			$batch = [];
			if($eSuggestionPreaccounting->acceptIgnore()) {
				$batch[] = 'accept-ignore';
			}
			if($eSuggestionPreaccounting->acceptReconciliate()) {
				$batch[] = 'accept-reconciliate';
			}

		} else {

			$id = $eElement['cSuggestionProof']->first()['id'];
			$name = 'proofs[]';
			$batch = ['accept-ignore', 'accept-reconciliate'];

		}

		return '<input type="checkbox" name="batch[]" value="'.$id.'" batch-type="reconciliate" oninput="Reconciliate.changeSelection(this)" data-batch-name="'.$name.'" data-batch-amount="'.$eElement['reconciliateAmount'].'" data-batch="'.implode(' ', $batch).'"/>';

	}

	// La case qui coche les rangs d'un groupe d'indice, ceux de son `tbody`
	protected function getGroupCheckbox(): string {
		return '<input type="checkbox" class="batch-all batch-all-group" batch-type="reconciliate" onclick="Reconciliate.toggleGroupSelection(this)"/>';
	}

	protected function getOperationBadge(\structure\Structure $eStructure, \bank\Cashflow|\cash\Cash $eElement): string {

		if($eElement instanceof \bank\Cashflow) {
			$h = '<a class="reconciliate-badge badge badge-accounting" href="'.$this->getOperationUrl($eStructure, $eElement).'">'.\Asset::icon('bank').'</a>';
			$h .= ' <div>'.encode($eElement->getMemo()).'</div>';
		} else {
			$h = '<a class="reconciliate-badge badge" style="'.\util\ColorUi::getBadgeStyle($eElement['register']['color']).'" href="'.$this->getOperationUrl($eStructure, $eElement).'">'.\Asset::icon('cash-coin').'</a>';
			$h .= ' <div>'.\proof\ProofUi::getCashLabel($eElement).'</div>';
		}

		return $h;

	}

	protected function getOperationUrl(\structure\Structure $eStructure, \bank\Cashflow|\cash\Cash $eElement): string {

		return match($eElement::class) {
			\bank\Cashflow::class => \structure\StructureUi::urlBankOperations($eStructure).'?id='.$eElement['id'].'&bankAccount='.$eElement['account']['id'],
			\cash\Cash::class => \cash\CashUi::getUrl($eElement),
		};

	}

	/**
	 * Ce que la table, la carte et la feuille montrent d'une facture proposée : son client, sa référence,
	 * en lien vers elle, son nom seul, son adresse et sa date. Une facture électronique émise n'a de date qu'au retour de
	 * son fichier depuis la plateforme agréée, quand son règlement est déjà proposé au rapprochement.
	 *
	 * @return array{customer: \selling\Customer|\thirdParty\ThirdParty, customerUrl: ?string, reference: string, name: string, url: string, date: ?string}
	 */
	protected function getPreaccountingParts(Suggestion $eSuggestion): array {

		if($eSuggestion['invoice']->notEmpty()) { // Rapprochement avec des "restes" de facture

			return [
				'customer' => $eSuggestion['invoice']['customer'],
				'customerUrl' => \selling\CustomerUi::url($eSuggestion['invoice']['customer']),
				'reference' => '<a href="'.\selling\InvoiceUi::url($eSuggestion['invoice']).'"><span class="util-text-ellipsis">'.\selling\InvoiceUi::getName($eSuggestion['invoice']).'</span></a>',
				'name' => \selling\InvoiceUi::getName($eSuggestion['invoice']),
				'url' => \selling\InvoiceUi::url($eSuggestion['invoice']),
				'date' => $eSuggestion['invoice']['date'],
			];

		} else if($eSuggestion['source'] === Suggestion::INVOICE) { // Rapprochement avec un paiement de facture

			return [
				'customer' => $eSuggestion['payment']['invoice']['customer'],
				'customerUrl' => \selling\CustomerUi::url($eSuggestion['payment']['invoice']['customer']),
				'reference' => '<a href="'.\selling\InvoiceUi::url($eSuggestion['payment']['invoice']).'"><span class="util-text-ellipsis">'.\selling\InvoiceUi::getName($eSuggestion['payment']['invoice']).'</span></a>',
				'name' => \selling\InvoiceUi::getName($eSuggestion['payment']['invoice']),
				'url' => \selling\InvoiceUi::url($eSuggestion['payment']['invoice']),
				'date' => $eSuggestion['payment']['invoice']['date'],
			];

		} else if($eSuggestion['source'] === \payment\Payment::INVOICING) { // Rapprochement avec une facture électronique

			$eCustomer = \invoicing\InvoicingUi::getThirdPartyCounterpart($eSuggestion['invoicing']);

			// Une facture électronique peut n'avoir aucun tiers en face, seller et buyer étant nullables : il reste vide pour s'appeler « Anonyme », sans lien.
			// Le tiers vit dans la base de la structure : son id n'est pas celui d'un client de selling, et /client/<id> ouvrirait le client d'une autre structure.
			if($eCustomer->empty()) {
				$customerUrl = NULL;
			} else {
				$customerUrl = \thirdParty\ThirdPartyUi::url(\structure\Structure::getConnected(), $eCustomer['name']);
				$eCustomer['type'] = \selling\Customer::PRO;
			}

			// La marque de la facture électronique reste sur la ligne de son nom, que la cellule coupe
			$reference = '<a href="'.\invoicing\InvoicingUi::url($eSuggestion['invoicing']).'"><span class="util-text-ellipsis">';
				$reference .= \invoicing\InvoicingUi::getName($eSuggestion['invoicing']);
				$reference .= \Asset::image('main', 'facturation-electronique-logo.png', ['style' => 'height: 1rem; margin-left: 0.5rem;']);
			$reference .= '</span></a>';

			return [
				'customer' => $eCustomer,
				'customerUrl' => $customerUrl,
				'reference' => $reference,
				'name' => \invoicing\InvoicingUi::getName($eSuggestion['invoicing']),
				'url' => \invoicing\InvoicingUi::url($eSuggestion['invoicing']),
				'date' => $eSuggestion['invoicing']['date'],
			];

		}

		throw new \UnsupportedException();

	}

	/**
	 * Le moyen de paiement d'une facture proposée, que « Rapprocher » attend. Un achat déjà réglé se
	 * rapproche avec le moyen de son règlement, que la mention de getPaymentRecorded() dit sans le laisser
	 * choisir. Le moyen que porte la proposition et que la liste n'offre pas, celui qui ne paie pas un
	 * fournisseur ou qui n'arrive pas sur le relevé, reste affiché sans pouvoir être choisi : l'écran ne
	 * montre pas à sa place le premier de la liste.
	 */
	protected function getPaymentMethodForm(\structure\Structure $eStructure, Suggestion $eSuggestion): string {

		$isPurchase = $eSuggestion->isPurchase();

		if($isPurchase and $eSuggestion['paymentRecorded']->notEmpty()) {
			return $this->getPaymentRecorded($eSuggestion);
		}

		$cMethod = $eSuggestion['cMethod'];

		if(
			$eSuggestion['paymentMethod']->notEmpty() and
			$cMethod->offsetExists($eSuggestion['paymentMethod']['id']) === FALSE
		) {

			$values = [
				['value' => $eSuggestion['paymentMethod']['id'], 'label' => $eSuggestion['paymentMethod']['name'], 'attributes' => ['disabled' => 'disabled', 'selected' => 'selected']],
				...$cMethod->makeArray(fn(\payment\Method $eMethod) => ['value' => $eMethod['id'], 'label' => $eMethod['name']]),
			];

		} else {
			$values = $cMethod;
		}

		$form = new \util\FormUi();

		$h = $form->openAjax(\structure\StructureUi::urlConnected('/preaccounting/suggestion:doUpdatePaymentMethod', $eStructure), ['id' => 'preaccounting-payment']);
			$h .= $form->hidden('id', $eSuggestion['id']);
			// Le moyen s'enregistre dès qu'il est choisi, et la page rechargée ouvre « Rapprocher » : pas de bouton à valider
			$h .= $form->dynamicField($eSuggestion, 'paymentMethod', function($d) use($values, $eSuggestion) {
				$d->values = $values;
				$d->default = fn() => $eSuggestion['paymentMethod'];
				$d->attributes['onchange'] = 'this.form.requestSubmit()';
				if($eSuggestion['paymentMethod']->notEmpty()) {
					$d->required = TRUE;
				}
			});
		$h .= $form->close();

		return $h;

	}

	/**
	 * La mention du règlement déjà enregistré sur un achat. Un avoir fait entrer l'argent
	 * (`Invoicing::isIncomingFlow()`), son règlement est donc un remboursement reçu.
	 *
	 * Les modes fournis pour les achats (`MethodLib::PURCHASE`) portent un nom commun que la structure ne
	 * renomme pas (`MethodLib::getPropertiesUpdate()`), qui passe en minuscule dans la phrase. Le nom d'un
	 * mode créé par la structure reste tel qu'elle l'a écrit, puisqu'il peut être une marque.
	 */
	protected function getPaymentRecorded(Suggestion $eSuggestion): string {

		$ePayment = $eSuggestion['paymentRecorded'];

		$method = in_array($ePayment['method']['fqn'], \payment\MethodLib::PURCHASE, TRUE) ?
			mb_lcfirst($ePayment['methodName']) :
			$ePayment['methodName'];

		$text = $eSuggestion['invoicing']->isIncomingFlow() ?
			s("Remboursement reçu par {method}", ['method' => encode($method)]) :
			s("Réglée par {method}", ['method' => encode($method)]);

		return '<div class="util-annotation">'.$text.'</div>';

	}

	/**
	 * Les gestes d'une facture proposée, rangés comme ceux d'un justificatif (`\proof\ProofUi::getSuggestionGestures()`),
	 * que `getRow()` pose en boutons, `getSwipe()` sur le plateau et `getSheet()` en cases. « Rapprocher » attend un
	 * moyen de paiement (`Suggestion::acceptReconciliate()`), choisi juste au-dessus.
	 */
	protected function getPreaccountingGestures(\structure\Structure $eStructure, Suggestion $eSuggestion): array {

		$reconciliate = ['data-ajax' => \structure\StructureUi::urlConnected('/preaccounting/suggestion:doReconciliate', $eStructure), 'post-id' => $eSuggestion['id']];

		if($eSuggestion->acceptReconciliate()) {
			$reconciliate['data-confirm'] = s("Confirmez-vous ce rapprochement ?");
		}

		return [
			'accept' => ['label' => s("Rapprocher"), 'icon' => 'hand-thumbs-up', 'disabled' => ($eSuggestion->acceptReconciliate() === FALSE), 'attributes' => $reconciliate],
			'reject' => ['label' => s("Ignorer"), 'icon' => 'hand-thumbs-down', 'disabled' => FALSE, 'attributes' => [
				'data-ajax' => \structure\StructureUi::urlConnected('/preaccounting/suggestion:doIgnore', $eStructure),
				'post-id' => $eSuggestion['id'],
				'data-confirm' => s("Confirmez-vous ignorer ce rapprochement ? Il ne vous sera plus jamais proposé."),
			]],
		];

	}

	/**
	 * La marque d'une opération bancaire ou d'une ligne de caisse qui a un document sur la page des
	 * rapprochements (PU-3), à la couleur de son indice, sans le chiffre (PU-6). Elle se rend aussi sans
	 * indice, vide et masquée, pour que la réponse d'un geste puisse la remplir (`getRefresh()`). Les
	 * droits se posent chez l'appelant, comme pour le bouton de la page.
	 */
	public static function getTag(\bank\Cashflow|\cash\Cash $eElement, string $class = ''): string {

		$confidence = $eElement['reconciliateConfidence'];

		$classes = ($confidence === NULL) ? ['hide', $class] : [$class];

		$h = '<span id="reconciliate-tag-'.self::getType($eElement).'-'.$eElement['id'].'" class="'.implode(' ', array_filter($classes)).'">';
			if($confidence !== NULL) {
				$h .= self::getTagMark(self::getType($eElement), $eElement['id'], $confidence, ($eElement instanceof \cash\Cash) ? $eElement['register'] : new \cash\Register());
			}
		$h .= '</span>';

		return $h;

	}

	/**
	 * Sur la liste des opérations bancaires, la marque est la flamme à la couleur de l'indice, qui mène à la
	 * suggestion de la page de l'opération (`\bank\CashflowUi::getReadSuggestion()`), comme celle d'un
	 * justificatif à sa fiche (`\proof\ProofUi::getReconciliateState()`, décidé le 2026-12-01). Sur une ligne
	 * de caisse, une étiquette vers sa ligne de la page des rapprochements, ouverte depuis le cahier
	 * `$eRegister` : une ligne de caisse n'a que des justificatifs, l'onglet où la page s'ouvre.
	 */
	private static function getTagMark(string $type, int $id, int $confidence, \cash\Register $eRegister): string {

		return match($type) {
			'cashflow' => \bank\CashflowUi::getStateIcon(\bank\CashflowUi::url(new \bank\Cashflow(['id' => $id])).'#bank-cashflow-suggestion', 'fire', 'var(--'.self::confidenceClass($confidence).')', s("Rapprochement suggéré")),
			'cash' => self::getTagLink('reconciliate-cash-'.$id, $confidence, self::url('cash', $eRegister)),
		};

	}

	/** Le lien de la marque, vers la ligne `$anchor` de la page des rapprochements ouverte à `$url`. */
	public static function getTagLink(string $anchor, int $confidence, string $url): string {

		return '<a href="'.$url.'#'.$anchor.'" class="btn btn-badge btn-xs badge badge-neutral">'.self::getTagContent($confidence).'</a>';

	}

	/**
	 * L'adresse de la page, qui dit d'où l'on vient (`ReconciliateLib::ORIGINS`) : la page en suit le menu
	 * et le retour. Ses gestes la rechargent à la même adresse, l'origine et l'onglet (`$source`,
	 * `ReconciliateLib::SOURCES`) y restent donc, comme le compte bancaire auquel la tuile d'un onglet de la
	 * banque la borne. Sans onglet, la page choisit d'après l'origine.
	 */
	public static function url(string $origin, \cash\Register $eRegister = new \cash\Register(), \structure\Structure $eStructure = new \structure\Structure(), ?string $source = NULL, \bank\BankAccount $eBankAccount = new \bank\BankAccount()): string {

		return \structure\StructureUi::urlConnected('/preaccounting/reconciliate', $eStructure).'&origin='.$origin.($eRegister->notEmpty() ? '&register='.$eRegister['id'] : '').(($source === NULL) ? '' : '&source='.$source).($eBankAccount->notEmpty() ? '&bankAccount='.$eBankAccount['id'] : '');

	}

	/**
	 * Les onglets de tête de la page, comme ceux des comptes bancaires : chacun compte ses lignes sur toute
	 * la répartition, et garde l'origine, le cahier et le compte bancaire de l'adresse.
	 *
	 * @param array{all: int, sale: int, purchase: int, proof: int} $counts
	 */
	public function getTabs(string $origin, \cash\Register $eRegister, array $counts, string $source, \bank\BankAccount $eBankAccount = new \bank\BankAccount()): string {

		$labels = [
			'all' => s("Tout"),
			'sale' => s("Ventes"),
			'purchase' => s("Achats"),
			'proof' => s("Justificatifs"),
		];

		$h = '';

		foreach($labels as $key => $label) {
			$h .= '<a href="'.self::url($origin, $eRegister, source: $key, eBankAccount: $eBankAccount).'" class="tab-item'.(($key === $source) ? ' selected' : '').'">'.$label.' '.\main\DesignUi::getCounter($counts[$key]).'</a>';
		}

		return \main\DesignUi::getPageTabs($h, attributes: ['id' => 'reconciliate-tabs']);

	}

	public static function getType(\bank\Cashflow|\cash\Cash $eElement): string {

		return match($eElement::class) {
			\bank\Cashflow::class => 'cashflow',
			\cash\Cash::class => 'cash',
		};

	}

	/**
	 * Ce que la réponse d'un geste qui ne recharge pas la page applique, d'après la répartition lue avant
	 * et après son écriture (`ReconciliateLib::getWaitingIds()`) : les seules marques dont l'indice ou la
	 * cible change, et les boutons dont le compte change. Une réponse ne porte ainsi que l'écart, et la
	 * même vaut sur la banque, le cahier et la liste des justificatifs, un nœud absent n'y faisant rien.
	 * Un geste peut ajouter une paire autant qu'en retirer (un justificatif sorti de son dossier retrouve
	 * ses propositions, une opération écartée d'un justificatif redevient candidate à ses factures) : un
	 * bouton passe donc par zéro dans les deux sens, et ses écrans le rendent masqué plutôt qu'absent.
	 *
	 * @return list<array{0: string, 1: ?string}> un sélecteur, et son contenu, ou NULL pour le masquer
	 */
	public static function getRefresh(\structure\Structure $eStructure, array $before, array $after): array {

		$refresh = [];

		foreach(['cashflow', 'cash'] as $type) {

			foreach($before[$type] + $after[$type] as $id => $confidence) {

				$confidenceAfter = $after[$type][$id] ?? NULL;

				if(($before[$type][$id] ?? NULL) === $confidenceAfter) {
					continue;
				}

				// Aucun de ces gestes ne se joue depuis le cahier : une marque de caisse redessinée n'a pas de cahier à nommer
				$refresh[] = ['#reconciliate-tag-'.$type.'-'.$id, ($confidenceAfter === NULL) ? NULL : self::getTagMark($type, $id, $confidenceAfter, new \cash\Register())];

			}

		}

		foreach($before['proof'] + $after['proof'] as $id => $waiting) {

			$waitingAfter = $after['proof'][$id] ?? NULL;

			if(($before['proof'][$id] ?? NULL) === $waitingAfter) {
				continue;
			}

			$refresh[] = ['#reconciliate-tag-proof-'.$id, \proof\ProofUi::getReconciliateState(new \proof\Proof(['id' => $id]), $waitingAfter)];

		}

		foreach(['payment' => 'cashflow', 'proof' => 'proof'] as $target => $type) {

			$count = count($after[$type]);

			if($count !== count($before[$type])) {
				$link = match($target) {
					'payment' => \bank\CashflowUi::getReconciliateTile($eStructure, $count),
					'proof' => \proof\ProofUi::getReconciliateTile($eStructure, $count),
				};

				$refresh[] = ['#reconciliate-link-'.$target, ($count === 0) ? NULL : $link];
			}

		}

		// La tuile de l'onglet d'un compte bancaire, qui ne compte que ses opérations
		foreach(array_keys($before['bankAccount'] + $after['bankAccount']) as $bankAccountId) {

			$count = $after['bankAccount'][$bankAccountId] ?? 0;

			if($count !== ($before['bankAccount'][$bankAccountId] ?? 0)) {
				$eBankAccount = new \bank\BankAccount(['id' => $bankAccountId]);
				$refresh[] = ['#'.\bank\CashflowUi::getReconciliateTileId($eBankAccount), ($count === 0) ? NULL : \bank\CashflowUi::getReconciliateTile($eStructure, $count, $eBankAccount)];
			}

		}

		return $refresh;

	}

	public static function getTagContent(int $confidence): string {

		return '<span class="color-'.self::confidenceClass($confidence).'">'.\Asset::icon('fire').'</span> '.s("À rapprocher");

	}

	public static function confidenceClass(?int $confidence): string {

		return match($confidence) {
			5 => 'success',
			4 => 'success',
			3 => 'careful',
			2 => 'warning',
			1 => 'danger',
			0 => 'danger',
			NULL => '',
		};

	}

	public function confidence(?int $confidence): string {

		return '<span class="reconciliate-confidence fs-2 color-'.self::confidenceClass($confidence).'">'.\Asset::icon($confidence.'-circle-fill').'</span>';

	}

	public function getBatch(\structure\Structure $eStructure): string {

		$urlIgnore = \structure\StructureUi::urlConnected('/preaccounting/suggestion:doIgnoreCollection', $eStructure);
		$title = s("Pour les suggestions sélectionnées");

		$menu = '<div class="batch-amount batch-item">';
			$menu .= '<span>';
				$menu .= '<span class="batch-item-number"></span>';
				$menu .= ' <span class="batch-item-taxes" data-excluding="'.s("HT").'" data-including="'.s("TTC").'"></span>';
			$menu .= '</span>';
			$menu .= '<span>'.s("Synthèse").'</span>';
		$menu .= '</div>';


		$menu .= '<a data-ajax="'.\structure\StructureUi::urlBase($eStructure).'/preaccounting/suggestion:reconciliate" data-ajax-method="get" data-batch-test="accept-reconciliate" data-batch-contains="get" data-batch-not-contains="hide" class="batch-item">';
			$menu .= \Asset::icon('hand-thumbs-up');
			$menu .= '<span>'.s("Rapprocher").' '.\main\DesignUi::getCounter('', class: 'batch-item-count', attributes: ['data-batch-test' => 'accept-reconciliate', 'data-batch-contains' => 'count', 'data-batch-only' => 'hide']).'</span>';
		$menu .= '</a>';

		$menu .= '<a data-ajax="'.$urlIgnore.'" data-batch-test="accept-ignore" data-batch-contains="post" data-batch-not-contains="hide" data-confirm="'.s("Confirmez-vous ignorer ces suggestions ? Elles ne vous seront plus jamais proposées.").'"  class="batch-ignore batch-item">';
			$menu .= \Asset::icon('hand-thumbs-down');
			$menu .= '<span>'.s("Ignorer").' '.\main\DesignUi::getCounter('', class: 'batch-item-count', attributes: ['data-batch-test' => 'accept-ignore', 'data-batch-contains' => 'count', 'data-batch-only' => 'hide']).'</span>';
		$menu .= '</a>';

		return \util\BatchUi::group('batch-reconciliate', $menu, title: $title);

	}

	public function reason(\Set $reason, bool $amountGap, int $bit): string {

		if($reason->get() & $bit) {

			if($bit === \preaccounting\Suggestion::AMOUNT and $amountGap) {
				return '<span class="color-warning">'.\Asset::icon('exclamation-triangle').'</span>';
			}
			return '<span class="color-success">'.\Asset::icon('check-lg').'</span>';
		}

		return '<span class="color-muted">'.\Asset::icon('question-lg').'</span>';

	}


	public function reconciliate(\structure\Structure $eStructure, \Collection $cSuggestion, \Collection $cSuggestionProof): \Panel {

		\Asset::css('payment', 'payment.css');

		$urlReconciliate = \structure\StructureUi::urlConnected('/preaccounting/suggestion:doReconciliateCollection', $eStructure);

		$form = new \util\FormUi();

		$h = $form->openAjax($urlReconciliate, ['id' => 'suggestion-reconciliate']);

				$h .= '<div class="util-block-info mb-2">';
					$h .= \Asset::icon('fire', ['class' => 'util-block-icon']);
				$documents = [];

				if($cSuggestion->notEmpty()) {
					$documents[] = p("{value} facture", "{value} factures", $cSuggestion->count());
				}

				if($cSuggestionProof->notEmpty()) {
					$documents[] = p("{value} justificatif", "{value} justificatifs", $cSuggestionProof->count());
				}

				$h .= '<h4>';
					$h .= s("Vous vous apprêtez à rapprocher {value}.", implode(' '.s("et").' ', $documents));
				$h .= '</h4>';

				if($cSuggestion->notEmpty()) {
					$h .= '<p>';
						\Asset::css('selling', 'sale.css');
						$h .= p("Cette facture deviendra <span>payée</span> avec le mode de règlement indiqué, et l'opération bancaire sera rattachée à la facture.", "Chaque facture deviendra <span>payée</span> avec le mode de règlement indiqué, et l'opération bancaire sera rattachée à sa facture.", $cSuggestion->count(), ['span' => '<span class="badge badge-success payment-status">']);
					$h .= '</p>';
				}

				if($cSuggestionProof->notEmpty()) {
					$h .= '<p>';
						$h .= p("Le justificatif sera rapproché de son opération.", "Chaque justificatif sera rapproché de son opération.", $cSuggestionProof->count());
					$h .= '</p>';
				}
			$h .= '</div>';

			foreach($cSuggestion as $eSuggestion) {
				$h .= $form->hidden('ids[]', $eSuggestion['id']);
			}

			foreach($cSuggestionProof as $eSuggestionProof) {
				$h .= $form->hidden('proofs[]', $eSuggestionProof);
			}

			$h .= $form->submit(\Asset::icon('hand-thumbs-up').' '.s("Rapprocher"), ['data-waiter' => s("Rapprochement en cours...")]);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-suggestion-reconciliate',
			title: s("Valider les suggestions de rapprochement"),
			body: $h
		);

	}
	
}
