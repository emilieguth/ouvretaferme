<?php
namespace journal;

class OperationReadUi {

	public function __construct() {
		\Asset::css('company', 'company.css');
		\Asset::css('journal', 'journal.css');
	}

	public function getHeader(Operation $eOperation): string {

		$context = '';

		if($eOperation->isLocked()) {
			$context .= \Asset::icon('lock-fill').' ';
		}

		if($eOperation['journalCode']->notEmpty()) {
			$context .= new JournalCodeUi()->getColoredButton($eOperation['journalCode']);
		} else {
			$context .= '<i>'.s("Pas de journal").'</i>';
		}

		$context .= ' | '.new OperationUi()->getTitle($eOperation, $eOperation['financialYear']);

		return \main\DesignUi::getPageHeader(
			$eOperation['financialYear']->isCashReceipts() ? s("Écriture") : s("Écriture comptable"),
			context: $context,
			back: NULL,
			settings: $this->getUpdate($eOperation)
		);

	}

	public function getUpdate(Operation $eOperation): string {

		$list = [];

		// Mettre une saisie en modèle ne la touche pas : une écriture validée, ou que son
		// rattachement rend intouchable, se copie en trame comme les autres. Un groupe dont rien ne se
		// déduit n'offre pas le geste (page/operation.p.php pose le motif).
		if(new Pattern()->canCreate() and $eOperation['patternRefusal'] === NULL) {

			$list[] = '<a href="'.PatternUi::getDraftUrl($eOperation, 'operation').'" class="dropdown-item">'.
				s("Créer une trame").
			'</a>';

		}

		if($eOperation->canWrite() and $eOperation->isWrittenByClosing() and $eOperation['financialYear']->acceptAdd()) {
			$list[] = '<a href="'.\financialYear\FinancialYearUi::urlCheckByHash($eOperation['financialYear'], $eOperation['hash']).'" class="dropdown-item">'.s("Modifier ou supprimer <div>(Passez par la clôture pour corriger ces écritures)</div>", ['div' => '<div class="operations-action-more">']).'</a>';
		} else if($eOperation->canWrite() and $eOperation->getWriteRefusal() === 'vatDeclaration') {
			$list[] = new OperationUi()->getVatDeclarationRefusal($eOperation);
		}

		if($eOperation['eOperationBearer']->notEmpty()) {

			$proofActions = new \proof\ProofUi()->getOperationActions($eOperation['eOperationBearer']);

			if($proofActions !== '') {
				$list[] = $proofActions;
			}

		}

		if($eOperation->canUpdate() === FALSE or $eOperation->canWrite() === FALSE or $eOperation->acceptWrite() === FALSE) {
			return $this->getDropdown($eOperation, $list);
		}

		if($eOperation->assertUpdateFromRead()) {

			$update = '<a href="'.\structure\StructureUi::urlConnected('/journal/operation:update').'&id='.$eOperation['id'].'" class="dropdown-item">'.
				s("Modifier l'écriture").
			'</a>';

		} else {
			$update = '';
		}

		// Rattacher à une opération bancaire
		if($eOperation->assertAttachCashflow()) {

			$bank = '<a href="'.\structure\StructureUi::urlConnected('/journal/operations:attach').'&ids[]='.$eOperation['id'].'" class="dropdown-item">'.s("Rattacher à une opération bancaire").'</a>';

		} else {
			$bank = '';
		}

		if($update or $bank) {
			$list[] = $update.$bank;
		}

		if($eOperation->acceptLockView()) {

			$list[] = '<a href="'.\structure\StructureUi::urlConnected('/journal/operation:lock').'&id='.$eOperation['id'].'" class="dropdown-item">'.
				\Asset::icon('lock-fill').' '.s("Valider les écritures jusqu'à cette date").
			'</a>';

		}


		// SUPPRIMER

		// La suppression, sauf pour une écriture liée à une immobilisation ou à une subvention, à dissocier d'abord. Une
		// écriture née d'une opération bancaire se supprime par le panneau de l'opération, qui dit ce que le geste détache.
		// Le retour sur cette page, après la suppression, n'aurait plus d'écriture à montrer : `origin` le dit à l'action.
		if($eOperation->isLinkedToAssetAcquisition() === FALSE and ($eOperation['cOperationCashflow']->empty() or $eOperation->acceptDeleteFromReconciliation())) {
			$deleteUrl = \structure\StructureUi::urlConnected('/journal/operation:delete').'&id='.$eOperation['id'].'&origin=operation';
		} else if($eOperation->isLinkedToAssetAcquisition() === FALSE and $eOperation->getCashflowToDelete()->notEmpty()) {
			$deleteUrl = \structure\StructureUi::urlConnected('/bank/cashflow:deAllocate').'&id='.$eOperation->getCashflowToDelete()['id'].'&action=delete&origin=operation';
		} else {
			$deleteUrl = NULL;
		}

		if($deleteUrl !== NULL) {

			$delete = '<div class="dropdown-subtitle">'.\Asset::icon('exclamation-circle').'  '.s("Zone de danger").'  '.\Asset::icon('exclamation-circle').'</div>';
			$delete .= '<a href="'.$deleteUrl.'" class="dropdown-item">';
				// Au livre des recettes, une saisie, TVA comprise, est une écriture, comme dans la roue du livre
				// (JournalUi::displayActions()) : le groupe compté ici n'a plus ses lignes de trésorerie
				if($eOperation['financialYear']->isCashReceipts()) {
					$delete .= s("Supprimer l'écriture");
				} else {
					$delete .= p(
						"Supprimer l'écriture",
						"Supprimer les {value} écritures",
						$eOperation['cOperationHash']->count()
					);
				}
			$delete .= '</a>';

			$list[] = $delete;
		}

		return $this->getDropdown($eOperation, $list);

	}

