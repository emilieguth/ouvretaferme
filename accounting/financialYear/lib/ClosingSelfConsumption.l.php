<?php
namespace financialYear;

/**
 * Le point « selfConsumption » de la clôture : la valeur de l'autoconsommation de l'exercice, saisie par
 * client déclaré, par taux et par période, puis la TVA déduite à rendre sur ce qui a été consommé
 * (chantier tva-autoconsommation, lot 3, R17 à R41).
 *
 * Un seul calcul pour les deux portes : l'écran de clôture du réel, qui le range avec les points
 * d'inventaire, et la page propre du point, que la clôture du livre des recettes et la déclaration
 * annuelle désignent. Le point ne refuse jamais la clôture (R9) : il informe au réel, il avertit au
 * livre.
 *
 * Le point ne passe pas par ReconciliationLib, dont une ligne porte un montant pour un compte et un
 * exercice. Ici une valeur porte un client, un taux et une période, chacune avec son groupe, et la TVA
 * à rendre a son propre statut. Ces réponses vivent dans SelfConsumption et SelfConsumptionReversal,
 * qui ont leur écriture, leur reprise et leur verrou. Une valeur dite ou des écritures reconnues tiennent
 * lieu de réponse : il n'y a pas de coche à poser.
 *
 * Les ventes et les fiches vivent dans la base commune, les valeurs, les écritures et les coches dans
 * celle de la structure : chaque lecture se fait à part, jamais par une jointure.
 */
class ClosingSelfConsumptionLib {

	const CHECK = 'selfConsumption';

	// La reconnaissance des écritures au 73 passées à la main, gardée comme une coche de clôture : sa
	// signature est faite des lignes reconnues, et tombe dès que l'une d'elles change (R32).
	const CHECK_MANUAL = 'selfConsumptionManual';

	/**
	 * Tout ce que le point montre et juge, ou NULL quand l'exercice n'a ni client en autoconsommation ni
	 * valeur saisie : le point est alors absent (R2).
	 */
	public static function getData(\structure\Structure $eStructure, FinancialYear $eFinancialYear): ?array {

		$eFinancialYear->expects(['startDate', 'endDate', 'legalCategory', 'selfConsumptionVat', 'accountingMode']);

		$cSelfConsumption = SelfConsumption::model()
			->select(SelfConsumption::getSelection())
			->whereFinancialYear($eFinancialYear)
			->getCollection();

		$cCustomer = \selling\CustomerLib::getSelfConsumptionByStructure($eStructure, $cSelfConsumption->getColumnCollection('customer')->getIds());

		if($cCustomer->empty()) {
			return NULL;
		}

		$isCashReceipts = $eFinancialYear->isCashReceipts();
		$cAccount = \account\AccountLib::deferred($eStructure, $eFinancialYear);
		$periods = self::getPeriods($eStructure, $eFinancialYear);

		$rows = self::getRows($eStructure, $eFinancialYear, $cCustomer, $cSelfConsumption, $periods, $cAccount);

		if($rows === []) {
			return NULL;
		}

		$hasVat = (\structure\ConfigurationLib::getConfigurationForDate($eStructure, 'hasVat', $eFinancialYear['endDate']) === TRUE);
		$isUndecided = SelfConsumptionLib::isUndecided($eFinancialYear, $hasVat);

		$cOperationWritten = self::getOperationsByHashes($cSelfConsumption->getColumn('hash'));
		$hashesWritten = array_unique($cOperationWritten->getColumn('hash'));
		$hashesValidated = self::getHashesNumbered($cOperationWritten);

		foreach($rows as &$row) {
			$row['isWritten'] = ($row['eSelfConsumption']->notEmpty() and in_array($row['eSelfConsumption']['hash'], $hashesWritten, TRUE));
			$row['isValidated'] = ($row['isWritten'] and in_array($row['eSelfConsumption']['hash'], $hashesValidated, TRUE));
		}
		unset($row);

		$manual = $isCashReceipts ? self::getManualEmpty() : self::getManual($eFinancialYear);

		$consumed = round(array_sum(array_map(fn(array $row) => $row['eSelfConsumption']->empty() ? 0.0 : $row['eSelfConsumption']['value'], $rows)) + ($manual['isRecognized'] ? $manual['amount'] : 0.0), 2);

		$eAccountProduct = $cAccount[(string)\account\AccountSetting::PRODUCT_SELF_CONSUMPTION_ACCOUNT_CLASS] ?? new \account\Account();

		$data = [
			'key' => self::CHECK,
			'year' => FinancialYearUi::getYear($eFinancialYear),
			'isCashReceipts' => $isCashReceipts,
			'isEditable' => ($eFinancialYear->acceptAccountingWrite() and $eFinancialYear->canWrite()),
			'hasVat' => $hasVat,
			'isUndecided' => $isUndecided,
			'selfConsumptionVatPrevious' => $eFinancialYear->isGaec() ? FinancialYearLib::getPreviousFinancialYear($eFinancialYear) : new FinancialYear(),
			'periods' => $periods,
			'rows' => $rows,
			'hasProductAccount' => ($eAccountProduct->notEmpty() and $eAccountProduct->isActive()),
			'cAccount' => $cAccount,
			'cOperationWritten' => $cOperationWritten,
			'isWritten' => $cOperationWritten->notEmpty(),
			'importedSales' => self::getImportedSales($eFinancialYear, $cCustomer),
			'manual' => $manual,
			'consumed' => $consumed,
			'savedAt' => $cSelfConsumption->empty() ? NULL : max($cSelfConsumption->getColumn('updatedAt')),
		];

		$data['values'] = self::getSavedValues($rows);
		$data['entry'] = self::getEntry($eFinancialYear, $data, $data['values']);
		$data['isValueComplete'] = self::isValueComplete($data);
		$data['reversal'] = self::getReversal($eStructure, $eFinancialYear, $data);
		$data['isComplete'] = ($data['isValueComplete'] and ($data['reversal']['isDue'] === FALSE or $data['reversal']['isSettled']));

		return $data;

	}

