<?php
namespace financialYear;

/**
 * Le point « privateShare » de la clôture : la part privée des charges qui servent à la fois
 * l'exploitation et la vie privée, carburant, énergie, entretien, assurance, téléphone, déplacements.
 *
 * Seule la fraction motivée par l'exploitation se déduit (BOI-BIC-CHG-10-10-30-20120912, § 1, rendu
 * applicable au bénéfice agricole réel par l'article 72 du CGI), et la TVA de la part privée ne se
 * déduit pas (CGI, annexe II, art. 206, II). L'utilisateur donne un pourcentage par compte de charge
 * et par contrepartie : le 108 en entreprise individuelle, le compte courant de chaque associé en
 * société. Rien dans une écriture ne dit ce qui a servi au foyer.
 *
 * Chaque compte de charge reçoit son groupe d'écritures, au journal des opérations diverses, daté du
 * dernier jour : la charge créditée de la part hors taxe, la TVA déduite créditée de sa part, la
 * contrepartie débitée du TTC, comme l'AFOCG l'enseigne et comme la trame le fait déjà à la saisie
 * (`PatternLib`). Un groupe par charge, et non un seul pour toutes : c'est ce qui permet de relire le
 * pourcentage de chaque associé sur chaque charge, un débit cumulé par associé ne se décomposant plus
 * dès qu'il y a deux charges et deux associés.
 *
 * Les groupes passés sont la seule mémoire des pourcentages, dans l'exercice et d'un exercice à
 * l'autre : un taux se relit en divisant ce que le groupe a crédité sur la charge par le solde qu'elle
 * avait avant lui. Aucune table de taux, aucun schéma.
 *
 * Aucune requête ici : la balance, la TVA, les groupes et le plan arrivent par
 * `ClosingLib::getChecksData()`.
 */
class ClosingPrivateShareLib {

	/**
	 * Les contreparties de la part privée, une colonne de l'écran chacune : le 108 de l'exploitant en
	 * entreprise individuelle, les comptes courants d'associés en société, un par associé quand le plan
	 * les distingue, le 4551 seul sinon. Sans aucun de ces comptes, l'écran n'a rien où écrire.
	 *
	 * Lues au plan et non aux comptes mouvementés : un associé dont le compte courant n'a rien reçu de
	 * l'année peut tout de même payer de sa poche une part de la voiture.
	 */
	public static function getPartners(FinancialYear $eFinancialYear, \Collection $cAccount): array {

		if($eFinancialYear->isIndividual()) {

			$eAccount = \account\AccountLib::findByAccountNumber($cAccount, (string)\account\AccountSetting::OWNER_S_ACCOUNT_CLASS);

			return $eAccount->empty() ? [] : [
				\account\AccountLabelLib::pad($eAccount['class']) => self::getPartner($eAccount, ''),
			];

		}

		$partners = [];

		foreach($cAccount as $eAccount) {

			if(
				$eAccount['status'] === \account\Account::ACTIVE and
				\account\AccountLib::isAssociateClass($eAccount['class'], $eFinancialYear)
			) {
				$partners[\account\AccountLabelLib::pad($eAccount['class'])] = self::getPartner($eAccount, $eAccount['description']);
			}

		}

		// Un compte qui a des sous-comptes regroupe des associés et n'en désigne aucun : seuls les
		// derniers niveaux reçoivent une colonne.
		$partners = array_filter($partners, fn(array $partner) => array_any(
			$partners,
			fn(array $partnerOther) => $partnerOther['eAccount']['class'] !== $partner['eAccount']['class'] and str_starts_with($partnerOther['eAccount']['class'], $partner['eAccount']['class'])
		) === FALSE);

		if($partners === []) {

			$eAccount = \account\AccountLib::findByAccountNumber($cAccount, \account\AccountSetting::ASSOCIATE_ACCOUNT_PRINCIPAL_CLASS);

			if($eAccount->notEmpty()) {
				$partners[\account\AccountLabelLib::pad($eAccount['class'])] = self::getPartner($eAccount, $eAccount['description']);
			}

		}

		ksort($partners, SORT_STRING);

		return $partners;

	}

