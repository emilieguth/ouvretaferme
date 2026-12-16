<?php
namespace preaccounting;

/**
 * La page des rapprochements (PU-1), pivot sur l'opération bancaire et sur la ligne de caisse : les
 * suggestions de la préaccounting et, pour une structure qui a les justificatifs, leurs propositions.
 * Une seule répartition (`getAssignment()`), et la page, les marques des listes et les comptes des
 * boutons en dérivent tous : une marque ne peut pas mener à une opération que la page ne montre pas,
 * ni un compte annoncer une ligne qu'elle ne montre pas.
 *
 * Les droits se posent chez l'appelant, comme le bouton de la page (`canManageAccounting()`).
 */
class ReconciliateLib {

	/** Les écrans d'où l'on arrive sur la page, dont elle suit le menu et le retour (`ReconciliateUi::url()`). */
	const array ORIGINS = ['bank', 'proof', 'cash', 'invoice'];

	/**
	 * Les onglets de la page, d'après le document de chaque paire (`getSource()`) : tout, les ventes, les
	 * achats reçus en facture électronique ou les justificatifs.
	 */
	const array SOURCES = ['all', 'sale', 'purchase', 'proof'];

	/** La répartition sans aucune paire, celle que lit qui n'ouvre pas la page (`canManageAccounting()`). */
	const array WAITING_NONE = [
		'cashflow' => [],
		'cash' => [],
		'proof' => [],
		'bankAccount' => [],
	];

	/**
	 * Par opération bancaire et par ligne de caisse, l'indice du document que la répartition lui donne ;
	 * par justificatif, l'indice et la cible de la ligne qu'il a reçue (`cashflow-<id>` ou `cash-<id>`) ;
	 * par compte bancaire, le nombre de ses opérations retenues, que compte la tuile de son onglet. Seul le
	 * compte des opérations se lit en plus. Les ids de `bank\Cashflow` et de `cash\Cash` se recouvrent,
	 * d'où une clé par espace.
	 *
	 * @return array{cashflow: array<int, int>, cash: array<int, int>, proof: array<int, array{confidence: int, target: string}>, bankAccount: array<int, int>}
	 */
	public static function getWaitingIds(\structure\Structure $eStructure): array {

		$waiting = self::WAITING_NONE;

		foreach(self::getAssignment($eStructure) as $pair) {

			$waiting[$pair['target']][$pair['id']] = $pair['confidence'];

			if($pair['eSuggestion'] instanceof \proof\Suggestion) {

				$waiting['proof'][$pair['eSuggestion']['proof']['id']] = [
					'confidence' => $pair['confidence'],
					'target' => $pair['target'].'-'.$pair['id'],
				];

			}

		}

		$waiting['bankAccount'] = array_count_values(self::getBankAccountByCashflow(array_keys($waiting['cashflow'])));

		return $waiting;

	}

	/**
	 * Le compte bancaire de chaque opération de `$cashflowIds`, par id d'opération.
	 *
	 * @return array<int, int>
	 */
	private static function getBankAccountByCashflow(array $cashflowIds): array {

		if($cashflowIds === []) {
			return [];
		}

		$accounts = [];

		$cCashflow = \bank\Cashflow::model()
			->select(['id', 'account'])
			->whereId('IN', $cashflowIds)
			->getCollection();

		foreach($cCashflow as $eCashflow) {
			$accounts[$eCashflow['id']] = $eCashflow['account']['id'];
		}

		return $accounts;

	}

	/** Les suggestions de la préaccounting que la répartition retient, ventes et achats : ce que compte la notification d'un relevé. */
	public static function getSuggestionIds(\structure\Structure $eStructure): array {

		$ids = [];

		foreach(self::getAssignment($eStructure) as $pair) {

			if($pair['eSuggestion'] instanceof Suggestion) {
				$ids[] = $pair['eSuggestion']['id'];
			}

		}

		return $ids;

	}

