<?php
namespace asset;

/**
 * L'affectation d'une part de subvention à un bien.
 *
 * Une subvention d'investissement se rapporte au résultat au rythme de l'amortissement du bien
 * qu'elle finance, et non selon une durée qui lui serait propre :
 *
 *     quote-part de l'exercice = amortissements enregistrés du bien, celui de l'exercice compris × (montant affecté / base amortissable du bien)
 *                                − ce que l'affectation a déjà rendu
 *
 * Le rapport `montant affecté / base amortissable` est le taux de subventionnement. Une subvention qui
 * finance plusieurs biens porte autant d'affectations, chacune suivant le rythme de son bien.
 *
 * Une subvention peut n'en avoir aucune : DJA, aide à l'installation, étude. Elle garde alors la
 * durée saisie sur sa fiche, comme aujourd'hui.
 */
class AllocationLib extends \asset\AllocationCrud {

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['grant', 'asset', 'amount'];
	}

	/**
	 * Une affectation naît avec sa part du passé de la subvention.
	 *
	 * Sans cela, une subvention déjà reprise sur sa propre durée verrait sa part affectée repartir à
	 * zéro, et la somme des soldes dépasserait ce qui lui reste. Ce qui est réparti est le passé qu'aucune autre
	 * affectation n'a rendu, au prorata de ce qui reste à affecter : il s'est constitué sur la part libre et
	 * n'appartient en propre à aucun bien.
	 */
	public static function create(Allocation $e): void {

		$e['amountRecovered'] = self::getRecoveredOnCreate($e);

		parent::create($e);

	}

	/** La part du passé de la subvention que l'affectation reçoit en naissant (`create()`). */
	private static function getRecoveredOnCreate(Allocation $e): float {

		$eGrant = AssetLib::getById($e['grant']['id']);
		$unallocated = self::getRemainingAmount($eGrant);
		$recovered = $eGrant->sumAmortizations() - array_sum(self::getRecovered(self::getByGrant($eGrant)));

		return ($unallocated > 0)
			? round((float)$e['amount'] * min(1.0, max(0.0, $recovered) / $unallocated), 2)
			: 0.0;

	}

	/**
	 * Fait avancer chaque affectation d'une subvention de la quote-part que l'exercice lui a fait
	 * reprendre, sans jamais dépasser son solde. Celle qui est en avance rend ce dont elle a compensé les
	 * autres (`computeQuoteParts()`).
	 */
	public static function advance(Asset $eGrant, \financialYear\FinancialYear $eFinancialYear): void {

		$cAllocation = self::getByGrant($eGrant);

		$quoteParts = self::getQuoteParts($eGrant, $cAllocation, $eFinancialYear['endDate']);

		foreach($cAllocation as $eAllocation) {

			$quotePart = $quoteParts[$eAllocation['id']] ?? 0.0;

			if($quotePart === 0.0) {
				continue;
			}

			$eAllocation['amountRecovered'] = round((float)$eAllocation['amountRecovered'] + $quotePart, 2);

			self::update($eAllocation, ['amountRecovered']);

		}

	}

	/**
	 * Ce que la clôture qui s'arrête à `$date` fait rendre à chaque affectation (`advance()`), sans rien écrire.
	 *
	 * @return array Les quotes-parts, par id d'affectation
	 */
	public static function getQuoteParts(Asset $eGrant, \Collection $cAllocation, string $date): array {

		return self::computeQuoteParts($cAllocation, self::getDue(self::getAssets($eGrant, $cAllocation), $date), self::getRecovered($cAllocation));

	}

	/**
	 * Le bien de chaque affectation, son plan, le taux que la subvention en finance et le crédit des reprises passées que
	 * les comptes n'ont pas dotées (`getCredits()`). Un bien disparu n'a pas d'entrée, ni une affectation soldée, dont la
	 * reprise est rapportée pour de bon (CGI, art. 42 septies, 1) et n'est l'avance d'aucun autre bien.
	 *
	 * @return array Les biens, par id d'affectation
	 */
	public static function getAssets(Asset $eGrant, \Collection $cAllocation): array {

		$assets = [];

		foreach($cAllocation as $eAllocation) {

			$eAsset = AssetLib::getById($eAllocation['asset']['id']);

			if($eAsset->empty() or $eAllocation->isSettled()) {
				continue;
			}

			$assets[$eAllocation['id']] = [
				'eAsset' => $eAsset,
				'table' => AmortizationLib::computeTable($eAsset),
				'rate' => self::getRate($eAllocation),
			];

		}

		foreach(self::getCredits($eGrant, $assets, self::getRecovered($cAllocation)) as $id => $credit) {
			$assets[$id]['credit'] = $credit;
		}

		return $assets;

	}

	/**
	 * Ce que la subvention a repris au-delà des amortissements enregistrés de ses biens, dans la limite des annuités
	 * passées qui ne le sont pas, réparti selon ces annuités. Elles ne sont pas reprises de neuf, mais la reprise qui les a
	 * suivies a eu lieu : sans ce crédit, elle serait opposée à la dotation des exercices suivants, dont la subvention ne
	 * suivrait plus le rythme (CGI, art. 42 septies, 1).
	 *
	 * Une reprise qui dépasse ces annuités est retenue sur les exercices suivants : aucun texte ne dit comment la
	 * résorber, le choix prudent est de ne pas reprendre avant que le bien l'ait rejointe.
	 *
	 * L'excédent se lit sur toutes les affectations, parce que l'avance de l'une retient la quote-part d'une autre
	 * (`computeQuoteParts()`) : lu sur la seule affectation retenue, il baisserait de ce qu'elle n'a pas rendu. Il se lit à
	 * la dernière clôture, où les deux cumuls ont été arrêtés ensemble (`getLastClosingDate()`).
	 *
	 * @return array Les crédits, par id d'affectation
	 */
	private static function getCredits(Asset $eGrant, array $assets, array $recovered): array {

		$missing = array_map(
			fn(array $asset) => AmortizationLib::getMissingAmortization($asset['eAsset'], $asset['table']) * $asset['rate'],
			$assets
		);
		$totalMissing = array_sum($missing);

		if($totalMissing <= 0) {
			return array_map(fn() => 0.0, $assets);
		}

		$date = self::getLastClosingDate($eGrant);
		$excess = 0.0;

		foreach($assets as $id => ['eAsset' => $eAsset, 'table' => $table, 'rate' => $rate]) {
			$excess += $recovered[$id] - AmortizationLib::getCumulatedAmortization($eAsset, $table, $date) * $rate;
		}

		$credit = min($totalMissing, max(0.0, $excess));

		return array_map(fn(float $value) => round($credit * $value / $totalMissing, 2), $missing);

	}

	/**
	 * La dernière date où la reprise de la subvention a rejoint les amortissements de ses biens : une clôture, ou la
	 * veille de l'entrée dans l'outil. Vide quand elle n'a jamais été reprise.
	 *
	 * La clôture qui n'a rien à reprendre n'écrit pas de ligne d'amortissement : c'en est une quand l'exercice est clos
	 * sans en porter aucune, cession comprise.
	 *
	 * La reprise d'une cession ne compte pas. Elle solde la part du bien sorti sans faire avancer celle des biens
	 * conservés (`getClosingRecoveries()`).
	 */
	private static function getLastClosingDate(Asset $eGrant): string {

		$dates = array_count_values($eGrant['cAmortization']->find(fn($e) => $e['type'] === Amortization::ECONOMIC)->getColumn('date'));

		$cFinancialYear = \financialYear\FinancialYearLib::getAll()->find(fn($e) =>
			$e->isClosed() and
			$e->isCashReceipts() === FALSE and
			$e['endDate'] >= $eGrant['startDate'] and
			array_filter($dates, fn(string $date) => $date >= $e['startDate'] and $date <= $e['endDate'], ARRAY_FILTER_USE_KEY) === []
		);

		return max([
			$eGrant['resumeDate'] !== NULL ? date('Y-m-d', strtotime($eGrant['resumeDate'].' -1 day')) : '',
			...$cFinancialYear->getColumn('endDate'),
			...array_keys(self::getClosingRecoveries($eGrant)),
		]);

	}

	/**
	 * Ce que la subvention a repris hors des cessions de ses biens, par date : les reprises des clôtures, et celles qu'un
	 * import a posées. La reprise d'une cession a la forme de celle d'une clôture, et la même date quand le bien sort le
	 * dernier jour de l'exercice : seul le journal de ses écritures la distingue (`writeRecoveryOnDisposal()`).
	 *
	 * @return array Les montants, par date
	 */
	public static function getClosingRecoveries(Asset $eGrant): array {

		$eGrant->expects(['cAmortization']);

		$disposals = [];
		$eJournalCode = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD);

		if($eJournalCode->notEmpty()) {

			$cOperation = \journal\OperationAsset::model()
				->select(['date' => new \Sql('m2.date'), 'amount' => new \Sql('m2.amount', 'float')])
				->join(\journal\Operation::model(), 'm1.operation = m2.id')
				->where('m1.asset', $eGrant)
				->where('m1.mode', \journal\OperationAsset::AMORTIZATION)
				->where('m2.accountLabel', 'LIKE', \account\AccountSetting::INVESTMENT_GRANT_AMORTIZATION_CLASS.'%')
				->where('m2.type', \journal\Operation::DEBIT)
				->where('m2.journalCode', $eJournalCode)
				->getCollection();

			foreach($cOperation as $eOperation) {
				$disposals[$eOperation['date']] ??= ['number' => 0, 'amount' => 0.0];
				$disposals[$eOperation['date']]['number']++;
				$disposals[$eOperation['date']]['amount'] += $eOperation['amount'];
			}

		}

		$recoveries = [];

		foreach($eGrant['cAmortization']->find(fn($e) => $e['type'] === Amortization::ECONOMIC) as $eAmortization) {
			$recoveries[$eAmortization['date']] ??= ['number' => 0, 'amount' => 0.0];
			$recoveries[$eAmortization['date']]['number']++;
			$recoveries[$eAmortization['date']]['amount'] += (float)$eAmortization['amount'];
		}

		$closings = [];

		foreach($recoveries as $date => ['number' => $number, 'amount' => $amount]) {
			if($number > ($disposals[$date]['number'] ?? 0)) {
				$closings[$date] = round($amount - ($disposals[$date]['amount'] ?? 0.0), 2);
			}
		}

		return $closings;

	}

	/** Une reprise de clôture est déjà écrite sur l'exercice, par sa clôture ou par une cession d'un exercice suivant. */
	public static function hasClosingRecoveryIn(Asset $eGrant, \financialYear\FinancialYear $eFinancialYear): bool {

		return array_filter(
			array_keys(self::getClosingRecoveries($eGrant)),
			fn(string $date) => $date >= $eFinancialYear['startDate'] and $date <= $eFinancialYear['endDate']
		) !== [];

	}

	/**
	 * Ce que chaque affectation devrait avoir rendu à une date : la part des amortissements du bien que la
	 * subvention finance, depuis leur début. `$assets` vient de `getAssets()`.
	 *
	 * Seul l'amortissement économique compte, cumul d'avant l'entrée dans l'outil compris, ni le dérogatoire ni
	 * les dépréciations (PCG art. 312-1). Une annuité passée que les comptes n'ont pas enregistrée ne compte pas
	 * (`AmortizationLib::getCumulatedAmortization()`).
	 *
	 * @return array Les montants, par id d'affectation
	 */
	public static function getDue(array $assets, string $date): array {

		return array_map(
			fn(array $asset) => AmortizationLib::getCumulatedAmortization($asset['eAsset'], $asset['table'], $date) * $asset['rate'] + $asset['credit'],
			$assets
		);

	}

	/** Ce que chaque affectation a déjà rendu, par id d'affectation. */
	public static function getRecovered(\Collection $cAllocation): array {

		$recovered = [];

		foreach($cAllocation as $eAllocation) {
			$recovered[$eAllocation['id']] = (float)$eAllocation['amountRecovered'];
		}

		return $recovered;

	}

	/**
	 * Ce que chaque affectation rend quand ses biens ont amorti `$due` et qu'elle a déjà rendu `$recovered`.
	 *
	 * L'écart se mesure sur le cumul et non sur la dotation du seul exercice : une subvention arrivée après le
	 * début de l'amortissement reprend d'un coup, à la première clôture, la part des dotations déjà pratiquées.
	 * C'est un choix du produit (décidé le 2026-11-24). Le PCG fixe la durée et le rythme de la reprise (art. 312-1)
	 * et le solde du 131 par le 139 (art. 1211-13), aucun texte ne dit quand cette part est reprise. L'article 42
	 * septies du CGI compte exercice par exercice, d'où la mention de l'aperçu de clôture (`AmortizationLib::computeGrantTable()`).
	 *
	 * Le passé repris avant les affectations a été réparti au prorata de leurs montants (`create()`) : une affectation
	 * en avance sur son bien compense celles qui sont en retard, sans quoi le retard des secondes serait rendu sans que
	 * l'avance de la première soit décomptée. Ce qu'elle compense passe d'elle à elles : gardé sur elle, il sortirait avec
	 * son bien, et les autres ne le retrouveraient pas.
	 *
	 * @return array Les quotes-parts, par id d'affectation, négatives pour celles qui compensent. Leur somme est la reprise.
	 */
	public static function computeQuoteParts(\Collection $cAllocation, array $due, array $recovered): array {

		[$late, $early] = self::getGaps($cAllocation, $due, $recovered);

		return $late + array_map(fn(float $value) => -$value, self::share($early, array_sum($late)));

	}

	/**
	 * Porte en base la compensation de la dernière clôture, sans rien reprendre : l'affectation d'un bien qui sort
	 * emporterait sinon l'avance qui couvre le retard des autres.
	 *
	 * `$advance` est la clôture qu'une cession simulée écrirait avant elle, sur un exercice que rien n'a encore clos
	 * (`AssetLib::amortizeBeforeDisposal()`) : la compensation se lit après elle, comme à la cession enregistrée.
	 *
	 * @return array Ce que chaque affectation a rendu une fois la compensation portée, par id d'affectation
	 */
	private static function compensate(Asset $eGrant, bool $simulate, ?array $advance = NULL): array {

		$cAllocation = self::getByGrant($eGrant);

		foreach($cAllocation as $eAllocation) {
			$eAllocation['amountRecovered'] = round((float)$eAllocation['amountRecovered'] + ($advance['quoteParts'][$eAllocation['id']] ?? 0.0), 2);
		}

		[$late, $early] = self::getGaps(
			$cAllocation,
			self::getDue(self::getAssets($eGrant, $cAllocation), $advance['date'] ?? self::getLastClosingDate($eGrant)),
			self::getRecovered($cAllocation)
		);

		$changes = self::share($late, array_sum($early)) + array_map(fn(float $value) => -$value, self::share($early, array_sum($late)));

		foreach($cAllocation as $eAllocation) {

			$change = $changes[$eAllocation['id']] ?? 0.0;

			if($change === 0.0) {
				continue;
			}

			$eAllocation['amountRecovered'] = round((float)$eAllocation['amountRecovered'] + $change, 2);

			if($simulate === FALSE) {
				self::update($eAllocation, ['amountRecovered']);
			}

		}

		return self::getRecovered($cAllocation);

	}

	/**
	 * Les affectations en retard sur `$due` et celles en avance, de combien, par id d'affectation.
	 *
	 * @return array [retards, avances]
	 */
	private static function getGaps(\Collection $cAllocation, array $due, array $recovered): array {

		$late = [];
		$early = [];

		foreach($cAllocation as $eAllocation) {

			$id = $eAllocation['id'];

			if(isset($due[$id]) === FALSE) {
				continue;
			}

			$gap = round($due[$id] - $recovered[$id], 2);

			if($gap > 0) {
				// Une valeur résiduelle relevée après coup réduit la base du bien sous ce qu'il a amorti
				$late[$id] = round(min($gap, max(0.0, (float)$eAllocation['amount'] - $recovered[$id])), 2);
			} else {
				$early[$id] = -$gap;
			}

		}

		return [$late, $early];

	}

	/** Réduit des montants à un total, au prorata et au centime près. Sous ce total, ils ne changent pas. */
	private static function share(array $amounts, float $total): array {

		$sum = array_sum($amounts);

		if($sum <= $total) {
			return $amounts;
		}

		$shared = [];
		$sumLeft = $sum;
		$totalLeft = round($total, 2);

		foreach($amounts as $id => $amount) {

			// Le dernier prend ce qui reste, sans quoi la somme s'écarterait du total d'un centime
			$shared[$id] = ($sumLeft > 0) ? round($totalLeft * $amount / $sumLeft, 2) : 0.0;

			$sumLeft = round($sumLeft - $amount, 2);
			$totalLeft = round($totalLeft - $shared[$id], 2);

		}

		return $shared;

	}

	/** Ce qu'il reste à virer au résultat sur une affectation. */
	public static function getBalance(Allocation $eAllocation): float {

		$eAllocation->expects(['amount', 'amountRecovered']);

		return round((float)$eAllocation['amount'] - (float)$eAllocation['amountRecovered'], 2);

	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['amount'];
	}

	/** Les biens financés par une subvention. */
	public static function getByGrant(Asset $eGrant): \Collection {

		if($eGrant->exists() === FALSE) {
			return new \Collection();
		}

		return Allocation::model()
			->select(Allocation::getSelection())
			->whereGrant($eGrant)
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	/** Les subventions qui financent un bien. */
	public static function getByAsset(Asset $eAsset): \Collection {

		if($eAsset->exists() === FALSE) {
			return new \Collection();
		}

		return Allocation::model()
			->select(Allocation::getSelection())
			->whereAsset($eAsset)
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	/**
	 * Ce qu'une subvention a déjà affecté, l'affectation passée en second argument exclue — c'est
	 * elle qu'on est en train de modifier, la compter contre elle-même refuserait toute hausse.
	 */
	public static function getAllocatedAmount(Asset $eGrant, Allocation $eAllocationExcluded = new Allocation()): float {

		if($eGrant->exists() === FALSE) {
			return 0.0;
		}

		return round((float)Allocation::model()
			->whereGrant($eGrant)
			->whereId('!=', fn() => $eAllocationExcluded['id'], if: $eAllocationExcluded->exists())
			->getValue(new \Sql('SUM(amount)')), 2);

	}

	/** Ce qu'il reste à affecter sur une subvention. */
	public static function getRemainingAmount(Asset $eGrant): float {

		return round((float)$eGrant['value'] - self::getAllocatedAmount($eGrant), 2);

	}

	/**
	 * Ce qu'il reste à virer au résultat sur la part qu'aucun bien ne porte.
	 */
	public static function getUnallocatedBalance(Asset $eGrant, \Collection $cAllocation): float {

		$unallocated = self::getRemainingAmount($eGrant);
		$recovered = $eGrant->sumAmortizations() - array_sum(self::getRecovered($cAllocation));

		return round(max(0.0, $unallocated - max(0.0, $recovered)), 2);

	}

	/**
	 * Les biens qu'une subvention peut encore financer : amortissables, pas eux-mêmes subventions,
	 * et pas déjà affectés par cette subvention-là.
	 *
	 * Anti-join plutôt qu'une liste d'identifiants en NOT IN : la condition qui porte sur la table de
	 * droite tient dans le ON, faute de quoi le WHERE éliminerait justement les lignes sans
	 * correspondance, celles qu'on cherche.
	 */
	public static function getAllocatableAssets(Asset $eGrant, ?string $query = NULL): \Collection {

		return Asset::model()
			->select(Asset::getSelection())
			->where(
				fn() => 'm1.description LIKE '.Asset::model()->format('%'.$query.'%'),
				if: ($query !== NULL and trim($query) !== '')
			)
			->join(
				Allocation::model(),
				'm1.id = m2.asset AND m2.grant = '.Allocation::model()->format($eGrant['id']),
				'LEFT'
			)
			->where('m2.id IS NULL')
			->where('m1.isGrant = '.Asset::model()->format(FALSE))
			->where('m1.economicMode != '.Asset::model()->format(Asset::WITHOUT))
			->where('m1.economicDuration IS NOT NULL')
			->sort(['m1.description' => SORT_ASC])
			->getCollection();

	}

	/**
	 * Les subventions qui pourraient financer ce bien : il leur reste quelque chose à affecter, et
	 * elles ne le financent pas déjà.
	 */
	public static function getAllocatableGrants(Asset $eAsset): \Collection {

		if($eAsset->exists() === FALSE) {
			return new \Collection();
		}

		$cGrant = Asset::model()
			->select(AssetElement::getSelection())
			->join(
				Allocation::model(),
				'm1.id = m2.grant AND m2.asset = '.Allocation::model()->format($eAsset['id']),
				'LEFT'
			)
			->where('m2.id IS NULL')
			->where('m1.isGrant = '.Asset::model()->format(TRUE))
			->where('m1.economicMode != '.Asset::model()->format(Asset::WITHOUT))
			->sort(['m1.description' => SORT_ASC])
			->getCollection();

		return $cGrant->find(fn($eGrant) => self::getRemainingAmount($eGrant) > 0);

	}

	/** Les affectations d'une fiche, qu'elle soit la subvention ou le bien financé. */
	public static function deleteByAsset(Asset $eAsset): void {

		if($eAsset->exists() === FALSE) {
			return;
		}

		$cAllocation = Allocation::model()
			->select(['id'])
			->or(
				fn() => Allocation::model()->whereGrant($eAsset),
				fn() => Allocation::model()->whereAsset($eAsset),
			)
			->getCollection();

		foreach($cAllocation as $eAllocation) {
			self::delete($eAllocation);
		}

	}

	/**
	 * Une cession partielle scinde le bien en deux fiches : les affectations suivent la part conservée, seule à porter
	 * encore un plan, diminuées de la part cédée. Celle-ci garde la sienne, soldée, comme un bien cédé en entier
	 * (`writeRecoveryOnDisposal()`).
	 *
	 * $isRecovered dit que la cession a repris la part cédée. Elle ne l'a pas fait sans bilan : l'affectation suit alors
	 * la part conservée telle quelle.
	 */
	public static function moveToKeptAsset(Asset $eAssetDisposed, Asset $eAssetKept, float $disposedRatio, bool $isRecovered): void {

		foreach(self::getByAsset($eAssetDisposed) as $eAllocation) {

			$eAllocation['asset'] = $eAssetKept;

			if($isRecovered === FALSE) {

				Allocation::model()->select(['asset'])->update($eAllocation);

				continue;

			}

			$amount = (float)$eAllocation['amount'];

			$eAllocation['amount'] = round($amount * (1 - $disposedRatio), 2);
			$eAllocation['amountRecovered'] = round((float)$eAllocation['amountRecovered'] * (1 - $disposedRatio), 2);

			Allocation::model()->select(['asset', 'amount', 'amountRecovered'])->update($eAllocation);

			$amountDisposed = round($amount - $eAllocation['amount'], 2);

			if($amountDisposed === 0.0) {
				continue;
			}

			// Par le parent : create() lui donnerait une part du passé de la subvention, alors qu'elle est soldée. Et après
			// la mise à jour : jusque-là, l'affectation d'origine lie encore la subvention à cette fiche.
			parent::create(new Allocation([
				'grant' => $eAllocation['grant'],
				'asset' => $eAssetDisposed,
				'amount' => $amountDisposed,
				'amountRecovered' => $amountDisposed,
				'createdBy' => $eAllocation['createdBy'],
			]));

		}

	}

	/**
	 * L'affectation choisie dans le panneau de cession, non encore enregistrée : elle sert à l'aperçu
	 * des écritures. Vide si rien n'a été choisi. Elle porte la part du passé de la subvention que son
	 * enregistrement lui donnera (`create()`), que l'aperçu lit comme ce qu'elle a déjà rendu.
	 */
	public static function getPendingFromInput(Asset $eAsset, array $input): \Collection {

		$eGrant = AssetLib::getById($input['grant'] ?? NULL);
		$amount = ($input['grantAmount'] ?? '') === '' ? NULL : round((float)$input['grantAmount'], 2);

		if($eGrant->empty() or $eGrant['isGrant'] === FALSE or $amount === NULL or $amount <= 0) {
			return new \Collection();
		}

		$eAllocation = new Allocation([
			'grant' => $eGrant,
			'asset' => $eAsset,
			'amount' => $amount,
		]);

		$eAllocation['amountRecovered'] = self::getRecoveredOnCreate($eAllocation);

		return new \Collection([$eAllocation]);

	}

	/**
	 * Le rattachement saisi au moment de céder. Il passe par le build comme n'importe quelle
	 * affectation : les deux plafonds s'y appliquent, et un montant impossible arrête la cession
	 * avant qu'elle n'écrive quoi que ce soit.
	 */
	public static function createFromInput(Asset $eAsset, array $input): void {

		if(($input['grant'] ?? '') === '' or ($input['grantAmount'] ?? '') === '') {
			return;
		}

		$fw = new \FailWatch();

		$eAllocation = new Allocation();

		$eAllocation->build(self::getPropertiesCreate(), [
			'grant' => $input['grant'],
			'asset' => $eAsset['id'],
			'amount' => $input['grantAmount'],
		]);

		// Rien n'est enregistré tant que le build n'a pas passé : sans cette relecture, un montant
		// refusé laisserait sa propriété absente et l'affectation partirait quand même à l'insert.
		$fw->validate();

		self::create($eAllocation);

	}

	/**
	 * La sortie d'un bien subventionné : le solde des subventions qui le financent est rapporté au
	 * résultat sur l'exercice de cession, d'un coup (CGI art. 42 septies). Le PCG ne règle que le rythme
	 * de reprise tant que le bien reste à l'actif (PCG art. 312-1).
	 *
	 * Le solde comprend le retard qu'aucune clôture n'a encore repris (`computeQuoteParts()`). $disposedRatio est la
	 * fraction du bien qui sort, 1.0 pour une cession totale. Une cession partielle reprend cette fraction du solde,
	 * retard compris, et la part conservée garde son taux : aucun texte ne règle la répartition, c'est un choix du
	 * produit. Le solde étant tenu sur l'affectation, l'aperçu et la cession donnent le même montant.
	 *
	 * `$advance` porte, par id de subvention, la clôture que la cession simulée écrirait d'abord sur un exercice
	 * antérieur que rien n'a encore clos (`AssetLib::amortizeBeforeDisposal()`) : sa date, son montant et ses
	 * quotes-parts. Enregistrée, la cession l'a déjà écrite, et le tableau reste vide.
	 */
	public static function writeRecoveryOnDisposal(
		Asset $eAsset,
		\financialYear\FinancialYear $eFinancialYear,
		string $endDate,
		float $disposedRatio,
		bool $simulate,
		\Collection $cAllocationPending = new \Collection(),
		array $advance = []
	): \Collection {

		$cOperation = new \Collection();

		// L'aperçu de cession doit pouvoir montrer une affectation qui n'est pas encore enregistrée :
		// celle que l'utilisateur vient de choisir dans le panneau.
		$cAllocation = self::getByAsset($eAsset);
		$cAllocation->mergeCollection($cAllocationPending);

		if($cAllocation->empty()) {
			return $cOperation;
		}

		$eJournalCode = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD);

		$eAccountGrant = \account\AccountLib::askByClass(\account\AccountSetting::INVESTMENT_GRANT_AMORTIZATION_CLASS);
		$eAccountResult = \account\AccountLib::askByClass(\account\AccountSetting::INVESTMENT_GRANT_TO_RESULT_CLASS);

		// Ce que chaque subvention se voit déjà reprendre dans cette cession : en simulation rien n'est
		// écrit, et deux affectations d'une même subvention se plafonneraient l'une l'autre à tort.
		$recovered = [];

		foreach($cAllocation as $eAllocation) {

			$eGrant = AssetLib::getById($eAllocation['grant']['id']);

			// Limite connue de l'aperçu : l'affectation en attente garde la part du passé que son enregistrement lui donnera, sans
			// entrer dans la compensation des autres affectations de la subvention ni dans la clôture simulée d'un exercice
			// antérieur. Sur une subvention déjà répartie, l'aperçu peut donc différer de ce que la cession enregistrée écrit.
			if($eAllocation->exists()) {
				$eAllocation['amountRecovered'] = self::compensate($eGrant, $simulate, $advance[$eGrant['id']] ?? NULL)[$eAllocation['id']];
			}

			// Une subvention reprise d'un cabinet a pu l'être plus vite que ses biens : sans ce plafond le compte 139
			// dépasserait le 131
			$remaining = round(
				(float)$eGrant['value'] - $eGrant->sumAmortizations() - ($advance[$eGrant['id']]['amount'] ?? 0.0) - ($recovered[$eGrant['id']] ?? 0.0),
				2
			);

			$amount = round(min(self::getBalance($eAllocation) * $disposedRatio, max(0.0, $remaining)), 2);

			if($amount > 0) {

				$recovered[$eGrant['id']] = round(($recovered[$eGrant['id']] ?? 0.0) + $amount, 2);
				$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_ASSETS);

				$description = new AssetUi()->getTranslation('grant-recovery').' '.$eGrant['description'];

				$common = [
					'document' => $description,
					'date' => $endDate,
					'paymentDate' => NULL,
					'description' => $description,
					'amount' => $amount,
					'financialYear' => $eFinancialYear['id'],
					'hash' => $hash,
					'journalCode' => $eJournalCode['id'],
				];

				foreach([
					[$eAccountGrant, \journal\Operation::DEBIT],
					[$eAccountResult, \journal\Operation::CREDIT],
				] as [$eAccount, $type]) {

					$values = $common + [
						'accountNumber' => $eAccount['class'],
						'accountLabel' => \account\AccountLabelLib::pad($eAccount['class']),
						'type' => $type,
					];

					if($simulate) {
						$cOperation->append(new \journal\Operation($values));
					} else {
						$cOperation->append(\journal\OperationLib::createFromValues($values, eAsset: $eGrant, assetMode: \journal\OperationAsset::AMORTIZATION));
					}

				}

			}

			if($simulate or $eAllocation->exists() === FALSE) {
				continue;
			}

			if($amount > 0) {

				// Le cumul de la subvention doit suivre, sans quoi son plan continuerait de reprendre une
				// part qui vient d'être soldée.
				$eAmortization = new Amortization([
					'asset' => $eGrant,
					'amount' => $amount,
					'type' => Amortization::ECONOMIC,
					'date' => $endDate,
					'financialYear' => $eFinancialYear,
				]);

				Amortization::model()->insert($eAmortization);

			}

			// L'affectation d'un bien sorti reste, soldée même quand il n'y avait plus rien à reprendre : effacée, elle
			// rendrait à d'autres biens une part de la subvention déjà rapportée. Une cession partielle solde la sienne
			// quand le bien se scinde (`moveToKeptAsset()`).
			if($disposedRatio >= 1.0) {

				$eAllocation['amountRecovered'] = $eAllocation['amount'];

				self::update($eAllocation, ['amountRecovered']);

			}

		}

		return $cOperation;

	}

	/**
	 * Le taux de subventionnement d'une affectation : la fraction du bien que la subvention finance.
	 * C'est lui qui transforme la dotation du bien en quote-part à virer au résultat.
	 */
	public static function getRate(Allocation $eAllocation): float {

		$eAllocation->expects(['amount', 'asset']);

		$base = AssetLib::getAmortizableBase($eAllocation['asset'], 'economic');

		if($base <= 0) {
			return 0.0;
		}

		return (float)$eAllocation['amount'] / $base;

	}

}
?>
