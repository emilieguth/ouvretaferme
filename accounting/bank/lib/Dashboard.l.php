<?php
namespace bank;

/**
 * Ce que la banque apporte à l'accueil d'une structure : les paiements que le rapprochement propose
 * déjà, prêts à être validés d'un geste, et le compte lui-même, son solde et ses dernières opérations.
 *
 * Deux blocs, `heavy` : les suggestions et les opérations vivent dans la base de la structure, que `/`
 * ne branche pas. Le contrat de la paire est écrit dans `base/dashboard/CLAUDE.md` et tenu par
 * `base/dashboard/test/DashboardBlockSentinel.t.php`.
 *
 * Le bloc compte les paiements à rapprocher et non les mouvements en attente (arbitrage du cadrage
 * L4, question 1) : c'est le nombre de l'écran de rapprochement, et chacun est un geste prêt, là où
 * un mouvement en attente peut demander une saisie entière.
 *
 * Il vit ici et non dans `preaccounting`, qui porte les suggestions, parce que le nom du bloc est
 * celui que la planche a validé et que le premier segment résout la paire.
 */
class DashboardLib {

	/** Les paiements montrés dans la carte. Seuls ceux-là se chargent, après la répartition (`ReconciliateLib::getWaitingFirst()`). */
	const int MAX_PAYMENTS = 5;

	/** Les dernières opérations montrées sous le solde. */
	const int MAX_OPERATIONS = 5;

	const string CONNECTION_RENEW = 'renew';
	const string CONNECTION_MUTE = 'mute';

	/**
	 * Le cache est court parce que personne ne l'efface : un rapprochement fait reste compté sur
	 * l'accueil jusqu'à son expiration (`base/dashboard/CLAUDE.md`, « Ce qui n'est pas encore écrit »).
	 */
	const int CACHE = 300;

	public static function getBlocks(): array {

		return [
			'bank-reconciliation' => [
				'section' => 'accounting',
				'column' => \dashboard\DashboardSetting::TODO,
				'feature' => 'hasAccounting',
				'right' => 'canManageAccounting',
				'cost' => \dashboard\DashboardSetting::HEAVY,
				'cache' => self::CACHE,
				'max' => self::MAX_PAYMENTS
			],
			// Le droit est celui de la page des opérations, ouverte à l'observateur.
			'bank-account' => [
				'section' => 'accounting',
				'feature' => 'hasAccounting',
				'right' => 'canObserveAccounting',
				'cost' => \dashboard\DashboardSetting::HEAVY,
				'cache' => self::CACHE,
				'max' => self::MAX_OPERATIONS
			]
		];

	}

	public static function getContributions(): array {
		return [];
	}

	public static function load(string $name, \structure\Structure $eStructure, ?string $focus = NULL): ?array {

		return match($name) {
			'bank-reconciliation' => self::getReconciliation($eStructure),
			'bank-account' => self::getAccount($eStructure)
		};

	}

	public static function getUrl(string $name, \structure\Structure $eStructure, ?array $data): string {

		return match($name) {
			// Le bloc compte toute l'attente, ventes et justificatifs : la page s'ouvre sur tous
			'bank-reconciliation' => \structure\StructureUi::urlConnected('/preaccounting/reconciliate', $eStructure).'&source=all',
			'bank-account' => \structure\StructureUi::urlBankOperations($eStructure)
		};

	}