	/**
	 * Les opérations bancaires et les lignes de caisse de la page, dans l'ordre de la répartition, et elles
	 * seules. Chacune porte son indice (`reconciliateConfidence`) et le seul document que la répartition
	 * lui donne : la suggestion de la préaccounting (`cSuggestionPreaccounting`) ou la proposition d'un
	 * justificatif, avec ce justificatif sous `proof` (`cSuggestionProof`), l'autre collection vide.
	 *
	 * Seules se chargent les paires de l'onglet `$source` (`SOURCES`), mais chaque onglet se compte sur
	 * toute la répartition, qui se décide avant le partage : une vente et un justificatif se disputent la
	 * même opération quel que soit l'onglet ouvert.
	 *
	 * Avec un compte bancaire, seules restent ses opérations, comptes des onglets compris, et aucune ligne de
	 * caisse : la répartition reste celle de toute la structure, puis se borne au compte.
	 *
	 * @return array{counts: array<string, int>, cCashflow: \Collection, cCash: \Collection}
	 */
	public static function getWaiting(\structure\Structure $eStructure, string $source = 'all', \bank\BankAccount $eBankAccount = new \bank\BankAccount()): array {

		$pairs = self::getAssignment($eStructure);

		if($eBankAccount->notEmpty()) {

			$accounts = self::getBankAccountByCashflow(array_column(array_filter($pairs, fn(array $pair) => $pair['target'] === 'cashflow'), 'id'));

			$pairs = array_values(array_filter($pairs, fn(array $pair) => (
				$pair['target'] === 'cashflow' and
				$accounts[$pair['id']] === $eBankAccount['id']
			)));

		}

		$pairsBySource = ['sale' => [], 'purchase' => [], 'proof' => []];

		foreach($pairs as $pair) {
			$pairsBySource[self::getSource($pair)][] = $pair;
		}

		$counts = ['all' => count($pairs)] + array_map(fn(array $pairsSource) => count($pairsSource), $pairsBySource);

		return ['counts' => $counts] + self::load(($source === 'all') ? $pairs : $pairsBySource[$source]);

	}

	/** Les lignes de l'onglet des ventes, celles qu'annonce le bouton de la liste des factures. */
	public static function countWaitingSale(\structure\Structure $eStructure): int {

		return count(array_filter(self::getAssignment($eStructure), fn(array $pair) => self::getSource($pair) === 'sale'));

	}

	/**
	 * L'onglet d'une paire (`SOURCES`). Une suggestion de la préaccounting règle une vente, ou un achat
	 * quand la structure est l'acheteur de sa facture électronique : un achat a son propre onglet, ni
	 * parmi les ventes ni parmi les justificatifs (décidé le 2026-12-09).
	 */
	private static function getSource(array $pair): string {

		if($pair['eSuggestion'] instanceof \proof\Suggestion) {
			return 'proof';
		}

		return $pair['eSuggestion']->isPurchase() ? 'purchase' : 'sale';

	}

	/**
	 * Les `$limit` premières lignes de la page, opérations bancaires d'abord comme elle les range, et le
	 * nombre de toutes ses lignes. La répartition se décide sur toute l'attente, mais seules les lignes
	 * retenues se chargent : c'est ce qu'il faut à un aperçu de la page.
	 *
	 * @return array{count: int, cCashflow: \Collection, cCash: \Collection}
	 */
	public static function getWaitingFirst(\structure\Structure $eStructure, int $limit): array {

		$pairs = self::getAssignment($eStructure);

		$pairsFirst = array_slice(array_merge(
			array_filter($pairs, fn(array $pair) => $pair['target'] === 'cashflow'),
			array_filter($pairs, fn(array $pair) => $pair['target'] === 'cash')
		), 0, $limit);

		return ['count' => count($pairs)] + self::load($pairsFirst);

	}

	/**
	 * L'opération bancaire `$eCashflow` comme la page la montre, avec son indice et le document que la
	 * répartition lui donne, préparé pour l'affichage (`prepare()`) ; vide quand elle ne lui donne rien.
	 * C'est ce que lit la page de l'opération, dont la suggestion est ainsi celle de la page, et de la
	 * flamme qui y mène.
	 */
	public static function getWaitingCashflow(\structure\Structure $eStructure, \bank\Cashflow $eCashflow): \bank\Cashflow {

		$pairs = array_values(array_filter(self::getAssignment($eStructure), fn(array $pair) => $pair['target'] === 'cashflow' and $pair['id'] === $eCashflow['id']));

		if($pairs === []) {
			return new \bank\Cashflow();
		}

		['cCashflow' => $cCashflow] = self::load($pairs);

		self::prepare($eStructure, $cCashflow, new \Collection());

		return $cCashflow->first();

	}

