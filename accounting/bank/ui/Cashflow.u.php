<?php
namespace bank;

class CashflowUi {

	use \Notifiable;

	public function __construct() {
		\Asset::js('bank', 'cashflow.js');
		\Asset::css('bank', 'cashflow.css');
		\Asset::css('company', 'company.css');
		\Asset::css('journal', 'journal.css');
	}

	public function getSummarize(\structure\Structure $eStructure, BankAccount $eBankAccount, int $nSuggestion, bool $hasCashflow, bool $showImportBanner = FALSE): string {

		$h = self::getInactive($eStructure, $eBankAccount);

		// La tuile se rend masquée à zéro, parce que la réponse d'un geste peut la faire apparaître : une
		// opération dont on écarte le justificatif redevient candidate à ses factures
		if($eStructure->canManageAccounting() and $hasCashflow) {
			$h .= '<div id="'.self::getReconciliateTileId($eBankAccount).'" class="mb-2'.(($nSuggestion === 0) ? ' hide' : '').'">'.self::getReconciliateTile($eStructure, $nSuggestion, $eBankAccount).'</div>';
		}

		$h .= self::getConnection($eStructure, $eBankAccount);

		if($showImportBanner) {

			$h .= '<div class="util-block-info mb-1">';
				$h .= '<p>'.($eStructure['eFinancialYear']->isCashReceipts() ? s("Vous pouvez maintenant importer vos opérations dans votre livre des recettes.") : s("Vous pouvez maintenant importer vos opérations dans votre comptabilité.")).'</p>';
				$h .= '<a href="'.\structure\StructureUi::urlBase($eStructure).'/import/ventes:synthese" class="btn btn-primary">'.($eStructure['eFinancialYear']->isCashReceipts() ? s("Importer dans le livre") : s("Importer en comptabilité")).'</a>';
			$h .= '</div>';

		}

		return $h;

	}

	/**
	 * Le nœud de la tuile, un par compte : la réponse d'un geste ne remplit que celui du compte dont le
	 * nombre change (`ReconciliateUi::getRefresh()`), et l'écran de tous les comptes a le sien.
	 */
	public static function getReconciliateTileId(BankAccount $eBankAccount): string {
		return 'reconciliate-link-payment'.($eBankAccount->empty() ? '' : '-'.$eBankAccount['id']);
	}

	/**
	 * Les paiements à rapprocher en tuile, comme sur la page des factures (`\selling\InvoiceUi::getFigures()`), la
	 * flamme du bouton qu'elle remplace devant son intitulé. Sous l'onglet d'un compte, elle compte ses seules
	 * opérations et mène au rapprochement borné à ce compte ; sans compte, à celui de tous. Elle dit qu'on vient
	 * de la banque. Rien à zéro.
	 */
	public static function getReconciliateTile(\structure\Structure $eStructure, int $nSuggestion, BankAccount $eBankAccount = new BankAccount()): string {

		if($nSuggestion === 0) {
			return '';
		}

		$tile = \main\DesignUi::getFigure(
			p("{value} paiement", "{value} paiements", $nSuggestion),
			\Asset::icon('fire').' '.s("À rapprocher"),
			\preaccounting\ReconciliateUi::url('bank', eStructure: $eStructure, source: 'all', eBankAccount: $eBankAccount),
			'order',
			labelTop: TRUE
		);

		return \main\DesignUi::getFigures([$tile], layout: 'overflow');

	}