	private function getDropdown(Operation $eOperation, array $list): string {

		if(empty($list)) {
			return '';
		}

		return \main\DesignUi::getGear(join('<div class="dropdown-divider"></div>', $list), new OperationUi()->getTitle($eOperation, $eOperation['financialYear']));

	}

	public function getUtil(Operation $eOperation): string {

		$eStructure = \structure\Structure::getConnected();
		$asset = '';

		if($eOperation['cOperationAsset']->notEmpty()) {
			$asset .= $this->assetList($eOperation['cOperationAsset']);
		}

		if(\asset\AssetLib::isAsset($eOperation['accountLabel']) and $eOperation->acceptWrite() and $eOperation->amountLeftToAttachToAsset() > 0) {

			$asset .= '<div class="mt-1 mb-2">';

				$content = '';

				if($eOperation['cOperationAsset']->empty()) {

					if(\asset\AssetLib::isGrant($eOperation['accountLabel'])) {
						$content .= s("Aucune fiche de subvention n'a encore été créée ou rattachée pour cette écriture.");
					} else {
						$content .= s("Aucune fiche d'immobilisation n'a encore été créée ou rattachée pour cette écriture.");
					}

				} else {

					if(\asset\AssetLib::isGrant($eOperation['accountLabel'])) {
						$content .= s("Cette écriture n'a pas été entièrement rattachée à une subvention. {value} ont été déjà rattachés à des subventions.", '<b>'.\util\TextUi::money($eOperation->amountAttachedToAsset()).'</b>');
					} else {
						$content .= s("Cette écriture n'a pas été entièrement rattachée à une immobilisation. {value} ont été déjà rattachés à des immobilisations.", '<b>'.\util\TextUi::money($eOperation->amountAttachedToAsset()).'</b>');
					}

				}

				$asset .= \main\DesignUi::getCallout('todo', $content);
			$asset .= '</div>';

		}

		$h = '';

		if($asset) {

			$actions = '';

			if($eOperation->acceptCreateAsset()) {

				$actions .= '<a href="'.\structure\StructureUi::urlConnected('/asset/:create', $eStructure).'&operation='.$eOperation['id'].'" class="btn btn-outline-primary">';
					$actions .= \Asset::icon('plus-circle').' ';
					if(\asset\AssetLib::isInProgress($eOperation['accountLabel'])) {
						$actions .= s("Créer l'immobilisation en cours");
					} else if($eOperation['cOperationAsset']->empty()) {
						if(\asset\AssetLib::isGrant($eOperation['accountLabel'])) {
							$actions .= s("Créer la subvention");
						} else {
							$actions .= s("Créer l'immobilisation");
						}
					} else {
						if(\asset\AssetLib::isGrant($eOperation['accountLabel'])) {
							$actions .= s("Créer une subvention");
						} else {
							$actions .= s("Créer une immobilisation");
						}
					}
				$actions .= '</a>';
			}

			if($eOperation->canWrite() and $eOperation->acceptAttachAsset()) {

				$actions .= ' <a href="'.\structure\StructureUi::urlConnected('/asset/:attach', $eStructure).'&id='.$eOperation['id'].'" class="btn btn-outline-primary">';

					$actions .= \Asset::icon('link-45deg').' ';

					if(\asset\AssetLib::isInProgress($eOperation['accountLabel'])) {
						$actions .= s("Rattacher à une immobilisation en cours");
					} else if(\asset\AssetLib::isGrant($eOperation['accountLabel'])) {
						$actions .= s("Rattacher à une subvention");
					} else {
						$actions .= s("Rattacher à une immobilisation");
					}

				$actions .= '</a>';

			}

			$h .= \main\DesignUi::getTitle(
				'h3',
				\asset\AssetLib::isGrant($eOperation['accountLabel']) ? s("Subventions liées") : s("Immobilisations liées"),
				'<div>'.$actions.'</div>'
			);

			$h .= $asset;
		}

		return $h;
	}