	private static function getPartner(\account\Account $eAccount, string $name): array {

		return [
			'eAccount' => $eAccount,
			'accountLabel' => \account\AccountLabelLib::pad($eAccount['class']),
			'name' => $name,
		];

	}

	/**
	 * Les comptes de charges mixtes, tels qu'ils étaient avant les groupes passés.
	 *
	 * Un sous-compte par ligne, et non une racine : l'eau, le carburant et l'irrigation n'ont ni la même
	 * part privée ni la même TVA. Le solde avant la part est le solde du moment augmenté de ce que le
	 * groupe de la charge a crédité, et c'est sur lui que le pourcentage s'applique. Une charge au solde
	 * nul ou créditeur n'a rien à partager, sauf si un groupe passé reste à retirer.
	 */
	public static function getBalances(array $trialBalance, array $vat, array $cOperationWrittenByCharge, \Collection $cAccount): array {

		$balances = [];

		foreach($trialBalance as $accountLabel => $balance) {

			$accountLabel = (string)$accountLabel;

			if(\account\AccountLabelLib::isFromClasses($accountLabel, \account\AccountSetting::PRIVATE_SHARE_CHARGE_CLASSES) === FALSE) {
				continue;
			}

			$current = round($balance['debit'] - $balance['credit'], 2);
			$cOperationWritten = $cOperationWrittenByCharge[$accountLabel] ?? new \Collection();
			$total = round($current + self::sumWritten($cOperationWritten, $accountLabel, \journal\Operation::CREDIT), 2);

			if($total <= 0.0 and $cOperationWritten->empty()) {
				continue;
			}

			$balances[$accountLabel] = [
				'eAccount' => \account\AccountLib::findByAccountNumber($cAccount, $accountLabel),
				'accountLabel' => $accountLabel,
				'description' => $balance['accountLabel'],
				// Le solde avant la part privée, que `getCheckSignature()` lit : passer la part ne fait
				// pas tomber la coche « J'ai vérifié », une charge qui bouge la fait tomber.
				'total' => $total,
				'current' => $current,
				'vat' => $vat[$accountLabel] ?? [],
			];

		}

		ksort($balances, SORT_STRING);

		return $balances;

	}

	/**
	 * La ligne qui porte la phrase sur l'assurance personnelle de l'exploitant : le 6168 quand la
	 * balance en a un, le 616 sinon. Rien ne distingue sûrement dans une écriture une assurance de
	 * l'exploitation d'une cotisation personnelle, seule la phrase peut la rappeler.
	 */
	public static function getInsuranceLine(array $balances): ?string {

		foreach([\account\AccountSetting::CHARGE_PERSONAL_INSURANCE_ACCOUNT_CLASS, (string)\account\AccountSetting::CHARGE_INSURANCE_ACCOUNT_CLASS] as $class) {

			foreach($balances as $balance) {
				if(\account\AccountLabelLib::isFromClass($balance['accountLabel'], $class)) {
					return $balance['accountLabel'];
				}
			}

		}

		return NULL;

	}

	/**
	 * Le pourcentage le plus court qui redonne le même montant au centime : la part écrite est arrondie,
	 * donc le rapport exact de 10,08 € à 50,42 € vaut 19,99 %, quand c'est 20 % qui a été saisi. Relu à
	 * deux décimales, il ferait diverger le groupe qu'il vient de produire.
	 */
	private static function getShortestRate(float $rate, float $total): float {

		$amount = round($total * $rate / 100, 2);

		foreach([0, 1] as $precision) {

			$candidate = round($rate, $precision);

			if(round($total * $candidate / 100, 2) === $amount) {
				return $candidate;
			}

		}

		return round($rate, 2);

	}

