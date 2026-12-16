<?php
namespace taxReturn;

/**
 * La page 1 de la 2139 (incrément 4 de la liasse fiscale) : l'identification du cadre A, la
 * récapitulation des éléments d'imposition du cadre B et le cadre C.
 *
 * Spécification validée le 26/09/2026 (R79 à R93, W1, W8 et W10), planche validée le même jour
 * (scènes p1 à p3).
 *
 * Le formulaire ne donne aucun code aux cases de la page 1 : chacune reçoit ici un code préfixé `D-`,
 * qui ne ressemble à aucun code du Cerfa, pour s'enregistrer comme les cases de la 2139-B
 * (Entry) et se saisir par le même mécanisme (R66 à R72).
 *
 * Les natures sont celles de ResultLib, et une quatrième se lit dans OPTIONAL : une case
 * saisie qui reste vide sans marque « à renseigner », parce qu'elle vise un régime qu'une structure
 * agricole n'a presque jamais (R90, W8, W10).
 *
 * Le calcul est pur : il reçoit la section B, les soldes, les totaux des cessions et les saisies, et ne
 * lit rien en base (Declaration.t.php).
 */
class DeclarationLib {

	const TEXT = 'text';
	const DATE = 'date';
	const AMOUNT = 'amount';
	const CHECK = 'check';
	const YES_NO = 'yesNo';
	// Une question sans réponse par défaut, que l'utilisateur tranche par oui ou non (R102)
	const ANSWER = 'answer';
	// Une valeur d'une liste fermée (CHOICES), que l'utilisateur choisit ou laisse vide (Y18)
	const CHOICE = 'choice';
	// Un pourcentage en points entiers, de 0 à 100, comme la part des recettes biologiques de la 2079-BIO
	const PERCENT = 'percent';

	// Cadre A
	const NAME = 'D-name';
	const ADDRESS = 'D-address';
	const SITE = 'D-site';
	const ACTIVITY = 'D-activity';
	const SIRET = 'D-siret';
	const START = 'D-start';
	const END = 'D-end';
	const DISPENSATION = 'D-dispensation';
	const PERIOD = 'D-period';
	const CESSATION = 'D-cessation';
	const CESSATION_DATE = 'D-cessationDate';

	/**
	 * Y18, 2139-SD cadre A : un exercice de création ou de cessation en cours d'année coche sa case, et une
	 * cessation en donne le motif et la date. Le motif reste vide pour une création.
	 */
	const CESSATION_ACTIVITY = 1;
	const CESSATION_DEATH = 2;

	/** Les valeurs admises de chaque case CHOICE. */
	const CHOICES = [
		self::CESSATION => [self::CESSATION_ACTIVITY, self::CESSATION_DEATH],
	];

	// Cadre B, lignes 1 à 6, colonne 1 (bénéfice) et colonne 2 (déficit)
	const RESULT_PROFIT = 'D-1-1';
	const RESULT_LOSS = 'D-1-2';
	const INCOME_GROSS = 'D-2a';
	const INCOME_COSTS = 'D-2b';
	const INCOME_NET = 'D-2c';
	const INCOME_TAXED = 'D-2d';
	const YOUNG_FARMER = 'D-3e';
	const DEP = 'D-3l';
	const TOTAL_PROFIT = 'D-4-1';
	const TOTAL_LOSS = 'D-4-2';
	const PROFIT = 'D-5g';
	const LOSS = 'D-5h';
	const SHORT_GAIN = 'D-5m';
	const SHORT_LOSS = 'D-5n';
	const DEFICIT = 'D-6k';

	// Cadre B, lignes 7 à 10
	const LONG_EXEMPT = 'D-7exempt';
	const LONG_EXEMPT_151 = 'D-7exempt151';
	const SHORT_EXEMPT = 'D-7short';
	const LONG_DEFERRED = 'D-7deferred';
	const LONG_GAIN = 'D-7long';
	const LONG_DEDUCTION = 'D-7deduction';
	const LONG_NET = 'D-7net';
	const INDIVIDUAL_GAIN = 'D-7individual';
	const INDIVIDUAL_DEDUCTION = 'D-7individualDeduction';
	const INDIVIDUAL_NET = 'D-7individualNet';
	const PATENTS = 'D-7bis';
	const OVERSEAS_GAIN = 'D-8gain';
	const OVERSEAS_PROFIT = 'D-8profit';
	const OVERSEAS_CREDIT = 'D-9';
	const MARGINAL_RATE = 'D-10';

	/**
	 * Le plafond annuel de la DEP, par année de clôture de l'exercice (CGI 73 I-4 : les montants réévalués
	 * s'appliquent aux exercices clos à compter du 1er janvier de leur année). Les tranches b à e de 73 I-1, chacune
	 * en [seuil, montant, taux de l'excédent du bénéfice sur le seuil] ; sous le premier seuil (a), le plafond est le
	 * bénéfice. Les montants sont ceux du CGI. Une année absente ne se contrôle pas.
	 *
	 * 2025 : LEGIARTI000051765352. 2026 : LEGIARTI000055114361, décret n° 2026-1063 du 17 novembre 2026.
	 */
	const DEP_CEILINGS = [
		2025 => [
			[32990, 32990, 0.3],
			[61092, 41421, 0.2],
			[91639, 47529, 0.1],
			[122184, 50585, 0.0],
		],
		2026 => [
			[33234, 33234, 0.3],
			[61544, 41728, 0.2],
			[92317, 47881, 0.1],
			[123088, 50959, 0.0],
		],
	];

	/**
	 * Un GAEC ou une EARL à l'impôt sur le revenu multiplie le plafond par le nombre de ses associés exploitants,
	 * quatre au plus (CGI 73 I-1, dernier alinéa). La liasse de l'impôt sur le revenu n'est jamais celle d'une
	 * EARL qui a opté pour l'impôt sur les sociétés.
	 */
	const DEP_ASSOCIATES = 4;
	const DEP_MULTIPLIED = [\structure\StructureSetting::CATEGORIE_GAEC, 6598];

	// Cadre C
	const REAL_NORMAL = 'D-realNormal';
	const COMPUTERIZED = 'D-computerized';
	const SOFTWARE = 'D-software';
	const PROVIDER = 'D-provider';
	const PROVIDER_ADDRESS = 'D-providerAddress';
	const PROVIDER_PHONE = 'D-providerPhone';
	const PROVIDER_EMAIL = 'D-providerEmail';
	const ACCOUNTANT = 'D-accountant';
	const ACCOUNTANT_ADDRESS = 'D-accountantAddress';
	const ACCOUNTANT_PHONE = 'D-accountantPhone';
	const ACCOUNTANT_EMAIL = 'D-accountantEmail';
	const ADVISER = 'D-adviser';
	const ADVISER_ADDRESS = 'D-adviserAddress';
	const ADVISER_PHONE = 'D-adviserPhone';
	const ADVISER_EMAIL = 'D-adviserEmail';
	const ECF = 'D-ecf';