	public function assetList(\Collection $cOperationAsset): string {

		$showAcquisitionDate = $cOperationAsset->find(fn($e) => \asset\AssetLib::isInProgress($e['asset']['accountLabel']) === FALSE)->notEmpty();

		$eStructure = \structure\Structure::getConnected();

		$h = '<div class="stick-sm util-overflow-md mb-2">';
			$h .= '<table class="tr-even tr-hover">';
				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th class="text-center td-min-content">'.s("#").'</th>';
						$h .= '<th>'.s("N° de compte").'</th>';
						if($showAcquisitionDate) {
							$h .= '<th>'.s("Date d'acquisition").'</th>';
						}
						$h .= '<th>'.s("Libellé").'</th>';
						$h .= '<th class="text-end">'.s("Valeur d'acquisition").'</th>';
						$h .= '<th class="text-end">'.s("Montant rattaché").'</th>';
						$h .= '<th></th>';
					$h .= '</tr>';
				$h .= '</thead>';

				foreach($cOperationAsset as $eOperationAsset) {

					$eAsset = $eOperationAsset['asset'];
					$eOperation = $eOperationAsset['operation'];

					$h .= '<tr>';
						$h .= '<td class="text-center td-min-content">';
							$h .= '<a href="'.\structure\StructureUi::urlConnected('/immobilisation/'.$eAsset['id'], $eStructure).'" class="btn btn-outline-number">';
								$h .= encode($eAsset['id']);
							$h .= '</a>';
						$h .= '</td>';
						$h .= '<td>'.encode($eAsset['accountLabel']).'</td>';
						if($showAcquisitionDate) {
							$h .= '<td>'.($eAsset['acquisitionDate'] ? \util\DateUi::numeric($eAsset['acquisitionDate']) : '-').'</td>';
						}
						$h .= '<td>'.encode($eAsset['description']).'</td>';
						$h .= '<td class="text-end">'.\util\TextUi::money($eAsset['value']).'</td>';
						$h .= '<td class="text-end">'.\util\TextUi::money($eOperationAsset['amount']).'</td>';
						$h .= '<td class="text-center">';

						if($eOperationAsset->acceptUnattach()) {

							$text = s("Dissocier");

							if($eOperationAsset['mode'] === OperationAsset::ADD) {

								if(\asset\AssetLib::isInProgress($eOperation['accountLabel'])) {

									$confirm = s("Dissocier l'immobilisation en cours {value} de l'écriture ? Sa valeur d'acquisition sera diminuée du montant qui a été rattaché à l'immobilisation en cours.", encode($eAsset['description']));

								} else if(\asset\AssetLib::isGrant($eOperation['accountLabel'])) {

									$confirm = s("Dissocier la subvention {value} de l'écriture ? Sa valeur d'acquisition sera diminuée du montant qui a été rattaché à la subvention.", encode($eAsset['description']));

								} else {

									$confirm = s("Dissocier l'immobilisation {value} de l'écriture ? Sa valeur d'acquisition sera diminuée du montant qui a été rattaché à l'immobilisation.", encode($eAsset['description']));

								}

							} else {


								if(\asset\AssetLib::isInProgress($eOperation['accountLabel'])) {

									$confirm = s("Dissocier l'immobilisation en cours {value} de l'écriture ?", encode($eAsset['description']));

								} else if(\asset\AssetLib::isGrant($eOperation['accountLabel'])) {

									$confirm = s("Dissocier la subvention {value} de l'écriture ?", encode($eAsset['description']));

								} else {

									$confirm = s("Dissocier l'immobilisation {value} de l'écriture ?", encode($eAsset['description']));

								}

							}

							$h .= '<a data-ajax="'.\structure\StructureUi::urlConnected('/asset/:unattach', $eStructure).'" post-operation="'.$eOperation['id'].'" post-id="'.$eAsset['id'].'" class="btn btn-outline-primary" data-confirm="'.$confirm.'">'.$text.'</a>';

						}
					$h .= '</tr>';

				}

				$h .= '<tr>';
					$h .= '<th colspan="5">'.s("Total rattaché à l'écriture").'</th>';
					$h .= '<th class="text-end">'.\util\TextUi::money(round($cOperationAsset->sum(fn($e) => $e['amount']), 2)).'</th>';
				$h .= '</tr>';
			$h .= '</table>';
		$h .= '</div>';

		return $h;

	}

