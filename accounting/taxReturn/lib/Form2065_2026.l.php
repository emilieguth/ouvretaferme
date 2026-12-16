<?php
namespace taxReturn;

/**
 * La déclaration 2065-SD et son annexe 2065 bis-SD, millésime 2026, qui accompagnent les tableaux 2033 d'un
 * exercice à l'impôt sur les sociétés (« servis par toutes les sociétés et personnes morales passibles de l'impôt
 * sur les sociétés », notice de la 2065). Planche validée le 29/10/2026.
 *
 * Le formulaire ne numérote pas ses cases : chacune reçoit ici un code préfixé `2065-` ou `2065bis-`, qui ne
 * ressemble à aucun code du 2033, pour s'enregistrer dans Entry et se saisir comme une case de la page 1 de la
 * 2139, avec ses natures et ses sortes (DeclarationLib). Aucune case n'est réclamée : la 2065 se remplit depuis ce
 * que la comptabilité sait, et ce qu'elle ne sait pas ne concerne qu'une partie des sociétés.
 *
 * Le calcul est pur : il reçoit l'identité, les soldes, les cases du 2033, l'impôt sur les sociétés et les saisies,
 * et ne lit rien en base (Form2065.t.php).
 */
class Form2065_2026Lib {

	// Cadre A
	const NAME = '2065-name';
	const ADDRESS = '2065-address';
	const OLD_ADDRESS = '2065-oldAddress';
	const EMAIL = '2065-email';
	const SIRET = '2065-siret';
	const START = '2065-start';
	const END = '2065-end';
	const SIMPLIFIED = '2065-simplified';

	// Cadre B
	const ACTIVITY = '2065-activity';
	const ACTIVITY_CHANGE = '2065-activityChange';

	// Cadre C1, le résultat fiscal ventilé entre les taux, puis C2, C3 et C4
	const NORMAL_BASE = '2065-C1-normal';
	const REDUCED_BASE = '2065-C1-reduced';
	const DEFICIT = '2065-C1-deficit';
	const LONG_GAIN_ZERO = '2065-C2-zero';
	const ALLOWANCES = '2065-C3';
	const OVERSEAS = '2065-C4';

	// Cadre E, puis le cadre F de la comptabilité informatisée, le second cadre F du Cerfa
	const RENTAL = '2065-E';
	const COMPUTERIZED = '2065-computerized';

	// 2065 bis, cadre G
	const DISTRIBUTED = '2065bis-G-a';
	const DISTRIBUTED_BRANCH = '2065bis-G-b';
	const DISTRIBUTED_ANONYMOUS = '2065bis-G-c';
	const LOANS = '2065bis-G-d';
	const DISTRIBUTED_OTHER = '2065bis-G-e';
	const DISTRIBUTED_TOTAL = '2065bis-G-total';
	const ELIGIBLE = '2065bis-G-i';
	const NOT_ELIGIBLE = '2065bis-G-j';

	// 2065 bis, cadres I et J
	const OWNER = '2065bis-I-owner';
	const ESTABLISHMENTS = '2065bis-I-others';
	const SALARIES = '2065bis-J-a';
	const FEES = '2065bis-J-b';

	/**
	 * Le cadre H : par associé, les traitements et indemnités, les indemnités forfaitaires de frais et les
	 * remboursements de frais, qui s'enregistrent dans Entry avec leur associé.
	 */
	const PARTNER_SALARY = '2065bis-H-salary';
	const PARTNER_FLAT = '2065bis-H-flat';
	const PARTNER_REFUND = '2065bis-H-refund';

	const PARTNER_CODES = [self::PARTNER_SALARY, self::PARTNER_FLAT, self::PARTNER_REFUND];

