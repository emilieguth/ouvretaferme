<?php
namespace journal;

class PatternLib extends PatternCrud {

	public static function getPropertiesCreate(?string $origin = NULL): array {

		$properties = ['name', 'document', 'privateShare', 'privateAccountNumber', 'privateAccountLabel', 'thirdPartiesList'];

		// Seule la trame déduite d'un groupe d'écritures naît avec ses lignes. Le panneau « Nouvelle
		// trame » n'en poste aucune et checkLines() les lui réclamerait, donc la liste ne peut pas
		// être commune aux deux créations. L'API est dans le cas du groupe d'écritures : elle n'a pas
		// d'écran où ajouter les lignes ensuite, et une trame sans ligne ne s'applique à rien.
		if($origin === 'fromOperations' or $origin === 'api') {
			$properties[] = 'linesList';
		}

		return $properties;

	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {

		$properties = array_merge(self::getPropertiesCreate($origin), ['linesList']);

		// À l'écran, activer ou désactiver une trame est un geste à part (`doUpdateStatus`), qui a son
		// propre bouton et sa propre entrée au registre. L'API n'a que la modification : sans `status`
		// ici, une trame écrite par une clé ne pourrait plus être retirée que par sa suppression, qui
		// est définitive là où le retrait garde l'historique.
		if($origin === 'api') {
			$properties[] = 'status';
		}

		return array_values(array_unique($properties));

	}

	/**
	 * Le jeu livré, écrit à la création d'un exercice : c'est lui qui donne le plan comptable où
	 * résoudre les comptes, et son mode de tenue.
	 */
	public static function createDefault(\financialYear\FinancialYear $eFinancialYear, ?bool $hasVat = NULL): void {

		if(Pattern::model()->count() > 0) {
			return;
		}

		$hasVat ??= self::hasVat();

		// Au livre des recettes, toutes les lignes iraient sur le compte d'achats : mesuré sur le jeu
		// posé avant cette règle, huit trames sur dix devenaient l'exact doublon d'une autre — même
		// compte, même taux, même coefficient. Le taux ne distingue pas assez, et une trame qui ne
		// pose qu'un compte n'épargne rien que l'autocomplétion ne fasse déjà.
		if($eFinancialYear->isCashReceipts()) {
			return;
		}

		$eStructure = \structure\Structure::getConnected();

		$names = \journal\PatternUi::getDefaultNames();
		$lineDescriptions = \journal\PatternUi::getDefaultLineDescriptions();

		if($eFinancialYear->empty()) {

			$cAccount = \company\GenericAccountLib::deferred(\company\CompanySetting::DEFAULT_PLAN);

		} else {

			$cAccount = \account\AccountLib::deferred($eStructure, $eFinancialYear);

		}

		$classes = $cAccount->getColumn('class');

		foreach(self::getDefaultPatterns() as $pattern) {

			// Une écriture de complément reprend la part de TVA non déduite : sans TVA elle n'a pas
			// d'objet, et son mode n'est même plus proposé à l'écran. La trame n'est pas livrée.
			$hasVatComplement = FALSE;

			foreach($pattern['lines'] as $line) {

				if(($line['mode'] ?? NULL) === PatternLine::VAT_COMPLEMENT) {
					$hasVatComplement = TRUE;
				}

			}

			if($hasVat === FALSE and $hasVatComplement) {
				continue;
			}

			$accounts = [];
			$missing = FALSE;

			foreach($pattern['lines'] as $index => $line) {

				$account = self::resolveAccount($line['accounts'], $classes);

				if($account === NULL) {
					$missing = TRUE;
					break;
				}

				$accounts[$index] = $account;

			}

			if($missing) {
				continue;
			}

			$ePattern = new Pattern([
				'name' => $names[$pattern['key']],
				'isDefault' => TRUE,
				'status' => Pattern::ACTIVE,
			]);

			self::create($ePattern);

			$position = 0;
			$descriptions = $lineDescriptions[$pattern['key']] ?? [];

			foreach($pattern['lines'] as $index => $line) {

				PatternLineLib::create(new PatternLine([
					'pattern' => $ePattern,
					'position' => $position,
					'accountNumber' => $accounts[$index],
					'accountLabel' => \account\AccountLabelLib::pad($accounts[$index]),
					'description' => $descriptions[$index] ?? NULL,
					'type' => PatternLine::DEBIT,
					'amountMode' => $line['mode'],
					'vatRate' => $line['vatRate'] ?? NULL,
					'vatCoefficient' => $line['vatCoefficient'] ?? NULL,
				]));

				$position++;

			}

		}

	}

	/**
	 * Le premier compte du plan parmi les candidats, du plus fin au plus large.
	 *
	 */
	private static function resolveAccount(array $accounts, array $classes): ?string {

		foreach($accounts as $account) {

			if(in_array($account, $classes)) {
				return $account;
			}

		}

		return NULL;

	}

	private static function getDefaultPatterns(): array {

		$taxable = fn(array $accounts, float $vatRate, float $vatCoefficient = 100.0) => [
			'accounts' => $accounts, 'mode' => PatternLine::FULL, 'vatRate' => $vatRate, 'vatCoefficient' => $vatCoefficient,
		];

		$exempt = fn(array $accounts) => [
			'accounts' => $accounts, 'mode' => PatternLine::FULL, 'vatRate' => NULL, 'vatCoefficient' => NULL,
		];

		$simple = fn(array $accounts, float $vatRate) => [$taxable($accounts, $vatRate)];

		return [

			['key' => 'fuel', 'lines' => $simple(['60614', '6061'], 20.0)],
			['key' => 'fuelPassengerVehicle', 'lines' => [
				$taxable(['60614', '6061'], 20.0, 80.0),
				['accounts' => ['60614', '6061'], 'mode' => PatternLine::VAT_COMPLEMENT],
			]],
			['key' => 'fuelStocked', 'lines' => $simple(['602211', '60221'], 20.0)],

			['key' => 'electricity', 'lines' => $simple(['60613', '6061'], 20.0)],
			['key' => 'water', 'lines' => $simple(['60611', '6061'], 5.5)],
			['key' => 'phone', 'lines' => $simple(['626'], 20.0)],


			['key' => 'bankFees', 'lines' => [$exempt(['627'])]],
			['key' => 'accountantFees', 'lines' => $simple(['6226', '622'], 20.0)],
			['key' => 'insuranceMultirisk', 'lines' => [$exempt(['6161', '616'])]],
			['key' => 'loanInterest', 'lines' => [$exempt(['6612', '661'])]],


		];

	}

	/**
	 * Les trames livrées citent les comptes du plan qu'elles ont trouvé. Une trame créée par la
	 * structure retient celles-ci, pour la même raison que dans createDefault() : il ne se livre
	 * rien par-dessus ce qu'elle a posé.
	 */
	public static function replaceDefault(\financialYear\FinancialYear $eFinancialYear): void {

		if(new PatternModel()->whereIsDefault(FALSE)->exists()) {
			return;
		}

		$cPattern = new PatternModel()
			->select(['id'])
			->getCollection();

		Pattern::model()->beginTransaction();

			foreach($cPattern as $ePattern) {
				self::delete($ePattern);
			}

			self::createDefault($eFinancialYear);

		Pattern::model()->commit();

	}

	public static function create(Pattern $e): void {

		Pattern::model()->beginTransaction();

			parent::create($e);

			if($e->offsetExists('cPatternLineBuilt')) {
				self::syncLines($e, $e['cPatternLineBuilt']);
			}

			if($e->offsetExists('cPatternThirdPartyBuilt')) {
				self::syncThirdParties($e, $e['cPatternThirdPartyBuilt']);
			}

		Pattern::model()->commit();

	}

	public static function update(Pattern $e, array $properties): void {

		$e['updatedAt'] = new \Sql('NOW()');
		$properties[] = 'updatedAt';

		$properties = array_diff($properties, ['linesList', 'thirdPartiesList']);

		PatternLine::model()->beginTransaction();

			parent::update($e, $properties);

			if($e->offsetExists('cPatternLineBuilt')) {
				self::syncLines($e, $e['cPatternLineBuilt']);
			}

			if($e->offsetExists('cPatternThirdPartyBuilt')) {
				self::syncThirdParties($e, $e['cPatternThirdPartyBuilt']);
			}

		PatternLine::model()->commit();

	}

	public static function getAll(\Search $search = new \Search(), bool $onlyActive = FALSE): \Collection {

		$accountNumber = $search->get('accountNumber');
		$eFinancialYear = $search->get('financialYear', new \financialYear\FinancialYear());

		$ids = ($accountNumber === NULL) ? NULL : self::getIdsByAccountNumber($accountNumber);

		$eThirdParty = $search->get('thirdParty', new \thirdParty\ThirdParty());
		$ePatternApplied = $search->get('patternApplied', new Pattern());

		$sort = [];

		if($ePatternApplied->notEmpty()) {
			$sort[] = new \Sql(Pattern::model()->field('id').' <=> '.(int)$ePatternApplied['id'].' DESC');
		}

		if($eThirdParty->notEmpty()) {

			$idsPatternThirdParty = PatternThirdParty::model()
				->whereThirdParty($eThirdParty)
				->getColumn('pattern')
				->getIds();

			if($idsPatternThirdParty !== []) {
				$sort[] = new \Sql(Pattern::model()->field('id').' IN ('.join(',', array_map(intval(...), $idsPatternThirdParty)).') DESC');
			}

		}

		$sort['used'] = SORT_DESC;
		$sort['name'] = SORT_ASC;

		$mPattern = Pattern::model()
			->select(Pattern::getSelection())
			->sort($sort);

		if($ids !== NULL) {
			$mPattern->whereId('IN', $ids);
		}

		$mPattern->whereName('LIKE', '%'.$search->get('name').'%', if: $search->get('name'));

		if($onlyActive) {

			if($ePatternApplied->notEmpty()) {
				$mPattern->where(new \Sql($mPattern->field('status').' = '.$mPattern->format(Pattern::ACTIVE).' OR '.$mPattern->field('id').' = '.(int)$ePatternApplied['id']));
			} else {
				$mPattern->whereStatus(Pattern::ACTIVE);
			}

		}

		$cPattern = $mPattern->getCollection();

		if($onlyActive) {
			$cPattern->filter(fn(Pattern $ePattern) => self::isApplicable($ePattern, $eFinancialYear));
		}

		return $cPattern;

	}

	public static function hasMissingAccount(Pattern $ePattern, \financialYear\FinancialYear $eFinancialYear): bool {

		if($eFinancialYear->empty()) {
			return FALSE;
		}

		$cPatternLine = self::getLinesLoaded($ePattern);

		$accountNumbers = $cPatternLine->getColumn('accountNumber');

		if($ePattern['privateAccountNumber'] !== NULL) {
			$accountNumbers[] = $ePattern['privateAccountNumber'];
		}

		foreach($accountNumbers as $accountNumber) {

			if(\account\AccountLib::askByClass($accountNumber, $eFinancialYear)->empty()) {
				return TRUE;
			}

		}

		return FALSE;

	}

	public static function countActive(): int {

		return new PatternModel()
			->whereStatus(Pattern::ACTIVE)
			->count();

	}

	public static function countTotal(): int {

		return new PatternModel()->count();

	}

	private static function isApplicable(Pattern $ePattern, \financialYear\FinancialYear $eFinancialYear): bool {

		if($ePattern['cPatternLine']->empty()) {
			return FALSE;
		}

		return (self::hasMissingAccount($ePattern, $eFinancialYear) === FALSE);

	}

	private static function highlightShares(array $positions): void {

		foreach($positions as $position) {
			PatternLine::fail('amountValue.share', wrapper: 'amountValue['.$position.']');
		}

	}

	private static function highlightModes(array $positions): void {

		foreach($positions as $position) {
			PatternLine::fail('amountMode.line', wrapper: 'amountMode['.$position.']');
		}

	}

	private static function highlightCoefficients(array $positions): void {

		foreach($positions as $position) {
			PatternLine::fail('vatCoefficient.line', wrapper: 'vatCoefficient['.$position.']');
		}

	}

	public static function getIdsByAccountNumber(string $accountNumber): array {

		$idsByLine = PatternLine::model()
			->select(['pattern'])
			->whereAccountNumber($accountNumber)
			->getCollection()
			->getColumnCollection('pattern')
			->getIds();

		$idsByPrivate = new PatternModel()
			->select(['id'])
			->wherePrivateAccountNumber($accountNumber)
			->getCollection()
			->getIds();

		return array_values(array_unique(array_merge($idsByLine, $idsByPrivate)));

	}

	public static function getAccountNumbers(): array {

		$numbers = array_merge(
			PatternLine::model()
				->select('accountNumber')
				->group('accountNumber')
				->getColumn('accountNumber'),
			Pattern::model()
				->select('privateAccountNumber')
				->where('privateAccountNumber IS NOT NULL')
				->group('privateAccountNumber')
				->getColumn('privateAccountNumber')
		);

		$numbers = array_values(array_unique($numbers));
		sort($numbers);

		$accounts = [];

		foreach($numbers as $number) {

			$eAccount = \account\AccountLib::askByClass($number);
			$accounts[$number] = $eAccount->notEmpty() ? $eAccount['description'] : '';

		}

		return $accounts;

	}

	public static function getLines(Pattern $ePattern): \Collection {

		return PatternLine::model()
			->select(PatternLine::getSelection())
			->wherePattern($ePattern)
			->sort(['position' => SORT_ASC])
			->getCollection(index: 'id');

	}

	public static function getLinesLoaded(Pattern $ePattern): \Collection {

		if($ePattern->offsetExists('cPatternLine') === FALSE) {
			$ePattern['cPatternLine'] = self::getLines($ePattern);
		}

		return $ePattern['cPatternLine'];

	}

	public static function attachAccounts(\Collection $cPatternLine): \Collection {

		foreach($cPatternLine as $ePatternLine) {

			$ePatternLine['eAccount'] = \account\AccountLib::askByClass($ePatternLine['accountNumber']);
			// Le compte seul, sans la règle de la ligne : la valeur descend en data-vat, que le client
			// réécrit au changement de compte avec la classe de TVA de ce compte. Y mêler la règle
			// donnerait deux sens au même attribut, et l'écran laisserait un taux saisissable là où
			// l'action le refuse (static/js/pattern.js, refreshVatFields).
			$ePatternLine['accountAcceptsVat'] = PatternLine::acceptsVat($ePatternLine['accountNumber']);
			// Un compte qui ne propose aucune règle n'ouvre sa TVA que sous la règle « Avec TVA » : le client
			// le lit dans data-vat pour ouvrir le taux au choix de cette règle, comme l'action l'accepte
			$ePatternLine['accountAcceptsVatStd'] = PatternLine::acceptsVat($ePatternLine['accountNumber'], PatternLine::VAT_STD);

		}

		return $cPatternLine;

	}

	public static function delete(Pattern $e): void {

		PatternLine::model()->beginTransaction();

			foreach(self::getLines($e) as $ePatternLine) {
				PatternLineLib::delete($ePatternLine);
			}

			PatternThirdPartyLib::deleteByPattern($e);

			parent::delete($e);

		PatternLine::model()->commit();

	}

	public static function syncThirdParties(Pattern $ePattern, \Collection $cPatternThirdParty): void {

		$idsKept = $cPatternThirdParty->makeArray(fn($e) => $e['thirdParty']['id']);
		$idsExisting = PatternThirdPartyLib::getByPattern($ePattern)->makeArray(fn($e) => $e['thirdParty']['id']);

		PatternThirdPartyLib::deleteByThirdParties($ePattern, array_diff($idsExisting, $idsKept));

		foreach($cPatternThirdParty as $ePatternThirdParty) {

			if(in_array($ePatternThirdParty['thirdParty']['id'], $idsExisting)) {
				continue;
			}

			PatternThirdPartyLib::create($ePatternThirdParty);

		}

	}

	public static function syncLines(Pattern $ePattern, \Collection $cPatternLine): void {

		$idsKept = [];

		foreach($cPatternLine as $ePatternLine) {

			if($ePatternLine->exists()) {
				PatternLineLib::update($ePatternLine, PatternLineLib::getPropertiesUpdate());
			} else {
				PatternLineLib::create($ePatternLine);
			}

			$idsKept[] = $ePatternLine['id'];

		}

		foreach(self::getLines($ePattern) as $id => $ePatternLineExisting) {

			if(in_array($id, $idsKept) === FALSE) {
				PatternLineLib::delete($ePatternLineExisting);
			}

		}

	}

	public static function checkLines(\Collection $cPatternLine, Pattern $ePattern = new Pattern()): bool {

		$coverage = self::checkCoverage($cPatternLine);
		$vatComplement = self::checkVatComplement($cPatternLine);
		$vatRate = self::checkVatRate($cPatternLine);
		$vatRule = self::checkVatRule($cPatternLine);
		$privateShare = self::checkPrivateShare($cPatternLine, $ePattern);

		return ($coverage and $vatComplement and $vatRate and $vatRule and $privateShare);

	}

	/**
	 * Une écriture ne peut pas porter de la TVA sous une règle qui n'en admet pas.
	 *
	 * OperationLib::manageVat() refuse déjà ce couple au moment d'enregistrer l'écriture. La trame y
	 * échappait, et c'est là qu'il fait le plus de dégâts : sa règle est facultative, son absence
	 * valant « celle du compte », si bien qu'un taux saisi sur un compte exonéré ne prévenait de
	 * rien. On ne le découvrait qu'en appliquant la trame, sur un message qui parle d'écritures
	 * alors qu'on ne s'en croyait pas encore là. Vu le 05/09/2026 sur les frais bancaires, dont le
	 * compte 627 est exonéré par AccountSetting::VAT_RULES_ACCOUNTS alors qu'une partie des services
	 * porte bien une TVA déductible.
	 *
	 * Le taux et la règle sont tous les deux résolus comme le fait le calcul (getVatRate() côté taux,
	 * la règle du compte côté règle) : contrôler les seules valeurs saisies laisserait passer la
	 * ligne qui hérite des deux, précisément celle qui ne prévient de rien.
	 *
	 * Un taux nul n'est pas un défaut : il dit « pas de TVA sur cette ligne », ce qu'une règle
	 * exonérée confirme au lieu de le contredire. C'est ce qui laisse passer la part exonérée des
	 * frais bancaires, qui est légitime.
	 */
	public static function checkVatRule(\Collection $cPatternLine): bool {

		$isValid = TRUE;

		foreach($cPatternLine as $ePatternLine) {

			if($ePatternLine['amountMode'] === PatternLine::VAT_COMPLEMENT or $ePatternLine['vatCoefficient'] === NULL) {
				continue;
			}

			$rate = $ePatternLine['vatRate'] ?? PatternLine::getAccountVatRate($ePatternLine['accountNumber']);

			if($rate === NULL or (float)$rate === 0.0) {
				continue;
			}

			$rule = $ePatternLine['vatRule'] ?? PatternLine::getAccountVatRule($ePatternLine['accountNumber']);

			if($rule === NULL or in_array($rule, PatternLine::VAT_RULES_WITH_VAT)) {
				continue;
			}

			PatternLine::fail('vatRule.exemptWithVat', [$rule], wrapper: 'vatRule['.$ePatternLine['position'].']');

			$isValid = FALSE;

		}

		return $isValid;

	}

	public static function checkPrivateShare(\Collection $cPatternLine, Pattern $ePattern): bool {

		if(($ePattern['privateShare'] ?? NULL) === NULL) {
			return TRUE;
		}

		$positions = [];
		$position = 0;

		foreach($cPatternLine as $ePatternLine) {

			if($ePatternLine['vatRule'] === PatternLine::VAT_AUTO_LIQUIDATION) {
				$positions[] = $position;
			}

			$position++;

		}

		if($positions === []) {
			return TRUE;
		}

		self::highlightRules($positions);

		Pattern::fail('privateShare.line', wrapper: 'privateShare');
		Pattern::fail('privateShareWithAutoLiquidation', wrapper: 'patternLines');

		return FALSE;

	}

	private static function highlightRules(array $positions): void {

		foreach($positions as $position) {
			PatternLine::fail('vatRule.line', wrapper: 'vatRule['.$position.']');
		}

	}

	public static function checkCoverage(\Collection $cPatternLine): bool {

		if($cPatternLine->empty()) {

			Pattern::fail('linesEmpty', wrapper: 'patternLines');

			return FALSE;

		}

		$percentage = 0;
		$full = 0;
		$remaining = 0;

		$fixed = 0;

		$positionsShare = [];
		$positionsRemaining = [];
		$position = 0;

		foreach($cPatternLine as $ePatternLine) {

			switch($ePatternLine['amountMode']) {

				case PatternLine::FULL :
					$full++;
					$positionsShare[] = $position;
					break;

				case PatternLine::REMAINING :
					$remaining++;
					$positionsRemaining[] = $position;
					$positionsShare[] = $position;
					break;

				case PatternLine::PERCENTAGE :
					$percentage += (float)$ePatternLine['amountValue'];
					$positionsShare[] = $position;
					break;

				case PatternLine::FIXED_AMOUNT :
					$fixed++;
					break;

			}

			$position++;

		}

		if($full > 1 or ($full === 1 and ($percentage > 0 or $remaining > 0))) {

			self::highlightShares($positionsShare);
			Pattern::fail('linesOverCovered', wrapper: 'patternLines');

			return FALSE;

		}

		if($remaining > 1) {

			self::highlightShares($positionsRemaining);
			Pattern::fail('linesSeveralRemaining', wrapper: 'patternLines');

			return FALSE;

		}

		if($full === 1) {
			return TRUE;
		}

		if($remaining === 1) {

			if(round($percentage, 2) >= 100.0) {

				self::highlightShares($positionsShare);
				Pattern::fail('linesOverCovered', wrapper: 'patternLines');

				return FALSE;

			}

			return TRUE;

		}

		if(round($percentage, 2) === 100.0) {
			return TRUE;
		}

		if($fixed > 0) {

			self::highlightShares($positionsShare);
			Pattern::fail('linesFixedNotCovered', wrapper: 'patternLines');

			return FALSE;

		}

		self::highlightShares($positionsShare);
		Pattern::fail('linesNotCovered', ['percentage' => round($percentage, 2)], wrapper: 'patternLines');

		return FALSE;

	}

	public static function checkVatComplement(\Collection $cPatternLine): bool {

		$complement = 0;
		$partialVat = 0;

		$positionsComplement = [];
		$positionsPartialVat = [];
		$position = 0;

		foreach($cPatternLine as $ePatternLine) {

			if($ePatternLine['amountMode'] === PatternLine::VAT_COMPLEMENT) {
				$complement++;
				$positionsComplement[] = $position;
			}

			if(
				$ePatternLine['amountMode'] !== PatternLine::VAT_COMPLEMENT and
				$ePatternLine['vatCoefficient'] !== NULL and
				$ePatternLine['vatCoefficient'] < 100
			) {
				$partialVat++;
				$positionsPartialVat[] = $position;
			}

			$position++;

		}

		if($complement > 1) {

			self::highlightModes($positionsComplement);
			PatternLine::fail('amountMode.severalVatComplements', wrapper: 'patternLines');

			return FALSE;

		}

		// L'option n'est plus offerte à l'écran sans TVA, mais le POST se contourne. Sans ce contrôle,
		// le refus viendrait de `noVatToComplete`, dont le motif serait faux : il n'y a pas « moins
		// d'écritures à compléter », il n'y a pas de TVA du tout.
		if($complement > 0 and self::hasVat() === FALSE) {

			self::highlightModes($positionsComplement);
			PatternLine::fail('amountMode.noVatAtAll', wrapper: 'patternLines');

			return FALSE;

		}

		if($complement > $partialVat) {

			self::highlightModes($positionsComplement);
			PatternLine::fail('amountMode.noVatToComplete', wrapper: 'patternLines');

			return FALSE;

		}

		if($partialVat > 0 and $complement === 0) {

			self::highlightCoefficients($positionsPartialVat);
			PatternLine::fail('vatCoefficient.missingVatComplement', wrapper: 'patternLines');

			return FALSE;

		}

		return TRUE;

	}

	public static function checkVatRate(\Collection $cPatternLine): bool {

		foreach($cPatternLine as $ePatternLine) {

			if($ePatternLine['vatCoefficient'] === NULL or $ePatternLine['vatRate'] !== NULL) {
				continue;
			}

			if(PatternLine::getAccountVatRate($ePatternLine['accountNumber']) === NULL) {

				PatternLine::fail('vatRate.missing', wrapper: 'vatRate['.$ePatternLine['position'].']');

				return FALSE;

			}

		}

		return TRUE;

	}

	/**
	 * `$vatExpected` est la TVA lue sur un justificatif à un seul taux, que portent alors toutes les lignes
	 * taxées : le sous-total de ce taux se recale sur elle plutôt que sur la TVA extraite du TTC (`getVats()`).
	 */
	public static function toOperations(Pattern $ePattern, float $amount, string $description, string $date, \financialYear\FinancialYear $eFinancialYear, bool $hasVat, ?float $vatExpected = NULL): \Collection {

		$cPatternLine = self::getLinesLoaded($ePattern);
		$cOperation = new \Collection();

		if($cPatternLine->empty()) {
			return $cOperation;
		}

		$bases = self::getBases($cPatternLine, $amount, $hasVat);
		$private = self::takePrivateShare($ePattern, $bases);
		$vats = self::getVats($cPatternLine, $bases, $hasVat, $vatExpected);
		$vatLeft = self::getVatLeft($cPatternLine, $vats);

		if($private > 0.0) {

			$cOperation[] = self::toOperation(
				$ePattern['privateAccountNumber'], $ePattern['privateAccountLabel'],
				$description, $cPatternLine->first()['type'], $private, NULL, NULL,
				$ePattern, $date, $eFinancialYear
			);

		}

		foreach($cPatternLine as $id => $ePatternLine) {

			$base = ($ePatternLine['amountMode'] === PatternLine::VAT_COMPLEMENT) ? $vatLeft : $bases[$id];

			if(round($base, 2) === 0.0) {
				continue;
			}

			$cOperation[] = self::toLineOperation($ePattern, $ePatternLine, $base, $vats[$id] ?? NULL, $description, $date, $eFinancialYear, $hasVat);

		}

		return $cOperation;

	}

	/**
	 * La TVA que la trame tire de `$amount`, avant coefficient de déduction : celle qu'elle ferait payer,
	 * à comparer à la TVA qu'un justificatif porte.
	 */
	public static function getVatTotal(Pattern $ePattern, float $amount, bool $hasVat): float {

		$cPatternLine = self::getLinesLoaded($ePattern);

		$bases = self::getBases($cPatternLine, $amount, $hasVat);
		self::takePrivateShare($ePattern, $bases);

		return round(array_sum(self::getVats($cPatternLine, $bases, $hasVat)), 2);

	}

	/**
	 * Une trame répartit quand elle fait autre chose que porter tout le montant sur un seul compte : une
	 * part privée, plusieurs lignes, un montant fixe. Le complément de TVA n'est pas une répartition, il
	 * reprend la part non déduite de la ligne qu'il accompagne. Une trame sans ligne ne porte rien sur un
	 * compte et passe donc pour une répartition : un appelant la refuse avant de poser la question.
	 */
	public static function isSplit(Pattern $ePattern): bool {

		if($ePattern['privateShare'] !== NULL) {
			return TRUE;
		}

		$cPatternLine = self::getLinesLoaded($ePattern)->find(fn(PatternLine $ePatternLine) => $ePatternLine['amountMode'] !== PatternLine::VAT_COMPLEMENT);

		return ($cPatternLine->count() !== 1 or $cPatternLine->first()['amountMode'] !== PatternLine::FULL);

	}

	private static function getBases(\Collection $cPatternLine, float $amount, bool $hasVat): array {

		$fixed = 0.0;

		foreach($cPatternLine as $ePatternLine) {

			if($ePatternLine['amountMode'] === PatternLine::FIXED_AMOUNT) {
				$fixed = round($fixed + self::getFixedBase($ePatternLine, $hasVat), 2);
			}

		}

		$remaining = round($amount - $fixed, 2);

		$bases = [];
		$allocated = 0.0;

		$idShareLast = NULL;
		$hasRemaining = FALSE;

		foreach($cPatternLine as $id => $ePatternLine) {

			$bases[$id] = match($ePatternLine['amountMode']) {
				PatternLine::FULL => $remaining,
				PatternLine::PERCENTAGE => round($remaining * $ePatternLine['amountValue'] / 100, 2),
				PatternLine::FIXED_AMOUNT => self::getFixedBase($ePatternLine, $hasVat),
				PatternLine::REMAINING, PatternLine::VAT_COMPLEMENT => 0.0,
			};

			if($ePatternLine['amountMode'] === PatternLine::PERCENTAGE) {
				$idShareLast = $id;
			}

			if($ePatternLine['amountMode'] === PatternLine::REMAINING) {
				$hasRemaining = TRUE;
			}

			if($ePatternLine['amountMode'] !== PatternLine::FIXED_AMOUNT) {
				$allocated = round($allocated + $bases[$id], 2);
			}

		}

		foreach($cPatternLine as $id => $ePatternLine) {

			if($ePatternLine['amountMode'] === PatternLine::REMAINING) {
				$bases[$id] = round($remaining - $allocated, 2);
			}

		}

		if($hasRemaining === FALSE and $idShareLast !== NULL) {
			$bases[$idShareLast] = round($bases[$idShareLast] + $remaining - $allocated, 2);
		}

		return $bases;

	}

	private static function takePrivateShare(Pattern $ePattern, array &$bases): float {

		$private = 0.0;

		if($ePattern['privateShare'] === NULL) {
			return $private;
		}

		foreach($bases as $id => $base) {

			$share = round($base * $ePattern['privateShare'] / 100, 2);

			$bases[$id] = round($base - $share, 2);
			$private = round($private + $share, 2);

		}

		return $private;

	}

	/**
	 * La TVA de chaque écriture, avant coefficient de déduction.
	 *
	 * Chaque ligne arrondit la sienne au centime, et trois arrondis ne redonnent pas l'arrondi du
	 * tout : sur 100,01 € à 5,5 % réparti en trois parts, la somme des TVA rendait 5,22 quand la
	 * facture n'en porte que 5,21. La TVA prime sur la répartition, donc chaque taux est recalé sur
	 * son propre sous-total et l'écart va à la dernière écriture de ce taux — toujours la même, les
	 * lignes étant triées par position.
	 */
	private static function getVats(\Collection $cPatternLine, array $bases, bool $hasVat, ?float $vatExpected = NULL): array {

		$vats = [];

		$basesByRate = [];
		$vatsByRate = [];
		$idLastByRate = [];

		foreach($cPatternLine as $id => $ePatternLine) {

			if($ePatternLine['amountMode'] === PatternLine::VAT_COMPLEMENT) {
				continue;
			}

			$rate = self::getVatRate($ePatternLine, $hasVat);

			if($rate === NULL) {
				continue;
			}

			if(self::isAutoLiquidation($ePatternLine)) {

				// Une facture intracommunautaire ne porte aucune TVA : il n'y a rien à recaler,
				// et sa base est déjà le hors taxes.
				$vats[$id] = round($bases[$id] * $rate / 100, 2);

				continue;

			}

			$vats[$id] = self::getVatAmount($bases[$id], $rate);

			if(round($bases[$id], 2) === 0.0) {
				continue;
			}

			$key = (string)$rate;

			$basesByRate[$key] = round(($basesByRate[$key] ?? 0.0) + $bases[$id], 2);
			$vatsByRate[$key] = round(($vatsByRate[$key] ?? 0.0) + $vats[$id], 2);
			$idLastByRate[$key] = $id;

		}

		foreach($idLastByRate as $key => $id) {

			// Une ligne sans TVA forme son propre sous-total, à 0 % : la TVA lue ne la concerne pas
			$expected = ($vatExpected === NULL or (float)$key === 0.0)
				? self::getVatAmount($basesByRate[$key], (float)$key)
				: $vatExpected;

			$vats[$id] = round($vats[$id] + $expected - $vatsByRate[$key], 2);

		}

		return $vats;

	}

	private static function getVatLeft(\Collection $cPatternLine, array $vats): float {

		$vatLeft = 0.0;

		foreach($cPatternLine as $id => $ePatternLine) {

			if(array_key_exists($id, $vats) === FALSE) {
				continue;
			}

			$vat = $vats[$id];
			$vatLeft = round($vatLeft + $vat - round($vat * $ePatternLine['vatCoefficient'] / 100, 2), 2);

		}

		return $vatLeft;

	}

	private static function getVatAmount(float $amountIncludingVat, float $rate): float {

		return round($amountIncludingVat / (1 + $rate / 100) * $rate / 100, 2);

	}

	private static function toLineOperation(Pattern $ePattern, PatternLine $ePatternLine, float $base, ?float $vat, string $description, string $date, \financialYear\FinancialYear $eFinancialYear, bool $hasVat): \journal\Operation {

		$label = $ePatternLine['description'] ?? $description;
		$hasOwnDescription = ($ePatternLine['description'] !== NULL);

		if($ePatternLine['amountMode'] === PatternLine::VAT_COMPLEMENT) {

			return self::toOperation(
				$ePatternLine['accountNumber'], $ePatternLine['accountLabel'],
				$label, $ePatternLine['type'], $base, NULL, NULL,
				$ePattern, $date, $eFinancialYear, $hasOwnDescription
			);

		}

		$rate = self::getVatRate($ePatternLine, $hasVat);

		if($rate === NULL) {

			$eOperation = self::toOperation(
				$ePatternLine['accountNumber'], $ePatternLine['accountLabel'],
				$label, $ePatternLine['type'], $base, NULL, NULL,
				$ePattern, $date, $eFinancialYear, $hasOwnDescription
			);

			$eOperation['patternVatUnknown'] = TRUE;

			return $eOperation;

		}

		return self::toOperation(
			$ePatternLine['accountNumber'], $ePatternLine['accountLabel'],
			$label, $ePatternLine['type'],
			self::isAutoLiquidation($ePatternLine) ? $base : round($base - $vat, 2),
			round($vat * $ePatternLine['vatCoefficient'] / 100, 2),
			$rate,
			$ePattern, $date, $eFinancialYear, $hasOwnDescription,
			vatRule: $hasVat ? $ePatternLine['vatRule'] : \journal\Operation::VAT_0
		);

	}

	public static function apply(
		Pattern $ePattern,
		?float $amount,
		string $description,
		?string $date,
		\financialYear\FinancialYear $eFinancialYear,
		?array &$overflow = NULL,
		\thirdParty\ThirdParty $eThirdPartyEntered = new \thirdParty\ThirdParty(),
		\thirdParty\ThirdParty $eThirdPartySuggested = new \thirdParty\ThirdParty()
	): \Collection {

		$overflow = NULL;

		if($ePattern->empty()) {
			return new \Collection();
		}

		// Une trame désactivée sort de la liste de choix mais reste postable : le panneau ouvert
		// avant la désactivation garde son identifiant.
		if($ePattern['status'] !== Pattern::ACTIVE) {
			return new \Collection();
		}

		return self::replay($ePattern, $amount, $description, $date, $eFinancialYear, $overflow, $eThirdPartyEntered, $eThirdPartySuggested);

	}

	/**
	 * Le rejeu d'un modèle de ventilation, enregistré ou non. Une trame passe d'abord par apply(), qui
	 * écarte celles désactivées ; le brouillon tiré d'une opération similaire (PatternDraftLib) n'existe
	 * pas en base et n'a pas de statut, il arrive donc ici directement.
	 */
	public static function replay(
		Pattern $ePattern,
		?float $amount,
		string $description,
		?string $date,
		\financialYear\FinancialYear $eFinancialYear,
		?array &$overflow = NULL,
		\thirdParty\ThirdParty $eThirdPartyEntered = new \thirdParty\ThirdParty(),
		\thirdParty\ThirdParty $eThirdPartySuggested = new \thirdParty\ThirdParty()
	): \Collection {

		$overflow = NULL;

		if($ePattern->empty()) {
			return new \Collection();
		}

		if(self::hasMissingAccount($ePattern, $eFinancialYear)) {
			return new \Collection();
		}

		if($amount === NULL or $amount <= 0 or $date === NULL or $date === '') {
			return new \Collection();
		}

		$hasVat = \structure\ConfigurationLib::getHasVatByDate(\structure\Structure::getConnected(), $date);

		$fixedTotal = self::getFixedTotal($ePattern, $hasVat);

		if($fixedTotal > 0 and $fixedTotal >= $amount) {

			$overflow = ['fixed' => $fixedTotal, 'amount' => $amount];

			return new \Collection();

		}

		$cOperation = self::toOperations($ePattern, $amount, $description, $date, $eFinancialYear, $hasVat);

		$eThirdParty = self::resolveThirdParty($ePattern, $eThirdPartyEntered, $eThirdPartySuggested);

		foreach($cOperation as $eOperation) {
			$eOperation['fromPattern'] = TRUE;
			$eOperation['thirdParty'] = $eThirdParty;
		}

		return $cOperation;

	}

	/**
	 * L'assujettissement du jour, pour définir une trame, qui n'a pas de date. Appliquée à une
	 * écriture, elle lit celui de la date de l'écriture, comme `Operation::build()` : sinon elle
	 * verserait ses écritures dans une grille dont les colonnes ne diraient pas la même chose qu'elle.
	 */
	public static function hasVat(): bool {

		return (bool)\structure\Structure::getConnected()->conf()['hasVat'];

	}

	/**
	 * Les tiers rattachés à la trame, sans requête quand la trame les porte déjà.
	 */
	public static function getThirdParties(Pattern $ePattern): \Collection {

		if($ePattern->empty()) {
			return new \Collection();
		}

		if($ePattern->offsetExists('cPatternThirdParty')) {
			return $ePattern['cPatternThirdParty']->getColumnCollection('thirdParty');
		}

		return PatternThirdPartyLib::getThirdPartiesByPattern($ePattern);

	}

	/**
	 * Le tiers que la trame pose sur les écritures qu'elle produit : ce qui est déjà saisi d'abord,
	 * puis le tiers unique de la trame, puis ce que la banque a calculé. Rattacher un tiers unique à
	 * une trame est une déclaration, pas une statistique : elle passe donc devant le tiers calculé,
	 * qui reste une lecture du libellé et se trompe de voisin quand deux tiers partagent une commune.
	 * Une trame à plusieurs tiers ne tranche pas et laisse la banque répondre ; si elle se tait aussi,
	 * le champ reste vide et les tiers de la trame remontent seulement en tête de la liste déroulante.
	 */
	public static function resolveThirdParty(
		Pattern $ePattern,
		\thirdParty\ThirdParty $eThirdPartyEntered = new \thirdParty\ThirdParty(),
		\thirdParty\ThirdParty $eThirdPartySuggested = new \thirdParty\ThirdParty()
	): \thirdParty\ThirdParty {

		if($eThirdPartyEntered->notEmpty()) {
			return $eThirdPartyEntered;
		}

		$cThirdParty = self::getThirdParties($ePattern);

		if($cThirdParty->count() === 1) {
			return $cThirdParty->first();
		}

		return $eThirdPartySuggested;

	}

	/**
	 * La trame à suggérer pour un compte appris, ou une trame vide.
	 *
	 * Le compte arrive en `accountLabel` (huit chiffres) et les trames le portent en `accountNumber`
	 * (la classe, trois à six chiffres) : le rapprochement passe par `AccountLabelLib::isFromClass()`
	 * et non par une égalité.
	 *
	 * Départage arrêté par l'utilisatrice le 29/08 : quand plusieurs trames décrivent le même compte,
	 * la plus employée gagne. À égalité, personne — le silence reste la réponse par défaut. Le cas se
	 * rencontre dans le jeu livré lui-même, où « Carburant non stocké » et « Carburant pour véhicule
	 * de tourisme » réclament tous deux la classe 60614.
	 */
	public static function suggest(string $accountLabel, ?float $amount, \financialYear\FinancialYear $eFinancialYear): Pattern {

		$cPattern = self::getAll(new \Search(['financialYear' => $eFinancialYear]), onlyActive: TRUE);

		$cCandidate = $cPattern->find(function(Pattern $ePattern) use($accountLabel) {

			foreach($ePattern['cPatternLine'] as $ePatternLine) {

				if(\account\AccountLabelLib::isFromClass($accountLabel, $ePatternLine['accountNumber'])) {
					return TRUE;
				}

			}

			return FALSE;

		});

		if($cCandidate->empty()) {
			return new Pattern();
		}

		self::attachOverflow($cCandidate, $amount);

		$cCandidate = $cCandidate->find(fn(Pattern $ePattern) => ($ePattern['overflow'] ?? NULL) === NULL);

		if($cCandidate->count() === 1) {
			return $cCandidate->first();
		}

		$used = $cCandidate->makeArray(fn(Pattern $ePattern) => $ePattern['used']);

		rsort($used);

		if(count($used) < 2 or $used[0] === $used[1]) {
			return new Pattern();
		}

		return $cCandidate->find(fn(Pattern $ePattern) => $ePattern['used'] === $used[0])->first();

	}

	public static function attachOverflow(\Collection $cPattern, ?float $amount): void {

		if($amount === NULL or $amount <= 0) {
			return;
		}

		$hasVat = self::hasVat();

		foreach($cPattern as $ePattern) {

			$fixedTotal = self::getFixedTotal($ePattern, $hasVat);

			if($fixedTotal > 0 and $fixedTotal >= $amount) {
				$ePattern['overflow'] = ['fixed' => $fixedTotal, 'amount' => $amount];
			}

		}

	}

	public static function getFixedTotal(Pattern $ePattern, bool $hasVat): float {

		$total = 0.0;

		foreach(self::getLinesLoaded($ePattern) as $ePatternLine) {

			if($ePatternLine['amountMode'] === PatternLine::FIXED_AMOUNT) {
				$total = round($total + self::getFixedBase($ePatternLine, $hasVat), 2);
			}

		}

		return $total;

	}

	private static function getFixedBase(PatternLine $ePatternLine, bool $hasVat): float {

		$rate = self::getVatRate($ePatternLine, $hasVat);

		if($rate === NULL or self::isAutoLiquidation($ePatternLine)) {
			return (float)$ePatternLine['amountFixed'];
		}

		return round($ePatternLine['amountFixed'] * (1 + $rate / 100), 2);

	}

	private static function isAutoLiquidation(PatternLine $ePatternLine): bool {

		return ($ePatternLine['vatRule'] === PatternLine::VAT_AUTO_LIQUIDATION);

	}

	/**
	 * Le seul endroit où le taux d'une ligne est arrêté, donc le seul à interroger le régime.
	 * Zéro, et non NULL : ce sont les valeurs que `Operation::build()` enregistre quand la structure
	 * n'est pas assujettie (`module/Operation.e.php`), et la branche NULL lèverait « le compte ne
	 * donne aucun taux », un message faux ici.
	 */
	private static function getVatRate(PatternLine $ePatternLine, bool $hasVat): ?float {

		if($hasVat === FALSE) {
			return 0.0;
		}

		if($ePatternLine['vatCoefficient'] === NULL) {
			return 0.0;
		}

		return $ePatternLine['vatRate'] ?? PatternLine::getAccountVatRate($ePatternLine['accountNumber']);

	}

	private static function toOperation(
		string $accountNumber, string $accountLabel, string $description, string $type,
		float $amount, ?float $vatAmount, ?float $vatRate,
		Pattern $ePattern, string $date, \financialYear\FinancialYear $eFinancialYear,
		bool $hasOwnDescription = FALSE, ?string $vatRule = NULL
	): \journal\Operation {

		$eOperation = new \journal\Operation([
			'hasOwnDescription' => $hasOwnDescription,
			'account' => \account\AccountLib::askByClass($accountNumber),
			'accountNumber' => $accountNumber,
			'accountLabel' => $accountLabel,
			'description' => $description,
			'type' => $type,
			'amount' => $amount,
			'date' => $date,
			'financialYear' => $eFinancialYear,
			'thirdParty' => new \thirdParty\ThirdParty(),
			'document' => $ePattern['document'] ?? NULL,
		]);

		if($vatRate !== NULL) {

			$eOperation['vatRate'] = $vatRate;
			$eOperation['vatAmount'] = $vatAmount;

			$eOperation['vatRule'] = $vatRule ?? \account\AccountLib::getVatRule(
				\structure\Structure::getConnected(),
				$eOperation['account'],
				$eFinancialYear,
				$date
			);

		}

		$eOperation['amountIncludingVAT'] = ($eOperation['vatRule'] ?? NULL) === \journal\Operation::VAT_AUTO_LIQUIDATION
			? $amount
			: round($amount + ($vatAmount ?? 0.0), 2);

		return $eOperation;

	}

	public static function parseRemovedIndexes(?string $removed): array {

		if($removed === NULL or $removed === '') {
			return [];
		}

		return array_map(intval(...), explode(',', $removed));

	}

	public static function incrementUsed(Pattern $ePattern): void {

		Pattern::model()
			->whereId($ePattern)
			->update(['used' => new \Sql('used + 1')]);

	}

}
?>