	public function getLinked(Operation $eOperation): string {

		if(
			($eOperation['cOperationHash']->empty() or $eOperation['cOperationHash']->count() < 2)
			and $eOperation['cOperationCashflow']->empty()
		) {
			return '';
		}

		$eStructure = \structure\Structure::getConnected();

		$h = '';

		if($eOperation['cOperationCashflow']->notEmpty()) {

			$h .= '<h3>';
				$h .= p("Opération bancaire liée", "Opérations bancaires liées", $eOperation['cOperationCashflow']->count());
				$h .= '  <span class="badge badge-primary">'.$eOperation['cOperationCashflow']->count().'</span>';
			$h .= '</h3>';

			$h .= '<div id="cashflow-list" class="stick-sm util-overflow-md mb-2">';

				$h .= '<table class="tr-even tr-hover">';

					$h .= '<thead class="thead-sticky">';
						$h .= '<tr>';

							$h .= '<th class="td-vertical-align-middle">';
								$h .= s("Date");
							$h .= '</th>';
							$h .= '<th class="td-vertical-align-middle">';
								$h .= s("Libellé");
							$h .= '</th>';
							$h .= '<th class="text-end td-vertical-align-top hide-md-up td-min-content">'.s("Montant").'</th>';
							$h .= '<th class="text-end td-vertical-align-top hide-sm-down td-min-content">'.s("Débit (D)").'</th>';
							$h .= '<th class="text-end td-vertical-align-top hide-sm-down td-min-content">'.s("Crédit (C)").'</th>';
						$h .= '</tr>';
					$h .= '</thead>';

					$h .= '<tbody>';

						foreach($eOperation['cOperationCashflow']->getColumnCollection('cashflow') as $eCashflow) {

							$details = [];

							$h .= '<tr name="cashflow-'.$eCashflow['id'].'">';

								$h .= '<td class="td-vertical-align-top td-min-content">';
									$h .= \util\DateUi::numeric($eCashflow['date']);
								$h .= '</td>';

								$h .= '<td class="td-vertical-align-top color-primary">';

									$h .= '<div class="cashflow-item-description">';

										$h .= '<a href="'.\bank\CashflowUi::url($eCashflow).'">'.encode($eCashflow->getMemo()).'</a>';

										if($details) {
											$h .= '<div class="cashflow-item-details">'.implode(' ', $details).'</a>';
										}

									$h .= '</div>';

								$h .= '</td>';

								$h .= '<td class="text-end t-highlight td-vertical-align-top hide-md-up">';
									$h .= \util\TextUi::money($eCashflow['amount']);
								$h .= '</td>';

								$h .= '<td class="text-end t-highlight td-vertical-align-top hide-sm-down">';
									$h .= $eCashflow['type'] === \bank\Cashflow::DEBIT ? \util\TextUi::money(abs($eCashflow['amount'])) : '';
								$h .= '</td>';

								$h .= '<td class="text-end t-highlight td-vertical-align-top hide-sm-down">';
									$h .= $eCashflow['type'] === \bank\Cashflow::CREDIT ? \util\TextUi::money(abs($eCashflow['amount'])) : '';
								$h .= '</td>';

							$h .= '</tr>';
						}

					$h .= '</tbody>';
				$h .= '</table>';
			$h .= '</div>';

		}

		if($eOperation['cOperationHash']->notEmpty()) {

			$h .= '<h3>';
				$h .= $eOperation['financialYear']->isCashReceipts() ? s("Groupe d'écritures") : s("Groupe d'écritures comptables");
				$h .= '  <span class="badge badge-primary">'.$eOperation['cOperationHash']->count().'</span>';
			$h .= '</h3>';

			$h .= '<div class="bg-background">';
				$h .= new \journal\JournalUi()->list(
					$eStructure,
					NULL,
					$eOperation['cOperationHash'],
					$eStructure['eFinancialYear'],
					readonly: TRUE,
					displayTotal: $eStructure['eFinancialYear']->isAccounting(),
					proofTags: $eStructure->canProof(),
					displayOccurred: FALSE, // Le résumé au-dessus la dit déjà, sous la date de l'écriture
				);
			$h .= '</div>';
		}

		return $h;

	}

