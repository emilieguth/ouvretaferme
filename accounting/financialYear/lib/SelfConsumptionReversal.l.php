<?php
namespace financialYear;

/**
 * La TVA déduite que l'exploitant rend sur ce que lui et sa famille ont consommé, une fois par exercice
 * (CGI, ann. II, art. 207, VI ; chantier tva-autoconsommation, R18 à R24bis, R35 à R42).
 *
 * Le montant est saisi : aucun texte ne fixe la formule, OTF ne le calcule pas. En comptabilité, il donne
 * un groupe crédit 44552, débit du compte de ceux qui ont consommé. Au livre des recettes, aucun groupe :
 * le montant et sa date suffisent à la déclaration qui le reprend (R37).
 */
class SelfConsumptionReversalLib extends SelfConsumptionReversalCrud {

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['status', 'amount', 'date'];
	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['status', 'amount', 'date'];
	}

	public static function create(SelfConsumptionReversal $e): void {

		if(FinancialYearLib::getById($e['financialYear']['id'])->acceptAccountingWrite() === FALSE) {
			SelfConsumptionReversal::fail('closed');
			return;
		}

		// Deux saisies sur le même exercice se rencontrent sur la clé unique, que seule l'écriture voit.
		try {
			parent::create($e);
		} catch(\DuplicateException) {
			SelfConsumptionReversal::fail('duplicate');
		}

	}

	public static function update(SelfConsumptionReversal $e, array $properties): void {

		// Comme la valeur : un montant écrit ne se corrige qu'en supprimant son groupe au journal.
		if(self::isWritten($e)) {
			SelfConsumptionReversal::fail('written');
			return;
		}

		// Un exercice clôturé ne change plus : ce que la déclaration et la clôture ont lu reste ce qui est saisi.
		if(FinancialYearLib::getById($e['financialYear']['id'])->acceptAccountingWrite() === FALSE) {
			SelfConsumptionReversal::fail('closed');
			return;
		}

		$e['updatedAt'] = new \Sql('NOW()');

		parent::update($e, array_merge($properties, ['updatedAt']));

	}

	/**
	 * La TVA à rendre n'est demandée qu'à qui a déduit la TVA de ses achats et ne collecte rien sur ce qu'il
	 * consomme : l'exploitant individuel assujetti, et le GAEC assujetti qui a choisi la dispense (R18). Une
	 * société collecte la TVA sur la valeur, une structure non assujettie n'a rien déduit.
	 */
	public static function isDue(FinancialYear $eFinancialYear, bool $hasVat): bool {

		$eFinancialYear->expects(['legalCategory', 'selfConsumptionVat']);

		return (
			$hasVat and
			(
				$eFinancialYear->isIndividual() or
				($eFinancialYear->isGaec() and $eFinancialYear['selfConsumptionVat'] === FinancialYear::EXEMPTION)
			)
		);

	}

	/**
	 * Le compte que l'exploitant individuel retient à la place du 108 (R20) : un compte de son plan, actif, et
	 * jamais un compte de TVA, que l'écriture viderait dans le compte même qu'elle crédite.
	 */
	public static function checkAccountDebit(\account\Account $eAccount): bool {

		if(
			$eAccount->empty() or
			$eAccount->isActive() === FALSE or
			str_starts_with($eAccount['class'], (string)\account\AccountSetting::VAT_CLASS)
		) {
			SelfConsumptionReversal::fail('account.check', wrapper: 'account');
			return FALSE;
		}

		return TRUE;

	}

	/** Le compte que la recherche du plan a choisi, par son numéro, parmi les comptes du plan indexés de même. */
	public static function getAccountDebit(\Collection $cAccount, string $class): \account\Account {

		return $cAccount[$class] ?? new \account\Account();

	}

	/**
	 * Retire le montant et son groupe au journal : « Reprendre l'écriture », « Revenir sur ce choix » et
	 * « Modifier » au livre des recettes partent tous de là. Comme pour la valeur, la ligne est relue sous
	 * verrou, et un groupe numéroté ne s'efface plus.
	 */
	public static function delete(SelfConsumptionReversal $e): void {

		SelfConsumptionReversal::model()->beginTransaction();

		try {

			$eSelfConsumptionReversalLocked = SelfConsumptionReversal::model()
				->select(SelfConsumptionReversal::getSelection())
				->whereId($e)
				->option('for-update')
				->get();

			$fail = self::deleteLocked($eSelfConsumptionReversalLocked);
		} catch(\Throwable $exception) {
			SelfConsumptionReversal::model()->rollBack();
			throw $exception;
		}

		// Comme write() : un refus n'a rien écrit, et une annulation emporterait la transaction de l'appelant.
		SelfConsumptionReversal::model()->commit();

		if($fail !== NULL) {
			SelfConsumptionReversal::fail($fail);
		}

	}

	private static function deleteLocked(SelfConsumptionReversal $e): ?string {

		if($e->empty()) {
			return NULL;
		}

		if(SelfConsumptionLib::getFinancialYearLocked($e['financialYear'])->acceptAccountingWrite() === FALSE) {
			return 'closed';
		}

		if(self::isWritten($e)) {

			if(\journal\OperationLib::isValidated([$e['hash']], lock: TRUE)) {
				return 'validated';
			}

			\journal\OperationLib::deleteClosingEntry($e['hash']);

		}

		parent::delete($e);

		return NULL;

	}

	public static function isWritten(SelfConsumptionReversal $e): bool {

		$e->expects(['hash']);

		return ($e['hash'] !== NULL and \journal\Operation::model()->whereHash($e['hash'])->exists());

	}

	/**
	 * La TVA à rendre répartie entre ceux qui ont consommé, une part par compte débité.
	 *
	 * En entreprise individuelle, tout va au 108 (R42). En société, chaque compte courant d'associé reçoit
	 * une part au prorata des valeurs saisies sur lui, arrondie au centime, et l'écart d'arrondi va à la plus
	 * grande part, pour que la somme des parts égale le montant saisi (décidé le 2026-11-09), un centime par
	 * part quand il en compte plusieurs ; à parts égales, au plus petit numéro de compte, aucun texte ne le
	 * fixant. Une fiche sans compte courant ouvert garde sa
	 * part, sans compte : elle attend que la fiche soit réparée et n'est jamais reversée sur les autres
	 * (CL-63).
	 *
	 * Rend une liste de parts, `eAccount` vide pour une part en attente, triée par compte.
	 */
	public static function getShares(FinancialYear $eFinancialYear, \Collection $cSelfConsumption, float $amount, \Collection $cAccount): array {

		$eFinancialYear->expects(['legalCategory']);

		if($eFinancialYear->isIndividual()) {

			$eAccountOwner = $cAccount[(string)\account\AccountSetting::OWNER_S_ACCOUNT_CLASS] ?? new \account\Account();

			return [
				SelfConsumptionLib::line($eAccountOwner->isActive() ? $eAccountOwner : new \account\Account(), \journal\Operation::DEBIT, $amount),
			];

		}

		$groups = [];

		foreach($cSelfConsumption as $eSelfConsumption) {

			$eAccount = SelfConsumptionLib::getCounterpart($eFinancialYear, $eSelfConsumption['customer'], $cAccount);
			$key = $eAccount->empty() ? 'customer-'.$eSelfConsumption['customer']['id'] : $eAccount['class'];

			$groups[$key] ??= ['eAccount' => $eAccount, 'value' => 0.0];
			$groups[$key]['value'] = round($groups[$key]['value'] + $eSelfConsumption['value'], 2);

		}

		$total = array_sum(array_column($groups, 'value'));

		if($total <= 0.0) {
			return [];
		}

		ksort($groups, SORT_STRING);

		$shares = [];

		foreach($groups as $key => $group) {
			$shares[$key] = SelfConsumptionLib::line($group['eAccount'], \journal\Operation::DEBIT, round($amount * $group['value'] / $total, 2));
		}

		// L'écart d'arrondi se rend centime par centime, d'abord à la plus grande valeur, puis aux suivantes :
		// chaque part arrondie est à un demi-centime au plus de son prorata, l'écart compte donc moins de
		// centimes qu'il n'y a de parts, et aucune ne passe sous zéro. Le tri stable laisse, à valeurs égales,
		// le plus petit numéro de compte en tête.
		$cents = (int)round(($amount - array_sum(array_column($shares, 'amount'))) * 100);

		$keys = array_keys($groups);
		usort($keys, fn($keyA, $keyB) => $groups[$keyB]['value'] <=> $groups[$keyA]['value']);

		foreach(array_slice($keys, 0, abs($cents)) as $key) {
			$shares[$key]['amount'] = round($shares[$key]['amount'] + ($cents > 0 ? 0.01 : -0.01), 2);
		}

		return array_values($shares);

	}

	/**
	 * Passe le groupe de la TVA à rendre, une fois.
	 *
	 * Rien ne s'écrit pour « J'ai déjà rendu cette TVA » ni au livre des recettes (R37). Le crédit 44552 vaut
	 * la somme des parts écrites : une part en attente n'entre pas au journal. `$eAccountDebit` est le compte
	 * que l'exploitant individuel a retenu à la place du 108 (R20) ; il n'a pas de sens en société, où les
	 * comptes viennent des fiches.
	 */
	public static function write(SelfConsumptionReversal $e, \account\Account $eAccountDebit = new \account\Account()): void {

		SelfConsumptionReversal::model()->beginTransaction();

		try {

			$eSelfConsumptionReversalLocked = SelfConsumptionReversal::model()
				->select(SelfConsumptionReversal::getSelection())
				->whereId($e)
				->option('for-update')
				->get();

			$fail = self::writeLocked($eSelfConsumptionReversalLocked, $eAccountDebit);
		} catch(\Throwable $exception) {
			SelfConsumptionReversal::model()->rollBack();
			throw $exception;
		}

		// Un refus n'a rien écrit : le commit referme cette transaction sans rien valider de plus, et le verrou
		// tombe avec la transaction la plus extérieure. Une annulation emporterait celle de l'appelant.
		SelfConsumptionReversal::model()->commit();

		if($fail !== NULL) {
			SelfConsumptionReversal::fail($fail);
			return;
		}

		$e['hash'] = $eSelfConsumptionReversalLocked['hash'];

	}

	private static function writeLocked(SelfConsumptionReversal $e, \account\Account $eAccountDebit): ?string {

		if(self::isWritten($e)) {
			return 'written';
		}

		$eFinancialYear = SelfConsumptionLib::getFinancialYearLocked($e['financialYear']);

		if($eFinancialYear->acceptAccountingWrite() === FALSE) {
			return 'closed';
		}

		$eStructure = \structure\Structure::getConnected();

		// Relu ici et non seulement à la création : la forme, le choix du GAEC et l'assujettissement ont pu
		// changer depuis la saisie, et une structure qui ne doit rien ne reçoit pas de 44552.
		$hasVat = (\structure\ConfigurationLib::getConfigurationForDate($eStructure, 'hasVat', $e['date'] ?? $eFinancialYear['endDate']) === TRUE);

		if(self::isDue($eFinancialYear, $hasVat) === FALSE) {
			return 'notDue';
		}

		if(
			$e['status'] === SelfConsumptionReversal::ALREADY_RETURNED or
			$eFinancialYear->isCashReceipts()
		) {
			return NULL;
		}

		$cAccount = \account\AccountLib::deferred($eStructure, $eFinancialYear);

		$shares = self::getShares($eFinancialYear, self::getSelfConsumptions($eFinancialYear), $e['amount'], $cAccount);

		if($eFinancialYear->isIndividual()) {

			if($eAccountDebit->notEmpty()) {
				$shares[0]['eAccount'] = $eAccountDebit;
			}

			// L'exploitant n'a qu'une part : sans compte, elle n'attend aucune fiche, elle refuse (R20).
			if($shares[0]['eAccount']->empty()) {
				return 'ownerAccount';
			}

		}

		// Une part arrondie à zéro n'a rien à écrire
		$shares = array_values(array_filter($shares, fn(array $share) => ($share['eAccount']->notEmpty() and $share['amount'] > 0.0)));

		if($shares === []) {
			return NULL;
		}

		$eAccountVat = $cAccount[\account\AccountSetting::VAT_DEDUCTED_TO_REVERSE_CLASS] ?? new \account\Account();

		if($eAccountVat->empty() or $eAccountVat->isActive() === FALSE) {
			return 'vatAccount';
		}

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_SELF_CONSUMPTION);

		$values = [
			'financialYear' => $eFinancialYear['id'],
			'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD)['id'],
			'hash' => $hash,
			'date' => $e['date'],
			'documentDate' => $e['date'],
			'paymentDate' => NULL,
			'thirdParty' => NULL,
			'description' => $eAccountVat['description'],
			'document' => new FinancialYearUi()->getTranslation('close', FinancialYearUi::getYear($eFinancialYear)),
			'vatRate' => 0,
		];

		$lines = array_merge($shares, [
			SelfConsumptionLib::line($eAccountVat, \journal\Operation::CREDIT, round(array_sum(array_column($shares, 'amount')), 2)),
		]);

		foreach($lines as $line) {

			\journal\OperationLib::createFromValues($values + [
				'accountNumber' => $line['eAccount']['class'],
				'accountLabel' => \account\AccountLabelLib::pad($line['eAccount']['class']),
				'type' => $line['type'],
				'amount' => $line['amount'],
			]);

		}

		$e['hash'] = $hash;

		parent::update($e, ['hash']);

		return NULL;

	}

	/**
	 * Les valeurs de l'exercice, avec la fiche de chaque client lue à part : les fiches vivent dans la base
	 * commune, les valeurs dans celle de la structure.
	 */
	private static function getSelfConsumptions(FinancialYear $eFinancialYear): \Collection {

		$cSelfConsumption = SelfConsumption::model()
			->select(['id', 'customer', 'value'])
			->whereFinancialYear($eFinancialYear)
			->getCollection();

		$cCustomer = \selling\CustomerLib::getByIds($cSelfConsumption->getColumnCollection('customer')->getIds(), ['id', 'accountingAccountNumber'], index: 'id');

		foreach($cSelfConsumption as $eSelfConsumption) {
			$eSelfConsumption['customer'] = $cCustomer[$eSelfConsumption['customer']['id']];
		}

		return $cSelfConsumption;

	}

}
?>