	/**
	 * Le point de l'écran de clôture du réel, dans la forme des autres points : informatif tant qu'une
	 * valeur ou la TVA à rendre reste à faire, conforme quand tout est enregistré et écrit (R36).
	 */
	public static function getCheck(array $data): array {

		return [
			'key' => self::CHECK,
			'theme' => ClosingLib::THEME_COMPLETE,
			'phase' => ClosingLib::PHASE_INVENTORY,
			'status' => $data['isComplete'] ? ClosingLib::STATUS_OK : ClosingLib::STATUS_INFO,
			'weight' => 0,
			'selfConsumption' => $data,
		];

	}

	/**
	 * Les périodes de l'exercice, une par état d'assujettissement : l'exercice entier le plus souvent, deux
	 * quand l'assujettissement commence ou cesse en cours d'exercice (CL-17). Chaque période reçoit ses
	 * propres valeurs, datées de son dernier jour.
	 */
	public static function getPeriods(\structure\Structure $eStructure, FinancialYear $eFinancialYear): array {

		$periodsWithVat = \structure\ConfigurationLib::getHasVatPeriods($eStructure, $eFinancialYear['startDate'], $eFinancialYear['endDate']);

		$periods = [];
		$start = $eFinancialYear['startDate'];

		foreach($periodsWithVat as [$from, $to]) {

			if($from > $start) {
				$periods[] = ['start' => $start, 'end' => date('Y-m-d', strtotime($from.' - 1 day')), 'hasVat' => FALSE];
			}

			$periods[] = ['start' => $from, 'end' => $to, 'hasVat' => TRUE];
			$start = date('Y-m-d', strtotime($to.' + 1 day'));

		}

		if($start <= $eFinancialYear['endDate']) {
			$periods[] = ['start' => $start, 'end' => $eFinancialYear['endDate'], 'hasVat' => FALSE];
		}

		return $periods;

	}

	/**
	 * Les lignes du point, une par client, par taux de TVA de ses ventes et par période (R4), avec le relevé
	 * des ventes qui ne sont pas encore en comptabilité : leur nombre, leur total hors taxe et leurs produits.
	 * Une valeur saisie que le relevé ne redonne plus garde sa ligne.
	 */
	private static function getRows(\structure\Structure $eStructure, FinancialYear $eFinancialYear, \Collection $cCustomer, \Collection $cSelfConsumption, array $periods, \Collection $cAccount): array {

		$cSale = self::getSales($eFinancialYear, $cCustomer, imported: FALSE)->find(indexByKey: 'id', clone: FALSE);

		$cItem = $cSale->empty() ? new \Collection() : \selling\Item::model()
			->select(['sale', 'name', 'number', 'vatRate', 'netPriceExcludingVat'])
			->whereSale('IN', $cSale)
			->whereIngredientOf(NULL)
			->getCollection();

		$rows = [];

		foreach($cItem as $eItem) {

			$eSale = $cSale[$eItem['sale']['id']];

			// Une fiche que la structure a choisi d'ignorer sort du point comme de l'import des ventes
			if($cCustomer->offsetExists($eSale['customer']['id']) === FALSE) {
				continue;
			}

			$eCustomer = $cCustomer[$eSale['customer']['id']];

			$row = &self::askRow($rows, $eCustomer, (float)$eItem['vatRate'], self::getPeriodEnd($periods, $eSale['deliveredAt']));

			$row['sales'][$eSale['id']] = TRUE;
			$row['amountExcludingVat'] = round($row['amountExcludingVat'] + (float)$eItem['netPriceExcludingVat'], 2);

			$row['products'][$eItem['name']] ??= ['name' => $eItem['name'], 'number' => 0.0, 'amountExcludingVat' => 0.0];
			$row['products'][$eItem['name']]['number'] = round($row['products'][$eItem['name']]['number'] + (float)$eItem['number'], 4);
			$row['products'][$eItem['name']]['amountExcludingVat'] = round($row['products'][$eItem['name']]['amountExcludingVat'] + (float)$eItem['netPriceExcludingVat'], 2);

			unset($row);

		}

		foreach($cSelfConsumption as $eSelfConsumption) {

			$row = &self::askRow($rows, $cCustomer[$eSelfConsumption['customer']['id']], $eSelfConsumption['vatRate'], $eSelfConsumption['periodEnd']);
			$row['eSelfConsumption'] = $eSelfConsumption;
			unset($row);

		}

		$hasVatByPeriodEnd = array_column($periods, 'hasVat', 'end');

		foreach($rows as &$row) {

			$row['sales'] = count($row['sales']);

			usort($row['products'], fn(array $productA, array $productB) => $productB['amountExcludingVat'] <=> $productA['amountExcludingVat']);

			$row['hasVat'] = ($hasVatByPeriodEnd[$row['periodEnd']] ?? FALSE);
			$row['isTaxed'] = SelfConsumptionLib::isTaxed($eFinancialYear, $row['hasVat']);
			$row['eAccountCounterpart'] = SelfConsumptionLib::getCounterpart($eFinancialYear, $row['eCustomer'], $cAccount);
			$row['accountCounterpartLabel'] = $row['eAccountCounterpart']->empty() ? NULL : \account\AccountLabelLib::pad($row['eAccountCounterpart']['class']);

		}
		unset($row);

		uasort($rows, fn(array $rowA, array $rowB) => [$rowA['eCustomer']['name'], $rowA['periodEnd'], $rowA['vatRate']] <=> [$rowB['eCustomer']['name'], $rowB['periodEnd'], $rowB['vatRate']]);

		return $rows;

	}