	/**
	 * Le nombre de paiements à rapprocher, et les premiers dans l'ordre de l'écran de rapprochement.
	 *
	 * Le bloc lit la répartition de l'écran (`ReconciliateLib::getWaitingFirst()`) et compte ce qu'elle
	 * montre : une opération bancaire ou une ligne de caisse par paire, que son document soit une
	 * suggestion de la préaccounting ou un justificatif proposé. Ne compter que les suggestions faisait
	 * disparaître le bloc d'une structure dont toute l'attente était faite de justificatifs, l'écran
	 * restant rempli (L115). L'écran range les opérations bancaires avant les lignes de caisse, la carte
	 * aussi.
	 *
	 * La base de la structure se branche ici : la route du bloc ne branche aucune base, et un accueil
	 * n'en ouvre jamais qu'une. Sans abonnement à la comptabilité, le bloc disparaît, comme l'écran
	 * de rapprochement renvoie vers l'abonnement (arbitrage du cadrage L4, question 6).
	 */
	private static function getReconciliation(\structure\Structure $eStructure): ?array {

		if($eStructure->acceptSoftware(\structure\Structure::SOFTWARE_MANAGEMENT) === FALSE) {
			return NULL;
		}

		\structure\StructureLib::connectDatabase($eStructure);

		$waiting = \preaccounting\ReconciliateLib::getWaitingFirst($eStructure, self::MAX_PAYMENTS);

		if($waiting['count'] === 0) {
			return NULL;
		}

		$payments = [];

		foreach([$waiting['cCashflow'], $waiting['cCash']] as $cElement) {

			foreach($cElement as $eElement) {
				$payments[] = self::getPayment($eElement);
			}

		}

		return [
			'count' => $waiting['count'],
			'payments' => $payments
		];

	}

	/**
	 * Le solde des comptes actifs, puis leurs dernières opérations, tous comptes mêlés.
	 *
	 * Le solde est celui que la banque a donné à sa dernière lecture, que seule une structure reliée à
	 * sa banque reçoit : l'écran des opérations ne le montre qu'à elle (`\account\HeaderUi::getRecord()`), et
	 * le bloc pas davantage. Plusieurs comptes s'additionnent, à la date de la lecture la plus ancienne,
	 * la seule où le total soit sûr. Une structure qui importe ses relevés n'a que ses opérations.
	 *
	 * Une opération supprimée ne paraît pas, et les autres se rangent dans l'ordre du relevé
	 * (`CashflowLib::SORT`), comme sur l'écran : un tri par identifiant gardait les dernières lignes
	 * importées d'une journée et taisait les premières (L152). La date est nullable : les opérations
	 * sans date passent après les autres.
	 */
	private static function getAccount(\structure\Structure $eStructure): ?array {

		\structure\StructureLib::connectDatabase($eStructure);

		$cBankAccount = BankAccount::model()
			->select('id', 'enableBankingAccountId', 'enableBankingAccessValidUntil', 'enableBankingConnectedAt', 'enableBankingBalance', 'enableBankingBalanceLastUpdate')
			->whereStatus(BankAccount::ACTIVE)
			->getCollection();

		if($cBankAccount->empty()) {
			return NULL;
		}

		$balance = NULL;

		if($eStructure->conf(\structure\Feature::class)['hasEnableBanking']) {
			$balance = self::getBalance($cBankAccount);
		}

		$operations = [];

		$cCashflow = Cashflow::model()
			->select('date', 'amount', 'memo', 'name', 'remittance', 'transactionCode')
			->whereAccount('IN', $cBankAccount)
			->whereStatus('!=', Cashflow::DELETED)
			->sort(CashflowLib::SORT)
			->getCollection(0, self::MAX_OPERATIONS);

		// Le libellé se découpe comme sur l'écran des opérations (L147), qui le rend par la même routine.
		MemoLib::attach($eStructure, $cCashflow);

		foreach($cCashflow as $eCashflow) {

			$operations[] = [
				'date' => $eCashflow['date'],
				'memoTitle' => $eCashflow['memoTitle'],
				'memoNature' => $eCashflow['memoNature'],
				'memoMotif' => $eCashflow['memoMotif'],
				'memoReferences' => $eCashflow['memoReferences'],
				'amount' => (float)$eCashflow['amount']
			];

		}

		if($balance === NULL and $operations === []) {
			return NULL;
		}

		return [
			'balance' => $balance,
			'operations' => $operations
		];

	}

	/**
	 * Le total des comptes dont la banque a donné un solde, combien ils sont, et la date de la plus
	 * ancienne lecture. `NULL` quand aucun n'en a.
	 */
	private static function getBalance(\Collection $cBankAccount): ?array {

		$cBankAccountRead = $cBankAccount->find(fn(BankAccount $eBankAccount) => $eBankAccount['enableBankingBalance'] !== NULL);

		if($cBankAccountRead->empty()) {
			return NULL;
		}

		$dates = array_filter($cBankAccountRead->getColumn('enableBankingBalanceLastUpdate'));

		return [
			'amount' => round(array_sum($cBankAccountRead->getColumn('enableBankingBalance')), 2),
			'accounts' => $cBankAccountRead->count(),
			'date' => ($dates === []) ? NULL : substr(min($dates), 0, 10),
			'connection' => self::getConnection($cBankAccountRead)
		];

	}