	/**
	 * Les cases et leur sorte. L'identité se pré-calcule depuis la structure et se corrige, sauf le SIRET, l'ancienne
	 * adresse, que l'EDI découpe depuis l'adresse figée et non depuis la case, et les dates de l'exercice, qui se
	 * recopient ; le régime simplifié et la comptabilité tenue par le produit valent oui pour toute liasse 2033 ; le
	 * résultat se recopie du 2033 et de l'impôt calculé ; les salaires se pré-calculent depuis la comptabilité et se
	 * corrigent, la DSN faisant foi (notice, cadre J) ; le reste se saisit.
	 */
	const CASES = [
		self::NAME => [ResultLib::PRECOMPUTED, DeclarationLib::TEXT],
		self::ADDRESS => [ResultLib::PRECOMPUTED, DeclarationLib::TEXT],
		self::OLD_ADDRESS => [ResultLib::COPIED, DeclarationLib::TEXT],
		self::EMAIL => [ResultLib::PRECOMPUTED, DeclarationLib::TEXT],
		self::SIRET => [ResultLib::COPIED, DeclarationLib::TEXT],
		self::START => [ResultLib::COPIED, DeclarationLib::DATE],
		self::END => [ResultLib::COPIED, DeclarationLib::DATE],
		self::SIMPLIFIED => [ResultLib::COPIED, DeclarationLib::YES_NO],
		self::ACTIVITY => [ResultLib::ENTRY, DeclarationLib::TEXT],
		self::ACTIVITY_CHANGE => [ResultLib::ENTRY, DeclarationLib::CHECK],
		self::NORMAL_BASE => [ResultLib::COPIED, DeclarationLib::AMOUNT],
		self::REDUCED_BASE => [ResultLib::COPIED, DeclarationLib::AMOUNT],
		self::DEFICIT => [ResultLib::COPIED, DeclarationLib::AMOUNT],
		self::LONG_GAIN_ZERO => [ResultLib::COPIED, DeclarationLib::AMOUNT],
		self::ALLOWANCES => [ResultLib::COPIED, DeclarationLib::AMOUNT],
		self::OVERSEAS => [ResultLib::ENTRY, DeclarationLib::CHECK],
		self::RENTAL => [ResultLib::ENTRY, DeclarationLib::AMOUNT],
		self::COMPUTERIZED => [ResultLib::COPIED, DeclarationLib::YES_NO],
		self::DISTRIBUTED => [ResultLib::ENTRY, DeclarationLib::AMOUNT],
		self::DISTRIBUTED_BRANCH => [ResultLib::ENTRY, DeclarationLib::AMOUNT],
		self::DISTRIBUTED_ANONYMOUS => [ResultLib::ENTRY, DeclarationLib::AMOUNT],
		self::LOANS => [ResultLib::ENTRY, DeclarationLib::AMOUNT],
		self::DISTRIBUTED_OTHER => [ResultLib::ENTRY, DeclarationLib::AMOUNT],
		self::DISTRIBUTED_TOTAL => [ResultLib::COPIED, DeclarationLib::AMOUNT],
		self::ELIGIBLE => [ResultLib::ENTRY, DeclarationLib::AMOUNT],
		self::NOT_ELIGIBLE => [ResultLib::ENTRY, DeclarationLib::AMOUNT],
		self::OWNER => [ResultLib::ENTRY, DeclarationLib::TEXT],
		self::ESTABLISHMENTS => [ResultLib::ENTRY, DeclarationLib::TEXT],
		self::SALARIES => [ResultLib::PRECOMPUTED, DeclarationLib::AMOUNT],
		self::FEES => [ResultLib::ENTRY, DeclarationLib::AMOUNT],
	];

	/**
	 * Le total du cadre G additionne les distributions, pas leur ventilation au regard de l'abattement de 40 %, qui
	 * en est un « dont » (notice, cadre G).
	 */
	const DISTRIBUTIONS = [self::DISTRIBUTED, self::DISTRIBUTED_BRANCH, self::DISTRIBUTED_ANONYMOUS, self::LOANS, self::DISTRIBUTED_OTHER];

	/**
	 * Les cases que fait varier la saisie d'une case de la 2065.
	 */
	const DEPENDENTS = [
		self::DISTRIBUTED => [self::DISTRIBUTED_TOTAL],
		self::DISTRIBUTED_BRANCH => [self::DISTRIBUTED_TOTAL],
		self::DISTRIBUTED_ANONYMOUS => [self::DISTRIBUTED_TOTAL],
		self::LOANS => [self::DISTRIBUTED_TOTAL],
		self::DISTRIBUTED_OTHER => [self::DISTRIBUTED_TOTAL],
	];

