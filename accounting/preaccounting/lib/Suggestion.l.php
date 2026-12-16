<?php
namespace preaccounting;

Class SuggestionLib extends SuggestionCrud {

	const AMOUNT_DIFFERENCE_MAX = 5;

	const CONFIDENCE_MIN = 2;

	const RECONCILIATE = 'preaccounting.reconciliate';

	/**
	 * Le compteur du bouton de la liste des factures, qui annonce l'onglet des ventes de la page des
	 * rapprochements : la répartition y écarte des lignes, aucun COUNT en base ne le rend, et une facture
	 * électronique d'achat n'y entre pas.
	 */
	public static function countWaiting(\structure\Structure $eStructure): int {

		return ReconciliateLib::countWaitingSale($eStructure);

	}

	public static function getAllWaitingGroupByCashflow(): \Collection {

		return Suggestion::model()
			->select(Suggestion::getSelection())
			->whereStatus(Suggestion::WAITING)
			->getCollection(index: ['cashflow', NULL]);

	}

	/**
	 * Les rapprochements à proposer : ceux que la répartition de la page retient
	 * (`ReconciliateLib::getAssignment()`), au plus un par opération bancaire et un par document.
	 * Ce qui est écarté revient dès que la ligne retenue est rapprochée ou ignorée.
	 * Mesuré le 20/09/2026 : 1 020 suggestions en attente sur une structure en dev, pour 629
	 * opérations bancaires et 226 documents.
	 */
	public static function getWaitingToDisplay(\structure\Structure $eStructure): \Collection {

		// La répartition se rend avant la chaîne : elle lit le même model singleton, et effacerait la requête en cours
		$ids = ReconciliateLib::getSuggestionIds($eStructure);

		return Suggestion::model()
			->select(Suggestion::getSelection())
			->whereId('IN', $ids)
			->sort(['confidence' => SORT_DESC, 'weight' => SORT_DESC])
			->getCollection();

	}

	/** Les rapprochements proposés à l'écran pour les opérations d'un relevé, après la même répartition. */
	public static function countWaitingByImport(\structure\Structure $eStructure, \bank\Import $eImport): int {

		// La répartition se rend avant la chaîne : elle lit le même model singleton, et effacerait la requête en cours
		$ids = ReconciliateLib::getSuggestionIds($eStructure);

		return Suggestion::model()
			->whereId('IN', $ids)
			->whereCashflow('IN', \bank\Cashflow::model()->select('id')->whereImport($eImport)->getSql())
			->count();

	}

	/** Le document que l'écran met en référence, dans l'ordre même où ReconciliateUi le choisit. */
	public static function getDocumentKey(Suggestion $eSuggestion): string {

		if($eSuggestion['invoice']->notEmpty()) {
			return 'invoice-'.$eSuggestion['invoice']['id'];
		}

		return match($eSuggestion['source']) {
			Suggestion::INVOICE => 'invoice-'.$eSuggestion['payment']['invoice']['id'],
			Suggestion::INVOICING => 'invoicing-'.$eSuggestion['invoicing']['id'],
		};

	}

	public static function countWaitingByElement(\selling\Invoice|\invoicing\Invoicing $e): int {

		return Suggestion::model()
			->whereStatus(Suggestion::WAITING)
			->whereInvoice($e, if: $e instanceof \selling\Invoice)
			->whereInvoicing($e, if: $e instanceof \invoicing\Invoicing)
			->count();
	}

	public static function ignore(Suggestion $eSuggestion): void {

		Suggestion::model()
			->whereId($eSuggestion['id'])
			->whereStatus(Suggestion::WAITING)
			->update(['status' => Suggestion::REJECTED]);

	}

	/**
	 * Une suggestion n'existe que par son mouvement bancaire : elle disparaît avec lui.
	 * Lui survivre la rend illisible, la propriété déléguée ne portant plus que son id.
	 */
	public static function deleteByCashflow(\Collection $cCashflow): void {

		if($cCashflow->empty()) {
			return;
		}

		Suggestion::model()
			->whereCashflow('IN', $cCashflow->getIds())
			->delete();

	}

	public static function ignoreCollection(\Collection $cSuggestion): void {

		Suggestion::model()->beginTransaction();

		$updated = Suggestion::model()
			->whereId('IN', $cSuggestion->getIds())
			->whereStatus(Suggestion::WAITING)
			->update(['status' => Suggestion::REJECTED]);

		if($updated === count($cSuggestion)) {

			Suggestion::model()->commit();

		} else {

			throw new \NotExpectedAction('Unable to ignore collection');

		}

	}

	/**
	 * Moyen de paiement du mouvement bancaire, en fqn, NULL si son libellé ne permet pas de le dire.
	 *
	 * L'import a déjà lu le libellé complet (memo + nom du tiers) pour poser `suggestedMethod` : sa
	 * réponse fait foi, d'autant qu'elle est celle que l'utilisateur voit sur le mouvement. La
	 * relecture ne sert que pour les mouvements antérieurs à ce calcul. L'indice d'un justificatif lit la
	 * même règle (`proof\SuggestionLib::getCriteria()`), pour qu'une opération ait le même moyen sur les
	 * deux écrans.
	 */
	public static function getMethodFqnByCashflow(\bank\Cashflow $eCashflow): ?string {

		if(
			$eCashflow->offsetExists('suggestedMethod') and
			$eCashflow['suggestedMethod']->notEmpty()
		) {
			return $eCashflow['suggestedMethod']['fqn'];
		}

		$eMethod = \bank\MethodLib::getByText($eCashflow->getMemo(), \payment\MethodLib::deferred(\structure\Structure::getConnected()));

		if($eMethod->empty()) {
			return NULL;
		} else {
			return $eMethod['fqn'];
		}

	}

	/**
	 * Une ligne de banque Stripe est un versement, qui ne dit pas quelle pièce Stripe a payée : elle se rapproche par le
	 * cahier de caisse Stripe et ne reçoit aucune suggestion (décidé le 2026-12-02).
	 */
	private static function isPayout(\payment\Method $eMethod): bool {
		return ($eMethod->notEmpty() and $eMethod->isOnline());
	}

	protected static function getMethodByCashflow(\structure\Structure $eStructure, \bank\Cashflow $eCashflow): \payment\Method {

		$fqn = self::getMethodFqnByCashflow($eCashflow);

		if($fqn === NULL) {
			return new \payment\Method();
		}

		return \payment\MethodLib::getByFqn($eStructure, $fqn);

	}

	/**
	 * Le reste d'un document porte le signe du document, négatif sur un avoir, et non celui du mouvement
	 * qu'on lui compare. Le sens est vérifié avant, par `weightCashflow()`, qui ne pèse rien sur deux
	 * signes opposés : seuls les montants se comparent, au centime, puisque l'égalité stricte de deux
	 * flottants peut les séparer d'un ulp. Un règlement peut ne pas porter de montant
	 * (`payment\Payment.amountIncludingVat`), et rien n'est alors exact.
	 */
	public static function isExactAmount(float $cashflowAmount, ?float $documentAmount): bool {

		return ($documentAmount !== NULL and round(abs($cashflowAmount), 2) === round(abs($documentAmount), 2));

	}

	public static function createSuggestion(Suggestion $eSuggestion, bool $exactAmount): void {

		if(
			($eSuggestion['reason']->get() & Suggestion::THIRD_PARTY) === 0 and
			($eSuggestion['reason']->get() & Suggestion::REFERENCE) === 0 and
			$exactAmount === FALSE
		) {
			return;
		}

		try {

			Suggestion::model()->insert($eSuggestion);

		} catch (\DuplicateException) {

			// Ce que le calcul déduit se réécrit ensemble : les critères, l'indice qui en vient (`computeConfidence()`)
			// et le règlement que la suggestion rapproche, dont la page lit le montant. Le moyen de paiement reste
			// celui de la ligne, qui peut avoir été choisi à l'écran (`updatePaymentMethodByCashflow()` le respecte aussi).
			Suggestion::model()
				->whereStatus(Suggestion::WAITING)
				->whereCashflow($eSuggestion['cashflow'])
				->whereInvoice($eSuggestion['invoice'], if: $eSuggestion['source'] === Suggestion::INVOICE)
				->whereInvoicing($eSuggestion['invoicing'], if: $eSuggestion['source'] === Suggestion::INVOICING)
				->update($eSuggestion->extracts(['reason', 'weight', 'confidence', 'payment']));

		}

	}

	public static function queueCalculation(\structure\Structure $eStructure): void {

		\queue\QueueLib::push($eStructure['id'], self::RECONCILIATE, $eStructure['id']);

	}

	public static function calculateByTask(\queue\Task $eTask): void {

		$eStructure = \structure\StructureLib::getById($eTask['reference']);

		if($eStructure->empty()) {
			return;
		}

		// Ouverte avant ses fonctionnalités : la file sert ses tâches dans un seul processus, où la structure de la
		// tâche précédente ne borne pas la lecture de celle-ci
		\structure\StructureLib::connectDatabase($eStructure);

		if($eStructure->conf(\structure\Feature::class)['hasAccounting'] === FALSE) {
			return;
		}

		self::calculateSuggestionsByStructure($eStructure);

	}

	public static function calculateSuggestionsByStructure(\structure\Structure $eStructure, ?int $importId = NULL): void {

		$eRegisterStripe = \cash\SuggestionLib::getStripeRegister();

		Suggestion::model()->beginTransaction();

			$cImport = \bank\Import::model()
				->select('id')
				// Un relevé encore sans compte bancaire attend son compte : ses opérations n'ont pas de compte de banque où écrire un règlement.
				->whereAccount('!=', NULL)
				->whereReconciliation(\bank\Import::WAITING, if: $importId === NULL)
				->whereId($importId, if: $importId !== NULL)
				->getCollection();

			foreach($cImport as $eImport) {

				$updated = \bank\Import::model()->update($eImport, ['reconciliation' => \bank\Import::PROCESSING]);

				if($updated === 0) {
					continue;
				}

				$cCashflow = \bank\Cashflow::model()
					->select(\bank\Cashflow::getSelection() + [
						'cOperationCashflow' =>
							\journal\OperationCashflow::model()->select(['operation'])->delegateCollection('cashflow'),
					])
					->whereImport($eImport)
					->or(
						fn() => $this->whereReconciliationStatus(NULL),
						fn() => $this->whereReconciliationStatus(\bank\Cashflow::PARTIAL),
					)
					->getCollection();

				foreach($cCashflow as $eCashflow) {
					self::calculateForCashflowByRegister($eStructure, $eCashflow, FALSE, $eRegisterStripe);
				}

				\bank\Import::model()->update($eImport, ['reconciliation' => \bank\Import::DONE]);

				NotificationLib::suggested($eStructure, $eImport);

			}

		Suggestion::model()->commit();

	}

	public static function calculateForCashflow(\structure\Structure $eStructure, \bank\Cashflow $eCashflow, bool $force = FALSE): void {

		self::calculateForCashflowByRegister($eStructure, $eCashflow, $force, \cash\SuggestionLib::getStripeRegister());

	}

	/** `calculateForCashflow()` avec le cahier Stripe déjà lu, par l'appelant qui calcule une série. */
	private static function calculateForCashflowByRegister(\structure\Structure $eStructure, \bank\Cashflow $eCashflow, bool $force, \cash\Register $eRegisterStripe): void {

		if($eCashflow['isSuggestionCalculated'] and $force === FALSE) {
			return ;
		}

		// Une opération d'un relevé encore sans compte bancaire n'a pas de compte de banque où écrire son règlement.
		if($eCashflow['account']->empty()) {
			return;
		}

		$customerSelection = \selling\CustomerElement::getSelection();
		$thirdPartySelection = \thirdParty\ThirdPartyElement::getSelection();

		$eMethod = self::getMethodByCashflow($eStructure, $eCashflow);

		// Le mode appris sur la ligne ne dit pas si c'est un versement Stripe : c'est le cahier Stripe qui en décide
		if(
			self::isPayout($eMethod) or
			\cash\SuggestionLib::isStripePayoutByRegister($eRegisterStripe, $eCashflow)
		) {
			return;
		}

		$amountLeft = $eCashflow->getReconciliationMissing();

		// Par rapport aux restants de factures
		$cInvoice = \selling\Invoice::model()
			->select(
				\selling\InvoiceElement::getSelection() +
				[
					'paymentAmount' => new \Sql('IF(paymentAmount IS NULL, 0, paymentAmount)'),
					'amountLeft' => new \Sql('netPriceIncludingVat - IF(paymentAmount IS NULL, 0, paymentAmount)', 'float'),
					'customer' => $customerSelection,
					'cPayment' => \payment\PaymentTransactionLib::delegateByInvoice(),
				]
			)
			->whereStructure($eStructure)
			->whereInvoicing(NULL)
			->whereStatus(\selling\Invoice::GENERATED)
			->having('amountLeft BETWEEN '.($amountLeft - 1).' AND '.($amountLeft + 1))
			->where(new \Sql('date <= '.\payment\Payment::model()->format(date('Y-m-d', strtotime($eCashflow['date'].' + 3 MONTH')))))
			->or(
				fn() => $this->wherePaymentStatus(NULL),
				fn() => $this->wherePaymentStatus('!=', \selling\Invoice::PAID),
			)
			->getCollection();

		foreach($cInvoice as $eInvoice) {

			[$weight, $reason, $confidence] = self::weightCashflow($eCashflow, $eInvoice);

			if($weight > 50 and $confidence >= self::CONFIDENCE_MIN) {

				self::createSuggestion(
					new Suggestion([
						'invoice' => $eInvoice,
						'cashflow' => $eCashflow,
						'reason' => $reason,
						'weight' => $weight,
						'paymentMethod' => $eMethod,
						'payment' => new \payment\Payment(),
						'confidence' => $confidence,
						'source' => Suggestion::INVOICE,
					]),
					self::isExactAmount($eCashflow->getReconciliationMissing(), $eInvoice['amountLeft'])
				);

			}

		}

		// Une facture électronique et ses règlements sont stockés au signe de leur document, qui est
		// positif hors avoir : le reste à payer se compare donc au mouvement sans son signe, et le
		// sens vient de la condition de flux, la seule à savoir qu'un avoir inverse son document.
		$cInvoicing = \invoicing\InvoicingLib::whereAccountable(\invoicing\Invoicing::model())
			->where(\invoicing\InvoicingLib::getFlowCondition(isIncoming: $eCashflow['type'] === \bank\Cashflow::CREDIT))
			->select(
				\invoicing\InvoicingElement::getSelection() +
				[
					'paymentAmount' => new \Sql('IF(paymentAmount IS NULL, 0, paymentAmount)'),
					'amountLeft' => new \Sql('netPriceIncludingVat - IF(paymentAmount IS NULL, 0, paymentAmount)', 'float'),
					'buyer' => $thirdPartySelection,
					'seller' => $thirdPartySelection,
					'invoice' => ['customer' => ['name', 'legalName']],
					'cPayment' => \payment\PaymentTransactionLib::delegateByInvoicing(),
				]
			)
			->having('ABS(amountLeft) BETWEEN '.(abs($amountLeft) - 1).' AND '.(abs($amountLeft) + 1).' AND SIGN(amountLeft) = SIGN(netPriceIncludingVat)')
			->where(new \Sql('date <= '.\payment\Payment::model()->format(date('Y-m-d', strtotime($eCashflow['date'].' + 3 MONTH')))))
			->or(
				fn() => $this->wherePaymentStatus(NULL),
				fn() => $this->wherePaymentStatus('!=', \selling\Invoice::PAID),
			)
			->getCollection();

		foreach($cInvoicing as $eInvoicing) {

			[$weight, $reason, $confidence] = self::weightCashflow($eCashflow, $eInvoicing);

			if($weight > 50 and $confidence >= self::CONFIDENCE_MIN) {

				self::createSuggestion(
					new Suggestion([
						'invoicing' => $eInvoicing,
						'cashflow' => $eCashflow,
						'reason' => $reason,
						'weight' => $weight,
						'paymentMethod' => $eMethod,
						'payment' => new \payment\Payment(),
						'confidence' => $confidence,
						'source' => Suggestion::INVOICING,
					]),
					self::isExactAmount($eCashflow->getReconciliationMissing(), $eInvoicing['amountLeft'])
				);
			}

		}

		// Par rapport aux paiements de factures marqués payés non rapprochés (ou aux factures d'acompte).
		// Sans signe pour la même raison : weightCashflow() écarte ceux qui vont dans l'autre sens.
		$cPayment = \payment\Payment::model()
			->select(\payment\Payment::getSelection() + [
				'invoice' => \selling\InvoiceElement::getSelection() + [
					'customer' => $customerSelection,
					'cPayment' => \payment\PaymentTransactionLib::delegateByInvoice()
				],
				'invoicing' => \invoicing\InvoicingElement::getSelection() + [
					'seller' => $thirdPartySelection,
						'buyer' => $thirdPartySelection,
						'invoice' => ['customer' => ['name', 'legalName']],
						'cPayment' => \payment\PaymentTransactionLib::delegateByInvoicing()
					],
			])
			->where('ABS(amountIncludingVat) BETWEEN '.(abs($amountLeft) - 1).' AND '.(abs($amountLeft) + 1))
			->whereSource('IN', [\payment\Payment::INVOICE, \payment\Payment::INVOICING])
			->whereStatus(\payment\Payment::PAID)
			->whereWallet(NULL)
			->whereCash(NULL)
			->whereCashflow(NULL)
			->whereStructure($eStructure)
			->getCollection()
			->find(fn($ePayment) => (
				$ePayment->acceptReconciliateCashflow() and
				($ePayment['invoicing']->empty() or $ePayment['invoicing']->isAccountable())
			));

		foreach($cPayment as $ePayment) {

			switch($ePayment['source']) {

				case \payment\Payment::INVOICE:
					$eInvoice = $ePayment['invoice'];
					$eInvoicing = new \invoicing\Invoicing();
					$source = Suggestion::INVOICE;
					$e = $eInvoice;
					break;

				case \payment\Payment::INVOICING:
					$eInvoice = new \selling\Invoice();
					$eInvoicing = $ePayment['invoicing'];
					$source = Suggestion::INVOICING;
					$e = $eInvoicing;
					break;
			}

			$e['amountLeft'] = $ePayment['amountIncludingVat'];
			$e['paymentAmount'] = 0;

			[$weight, $reason, $confidence] = self::weightCashflow($eCashflow, $e);

			if($weight > 50 and $confidence >= self::CONFIDENCE_MIN) {

				self::createSuggestion(
					new Suggestion([
						'invoicing' => $eInvoicing,
						'invoice' => $eInvoice,
						'cashflow' => $eCashflow,
						'payment' => $ePayment,
						'reason' => $reason,
						'weight' => $weight,
						'paymentMethod' => $eMethod,
						'confidence' => $confidence,
						'source' => $source,
					]),
					self::isExactAmount($eCashflow->getReconciliationMissing(), $ePayment['amountIncludingVat'])
				);
			}
		}

		\bank\Cashflow::model()->update($eCashflow, ['isSuggestionCalculated' => TRUE]);

	}

	public static function calculateForElement(\structure\Structure $eStructure, \selling\Invoice|\invoicing\Invoicing $e): void {

		$e->expects(['netPriceIncludingVat', 'paymentAmount']);

		$e['cPayment'] = \payment\Payment::model()
			->select(\payment\Payment::getSelection())
			->whereInvoice($e, if: $e instanceof \selling\Invoice)
			->whereInvoicing($e, if: $e instanceof \invoicing\Invoicing)
			->whereStructure($eStructure)
			->whereStatus(\payment\Payment::PAID)
			->whereCashflow(NULL)
			->getCollection()
			->find(fn($ePayment) => $ePayment->acceptReconciliateCashflow());

		if($e['cPayment']->empty()) {

			$ePayment = new \payment\Payment();
			$e['amountLeft'] = $e['netPriceIncludingVat'] - ($e['paymentAmount'] ?? 0);

		} else {

			// Deux règlements attendent leur mouvement : rien ne dit lequel celui-ci solderait.
			if($e['cPayment']->count() > 1) {
				return;
			}

			// Le montant cherché est celui du règlement en attente et non le reste du document, que
			// `paymentAmount` compte déjà : c'est ce que pose `calculateForCashflow()` en partant du
			// mouvement, et les deux chemins doivent proposer la même paire.
			$ePayment = $e['cPayment']->first();
			$e['amountLeft'] = $ePayment['amountIncludingVat'];

		}

		// On ne recalcule pas les suggestions lorsqu'il ne reste plus rien à rapprocher
		$isNotAccountable = (
			$e instanceof \invoicing\Invoicing and
			\invoicing\InvoicingLib::whereAccountable(\invoicing\Invoicing::model())->whereId($e)->exists() === FALSE
		);

		if($e['amountLeft'] === 0.0 or $isNotAccountable) {

			Suggestion::model()
				->whereInvoice($e, if: $e instanceof \selling\Invoice)
				->whereInvoicing($e, if: $e instanceof \invoicing\Invoicing)
				->delete();

			return;

		}

		$cCashflow = \bank\Cashflow::model()
			->select(\bank\Cashflow::getSelection())
			// Une opération d'un relevé encore sans compte bancaire n'a pas de compte de banque où écrire son règlement.
			->whereAccount('!=', NULL)
			->whereStatus(\bank\Cashflow::WAITING)
			->or(
				fn() => $this->whereReconciliationStatus(NULL),
				fn() => $this->whereReconciliationStatus(\bank\Cashflow::PARTIAL),
			)
			->getCollection();

		$eRegisterStripe = \cash\SuggestionLib::getStripeRegister();

		foreach($cCashflow as $eCashflow) {

			$eMethod = self::getMethodByCashflow($eStructure, $eCashflow);

			if(
				self::isPayout($eMethod) or
				\cash\SuggestionLib::isStripePayoutByRegister($eRegisterStripe, $eCashflow)
			) {
				continue;
			}

			[$weight, $reason, $confidence] = self::weightCashflow($eCashflow, $e);

			if($weight > 50 and $confidence >= self::CONFIDENCE_MIN) {

				self::createSuggestion(
					new Suggestion([
						'invoice' => $e instanceof \selling\Invoice ? $e : new \selling\Invoice(),
						'invoicing' => $e instanceof \invoicing\Invoicing ? $e : new \invoicing\Invoicing(),
						'cashflow' => $eCashflow,
						'reason' => $reason,
						'weight' => $weight,
						'paymentMethod' => $eMethod,
						'payment' => $ePayment,
						'confidence' => $confidence,
						'source' => $e instanceof \selling\Invoice ? Suggestion::INVOICE : Suggestion::INVOICING,
					]),
					self::isExactAmount($eCashflow->getReconciliationMissing(), $e['amountLeft'])
				);

				\bank\Cashflow::model()->update($eCashflow, ['isSuggestionCalculated' => TRUE]);

			}

		}

	}

	public static function weightCashflow(\bank\Cashflow $eCashflow, \selling\Invoice|\invoicing\Invoicing $e): array {

		// Une facture électronique peut n'avoir aucune contrepartie (vendeur ou acheteur absent du flux) : aucun nom à reconnaître
		$weight = 0;

		if($e instanceof \selling\Invoice and $e['customer']->notEmpty()) {

			$weight = \thirdParty\ThirdPartyLib::scoreNameMatch(
				$e['customer']->getLegalName(), $eCashflow->getMemo()
			);

			$amountLeft = $e['amountLeft'];

		} else if($e instanceof \invoicing\Invoicing) {

			$eThirdParty = \invoicing\InvoicingUi::getThirdPartyCounterpart($e);

			// Le reste porte le signe du document, jamais celui de l'argent : c'est le flux qui le
			// lui donne, pour que la comparaison au mouvement ait lieu dans le même repère.
			$amountLeft = ($e->isIncomingFlow() ? 1 : -1) * abs($e['amountLeft']);

			if($eThirdParty->notEmpty()) {
				$weight = \thirdParty\ThirdPartyLib::scoreNameMatch(
					$eThirdParty['name'], $eCashflow->getMemo()
				);
			} else if($e['invoice']->notEmpty()) {

				$weight = \thirdParty\ThirdPartyLib::scoreNameMatch(
					$e['invoice']['customer']->getLegalName(), $eCashflow->getMemo()
				);
			}

		}

		// Un mouvement entièrement rapproché n'a plus rien à recevoir : à zéro, l'écart toléré laisserait
		// passer n'importe quel petit document, et le test de signe ne l'écarte pas.
		if(
			$eCashflow->getReconciliationMissing() === 0.0 or
			abs($amountLeft - $eCashflow->getReconciliationMissing()) > self::AMOUNT_DIFFERENCE_MAX
		) {
			return [0, new \Set(), 0];
		}

		// Pas le même signe
		if(
			($eCashflow->getReconciliationMissing() < 0 and $amountLeft > 0) or
			($eCashflow->getReconciliationMissing() > 0 and $amountLeft < 0)
		) {
			return [0, new \Set(), 0];
		}

		$reason = new \Set();

		if($weight > 0) {
			$reason->value(Suggestion::THIRD_PARTY, TRUE);
		}

		if(self::matchesReference($e['number'] ?? '', $eCashflow->getMemo())) {
			$weight += 100;
			$reason->value(Suggestion::REFERENCE, TRUE);
		}

		if(abs($amountLeft - $eCashflow->getReconciliationMissing()) < 0.05) { // 5 cts d'écart

			$weight += 100;
			$reason->value(Suggestion::AMOUNT, TRUE);

		} else if( // On autorise l'ouverture du montant à 50cts d'écart que si on a déjà le tiers ou la référence.
			($reason->get() & Suggestion::REFERENCE or $reason->get() & Suggestion::THIRD_PARTY) and
			abs($amountLeft - $eCashflow->getReconciliationMissing()) < 0.5
		) {

			$weight += 50;
			$reason->value(Suggestion::AMOUNT, TRUE);

		}

		// `invoicing\Invoicing.date` est nullable, au contraire de celle d'une facture de vente : une
		// facture électronique dont la synchronisation n'est pas allée à son terme arrive sans date,
		// et il n'y a alors aucun écart à peser.
		if($weight > 0 and $e['date'] !== NULL and self::matchesDate($e['date'], $eCashflow['date'])) {

			$weight += 80;
			$reason->value(Suggestion::DATE, TRUE);

		}

		$fqn = self::getMethodFqnByCashflow($eCashflow);

		// Un mouvement dont le libellé ne dit rien ne confirme pas un règlement sans moyen de paiement
		if($fqn !== NULL and $e['cPayment']->notEmpty() and $fqn === $e['cPayment']->first()['method']['fqn']) {

			$weight += 40;
			$reason->value(Suggestion::PAYMENT_METHOD, TRUE);

		}

		if($e instanceof \invoicing\Invoicing) {
			$amount = ($e->isIncomingFlow() ? 1 : -1) * abs($e['netPriceIncludingVat']);
		} else {
			$amount = $e['netPriceIncludingVat'];
		}

		// Indice de confiance
		$confidence = self::computeConfidence($reason, $eCashflow->getReconciliationMissing(), $amount);

		return [$weight, $reason, $confidence];
	}

	/**
	 * La référence d'un document se reconnaît dans le libellé d'un mouvement. Les justificatifs
	 * l'appliquent aussi à leurs propositions : leur indice suit la règle du rapprochement.
	 *
	 * Elle s'y lit écrite en entier, reconstituée par les mots et les nombres qui la composent
	 * (`scoreInvoiceReference()`), ou découpée par la banque en une année suivie de son numéro
	 * (`matchesYearAndNumber()`).
	 */
	public static function matchesReference(string $number, string $memo): bool {

		return (
			SuggestionInvoiceLib::scoreInvoiceReference($number, $memo) > 250 or
			($number !== '' and stripos($memo, $number) !== FALSE) or
			SuggestionInvoiceLib::matchesYearAndNumber($number, $memo)
		);

	}

	public static function matchesDate(string $date, string $dateCompared): bool {

		return abs((int)(\util\DateLib::interval($date, $dateCompared) / 60 / 60 / 24)) < 30;

	}

	public static function computeConfidence(\Set $reasonCalculated, float $casfhlowAmount, float $priceIncludingVat): int {

		$count = 0;
		foreach([Suggestion::THIRD_PARTY, Suggestion::REFERENCE] as $reason) {
			if($reasonCalculated->get() & $reason) {
				$count++;
			}
		}

		// Montant exact
		if($reasonCalculated->get() & Suggestion::AMOUNT) {
			if(self::isExactAmount($casfhlowAmount, $priceIncludingVat)) {
				$count++;
			}
		}

		if($reasonCalculated->get() & Suggestion::PAYMENT_METHOD) {
			$count++;
		}
		if($reasonCalculated->get() & Suggestion::DATE) {
			$count++;
		}

		// Correspondance exacte tiers + référence + montant
		if(
			$count < 4 and
			($reasonCalculated->get() & Suggestion::THIRD_PARTY) and
			($reasonCalculated->get() & Suggestion::REFERENCE) and
			($reasonCalculated->get() & Suggestion::AMOUNT) and
			self::isExactAmount($casfhlowAmount, $priceIncludingVat)
		) {
			$count = 4;
		}

		return $count;

	}

	public static function reconciliateCollection(\Collection $cSuggestion): void {

		foreach($cSuggestion as $eSuggestion) {

			$eSuggestion = self::getById($eSuggestion['id']);

			// On vérifie qu'elle n'a pas été invalidée depuis
			if($eSuggestion->notEmpty() and $eSuggestion['status'] === \preaccounting\Suggestion::WAITING) {
				self::reconciliate($eSuggestion);
			}
		}

	}

	/**
	 * Pose sur chaque proposition d'achat le règlement que son rapprochement reprendrait
	 * (`paymentRecorded`), que lit `Suggestion::acceptReconciliate()`. Les règlements des factures se
	 * lisent en une requête pour toute la collection.
	 */
	public static function preparePaymentRecorded(\Collection $cSuggestion): void {

		$cInvoicing = new \Collection();

		foreach($cSuggestion as $eSuggestion) {

			if($eSuggestion->isPurchase()) {
				$cInvoicing[$eSuggestion['invoicing']['id']] = $eSuggestion['invoicing'];
			}

		}

		$cPaymentByInvoicing = $cInvoicing->empty() ?
			new \Collection() :
			\payment\PaymentTransactionLib::getAllByElements(new \Collection(), new \Collection(), $cInvoicing)[\payment\Payment::INVOICING];

		foreach($cSuggestion as $eSuggestion) {

			if($eSuggestion->isPurchase() === FALSE) {
				$eSuggestion['paymentRecorded'] = new \payment\Payment();
				continue;
			}

			$eInvoicing = $eSuggestion['invoicing'];

			// Une facture sans règlement n'a pas d'entrée : une collection vide, et non NULL qui relirait ses règlements
			$cPayment = $cPaymentByInvoicing->offsetExists($eInvoicing['id']) ? $cPaymentByInvoicing[$eInvoicing['id']] : new \Collection();

			$eSuggestion['paymentRecorded'] = \bank\ReconciliationLib::getPaymentForSuggestion($eSuggestion, $eInvoicing, $eSuggestion['cashflow'], $cPayment);

		}

	}

	/**
	 * Rend FALSE, sans rien écrire, quand la proposition relue n'accepte plus d'être rapprochée : un mode
	 * qui ne paie pas un fournisseur a pu lui être appris depuis l'affichage
	 * (`updatePaymentMethodByCashflow()`). Elle reste alors en attente, et son mode se corrige à l'écran.
	 */
	public static function reconciliate(\preaccounting\Suggestion $eSuggestion): bool {

		Suggestion::model()->beginTransaction();

			Suggestion::model()->option('for-update');
			$eSuggestion = self::getById($eSuggestion['id']);

			if($eSuggestion->notEmpty()) {
				self::preparePaymentRecorded(new \Collection([$eSuggestion]));
			}

			if($eSuggestion->empty() or $eSuggestion->acceptReconciliate() === FALSE) {
				Suggestion::model()->commit();
				return FALSE;
			}

			$eReconciliation = \bank\ReconciliationLib::createForSuggestion($eSuggestion);

			self::invalidate($eSuggestion);

			// createForSuggestion() rend un élément vide quand l'opération ou le document n'accepte plus
			// d'être rapproché : la suggestion est alors invalidée sans qu'aucun rapprochement soit écrit.
			if($eReconciliation->notEmpty()) {

				\securing\LogLib::createByValues(\securing\LogSetting::EVENT_RECONCILIATE_DO, [
					'cashflow' => $eSuggestion['cashflow'],
					'reconciliation' => $eReconciliation,
				]);

			}

		Suggestion::model()->commit();

		return TRUE;

	}


	/**
	 * Reporte sur les suggestions en attente d'un mouvement le moyen que la déduction vient de lui
	 * apprendre. Une suggestion dont le moyen n'est plus celui que la déduction avait posé a été
	 * changée à l'écran, et garde ce choix.
	 *
	 * Écriture de masse, d'où le tableau de valeurs : un mouvement peut porter une suggestion par
	 * document candidat.
	 */
	public static function updatePaymentMethodByCashflow(\bank\Cashflow $eCashflow, ?int $methodIdBefore): void {

		Suggestion::model()
			->whereCashflow($eCashflow)
			->whereStatus(Suggestion::WAITING)
			->wherePaymentMethod($methodIdBefore)
			->update(['paymentMethod' => $eCashflow['suggestedMethod']]);

	}

	public static function resetByInvoice(\selling\Invoice $eInvoice): void {

		$cCashflow = Suggestion::model()
			->select(Suggestion::getSelection())
			->whereInvoice($eInvoice)
			->getCollection()
			->getColumnCollection('cashflow');

		foreach($cCashflow as $eCashflow) {

			self::resetBy($eCashflow, $eInvoice);

		}

	}

	public static function resetBy(\bank\Cashflow $eCashflow, \selling\Invoice|\invoicing\Invoicing $e): void {

		self::deleteBy($eCashflow, $e);

		$eStructure = \structure\Structure::getConnected();
		self::calculateForCashflow($eStructure, $eCashflow, TRUE);

	}

	public static function deleteBy(\bank\Cashflow $eCashflow, \selling\Invoice|\invoicing\Invoicing $e): void {

		$orCondition = [];
		if($eCashflow->notEmpty()) {
			$orCondition[] = 'cashflow = '.$eCashflow['id'];
		}
		if($e instanceof \selling\Invoice and $e->notEmpty()) {
			$orCondition[] = 'invoice = '.$e['id'];
		}
		if($e instanceof \invoicing\Invoicing and $e->notEmpty()) {
			$orCondition[] = 'invoicing = '.$e['id'];
		}

		if(empty($orCondition)) {
			return;
		}

		\preaccounting\Suggestion::model()
			->where(new \Sql(join(' OR ', $orCondition)))
			->whereStatus(\preaccounting\Suggestion::WAITING)
			->delete();

	}

	private static function invalidate(Suggestion $eSuggestionValidated): void {

		Suggestion::model()->beginTransaction();

			// Invalidation de toutes les suggestions de l'opération, de la facture, de la vente et du cashflow concernés (out)
			// Le document se lit selon la source : un élément vide se traduit en IS NULL, et filtrer sur celui que la
			// suggestion ne porte pas écarterait toutes les suggestions de l'autre source.
			// Les ids se lisent d'abord, sans verrou, et l'écriture se fait par eux : le document n'a pas d'index, et un
			// UPDATE sur ce filtre verrouillerait toute la table, dont la suggestion qu'un autre rapprochement tient déjà
			// sous verrou, d'où un deadlock entre deux rapprochements sans rapport.
			$ids = \preaccounting\Suggestion::model()
				->or(
					fn() => $this->whereCashflow($eSuggestionValidated['cashflow']),
					match($eSuggestionValidated['source']) {
						Suggestion::INVOICE => fn() => $this->whereInvoice($eSuggestionValidated['invoice']),
						Suggestion::INVOICING => fn() => $this->whereInvoicing($eSuggestionValidated['invoicing']),
					},
				)
				->whereStatus(\preaccounting\Suggestion::WAITING)
				->getColumn('id');

			// Écriture de masse, d'où le tableau de valeurs
			\preaccounting\Suggestion::model()
				->whereId('IN', $ids)
				->whereStatus(\preaccounting\Suggestion::WAITING)
				->update(['status' => \preaccounting\Suggestion::OUT]);

			// Enregistrement de la suggestion validée
			\preaccounting\Suggestion::model()->update($eSuggestionValidated, ['status' => \preaccounting\Suggestion::VALIDATED]);

		Suggestion::model()->commit();
	}

}