	/**
	 * Les coordonnées du cadre C (R93, e5) : le prestataire, le professionnel de l'expertise comptable et
	 * le conseil, chacun avec son nom, son adresse, son téléphone et son e-mail, douze cases texte
	 * facultatives reprises d'un exercice à l'autre. Les deux cases d'avant e5 restent le nom du prestataire
	 * (`D-provider`) et le nom du conseil (`D-adviser`), pour que leurs saisies restent en place.
	 */
	const CONTACTS = [
		self::PROVIDER, self::PROVIDER_ADDRESS, self::PROVIDER_PHONE, self::PROVIDER_EMAIL,
		self::ACCOUNTANT, self::ACCOUNTANT_ADDRESS, self::ACCOUNTANT_PHONE, self::ACCOUNTANT_EMAIL,
		self::ADVISER, self::ADVISER_ADDRESS, self::ADVISER_PHONE, self::ADVISER_EMAIL,
	];

	// Cadres G, H et I de la 2139-Ter
	const GIFTS = 'D-gifts';
	const RECEPTIONS = 'D-receptions';
	const MEMBER_NAME = 'D-memberName';
	const MEMBER_FORM = 'D-memberForm';
	const MEMBER_ADDRESS = 'D-memberAddress';
	const FOREIGN_ACCOUNTS = 'D-foreignAccounts';

	/**
	 * Le cadre G d'une entreprise individuelle (R100) : chaque case avec le compte qui la pré-calcule. Le
	 * 6234 compte en entier (Y11) : les objets publicitaires de moins de 73 €, que le seuil exclut, ne s'y
	 * distinguent pas.
	 */
	const GENERAL_EXPENSES = [
		self::GIFTS => '6234',
		self::RECEPTIONS => '6257',
	];

	/**
	 * Les voyages, déplacements et missions, qui ne sont pas des réceptions : ils restent hors de la case, et
	 * une alerte demande d'y reporter ce qui en relève quand ils passent le seuil avec 6257 (audit du 14/10/2026).
	 */
	const TRAVEL_EXPENSES = ['6251', '6256'];

	/**
	 * Les seuils au-delà desquels le cadre G est à remplir, par millésime (Y11), tels que les imprime le cadre G
	 * de la 2139-Ter du millésime 2026, qui pose l'obligation. Ce sont ceux du formulaire, et ils se relisent à
	 * chaque millésime.
	 */
	const GENERAL_EXPENSES_THRESHOLDS = [
		2026 => [self::GIFTS => 3000, self::RECEPTIONS => 6100],
	];

	/**
	 * Chaque case avec sa nature et sa sorte, dans l'ordre du formulaire. La ligne 1 recopie FS et FT et ne
	 * se saisit pas manuellement (R82), la ligne l recopie la DEP de FR (W1), c et les deux nets de la ligne 7
	 * se calculent sans saisie manuelle (R83, R89, e8). La ligne e ne se saisit que pour une entreprise individuelle :
	 * celle d'une société recopie les fiches de ses associés (R84), ce que dit la nature de la case calculée.
	 */
	const CASES = [
		self::NAME => [ResultLib::PRECOMPUTED, self::TEXT],
		self::ADDRESS => [ResultLib::PRECOMPUTED, self::TEXT],
		self::SITE => [ResultLib::ENTRY, self::TEXT],
		self::ACTIVITY => [ResultLib::ENTRY, self::TEXT],
		self::SIRET => [ResultLib::PRECOMPUTED, self::TEXT],
		self::START => [ResultLib::PRECOMPUTED, self::DATE],
		self::END => [ResultLib::PRECOMPUTED, self::DATE],
		self::PERIOD => [ResultLib::ENTRY, self::CHECK],
		self::CESSATION => [ResultLib::ENTRY, self::CHOICE],
		self::CESSATION_DATE => [ResultLib::ENTRY, self::DATE],
		self::DISPENSATION => [ResultLib::ENTRY, self::CHECK],
		self::RESULT_PROFIT => [ResultLib::COPIED, self::AMOUNT],
		self::RESULT_LOSS => [ResultLib::COPIED, self::AMOUNT],
		self::INCOME_GROSS => [ResultLib::ENTRY, self::AMOUNT],
		self::INCOME_COSTS => [ResultLib::ENTRY, self::AMOUNT],
		self::INCOME_NET => [ResultLib::COPIED, self::AMOUNT],
		self::INCOME_TAXED => [ResultLib::ENTRY, self::AMOUNT],
		self::YOUNG_FARMER => [ResultLib::ENTRY, self::AMOUNT],
		self::DEP => [ResultLib::COPIED, self::AMOUNT],
		self::TOTAL_PROFIT => [ResultLib::PRECOMPUTED, self::AMOUNT],
		self::TOTAL_LOSS => [ResultLib::PRECOMPUTED, self::AMOUNT],
		self::PROFIT => [ResultLib::PRECOMPUTED, self::AMOUNT],
		self::LOSS => [ResultLib::PRECOMPUTED, self::AMOUNT],
		self::SHORT_GAIN => [ResultLib::PRECOMPUTED, self::AMOUNT],
		self::SHORT_LOSS => [ResultLib::PRECOMPUTED, self::AMOUNT],
		self::DEFICIT => [ResultLib::COPIED, self::AMOUNT],
		self::LONG_EXEMPT => [ResultLib::PRECOMPUTED, self::AMOUNT],
		self::LONG_EXEMPT_151 => [ResultLib::ENTRY, self::AMOUNT],
		self::SHORT_EXEMPT => [ResultLib::PRECOMPUTED, self::AMOUNT],
		self::LONG_DEFERRED => [ResultLib::ENTRY, self::AMOUNT],
		self::LONG_GAIN => [ResultLib::PRECOMPUTED, self::AMOUNT],
		self::LONG_DEDUCTION => [ResultLib::ENTRY, self::AMOUNT],
		self::LONG_NET => [ResultLib::COPIED, self::AMOUNT],
		self::INDIVIDUAL_GAIN => [ResultLib::ENTRY, self::AMOUNT],
		self::INDIVIDUAL_DEDUCTION => [ResultLib::ENTRY, self::AMOUNT],
		self::INDIVIDUAL_NET => [ResultLib::COPIED, self::AMOUNT],
		self::PATENTS => [ResultLib::ENTRY, self::AMOUNT],
		self::OVERSEAS_GAIN => [ResultLib::ENTRY, self::AMOUNT],
		self::OVERSEAS_PROFIT => [ResultLib::ENTRY, self::AMOUNT],
		self::OVERSEAS_CREDIT => [ResultLib::ENTRY, self::CHECK],
		self::MARGINAL_RATE => [ResultLib::ENTRY, self::AMOUNT],
		self::REAL_NORMAL => [ResultLib::ENTRY, self::CHECK],
		self::COMPUTERIZED => [ResultLib::PRECOMPUTED, self::YES_NO],
		self::SOFTWARE => [ResultLib::PRECOMPUTED, self::TEXT],
		self::PROVIDER => [ResultLib::ENTRY, self::TEXT],
		self::PROVIDER_ADDRESS => [ResultLib::ENTRY, self::TEXT],
		self::PROVIDER_PHONE => [ResultLib::ENTRY, self::TEXT],
		self::PROVIDER_EMAIL => [ResultLib::ENTRY, self::TEXT],
		self::ACCOUNTANT => [ResultLib::ENTRY, self::TEXT],
		self::ACCOUNTANT_ADDRESS => [ResultLib::ENTRY, self::TEXT],
		self::ACCOUNTANT_PHONE => [ResultLib::ENTRY, self::TEXT],
		self::ACCOUNTANT_EMAIL => [ResultLib::ENTRY, self::TEXT],
		self::ADVISER => [ResultLib::ENTRY, self::TEXT],
		self::ADVISER_ADDRESS => [ResultLib::ENTRY, self::TEXT],
		self::ADVISER_PHONE => [ResultLib::ENTRY, self::TEXT],
		self::ADVISER_EMAIL => [ResultLib::ENTRY, self::TEXT],
		self::ECF => [ResultLib::ENTRY, self::CHECK],
		self::GIFTS => [ResultLib::PRECOMPUTED, self::AMOUNT],
		self::RECEPTIONS => [ResultLib::PRECOMPUTED, self::AMOUNT],
		self::MEMBER_NAME => [ResultLib::ENTRY, self::TEXT],
		self::MEMBER_FORM => [ResultLib::ENTRY, self::TEXT],
		self::MEMBER_ADDRESS => [ResultLib::ENTRY, self::TEXT],
		self::FOREIGN_ACCOUNTS => [ResultLib::ENTRY, self::ANSWER],
	];