	/**
	 * Le cadre C1, que fait varier tout geste sur le résultat du 2033 ou sur les associés, qui décident du taux réduit.
	 */
	const RESULT = [self::NORMAL_BASE, self::REDUCED_BASE, self::DEFICIT];

	/**
	 * Les salaires bruts du cadre J, depuis les comptes de rémunération du personnel.
	 */
	const SALARIES_ACCOUNT = '641';

	/**
	 * Le cadre H ne vise que les SARL, les EURL à l'impôt sur les sociétés, les SCA, les SNC, les SCS, les sociétés
	 * créées de fait et les SEP qui ont opté pour l'impôt sur les sociétés (notice de la 2065 bis, cadre H), ni
	 * l'EARL, ni la SCEA, ni le GAEC. Parmi les catégories juridiques que propose l'exercice
	 * (StructureSetting::CATEGORIES_JURIDIQUES), la société créée de fait, la SEP et la famille des SARL y entrent :
	 * la 2065 n'étant produite qu'à l'impôt sur les sociétés, l'option des deux premières est acquise.
	 */
	const PARTNERS_LEGAL_CATEGORIES = [2200, 2300, 5410];

	/**
	 * Le nombre de parts sociales de l'associé (CG), que la 2065 bis ne demande qu'aux SARL et aux EURL
	 * (article 48 de l'annexe III au CGI), quand le cadre H entier vise aussi la société créée de fait et la SEP
	 * (PARTNERS_LEGAL_CATEGORIES). L'EURL n'a pas de catégorie à elle : l'annuaire la range dans la famille des SARL,
	 * que la structure ramène à la seule catégorie SARL (StructureLib::matchLegalCategory()).
	 */
	const SHARES_LEGAL_CATEGORIES = [\structure\StructureSetting::CATEGORIE_JURIDIQUE_SARL];

	/**
	 * L'EDI-TDFC de la 2065 et de la 2065 bis (dictionnaire des données 2026, fixture dictionnaire2065-2033.tsv). Le
	 * cadre A ne part pas sous un code de la 2065 : la désignation, le SIRET, l'exercice et le régime sont ceux du
	 * F-IDENTIF, et l'adresse du siège (AC) reprend la sienne. L'ancienne adresse (AK) part découpée depuis l'adresse figée
	 * de l'exercice précédent (TaxReturnLib::getOldAddress()). Le cadre H part par associé, une ligne chacun.
	 */
	const EDI_HEAD_OFFICE = '2065-headOffice';
	const EDI_OLD_ADDRESS = '2065-oldAddressNad';
	const EDI_PARTNER = '2065bis-H-partner';
	const EDI_PARTNER_SHARES = '2065bis-H-shares';
	const EDI_PARTNER_YEAR = '2065bis-H-year';

	const EDI_CODES = [
		'2065' => [
			self::EDI_HEAD_OFFICE => ['AC', 'NAD', 11694],
			self::EDI_OLD_ADDRESS => ['AK', 'NAD', 11700],
			self::ACTIVITY => ['AQ', 'FTX', 11707, 2],
			self::ACTIVITY_CHANGE => ['AP', 'CCI', 11706, 'TBX'],
			self::NORMAL_BASE => ['HA', 'MOA', 11747],
			self::REDUCED_BASE => ['LC', 'MOA', 11751],
			self::DEFICIT => ['AT', 'MOA', 11709],
			self::LONG_GAIN_ZERO => ['LN', 'MOA', 11753],
			// Signé : un montant négatif part en valeur absolue sous le statut 65, et LV reste vide
			self::ALLOWANCES => ['BB', 'MOA', 11712],
			self::OVERSEAS => ['PF', 'CCI', 11775, 'TBX'],
			self::RENTAL => ['JA', 'MOA', 11750],
			self::COMPUTERIZED => ['AH', 'CCI', 11778, 'TON'],
		],
		'2065BIS' => [
			self::DISTRIBUTED => ['AA', 'MOA', 17600],
			self::DISTRIBUTED_BRANCH => ['AB', 'MOA', 17601],
			self::DISTRIBUTED_ANONYMOUS => ['AC', 'MOA', 17602],
			self::LOANS => ['AD', 'MOA', 17603],
			self::DISTRIBUTED_OTHER => ['AE', 'MOA', 17604],
			self::DISTRIBUTED_TOTAL => ['AJ', 'MOA', 17605],
			self::ELIGIBLE => ['AK', 'MOA', 17606],
			self::NOT_ELIGIBLE => ['AL', 'MOA', 17607],
			self::EDI_PARTNER => ['CA', 'NAD', 17609],
			self::EDI_PARTNER_SHARES => ['CG', 'QTY', 17618],
			self::EDI_PARTNER_YEAR => ['CH', 'DTM', 17619, '602'],
			self::PARTNER_SALARY => ['CJ', 'MOA', 17620],
			// Les frais professionnels, catégorie résiduelle du cadre H, et non ceux de représentation (CK, CL)
			self::PARTNER_FLAT => ['CM', 'MOA', 17623],
			self::PARTNER_REFUND => ['CN', 'MOA', 17624],
			self::SALARIES => ['CX', 'MOA', 17638],
			self::FEES => ['CY', 'MOA', 17639],
		],
	];