	private static function &askRow(array &$rows, \selling\Customer $eCustomer, float $vatRate, string $periodEnd): array {

		$index = self::getIndex($eCustomer, $vatRate, $periodEnd);

		$rows[$index] ??= [
			'index' => $index,
			'eCustomer' => $eCustomer,
			'vatRate' => $vatRate,
			'periodEnd' => $periodEnd,
			'sales' => [],
			'amountExcludingVat' => 0.0,
			'products' => [],
			'eSelfConsumption' => new SelfConsumption(),
		];

		return $rows[$index];

	}

	/**
	 * La clé d'une ligne dans le formulaire, `value[<index>]` : le client, le taux en centièmes et la fin de
	 * période, sans point ni tiret que PHP ou le sélecteur auraient à interpréter.
	 */
	public static function getIndex(\selling\Customer $eCustomer, float $vatRate, string $periodEnd): string {
		return $eCustomer['id'].'_'.(int)round($vatRate * 100).'_'.str_replace('-', '', $periodEnd);
	}

	private static function getPeriodEnd(array $periods, string $date): string {

		foreach($periods as $period) {
			if($date >= $period['start'] and $date <= $period['end']) {
				return $period['end'];
			}
		}

		return end($periods)['end'];

	}

	private static function getOperationsByHashes(array $hashes): \Collection {

		$hashes = array_values(array_filter($hashes, fn(?string $hash) => $hash !== NULL));

		if($hashes === []) {
			return new \Collection();
		}

		return \journal\Operation::model()
			->select([
				'id', 'hash', 'number', 'date', 'createdAt', 'accountLabel', 'description', 'type', 'amount',
				'journalCode' => ['code'],
				'thirdParty' => ['name'],
			])
			->whereHash('IN', $hashes)
			->sort(['hash' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

	}

	/** Les groupes dont une ligne est numérotée : ils tiennent leur place au FEC et ne bougent plus. */
	private static function getHashesNumbered(\Collection $cOperation): array {

		return array_values(array_unique($cOperation->find(fn(\journal\Operation $eOperation) => $eOperation['number'] !== NULL)->getColumn('hash')));

	}

	/**
	 * Les ventes livrées de l'exercice aux clients déclarés en autoconsommation, celles que l'import des ventes
	 * a déjà passées en comptabilité au prix de vente ou les autres. Le paiement ne les borne pas comme une
	 * vente ordinaire : ce qu'une structure prend pour elle, personne ne le paie, et la vente est souvent
	 * marquée « jamais payée ». fillDeclared(), que l'import et l'export d'un règlement interrogent, en reprend les bornes.
	 */
	private static function getSales(FinancialYear $eFinancialYear, \Collection $cCustomer, bool $imported): \Collection {

		$cCustomerDeclared = $cCustomer->find(fn(\selling\Customer $eCustomer) => $eCustomer['accountingNature'] === \selling\Customer::SELF_CONSUMPTION);

		if($cCustomerDeclared->empty()) {
			return new \Collection();
		}

		$cSale = \selling\Sale::model()
			->select(['id', 'deliveredAt', 'priceIncludingVat', 'customer', 'accountingHash'])
			->whereCustomer('IN', $cCustomerDeclared)
			->wherePreparationStatus(\selling\Sale::DELIVERED)
			->whereProfile(\selling\Sale::SALE)
			->whereType(\selling\Sale::PRIVATE)
			->whereInvoice(NULL)
			->whereAccountingIgnoredAt(NULL)
			->wherePriceExcludingVat('!=', 0.0)
			->whereDeliveredAt('BETWEEN', new \Sql(\selling\Sale::model()->format($eFinancialYear['startDate']).' AND '.\selling\Sale::model()->format($eFinancialYear['endDate'])))
			->sort(['deliveredAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

		$salesImportedByPayment = self::getSalesImportedByPayment($cSale);

		return $cSale->find(fn(\selling\Sale $eSale) => self::isImported($eSale, $salesImportedByPayment) === $imported);

	}

	/**
	 * La vente est-elle déjà au journal au prix de vente ? Sa pièce importée à l'engagement, ou l'un de ses
	 * règlements importé sur un produit avant que le client soit déclaré.
	 */
	private static function isImported(\selling\Sale $eSale, array $salesImportedByPayment): bool {

		return ($eSale['accountingHash'] !== NULL or in_array($eSale['id'], $salesImportedByPayment, TRUE));

	}

	/**
	 * Le règlement de la vente crédite-t-il la contrepartie de l'autoconsommation et non un produit
	 * (`preaccounting\FecLib::generateSelfConsumptionPaymentData()`) ? Lu sur une vente que fillDeclared() a
	 * préparée avec les autres ventes de son générateur.
	 */
	public static function isDeclared(\selling\Sale $eSale): bool {

		$eSale->expects(['selfConsumptionDeclared']);

		return $eSale['selfConsumptionDeclared'];

	}

	/**
	 * Pose `selfConsumptionDeclared` sur chaque vente : vrai pour une vente que le relevé d'un exercice compte
	 * ou comptera, aux bornes de getSales(). Sa valeur vient alors de ce relevé. Personne n'écrit plus le relevé
	 * d'un exercice clos : une vente qui y est livrée n'est déclarée que si son relevé a déjà la fiche du client,
	 * sans quoi elle ne serait comptée nulle part, et son règlement suit celui d'une vente ordinaire. Il en va
	 * de même d'une vente qu'une clôture en trésorerie a constatée avant la déclaration, l'exercice étant clos.
	 *
	 * Une fois pour toutes les ventes d'un générateur, une même vente pouvant y figurer sous plusieurs copies,
	 * une par règlement : trois requêtes au plus, et aucune quand aucune fiche n'est déclarée.
	 */
	public static function fillDeclared(\Collection $cSale, \Collection $cFinancialYear): void {

		$cSaleCandidate = new \Collection();

		foreach($cSale as $eSale) {

			$eSale['selfConsumptionDeclared'] = self::isCandidate($eSale, $cFinancialYear);

			if($eSale['selfConsumptionDeclared']) {
				$cSaleCandidate[] = $eSale;
			}

		}

		if($cSaleCandidate->empty()) {
			return;
		}

		$salesImportedByPayment = self::getSalesImportedByPayment($cSaleCandidate);
		$customersWritten = self::getCustomersWrittenInClosed($cSaleCandidate, $cFinancialYear);

		foreach($cSaleCandidate as $eSale) {

			$eFinancialYear = FinancialYearLib::getFinancialYearForDate($eSale['deliveredAt'], $cFinancialYear);

			$eSale['selfConsumptionDeclared'] = (
				self::isImported($eSale, $salesImportedByPayment) === FALSE and
				(
					$eFinancialYear->acceptAccountingWrite() or
					in_array($eFinancialYear['id'].'-'.$eSale['customer']['id'], $customersWritten, TRUE)
				)
			);

		}

	}

	/** Les bornes de getSales() que la vente chargée dit seule, sans requête. */
	private static function isCandidate(\selling\Sale $eSale, \Collection $cFinancialYear): bool {

		$eSale->expects(['preparationStatus', 'profile', 'type', 'invoice', 'accountingIgnoredAt', 'accountingHash', 'priceExcludingVat', 'deliveredAt', 'customer']);

		// Une vente sans client, comme une vente de caisse d'un marché, n'est l'autoconsommation de personne
		if($eSale['customer']->empty()) {
			return FALSE;
		}

		$eSale['customer']->expects(['accountingNature', 'accountingIgnoredAt']);

		return (
			$eSale['customer']['accountingNature'] === \selling\Customer::SELF_CONSUMPTION and
			$eSale['customer']['accountingIgnoredAt'] === NULL and
			$eSale['preparationStatus'] === \selling\Sale::DELIVERED and
			$eSale['profile'] === \selling\Sale::SALE and
			$eSale['type'] === \selling\Sale::PRIVATE and
			$eSale['invoice']->empty() and
			$eSale['accountingIgnoredAt'] === NULL and
			$eSale['priceExcludingVat'] !== 0.0 and
			FinancialYearLib::getFinancialYearForDate($eSale['deliveredAt'], $cFinancialYear)->notEmpty()
		);

	}

	/**
	 * Les couples exercice et client, `<exercice>-<client>`, dont le relevé d'un exercice clos a une valeur,
	 * pour les ventes livrées dans un exercice clos. Aucune requête quand toutes le sont dans un exercice ouvert.
	 * Un seul IN, sur la tête de la clé unique : un second, sur le client, ferait lire l'index en entier.
	 */
	private static function getCustomersWrittenInClosed(\Collection $cSale, \Collection $cFinancialYear): array {

		$financialYears = [];
		$customers = [];

		foreach($cSale as $eSale) {

			$eFinancialYear = FinancialYearLib::getFinancialYearForDate($eSale['deliveredAt'], $cFinancialYear);

			if($eFinancialYear->acceptAccountingWrite() === FALSE) {
				$financialYears[] = $eFinancialYear['id'];
				$customers[$eSale['customer']['id']] = TRUE;
			}

		}

		if($financialYears === []) {
			return [];
		}

		$cSelfConsumption = SelfConsumption::model()
			->select(['financialYear', 'customer'])
			->whereFinancialYear('IN', array_values(array_unique($financialYears)))
			->getCollection();

		$written = [];

		foreach($cSelfConsumption as $eSelfConsumption) {
			if(array_key_exists($eSelfConsumption['customer']['id'], $customers)) {
				$written[] = $eSelfConsumption['financialYear']['id'].'-'.$eSelfConsumption['customer']['id'];
			}
		}

		return $written;

	}

	/**
	 * Les ventes dont un règlement est entré en comptabilité sur un produit, avant que le client soit déclaré :
	 * leur valeur est au journal au prix de vente, comme une vente importée. Le règlement importé après la
	 * déclaration crédite la contrepartie, et sa vente reste au relevé. Le règlement vit dans la base commune
	 * et ses écritures dans celle de la structure : deux requêtes.
	 */
	private static function getSalesImportedByPayment(\Collection $cSale): array {

		if($cSale->empty()) {
			return [];
		}

		$cPayment = \payment\Payment::model()
			->select(['sale', 'accountingHash'])
			->whereSale('IN', $cSale)
			->whereStatus(\payment\Payment::PAID)
			->whereAccountingHash('!=', NULL)
			->getCollection();

		if($cPayment->empty()) {
			return [];
		}

		$hashesProduct = \journal\Operation::model()
			->whereHash('IN', array_values(array_unique($cPayment->getColumn('accountingHash'))))
			->whereAccountLabel('LIKE', \account\AccountSetting::PRODUCT_ACCOUNT_CLASS.'%')
			->getColumn('hash');

		$sales = [];

		foreach($cPayment as $ePayment) {
			if(in_array($ePayment['accountingHash'], $hashesProduct, TRUE)) {
				$sales[] = $ePayment['sale']['id'];
			}
		}

		return array_values(array_unique($sales));

	}

	/**
	 * Les ventes déjà passées en comptabilité par l'import, que le relevé ne compte pas (R31) : leur valeur
	 * y est déjà, au prix de vente, et la saisir encore la compterait deux fois.
	 */
	private static function getImportedSales(FinancialYear $eFinancialYear, \Collection $cCustomer): array {

		$cSale = self::getSales($eFinancialYear, $cCustomer, imported: TRUE);

		return [
			'count' => $cSale->count(),
			'amount' => round($cSale->sum('priceIncludingVat'), 2),
		];

	}

	private static function getManualEmpty(): array {

		return [
			'cOperation' => new \Collection(),
			'amount' => 0.0,
			'signature' => [],
			'isRecognized' => FALSE,
			'eCheck' => new Check(),
		];

	}

	/**
	 * Les écritures au 73 de l'exercice que ni ce point ni l'import des ventes n'ont passées (R32) : leurs
	 * groupes portent la lettre de l'autoconsommation, les autres sont saisis à la main ou repris d'un
	 * autre logiciel. Une fois reconnues comme la valeur de l'exercice, elles en tiennent lieu.
	 */
	public static function getManual(FinancialYear $eFinancialYear): array {

		$cOperation = \journal\Operation::model()
			->select(['id', 'date', 'type', 'amount', 'vatRate', 'hash'])
			->whereFinancialYear($eFinancialYear)
			->whereAccountLabel('LIKE', \account\AccountSetting::PRODUCT_SELF_CONSUMPTION_ACCOUNT_CLASS.'%')
			->or(
				fn() => $this->whereHash(NULL),
				fn() => $this->whereHash('NOT LIKE', '%'.\journal\JournalSetting::HASH_LETTER_SELF_CONSUMPTION),
			)
			->sort(['id' => SORT_ASC])
			->getCollection();

		if($cOperation->empty()) {
			return self::getManualEmpty();
		}

		$amount = 0.0;
		$lines = [];

		foreach($cOperation as $eOperation) {
			$amount = round($amount + ($eOperation['type'] === \journal\Operation::CREDIT ? $eOperation['amount'] : -$eOperation['amount']), 2);
			$lines[] = $eOperation['id'].'|'.$eOperation['type'].'|'.number_format($eOperation['amount'], 2, '.', '');
		}

		$signature = ['lines' => $lines];

		$eCheck = CheckLib::getByFinancialYear($eFinancialYear)[self::CHECK_MANUAL] ?? new Check();

		return [
			'cOperation' => $cOperation,
			'amount' => $amount,
			'signature' => $signature,
			'isRecognized' => ($eCheck->notEmpty() and ClosingLib::hasSignatureChanged($eCheck['signature'], $signature) === FALSE),
			'eCheck' => $eCheck,
		];

	}

	/**
	 * La valeur est-elle dite pour tout l'exercice ? Chaque ligne a sa valeur, et ses écritures quand elle en
	 * donne, ou les écritures passées à la main sont reconnues. Le livre des recettes écrit la valeur comme le
	 * réel (R17). Une fiche sans compte courant laisse sa valeur en attente, et le point avec elle (R42).
	 */
	private static function isValueComplete(array $data): bool {

		if($data['manual']['isRecognized']) {
			return TRUE;
		}

		if($data['isUndecided']) {
			return FALSE;
		}

		foreach($data['rows'] as $row) {

			if($row['eSelfConsumption']->empty()) {
				return FALSE;
			}

			if($row['eSelfConsumption']['value'] > 0.0 and $row['isWritten'] === FALSE) {
				return FALSE;
			}

		}

		return TRUE;

	}

	/**
	 * La TVA à rendre (R18 à R24bis) : due ou non, ce qui est déjà saisi, la date proposée, les repères qui
	 * aident à l'estimer, et ce qui empêche ou précède son écriture.
	 */
	private static function getReversal(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $data): array {

		$eSelfConsumptionReversal = SelfConsumptionReversal::model()
			->select(SelfConsumptionReversal::getSelection())
			->whereFinancialYear($eFinancialYear)
			->get();

		$cOperationWritten = self::getOperationsByHashes([$eSelfConsumptionReversal['hash'] ?? NULL]);
		$isWritten = $cOperationWritten->notEmpty();

		$taxed = $data['isCashReceipts'] ? ['amount' => 0.0, 'date' => NULL] : self::getTaxed($eFinancialYear);

		$isDueByForm = SelfConsumptionReversalLib::isDue($eFinancialYear, $data['hasVat']);
		$isDue = ($isDueByForm and $taxed['amount'] === 0.0);

		if($eSelfConsumptionReversal->empty()) {
			$isSettled = FALSE;
		} else if($eSelfConsumptionReversal['status'] === SelfConsumptionReversal::ALREADY_RETURNED or $data['isCashReceipts']) {
			$isSettled = TRUE;
		} else {
			$isSettled = $isWritten;
		}

		$date = $eSelfConsumptionReversal['date'] ?? self::getReversalDate($eFinancialYear);

		$eAccountOwner = $data['cAccount'][(string)\account\AccountSetting::OWNER_S_ACCOUNT_CLASS] ?? new \account\Account();
		$eAccountVat = $data['cAccount'][\account\AccountSetting::VAT_DEDUCTED_TO_REVERSE_CLASS] ?? new \account\Account();

		$markers = self::getMarkers($eFinancialYear, $data['consumed']);

		return [
			'isDue' => $isDue,
			// Due par la forme de la structure, écartée par la TVA déjà collectée sur une écriture au 73 (R22)
			'isDueByForm' => $isDueByForm,
			'taxed' => $taxed,
			'eSelfConsumptionReversal' => $eSelfConsumptionReversal,
			'cOperationWritten' => $cOperationWritten,
			'isWritten' => $isWritten,
			'isValidated' => (self::getHashesNumbered($cOperationWritten) !== []),
			'isSettled' => $isSettled,
			// Montrée une fois la valeur dite : elle se calcule sur ce qui a été consommé (R34)
			'isShown' => ($isDue and ($data['isValueComplete'] or $isSettled)),
			'date' => $date,
			'eAccountOwner' => ($eAccountOwner->notEmpty() and $eAccountOwner->isActive()) ? $eAccountOwner : new \account\Account(),
			'hasVatAccount' => ($eAccountVat->notEmpty() and $eAccountVat->isActive()),
			'markers' => $markers,
			'isDeclared' => ($date !== NULL and \vat\DeclarationLib::getDeclaredBetween($date, $date)->notEmpty()),
			// L'écriture de TVA de l'exercice, déjà passée sans ce montant, est à reprendre après lui (R39)
			'isVatEntryBefore' => (
				$data['isCashReceipts'] === FALSE and
				$isSettled === FALSE and
				ClosingLib::hasVatEntry(ReconciliationLib::getByCheck($eFinancialYear, ReconciliationLib::CHECK_VAT))
			),
		];

	}

	/**
	 * La TVA collectée sur une écriture au 73 de l'exercice : une autoconsommation soumise à la TVA ne rend
	 * pas en plus la TVA déduite (R22).
	 */
	private static function getTaxed(FinancialYear $eFinancialYear): array {

		$cOperation = \journal\Operation::model()
			->select(['id', 'date'])
			->whereFinancialYear($eFinancialYear)
			->whereAccountLabel('LIKE', \account\AccountSetting::PRODUCT_SELF_CONSUMPTION_ACCOUNT_CLASS.'%')
			->whereVatRate('>', 0)
			->sort(['date' => SORT_ASC])
			->getCollection();

		if($cOperation->empty()) {
			return ['amount' => 0.0, 'date' => NULL];
		}

		$cOperationVat = \journal\Operation::model()
			->select(['type', 'amount'])
			->whereOperation('IN', $cOperation)
			->whereAccountLabel('LIKE', \account\AccountSetting::VAT_SELL_CLASS_PREFIX.'%')
			->getCollection();

		$amount = 0.0;

		foreach($cOperationVat as $eOperationVat) {
			$amount = round($amount + ($eOperationVat['type'] === \journal\Operation::CREDIT ? $eOperationVat['amount'] : -$eOperationVat['amount']), 2);
		}

		return ['amount' => $amount, 'date' => $cOperation->first()['date']];

	}

	/**
	 * La date de l'écriture (R20) : le 31 décembre que l'exercice contient, dont la déclaration annuelle
	 * reprend le montant, ou la fin de l'exercice quand la déclaration suit l'exercice. Aucune à la
	 * déclaration mensuelle ou trimestrielle, où c'est à la structure de dire sur quelle période elle le
	 * déclare (CL-21).
	 */
	public static function getReversalDate(FinancialYear $eFinancialYear): ?string {

		$eFinancialYear->expects(['startDate', 'endDate', 'vatFrequency', 'vatOptionFinancialYear']);

		if(in_array($eFinancialYear['vatFrequency'], [FinancialYear::MONTHLY, FinancialYear::QUARTERLY], TRUE)) {
			return NULL;
		}

		if($eFinancialYear['vatOptionFinancialYear'] === TRUE) {
			return $eFinancialYear['endDate'];
		}

		$december = mb_substr($eFinancialYear['endDate'], 0, 4).'-12-31';

		if($december > $eFinancialYear['endDate']) {
			$december = (mb_substr($eFinancialYear['endDate'], 0, 4) - 1).'-12-31';
		}

		return ($december >= $eFinancialYear['startDate']) ? $december : $eFinancialYear['endDate'];

	}

	/**
	 * Les trois repères de l'estimation (R19) et le montant qu'en tire la méthode courante, la part de la
	 * TVA déduite sur les charges égale à la part de la production consommée. OTF ne retient pas ce
	 * montant à la place de la structure : il le montre.
	 */
	private static function getMarkers(FinancialYear $eFinancialYear, float $consumed): array {

		$vatDeducted = 0.0;

		foreach(\journal\OperationLib::getDeductibleVatByCharge($eFinancialYear, [(string)\account\AccountSetting::CHARGE_ACCOUNT_CLASS]) as $vatByAccount) {
			$vatDeducted = round($vatDeducted + array_sum($vatByAccount), 2);
		}

		$sales = round(-\journal\OperationLib::getTotalsByAccount($eFinancialYear, [(string)\account\AccountSetting::PRODUCT_SOLD_ACCOUNT_CLASS])->sum('total'), 2);
		$production = round($sales + $consumed, 2);

		return [
			'vatDeducted' => $vatDeducted,
			'sales' => $sales,
			'consumed' => $consumed,
			'production' => $production,
			'proposal' => ($production > 0.0 and $vatDeducted > 0.0) ? round($vatDeducted * $consumed / $production, 2) : NULL,
		];

	}

	/**
	 * Les valeurs postées, une par ligne du point, NULL pour un champ vide. Seules les lignes que le point
	 * montre sont lues : l'index posté n'a pas d'autre légitimité que d'en désigner une.
	 */
	public static function getPostedValues(array $rows, array $posted): array {

		$values = [];

		foreach($rows as $index => $row) {

			$value = $posted[$index] ?? '';

			$values[$index] = ($value === '') ? NULL : (float)$value;

		}

		return $values;

	}

	/** Les valeurs enregistrées, que l'écran montre avant toute saisie. */
	public static function getSavedValues(array $rows): array {

		return array_map(fn(array $row) => $row['eSelfConsumption']->empty() ? NULL : $row['eSelfConsumption']['value'], $rows);

	}

	/**
	 * Les écritures que les valeurs donnent, ligne à ligne comme elles iront au journal, et si elles
	 * diffèrent de ce qui est enregistré. Une ligne sans compte débité sort de l'écriture et attend que sa
	 * fiche soit réparée (CL-63).
	 */
	public static function getEntry(FinancialYear $eFinancialYear, array $data, array $values): array {

		$entry = [];
		$isDiverging = FALSE;

		foreach($data['rows'] as $index => $row) {

			$saved = $row['eSelfConsumption']->empty() ? NULL : $row['eSelfConsumption']['value'];

			if($values[$index] !== $saved) {
				$isDiverging = TRUE;
			}

			if($values[$index] === NULL or $values[$index] <= 0.0 or $row['eAccountCounterpart']->empty()) {
				continue;
			}

			$eSelfConsumption = new SelfConsumption([
				'customer' => $row['eCustomer'],
				'vatRate' => $row['vatRate'],
				'value' => $values[$index],
			]);

			foreach(SelfConsumptionLib::getEntryLines($eFinancialYear, $eSelfConsumption, $data['cAccount'], $row['hasVat']) as $line) {

				$entry[] = [
					'date' => $row['periodEnd'],
					'journal' => \journal\JournalSetting::JOURNAL_CODE_OD,
					'accountLabel' => $line['eAccount']->empty() ? '' : \account\AccountLabelLib::pad($line['eAccount']['class']),
					'name' => '',
					'description' => $row['eCustomer']['name'],
					'type' => $line['type'],
					'amount' => $line['amount'],
				];

			}

		}

		return [
			'entry' => $entry,
			'isDiverging' => $isDiverging,
		];

	}

	/**
	 * Construit les valeurs postées, que save() enregistre et écrit en un geste pour tout le point. Une valeur
	 * vidée perd sa ligne et son groupe, une valeur changée est retirée puis ressaisie, et une valeur égale
	 * à ce qui est enregistré voit ses écritures repassées : c'est ce que demande « Reprendre les
	 * écritures », après qu'une fiche a changé de compte. Un groupe numéroté ne bouge plus, et une valeur
	 * qui le changerait est refusée avant toute écriture.
	 *
	 * Chaque valeur passe par build(), sous `value[<index>]` ; le client, le taux, la période et l'exercice
	 * viennent de la ligne du point, jamais du navigateur. Au livre des recettes, l'écriture se passe comme
	 * au réel, hors des recettes (R17) ; pour un GAEC qui n'a pas encore choisi, rien ne s'écrit (R26).
	 */
	public static function prepareSave(FinancialYear $eFinancialYear, array $data, array $posted): \Collection {

		$values = self::getPostedValues($data['rows'], $posted['value'] ?? []);
		$cSelfConsumptionNew = new \Collection();
		$hashesValidated = self::getHashesValidated($data);

		foreach($data['rows'] as $index => $row) {

			$eSelfConsumptionSaved = $row['eSelfConsumption'];

			if($eSelfConsumptionSaved->notEmpty() and in_array($eSelfConsumptionSaved['hash'], $hashesValidated, TRUE)) {

				if($values[$index] !== $eSelfConsumptionSaved['value']) {
					SelfConsumption::fail('validated');
				}

				continue;

			}

			if($values[$index] === NULL) {
				continue;
			}

			$eSelfConsumption = new SelfConsumption([
				'financialYear' => $eFinancialYear,
				'customer' => $row['eCustomer'],
				'vatRate' => $row['vatRate'],
				'periodEnd' => $row['periodEnd'],
			]);

			$eSelfConsumption->buildIndex(['value'], $posted, $index);

			$cSelfConsumptionNew[$index] = $eSelfConsumption;

		}

		return $cSelfConsumptionNew;

	}

	/** Écrit ce que prepareSave() a construit, une fois que rien n'y a été refusé. */
	public static function save(FinancialYear $eFinancialYear, array $data, array $posted, \Collection $cSelfConsumptionNew): void {

		$values = self::getPostedValues($data['rows'], $posted['value'] ?? []);
		$hashesValidated = self::getHashesValidated($data);

		$isWriting = ($data['isUndecided'] === FALSE);

		SelfConsumption::model()->beginTransaction();

		try {

			foreach($data['rows'] as $index => $row) {

				$eSelfConsumptionSaved = $row['eSelfConsumption'];

				if($eSelfConsumptionSaved->notEmpty()) {

					if(in_array($eSelfConsumptionSaved['hash'], $hashesValidated, TRUE)) {
						continue;
					}

					SelfConsumptionLib::delete($eSelfConsumptionSaved);

				}

				if($cSelfConsumptionNew->offsetExists($index)) {

					$eSelfConsumption = $cSelfConsumptionNew[$index];

					SelfConsumptionLib::create($eSelfConsumption);

					if($isWriting and $eSelfConsumption->exists()) {
						SelfConsumptionLib::write($eSelfConsumption);
					}

				}

			}

		} catch(\Throwable $exception) {
			SelfConsumption::model()->rollBack();
			throw $exception;
		}

		// Les refus des Lib n'ont rien écrit de leur ligne : une annulation emporterait la transaction de l'appelant.
		SelfConsumption::model()->commit();

	}

	/** Les groupes déjà numérotés parmi ceux des valeurs : ils tiennent leur place au FEC et ne se repassent plus. */
	private static function getHashesValidated(array $data): array {

		$hashes = [];

		foreach($data['rows'] as $row) {
			if($row['isWritten']) {
				$hashes[] = $row['eSelfConsumption']['hash'];
			}
		}

		if($hashes === []) {
			return [];
		}

		return array_values(array_filter($hashes, fn(string $hash) => \journal\OperationLib::isValidated([$hash])));

	}

	/**
	 * Les lignes d'écriture de la TVA à rendre pour un montant, telles qu'elles iront au journal, ou vides
	 * quand le montant ne donne rien à écrire.
	 */
	public static function getReversalEntry(FinancialYear $eFinancialYear, array $data, ?float $amount, \account\Account $eAccountDebit): array {

		if($amount === NULL or $amount <= 0.0 or $data['isCashReceipts'] or $data['reversal']['hasVatAccount'] === FALSE) {
			return [];
		}

		$cSelfConsumption = new \Collection();

		foreach($data['rows'] as $row) {
			if($row['eSelfConsumption']->notEmpty()) {
				$cSelfConsumption[] = new SelfConsumption([
					'customer' => $row['eCustomer'],
					'value' => $row['eSelfConsumption']['value'],
				]);
			}
		}

		$shares = SelfConsumptionReversalLib::getShares($eFinancialYear, $cSelfConsumption, $amount, $data['cAccount']);

		if($eFinancialYear->isIndividual() and $eAccountDebit->notEmpty()) {
			$shares[0]['eAccount'] = $eAccountDebit;
		}

		$shares = array_values(array_filter($shares, fn(array $share) => ($share['eAccount']->notEmpty() and $share['amount'] > 0.0)));

		if($shares === []) {
			return [];
		}

		$eAccountVat = $data['cAccount'][\account\AccountSetting::VAT_DEDUCTED_TO_REVERSE_CLASS];
		$date = $data['reversal']['date'] ?? $eFinancialYear['endDate'];

		$lines = array_merge($shares, [
			SelfConsumptionLib::line($eAccountVat, \journal\Operation::CREDIT, round(array_sum(array_column($shares, 'amount')), 2)),
		]);

		return array_map(fn(array $line) => [
			'date' => $date,
			'journal' => \journal\JournalSetting::JOURNAL_CODE_OD,
			'accountLabel' => \account\AccountLabelLib::pad($line['eAccount']['class']),
			'name' => '',
			'description' => $eAccountVat['description'],
			'type' => $line['type'],
			'amount' => $line['amount'],
		], $lines);

	}

	/**
	 * Construit la TVA à rendre, que saveReversal() enregistre : un montant et sa date, puis son écriture au
	 * réel, ou « J'ai déjà rendu cette TVA », qui ne porte ni l'un ni l'autre. Le compte qui remplace le 108
	 * ne se lit qu'en entreprise individuelle : en société, chaque part va au compte courant de la fiche.
	 */
	public static function prepareReversal(FinancialYear $eFinancialYear, array $data, array $posted): SelfConsumptionReversal {

		$eSelfConsumptionReversal = $data['reversal']['eSelfConsumptionReversal'];

		if($data['reversal']['isDue'] === FALSE) {
			SelfConsumptionReversal::fail('notDue');
			return $eSelfConsumptionReversal;
		}

		if($eSelfConsumptionReversal->empty()) {
			$eSelfConsumptionReversal = new SelfConsumptionReversal(['financialYear' => $eFinancialYear]);
		}

		$status = match($posted['status'] ?? SelfConsumptionReversal::ENTERED) {
			SelfConsumptionReversal::ENTERED => SelfConsumptionReversal::ENTERED,
			SelfConsumptionReversal::ALREADY_RETURNED => SelfConsumptionReversal::ALREADY_RETURNED,
		};
		$isEntered = ($status === SelfConsumptionReversal::ENTERED);

		// Le formulaire ne pose la date que dans « Plus d'options » : sans elle, c'est la date proposée qui vaut.
		$date = $posted['date'] ?? '';

		$eSelfConsumptionReversal->build(['status', 'amount', 'date'], [
			'status' => $status,
			'amount' => $isEntered ? ($posted['amount'] ?? '') : '',
			'date' => $isEntered ? (($date === '') ? ($data['reversal']['date'] ?? '') : $date) : '',
		]);

		$eAccountDebit = new \account\Account();

		// Le compte qui remplace le 108 n'a de sens qu'en entreprise individuelle : en société, chaque part va au
		// compte courant de sa fiche, et un compte posté est ignoré.
		if($isEntered and $eFinancialYear->isIndividual() and $data['isCashReceipts'] === FALSE) {

			$account = $posted['account'] ?? NULL;

			if($account !== NULL) {
				$eAccountDebit = SelfConsumptionReversalLib::getAccountDebit($data['cAccount'], $account);
				SelfConsumptionReversalLib::checkAccountDebit($eAccountDebit);
			}

		}

		$eSelfConsumptionReversal['financialYear'] = $eFinancialYear;
		$eSelfConsumptionReversal['eAccountDebit'] = $eAccountDebit;

		return $eSelfConsumptionReversal;

	}

	/**
	 * Écrit ce que prepareReversal() a construit, une fois que rien n'y a été refusé. Une création refusée
	 * n'a pas de ligne, et une ligne d'un exercice clos refuse elle-même son groupe (SelfConsumptionReversalLib::write()).
	 */
	public static function saveReversal(SelfConsumptionReversal $eSelfConsumptionReversal): void {

		if($eSelfConsumptionReversal->exists()) {
			SelfConsumptionReversalLib::update($eSelfConsumptionReversal, ['status', 'amount', 'date']);
		} else {
			SelfConsumptionReversalLib::create($eSelfConsumptionReversal);
		}

		if($eSelfConsumptionReversal->exists() and $eSelfConsumptionReversal['financialYear']->isCashReceipts() === FALSE) {
			SelfConsumptionReversalLib::write($eSelfConsumptionReversal, $eSelfConsumptionReversal['eAccountDebit']);
		}

	}

	/**
	 * Reconnaît les écritures au 73 passées à la main comme la valeur de l'exercice, ou retire cette
	 * reconnaissance (R32).
	 */
	public static function recognizeManual(FinancialYear $eFinancialYear, array $manual, bool $isRecognized): void {

		if($isRecognized) {
			CheckLib::verify($eFinancialYear, self::CHECK_MANUAL, $manual['signature']);
		} else {
			CheckLib::unverify($eFinancialYear, self::CHECK_MANUAL);
		}

	}

}
?>