	/**
	 * Les cases saisies qui restent vides sans marque : l'adresse de l'exploitation, qui ne se donne que si
	 * elle diffère de l'adresse légale (R80), les revenus exonérés, leur quote-part de frais et l'abattement
	 * jeunes agriculteurs (R84, R114), les cinq cases saisies de la ligne 7, dont le montant et la
	 * déduction des plus-values taxées selon les règles des particuliers (W10, e8), les lignes 7 bis à 10 (R90, W8), les coordonnées du prestataire, de l'expert-comptable et du
	 * conseil, que toute structure n'a pas (R93, R114, e5), le motif d'une cessation, vide pour une création (Y18), et le cadre H, qui ne se remplit que pour qui est membre d'une autre société (R101). Une case
	 * à cocher n'a jamais de marque : décochée, elle dit non (R81, R91).
	 */
	const OPTIONAL = [
		self::SITE,
		self::CESSATION,
		self::INCOME_GROSS, self::INCOME_COSTS, self::INCOME_TAXED, self::YOUNG_FARMER,
		self::LONG_EXEMPT_151, self::LONG_DEFERRED, self::LONG_DEDUCTION,
		self::INDIVIDUAL_GAIN, self::INDIVIDUAL_DEDUCTION,
		self::PATENTS, self::OVERSEAS_GAIN, self::OVERSEAS_PROFIT, self::MARGINAL_RATE,
		...self::CONTACTS,
		self::MEMBER_NAME, self::MEMBER_FORM, self::MEMBER_ADDRESS,
	];

	/**
	 * Les montants exonérés de la ligne 7, que l'article 151 septies calcule et qui se saisissent quand il ne
	 * tranche pas, ou quand le cadre E n'a aucune ligne (L9c).
	 */
	const EXEMPTS = [self::LONG_EXEMPT, self::SHORT_EXEMPT];

	/**
	 * Les totaux qui se saisissent manuellement et s'affichent en écart quand leur valeur saisie ne vaut
	 * plus la somme de leurs lignes (R86, R78).
	 */
	const TOTALS = [self::TOTAL_PROFIT, self::TOTAL_LOSS, self::PROFIT, self::LOSS];

	/**
	 * La quote-part des subventions d'investissement virée au résultat (R87) : 747 dans le plan de
	 * Ouvretaferme, 777 dans les plans d'avant 2025 des dossiers repris d'un cabinet (CL-140).
	 */
	const SUBSIDIES = ['747', '777'];

	/**
	 * Ce qui revient d'un exercice à l'autre sans être un montant (R106, W3, e5) : l'activité et les
	 * coordonnées du cadre C.
	 */
	const COPIED_CASES = [self::ACTIVITY, ...self::CONTACTS];

	/** Le logiciel pré-rempli (R92) : le produit lui-même. */
	const SOFTWARE_NAME = 'Ouvretaferme';

