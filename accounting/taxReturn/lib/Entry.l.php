<?php
namespace taxReturn;

class EntryLib extends EntryCrud {

	// ModulePage ne crée et ne modifie que les lignes libres : une case et une ligne pré-calculée passent
	// par saveCase() et saveLine(), qui gardent la valeur calculée
	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['code', 'label', 'value'];
	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['label', 'value'];
	}

	const KEYED = [FixedAssetLib::DEFERRED, FixedAssetLib::TITLE_ENTRY, ProvisionLib::COWS];

	/**
	 * Les cases pré-calculées où un 0 saisi dit ce qu'aucun calcul absent ne dit, et reste donc une saisie : une TVA
	 * collectée que les déclarations ne donnent pas (R75), aucun déficit à reporter sans liasse précédente (CL-03).
	 */
	const ZERO_ENTERED = [ResultLib::COLLECTED_VAT, Form2033_2026Lib::COLLECTED_VAT, Form2033_2026Lib::DEFICIT_PREVIOUS, Form2143_2026Lib::DETAILS_COLLECTED_VAT];

	/**
	 * Les groupes de lignes, avec les clés de leurs lignes pré-calculées : ceux de la 2139, puis le cadre C de la 2033,
	 * puis ceux de la 2143, qui ont les clés du groupe de la 2139 dont ils tiennent la place
	 * pourvu qu'une case de la 2151 les reçoive. Les réintégrations non déductibles n'en ont pas, WJ reprenant YU.
	 */
	public static function getLineGroups(): array {

		$lines2143 = array_map(fn(string $group) => array_values(array_filter(
			ResultLib::PRECOMPUTED_LINES[$group],
			fn(string $key) => array_key_exists($key, Form2143_2026Lib::RESULT_LINES[$group]) or $key === ResultLib::LONG_GAIN
		)), Form2143_2026Lib::RESULT_GROUPS);

		return ResultLib::PRECOMPUTED_LINES + Result2033Lib::LINES + $lines2143;

	}

	public static function getCases(): array {

		return array_merge(
			array_keys(array_filter(ResultLib::CASES, fn($nature) => $nature !== ResultLib::COPIED)),
			TaxReturnLib::getEntered(),
			array_values(array_filter(array_keys(DeclarationLib::CASES), fn($code) => DeclarationLib::isEditable($code))),
			array_values(array_filter(array_keys(Form2065_2026Lib::CASES), fn($code) => Form2065_2026Lib::isEditable($code))),
			array_keys(CreditLib::CASES)
		);

	}

	/**
	 * La sorte d'une case de la page 1 de la 2139, de la 2065, du 2143-SD, d'un détail écrit de la 2143 ou des crédits
	 * d'impôt de la 2079-BIO et de la 2069-RCI, NULL pour une case qui n'est rien de cela : leurs codes ne se rencontrent
	 * pas, préfixés `D-`, `2065`, `2143-`, `BIO-` et `RCI-`, hors le cadre D du 2143-SD, qui reprend les codes de la 2139
	 * (Form2143_2026Lib::SHARED) et que la première branche trouve.
	 */
	public static function getKind(string $code): ?string {

		if(DeclarationLib::isCase($code)) {
			return DeclarationLib::getKind($code);
		}

		if(CreditLib::isCase($code)) {
			return CreditLib::getKind($code);
		}

		if(Form2065_2026Lib::isCase($code)) {
			return Form2065_2026Lib::getKind($code);
		}

		if(Form2143_2026Lib::isDeclarationCase($code)) {
			return Form2143_2026Lib::getDeclarationKind($code);
		}

		if(
			in_array($code, Form2143_2026Lib::TEXTS, TRUE) or
			in_array($code, Form2143_2026Lib::RESULT_PROVISIONS_NATURES, TRUE)
		) {
			return DeclarationLib::TEXT;
		}

		return NULL;

	}

	public static function isText(string $code): bool {

		$kind = self::getKind($code);

		return ($kind !== NULL and DeclarationLib::isTextKind($kind));

	}

	public static function getByFinancialYear(\financialYear\FinancialYear $eFinancialYear): array {

		$select = Entry::getSelection();
		$select['updatedBy'] = ['firstName', 'lastName'];

		$cEntry = Entry::model()
			->select($select)
			->whereFinancialYear($eFinancialYear)
			->sort(['id' => SORT_ASC])
			->getCollection();

		$entries = [];
		$lines = array_fill_keys(array_keys(self::getLineGroups()), []);
		$shares = [];

		foreach($cEntry as $eEntry) {

			if(in_array($eEntry['code'], self::KEYED, TRUE)) {
				continue;
			}

			$entry = [
				'id' => $eEntry['id'],
				'value' => self::getValue($eEntry),
				'text' => $eEntry['text'],
				'computed' => $eEntry['computed'],
				'computedText' => $eEntry['computedText'],
				'updatedAt' => $eEntry['updatedAt'],
				'updatedBy' => $eEntry['updatedBy'],
			];

			if($eEntry['associate']->notEmpty()) {
				$shares[$eEntry['associate']['id']][$eEntry['code']] = $entry;
			} else if(self::isLine($eEntry)) {
				$lines[$eEntry['code']][] = $entry + [
					'key' => $eEntry['key'],
					'label' => $eEntry['label'],
				];
			} else {
				$entries[$eEntry['code']] = $entry;
			}

		}

		return [
			'entries' => $entries,
			'lines' => $lines,
			'shares' => $shares,
		];

	}

	public static function getDeferred(\financialYear\FinancialYear $eFinancialYear): array {

		$deferred = [];

		foreach(self::getByCode($eFinancialYear, FixedAssetLib::DEFERRED) as $key => $value) {
			$deferred[(int)$key] = (float)$value;
		}

		return $deferred;

	}

	/**
	 * I11 : les dates d'acquisition des titres cédés, par numéro de l'écriture qui fait la ligne du cadre E.
	 */
	public static function getTitleEntries(\financialYear\FinancialYear $eFinancialYear): array {

		return Entry::model()
			->select(['id', 'key', 'text'])
			->whereFinancialYear($eFinancialYear)
			->whereCode(FixedAssetLib::TITLE_ENTRY)
			->getCollection()
			->getColumn('text', 'key');

	}

	public static function getCows(\financialYear\FinancialYear $eFinancialYear): array {
		return array_map(fn($value) => (int)$value, self::getByCode($eFinancialYear, ProvisionLib::COWS));
	}

	/**
	 * Les déductions pour épargne de précaution, pour investissement et pour aléas rapportées sur l'exercice, la ligne
	 * `ResultLib::DEP_REPORTED` de FP. Une ligne jamais saisie ne rapporte rien, comme une ligne saisie à zéro.
	 */
	public static function getDepReported(\financialYear\FinancialYear $eFinancialYear): float {
		return (float)(self::getByCode($eFinancialYear, ResultLib::REINTEGRATIONS)[ResultLib::DEP_REPORTED] ?? 0);
	}

	/**
	 * Les autres exercices de la structure, avec leurs saisies de la 2079-BIO et de la 2069-RCI, que lit
	 * CreditLib::compute() pour l'année du crédit, la certification HVE déjà demandée et les crédits des années
	 * précédentes.
	 */
	public static function getCreditHistory(\financialYear\FinancialYear $eFinancialYear): array {

		$cFinancialYear = \financialYear\FinancialYear::model()
			->select(['id', 'startDate', 'endDate', 'legalCategory', 'associates'])
			->whereId('!=', $eFinancialYear)
			->getCollection();

		if($cFinancialYear->empty()) {
			return [];
		}

		$cEntry = Entry::model()
			->select(['financialYear', 'code', 'value', 'text', 'computed', 'computedText'])
			->whereFinancialYear('IN', $cFinancialYear)
			->whereCode('IN', array_keys(CreditLib::CASES))
			->getCollection();

		$entries = [];

		foreach($cEntry as $eEntry) {
			$entries[$eEntry['financialYear']['id']][$eEntry['code']] = $eEntry->extracts(['value', 'text', 'computed', 'computedText']);
		}

		$history = [];

		foreach($cFinancialYear as $eFinancialYearOther) {
			$history[] = [
				'endDate' => $eFinancialYearOther['endDate'],
				'period' => CreditLib::getPeriod($eFinancialYearOther['startDate'], $eFinancialYearOther['endDate']),
				'isGaec' => $eFinancialYearOther->isGaec(),
				'associates' => $eFinancialYearOther['associates'],
				'entries' => $entries[$eFinancialYearOther['id']] ?? [],
			];
		}

		return $history;

	}

	private static function getByCode(\financialYear\FinancialYear $eFinancialYear, string $code): array {

		return Entry::model()
			->select(['id', 'key', 'value'])
			->whereFinancialYear($eFinancialYear)
			->whereCode($code)
			->getCollection()
			->getColumn('value', 'key');

	}

	public static function saveCase(Entry $e, int|string|null $computed): void {

		$e->expects(['financialYear', 'code']);

		$isText = self::isText($e['code']);

		$e['key'] = NULL;
		$e['associate'] = new Associate();
		$e['label'] = NULL;

		if($isText) {
			$e['value'] = NULL;
			$e['workforce'] = NULL;
			$e['computed'] = NULL;
			$e['computedText'] = self::isPrecomputed($e['code']) ? $computed : NULL;
		} else if(in_array($e['code'], ResultLib::WORKFORCES, TRUE)) {
			$e['value'] = NULL;
			$e['text'] = NULL;
			$e['computed'] = NULL;
			$e['computedText'] = NULL;
		} else {
			$e['workforce'] = NULL;
			$e['text'] = NULL;
			$e['computed'] = self::isPrecomputed($e['code']) ? $computed : NULL;
			$e['computedText'] = NULL;
		}

		// Y7 : saisir FS vide FT, et l'inverse, dans la même transaction pour que les deux ne coexistent jamais
		$opposite = ResultLib::getOpposite($e['code']);

		// Un 0 saisi en FS ou en FT déclare un résultat nul (R112) : il satisfait le contrôle 012 et vide l'autre
		// case, ce qu'aucun calcul absent ne fait, donc il reste une saisie. De même dans les cases de ZERO_ENTERED
		if(self::isEqualToComputed($e, (self::isPrecomputed($e['code']) and $opposite === NULL and in_array($e['code'], self::ZERO_ENTERED, TRUE) === FALSE) ? 0 : NULL)) {
			self::reset($e['financialYear'], $e['code']);
			return;
		}

		Entry::model()->beginTransaction();

			self::save($e);

			if($opposite !== NULL) {
				self::reset($e['financialYear'], $opposite);
			}

		Entry::model()->commit();

	}

	public static function saveLine(Entry $e, ?int $computed): void {

		$e->expects(['financialYear', 'code', 'key', 'value']);

		$e['associate'] = new Associate();
		$e['label'] = NULL;
		$e['workforce'] = NULL;
		$e['text'] = NULL;
		$e['computed'] = $computed;
		$e['computedText'] = NULL;

		if(self::isEqualToComputed($e, array_key_exists($e['code'], self::getLineGroups()) ? 0 : NULL)) {
			self::reset($e['financialYear'], $e['code'], $e['key']);
			return;
		}

		self::save($e);

	}

	/**
	 * Une ligne à clé qui porte un texte et non un montant, comme la date d'acquisition de titres cédés (I11).
	 */
	public static function saveLineText(Entry $e): void {

		$e->expects(['financialYear', 'code', 'key', 'text']);

		$e['associate'] = new Associate();
		$e['label'] = NULL;
		$e['value'] = NULL;
		$e['workforce'] = NULL;
		$e['computed'] = NULL;
		$e['computedText'] = NULL;

		self::save($e);

	}

	public static function saveShare(Entry $e, ?int $computed): void {

		$e->expects(['financialYear', 'associate', 'code', 'value']);

		$e['key'] = NULL;
		$e['label'] = NULL;
		$e['workforce'] = NULL;
		$e['text'] = NULL;
		$e['computed'] = $computed;
		$e['computedText'] = NULL;

		if(self::isEqualToComputed($e, ShareLib::CODES[$e['code']] === ResultLib::PRECOMPUTED ? 0 : NULL)) {
			self::reset($e['financialYear'], $e['code'], NULL, $e['associate']);
			return;
		}

		self::save($e);

	}

	/**
	 * Un montant du cadre H de la 2065 bis pour un associé : une saisie, sans calcul à garder.
	 */
	public static function savePartner(Entry $e): void {

		$e->expects(['financialYear', 'associate', 'code', 'value']);

		$e['key'] = NULL;
		$e['label'] = NULL;
		$e['workforce'] = NULL;
		$e['text'] = NULL;
		$e['computed'] = NULL;
		$e['computedText'] = NULL;

		self::save($e);

	}

	/**
	 * Saisir dans une case, une ligne ou une part pré-calculée la valeur même du calcul revient à « Revenir au
	 * calcul » : l'utilisateur qui tape le chiffre affiché attend que rien ne change, et une saisie gardée
	 * s'afficherait barrée devant la même valeur, puis resterait figée si le calcul bougeait ensuite. Un
	 * calcul absent s'affiche 0 (R67), donc un 0 saisi y revient aussi au calcul.
	 *
	 * @param ?int $absent Ce que vaut un calcul absent : 0 pour ce qui est pré-calculé, NULL pour ce qui ne l'est pas
	 */
	private static function isEqualToComputed(Entry $e, ?int $absent): bool {

		if($e['computedText'] !== NULL) {
			return ($e['text'] === $e['computedText']);
		}

		return (
			$e['value'] !== NULL and
			$e['value'] === ($e['computed'] ?? $absent)
		);

	}

	public static function reset(\financialYear\FinancialYear $eFinancialYear, string $code, ?string $key = NULL, Associate $eAssociate = new Associate()): void {

		$eEntry = self::getExisting($eFinancialYear, $code, $key, $eAssociate);

		if($eEntry->notEmpty()) {
			self::delete($eEntry);
		}

	}

	public static function deleteByAssociate(Associate $eAssociate): void {

		$cEntry = Entry::model()
			->select(['id'])
			->whereFinancialYear($eAssociate['financialYear'])
			->whereAssociate($eAssociate)
			->getCollection();

		foreach($cEntry as $eEntry) {
			self::delete($eEntry);
		}

	}

	public static function create(Entry $e): void {

		$e['key'] = NULL;
		$e['computed'] = NULL;

		parent::create($e);

	}

	public static function update(Entry $e, array $properties): void {

		$e['updatedAt'] = new \Sql('NOW()');
		$e['updatedBy'] = \user\ConnectionLib::getOnline();

		parent::update($e, array_merge($properties, ['updatedAt', 'updatedBy']));

	}

	private static function save(Entry $e): void {

		$eEntryExisting = self::getExisting($e['financialYear'], $e['code'], $e['key'], $e['associate']);

		if($eEntryExisting->empty()) {
			parent::create($e);
		} else {
			$e['id'] = $eEntryExisting['id'];
			self::update($e, ['value', 'workforce', 'text', 'computed', 'computedText']);
		}

	}

	// Une ligne libre porte un libellé et jamais de clé, une part d'associé porte son associé : ni l'une ni
	// l'autre ne remplace une case ou une ligne pré-calculée
	private static function getExisting(\financialYear\FinancialYear $eFinancialYear, string $code, ?string $key, Associate $eAssociate): Entry {

		return Entry::model()
			->select(['id'])
			->whereFinancialYear($eFinancialYear)
			->whereCode($code)
			->whereKey($key)
			->whereAssociate($eAssociate->empty() ? NULL : $eAssociate)
			->whereLabel(NULL)
			->get();

	}

	private static function isLine(Entry $e): bool {
		return ($e['key'] !== NULL or $e['label'] !== NULL);
	}

	private static function isPrecomputed(string $code): bool {

		// 982 ne se pré-calcule que depuis une 2033 déposée pour l'exercice précédent, et garde alors le calcul de sa
		// saisie comme toute case pré-calculée : sans elle, l'appelant n'en passe aucun
		if(
			array_key_exists($code, Form2139_2026Lib::PRECOMPUTED) or
			in_array($code, TaxReturnLib::getPrecomputed2033(), TRUE) or
			$code === Form2033_2026Lib::DEFICIT_PREVIOUS or
			$code === CorporateTaxLib::PAID or
			$code === CreditLib::RECEIPTS or
			in_array($code, Form2143_2026Lib::getResultPrecomputed(), TRUE) or
			in_array($code, Form2143_2026Lib::getDetailsPrecomputed(), TRUE)
		) {
			return TRUE;
		}

		if(DeclarationLib::isCase($code)) {
			$nature = DeclarationLib::getNature($code);
		} else if(Form2065_2026Lib::isCase($code)) {
			$nature = Form2065_2026Lib::getNature($code);
		} else if(Form2143_2026Lib::isDeclarationCase($code)) {
			$nature = Form2143_2026Lib::getDeclarationNature($code);
		} else {
			$nature = ResultLib::getNature($code);
		}

		return $nature === ResultLib::PRECOMPUTED;

	}

	private static function getValue(Entry $e): int|float|null {

		if(in_array($e['code'], ResultLib::WORKFORCES, TRUE)) {
			return $e['workforce'];
		}

		return $e['value'];

	}

}
?>
