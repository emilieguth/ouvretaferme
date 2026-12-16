<?php
namespace cash;

/**
 * La file « À traiter » d'un cahier relié, face à face : à gauche ce que le partenaire de paiement a vu,
 * à droite ce que Ouvretaferme a en face. Un côté vide se dit par une phrase atténuée qui nomme ce qui
 * manque, et chaque ligne porte le geste qui la fait sortir de la file.
 *
 * Quatre sortes de lignes, reconnues à leur élément (`TodoLib::getByRegister()`) : une transaction en
 * attente (`Transaction`), une vente sans transaction (`\payment\Payment`, suggestion de vente), le
 * règlement d'une vente de caisse que plusieurs transactions peuvent payer ensemble (`\payment\Payment`
 * hors suggestion) et un virement du partenaire vu au relevé bancaire sans versement en face (`\bank\Cashflow`).
 */
class TodoUi {

	public function __construct() {

		\Asset::css('cash', 'cash.css');

	}

	/**
	 * Ce que la file attend, compté par geste (`TodoLib::countByGesture()`) et nommé du verbe du bouton de chaque ligne :
	 * « 3 opérations à rapprocher, 1 opération à rattacher ». Le bouton du mois le dit ainsi, les gestes absents se
	 * taisent ; la tête du cahier pose une tuile par geste (`getTileLabel()`).
	 */
	public static function getGestures(array $counts): string {

		$labels = [];

		foreach($counts as $gesture => $count) {

			if($count === 0) {
				continue;
			}

			$labels[] = match($gesture) {
				TodoLib::RECONCILE => p("{value} opération à rapprocher", "{value} opérations à rapprocher", $count),
				TodoLib::ATTACH => p("{value} opération à rattacher", "{value} opérations à rattacher", $count),
				TodoLib::ENTER => p("{value} opération à saisir", "{value} opérations à saisir", $count),
				TodoLib::CHECK => p("{value} opération à vérifier", "{value} opérations à vérifier", $count),
				TodoLib::WAIT => p("{value} versement en attente", "{value} versements en attente", $count),
			};

		}

		return implode(', ', $labels);

	}

	/**
	 * Le libellé de la tuile d'un geste de la file, au-dessus du nombre d'opérations qui l'attendent.
	 */
	public static function getTileLabel(string $gesture): string {

		return match($gesture) {
			TodoLib::RECONCILE => s("À rapprocher"),
			TodoLib::ATTACH => s("À rattacher"),
			TodoLib::ENTER => s("À saisir"),
			TodoLib::CHECK => s("À vérifier"),
			TodoLib::WAIT => s("En attente"),
		};

	}

