<?php
namespace preaccounting;

/**
 * Les opérations bancaires que l'import du mois écrit d'après l'historique de la structure. Une opération
 * dont le libellé a déjà été attribué au moins HISTORY_MIN fois, et chaque fois à un seul et même compte
 * de charge, de produit ou d'immobilisation, reçoit l'écriture que le panneau d'attribution aurait écrite
 * (`bank/cashflow:doAllocate`). Les autres restent à attribuer, chacune avec sa raison.
 *
 * Le libellé se compare sans ses chiffres ni sa casse : une date, un numéro de prélèvement ou de carte
 * changent d'un mois à l'autre pour la même dépense.
 *
 * L'historique ne lit que les attributions faites depuis la banque, au panneau ou par cet import : une
 * écriture de vente, d'achat ou d'une reprise ne dit rien de ce que la structure fait d'un libellé.
 *
 * Un justificatif rattaché à l'opération ne donne jamais le compte, qui reste celui de l'historique. Il
 * tranche le taux quand l'historique en connaît plusieurs, et l'écriture prend sa base et sa TVA lues. Au
 * moindre écart avec l'opération ou avec l'historique, l'opération reste à attribuer : la source ne propose
 * que ce dont elle est sûre.
 *
 * À l'engagement, une dépense passe par sa facture avant son règlement. L'opération règle d'abord la facture
 * fournisseur ouverte qui l'attend (getSettlement()) : le compte et le tiers de cette ligne contre la banque,
 * puis le lettrage des deux. Sans facture ouverte, l'historique ne propose qu'une charge, et seulement pour
 * un tiers qui n'a jamais eu de facture : une facture arrivée après coup compterait la charge deux fois.
 * L'opération qui prélève une échéance d'un échéancier rattaché ne règle aucune facture ouverte : elle reste à
 * attribuer, et son échéance est enregistrée avec son règlement dans la saisie du justificatif. Le rejet de ce
 * prélèvement remet l'échéance au 401, et le prélèvement présenté de nouveau règle ce 401, sans seconde charge.
 */
class BankLib {

	const HISTORY_MIN = 3;

	// Pourquoi une opération reste à attribuer, dans l'ordre où elles se jugent
	const REASON_DECLINED = 'declined';
	const REASON_PROOF = 'proof';
	const REASON_HISTORY = 'history';
	const REASON_ACCOUNTS = 'accounts';
	const REASON_RATES = 'rates';
	const REASON_PROOF_SEVERAL = 'proof-several';
	const REASON_PROOF_SHARED = 'proof-shared';
	const REASON_PROOF_UNREAD = 'proof-unread';
	const REASON_PROOF_NATURE = 'proof-nature';
	const REASON_PROOF_DIRECTION = 'proof-direction';
	const REASON_PROOF_CURRENCY = 'proof-currency';
	const REASON_PROOF_THIRD_PARTY_MISSING = 'proof-third-party-missing';
	const REASON_PROOF_THIRD_PARTY = 'proof-third-party';
	const REASON_PROOF_AMOUNT = 'proof-amount';
	const REASON_PROOF_VAT_NONE = 'proof-vat-none';
	const REASON_PROOF_VAT_RATES = 'proof-vat-rates';
	const REASON_PROOF_VAT_TOTAL = 'proof-vat-total';
	const REASON_PROOF_VAT_AMOUNT = 'proof-vat-amount';
	const REASON_PROOF_VAT_RATE = 'proof-vat-rate';
	const REASON_FINANCIAL_YEAR = 'financial-year';
	const REASON_ACCOUNT = 'account';
	const REASON_REGISTER = 'register';
	const REASON_BREAKDOWN = 'breakdown';
	const REASON_ACCOUNT_INACTIVE = 'account-inactive';
	const REASON_ASSET = 'asset';
	const REASON_DISPOSAL = 'disposal';
	const REASON_LOAN = 'loan';
	const REASON_METHOD = 'method';
	const REASON_INVOICE_PAYMENTS = 'invoice-payments';
	const REASON_INVOICE_SEVERAL = 'invoice-several';
	const REASON_THIRD_PARTY_UNCERTAIN = 'third-party-uncertain';
	const REASON_THIRD_PARTY_INVOICE = 'third-party-invoice';
	const REASON_PROOF_INVOICE = 'proof-invoice';
	const REASON_PROOF_SCHEDULE = 'proof-schedule';
	const REASON_ACCRUAL_ACCOUNT = 'accrual-account';

	// Le rejet d'un prélèvement d'échéance, que le panneau d'attribution propose au 401 du fournisseur
	// (getAllocateOperations()) : hors de ACCRUAL, qui arrête la charge directe, puisque le panneau écrit ici
	const REASON_PROOF_SCHEDULE_REJECTION = 'proof-schedule-rejection';

	// L'échéance qu'un prélèvement règle est déjà prise par une opération rattachée avant lui
	// (getInstallmentStates()) : OPEN quand chaque prélèvement d'avant est rejeté et qu'un rejet a remis au
	// 401 du fournisseur une dette encore ouverte, que ce prélèvement règle ; TAKEN sinon
	const INSTALLMENT_OPEN = 'open';
	const INSTALLMENT_TAKEN = 'taken';

	// Hors de classify() : l'opération règle une facture ouverte (getChargeRefusal())
	const REASON_SETTLEMENT = 'settlement';

	// Les raisons que seul l'engagement pose (classify())
	const ACCRUAL = [
		self::REASON_INVOICE_PAYMENTS,
		self::REASON_INVOICE_SEVERAL,
		self::REASON_THIRD_PARTY_UNCERTAIN,
		self::REASON_THIRD_PARTY_INVOICE,
		self::REASON_PROOF_INVOICE,
		self::REASON_PROOF_SCHEDULE,
		self::REASON_ACCRUAL_ACCOUNT,
	];

	/**
	 * La clé qui rapproche deux libellés : sans chiffres, espaces réduits, en minuscules. La même règle que la
	 * mesure de couverture faite sur la copie de production, pour que le chiffre annoncé reste celui du produit.
	 */
	public static function normalizeMemo(?string $memo): string {

		if($memo === NULL) {
			return '';
		}

		return mb_strtolower(trim(preg_replace('/\s+/u', ' ', preg_replace('/[0-9]+/', ' ', $memo))));

	}

	/**
	 * L'historique des attributions, par libellé normalisé : combien d'opérations le portent, et pour chacune
	 * le compte de sa seule ligne hors banque et TVA, ou une clé vide quand elle en a plusieurs ou un compte
	 * d'une autre classe. Une seule opération qui ne se ramène pas à un compte suffit à ce que le libellé ne propose
	 * rien : l'utilisateur a déjà fait autre chose de ce libellé.
	 *
	 * @return array<string, array{count: int, accounts: array<string, int>, rates: array<string, array{vatRate: float, vatRule: ?string}>}>
	 */
	public static function getHistory(): array {

		$cOperationCashflow = \journal\OperationCashflow::model()
			->select([
				'cashflow',
				'operation' => ['accountNumber', 'accountLabel', 'vatRate', 'vatRule']
			])
			->or(
				fn() => $this->whereHash('LIKE', '%'.\journal\JournalSetting::HASH_LETTER_CASHFLOW),
				fn() => $this->whereHash('LIKE', '%'.\journal\JournalSetting::HASH_LETTER_BANK_HISTORY),
			)
			->getCollection();

		$lines = [];

		foreach($cOperationCashflow as $eOperationCashflow) {

			$eOperation = $eOperationCashflow['operation'];

			if(\account\AccountLabelLib::isFromClasses($eOperation['accountLabel'], [\account\AccountSetting::BANK_ACCOUNT_CLASS, (string)\account\AccountSetting::VAT_CLASS])) {
				continue;
			}

			$lines[$eOperationCashflow['cashflow']['id']][] = $eOperation;

		}

		if($lines === []) {
			return [];
		}

		$cCashflow = \bank\Cashflow::model()
			->select(['id', 'memo'])
			->whereId('IN', array_keys($lines))
			->whereStatus(\bank\Cashflow::ALLOCATED)
			->getCollection();

		$history = [];

		foreach($cCashflow as $eCashflow) {

			$memo = self::normalizeMemo($eCashflow['memo']);

			if($memo === '') {
				continue;
			}

			$history[$memo] ??= ['count' => 0, 'accounts' => [], 'rates' => []];
			$history[$memo]['count']++;

			$operations = $lines[$eCashflow['id']];
			$eOperation = first($operations);

			if(
				count($operations) === 1 and
				\account\AccountLabelLib::isFromClasses($eOperation['accountLabel'], [(string)\account\AccountSetting::CHARGE_ACCOUNT_CLASS, (string)\account\AccountSetting::PRODUCT_ACCOUNT_CLASS, (string)\account\AccountSetting::ASSET_GENERAL_CLASS])
			) {

				$history[$memo]['accounts'][$eOperation['accountNumber']] = ($history[$memo]['accounts'][$eOperation['accountNumber']] ?? 0) + 1;

				$rate = $eOperation['vatRate'].'|'.$eOperation['vatRule'];
				$history[$memo]['rates'][$rate] = ['vatRate' => (float)$eOperation['vatRate'], 'vatRule' => $eOperation['vatRule']];

			} else {
				// Une clé vide ne désigne aucun compte : elle compte comme un second compte
				$history[$memo]['accounts'][''] = ($history[$memo]['accounts'][''] ?? 0) + 1;
			}

		}

		return $history;

	}

