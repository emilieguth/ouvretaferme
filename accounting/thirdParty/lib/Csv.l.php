<?php
namespace thirdParty;

class CsvLib {

	const IMPORT_COLUMNS = [
		'name',
		'legal_name',
		'siret',
		'siren',
		'vat_number',
		'street_1',
		'street_2',
		'postcode',
		'city',
		'country',
		'contact_name',
		'contact_email',
		'contact_phone',
		'customer_account',
		'supplier_account',
	];

	const ACCOUNT_COLUMNS = [
		'customer_account' => 'customerAccountNumber',
		'supplier_account' => 'supplierAccountNumber',
	];

	public static function getKey(\structure\Structure $eStructure): string {
		return 'import-third-parties-'.$eStructure['id'];
	}

	public static function uploadThirdParties(\structure\Structure $eStructure): bool {

		return \main\CsvLib::upload(self::getKey($eStructure), function(array $csv) {

			if(in_array('name', $csv[0], TRUE) === FALSE) {
				\Fail::log('thirdParty\csvName');
				return NULL;
			}

			$import = self::convertThirdParties($csv);

			if($import['rows'] === []) {
				\Fail::log('thirdParty\csvEmpty');
				return NULL;
			}

			return $import;

		});

	}

	public static function convertThirdParties(array $csv): array {

		$head = array_shift($csv);

		$rows = [];

		foreach($csv as $values) {

			if(array_filter($values, fn(?string $value) => $value !== NULL and $value !== '') === []) {
				continue;
			}

			if(count($values) < count($head)) {
				$values = array_merge($values, array_fill(0, count($head) - count($values), ''));
			} else if(count($head) < count($values)) {
				$values = array_slice($values, 0, count($head));
			}

			$line = array_combine($head, $values) + array_fill_keys(self::IMPORT_COLUMNS, '');

			$row = [];

			// Un tableur laisse volontiers une espace autour d'une valeur, que la collation ne neutralise qu'en fin
			// de chaîne : rognée ici, une valeur se compare aux tiers existants comme build() l'enregistrera.
			foreach(self::IMPORT_COLUMNS as $column) {
				$value = trim($line[$column]);
				$row[$column] = ($value === '') ? NULL : $value;
			}

			$rows[] = $row;

		}

		return [
			'rows' => $rows,
			'columnsIgnored' => array_values(array_filter(array_diff($head, self::IMPORT_COLUMNS), fn(string $column) => $column !== '')),
		];

	}

	public static function resetThirdParties(\structure\Structure $eStructure): bool {

		return \Cache::redis()->delete(self::getKey($eStructure));

	}