	/**
	 * $isExcludingVat dit si le montant de la ligne est hors taxe, ce que seul son groupe établit : une ligne de TVA
	 * qui s'y rattache (`operation.p.php`).
	 */
	public function getSummary(Operation $eOperation, bool $isExcludingVat = TRUE): string {

		$eStructure = \structure\Structure::getConnected();

		$h = '<div class="util-block stick-xs mb-2">';
			$h .= '<dl class="util-presentation util-presentation-2">';

			$h .= '<dt>'.OperationUi::p('accountLabel')->label.'</dt>';
				$h .= '<dd>';
					$h .= '<span class="badge badge-reference">'.encode($eOperation['accountLabel']).'</span>';
					$h .= ' - '.encode($eOperation['account?']()->fetch(eFinancialYear: $eOperation['financialYear'])['description']);
					// La fiche sert aussi le registre des immobilisations : seul l'écran dont la page prépare les emprunts (`LoanLib::getByAccounts()`) y mène
					foreach($eStructure['loans'][$eOperation['accountLabel']] ?? new \Collection() as $eLoan) {
						// Le nom, lien pris dans la ligne sous le compte, se souligne au repos, comme tout lien posé dans un div d'une valeur d'util-presentation (component.css)
						$h .= '<div class="font-sm">'.\Asset::icon('bank').' '.s("<detail>Compte de l'emprunt</detail> {value}", ['detail' => '<span class="util-presentation-detail">', 'value' => '<a href="'.\loan\LoanUi::url($eLoan, $eStructure).'">'.encode($eLoan['name']).'</a>']).'</div>';
					}
				$h .= '</dd>';

				$h .= '<dt>'.OperationUi::p('paymentDate')->label.'</dt>';
				$h .= '<dd>';
					if($eOperation['paymentDate'] !== NULL) {
						$h .= \util\DateUi::numeric($eOperation['paymentDate']);
					}
				$h .= '</dd>';

				$h .= '<dt>'.OperationUi::getWriteLabel('date', $eOperation['financialYear']).'</dt>';
				$h .= '<dd>';
					$h .= \util\DateUi::numeric($eOperation['date']);
					$h .= ' - '.($eOperation['financialYear']->isCashReceipts() ? s("Année {value}", $eOperation['financialYear']->getLabel()) : s("Exercice {value}", $eOperation['financialYear']->getLabel()));
					if($eOperation['occurredAt'] !== $eOperation['date']) {
						$h .= '<div class="util-annotation">'.JournalUi::getOccurred($eOperation['occurredAt']).'</div>';
					}
				$h .= '</dd>';

				$h .= '<dt>'.OperationUi::p('paymentMethod')->label.'</dt>';
				$h .= '<dd>';
					if($eOperation['paymentMethod']->notEmpty()) {
						$h .= encode($eOperation['paymentMethod']['name']);
					}
				$h .= '</dd>';

				$h .= '<dt>'.($isExcludingVat ? OperationUi::p('amount')->label : s("Montant")).'</dt>';
				$h .= '<dd>'.\util\TextUi::money($eOperation['amount']).'</dd>';

				$h .= '<dt>'.OperationUi::getWriteLabel('type', $eOperation['financialYear']).'</dt>';
				$h .= '<dd>'.OperationUi::getTypeValue($eOperation, $eOperation['financialYear']).'</dd>';
				$h .= '<dt>'.OperationUi::p('description')->label.'</dt>';
				$h .= '<dd>';

					$description = encode($eOperation['description']);
					if($eOperation->acceptUpdateQuick()) {

						$eOperation->setQuickAttribute('structure', $eStructure['id']);
						$eOperation->setQuickAttribute('property', 'description');
						$h .= $eOperation->quick('description', $description, validate: ['canUpdate', 'acceptUpdateQuick']);

					} else {

						$h .= $description;

					}
					$h .= '</dd>';

				$h .= '<dt>'.OperationUi::getWriteLabel('document', $eOperation['financialYear']).'</dt>';
				$h .= '<dd>';
					if($eOperation['document'] === NULL) {

						$document = '<i>'.($eOperation['financialYear']->isCashReceipts() ? s("Non renseigné") : s("Non renseignée")).'</i>';

						if($eOperation->acceptUpdateQuick()) {

							$eOperation->setQuickAttribute('structure', $eStructure['id']);
							$eOperation->setQuickAttribute('property', 'document');
							$h .= $eOperation->quick('document', $document, validate: ['canUpdate', 'acceptUpdateQuick']);

						} else {

							$h .= $document;

						}

					} else if($eOperation['payment']->notEmpty()) {

						$url = match($eOperation['payment']['source']) {
							\payment\Payment::SALE => \selling\SaleUi::url($eOperation['payment']['sale']),
							\payment\Payment::INVOICE => \selling\InvoiceUi::url($eOperation['payment']['invoice']),
							\payment\Payment::INVOICING => \invoicing\InvoicingUi::url($eOperation['payment']['invoicing']),
							\payment\Payment::WALLET => \selling\CustomerUi::url($eOperation['wallet']['customer']),
						};

						$document = $eOperation['document'] ? $eOperation['document'] : match($eOperation['payment']['source']) {
							\payment\Payment::SALE => \selling\SaleUi::getName($eOperation['payment']['sale']),
							\payment\Payment::INVOICE => \selling\InvoiceUi::getName($eOperation['payment']['invoice']),
							\payment\Payment::INVOICING => \invoicing\InvoicingUi::getName($eOperation['payment']['invoicing']),
							\payment\Payment::WALLET => \payment\WalletUi::getText($eOperation['wallet']['source']),
						};

						if($eOperation['payment']['source'] === \payment\Payment::INVOICING) {
							$document = \Asset::image('main', 'facturation-electronique-logo.png', ['style' => 'height: 1rem; margin-right: 0.5rem;']).$document;
						}

						$h .= '<a href="'.$url.'">'.$document.'</a>';

					} else if($eOperation['cash']->notEmpty()) {

						$h .= '<a href="'.\structure\StructureUi::urlCash(eStructure:  $eStructure).'&register='.$eOperation['cash']['register']['id'].'&id='.$eOperation['cash']['id'].'">'.\cash\CashUi::getName($eOperation['cash']).'</a>';

					} else {

						if($eOperation->acceptUpdateQuick()) {

							$eOperation->setQuickAttribute('structure', $eStructure['id']);
							$eOperation->setQuickAttribute('property', 'document');
							$h .= $eOperation->quick('document', encode($eOperation['document']), validate: ['canUpdate', 'acceptUpdateQuick']);

						} else {

							$h .= encode($eOperation['document']);

						}

					}
				$h .= '</dd>';


				$h .= '<dt>'.OperationUi::p('thirdParty')->label.'</dt>';
				$h .= '<dd>';

					if($eOperation['thirdParty']->notEmpty()) {

						$thirdParty = encode($eOperation['thirdParty']->getName());

					} else {

						$thirdParty = '<i>'.s("Non indiqué").'</i>';

					}

					if($eOperation->acceptUpdateQuick()) {

						$eOperation->setQuickAttribute('structure', $eStructure['id']);
						$eOperation->setQuickAttribute('property', 'thirdParty');
						$h .= $eOperation->quick('thirdParty', $thirdParty, validate: ['canUpdate', 'acceptUpdateQuick']);

					} else {

						$h .= $thirdParty;

					}

					$h .= '</dd>';
				$h .= '<dt>'.s("Créée").'</dt>';
				$h .= '<dd>'.s("le {date} par {name}", ['name' => ($eOperation['createdBy']->notEmpty() ? $eOperation['createdBy']->getName() : '-'), 'date' => \util\DateUi::numeric($eOperation['createdAt'], \util\DateUi::DATE_HOUR_MINUTE)]).'</dd>';

			$h .= '</dl>';
		$h .= '</div>';

		return $h;

	}
}