	/**
	 * Les autres distributions (AE) se répètent par libellé au dictionnaire : elles partent sur une seule ligne, sans
	 * leur libellé (BE), que la 2065 bis ne saisit pas. Le cadre H se répète par associé : une ligne par associé servi,
	 * qui porte sa désignation (CA), ses parts (CG), l'année des sommes (CH) et les sommes elles-mêmes (CJ, CM, CN).
	 */
	const EDI_LINES = [
		'2065BIS' => ['AE', 'CA', 'CG', 'CH', 'CJ', 'CM', 'CN'],
	];

	const EDI_EMPTY_CODES = [
		'2065BIS' => 'CP',
	];

	/**
	 * Le bénéfice au taux normal et le déficit partent toujours, nuls compris : ils matérialisent le résultat que le
	 * contrôle 012 de l'EDI-TDFC exige de toute 2065 (vol. IV TDFC, l. 7688-7712).
	 */
	const EDI_ZERO = [
		'2065' => [self::NORMAL_BASE, self::DEFICIT],
	];

	/**
	 * La 2065 n'a pas de zéro qui ne part que seul : ses deux cases de résultat partent toujours (EDI_ZERO).
	 */
	const EDI_ZERO_ALONE = [];

	const EDI_IGNORED = [
		'2065' => [
			self::NAME => 'la désignation du déclarant part au F-IDENTIF (AA)',
			self::ADDRESS => 'l\'adresse du siège part découpée, celle du F-IDENTIF (EDI_HEAD_OFFICE), et non ce texte',
			self::OLD_ADDRESS => 'l\'ancienne adresse part découpée depuis l\'adresse figée (EDI_OLD_ADDRESS), et non ce texte',
			self::EMAIL => 'aucune donnée de la 2065 ni du F-IDENTIF ne porte le courriel',
			self::SIRET => 'le SIREN du déclarant part au F-IDENTIF (AA)',
			self::START => 'le début de l\'exercice part au F-IDENTIF (CA)',
			self::END => 'la fin de l\'exercice part au F-IDENTIF (CB)',
			self::SIMPLIFIED => 'le régime part au F-IDENTIF (BB)',
		],
		'2065BIS' => [
			self::OWNER => 'le propriétaire du fonds (CV) est une adresse, que la 2065 bis saisit en texte libre',
			self::ESTABLISHMENTS => 'les autres établissements (CW) sont des adresses, que la 2065 bis saisit en texte libre',
		],
	];

	/**
	 * La liste des données de la 2065 dont le contrôle 012 de l'EDI-TDFC exige au moins une (vol. IV TDFC, l. 7688-7712).
	 */
	const EDI_RESULT_CODES = ['AT', 'AX', 'HA', 'JA', 'LL', 'LQ', 'LW', 'MA', 'HD', 'LC', 'LN', 'LT', 'LX', 'AL', 'AU', 'BB', 'HJ', 'LV', 'LY', 'BY', 'BD', 'BT'];