	/**
	 * Ce qui empêche le solde de suivre la banque, par les deux états que l'écran des opérations
	 * signale à un compte relié, dans son ordre (`CashflowUi::getSummarize()`) : un accès échu se
	 * renouvelle avant d'être tenu pour perdu, puisque c'est l'échéance qui a coupé les lectures. Entre
	 * deux comptes, la perte l'emporte. `NULL` quand chaque compte lu se met à jour.
	 */
	private static function getConnection(\Collection $cBankAccount): ?string {

		$connection = NULL;

		foreach($cBankAccount as $eBankAccount) {

			if($eBankAccount['enableBankingAccountId'] === NULL) {
				continue;
			}

			if(BankAccountLib::isAccessValid($eBankAccount) === FALSE) {
				$connection = self::CONNECTION_RENEW;
			} else if(BankAccountLib::isConnectionMute($eBankAccount, ImportLib::getLastByAccount($eBankAccount, Import::ENABLE_BANKING))) {
				return self::CONNECTION_MUTE;
			}

		}

		return $connection;

	}

	/**
	 * Une ligne de la carte : le montant que l'écran met en face du document, le reste à rapprocher
	 * d'une opération déjà rapprochée en partie, le montant entier sinon, comme la page le calcule
	 * (`preaccounting/page/reconciliate.p.php`), puis le document. Un
	 * justificatif ne porte pas de numéro à lui, la carte le nomme par sa nature. Une ligne de caisse
	 * sans description porte son origine et son sens, que la carte nomme comme l'écran
	 * (`ProofUi::getCashLabel()`).
	 */
	private static function getPayment(Cashflow|\cash\Cash $eElement): array {

		if($eElement instanceof Cashflow) {

			$payment = [
				'date' => $eElement['date'],
				'memo' => $eElement->getMemo(),
				'amount' => ($eElement['reconciliationStatus'] === Cashflow::PARTIAL) ? $eElement->getReconciliationMissing() : $eElement['amount']
			];

		} else {

			$payment = [
				'date' => $eElement['date'],
				'memo' => $eElement['description'],
				'amount' => $eElement->getSignedAmountIncludingVat(),
				'cashSource' => $eElement['source'],
				'cashType' => $eElement['type']
			];

		}

		if($eElement['cSuggestionPreaccounting']->notEmpty()) {
			return $payment + self::getDocument($eElement['cSuggestionPreaccounting']->first()) + ['proof' => FALSE];
		}

		return $payment + [
			'number' => NULL,
			'customer' => $eElement['cSuggestionProof']->first()['proof']->getThirdPartyName(),
			'proof' => TRUE
		];

	}

	/**
	 * Le document en face du paiement et à qui il est adressé, choisis dans l'ordre même où
	 * `ReconciliateUi` les choisit : le reste d'une facture, puis le règlement d'une facture, puis une
	 * facture électronique.
	 *
	 * Une facture a toujours son client, que `CustomerLib::delete()` refuse de supprimer tant qu'une
	 * facture le nomme. Une facture électronique peut n'avoir aucun tiers en face, `buyer` et `seller`
	 * étant nullables : elle se montre alors à son seul numéro.
	 */
	private static function getDocument(\preaccounting\Suggestion $eSuggestion): array {

		if($eSuggestion['invoice']->notEmpty()) {
			$eInvoice = $eSuggestion['invoice'];
		} else if($eSuggestion['source'] === \preaccounting\Suggestion::INVOICE) {
			$eInvoice = $eSuggestion['payment']['invoice'];
		} else {

			$eInvoicing = $eSuggestion['invoicing'];
			$eThirdParty = $eInvoicing->isSeller() ? $eInvoicing['buyer'] : $eInvoicing['seller'];

			return [
				'number' => $eInvoicing['number'],
				'customer' => $eThirdParty->empty() ? NULL : $eThirdParty['name']
			];

		}

		return [
			'number' => $eInvoice['number'],
			'customer' => $eInvoice['customer']['name']
		];

	}

}
?>