	/**
	 * La page 1 d'un exercice.
	 *
	 * @param array $identity Ce que le cadre A lit de la structure et de l'exercice : `name`, `address`, `siret`, `startDate`, `endDate`
	 * @param array $result La section B (ResultLib::compute())
	 * @param array $balances Le solde de chaque numéro de compte de l'exercice, débit moins crédit
	 * @param array $disposalTotals Les totaux du cadre E du 2139-Bis (FixedAssetLib::getDisposalTotals())
	 * @param array $exemption Les montants exonérés au titre de l'article 151 septies (ExemptionLib::applyAmounts()), vide quand le cadre E n'a aucune ligne
	 * @param int $unclassifiedDisposals Le nombre de cessions sans fiche ou de titres à classer de l'exercice (R43, R62, I11)
	 * @param array $entries Les saisies de la page 1, par code : `value`, `text`, et `computed` ou `computedText` pour une case saisie manuellement
	 * @param int|null $allowances La somme des abattements jeunes agriculteurs des fiches des associés d'une société, NULL pour une entreprise individuelle (R84)
	 */
	public static function compute(array $identity, array $result, array $balances, array $disposalTotals, array $exemption, int $unclassifiedDisposals, array $entries, ?int $allowances): array {

		$cases = [];

		// R79
		$cases[self::NAME] = self::precomputed(self::NAME, $identity['name'], $entries);
		$cases[self::ADDRESS] = self::precomputed(self::ADDRESS, $identity['address'], $entries);
		$cases[self::SIRET] = self::precomputed(self::SIRET, $identity['siret'], $entries);
		$cases[self::START] = self::precomputed(self::START, $identity['startDate'], $entries);
		$cases[self::END] = self::precomputed(self::END, $identity['endDate'], $entries);

		// R82
		$cases[self::RESULT_PROFIT] = self::copied(self::RESULT_PROFIT, $result['cases']['FS']['value']);
		$cases[self::RESULT_LOSS] = self::copied(self::RESULT_LOSS, $result['cases']['FT']['value']);

		// R80, R81, R83 à R85, R89 à R93 : les cases saisies ne dépendent de rien, les totaux lisent d et e
		foreach(self::CASES as $code => [$nature]) {

			if($nature === ResultLib::ENTRY) {
				$cases[$code] = self::entered($code, $entries);
			}

		}

		// Y18 : le motif ne vaut que sous la case cochée, la date que sous un motif. Une saisie masquée reste
		// en base, pour revenir telle quelle si la case est recochée, mais ne part ni au PDF ni aux contrôles
		$hidden = [];

		foreach([self::CESSATION, self::CESSATION_DATE] as $code) {

			if(self::isShown($code, $cases) === FALSE) {
				$cases[$code] = self::hidden($code);
				$hidden[] = $code;
			}

		}

		// Y18 : le motif reste facultatif, une création le laisse vide. Il ne se réclame que sous une date de
		// cessation restée en base, que son absence masque (décidé le 05/10/2026)
		$cessationDate = self::entered(self::CESSATION_DATE, $entries)['value'];

		$cases[self::CESSATION]['isToFill'] = (
			in_array(self::CESSATION, $hidden, TRUE) === FALSE and
			$cases[self::CESSATION]['value'] === NULL and
			$cessationDate !== NULL
		);

		// R84 : l'abattement est propre à un associé (BOI-BA-BASE-30-10-30 § 120), la ligne e d'une société
		// recopie donc la somme des fiches, et une saisie restée d'une entreprise individuelle ne compte pas
		if($allowances !== NULL) {
			$cases[self::YOUNG_FARMER] = self::copied(self::YOUNG_FARMER, ($allowances === 0) ? NULL : $allowances);
		}

		// L9c : le montant exonéré au titre de l'article 151 septies se propose et reste modifiable. Un montant que
		// l'exonération ne tranche pas (NULL) se renseigne, et un cadre E sans ligne n'a rien à exonérer ni à marquer
		foreach([self::SHORT_EXEMPT => 'shortExempt', self::LONG_EXEMPT => 'longExempt'] as $code => $key) {

			$cases[$code] = self::precomputed($code, ($exemption === []) ? NULL : $exemption[$key], $entries);

			$cases[$code]['isToFill'] = (
				$exemption !== [] and
				$cases[$code]['value'] === NULL
			);

		}

		$gross = $cases[self::INCOME_GROSS]['value'];
		$costs = $cases[self::INCOME_COSTS]['value'];

		$cases[self::INCOME_NET] = self::copied(self::INCOME_NET, self::getIncomeNet($gross, $costs));

		// R84, R85 et W1 : la DEP se saisit une fois, en ligne fixe de FR, et la ligne l ne fait que l'afficher
		$cases[self::DEP] = self::copied(self::DEP, self::getLineValue($result, ResultLib::DEDUCTIONS, ResultLib::DEP));

		// R86 : la DEP est déjà déduite de FS, elle n'entre pas dans le total de la colonne 2 (W1)
		$profit = (int)$cases[self::RESULT_PROFIT]['value'];
		$loss = (int)$cases[self::RESULT_LOSS]['value'] + (int)$cases[self::INCOME_NET]['value'] + (int)$cases[self::INCOME_TAXED]['value'] + (int)$cases[self::YOUNG_FARMER]['value'];

		$cases[self::TOTAL_PROFIT] = self::precomputed(self::TOTAL_PROFIT, ($profit === 0) ? NULL : $profit, $entries);
		$cases[self::TOTAL_LOSS] = self::precomputed(self::TOTAL_LOSS, ($loss === 0) ? NULL : $loss, $entries);

		$profitLoss = self::getProfitLoss((int)$cases[self::TOTAL_PROFIT]['value'], (int)$cases[self::TOTAL_LOSS]['value']);

		$cases[self::PROFIT] = self::precomputed(self::PROFIT, $profitLoss['profit'], $entries);
		$cases[self::LOSS] = self::precomputed(self::LOSS, $profitLoss['loss'], $entries);

		$short = $disposalTotals['short'];

		$shortGain = self::getShortGain(
			$short,
			(int)self::getLineValue($result, ResultLib::DEDUCTIONS, ResultLib::SHORT_DEFERRED),
			(int)self::getLineValue($result, ResultLib::DEDUCTIONS, ResultLib::SHORT_EXEMPT),
			(int)self::getLineValue($result, ResultLib::REINTEGRATIONS, ResultLib::SHORT_REPORTED),
			self::getSubsidies($balances)
		);

		$cases[self::SHORT_GAIN] = self::precomputed(self::SHORT_GAIN, $shortGain, $entries);
		$cases[self::SHORT_LOSS] = self::precomputed(self::SHORT_LOSS, self::getShortLoss($short), $entries);

		// R88
		$cases[self::DEFICIT] = self::copied(self::DEFICIT, $cases[self::LOSS]['value']);

		// R89, W10. La plus-value nette à long terme imposable est ce qui reste de celle du 2139-Bis une
		// fois retirées la part exonérée et celle dont l'imposition est différée, saisies au-dessus d'elle
		// (article 151 septies du CGI, II et VI ; 2139-NOT-SD, rubrique FR)
		$long = self::getTaxedLongGain(
			$disposalTotals['long'],
			(int)$cases[self::LONG_EXEMPT]['value'] + (int)$cases[self::LONG_DEFERRED]['value']
		);

		$cases[self::LONG_GAIN] = self::precomputed(self::LONG_GAIN, $long, $entries);

		$longGain = $cases[self::LONG_GAIN]['value'];
		$longDeduction = $cases[self::LONG_DEDUCTION]['value'];

		$cases[self::LONG_NET] = self::copied(self::LONG_NET, ($longGain === NULL and $longDeduction === NULL) ? NULL : (int)$longGain - (int)$longDeduction);

		// e8 : les plus-values taxées selon les règles des particuliers ont sur le formulaire les trois
		// cellules du taux de 12,80 %, montant, déduction et net imposable, et le net se calcule de même
		$individualGain = $cases[self::INDIVIDUAL_GAIN]['value'];
		$individualDeduction = $cases[self::INDIVIDUAL_DEDUCTION]['value'];

		$cases[self::INDIVIDUAL_NET] = self::copied(self::INDIVIDUAL_NET, ($individualGain === NULL and $individualDeduction === NULL) ? NULL : (int)$individualGain - (int)$individualDeduction);

		// R92
		$cases[self::COMPUTERIZED] = self::precomputed(self::COMPUTERIZED, 1, $entries);
		$cases[self::SOFTWARE] = self::precomputed(self::SOFTWARE, self::SOFTWARE_NAME, $entries);

		// R100 : le solde débiteur du compte, arrondi à l'euro, et rien sans charge. Le seuil se compare au solde,
		// que l'arrondi de la case peut ramener dessus (isGeneralExpensesDue())
		$generalExpenses = self::getGeneralExpenses($balances);

		foreach($generalExpenses as $code => $balance) {

			$amount = (int)round($balance);

			$cases[$code] = self::precomputed($code, ($amount > 0) ? $amount : NULL, $entries);

		}

		$cases = array_replace(array_fill_keys(array_keys(self::CASES), NULL), $cases);

		$declaration = [
			'cases' => $cases,
			'exemption' => $exemption,
			'hidden' => $hidden,
			'unclassifiedDisposals' => $unclassifiedDisposals,
			'subsidies' => self::getAccounts($balances, self::SUBSIDIES),
			'generalExpenses' => $generalExpenses,
			'travelExpenses' => self::getTravelExpenses($balances),
			'generalExpensesThresholds' => self::getGeneralExpensesThresholds(TaxReturnLib::getYear($identity['endDate'])),
		];

		$declaration['gaps'] = self::getGaps($declaration, $result, ($allowances === NULL));
		$declaration['isGeneralExpensesDue'] = self::isGeneralExpensesDue($declaration);

		// Une saisie du cadre G ne se défait que depuis sa case : le tableau reste affiché tant qu'il en porte une,
		// même quand le cadre se déclare néant
		$declaration['isGeneralExpensesEntered'] = (
			$cases[self::GIFTS]['isManual'] or
			$cases[self::RECEPTIONS]['isManual']
		);

		return $declaration;

	}