	/**
	 * Ce que l'affichage lit en plus de la répartition (`ReconciliateUi::getDocument()`) : le montant à
	 * rapprocher de chaque cible, la date et le montant de chaque justificatif au sens de l'argent, et
	 * pour chaque facture son montant, son écart, ses moyens de paiement et le règlement déjà saisi.
	 */
	public static function prepare(\structure\Structure $eStructure, \Collection $cCashflow, \Collection $cCash): void {

		foreach($cCashflow as $eCashflow) {

			// Le reste à rapprocher dès que l'opération l'est en partie, quelle que soit la source, comme le
			// titre du panneau de la banque (`CashflowUi::getAllocateTitle()`), le montant entier sinon
			$eCashflow['reconciliateAmount'] = ($eCashflow['reconciliationStatus'] === \bank\Cashflow::PARTIAL) ? $eCashflow->getReconciliationMissing() : $eCashflow['amount'];

		}

		foreach($cCash as $eCash) {
			$eCash['reconciliateAmount'] = $eCash->getSignedAmountIncludingVat();
		}

		foreach([$cCashflow, $cCash] as $cElement) {

			foreach($cElement as $eElement) {

				// Au sens de l'argent, comme la facture d'à côté : un justificatif d'achat est une sortie
				foreach($eElement['cSuggestionProof'] as $eSuggestionProof) {

					$eProof = $eSuggestionProof['proof'];

					$sign = match($eProof['direction']) {
						\proof\Proof::IN => -1,
						\proof\Proof::OUT => 1,
					};

					// Une opération qui règle une échéance se compare à elle, et non au total de l'échéancier
					if($eSuggestionProof['installment'] === NULL) {
						$eProof['reconciliateDate'] = $eProof['date'];
						$eProof['reconciliateAmount'] = ($eProof['amount'] === NULL) ? NULL : $sign * $eProof['amount'];
					} else {
						$eProof['reconciliateDate'] = $eSuggestionProof['installment']['date'];
						$eProof['reconciliateAmount'] = $sign * abs($eSuggestionProof['installment']['amount']);
					}

					// Le reste à régler d'une pièce qui déduit un acompte, celui auquel le paiement se compare
					// (`Proof::hasAmountDue()`), comme sur la carte de suggestion de la fiche
					$eProof['reconciliateAmountDue'] = $eProof->hasAmountDue() ? $sign * $eProof['amountDueForPayment'] : NULL;

				}

			}

		}

		// Le mode d'un achat se choisit parmi ceux qui paient un fournisseur, et celui d'une vente parmi ceux
		// dont l'argent arrive sur le relevé
		$cMethodSale = \bank\ReconciliationLib::getMethodsForSale($eStructure);
		$cMethodPurchase = \payment\MethodLib::getForPurchase($eStructure);

		$cSuggestion = new \Collection();

		// Le montant de la facture proposée, que lisent la table du bureau et la liste du téléphone, et
		// l'écart qu'elles signalent quand le critère du montant est rempli sans égalité au centime
		foreach($cCashflow as $eCashflow) {

			foreach($eCashflow['cSuggestionPreaccounting'] as $eSuggestion) {
				$eSuggestion['reconciliateAmount'] = self::getSuggestionAmount($eSuggestion);
				$eSuggestion['amountGap'] = self::hasAmountGap($eSuggestion);
				$eSuggestion['cMethod'] = $eSuggestion->isPurchase() ? $cMethodPurchase : $cMethodSale;
				$cSuggestion[] = $eSuggestion;
			}

		}

		SuggestionLib::preparePaymentRecorded($cSuggestion);

	}