	/**
	 * Les pourcentages qu'un groupe passé donne, par contrepartie : ce que la charge a reçu au crédit,
	 * rapporté au solde qu'elle avait avant, et réparti entre contreparties au prorata de leur débit.
	 * La TVA d'une même charge étant la même fraction pour toutes, le prorata du TTC est celui du hors
	 * taxe, aux centimes près.
	 */
	public static function getWrittenRates(\Collection $cOperationWritten, string $accountLabel, float $totalBefore, array $partners): array {

		$credit = self::sumWritten($cOperationWritten, $accountLabel, \journal\Operation::CREDIT);

		if($credit === 0.0 or $totalBefore <= 0.0) {
			return [];
		}

		$debits = [];

		foreach($cOperationWritten as $eOperation) {
			if($eOperation['type'] === \journal\Operation::DEBIT) {
				$debits[$eOperation['accountLabel']] = round(($debits[$eOperation['accountLabel']] ?? 0.0) + $eOperation['amount'], 2);
			}
		}

		$sumDebits = array_sum($debits);

		if($sumDebits <= 0.0) {
			return [];
		}

		$rates = [];

		foreach(array_intersect_key($debits, $partners) as $partnerLabel => $debit) {
			$rates[$partnerLabel] = self::getShortestRate($debit / $sumDebits * $credit / $totalBefore * 100, $totalBefore);
		}

		return $rates;

	}

	/**
	 * Les pourcentages de l'exercice précédent, pour préremplir l'écran. Le solde d'avant la part se
	 * reconstitue comme pour l'exercice en cours. Sans groupe passé l'an dernier, rien n'est proposé :
	 * un pourcentage inventé serait pris pour une décision.
	 */
	public static function getPreviousRates(array $cOperationPreviousByCharge, array $previousTotals, array $balances, array $partners): array {

		$rates = [];

		foreach($cOperationPreviousByCharge as $accountLabel => $cOperationPrevious) {

			if(isset($balances[$accountLabel]) === FALSE) {
				continue;
			}

			$totalBefore = round(($previousTotals[$accountLabel] ?? 0.0) + self::sumWritten($cOperationPrevious, $accountLabel, \journal\Operation::CREDIT), 2);
			$chargeRates = self::getWrittenRates($cOperationPrevious, $accountLabel, $totalBefore, $partners);

			if($chargeRates !== []) {
				$rates[$accountLabel] = $chargeRates;
			}

		}

		return $rates;

	}

	/**
	 * Les pourcentages postés, bornés aux charges et aux contreparties de l'écran : un compte que le
	 * formulaire ne propose pas n'entre pas dans l'écriture, même glissé dans un POST fabriqué. Un champ
	 * vide vaut zéro, le pourcentage se lit au centième.
	 */
	public static function getPostedRates(array $balances, array $partners, array $input): array {

		$rates = [];

		foreach($balances as $accountLabel => $balance) {

			$chargeInput = $input[$accountLabel] ?? [];

			if(is_array($chargeInput) === FALSE) {
				continue;
			}

			foreach($partners as $partnerLabel => $partner) {

				$value = $chargeInput[$partnerLabel] ?? '';

				if(is_string($value) === FALSE) {
					continue;
				}

				$value = str_replace([' ', ','], ['', '.'], $value);

				if($value === '' or is_numeric($value) === FALSE) {
					continue;
				}

				$rate = round((float)$value, 2);

				if($rate !== 0.0) {
					$rates[$accountLabel][$partnerLabel] = $rate;
				}

			}

		}

		return $rates;

	}

	/** Les charges dont la part privée ne peut pas s'écrire : un pourcentage négatif, ou plus de 100 % à toutes les contreparties. */
	public static function getRatesOver(array $rates): array {

		$over = [];

		foreach($rates as $accountLabel => $chargeRates) {

			if(round(array_sum($chargeRates), 2) > 100.0 or array_any($chargeRates, fn($rate) => $rate < 0.0)) {
				$over[] = (string)$accountLabel;
			}

		}

		return $over;

	}

	/** Le refus d'enregistrer des pourcentages qui ne s'écrivent pas : l'écran les signale, l'enregistrement les refuse. */
	public static function checkRates(array $rates): void {

		if(self::getRatesOver($rates) !== []) {
			\Fail::log('Reconciliation::privateShareOver');
		}

	}