	/**
	 * Les écarts de la page 1, sans rien corriger :
	 * - `totals` : les totaux saisis manuellement qui ne valent plus la somme de leurs lignes (R86, R78) ;
	 * - `dep` : une DEP supérieure au bénéfice avant DEP, qu'elle ne peut pas rendre déficitaire (R109,
	 *   CL-127, `comprendre.md:38`), plus-value nette à long terme comprise, après l'abattement jeunes
	 *   agriculteurs et la plus-value exonérée pour une entreprise individuelle seulement (e1, getDepBefore()) ;
	 * - `youngFarmer` : pour une entreprise individuelle seulement, un abattement en faveur des jeunes
	 *   agriculteurs supérieur au bénéfice auquel il s'applique, qu'il ne peut pas rendre déficitaire. Ce
	 *   bénéfice se lit avant la DEP, que l'abattement précède (BOI-BA-BASE-30-10-30 § 40 et 50), et après
	 *   les revenus c et d, imposés ailleurs ;
	 * - `changed` : les cases pré-calculées saisies manuellement dont le calcul a changé depuis la saisie
	 *   (R68), dans l'ordre du formulaire, pour la carte en tête.
	 *
	 * @param bool $isIndividual L'exercice est celui d'une entreprise individuelle
	 */
	public static function getGaps(array $declaration, array $result, bool $isIndividual): array {

		$gaps = [
			'totals' => [],
			'dep' => [],
			'youngFarmer' => [],
			'changed' => [],
		];

		foreach(self::TOTALS as $code) {

			$case = $declaration['cases'][$code];

			if(
				$case['isManual'] and
				$case['value'] !== $case['computed']
			) {
				$gaps['totals'][$code] = $case;
			}

		}

		$dep = (int)$declaration['cases'][self::DEP]['value'];
		$allowance = (int)$declaration['cases'][self::YOUNG_FARMER]['value'];

		$gaps['dep'] = self::getDepGap($dep, self::getDepBound($declaration, $result, $isIndividual));

		$gaps['youngFarmer'] = self::getYoungFarmerGap($isIndividual, $allowance, self::getYoungFarmerBefore(
			self::getProfitBeforeDep($declaration, $result),
			(int)$declaration['cases'][self::INCOME_NET]['value'],
			(int)$declaration['cases'][self::INCOME_TAXED]['value']
		));

		foreach($declaration['cases'] as $code => $case) {

			if($case['changed'] !== NULL) {
				$gaps['changed'][] = ['code' => $code, 'key' => NULL, 'value' => $case['value'], 'associate' => new Associate()] + $case['changed'];
			}

		}

		return $gaps;

	}

	/**
	 * Le bénéfice qui borne la DEP (R109 corrigée, e1, BOI-BA-BASE-30-45-20), à la 2139 comme à la 2143. Il compte
	 * la plus-value nette à long terme que la section B a déduite (§ 210) et se prend avant les réintégrations de
	 * DEP, de déduction pour investissement et pour aléas (§ 230). Seul celui d'un exploitant individuel se prend
	 * après l'abattement jeunes agriculteurs (§ 240, § 350 et § 380 pour les sociétés) et sans la plus-value à long
	 * terme exonérée, que la plus-value nette porte entière et que l'exonération retire de son bénéfice imposable.
	 *
	 * @param int $profit Le résultat fiscal avant la DEP : FS − FT + DEP à la 2139, XB − XC à la 2143
	 * @param int $longGain La plus-value nette à long terme déduite du résultat
	 * @param int $depReported La DEP antérieure réintégrée au résultat
	 * @param int $allowance L'abattement jeunes agriculteurs
	 * @param int $longExempt La plus-value à long terme exonérée (D-7exempt, A2 à la 2143)
	 */
	public static function getDepBefore(int $profit, int $longGain, int $depReported, bool $isIndividual, int $allowance, int $longExempt): int {

		return $profit + $longGain - $depReported - ($isIndividual ? $allowance + $longExempt : 0);

	}

	/**
	 * Une DEP qui dépasse le bénéfice qui la borne, qu'elle ne peut pas rendre déficitaire, ou [] sans DEP.
	 */
	public static function getDepGap(int $dep, int $before): array {

		if(
			$dep > 0 and
			$dep > $before
		) {
			return ['dep' => $dep, 'before' => $before];
		}

		return [];

	}

	/**
	 * Le résultat fiscal avant la DEP de la 2139 : FS et FT portent le résultat après elle, la rajouter rend celui
	 * d'avant elle.
	 */
	public static function getProfitBeforeDep(array $declaration, array $result): int {

		return (int)$result['cases']['FS']['value'] - (int)$result['cases']['FT']['value'] + (int)$declaration['cases'][self::DEP]['value'];

	}

	/**
	 * Le bénéfice qui borne la DEP à la 2139 (getDepBefore()).
	 */
	public static function getDepBound(array $declaration, array $result, bool $isIndividual): int {

		return self::getDepBefore(
			self::getProfitBeforeDep($declaration, $result),
			(int)self::getLineValue($result, ResultLib::DEDUCTIONS, ResultLib::LONG_GAIN),
			(int)self::getLineValue($result, ResultLib::REINTEGRATIONS, ResultLib::DEP_REPORTED),
			$isIndividual,
			(int)$declaration['cases'][self::YOUNG_FARMER]['value'],
			(int)$declaration['cases'][self::LONG_EXEMPT]['value']
		);

	}

	/**
	 * Le nombre d'associés exploitants qui multiplie le plafond annuel de la DEP : 1 hors GAEC et EARL, dont une
	 * société d'une autre forme applique le barème sans tenir compte de ses associés (BOI-BA-BASE-30-45-20 § 30),
	 * quatre au plus sinon. NULL pour un exercice sans nombre, comme celui que pose l'onboarding avant le premier
	 * enregistrement du formulaire : un plafond compté pour un seul associé alerterait à tort une société qui en a
	 * plusieurs.
	 */
	public static function getDepAssociates(\financialYear\FinancialYear $eFinancialYear): ?int {

		$eFinancialYear->expects(['legalCategory', 'associates']);

		if(in_array($eFinancialYear['legalCategory'], self::DEP_MULTIPLIED, TRUE) === FALSE) {
			return 1;
		}

		if($eFinancialYear['associates'] === NULL or $eFinancialYear['associates'] < 1) {
			return NULL;
		}

		return min($eFinancialYear['associates'], self::DEP_ASSOCIATES);

	}

	/**
	 * Le plafond annuel de la DEP de l'exercice, ou NULL quand il ne se calcule pas : année de clôture absente de
	 * DEP_CEILINGS, ou nombre d'associés exploitants inconnu (getDepAssociates()).
	 *
	 * @param int $before Le bénéfice qui borne la DEP (getDepBefore())
	 */
	public static function getDepCeiling(int $before, \financialYear\FinancialYear $eFinancialYear): ?int {

		$eFinancialYear->expects(['startDate', 'endDate']);

		$tranches = self::DEP_CEILINGS[(int)substr($eFinancialYear['endDate'], 0, 4)] ?? NULL;
		$associates = self::getDepAssociates($eFinancialYear);

		if($tranches === NULL or $associates === NULL) {
			return NULL;
		}

		return self::computeDepCeiling($before, $tranches, $associates, TaxReturnLib::getMonths($eFinancialYear));

	}