	/**
	 * L'aperçu du fichier, recalculé à chaque affichage. Chaque ligne y reçoit un statut : `create` porte le
	 * tiers construit, `present` le tiers qui la reconnaît et qu'elle ne touchera pas, `error` ses erreurs.
	 * Une ligne en erreur n'empêche pas d'importer les autres.
	 */
	public static function getThirdParties(\structure\Structure $eStructure): ?array {

		$import = \Cache::redis()->get(self::getKey($eStructure));

		if($import === FALSE) {
			return NULL;
		}

		$rows = $import['rows'];

		$countries = [];
		foreach(\user\CountryLib::getAll() as $eCountry) {
			$countries[mb_strtolower($eCountry['name'])] = $eCountry;
		}

		$hasAccountNumbers = FALSE;

		foreach($rows as $key => $row) {

			$row['siret'] = ThirdParty::normalizeSiret($row['siret']);
			$row['siren'] = ThirdParty::normalizeSiret($row['siren']);
			$row['errors'] = [];

			if($row['name'] === NULL) {
				$row['errors'][] = 'nameMissing';
			}

			if($row['siret'] !== NULL and preg_match('/^[0-9]{14}$/', $row['siret']) !== 1) {
				$row['errors'][] = 'siretFormat';
			}

			if($row['siren'] === NULL) {

				if($row['siret'] !== NULL and $row['errors'] === []) {
					$row['siren'] = mb_substr($row['siret'], 0, 9);
				}

			} else if(preg_match('/^[0-9]{9}$/', $row['siren']) !== 1) {
				$row['errors'][] = 'sirenFormat';
			} else if($row['siret'] !== NULL and $row['errors'] === [] and str_starts_with($row['siret'], $row['siren']) === FALSE) {
				$row['errors'][] = 'sirenSiret';
			}

			$row['eCountry'] = new \user\Country();

			if($row['country'] !== NULL) {

				$lowerCountry = mb_strtolower($row['country']);

				if(isset($countries[$lowerCountry])) {
					$row['eCountry'] = $countries[$lowerCountry];
				} else {
					$row['errors'][] = 'countryUnknown';
				}

			}

			// La colonne garde la saisie, que l'écran montre sur une ligne en erreur ; la propriété porte le numéro
			// tel que build() l'attend.
			foreach(self::ACCOUNT_COLUMNS as $column => $property) {

				$row[$property] = NULL;

				if($row[$column] === NULL) {
					continue;
				}

				$hasAccountNumbers = TRUE;

				$row[$property] = self::shortenAccountNumber($row[$column], $property);

				if($row[$property] === NULL) {
					$row['errors'][] = $column.'Prefix';
				}

			}

			$rows[$key] = $row;

		}

		self::checkDuplicates($rows);
		self::fillPresent($rows);

		foreach($rows as $key => $row) {

			if($row['present'] !== NULL) {
				$rows[$key]['eThirdParty'] = new ThirdParty();
				continue;
			}

			$eThirdParty = new ThirdParty([
				'structure' => $eStructure,
			]);

			$l = new \PropertyList();

			// Le SIRET débarrassé de ses espaces, le SIREN déduit, le pays reconnu et le numéro de compte ramené
			// à sa fin passent par l'entrée de build(), qui relirait toute valeur posée sur l'élément
			$eThirdParty->build(ThirdPartyLib::getPropertiesCreate('import'), [
				'name' => $row['name'],
				'legalName' => $row['legal_name'],
				'siret' => $row['siret'],
				'siren' => $row['siren'],
				'vatNumber' => $row['vat_number'],
				'country' => $row['eCountry']->empty() ? NULL : $row['eCountry']['id'],
				'legalStreet1' => $row['street_1'],
				'legalStreet2' => $row['street_2'],
				'legalPostcode' => $row['postcode'],
				'legalCity' => $row['city'],
				'contactName' => $row['contact_name'],
				'contactEmail' => $row['contact_email'],
				'contactPhone' => $row['contact_phone'],
				'customerAccountNumber' => $row['customerAccountNumber'],
				'supplierAccountNumber' => $row['supplierAccountNumber'],
			], $l);

			$rows[$key]['errors'] = array_values(array_unique(array_merge($row['errors'], $l->getInvalidMessages())));
			$rows[$key]['eThirdParty'] = ($rows[$key]['errors'] === []) ? $eThirdParty : new ThirdParty();

		}

		$counts = ['create' => 0, 'present' => 0, 'error' => 0];

		foreach($rows as $key => $row) {

			if($row['present'] !== NULL) {
				$rows[$key]['status'] = 'present';
			} else if($row['errors'] !== []) {
				$rows[$key]['status'] = 'error';
			} else {
				$rows[$key]['status'] = 'create';
			}

			$counts[$rows[$key]['status']]++;

			// Une ligne en erreur montre ce que le fichier porte, les autres le numéro qui sera enregistré
			foreach(self::ACCOUNT_COLUMNS as $column => $property) {

				if($rows[$key]['status'] === 'error' or $row[$property] === NULL) {
					$rows[$key]['accountNumbers'][$property] = $row[$column];
				} else {
					$rows[$key]['accountNumbers'][$property] = ThirdParty::ACCOUNT_NUMBER_PREFIXES[$property].$row[$property];
				}

			}

		}

		return [
			'import' => $rows,
			'counts' => $counts,
			'columnsIgnored' => $import['columnsIgnored'],
			'accountsOutsideAccrual' => ($hasAccountNumbers and \financialYear\FinancialYearLib::getFirstOpenAccrual()->empty()),
		];

	}