	/**
	 * Les opérations bancaires de la période que la source prend, chacune avec `proposal` (le compte et le taux
	 * de son écriture) ou `reason` (pourquoi elle reste à attribuer). Une opération dont la banque attend autre
	 * chose n'est pas de la source, ni prête ni à attribuer : une suggestion de rapprochement, un rapprochement
	 * ou une écriture déjà rattachée disent qu'elle se règle ailleurs. Une opération sans compte bancaire, d'un
	 * import de relevé que la structure n'a pas fini, n'en est pas non plus : son écriture n'aurait pas de
	 * compte de banque à créditer ou débiter.
	 */
	public static function getCandidates(\structure\Structure $eStructure, string $from, string $to, array $history): \Collection {

		$cCashflow = \bank\Cashflow::model()
			->select(\bank\Cashflow::getSelection())
			->whereAccount('!=', NULL)
			->whereStatus(\bank\Cashflow::WAITING)
			->whereReconciliationStatus(NULL)
			->whereType('IN', [\bank\Cashflow::DEBIT, \bank\Cashflow::CREDIT])
			->whereDate('BETWEEN', new \Sql(\bank\Cashflow::model()->format($from).' AND '.\bank\Cashflow::model()->format($to)))
			->sort(['date' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(index: 'id');

		if($cCashflow->empty()) {
			return $cCashflow;
		}

		$suggested = Suggestion::model()
			->whereCashflow('IN', $cCashflow->getIds())
			->whereStatus(Suggestion::WAITING)
			->getColumn('cashflow')
			->getIds();

		$cCashflow = $cCashflow->find(fn($eCashflow) => (
			$eCashflow['cReconciliation']->empty() and
			$eCashflow['cOperationCashflow']->empty() and
			in_array($eCashflow['id'], $suggested) === FALSE
		));

		$cRegisterActive = \cash\RegisterLib::getActive();
		$proofs = self::getProofs($cCashflow);
		$invoices = self::getOpenInvoices($cCashflow, $proofs);

		foreach($cCashflow as $eCashflow) {
			self::classify($eStructure, $eCashflow, $history, $cRegisterActive, $proofs[$eCashflow['id']], $invoices);
		}

		return $cCashflow;

	}

	/**
	 * Ce que l'engagement lit pour régler une facture, une fois pour toutes les opérations de la page :
	 *
	 * - `cOperation` : les lignes fournisseur (401, 404) d'un exercice à l'engagement, ni lettrées ni d'un groupe
	 *   partiel, qui a déjà un règlement. Chacune porte `isSettleable`, et `invoiceHash`, le groupe de la facture, que
	 *   le lettrage reçoit. Une ligne qui ne se règle pas d'ici reste lue : elle dit qu'une facture attend ce montant ;
	 * - `cCashflowWaiting` : les opérations en attente d'un montant de ces lignes, qui pourraient régler la même ;
	 * - `thirdParties` : les tiers des opérations qui ont déjà eu une ligne fournisseur, dans n'importe quel exercice ;
	 * - `thirdPartiesCertain` : par opération, le tiers de son seul justificatif quand le SIREN ou le numéro de TVA
	 *   lus sont les siens, vide sinon ;
	 * - `installmentTaken`, `installmentRejected`, `installmentRejection` et `rivalsOwnInstallment` : ce que les
	 *   échéanciers rattachés disent des opérations (getInstallmentStates()).
	 *
	 * @param array<int, \Collection> $proofs par id d'opération (getProofs())
	 * @return array{cOperation: \Collection, cCashflowWaiting: \Collection, thirdParties: int[], thirdPartiesCertain: array<int, \thirdParty\ThirdParty>, installmentTaken: array<int, ?string>, installmentRejected: array<int, bool>, installmentRejection: array<int, \proof\Proof>, rivalsOwnInstallment: int[]}
	 */
	private static function getOpenInvoices(\Collection $cCashflow, array $proofs): array {

		$invoices = [
			'cOperation' => new \Collection(),
			'cCashflowWaiting' => new \Collection(),
			'thirdParties' => [],
			'thirdPartiesCertain' => [],
			'installmentTaken' => array_fill_keys($cCashflow->getIds(), NULL),
			'installmentRejected' => array_fill_keys($cCashflow->getIds(), FALSE),
			'installmentRejection' => array_fill_keys($cCashflow->getIds(), new \proof\Proof()),
			'rivalsOwnInstallment' => [],
		];

		$thirdParties = [];

		foreach($cCashflow as $eCashflow) {

			$cProof = $proofs[$eCashflow['id']];

			$invoices['thirdPartiesCertain'][$eCashflow['id']] = ($cProof->count() === 1) ? self::getProofThirdPartyCertain($cProof->first()) : new \thirdParty\ThirdParty();

			if($eCashflow['suggestedThirdParty']->notEmpty()) {
				$thirdParties[] = $eCashflow['suggestedThirdParty']['id'];
			}

			foreach($cProof as $eProof) {

				if($eProof['thirdParty']->notEmpty()) {
					$thirdParties[] = $eProof['thirdParty']['id'];
				}

			}

		}

		$cFinancialYear = \financialYear\FinancialYearLib::getOpenFinancialYears()->find(fn($e) => $e->isAccrualEnabled());

		if($cCashflow->empty() or $cFinancialYear->empty()) {
			return $invoices;
		}

		$classes = \journal\ThirdPartyBalanceLib::getClassesCondition(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASSES);

		$cOperation = \journal\Operation::model()
			->select(['id', 'hash', 'financialYear', 'accountNumber', 'accountLabel', 'thirdParty' => ['name'], 'document', 'documentDate', 'date', 'type', 'amount', 'isOpening'])
			->whereFinancialYear('IN', $cFinancialYear)
			->whereThirdParty('!=', NULL)
			->whereLetteredAt(NULL)
			->whereLettering(NULL)
			->where($classes)
			->getCollection();

		self::prepareInvoices($cOperation, $cFinancialYear, $classes);

		$invoices['cOperation'] = $cOperation;

		// Une facture se règle par un débit, un avoir par un crédit : le montant attendu porte le signe de l'opération
		$amounts = [];

		foreach($cOperation as $eOperation) {
			$amounts[] = match($eOperation['type']) {
				\journal\Operation::CREDIT => -1 * $eOperation['amount'],
				\journal\Operation::DEBIT => $eOperation['amount'],
			};
		}

		if($amounts !== []) {

			$invoices['cCashflowWaiting'] = \bank\Cashflow::model()
				->select(['id', 'type', 'amount', 'date', 'suggestedThirdParty'])
				->whereStatus(\bank\Cashflow::WAITING)
				->whereReconciliationStatus(NULL)
				->whereAmount('IN', array_values(array_unique($amounts)))
				->whereDate('BETWEEN', new \Sql(\bank\Cashflow::model()->format(min($cFinancialYear->getColumn('startDate'))).' AND '.\bank\Cashflow::model()->format(max($cFinancialYear->getColumn('endDate')))))
				->getCollection();

		}

		if($thirdParties !== []) {

			// Bornée aux exercices, tous et non les seuls ouverts, par leur liste écrite : elle fait lire l'index
			// (financialYear, thirdParty) en plage, là où MySQL résout une sous-requête en jointure sur toute la table
			$invoices['thirdParties'] = \journal\Operation::model()
				->select(['thirdParty'])
				->whereFinancialYear('IN', \financialYear\FinancialYearLib::getAll()->getIds())
				->whereThirdParty('IN', array_values(array_unique($thirdParties)))
				->where($classes)
				->group('thirdParty')
				->getCollection()
				->getColumnCollection('thirdParty')
				->getIds();

		}

		return self::getInstallmentStates($cCashflow, $proofs, $invoices) + $invoices;

	}

	/**
	 * Ce que les échéanciers rattachés disent des opérations, lu une fois pour la page, en trois requêtes
	 * au plus, chacune sautée sur une liste vide :
	 *
	 * - `installmentTaken` : par opération de la page qui règle une échéance, NULL quand aucune opération
	 *   rattachée avant elle ne la règle, INSTALLMENT_OPEN ou INSTALLMENT_TAKEN sinon. Un prélèvement rejeté
	 *   puis présenté de nouveau règle la dette que le rejet a remise au 401 (décidé le 2026-11-27), jamais
	 *   une seconde charge ;
	 * - `installmentRejected` : par opération de la page dont l'échéance est déjà réglée, vrai quand les prélèvements
	 *   d'avant de cette échéance ont des rejets, et qu'ils sont tous écrits ;
	 * - `installmentRejection` : par opération de la page, l'échéancier dont elle rejette un prélèvement
	 *   (`SuggestionLib::getInstallmentRejections()`), vide sinon ;
	 * - `rivalsOwnInstallment` : les opérations de `cCashflowWaiting` qui règlent une échéance qu'aucune autre
	 *   ne règle avant elles. Elles s'écrivent par leur échéancier, jamais par getSettlement(), et ne sont la
	 *   rivale d'aucune.
	 *
	 * @param array<int, \Collection> $proofs par id d'opération (getProofs())
	 * @return array{installmentTaken: array<int, ?string>, installmentRejected: array<int, bool>, installmentRejection: array<int, \proof\Proof>, rivalsOwnInstallment: int[]}
	 */
	private static function getInstallmentStates(\Collection $cCashflow, array $proofs, array $invoices): array {

		$pageIds = $cCashflow->getIds();

		$states = [
			'installmentTaken' => $invoices['installmentTaken'],
			'installmentRejected' => $invoices['installmentRejected'],
			'installmentRejection' => $invoices['installmentRejection'],
			'rivalsOwnInstallment' => [],
		];

		// Les échéanciers rattachés à chaque opération, ceux de la page lus par getProofs()
		$schedules = [];

		foreach($pageIds as $cashflowId) {
			foreach($proofs[$cashflowId] as $eProof) {
				if($eProof->isPaymentSchedule()) {
					$schedules[$cashflowId][] = $eProof;
				}
			}
		}

		$waitingIds = array_values(array_diff($invoices['cCashflowWaiting']->getIds(), $pageIds));

		if($waitingIds !== []) {

			// La sélection de getProofs() que getInstallmentIndex() lit (`CandidateLib::getSign()`, `Proof::getInstallments()`)
			$cProofCashflow = \proof\Cashflow::model()
				->select(['cashflow', 'proof' => ['reading', 'edited', 'direction', 'nature', 'amount', 'installments']])
				->whereCashflow('IN', $waitingIds)
				->getCollection();

			foreach($cProofCashflow as $eProofCashflow) {
				if($eProofCashflow['proof']->isPaymentSchedule()) {
					$schedules[$eProofCashflow['cashflow']['id']][] = $eProofCashflow['proof'];
				}
			}

		}

		if($schedules === []) {
			return $states;
		}

		$proofsSchedule = [];

		foreach($schedules as $proofsLinked) {
			foreach($proofsLinked as $eProof) {
				$proofsSchedule[$eProof['id']] = $eProof;
			}
		}

		$ccCashflowLinked = \proof\Cashflow::model()
			->select(['id', 'proof', 'cashflow' => ['date', 'amount', 'type', 'status']])
			->whereProof('IN', array_keys($proofsSchedule))
			->getCollection(index: ['proof', 'id']);

		// Les opérations rattachées à chaque échéancier, par id d'opération
		$linked = [];
		$rejections = [];
		$rejectionsAllocated = [];

		foreach($proofsSchedule as $proofId => $eProof) {

			// Chaque échéancier vient d'un lien que L2 relit, donc L2 rend toujours ses liens
			foreach($ccCashflowLinked[$proofId] as $eCashflowLinked) {
				$linked[$proofId][$eCashflowLinked['cashflow']['id']] = $eCashflowLinked['cashflow'];
			}

			$rejections[$proofId] = \proof\SuggestionLib::getInstallmentRejections($eProof, $ccCashflowLinked[$proofId]);

			foreach(array_keys($rejections[$proofId]) as $rejectionId) {
				if($linked[$proofId][$rejectionId]['status'] === \bank\Cashflow::ALLOCATED) {
					$rejectionsAllocated[] = $rejectionId;
				}
			}

		}

		// Un rejet écrit a remis sa dette au 401 du fournisseur : elle reste ouverte tant que l'une de ses lignes est
		// lue par getOpenInvoices(), qui ne garde que les lignes ni lettrées ni d'un groupe partiel
		$rejectionsOpen = [];

		if($rejectionsAllocated !== []) {

			$operationsOpen = $invoices['cOperation']->getIds();

			$cOperationCashflow = \journal\OperationCashflow::model()
				->select(['cashflow', 'operation'])
				->whereCashflow('IN', $rejectionsAllocated)
				->getCollection();

			foreach($cOperationCashflow as $eOperationCashflow) {
				if(in_array($eOperationCashflow['operation']['id'], $operationsOpen, TRUE)) {
					$rejectionsOpen[] = $eOperationCashflow['cashflow']['id'];
				}
			}

		}

		foreach($schedules as $cashflowId => $proofsLinked) {

			foreach($proofsLinked as $eProof) {

				$eCashflow = $linked[$eProof['id']][$cashflowId];

				if(array_key_exists($cashflowId, $rejections[$eProof['id']])) {

					if(in_array($cashflowId, $pageIds, TRUE) and $eProof['thirdParty']->notEmpty()) {
						$states['installmentRejection'][$cashflowId] = $eProof;
					}

					break;

				}

				$index = \proof\SuggestionLib::getInstallmentIndex($eProof, $eCashflow['date'], $eCashflow['amount']);

				if($index === NULL) {
					continue;
				}

				$before = self::getInstallmentDebitsBefore($eProof, $eCashflow, $index, $linked[$eProof['id']]);
				$state = self::getInstallmentState($before, $rejections[$eProof['id']], $rejectionsOpen);

				if(in_array($cashflowId, $pageIds, TRUE)) {

					$rejectionsBefore = array_keys(array_intersect($rejections[$eProof['id']], $before));

					$states['installmentTaken'][$cashflowId] = $state;
					$states['installmentRejected'][$cashflowId] = ($rejectionsBefore !== [] and array_diff($rejectionsBefore, $rejectionsAllocated) === []);

				}

				if($state === NULL) {
					$states['rivalsOwnInstallment'][] = $cashflowId;
				}

				break;

			}

		}

		return $states;

	}

	/**
	 * Les prélèvements rattachés à l'échéancier qui règlent l'échéance `$index` avant `$eCashflow`, dans l'ordre
	 * (date, id) de `proof\WritingLib::getInstallmentCashflow()`.
	 *
	 * @param array<int, \bank\Cashflow> $linked les opérations rattachées à l'échéancier, par id
	 * @return int[]
	 */
	private static function getInstallmentDebitsBefore(\proof\Proof $eProof, \bank\Cashflow $eCashflow, int $index, array $linked): array {

		$before = [];

		foreach($linked as $eCashflowBefore) {

			if(
				$eCashflowBefore['type'] === \bank\Cashflow::DEBIT and
				[$eCashflowBefore['date'], $eCashflowBefore['id']] < [$eCashflow['date'], $eCashflow['id']] and
				\proof\SuggestionLib::getInstallmentIndex($eProof, $eCashflowBefore['date'], $eCashflowBefore['amount']) === $index
			) {
				$before[] = $eCashflowBefore['id'];
			}

		}

		return $before;

	}

	/**
	 * L'état d'une échéance d'après les prélèvements `$before` qui la règlent déjà (getInstallmentDebitsBefore()) :
	 * NULL quand il n'y en a aucun. INSTALLMENT_OPEN quand chacun est rejeté et qu'un de leurs rejets a laissé sa
	 * dette ouverte au 401, INSTALLMENT_TAKEN sinon : un débit en double, un rejet seulement rattaché, ou une
	 * dette remise déjà réglée.
	 *
	 * @param int[] $before
	 * @param array<int, int> $rejections l'id du prélèvement rejeté, par id du rejet
	 * @param int[] $rejectionsOpen les rejets dont la dette est encore ouverte
	 */
	private static function getInstallmentState(array $before, array $rejections, array $rejectionsOpen): ?string {

		if($before === []) {
			return NULL;
		}

		$rejected = array_intersect($rejections, $before);

		if(count($rejected) === count($before) and array_intersect(array_keys($rejected), $rejectionsOpen) !== []) {
			return self::INSTALLMENT_OPEN;
		}

		return self::INSTALLMENT_TAKEN;

	}

	/**
	 * Le tiers d'un justificatif quand ce qu'il a lu l'identifie : son SIREN, ou son numéro de TVA lu comme
	 * celui de la fiche (`proof\ReadLib::getVatNumber()`). Un tiers reconnu par son seul nom reste incertain.
	 */
	private static function getProofThirdPartyCertain(\proof\Proof $eProof): \thirdParty\ThirdParty {

		$eThirdParty = $eProof['thirdParty'];

		if($eThirdParty->empty()) {
			return new \thirdParty\ThirdParty();
		}

		$isSiren = ($eProof['siren'] !== NULL and $eThirdParty['siren'] === $eProof['siren']);
		$isVatNumber = ($eProof['vatNumber'] !== NULL and \proof\ReadLib::getVatNumber($eThirdParty['vatNumber']) === $eProof['vatNumber']);

		return ($isSiren or $isVatNumber) ? $eThirdParty : new \thirdParty\ThirdParty();

	}

	/**
	 * Pose `isSettleable`, `invoiceHash` et l'exercice de ce groupe, `eFinancialYearInvoice`, sur chaque ligne
	 * ouverte. Une facture électronique reçue (lettre f) se règle par la source des factures reçues, qui écrit et
	 * lettre elle-même son règlement : réglée ici aussi, elle le serait deux fois.
	 *
	 * Un à-nouveau porte le groupe de toute l'ouverture, que le lettrage ne doit jamais recevoir : il réunirait
	 * chaque fournisseur qui y a une facture et un avoir. Il se lettre par le groupe de sa ligne d'origine, que
	 * `LetteringLib::letterSettled()` retrouve par compte, tiers et pièce (`LetteringLib::getOpeningKey()`). Il ne
	 * se règle donc pas sans pièce, ni quand sa ligne d'origine n'est pas seule sous cette clé (le lettrage les
	 * réunirait toutes), ni quand elle est une facture électronique, ni quand elle porte une lettre : l'ouverture
	 * reporte la ligne d'un groupe partiel sans sa lettre et pour son montant entier, à côté de son règlement.
	 */
	private static function prepareInvoices(\Collection $cOperation, \Collection $cFinancialYear, string $classes): void {

		$cOperationOpening = $cOperation->find(fn($eOperation) => $eOperation['isOpening'] and $eOperation['document'] !== NULL);

		$origins = [];

		if($cOperationOpening->notEmpty()) {

			$previous = [];

			foreach($cFinancialYear as $eFinancialYear) {

				$eFinancialYearPrevious = \financialYear\FinancialYearLib::getPreviousFinancialYear($eFinancialYear);

				if($eFinancialYearPrevious->notEmpty()) {
					$previous[$eFinancialYearPrevious['id']] = $eFinancialYear['id'];
				}

			}

			if($previous !== []) {

				$cOperationOrigin = \journal\Operation::model()
					->select(['hash', 'financialYear', 'accountLabel', 'thirdParty', 'document', 'lettering'])
					->whereFinancialYear('IN', array_keys($previous))
					->whereIsOpening(FALSE)
					->whereDocument('IN', array_values(array_unique($cOperationOpening->getColumn('document'))))
					->where($classes)
					->getCollection();

				foreach($cOperationOrigin as $eOperationOrigin) {
					$origins[$previous[$eOperationOrigin['financialYear']['id']].'-'.\journal\LetteringLib::getOpeningKey($eOperationOrigin)][] = $eOperationOrigin;
				}

			}

		}

		foreach($cOperation as $eOperation) {

			if($eOperation['isOpening'] === FALSE) {
				$eOperation['invoiceHash'] = $eOperation['hash'];
				$eOperation['eFinancialYearInvoice'] = $eOperation['financialYear'];
				$eOperation['isSettleable'] = (str_ends_with($eOperation['hash'], \journal\JournalSetting::HASH_LETTER_IMPORT_SELLING) === FALSE);
				continue;
			}

			$operationsOrigin = ($eOperation['document'] === NULL) ? [] : ($origins[$eOperation['financialYear']['id'].'-'.\journal\LetteringLib::getOpeningKey($eOperation)] ?? []);

			if(count($operationsOrigin) === 1) {

				$eOperationOrigin = $operationsOrigin[0];

				$eOperation['invoiceHash'] = $eOperationOrigin['hash'];
				$eOperation['eFinancialYearInvoice'] = $eOperationOrigin['financialYear'];
				$eOperation['isSettleable'] = (
					$eOperationOrigin['lettering'] === NULL and
					str_ends_with($eOperationOrigin['hash'], \journal\JournalSetting::HASH_LETTER_IMPORT_SELLING) === FALSE
				);

			} else {
				$eOperation['invoiceHash'] = NULL;
				$eOperation['eFinancialYearInvoice'] = new \financialYear\FinancialYear();
				$eOperation['isSettleable'] = FALSE;
			}

		}

	}

	/**
	 * Les justificatifs rattachés à chaque opération, chacun avec `cashflows`, le nombre d'opérations qui le
	 * portent. Une proposition de rattachement ne compte pas : seul un rattachement dit que la structure a reconnu
	 * la pièce. Aucun n'est à la corbeille, qui refuse un justificatif rattaché.
	 *
	 * @return array<int, \Collection> par id d'opération
	 */
	private static function getProofs(\Collection $cCashflow): array {

		$proofs = [];

		foreach($cCashflow->getIds() as $cashflowId) {
			$proofs[$cashflowId] = new \Collection();
		}

		$cProofCashflow = \proof\Cashflow::model()
			->select([
				'cashflow',
				'proof' => [
					'reading', 'edited', 'direction', 'nature', 'number', 'amount', 'vatByRate', 'installments', 'currency', 'siren', 'vatNumber',
					'thirdParty' => \thirdParty\ThirdPartyElement::getSelection()
				]
			])
			->whereCashflow('IN', $cCashflow->getIds())
			->getCollection();

		if($cProofCashflow->empty()) {
			return $proofs;
		}

		$cashflowsByProof = \proof\Cashflow::model()
			->select(['proof', 'count' => new \Sql('COUNT(*)', 'int')])
			->whereProof('IN', $cProofCashflow->getColumnCollection('proof')->getIds())
			->group('proof')
			->getCollection(NULL, NULL, 'proof')
			->getArrayCopy();

		foreach($cProofCashflow as $eProofCashflow) {

			$eProof = $eProofCashflow['proof'];
			$eProof['cashflows'] = $cashflowsByProof[$eProof['id']]['count'];

			$proofs[$eProofCashflow['cashflow']['id']][$eProof['id']] = $eProof;

		}

		return $proofs;

	}

	/**
	 * Pose `proposal` et `reason` sur une opération. Les gardes reprennent ce que l'écriture refuserait
	 * (`journal\Operation::properties()`, compte absent du plan, tenu par un cahier ou à ventiler) et ce que
	 * le panneau fait en plus d'écrire : demander un moyen de paiement, un traitement pour un justificatif
	 * manquant, la fiche d'une immobilisation ou sa cession, et partager une échéance d'emprunt. Le justificatif
	 * rattaché se juge après l'historique, qui seul désigne le compte (getProofReason()).
	 */
	private static function classify(\structure\Structure $eStructure, \bank\Cashflow $eCashflow, array $history, \Collection $cRegisterActive, \Collection $cProof, array $invoices): void {

		$eCashflow['proposal'] = NULL;
		$eCashflow['reason'] = NULL;
		$eCashflow['installmentTaken'] = NULL;
		$eCashflow['installmentRejected'] = FALSE;

		// La liste des exercices ouverts est gardée par structure : une page de plusieurs centaines d'opérations
		// ne la relit pas à chacune
		$eFinancialYear = \financialYear\FinancialYearLib::getOpenFinancialYears()->find(
			fn($e) => $eCashflow['date'] >= $e['startDate'] and $eCashflow['date'] <= $e['endDate'],
			limit: 1,
			default: new \financialYear\FinancialYear()
		);

		$isAccrual = ($eFinancialYear->notEmpty() and $eFinancialYear->isAccrualEnabled());

		// L'opération qui règle une échéance d'un échéancier rattaché se règle par lui, à la place de toute
		// facture ouverte au même montant, la première échéance comme les suivantes
		$isSchedule = ($isAccrual and self::hasScheduleProof($eCashflow, $cProof));

		if($isAccrual) {
			$eCashflow['installmentTaken'] = $invoices['installmentTaken'][$eCashflow['id']];
			$eCashflow['installmentRejected'] = $invoices['installmentRejected'][$eCashflow['id']];
		}

		// Une échéance dont le prélèvement d'avant a été rejeté règle la dette que le rejet a remise au 401 ; sans
		// règlement trouvé, l'échéance reste prise et l'opération à attribuer (`else if($isSchedule)`), sans charge
		$settlement = ($isAccrual and ($isSchedule === FALSE or $eCashflow['installmentTaken'] === self::INSTALLMENT_OPEN))
			? self::getSettlement($eCashflow, $eFinancialYear, $invoices)
			: NULL;

		if($settlement !== NULL and $settlement['reason'] === NULL) {
			self::classifySettlement($eCashflow, $eFinancialYear, $settlement['eOperation']);
			return;
		}

		$memo = self::normalizeMemo($eCashflow['memo']);
		$historyMemo = $history[$memo] ?? ['count' => 0, 'accounts' => [], 'rates' => []];

		$reason = NULL;

		if($eCashflow['declined']) {
			$reason = self::REASON_DECLINED;
		} else if($settlement !== NULL) {
			$reason = $settlement['reason'];
		} else if($eCashflow['type'] === \bank\Cashflow::DEBIT and $eCashflow['proofStatus'] === \bank\Cashflow::MISSING) {
			$reason = self::REASON_PROOF;
		} else if($isAccrual and self::hasInvoiceProof($cProof)) {
			// Sans facture ouverte à régler, une facture rattachée ferait de la charge directe un doublon de celle
			// qu'on saisira pour elle
			$reason = self::REASON_PROOF_INVOICE;
		} else if($isSchedule) {
			// À l'engagement, l'échéance prélevée passe par le 401 du fournisseur, avec son règlement, dans la saisie
			// du justificatif (arbitrage Q3 du 2026-11-27) : l'import n'écrit pas ce 401, et la charge directe qu'il
			// écrirait le contournerait, même sur un compte que l'historique du libellé désigne
			$reason = self::REASON_PROOF_SCHEDULE;
		} else if($isAccrual and $invoices['installmentRejection'][$eCashflow['id']]->notEmpty()) {
			// Avant le tiers déjà facturé, que le fournisseur de l'échéancier est dès sa première échéance écrite : le
			// rejet remet sa dette au 401, sans charge ni produit
			$reason = self::REASON_PROOF_SCHEDULE_REJECTION;
		} else if($isAccrual and self::hasInvoicedThirdParty($eCashflow, $cProof, $invoices)) {
			$reason = self::REASON_THIRD_PARTY_INVOICE;
		} else if($memo === '') {
			$reason = self::REASON_HISTORY;
		} else if(count($historyMemo['accounts']) > 1 or array_key_exists('', $historyMemo['accounts'])) {
			// Avant le compte des opérations : un historique court qui hésite entre deux comptes ne désigne aucun
			// compte, et l'écran le dit plutôt que de dire qu'il est court
			$reason = self::REASON_ACCOUNTS;
		} else if($historyMemo['count'] < self::HISTORY_MIN) {
			$reason = self::REASON_HISTORY;
		} else if(count($historyMemo['rates']) > 1 and $cProof->empty()) {
			// Un justificatif rattaché tranche entre les taux de l'historique
			$reason = self::REASON_RATES;
		}

		// Le compte que l'historique désigne, montré même quand une raison l'arrête : le panneau d'attribution le
		// reprend, sauf derrière une raison de l'engagement (getAllocateOperations())
		if(count($historyMemo['accounts']) === 1 and array_key_exists('', $historyMemo['accounts']) === FALSE) {

			$accountNumber = (string)array_key_first($historyMemo['accounts']);

			$eCashflow['proposal'] = [
				'accountNumber' => $accountNumber,
				'count' => $historyMemo['count'],
				'eFinancialYear' => $eFinancialYear,
				'eAccount' => $eFinancialYear->empty() ? new \account\Account() : \account\AccountLib::askByClass($accountNumber, $eFinancialYear),
				'eProof' => new \proof\Proof(),
				'eThirdParty' => $eCashflow['suggestedThirdParty'],
				'eOperationInvoice' => new \journal\Operation(),
			] + first($historyMemo['rates']);

		}

		if($reason === NULL and $cProof->notEmpty()) {

			$reason = self::getProofReason($eStructure, $eCashflow, $cProof, $historyMemo['rates']);

			if($reason === NULL) {

				$eProof = $cProof->first();

				$eCashflow['proposal']['eProof'] = $eProof;
				$eCashflow['proposal']['eThirdParty'] = $eProof['thirdParty'];

				if(\structure\ConfigurationLib::getConfigurationForDate($eStructure, 'hasVat', $eCashflow['date'])) {
					$eCashflow['proposal'] = self::getProofRates($eProof, $historyMemo['rates'])[0] + $eCashflow['proposal'];
				}

			}

		}

		if($reason === NULL) {

			$eAccount = $eCashflow['proposal']['eAccount'];

			if($eCashflow['proposal']['eFinancialYear']->empty()) {
				$reason = self::REASON_FINANCIAL_YEAR;
			} else if($eAccount->empty()) {
				$reason = self::REASON_ACCOUNT;
			} else if($eAccount['status'] !== \account\Account::ACTIVE) {
				$reason = self::REASON_ACCOUNT_INACTIVE;
			} else if(
				$isAccrual and
				\account\AccountLabelLib::isFromClass($eCashflow['proposal']['accountNumber'], (string)\account\AccountSetting::CHARGE_ACCOUNT_CLASS) === FALSE
			) {
				// À l'engagement, seule une charge se propose : une vente ou une immobilisation y naît de sa facture,
				// que la banque ne fait que régler, et l'historique ne retient que les classes 6, 7 et 2
				$reason = self::REASON_ACCRUAL_ACCOUNT;
			} else if(\account\AccountLabelLib::isFromClass($eCashflow['proposal']['accountNumber'], (string)\account\AccountSetting::ASSET_GENERAL_CLASS)) {
				$reason = self::REASON_ASSET;
			} else if(\asset\AssetLib::isDisposalProduct($eCashflow['proposal']['accountNumber'])) {
				$reason = self::REASON_DISPOSAL;
			} else if(\cash\RegisterLib::findByAccountNumber($cRegisterActive, \account\AccountLabelLib::pad($eCashflow['proposal']['accountNumber']), new \cash\Register())->notEmpty()) {
				$reason = self::REASON_REGISTER;
			} else if(\account\SaleBreakdownLib::isRefusedForJournal($eCashflow['proposal']['eFinancialYear'], $eCashflow['proposal']['accountNumber'])) {
				$reason = self::REASON_BREAKDOWN;
			} else if($eCashflow['suggestedMethod']->empty()) {
				$reason = self::REASON_METHOD;
			} else if(
				\loan\LoanSetting::isActive($eStructure) and
				\loan\DueLib::getByCashflow($eCashflow, abs($eCashflow['amount']), $eCashflow['proposal']['eFinancialYear']) !== []
			) {
				// En dernier parce que c'est la seule garde qui lit la base : une échéance reconnue se partage entre
				// capital, intérêts et assurance au panneau, quel que soit le compte que l'historique a retenu
				$reason = self::REASON_LOAN;
			}

		}

		$eCashflow['reason'] = $reason;

	}

	/**
	 * La facture ouverte que l'opération règle, ou pourquoi elle n'en règle aucune. NULL quand aucune facture
	 * n'attend ce montant pour un tiers certain : l'opération suit alors la règle de la charge directe.
	 *
	 * Le tiers est certain quand le justificatif rattaché le reconnaît par son SIREN ou son numéro de TVA,
	 * ou, à défaut, quand le tiers suggéré par la banque est seul à avoir une facture ouverte de ce montant.
	 * Un nom seul ne suffit pas : régler la facture d'un homonyme lettrerait une dette qui reste due.
	 *
	 * La facture se règle quand elle est seule chez ce tiers au centime, datée au plus tard du jour de
	 * l'opération, et qu'aucune autre opération en attente ne pourrait la régler : deux prélèvements du même
	 * montant pour une facture laissent à l'utilisateur le choix de celui qui la règle.
	 *
	 * @return array{reason: ?string, eOperation: \journal\Operation}|null
	 */
	private static function getSettlement(\bank\Cashflow $eCashflow, \financialYear\FinancialYear $eFinancialYear, array $invoices): ?array {

		$cents = self::getCents(abs($eCashflow['amount']));

		// Un débit règle une facture, inscrite au crédit du fournisseur ; un crédit rembourse un avoir, inscrit au débit
		$type = match($eCashflow['type']) {
			\bank\Cashflow::DEBIT => \journal\Operation::CREDIT,
			\bank\Cashflow::CREDIT => \journal\Operation::DEBIT,
		};

		$cOperation = $invoices['cOperation']->find(fn($eOperation) => (
			$eOperation['financialYear']->is($eFinancialYear) and
			$eOperation['type'] === $type and
			self::getCents($eOperation['amount']) === $cents and
			$eOperation['date'] <= $eCashflow['date']
		));

		if($cOperation->empty()) {
			return NULL;
		}

		$eThirdPartyProof = $invoices['thirdPartiesCertain'][$eCashflow['id']];
		$eThirdPartySuggested = $eCashflow['suggestedThirdParty'];

		if($eThirdPartyProof->notEmpty()) {

			if($eThirdPartySuggested->notEmpty() and $eThirdPartySuggested->is($eThirdPartyProof) === FALSE) {
				return ['reason' => self::REASON_THIRD_PARTY_UNCERTAIN, 'eOperation' => new \journal\Operation()];
			}

			$eThirdParty = $eThirdPartyProof;

		} else {

			$hasSettleable = $cOperation->find(fn($eOperation) => $eOperation['isSettleable'])->notEmpty();

			if($eThirdPartySuggested->empty()) {
				return $hasSettleable ? ['reason' => self::REASON_THIRD_PARTY_UNCERTAIN, 'eOperation' => new \journal\Operation()] : NULL;
			}

			$hasOther = $cOperation->find(fn($eOperation) => $eOperation['thirdParty']->is($eThirdPartySuggested) === FALSE)->notEmpty();

			if($hasOther) {
				return $hasSettleable ? ['reason' => self::REASON_THIRD_PARTY_UNCERTAIN, 'eOperation' => new \journal\Operation()] : NULL;
			}

			$eThirdParty = $eThirdPartySuggested;

		}

		$cOperationThirdParty = $cOperation->find(fn($eOperation) => $eOperation['thirdParty']->is($eThirdParty));

		if($cOperationThirdParty->empty()) {
			return NULL;
		}

		$cOperationSettleable = $cOperationThirdParty->find(fn($eOperation) => $eOperation['isSettleable']);

		if($cOperationSettleable->empty()) {
			// Une facture électronique reçue se règle par la source des factures reçues
			return ['reason' => self::REASON_THIRD_PARTY_INVOICE, 'eOperation' => new \journal\Operation()];
		}

		if($cOperationSettleable->count() > 1) {
			return ['reason' => self::REASON_INVOICE_SEVERAL, 'eOperation' => new \journal\Operation()];
		}

		$eOperation = $cOperationSettleable->first();

		// Une opération sans tiers suggéré compte : un justificatif rattaché après coup peut lui en donner un. Celle
		// qui règle sa propre échéance s'écrit par son échéancier, et ne règle jamais cette facture
		$cCashflowRival = $invoices['cCashflowWaiting']->find(fn($eCashflowWaiting) => (
			$eCashflowWaiting->is($eCashflow) === FALSE and
			in_array($eCashflowWaiting['id'], $invoices['rivalsOwnInstallment'], TRUE) === FALSE and
			$eCashflowWaiting['type'] === $eCashflow['type'] and
			self::getCents(abs($eCashflowWaiting['amount'])) === $cents and
			$eCashflowWaiting['date'] >= $eOperation['date'] and
			$eCashflowWaiting['date'] <= $eFinancialYear['endDate'] and
			($eCashflowWaiting['suggestedThirdParty']->empty() or $eCashflowWaiting['suggestedThirdParty']->is($eThirdParty))
		));

		if($cCashflowRival->notEmpty()) {
			return ['reason' => self::REASON_INVOICE_PAYMENTS, 'eOperation' => new \journal\Operation()];
		}

		return ['reason' => NULL, 'eOperation' => $eOperation];

	}

	/**
	 * Pose la proposition d'une opération qui règle une facture ouverte : le compte, le tiers et la pièce de la
	 * facture contre la banque, sans TVA, que la facture porte déjà. Les gardes d'un compte de charge ne la
	 * regardent pas, ni celle du justificatif manquant : la facture est la pièce du règlement.
	 */
	private static function classifySettlement(\bank\Cashflow $eCashflow, \financialYear\FinancialYear $eFinancialYear, \journal\Operation $eOperationInvoice): void {

		$eAccount = \account\AccountLib::askByClass($eOperationInvoice['accountNumber'], $eFinancialYear);

		$eCashflow['proposal'] = [
			'accountNumber' => $eOperationInvoice['accountNumber'],
			'count' => 0,
			'eFinancialYear' => $eFinancialYear,
			'eAccount' => $eAccount,
			'eProof' => new \proof\Proof(),
			'eThirdParty' => $eOperationInvoice['thirdParty'],
			'eOperationInvoice' => $eOperationInvoice,
			'vatRate' => 0.0,
			'vatRule' => NULL,
		];

		if($eCashflow['declined']) {
			$eCashflow['reason'] = self::REASON_DECLINED;
		} else if($eAccount->empty()) {
			$eCashflow['reason'] = self::REASON_ACCOUNT;
		} else if($eAccount['status'] !== \account\Account::ACTIVE) {
			$eCashflow['reason'] = self::REASON_ACCOUNT_INACTIVE;
		} else if($eCashflow['suggestedMethod']->empty()) {
			$eCashflow['reason'] = self::REASON_METHOD;
		}

	}

	/**
	 * Un justificatif rattaché qui est une facture ou un avoir : à l'engagement, il appelle sa saisie au journal
	 * des achats, que la charge directe doublerait.
	 */
	private static function hasInvoiceProof(\Collection $cProof): bool {

		return $cProof->find(fn($eProof) => self::isInvoiceProof($eProof))->notEmpty();

	}

	/**
	 * Un échéancier rattaché dont l'opération règle une échéance (`SuggestionLib::getInstallmentIndex()`) : à
	 * l'engagement, l'échéance s'écrit au 401 de son fournisseur avant que l'opération ne la règle. Une
	 * opération qui ne règle aucune échéance reste une charge directe (décidé le 2026-11-27).
	 */
	private static function hasScheduleProof(\bank\Cashflow $eCashflow, \Collection $cProof): bool {

		return $cProof->find(fn($eProof) => (
			$eProof->isPaymentSchedule() and
			\proof\SuggestionLib::getInstallmentIndex($eProof, $eCashflow['date'], $eCashflow['amount']) !== NULL
		))->notEmpty();

	}

	public static function isInvoiceProof(\proof\Proof $eProof): bool {

		$eProof->expects(['nature']);

		return in_array($eProof['nature'], [\proof\Proof::INVOICE, \proof\Proof::CREDIT_NOTE], TRUE);

	}

	/**
	 * Une facture du fournisseur déjà inscrite à son compte et pas encore réglée, de ce montant, à n'importe
	 * quelle date et dans n'importe quel exercice ouvert, sur les lignes qui portent sa dette
	 * (`ThirdPartyBalanceLib::applySupplierLines()`, à-nouveaux sans tiers de son sous-compte compris). Une
	 * facture saisie après l'opération, ou sur l'exercice voisin, reste une facture qu'on ne saisit pas deux
	 * fois. Les lignes se lisent par écriture, la grille pouvant couper le 401 d'une facture en plusieurs,
	 * sauf les à-nouveaux : une ouverture reporte toutes les factures ouvertes sous un seul `hash`, une par
	 * ligne.
	 *
	 * Celle dont la pièce est `$document` passe avant les autres, quel que soit son montant, et porte
	 * `isDocument` : c'est la même facture, peut-être saisie autrement. Une autre, du seul montant, n'est
	 * qu'un doute, qu'il revient à l'utilisateur de lever.
	 *
	 * @param string $type le sens de la dette : crédit pour une facture, débit pour un avoir
	 * @param bool $lock lecture verrouillante, dans la transaction qui écrit la facture
	 */
	public static function getOpenInvoice(\thirdParty\ThirdParty $eThirdParty, float $amount, string $type, ?string $document, bool $lock = FALSE): \journal\Operation {

		$cFinancialYear = \financialYear\FinancialYearLib::getOpenFinancialYears();

		if($eThirdParty->empty() or $cFinancialYear->empty()) {
			return new \journal\Operation();
		}

		$eThirdParty->expects(['supplierAccountNumber']);

		$mOperation = \journal\ThirdPartyBalanceLib::applySupplierLines(\journal\Operation::model(), $eThirdParty, [], $cFinancialYear)
			->select(['id', 'hash', 'date', 'document', 'amount', 'financialYear', 'isOpening'])
			->whereType($type)
			->whereLetteredAt(NULL)
			->whereLettering(NULL)
			->sort(['date' => SORT_DESC, 'id' => SORT_DESC]);

		if($lock) {
			$mOperation->option('for-update');
		}

		$invoices = [];

		foreach($mOperation->getCollection() as $eOperation) {

			$key = $eOperation['isOpening'] ? 'opening-'.$eOperation['id'] : $eOperation['hash'];

			$invoices[$key] ??= ['eOperation' => $eOperation, 'cents' => 0];
			$invoices[$key]['cents'] += self::getCents($eOperation['amount']);

		}

		$cents = self::getCents(abs($amount));
		$eOperationAmount = new \journal\Operation();

		foreach($invoices as $invoice) {

			if($document !== NULL and $invoice['eOperation']['document'] === $document) {
				$invoice['eOperation']['isDocument'] = TRUE;
				return $invoice['eOperation'];
			}

			if($invoice['cents'] === $cents and $eOperationAmount->empty()) {
				$eOperationAmount = $invoice['eOperation'];
				$eOperationAmount['isDocument'] = FALSE;
			}

		}

		return $eOperationAmount;

	}

	/**
	 * Le tiers de l'opération, suggéré par la banque ou porté par un justificatif rattaché, a déjà eu une
	 * facture fournisseur : une charge directe ferait doublon avec elle, ou avec celle qui suivra.
	 */
	private static function hasInvoicedThirdParty(\bank\Cashflow $eCashflow, \Collection $cProof, array $invoices): bool {

		$thirdParties = $cProof->getColumnCollection('thirdParty')->getIds();

		if($eCashflow['suggestedThirdParty']->notEmpty()) {
			$thirdParties[] = $eCashflow['suggestedThirdParty']['id'];
		}

		return array_intersect($thirdParties, $invoices['thirdParties']) !== [];

	}

	/**
	 * Pourquoi le justificatif rattaché empêche de proposer l'opération, ou NULL quand il la confirme. Il doit
	 * être seul sur l'opération et l'opération seule sur lui, lu, facture, avoir ou ticket, dans le sens de
	 * l'opération, en euros, avec un tiers reconnu qui est celui de l'opération quand elle en a un, au même TTC
	 * au centime près, et sur un seul taux dont la base et la TVA font ce TTC. Pour une structure redevable de
	 * la TVA, ce taux doit être l'un de ceux de l'historique ; sinon l'écriture porte le TTC et le taux ne se
	 * compare à rien.
	 *
	 * @param array<string, array{vatRate: float, vatRule: ?string}> $rates les taux de l'historique du libellé
	 */
	private static function getProofReason(\structure\Structure $eStructure, \bank\Cashflow $eCashflow, \Collection $cProof, array $rates): ?string {

		if($cProof->count() > 1) {
			return self::REASON_PROOF_SEVERAL;
		}

		$eProof = $cProof->first();

		if($eProof['cashflows'] > 1) {
			return self::REASON_PROOF_SHARED;
		}

		if($eProof['reading'] !== \proof\Proof::READ) {
			return self::REASON_PROOF_UNREAD;
		}

		// Un autre document, devis ou bon de livraison, ne dit pas ce qui a été payé (`Proof::isOther()`), pas plus
		// qu'un justificatif dont ni la lecture ni une facture électronique n'a dit la nature. Un mouvement
		// d'espèces justifie l'opération sans rien dire de son écriture (`Proof::isCashMovement()`), un avis
		// de versement sans dire le compte qui reçoit la somme, aide, subvention ou remboursement
		// (`Proof::isPaymentNotice()`), un échéancier sans dire la TVA de l'échéance prélevée
		// (`Proof::isPaymentSchedule()`), un paiement d'impôt sans dire la dette fiscale qu'il solde
		// (`Proof::isTaxPayment()`), une relance sans dire l'achat de la facture qu'elle réclame
		// (`Proof::isReminder()`), un relevé de versements sans dire d'où viennent les ventes qu'il solde
		// ni le compte de ses frais (`Proof::isPayoutStatement()`), un bulletin de paie sans porter au net payé
		// la charge brute du salaire (`Proof::isPayslip()`), un relevé bancaire, qui ne justifie aucune opération
		// (`Proof::isBankStatement()`)
		if($eProof['nature'] === NULL or $eProof->isOther() or $eProof->isCashMovement() or $eProof->isPaymentNotice() or $eProof->isPaymentSchedule() or $eProof->isTaxPayment() or $eProof->isReminder() or $eProof->isPayoutStatement() or $eProof->isPayslip() or $eProof->isBankStatement()) {
			return self::REASON_PROOF_NATURE;
		}

		if(self::getProofType($eProof) !== $eCashflow['type']) {
			return self::REASON_PROOF_DIRECTION;
		}

		// Une devise absente est l'euro, comme à l'écriture (proof\WritingLib::getFill())
		if($eProof['currency'] !== NULL and $eProof['currency'] !== 'EUR') {
			return self::REASON_PROOF_CURRENCY;
		}

		if($eProof['thirdParty']->empty()) {
			return self::REASON_PROOF_THIRD_PARTY_MISSING;
		}

		if(
			$eCashflow['suggestedThirdParty']->notEmpty() and
			$eCashflow['suggestedThirdParty']->is($eProof['thirdParty']) === FALSE
		) {
			return self::REASON_PROOF_THIRD_PARTY;
		}

		// Au signe près : un avoir porte un TTC négatif, et le sens de l'opération est déjà vérifié
		if($eProof['amount'] === NULL or self::getCents(abs($eProof['amount'])) !== self::getCents(abs($eCashflow['amount']))) {
			return self::REASON_PROOF_AMOUNT;
		}

		$hasVat = \structure\ConfigurationLib::getConfigurationForDate($eStructure, 'hasVat', $eCashflow['date']);

		// Sans TVA à la date de l'opération, tout le TTC va au compte : le TTC lu, égal à celui de l'opération,
		// confirme seul, comme le ticket d'un fournisseur en franchise
		if($eProof['vatByRate'] === NULL) {
			return $hasVat ? self::REASON_PROOF_VAT_NONE : NULL;
		}

		if(count($eProof['vatByRate']) !== 1) {
			return self::REASON_PROOF_VAT_RATES;
		}

		$rate = first($eProof['vatByRate']);

		if($rate['base'] === NULL or self::getCents($rate['base'] + $rate['amount']) !== self::getCents($eProof['amount'])) {
			return self::REASON_PROOF_VAT_TOTAL;
		}

		// La TVA suit la base au taux lu, au centime près, l'arrondi du document restant le sien : une base nulle
		// face à une TVA qui fait le TTC, ou de signe contraire, écrirait une charge que le document ne porte pas
		if(abs(self::getCents($rate['base'] * $rate['rate'] / 100) - self::getCents($rate['amount'])) > 1) {
			return self::REASON_PROOF_VAT_AMOUNT;
		}

		if($hasVat and count(self::getProofRates($eProof, $rates)) !== 1) {
			return self::REASON_PROOF_VAT_RATE;
		}

		return NULL;

	}

	/**
	 * Le sens dans lequel le justificatif fait passer l'argent : une facture d'achat sort de la banque et son
	 * avoir y revient, une facture de vente y entre et son avoir en sort.
	 */
	private static function getProofType(\proof\Proof $eProof): string {

		$isCreditNote = ($eProof['nature'] === \proof\Proof::CREDIT_NOTE);

		return match($eProof['direction']) {
			\proof\Proof::IN => $isCreditNote ? \bank\Cashflow::CREDIT : \bank\Cashflow::DEBIT,
			\proof\Proof::OUT => $isCreditNote ? \bank\Cashflow::DEBIT : \bank\Cashflow::CREDIT,
		};

	}

	/**
	 * Les taux de l'historique égaux à celui du justificatif. Un seul désigne la règle de TVA à écrire ; deux
	 * règles pour le même taux sont un doute.
	 *
	 * @param array<string, array{vatRate: float, vatRule: ?string}> $rates
	 * @return list<array{vatRate: float, vatRule: ?string}>
	 */
	private static function getProofRates(\proof\Proof $eProof, array $rates): array {

		$rate = first($eProof['vatByRate']);

		return array_values(array_filter($rates, fn(array $rateHistory) => self::getCents($rateHistory['vatRate']) === self::getCents($rate['rate'])));

	}

	private static function getCents(float $amount): int {
		return (int)round($amount * 100);
	}

	/**
	 * L'écriture que le panneau d'attribution présente quand on y arrive depuis l'écran de la banque : le
	 * compte et le taux que l'historique propose, sur le montant de l'opération. Vide quand l'historique ne
	 * désigne aucun compte. La proposition se relit ici plutôt que de voyager dans l'adresse, qui ne porterait
	 * qu'un compte saisi par n'importe qui.
	 *
	 * À l'engagement, rien quand l'opération règle une facture ouverte ou qu'une raison propre à l'engagement
	 * l'arrête : le panneau ne présente pas une charge que la facture porte déjà. Le rejet d'un prélèvement
	 * d'échéance présente le 401 du fournisseur au crédit (getRejectionOperations()).
	 */
	public static function getAllocateOperations(\structure\Structure $eStructure, \bank\Cashflow $eCashflow, float $amount, \financialYear\FinancialYear $eFinancialYear): \Collection {

		$cCashflow = new \Collection([$eCashflow['id'] => $eCashflow]);
		$proofs = self::getProofs($cCashflow);
		$invoices = self::getOpenInvoices($cCashflow, $proofs);

		// Sans justificatif : le panneau reprend lui-même ceux de l'opération (proof\WritingLib::prepareCashflow()),
		// et seule la facture rattachée, qui arrête la liste à l'engagement, est relue ici
		self::classify($eStructure, $eCashflow, self::getHistory(), \cash\RegisterLib::getActive(), new \Collection(), $invoices);

		if($eCashflow['reason'] === self::REASON_PROOF_SCHEDULE_REJECTION) {
			return self::getRejectionOperations($eCashflow, $invoices['installmentRejection'][$eCashflow['id']], $amount, $eFinancialYear);
		}

		if(
			$eCashflow['proposal'] === NULL or
			self::getChargeRefusalClassified($eCashflow, $eFinancialYear, $proofs[$eCashflow['id']]) !== NULL
		) {
			return new \Collection();
		}

		$eAccount = \account\AccountLib::askByClass($eCashflow['proposal']['accountNumber'], $eFinancialYear);

		if($eAccount->empty()) {
			return new \Collection();
		}

		[$vatRate, $vatRule] = self::getVat($eStructure, $eCashflow);
		$base = round($amount / (1 + $vatRate / 100), 2);

		return new \Collection([
			new \journal\Operation([
				'fromPattern' => TRUE,
				'account' => $eAccount,
				'accountNumber' => $eAccount['class'],
				'accountLabel' => \account\AccountLabelLib::pad($eAccount['class']),
				'description' => $eCashflow->getMemo(),
				'document' => NULL,
				'type' => ($eCashflow['type'] === \bank\Cashflow::DEBIT) ? \journal\Operation::DEBIT : \journal\Operation::CREDIT,
				'amount' => $base,
				'amountIncludingVAT' => $amount,
				'date' => $eCashflow['date'],
				'financialYear' => $eFinancialYear,
				'thirdParty' => $eCashflow['suggestedThirdParty'],
				'vatRate' => $vatRate,
				'vatAmount' => round($amount - $base, 2),
				'vatKept' => \journal\Operation::VAT_KEPT_RATE,
				'vatRule' => $vatRule,
			])
		]);

	}

	/**
	 * Le rejet d'un prélèvement d'échéance remet l'échéance due à son fournisseur : son 401 au crédit, au
	 * montant de l'opération, avec le tiers et la pièce de l'échéancier, sans charge ni TVA. La charge reste
	 * celle du premier prélèvement, et le prélèvement suivant règle ce 401 (getSettlement()). Le groupe de
	 * la charge et du premier prélèvement reste lettré, et la dette remise se lettre avec son règlement.
	 */
	private static function getRejectionOperations(\bank\Cashflow $eCashflow, \proof\Proof $eProof, float $amount, \financialYear\FinancialYear $eFinancialYear): \Collection {

		$eAccount = \account\AccountLib::askByClass(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS, $eFinancialYear);

		if($eAccount->empty()) {
			return new \Collection();
		}

		$eThirdParty = $eProof['thirdParty'];

		return new \Collection([
			new \journal\Operation([
				'fromPattern' => TRUE,
				'account' => $eAccount,
				'accountNumber' => $eAccount['class'],
				'accountLabel' => $eThirdParty->getSupplierAccountLabel(),
				'description' => $eCashflow->getMemo(),
				'document' => $eProof->getNumberDocument(),
				'type' => \journal\Operation::CREDIT,
				'amount' => $amount,
				'amountIncludingVAT' => $amount,
				'date' => $eCashflow['date'],
				'financialYear' => $eFinancialYear,
				'thirdParty' => $eThirdParty,
				'vatRate' => 0.0,
				'vatAmount' => 0.0,
				'vatKept' => \journal\Operation::VAT_KEPT_RATE,
				'vatRule' => NULL,
			])
		]);

	}

	/**
	 * Pourquoi une charge directe ne se passe pas sur l'opération, à l'engagement, ou NULL quand rien ne
	 * l'arrête : elle règle une facture ouverte (REASON_SETTLEMENT), une raison propre à l'engagement
	 * l'arrête, ou une facture ou un avoir rattaché attend sa saisie au journal des achats
	 * (REASON_PROOF_INVOICE). Les justificatifs rattachés comptent ici, à la différence de
	 * getAllocateOperations(), qui laisse le panneau les reprendre.
	 */
	public static function getChargeRefusal(\structure\Structure $eStructure, \bank\Cashflow $eCashflow, \financialYear\FinancialYear $eFinancialYear): ?string {

		if($eFinancialYear->isAccrualEnabled() === FALSE) {
			return NULL;
		}

		$cCashflow = new \Collection([$eCashflow['id'] => $eCashflow]);
		$proofs = self::getProofs($cCashflow);

		self::classify($eStructure, $eCashflow, self::getHistory(), \cash\RegisterLib::getActive(), $proofs[$eCashflow['id']], self::getOpenInvoices($cCashflow, $proofs));

		return self::getChargeRefusalClassified($eCashflow, $eFinancialYear, $proofs[$eCashflow['id']]);

	}

	private static function getChargeRefusalClassified(\bank\Cashflow $eCashflow, \financialYear\FinancialYear $eFinancialYear, \Collection $cProof): ?string {

		if($eCashflow['proposal'] !== NULL and $eCashflow['proposal']['eOperationInvoice']->notEmpty()) {
			return self::REASON_SETTLEMENT;
		} else if(in_array($eCashflow['reason'], self::ACCRUAL, TRUE)) {
			return $eCashflow['reason'];
		} else if($eFinancialYear->isAccrualEnabled() and self::hasInvoiceProof($cProof)) {
			return self::REASON_PROOF_INVOICE;
		} else {
			return NULL;
		}

	}

	/**
	 * Le compte et la règle de TVA de l'historique, posés sur l'écriture que le panneau tire d'un justificatif
	 * quand ce justificatif confirme la ligne : l'import écrirait ce compte, le justificatif n'en désignant
	 * aucun. Le hors taxes, la TVA et le tiers restent ceux du justificatif, que l'import reprend aussi
	 * (getAmounts()).
	 */
	public static function applyAllocateAccount(\structure\Structure $eStructure, \bank\Cashflow $eCashflow, \Collection $cOperation, \financialYear\FinancialYear $eFinancialYear): void {

		$cCashflow = new \Collection([$eCashflow['id'] => $eCashflow]);
		$proofs = self::getProofs($cCashflow);

		self::classify($eStructure, $eCashflow, self::getHistory(), \cash\RegisterLib::getActive(), $proofs[$eCashflow['id']], self::getOpenInvoices($cCashflow, $proofs));

		if($eCashflow['proposal'] === NULL or $eCashflow['proposal']['eProof']->empty()) {
			return;
		}

		$eAccount = \account\AccountLib::askByClass($eCashflow['proposal']['accountNumber'], $eFinancialYear);

		if($eAccount->empty()) {
			return;
		}

		[, $vatRule] = self::getVat($eStructure, $eCashflow);

		foreach($cOperation as $eOperation) {
			$eOperation['account'] = $eAccount;
			$eOperation['accountNumber'] = $eAccount['class'];
			$eOperation['accountLabel'] = \account\AccountLabelLib::pad($eAccount['class']);
			$eOperation['vatRule'] = $vatRule;
		}

	}

	/**
	 * Pose sur chaque opération de la liste `isDeclinable`, `ignoredReason`, que la liste des sources lit sur toute
	 * ligne et qu'une opération proposée n'a jamais, et `operations`, les lignes de son écriture au format de l'export
	 * (FecLib). Une opération décochée garde son écriture : c'est elle qu'on recoche. Elle ne se décoche que sur
	 * l'écran de la banque, la synthèse du mois ne montrant que ce qui partira.
	 */
	public static function prepareList(\structure\Structure $eStructure, \Collection $cCashflow, bool $isDeclinable): void {

		foreach($cCashflow as $eCashflow) {

			$eCashflow['isDeclinable'] = $isDeclinable;
			$eCashflow['ignoredReason'] = NULL;

			// Décochée, une opération n'a passé que la première garde : son compte peut manquer au plan
			$hasAccount = (
				$eCashflow['proposal'] !== NULL and
				$eCashflow['proposal']['eAccount']->notEmpty()
			);

			$eCashflow['operations'] = self::getEntries($eStructure, $eCashflow, $hasAccount);

		}

		$cCashflow->sort(fn(\bank\Cashflow $eCashflow1, \bank\Cashflow $eCashflow2) => (
			[$eCashflow1['date'], $eCashflow1['id']] <=> [$eCashflow2['date'], $eCashflow2['id']]
		));

	}

	/**
	 * Les lignes que l'import écrira, dans l'ordre où prepareOperations() les crée : le compte de l'historique au
	 * hors taxes, sa TVA, la contrepartie de l'auto-liquidation, puis la banque, ou le compte du fournisseur
	 * puis la banque pour le règlement d'une facture. Les règles de la TVA sont
	 * celles de prepareOperations() et de manageVat(), dont le test de la source vérifie qu'elles écrivent bien
	 * ces lignes. Sans compte, l'écriture n'a que sa banque, devant une ligne encore inconnue.
	 *
	 * @return array<int, array<int, mixed>>
	 */
	private static function getEntries(\structure\Structure $eStructure, \bank\Cashflow $eCashflow, bool $hasAccount): array {

		$amount = abs($eCashflow['amount']);

		$typeLine = ($eCashflow['type'] === \bank\Cashflow::DEBIT) ? \journal\Operation::DEBIT : \journal\Operation::CREDIT;
		$typeBank = ($typeLine === \journal\Operation::DEBIT) ? \journal\Operation::CREDIT : \journal\Operation::DEBIT;

		$eAccountBank = \account\AccountLib::askByClass($eCashflow['account']['accountNumber']);

		if($hasAccount === FALSE) {
			return [
				self::getEntry('', '', $typeLine, $amount),
				self::getEntry($eAccountBank['class'], $eAccountBank['description'], $typeBank, $amount),
			];
		}

		$eAccount = $eCashflow['proposal']['eAccount'];

		// Le règlement d'une facture solde le compte du fournisseur, sans TVA : la facture l'a déjà écrite
		if($eCashflow['proposal']['eOperationInvoice']->notEmpty()) {
			return [
				self::getEntry($eAccount['class'], $eAccount['description'], $typeLine, $amount),
				self::getEntry($eAccountBank['class'], $eAccountBank['description'], $typeBank, $amount),
			];
		}

		[, $vatRule] = self::getVat($eStructure, $eCashflow);
		[$amountExcludingVat, $vatValue] = self::getAmounts($eStructure, $eCashflow);

		$entries = [
			self::getEntry($eAccount['class'], $eAccount['description'], $typeLine, $amountExcludingVat),
		];

		$vatClass = match($vatRule) {
			\journal\Operation::VAT_STD_DEDUCTIBLE => \account\AccountSetting::VAT_BUY_CLASS_ACCOUNT,
			\journal\Operation::VAT_STD_COLLECTED => \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT,
			\journal\Operation::VAT_AUTO_LIQUIDATION => \account\AccountSetting::VAT_DEDUCTIBLE_INTRACOM_CLASS,
			default => $eAccount['vatClass'],
		};

		$hasVatAccount = (
			\structure\ConfigurationLib::getConfigurationForDate($eStructure, 'hasVat', $eCashflow['date']) and
			$vatClass !== NULL and
			($vatValue !== 0.0 or $eAccount['vatRate'] === 0.0)
		);

		if($hasVatAccount) {

			$eAccountVat = \account\AccountLib::askByClass($vatClass, $eCashflow['proposal']['eFinancialYear']);
			$entries[] = self::getEntry($vatClass, $eAccountVat['description'], $typeLine, $vatValue);

			if($vatClass === \account\AccountSetting::VAT_DEDUCTIBLE_INTRACOM_CLASS) {
				$eAccountVat = \account\AccountLib::askByClass(\account\AccountSetting::VAT_TO_PAY_INTRACOM_CLASS, $eCashflow['proposal']['eFinancialYear']);
				$entries[] = self::getEntry(\account\AccountSetting::VAT_TO_PAY_INTRACOM_CLASS, $eAccountVat['description'], $typeBank, $vatValue);
			}

		}

		$entries[] = self::getEntry($eAccountBank['class'], $eAccountBank['description'], $typeBank, $amount);

		return $entries;

	}

	private static function getEntry(string $class, ?string $description, string $type, float $amount): array {

		return [
			FecLib::FEC_COLUMN_ACCOUNT_LABEL => ($class === '') ? '' : \account\AccountLabelLib::pad($class),
			FecLib::FEC_COLUMN_ACCOUNT_DESCRIPTION => $description,
			FecLib::FEC_COLUMN_DEBIT => ($type === \journal\Operation::DEBIT) ? $amount : 0.0,
			FecLib::FEC_COLUMN_CREDIT => ($type === \journal\Operation::CREDIT) ? $amount : 0.0,
			FecLib::FEC_COLUMN_DEVISE_AMOUNT => $amount,
			FecLib::FEC_COLUMN_OPERATION_NATURE => NULL,
		];

	}

	/**
	 * Le hors taxes et la TVA de l'écriture : la base et la TVA lues sur le justificatif qui confirme
	 * l'opération, et non un calcul depuis son taux, sinon le TTC réparti au taux de l'historique. Sans TVA à la
	 * date de l'opération, tout le TTC va au compte.
	 *
	 * @return array{0: float, 1: float}
	 */
	private static function getAmounts(\structure\Structure $eStructure, \bank\Cashflow $eCashflow): array {

		$amount = abs($eCashflow['amount']);
		$hasVat = \structure\ConfigurationLib::getConfigurationForDate($eStructure, 'hasVat', $eCashflow['date']);

		if($hasVat and $eCashflow['proposal']['eProof']->notEmpty()) {
			$rate = first($eCashflow['proposal']['eProof']['vatByRate']);
			return [abs($rate['base']), abs($rate['amount'])];
		}

		[$vatRate] = self::getVat($eStructure, $eCashflow);

		$amountExcludingVat = round($amount / (1 + $vatRate / 100), 2);

		return [$amountExcludingVat, round($amount - $amountExcludingVat, 2)];

	}

	/**
	 * Le taux et la règle de TVA de l'historique, que le panneau pré-rempli et l'import écrivent à l'identique.
	 * Sans TVA à la date de l'opération, ni l'un ni l'autre.
	 */
	private static function getVat(\structure\Structure $eStructure, \bank\Cashflow $eCashflow): array {

		if(\structure\ConfigurationLib::getConfigurationForDate($eStructure, 'hasVat', $eCashflow['date'])) {
			return [$eCashflow['proposal']['vatRate'], $eCashflow['proposal']['vatRule']];
		} else {
			return [0.0, NULL];
		}

	}

	/**
	 * Les opérations que montre la liste de la source parmi les candidates (getCandidates()) : celles que l'import
	 * propose, activées ou non (isProposed()). Les autres restent à attribuer depuis l'écran de la banque, et la page
	 * les compte et y renvoie (getUnproposedIds()).
	 */
	public static function getListed(\Collection $cCashflow): \Collection {

		return $cCashflow->find(fn($eCashflow) => self::isProposed($eCashflow));

	}

	/**
	 * Une opération que l'import écrirait, activée ou désactivée : une désactivée a passé toutes les gardes de
	 * classify() avant la sienne, c'est elle qu'on réactive.
	 */
	public static function isProposed(\bank\Cashflow $eCashflow): bool {

		return ($eCashflow['reason'] === NULL or $eCashflow['reason'] === self::REASON_DECLINED);

	}

	/**
	 * Les opérations non proposées parmi les candidates (getCandidates()), celles que la liste ne montre pas, par
	 * leurs identifiants : le lien de la page mène à celles-là parmi les opérations bancaires.
	 *
	 * @return int[]
	 */
	public static function getUnproposedIds(\Collection $cCashflow): array {

		return $cCashflow->find(fn($eCashflow) => self::isProposed($eCashflow) === FALSE)->getIds();

	}

	/**
	 * Par mois de la période : les opérations prêtes, celles que la liste montre désactivées, celles qu'elle ne
	 * montre pas (isProposed()), et celles que cet import a déjà écrites. Une opération attribuée à la main sort
	 * de la source sans y compter. Les non proposées sont aussi données par leurs identifiants, auxquels la carte
	 * du mois renvoie.
	 *
	 * @return array<string, array{ready: int, declined: int, unproposed: int, unproposedIds: int[], imported: int}>
	 */
	public static function countByMonth(\structure\Structure $eStructure, string $from, string $to): array {

		$counts = [];

		$cCashflow = self::getCandidates($eStructure, $from, $to, self::getHistory());

		foreach($cCashflow as $eCashflow) {

			$month = substr($eCashflow['date'], 0, 7);
			$counts[$month] ??= ['ready' => 0, 'declined' => 0, 'unproposed' => 0, 'unproposedIds' => [], 'imported' => 0];

			if($eCashflow['reason'] === NULL) {
				$counts[$month]['ready']++;
			} else if($eCashflow['reason'] === self::REASON_DECLINED) {
				$counts[$month]['declined']++;
			} else {
				$counts[$month]['unproposed']++;
				$counts[$month]['unproposedIds'][] = $eCashflow['id'];
			}

		}

		$cCashflowImported = \bank\Cashflow::model()
			->select(['id', 'date'])
			->whereStatus(\bank\Cashflow::ALLOCATED)
			->whereDate('BETWEEN', new \Sql(\bank\Cashflow::model()->format($from).' AND '.\bank\Cashflow::model()->format($to)))
			->where(
				new \journal\OperationCashflowModel()
					->where('s1.cashflow', new \Sql('m1.id'))
					->whereHash('LIKE', '%'.\journal\JournalSetting::HASH_LETTER_BANK_HISTORY)
					->existsSql()
			)
			->getCollection();

		foreach($cCashflowImported as $eCashflow) {

			$month = substr($eCashflow['date'], 0, 7);
			$counts[$month] ??= ['ready' => 0, 'declined' => 0, 'unproposed' => 0, 'unproposedIds' => [], 'imported' => 0];
			$counts[$month]['imported']++;

		}

		return $counts;

	}

	/**
	 * Écrit les opérations prêtes de la période, chacune dans sa transaction, et s'arrête à la première
	 * refusée, comme le mois s'arrête à la première source qui échoue : un échec posé se voit de toute la
	 * requête, il ne se retire pas pour passer à l'opération suivante. Les gardes de classify() reprennent
	 * ce que l'écriture refuse, un refus ici est donc un cas qu'elles ne connaissent pas encore.
	 *
	 * @return int le nombre d'opérations écrites
	 */
	public static function import(\structure\Structure $eStructure, string $from, string $to): int {

		$cCashflow = self::getCandidates($eStructure, $from, $to, self::getHistory())
			->find(fn($eCashflow) => $eCashflow['reason'] === NULL);

		$imported = 0;

		foreach($cCashflow as $eCashflow) {

			if(self::importOne($eStructure, $eCashflow)) {
				$imported++;
			}

		}

		return $imported;

	}

	/**
	 * L'entrée que poste le panneau d'attribution pour une ligne, montant TTC de l'opération réparti en hors
	 * taxes et TVA au taux de l'historique. Sans TVA à la date de l'opération, la ligne porte tout le montant.
	 * Rend FALSE si un autre geste a pris l'opération entre-temps, et lève sur un refus, que classify() devait
	 * écarter : les opérations déjà écrites restent, chacune ayant sa transaction.
	 */
	private static function importOne(\structure\Structure $eStructure, \bank\Cashflow $eCashflow): bool {

		$proposal = $eCashflow['proposal'];
		$eOperationInvoice = $proposal['eOperationInvoice'];

		$fw = new \FailWatch();

		\journal\Operation::model()->beginTransaction();

		// Les candidates sont lues hors de la transaction : deux imports du même mois, ou un import et le panneau,
		// les prendraient tous deux, et seule la relecture sous verrou voit l'écriture de l'autre
		$eCashflowLocked = \bank\Cashflow::model()
			->select('status', 'declined')
			->whereId($eCashflow['id'])
			->option('for-update')
			->get();

		// Rien n'est écrit : commit() dépile seulement, là où rollBack() emporterait la transaction d'un appelant
		if($eCashflowLocked['status'] !== \bank\Cashflow::WAITING or $eCashflowLocked['declined']) {
			\journal\Operation::model()->commit();
			return FALSE;
		}

		if($eOperationInvoice->notEmpty()) {

			try {
				$cOperation = self::createSettlement($eStructure, $eCashflow, $eOperationInvoice, $eOperationInvoice['invoiceHash'], $proposal['eFinancialYear'], \journal\JournalSetting::HASH_LETTER_BANK_HISTORY);
			} catch(\FailAction) {
				// prepareOperations() valide ses lignes une à une et lève sur la première refusée : l'échec reste posé
				$cOperation = new \Collection();
			}

			// La facture a changé depuis classify() : rien n'est écrit, l'opération reste à attribuer
			if($fw->ok() and $cOperation->empty()) {
				\journal\Operation::model()->commit();
				return FALSE;
			}

		} else {

			[$vatRate, $vatRule] = self::getVat($eStructure, $eCashflow);
			[$amountExcludingVat, $vatValue] = self::getAmounts($eStructure, $eCashflow);

			$input = [
				'financialYear' => $proposal['eFinancialYear']['id'],
				'journalCode' => '',
				'paymentMethod' => $eCashflow['suggestedMethod']['id'],
				'paymentDate' => $eCashflow['date'],
				'date' => [$eCashflow['date']],
				'accountNumber' => [$proposal['accountNumber']],
				'accountLabel' => [\account\AccountLabelLib::pad($proposal['accountNumber'])],
				'description' => [$eCashflow->getMemo()],
				'document' => [''],
				'thirdParty' => [$proposal['eThirdParty']->empty() ? '' : $proposal['eThirdParty']['id']],
				'type' => [$eCashflow['type'] === \bank\Cashflow::DEBIT ? \journal\Operation::DEBIT : \journal\Operation::CREDIT],
				'amount' => [$amountExcludingVat],
				'vatRate' => [$vatRate],
				'vatValue' => [$vatValue],
				'vatRule' => [$vatRule],
			];

			try {
				$cOperation = \journal\OperationLib::prepareOperations($eStructure, $input, eCashflow: $eCashflow, hashLetter: \journal\JournalSetting::HASH_LETTER_BANK_HISTORY);
			} catch(\FailAction) {
				$cOperation = new \Collection();
			}

		}

		if($cOperation->notEmpty()) {
			\financialYear\HasVatLib::checkOperations($eStructure, $cOperation);
		}

		$fw->validate(onKo: fn() => \journal\Operation::model()->rollBack());

		SuggestionLib::deleteBy($eCashflow, new \selling\Invoice());
		\journal\Operation::model()->commit();

		return TRUE;

	}

	/**
	 * Le règlement par l'opération bancaire d'une facture inscrite au 401 ou au 404 : le compte, le tiers et la
	 * pièce de sa ligne, au journal de banque comme la source des factures reçues, puis le lettrage avec elle.
	 * L'import et la saisie depuis un justificatif l'appellent dans leur transaction, opération déjà relue sous
	 * verrou. Rend les écritures du règlement, ou aucune si la facture a changé depuis qu'on l'a lue : elle a pu
	 * être réglée entre-temps, et le lettrage ne rapprocherait plus le règlement d'elle. `$hashInvoice` est le
	 * groupe à lettrer, celui d'origine pour un à-nouveau.
	 */
	public static function createSettlement(\structure\Structure $eStructure, \bank\Cashflow $eCashflow, \journal\Operation $eOperationInvoice, string $hashInvoice, \financialYear\FinancialYear $eFinancialYear, string $hashLetter): \Collection {

		$eOperationInvoiceLocked = \journal\Operation::model()
			->select('amount', 'type', 'thirdParty', 'accountNumber', 'accountLabel', 'document')
			->whereId($eOperationInvoice['id'])
			->whereLetteredAt(NULL)
			->whereLettering(NULL)
			->option('for-update')
			->get();

		if(
			$eOperationInvoiceLocked->empty() or
			$eOperationInvoiceLocked['amount'] !== $eOperationInvoice['amount'] or
			$eOperationInvoiceLocked['type'] !== $eOperationInvoice['type'] or
			$eOperationInvoiceLocked['thirdParty']->is($eOperationInvoice['thirdParty']) === FALSE or
			$eOperationInvoiceLocked['accountLabel'] !== $eOperationInvoice['accountLabel']
		) {
			return new \Collection();
		}

		$input = [
			'financialYear' => $eFinancialYear['id'],
			'journalCode' => \journal\JournalCodeLib::askBank()['id'],
			'paymentMethod' => $eCashflow['suggestedMethod']['id'],
			'paymentDate' => $eCashflow['date'],
			'date' => [$eCashflow['date']],
			'accountNumber' => [$eOperationInvoiceLocked['accountNumber']],
			'accountLabel' => [$eOperationInvoiceLocked['accountLabel']],
			'description' => [$eCashflow->getMemo()],
			'document' => [$eOperationInvoiceLocked['document'] ?? ''],
			'thirdParty' => [$eOperationInvoiceLocked['thirdParty']->empty() ? '' : $eOperationInvoiceLocked['thirdParty']['id']],
			'type' => [$eCashflow['type'] === \bank\Cashflow::DEBIT ? \journal\Operation::DEBIT : \journal\Operation::CREDIT],
			'amount' => [abs($eCashflow['amount'])],
			'vatRate' => [0],
			'vatValue' => [0],
			'vatRule' => [NULL],
		];

		$cOperation = \journal\OperationLib::prepareOperations($eStructure, $input, eCashflow: $eCashflow, hashLetter: $hashLetter);

		if($cOperation->notEmpty()) {
			\journal\LetteringLib::letterSettled($eFinancialYear, [$hashInvoice, $cOperation->first()['hash']]);
		}

		return $cOperation;

	}

}
?>