	/**
	 * Les groupes d'écritures, un par charge : chaque contrepartie débitée du TTC de sa part, la charge
	 * créditée de la somme des parts hors taxe, chaque compte de TVA déduite crédité de la sienne.
	 *
	 * La TVA de la part est la même fraction de la TVA que la structure a déduite sur cette charge, et
	 * non un taux appliqué au solde : une assurance n'en porte pas, un carburant n'en déduit qu'une
	 * partie. Une charge dont un compte manque au plan ne propose rien, comme pour la régularisation des
	 * écarts : mieux vaut aucune écriture qu'une écriture sur un compte qui n'existe pas.
	 */
	public static function getEntryLines(array $balances, array $partners, array $rates, \Collection $cAccount): array {

		$over = self::getRatesOver($rates);
		$groups = [];

		foreach($balances as $accountLabel => $balance) {

			$chargeRates = array_intersect_key($rates[$accountLabel] ?? [], $partners);

			if($chargeRates === [] or in_array($balance['accountLabel'], $over, TRUE) or $balance['total'] <= 0.0) {
				continue;
			}

			$lines = [];
			$charge = 0.0;
			$vatParts = [];

			foreach($chargeRates as $partnerLabel => $rate) {

				$amount = round($balance['total'] * $rate / 100, 2);
				$vatAmount = 0.0;

				foreach($balance['vat'] as $vatLabel => $vat) {
					$vatPart = round($vat * $rate / 100, 2);
					$vatParts[$vatLabel] = round(($vatParts[$vatLabel] ?? 0.0) + $vatPart, 2);
					$vatAmount = round($vatAmount + $vatPart, 2);
				}

				$charge = round($charge + $amount, 2);

				$lines[] = self::line($partners[$partnerLabel], \journal\Operation::DEBIT, round($amount + $vatAmount, 2), $partners[$partnerLabel]['name']);

			}

			$lines[] = self::line($balance, \journal\Operation::CREDIT, $charge);

			foreach($vatParts as $vatLabel => $vatPart) {
				$lines[] = self::line(['eAccount' => \account\AccountLib::findByAccountNumber($cAccount, (string)$vatLabel), 'accountLabel' => (string)$vatLabel], \journal\Operation::CREDIT, $vatPart);
			}

			$lines = array_values(array_filter($lines, fn($line) => $line['amount'] !== 0.0));

			if($lines === [] or array_any($lines, fn($line) => $line['eAccount']->empty())) {
				continue;
			}

			$groups[$accountLabel] = $lines;

		}

		return $groups;

	}

	/** Une ligne de part privée : un montant négatif, une TVA reversée par un avoir, se lit dans l'autre sens. */
	private static function line(array $account, string $type, float $amount, string $name = ''): array {

		if($amount < 0.0) {
			$type = match($type) {
				\journal\Operation::DEBIT => \journal\Operation::CREDIT,
				\journal\Operation::CREDIT => \journal\Operation::DEBIT,
			};
		}

		return ReconciliationLib::line($account, $type, abs($amount), name: $name);

	}

	/**
	 * Ce que le point porte au-delà de la liste : les pourcentages, les groupes, et ce qui a bougé
	 * depuis les groupes passés. Un groupe passé diverge quand ses pourcentages, appliqués au solde du
	 * moment, ne redonnent plus ses lignes : une charge a été saisie depuis.
	 */
	public static function getEntryData(array $balances, array $partners, array $rates, array $writtenRates, array $cOperationWrittenByCharge, \Collection $cAccount): array {

		$groups = self::getEntryLines($balances, $partners, $rates, $cAccount);
		$groupsWritten = self::getEntryLines($balances, $partners, $writtenRates, $cAccount);

		$isDiverging = FALSE;

		foreach($cOperationWrittenByCharge as $accountLabel => $cOperationWritten) {

			if(self::getLinesSignature($groupsWritten[$accountLabel] ?? []) !== self::getOperationsSignature($cOperationWritten)) {
				$isDiverging = TRUE;
			}

		}

		return [
			'rates' => $rates,
			'ratesOver' => self::getRatesOver($rates),
			'entryGroups' => $groups,
			'entry' => ($groups === []) ? [] : array_merge(...array_values($groups)),
			'isDiverging' => $isDiverging,
			'newCandidates' => 0,
		];

	}