	/**
	 * Le numéro tel que build() l'attend, sans son préfixe, qu'il ajoute. Une valeur qui commence par son
	 * préfixe est un numéro complet, et perd ce préfixe. Rendent NULL (décidé le 2026-11-08) une valeur qui
	 * commence par le préfixe de l'autre colonne, et une fin de numéro hors de ses bornes, préfixe seul
	 * compris : l'erreur de ligne nomme alors la colonne, ce que le message de build() ne ferait pas.
	 */
	public static function shortenAccountNumber(string $accountNumber, string $property): ?string {

		$prefix = ThirdParty::ACCOUNT_NUMBER_PREFIXES[$property];
		$accountNumber = mb_strtoupper(preg_replace('/\s+/u', '', $accountNumber));

		if(str_starts_with($accountNumber, $prefix)) {
			$accountNumber = mb_substr($accountNumber, mb_strlen($prefix));
		} else {

			foreach(ThirdParty::ACCOUNT_NUMBER_PREFIXES as $prefixOther) {

				if($prefixOther !== $prefix and str_starts_with($accountNumber, $prefixOther)) {
					return NULL;
				}

			}

		}

		[$suffixMin, $suffixMax] = ThirdParty::getAccountNumberSuffixRange($property);
		$length = mb_strlen($accountNumber);

		return ($length >= $suffixMin and $length <= $suffixMax) ? $accountNumber : NULL;

	}

	/**
	 * Deux lignes qui se heurteraient sur un index UNIQUE de la table sont toutes deux en erreur : le fichier
	 * ne dit pas laquelle garder.
	 */
	private static function checkDuplicates(array &$rows): void {

		$keys = [];

		foreach($rows as $key => $row) {

			$rows[$key]['duplicates'] = array_filter([
				'name' => ($row['name'] === NULL) ? NULL : self::getCollationKey($row['name']),
				'legalName' => ($row['legal_name'] === NULL) ? NULL : self::getCollationKey($row['legal_name']),
				'siret' => $row['siret'],
				'customerAccountNumber' => ($row['customerAccountNumber'] === NULL) ? NULL : ThirdParty::ACCOUNT_NUMBER_PREFIXES['customerAccountNumber'].$row['customerAccountNumber'],
				'supplierAccountNumber' => ($row['supplierAccountNumber'] === NULL) ? NULL : ThirdParty::ACCOUNT_NUMBER_PREFIXES['supplierAccountNumber'].$row['supplierAccountNumber'],
			], fn(?string $value) => $value !== NULL);

			foreach($rows[$key]['duplicates'] as $property => $value) {
				$keys[$property][$value] = ($keys[$property][$value] ?? 0) + 1;
			}

		}

		// Un numéro qui en commence un autre du fichier se confondrait avec lui dans la balance, comme face à la
		// base (ThirdParty::customerAccountNumber.extends) : les deux lignes sont en erreur, le fichier ne dit pas
		// laquelle garder. Un début de numéro est lui-même un numéro, donc pas plus court que la borne du schéma.
		$keysOverlapping = [];

		foreach(array_keys(ThirdParty::ACCOUNT_NUMBER_PREFIXES) as $property) {

			[$min] = ThirdParty::model()->getPropertyRange($property);

			foreach(array_keys($keys[$property] ?? []) as $accountNumber) {

				for($length = $min; $length < mb_strlen($accountNumber); $length++) {

					$accountNumberStart = mb_substr($accountNumber, 0, $length);

					if(isset($keys[$property][$accountNumberStart])) {
						$keysOverlapping[$property][$accountNumber] = TRUE;
						$keysOverlapping[$property][$accountNumberStart] = TRUE;
					}

				}

			}

		}

		foreach($rows as $key => $row) {

			foreach($row['duplicates'] as $property => $value) {

				if($keys[$property][$value] > 1) {
					$rows[$key]['errors'][] = $property.'Duplicate';
				}

				if(isset($keysOverlapping[$property][$value])) {
					$rows[$key]['errors'][] = $property.'Extends';
				}

			}

		}

	}