	/**
	 * Charge les cibles de `$pairs` avec leur document, dans l'ordre des paires.
	 *
	 * @return array{cCashflow: \Collection, cCash: \Collection}
	 */
	private static function load(array $pairs): array {

		$cashflows = [];
		$cashes = [];
		$suggestions = [];

		foreach($pairs as $pair) {

			if($pair['target'] === 'cashflow') {
				$cashflows[] = $pair['id'];
			} else {
				$cashes[] = $pair['id'];
			}

			if($pair['eSuggestion'] instanceof Suggestion) {
				$suggestions[] = $pair['eSuggestion']['id'];
			}

		}

		$cCashflowLoaded = \bank\CashflowLib::getByIds($cashflows, index: 'id');
		$cCashLoaded = \cash\CashLib::getByIds($cashes, index: 'id');

		// Chaque suggestion reçoit l'opération que `getByIds()` vient de charger, au lieu de la recharger avec elle
		$select = Suggestion::getSelection();
		unset($select['cashflow']);
		$select[] = 'cashflow';

		$cSuggestionPreaccounting = ($suggestions === []) ? new \Collection() : Suggestion::model()
			->select($select)
			->whereId('IN', $suggestions)
			->getCollection(index: 'id');

		// Une paire par cible, dans l'ordre de la page (`getAssignment()`) : les collections gardent cet ordre
		$cCashflow = new \Collection();
		$cCash = new \Collection();

		foreach($pairs as $pair) {

			$eElement = ($pair['target'] === 'cashflow') ? $cCashflowLoaded[$pair['id']] : $cCashLoaded[$pair['id']];

			$eElement['reconciliateConfidence'] = $pair['confidence'];
			$eElement['cSuggestionPreaccounting'] = new \Collection();
			$eElement['cSuggestionProof'] = new \Collection();

			if($pair['eSuggestion'] instanceof Suggestion) {

				$eSuggestionPreaccounting = $cSuggestionPreaccounting[$pair['eSuggestion']['id']];
				$eSuggestionPreaccounting['cashflow'] = $eElement;

				$eElement['cSuggestionPreaccounting'][] = $eSuggestionPreaccounting;

			} else {
				$eElement['cSuggestionProof'][] = $pair['eSuggestion'];
			}

			if($pair['target'] === 'cashflow') {
				$cCashflow[$eElement['id']] = $eElement;
			} else {
				$cCash[$eElement['id']] = $eElement;
			}

		}

		return [
			'cCashflow' => $cCashflow,
			'cCash' => $cCash,
		];

	}

	/**
	 * La répartition de la page, lue une fois pour toutes ses sorties : chaque opération bancaire et chaque
	 * ligne de caisse reçoit au plus un document, chaque document au plus une cible (PU-2). Toutes les
	 * paires possibles se rangent dans l'ordre de la page, puis une paire est prise si ni sa cible ni son
	 * document ne le sont déjà : une facture qui perd une opération face à un justificatif plus sûr reste
	 * candidate à ses autres opérations. Les suggestions de la préaccounting portent l'indice qu'elle a
	 * stocké, les justificatifs celui que calcule la fiche (`fillProofs()`), pour que la flamme de la page
	 * ne s'écarte pas de celle de la fiche.
	 *
	 * L'ordre : indice décroissant, puis, à indice égal, la préaccounting avant le justificatif, la
	 * préaccounting par poids décroissant, le justificatif par écart de dates croissant. Un poids et un
	 * écart ne se mesurent pas sur la même échelle, ils ne se comparent donc jamais. Puis la cible la plus
	 * ancienne, puis le document le plus ancien.
	 *
	 * @return list<array{target: string, id: int, confidence: int, eSuggestion: Suggestion|\proof\Suggestion}>
	 */
	private static function getAssignment(\structure\Structure $eStructure): array {

		$pairs = [];

		// Toute l'attente de la structure entre dans la répartition, qui se décide sur l'ensemble : la
		// lecture parcourt la table de sa base, et un index sur le statut n'en écarterait que l'arbitré
		$cSuggestion = Suggestion::model()
			->select(['id', 'cashflow', 'invoice', 'invoicing' => ['direction', 'type'], 'source', 'confidence', 'weight', 'payment' => ['invoice']])
			->whereStatus(Suggestion::WAITING)
			->getCollection();

		foreach($cSuggestion as $eSuggestion) {

			$pairs[] = [
				'target' => 'cashflow',
				'id' => $eSuggestion['cashflow']['id'],
				'document' => SuggestionLib::getDocumentKey($eSuggestion),
				'confidence' => $eSuggestion['confidence'],
				'sort' => [-$eSuggestion['confidence'], 0, -$eSuggestion['weight'], $eSuggestion['cashflow']['id'], 0, $eSuggestion['id']],
				'eSuggestion' => $eSuggestion,
			];

		}

		if($eStructure->canProof()) {

			$cProof = \proof\SuggestionLib::getProposedBySource([\proof\Suggestion::CASHFLOW, \proof\Suggestion::CASH]);

			// Un échéancier rattaché y revient pour ses échéances ouvertes, et « Corriger » lit ses rattachements
			// (`Proof::acceptCorrect()`)
			\proof\ProofLib::fillLinks($cProof->find(fn(\proof\Proof $eProof) => $eProof['attached'], clone: FALSE));
			\proof\SuggestionLib::fillProofs($cProof);

			foreach($cProof as $eProof) {

				foreach(\proof\SuggestionLib::filterReconciliate($eProof['cSuggestion']) as $eSuggestionProof) {

					[$target, $id] = match($eSuggestionProof['source']) {
						\proof\Suggestion::CASHFLOW => ['cashflow', $eSuggestionProof['cashflow']['id']],
						\proof\Suggestion::CASH => ['cash', $eSuggestionProof['cash']['id']],
					};

					$eSuggestionProof['proof'] = $eProof;

					$pairs[] = [
						'target' => $target,
						'id' => $id,
						'document' => 'proof-'.$eProof['id'],
						'confidence' => $eSuggestionProof['confidence'],
						'sort' => [-$eSuggestionProof['confidence'], 1, $eSuggestionProof['days'], $id, ($target === 'cashflow') ? 0 : 1, $eProof['id']],
						'eSuggestion' => $eSuggestionProof,
					];

				}

			}

		}

		usort($pairs, fn(array $pair1, array $pair2) => $pair1['sort'] <=> $pair2['sort']);

		$targets = [];
		$documents = [];
		$pairsTaken = [];

		foreach($pairs as $pair) {

			$target = $pair['target'].'-'.$pair['id'];

			if(isset($targets[$target]) or isset($documents[$pair['document']])) {
				continue;
			}

			$targets[$target] = TRUE;
			$documents[$pair['document']] = TRUE;

			$pairsTaken[] = $pair;

		}

		return $pairsTaken;

	}