	/**
	 * Passe les groupes, en remplaçant ceux qu'un enregistrement précédent a laissés, d'un seul geste :
	 * une transaction couvre toutes les charges, chacune portée par sa ligne de rapprochement. Une
	 * charge ramenée à zéro perd son groupe et sa ligne, qui ne porteraient plus rien.
	 */
	public static function writeEntry(FinancialYear $eFinancialYear, \Collection $cReconciliation, array $groups, string $description): void {

		Reconciliation::model()->beginTransaction();

		foreach($groups as $accountLabel => $lines) {

			ReconciliationLib::writeEntry(
				$eFinancialYear,
				ReconciliationLib::getEntryHolder($eFinancialYear, ReconciliationLib::CHECK_PRIVATE_SHARE, (string)$accountLabel),
				$lines,
				$description
			);

		}

		foreach($cReconciliation as $accountLabel => $eReconciliation) {

			if(isset($groups[$accountLabel])) {
				continue;
			}

			ReconciliationLib::writeEntry($eFinancialYear, $eReconciliation, [], $description);
			ReconciliationLib::delete($eReconciliation);

		}

		Reconciliation::model()->commit();

	}

	/** Les groupes passés, rangés par la charge que leur ligne de rapprochement porte. */
	public static function getWrittenByCharge(\Collection $cReconciliation, \Collection $cOperation): array {

		$written = [];

		foreach($cReconciliation as $accountLabel => $eReconciliation) {

			if($eReconciliation['hash'] === NULL) {
				continue;
			}

			$written[(string)$accountLabel] = $cOperation->find(fn($eOperation) => $eOperation['hash'] === $eReconciliation['hash']);

		}

		return $written;

	}

	/**
	 * Les écritures passées, telles que l'écran les relit : une contrepartie n'a pas de tiers, le nom de
	 * l'associé se reprend donc de son compte, comme l'écriture proposée le montrait.
	 */
	public static function getWrittenLines(\Collection $cOperationWritten, array $partners): array {

		$lines = [];

		foreach($cOperationWritten as $eOperation) {
			$lines[] = [
				'date' => $eOperation['date'],
				'journal' => $eOperation['journalCode']['code'],
				'accountLabel' => $eOperation['accountLabel'],
				'name' => array_key_exists($eOperation['accountLabel'], $partners) ? $partners[$eOperation['accountLabel']]['name'] : '',
				'description' => $eOperation['description'],
				'type' => $eOperation['type'],
				'amount' => $eOperation['amount'],
			];
		}

		return $lines;

	}

	private static function getLinesSignature(array $lines): array {

		$signature = [];

		foreach($lines as $line) {
			$key = $line['accountLabel'].' '.$line['type'];
			$signature[$key] = round(($signature[$key] ?? 0.0) + $line['amount'], 2);
		}

		ksort($signature, SORT_STRING);

		return $signature;

	}

	private static function getOperationsSignature(\Collection $cOperation): array {

		$signature = [];

		foreach($cOperation as $eOperation) {
			$key = $eOperation['accountLabel'].' '.$eOperation['type'];
			$signature[$key] = round(($signature[$key] ?? 0.0) + $eOperation['amount'], 2);
		}

		ksort($signature, SORT_STRING);

		return $signature;

	}

	/** Ce qu'un groupe a passé sur un compte, dans un sens. */
	private static function sumWritten(\Collection $cOperationWritten, string $accountLabel, string $type): float {

		$sum = 0.0;

		foreach($cOperationWritten as $eOperation) {
			if($eOperation['accountLabel'] === $accountLabel and $eOperation['type'] === $type) {
				$sum = round($sum + $eOperation['amount'], 2);
			}
		}

		return $sum;

	}

}
?>