	/**
	 * La 2065 et la 2065 bis d'un exercice.
	 *
	 * @param array $identity Ce que le cadre A lit de la structure et de l'exercice : `name`, `address`, `oldAddress`, `email`, `siret`, `startDate`, `endDate`
	 * @param array $balances Le solde de chaque numéro de compte de l'exercice, débit moins crédit
	 * @param array $values La valeur de chaque case du 2033, saisies et cadre III du 2033-C compris
	 * @param array $corporateTax L'impôt de l'exercice (CorporateTaxLib::compute())
	 * @param int|null $legalCategory La catégorie juridique de l'exercice
	 * @param \Collection $cAssociate Les associés de l'exercice, dans l'ordre de la liste
	 * @param array $entries Les saisies de la 2065, par code (EntryLib::getByFinancialYear())
	 * @param array $shares Les saisies par associé, par associé puis par code (EntryLib::getByFinancialYear())
	 */
	public static function compute(array $identity, array $balances, array $values, array $corporateTax, ?int $legalCategory, \Collection $cAssociate, array $entries, array $shares): array {

		$cases = [];

		foreach(self::CASES as $code => [$nature, $kind]) {

			if($nature === ResultLib::ENTRY) {
				$cases[$code] = DeclarationLib::getEnteredCase($kind, $entries[$code] ?? NULL, TRUE);
			}

		}

		$cases[self::NAME] = DeclarationLib::getPrecomputedCase(DeclarationLib::TEXT, $identity['name'], $entries[self::NAME] ?? NULL);
		$cases[self::ADDRESS] = DeclarationLib::getPrecomputedCase(DeclarationLib::TEXT, $identity['address'], $entries[self::ADDRESS] ?? NULL);
		$cases[self::OLD_ADDRESS] = self::getOldAddressCase($identity['oldAddress']);
		$cases[self::EMAIL] = DeclarationLib::getPrecomputedCase(DeclarationLib::TEXT, $identity['email'], $entries[self::EMAIL] ?? NULL);
		$cases[self::SIRET] = self::copied($identity['siret']);
		$cases[self::START] = self::copied($identity['startDate']);
		$cases[self::END] = self::copied($identity['endDate']);

		// La 2033 est la liasse du régime simplifié, et elle se prépare dans le produit (notice, cadre A et second cadre F)
		$cases[self::SIMPLIFIED] = self::copied(1);
		$cases[self::COMPUTERIZED] = self::copied(1);

		// Le résultat fiscal se ventile entre les taux de l'impôt calculé, et reste vide quand l'impôt ne se calcule pas,
		// le partage n'étant alors pas connu ; le déficit se reporte de la ligne 372 (notice, cadre C1)
		$cases[self::NORMAL_BASE] = self::copied(self::getAmount($corporateTax['cases'], CorporateTaxLib::NORMAL_BASE));
		$cases[self::REDUCED_BASE] = self::copied(self::getAmount($corporateTax['cases'], CorporateTaxLib::REDUCED_BASE));
		$cases[self::DEFICIT] = self::copied(self::getAmount($values, Form2033_2026Lib::LOSS));

		// Les plus-values à long terme à 0 % sont celles des titres de participation, colonne 8 du cadre III du 2033-C ;
		// le total des abattements et exonérations est celui de la ligne 342, qui ne se retranche pas une seconde fois
		// de C1 et C2 (notice, cadres C2 et C3). Une moins-value nette n'est pas une plus-value imposable, elle se
		// réintègre en 330 (FixedAsset2033Lib::getPrecomputed())
		$longGain = self::getAmount($values, Form2033_2026Lib::DISPOSAL_GRAND_TOTALS['long0']);
		$cases[self::LONG_GAIN_ZERO] = self::copied(($longGain === NULL) ? NULL : max($longGain, 0));
		$cases[self::ALLOWANCES] = self::copied(self::getAmount($values, Form2033_2026Lib::ALLOWANCES));

		$distributed = array_map(fn(string $code) => $cases[$code]['value'], self::DISTRIBUTIONS);
		$cases[self::DISTRIBUTED_TOTAL] = self::copied(array_filter($distributed, fn($value) => $value !== NULL) === [] ? NULL : array_sum($distributed));

		$cases[self::SALARIES] = DeclarationLib::getPrecomputedCase(DeclarationLib::AMOUNT, self::getSalaries($balances), $entries[self::SALARIES] ?? NULL);

		$partners = [];

		foreach($cAssociate as $eAssociate) {

			foreach(self::PARTNER_CODES as $code) {
				$partners[$eAssociate['id']][$code] = DeclarationLib::getEnteredCase(DeclarationLib::AMOUNT, $shares[$eAssociate['id']][$code] ?? NULL, TRUE);
			}

		}

		return [
			'cases' => $cases,
			'partners' => $partners,
			// DeclarationUi range ici les cases qu'il ne montre pas, et la 2065 les montre toutes
			'hidden' => [],
			'corporateTaxReasons' => $corporateTax['reasons'],
			'isPartners' => in_array($legalCategory, self::PARTNERS_LEGAL_CATEGORIES, TRUE),
		];

	}