	/**
	 * Le montant d'une facture proposée, au sens de l'argent : le règlement qu'elle attend s'il est connu,
	 * le reste à régler sinon.
	 */
	public static function getSuggestionAmount(Suggestion $eSuggestion): float {

		if($eSuggestion['invoice']->notEmpty()) { // Rapprochement avec des "restes" de facture

			if($eSuggestion['payment']->exists() and $eSuggestion['payment']['amountIncludingVat'] !== NULL) {
				return $eSuggestion['payment']['amountIncludingVat'];
			}

			return round($eSuggestion['invoice']['priceIncludingVat'] - $eSuggestion['invoice']['paymentAmount'], 2);

		} else if($eSuggestion['source'] === Suggestion::INVOICE) { // Rapprochement avec un paiement de facture

			if($eSuggestion['payment']->exists() and $eSuggestion['payment']['invoice']['priceIncludingVat'] !== NULL) {
				return $eSuggestion['payment']['invoice']['priceIncludingVat'];
			}

			return round($eSuggestion['payment']['invoice']['priceIncludingVat'] - $eSuggestion['payment']['invoice']['paymentAmount'], 2);

		} else if($eSuggestion['source'] === \payment\Payment::INVOICING) { // Rapprochement avec une facture électronique

			if($eSuggestion['payment']->exists() and $eSuggestion['payment']['amountIncludingVat'] !== NULL) {
				$amountLeft = $eSuggestion['payment']['amountIncludingVat'];
			} else {
				$amountLeft = round($eSuggestion['invoicing']['priceIncludingVat'] - $eSuggestion['invoicing']['paymentAmount'], 2);
			}

			// Le stockage suit le signe du document : un avoir d'achat vaut une entrée, et se lirait sinon comme une sortie
			return ($eSuggestion['invoicing']->isIncomingFlow() ? 1 : -1) * abs($amountLeft);

		}

		throw new \UnsupportedException();

	}

	/**
	 * Le critère du montant est rempli sans égalité au centime : la facture et l'opération diffèrent de
	 * l'écart que la suggestion tolère (`SuggestionLib`), et la page le signale.
	 */
	public static function hasAmountGap(Suggestion $eSuggestion): bool {

		return (
			($eSuggestion['reason']->get() & Suggestion::AMOUNT) > 0 and
			round($eSuggestion['cashflow']->getReconciliationMissing(), 2) !== round($eSuggestion['reconciliateAmount'], 2)
		);

	}

}
?>
