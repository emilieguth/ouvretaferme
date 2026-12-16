<?php
namespace invoicing;

Class InvoicingUi {

	public function __construct() {
		\Asset::css('invoicing', 'invoicing.css');
	}

	public function getListTitle(string $direction, string $search): string {

		return \main\DesignUi::getPageHeader(
			self::getListName($direction),
			tools: \learning\HelpUi::getButton(\learning\HelpUi::url('fe-faq-reforme')),
			search: $search
		);

	}

	public static function getListName(string $direction): string {

		return match($direction) {
			Invoicing::IN => s("Factures d'achat"),
			Invoicing::OUT => s("Factures de vente"),
		};

	}

	/**
	 * @param int $nCashedWaitingConnection Les encaissements reçus que la file n'a pas encore déclarés, faute de connexion
	 * valide à la plateforme (`OutgoingEventLib::countCashedWaitingConnection()`)
	 * @param int $nCashedRetrying Ceux que la file renverra après un envoi qui n'a pas abouti (`OutgoingEventLib::countCashedRetrying()`)
	 */
	public function getListHeader(\structure\Structure $eStructure, ?array $address, ?array $synchronization, int $nCashedWaitingConnection = 0, int $nCashedRetrying = 0): string {

		return $this->getCashedWaitingConnection($eStructure, $nCashedWaitingConnection).$this->getCashedRetrying($nCashedRetrying).$this->getListRecord($eStructure, $address, $synchronization);

	}

	/**
	 * Un encaissement est une donnée que la structure doit déclarer : celui qui attend la reconnexion se dit sur la liste
	 * des ventes, sans attendre qu'elle le cherche.
	 */
	private function getCashedWaitingConnection(\structure\Structure $eStructure, int $number): string {

		if($number === 0) {
			return '';
		}

		$h = '<div class="util-block-warning">';
			$h .= '<p>'.p("{value} règlement reçu attend que sa déclaration d'encaissement parte à {pdp}, car la connexion a expiré.", "{value} règlements reçus attendent que leur déclaration d'encaissement parte à {pdp}, car la connexion a expiré.", $number, ['pdp' => PlatformUi::name()]).'</p>';
			$h .= '<p>'.p("Reconnectez-vous depuis <link>vos paramètres de facturation électronique</link> pour l'envoyer.", "Reconnectez-vous depuis <link>vos paramètres de facturation électronique</link> pour les envoyer.", $number, [
				'link' => '<a href="'.\structure\StructureUi::urlSettingsInvoicing($eStructure).'">',
			]).'</p>';
		$h .= '</div>';

		return $h;

	}

	private function getCashedRetrying(int $number): string {

		if($number === 0) {
			return '';
		}

		$h = '<div class="util-block-warning">';
			$h .= '<p>'.p("{value} règlement reçu attend que sa déclaration d'encaissement reparte à {pdp}, après un envoi qui n'a pas abouti.", "{value} règlements reçus attendent que leur déclaration d'encaissement reparte à {pdp}, après un envoi qui n'a pas abouti.", $number, ['pdp' => PlatformUi::name()]).'</p>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * La fiche en tête des listes, sur la forme de celle d'un compte bancaire (`\account\HeaderUi::getRecord()`) :
	 * l'adresse de facturation électronique à copier, le geste qui relance la mise à jour à côté, sa date en annotation
	 * sous lui. Sans le geste, la date reste une rangée de la fiche. Une rangée ne paraît qu'avec sa donnée, et sans
	 * aucune rien ne s'écrit.
	 *
	 * `$address` est l'adresse par défaut de la structure, aux clés de `PlatformLib::getDefaultAddress()`, et
	 * `$synchronization` celle de `PlatformLib::getSynchronization()`.
	 */
	private function getListRecord(\structure\Structure $eStructure, ?array $address, ?array $synchronization): string {

		$canSynchronize = ($synchronization !== NULL and $eStructure->canManageAccounting());

		$items = '';

		if($address !== NULL) {

			$id = 'invoicing-list-address';

			$value = '<span id="'.$id.'">'.encode($address['identifier']).'</span>';
			$value .= ' '.\util\TextUi::copy('#'.$id, s("Adresse copiée"), s("Copier"), 'btn btn-outline-primary');

			$items .= \main\DesignUi::getRecordItem(s("Adresse de facturation électronique"), $value);

		}

		if($synchronization !== NULL and $canSynchronize === FALSE) {

			$update = ($synchronization['at'] === NULL) ?
				s("Pas de mise à jour récente") :
				\util\DateUi::numeric($synchronization['at'], \util\DateUi::DATE_HOUR_MINUTE);

			$items .= \main\DesignUi::getRecordItem(s("Dernière mise à jour"), $update);

		}

		$side = '';

		if($canSynchronize) {

			$update = ($synchronization['at'] === NULL) ?
				s("Pas de mise à jour récente") :
				s("Mis à jour le {value}", \util\DateUi::numeric($synchronization['at'], \util\DateUi::DATE_HOUR_MINUTE));

			// Le `<br/>` met la date sous le libellé : component.css ne met à la ligne l'annotation que d'un disque éteint
			$side = '<div class="util-record-actions util-discs">';
				$side .= \main\DesignUi::getDiscLink(s("Actualiser").'<br/><span class="util-annotation">'.$update.'</span>', 'arrow-clockwise', ['data-ajax' => self::synchronizeUrl($eStructure), 'data-waiter' => s("Mise à jour en cours...")]);
			$side .= '</div>';

		}

		if($items === '') {
			return ($side === '') ? '' : '<div class="mb-2">'.$side.'</div>';
		}

		$record = \main\DesignUi::getRecord('<ul class="util-record-list">'.$items.'</ul>', fit: 'wide');

		// Sans geste, la fiche prend toute la largeur : la colonne de côté resterait vide
		if($side === '') {
			return '<div class="mb-2">'.$record.'</div>';
		}

		return \main\DesignUi::getLayoutAside($record, $side, 'md', attributes: ['class' => 'mb-2']);

	}

	/**
	 * Recherche de l'écran, en une seule boîte.
	 *
	 * Les critères sont des choix et non des saisies : l'omnibox ne sait pas prendre de texte libre
	 * (omnibox.js, la touche Entrée retient la première suggestion), et les valeurs proposées sont
	 * donc relevées sur les factures de l'écran.
	 *
	 * La famille des adresses ne paraît qu'à partir de deux : l'annuaire rend chaque adresse avec et
	 * sans son scheme, d'où le dédoublonnement en amont, et une structure mono-établissement n'a rien
	 * à distinguer. C'est le cas de presque tout le parc.
	 */
	public function getOmnibox(\Search $search, array $addressValues, array $criteria, int $count): string {

		// La page de la pagination ne voyage pas avec la recherche : un critère qui change ramène à la première.
		return \main\OmniboxUi::getFromSearch(
			self::getSearchQuery($search),
			self::getSearchFields(self::getSearchThirdPartyField($search), $addressValues, $criteria, self::getStateLabels($search->get('direction'))),
			LIME_REQUEST_PATH,
			placeholder: s("Tiers, numéro, année..."),
			count: p("{value} facture", "{value} factures", $count)
		);

	}

	/**
	 * La recherche telle que l'adresse la porte : le tiers y voyage par son id, que la page relit.
	 */
	public static function getSearchQuery(\Search $search): \Search {

		$thirdPartyField = self::getSearchThirdPartyField($search);

		return new \Search([
			'address' => $search->get('address'),
			$thirdPartyField => $search->get($thirdPartyField)->empty() ? NULL : $search->get($thirdPartyField)['id'],
			'number' => $search->get('number'),
			'date' => $search->get('date'),
			'state' => $search->get('state'),
		]);

	}

	private static function getSearchThirdPartyField(\Search $search): string {

		return match($search->get('direction')) {
			Invoicing::IN => 'seller',
			Invoicing::OUT => 'buyer',
		};

	}

	/**
	 * Un critère remplace celui de sa famille : deux tiers à la fois ne laisseraient aucune facture.
	 */
	public static function getSearchFields(string $thirdPartyField, array $addressValues, array $criteria, array $states): array {

		// L'état passe en tête, teint comme le rang qu'il retient : ce qui attend en orange, un refus ou un litige en rouge.
		return [
			[
				'name' => 'state',
				'group' => s("État"),
				'values' => $states,
				'tints' => array_map(fn(string $state) => ($state === Invoicing::STATE_AWAITING) ? 'badge-warning' : 'badge-danger', array_combine(array_keys($states), array_keys($states))),
				'chips' => TRUE,
			],
			['name' => 'date', 'group' => s("Année"), 'values' => $criteria['years'], 'chips' => TRUE],
			[
				'name' => 'address',
				'group' => s("Mon adresse"),
				'values' => count($addressValues) < 2 ? [] : array_combine($addressValues, $addressValues),
			],
			['name' => $thirdPartyField, 'group' => s("Tiers"), 'values' => $criteria['thirdParties']],
			['name' => 'number', 'group' => s("Numéro"), 'values' => $criteria['numbers']],
		];

	}

	/**
	 * Pas de roue, comme sur une facture de vente : chaque geste se pose dans les disques de la colonne de
	 * côté (`getActions()`), et le règlement se change depuis sa rangée de la fiche.
	 */
	public function getMainTitle(Invoicing $eInvoicing): string {

		$eStructure = \structure\Structure::getConnected();

		return \main\DesignUi::getPageHeader(
			self::getName($eInvoicing),
			logo: \Asset::image('main', 'facturation-electronique-logo.png', ['class' => 'util-logo util-logo-lg']),
			back: \structure\StructureUi::urlBase($eStructure).'/facturation-electronique/'.($eInvoicing->isSeller() ? 'ventes/' : 'achats/')
		);

	}

	/**
	 * La page d'une facture électronique qu'aucune facture de vente ne porte (une facture reçue, ou émise
	 * hors des ventes), sur la forme de celle d'une facture de vente (`\selling\InvoiceUi::view()`) : sa
	 * fiche, ses articles et ses notes, puis à côté ses gestes, son commentaire et son historique. Le
	 * suivi de la facture électronique se lit dans la rangée « Facture électronique » de la fiche. Sous
	 * 992 px, les deux colonnes se fondent en une seule, où chaque bloc prend son rang par `order`.
	 */
	public function view(Invoicing $eInvoicing, bool $withAccount): string {

		\Asset::css('invoicing', 'invoicing.css');

		$content = $this->getRecord($eInvoicing);

		$content .= '<div style="order: var(--util-layout-aside-rank-content)">';
			$content .= new LineUi()->getList($eInvoicing, $eInvoicing['cLine'], $withAccount);
		$content .= '</div>';

		$content .= $this->getReconciliation($eInvoicing);

		$content .= '<div style="order: var(--util-layout-aside-rank-next)">';
			$content .= $this->getNotes($eInvoicing);
			$content .= new EventUi()->getAbandonedWarning($eInvoicing);
		$content .= '</div>';

		$alerts = $this->getAccountingWarning($eInvoicing);

		$side = ($alerts !== '') ? '<div style="order: var(--util-layout-aside-rank-alert)">'.$alerts.'</div>' : '';
		$side .= $this->getActions($eInvoicing);

		if($eInvoicing['comment']) {
			$side .= '<div class="util-note text-center mt-3 mb-3" style="order: var(--util-layout-aside-rank-note)">';
				$side .= '<span class="util-note-pin">'.\Asset::icon('pin-angle-fill').'</span>';
				$side .= '<h4>'.s("Commentaire interne").'</h4>';
				$side .= \util\TextUi::multiline($eInvoicing['comment']);
			$side .= '</div>';
		}

		if($eInvoicing['cEvent']->notEmpty() or $eInvoicing['accountingHistory'] !== []) {
			$side .= '<div class="util-block bg-secondary-tint" style="order: var(--util-layout-aside-rank-history)">';
				$side .= '<h3>'.s("Historique").'</h3>';
				$side .= new EventUi()->getHistory($eInvoicing, $eInvoicing['cEvent'], $eInvoicing['accountingHistory']);
			$side .= '</div>';
		}

		return \main\DesignUi::getLayoutAside($content, $side, 'md');

	}

	/**
	 * Les opérations bancaires que la facture a rapprochées, puis le rapprochement manuel tant qu'elle en attend
	 * un, comme sur la fiche d'un justificatif (`\proof\ProofUi::getReadLinks()`). Une facture de vente portée
	 * par une vente se lit sur la page de la facture de vente, qui les pose aussi (`\selling\InvoiceUi::view()`).
	 * La page ne pose `cReconciliation` que pour une structure qui tient sa comptabilité, et `cCashflowCandidate`
	 * que lorsque le rapprochement s'y fait encore.
	 */
	public function getReconciliation(Invoicing $eInvoicing): string {

		$cReconciliation = $eInvoicing['cReconciliation'] ?? new \Collection();
		$cCashflowCandidate = $eInvoicing['cCashflowCandidate'] ?? NULL;

		if($cReconciliation->empty() and $cCashflowCandidate === NULL) {
			return '';
		}

		$eStructure = \structure\Structure::getConnected();

		$h = '<div id="invoicing-reconciliation" style="order: var(--util-layout-aside-rank-content)">';

			if($cReconciliation->notEmpty()) {
				$h .= '<h3>'.p("Opération bancaire rapprochée", "Opérations bancaires rapprochées", $cReconciliation->count()).'</h3>';
				$h .= $this->getReconciliationList($eStructure, $cReconciliation);
			}

			if($cCashflowCandidate !== NULL) {
				$h .= '<h3'.($cReconciliation->notEmpty() ? ' class="mt-2"' : '').'>'.s("Rapprochement manuel").'</h3>';
				$h .= $this->getAttachForm($eInvoicing, $cCashflowCandidate);
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les rapprochements se lisent sur la grille de la liste des opérations (`\bank\CashflowUi::getChoice()`), le
	 * repère de la banque en tête des repères, qui mène à l'opération, la roue de l'opération à la place du
	 * chevron : elle annule le rapprochement quand la règle de la banque le permet (`\bank\Reconciliation::acceptDelete()`).
	 */
	protected function getReconciliationList(\structure\Structure $eStructure, \Collection $cReconciliation): string {

		$cashflowUi = new \bank\CashflowUi();

		$rows = '';

		foreach($cReconciliation as $eReconciliation) {

			$eCashflow = $eReconciliation['cashflow'];

			// Une opération qui règle plusieurs pièces, ou une pièce en partie seulement, dit la part de la facture
			$note = (round(abs($eReconciliation['amount']), 2) !== round(abs($eCashflow['amount']), 2)) ?
				s("{amount} pour cette facture", ['amount' => \util\TextUi::money(abs($eReconciliation['amount']))]) :
				'';

			$rows .= $cashflowUi->getChoiceRow($eStructure, $eCashflow, $note, '', $cashflowUi->getReconciliationGear($eStructure, $eReconciliation), \bank\CashflowUi::getOperationLinkIcon($eCashflow));

		}

		// Sans marge basse : au téléphone, les blocs de la fiche se suivent en flex, où elle s'ajouterait à celle du titre suivant
		return $cashflowUi->getChoice($eStructure, 'invoicing-reconciliation-cashflow', $rows, class: 'mb-0');

	}

	/**
	 * Le rapprochement à la main, une opération à la fois, avec la recherche du justificatif
	 * (`\proof\ProofUi::getSearch()`, que `ProofAttach.find()` relie à la grille qui la suit). Chaque
	 * opération porte le geste qui la rapproche par un chemin qui existe sans la fiche
	 * (`\bank\ReconciliationLib::getCashflowsForInvoicing()`) : le rapprochement suggéré s'accepte d'un clic,
	 * les autres ouvrent le panneau de l'opération avec la facture cochée.
	 */
	public function getAttachForm(Invoicing $eInvoicing, \Collection $cCashflow): string {

		\Asset::js('proof', 'proof.js');
		\Asset::css('proof', 'proof.css');

		$proofUi = new \proof\ProofUi();

		$h = '<div id="invoicing-attach">';
			$h .= $proofUi->getSearch(s("Libellé, montant, date..."), \structure\StructureUi::urlConnected('/invoicing/invoicing:candidates').'&id='.$eInvoicing['id']);
			$h .= $this->getCashflowTable($eInvoicing, $cCashflow, FALSE);
			// `ProofAttach.find()` lit l'état dépliable de la liste, qu'une fiche de facture ne replie jamais
			$h .= $proofUi->getExpand('cashflow', FALSE, FALSE, FALSE);
		$h .= '</div>';

		return $h;

	}

	public function getCashflowTable(Invoicing $eInvoicing, \Collection $cCashflow, bool $searching): string {

		$eStructure = \structure\Structure::getConnected();
		$cashflowUi = new \bank\CashflowUi();

		if($cCashflow->empty()) {

			$text = $searching ?
				s("Aucune opération bancaire à rapprocher.") :
				s("Aucune opération bancaire ne correspond à cette facture dans les {months} mois qui l'entourent.", ['months' => \cash\CashSetting::PARTNER_DELAY_RECONCILIATION]);

			// L'état vide de `\bank\CashflowUi::getChoiceEmpty()`, sans marge basse comme la grille qu'il remplace
			return '<div id="invoicing-candidates-cashflow" class="util-empty mb-0">'.$text.'</div>';

		}

		$rows = '';

		foreach($cCashflow as $eCashflow) {

			$note = match($eCashflow['reconciliationGesture']) {
				'suggestion' => s("Rapprochement suggéré"),
				'accounted' => s("Opération déjà saisie en comptabilité"),
				'create' => '',
			};

			$rows .= $cashflowUi->getChoiceRow($eStructure, $eCashflow, $note, $this->getCashflowConfidence($eCashflow['eSuggestionRated']), $this->getAttachButton($eInvoicing, $eCashflow));

		}

		// Les colonnes de l'indice de la fiche d'un justificatif (`\proof\ProofUi::getCashflowTable()`), que proof.css place
		$side = '<div class="proof-cashflow-confidence text-center hide-sm-down">'.s("Confiance").'</div>';
		$side .= '<div class="proof-cashflow-reasons hide-sm-down">';
			foreach(\proof\ProofUi::SUGGESTION_REASONS as $reason) {
				$side .= '<div>'.\proof\ProofUi::getReasonHead($reason).'</div>';
			}
		$side .= '</div>';

		// Sans marge basse, comme la grille des rapprochements (`getReconciliationList()`)
		return $cashflowUi->getChoice($eStructure, 'invoicing-candidates-cashflow', $rows, $side, 'mb-0');

	}

	/**
	 * L'indice d'une opération et ses critères, comme sur la fiche d'un justificatif
	 * (`\proof\ProofUi::getCashflowConfidence()`), lus sur la notation des propositions de la précomptabilité
	 * (`\bank\ReconciliationLib::getCashflowsForInvoicing()`).
	 */
	protected function getCashflowConfidence(\preaccounting\Suggestion $eSuggestion): string {

		$reconciliateUi = new \preaccounting\ReconciliateUi();

		$h = '<div class="proof-cashflow-confidence text-center">'.$reconciliateUi->confidence($eSuggestion['confidence']).'</div>';

		$h .= '<div class="proof-cashflow-reasons hide-sm-down">';
			foreach(\proof\ProofUi::SUGGESTION_REASONS as $reason) {
				$h .= '<div>'.$reconciliateUi->reason($eSuggestion['reason'], $eSuggestion['amountGap'], $reason).'</div>';
			}
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le bouton est plein, comme celui du justificatif : il fait ce qu'il dit, ou ouvre le panneau qui le fait
	 * avec la facture déjà cochée. Un règlement que la plateforme a transmis se rapproche lui-même, avec
	 * son mode (`\bank\ReconciliationLib::getPendingPayment()`).
	 */
	protected function getAttachButton(Invoicing $eInvoicing, \bank\Cashflow $eCashflow): string {

		$label = '<span class="hide-sm-down"> '.s("Rapprocher").'</span>';

		// La proposition garde ses deux gestes et leurs icônes de la page des rapprochements (`\preaccounting\ReconciliateUi::getPreaccountingGestures()`)
		if($eCashflow['reconciliationGesture'] === 'suggestion') {

			$h = '<a data-ajax="'.\structure\StructureUi::urlConnected('/preaccounting/suggestion:doReconciliate').'" post-id="'.$eCashflow['eSuggestion']['id'].'" class="btn btn-primary btn-sm" data-confirm="'.s("Confirmez-vous ce rapprochement ?").'" data-waiter="'.s("Rapprochement en cours...").'">'.\Asset::icon('hand-thumbs-up').$label.'</a> ';
			$h .= '<a data-ajax="'.\structure\StructureUi::urlConnected('/preaccounting/suggestion:doIgnore').'" post-id="'.$eCashflow['eSuggestion']['id'].'" class="btn btn-outline-primary btn-sm" data-confirm="'.s("Confirmez-vous ignorer ce rapprochement ? Il ne vous sera plus jamais proposé.").'">'.\Asset::icon('hand-thumbs-down').'<span class="hide-sm-down"> '.s("Ignorer").'</span></a>';

			return $h;

		}

		$ePaymentPending = $eInvoicing->getPaymentPending();

		$url = match($eCashflow['reconciliationGesture']) {
			'create' => \structure\StructureUi::urlConnected('/bank/reconciliation:create').'&cashflow='.$eCashflow['id'].($ePaymentPending->notEmpty() ? '&payment='.$ePaymentPending['id'] : '&invoicing='.$eInvoicing['id']),
			'accounted' => \structure\StructureUi::urlConnected('/bank/reconciliation:accounted').'&cashflow='.$eCashflow['id'].'&invoicing='.$eInvoicing['id'],
		};

		// Le trombone du rapprochement manuel d'un justificatif (`\proof\ProofUi::getAttachButton()`)
		return '<a href="'.$url.'" class="btn btn-primary btn-sm">'.\Asset::icon('paperclip').$label.'</a>';

	}

	/**
	 * La fiche de la page : ses montants, l'autre partie, ses dates, son règlement et où en est la facture
	 * sur la plateforme agréée, ses écritures étant dans l'historique. L'autre partie se nomme par son rôle,
	 * fournisseur d'une facture reçue ou client d'une facture émise, la structure étant toujours l'autre.
	 */
	public function getRecord(Invoicing $eInvoicing): string {

		$eStructure = \structure\Structure::getConnected();
		$eInvoicing->setQuickAttribute('structure', $eStructure['id']);

		$h = '<ul class="util-record-list">';

			$h .= $this->getRecordAmounts($eInvoicing);

			$h .= \main\DesignUi::getRecordItem($eInvoicing->isSeller() ? s("Client") : s("Fournisseur"), $this->getRecordCounterpart($eStructure, $eInvoicing));

			// La réception se lit dans l'historique, par l'événement de la plateforme. Une facture reçue sans
			// lui, comme en B2G où elle arrive sans statut, la garde ici.
			if(
				$eInvoicing['direction'] === Invoicing::IN and
				$eInvoicing['cEvent']->contains(fn($eEvent) => $eEvent['statusCode'] === InvoicingSetting::STATUS_RECEIVED) === FALSE
			) {
				$h .= \main\DesignUi::getRecordItem(s("Date de réception"), \util\DateUi::numeric($eInvoicing['createdAt']));
			}

			$h .= \main\DesignUi::getRecordItem(s("Date de facture"), $eInvoicing['date'] ? \util\DateUi::numeric($eInvoicing['date'], \util\DateUi::DATE) : '<span class="util-empty">'.s("Aucune").'</span>');
			$h .= \main\DesignUi::getRecordItem(s("Échéance"), $eInvoicing['paymentDueDate'] ? \util\DateUi::numeric($eInvoicing['paymentDueDate'], \util\DateUi::DATE) : '<span class="util-empty">'.s("Aucune").'</span>');
			$h .= \main\DesignUi::getRecordItem(s("Règlement"), $this->getRecordPayment($eInvoicing));

			$remittance = $eInvoicing->getRemittanceInformation();

			if($remittance !== NULL) {
				$h .= \main\DesignUi::getRecordItem(s("Référence à rappeler"), encode($remittance));
			}

			// La plateforme ne transmet pas toujours de statut de cycle de vie : une facture reçue en B2G
			// arrive sans aucun, et la liste affiche alors un tiret (getList())
			if($eInvoicing['pdpStatus'] !== NULL) {
				$h .= $this->getStatusItem($eInvoicing, $this->getRecordStatus($eInvoicing));
			}

			if($eInvoicing->isSelfBilled()) {
				$h .= \main\DesignUi::getRecordItem(s("Note"), s("Cette facture est <b>auto-facturée</b>"));
			}

		$h .= '</ul>';

		return \main\DesignUi::getRecord($h, fit: 'wide');

	}

	/**
	 * L'autre partie, son tiers quand la plateforme l'a rattaché, le sablier tant qu'elle ne l'a pas encore
	 * rendu, un tiret sur une facture reçue que la plateforme a rejetée.
	 */
	protected function getRecordCounterpart(\structure\Structure $eStructure, Invoicing $eInvoicing): string {

		$eThirdPartyCounterpart = self::getThirdPartyCounterpart($eInvoicing);

		if($eThirdPartyCounterpart->notEmpty()) {
			return '<a href="'.\thirdParty\ThirdPartyUi::viewUrl($eStructure, $eThirdPartyCounterpart).'">'.encode(\thirdParty\ThirdPartyUi::getName($eThirdPartyCounterpart)).'</a>';
		}

		if(
			$eInvoicing->isSeller() or
			in_array($eInvoicing['pdpStatus'], InvoicingSetting::REJECTED_STATUSES) === FALSE
		) {
			return \Asset::icon('hourglass', ['class' => 'util-animate-turn']);
		}

		return '-';

	}

	/**
	 * Le règlement, ce qu'en dit la plateforme à défaut, le moyen annoncé par l'émetteur quand aucun règlement ne le
	 * nomme, puis en précision les comptes où régler, ou le mandat d'un prélèvement.
	 */
	protected function getRecordPayment(Invoicing $eInvoicing): string {

		// Une facture à zéro n'attend aucun règlement : ni mode à choisir, ni mandat, ni compte où régler, comme dans la liste
		if($eInvoicing->isNothingToPay()) {
			return \payment\PaymentTransactionUi::getPaymentStatusBadgeLabel(Invoicing::PAID, s("Rien à régler"));
		}

		$summary = self::getPaymentSummary($eInvoicing, optimize: TRUE);

		// Un règlement nomme déjà son mode dans le résumé : le mode annoncé ne se nomme qu'à défaut
		$means = ($eInvoicing['cPayment']->empty() and $eInvoicing['cMethodKnown']->notEmpty()) ?
			self::getPaymentMeansNames($eInvoicing['cMethodKnown']) :
			'';

		// L'enveloppe empile le règlement et ses précisions, que la fiche à branches poserait sur une ligne
		$h = '<div>';

		if($summary !== '') {
			$h .= $summary;
			if($means !== '') {
				$h .= '<div class="util-annotation">'.$means.'</div>';
			}
		} else if($means !== '') {
			$h .= $means;
		} else {
			$h .= '<span class="util-empty">'.s("Aucun").'</span>';
		}

		if($eInvoicing->getPaymentMeansMethod() === \payment\MethodLib::DIRECT_DEBIT) {

			$h .= self::getMandateAnnotation($eInvoicing);

		} else {

			foreach($eInvoicing->getPaymentAccounts() as $account) {
				$h .= '<div class="util-annotation">'.\Asset::icon('bank').' '.encode($account).'</div>';
			}

		}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le dernier statut en badge court suivi de qui l'a donné, une plateforme, le client ou le fournisseur
	 * (`EventUi::getStatusAuthor()`), sur une ligne que la rangée « Facture électronique » de la fiche d'une facture
	 * de vente (`\selling\InvoiceUi::getInvoicing()`) et celle de la page d'une facture électronique posent l'une
	 * comme l'autre. Sur une autofacture, aucun auteur n'est nommé, là où les étapes du suivi en nomment un.
	 * `$after` prolonge la précision, avant la fermeture de son span, séparé de l'auteur par une virgule quand il y
	 * en a un.
	 */
	public static function getPlatformStatus(Invoicing $eInvoicing, string $after = ''): string {

		// Le squelette posé à l'envoi n'a aucun statut tant que la plateforme n'a pas renvoyé la facture
		// (afterSend() du connecteur de la plateforme), qui l'a donc entre les mains
		if($eInvoicing['pdpStatus'] === NULL) {
			$h = '<span class="badge badge-info badge-dot">'.s("Envoyée sur la plateforme agréée").'</span>';
			$author = PlatformUi::name();
		} else {
			$class = new EventUi()->getStatusBadge($eInvoicing['pdpStatus']) ?: 'info';
			$h = '<span class="badge badge-'.$class.' badge-dot">'.new EventUi()->getShortStatusText($eInvoicing['pdpStatus']).'</span>';
			$author = new EventUi()->getStatusAuthor($eInvoicing['pdpStatus'], $eInvoicing);
		}

		// Un span et non une div : la précision reste sur la ligne du badge
		$h .= ' <span class="util-annotation">';
			$h .= \Asset::image('main', 'facturation-electronique-logo.png', ['class' => 'util-logo']).' ';
			if($author !== '') {
				$h .= s("Par {value}", $author);
				if($after !== '') {
					$h .= ', ';
				}
			}
			$h .= $after;
		$h .= '</span>';

		return $h;

	}

	/**
	 * La rangée « Facture électronique » d'une fiche, que la fiche d'une facture de vente
	 * (`\selling\InvoiceUi::getInvoicing()`) et celle de la page d'une facture électronique posent l'une
	 * comme l'autre : `$value` dit où en est la facture, et la rangée entière déplie sous elle les étapes
	 * de son suivi (`getStepsRows()`), fermées à l'ouverture.
	 */
	public function getStatusItem(Invoicing $eInvoicing, string $value): string {

		// Une enveloppe : la fiche à branches met en ligne les div posées à même la valeur, et les étapes passent dessous
		$h = '<div>';
			$h .= $value;
			$h .= '<div class="util-fold-content mt-1">'.$this->getStepsRows($eInvoicing).'</div>';
		$h .= '</div>';

		return \main\DesignUi::getRecordItem(s("Facture électronique"), $h, fold: TRUE);

	}

	/**
	 * Le dernier statut et qui l'a donné (`getPlatformStatus()`), puis le montant d'une approbation partielle,
	 * la date et le motif, que la rangée « Facture électronique » (`getStatusItem()`) pose au-dessus des
	 * étapes du suivi. La phrase entière de chaque statut se lit dans l'historique ; une facture qui n'a
	 * aucun événement la garde ici, en précision. Les gestes du cycle de vie sont des disques.
	 */
	protected function getRecordStatus(Invoicing $eInvoicing): string {

		$h = self::getPlatformStatus($eInvoicing);

		$eLastEvent = $eInvoicing['cEvent']->find(fn($e) => $e['statusCode'] === $eInvoicing['pdpStatus'], limit: 1, default: new Event());

		$annotations = [];

		$amount = new EventUi()->getShortStatusAmount($eInvoicing['pdpStatus'], $eInvoicing, $eLastEvent['details'] ?? []);

		if($amount !== '') {
			$annotations[] = $amount;
		}

		if($eInvoicing['pdpStatusAt']) {
			$annotations[] = s("le {value}", \util\DateUi::numeric($eInvoicing['pdpStatusAt'], \util\DateUi::DATE));
		}

		if($eLastEvent['reason'] ?? NULL) {
			$annotations[] = encode(new EventUi()->reasonText($eLastEvent['reason']));
		}

		if($annotations !== []) {
			$h .= '<div class="util-annotation">'.implode(' · ', $annotations).'</div>';
		}

		// Sans historique, la phrase entière du statut n'a pas d'autre place
		if($eInvoicing['cEvent']->empty()) {
			$h .= '<div class="util-annotation">'.new EventUi()->getStatusText($eInvoicing['pdpStatus'], $eInvoicing, [], summary: TRUE).'</div>';
		}

		return $h;

	}

	/**
	 * Les montants de la facture, que le tableau des panneaux (`getAmountRows()`) et la fiche de la page
	 * (`getRecordAmounts()`) rendent chacun à sa façon. Chaque « dont » de `details` est compris dans
	 * `base`, le HT, ou le total sans TVA, et les totaux s'enchaînent HT + TVA = TTC, puis TTC - déjà
	 * réglé = net à régler. `paid` est nul tant que rien n'est réglé.
	 *
	 * @return array{base: float, details: list<array{0: string, 1: float}>, vat: ?float, total: float, paid: ?float, remaining: ?array{0: string, 1: float}}
	 */
	public static function getAmounts(Invoicing $eInvoicing): array {

		$allowances = $eInvoicing->getAllowances();
		$charges = $eInvoicing->getCharges();

		$details = [];

		if($allowances !== [] or $charges !== []) {

			$details[] = [s("dont montant des articles"), $eInvoicing->getLinesAmount()];

			foreach($allowances as $allowance) {
				$details[] = [self::getReasonLabel($allowance, s("remise")), -(float)$allowance['amount']];
			}

			foreach($charges as $charge) {
				$details[] = [self::getReasonLabel($charge, s("frais")), (float)$charge['amount']];
			}

		}

		$paidAmount = $eInvoicing->getPaidAmount();

		if($paidAmount > 0) {

			$remainingAmount = $eInvoicing->getRemainingAmount();

			$paid = $paidAmount;
			$remaining = [$remainingAmount < 0 ? s("Montant trop réglé") : s("Montant net à régler"), abs($remainingAmount)];

		} else {
			$paid = NULL;
			$remaining = NULL;
		}

		return [
			'base' => $eInvoicing['hasVat'] ? (float)$eInvoicing['priceExcludingVat'] : (float)$eInvoicing['priceIncludingVat'],
			'details' => $details,
			'vat' => $eInvoicing['hasVat'] ? (float)$eInvoicing['vat'] : NULL,
			'total' => (float)$eInvoicing['priceIncludingVat'],
			'paid' => $paid,
			'remaining' => $remaining,
		];

	}

	/**
	 * Récapitulatif additif en tableau, pour les panneaux des statuts : chaque sous-ligne « dont » est
	 * comprise dans le total qui la précède (`getAmounts()`).
	 */
	public function getAmountRows(Invoicing $eInvoicing): string {

		$amounts = self::getAmounts($eInvoicing);

		$h = self::getAmountTotalRow($eInvoicing['hasVat'] ? s("Montant HT") : s("Montant total de la facture"), $amounts['base']);

		foreach($amounts['details'] as [$label, $amount]) {
			$h .= self::getAmountDetailRow($label, $amount);
		}

		if($amounts['vat'] !== NULL) {
			$h .= self::getAmountRow(s("TVA"), $amounts['vat']);
			$h .= self::getAmountTotalRow(s("Montant total TTC"), $amounts['total']);
		}

		if($amounts['paid'] !== NULL) {
			$h .= self::getAmountDetailRow(self::getPaidLabel($eInvoicing), $amounts['paid']);
			$h .= self::getAmountTotalRow(...$amounts['remaining']);
		}

		return $h;

	}

	/**
	 * Les mêmes montants en rangées de la fiche : le TTC en tête, le HT et ce qui le compose, puis la TVA,
	 * en précision. Une facture déjà réglée en tout ou partie ajoute la rangée du déjà réglé et celle du
	 * reste, qui prend le montant en grand, comme le net à payer d'une facture de vente à acomptes.
	 */
	public function getRecordAmounts(Invoicing $eInvoicing): string {

		$amounts = self::getAmounts($eInvoicing);

		$total = \util\TextUi::money($amounts['total']);

		// Une enveloppe : la fiche à branches met en ligne les div posées à même la valeur, et le détail du HT passe dessous
		$value = '<div>';

			$value .= ($amounts['paid'] === NULL) ? '<span class="util-record-lead">'.$total.'</span>' : $total;

			if($amounts['vat'] !== NULL) {
				$value .= ' <span class="util-annotation">'.s("{amount} HT, TVA {vat}", ['amount' => \util\TextUi::money($amounts['base']), 'vat' => \util\TextUi::money($amounts['vat'])]).'</span>';
			}

			// Les « dont » détaillent le HT, ou le total d'une facture sans TVA
			if($amounts['details'] !== []) {

				$details = array_map(fn(array $detail) => $detail[0].' '.\util\TextUi::money($detail[1]), $amounts['details']);

				$value .= '<div class="util-annotation">';
					$value .= implode(', ', $details);
				$value .= '</div>';

			}

		$value .= '</div>';

		$h = \main\DesignUi::getRecordItem(s("Montant"), $value);

		if($amounts['paid'] !== NULL) {

			$paid = \util\TextUi::money($amounts['paid']);

			$references = $eInvoicing['depositsReference'];

			if($references !== []) {
				$paid .= '<div class="util-annotation">'.p("Sur l'acompte {value}", "Sur les acomptes {value}", count($references), ['value' => encode(implode(', ', $references))]).'</div>';
			}

			[$label, $remaining] = $amounts['remaining'];

			$h .= \main\DesignUi::getRecordItem(s("Déjà réglé"), $paid);
			$h .= \main\DesignUi::getRecordItem($label, '<span class="util-record-lead">'.\util\TextUi::money($remaining).'</span>');

		}

		return $h;

	}

	private static function getAmountTotalRow(string $label, float $amount): string {

		$h = '<tr>';
			$h .= '<td class="invoice-summary-label">'.$label.'</td>';
			$h .= '<td class="invoice-summary-value invoice-summary-value-highlight">'.\util\TextUi::money($amount).'</td>';
		$h .= '</tr>';

		return $h;

	}

	private static function getAmountRow(string $label, float $amount): string {

		$h = '<tr>';
			$h .= '<td>'.$label.'</td>';
			$h .= '<td class="invoice-summary-value">'.\util\TextUi::money($amount).'</td>';
		$h .= '</tr>';

		return $h;

	}

	private static function getAmountDetailRow(string $label, float $amount): string {

		$h = '<tr class="color-muted">';
			$h .= '<td class="invoice-summary-detail">'.$label.'</td>';
			$h .= '<td class="invoice-summary-value">'.\util\TextUi::money($amount).'</td>';
		$h .= '</tr>';

		return $h;

	}

	private static function getReasonLabel(array $line, string $default): string {

		$reason = $line['reason'] ?? $default;

		// Le libellé arrive avec la casse de l'émetteur, qui l'écrit en tête de sa propre ligne :
		// abaissée pour se lire derrière « dont », sauf sur un sigle, qui perdrait son sens.
		if(mb_strtoupper($reason) !== $reason) {
			$reason = mb_strtolower(mb_substr($reason, 0, 1)).mb_substr($reason, 1);
		}

		return s("dont {value}", encode($reason));

	}

	private static function getPaidLabel(Invoicing $eInvoicing): string {

		$references = $eInvoicing['depositsReference'];

		if($references === []) {
			return s("dont montant déjà réglé");
		}

		return p(
			"dont montant déjà réglé sur l'acompte {value}",
			"dont montant déjà réglé sur les acomptes {value}",
			count($references),
			['value' => encode(implode(', ', $references))]
		);

	}

	public function getNotes(Invoicing $eInvoicing): string {

		if(empty($eInvoicing['notes'])) {
			return '';
		}

		$h = '<h3 class="mt-2">'.s("Notes de facture").'</h3>';

		$h .= '<div class="util-overflow stick-xs mb-2">';

			$h .= '<table class="table-unstyled tr-hover">';

				$h .= '<tbody>';

				foreach($eInvoicing['notes'] as $note) {
					if (preg_match('/^#([A-Z0-9]+)#\s*(.*)$/u', $note, $matches)) {

				    $code = $matches[1];
				    $message = ($matches[1] === 'BAR') ? TranslationUi::noteProcessing($matches[2]) : $matches[2];

						$h .= '<tr>';
							$h .= '<td>'.TranslationUi::notes($code).'</td>';
							$h .= '<td>'.encode($message).'</td>';
						$h .= '</tr>';

					}
				}
				$h .= '</tbody>';
			$h .= '</table>';
		$h .= '</div>';

		return $h;

	}

	public function getSummary(Invoicing $eInvoicing): string {

		$eStructure = \structure\Structure::getConnected();
		$eInvoicing->setQuickAttribute('structure', $eStructure['id']);

		$h = '<div class="sale-presentation util-block stick-xs">';

			$h .= '<dl class="util-presentation util-presentation-2">';

				$h .= '<dt>'.s("Émetteur").'</dt>';
				$h .= '<dd>';

					if($eInvoicing->isSeller()) {

						$h .= '<span class="badge badge-primary">'.s("Vous").'</span>';

					} else {

						$eThirdPartyCounterpart = self::getThirdPartyCounterpart($eInvoicing);

						if($eThirdPartyCounterpart->notEmpty()) {

							$h .= '<a href="'.\thirdParty\ThirdPartyUi::viewUrl($eStructure, $eThirdPartyCounterpart).'">';
								$h .= encode(\thirdParty\ThirdPartyUi::getName($eThirdPartyCounterpart));
							$h .= '</a>';

						} else if(in_array($eInvoicing['pdpStatus'], InvoicingSetting::REJECTED_STATUSES) === FALSE) {
							$h .= \Asset::icon('hourglass', ['class' => 'util-animate-turn']);
						} else {
							$h .= '-';
						}

					}

					if($eInvoicing->getPaymentMeansMethod() === \payment\MethodLib::DIRECT_DEBIT) {

						$mandate = $eInvoicing->getMandateReference();

						if($mandate !== NULL) {
							$h .= '<div><small class="color-muted">'.\Asset::icon('bank').' '.s("Mandat {value}", ['value' => encode($mandate)]).'</small></div>';
						}

					} else {

						foreach($eInvoicing->getPaymentAccounts() as $account) {
							$h .= '<div><small class="color-muted">'.\Asset::icon('bank').' '.encode($account).'</small></div>';
						}

					}

				$h .= '</dd>';

				$h .= '<dt>'.s("Destinataire").'</dt>';
				$h .= '<dd>';

					if($eInvoicing->isBuyer()) {

						$h .= '<span class="badge badge-primary">'.s("Vous").'</span>';

					} else {

						$eThirdPartyCounterpart = self::getThirdPartyCounterpart($eInvoicing);

						if($eThirdPartyCounterpart->notEmpty()) {

							$h .= '<a href="'.\thirdParty\ThirdPartyUi::viewUrl($eStructure, $eThirdPartyCounterpart).'">';
								$h .= encode(\thirdParty\ThirdPartyUi::getName($eThirdPartyCounterpart));
							$h .= '</a>';

						} else {
							$h .= \Asset::icon('hourglass', ['class' => 'util-animate-turn']);
						}

					}

				$h .= '</dd>';

				if($eInvoicing['direction'] === Invoicing::IN) {
					$h .= '<dt>'.s("Date de réception").'</dt>';
					$h .= '<dd>'.\util\DateUi::numeric($eInvoicing['createdAt']).'</dd>';
				}

				$h .= '<dt>'.InvoicingUi::p('date')->label.'</dt>';
				$h .= '<dd>'.($eInvoicing['date'] ? \util\DateUi::numeric($eInvoicing['date']) : '').'</dd>';

				$h .= '<dt>'.InvoicingUi::p('paymentDueDate')->label.'</dt>';
				$h .= '<dd>'.($eInvoicing['paymentDueDate'] ? \util\DateUi::numeric($eInvoicing['paymentDueDate']) : '').'</dd>';

				$h .= '<dt>'.s("Mode de règlement").'</dt>';
				$h .= '<dd>';
					$h .= \payment\PaymentTransactionUi::getPaymentBox($eInvoicing, optimize: TRUE);
				$h .= '</dd>';

				$remittance = $eInvoicing->getRemittanceInformation();

				if($remittance !== NULL) {
					$h .= '<dt>'.s("Référence à rappeler").'</dt>';
					$h .= '<dd>'.encode($remittance).'</dd>';
				}

				// La plateforme ne transmet pas toujours de statut de cycle de vie : une facture reçue en B2G
				// arrive sans aucun, et la liste affiche alors un tiret (getList())
				if($eInvoicing['pdpStatus'] !== NULL) {

					$h .= '<dt>'.s("Dernier statut").'</dt>';
					$h .= '<dd>';
						$eLastEvent = $eInvoicing['cEvent']->find(fn($e) => $e['statusCode'] === $eInvoicing['pdpStatus'], limit: 1, default: new Event());
						$h .= new \invoicing\EventUi()->getStatusText($eInvoicing['pdpStatus'], $eInvoicing, $eLastEvent['details'] ?? [], summary: TRUE);
						if($eLastEvent['reason'] ?? NULL) {
							$h .= ' <span class="color-muted">('.encode(new \invoicing\EventUi()->reasonText($eLastEvent['reason'])).')</span>';
						}
					$h .= '</dd>';

				}

				if($eInvoicing->isSelfBilled()) {
					$h .= '<dt>'.s("Note").'</dt>';
					$h .= '<dd>'.s("Cette facture est <b>auto-facturée</b>").'</dd>';
				}

			$h .= '</dl>';

		$h .= '</div>';

		$h .= $this->getAccountingWarning($eInvoicing);

		$h .= '<table class="table-unstyled tr-bordered invoice-summary">';
			$h .= '<tbody>';
				$h .= $this->getAmountRows($eInvoicing);
			$h .= '</tbody>';
		$h .= '</table>';

		if($eInvoicing['comment']) {
			$h .= '<div class="util-note">';
				$h .= '<span class="util-note-pin">'.\Asset::icon('pin-angle-fill').'</span>';
				$h .= '<h4>'.s("Commentaire interne").'</h4>';
				$h .= \util\TextUi::multiline($eInvoicing['comment']);
			$h .= '</div>';
		}

		return $h;
	}

	/**
	 * Le suivi de la facture électronique en fil, déplié sous la rangée « Facture électronique » de la
	 * fiche (`getStatusItem()`) : la date de sa mise à jour, puis la date de chaque étape devant elle,
	 * sans l'année, ou « à venir », sa pastille et, à sa suite, qui l'a faite et sa précision, avec le motif
	 * d'un refus, d'un litige ou d'un rejet et l'action que son émetteur attend. L'étape
	 * encaissée que la plateforme ne dit pas payée prend la pastille d'alerte.
	 */
	public function getStepsRows(Invoicing $eInvoicing): string {

		$h = '<div class="util-annotation">'.s("Mis à jour le {value}", \util\DateUi::numeric($eInvoicing['synchronizedAt'], \util\DateUi::DATE_HOUR_MINUTE)).'</div>';

		$h .= '<div class="util-comment mt-1">';

			foreach($eInvoicing['statusSteps'] as $step) {

				[$event, $who, $more] = new EventUi()->getStatusDetails($step['status'], $eInvoicing, $step['details'], summary: TRUE);

				// Chaque étape porte sa pastille, au contour neutre tant qu'elle n'est pas atteinte
				$badge = match($step['class']) {
					'' => 'badge-outline badge-neutral',
					'warning' => 'badge-warning',
					'done' => 'badge-'.(new EventUi()->getStatusBadge($step['status']) ?: 'info'),
				};

				$h .= '<div class="util-annotation">'.($step['date'] === NULL ? s("à venir") : \util\DateUi::numeric($step['date'], \util\DateUi::DAY_MONTH)).'</div>';
				$h .= '<div class="invoicing-steps-step">';
					$h .= '<div class="badges"><span class="badge '.$badge.' badge-dot">'.$event.'</span></div>';
					$precision = [$who.$more];

					if($step['reason'] !== NULL) {

						$precision[] = encode(new EventUi()->reasonText($step['reason']));

						$requestedActionCode = Event::getRequestedActionCode($step['details']);

						if($requestedActionCode !== NULL) {
							$precision[] = new EventUi()->requestedActionText($requestedActionCode);
						}

					}

					$precision = array_filter($precision, fn($value) => $value !== '');

					if($precision !== []) {
						$h .= '<div class="util-annotation">'.implode(' · ', $precision).'</div>';
					}
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les tuiles de la liste, une par état de `InvoicingLib::getStates()` : le nombre de factures, puis leur montant,
	 * le reste à régler sur les factures à régler, le montant TTC que la colonne de la liste affiche sur les autres
	 * (`InvoicingLib::getFigures()`). Une tuile mène à la liste filtrée sur son état, ou, choisie, à la liste
	 * entière ; une tuile à zéro ne s'écrit pas, sauf choisie, et sans aucune tuile rien ne s'écrit.
	 *
	 * La tuile des achats à régler compte ce que la structure paie elle-même, puis nomme dessous les prélèvements,
	 * à venir et échus : sans facture à payer, elle dit « Aucune facture » au-dessus d'eux.
	 *
	 * @param array<string, array{number: int, due: float, debitUpcoming: array{number: int, due: float}, debitOverdue: array{number: int, due: float}}> $figures
	 */
	public function getFigures(\structure\Structure $eStructure, string $direction, array $figures, ?string $state): string {

		$base = match($direction) {
			Invoicing::IN => \structure\StructureUi::urlInvoicingBuy($eStructure),
			Invoicing::OUT => \structure\StructureUi::urlInvoicingSell($eStructure),
		};

		$tiles = [];

		foreach($figures as $figureState => ['number' => $number, 'due' => $due, 'debitUpcoming' => $debitUpcoming, 'debitOverdue' => $debitOverdue]) {

			$selected = ($figureState === $state);

			if($number === 0 and $debitUpcoming['number'] === 0 and $debitOverdue['number'] === 0 and $selected === FALSE) {
				continue;
			}

			$more = '';

			if($debitUpcoming['number'] > 0) {
				$more .= '<div class="util-annotation">'.p("et {value} prélèvement à venir, {amount}", "et {value} prélèvements à venir, {amount}", $debitUpcoming['number'], ['amount' => \util\TextUi::money($debitUpcoming['due'], precision: 0)]).'</div>';
			}

			if($debitOverdue['number'] > 0) {
				$more .= '<div class="util-annotation">'.p("et {value} prélèvement échu, {amount}", "et {value} prélèvements échus, {amount}", $debitOverdue['number'], ['amount' => \util\TextUi::money($debitOverdue['due'], precision: 0)]).'</div>';
			}

			$tiles[] = \main\DesignUi::getFigure(
				($number === 0) ? s("Aucune facture") : p("{value} facture", "{value} factures", $number),
				self::getStateLabels($direction)[$figureState],
				url: $selected ? $base : $base.'?state='.$figureState,
				tone: $selected ? 'selected' : '',
				annotation: ($number > 0) ? \util\TextUi::money($due, precision: 0) : '',
				labelTop: TRUE,
				more: $more
			);

		}

		if($tiles === []) {
			return '';
		}

		return \main\DesignUi::getFigures($tiles, 'mb-2', layout: 'overflow');

	}

	/**
	 * Le libellé de chaque état de `InvoicingLib::getStates()`, celui de sa tuile et de son choix dans la recherche.
	 *
	 * @return array<string, string>
	 */
	public static function getStateLabels(string $direction): array {

		return match($direction) {
			Invoicing::IN => [
				Invoicing::STATE_AWAITING => s("À régler"),
				Invoicing::STATE_DISPUTE => s("En litige ou suspendues"),
			],
			Invoicing::OUT => [
				Invoicing::STATE_AWAITING => s("Attente de règlement"),
				Invoicing::STATE_REFUSED => s("Refusées ou rejetées"),
			],
		};

	}

	/**
	 * Les factures en rangs groupés par date, en bloc au téléphone, sur la forme de la liste des factures de vente
	 * (`\selling\InvoiceUi::getList()`). Chaque rang ouvre sa facture ; le PDF se télécharge depuis le rang, et les
	 * autres gestes se font sur la facture. Une facture émise refusée, rejetée ou en erreur teinte son rang, pour se
	 * voir dans une longue liste ; une facture reçue refusée ne le teinte pas, le refus venant de la structure.
	 *
	 * Les achats suivent leur réception, les ventes la date de la facture (cf. InvoicingLib::getAll()). Sur les
	 * achats, la date qui les groupe est donc celle de la réception, pas celle que le fournisseur a mise sur sa
	 * facture, qui peut la précéder de plusieurs jours et se lit sur la facture.
	 *
	 * Une facture émise dont la PA n'a encore rendu que le squelette (`isSending`, cf.
	 * InvoicingLib::fillSending()) n'a ni date ni tiers : elle prend le nom que l'envoi a donné à
	 * l'acheteur (BT-44, \selling\Customer::getLegalName(), cf. UblBuilderLib). Elle passe en tête,
	 * avec les envois refusés avant d'être datés, sous un seul intertitre : groupée sous la date de sa
	 * facture de vente, elle rouvrirait plus bas un groupe que le tri place après elle.
	 */
	public function getList(\structure\Structure $eStructure, string $direction, \Collection $cInvoicing, ?int $nInvoicing = NULL, ?int $page = NULL): string {

		$groups = [];

		foreach($cInvoicing as $eInvoicing) {

			$date = match($direction) {
				Invoicing::IN => substr($eInvoicing['createdAt'], 0, 10),
				Invoicing::OUT => $eInvoicing['date'],
			};

			if($groups === [] or $groups[array_key_last($groups)][0] !== $date) {
				$groups[] = [$date, []];
			}

			$groups[array_key_last($groups)][1][] = $eInvoicing;

		}

		$h = '<table class="tr-even util-table-stack util-list-cards util-list-cards-surface util-list-cards-spaced util-list-cards-value-regular">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Numéro").'</th>';
					$h .= '<th>'.match($direction) {
						Invoicing::IN => s("Fournisseur"),
						Invoicing::OUT => s("Client"),
					}.'</th>';
					$h .= '<th class="text-end util-unit">'.s("Montant TTC").'</th>';
					$h .= '<th>'.s("Règlement").'</th>';
					$h .= '<th class="hide-xl-down">'.s("Échéance").'</th>';
					$h .= '<th class="text-end">'.s("Télécharger").'</th>';
					$h .= '<th class="td-min-content"></th>';
				$h .= '</tr>';
			$h .= '</thead>';

			foreach($groups as [$date, $invoicings]) {

				$h .= '<tbody class="tbody-group-head">';
					$h .= '<tr class="tr-title">';
						$h .= '<td colspan="7">';
							$h .= match($date) {
								\Clock::date() => s("Aujourd'hui"),
								NULL => s("Sans date"),
								default => \util\DateUi::textual($date),
							};
						$h .= '</td>';
					$h .= '</tr>';
				$h .= '</tbody>';

				$h .= '<tbody class="tbody-group-sub">';
					foreach($invoicings as $eInvoicing) {
						$h .= $this->getListRow($eStructure, $eInvoicing, $date === \Clock::date());
					}
				$h .= '</tbody>';

			}

		$h .= '</table>';

		if($nInvoicing !== NULL and $page !== NULL) {
			$h .= \util\TextUi::pagination($page, $nInvoicing / InvoicingSetting::INVOICES_PER_PAGE);
		}

		return $h;

	}

	/**
	 * Un rang qui ouvre la facture par le lien de son montant (`util-table-row-open`) : le numéro, le tiers, le montant,
	 * l'état (`getListState()`), l'échéance, le PDF et le chevron, comme sur la liste des factures de vente. Le badge
	 * d'état porte son propre lien, qui passe au-dessus de celui du rang. Le numéro et le chevron ne sont pas des
	 * liens : ils mèneraient à la même facture que le montant, par un second et un troisième arrêt de Tab.
	 */
	protected function getListRow(\structure\Structure $eStructure, Invoicing $eInvoicing, bool $isToday): string {

		$classes = [];

		if($eInvoicing->canRead()) {
			$classes[] = 'util-table-row-open';
		}

		if(
			$eInvoicing['direction'] === Invoicing::OUT and
			($eInvoicing->isRefusedOrRejected() or $eInvoicing->isError())
		) {
			$classes[] = 'util-deck-accent-danger util-table-row-state';
		}

		$number = self::getNumber($eInvoicing);

		$h = '<tr class="'.implode(' ', $classes).'">';

			$h .= '<td class="td-min-content hide-sm-down">';
				$name = $number;
				if($eInvoicing['profile'] === Invoicing::DEPOSIT) {
					$name .= '<div class="invoicing-deposit">'.self::getDepositTranslation().'</div>';
				}
				if($eInvoicing->canRead() === FALSE) {
					$h .= '<span class="btn btn-sm disabled">'.$name.'</span>';
				} else {
					// btn-readonly laisse la pastille sous le lien qui couvre le rang, qui reçoit son clic.
					$h .= '<span class="btn btn-sm btn-readonly '.($isToday ? 'btn-number' : 'btn-outline-number').'">'.$name.'</span>';
				}
			$h .= '</td>';

			$annotation = [$number];

			if($eInvoicing['profile'] === Invoicing::DEPOSIT) {
				$annotation[] = self::getDepositTranslation();
			}

			$h .= '<td class="util-list-subject">';
				$h .= '<div class="util-text-ellipsis">'.encode($this->getListThirdPartyName($eInvoicing)).'</div>';
				// Second rendu du numéro, dont la colonne part au téléphone : il passe sous le tiers.
				$h .= '<div class="util-annotation hide-md-up">'.implode(' · ', $annotation).'</div>';
			$h .= '</td>';

			// Le montant est le seul lien qui ouvre le rang : il en prend l'anneau (component.css).
			$h .= '<td class="text-end util-unit util-table-stack-action util-table-stack-action-text util-table-stack-action-open">';
				$h .= $this->getListOpen($eInvoicing, $this->getListAmount($eInvoicing));
			$h .= '</td>';

			$h .= '<td class="td-min-content invoicing-list-state">';
				$h .= $this->getListState($eInvoicing);
				$h .= $this->getListPaymentMeans($eInvoicing);
			$h .= '</td>';

			$h .= '<td class="td-min-content hide-xl-down">';
				if($eInvoicing['paymentDueDate'] !== NULL) {
					$h .= \util\DateUi::numeric($eInvoicing['paymentDueDate'], \util\DateUi::DATE);
				}
			$h .= '</td>';

			$h .= '<td class="text-end td-min-content hide-sm-down">';
				$h .= $this->getListDownload($eStructure, $eInvoicing);
			$h .= '</td>';

			$h .= \main\DesignUi::getListSwipe($this->getListSwipe($eStructure, $eInvoicing));

			// Le chevron clôt le rang à toutes les largeurs, comme sur la liste des factures de vente ; la carte du
			// téléphone le remonte à côté du montant (component.css).
			$h .= '<td class="td-min-content util-table-stack-action">';
				if($eInvoicing->canRead()) {
					$h .= \Asset::icon('chevron-right');
				}
			$h .= '</td>';

		$h .= '</tr>';

		return $h;

	}

	/**
	 * Le plateau que le glissé découvre sous la carte, au téléphone : le commentaire de la facture, au même lien et
	 * à la même condition que son disque sur la fiche (`getGestures()`), demandé le 2026-12-04.
	 */
	protected function getListSwipe(\structure\Structure $eStructure, Invoicing $eInvoicing): string {

		if($eInvoicing->canUpdate() === FALSE) {
			return '';
		}

		return \main\DesignUi::getListSwipeAction('chat-left-text', s("Commenter"), 'secondary', 'href="'.\structure\StructureUi::urlConnected('/invoicing/invoicing:updateComment', $eStructure).'&id='.$eInvoicing['id'].'"');

	}

	/**
	 * Le tiers, ou le nom que l'envoi a donné à l'acheteur tant que la PA n'a pas rendu la facture. Vide sur un envoi
	 * qui a échoué sans que la PA ait rendu la facture.
	 */
	protected function getListThirdPartyName(Invoicing $eInvoicing): string {

		$eThirdPartyCounterpart = self::getThirdPartyCounterpart($eInvoicing);

		if($eThirdPartyCounterpart->notEmpty()) {
			return $eThirdPartyCounterpart['name'] ?? '';
		}

		if($eInvoicing['isSending'] and $eInvoicing['invoice']->notEmpty()) {
			return $eInvoicing['invoice']['customer']->getLegalName();
		}

		return '';

	}

	/** Le net à payer TTC, ou HT quand la facture ne porte que lui. */
	protected function getListAmount(Invoicing $eInvoicing): string {

		if($eInvoicing['priceIncludingVat'] !== NULL) {
			return '<b class="font-xl">'.\util\TextUi::money($eInvoicing['netPriceIncludingVat']).'</b>';
		}

		if($eInvoicing['priceExcludingVat'] !== NULL) {
			return '<b class="font-xl">'.\util\TextUi::money($eInvoicing['netPriceIncludingVat']).'</b> <small class="color-muted">'.s("HT").'</small>';
		}

		return '-';

	}

	/** Le lien du rang vers la facture, posé sur le montant, que `util-table-row-open` étend au rang entier. */
	protected function getListOpen(Invoicing $eInvoicing, string $label): string {

		if($eInvoicing->canRead() === FALSE) {
			return $label;
		}

		return '<a href="'.self::url($eInvoicing).'">'.$label.'</a>';

	}

	/**
	 * Une seule pastille d'état, comme la colonne Règlement de la liste des factures de vente : « Payé le » sur une
	 * facture soldée, et sinon où en est la facture sur la plateforme, qui dit aussi un règlement partiel ou déclaré
	 * par l'autre partie (« Règlement reçu »). Soldée, la facture n'a plus de décision à prendre sur la plateforme
	 * (`isPaid()`), et son statut redirait le règlement. Le moyen de règlement se lit sur la facture.
	 */
	protected function getListState(Invoicing $eInvoicing): string {

		if(in_array($eInvoicing['paymentStatus'], [Invoicing::PAID, Invoicing::OVERPAID], TRUE)) {
			return \payment\PaymentTransactionUi::getPaymentStatusBadge($eInvoicing, withOverpaid: TRUE);
		}

		// Soldée par ce que la plateforme a enregistré, sans règlement rapproché dans Ouvretaferme
		if($eInvoicing->isPaid()) {
			$overpaid = ($eInvoicing['pdpPaymentStatus'] === Invoicing::OVERPAID) ? $eInvoicing->getPdpOverpaid() : NULL;
			return \payment\PaymentTransactionUi::getPaymentStatusBadgeByStatus($eInvoicing['pdpPaymentStatus'], $eInvoicing['pdpPaidAt'], $eInvoicing['direction'] === Invoicing::IN, $overpaid);
		}

		return $this->getListStatus($eInvoicing);

	}

	/**
	 * Sous l'état, comment la facture se règle (`InvoicingLib::fillPaymentMeans()`), avec le mandat d'un prélèvement
	 * quand l'émetteur le donne. Une facture prélevée n'attend rien de la structure, et la liste le dit sans l'ouvrir.
	 * Sous « Rien à régler », aucun moyen ne s'écrit.
	 */
	protected function getListPaymentMeans(Invoicing $eInvoicing): string {

		if($eInvoicing['cMethodKnown']->empty() or $eInvoicing->isNothingToPay()) {
			return '';
		}

		$h = '<div class="util-annotation">'.self::getPaymentMeansNames($eInvoicing['cMethodKnown']).'</div>';
		$h .= self::getMandateAnnotation($eInvoicing);

		return $h;

	}

	private static function getPaymentMeansNames(\Collection $cMethod): string {

		return implode(', ', $cMethod->makeArray(fn(\payment\Method $eMethod) => \payment\MethodUi::getName($eMethod)));

	}

	/** Le mandat d'un prélèvement (BT-89), quand l'émetteur le donne. */
	private static function getMandateAnnotation(Invoicing $eInvoicing): string {

		if($eInvoicing->getPaymentMeansMethod() !== \payment\MethodLib::DIRECT_DEBIT) {
			return '';
		}

		$mandate = $eInvoicing->getMandateReference();

		if($mandate === NULL) {
			return '';
		}

		return '<div class="util-annotation">'.\Asset::icon('bank').' '.s("Mandat {value}", ['value' => encode($mandate)]).'</div>';

	}

	/**
	 * Le PDF de la facture : celui de la facture de vente quand la facture électronique en vient, que la colonne
	 * Télécharger de sa liste propose aussi (`\selling\InvoiceUi::getListDownload()`), sinon celui que la facture
	 * électronique porte. La route de la facture de vente demande le droit de la lire (`\selling\Invoice::canRead()`),
	 * que tout lecteur de cette liste a (canObserveAccounting()).
	 */
	protected function getListDownload(\structure\Structure $eStructure, Invoicing $eInvoicing): string {

		$button = \Asset::icon('file-pdf').'  '.s("PDF");

		if($eInvoicing['invoice']->notEmpty()) {

			if($eInvoicing['invoice']->acceptDownload()) {
				return '<a href="'.\selling\InvoiceUi::downloadUrl($eInvoicing['invoice']).'" data-ajax-download data-waiter class="btn btn-sm btn-outline-muted">'.$button.'</a>';
			}

			return '';

		}

		if($eInvoicing->canUpdate() and $eInvoicing->acceptDownloadPdf()) {
			return '<a href="'.\structure\StructureUi::urlConnected('/invoicing/invoicing:downloadPdf', $eStructure).'&id='.$eInvoicing['id'].'" data-ajax-download data-waiter class="btn btn-sm btn-outline-muted">'.$button.'</a>';
		}

		return '';

	}

	/** Où en est la facture sur la plateforme : l'envoi, la synchronisation, ou le statut qu'elle porte, sans sa date. */
	protected function getListStatus(Invoicing $eInvoicing): string {

		if($eInvoicing['isSendStalled']) {
			return '<span class="color-muted">'.s("Envoi non confirmé par la plateforme").'</span>';
		}

		if($eInvoicing['isSendWaiting']) {
			return '<div class="invoicing-button"><span class="badge badge-info invoicing-status">'.\Asset::icon('hourglass', ['class' => 'util-animate-turn']).' '.self::p('status')->values[Invoicing::WAITING].'</span></div>';
		}

		if($eInvoicing->isUnread()) {
			return '<span class="color-muted">'.($eInvoicing->acceptSynchronize() ? s("Synchronisation en cours") : self::p('status')->values[Invoicing::ERROR]).'</span>';
		}

		// Une facture à zéro n'attend aucun règlement : la liste le dit, comme « Payé le » sur une facture réglée
		if($eInvoicing->isNothingToPay()) {
			return \payment\PaymentTransactionUi::getPaymentStatusBadgeLabel(Invoicing::PAID, s("Rien à régler"));
		}

		if($eInvoicing['pdpStatus']) {
			return $this->getStatusUpdate($eInvoicing, FALSE, short: TRUE, withDate: FALSE);
		}

		return '-';

	}

	/**
	 * Ce qu'Ouvretaferme sait du règlement, à défaut ce qu'en dit la plateforme.
	 *
	 * Un règlement ne se saisit que sur une facture émise (cf. acceptUpdatePayment()) : sur une
	 * facture reçue la ligne Règlement de la fiche restait vide, qu'elle soit arrivée déjà réglée ou que la plateforme
	 * ait rapporté son encaissement.
	 */
	public static function getPaymentSummary(Invoicing $eInvoicing, bool $optimize = FALSE): string {

		$payment = \payment\PaymentTransactionUi::getPaymentBox($eInvoicing, optimize: $optimize);

		if($payment !== '') {
			return $payment;
		}

		if(in_array($eInvoicing['pdpPaymentStatus'], [Invoicing::PAID, Invoicing::OVERPAID]) === FALSE) {
			return '';
		}

		$overpaid = ($eInvoicing['pdpPaymentStatus'] === Invoicing::OVERPAID) ? $eInvoicing->getPdpOverpaid() : NULL;

		return \payment\PaymentTransactionUi::getPaymentStatusBadgeByStatus($eInvoicing['pdpPaymentStatus'], $eInvoicing['pdpPaidAt'], $eInvoicing['direction'] === Invoicing::IN, $overpaid);

	}

	public function getWho($eInvoicing, string $statusWho): string {

		// C'est notre plateforme
		if(
			($eInvoicing['direction'] === Invoicing::OUT and $statusWho === EventUi::PLATEFORME_E) or
			($eInvoicing['direction'] === Invoicing::IN and $statusWho === EventUi::PLATEFORME_R)
		) {
			return PlatformUi::name();

		} else { // C'est la plateforme d'en face

			return match($statusWho) {
				EventUi::PLATEFORME_E => s("Plateforme émettrice"),
				EventUi::PLATEFORME_R => s("Plateforme de réception"),
				EventUi::SELLER => s("Vendeur"),
				EventUi::BUYER => s("Acheteur"),
			};
		}
	}

	public function getStatusUpdate(Invoicing $eInvoicing, bool $readonly, bool $short = FALSE, bool $withDate = TRUE) {

		$eStructure = \structure\Structure::getConnected();

		$class = new EventUi()->getStatusBadge($eInvoicing['pdpStatus']);
		$eEvent = $eInvoicing['cEvent']->find(fn($e) => $e['statusCode'] === $eInvoicing['pdpStatus'], limit: 1, default: new Event());

		$details = $eEvent['details'] ?? [];
		$event = new EventUi()->getStatusText($eInvoicing['pdpStatus'], $eInvoicing, $details, summary: TRUE, short: $short);

		$badge = 'badge badge-'.($class ?: 'info').' invoicing-status';

		$h = '<div class="invoicing-button">';

			if(
				$readonly === FALSE and (
					$eInvoicing->acceptSupport() or
					$eInvoicing->acceptApprove() or
					$eInvoicing->acceptSendPayment()
				)
			) {
				$h .= '<a href="'.\structure\StructureUi::urlConnected('/invoicing/invoicing:updateStatus', $eStructure).'&id='.$eInvoicing['id'].'" class="btn btn-badge btn-sm '.$badge.'">';
					$h .= '<span>'.$event.'</span>'.\Asset::icon('chevron-right');
				$h .= '</a>';
			} else {
				$h .= '<span class="'.$badge.' badge-dot">'.$event.'</span>';
			}

			// Le badge court ne porte que le libellé : le montant d'une approbation partielle passe sur la
			// ligne de la date.
			$annotations = [];

			if($short) {
				$annotations[] = new EventUi()->getShortStatusAmount($eInvoicing['pdpStatus'], $eInvoicing, $details);
			}

			if($withDate and $eInvoicing['pdpStatusAt']) {
				$annotations[] = \util\DateUi::numeric($eInvoicing['pdpStatusAt'], \util\DateUi::DATE);
			}

			$annotations = array_filter($annotations);

			if($annotations) {
				$h .= '<span class="invoicing-status-annotation util-annotation">'.implode(' · ', $annotations).'</span>';
			}

		$h .= '</div>';

		return $h;

	}

	public function getDeadReconciliationText(Invoicing $eInvoicing): string {

		$number = ($eInvoicing['number'] === NULL) ? s("Cette facture") : $eInvoicing['number'];

		return match($eInvoicing['pdpStatus']) {
			InvoicingSetting::STATUS_REFUSED => s("{value} a été refusée sur la plateforme agréée et entre en comptabilité avec ce règlement.", $number),
			InvoicingSetting::STATUS_CANCELED => s("{value} a été annulée sur la plateforme agréée et entre en comptabilité avec ce règlement.", $number),
			InvoicingSetting::STATUS_REJECTED_BY_PLATFORM, InvoicingSetting::STATUS_API_REJECTED => s("{value} a été rejetée par la plateforme agréée et entre en comptabilité avec ce règlement.", $number),
			InvoicingSetting::STATUS_INADMISSIBLE => s("{value} a été déclarée irrecevable sur la plateforme agréée et entre en comptabilité avec ce règlement.", $number),
			InvoicingSetting::STATUS_API_INVALID => s("{value} a été jugée non conforme par la plateforme agréée et entre en comptabilité avec ce règlement.", $number),
		};

	}

	/**
	 * Les gestes de la page, en disques dans la colonne de côté comme ceux d'une facture de vente : le cycle
	 * de vie d'abord, ce que la facture attend, puis le PDF, l'UBL et le commentaire. Le règlement se change
	 * depuis sa rangée de la fiche (`getRecordPayment()`), où sa zone porte le même garde.
	 */
	public function getActions(Invoicing $eInvoicing): string {

		$gestures = $this->getGestures(\structure\Structure::getConnected(), $eInvoicing);

		$actions = '';

		foreach(array_merge($gestures['status'], $gestures['document']) as $gesture) {
			$actions .= \main\DesignUi::getDiscLink($gesture['label'], $gesture['icon'], $gesture['attributes']);
		}

		if($actions === '') {
			return '';
		}

		return '<div class="util-record-actions util-discs">'.$actions.'</div>';

	}

	/**
	 * Les gestes d'une facture électronique, que les disques de sa page (`getActions()`) et ceux de la page de la
	 * facture de vente qui la porte (`\selling\InvoiceUi::getActions()`) rendent, rangés par sorte : `document`
	 * (PDF, UBL et commentaire, sous les clés `pdf`, `ubl` et `comment`) et `status` (le cycle de vie). Le
	 * règlement se change depuis sa zone, en liste comme sur la fiche. Rien pour qui ne peut pas modifier la
	 * facture.
	 *
	 * @return array{document: array<string, array{label: string, icon: string, attributes: array<string, string>}>, status: list<array{label: string, icon: string, attributes: array<string, string>}>}
	 */
	public function getGestures(\structure\Structure $eStructure, Invoicing $eInvoicing): array {

		$gestures = [
			'document' => [],
			'status' => [],
		];

		if($eInvoicing->canUpdate() === FALSE) {
			return $gestures;
		}

		if($eInvoicing->acceptDownloadPdf()) {
			$gestures['document']['pdf'] = [
				'label' => s("Télécharger le PDF"),
				'icon' => 'file-pdf',
				'attributes' => ['href' => \structure\StructureUi::urlConnected('/invoicing/invoicing:downloadPdf', $eStructure).'&id='.$eInvoicing['id'], 'data-ajax-download' => '', 'data-waiter' => ''],
			];
		}

		if($eInvoicing->acceptDownloadUbl()) {
			$gestures['document']['ubl'] = [
				'label' => s("Télécharger l'UBL"),
				'icon' => 'filetype-xml',
				'attributes' => ['href' => \structure\StructureUi::urlConnected('/invoicing/invoicing:downloadUbl', $eStructure).'&id='.$eInvoicing['id'], 'data-ajax-download' => '', 'data-waiter' => ''],
			];
		}

		$gestures['document']['comment'] = [
			'label' => ($eInvoicing['comment'] === NULL) ? s("Ajouter un commentaire") : s("Modifier le commentaire"),
			'icon' => 'chat-left-text',
			'attributes' => ['href' => \structure\StructureUi::urlConnected('/invoicing/invoicing:updateComment', $eStructure).'&id='.$eInvoicing['id']],
		];

		$status = fn(string $page, string $status) => ['href' => \structure\StructureUi::urlConnected('/invoicing/invoicing:'.$page, $eStructure).'&id='.$eInvoicing['id'].'&status='.urlencode($status)];

		if($eInvoicing->acceptSendPayment()) {
			$gestures['status'][] = ['label' => s("Facture réglée"), 'icon' => 'send-check', 'attributes' => $status('updateStatus', InvoicingSetting::STATUS_APPROVED_PARTIALLY)];
		}

		if($eInvoicing->acceptPartialApprove()) {
			$gestures['status'][] = ['label' => s("Approuver partiellement"), 'icon' => 'check2-circle', 'attributes' => $status('changeStatus', InvoicingSetting::STATUS_APPROVED_PARTIALLY)];
		}

		if($eInvoicing->acceptSuspend()) {
			$gestures['status'][] = ['label' => s("Suspendre"), 'icon' => 'pause-circle', 'attributes' => $status('changeStatus', InvoicingSetting::STATUS_SUSPENDED)];
		}

		if($eInvoicing->acceptDispute()) {
			$gestures['status'][] = ['label' => s("Indiquer un litige"), 'icon' => 'exclamation-triangle', 'attributes' => $status('changeStatus', InvoicingSetting::STATUS_DISPUTE)];
		}

		if($eInvoicing->acceptRefuse()) {
			$gestures['status'][] = ['label' => s("Refuser"), 'icon' => 'x-lg', 'attributes' => $status('changeStatus', InvoicingSetting::STATUS_REFUSED)];
		}

		if($eInvoicing->acceptComplete()) {
			$gestures['status'][] = ['label' => s("Compléter"), 'icon' => 'plus-circle', 'attributes' => $status('changeStatus', InvoicingSetting::STATUS_COMPLETED)];
		}

		return $gestures;

	}

	public function updateStatus(\structure\Structure $eStructure, Invoicing $eInvoicing): \Panel {

		$h = $this->getSummary($eInvoicing);

		$parameters = [
			[
				'shown' => $eInvoicing->acceptSupport(),
				'action' => 'doSupport',
				'confirm' => s("Confirmez-vous prendre en charge cette facture ?"),
				'text' => s("Je prends en charge la facture"),
			],
			[
				'shown' => $eInvoicing->acceptApprove(),
				'action' => 'doApprove',
				'confirm' => s("Confirmez-vous approuver cette facture ?"),
				'text' => s("J'approuve la facture"),
			],
			[
				'shown' => $eInvoicing->acceptSendPayment(),
				'action' => 'doPaymentSend',
				'confirm' => s("Confirmez-vous avoir procédé au règlement de cette facture ?"),
				'text' => s("J'ai effectué le règlement"),
			],
		];

		// Le même geste à la même place garde sa forme, quelles que soient les voies offertes à côté :
		// le règlement transmis est le dernier geste de l'acheteur, prendre en charge et approuver peuvent être sautés
		$button = function(array $params) use ($eStructure, $eInvoicing) {

			$class = match($params['action']) {
				'doPaymentSend' => 'btn-primary',
				'doSupport', 'doApprove' => 'btn-outline-primary',
			};

			$h = '';

			if($params['action'] === 'doPaymentSend' and ($eStructure->conf(\structure\Feature::class)['hasPdp'] or $eStructure->conf(\structure\Feature::class)['hasAccounting'])) { // check s'il y a des écritures bancaires
				$h .= \main\DesignUi::getCallout('info', s("Rapprochée d'une opération bancaire, la facture est déclarée « réglée » d'elle-même, avec le montant rapproché."));
			}

			$h .= '<a data-ajax="'.\structure\StructureUi::urlConnected('/invoicing/invoicing:'.$params['action'], $eStructure).'" post-id="'.$eInvoicing['id'].'" class="btn '.$class.' btn-xl" '.($params['confirm'] ? attr('data-confirm', $params['confirm']) : '').'>';
				$h .= $params['text'];
			$h .= '</a>';

			return $h;

		};

		foreach($parameters as $params) {
			if($params['shown']) {
				$h .= $button($params);
				$h .= ' ';
			}
		}

		return new \Panel(
			id: 'invoicing-invoice-status-update',
			title: s("Mettre à jour le statut d'une facture"),
			body: $h
		);

	}

	public function updateComment(Invoicing $eInvoicing): \Panel {

		$form = new \util\FormUi();

		$h = '';

		$h .= $form->openAjax(\structure\StructureUi::urlConnected('/invoicing/invoicing:doUpdateComment'));

			$h .= $form->hidden('id', $eInvoicing['id']);
			$h .= $form->dynamicGroup($eInvoicing, 'comment');

			$h .= $form->group(
				content: $form->submit(s("Enregistrer"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-invoicing-update',
			title: $eInvoicing['comment'] === NULL ?
				s("Ajouter un commentaire interne") :
				s("Modifier le commentaire"),
			body: $h
		);

	}

	public function updatePayment(Invoicing $eInvoicing, \Collection $cInvoiceDeposit): \Panel {

		$h = '';

		/*if($eInvoicing->acceptPaymentLink() and $eInvoicing['cLink']->count() > 0) {
			$h .= new \payment\LinkUi()->showExistingPaymentLinksBlock($eInvoicing['cLink']);
		}*/

		$h .= new \payment\PaymentTransactionUi()->getPaymentForm($eInvoicing, $cInvoiceDeposit);

		return new \Panel(
			id: 'panel-invoicing-update',
			title: $eInvoicing['cPayment']->empty() ?
				s("Choisir le règlement") :
				s("Changer le règlement"),
			body: $h
		);

	}

	public static function link(Invoicing $eInvoicing, bool $newTab = FALSE, bool $icon = FALSE): string {

		$eStructure = \structure\Structure::getConnected();
		return '<a '.($newTab ? 'target="_blank"' : '').' href="'.self::url($eInvoicing).'" class="btn btn-sm btn-outline-number">'.
			($icon ? \Asset::image('main', 'facturation-electronique-logo.png', ['style' => 'height: 1rem; margin-right: 0.5rem;']) : '').
			self::getName($eInvoicing).
		'</a>';

	}

	public static function urlContentPdf(Invoicing $eInvoicing): string {
		return \structure\StructureUi::urlConnected('/invoicing/invoicing:contentPdf').'&id='.$eInvoicing['id'];
	}

	public static function url(Invoicing $eInvoicing): string {

		$eStructure = \structure\Structure::getConnected();
		return \structure\StructureUi::urlBase($eStructure).'/facturation-electronique/facture/'.$eInvoicing['id'];

	}

	public static function getNumber(Invoicing $e): string {

		$e->expects(['number']);

		if($e['number'] !== NULL) {
			return encode($e['number']);
		}

		return s("Sans numéro");

	}

	public static function getDepositTranslation() {

		return s("Acompte");

	}

	public static function getThirdPartyCounterpart(Invoicing $e): \thirdParty\ThirdParty {
		return $e->isSeller() ? $e['buyer'] : $e['seller'];
	}

	public function getAccountingWarning(Invoicing $eInvoicing): string {

		$eStructure = \structure\Structure::getConnected();

		if($eStructure->conf(\structure\Feature::class)['hasFinancialYears'] === FALSE or $eInvoicing['pdpStatus'] !== InvoicingSetting::STATUS_APPROVED_PARTIALLY) {
			return '';
		}

		$content = s("Cette facture étant <b>approuvée partiellement</b>, elle ne pourra pas être importée automatiquement en comptabilité. Vous devez créer vous-même les écritures comptables correspondantes.");

		$url = \structure\StructureUi::urlConnected('/journal/operation:create').'&document='.urlencode($eInvoicing['number'] ?? '');

		$eThirdPartyCounterpart = self::getThirdPartyCounterpart($eInvoicing);
		if($eThirdPartyCounterpart->notEmpty()) {
			$url .= '&thirdParty='.$eThirdPartyCounterpart['id'];
		}

		$content .= '<div class="mt-1"><a href="'.$url.'" class="btn btn-outline-primary btn-sm">'.s("Créer les écritures").'</a></div>';

		$h = \main\DesignUi::getCallout('info', $content);

		return $h;

	}

	public function getExportHeader(array $vatRates): array {

		$header = [
			'direction',
			'invoice_number',
			'invoice_type',
			'third_party_name',
			'third_party_legal_name',
			'third_party_siren',
			'third_party_vat',
			'third_party_electronic_address',
			'date',
			'due_date',
			'payment_method',
			'payment_status',
			'pdp_status',
		];

		if($vatRates) {

			$header[] = 'amount_excluding_vat';

			foreach($vatRates as $vatRate) {
				$header[] = 'vat_'.$vatRate;
			}

			$header[] = 'amount_including_vat';

		} else {
			$header[] = 'amount';
		}

		$header[] = 'url';

		return $header;

	}

	public static function getName(Invoicing $e): string {

		$e->expects(['number', 'profile']);

		$number = self::getNumber($e);

		return match($e['profile']) {
			Invoicing::FINAL => $e->isSeller() ? s("Facture de vente {value}", $number) : s("Facture d'achat {value}", $number),
			Invoicing::DEPOSIT => $e->isSeller() ? s("Acompte de vente {value}", $number) : s("Acompte d'achat {value}", $number),
		};

	}

	public static function getShortName(Invoicing $e): string {

		$e->expects(['number', 'profile']);

		$number = self::getNumber($e);

		return match($e['profile']) {
			Invoicing::FINAL => $number,
			Invoicing::DEPOSIT => s("Acompte {value}", $number),
		};

	}

	public static function synchronizeUrl(\structure\Structure $eStructure): string {

		return \structure\StructureUi::urlConnected('/invoicing/invoicing:doSynchronize', $eStructure);

	}

	/**
	 * La carte de la proposition, sans sa rangée `util-cards`, pour une page qui en porte d'autres. L'appelant ne la
	 * rend que si `InvoicingLib::isPromoted()`.
	 */
	public static function getPromoCard(\structure\Structure $eStructure): string {

		$button = '<a href="'.\structure\StructureUi::urlInvoicingOnboarding($eStructure).'" class="btn btn-sm btn-outline-primary">'.s("Démarrer").'</a>';

		return \main\DesignUi::getActionCard(NULL, s("Facture électronique gratuite"), s("Envoyez et recevez vos factures électroniques depuis {siteName}."), $button, image: \Asset::image('main', 'facturation-electronique-logo.png'));

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Invoicing::model()->describer($property, [
			'status' => s("Statut"),
			'pdpStatus' => s("État"),
			'date' => s("Date de facture"),
			'paymentDueDate' => s("Date d'échéance"),
			'synchronizedAt' => s("Synchronisée avec la PA le"),
			'periodStartDate' => s("Début de période"),
			'periodEndDate' => s("Fin de période"),
			'seller' => s("Tiers"),
			'buyer' => s("Tiers"),
			'comment' => s("Commentaire"),
		]);

		switch($property) {

			case 'status' :
				$d->values = [
					Invoicing::WAITING => s("En cours d'envoi"),
					Invoicing::SYNCHRONIZED => s("Synchronisée"),
					Invoicing::ERROR => s("Erreur de synchronisation"),
				];
				break;

			case 'seller' :
				$d->autocompleteBody = function(\util\FormUi $form, Invoicing $e) {
					return [
						'direction' => Invoicing::IN,
						'withCreate' => FALSE,
					] + ($e->exists() ? ['siren' => ElectronicAddressLib::extractSiren($e['sellerElectronicAddress'])] : []);
				};
				new \thirdParty\ThirdPartyUi()->query($d, GET('structure', 'structure\Structure'));
				//$d->after = \util\FormUi::info(s("Le SIREN de l'adresse électronique et du nouveau tiers doivent correspondre"));
				break;

			case 'buyer' :
				$d->autocompleteBody = function(\util\FormUi $form, Invoicing $e) {
					return [
						'direction' => Invoicing::OUT,
						'withCreate' => FALSE,
					] + ($e->exists() ? ['siren' => ElectronicAddressLib::extractSiren($e['buyerElectronicAddress'])] : []);
				};
				new \thirdParty\ThirdPartyUi()->query($d, GET('structure', 'structure\Structure'));
				//$d->after = \util\FormUi::info(s("Le SIREN de l'adresse électronique et du nouveau tiers doivent correspondre"));
				break;

		}

		return $d;

	}

}