	public static function isCase(string $code): bool {
		return array_key_exists($code, self::CASES);
	}

	/**
	 * Une case qui se saisit : ni ce que la liasse recopie de l'exercice, du 2033 et de l'impôt, ni le total du cadre G.
	 */
	public static function isEditable(string $code): bool {
		return (self::isCase($code) and self::getNature($code) !== ResultLib::COPIED);
	}

	public static function getNature(string $code): string {
		return self::CASES[$code][0];
	}

	public static function getKind(string $code): string {
		return self::CASES[$code][1];
	}

	public static function isText(string $code): bool {
		return (self::isCase($code) and DeclarationLib::isTextKind(self::getKind($code)));
	}

	public static function isSwitch(string $code): bool {
		return (self::isCase($code) and in_array(self::getKind($code), [DeclarationLib::CHECK, DeclarationLib::YES_NO], TRUE));
	}

	/**
	 * Les cases de la 2065 à rendre après la saisie de l'une d'elles.
	 */
	public static function getDependents(string $code): array {
		return array_merge([$code], self::DEPENDENTS[$code] ?? []);
	}

	/**
	 * Les cases recopiées dont la valeur diffère entre deux calculs de la 2065, à rendre quand une saisie du 2033 ou
	 * un associé fait varier le résultat ou l'impôt.
	 */
	public static function getChanged(array $form2065Before, array $form2065After): array {

		$codes = [];

		foreach($form2065After['cases'] as $code => $case) {

			if($form2065Before['cases'][$code]['value'] !== $case['value']) {
				$codes[] = $code;
			}

		}

		return $codes;

	}

	/**
	 * Les montants de la 2065 que compare un dépôt à la liasse d'aujourd'hui (R123) : tout ce qui n'est pas un texte.
	 */
	public static function getCaseValues(array $form2065): array {

		$values = [];

		foreach($form2065['cases'] as $code => $case) {

			if(self::isText($code) === FALSE) {
				$values[$code] = $case['value'];
			}

		}

		return $values;

	}