	/**
	 * Le barème de CGI 73 I-1 appliqué au bénéfice de la structure, sans tenir compte du nombre d'associés
	 * (BOI-BA-BASE-30-45-20 § 200), puis multiplié par les associés exploitants : le tableau du § 180 garde les
	 * seuils d'un exploitant individuel et double le montant entier pour deux associés (« 83 456 € + [40 %
	 * (Bénéfice - 61 544 €)] »). Le plafond est ensuite ramené à la durée de l'exercice (§ 20), et jamais au-dessus
	 * du bénéfice, que la majoration ne dépasse pas (§ 170).
	 *
	 * @param array $tranches Les tranches b à e d'une année de DEP_CEILINGS
	 */
	public static function computeDepCeiling(int $before, array $tranches, int $associates, int $months): int {

		if($before <= 0) {
			return 0;
		}

		$ceiling = $before;

		foreach($tranches as [$threshold, $amount, $rate]) {

			if($before >= $threshold) {
				$ceiling = $amount + $rate * ($before - $threshold);
			}

		}

		return (int)min(round($ceiling * $associates * $months / 12), $before);

	}

	/**
	 * Une DEP qui dépasse son plafond annuel sans dépasser le bénéfice, ou []. Au-dessus du bénéfice, l'écart
	 * bloquant de getDepGap() parle seul : une même saisie ne lève pas deux contrôles. `associates` est le nombre
	 * retenu pour un GAEC ou une EARL, que le contrôle nomme toujours puisqu'il se corrige sur l'exercice, et NULL
	 * pour une autre forme.
	 *
	 * @param int $before Le bénéfice qui borne la DEP (getDepBefore())
	 */
	public static function getDepCeilingGap(int $dep, int $before, \financialYear\FinancialYear $eFinancialYear): array {

		$ceiling = self::getDepCeiling($before, $eFinancialYear);

		if(
			$ceiling === NULL or
			$dep <= $ceiling or
			$dep > $before
		) {
			return [];
		}

		return [
			'dep' => $dep,
			'ceiling' => $ceiling,
			'associates' => in_array($eFinancialYear['legalCategory'], self::DEP_MULTIPLIED, TRUE) ? self::getDepAssociates($eFinancialYear) : NULL,
			'months' => TaxReturnLib::getMonths($eFinancialYear),
		];

	}

	/**
	 * Le bénéfice auquel s'applique l'abattement jeunes agriculteurs : avant la DEP, que l'abattement précède
	 * (BOI-BA-BASE-30-10-30 § 40 et 50), et après les revenus imposés ailleurs (c et d de la ligne 2).
	 *
	 * @param int $profit Le résultat fiscal avant la DEP, comme pour getDepBefore()
	 */
	public static function getYoungFarmerBefore(int $profit, int $incomeNet, int $incomeTaxed): int {

		return $profit - $incomeNet - $incomeTaxed;

	}

	/**
	 * Un abattement jeunes agriculteurs qui dépasse le bénéfice auquel il s'applique, chez un exploitant
	 * individuel seulement. R84 précisée le 29/09/2026 : en société, l'abattement se plafonne à la part de chaque
	 * associé, que contrôle ShareLib, et l'alerte sur le bénéfice de toute la structure se tait.
	 */
	public static function getYoungFarmerGap(bool $isIndividual, int $allowance, int $before): array {

		if(
			$isIndividual and
			$allowance > 0 and
			$allowance > $before
		) {
			return ['allowance' => $allowance, 'before' => $before];
		}

		return [];

	}

	/**
	 * Un abattement jeunes agriculteurs saisi alors que des recettes accessoires de l'article 75 du CGI sont rattachées
	 * au bénéfice agricole : la part de bénéfice qu'elles produisent n'y a pas droit (notice 2139-NOT-SD, rubrique EE).
	 * La comptabilité ne dit pas cette part, d'où une alerte et non une borne recalculée.
	 *
	 * @param string $ancillaryState L'état de l'activité annexe (TaxReturnLib::getAncillary())
	 */
	public static function getYoungFarmerAncillaryGap(string $ancillaryState, int $allowance): array {

		if(
			$ancillaryState === TaxReturnLib::ANCILLARY_ATTACHED and
			$allowance > 0
		) {
			return ['allowance' => $allowance];
		}

		return [];

	}