	/** Un compte désactivé, que la tête des opérations et celle des imports disent de la même façon. */
	public static function getInactive(\structure\Structure $eStructure, BankAccount $eBankAccount): string {

		if(
			$eStructure->canManageAccounting() === FALSE or
			$eBankAccount->exists() === FALSE or
			$eBankAccount->acceptReactivate() === FALSE
		) {
			return '';
		}

		$h = '<div class="util-block-info">';
			$h .= '<h3>'.s("Ce compte bancaire est désactivé").'</h3>';
			$h .= '<p>'.s("Vous ne pouvez plus y importer de relevé. Ses opérations restent visibles et se rapprochent comme avant.").'</p>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * La connexion à la banque à renouveler ou qui ne répond plus, en tête des opérations comme des imports.
	 * L'état se pose sur le compte par `ImportLib::fillConnection()` ou par la page des opérations.
	 */
	public static function getConnection(\structure\Structure $eStructure, BankAccount $eBankAccount): string {

		$h = '';

		$reconnect = AggregatorUi::url($eStructure, AggregatorUi::RECONNECT);

		if($reconnect !== NULL and $eBankAccount->exists() and $eBankAccount['enableBankingAccountId']) {

			// Un accès arrivé à son terme n'est pas une panne : la banque borne dans le temps ce qu'elle
			// accorde, et le renouveler est un geste attendu, pas une alerte.
			if($eBankAccount['isEnableBankingAccessValid'] === FALSE) {

				$h .= '<div class="util-block-info mb-1">';
					$h .= \Asset::icon('arrow-repeat', ['class' => 'util-block-icon']);
					$h .= '<div class="util-block-info-text">';
						$h .= '<div class="util-block-info-title">';
						$h .= s("La connexion à votre compte bancaire {bank} est à renouveler.", ['bank' => encode($eBankAccount['aspspName'])]).'</div>';
						$h .= '<div class="util-block-info-help">'.s("Votre banque limite l'accès accordé dans le temps : la connexion se renouvelle périodiquement, et en quelques clics, la synchronisation de vos opérations bancaires reprend aussitôt.").'</div>';
					$h .= '</div>';
					$h .= '<div class="util-block-info-actions">';
						$h .= '<a data-ajax="'.$reconnect.'" post-id="'.$eBankAccount['id'].'" class="btn btn-primary">'.s("Renouveler la connexion à mon compte bancaire").'</a>';
					$h .= '</div>';
				$h .= '</div>';

			} else if($eBankAccount['isEnableBankingMute']) {

				$content = '<p>'.s("La connexion à votre compte bancaire {bank} ne fonctionne plus, vos opérations bancaires ne sont plus importées.", ['bank' => encode($eBankAccount['aspspName'])]).'</p>';
				$content .= '<a data-ajax="'.$reconnect.'" post-id="'.$eBankAccount['id'].'" class="btn btn-primary">'.s("Reconnecter mon compte bancaire").'</a>';

				$h .= \main\DesignUi::getCallout('warning', $content, 'mb-1');

			}

		}

		return $h;

	}

	/**
	 * La question que pose la liste quand la précomptabilité l'a ouverte pour un règlement : lequel
	 * des relevés porte cet encaissement.
	 *
	 * Le règlement s'affiche en entier parce que la recherche seule ne le dit pas : elle borne un
	 * montant et une période, elle ne nomme ni la vente ni le client.
	 */
	public function getPendingPaymentHeader(\structure\Structure $eStructure, \payment\Payment $ePayment, ?string $month): string {

		if($ePayment->empty()) {
			return '';
		}

		$reference = match($ePayment['source']) {
			\payment\Payment::INVOICE => \selling\InvoiceUi::link($ePayment['invoice']),
			\payment\Payment::SALE => \selling\SaleUi::link($ePayment['sale']),
			\payment\Payment::INVOICING => \invoicing\InvoicingUi::link($ePayment['invoicing']),
			\payment\Payment::WALLET => '<a href="'.\selling\CustomerUi::url($ePayment['wallet']['customer']).'?tab=wallet" class="btn btn-sm btn-outline-number">'.s("Cagnotte").'</a>',
		};

		// ⚠️ Un règlement annoncé et jamais encaissé ne porte ni date ni montant : c'est la vente qu'il
		// solde qui les donne. L'écran des règlements sans trace en envoie depuis qu'il propose le
		// rapprochement plutôt qu'une saisie, et le bandeau levait sur une date nulle.
		$eSale = $ePayment['sale'];

		$date = $ePayment['paidAt'] ?? ($eSale->notEmpty() ? $eSale['deliveredAt'] : NULL);
		$amount = $ePayment['amountIncludingVat'] ?? ($eSale->notEmpty() ? $eSale['priceIncludingVat'] : NULL);

		$eCustomer = $ePayment['eCustomer'];
		$eThirdParty = $ePayment['eThirdParty'];

		if($eCustomer->notEmpty()) {
			$counterpart = encode($eCustomer->getName());
		} else if($eThirdParty->notEmpty()) {
			$counterpart = encode($eThirdParty['name']);
		} else {
			$counterpart = '';
		}

		$question = '<div>';

			$question .= '<h4>'.s("Quelle opération bancaire correspond à ce règlement ?").'</h4>';

			$question .= '<div class="flex-buttons">';
				if($date !== NULL) {
					$question .= \util\DateUi::numeric($date);
				}
				$question .= $reference;
				if($counterpart !== '') {
					$question .= '<span>'.$counterpart.'</span>';
				}
				// ⚠️ Le nom vient du règlement et non de sa méthode : `MethodLib::ask()` rend un élément
				// **vide** dès que la méthode ne figure plus parmi celles de la structure, et lire son
				// nom laissait alors un « Undefined array key ». `methodName` est l'instantané que le
				// règlement porte, et il ne s'efface jamais.
				$question .= '<span>'.encode($ePayment['methodName']).'</span>';
				if($amount !== NULL) {
					$question .= '<b>'.\util\TextUi::money($amount).'</b>';
				}
			$question .= '</div>';

		$question .= '</div>';

		$back = ($month !== NULL)
			? '<a href="'.\preaccounting\PreaccountingUi::getPendingUrl($eStructure, $month).'" class="btn btn-outline-primary">'.s("Revenir aux règlements sans trace").'</a>'
			: '';

		$h = '<div class="util-block-info mb-1">';
			$h .= \main\DesignUi::getActionBar($question, $back);
		$h .= '</div>';

		return $h;

	}

	/**
	 * @param BankAccount $eBankAccount vide quand la liste mêle les opérations de plusieurs comptes : chaque ligne nomme
	 * alors le sien
	 */
	public function list(
		\structure\Structure $eStructure,
		\Collection $cCashflow,
		BankAccount $eBankAccount,
		Import $eImport,
		\Search $search,
		bool $isStart,
		bool $canImport,
		\Collection $cFinancialYear,
		\payment\Payment $ePaymentPending = new \payment\Payment(),
		?string $month = NULL,
		bool $hasLettering = FALSE,
		array $gaps = ['before' => [], 'end' => [], 'financialYear' => []],
		?float $amountToJustify = NULL,
		int $nCashflow = 0,
		string $origin = 'operations',
		bool $canConnect = FALSE
	): string {

		\Asset::css('bank', 'cashflow.css');

		$isCashReceipts = $eStructure['eFinancialYear']->isCashReceipts();

		if($isStart) {
			return new ImportUi()->getStart($eStructure, $eBankAccount, $canImport, $origin, $canConnect);
		}

		if($cCashflow->empty()) {
			return '<div class="util-empty">'.s("Aucune opération bancaire ne correspond à vos critères de recherche.").'</div>';
		}

		$showMonthHighlight = str_starts_with($search->getSort(), 'date');

		// Les opérations à justifier se trient aussi par montant, et leur total compte tout le filtre
		$isToJustify = ($amountToJustify !== NULL);

		$h = '';

		if($eImport->exists() === TRUE) {

			$h .= \main\DesignUi::getCallout('info', s(
				"Vous visualisez actuellement les opérations bancaires correspondant à l'import #{id} du {date}.",
				[
					'id' => GET('import'),
					'date' => \util\DateUi::numeric($eImport['createdAt'], \util\DateUi::DATE),
				]
			));

		}

		// Désigner l'opération qui correspond à un règlement est une question fermée : tout ce que la
		// liste propose par ailleurs (saisie comptable, sélection groupée, page de l'opération) sort de
		// l'écran le temps d'y répondre.
		$isPendingChoice = $ePaymentPending->notEmpty();

		$hasAccounting = (
			$isPendingChoice === FALSE and
			$eStructure->usesAccounting() and
			$eStructure->canManageAccounting()
		);

		if($hasAccounting) {
			\Asset::js('bank', 'cashflow.js');
		}

		$hasLettering = ($hasAccounting and $hasLettering);

		$annotationUi = new AnnotationUi();
		$bankAccountUi = new BankAccountUi();
		$hasAnnotationActions = ($isPendingChoice === FALSE and $eStructure->canManageAccounting());

		$h .= '<div id="cashflow-list" class="bank-cashflow-list" onrender="BankAnnotation.restoreList(this)">';

			// Les colonnes sont celles du gabarit de .bank-cashflow-list-grid (cashflow.css), où chaque cellule se
			// place par sa classe : une colonne absente n'a pas de cellule, et sa piste tombe à zéro. Au téléphone,
			// chaque opération devient une carte du socle (util-list-cards), le libellé en sujet, le montant au bout,
			// le contexte du libellé, les repères et le chevron sur la seconde rangée (cashflow.css). L'ordre des cellules est celui de la carte : au
			// bureau, chacune prend sa colonne et la première rangée de son rang.
			$h .= '<div class="util-table util-table-even util-table-hover util-table-sticky util-table-stack util-table-stack-compact util-table-stack-sort util-list-cards bank-cashflow-list-grid'.($showMonthHighlight ? ' bank-cashflow-list-by-day' : '').'"'.($hasAccounting ? ' data-batch="#batch-cashflow" '.\main\DesignUi::getListPress() : '').'>';

				$h .= '<div class="util-table-head" data-label="'.s("Trier par").'">';

					if($hasAccounting) {
						$h .= '<div class="bank-cashflow-list-check util-table-stack-table-only"></div>';
					}

					$h .= '<div class="bank-cashflow-list-memo">';
						$label = s("Libellé");
						$h .= ($search ? $search->linkSort('memo', $label) : $label);
					$h .= '</div>';

					// Le tri par montant, que le bureau porte sur la colonne Débit, se lit dans la rangée des tris de la carte
					if($isToJustify) {
						$h .= '<div class="bank-cashflow-list-amount text-end util-table-stack-card-only">'.$search->linkSort('amount', s("Montant")).'</div>';
					}

					$h .= '<div class="bank-cashflow-list-date">';
						$label = s("Date");
						$h .= ($search ? $search->linkSort('date', $label) : $label);
					$h .= '</div>';
					$h .= '<div class="bank-cashflow-list-state util-table-stack-table-only"></div>';
					if($eStructure->canManageAccounting()) {
						$h .= '<div class="bank-cashflow-list-suggestion util-table-stack-table-only"></div>';
					}

					$h .= '<div class="bank-cashflow-list-debit util-table-veil text-end util-table-stack-table-only">'.($isToJustify ? $search->linkSort('amount', $isCashReceipts ? s("Sortie") : s("Débit (D)")) : ($isCashReceipts ? s("Sortie") : s("Débit (D)"))).'</div>';
					$h .= '<div class="bank-cashflow-list-credit util-table-veil text-end util-table-stack-table-only">'.($isCashReceipts ? s("Entrée") : s("Crédit (C)")).'</div>';
					if($hasAccounting) {
						$h .= '<div class="bank-cashflow-list-accounting util-table-stack-table-only">'.($isCashReceipts ? s("Livre des recettes") : s("Comptabilité")).'</div>';
					}
					if($hasLettering) {
						$h .= '<div class="bank-cashflow-list-lettering util-table-stack-table-only"></div>';
					}
					$h .= '<div class="bank-cashflow-list-gear util-table-stack-table-only"></div>';
				$h .= '</div>';

				$lastMonth = NULL;
				$lastDay = NULL;

				// Les mois qui ont au moins une opération à cocher : leur intertitre porte la case qui les coche toutes.
				$checkableMonths = [];

				if($hasAccounting) {
					foreach($cCashflow as $eCashflow) {
						if($eCashflow['canAllocateGroup'] ?? FALSE) {
							$checkableMonths[substr($eCashflow['date'], 0, 7)] = TRUE;
						}
					}
				}

				foreach($cCashflow as $eCashflow) {

					foreach($gaps['before'][$eCashflow['id']] ?? [] as $gap) {
						$h .= $this->getGap($eStructure, $eBankAccount, $gap);
					}

					if(
						$showMonthHighlight and
						($lastMonth === NULL or $lastMonth !== substr($eCashflow['date'], 0, 7))
					) {

						$lastMonth = substr($eCashflow['date'], 0, 7);

						$h .= '<div class="util-table-title util-table-stack-table-only">';
							$label = mb_ucfirst(\util\DateUi::textual($eCashflow['date'], \util\DateUi::MONTH_YEAR));

							// Le nom du mois nomme la case qui coche toutes ses opérations.
							if(isset($checkableMonths[$lastMonth])) {
								$h .= '<label>';
									$h .= new \util\FormUi()->inputCheckbox(NULL, '1', [
										'class' => 'batch-all batch-all-group bank-cashflow-list-month-check',
										'data-month' => $lastMonth,
										'onclick' => 'CashflowList.toggleMonthSelection(this)',
									]);
									$h .= $label;
								$h .= '</label>';
							} else {
								$h .= $label;
							}
						$h .= '</div>';

					}

					// Au téléphone, la date d'une opération passe dans l'intertitre de son jour, qui remplace celui
					// du mois, et la ligne garde sa largeur pour le libellé
					if(
						$showMonthHighlight and
						$lastDay !== $eCashflow['date']
					) {

						$lastDay = $eCashflow['date'];

						$h .= '<div class="util-table-title bank-cashflow-list-day util-table-stack-card-only">';
							$h .= \util\DateUi::getDayName((int)date('N', strtotime($eCashflow['date']))).' '.\util\DateUi::textual($eCashflow['date'], \util\DateUi::DAY_MONTH);
						$h .= '</div>';

					}

					$class = [];
					if($eCashflow['status'] === CashflowElement::DELETED) {
						$class[] = 'cashflow-strikethrough';
					}

					$details = [];

					['icons' => $icons, 'operationBadge' => $operationBadge] = $this->getStates($eStructure, $eCashflow, $hasAccounting, $isCashReceipts);

					if($eCashflow['eLoan']->notEmpty()) {
						$details[] = '<a href="'.\loan\LoanUi::url($eCashflow['eLoan'], $eStructure).'" class="badge badge-accounting">'.\Asset::icon('bank').' '.encode($eCashflow['eLoan']['name']).'</a>';
					}

					if($eCashflow['accountingGap'] !== 0.0) {

						$details[] = ReconciliationUi::getAccountingGap($eStructure, $eCashflow['accountingGap'], $eStructure->conf(\account\Configuration::class)['reconciliationDifferenceAmountMax']);

					} else if(
						$eCashflow['cReconciliation']->count() > 0 and
						$eCashflow->getReconciliationMissing() !== 0.0 and
						abs($eCashflow->getReconciliationMissing()) <= $eStructure->conf(\account\Configuration::class)['reconciliationDifferenceAmountMax']
					) {

						$automatic = ' <span class="util-annotation">';
							$automatic .= s("{icon} Écart de {amount}", ['icon' => \Asset::icon('plus-slash-minus'), 'amount' => \util\TextUi::money(abs($eCashflow->getReconciliationMissing()))]);
						$automatic .= '</span>';
						$details[] = $automatic;

					}

					if($eStructure->canProof()) {

						$proofUi = new \proof\ProofUi();

						$icons = [...$icons, ...$proofUi->getCashflowStates($eCashflow)];

						$tags = $proofUi->getTags($eCashflow);

						if($tags !== '') {
							$details[] = $tags;
						}

					}

					$accounting = $hasAccounting ? $this->getAccounting($eStructure, $eCashflow, $cFinancialYear) : ['cell' => '', 'menu' => '', 'button' => '', 'swipe' => ''];

					// Le rang ouvre la page de l'opération, sauf sur la question fermée d'un règlement à désigner
					if($isPendingChoice === FALSE) {
						$class[] = 'util-table-row-open';
					}

					$h .= '<div class="'.join(' ', ['util-table-row', ...$class]).'">';

						if($hasAccounting) {

							$h .= '<div class="bank-cashflow-list-check batch-checkbox">';

								// La date voyage avec la case : c'est elle qui désigne, côté navigateur,
								// l'opération la plus ancienne de la sélection, celle dont le formulaire
								// reprend les valeurs. L'ordre du tableau, lui, suit la recherche en cours.
								// Les exercices qui acceptent l'opération voyagent aussi : la barre d'actions
								// n'offre que ceux qui les acceptent toutes.
								if($eCashflow['canAllocateGroup'] ?? FALSE) {

									$batch = $cFinancialYear
										->find(fn(\financialYear\FinancialYear $eFinancialYear) => $eCashflow->acceptFinancialYear($eFinancialYear))
										->makeArray(fn(\financialYear\FinancialYear $eFinancialYear) => 'financialYear-'.$eFinancialYear['id']);

									// util-checkbox désigne la case au socle, qui la sort du sujet de la carte. Le span lui rend
									// au bureau une ligne de texte, donc la ligne de base que la date et le libellé partagent
									// avec elle, et que le label en flex du socle lui retirerait.
									$input = '<input type="checkbox" name="batch[]" value="'.$eCashflow['id'].'" data-date="'.$eCashflow['date'].'" data-month="'.substr($eCashflow['date'], 0, 7).'" data-amount="'.$eCashflow['amount'].'" '.attr('data-batch', implode(' ', $batch)).' oninput="CashflowList.changeSelection()" />';
									$h .= \main\DesignUi::getCheckbox('label', '<span>'.$input.'</span>');
								}

							$h .= '</div>';

						}

						$h .= '<div class="bank-cashflow-list-memo">';

							$h .= '<div class="cashflow-item-description">';

								$h .= self::getMemo($eCashflow);

								if($eBankAccount->empty() and $eCashflow['account']->notEmpty()) {
									$h .= '<div class="util-annotation">'.\Asset::icon('bank').' '.encode($bankAccountUi->getName($eCashflow['account'])).'</div>';
								}

								$h .= '<div class="cashflow-item-details" id="cashflow-item-details-'.$eCashflow['id'].'">'.implode(' ', $details).$annotationUi->getMarker($eCashflow, $hasAnnotationActions).'</div>';
								$h .= $annotationUi->getRow($eCashflow, $hasAnnotationActions);

							$h .= '</div>';

						$h .= '</div>';

						$h .= '<div class="bank-cashflow-list-amount text-end util-table-stack-action util-table-stack-action-strong util-table-stack-card-only">';
							$h .= self::getSignedAmount($eCashflow);
						$h .= '</div>';

						// Triée par date, la carte a l'intertitre de son jour ; triée autrement, la date ouvre sa seconde rangée
						$h .= '<div class="bank-cashflow-list-date '.($showMonthHighlight ? 'util-table-stack-table-only' : 'util-table-stack-date').'">';
							$h .= \util\DateUi::numeric($eCashflow['date']);
						$h .= '</div>';

						$h .= '<div class="bank-cashflow-list-state">'.implode('', $icons).'</div>';

						// La flamme d'un rapprochement suggéré, devant les montants. La suggestion et ses gestes vont à qui gère la
						// comptabilité, comme le bouton de la page des rapprochements ; le nœud se remplit aussi par la réponse
						// d'un geste qui change la répartition (`ReconciliateUi::getRefresh()`).
						if($eStructure->canManageAccounting()) {
							$h .= \preaccounting\ReconciliateUi::getTag($eCashflow, 'bank-cashflow-list-suggestion');
						}

						$h .= '<div class="bank-cashflow-list-debit util-table-veil text-end util-table-stack-table-only color-danger">';
							$h .= match($eCashflow['type']) {
								CashflowElement::DEBIT => \util\TextUi::money($eCashflow['amount']),
								default => '',
							};
						$h .= '</div>';

						$h .= '<div class="bank-cashflow-list-credit util-table-veil text-end util-table-stack-table-only color-success">';
							$h .= match($eCashflow['type']) {
								CashflowElement::CREDIT => \util\TextUi::money(abs($eCashflow['amount'])),
								default => '',
							};
						$h .= '</div>';

						if($hasAccounting) {

							$h .= '<div class="bank-cashflow-list-accounting util-table-stack-table-only">';
								$h .= $operationBadge.$accounting['cell'];
							$h .= '</div>';

						}

						if($hasLettering) {

							$h .= '<div class="bank-cashflow-list-lettering">';
								$h .= '<div class="cashflow-letterings">'.$this->getLetterings($eStructure, $eCashflow).'</div>';
							$h .= '</div>';

						}

						// Au téléphone, le plateau du glissé porte les gestes que la roue du rang donne au bureau
						if($hasAnnotationActions) {
							$h .= \main\DesignUi::getListSwipe($this->getSwipe($eCashflow, $accounting), 'div');
						}

						// Le chevron se tient sous le montant, que la carte ait ou non une seconde rangée : à sa droite, le
						// montant ne s'alignerait pas sur celui des autres cartes
						$h .= '<div class="bank-cashflow-list-gear text-center util-table-stack-action util-table-stack-action-below">';

							if($isPendingChoice) {

								// L'origine s'écrit ici et ne se relit pas de l'URL courante : la réécriture d'un
								// écran de structure pose son propre `origin=internal`, qui recouvre celui qu'un
								// lien y aurait mis. Seul l'écran des règlements sans trace passe un règlement.
								if($eStructure->canManageAccounting() and $eCashflow->acceptReconciliateDocument()) {
									$h .= '<a href="'.\structure\StructureUi::urlConnected('/bank/reconciliation:create', $eStructure).'&cashflow='.$eCashflow['id'].'&payment='.$ePaymentPending['id'].'&origin=pending&month='.$month.'" class="btn btn-primary">'.s("Rapprocher").'</a>';
								}

							} else {

								// La roue du bureau, à droite de la colonne Comptabilité, porte les gestes de la page de l'opération
								if($hasAnnotationActions) {
									$h .= $this->getRowGear($eStructure, $eCashflow);
								}

								// Le lien du chevron couvre le rang (util-table-row-open) : le rang ouvre la page de l'opération
								$h .= '<a href="'.self::url($eCashflow).'">'.\Asset::icon('chevron-right').'</a>';

							}

						$h .= '</div>';

					$h .= '</div>';
				}

				foreach($gaps['end'] as $gap) {
					$h .= $this->getGap($eStructure, $eBankAccount, $gap);
				}

				if($isToJustify) {

					$h .= '<div class="util-table-row bank-cashflow-list-total">';
						$h .= '<div class="bank-cashflow-list-total-label">'.p("{value} opération à justifier", "{value} opérations à justifier", $nCashflow).'</div>';
						// Signé et en rouge comme les débits qu'il additionne
						$color = ($amountToJustify < 0) ? ' color-danger' : '';
						$h .= '<div class="bank-cashflow-list-amount text-end util-table-stack-action util-table-stack-action-strong util-table-stack-card-only'.$color.'">'.\util\TextUi::money($amountToJustify).'</div>';
						$h .= '<div class="bank-cashflow-list-debit util-table-veil text-end util-table-stack-table-only'.$color.'">'.\util\TextUi::money($amountToJustify).'</div>';
					$h .= '</div>';

				}

			$h .= '</div>';

		$h .= '</div>';

		if($hasAccounting) {
			$h .= $this->getBatch($eStructure, $cFinancialYear);
		}

		return $h;

	}

	/**
	 * La roue d'un rang de la liste, au bureau : les gestes de la page de l'opération (`getGestures()`), dans leur
	 * ordre, ceux du justificatif sous leur intertitre, avant la suppression (demandé le 2026-12-12). « Annoter » y
	 * perd l'id de son disque, que les réponses des annotations remplacent par le disque de la page (`annotation.v.php`).
	 */
	protected function getRowGear(\structure\Structure $eStructure, Cashflow $eCashflow): string {

		['first' => $first, 'last' => $last] = $this->getGestures($eStructure, $eCashflow);

		$items = $this->getGearItems($first);

		$proofItems = $eStructure->canProof() ? new \proof\ProofUi()->getActions($eCashflow) : '';

		if($proofItems !== '') {

			if($items !== '') {
				$items .= '<div class="dropdown-divider"></div>';
			}

			$items .= '<div class="dropdown-subtitle">'.s("Justificatifs").'</div>';
			$items .= $proofItems;

		}

		if($last !== []) {
			$items .= '<div class="dropdown-divider"></div>';
			$items .= $this->getGearItems($last);
		}

		if($items === '') {
			return '';
		}

		return '<span class="bank-cashflow-list-row-gear util-table-stack-table-only">'.\main\DesignUi::getGear($items, encode(self::getTitle($eCashflow)), 'btn-sm').'</span>';

	}

	/** @param list<array{label: string, icon: string, attributes: array<string, mixed>}> $gestures */
	protected function getGearItems(array $gestures): string {

		$h = '';

		foreach($gestures as $gesture) {
			$h .= '<a '.attrs(array_diff_key($gesture['attributes'], ['id' => TRUE]) + ['class' => 'dropdown-item']).'>'.$gesture['label'].'</a>';
		}

		return $h;

	}

	/**
	 * Le plateau du glissé d'une carte, au téléphone : « Écritures » quand des écritures peuvent être créées pour
	 * l'opération, qui ouvre le menu de la colonne Comptabilité du bureau, puis « Annoter » au bord, qu'il découvre
	 * en premier. Un import vers la comptabilité n'y a pas sa place (décidé le 2026-12-04) : il reste dans la colonne
	 * et sur la page de l'opération, comme les autres gestes, la suppression comprise.
	 *
	 * @param array{cell: string, menu: string, button: string, swipe: string} $accounting
	 */
	protected function getSwipe(Cashflow $eCashflow, array $accounting): string {

		$h = '';

		if($accounting['swipe'] !== '') {
			$h .= \main\DesignUi::getListSwipeAction('plus-lg', s("Écritures"), 'success', 'data-dropdown="bottom-end"');
			$h .= '<div class="dropdown-list">'.$accounting['swipe'].'</div>';
		}

		$h .= \main\DesignUi::getListSwipeAction('chat-left-text', s("Annoter"), 'secondary', attrs(array_diff_key(AnnotationUi::getActionAttributes($eCashflow), ['id' => TRUE])));

		return $h;

	}

	/**
	 * Les repères de la colonne d'état d'une opération, et le badge des écritures de la colonne Comptabilité. Un
	 * repère est une icône nue et grise par genre de chose rattachée (décidé le 2026-11-30), qui l'ouvre ; quand le
	 * genre en compte plusieurs, il porte leur nombre et ouvre la page de l'opération, qui les montre toutes.
	 *
	 * @return array{icons: list<string>, operationBadge: string}
	 */
	public function getStates(\structure\Structure $eStructure, Cashflow $eCashflow, bool $hasAccounting, bool $isCashReceipts): array {

		$icons = [];
		$kinds = [];

		foreach($eCashflow['cReconciliation'] as $eReconciliation) {

			// Une facture électronique se range avec les factures
			$kind = match($eReconciliation['source']) {
				Reconciliation::INVOICE, Reconciliation::INVOICING => Reconciliation::INVOICE,
				default => $eReconciliation['source'],
			};

			$kinds[$kind][] = [
				'link' => ReconciliationUi::url($eReconciliation),
				'tooltip' => $this->getReconciliationTooltip($eCashflow, $eReconciliation),
				'number' => match($eReconciliation['source']) {
					Reconciliation::INVOICE => \selling\InvoiceUi::getNumber($eReconciliation['invoice']),
					Reconciliation::INVOICING => \invoicing\InvoicingUi::getNumber($eReconciliation['invoicing']),
					default => NULL,
				},
			];

		}

		foreach($kinds as $kind => $items) {

			$icon = self::getReconciliationIcon($kind);

			if(count($items) === 1) {
				$icons[] = self::getLinkIcon($items[0]['link'], $icon, $items[0]['tooltip']);
				continue;
			}

			$tooltip = match($kind) {
				Reconciliation::INVOICE => self::getInvoicesTooltip(array_column($items, 'number')),
				Reconciliation::SALE => p("{value} vente", "{value} ventes", count($items)),
				Reconciliation::WALLET => p("{value} cagnotte", "{value} cagnottes", count($items)),
				Reconciliation::CASH => p("{value} opération de caisse", "{value} opérations de caisse", count($items)),
			};

			$icons[] = self::getLinkIcon(self::url($eCashflow), $icon, $tooltip, count($items));

		}

		// Un groupe d'écritures par hash, qu'il vienne d'un rapprochement ou d'une saisie
		$operations = [];

		foreach($this->getOperationGroups($eCashflow) as $cOperationCashflow) {
			$operations[] = $this->getOperationLink($eStructure, $cOperationCashflow);
		}

		$operationIcon = '';
		$operationBadge = '';

		if($operations !== []) {

			$nOperation = array_sum(array_column($operations, 'number'));

			if(count($operations) === 1) {

				$url = $operations[0]['url'];
				$tooltip = match($isCashReceipts) {
					TRUE => $operations[0]['validated'] ? s("Écritures validées") : s("Écritures"),
					FALSE => $operations[0]['validated'] ? s("Écritures comptables validées") : s("Écritures comptables"),
				};
				$operationIcon = self::getLinkIcon($url, 'journal-bookmark', $tooltip);

			} else {

				$url = self::url($eCashflow);
				$tooltip = $isCashReceipts ? p("{value} groupe d'écritures", "{value} groupes d'écritures", count($operations)) : p("{value} jeu d'écritures comptables", "{value} jeux d'écritures comptables", count($operations));
				$operationIcon = self::getLinkIcon($url, 'journal-bookmark', $tooltip, count($operations));

			}

			// Au bureau, la colonne Comptabilité dit combien d'écritures, en badge à la taille du bouton
			// « Ajouter » qu'il remplace dans la même colonne
			$operationBadge = self::getOperationBadge($url, $nOperation);

			// Le repère des écritures reste dans la colonne d'état au téléphone, qui n'affiche pas la colonne Comptabilité
			$icons[] = $hasAccounting ? '<span class="util-table-stack-card-only">'.$operationIcon.'</span>' : $operationIcon;

		}

		return ['icons' => $icons, 'operationBadge' => $operationBadge];

	}

	/** Le badge qui dit combien d'écritures, dans une colonne Comptabilité, et qui y mène. */
	public static function getOperationBadge(string $url, int $nOperation): string {

		return '<a href="'.$url.'" class="btn btn-badge btn-sm badge" style="--badge-tint: var(--accounting)">'.\Asset::icon('journal-bookmark').' '.p("{value} écriture", "{value} écritures", $nOperation).'</a>';

	}

	/**
	 * Un repère de la colonne d'état ou du titre d'une section de la page : l'icône nue de ce qu'il désigne, qui
	 * l'ouvre, son nom au survol, et leur nombre accolé quand il en désigne plusieurs. `$tooltip` arrive prêt pour
	 * un attribut.
	 */
	public static function getLinkIcon(string $url, string $icon, string $tooltip, int $count = 1): string {

		return '<a href="'.$url.'" class="util-tooltip" data-tooltip="'.$tooltip.'">'.\Asset::icon($icon).($count > 1 ? ' '.\main\DesignUi::getCounter($count) : '').'</a>';

	}

	/** Le repère d'une opération bancaire, qui mène à sa page : son nom au survol est sa date, jamais son libellé. */
	public static function getOperationLinkIcon(Cashflow $eCashflow): string {

		return self::getLinkIcon(self::url($eCashflow), 'bank', s("Opération bancaire du {value}", \util\DateUi::numeric($eCashflow['date'], \util\DateUi::DATE)));

	}

	/** L'icône d'un genre de chose rapprochée (décidé le 2026-11-30). */
	public static function getReconciliationIcon(string $source): string {

		return match($source) {
			Reconciliation::INVOICE, Reconciliation::INVOICING => 'receipt',
			Reconciliation::SALE => 'basket',
			Reconciliation::WALLET => 'wallet2',
			Reconciliation::CASH => 'cash-coin',
		};

	}

	/**
	 * Le nom d'un rapprochement, prêt pour un attribut, et la part de l'opération qu'il couvre quand elle n'est pas
	 * entière.
	 */
	protected function getReconciliationTooltip(Cashflow $eCashflow, Reconciliation $eReconciliation): string {

		if($eReconciliation['source'] === Reconciliation::CASH and $eReconciliation['cash']['position'] === NULL) {
			$tooltip = s("Importé dans {value}", \cash\RegisterUi::getNameText($eReconciliation['cash']['register']));
		} else {
			$tooltip = ReconciliationUi::getName($eReconciliation);
		}

		if(abs($eReconciliation['amount']) !== abs($eCashflow['amount'])) {
			$tooltip .= ' · '.\util\TextUi::money(($eCashflow['type'] === Cashflow::DEBIT ? -1 : 1) * abs($eReconciliation['amount']), precision: 2);
		}

		return $tooltip;

	}

	/**
	 * Les écritures d'une opération, une collection par groupe enregistré ensemble (hash), dans l'ordre où elles
	 * lui sont rattachées.
	 *
	 * @return array<string, \Collection>
	 */
	protected function getOperationGroups(Cashflow $eCashflow): array {

		$groups = [];

		foreach($eCashflow['cOperationCashflow'] as $eOperationCashflow) {
			$groups[$eOperationCashflow['operation']['hash']] ??= new \Collection();
			$groups[$eOperationCashflow['operation']['hash']][] = $eOperationCashflow;
		}

		return $groups;

	}

	/**
	 * Les opérations d'un écran qui en choisit une, sur la grille de la liste des opérations (`list()`) :
	 * mêmes repères, même libellé, débit et crédit, sans case, sans saisie comptable ni chevron. `$side` porte
	 * les en-têtes des colonnes propres à l'écran, entre le crédit et le chevron, que `getChoiceRow()` remplit
	 * et que la feuille de l'écran place sur la grille ; le geste de l'écran prend la place du chevron.
	 * `$id` nomme la grille, qu'une recherche remplace entière, et `$class` s'ajoute aux classes de la grille.
	 * `$cards` lit la grille au téléphone en cartes de la liste des opérations (`list()`), ses rangs écrits par
	 * `getChoiceRow()` avec une adresse.
	 */
	public function getChoice(\structure\Structure $eStructure, string $id, string $rows, string $side = '', string $class = '', bool $cards = FALSE): string {

		\Asset::css('bank', 'cashflow.css');

		// Le conteneur reste sans ligne : une recherche le remplace par son identifiant.
		if($rows === '') {
			return '<div id="'.$id.'"></div>';
		}

		$isCashReceipts = $eStructure['eFinancialYear']->isCashReceipts();

		$h = '<div id="'.$id.'" class="util-table util-table-even util-table-hover'.($cards ? ' util-table-stack util-table-stack-compact util-list-cards' : '').' bank-cashflow-list-grid'.($class !== '' ? ' '.$class : '').'">';

			$h .= '<div class="util-table-head">';
				$h .= '<div class="bank-cashflow-list-date">'.s("Date").'</div>';
				$h .= '<div class="bank-cashflow-list-state"></div>';
				$h .= '<div class="bank-cashflow-list-memo">'.s("Libellé").'</div>';
				$h .= '<div class="bank-cashflow-list-amount text-end hide-md-up">'.s("Montant").'</div>'; // Comme dans list() : le montant signé du téléphone remplace les deux colonnes Débit et Crédit, qu'aucune grille ne replie en une seule.
				$h .= '<div class="bank-cashflow-list-debit util-table-veil text-end hide-sm-down">'.($isCashReceipts ? s("Sortie") : s("Débit (D)")).'</div>';
				$h .= '<div class="bank-cashflow-list-credit util-table-veil text-end hide-sm-down">'.($isCashReceipts ? s("Entrée") : s("Crédit (C)")).'</div>';
				$h .= $side;
				$h .= '<div class="bank-cashflow-list-gear"></div>';
			$h .= '</div>';

			$h .= $rows;

		$h .= '</div>';

		return $h;

	}

	/**
	 * Une ligne de `getChoice()`. `$note` s'ajoute sous le libellé, `$side` porte les cellules des colonnes
	 * propres à l'écran, `$action` va à la place du chevron, et `$mark` un repère de l'écran devant ceux de
	 * l'opération.
	 *
	 * Avec une adresse (`$url`), le rang est au téléphone la carte de la liste des opérations : `$check` porte la case,
	 * le chevron couvre la carte et mène à l'adresse, `$swipe` porte le plateau du glissé, et `$action` ne se lit qu'au
	 * bureau. La case et le libellé ouvrent alors le rang, le sujet de la carte, et la date la seconde rangée ; au bureau,
	 * chaque cellule prend sa colonne de la grille. Sans adresse, le balisage suit l'ordre des colonnes.
	 */
	public function getChoiceRow(\structure\Structure $eStructure, Cashflow $eCashflow, string $note, string $side, string $action, string $mark = '', string $check = '', string $url = '', string $swipe = ''): string {

		$isCashReceipts = $eStructure['eFinancialYear']->isCashReceipts();
		$cards = ($url !== '');

		['icons' => $icons] = $this->getStates($eStructure, $eCashflow, FALSE, $isCashReceipts);

		if($mark !== '') {
			array_unshift($icons, $mark);
		}

		if($eStructure->canProof()) {
			$icons = [...$icons, ...new \proof\ProofUi()->getCashflowStates($eCashflow)];
		}

		$h = '<div class="util-table-row'.($cards ? ' util-table-row-open util-table-stack-lead' : '').($eCashflow['status'] === CashflowElement::DELETED ? ' cashflow-strikethrough' : '').'">';

			// Dans la carte, la case ouvre le rang pour que le libellé en soit le sujet ; au bureau, où la case n'a pas de
			// colonne, la date reprend le retrait du bord que la case, cachée, garde en première cellule
			$date = '<div class="bank-cashflow-list-date'.($cards ? ' util-table-stack-date util-table-edge-start' : '').'">'.\util\DateUi::numeric($eCashflow['date']).'</div>';
			$state = '<div class="bank-cashflow-list-state">'.implode('', $icons).'</div>';

			if($cards) {
				$h .= '<div class="bank-cashflow-list-check batch-checkbox util-table-stack-card-only">'.\main\DesignUi::getCheckbox('label', '<span>'.$check.'</span>').'</div>';

			} else {
				$h .= $date.$state;
			}

			$h .= '<div class="bank-cashflow-list-memo">';
				$h .= '<div class="cashflow-item-description">';
					$h .= self::getMemo($eCashflow);
					if($note !== '') {
						$h .= '<div class="util-annotation">'.$note.'</div>';
					}
				$h .= '</div>';
			$h .= '</div>';

			// Le montant signé du téléphone, comme dans list()
			$h .= '<div class="bank-cashflow-list-amount text-end '.($cards ? 'util-table-stack-action util-table-stack-action-strong util-table-stack-card-only' : 'hide-md-up').'">';
				$h .= self::getSignedAmount($eCashflow);
			$h .= '</div>';

			if($cards) {
				$h .= $date.$state;
			}

			$hide = $cards ? 'util-table-stack-table-only' : 'hide-sm-down';

			$h .= '<div class="bank-cashflow-list-debit util-table-veil text-end '.$hide.' color-danger">';
				$h .= ($eCashflow['type'] === CashflowElement::DEBIT) ? \util\TextUi::money($eCashflow['amount']) : '';
			$h .= '</div>';

			$h .= '<div class="bank-cashflow-list-credit util-table-veil text-end '.$hide.' color-success">';
				$h .= ($eCashflow['type'] === CashflowElement::CREDIT) ? \util\TextUi::money(abs($eCashflow['amount'])) : '';
			$h .= '</div>';

			$h .= $side;

			if($cards) {

				$h .= \main\DesignUi::getListSwipe($swipe, 'div');

				// Le chevron se tient sous le montant, comme dans list() ; le geste de l'écran reste au bureau
				$h .= '<div class="bank-cashflow-list-gear text-end util-table-stack-action util-table-stack-action-below">';
					$h .= '<span class="util-table-stack-table-only">'.$action.'</span>';
					$h .= '<a href="'.$url.'" class="util-table-stack-card-only">'.\Asset::icon('chevron-right').'</a>';
				$h .= '</div>';

			} else {
				$h .= '<div class="bank-cashflow-list-gear text-end">'.$action.'</div>';
			}

		$h .= '</div>';

		return $h;

	}

	/** Le montant d'une opération, en rouge au débit et en vert au crédit, là où une seule colonne remplace Débit et Crédit. */
	public static function getSignedAmount(Cashflow $eCashflow): string {

		return match($eCashflow['type']) {
			CashflowElement::DEBIT => '<span class="color-danger">'.\util\TextUi::money($eCashflow['amount']).'</span>',
			CashflowElement::OTHER => \util\TextUi::money($eCashflow['amount']),
			CashflowElement::CREDIT => '<span class="color-success">'.\util\TextUi::money($eCashflow['amount']).'</span>',
		};

	}

	/** Ce qui tient la place de la grille de `getChoice()` quand une recherche ne trouve rien, sous le même identifiant. */
	public function getChoiceEmpty(string $id, string $text): string {
		return '<div id="'.$id.'" class="util-empty">'.$text.'</div>';
	}

	/**
	 * Un trou d'import tient toute la largeur de la grille, hors des rangs : il ne compte pas dans
	 * l'alternance de util-table-even et ne prend pas le survol des opérations.
	 */
	protected function getGap(\structure\Structure $eStructure, BankAccount $eBankAccount, array $gap): string {

		$notice = '<span>'.\Asset::icon('exclamation-triangle', ['class' => 'mr-1']).'&nbsp;';
			if($gap['from'] === $gap['to']) {
				$notice .= s("Aucun import n'a couvert le {date}", ['date' => \util\DateUi::numeric($gap['from'])]);
			} else {
				$notice .= s("Aucun import n'a couvert la période du {from} au {to}", ['from' => \util\DateUi::numeric($gap['from']), 'to' => \util\DateUi::numeric($gap['to'])]);
			}
		$notice .= '</span>';

		$gestures = '';
		if($eStructure->canManageAccounting()) {
			$gestures .= '<div class="flex-buttons">';
				$gestures .= '<a href="'.new ImportUi()->getDepositUrl($eStructure, $eBankAccount, 'operations').'" class="btn btn-outline-primary">'.\Asset::icon('file-earmark-plus').' '.s("Importer un relevé").'</a>';
				if($gap['declarable']) {
					$gestures .= '<a data-ajax="'.\structure\StructureUi::urlConnected('/bank/emptyPeriod:doCreate', $eStructure).'" post-account="'.$eBankAccount['id'].'" post-start-date="'.$gap['from'].'" post-end-date="'.$gap['to'].'" class="btn btn-outline-primary" data-confirm="'.s("Cette période ne vous sera plus signalée. La déclaration se retire depuis les imports du compte. Continuer ?").'">'.s("Il n'y a pas d'opération").'</a>';
				}
			$gestures .= '</div>';
		}

		$h = '<div id="'.$this->getGapId($gap['from']).'" class="bank-cashflow-gap">';
			$h .= \main\DesignUi::getActionBar($notice, $gestures, 'util-block-optional mt-0 mb-0');
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le libellé découpé par `MemoLib::attach()` : le tiers en titre suivi de son motif, la nature et les
	 * références dessous. Sans tiers, la nature passe en titre.
	 */
	public static function getMemo(Cashflow $eCashflow): string {

		$nature = ($eCashflow['memoNature'] !== NULL) ? self::getMemoNatures()[$eCashflow['memoNature']] : NULL;

		if($eCashflow['memoTitle'] !== '') {
			$title = $eCashflow['memoTitle'];
			$context = array_filter([$nature, ...$eCashflow['memoReferences']], fn(?string $value) => $value !== NULL);
		} else {
			$title = $nature;
			$context = $eCashflow['memoReferences'];
		}

		$h = '';

		// Une opération sans libellé ni nom de contrepartie n'a rien à mettre en titre
		if($title !== NULL) {

			// Le sujet de la carte au téléphone : util-list-subject ne joue que dans une util-list-cards
			$h .= '<div class="bank-cashflow-list-memo-title util-list-subject">';
				$h .= encode($title);
				if($eCashflow['memoMotif'] !== '') {
					$h .= '<span class="bank-cashflow-list-memo-motif"> · '.encode($eCashflow['memoMotif']).'</span>';
				}
			$h .= '</div>';

		}

		if($context !== []) {
			$h .= '<div class="bank-cashflow-list-memo-context util-annotation">'.encode(implode(' · ', $context)).'</div>';
		}

		return $h;

	}

	/**
	 * Un repère de la colonne d'état : un disque à la couleur de ce qu'il désigne, qui l'ouvre, et dont
	 * le nom paraît au survol dans une bulle de la même couleur. `$color` et `$tooltip` arrivent prêts
	 * pour un attribut.
	 */
	public static function getStateIcon(string $url, string $icon, string $color, string $tooltip): string {

		return '<a href="'.$url.'" class="util-circle util-circle-sm util-tooltip" style="--util-circle: '.$color.'; --util-tooltip: '.$color.'" data-tooltip="'.$tooltip.'">'.\Asset::icon($icon).'</a>';

	}

	/**
	 * Les factures d'un repère qui en désigne plusieurs, nommées par leur numéro. La bulle tient sur une
	 * ligne : au-delà de cinq, les suivantes se comptent.
	 */
	protected static function getInvoicesTooltip(array $numbers): string {

		$shown = implode(', ', array_slice($numbers, 0, 5));
		$more = count($numbers) - 5;

		if($more > 0) {
			return p("Factures {numbers} et {value} autre", "Factures {numbers} et {value} autres", $more, ['numbers' => $shown]);
		}

		return s("Factures {value}", $shown);

	}

	/**
	 * Où s'ouvre un jeu d'écritures : l'écriture de banque, ou le livre journal une fois les écritures
	 * validées.
	 *
	 * @return array{url: string, validated: bool}
	 */
	protected function getOperationLink(\structure\Structure $eStructure, \Collection $cOperationCashflow): array {

		$eOperation = $cOperationCashflow->find(fn($e) => \account\AccountLabelLib::isFromClass($e['operation']['accountLabel'], \account\AccountSetting::BANK_ACCOUNT_CLASS), limit: 1, default: $cOperationCashflow->last())['operation'];

		if($eOperation['number'] !== NULL) {
			return [
				'url' => \structure\StructureUi::urlJournal($eStructure, $eOperation['financialYear']).'/livre-journal?hash='.$eOperation['hash'],
				'validated' => TRUE,
				'number' => $cOperationCashflow->count(),
			];
		}

		return [
			'url' => \journal\OperationUi::url($eOperation),
			'validated' => FALSE,
			'number' => $cOperationCashflow->count(),
		];

	}

	/**
	 * Ce qui défait les écritures qui ne sont pas issues d'un rapprochement, en boutons du titre de leur section sur
	 * la page de l'opération. Le geste les emporte toutes, quel que soit leur jeu (`deAllocate`, `cashflow.p.php`).
	 */
	protected function getOperationGestures(Cashflow $eCashflow, bool $isCashReceipts): string {

		if($eCashflow['status'] !== CashflowElement::ALLOCATED) {
			return '';
		}

		$hashReconciliation = $eCashflow['cReconciliation']->getColumn('accountingHash');
		$cOperationCashflowNotFromReconciliation = $eCashflow['cOperationCashflow']->find(fn($e) => in_array($e['operation']['hash'], $hashReconciliation) === FALSE);

		// Des écritures validées ne se défont plus
		if(
			$cOperationCashflowNotFromReconciliation->empty() or
			$cOperationCashflowNotFromReconciliation->first()['operation']['number'] !== NULL
		) {
			return '';
		}

		// Le groupe entier, préparé par la page : une charge réglée en plusieurs fois n'attache à
		// cette opération bancaire que sa contrepartie de banque, mais c'est le groupe qui part.
		$nOperation = $eCashflow['nOperationGroup'];

		$h = '';

		if($cOperationCashflowNotFromReconciliation->first()['operation']->canWrite()) {

			// La même règle que Operation::acceptDelete() : seul un lien qui fonde la valeur de la fiche retient
			// l'écriture, le règlement d'une cession et sa bascule se suppriment avec leurs liens.
			$isLinkedToAssetAcquisition = $cOperationCashflowNotFromReconciliation->find(fn($e) => $e['operation']->isLinkedToAssetAcquisition())->notEmpty();

			if($isLinkedToAssetAcquisition) {
				$h .= '<span class="util-annotation">'.\Asset::icon('exclamation-circle').' '.s("Supprimez d'abord l'immobilisation liée").'</span>';
			} else {
				$h .= '<a href="'.\structure\StructureUi::urlConnected('/bank/cashflow:deAllocate').'&id='.$eCashflow['id'].'&action=delete" class="btn btn-sm btn-outline-primary">';
					$h .= $isCashReceipts ?
						p("Supprimer l'écriture", "Supprimer les écritures", $nOperation) :
						p("Supprimer l'écriture comptable", "Supprimer les écritures comptables", $nOperation);
				$h .= '</a>';
			}

		}

		if($cOperationCashflowNotFromReconciliation->last()['operation']->acceptCashflowLinkEdit()) {

			$h .= '<a href="'.\structure\StructureUi::urlConnected('/bank/cashflow:deAllocate').'&id='.$eCashflow['id'].'&action=dissociate" class="btn btn-sm btn-outline-primary">';
				$h .= $isCashReceipts ?
					p("Dissocier sans supprimer l'écriture", "Dissocier sans supprimer les écritures", $nOperation) :
					p("Dissocier sans supprimer l'écriture comptable", "Dissocier sans supprimer les écritures comptables", $nOperation);
			$h .= '</a>';

		}

		return $h;

	}

	/**
	 * Les natures que `MemoLib` reconnaît au début d'un libellé.
	 */
	public static function getMemoNatures(): array {

		return [
			'transferIn' => s("Virement reçu"),
			'transferOut' => s("Virement émis"),
			'transfer' => s("Virement"),
			'directDebit' => s("Prélèvement"),
			'card' => s("Paiement par carte"),
			'cardDeposit' => s("Remise de carte"),
			'checkDeposit' => s("Remise de chèque"),
			'check' => s("Chèque"),
			'cashDeposit' => s("Versement d'espèces"),
			'withdrawal' => s("Retrait"),
			'loanRepayment' => s("Échéance de prêt"),
			'loanDisbursement' => s("Réalisation de prêt"),
			'subscription' => s("Cotisation"),
			'fees' => s("Frais bancaires"),
		];

	}

	public function getGapId(string $from): string {
		return 'bank-cashflow-gap-'.$from;
	}

	/**
	 * L'entrée du menu d'une opération qu'aucun exercice ne couvre : l'exercice qui manque se crée
	 * d'ici, et le panneau de création se préremplit d'après la date de l'opération. Un exercice qui ne
	 * pourrait pas se créer tel quel (livre des recettes à côté d'un exercice décalé) ne se propose pas.
	 */
	protected function getFinancialYearMissing(\structure\Structure $eStructure, Cashflow $eCashflow): string {

		if($eCashflow['isFinancialYearCreatable'] === FALSE) {
			return '';
		}

		$isCashReceipts = $eStructure['eFinancialYear']->isCashReceipts();

		if($eStructure['canCreateFinancialYear']) {
			$h = '<a href="'.$this->getFinancialYearCreateUrl($eStructure, $eCashflow['date']).'" class="dropdown-item">'.($isCashReceipts ? s("Créer l'année") : s("Créer l'exercice comptable")).'</a>';
		} else {
			$h = '<a class="dropdown-item inactive">';
				$h .= $isCashReceipts ? s("Créer l'année") : s("Créer l'exercice comptable");
				$h .= '<div class="operations-action-more">'.\Asset::icon('exclamation-circle').' '.($isCashReceipts ? s("Clôturez d'abord une année") : s("Clôturez d'abord un exercice comptable")).'</div>';
			$h .= '</a>';
		}

		return $h;

	}

	protected function getFinancialYearCreateUrl(\structure\Structure $eStructure, string $date): string {
		return \structure\StructureUi::urlConnected('/financialYear/:create', $eStructure).'&date='.$date.'&origin=operations';
	}

	/* La barre d'actions d'une sélection d'opérations bancaires : une entrée par exercice qui accepte
	 * encore des écritures, comme le fait déjà le menu d'une ligne seule.
	 *
	 * L'exercice se choisit ici et non dans le panneau : la sélection peut enjamber deux exercices, et
	 * c'est à l'utilisateur de dire dans lequel il enregistre, pas au produit de le deviner.
	 */
	protected function getBatch(\structure\Structure $eStructure, \Collection $cFinancialYear): string {

		$cFinancialYearOpen = $cFinancialYear->find(fn(\financialYear\FinancialYear $eFinancialYear) => $eFinancialYear->acceptAdd());

		if($cFinancialYearOpen->empty()) {
			return '';
		}

		$url = \structure\StructureUi::urlConnected('/bank/cashflow:allocate', $eStructure);

		// Au téléphone, la carte cache sa case et la liste ses intertitres de mois, qui portent au bureau la case de
		// leurs opérations : la case qui coche toute la liste passe dans la barre. Le bureau ne change pas.
		$menu = '<label class="batch-item hide-md-up">'; // la barre est hors de la liste, où le CSS ne prend pas la case d'un intertitre
			$menu .= new \util\FormUi()->inputCheckbox(NULL, '1', ['class' => 'batch-all', 'oninput' => 'CheckboxField.all(document.qs(\'[data-batch="#batch-cashflow"]\'), this.checked, \'[name="batch[]"]:not(:disabled)\'); CashflowList.changeSelection()']);
			$menu .= '<span>'.s("Tout sélectionner").'</span>';
		$menu .= '</label>';

		foreach($cFinancialYearOpen as $eFinancialYear) {

			// Une seule opération cochée n'a rien à regrouper : l'entrée mène alors au même écran que le
			// bouton de la ligne, et le dire évite de promettre un geste que la sélection ne porte pas.
			// Les deux libellés voyagent avec le bouton, c'est le JS qui choisit à chaque changement.
			if($cFinancialYearOpen->count() > 1) {

				if($eFinancialYear->isCashReceipts()) {
					$single = s("Créer une écriture sur l'année {value}", $eFinancialYear->getLabel());
					$group = s("Créer une écriture groupée sur l'année {value}", $eFinancialYear->getLabel());
				} else {
					$single = s("Créer une écriture sur l'exercice {value}", $eFinancialYear->getLabel());
					$group = s("Créer une écriture groupée sur l'exercice {value}", $eFinancialYear->getLabel());
				}

			} else {

				$single = s("Créer une écriture");
				$group = s("Créer une écriture groupée");

			}

			// Un exercice de trésorerie ne reçoit que les opérations de ses dates : l'entrée se cache dès
			// qu'une opération cochée n'est pas acceptée, la page refusant de l'ouvrir
			$menu .= '<a data-ajax-submit="'.$url.'&financialYear='.$eFinancialYear['id'].'" data-ajax-method="get" class="batch-item" data-batch-test="financialYear-'.$eFinancialYear['id'].'" data-batch-not-only="hide">';
				$menu .= \Asset::icon('journal-bookmark');
				$menu .= '<span '.attr('data-text-single', $single).' '.attr('data-text-group', $group).'>'.$single.'</span>';
			$menu .= '</a>';

		}

		return \util\BatchUi::group(
			'batch-cashflow',
			$menu,
			// Le titre partage sa ligne avec la croix qui ferme la barre, et la pousse hors de l'écran quand il est trop
			// long. Celui-ci tient à 360 px avec son total et son compteur, jusqu'à un total à cinq chiffres.
			title: s("Pour les opérations sélectionnées").' <span data-cashflow-total class="badge badge-primary"></span>',
			hide: 'CashflowList.hideSelection()'
		);

	}

	/* La suppression détache les justificatifs et efface les suggestions de rapprochement, que l'annulation ne rend pas.
	 * Elle ne promet l'annulation que là où acceptUndoDelete() l'acceptera : jamais sur un exercice clos. */
	protected function getDeleteConfirm(\structure\Structure $eStructure, Cashflow $eCashflow): string {

		if($eCashflow->acceptUndoDeleteDate()) {
			return s("Supprimer cette opération bancaire ? Vous pourrez annuler la suppression depuis le filtre « Opérations supprimées ». L'opération reviendra alors dans la liste, sans ses justificatifs rattachés ni ses suggestions de rapprochement. Les justificatifs resteront dans la liste des justificatifs.");
		} else {
			return $eStructure['eFinancialYear']->isCashReceipts() ?
				s("Supprimer cette opération bancaire ? Son année est clôturée, la suppression ne pourra donc pas être annulée. Ses justificatifs rattachés resteront dans la liste des justificatifs.") :
				s("Supprimer cette opération bancaire ? Son exercice est clôturé, la suppression ne pourra donc pas être annulée. Ses justificatifs rattachés resteront dans la liste des justificatifs.");
		}

	}

	protected function getLetterings(\structure\Structure $eStructure, Cashflow $eCashflow): string {

		$h = '';

		foreach($eCashflow['letterings'] as $group) {

			$filters = ['thirdParty' => $group['key']];

			if($group['letteredAt'] !== NULL) {
				$filters['lettered'] = '1';
			}

			$h .= '<a class="btn btn-badge btn-xs badge badge-reference dropdown-toggle" data-dropdown="bottom-start">'.encode($group['lettering']).'</a>';
			$h .= '<div class="dropdown-list">';
				$h .= '<div class="dropdown-title">'.\journal\ThirdPartyBalanceUi::getLetteringTitle($group['lettering'], $group).'</div>';
				$h .= '<div class="dropdown-block">';
					$h .= encode($group['name']).'<br />';
					$h .= \journal\ThirdPartyBalanceUi::getLetteringGroup($group);
				$h .= '</div>';
				if($eCashflow['unletteredAmount'] > 0) {
					$h .= '<div class="dropdown-divider"></div>';
					$h .= '<div class="dropdown-block">'.s("{value} de cette opération ne sont pas lettrés", \util\TextUi::money($eCashflow['unletteredAmount'])).'</div>';
				}
				$h .= '<a href="'.\journal\ThirdPartyBalanceUi::urlFiltered($eStructure, $group['side'], \journal\ThirdPartyBalanceLib::VIEW_BALANCE, $filters, $group['eFinancialYear']).'" class="dropdown-item">'.s("Voir le compte de tiers").'</a>';
			$h .= '</div>';

		}

		return $h;

	}

	/**
	 * La comptabilité d'une opération, sous ses trois formes : `cell`, le bouton de la colonne Comptabilité et
	 * son menu, `menu`, les seules entrées de ce menu, que la fiche de la page ouvre par son propre bouton, et
	 * `button`, le geste en bouton direct de la fiche quand ce menu n'en offre qu'un (le 2026-12-01), et `swipe`, le
	 * menu du glissé au téléphone, posé seulement quand il permet de créer des écritures (le 2026-12-04). Des
	 * écritures déjà posées n'ont ni l'un ni l'autre : la cellule porte à la place leur badge, qui les ouvre, et la
	 * page de l'opération ce qui les défait.
	 */
	protected function getAccounting(\structure\Structure $eStructure, Cashflow $eCashflow, \Collection $cFinancialYear): array {

		$list = '';
		// Une entrée par geste du menu : la fiche ne pose le bouton direct que pour un geste seul
		$entries = [];
		$isCashReceipts = $eStructure['eFinancialYear']->isCashReceipts();

		if($eCashflow->acceptAllocate()) {

			// Un exercice qui accepte des écritures à la date de l'opération : sans lui, le menu ne crée rien
			$financialYearOptions = [];

			$canBeAdded = $cFinancialYear->contains(fn($eFinancialYear) => ($eFinancialYear->acceptAdd() and (\financialYear\FinancialYearLib::isDateInFinancialYear($eCashflow['date'], $eFinancialYear) or $eFinancialYear['accountingType'] === \financialYear\FinancialYear::ACCRUAL)));
			// Une opération désignée par son identifiant peut n'avoir aucun compte (liste tous comptes confondus)
			$isBankAccountParametered = ($eCashflow['account']->notEmpty() and $eCashflow['account']['accountNumber'] !== NULL);

			if($canBeAdded and $isBankAccountParametered) {

				$list .= '<div class="dropdown-title">'.($isCashReceipts ? s("Ajouter des écritures") : s("Ajouter des écritures comptables")).'</div>';

				foreach($cFinancialYear as $eFinancialYearCurrent) {

					if(
						$eFinancialYearCurrent->acceptAdd() === FALSE or
						(
							\financialYear\FinancialYearLib::isDateInFinancialYear($eCashflow['date'], $eFinancialYearCurrent) === FALSE and
							$eFinancialYearCurrent['accountingType'] === \financialYear\FinancialYear::CASH
						)
					) {
						continue;
					}

					$financialYearOption = '<div class="dropdown-subtitle">'.($eFinancialYearCurrent->isCashReceipts() ? s("Année {value}", $eFinancialYearCurrent->getLabel()) : s("Exercice {value}", $eFinancialYearCurrent->getLabel())).'</div>';
					$financialYearOption .= '<a href="'.\structure\StructureUi::urlConnected('/bank/cashflow:allocate').'&financialYear='.$eFinancialYearCurrent['id'].'&id='.$eCashflow['id'].'" class="dropdown-item">';
						$financialYearOption .= s("Créer de nouvelles écritures");
					$financialYearOption .= '</a>';

					if($eFinancialYearCurrent['hasOperationForAttach']) {

						$financialYearOption .= '<a href="'.\structure\StructureUi::urlConnected('/bank/cashflow:attach').'&financialYear='.$eFinancialYearCurrent['id'].'&id='.$eCashflow['id'].'" class="dropdown-item">';
							$financialYearOption .= s("Rattacher des écritures existantes");
						$financialYearOption .= '</a>';

					}

					$financialYearOptions[] = $financialYearOption;
					$entries[] = ['url' => \structure\StructureUi::urlConnected('/bank/cashflow:allocate').'&financialYear='.$eFinancialYearCurrent['id'].'&id='.$eCashflow['id'], 'label' => $isCashReceipts ? s("Créer des écritures") : s("Créer des écritures comptables")];

					if($eFinancialYearCurrent['hasOperationForAttach']) {
						$entries[] = [];
					}

				}

				$list .= join('<div class="dropdown-divider"></div>', $financialYearOptions);

			}

			$financialYearMissing = $eCashflow['isFinancialYearMissing'] ? $this->getFinancialYearMissing($eStructure, $eCashflow) : '';

			if($financialYearMissing !== '') {

				$list .= ($list === '') ?
					'<div class="dropdown-title">'.($isCashReceipts ? s("Ajouter des écritures") : s("Ajouter des écritures comptables")).'</div>' :
					'<div class="dropdown-divider"></div>';

				$list .= $financialYearMissing;
				$entries[] = [];

			}

			return $this->getAccountingDropdown(s("Ajouter"), $list, $entries, $financialYearOptions !== []);

		}

		if($this->acceptImport($eCashflow)) {

			$list .= '<div class="dropdown-title">'.($isCashReceipts ? s("Ajouter des écritures") : s("Ajouter des écritures comptables")).'</div>';

			$url = $this->getImportUrl($eStructure, $eCashflow);

			if($url !== NULL) {

				$label = \Asset::icon('magic').' '.($isCashReceipts ? s("Importer dans le livre") : s("Importer en comptabilité"));

				$list .= '<a href="'.$url.'" class="dropdown-item">'.$label.'</a>';

				return $this->getAccountingDropdown(s("Ajouter"), $list, [['url' => $url, 'label' => $label]], FALSE);

			}

			// Hors de tout exercice, l'import attend l'exercice qui contiendra la date de l'opération
			$financialYearMissing = $eCashflow['isFinancialYearMissing'] ? $this->getFinancialYearMissing($eStructure, $eCashflow) : '';

			if($financialYearMissing !== '') {
				return $this->getAccountingDropdown(s("Ajouter"), $list.$financialYearMissing, [[]], FALSE);
			}

		}

		return ['cell' => '', 'menu' => '', 'button' => '', 'swipe' => ''];

	}

	/** Une opération en attente et rapprochée d'un document s'écrit par l'écran d'import, pas par le menu */
	protected function acceptImport(Cashflow $eCashflow): bool {

		return (
			$eCashflow['status'] === CashflowElement::WAITING and
			$eCashflow['cReconciliation']->notEmpty() and
			$eCashflow['cReconciliation']->first()['source'] !== Reconciliation::CASH
		);

	}

	/**
	 * L'écran d'import du mois d'une opération en attente et rapprochée, dans l'exercice de sa date : la liste
	 * affiche des opérations hors de l'exercice consulté, et l'écran refuse un mois qui sort du sien.
	 *
	 * @return NULL sans rapprochement à importer, ou quand aucun exercice ne contient la date
	 */
	protected function getImportUrl(\structure\Structure $eStructure, Cashflow $eCashflow): ?string {

		if($this->acceptImport($eCashflow) === FALSE or $eCashflow['eFinancialYearDate']->empty()) {
			return NULL;
		}

		$eReconciliation = $eCashflow['cReconciliation']->first();
		$from = mb_substr($eCashflow['date'], 0, 7).'-01';
		$url = \structure\StructureUi::urlFinancialYear($eCashflow['eFinancialYearDate'], $eStructure);

		// Une facture reçue s'importe depuis l'écran des achats : celui des ventes ne lit que les
		// factures émises, et la facture reçue n'y paraîtrait pas.
		if($eReconciliation['source'] === Reconciliation::INVOICING and $eReconciliation['invoicing']->isBuyer()) {
			return $url.'/import/achats?from='.$from;
		} else {
			return $url.'/import/ventes?type='.$eReconciliation['source'].'&from='.$from;
		}

	}

	private function getAccountingDropdown(string $label, string $list, array $entries, bool $canCreate): array {

		if($list === '') {
			return ['cell' => '', 'menu' => '', 'button' => '', 'swipe' => ''];
		}

		$button = (count($entries) === 1 and $entries[0] !== []) ?
			'<a href="'.$entries[0]['url'].'" class="btn btn-sm btn-outline-primary">'.$entries[0]['label'].'</a>' :
			'';

		// Même forme que le badge des écritures, qui prend sa place une fois les écritures posées
		$cell = '<a data-dropdown="bottom-end" class="btn btn-badge btn-sm badge dropdown-toggle" style="--badge-tint: var(--primary)">';
			$cell .= \Asset::icon('plus-lg').' '.$label;
		$cell .= '</a> ';
		$cell .= '<div class="dropdown-list">'.$list.'</div>';

		return ['cell' => $cell, 'menu' => $list, 'button' => $button, 'swipe' => $canCreate ? $list : ''];

	}

	/** Le nom d'une opération, en texte brut : le tiers lu dans son libellé, ou sa date. */
	public static function getTitle(Cashflow $eCashflow): string {

		if($eCashflow['memoTitle'] !== '') {
			return $eCashflow['memoTitle'];
		}

		return s("Opération bancaire du {value}", \util\DateUi::numeric($eCashflow['date'], \util\DateUi::DATE));

	}

	/**
	 * La page d'une opération bancaire, sur la forme de celle d'une facture (décidé le 2026-11-30) : la fiche,
	 * puis une section par chose rattachée et les annotations ; à côté, les gestes en disques puis l'historique.
	 * Au téléphone, les deux colonnes se fondent dans l'ordre de leurs `order`.
	 */
	public function getRead(\structure\Structure $eStructure, Cashflow $eCashflow): string {

		\Asset::css('bank', 'cashflow.css');

		$isCashReceipts = $eStructure['eFinancialYear']->isCashReceipts();

		$content = $this->getReadRecord($eStructure, $eCashflow, $isCashReceipts);
		$content .= $this->getReadReconciliations($eStructure, $eCashflow, $isCashReceipts);
		$content .= $this->getReadSuggestion($eStructure, $eCashflow);
		$content .= $this->getReadOperations($eStructure, $eCashflow, $isCashReceipts);
		if($eStructure->canProof()) {
			$content .= new \proof\ProofUi()->getCashflowSections($eCashflow);
		}
		$content .= $this->getReadAnnotations($eStructure, $eCashflow);

		$side = $this->getReadActions($eStructure, $eCashflow);
		$side .= $this->getReadHistory($eStructure, $eCashflow, $isCashReceipts);

		return \main\DesignUi::getLayoutAside($content, $side, 'md');

	}

	protected function getReadRecord(\structure\Structure $eStructure, Cashflow $eCashflow, bool $isCashReceipts): string {

		// Le sens est écrit dans le libellé de la rangée : le montant se lit sans signe
		$amount = '<span class="util-record-lead">'.\util\TextUi::money(abs($eCashflow['amount']), precision: 2).'</span>';

		// Supprimée, l'opération le dit à la place de son sens, et pourquoi la suppression ne s'annule plus
		if($eCashflow['status'] === CashflowElement::DELETED) {

			$label = '<span class="badge badge-danger badge-dot">'.s("Supprimée").'</span>';

			if($eStructure->canManageAccounting() and $eCashflow->acceptUndoDelete() === FALSE) {
				$amount .= '<div class="util-annotation">'.($isCashReceipts ? s("L'année de cette opération est clôturée") : s("L'exercice de cette opération est clôturé")).'</div>';
			}

		} else {

			$label = match($eCashflow['type']) {
				CashflowElement::CREDIT => $isCashReceipts ? s("Entrée") : s("Crédit"),
				CashflowElement::DEBIT => $isCashReceipts ? s("Sortie") : s("Débit"),
			};

		}

		$h = \main\DesignUi::getRecordItem($label, $amount);
		$h .= \main\DesignUi::getRecordItem(s("Date"), \util\DateUi::numeric($eCashflow['date'], \util\DateUi::DATE));

		// Le nom lu dans le libellé, que la tête de page ne porte plus (elle dit « Opération bancaire »)
		if($eCashflow['memoTitle'] !== '') {
			$h .= \main\DesignUi::getRecordItem(s("Nom"), encode($eCashflow['memoTitle']));
		}

		$h .= \main\DesignUi::getRecordItem(s("Libellé"), encode($eCashflow->getMemo()));

		$nature = ($eCashflow['memoNature'] !== NULL) ? self::getMemoNatures()[$eCashflow['memoNature']] : NULL;
		$method = array_filter([$nature, ...$eCashflow['memoReferences']], fn(?string $value) => $value !== NULL);

		if($method !== []) {
			$h .= \main\DesignUi::getRecordItem(s("Moyen"), encode(implode(' · ', $method)));
		}

		// Le compte est facultatif sur une opération (bank.yml) : sans compte, ni rangée ni lien vers ses imports
		if($eCashflow['account']->notEmpty()) {
			$h .= \main\DesignUi::getRecordItem(s("Compte"), encode(new BankAccountUi()->getName($eCashflow['account'])));
		}

		if($eCashflow['eLoan']->notEmpty()) {
			$h .= \main\DesignUi::getRecordItem(s("Emprunt"), '<a href="'.\loan\LoanUi::url($eCashflow['eLoan'], $eStructure).'">'.encode($eCashflow['eLoan']['name']).'</a>');
		}

		$gapMax = $eStructure->conf(\account\Configuration::class)['reconciliationDifferenceAmountMax'];

		if($eCashflow['accountingGap'] !== 0.0) {
			$h .= \main\DesignUi::getRecordItem(s("Écart"), ReconciliationUi::getAccountingGap($eStructure, $eCashflow['accountingGap'], $gapMax));
		} else if(
			$eCashflow['cReconciliation']->notEmpty() and
			$eCashflow->getReconciliationMissing() !== 0.0 and
			abs($eCashflow->getReconciliationMissing()) <= $gapMax
		) {
			$h .= \main\DesignUi::getRecordItem(s("Écart"), \util\TextUi::money(abs($eCashflow->getReconciliationMissing())));
		}

		if($eCashflow['letterings'] !== []) {
			$h .= \main\DesignUi::getRecordItem(s("Lettrage"), $this->getLetterings($eStructure, $eCashflow));
		}

		if($eStructure->canProof()) {

			$tags = new \proof\ProofUi()->getTags($eCashflow);

			if($tags !== '') {
				$h .= \main\DesignUi::getRecordItem(s("Justificatif"), $tags);
			}

		}

		// Sans écriture, l'opération se range dans ce qu'il reste à faire, avec le bouton « Ajouter » de la liste
		if($eStructure->usesAccounting() and $eStructure->canManageAccounting()) {

			$accounting = $this->getAccounting($eStructure, $eCashflow, $eStructure['cFinancialYear']);

			// Dans la fiche, le menu s'ouvre par un bouton : le badge de la liste y tient la place du badge des écritures.
			// Un geste seul se pose en bouton, sans menu à ouvrir.
			if($accounting['menu'] !== '') {
				$h .= \main\DesignUi::getRecordItem(
					$isCashReceipts ? s("Livre des recettes") : s("Comptabilité"),
					$isCashReceipts ? s("Aucune écriture") : s("Aucune écriture comptable"),
					($accounting['button'] !== '') ?
						$accounting['button'] :
						'<a data-dropdown="bottom-end" class="btn btn-sm btn-outline-primary dropdown-toggle">'.\Asset::icon('plus-lg').' '.s("Ajouter").'</a><div class="dropdown-list">'.$accounting['menu'].'</div>',
					'util-record-item-todo util-record-item-action-below'
				);
			}

		}

		return \main\DesignUi::getRecord('<ul class="util-record-list">'.$h.'</ul>', fit: 'wide');

	}

	/**
	 * Une section par rapprochement : la pièce, le client ou la ligne de caisse en titre, qui l'ouvre, puis ce
	 * qui le défait. Le rapprochement ne s'annule qu'une fois ses écritures supprimées.
	 */
	/**
	 * Les rapprochements de l'opération, en une table comme ceux d'un justificatif (`\proof\ProofUi::getReadLinks()`) :
	 * la date du rapprochement, ce qu'il relie, la part de l'opération qu'il couvre, ses écritures et sa roue.
	 */
	protected function getReadReconciliations(\structure\Structure $eStructure, Cashflow $eCashflow, bool $isCashReceipts): string {

		if($eCashflow['cReconciliation']->empty()) {
			return '';
		}

		$sign = ($eCashflow['type'] === Cashflow::DEBIT) ? -1 : 1;

		$h = '<div style="order: var(--util-layout-aside-rank-content)">';
			$h .= $this->getReadSectionTitle(p("Rapprochement", "Rapprochements", $eCashflow['cReconciliation']->count()), '');
			$h .= '<table class="tr-even">';
				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th class="hide-sm-down">'.s("Date").'</th>';
						$h .= '<th>'.s("Libellé").'</th>';
						$h .= '<th class="text-end">'.s("Montant").'</th>';
						$h .= '<th class="td-min-content hide-sm-down">'.($isCashReceipts ? s("Livre des recettes") : s("Comptabilité")).'</th>';
						$h .= '<th></th>';
					$h .= '</tr>';
				$h .= '</thead>';
				$h .= '<tbody>';

					foreach($eCashflow['cReconciliation'] as $eReconciliation) {

						$date = \util\DateUi::numeric($eReconciliation['createdAt'], \util\DateUi::DATE);

						$h .= '<tr>';
							$h .= '<td class="td-min-content hide-sm-down">'.$date.'</td>';
							$h .= '<td class="td-fill">';
								$h .= '<div class="util-text-ellipsis"><b><a href="'.ReconciliationUi::url($eReconciliation).'">'.ReconciliationUi::getName($eReconciliation).'</a></b></div>';
								$h .= '<div class="util-annotation util-text-ellipsis"><span class="hide-md-up">'.$date.' · </span>'.self::getReconciliationNature($eReconciliation['source']).'</div>'; // La date de la colonne que le téléphone masque : elle passe d'une cellule du tableau à une autre, ce que le CSS ne sait pas faire.
							$h .= '</td>';
							$h .= '<td class="text-end td-min-content">'.\util\TextUi::money($sign * abs($eReconciliation['amount']), precision: 2).'</td>';
							$h .= '<td class="td-min-content hide-sm-down">'.$this->getReconciliationOperationBadge($eStructure, $eCashflow, $eReconciliation).'</td>';
							$h .= '<td class="td-min-content text-end">'.$this->getReconciliationGear($eStructure, $eReconciliation).'</td>';
						$h .= '</tr>';

					}

				$h .= '</tbody>';
			$h .= '</table>';
		$h .= '</div>';

		return $h;

	}

	/** Ce qu'est la chose rapprochée, sous son nom. */
	protected static function getReconciliationNature(string $source): string {

		return match($source) {
			Reconciliation::INVOICE => s("Facture"),
			Reconciliation::INVOICING => s("Facture électronique"),
			Reconciliation::SALE => s("Vente"),
			Reconciliation::WALLET => s("Cagnotte"),
			Reconciliation::CASH => s("Cahier de caisse"),
		};

	}

	/** Le badge des écritures d'un rapprochement, celui de la liste des opérations bancaires, qui mène à leur jeu. */
	protected function getReconciliationOperationBadge(\structure\Structure $eStructure, Cashflow $eCashflow, Reconciliation $eReconciliation): string {

		if($eReconciliation['accountingHash'] === NULL) {
			return '';
		}

		$cOperationCashflow = $eCashflow['cOperationCashflow']->find(fn($e) => $e['operation']['hash'] === $eReconciliation['accountingHash']);

		if($cOperationCashflow->empty()) {
			return '';
		}

		// Le compte est celui du bloc du jeu, plus bas dans la page
		$nOperation = $eCashflow['cOperationGroup']->find(fn($eOperation) => $eOperation['hash'] === $eReconciliation['accountingHash'])->count();

		return self::getOperationBadge($this->getOperationLink($eStructure, $cOperationCashflow)['url'], $nOperation);

	}

	/** La roue d'un rapprochement, qui l'annule. Une opération de caisse sans écriture ne se détache pas d'ici. */
	public function getReconciliationGear(\structure\Structure $eStructure, Reconciliation $eReconciliation): string {

		if(
			$eStructure->canManageAccounting() === FALSE or
			($eReconciliation['source'] === Reconciliation::CASH and $eReconciliation['accountingHash'] === NULL) or
			$eReconciliation->canDelete() === FALSE or
			$eReconciliation->acceptDelete() === FALSE
		) {
			return '';
		}

		$item = '<a '.attrs([
			'data-ajax' => \structure\StructureUi::urlConnected('/bank/reconciliation:doDelete', $eStructure),
			'post-id' => $eReconciliation['id'],
			'data-confirm' => $this->getReconciliationConfirm($eReconciliation),
			'class' => 'dropdown-item',
		]).'>'.s("Annuler le rapprochement").'</a>';

		return \main\DesignUi::getGear($item, s("Rapprochement"));

	}

	/** Ce que demande « Annuler le rapprochement » avant de défaire le lien, sauf pour une cagnotte ou une caisse. */
	protected function getReconciliationConfirm(Reconciliation $eReconciliation): ?string {

		return match($eReconciliation['source']) {
			Reconciliation::INVOICE => ($eReconciliation['invoice']['invoicing']->notEmpty() and $eReconciliation['invoice']['invoicing']->isDead() === FALSE) ?
				s("Le lien entre la facture et l'opération bancaire sera supprimé et l'information de décaissement du montant sera envoyée sur la plateforme agréée. Confirmez-vous cette action ?") :
				s("Le lien entre la facture et l'opération bancaire sera supprimé. Confirmez-vous cette action ?"),
			Reconciliation::INVOICING => s("Le lien entre la facture électronique et l'opération bancaire sera supprimé. Confirmez-vous cette action ?"),
			Reconciliation::SALE => s("Le lien entre la vente et l'opération bancaire sera supprimé. Confirmez-vous cette action ?"),
			Reconciliation::WALLET, Reconciliation::CASH => NULL,
		};

	}

	/**
	 * Une seule section pour les écritures, un bloc par jeu enregistré ensemble, ses lignes en tableau et ses gestes
	 * en tête. Les gestes de `getOperationGestures()`, qui défont d'un coup toutes les écritures saisies hors
	 * rapprochement, vont au premier jeu saisi ; un jeu issu d'un rapprochement porte sa propre suppression.
	 */
	protected function getReadOperations(\structure\Structure $eStructure, Cashflow $eCashflow, bool $isCashReceipts): string {

		$gestures = ($eStructure->usesAccounting() and $eStructure->canManageAccounting()) ? $this->getOperationGestures($eCashflow, $isCashReceipts) : '';

		$blocks = '';
		$nOperation = 0;

		foreach($this->getOperationGroups($eCashflow) as $hash => $cOperationCashflow) {

			$cOperation = $eCashflow['cOperationGroup']->find(fn($eOperation) => $eOperation['hash'] === $hash);

			if($cOperation->empty()) {
				continue;
			}

			$nOperation += $cOperation->count();

			['url' => $url, 'validated' => $validated] = $this->getOperationLink($eStructure, $cOperationCashflow);

			$eReconciliation = $eCashflow['cReconciliation']->find(fn($e) => $e['accountingHash'] === (string)$hash, limit: 1, default: new Reconciliation());

			if($eReconciliation->empty()) {
				$origin = s("Saisies sur l'opération bancaire");
				$blockGestures = $gestures;
				$gestures = '';
			} else {
				$origin = ReconciliationUi::getName($eReconciliation);
				$blockGestures = $eStructure->canManageAccounting() ? $this->getReconciliationOperationGesture($eStructure, $eReconciliation, $cOperationCashflow, $isCashReceipts) : '';
			}

			$blocks .= '<div class="util-block bg-background-light">';
				$blocks .= \main\DesignUi::getTitle(
					'h4',
					self::getLinkIcon($url, 'journal-bookmark', $this->getOperationTooltip($isCashReceipts, $validated)).' <a href="'.$url.'">'.$origin.'</a>',
					// La mention d'une immobilisation liée prend l'écart des boutons
					$blockGestures !== '' ? '<div class="flex-buttons">'.$blockGestures.'</div>' : ''
				);
				$blocks .= $this->getOperationTable($cOperation, $isCashReceipts);
			$blocks .= '</div>';

		}

		if($blocks === '') {
			return '';
		}

		$title = $isCashReceipts ? s("Écritures") : s("Écritures comptables");

		$h = '<div style="order: var(--util-layout-aside-rank-content)">';
			$h .= $this->getReadSectionTitle($title.' '.\main\DesignUi::getCounter($nOperation), '');
			$h .= $blocks;
		$h .= '</div>';

		return $h;

	}

	/** Le nom d'un jeu d'écritures au survol de son repère. */
	protected function getOperationTooltip(bool $isCashReceipts, bool $validated): string {

		return match($isCashReceipts) {
			TRUE => $validated ? s("Écritures validées") : s("Écritures"),
			FALSE => $validated ? s("Écritures comptables validées") : s("Écritures comptables"),
		};

	}

	/** Les lignes d'un jeu d'écritures. */
	protected function getOperationTable(\Collection $cOperation, bool $isCashReceipts): string {

		$debit = $isCashReceipts ? s("Sortie (€)") : s("Débit (€)");
		$credit = $isCashReceipts ? s("Entrée (€)") : s("Crédit (€)");

		$h = '<table class="tr-bordered util-table-stack util-list-cards util-list-cards-rows util-list-cards-end-top util-list-cards-plain">';
			$h .= '<thead><tr>';
				$h .= '<th>'.s("Compte").'</th>';
				$h .= '<th>'.s("Date").'</th>';
				$h .= '<th class="text-end hide-sm-down">'.$debit.'</th>';
				$h .= '<th class="text-end hide-sm-down">'.$credit.'</th>';
				$h .= '<th class="text-end hide-md-up">'.s("Montant (€)").'</th>'; // Comme la liste : au téléphone, une seule cellule de montant par rang, que la carte place au même endroit d'un rang à l'autre.
			$h .= '</tr></thead>';
			$h .= '<tbody>';

				foreach($cOperation as $eOperation) {

					$amount = \util\TextUi::number($eOperation['amount'], 2);
					$isDebit = ($eOperation['type'] === \journal\Operation::DEBIT);

					$h .= '<tr class="util-list-row">';
						$h .= '<td class="util-list-subject">'.encode($eOperation['accountLabel']).'<div class="util-annotation">'.encode($eOperation['description']).'</div></td>';
						$h .= '<td data-label="'.s("Date").'">'.\util\DateUi::numeric($eOperation['date'], \util\DateUi::DATE).'</td>';
						$h .= '<td class="text-end hide-sm-down">'.($isDebit ? $amount : '').'</td>';
						$h .= '<td class="text-end hide-sm-down">'.($isDebit ? '' : $amount).'</td>';
						$h .= '<td class="text-end hide-md-up" data-label="'.($isDebit ? $debit : $credit).'">'.$amount.'</td>'; // Le jumeau du téléphone, comme l'en-tête.
					$h .= '</tr>';

				}

			$h .= '</tbody>';
		$h .= '</table>';

		return $h;

	}

	/** La suppression des écritures issues d'un rapprochement, en tête de leur bloc. */
	protected function getReconciliationOperationGesture(\structure\Structure $eStructure, Reconciliation $eReconciliation, \Collection $cOperationCashflow, bool $isCashReceipts): string {

		$nOperation = $cOperationCashflow->count();

		if($eReconciliation->canDelete() === FALSE or $eReconciliation->acceptDeleteOperations() === FALSE) {
			return '';
		}

		$h = '<a href="'.\structure\StructureUi::urlConnected('/journal/operation:delete', $eStructure).'&id='.$cOperationCashflow->last()['operation']['id'].'" class="btn btn-sm btn-outline-primary">';
			$h .= $isCashReceipts ?
				p("Supprimer l'écriture", "Supprimer les écritures", $nOperation) :
				p("Supprimer l'écriture comptable", "Supprimer les écritures comptables", $nOperation);
		$h .= '</a>';

		return $h;

	}

	/**
	 * Le rapprochement que la page des rapprochements suggère pour l'opération (`$eCashflow['eCashflowWaiting']`,
	 * vide sans suggestion ou sans le droit de la traiter), à la suite de ceux qui sont faits, comme sur la fiche
	 * d'un justificatif. La flamme de la liste y mène (`ReconciliateUi::getTagMark()`).
	 */
	protected function getReadSuggestion(\structure\Structure $eStructure, Cashflow $eCashflow): string {

		if($eCashflow['eCashflowWaiting']->empty()) {
			return '';
		}

		$h = '<div id="bank-cashflow-suggestion" style="order: var(--util-layout-aside-rank-content)">';
			$h .= $this->getReadSectionTitle(s("Rapprochement suggéré"), '');
			$h .= new \preaccounting\ReconciliateUi()->getElementTable($eStructure, $eCashflow['eCashflowWaiting']);
		$h .= '</div>';

		return $h;

	}

	/** Le titre d'une section de la page, et ses gestes en boutons à droite. */
	protected function getReadSectionTitle(string $title, string $gestures): string {

		$h = \main\DesignUi::getTitle('h3', $title, $gestures !== '' ? '<div>'.$gestures.'</div>' : '');

		return $h;

	}

	/**
	 * Les annotations, que les réponses de `annotation.v.php` remplacent par leurs ids. La section n'a pas lieu
	 * d'être pour un observateur sans annotation ; pour qui gère la comptabilité, elle se masque tant qu'elle
	 * n'a ni annotation ni champ ouvert (cashflow.css), et paraît sans rechargement à la première.
	 */
	protected function getReadAnnotations(\structure\Structure $eStructure, Cashflow $eCashflow): string {

		$canManage = $eStructure->canManageAccounting();

		if($canManage === FALSE and $eCashflow['cAnnotation']->empty()) {
			return '';
		}

		$h = '<div class="bank-cashflow-annotations" style="order: var(--util-layout-aside-rank-content)">';
			$h .= $this->getReadSectionTitle(s("Annotations"), '');
			$h .= new AnnotationUi()->getRow($eCashflow, $canManage);
		$h .= '</div>';

		return $h;

	}

	/** Les gestes de l'opération en disques, ceux du justificatif compris. */
	protected function getReadActions(\structure\Structure $eStructure, Cashflow $eCashflow): string {

		['first' => $first, 'last' => $last] = $this->getGestures($eStructure, $eCashflow);

		$h = '';

		foreach($first as $gesture) {
			$h .= \main\DesignUi::getDiscLink($gesture['label'], $gesture['icon'], $gesture['attributes']);
		}

		// La suppression de l'opération reste le dernier geste, après ceux du justificatif
		if($eStructure->canProof()) {
			$h .= new \proof\ProofUi()->getCashflowDiscs($eCashflow);
		}

		foreach($last as $gesture) {
			$h .= \main\DesignUi::getDiscLink($gesture['label'], $gesture['icon'], $gesture['attributes']);
		}

		if($h === '') {
			return '';
		}

		return '<div class="util-record-actions util-discs">'.$h.'</div>';

	}

	/**
	 * Les gestes de l'opération, dans l'ordre de l'ancienne roue : annoter, rapprocher, puis ce qui la rétablit
	 * (`first`), et sa suppression à part (`last`), que la page pose après les gestes du justificatif. Seul qui gère
	 * la comptabilité en a ; quand une écriture saisie hors rapprochement est figée, il ne lui reste qu'à annoter.
	 * « Annoter » passe par `AnnotationUi::getAction()`, que les réponses des annotations remettent à sa place.
	 *
	 * @return array{first: list<array{label: string, icon: string, attributes: array<string, mixed>}>, last: list<array{label: string, icon: string, attributes: array<string, mixed>}>}
	 */
	protected function getGestures(\structure\Structure $eStructure, Cashflow $eCashflow): array {

		if($eStructure->canManageAccounting() === FALSE) {
			return ['first' => [], 'last' => []];
		}

		$gestures = [];

		$gestures[] = ['label' => s("Annoter"), 'icon' => 'chat-left-text', 'attributes' => AnnotationUi::getActionAttributes($eCashflow)];

		$cOperationCashflow = $eCashflow->extractNotReconciliatedCashflowOperations();

		if($cOperationCashflow->notEmpty() and $cOperationCashflow->first()['operation']->acceptWrite() === FALSE) {
			return ['first' => $gestures, 'last' => []];
		}

		if($eCashflow->acceptReconciliateDocument()) {
			$gestures[] = ['label' => s("Rapprocher"), 'icon' => 'arrow-left-right', 'attributes' => ['href' => \structure\StructureUi::urlConnected('/bank/reconciliation:create').'&cashflow='.$eCashflow['id']]];
		}

		if($eCashflow->acceptReconciliateAccounted() and $eCashflow['isStripePayout'] === FALSE and $eCashflow['hasInvoicingAccounted']) {
			$gestures[] = ['label' => s("Rapprocher une facture électronique"), 'icon' => 'receipt', 'attributes' => ['href' => \structure\StructureUi::urlConnected('/bank/reconciliation:accounted').'&cashflow='.$eCashflow['id']]];
		}

		if($eCashflow->acceptCashCreate()) {
			$gestures[] = ['label' => s("Importer dans un cahier de caisse"), 'icon' => 'journal-arrow-down', 'attributes' => ['href' => \structure\StructureUi::urlConnected('/bank/cashflow:cash').'&id='.$eCashflow['id']]];
		}

		if(
			$eStructure->conf(\structure\Feature::class)['hasWallet'] and
			$eCashflow->acceptWalletCreate()
		) {

			$url = \structure\StructureUi::urlConnected('/bank/cashflow:wallet', $eStructure).'&cashflow='.$eCashflow['id'];

			$gestures[] = match($eCashflow['type']) {
				Cashflow::DEBIT => ['label' => s("Débiter la cagnotte d'un client"), 'icon' => 'wallet2', 'attributes' => ['href' => $url.'&source='.\payment\Wallet::OUT_PAYMENT]],
				Cashflow::CREDIT => ['label' => s("Créditer la cagnotte d'un client"), 'icon' => 'wallet2', 'attributes' => ['href' => $url.'&source='.\payment\Wallet::IN_PAYMENT]],
			};

		}

		if($eCashflow['status'] === Cashflow::DELETED and $eCashflow->acceptUndoDelete()) {
			$gestures[] = ['label' => s("Annuler la suppression"), 'icon' => 'arrow-counterclockwise', 'attributes' => [
				'data-ajax' => \structure\StructureUi::urlConnected('/bank/cashflow:undoDelete', $eStructure),
				'post-status' => Cashflow::WAITING,
				'post-id' => $eCashflow['id'],
			]];
		}

		$last = [];

		if($eCashflow['status'] === Cashflow::WAITING and $eCashflow->acceptDelete()) {
			$last[] = ['label' => s("Supprimer l'opération bancaire"), 'icon' => 'trash', 'attributes' => [
				'data-ajax' => \structure\StructureUi::urlConnected('/bank/cashflow:doDelete'),
				'post-id' => $eCashflow['id'],
				'data-confirm' => $this->getDeleteConfirm($eStructure, $eCashflow),
			]];
		}

		return ['first' => $gestures, 'last' => $last];

	}

	/**
	 * D'où vient l'opération, en lien vers les imports de son compte : sa date et son heure, sous le libellé comme
	 * pour chaque étape, sont celles du rang à y retrouver. La page des imports n'ouvre qu'à qui gère la
	 * comptabilité (import.p.php), et range chaque import dans les mois de sa période, qui couvre la date de
	 * l'opération : le lien s'ouvre sur ce mois. Le compte est facultatif sur une opération (bank.yml).
	 */
	protected function getReadHistoryImport(\structure\Structure $eStructure, Cashflow $eCashflow): string {

		$label = match($eCashflow['import']['source']) {
			Import::ENABLE_BANKING => s("Importée par synchronisation bancaire"),
			Import::OFX, Import::PDF => s("Importée par un relevé"),
		};

		if($eStructure->canManageAccounting() === FALSE or $eCashflow['account']->empty()) {
			return $label;
		}

		return '<a href="'.\structure\StructureUi::urlConnected('/banque/imports', $eStructure).'&id='.$eCashflow['account']['id'].'&month='.substr($eCashflow['date'], 0, 7).'">'.$label.'</a>';

	}

	/** L'historique, des dates des choses rattachées (décidé le 2026-11-30), la plus récente en tête. */
	protected function getReadHistory(\structure\Structure $eStructure, Cashflow $eCashflow, bool $isCashReceipts): string {

		$h = '<div class="util-block bg-secondary-tint" style="order: var(--util-layout-aside-rank-history)">';
			$h .= '<h3>'.s("Historique").'</h3>';
			$stepItems = '';

			foreach($eCashflow['history'] as $row) {

				$label = match($row['type']) {
					'deleted' => s("Supprimée"),
					'import' => $this->getReadHistoryImport($eStructure, $eCashflow),
					'reconciliation' => s("Rapprochée de {value}", '<a href="'.ReconciliationUi::url($row['eReconciliation']).'">'.ReconciliationUi::getName($row['eReconciliation']).'</a>'),
					'operations' => '<a href="'.$this->getOperationLink($eStructure, $eCashflow['cOperationCashflow']->find(fn($e) => $e['operation']['hash'] === $row['hash']))['url'].'">'.($isCashReceipts ? s("Écritures créées") : s("Écritures comptables créées")).'</a>',
					'proof' => s("Justificatif {value} rattaché", '<a href="'.\proof\ProofUi::url($row['eProofCashflow']['proof']).'">'.encode(\proof\ProofUi::getName($row['eProofCashflow']['proof'])).'</a>'),
				};

				$tint = match($row['type']) {
					'deleted' => 'var(--muted)',
					'import' => 'var(--secondary-on-white, var(--secondary))',
					default => 'var(--accounting)',
				};

				$stepContent = '<div>'.$label.'</div>';

				if($row['date'] !== NULL) {

					$more = \util\DateUi::numeric($row['date'], \util\DateUi::DATE_HOUR_MINUTE);

					if($row['user']->notEmpty()) {
						$more = s("{date} · par {user}", ['date' => $more, 'user' => $row['user']->getName()]);
					}

					$stepContent .= '<div class="util-annotation">'.$more.'</div>';

				}

				$stepItems .= \main\DesignUi::getProcedureStep($stepContent, tint: $tint);

			}

			$h .= \main\DesignUi::getProcedure($stepItems, 'dots', class: 'mb-0');
		$h .= '</div>';

		return $h;

	}

	public static function getCashflowHeader(Cashflow $eCashflow): string {

		// Appelée depuis des panneaux qui ne portent pas tous la structure, dont ceux des justificatifs
		$isCashReceipts = \structure\Structure::getConnected()['eFinancialYear']->isCashReceipts();

		$type = match($eCashflow['type']) {
			CashflowElement::CREDIT => $isCashReceipts ? s("Entrée") : s("Crédit"),
			CashflowElement::DEBIT => $isCashReceipts ? s("Sortie") : s("Débit"),
			default => '',
		};

		$h = '<div class="util-block stick-xs">';
			// Le montant est la valeur que le panneau vient traiter : il ouvre la liste, plus grand et à l'encre de l'univers
			$h .= '<dl class="util-presentation util-presentation-2">';
				$h .= '<dt>'.s("Montant").'</dt>';
				$h .= '<dd>';
					$h .= '<span name="cashflow-amount" class="hide">'.$eCashflow['amount'].'</span>';
					$h .= '<span class="font-xl color-primary">'.\util\TextUi::money($eCashflow['amount']).'</span>';
				$h .= '</dd>';
				$h .= '<dt>'.s("Date").'</dt>';
				$h .= '<dd>'.\util\DateUi::numeric($eCashflow['date'], \util\DateUi::DATE).'</dd>';
				$h .= '<dt>'.s("Libellé").'</dt>';
				$h .= '<dd>'.encode($eCashflow->getMemo()).'</dd>';
				$h .= '<dt>'.s("Type").'</dt>';
				$h .= '<dd>'.$type.'</dd>';
			$h .= '</dl>';
		$h .= '</div>';

		return $h;
	}

	public function getAllocateTitle(Cashflow $eCashflow): string {

		if($eCashflow['reconciliationStatus'] === Cashflow::PARTIAL) {
			$amount = \util\TextUi::money(abs($eCashflow['amount']));
			$missingAmount = '<span class="badge badge-primary" style="padding-left: .75rem; padding-right: .75rem">'.\util\TextUi::money(abs($eCashflow->getReconciliationMissing()), precision: 2).'</span>';
		} else {
			$amount = '<span class="badge badge-primary" style="padding-left: .75rem; padding-right: .75rem">'.\util\TextUi::money(abs($eCashflow['amount'])).'</span>';
			$missingAmount = NULL;
		}

		$title = s(
			"Opération bancaire de {amount} du {date}",
			[
				'amount' => $amount,
				'date' => \util\DateUi::numeric($eCashflow['date'], \util\DateUi::DATE),
			]
		);

		if($eCashflow['reconciliationStatus'] === Cashflow::PARTIAL) {
			$title .= s(" avec {value} restant à rapprocher", $missingAmount);
		}

		return $title;

	}

	public function getAllocateSubTitle(Cashflow $eCashflow): string {
		return encode($eCashflow->getMemo());
	}

	/* L'en-tête d'une saisie groupée : le total que les écritures doivent atteindre, puis le détail
	 * des opérations bancaires qu'il additionne. Le détail n'est pas décoratif — c'est la seule
	 * occasion de vérifier que la sélection est bien celle qu'on croyait avoir cochée.
	 */
	public function getAllocateGroupTitle(\Collection $cCashflowGroup, float $amount): string {

		$textShow = s("Voir les opérations bancaires");
		$textHide = s("Masquer les opérations bancaires");

		$h = '<h2 class="panel-title">';
			$h .= s("{number} opérations bancaires de {amount}", [
				'amount' => '<span class="badge badge-primary" style="padding-left: .75rem; padding-right: .75rem">'.\util\TextUi::money($amount).'</span>',
				'number' => $cCashflowGroup->count(),
			]);
			$h .= ' <a class="btn btn-xs btn-outline-primary" '.attr('onclick', 'CashflowList.toggleGroupDetail(this)').' '.attr('data-text-show', $textShow).' '.attr('data-text-hide', $textHide).'>'.$textShow.'</a>';
		$h .= '</h2>';

		$h .= '<div id="cashflow-group-detail" class="hide">';
			$h .= '<table class="table-unstyled color-muted font-xs">';
				$h .= '<tbody>';

					foreach($cCashflowGroup as $eCashflow) {

						$h .= '<tr>';
							$h .= '<td>'.\util\DateUi::numeric($eCashflow['date']).'</td>';
							$h .= '<td>'.encode($eCashflow->getMemo()).'</td>';
							$h .= '<td class="text-end">'.\util\TextUi::money($eCashflow['amount']).'</td>';
						$h .= '</tr>';

					}

				$h .= '</tbody>';
			$h .= '</table>';
		$h .= '</div>';

		return $h;

	}

	/* Les opérations bancaires que le détachement emporte avec celle qu'on regarde : de quoi les
	 * reconnaître sur le relevé, sans les actions qu'un panneau de confirmation n'a pas à proposer.
	 */
	protected function getDeallocateCashflows(\Collection $cCashflow): string {

		$h = '<table class="tr-even">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.self::p('date')->label.'</th>';
					$h .= '<th>'.self::p('memo')->label.'</th>';
					$h .= '<th class="text-end">'.self::p('amount')->label.'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($cCashflow as $eCashflow) {

					$h .= '<tr>';
						$h .= '<td>'.\util\DateUi::numeric($eCashflow['date'], \util\DateUi::DATE).'</td>';
						$h .= '<td>'.encode($eCashflow->getMemo()).'</td>';
						$h .= '<td class="text-end">'.\util\TextUi::money($eCashflow['amount']).'</td>';
					$h .= '</tr>';

				}

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	public function getDeallocate(\structure\Structure $eStructure, Cashflow $eCashflow, \Collection $cOperation, \selling\Invoice $eInvoice, string $action, \Collection $cCashflowOther = new \Collection()): \Panel {

		\Asset::css('bank', 'cashflow.css');

		$isCashReceipts = $eStructure['eFinancialYear']->isCashReceipts();

		$form = new \util\FormUi();

		$dialogOpen = $form->openAjax(
			\structure\StructureUi::urlConnected('/bank/cashflow:doDeallocate'),
			[
				'id' => 'bank-cashflow-deallocate', 'class' => 'panel-dialog',]
		);

		$h = $form->hidden('structure', $eStructure['id']);
		$h .= $form->hidden('id', $eCashflow['id']);
		$h .= $form->hidden('action', $action);
		$h .= $form->hidden('origin', GET('origin'));

		$cOperationBank = $cOperation->find(fn($e) => \account\AccountLabelLib::isFromClass($e['accountLabel'], \account\AccountSetting::BANK_ACCOUNT_CLASS));

		// Un groupe réglé en plusieurs fois est indivisible : chaque opération bancaire y a posé sa
		// contrepartie de banque, et n'en retirer qu'une le laisserait déséquilibré.
		if($cCashflowOther->notEmpty()) {

			$h .= '<h3 class="mt-2">';
				$h .= p("Autre opération bancaire qui sera détachée", "Autres opérations bancaires qui seront détachées", $cCashflowOther->count());
			$h .= '</h3>';

			$h .= '<div class="bg-background">';
				$h .= $this->getDeallocateCashflows($cCashflowOther);
			$h .= '</div>';

		}

		if($action === 'delete') {

			$h .= '<h3 class="mt-2">';
				$h .= $isCashReceipts ?
					p("Écriture du groupe qui sera supprimée", "Écritures du groupe qui seront supprimées", $cOperation->count()) :
					p("Écriture comptable du groupe qui sera supprimée", "Écritures comptables du groupe qui seront supprimées", $cOperation->count());
			$h .= '</h3>';

			$h .= '<div class="bg-background">';
				$h .= new \journal\JournalUi()->list($eStructure, NULL, $cOperation, $eStructure['eFinancialYear'], readonly: TRUE);
			$h .= '</div>';

		} else {

			$h .= '<h3 class="mt-2">';
				$h .= $isCashReceipts ?
					p(
						"Écriture du compte banque {bankAccount} qui sera supprimée",
						"Écritures du compte banque {bankAccount} qui seront supprimées",
						$cOperationBank->count(), ['bankAccount' => \account\AccountSetting::BANK_ACCOUNT_CLASS]) :
					p(
						"Écriture comptable du compte banque {bankAccount} qui sera supprimée",
						"Écritures comptables du compte banque {bankAccount} qui seront supprimées",
						$cOperationBank->count(), ['bankAccount' => \account\AccountSetting::BANK_ACCOUNT_CLASS]);
			$h .= '</h3>';

			$h .= '<div class="bg-background">';
				$h .= new \journal\JournalUi()->list($eStructure, NULL, $cOperationBank, $eStructure['eFinancialYear'], readonly: TRUE);
			$h .= '</div>';

			$cOperationFiltered = $cOperation->find(fn($e) => \account\AccountLabelLib::isFromClass($e['accountLabel'], \account\AccountSetting::BANK_ACCOUNT_CLASS) === FALSE);

			$h .= '<h3 class="mt-2">';
				$h .= $isCashReceipts ?
					p(
						"Autre écriture qui sera isolée",
						"Autres écritures du groupe qui seront groupées ensemble",
						$cOperationFiltered->count(), ['bankAccount' => \account\AccountSetting::BANK_ACCOUNT_CLASS]) :
					p(
						"Autre écriture comptable qui sera isolée",
						"Autres écritures comptables du groupe qui seront groupées ensemble",
						$cOperationFiltered->count(), ['bankAccount' => \account\AccountSetting::BANK_ACCOUNT_CLASS]);
			$h .= '</h3>';

			$h .= '<div class="bg-background">';
				$h .= new \journal\JournalUi()->list($eStructure, NULL, $cOperationFiltered, $eStructure['eFinancialYear'], readonly: TRUE);
			$h .= '</div>';

		}

		if($action === 'delete') {

			$consequences = [
				['icon' => 'trash', 'text' => $isCashReceipts ?
					p("<b>L'écriture du groupe</b> sera supprimée.", "<b>Les {value} écritures du groupe</b> seront supprimées.", $cOperation->count()) :
					p("<b>L'écriture comptable du groupe</b> sera supprimée.", "<b>Les {value} écritures comptables du groupe</b> seront supprimées.", $cOperation->count())]
			];

		} else {

			$consequences = [
				['icon' => 'trash', 'text' => p(
					"<b>L'écriture comptable du compte banque {bankAccount}</b> sera supprimée.",
					"<b>Les {value} écritures comptables du compte banque {bankAccount}</b> seront supprimées.",
					$cOperationBank->count(), ['bankAccount' => \account\AccountSetting::BANK_ACCOUNT_CLASS]
				)],
				['icon' => 'pencil-square', 'text' => s("<b>Les autres écritures du groupe</b> deviendront une saisie directe.")]
			];

		}

		$consequences[] = ['icon' => 'link-45deg', 'text' => $cCashflowOther->empty() ?
			($isCashReceipts ? s("<b>L'opération bancaire</b> sera détachée du livre des recettes.") : s("<b>L'opération bancaire</b> sera détachée de la comptabilité.")) :
			p(
				"<b>L'opération bancaire et l'autre opération bancaire ci-dessus</b> seront détachées de la comptabilité, le groupe étant réglé en plusieurs fois.",
				"<b>L'opération bancaire et les {value} autres opérations bancaires ci-dessus</b> seront détachées de la comptabilité, le groupe étant réglé en plusieurs fois.",
				$cCashflowOther->count()
			)
		];

		$rest = [];

		if($eInvoice->notEmpty()) {
			$rest[] = s("Le rapprochement de l'opération bancaire avec la facture {name} est conservé.", ['name' => '<a href="'.\selling\InvoiceUi::url($eInvoice).'">'.encode($eInvoice['number']).'</a>']);
		}

		if($action === 'delete' and $isCashReceipts) {
			$title = p("Supprimer l'écriture liée à une opération bancaire", "Supprimer les écritures liées à une opération bancaire", $cOperation->count());
			$weigh = p("Supprimer l'écriture", "Supprimer les {value} écritures", $cOperation->count());
		} else if($action === 'delete') {
			$title = p("Supprimer l'écriture comptable liée à une opération bancaire", "Supprimer les écritures comptables liées à une opération bancaire", $cOperation->count());
			$weigh = p("Supprimer l'écriture comptable", "Supprimer les {value} écritures comptables", $cOperation->count());
		} else if($isCashReceipts) {
			$title = p("Dissocier l'écriture liée à une opération bancaire", "Dissocier les écritures liées à une opération bancaire", $cOperation->count());
			$weigh = s("Dissocier l'opération bancaire de ses écritures");
		} else {
			$title = p("Dissocier l'écriture comptable liée à une opération bancaire", "Dissocier les écritures comptables liées à une opération bancaire", $cOperation->count());
			$weigh = s("Dissocier l'opération bancaire de ses écritures comptables");
		}

		$h .= '<div class="mt-2">';
			$h .= \main\DesignUi::getWeigh(
				$action === 'delete' ? 'danger' : 'warning',
				$action === 'delete' ? 'trash' : 'link-45deg',
				$weigh,
				NULL,
				$consequences,
				$rest,
				$action !== 'delete'
			);
		$h .= '</div>';

		return new \Panel(
			id           : 'panel-bank-cashflow-allocate',
			title        : $this->getAllocateTitle($eCashflow),
			documentTitle: $title,
			subTitle     : $this->getAllocateSubTitle($eCashflow),
			dialogOpen   : $dialogOpen,
			dialogClose  : $form->close(),
			body         : $h,
			footer       : $form->submit(
				$action === 'delete' ? p("Supprimer l'écriture", "Supprimer les écritures", $cOperation->count()) : s("Dissocier"),
				[
					'id' => 'submit-deallocate',
					'class' => $action === 'delete' ? 'btn btn-danger' : 'btn btn-warning',
					'data-waiter' => $action === 'delete' ? s("Suppression en cours...") : s("Dissociation en cours..."),
				],
			),
		);

	}

	public function getCash(\structure\Structure $eStructure, Cashflow $eCashflow, \Collection $cRegister, \Collection $cCashMatch = new \Collection()): \Panel {

		if($cRegister->empty()) {

			$h = '<div class="util-block-info">';
				$h .= s("Nous n'avons trouvé aucun cahier de caisse compatible avec cette opération bancaire.");
				$h .= '<ul>';
					$h .= '<li>'.s("Avez-vous bien configuré des cahiers de caisse ?").'</li>';
					$h .= '<li>'.s("Avez-vous initialisé le solde de vos cahiers de caisse ? Cela est nécessaire pour pouvoir enregistrer des opérations dans le cahier.").'</li>';
					$h .= '<li>'.s("Vos cahiers de caisse sont-ils tous validés jusqu'au {value}, date de l'opération bancaire ?", \util\DateUi::numeric($eCashflow['date'])).'</li>';
				$h .= '</ul>';
				$h .= '<a href="'.\structure\StructureUi::urlCash().'" class="btn btn-primary">'.s("Voir tous les cahiers de caisse").'</a>';
			$h .= '</div>';

		} else if($cCashMatch->notEmpty()) {

			$h = '<div class="util-block-optional">';
				$h .= '<h3>'.s("Rapprocher avec une opération de caisse déjà enregistrée ...").'</h3>';
				$h .= $this->getCashReconcileForm($eStructure, $eCashflow, $cCashMatch);
			$h .= '</div>';

			$h .= '<div class="util-block-optional">';
				$h .= '<h3>'.s("... ou importer dans un cahier de caisse").'</h3>';
				$h .= $this->getCashImportForm($eStructure, $eCashflow, $cRegister);
			$h .= '</div>';

		} else {
			$h = $this->getCashImportForm($eStructure, $eCashflow, $cRegister);
		}

		return new \Panel(
			id: 'panel-bank-cashflow-cash',
			title: $this->getAllocateTitle($eCashflow),
			documentTitle: s("Importer une opération bancaire dans un cahier de caisse"),
			subTitle: $this->getAllocateSubTitle($eCashflow),
			body: $h,
		);

	}

	private function getCashImportForm(\structure\Structure $eStructure, Cashflow $eCashflow, \Collection $cRegister): string {

		$form = new \util\FormUi();

		$h = $form->openAjax(\structure\StructureUi::urlConnected('/bank/cashflow:doCash'));

			$h .= '<div class="util-block-info mb-2">';
				$h .= \Asset::icon('journal-text', ['class' => 'util-block-icon']);
				$h .= '<h4>'.s("Importer l'opération dans un cahier de caisse").'</h4>';
				if($eCashflow['amount'] > 0) {
					$h .= s("L'opération sera enregistrée comme un dépôt à la banque dans votre cahier de caisse.");
				} else {
					$h .= s("L'opération sera enregistrée comme un retrait depuis la banque dans votre cahier de caisse.");
				}
			$h .= '</div>';

			$h .= '<div class="cashflow-cash-import mb-2">';

				$h .= '<h3>'.s("Choisir le cahier de caisse").'</h3>';

				$h .= $form->hidden('structure', $eStructure['id']);
				$h .= $form->hidden('id', $eCashflow['id']);

				foreach($cRegister as $eRegister) {

					$label = \cash\RegisterUi::getName($eRegister).' <span class="color-muted">'.s("actuellement validé jusqu'au {value}", \util\DateUi::numeric($eRegister['closedAt'])).'</span>';
					if($eRegister['closedAt'] >= $eCashflow['date']) {
						$label .= ' <span class="color-muted">'.s(", l'opération bancaire sera importée au {value}", \util\DateUi::numeric(date('Y-m-d', strtotime($eRegister['closedAt'].' + 1 day')))).'</span>';
					}
					$h .= $form->radio('register', $eRegister['id'], $label, $cRegister->count() === 1 ? $eRegister['id'] : NULL);

				}

				$h .= '<h3 class="mt-1">'.s("Choisir le montant à importer").'</h3>';

				$h .= $form->inputGroup(
					$form->addon(s('Montant')).
					$form->number('amountIncludingVat', abs($eCashflow->getReconciliationMissing()), ['style' => 'width: 100px', 'step' => 0.01]).
					$form->unit(s('€'))
				);

			$h .= '</div>';

			$h .= $form->submit(
				s("Importer dans le cahier sélectionné")
			);

		$h .= $form->close();

		return $h;

	}

	private function getCashReconcileForm(\structure\Structure $eStructure, Cashflow $eCashflow, \Collection $cCashMatch): string {

		$form = new \util\FormUi();

		$h = $form->openAjax(\structure\StructureUi::urlConnected('/bank/cashflow:doReconcileCash'));

			$h .= \main\DesignUi::getCallout('info', p("<b>{value}</b> opération de caisse du même montant a été trouvée. Souhaitez-vous y rapprocher votre opération bancaire ?", "<b>{value}</b> opérations de caisse du même montant ont été trouvées. Souhaitez-vous rapprocher votre opération bancaire à l'une d'elles ?", $cCashMatch->count()));

			$h .= $form->hidden('structure', $eStructure['id']);
			$h .= $form->hidden('id', $eCashflow['id']);

			$options = [];
			foreach($cCashMatch as $eCash) {

				$label = \util\DateUi::numeric($eCash['date']).' — '.s("Cahier n°{value}", $eCash['register']['id']);

				if($eCash['status'] === \cash\Cash::VALID) {
					$label .= ', '.s("opération n°{value}", $eCash['position']);
				} else {
					$label .= ' ('.s("Non validé").')';
				}

				if($eCash['description']) {
					$label .= ' — '.$eCash['description'];
				}

				$options[$eCash['id']] = $label;

			}

			$h .= $form->select('cash', $options, attributes: ['required' => TRUE]);

			$h .= '<div class="mt-1">'.$form->submit(s("Rapprocher")).'</div>';

		$h .= $form->close();

		return $h;

	}

	public function getWallet(\structure\Structure $eStructure, \payment\Wallet $eWallet): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax(\structure\StructureUi::urlConnected('/bank/cashflow:doWallet', $eStructure));

			$h .= '<div class="util-block-info mb-2">';
				$h .= \Asset::icon('journal-text', ['class' => 'util-block-icon']);

				switch($eWallet['cashflow']['type']) {

					case Cashflow::CREDIT :
						$h .= '<h4>'.s("Créditer la cagnotte d'un client").'</h4>';
						$h .= '<p>'.s("La cagnotte du client que vous sélectionnez ci-dessous sera créditée de {value} pour le motif indiqué.", \util\TextUi::money($eWallet['amount'])).'</p>';
						break;

					case Cashflow::DEBIT :
						$h .= '<h4>'.s("Débiter la cagnotte d'un client").'</h4>';
						$h .= '<p>'.s("La cagnotte du client que vous sélectionnez ci-dessous sera débitée de {value} pour le motif indiqué.", \util\TextUi::money($eWallet['amount'])).'</p>';
						break;

				}

			$h .= '</div>';

			$h .= $form->hidden('cashflow', $eWallet['cashflow']);
			$h .= $form->hidden('source', $eWallet['source']);
			$h .= $form->hidden('paidAt', $eWallet['payment']['paidAt']);

			$h .= $form->group(
				s("Opération"),
				'<b>'.\payment\WalletUi::getText($eWallet['source']).'</b>'
			);

			$h .= $form->dynamicGroups($eWallet, ['amount', 'customer'], [
			'amount' => function(\PropertyDescriber $d) use($eWallet) {
				$d->default = fn() => abs($eWallet['cashflow']->getReconciliationMissing());
			},
		]);

			$h .= $form->dynamicGroup($eWallet['payment'], 'method');

			$h .= $form->dynamicGroup($eWallet, 'description');

			$h .= $form->group(
				content: $form->submit(
					match($eWallet['cashflow']['type']) {
						Cashflow::CREDIT => s("Créditer la cagnotte"),
						Cashflow::DEBIT => s("Débiter la cagnotte"),
					},
					['data-confirm' => s("Votre saisie est définitive et ne pourra pas être annulée, voulez-vous continuer ?")]
				)
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-bank-cashflow-wallet',
			title: $this->getAllocateTitle($eWallet['cashflow']),
			documentTitle: match($eWallet['cashflow']['type']) {
				Cashflow::CREDIT => s("Créditer une cagnotte depuis une opération bancaire"),
				Cashflow::DEBIT => s("Débiter une cagnotte depuis une opération bancaire"),
			},
			subTitle: $this->getAllocateSubTitle($eWallet['cashflow']),
			body: $h,
		);

	}

	public function getAllocateProof(\util\FormUi $form, Cashflow $eCashflow, array $proofWriting): string {

		$h = '<div id="proof-writing">';
			// « Remplir depuis le justificatif » le demande, pour passer devant l'échéance d'emprunt proposée
			$h .= new \proof\ProofUi()->getWritingField($form, $proofWriting, \structure\StructureUi::urlConnected('/bank/cashflow:allocate').'&id='.$eCashflow['id'].($proofWriting['used'] ? '' : '&proof=used'), 'bank');
			$h .= new \proof\ProofUi()->getWritingWarning($proofWriting);
		$h .= '</div>';

		return $h;

	}

	public function getAllocate(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, Cashflow $eCashflow, \Collection $cPaymentMethod, \Collection $cJournalCode, bool $hasVat, \Collection $cAccount, \Collection $cCashflowGroup, float $amount, int $nCashflowDiscarded = 0, ?int $nextDocument = NULL, bool $restrictsIntracomGoods = FALSE, \journal\Pattern $ePatternSelected = new \journal\Pattern(), \Collection $cPatternOperation = new \Collection(), ?array $patternOverflow = NULL, \journal\Pattern $ePatternSuggested = new \journal\Pattern(), ?string $suggestionReason = NULL, ?array $withoutProof = NULL, ?array $proofWriting = NULL, \Collection $cProof = new \Collection(), bool $isCommon = TRUE, array $loanDue = [], \journal\JournalCode $eJournalCode = new \journal\JournalCode()): \Panel {

		$isGroup = ($cCashflowGroup->count() > 1);

		$groupQuery = '';

		foreach($cCashflowGroup->getIds() as $cashflowId) {
			$groupQuery .= '&group[]='.$cashflowId;
		}

		\Asset::js('journal', 'operation.js');
		\Asset::js('journal', 'pattern.js');
		\Asset::js('journal', 'amount.js');
		\Asset::js('bank', 'cashflow.js');
		\Asset::js('thirdParty', 'thirdParty.js');

		\Asset::css('journal', 'operation.css');
		\Asset::css('journal', 'pattern.css');
		\Asset::css('bank', 'cashflow.css');

		$form = new \util\FormUi();

		$dialogOpen = $form->openAjax(
			\structure\StructureUi::urlConnected($isGroup ? '/bank/cashflow:doAllocateGroup' : '/bank/cashflow:doAllocate'),
			[
				'id' => 'bank-cashflow-allocate',
				'class' => 'panel-dialog',
				'data-has-vat' => (int)$hasVat,
				'data-is-cash-receipts' => (int)$eFinancialYear->isCashReceipts(),
				'data-cashflow' => 1,
			]
		);

		$eOperation = new \journal\Operation([
			'account' => new \account\Account(),
			'cOperationCashflow' => new \Collection(['cashflow' => $eCashflow]),
			'cJournalCode' => $cJournalCode,
		]);

		// Rien n'est repris du justificatif à l'engagement, mais son tiers et son numéro restent ceux de la pièce que l'opération règle
		if($proofWriting !== NULL and $proofWriting['fill'] === \proof\WritingLib::INVOICE_FIRST and $proofWriting['cProof']->count() === 1) {
			$eOperation['thirdParty'] = $proofWriting['eProof']['thirdParty'];
			$eOperation['document'] = $proofWriting['eProof']->getNumberDocument();
		}

		if($eFinancialYear->isCashReceipts()) {
			if($eCashflow['type'] === Cashflow::DEBIT) {
				$eAccount = $cAccount->find(fn($e) => \account\AccountLabelLib::isFromClass($e['class'], \account\AccountSetting::CHARGE_BUY_ACCOUNT_CLASS), limit: 1);
				$eOperation['vatRate'] = $hasVat ? ($eAccount['vatRate'] ?? 0) : 0.0;
				$eOperation['vatRule'] = $hasVat ? \journal\Operation::VAT_STD_DEDUCTIBLE : \journal\Operation::VAT_0;
			} else {
				$eAccount = $cAccount->find(fn($e) => \account\AccountLabelLib::isFromClass($e['class'], \account\AccountSetting::PRODUCT_SOLD_ACCOUNT_CLASS), limit: 1);
				$eOperation['vatRate'] = $hasVat ? ($eAccount['vatRate'] ?? 0) : 0.0;
				$eOperation['vatRule'] = $hasVat ? \journal\Operation::VAT_STD_DEDUCTIBLE : \journal\Operation::VAT_0;
			}
			// Le total du groupe, et non le montant de la seule opération d'où part la saisie : au livre
			// des recettes, c'est cette ligne unique qui porte tout ce que les écritures doivent couvrir.
			$eOperation['amount'] = round($amount / (1 + $eOperation['vatRate'] / 100), 2);
			$eOperation['vatAmount'] = round($eOperation['amount'] * $eOperation['vatRate'] / 100, 2);
		}

		$index = 0;

		// La date proposée est celle de la dernière opération bancaire du groupe, celle qui le solde ;
		// le libellé et le sens viennent de la première, qui donne aussi son tiers suggéré à la trame.
		$defaultValues = [
			'date' => $cCashflowGroup->last()['date'],
			'amount' => $amount,
			'type' => $eCashflow['type'],
			'description' => $eCashflow->getMemo(),
			'paymentDate' => $cCashflowGroup->last()['date'],
			'paymentMethod' => $eCashflow['suggestedMethod'],
			'amountIncludingVAT' => $amount,
			'journalCode' => $eJournalCode->empty() ? NULL : $eJournalCode['id'],
		];

		$h = $form->hidden('structure', $eStructure['id']);
		$h .= $form->hidden('id', $eCashflow['id']);
		$h .= $form->hidden('type', $eCashflow['type']);
		$h .= $form->hidden('financialYear', $eFinancialYear['id']);
		foreach($cCashflowGroup->getIds() as $cashflowId) {
			$h .= $form->hidden('group[]', $cashflowId);
		}

		$h .= '<span name="cashflow-amount" class="hide">'.$amount.'</span>';

		if($nCashflowDiscarded > 0) {
			$h .= \main\DesignUi::getCallout('info', $eFinancialYear->isCashReceipts() ?
				p(
					"Une opération bancaire de votre sélection a été écartée : elle est déjà dans le livre, elle est sur un autre compte bancaire, ou elle ne va pas dans le même sens que les autres.",
					"{value} opérations bancaires de votre sélection ont été écartées : elles sont déjà dans le livre, sur un autre compte bancaire, ou elles ne vont pas dans le même sens que les autres.",
					$nCashflowDiscarded
				) :
				p(
					"Une opération bancaire de votre sélection a été écartée : elle est déjà comptabilisée, elle est sur un autre compte bancaire, ou elle ne va pas dans le même sens que les autres.",
					"{value} opérations bancaires de votre sélection ont été écartées : elles sont déjà comptabilisées, sur un autre compte bancaire, ou elles ne vont pas dans le même sens que les autres.",
					$nCashflowDiscarded
				));
		}

		$patternField = \journal\PatternUi::getChoiceField(
			$form,
			$eStructure,
			\structure\StructureUi::urlConnected('/bank/cashflow:selectPattern').'&id='.$eCashflow['id'].$groupQuery.(($proofWriting !== NULL and $proofWriting['used']) ? '&proof=used' : ''),
			$ePatternSelected,
			$eCashflow['suggestedThirdParty'],
			[],
			'patternChoice',
			'pattern-choice-context',
			// L'échéance d'emprunt reconnue se dit sous le champ, à la place de la suggestion, qui s'efface devant la grille remplie
			help: ($loanDue === []) ? NULL : \loan\LoanUi::getDueSuggestion($loanDue['eLoan'], $loanDue['due'], $loanDue['part']),
			overflow: $patternOverflow,
			ePatternSuggested: $ePatternSuggested,
			suggestionReason: $suggestionReason,
			eCashflow: $eCashflow,
		);

		$h .= new \journal\OperationWriteUi()->getOperationGeneral($eFinancialYear, $cPaymentMethod, $cJournalCode, $defaultValues, $form, 'create', TRUE, $nextDocument, $patternField, hasCommon: TRUE, isCommon: $isCommon, isPaymentDateFixed: $isGroup);

		if($withoutProof !== NULL) {

			\Asset::js('proof', 'withoutProof.js');
			\Asset::js('proof', 'writing.js');

			$h .= '<div id="proof-without" data-url="'.\structure\StructureUi::urlConnected('/bank/cashflow:selectWithoutProof').'&id='.$eCashflow['id'].'">';
				$h .= new \proof\ProofUi()->getWithoutProofTreatmentField($form, $eCashflow, $withoutProof);
				$h .= new \proof\ProofUi()->getWithoutProofAccountField($form, $withoutProof, FALSE, associate: 'associate[0]');
			$h .= '</div>';

		}

		if($proofWriting !== NULL) {
			$h .= $this->getAllocateProof($form, $eCashflow, $proofWriting);
		} else if($cProof->notEmpty()) {
			$h .= new \proof\ProofUi()->getProofsField($form, $cProof);
		}

		$h .= \journal\OperationWriteUi::getLoanWarnings($eStructure);

		$h .= '<div class="operation-create-scroll">';

		if($cPatternOperation->notEmpty()) {

			$h .= \journal\OperationWriteUi::getUpdateGrid(
				eFinancialYear: $eFinancialYear,
				form: $form,
				cPaymentMethod: $cPaymentMethod,
				cOperation: $cPatternOperation,
				eCashflow: $eCashflow,
				eOperationRequested: new \journal\Operation(),
				hasVat: $hasVat,
				for: 'create',
				restrictsIntracomGoods: $restrictsIntracomGoods,
				amountToAllocate: $amount,
			);

			$index = $cPatternOperation->count() - 1;

			$thirdParty = $cPatternOperation->first()['thirdParty']->notEmpty() ? $cPatternOperation->first()['thirdParty']['id'] : '';

		} else {

			$h .= \journal\OperationWriteUi::getCreateGrid($eStructure, $eOperation, $eCashflow, $eFinancialYear, $index, $form, $defaultValues, $cPaymentMethod, $hasVat, $restrictsIntracomGoods, $amount);
			$thirdParty = ($eOperation['thirdParty'] ?? new \thirdParty\ThirdParty())->notEmpty() ? $eOperation['thirdParty']['id'] : '';

		}

		// La bascule de TVA d'un règlement de cession, posée par Operation.refreshVatFlip()
		$h .= '<div id="operation-create-vat-flip" data-waiting-block></div>';

		$h .= '</div>';

		// La pièce d'une vente saisie sur un produit de cession, posée par Operation.refreshSale(), hors de
		// la zone qui défile : sur téléphone, ses montants restent à l'écran quel que soit le défilement.
		$h .= '<div id="operation-create-sale" data-waiting-block></div>';

		$addButton = '<a id="add-operation" data-ajax="'.\structure\StructureUi::urlConnected('/bank/cashflow:addAllocate').'" post-index="'.($index + 1).'" post-id="'.$eCashflow['id'].'" post-third-party="'.$thirdParty.'" post-amount="" class="btn btn-outline-primary">';
		$addButton .= \Asset::icon('plus-circle').'&nbsp;'.($eFinancialYear->isCashReceipts() ? s("Ajouter une autre ligne") : s("Ajouter une autre écriture"));
		$addButton .= '</a>';

		$saveButton = $eFinancialYear->isCashReceipts() ?
			$form->submit(
				s("Enregistrer"),
				[
					'id' => 'submit-save-operation',
					'class' => 'btn btn-primary',
					'data-text-singular' => s("Enregistrer"),
					'data-text-plural' => s("Enregistrer"),
				],
			) :
			$form->submit(
				s("Enregistrer l'écriture"),
				[
					'id' => 'submit-save-operation',
					'class' => 'btn btn-primary',
					'data-text-singular' => s("Enregistrer l'écriture"),
					'data-text-plural' => s("Enregistrer les écritures"),
				],
			);

		return new \Panel(
			id           : 'panel-bank-cashflow-allocate',
			title        : $isGroup ? NULL : $this->getAllocateTitle($eCashflow),
			documentTitle: $isGroup
				? s("Créer des écritures pour {value} opérations bancaires", $cCashflowGroup->count())
				: s("Créer des écritures pour une opération bancaire"),
			subTitle     : $isGroup ? NULL : $this->getAllocateSubTitle($eCashflow),
			dialogOpen   : $dialogOpen,
			dialogClose  : $form->close(),
			body         : $h,
			// Le total d'une saisie groupée et le détail de ses opérations ne tiennent pas dans un titre
			header       : $isGroup ? $this->getAllocateGroupTitle($cCashflowGroup, $amount) : NULL,
			// Le report des champs communs part d'ici, et non du corps (OperationWriteUi::getOperationCommon())
			footer       : '<div class="operation-create-buttons" onrender="Operation.spreadCommon(true); Operation.refreshCommonConfirm(); Operation.updateSingularPluralText();">'.$saveButton.\journal\OperationWriteUi::getCreateBalance($eFinancialYear, TRUE).$addButton.'</div>',
		);

	}

	public static function addAllocate(\journal\Operation $eOperation, \financialYear\FinancialYear $eFinancialYear, Cashflow $eCashflow, int $index, \Collection $cPaymentMethod, bool $hasVat, bool $restrictsIntracomGoods = FALSE): string {

		$form = new \util\FormUi();
		$form->open('bank-cashflow-allocate');
		$defaultValues = [
			'date' => $eCashflow['date'],
			'type' => $eCashflow['type'],
			'description' => $eCashflow->getMemo(),
		];

		return \journal\OperationWriteUi::getFieldsCreateGrid($form, $eOperation, $eCashflow, $eFinancialYear, '['.$index.']', $defaultValues, [], $cPaymentMethod, $hasVat, $restrictsIntracomGoods);

	}

	public static function import(\structure\Structure $eStructure, BankAccount $eBankAccount, string $origin = '', bool $tosFeature = FALSE): \Panel {

		\Asset::js('bank', 'import.js');
		$form = new \util\FormUi();

		$manual = '';

		if($eStructure->acceptRealService() === FALSE) {

			// Le relevé d'exemple vient de la formation, que la copie publique n'emporte pas : sans elle, aucun bouton
			$download = implode('', self::notify('getStatementExample', $eStructure));

			$manual = \structure\StructureUi::getRealServiceInfo(s("La connexion bancaire est désactivée pour une structure de formation. Vous pouvez importer un relevé bancaire fictif, plutôt qu'un relevé de votre banque."), $download);

		}

		$fileAttributes = [
			'multiple' => 'multiple',
			'accept' => '.pdf,.ofx',
			'onchange' => 'BankImport.choose(this)',
		];

		$manual .= $form->openUrl(\structure\StructureUi::urlConnected('/banque/imports:doImport', $eStructure), [
			'id' => 'cashflow-import',
			'binary' => TRUE,
			'method' => 'post',
			'data-url-done' => \structure\StructureUi::urlConnected('/banque/imports', $eStructure).'&id='.$eBankAccount['id'],
			'data-files-max' => BankSetting::IMPORT_PDF_FILES_MAX,
			'data-size-max' => BankSetting::IMPORT_PDF_SIZE_MAX,
			'data-too-many' => AlertUi::getError('Import::pdfBatch'),
			'data-too-big' => AlertUi::getError('Import::pdfSize')('{size}'),
			'data-not-sent' => AlertUi::getError('Import::pdfSent')('{name}'),
			'data-ofx-batch' => AlertUi::getError('Import::ofxBatch')('{name}'),
			'data-url-reading' => in_array($origin, ['imports', 'operations']) ? \structure\StructureUi::urlConnected('/banque/imports:reading', $eStructure).'&id='.$eBankAccount['id'].'&origin='.$origin : NULL,
		]);

			$manual .= $form->hidden('structure', $eStructure['id']);
			$manual .= $form->hidden('bankAccount', $eBankAccount);
			$manual .= $form->hidden('origin', $origin);

			$tile = \Asset::icon('folder2-open');
			$tile .= '<div>'.\main\DropUi::getChoose(s("Choisir des fichiers")).'</div>';
			$tile .= '<span>'.s("Relevés PDF ou fichier OFX").'</span>';
			$tile .= $form->file('statement', ['class' => 'hide'] + $fileAttributes);

			$manual .= \main\DesignUi::getTiles(\main\DesignUi::getTileLink('label', $tile), ['touch'], 'hide-md-up');

			$manual .= \main\DropUi::open('BankImport.drop(event, this)');

				// Le champ du lot porte les refus qui jugent tous les fichiers ensemble, le nombre et l'OFX
				// mêlé ; ceux d'un fichier tombent sur sa ligne, dans la cellule nommée `statement`.
				$manual .= '<div data-wrapper="statementBatch">';
					$manual .= \main\DropUi::getHead(s("Glissez vos relevés PDF ou votre fichier OFX ici"), '', s("Choisir des fichiers"), $form, 'statement', $fileAttributes, TRUE);
					$manual .= \main\DropUi::getList();
				$manual .= '</div>';

				$manual .= \main\DropUi::getFoot('<a class="btn btn-primary" onclick="BankImport.send(this)">'.s("Importer").'</a>', [
					'' => ['none' => s("Aucun relevé"), 'one' => s("{value} relevé", ['value' => '{value}']), 'many' => s("{value} relevés", ['value' => '{value}'])],
					// Un OFX ne se compte pas en relevés : il en porte autant que de comptes
					'files' => ['one' => s("{value} fichier", ['value' => '{value}']), 'many' => s("{value} fichiers", ['value' => '{value}'])],
				]);

			$manual .= '</div>';

			// Un relevé PDF part à la lecture, un OFX non : la ligne nomme les PDF
			if($tosFeature) {
				$manual .= new \user\TosUi()->getFeature(\user\Tos::BANK_STATEMENT);
			}

			$manual .= self::getImportRowTemplate();

		$manual .= $form->close();

		// La connexion se juge sur le compte et non sur la structure : une structure qui a relié un compte peut en
		// avoir un autre qui ne l'est pas
		if($eStructure->acceptRealService() and $eStructure->acceptRealAccounting() and $eStructure['canEnableBanking'] and $eBankAccount['enableBankingAccountId'] === NULL and $origin !== 'ofx') {

			$h = '<div class="util-block-optional">';
				$h .= '<h3>';
					if(\Clock::date() < BankSetting::ENABLE_BANKING_NEW_MAX_DATE) {
						$h .= ' 🆕 ';
					}
					$h .= s("Je connecte mon compte bancaire sur {siteName}");
				$h .= '</h3>';
				$h .= '<p>'.s("Vous pouvez connecter votre compte bancaire directement sur {siteName} pour ne pas avoir à importer vos relevés bancaires manuellement.").'</p>';
				$h .= new AggregatorUi()->connectForm($eStructure, $eBankAccount);
			$h .= '</div>';

			$h .= '<div class="util-block-optional">';
				$h .= '<h3>'.s("Je préfère importer mes relevés moi-même").'</h3>';
				$h .= $manual;
			$h .= '</div>';

		} else {

			$h = '';

			if($eStructure->conf(\structure\Feature::class)['hasEnableBanking'] and $eBankAccount['enableBankingAccountId'] !== NULL) {
				$h .= \main\DesignUi::getCallout('info', s("Vous avez connecté votre compte bancaire. Toutes les opérations bancaires de votre fichier qui se trouvent dans des périodes déjà couvertes par les imports automatiques seront ignorées pour éviter les imports en doublon."));
			}

			$h .= $manual;

		}

		return new \Panel(
			id: 'panel-cashflow-import',
			title: s("Importer un relevé bancaire"),
			body: $h
		);
	}

	/**
	 * La ligne d'un relevé posé dans la liste, que `BankImport` recopie : un seul de ses états se
	 * montre à la fois, et la croix retire un relevé tant qu'il n'est pas parti.
	 */
	protected static function getImportRowTemplate(): string {

		$h = '<template class="bank-import-row-template">';
			$h .= '<div class="util-table-row">';
				$h .= '<div>';
					$h .= '<div class="util-icon util-icon-round util-icon-accounting" data-kind="pdf">'.\Asset::icon('file-pdf').'</div>';
					$h .= '<div class="util-icon util-icon-round util-icon-accounting" data-kind="ofx">'.\Asset::icon('file-earmark-text').'</div>';
				$h .= '</div>';
				$h .= '<div class="util-drop-name"></div>';
				$h .= '<div class="util-drop-state" data-wrapper="statement">';
					$h .= '<span class="color-muted" data-drop-state="waiting">'.s("Non envoyé").'</span>';
					$h .= '<span class="color-muted" data-drop-state="pending">'.s("Envoi en cours").'</span>';
					$h .= '<span data-drop-state="done">'.\Asset::icon('check-lg').' '.s("Déposé").'</span>';
					$h .= '<span data-drop-state="refused">'.\Asset::icon('x-circle').' </span>';
				$h .= '</div>';
				$h .= \main\DropUi::getRemove(s("Retirer le relevé"), ['data-drop-state' => 'waiting refused', 'onclick' => 'BankImport.remove(this)']);
			$h .= '</div>';
		$h .= '</template>';

		return $h;

	}

	public function getAttach(\structure\Structure $eStructure, Cashflow $eCashflow, \thirdParty\ThirdParty $eThidParty, ?string $tip): \Panel {

		\Asset::js('bank', 'cashflow.js');
		\Asset::css('bank', 'cashflow.css');

		$h = '';

		if($tip) {
			$h .= new \structure\TipUi()->getTip($eStructure, $tip);
		}

		$h .= CashflowUi::getCashflowHeader($eCashflow);

		$form = new \util\FormUi();
		$dialogOpen = $form->openAjax('/bank/cashflow:doAttach', ['method' => 'post', 'id' => 'cashflow-doAttach', 'class' => 'panel-dialog']);

		$h .= $form->hidden('id', $eCashflow['id']);
		$h .= $form->hidden('structure', $eStructure['id']);
		$h .= $form->hidden('cashflow-amount', $eCashflow['amount']);

		$h .= '<div class="mt-1 mb-3">';

			// Au livre, le tiers ne se demande pas : le livre n'en tient pas de compte
			$h .= $form->group(
				s("Tiers").($eStructure['eFinancialYear']->isCashReceipts() ? '' : \util\FormUi::asterisk()),
				$form->dynamicField(new \journal\Operation(['thirdParty' => $eThidParty]), 'thirdParty', function($d) use($form, $eThidParty) {
					$d->autocompleteDispatch = '[data-third-party="'.$form->getId().'"]';
					$d->attributes['data-third-party'] = $form->getId();
					$d->default = fn($e, $property) => GET('thirdParty');
					$d->label = '';
				}),
				['data-wrapper' => 'third-party']
			);
		$h .= '</div>';

		$h .= $form->group(
			s("Écritures").\util\FormUi::asterisk(),
			$form->dynamicField(new \journal\OperationCashflow(), 'operation', function($d) use($form, $eCashflow) {
				$d->autocompleteDispatch = '[data-operation="'.$form->getId().'"]';
				$d->attributes['data-operation'] = $form->getId();
				$d->default = fn($e, $property) => get('operation');
				$d->label = '';
				$d->wrapper = 'operation';
				$d->autocompleteBody = function() {
					return [
					];
				};
				new \journal\OperationWriteUi()->query($d, GET('structure', 'structure\Structure'), $eCashflow);
			}),
			['data-wrapper' => 'operation']
		);

		$h .= '<div class="stick-sm util-overflow-sm" data-operations>';
			$h .= $this->getSelectedOperationsTableForAttachement($eCashflow, $eStructure['eFinancialYear']->isCashReceipts());
		$h .= '</div>';

		$h .= '<div id="cashflow-attach-information"></div>';
		$h .= '<div class="cashflow-attach-panel-validate" onrender="CashflowAttach.reloadFooter();">';
				$h .= $form->submit(s("Rattacher"), ['class' => 'btn btn-secondary']);
			$h .= '<div>'.s("Total sélectionné : {value}", '<span data-field="totalAmount" class="mr-2">'.\util\TextUi::money(0).'</span>').'</div>';
			$h .= '</div>';

		return new \Panel(
			id: 'panel-cashflow-attach',
			title: s("Rattacher l'opération bancaire"),
			body: $h,
			dialogOpen : $dialogOpen,
			dialogClose: $form->close(),
		);

	}

	public function getSelectedOperationsTableForAttachement(Cashflow $eCashflow, bool $isCashReceipts, \Collection $cOperation = new \Collection()): string {

		$h = '<table id="cashflow-operations" class="tr-even mt-2 tr-hover '.($cOperation->empty() ? 'hide' : '').'">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>';
						$h .= s("Date");
					$h .= '</th>';
					$h .= $isCashReceipts ? '<th>'.s("Nature").'</th>' : '<th class="text-center">'.s("Numéro de compte").'</th>';
					$h .= '<th>';
						$h .= s("Description");
					$h .= '</th>';
					$h .= '<th>'.s("Tiers").'</th>';
					$h .= '<th>'.s("Mode de règlement").'</th>';
					// La première colonne porte le côté de la banque : au débit, l'argent entre, d'où « Entrée » au livre
					$h .= '<th class="text-end">'.($isCashReceipts ? s("Entrée") : s("Débit (D)")).'</th>';
					$h .= '<th class="text-end">'.($isCashReceipts ? s("Sortie") : s("Crédit (C)")).'</th>';
					$h .= '<th class="text-center"></th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($cOperation as $eOperation) {
					$h .= CashflowUi::getOperationLineForAttachment($eCashflow, $eOperation);
				}

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	public static function getOperationLineForAttachment(Cashflow $eCashflow, \journal\Operation $eOperation): string {

		$form = new \util\FormUi();

		$amount = 0;

		foreach($eOperation['cOperationHash'] as $eOperationHash) {

			if(\account\AccountLabelLib::isFromClass($eOperationHash['accountLabel'], \account\AccountSetting::BANK_ACCOUNT_CLASS)) {
				continue;
			}
			$amount += ($eOperationHash['type'] === \journal\Operation::DEBIT ?  -1 * $eOperationHash['amount'] : $eOperationHash['amount']);

		}

		$h = '<tr data-operation="'.$eOperation['id'].'">';
			$h .= '<td '.($eCashflow['date'] < $eOperation['date'] ? 'class="color-warning"' : '').'>';
					$h .= \util\DateUi::numeric($eOperation['date']);
					if($eCashflow['date'] < $eOperation['date']) {
						$h .= ' '.\Asset::icon('exclamation-triangle');
					}
			$h .= '</td>';
			if($eOperation['cashReceiptsNature'] !== NULL) {
				$h .= '<td>'.\journal\CashReceiptsBookUi::getAttachNatureName($eOperation['cashReceiptsNature']).'</td>';
			} else {
				$h .= '<td class="text-center">'.encode($eOperation['accountLabel']).'</td>';
			}
			$h .= '<td>';
				$h .= encode($eOperation['description']);
			$h .= '</td>';

			$h .= '<td>';
			if($eOperation['thirdParty']->notEmpty()) {
				$h .= encode($eOperation['thirdParty']['name']);
			}
			$h .= '</td>';

			$h .= '<td>';
				$h .= \payment\MethodUi::getName($eOperation['paymentMethod']);
			$h .= '</td>';

			$h .= '<td class="text-end">';
				$h .= $amount > 0 ? \util\TextUi::money($amount) : '';
			$h .= '</td>';

			$h .= '<td class="text-end">';
				$h .= $amount < 0 ? \util\TextUi::money(abs($amount)) : '';
			$h .= '</td>';

			$h .= '<td class="text-center">';
				$h .= $form->hidden('operations[]', $eOperation['id']);
				$h .= $form->hidden('amounts[]', $amount);
				$h .= '<span class="btn btn-outline-danger btn-xs" onclick="CashflowAttach.removeOperation('.$eOperation['id'].')">'.\Asset::icon('trash').'</span>';
			$h .= '</td>';
		$h .= '</tr>';

		return $h;

	}

	public function showWaitingImports(\structure\Structure $eStructure, \Collection $cImport): string {

		if($cImport->empty()) {
			return '';
		}

		$h = '';
		foreach($cImport as $eImport) {

			$h .= '<div class="util-block-info">';
				$h .= '<h3>'.s("Un import bancaire n'a pas pu être finalisé").'</h3>';

						$h .= '<p>'.s("L'import du {value} n'a pas pu être finalisé car le compte bancaire ne correspond pas au compte dans lequel vous avez lancé l'import.", \util\DateUi::numeric($eImport['processedAt'], \util\DateUi::DATE_HOUR_MINUTE)).'</p>';

						$h .= '<a href="'.\structure\StructureUi::urlConnected('/bank/import:update').'&id='.$eImport['id'].'" class="btn btn-outline-primary">'.s("Terminer l'import").'</a>';

			$h .= '</div>';
		}

		return $h;

	}

	public function getReconciliateInfo(\structure\Structure $eStructure, Import $eImport): string {

		if($eImport->empty() or $eImport['reconciliation'] === Import::DONE or $eImport['nCashflowWaiting'] === 0) {
			return '';
		}

		$h = '<div class="util-block-info">';
			$h .= \Asset::icon('fire', ['class' => 'util-block-icon']);
			$h .= '<h3>'.s("Rapprochement bancaire").'</h3>';
			$h .= '<p>';
				if($eImport['reconciliation'] === Import::PROCESSING) {
					$h .= s("Le rapprochement bancaire de votre dernier import est en cours de calcul.");
					$h .= '<br/>'.p("Il reste {value} opération à vérifier.", "Il reste {value} opérations à vérifier.", $eImport['nCashflowWaiting']);
				} else {
					$h .= s("Le rapprochement bancaire de votre dernier import est en attente de calcul.");
					$h .= '<br/>'.p("Il y a {value} opération à vérifier.", "Il y a {value} opérations à vérifier.", $eImport['nCashflowWaiting']);
				}
			$h .= '</p>';
			$h .= '<p>';
				if($eImport['reconciliation'] === Import::WAITING) {
					$h .= '<a href="'.\structure\StructureUi::urlBankOperations($eStructure).'" class="btn btn-outline-primary">'.s("Actualiser").'</a>';
				}
			$h .= '</p>';
		$h .= '</div>';

		return $h;

	}

	public function getImportReading(\structure\Structure $eStructure, BankAccount $eBankAccount): string {

		if($eBankAccount->empty() or ($eBankAccount['nImportReading'] === 0 and $eBankAccount['nImportPending'] === 0)) {
			return '';
		}

		$h = '<div class="util-block-info">';

			if($eBankAccount['nImportPending'] > 0) {
				$h .= \Asset::icon('question-circle', ['class' => 'util-block-icon']);
				$h .= '<h3>'.s("Votre import nécessite une action").'</h3>';
			} else {
				$h .= \Asset::icon('hourglass', ['class' => 'util-block-icon']);
				$h .= '<h3>'.s("Import en cours").'</h3>';
			}

			if($eBankAccount['nImportReading'] > 0) {
				$h .= '<p>'.s("Les relevés que vous avez déposés sont en cours de lecture. Leurs opérations apparaîtront ici.").'</p>';
			}

			if($eBankAccount['nImportPending'] > 0) {
				$h .= '<p>'.p("{value} mouvement de vos relevés manque peut-être à vos opérations. Importez-le ou ignorez-le depuis les imports.", "{value} mouvements de vos relevés manquent peut-être à vos opérations. Importez-les ou ignorez-les depuis les imports.", $eBankAccount['nImportPending']).'</p>';
			}

			if($eStructure->canManageAccounting()) {
				$h .= '<a href="'.\structure\StructureUi::urlConnected('/banque/imports', $eStructure).'&id='.$eBankAccount['id'].'" class="btn btn-outline-primary">'.s("Voir les imports").'</a>';
			}

		$h .= '</div>';

		return $h;

	}

	public static function getName(Cashflow $eCashflow): string {

		return s("Transaction #{id}", ['id' => $eCashflow['id']]);

	}

	public static function getAutocomplete(\bank\Cashflow $eCashflow, bool $isCashReceipts): array {

		\Asset::css('media', 'media.css');

		$itemHtml = '<div style="display: flex; gap: 0.5rem;">';
			$itemHtml .= '<div class="text-end">';
				$itemHtml .= \util\DateUi::numeric($eCashflow['date']);
			$itemHtml .= '</div>';
			$itemHtml .= '<div>';
				$itemHtml .= s("{direction} de {amount}", [
					'direction' => match($isCashReceipts) {
						TRUE => $eCashflow['amount'] > 0 ? s("Entrée") : s("Sortie"),
						FALSE => $eCashflow['amount'] > 0 ? s("Crédit") : s("Débit"),
					},
					'amount' => \util\TextUi::money(abs($eCashflow['amount'])),
				]);
				$itemHtml .= '<br />';
				$itemHtml .= encode($eCashflow->getMemo());
			$itemHtml .= '</div>';
		$itemHtml .= '</div>';

		return [
			'value' => $eCashflow['id'],
			'itemText' => $eCashflow->getMemo().match($isCashReceipts) {
				TRUE => s(" ({amount} en {type})", ['amount' => \util\TextUi::money(abs($eCashflow['amount'])), 'type' => $eCashflow['amount'] > 0 ? s("entrée") : s("sortie")]),
				FALSE => s(" ({amount} au {type})", ['amount' => \util\TextUi::money(abs($eCashflow['amount'])), 'type' => $eCashflow['amount'] > 0 ? s("crédit") : s("débit")]),
			},
			'itemHtml' => $itemHtml,
		];

	}

	public static function getAutocompleteCreate(\structure\Structure $eStructure): array {

		$item = \Asset::icon('bank');
		$item .= '<div>'.s("Aucune opération bancaire trouvée (cliquer pour voir toutes les opérations bancaires non rapprochées)").'</div>';

		return [
			'type' => 'link',
			'link' => \structure\StructureUi::urlBankOperations($eStructure).'?reconciliationStatus=none',
			'itemHtml' => $item,
		];

	}
	public function query(\PropertyDescriber $d, \structure\Structure $eStructure, \Collection $cOperation, bool $multiple = FALSE) {

		$d->prepend = \Asset::icon('journal-bookmark');
		$d->field = 'autocomplete';

		$d->placeholder ??= s("Opération bancaire...");
		$d->multiple = $multiple;

		$operations = join('&operations[]=', $cOperation->getIds());
		$d->autocompleteUrl = \structure\StructureUi::urlBank($eStructure).'/cashflow:query?operations[]='.$operations;

		$d->autocompleteResults = function(Cashflow $eCashflow) use($eStructure) {
			return self::getAutocomplete($eCashflow, $eStructure['eFinancialYear']->isCashReceipts());
		};

	}

	/**
	 * La page de l'opération, sur la structure connectée. La liste filtrée sur une opération s'écrit
	 * `StructureUi::urlBankOperations().'?id='`.
	 */
	public static function url(Cashflow $eCashflow): string {
		return \structure\StructureUi::urlBase(new \structure\Structure()).'/banque/operation/'.$eCashflow['id'];
	}

	public static function p(string $property): \PropertyDescriber {

		$d = Cashflow::model()->describer($property, [
			'date' => s("Date"),
			'type' => s("Type"),
			'amount' => s("Montant"),
			'fitid' => s("Id transaction"),
			'name' => s("Nom"),
			'memo' => s("Libellé"),
			'account' => s("Compte bancaire"),
			'suggestedThirdParty' => s("Tiers"),
			'suggestedMethod' => s("Moyen de paiement"),
			'proofStatus' => s("Justificatif"),
			'proofReason' => s("Motif"),
			'proofReasonText' => s("Raison"),
		]);

		switch($property) {

			case 'date' :
				$d->prepend = \Asset::icon('calendar-date');
				break;

			case 'type':
				$d->values = [
					CashflowElement::CREDIT => s("Crédit"),
					CashflowElement::DEBIT => s("Débit"),
				];
				break;

			case 'status' :
				$d->attributes['placeholder'] = s("Peu importe");
				$d->values = [
					CashflowElement::WAITING => s("Sans écriture comptable"),
					CashflowElement::ALLOCATED => s("Avec écriture comptable"),
					CashflowElement::DELETED => s("Supprimée"),
				];
				break;

			case 'suggestedThirdParty':
				$d->autocompleteBody = function(\util\FormUi $form, Cashflow $e) {
					return [
					];
				};
				new \thirdParty\ThirdPartyUi()->query($d, \structure\Structure::getConnected());
				break;

			case 'suggestedMethod':
				$d->values = \payment\MethodLib::getByStructure(\structure\Structure::getConnected(), NULL);
				break;

			case 'proofStatus':
				$d->values = [
					CashflowElement::NOT_REQUIRED => s("Sans justificatif requis"),
					CashflowElement::MISSING => s("Justificatif manquant"),
				];
				break;

			case 'proofReason' :
				$d->field = 'radio';
				$d->values = [
					CashflowElement::LOST => s("Perdu"),
					CashflowElement::NOT_RECEIVED => s("Pas reçu"),
					CashflowElement::OTHER => s("Autre"),
				];
				$d->attributes['columns'] = 3;
				$d->attributes['required'] = TRUE;
				$d->attributes['data-reason-other'] = CashflowElement::OTHER;
				$d->attributes['onchange'] = 'ProofMissing.changeReason(this)';
				break;

			case 'proofReasonText' :
				$d->group = fn(Cashflow $e) => ($e['proofReason'] === CashflowElement::OTHER) ? [] : ['class' => 'hide'];
				break;
		}

		return $d;

	}
}

?>