	public function get(Register $eRegister, \Collection $cElement, int $nTodo, int $nPage, int $page, \Collection $cSaleIgnored = new \Collection(), ?string $until = NULL): string {

		// Un cahier désactivé n'accepte plus rien : la file s'y lit comme pour qui n'a pas le droit d'écrire
		$readonly = ($eRegister->assertTodo() === FALSE);

		$reprise = ($readonly === FALSE and $eRegister['reprise'] !== NULL) ? $this->getReprise($eRegister, $eRegister['reprise']) : '';
		$ignored = $this->getIgnored($eRegister, $cSaleIgnored, $readonly);

		// Une file vidée après un import n'a rien à montrer : la carte de synchronisation dit déjà la date du
		// dernier import. Une file jamais importée garde son appel à actualiser.
		$hidden = (
			$nTodo === 0 and
			$eRegister['eImportLast']->notEmpty() and
			$eRegister['eImportLast']['processedAt'] !== NULL
		);

		if($hidden) {
			return ($reprise.$ignored === '') ? '' : '<div id="cash-todo">'.$reprise.$ignored.'</div>';
		}

		$h = '<div id="cash-todo">';

			$h .= $reprise;
			$h .= $this->getBankRefresh($eRegister, $readonly);
			$h .= $this->getProposed($eRegister, $readonly);

			if($nTodo === 0) {
				$h .= $this->getImportMissing($eRegister, $readonly);
			} else {

				$h .= $this->getFace($eRegister, $cElement, $readonly, $until);
				// La file vit dans un panneau : changer de page ne rend que la file (`list`) et pose la page dans
				// l'adresse du panneau, qu'un geste sur une ligne recharge
				$h .= \util\TextUi::pagination($page, $nPage, \util\HttpUi::setArgument(LIME_REQUEST, 'list', 'todo'), 'Ajax.Query', 'todo');

			}

			$h .= $ignored;

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le message de la reprise au propre (planche 1, scène c2), au-dessus de la file qu'il juge. Le texte est celui
	 * validé le 24/09/2026 ; il dit quoi faire sans lien vers le geste, qui vit dans la roue du cahier.
	 */
	private function getReprise(Register $eRegister, array $reprise): string {

		$values = [
			'partner' => TransactionUi::getPartnerName($eRegister->getPartner()),
			'date' => \util\DateUi::numeric($reprise['date']),
			'balance' => \util\TextUi::money($reprise['balance']),
		];

		$content = '';

		if($reprise['bank'] and $reprise['sales']) {
			$content .= s("Nous avons détecté que votre compte {partner} ne concorde ni avec votre relevé bancaire ni avec vos ventes.", $values);
		} else if($reprise['bank']) {
			$content .= s("Nous avons détecté que votre compte {partner} ne concorde pas avec votre relevé bancaire.", $values);
		} else {
			$content .= s("Nous avons détecté que votre compte {partner} ne concorde pas avec vos ventes.", $values);
		}

		$content .= ' '.s("Pour assainir la situation, désactivez ce cahier de caisse et recréez-en un à partir du {date} avec un solde de {balance}. Vous pourrez ainsi repartir de vos ventes à compter de cette date.", $values);

		$h = \main\DesignUi::getCallout('warning', $content);

		return $h;

	}

	/**
	 * Le geste de masse au-dessus de la file. La file n'a pas de titre à elle : le panneau qui l'ouvre la titre déjà.
	 */
	private function getProposed(Register $eRegister, bool $readonly): string {

		if(
			$readonly or
			$eRegister['transactionsProposed'] < CashSetting::RECONCILIATE_PROPOSED_MIN
		) {
			return '';
		}

		$confirm = s("Vous allez rapprocher {value} transactions de la vente qui leur est proposée. Continuer ?", $eRegister['transactionsProposed']);

		$h = '<div class="text-end mb-1">';
			$h .= '<a data-ajax="'.\structure\StructureUi::urlConnected('/cash/transaction:doReconciliateProposed').'" data-ajax-origin="panel" post-id="'.$eRegister['id'].'" class="btn btn-outline-primary" data-confirm="'.$confirm.'" data-waiter="'.s("Rapprochement en cours...").'">'.s("Confirmer les {value} propositions", $eRegister['transactionsProposed']).'</a>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Un versement récent attend le mouvement que la banque rapporte (`TodoLib::getPayoutBank()`) : un bloc au-dessus de
	 * la file le dit et offre le geste qui va le chercher, actualiser la banque, en renouveler la connexion ou en importer
	 * le relevé. Un seul bloc et non un par ligne, puisque ce geste porte sur un compte entier et sert tous les versements
	 * à la fois. Avec plusieurs comptes, chaque bouton nomme le sien, et les boutons passent sous le texte.
	 */
	private function getBankRefresh(Register $eRegister, bool $readonly): string {

		['action' => $action, 'cBankAccount' => $cBankAccount] = $eRegister['payoutBank'];

		if($readonly or $action === NULL) {
			return '';
		}

		$eStructure = \structure\Structure::getConnected();
		$payouts = $eRegister['todoPayoutsRecent'];

		$several = ($cBankAccount->count() > 1);

		$buttons = '';
		$syncs = '';

		foreach($cBankAccount as $eBankAccount) {

			$name = $several ? encode(new \bank\BankAccountUi()->getName($eBankAccount)) : NULL;
			$class = 'btn'.($several ? ' btn-outline-primary btn-wrap' : '');

			$buttons .= match($action) {
				TodoLib::BANK_REFRESH => '<a data-ajax="'.\bank\AggregatorUi::url($eStructure, \bank\AggregatorUi::REFRESH).'" data-ajax-origin="panel" post-id="'.$eBankAccount['id'].'" class="'.$class.'" data-waiter="'.s("Actualisation en cours...").'">'.($several ? s("Actualiser {value}", $name) : s("Actualiser la banque")).'</a>',
				TodoLib::BANK_RECONNECT => '<a data-ajax="'.\bank\AggregatorUi::url($eStructure, \bank\AggregatorUi::RECONNECT).'" post-id="'.$eBankAccount['id'].'" class="'.$class.'">'.($several ? s("Reconnecter {value}", $name) : s("Reconnecter")).'</a>',
				TodoLib::BANK_IMPORT => '<a href="'.new \bank\ImportUi()->getDepositUrl($eStructure, $eBankAccount, 'operations').'" class="'.$class.'">'.($several ? s("Importer un relevé de {value}", $name) : s("Importer un relevé")).'</a>',
			};

			if($action === TodoLib::BANK_REFRESH) {
				$syncs .= ' '.$this->getBankSync($eBankAccount['eImportSync'], $several ? '<b>'.$name.'</b>' : NULL);
			}

		}

		$partner = TransactionUi::getPartnerName($eRegister->getPartner());

		$help = match($action) {
			TodoLib::BANK_REFRESH => p("Actualisez votre banque pour voir s'il est arrivé.", "Actualisez votre banque pour voir s'ils sont arrivés.", $payouts).$syncs,
			TodoLib::BANK_RECONNECT => p("Reconnectez votre compte bancaire pour voir s'il est arrivé.", "Reconnectez votre compte bancaire pour voir s'ils sont arrivés.", $payouts),
			TodoLib::BANK_IMPORT => p("Importez le dernier relevé bancaire pour voir s'il est arrivé.", "Importez le dernier relevé bancaire pour voir s'ils sont arrivés.", $payouts),
		};

		$h = '<div class="util-block-info mb-1">';
			$h .= \Asset::icon('hourglass-split', ['class' => 'util-block-icon']);
			$h .= '<div class="util-block-info-text">';
				$h .= '<div class="util-block-info-title">'.p("{value} versement est parti de {partner} mais n'est pas encore arrivé en banque.", "{value} versements sont partis de {partner} mais ne sont pas encore arrivés en banque.", $payouts, ['partner' => $partner]).'</div>';
				$h .= '<div class="util-block-info-help">'.p("Il sera rapproché automatiquement dès son arrivée en banque.", "Ils seront rapprochés automatiquement dès leur arrivée en banque.", $payouts).' '.$help.'</div>';
				// Plusieurs boutons nommés passent sous le texte, et leur libellé va à la ligne : à côté du texte, un nom de compte long le réduirait à un mot par ligne, et au téléphone il sortirait du bouton. `btn-wrap` retire la teinte du bloc (`.btn:not([class*="btn-"])`), d'où le contour, qui ne fait pas deux pleins côte à côte
				if($several) {
					$h .= '<div class="flex-buttons mt-1">'.$buttons.'</div>';
				}
			$h .= '</div>';
			if($several === FALSE) {
				$h .= '<div class="util-block-info-actions">'.$buttons.'</div>';
			}
		$h .= '</div>';

		return $h;

	}

	/**
	 * La dernière synchronisation de la banque, ou du compte nommé quand il y en a plusieurs, aux formes de date de
	 * l'écran des imports bancaires (`\bank\ImportUi::getUpToDate()`).
	 */
	private function getBankSync(\bank\Import $eImportSync, ?string $name): string {

		if($eImportSync->empty()) {
			return ($name === NULL) ? s("Aucune synchronisation de votre banque n'a encore eu lieu.") : s("Aucune synchronisation de {account} n'a encore eu lieu.", ['account' => $name]);
		}

		$at = $eImportSync['processedAt'] ?? $eImportSync['createdAt'];

		$values = [
			'account' => $name,
			'date' => \util\DateUi::numeric($at, \util\DateUi::DATE),
			'time' => \util\DateUi::numeric($at, \util\DateUi::TIME_HOUR_MINUTE),
		];

		if(substr($at, 0, 10) === \Clock::date()) {
			return ($name === NULL) ? s("La dernière synchronisation de votre banque date d'aujourd'hui à {time}.", $values) : s("La dernière synchronisation de {account} date d'aujourd'hui à {time}.", $values);
		}

		return ($name === NULL) ? s("La dernière synchronisation de votre banque date du {date} à {time}.", $values) : s("La dernière synchronisation de {account} date du {date} à {time}.", $values);

	}

	private function getImportMissing(Register $eRegister, bool $readonly): string {

		$buttons = '';

		if($readonly === FALSE and $eRegister->canUpdate() and $eRegister->acceptPartnerImport()) {
			$buttons .= $this->getRefresh($eRegister, s("Actualiser"), 'btn-primary');
		}

		return \main\DesignUi::getBlockEmpty(
			s("Aucune transaction {partner} importée", ['partner' => TransactionUi::getPartnerName($eRegister->getPartner())]),
			buttons: $buttons
		);

	}

	/**
	 * `$until` met en évidence les lignes datées jusqu'à ce jour, celles qu'ouvre le lien de la carte de clôture
	 * refusée. La file est triée par date : elles sont toujours en tête de sa première page.
	 */
	private function getFace(Register $eRegister, \Collection $cElement, bool $readonly, ?string $until): string {

		$partner = $eRegister->getPartner();

		$h = '<div class="util-table util-table-even cash-todo-face'.($readonly ? ' cash-todo-face-readonly' : '').'">';

			$h .= '<div class="util-table-head">';
				$h .= '<div>'.s("Date").'</div>';
				$h .= '<div>'.TransactionUi::getPartnerIcon($partner).' '.s("Transaction {partner}", ['partner' => TransactionUi::getPartnerName($partner)]).'</div>';
				$h .= '<div class="cash-todo-face-sale">'.self::getFaceLabel($cElement).'</div>';
				// Seule une transaction face à une vente d'un autre montant porte un écart : sans elle, la colonne
				// n'existe pas, sa piste reste vide et ne prend aucune largeur
				if($cElement->find(fn($eElement) => self::getGap($eElement) !== NULL)->notEmpty()) {
					$h .= '<div class="cash-todo-face-gap text-end">'.s("Écart").'</div>';
				}
				if($readonly === FALSE) {
					$h .= '<div class="cash-todo-actions"></div>';
				}
			$h .= '</div>';

			foreach($cElement as $eElement) {

				if($eElement instanceof Transaction) {
					$h .= $this->getTransaction($eRegister, $eElement, $readonly, $until);
				} else if($eElement instanceof \payment\Payment and $eElement['isSuggestion']) {
					$h .= $this->getSale($eRegister, $eElement, $readonly, $until);
				} else if($eElement instanceof \payment\Payment) {
					$h .= $this->getSaleGroup($eRegister, $eElement, $readonly, $until);
				} else {
					$h .= $this->getCashflow($eRegister, $eElement, $readonly, $until);
				}

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * La colonne d'en face porte la vente d'un paiement, et le mouvement bancaire d'un versement ou d'un virement vu au
	 * relevé : son titre nomme ce que la page montre.
	 */
	private static function getFaceLabel(\Collection $cElement): string {

		$isBank = fn($eElement) => ($eElement instanceof \bank\Cashflow or ($eElement instanceof Transaction and $eElement->isPayout()));

		$bank = $cElement->find($isBank)->notEmpty();
		$sale = $cElement->find(fn($eElement) => $isBank($eElement) === FALSE)->notEmpty();

		if($bank and $sale) {
			return s("Vente ou opération bancaire sur {siteName}");
		} else if($bank) {
			return s("Opération bancaire sur {siteName}");
		} else {
			return s("Vente {siteName}");
		}

	}

	private function getTransaction(Register $eRegister, Transaction $eTransaction, bool $readonly, ?string $until): string {

		$time = \util\DateUi::numeric($eTransaction['date'], \util\DateUi::TIME_HOUR_MINUTE);
		$day = substr($eTransaction['date'], 0, 10);

		if($eTransaction->isPaidByAccount()) {
			$left = s("Remboursement payé par le Compte pro");
		} else if($eTransaction->isPayout()) {
			$left = s("Versement");
		} else if($eTransaction->isTransfer()) {
			$left = match($eTransaction['type']) {
				Transaction::DEBIT => s("Transfert de {value}", $time),
				Transaction::CREDIT => s("Reprise de transfert de {value}", $time),
			};
		} else if($eTransaction->isRefund()) {
			$left = s("Remboursement de {value}", $time);
		} else if($eTransaction['source'] === Transaction::UNCLASSIFIED) {
			$left = $this->getUnclassified($eTransaction, $time);
		} else {
			$left = s("Paiement de {value}", $time);
		}

		$ePaymentFace = $eTransaction['ePaymentFace'];

		$right = '';
		$rightAmount = NULL;
		$gap = NULL;
		$gapBeyond = FALSE;

		if($eTransaction['eSaleWaitingCreditNote']->notEmpty()) {

			$right = self::getSaleLink($eTransaction['eSaleWaitingCreditNote']);

		} else if($ePaymentFace->notEmpty()) {

			$right = self::getSaleLink($ePaymentFace['sale']).' '.$this->getProposedPaid($eRegister, $eTransaction, $ePaymentFace);
			$rightAmount = $ePaymentFace['amountIncludingVat'];
			$gap = self::getGap($eTransaction);
			$gapBeyond = $ePaymentFace['gapBeyond'];

		} else if($eTransaction['ePaymentMemorized']->notEmpty() and $eTransaction['ePaymentMemorized']['isMarketOpen']) {

			$right = self::getSaleLink($eTransaction['ePaymentMemorized']['sale']).' '.self::getMuted(s("rapprochée à la clôture de la caisse enregistreuse"));

		} else if($eTransaction->isPayoutRecent()) {
			$right = self::getMuted(s("Pas encore arrivé en banque"));
		} else if($eTransaction->isPayout()) {
			$right = self::getMuted(s("Aucun virement bancaire rattaché"));
		} else if($eTransaction->isTransfer()) {
			$right = self::getMuted(s("Compte du destinataire à choisir"));
		} else if($eTransaction->isRefund()) {
			$right = self::getMuted(s("Aucune vente identifiée"));
		} else if($eTransaction['source'] === Transaction::UNCLASSIFIED) {
			$right = self::getMuted(s("Mouvement non reconnu"));
		} else if($eTransaction['ePaymentGroup']->notEmpty()) {
			$right = self::getSaleLink($eTransaction['ePaymentGroup']['sale']).' '.self::getMuted(p("avec {value} autre transaction du jour", "avec {value} autres transactions du jour", count($eTransaction['ePaymentGroup']['groupTransactions']) - 1));
		} else if($eTransaction['salesWithoutTransactionSameDay'] > 0) {
			$right = self::getMuted(p("{value} vente du {date} sans transaction", "{value} ventes du {date} sans transaction", $eTransaction['salesWithoutTransactionSameDay'], ['date' => self::getDay($day)]));
		} else {
			$right = self::getMuted(s("Aucune vente le {value}", self::getDay($day)));
		}

		return $this->getRow(
			$eRegister,
			$day,
			$left,
			$eTransaction->getSignedAmount(),
			$right,
			$rightAmount,
			$gap,
			// Au livre des recettes, un écart au-delà du maximum va en recette ou en dépense comme les autres (`AccountLib::getGapAccountNumber()`) : rien ne l'alerte
			($gapBeyond and $eTransaction['isCashReceipts'] === FALSE),
			$readonly ? NULL : $this->getTransactionActions($eRegister, $eTransaction, $ePaymentFace),
			$until
		);

	}

	/**
	 * Le geste principal fait sortir la ligne de la file, la roue offre les autres issues. Toutes sont
	 * celles que le cahier proposait déjà, seuls leurs libellés suivent la planche du chantier.
	 */
	private function getTransactionActions(Register $eRegister, Transaction $eTransaction, \payment\Payment $ePaymentFace): array {

		$main = '';
		$items = [];

		$reconciliate = '';

		if($eTransaction['reconciliable']) {
			$partial = $eTransaction['reconciliablePartial'] ? '&partial=1' : '';
			$reconciliate = \structure\StructureUi::urlConnected('/cash/transaction:reconciliate').'&id='.$eTransaction['id'].$partial.'&origin=panel';
		}

		$create = '';

		if($eTransaction->acceptCreateCash()) {
			$create = \structure\StructureUi::urlConnected('/cash/cash:create').'&register='.$eRegister['id'].'&transaction='.$eTransaction['id'];
		}

		if($eTransaction['eSaleWaitingCreditNote']->notEmpty()) {

			$main = '<a href="/selling/sale:creditNote?id='.$eTransaction['eSaleWaitingCreditNote']['id'].'&transaction='.$eTransaction['id'].'" class="btn btn-outline-primary">'.s("Créer un avoir").'</a>';

			if($reconciliate !== '') {
				$items[] = '<a href="'.$reconciliate.'" class="dropdown-item">'.s("Rapprocher avec une vente ou une facture").'</a>';
			}

			if($create !== '') {
				$items[] = '<a href="'.$create.'" class="dropdown-item">'.s("Saisir manuellement").'</a>';
			}

		} else if($ePaymentFace->notEmpty()) {

			$confirm = 'data-ajax="'.\structure\StructureUi::urlConnected('/cash/transaction:doReconciliateManually').'" post-origin="panel" post-id="'.$eTransaction['id'].'" post-payment="'.$ePaymentFace['id'].'" data-confirm="'.TransactionUi::getProposedConfirm($eTransaction, $ePaymentFace, $eTransaction['isCashReceipts']).'" data-waiter="'.s("Rapprochement en cours...").'"';

			// Au livre des recettes, un écart au-delà du maximum va en recette ou en dépense comme les autres
			// (`AccountLib::getGapAccountNumber()`) : rien ne reste à régulariser, la confirmation reste le geste principal
			if($ePaymentFace['gapBeyond'] and $reconciliate !== '' and $eTransaction['isCashReceipts']) {

				$main = '<a '.$confirm.' class="btn btn-outline-primary">'.s("Confirmer avec l'écart").'</a>';
				$items[] = '<a href="'.$reconciliate.'" class="dropdown-item">'.s("Choisir une autre vente").'</a>';

			} else if($ePaymentFace['gapBeyond'] and $reconciliate !== '') {

				$main = '<a href="'.$reconciliate.'&payment='.$ePaymentFace['id'].'" class="btn btn-outline-primary">'.s("Choisir la vente").'</a>';
				$items[] = '<a '.$confirm.' class="dropdown-item">'.s("Confirmer avec le compte d'attente").'</a>';

			} else {

				$main = '<a '.$confirm.' class="btn btn-outline-primary">'.s("Confirmer").'</a>';

				if($reconciliate !== '') {
					$items[] = '<a href="'.$reconciliate.'" class="dropdown-item">'.s("Choisir une autre vente").'</a>';
				}

			}

			if($create !== '') {
				$items[] = '<a href="'.$create.'" class="dropdown-item">'.s("Saisir manuellement").'</a>';
			}

		} else if($eTransaction->isPayoutRecent()) {

			// Le mouvement bancaire peut encore arriver et se rattacher seul : la ligne n'appelle aucun geste, le bloc
			// au-dessus de la file dit comment aller le chercher, et la roue garde les deux issues
			$main = '';
			$items[] = '<a href="'.\structure\StructureUi::urlConnected('/cash/transaction:reconciliateCashflow').'&id='.$eTransaction['id'].'&origin=panel" class="dropdown-item">'.s("Rattacher le mouvement bancaire").'</a>';

			if($create !== '') {
				$items[] = '<a href="'.$create.'" class="dropdown-item">'.s("Saisir manuellement").'</a>';
			}

		} else if($eTransaction->isPayout()) {

			// Le panneau porte aussi la saisie manuelle, seule issue quand aucun mouvement bancaire ne correspond
			$main = '<a href="'.\structure\StructureUi::urlConnected('/cash/transaction:reconciliateCashflow').'&id='.$eTransaction['id'].'&origin=panel" class="btn btn-outline-primary">'.s("Rattacher le mouvement bancaire").'</a>';

		// Une transaction qu'une vente de caisse groupe avec d'autres se rapproche depuis la ligne de cette vente : elle n'offre
		// pas de choisir une vente du jour, dont la ligne propose déjà le geste
		} else if($eTransaction['salesWithoutTransactionSameDay'] > 0 and $reconciliate !== '' and $eTransaction['ePaymentGroup']->empty()) {

			$main = '<a href="'.$reconciliate.'" class="btn btn-outline-primary">'.s("Choisir la vente").'</a>';

			if($create !== '') {
				$items[] = '<a href="'.$create.'" class="dropdown-item">'.s("Saisir manuellement").'</a>';
			}

		} else {

			if($create !== '') {
				$main = '<a href="'.$create.'" class="btn btn-outline-primary">'.s("Saisir manuellement").'</a>';
			}

			if($reconciliate !== '') {
				$items[] = '<a href="'.$reconciliate.'" class="dropdown-item">'.s("Rapprocher avec une vente ou une facture").'</a>';
			}

		}

		$title = match($eTransaction['type']) {
			Transaction::CREDIT => $eTransaction['isCashReceipts'] ? s("Entrée de {value}", \util\TextUi::money($eTransaction['amount'])) : s("Crédit de {value}", \util\TextUi::money($eTransaction['amount'])),
			Transaction::DEBIT => $eTransaction['isCashReceipts'] ? s("Sortie de {value}", \util\TextUi::money($eTransaction['amount'])) : s("Débit de {value}", \util\TextUi::money($eTransaction['amount'])),
		};

		return [$main, self::getGear($items, $title)];

	}

	/**
	 * Le constat et le geste d'une vente sans transaction (planche 1, section 6, lignes 8 à 11), du plus sûr au plus
	 * incertain : une vente d'avant la liaison n'a rien à attendre, une transaction en attente qui l'accepte se
	 * choisit, avant même une transaction jumelle déjà prise, puisque ce choix règle la vente d'un geste (décidé le 25/09),
	 * puis la jumelle se vérifie, et sinon c'est le règlement qu'il faut revoir.
	 */
	private function getSale(Register $eRegister, \payment\Payment $eSuggestion, bool $readonly, ?string $until): string {

		$partner = TransactionUi::getPartnerName($eRegister->getPartner());
		$day = self::getDay($eSuggestion['date']);

		$ePaymentReconciled = $eSuggestion['ePaymentReconciled'];

		if($eSuggestion['isBeforePartner']) {

			$left = self::getMuted(s("Avant le début du cahier, le {value}", \util\DateUi::numeric($eSuggestion['partnerFrom'])));
			$main = self::getIgnore($eSuggestion, 'btn btn-outline-primary');
			$items = [];

		} else if($eSuggestion['nTransactionFacing'] > 0) {

			$left = self::getMuted(p("{value} transaction du {date} sans vente", "{value} transactions du {date} sans vente", $eSuggestion['nTransactionFacing'], ['date' => $day]));
			$main = '<a href="'.\structure\StructureUi::urlConnected('/cash/transaction:reconciliateTransaction').'&id='.$eRegister['id'].'&payment='.$eSuggestion['reference'].'&origin=panel" class="btn btn-outline-primary">'.s("Choisir la transaction").'</a>';
			$items = [self::getIgnore($eSuggestion, 'dropdown-item')];

		} else if($ePaymentReconciled->notEmpty()) {

			$left = self::getMuted(s("Paiement de {amount} déjà rapproché de la {sale}", [
				'amount' => \util\TextUi::money($eSuggestion['eTransactionReconciled']['amount']),
				'sale' => '<a href="'.\selling\SaleUi::url($ePaymentReconciled['sale']).'">'.lcfirst(\selling\SaleUi::getName($ePaymentReconciled['sale'])).'</a>',
			]));

			$check = $eSuggestion['eCashReconciled']->notEmpty() ? CashUi::getUrl($eSuggestion['eCashReconciled']) : \selling\SaleUi::url($ePaymentReconciled['sale']);

			$main = '<a href="'.$check.'" class="btn btn-outline-primary">'.s("Vérifier le rapprochement").'</a>';
			$items = [self::getIgnore($eSuggestion, 'dropdown-item')];

		} else if($eSuggestion['eTransactionGroup']->notEmpty()) {

			$left = self::getMuted(self::getGroupTransactions(count($eSuggestion['groupTransactions']), $eSuggestion['eTransactionGroup']));
			$main = self::getGroupButton($eSuggestion['eTransactionGroup'], $eSuggestion['reference']);
			$items = [self::getIgnore($eSuggestion, 'dropdown-item')];

		} else {

			$left = self::getMuted(s("Aucune transaction {partner} de ce montant le {date}", ['partner' => $partner, 'date' => $day]));
			$main = '<a href="'.\selling\SaleUi::url($eSuggestion['sale']).'" class="btn btn-outline-primary">'.s("Corriger le règlement").'</a>';
			$items = [self::getIgnore($eSuggestion, 'dropdown-item')];

		}

		$right = self::getSaleLink($eSuggestion['sale']).' '.self::getMuted(s("réglée le {value}", $day));

		$actions = $readonly ? NULL : [$main, self::getGear($items)];

		return $this->getRow($eRegister, $eSuggestion['date'], $left, NULL, $right, $eSuggestion['amountIncludingVat'], NULL, FALSE, $actions, $until);

	}

	/**
	 * Le règlement d'une vente de caisse que plusieurs transactions en attente du jour peuvent payer ensemble
	 * (`TodoLib::getGroups()`) : la ligne part de la vente, et son geste ouvre le rapprochement de ces transactions sur
	 * ce règlement. Elle n'a rien à écarter : le règlement n'est pas une vente sans transaction de ce cahier, et sort de
	 * la file avec le groupe ou dès qu'une transaction ne peut plus le payer.
	 */
	private function getSaleGroup(Register $eRegister, \payment\Payment $ePayment, bool $readonly, ?string $until): string {

		$left = self::getMuted(self::getGroupTransactions(count($ePayment['groupTransactions']), $ePayment['eTransactionGroup']));

		$right = self::getSaleLink($ePayment['sale']);

		if($ePayment['sale']['customer']->notEmpty()) {
			$right .= ' '.encode($ePayment['sale']['customer']->getName());
		}

		if($ePayment['paidAt'] !== NULL) {
			$right .= ' '.self::getMuted(s("réglée le {value}", self::getDay($ePayment['paidAt'])));
		}

		$actions = $readonly ? NULL : [self::getGroupButton($ePayment['eTransactionGroup'], $ePayment['id']), ''];

		return $this->getRow($eRegister, $ePayment['groupDay'], $left, NULL, $right, $ePayment['amountIncludingVat'], NULL, FALSE, $actions, $until);

	}

	private static function getGroupTransactions(int $transactions, Transaction $eTransactionGroup): string {

		return p("{value} transaction du {date} sans vente", "{value} transactions du {date} sans vente", $transactions, ['date' => self::getDay($eTransactionGroup['date'])]);

	}

	private static function getGroupButton(Transaction $eTransactionGroup, int $payment): string {

		return '<a href="'.TransactionUi::urlReconciliateGroup($eTransactionGroup, 'panel', $payment).'" class="btn btn-outline-primary">'.s("Rapprocher des transactions de cette vente").'</a>';

	}

	private static function getIgnore(\payment\Payment $eSuggestion, string $class): string {

		return '<a data-ajax="'.\structure\StructureUi::urlConnected('/cash/suggestion:doIgnore').'" data-ajax-origin="panel" post-source="'.$eSuggestion['source'].'" post-reference="'.$eSuggestion['reference'].'" class="'.$class.'">'.s("Écarter").'</a>';

	}

	/**
	 * Les ventes écartées de la file, dans une pile qui ne se prépare que dépliée. Une vente écartée
	 * s'écarte de tous les cahiers, et la pile ne montre que celles que ce cahier aurait mises dans sa
	 * file : « Reprendre » les y remet.
	 */
	private function getIgnored(Register $eRegister, \Collection $cSaleIgnored, bool $readonly): string {

		if($cSaleIgnored->empty()) {
			return '';
		}

		$body = '';


		$body .= '<div class="util-table util-table-even cash-todo-excluded'.($readonly ? ' cash-todo-excluded-readonly' : '').'">';

			$body .= '<div class="util-table-head">';
				$body .= '<div>'.s("Date").'</div>';
				$body .= '<div>'.s("Vente {siteName}").'</div>';
				$body .= '<div class="text-end">'.s("Montant").'</div>';
				if($readonly === FALSE) {
					$body .= '<div></div>';
				}
			$body .= '</div>';

			foreach($cSaleIgnored as $eSuggestion) {

				$body .= '<div class="util-table-row">';
					$body .= '<div class="cash-todo-excluded-date">'.self::getDay($eSuggestion['date']).'</div>';
					$body .= '<div>'.self::getSaleLink($eSuggestion['sale']).' '.self::getMuted(s("réglée le {value}", self::getDay($eSuggestion['date']))).'</div>';
					$body .= '<div class="cash-todo-excluded-amount text-end">'.\util\TextUi::money($eSuggestion['amountIncludingVat']).'</div>';
					if($readonly === FALSE) {
						$body .= '<div class="text-end">';
							$body .= '<a data-ajax="'.\structure\StructureUi::urlConnected('/cash/suggestion:doRestore').'" data-ajax-origin="panel" post-id="'.$eRegister['id'].'" post-reference="'.$eSuggestion['reference'].'" class="btn btn-outline-primary">'.s("Reprendre").'</a>';
						$body .= '</div>';
					}
				$body .= '</div>';

			}

		$body .= '</div>';

		$label = p("{value} vente écartée", "{value} ventes écartées", $cSaleIgnored->count());

		return HeaderUi::getSummaryStack('excluded', 'eye-slash', $label, $cSaleIgnored->count(), $body);

	}

	/**
	 * Le cahier est alimenté par le compte du partenaire, pas par la banque : le mouvement n'y entre
	 * qu'avec le versement que la prochaine actualisation rapportera, et qui se rapprochera alors de lui.
	 */
	private function getCashflow(Register $eRegister, \bank\Cashflow $eCashflow, bool $readonly, ?string $until): string {

		$partner = TransactionUi::getPartnerName($eRegister->getPartner());

		$left = self::getMuted(s("Aucun versement {partner} le {date}", [
			'partner' => $partner,
			'date' => self::getDay($eCashflow['date'])
		]));

		$right = \Asset::icon('bank').' '.s("Virement {partner} au relevé bancaire", ['partner' => $partner]);

		$actions = NULL;

		if($readonly === FALSE) {

			$main = '';

			if($eRegister->canUpdate() and $eRegister->acceptPartnerImport()) {
				$main = $this->getRefresh($eRegister, s("Actualiser le cahier"), 'btn-outline-primary');
			}

			$actions = [$main, self::getGear([
				'<a data-ajax="'.\structure\StructureUi::urlConnected('/cash/suggestion:doIgnore').'" data-ajax-origin="panel" post-source="'.Cash::BANK_CASHFLOW.'" post-reference="'.$eCashflow['id'].'" class="dropdown-item" data-confirm="'.s("Ce mouvement bancaire ne vous sera plus signalé comme absent de ce cahier de caisse. Continuer ?").'">'.s("Écarter").'</a>'
			])];

		}

		// Le virement crédite la banque parce qu'il débite la caisse : il se lit ici dans le sens du cahier
		return $this->getRow($eRegister, $eCashflow['date'], $left, NULL, $right, -$eCashflow['amount'], NULL, FALSE, $actions, $until);

	}

	/**
	 * Le libellé que Stripe donne au mouvement, en entier, puis son heure.
	 */
	private function getUnclassified(Transaction $eTransaction, string $time): string {

		if($eTransaction['description'] === NULL) {
			return s("Mouvement de {value}", $time);
		}

		$description = encode($eTransaction['description']);

		$h = '<span class="cash-todo-face-movement text-break">'.$description.'</span>';
		$h .= '<span class="cash-todo-face-time ml-1">'.s("de {value}", $time).'</span>';

		return $h;

	}

	/**
	 * @param array|null $actions [geste principal, roue], chacun éventuellement vide ; NULL en lecture seule,
	 * où la colonne des gestes n'existe pas
	 */
	private function getRow(Register $eRegister, string $date, string $left, ?float $leftAmount, string $right, ?float $rightAmount, ?float $gap, bool $gapWarning, ?array $actions, ?string $until): string {

		$highlight = ($until !== NULL and substr($date, 0, 10) <= $until);

		$h = '<div class="util-table-row'.($highlight ? ' util-tr-group-selected' : '').'">';

			$h .= '<div class="cash-todo-face-date">'.self::getDay($date).'</div>';
			// Chaque côté tient dans une seule cellule, son montant sous son libellé (planche 2, B) : un
			// montant en colonne propre se lisait avec le côté voisin
			$h .= '<div class="cash-todo-face-tx">';
				$h .= '<div class="cash-todo-face-left"><span class="cash-todo-face-side">'.TransactionUi::getPartnerIcon($eRegister->getPartner()).'</span>'.$left.'</div>';
				$h .= self::getAmount($leftAmount);
			$h .= '</div>';

			$h .= '<div class="cash-todo-face-sale">';
				$h .= '<div>'.$right.'</div>';
				$h .= self::getAmount($rightAmount);
			$h .= '</div>';

			if($gap !== NULL) {

				$money = \util\TextUi::money($gap);

				$h .= '<div class="cash-todo-face-gap text-end">';
					$h .= '<span class="cash-todo-face-gap-label color-muted">'.s("écart").' </span>';
					$h .= $gapWarning ? '<span class="color-warning">'.$money.'</span>' : $money;
				$h .= '</div>';

			}

			// Le geste principal et la roue occupent chacun leur piste, pour que les gestes principaux
			// s'alignent d'une ligne à l'autre même quand la roue n'a rien à offrir
			if($actions !== NULL) {

				[$main, $gear] = $actions;

				$h .= '<div class="cash-todo-actions">';
					if($main !== '' or $gear !== '') {
						$h .= '<div class="cash-todo-actions-main">'.$main.'</div>';
						$h .= '<div>'.$gear.'</div>';
					}
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * L'écart entre une transaction et la vente qu'on lui propose, NULL sans vente proposée ou à montant égal. Une
	 * vente qui attend son avoir n'est pas proposée : la ligne la nomme sans la mettre en face.
	 */
	private static function getGap(\Element $eElement): ?float {

		if(
			($eElement instanceof Transaction) === FALSE or
			$eElement['eSaleWaitingCreditNote']->notEmpty() or
			$eElement['ePaymentFace']->empty() or
			$eElement['ePaymentFace']['gap'] === 0.0
		) {
			return NULL;
		}

		return $eElement['ePaymentFace']['gap'];

	}

	private static function getAmount(?float $amount): string {
		return ($amount === NULL) ? '' : '<div class="cash-todo-face-amount">'.\util\TextUi::money($amount).'</div>';
	}

	/**
	 * Le jour de la ligne se lit dans la colonne Date : la vente proposée ne donne que son heure quand
	 * le partenaire la connaît, sa date sinon (`TransactionUi::hasPaymentTime()`).
	 */
	private function getProposedPaid(Register $eRegister, Transaction $eTransaction, \payment\Payment $ePayment): string {

		$fallback = $eRegister->isCardFallback($ePayment);

		if(TransactionUi::hasPaymentTime($eTransaction, $ePayment)) {
			$time = \util\DateUi::numeric($ePayment['createdAt'], \util\DateUi::TIME_HOUR_MINUTE);
			$text = $fallback ? s("réglée en carte bancaire à {value}", $time) : s("réglée à {value}", $time);
		} else {
			$day = TransactionUi::getPaymentDay($ePayment);
			$text = ($day === NULL) ? '' : ($fallback ? s("réglée en carte bancaire le {value}", self::getDay($day)) : s("réglée le {value}", self::getDay($day)));
		}

		return self::getMuted($text);

	}

	private function getRefresh(Register $eRegister, string $label, string $class): string {

		return '<a data-ajax="'.\structure\StructureUi::urlConnected('/cash/transaction:doRefresh').'" data-ajax-origin="panel" post-id="'.$eRegister['id'].'" class="btn '.$class.'" data-waiter="'.s("Actualisation en cours...").'">'.$label.'</a>';

	}

	private static function getGear(array $items, string $title = ''): string {

		if($items === []) {
			return '';
		}

		return \main\DesignUi::getGear(implode('', $items), $title);

	}

	private static function getSaleLink(\selling\Sale $eSale): string {

		return \selling\SaleUi::link($eSale, content: 'name');

	}

	private static function getMuted(string $text): string {

		return '<span class="color-muted">'.$text.'</span>';

	}

	/**
	 * L'année s'écrit toujours : un cahier repris loin dans le passé mêle plusieurs années dans la même liste,
	 * et une date sans année s'y lirait comme celle des lignes qui l'entourent.
	 */
	private static function getDay(string $date): string {

		return \util\DateUi::numeric(substr($date, 0, 10), \util\DateUi::DATE);

	}

}
?>