	/**
	 * Les valeurs de la 2065 et de la 2065 bis que l'EDI-TDFC transmet, textes compris, contrairement à
	 * getCaseValues(). Une case à cocher cochée part en X, la comptabilité informatisée en OUI ou NON. L'adresse du
	 * siège n'est pas dans la photo : l'appelant la reprend du F-IDENTIF.
	 *
	 * Le cadre H ne part que pour une catégorie qui le sert (`isPartners`), et pour un associé qui y porte au moins un
	 * montant : sa ligne est son rang parmi eux. Le nombre de parts n'y part que pour une SARL ou une EURL, et l'année
	 * des sommes versées est celle de la clôture.
	 *
	 * @param \Collection $cAssociate Les associés de l'exercice, indexés par id (AssociateLib::getByFinancialYear())
	 */
	public static function getEdiValues(array $form2065, ?int $legalCategory, \Collection $cAssociate, string $endDate): array {

		$values = [];

		foreach(['2065', '2065BIS'] as $form) {

			foreach(self::EDI_CODES[$form] as $key => [$code, $segment]) {

				if(self::isCase($key) === FALSE or in_array($code, self::EDI_LINES[$form] ?? [], TRUE)) {
					continue;
				}

				$value = $form2065['cases'][$key]['value'];

				$values[$form][$key] = match($segment) {
					'CCI' => self::getEdiSwitch($key, $value),
					'MOA', 'FTX' => $value,
				};

			}

		}

		$values['2065BIS'][self::DISTRIBUTED_OTHER] = [$form2065['cases'][self::DISTRIBUTED_OTHER]['value']];

		$lines = array_fill_keys([self::EDI_PARTNER, self::EDI_PARTNER_SHARES, self::EDI_PARTNER_YEAR, ...self::PARTNER_CODES], []);

		if($form2065['isPartners']) {

			foreach($form2065['partners'] as $associateId => $cases) {

				$amounts = array_map(fn(string $code) => $cases[$code]['value'], self::PARTNER_CODES);

				if(array_filter($amounts, fn(?int $amount) => $amount !== NULL and $amount !== 0) === []) {
					continue;
				}

				if($cAssociate->offsetExists($associateId) === FALSE) {
					throw new \Exception('Associate '.$associateId.' of the 2065 bis is not in the tax return');
				}

				$eAssociate = $cAssociate[$associateId];

				$lines[self::EDI_PARTNER][] = [
					'identifier' => NULL,
					'names' => [
						match($eAssociate['type']) {
							Associate::LEGAL => $eAssociate['legalName'],
							Associate::NATURAL => trim($eAssociate['lastName'].' '.$eAssociate['firstNames']),
						},
						TdfcLib::getQuality($eAssociate['quality']),
						TdfcLib::getTitle($eAssociate['title']),
					],
					'street1' => $eAssociate['street1'],
					'street2' => $eAssociate['street2'],
					'postcode' => $eAssociate['postcode'],
					'city' => $eAssociate['city'],
					'country' => $eAssociate['country'],
				];
				$lines[self::EDI_PARTNER_SHARES][] = in_array($legalCategory, self::SHARES_LEGAL_CATEGORIES, TRUE) ? $eAssociate['shares'] : NULL;
				$lines[self::EDI_PARTNER_YEAR][] = substr($endDate, 0, 4);

				foreach(self::PARTNER_CODES as $code) {
					$lines[$code][] = $cases[$code]['value'];
				}

			}

		}

		$values['2065BIS'] += $lines;

		return $values;

	}

	private static function getEdiSwitch(string $code, ?int $value): ?string {

		if($code === self::COMPUTERIZED) {

			return match($value) {
				1 => 'OUI',
				0 => 'NON',
				NULL => NULL,
			};

		}

		return ($value === 1) ? 'X' : NULL;

	}

	/**
	 * Le brut des comptes 641, au débit : un solde créditeur ne fait aucun salaire.
	 */
	private static function getSalaries(array $balances): ?int {

		$salaries = 0.0;

		foreach($balances as $account => $balance) {

			if(str_starts_with((string)$account, self::SALARIES_ACCOUNT)) {
				$salaries += $balance;
			}

		}

		return ($salaries > 0) ? (int)round($salaries) : NULL;

	}

	/**
	 * Un montant recopié, à l'euro : le Cerfa laisse vide une case qui ne porte rien, et zéro n'y porte rien.
	 */
	private static function getAmount(array $values, string $code): ?int {

		$amount = ($values[$code] === NULL) ? 0 : (int)round($values[$code]);

		return ($amount === 0) ? NULL : $amount;

	}

	/**
	 * La case de l'ancienne adresse, recopiée de l'adresse figée de l'exercice précédent : la liasse la calcule
	 * (compute()), et la lecture d'une photo qui la précède la pose vide (DepositLib::getFromPhoto()).
	 */
	public static function getOldAddressCase(?string $oldAddress): array {
		return self::copied($oldAddress);
	}

	private static function copied(int|string|null $computed): array {

		return [
			'nature' => ResultLib::COPIED,
			'computed' => $computed,
			'value' => $computed,
			'isManual' => FALSE,
			'isToFill' => FALSE,
			'changed' => NULL,
			'entry' => NULL,
		];

	}

}
?>