	/**
	 * Le cadre G d'une entreprise individuelle se remplit dès que l'une de ses cases dépasse son seuil
	 * (R100), et s'affiche néant sinon. Le calcul compte autant que la saisie : une case ramenée sous le
	 * seuil par une saisie manuelle garde son tableau, pour revenir au calcul et lire l'écart (R109). Le calcul
	 * se lit avant l'arrondi de la case, 3 000,40 € de cadeaux dépassant le seuil de 3 000 €. Des voyages et
	 * missions qui passent le seuil avec les réceptions ouvrent aussi le tableau, où se reporte ce qui relève
	 * de réceptions (getTravelExpensesGap()).
	 */
	public static function isGeneralExpensesDue(array $declaration): bool {

		if(self::getTravelExpensesGap($declaration) !== []) {
			return TRUE;
		}

		foreach($declaration['generalExpensesThresholds'] as $code => $threshold) {

			if(
				(int)$declaration['cases'][$code]['value'] > $threshold or
				$declaration['generalExpenses'][$code] > $threshold
			) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/**
	 * R109 : une case du cadre G dont le calcul dépasse le seuil, et que la saisie manuelle a ramenée
	 * sous lui. Les comptes disent que le cadre est à remplir, la saisie dit le contraire. Sans saisie, la case
	 * arrondie peut tomber sur le seuil que le solde dépasse, et ne contredit rien.
	 */
	public static function getGeneralExpensesGaps(array $declaration): array {

		$gaps = [];

		foreach($declaration['generalExpensesThresholds'] as $code => $threshold) {

			$case = $declaration['cases'][$code];

			if(
				$case['isManual'] and
				$declaration['generalExpenses'][$code] > $threshold and
				(int)$case['value'] <= $threshold
			) {
				$gaps[$code] = ['value' => (int)$case['value'], 'computed' => (int)$case['computed'], 'threshold' => $threshold];
			}

		}

		return $gaps;

	}

	/**
	 * Les voyages et missions de 6251 et 6256 qui, ajoutés aux réceptions de 6257, passent le seuil des
	 * réceptions. Le cadre G ne compte que les réceptions, que la tenue des comptes a pu passer en 6251 ou
	 * 6256 : seul l'exploitant sait ce qui en relève et le reporte dans la case. Sa saisie tranche, et l'alerte
	 * se tait, comme l'écart R109 qui ne vaut que sur une saisie.
	 */
	public static function getTravelExpensesGap(array $declaration): array {

		$travels = $declaration['travelExpenses'];
		$receptions = $declaration['generalExpenses'][self::RECEPTIONS];
		$threshold = $declaration['generalExpensesThresholds'][self::RECEPTIONS];

		if(
			$declaration['cases'][self::RECEPTIONS]['isManual'] === FALSE and
			$travels > 0 and
			$travels + $receptions > $threshold
		) {
			return ['travels' => (int)round($travels), 'receptions' => (int)round($receptions), 'threshold' => $threshold];
		}

		return [];

	}

	/**
	 * Les seuils du cadre G du millésime, ou du dernier millésime connu qui le précède : un exercice plus
	 * récent que tous les formulaires connus se déclare sur le dernier (CL-22), un plus ancien sur le premier
	 * (CL-23).
	 *
	 * @param array $versions Les seuils par millésime, dans l'ordre : un test y pose plusieurs millésimes, que le
	 * formulaire n'a pas encore
	 */
	public static function getGeneralExpensesThresholds(int $year, array $versions = self::GENERAL_EXPENSES_THRESHOLDS): array {

		$thresholds = first($versions);

		foreach($versions as $version => $values) {
			if($version <= $year) {
				$thresholds = $values;
			}
		}

		return $thresholds;

	}

	/**
	 * La plus-value à court terme exonérée de la ligne 7, telle que FR la déduit : la saisie, ou à défaut le
	 * calcul, pour que la 2139-B et la page 1 ne divergent jamais.
	 */
	public static function getShortExempt(array $exemption, array $entries): ?int {

		$entry = $entries[self::SHORT_EXEMPT] ?? NULL;

		if($entry !== NULL) {
			return self::getValue(self::SHORT_EXEMPT, $entry);
		} else if($exemption === []) {
			return NULL;
		} else {
			return $exemption['shortExempt'];
		}

	}

	/**
	 * Le revenu net d'une ligne montant moins charges, vide quand ni l'un ni l'autre n'est servi.
	 */
	public static function getIncomeNet(?int $gross, ?int $costs): ?int {
		return ($gross === NULL and $costs === NULL) ? NULL : (int)$gross - (int)$costs;
	}

	/**
	 * Le bénéfice ou le déficit de la ligne 5, différence des deux colonnes de la ligne 4. Une seule des deux
	 * cases se sert, aucune quand les colonnes s'équilibrent.
	 */
	public static function getProfitLoss(int $totalProfit, int $totalLoss): array {

		$difference = $totalProfit - $totalLoss;

		return [
			'profit' => ($difference > 0) ? $difference : NULL,
			'loss' => ($difference < 0) ? -$difference : NULL,
		];

	}

	/**
	 * R87 corrigée (e4), BOI-IR-PAS-20-10-20-20 § 30 : la plus-value à court terme ne compte que pour la
	 * fraction comprise dans le résultat, c'est-à-dire la plus-value nette de l'exercice moins ce que le
	 * résultat fiscal en déduit (part différée, part exonérée), plus les fractions des exercices précédents
	 * qu'il réintègre, et les subventions d'équipement virées au résultat. Une déduction saisie au-delà de la
	 * plus-value ne rend pas la ligne négative : ce n'est pas une moins-value.
	 */
	public static function getShortGain(int $short, int $deferred, int $exempt, int $reported, int $subsidies): ?int {

		$shortIncluded = max(max($short, 0) - $deferred - $exempt, 0) + $reported;

		$shortGain = $shortIncluded + $subsidies;

		return ($shortGain === 0) ? NULL : $shortGain;

	}

	public static function getShortLoss(int $short): ?int {
		return ($short < 0) ? -$short : NULL;
	}

	/**
	 * Les subventions d'équipement virées au résultat de l'exercice, en euros entiers et en positif.
	 */
	public static function getSubsidies(array $balances): int {
		return (int)round(-array_sum(self::getAccounts($balances, self::SUBSIDIES)));
	}

	/**
	 * Le solde de chaque compte du cadre des frais généraux, par code.
	 */
	public static function getGeneralExpenses(array $balances): array {

		$generalExpenses = [];

		foreach(self::GENERAL_EXPENSES as $code => $account) {
			$generalExpenses[$code] = (float)array_sum(self::getAccounts($balances, [$account]));
		}

		return $generalExpenses;

	}

	/**
	 * Les voyages, déplacements et missions de l'exercice, que getTravelExpensesGap() compare au seuil des réceptions.
	 */
	public static function getTravelExpenses(array $balances): float {
		return (float)array_sum(self::getAccounts($balances, self::TRAVEL_EXPENSES));
	}

	/**
	 * Une plus-value entièrement exonérée ou différée vaut zéro, qui s'écrit : vide, la case dirait
	 * qu'il n'y a pas eu de plus-value à long terme.
	 */
	public static function getTaxedLongGain(int $long, int $untaxed): ?int {

		if($long <= 0) {
			return NULL;
		}

		return max($long - $untaxed, 0);

	}

	/**
	 * Les cases de la page 1 dont la valeur peut changer quand celle-ci est saisie, elle comprise. C'est ce
	 * que renvoie l'enregistrement d'une case de la page 1.
	 */
	public static function getDependents(string $code): array {

		$dependents = match($code) {
			self::INCOME_GROSS, self::INCOME_COSTS => [self::INCOME_NET, self::TOTAL_LOSS, self::PROFIT, self::LOSS, self::DEFICIT],
			self::INCOME_TAXED, self::YOUNG_FARMER, self::TOTAL_PROFIT, self::TOTAL_LOSS => [self::TOTAL_LOSS, self::PROFIT, self::LOSS, self::DEFICIT],
			self::PROFIT, self::LOSS => [self::DEFICIT],
			self::LONG_EXEMPT, self::LONG_DEFERRED => [self::LONG_GAIN, self::LONG_NET],
			self::LONG_GAIN, self::LONG_DEDUCTION => [self::LONG_NET],
			self::INDIVIDUAL_GAIN, self::INDIVIDUAL_DEDUCTION => [self::INDIVIDUAL_NET],
			self::SHORT_EXEMPT => self::getResultDependents(),
			self::GIFTS, self::RECEPTIONS => array_keys(self::GENERAL_EXPENSES),
			self::PERIOD => [self::CESSATION, self::CESSATION_DATE],
			self::CESSATION => [self::CESSATION_DATE],
			default => [],
		};

		return array_values(array_intersect(array_keys(self::CASES), array_merge([$code], $dependents)));

	}

	/**
	 * Les cases de la page 1 que font varier les cases de la 2139-B, quand l'une d'elles est saisie : la
	 * ligne 1 recopie FS et FT, la ligne l la DEP de FR, et la ligne m lit l'étalement de FR et de FP (e4).
	 */
	public static function getResultDependents(): array {

		return [
			self::RESULT_PROFIT, self::RESULT_LOSS, self::DEP,
			self::TOTAL_PROFIT, self::TOTAL_LOSS, self::PROFIT, self::LOSS, self::DEFICIT,
			self::SHORT_GAIN,
		];

	}

	public static function isCase(string $code): bool {
		return array_key_exists($code, self::CASES);
	}

	/**
	 * Une case qui se saisit : ni la ligne 1, ni c, ni l, ni k, ni le net de la ligne 7 (R82, R83, R88, R89).
	 */
	public static function isEditable(string $code): bool {
		return (self::isCase($code) and self::CASES[$code][0] !== ResultLib::COPIED);
	}

	public static function getNature(string $code): string {
		return self::CASES[$code][0];
	}

	public static function getKind(string $code): string {
		return self::CASES[$code][1];
	}

	/** Une case qui s'enregistre dans `text` et non dans `value`. */
	public static function isText(string $code): bool {
		return (self::isCase($code) and self::isTextKind(self::getKind($code)));
	}

	/** Une case qui ne vaut que 0 ou 1. */
	public static function isBoolean(string $code): bool {
		return (self::isCase($code) and self::isBooleanKind(self::getKind($code)));
	}

	/** Une sorte qui s'enregistre dans `text` et non dans `value`, quelle que soit la page qui la déclare. */
	public static function isTextKind(string $kind): bool {
		return in_array($kind, [self::TEXT, self::DATE], TRUE);
	}

	/** Une sorte qui ne vaut que 0 ou 1, quelle que soit la page qui la déclare. */
	public static function isBooleanKind(string $kind): bool {
		return in_array($kind, [self::CHECK, self::YES_NO, self::ANSWER], TRUE);
	}

	/**
	 * Une case qui bascule d'un clic et vaut toujours 0 ou 1 : décochée, elle dit non (R81, R91). Une
	 * question du cadre I, elle, peut rester sans réponse (R102).
	 */
	public static function isSwitch(string $code): bool {
		return (self::isCase($code) and in_array(self::getKind($code), [self::CHECK, self::YES_NO], TRUE));
	}

	public static function isOptional(string $code): bool {
		return in_array($code, self::OPTIONAL, TRUE);
	}

	/**
	 * Y18 : le motif d'une cessation ne s'affiche et ne se saisit que sous la case « Création ou cessation
	 * en cours d'année » cochée, sa date que sous un motif choisi. compute() masque le motif avant de juger
	 * la date, qui suit donc la case sans la relire, et range les cases masquées dans `hidden`.
	 */
	public static function isShown(string $code, array $cases): bool {

		return match($code) {
			self::CESSATION => ((int)$cases[self::PERIOD]['value'] === 1),
			self::CESSATION_DATE => ($cases[self::CESSATION]['value'] !== NULL),
			default => TRUE,
		};

	}

	/**
	 * La valeur d'une ligne à clé d'un groupe de la section B, NULL tant qu'elle est vide ou absente.
	 */
	public static function getLineValue(array $result, string $group, string $key): ?int {

		$line = ResultLib::getPrecomputedLine($result, $group, $key);

		return ($line === NULL or $line['value'] === NULL) ? NULL : (int)$line['value'];

	}

	/**
	 * Des cases vides, telles qu'une photo d'un format antérieur à leur entrée dans la page 1 les aurait
	 * portées (DepositLib::getFromPhoto()).
	 */
	public static function getAbsentCases(array $codes): array {

		$cases = [];

		foreach($codes as $code) {
			$cases[$code] = (self::CASES[$code][0] === ResultLib::COPIED) ? self::copied($code, NULL) : self::entered($code, []);
		}

		return $cases;

	}

	private static function copied(string $code, ?int $computed): array {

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

	private static function precomputed(string $code, int|string|null $computed, array $entries): array {
		return self::getPrecomputedCase(self::getKind($code), $computed, $entries[$code] ?? NULL);
	}

	/**
	 * Une case pré-calculée, saisie manuellement ou non, de la page 1 de la 2139 ou de la 2065. Le calcul d'une case
	 * texte a été gardé dans `computedText`, celui d'un montant dans `computed` (R67) ; il a changé depuis la saisie
	 * quand il n'est plus celui d'aujourd'hui (R68), et la valeur saisie reste.
	 */
	public static function getPrecomputedCase(string $kind, int|string|null $computed, ?array $entry): array {

		// Un texte se borne à la longueur que build() accepte d'une saisie : au-delà, le calcul ne pourrait ni se
		// garder dans `computedText` quand on corrige la case, ni se retaper à l'identique pour revenir au calcul
		if(self::isTextKind($kind) and $computed !== NULL) {
			$computed = mb_substr($computed, 0, Entry::model()->getPropertyRange('text')[1]);
		}

		if($entry === NULL) {

			return [
				'nature' => ResultLib::PRECOMPUTED,
				'computed' => $computed,
				'value' => $computed,
				'isManual' => FALSE,
				'isToFill' => FALSE,
				'changed' => NULL,
				'entry' => NULL,
			];

		}

		$computedEntered = self::isTextKind($kind) ? $entry['computedText'] : $entry['computed'];

		return [
			'nature' => ResultLib::PRECOMPUTED,
			'computed' => $computed,
			'value' => self::getEntryValue($kind, $entry),
			'isManual' => TRUE,
			'isToFill' => FALSE,
			'changed' => ($computedEntered !== $computed) ? ['from' => $computedEntered, 'to' => $computed] : NULL,
			'entry' => $entry,
		];

	}

	private static function entered(string $code, array $entries): array {
		return self::getEnteredCase(self::getKind($code), $entries[$code] ?? NULL, in_array($code, self::OPTIONAL, TRUE));
	}

	/**
	 * Une case saisie : vide tant que personne ne l'a remplie (R70). Une case à cocher n'est jamais à renseigner,
	 * décochée elle dit non (R81, R91), ni une case que toute structure n'a pas à servir (`$isOptional`, R114).
	 */
	public static function getEnteredCase(string $kind, ?array $entry, bool $isOptional): array {

		$value = ($entry === NULL) ? NULL : self::getEntryValue($kind, $entry);

		return [
			'nature' => ResultLib::ENTRY,
			'computed' => NULL,
			'value' => $value,
			'isManual' => FALSE,
			'isToFill' => (
				$value === NULL and
				$isOptional === FALSE and
				in_array($kind, [self::CHECK, self::YES_NO], TRUE) === FALSE
			),
			'changed' => NULL,
			'entry' => $entry,
		];

	}

	/**
	 * Une case masquée (isShown()) : vide, et jamais à renseigner, puisqu'elle ne s'affiche pas.
	 */
	private static function hidden(string $code): array {
		return ['isToFill' => FALSE] + self::entered($code, []);
	}

	private static function getValue(string $code, array $entry): int|string|null {
		return self::getEntryValue(self::getKind($code), $entry);
	}

	/**
	 * Une saisie telle que le calcul la lit : un texte, un montant en euros entiers, une case à cocher en 0
	 * ou 1.
	 */
	public static function getEntryValue(string $kind, array $entry): int|string|null {

		if(self::isTextKind($kind)) {
			return $entry['text'];
		}

		return ($entry['value'] === NULL) ? NULL : (int)$entry['value'];

	}

	/**
	 * Les comptes de l'exercice qui commencent par l'un de ces préfixes, avec leur solde.
	 */
	private static function getAccounts(array $balances, array $prefixes): array {

		$accounts = [];

		foreach($balances as $accountLabel => $balance) {

			$accountLabel = (string)$accountLabel;

			foreach($prefixes as $prefix) {

				if(str_starts_with($accountLabel, $prefix)) {
					$accounts[$accountLabel] = $balance;
					break;
				}

			}

		}

		return $accounts;

	}

}
?>