	/**
	 * Un tiers déjà présent est reconnu par son SIRET quand la ligne en porte un valide, sinon par son nom.
	 * Une ligne en double dans le fichier reste en erreur : elle n'a pas de tiers à qui se rattacher seule.
	 */
	private static function fillPresent(array &$rows): void {

		$sirets = [];
		$names = [];

		foreach($rows as $row) {

			if($row['siret'] !== NULL) {
				$sirets[] = $row['siret'];
			}

			if($row['name'] !== NULL) {
				$names[] = $row['name'];
			}

		}

		$conditions = [];

		if($sirets !== []) {
			$conditions[] = fn() => $this->whereSiret('IN', $sirets);
		}

		if($names !== []) {
			$conditions[] = fn() => $this->whereName('IN', $names);
		}

		$bySiret = [];
		$byName = [];

		if($conditions !== []) {

			$cThirdParty = ThirdParty::model()
				->select(['id', 'name', 'siret'])
				->or(...$conditions)
				->getCollection();

			foreach($cThirdParty as $eThirdParty) {

				if($eThirdParty['siret'] !== NULL) {
					$bySiret[$eThirdParty['siret']] = $eThirdParty;
				}

				$byName[self::getCollationKey($eThirdParty['name'])] = $eThirdParty;

			}

		}

		foreach($rows as $key => $row) {

			$rows[$key]['present'] = NULL;

			if(array_filter($row['errors'], fn(string $error) => str_ends_with($error, 'Duplicate')) !== []) {
				continue;
			}

			if(
				$row['siret'] !== NULL and
				in_array('siretFormat', $row['errors'], TRUE) === FALSE and
				isset($bySiret[$row['siret']])
			) {
				$rows[$key]['present'] = 'siret';
			} else if($row['name'] !== NULL and isset($byName[self::getCollationKey($row['name'])])) {
				$rows[$key]['present'] = 'name';
			}

			if($rows[$key]['present'] !== NULL) {
				$rows[$key]['errors'] = [];
			}

		}

	}

	/**
	 * Le nom et la raison sociale sont rangés sous la collation `general`, qui ne distingue ni la casse ni les
	 * accents : deux valeurs qu'elle confond se heurtent sur l'index UNIQUE.
	 */
	public static function getCollationKey(string $value): string {

		return mb_strtolower(preg_replace('/\p{Mn}/u', '', \Normalizer::normalize(trim($value), \Normalizer::FORM_D)));

	}

	/**
	 * Crée les tiers que l'aperçu a construits et rend le nombre de créations. La clé de l'aperçu est vidée
	 * avant la transaction : un second clic ne retrouve plus rien à créer. Sous verrou, un tiers apparu
	 * depuis l'aperçu, à l'écran ou par un autre import, est compté déjà présent au lieu de heurter un index
	 * UNIQUE.
	 */
	public static function importThirdParties(\structure\Structure $eStructure, array $rows): int {

		$cThirdParty = new \Collection();

		foreach($rows as $row) {

			if($row['status'] === 'create') {
				$cThirdParty[] = $row['eThirdParty'];
			}

		}

		if(self::resetThirdParties($eStructure) === FALSE or $cThirdParty->empty()) {
			return 0;
		}

		$cThirdPartyCreated = new \Collection();

		// Le fichier entre en entier ou pas du tout : l'aperçu promettait ces créations ensemble.
		ThirdParty::model()->beginTransaction();

		try {

			foreach($cThirdParty as $eThirdParty) {

				if(self::existsLocked($eThirdParty)) {
					continue;
				}

				ThirdPartyLib::create($eThirdParty, match: FALSE);

				\securing\LogLib::createByValues(\securing\LogSetting::EVENT_THIRD_PARTY_CREATE, $eThirdParty);

				$cThirdPartyCreated[] = $eThirdParty;

			}

		} catch(\Throwable $e) {
			ThirdParty::model()->rollBack();
			throw $e;
		}

		ThirdParty::model()->commit();

		// Après la transaction : les tiers sont acquis, et un rapprochement qui échoue n'en défait aucun
		if($cThirdPartyCreated->notEmpty() and $eStructure->conf(\structure\Feature::class)['hasAccounting']) {
			\proof\MatchLib::pushCreatedThirdParties($eStructure, $cThirdPartyCreated);
		}

		return $cThirdPartyCreated->count();

	}

	private static function existsLocked(ThirdParty $eThirdParty): bool {

		$conditions = [
			fn() => $this->whereName($eThirdParty['name']),
		];

		foreach(['legalName', 'siret', 'customerAccountNumber', 'supplierAccountNumber'] as $property) {

			if($eThirdParty[$property] !== NULL) {
				$conditions[] = fn() => $this->where($property, $eThirdParty[$property]);
			}

		}

		return ThirdParty::model()
			->select('id')
			->or(...$conditions)
			->option('for-update')
			->get()
			->notEmpty();

	}

}
?>
