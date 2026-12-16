<?php
namespace financialYear;

/**
 * La valeur de l'autoconsommation, saisie par client déclaré, par taux de TVA de ses ventes et par période,
 * et le groupe d'écritures qu'elle donne au journal des opérations diverses, daté du dernier jour de la
 * période (chantier tva-autoconsommation, R12 à R17).
 *
 * La valeur est toujours saisie : rien ici ne la déduit du prix de vente (R1). Le débit dit qui a consommé,
 * le 108 de l'exploitant ou le compte courant de l'associé désigné par la fiche ; le crédit va au 73, et à
 * la TVA collectée quand l'autoconsommation est soumise à la TVA (CGI, art. 257, II, 1, 1°).
 */
class SelfConsumptionLib extends SelfConsumptionCrud {

	const COUNTERPART_FINANCIAL_YEAR = 'self-consumption-financial-year';
	const COUNTERPART_ACCOUNT = 'self-consumption-account';
	const COUNTERPART_INACTIVE = 'self-consumption-inactive';

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['customer', 'vatRate', 'periodEnd', 'value'];
	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['value'];
	}

	public static function create(SelfConsumption $e): void {

		if(FinancialYearLib::getById($e['financialYear']['id'])->acceptAccountingWrite() === FALSE) {
			SelfConsumption::fail('closed');
			return;
		}

		// Deux saisies sur la même période et le même taux se rencontrent sur la clé unique, que seule l'écriture voit.
		try {
			parent::create($e);
		} catch(\DuplicateException) {
			SelfConsumption::fail('duplicate');
		}

	}

	public static function update(SelfConsumption $e, array $properties): void {

		// Une valeur écrite ne se corrige qu'en supprimant son groupe au journal, puis en la ressaisissant :
		// changée seule, elle ne dirait plus ce que le journal porte.
		if(in_array('value', $properties) and self::isWritten($e)) {
			SelfConsumption::fail('written');
			return;
		}

		// Un exercice clôturé ne change plus : ce que la déclaration et la clôture ont lu reste ce qui est saisi.
		if(FinancialYearLib::getById($e['financialYear']['id'])->acceptAccountingWrite() === FALSE) {
			SelfConsumption::fail('closed');
			return;
		}

		$e['updatedAt'] = new \Sql('NOW()');

		parent::update($e, array_merge($properties, ['updatedAt']));

	}

	/**
	 * Retire la valeur et son groupe au journal, pour la ressaisir ou ne plus rien dire de ce client. La ligne
	 * est relue sous verrou dans la transaction, avec la numérotation de son groupe : une écriture numérotée
	 * tient sa place dans la séquence du FEC, et la valeur qui l'a donnée ne s'efface plus.
	 */
	public static function delete(SelfConsumption $e): void {

		SelfConsumption::model()->beginTransaction();

		try {

			$eSelfConsumptionLocked = SelfConsumption::model()
				->select(SelfConsumption::getSelection())
				->whereId($e)
				->option('for-update')
				->get();

			$fail = self::deleteLocked($eSelfConsumptionLocked);
		} catch(\Throwable $exception) {
			SelfConsumption::model()->rollBack();
			throw $exception;
		}

		// Comme write() : un refus n'a rien écrit, et une annulation emporterait la transaction de l'appelant.
		SelfConsumption::model()->commit();

		if($fail !== NULL) {
			SelfConsumption::fail($fail);
		}

	}

	/**
	 * L'exercice relu sous verrou dans la transaction qui écrit : sa clôture, lue avant, peut s'être faite
	 * entre-temps, et seule la dernière version validée dit s'il reçoit encore des écritures.
	 */
	public static function getFinancialYearLocked(FinancialYear $eFinancialYear): FinancialYear {

		return FinancialYear::model()
			->select(FinancialYear::getSelection())
			->whereId($eFinancialYear)
			->option('for-update')
			->get();

	}

	private static function deleteLocked(SelfConsumption $e): ?string {

		if($e->empty()) {
			return NULL;
		}

		if(self::getFinancialYearLocked($e['financialYear'])->acceptAccountingWrite() === FALSE) {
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

	/**
	 * Un groupe supprimé au journal laisse son hash sur la ligne : c'est l'existence des écritures qui dit
	 * qu'une valeur est écrite, pas le hash.
	 */
	public static function isWritten(SelfConsumption $e): bool {

		$e->expects(['hash']);

		return ($e['hash'] !== NULL and \journal\Operation::model()->whereHash($e['hash'])->exists());

	}

	/**
	 * Le compte débité, qui dit qui a consommé. En entreprise individuelle, toujours le compte de
	 * l'exploitant, quelle que soit la fiche, qui peut garder le compte d'associé reçu quand la structure
	 * était une société. En société, le compte de la fiche s'il est encore un compte courant d'associé
	 * ouvert ; sinon aucun, et la valeur attend que la fiche soit réparée.
	 *
	 * La forme se lit sur l'exercice et non sur la structure : un exercice clos garde la forme sous laquelle
	 * ses écritures ont été passées.
	 */
	public static function getCounterpart(FinancialYear $eFinancialYear, \selling\Customer $eCustomer, \Collection $cAccount): \account\Account {

		return (self::getCounterpartMissing($eFinancialYear, $eCustomer, $cAccount) === NULL) ? self::findCounterpart($eFinancialYear, $eCustomer, $cAccount) : new \account\Account();

	}

	/**
	 * Ce qui manque à la contrepartie, ou NULL : l'exercice, le compte, ou un compte actif. Les causes sont
	 * celles des alertes de la fiche du client, que l'import d'un règlement redit sur sa ligne.
	 */
	public static function getCounterpartMissing(FinancialYear $eFinancialYear, \selling\Customer $eCustomer, \Collection $cAccount): ?string {

		if($eFinancialYear->empty()) {
			return self::COUNTERPART_FINANCIAL_YEAR;
		}

		$eAccount = self::findCounterpart($eFinancialYear, $eCustomer, $cAccount);

		if($eAccount->empty()) {
			return self::COUNTERPART_ACCOUNT;
		}

		return $eAccount->isActive() ? NULL : self::COUNTERPART_INACTIVE;

	}

	private static function findCounterpart(FinancialYear $eFinancialYear, \selling\Customer $eCustomer, \Collection $cAccount): \account\Account {

		$eFinancialYear->expects(['legalCategory']);
		$eCustomer->expects(['accountingAccountNumber']);

		if($eFinancialYear->isIndividual()) {
			return $cAccount[(string)\account\AccountSetting::OWNER_S_ACCOUNT_CLASS] ?? new \account\Account();
		}

		$eAccount = $cAccount[(string)$eCustomer['accountingAccountNumber']] ?? new \account\Account();

		return ($eAccount->notEmpty() and \account\AccountLib::isAssociateClass($eAccount['class'], $eFinancialYear)) ? $eAccount : new \account\Account();

	}

	/**
	 * Un GAEC assujetti choisit pour chaque exercice comment traiter l'autoconsommation de ses associés, aucun
	 * texte ne le tranchant (R25, R26) : tant qu'il n'a pas choisi, rien ne s'écrit.
	 */
	public static function isUndecided(FinancialYear $eFinancialYear, bool $hasVat): bool {

		$eFinancialYear->expects(['legalCategory', 'selfConsumptionVat']);

		return ($hasVat and $eFinancialYear->isGaec() and $eFinancialYear['selfConsumptionVat'] === NULL);

	}

	/**
	 * La valeur porte-t-elle une TVA collectée ? Une structure non assujettie n'en collecte aucune (R15).
	 * L'exploitant individuel est dispensé, et rend à la place la TVA déduite sur ce qu'il a consommé (CGI,
	 * ann. II, art. 207, VI). Une société la collecte (R14), et un GAEC selon son choix (R25).
	 */
	public static function isTaxed(FinancialYear $eFinancialYear, bool $hasVat): bool {

		$eFinancialYear->expects(['legalCategory', 'selfConsumptionVat']);

		if($hasVat === FALSE or $eFinancialYear->isIndividual()) {
			return FALSE;
		}

		if($eFinancialYear->isGaec()) {
			return ($eFinancialYear['selfConsumptionVat'] === FinancialYear::SELF_SUPPLY);
		}

		return TRUE;

	}

	/**
	 * Les lignes du groupe, sans rien écrire : le compte débité de la valeur et de sa TVA, le 73 crédité de la
	 * valeur, la TVA collectée créditée de la TVA arrondie au centime, une fois pour le groupe. Un compte que
	 * le plan n'a pas, ou plus actif, reste vide sur sa ligne : c'est à l'appelant de dire ce qui manque.
	 * Une valeur à 0 ne donne aucune ligne (R8).
	 */
	public static function getEntryLines(FinancialYear $eFinancialYear, SelfConsumption $e, \Collection $cAccount, bool $hasVat): array {

		$e->expects(['value', 'vatRate', 'customer']);

		if($e['value'] === 0.0) {
			return [];
		}

		$vat = self::isTaxed($eFinancialYear, $hasVat) ? round($e['value'] * $e['vatRate'] / 100, 2) : 0.0;

		$eAccountProduct = $cAccount[(string)\account\AccountSetting::PRODUCT_SELF_CONSUMPTION_ACCOUNT_CLASS] ?? new \account\Account();

		$lines = [
			self::line(self::getCounterpart($eFinancialYear, $e['customer'], $cAccount), \journal\Operation::DEBIT, round($e['value'] + $vat, 2)),
			self::line(($eAccountProduct->notEmpty() and $eAccountProduct->isActive()) ? $eAccountProduct : new \account\Account(), \journal\Operation::CREDIT, $e['value']),
		];

		if($vat > 0.0) {
			$eAccountVat = $cAccount[\account\AccountSetting::VAT_SELL_CLASS_ACCOUNT] ?? new \account\Account();
			$lines[] = self::line(($eAccountVat->notEmpty() and $eAccountVat->isActive()) ? $eAccountVat : new \account\Account(), \journal\Operation::CREDIT, $vat);
		}

		return $lines;

	}

	public static function line(\account\Account $eAccount, string $type, float $amount): array {

		return [
			'eAccount' => $eAccount,
			'type' => $type,
			'amount' => $amount,
		];

	}

	/**
	 * Passe le groupe de la valeur, une fois.
	 *
	 * Rien ne s'écrit pour une valeur à 0 ni pour une fiche sans compte débité : la première est une réponse,
	 * la seconde attend que la fiche soit réparée. Un 73 ou un 44571 absent du plan refuse, avec le compte qui
	 * manque. La ligne est relue sous verrou dans la transaction : deux onglets qui enregistrent la même
	 * valeur ne passent qu'un groupe (CL-28).
	 */
	public static function write(SelfConsumption $e): void {

		SelfConsumption::model()->beginTransaction();

		try {

			$eSelfConsumptionLocked = SelfConsumption::model()
				->select(SelfConsumption::getSelection())
				->whereId($e)
				->option('for-update')
				->get();

			$fail = self::writeLocked($eSelfConsumptionLocked);
		} catch(\Throwable $exception) {
			SelfConsumption::model()->rollBack();
			throw $exception;
		}

		// Un refus n'a rien écrit : le commit referme cette transaction sans rien valider de plus, et le verrou
		// tombe avec la transaction la plus extérieure. Une annulation emporterait celle de l'appelant.
		SelfConsumption::model()->commit();

		if($fail !== NULL) {
			SelfConsumption::fail($fail);
			return;
		}

		$e['hash'] = $eSelfConsumptionLocked['hash'];

	}

	/**
	 * Le refus, ou NULL quand le groupe est passé ou n'avait pas à l'être.
	 */
	private static function writeLocked(SelfConsumption $e): ?string {

		if(self::isWritten($e)) {
			return 'written';
		}

		$eFinancialYear = self::getFinancialYearLocked($e['financialYear']);

		if($eFinancialYear->acceptAccountingWrite() === FALSE) {
			return 'closed';
		}
		$eStructure = \structure\Structure::getConnected();

		$hasVat = (\structure\ConfigurationLib::getConfigurationForDate($eStructure, 'hasVat', $e['periodEnd']) === TRUE);

		if(self::isUndecided($eFinancialYear, $hasVat)) {
			return 'undecided';
		}

		$e['customer'] = \selling\CustomerLib::getById($e['customer']['id'], ['id', 'name', 'accountingAccountNumber']);

		$lines = self::getEntryLines($eFinancialYear, $e, \account\AccountLib::deferred($eStructure, $eFinancialYear), $hasVat);

		if($lines === [] or $lines[0]['eAccount']->empty()) {
			return NULL;
		}

		if($lines[1]['eAccount']->empty()) {
			return 'productAccount';
		}

		if(count($lines) === 3 and $lines[2]['eAccount']->empty()) {
			return 'vatAccount';
		}

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_SELF_CONSUMPTION);

		$values = [
			'financialYear' => $eFinancialYear['id'],
			'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD)['id'],
			'hash' => $hash,
			'date' => $e['periodEnd'],
			'documentDate' => $e['periodEnd'],
			'paymentDate' => NULL,
			'description' => $e['customer']['name'],
			'document' => new FinancialYearUi()->getTranslation('close', FinancialYearUi::getYear($eFinancialYear)),
		];

		// La contrepartie a le tiers du client, comme à l'import de ses règlements (`ImportLib::importPayment()`),
		// pour que le lettrage du compte rapproche ce qu'il a versé de ce qu'il a pris
		$eThirdParty = \thirdParty\ThirdPartyLib::getOrCreateByCustomer($e['customer']);

		$cOperation = new \Collection();

		foreach($lines as $index => $line) {
			$cOperation[] = \journal\OperationLib::createFromValues($values + self::getOperationValues($line) + [
				'thirdParty' => ($index === 0) ? $eThirdParty['id'] : NULL,
			]);
		}

		// La TVA collectée se rattache à la ligne du 73, dont elle est la taxe, comme une saisie la rattache à
		// sa ligne de produit : le 73 porte le taux et le compte de TVA.
		if($cOperation->count() === 3) {

			[$eOperationProduct, $eOperationVat] = [$cOperation[1], $cOperation[2]];

			$eOperationProduct['vatRate'] = $e['vatRate'];
			$eOperationProduct['vatAccountNumber'] = \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT;
			\journal\OperationLib::update($eOperationProduct, ['vatRate', 'vatAccountNumber']);

			$eOperationVat['operation'] = $eOperationProduct;
			\journal\OperationLib::update($eOperationVat, ['operation']);

		}

		$e['hash'] = $hash;

		parent::update($e, ['hash']);

		return NULL;

	}

	private static function getOperationValues(array $line): array {

		return [
			'accountNumber' => $line['eAccount']['class'],
			'accountLabel' => \account\AccountLabelLib::pad($line['eAccount']['class']),
			'type' => $line['type'],
			'amount' => $line['amount'],
			'vatRate' => 0,
			// Posée vide, la règle se déduit du compte comme pour une saisie (`Operation::properties()`) : le 73
			// reste hors chiffre d'affaires, et la TVA collectée entre dans les taxes que la déclaration ventile
			'vatRule' => NULL,
		];

	}

	/**
	 * La fusion de deux fiches reporte les valeurs de la fiche absorbée sur la fiche conservée. Une valeur
	 * que la fiche conservée porte déjà pour le même exercice, le même taux et la même période reste sur la
	 * fiche absorbée : la clé unique refuse les deux, et les additionner désaccorderait chacune de son groupe
	 * d'écritures.
	 */
	public static function updateCustomer(\selling\Customer $eCustomerFrom, \selling\Customer $eCustomerTo): void {

		$cSelfConsumptionTo = SelfConsumption::model()
			->select(['financialYear', 'vatRate', 'periodEnd'])
			->whereCustomer($eCustomerTo)
			->getCollection();

		$keys = [];

		foreach($cSelfConsumptionTo as $eSelfConsumptionTo) {
			$keys[] = self::getKey($eSelfConsumptionTo);
		}

		$cSelfConsumptionFrom = SelfConsumption::model()
			->select(['id', 'financialYear', 'vatRate', 'periodEnd'])
			->whereCustomer($eCustomerFrom)
			->getCollection();

		foreach($cSelfConsumptionFrom as $eSelfConsumptionFrom) {

			if(in_array(self::getKey($eSelfConsumptionFrom), $keys, TRUE)) {
				continue;
			}

			$eSelfConsumptionFrom['customer'] = $eCustomerTo;

			parent::update($eSelfConsumptionFrom, ['customer']);

		}

	}

	private static function getKey(SelfConsumption $e): string {
		return $e['financialYear']['id'].'|'.number_format($e['vatRate'], 2, '.', '').'|'.$e['periodEnd'];
	}

}
?>
