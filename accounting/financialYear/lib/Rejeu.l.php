<?php
namespace financialYear;

/**
 * Le rejeu des calculs comptables sur les structures qui ont un exercice clos, base faisant foi (décidé
 * le 2026-11-20) : ce qui est écrit en base est juste, et chaque écart dit que le code d'aujourd'hui ne
 * refait plus ce qu'il a écrit. Rien ne se corrige en base sur un écart.
 *
 * Six contrôles relancent un calcul et le comparent à ce que la base garde ; la photo de la veille garde
 * ce qui n'a pas de référence en base (bilan, SIG, liasse) et le compare au passage suivant.
 *
 * Rien n'est écrit : readOnly() met chaque connexion en lecture seule dès l'ouverture de la première base
 * de structure, isReadOnly() le relit avant chaque structure, et un Lib qui tenterait une écriture lève,
 * ce que le rendu nomme.
 *
 * Les fonctions de comparaison et de classement ne lisent pas la base : le test les prend en mémoire.
 */
class RejeuLib {

	const OPENING = 'a-nouveaux';
	const ENTRY_BALANCE = 'bilan-entree';
	const RESULT = 'resultat';
	const ALLOCATION = 'affectation';
	const AMORTIZATION = 'dotations';
	const ARCHIVE = 'archive';
	const FEC = 'fec';
	const FEC_ORDER = 'fec-ordre';
	const VAT = 'tva';
	const PHOTO = 'photo';

	const CHECKS = [self::OPENING, self::ENTRY_BALANCE, self::RESULT, self::ALLOCATION, self::AMORTIZATION, self::ARCHIVE, self::FEC, self::FEC_ORDER, self::VAT, self::PHOTO];

	// Un contrôle qui se joue dans un autre : demandé seul, il fait jouer celui qui le porte
	const PARENTS = [
		self::ENTRY_BALANCE => self::OPENING,
		self::RESULT => self::OPENING,
		self::ALLOCATION => self::OPENING,
		self::FEC_ORDER => self::FEC,
	];

	/**
	 * Les contrôles à jouer pour ceux demandés, ou NULL quand un nom n'est pas un contrôle.
	 */
	public static function getChecks(array $requested): ?array {

		if(array_diff($requested, self::CHECKS) !== []) {
			return NULL;
		}

		foreach($requested as $check) {
			if(array_key_exists($check, self::PARENTS)) {
				$requested[] = self::PARENTS[$check];
			}
		}

		return array_values(array_intersect(self::CHECKS, $requested));

	}

	const INTENDED = 'voulu';
	const REGRESSION = 'regression';
	const DATA_MOVED = 'donnee-bougee';
	const STATE = 'etat';

	/**
	 * Les reprises FEC dont la base garde un écart venu du cabinet, mises de côté le 2026-11-20 : classes 2
	 * à 5 en écart entre le solde de N et les à-nouveaux de N+1 (les quatre premières de la liste),
	 * ouvertures de N+1 déséquilibrées (les quatre suivantes). Le décor des tests
	 * (StructureSetting::FIXTURE_STRUCTURES) l'est aussi : ses exercices sont écrits par les tests, pas
	 * par une structure.
	 */
	const SET_ASIDE_AT = '2026-11-20';
	#[\ClosedSource]
	const SET_ASIDE = [];

	/**
	 * Les ouvertures reprises d'un cabinet qui portent un écart de son fait, par structure, l'id de l'exercice
	 * ouvert : leurs écarts d'à-nouveaux sont un état, constant d'une nuit à l'autre, et les autres
	 * ouvertures de la structure restent contrôlées. Une reprise garde les écritures du cabinet telles
	 * quelles (PCG 112-2 ne reprend que des comptes de bilan, mais on ne requalifie pas sa comptabilité).
	 * Dans l'ordre des clés, une ouverture 2026 reprend au 13900000 le solde que l'exercice 2025 porte au 13910000,
	 * une ouverture 2022 porte en isOpening un écart d'arrondi de 0,88 au 658, et une ouverture 2025 reprend la
	 * perte de l'exercice 2023-2024 au 120 et non au 129 (PCG 1211-12, « peuvent utiliser »).
	 */
	#[\ClosedSource]
	const STATE_OPENINGS = [];

	/**
	 * Les dotations écrites par une clôture que le code ne refait plus, par structure, l'id de l'exercice et les
	 * comptes de l'écart : un état, constant d'une nuit à l'autre, et les autres comptes et exercices de la
	 * structure restent contrôlés. La clôture du 2026-04-21 d'un exercice 2025 a soldé une subvention
	 * d'investissement (131 au débit, 139 au crédit, de sa valeur) dont la reprise court jusqu'en 2030 : la
	 * simulation n'en écrit que la quote-part de l'année, et l'écriture d'un exercice clos ne se réécrit pas.
	 */
	#[\ClosedSource]
	const STATE_AMORTIZATIONS = [];

	/**
	 * Les écarts voulus, une entrée par règle qui change un calcul. Une entrée couvre un écart de son
	 * contrôle, sur une clé qui commence par l'un de ses préfixes (compte, case, document), quand la
	 * donnée qui le porte est antérieure à la date du commit : cette donnée a été écrite par le code
	 * d'avant la règle. Le même écart sur une donnée postérieure reste une régression présumée. La date
	 * porte l'heure quand une donnée du même jour que le commit est à départager.
	 *
	 * Forme : ['commit' => '<sha>', 'date' => 'AAAA-MM-JJ[ HH:MM:SS]', 'decision' => '<date, texte qui fonde>',
	 * 'check' => self::<contrôle>, 'keys' => ['<préfixe>', ...], 'legalCategory' => ?int,
	 * 'accountingType' => ?string]. Une entrée qu'aucun écart d'un passage complet ne couvre est périmée.
	 */
	const INTENDED_RULES = [
		// Avant, l'affectation partait sous le hash des à-nouveaux : sa ligne annulait celle du résultat au 120
		// ou au 129, et les capitaux propres (108, 110, 119) s'ouvraient déjà affectés
		['commit' => 'fddc5b06a775aaf8d804fca0f39fa159f57986d3', 'date' => '2026-08-20', 'decision' => '2026-08-20, l\'affectation du résultat prend son propre groupe (`rn`)', 'check' => self::OPENING, 'keys' => ['108', '110', '119', '120', '129'], 'legalCategory' => NULL, 'accountingType' => NULL],
		['commit' => 'fddc5b06a775aaf8d804fca0f39fa159f57986d3', 'date' => '2026-08-20', 'decision' => '2026-08-20, l\'affectation du résultat prend son propre groupe (`rn`)', 'check' => self::RESULT, 'keys' => ['120', '129'], 'legalCategory' => NULL, 'accountingType' => NULL],
		['commit' => 'fddc5b06a775aaf8d804fca0f39fa159f57986d3', 'date' => '2026-08-20', 'decision' => '2026-08-20, l\'affectation du résultat prend son propre groupe (`rn`)', 'check' => self::ALLOCATION, 'keys' => ['108', '120', '129'], 'legalCategory' => NULL, 'accountingType' => NULL],
		// L'en-tête du FEC prend la casse de l'article A47 A-1 du LPF (`Montantdevise`, `Idevise`) : la première
		// ligne du FEC d'une archive plus ancienne diffère
		['commit' => '0c3db40bc5b2fa2d629ef946bfbf714a7b614dff', 'date' => '2026-09-30', 'decision' => '2026-09-30, en-tête du FEC au format de l\'article A47 A-1 du LPF', 'check' => self::ARCHIVE, 'keys' => ['fec.ligne1'], 'legalCategory' => NULL, 'accountingType' => NULL],
		// Le corps du FEC et le plan archivés changent de CompteLib et de PieceRef, pas d'écriture : les montants
		// restent gardés par le contrôle du FEC contre le journal. L'entrée de 5726e8e757 porte aussi 81d9899309 et
		// a26e1f3dc9, qui le précèdent de quelques jours : une entrée à part pour chacun ne couvrirait aucune archive de plus
		['commit' => '06f35bb8082217826bb7b3cde296de81ac102444', 'date' => '2026-11-09 14:01:19', 'decision' => '2026-11-09, un numéro de tiers garde son numéro en CompteNum et prend le nom du tiers', 'check' => self::ARCHIVE, 'keys' => ['fec.ligne', 'accounting-plan.ligne'], 'legalCategory' => NULL, 'accountingType' => NULL],
		['commit' => '5726e8e75708aaf658fb0656ec1ca1f43d504c97', 'date' => '2026-11-18 22:58:13', 'decision' => '2026-11-12 et 2026-11-18, PieceRef prend le numéro de pièce (81d9899309), CompteLib est lu dans le plan de l\'exercice (a26e1f3dc9), puis dans ceux des autres exercices', 'check' => self::ARCHIVE, 'keys' => ['fec.ligne', 'accounting-plan.ligne'], 'legalCategory' => NULL, 'accountingType' => NULL],
		// Avant, le journal archivé lisait le nom d'un compte dans le plan du dernier exercice ouvert, et la balance
		// dans le dernier compte lu parmi les plans de tous les exercices : quand deux plans nomment autrement le même
		// numéro, une archive plus ancienne porte le nom d'un autre plan. L'entrée couvre le document entier : aucun
		// contrôle du rejeu ne garde à part les montants du journal et de la balance archivés
		['commit' => '6a52f45b444102a81ad5629011a62b5f59edbe72', 'date' => '2026-11-24 08:59:39', 'decision' => '2026-11-24, le journal et la balance archivés lisent le nom de chaque compte dans le plan de l\'exercice', 'check' => self::ARCHIVE, 'keys' => ['journal.ligne', 'balance.ligne'], 'legalCategory' => NULL, 'accountingType' => NULL],
		// Avant, le bilan archivé (bilan, bilan d'ouverture, bilan de clôture) lisait le nom d'un compte dans le plan du
		// dernier exercice : une archive plus ancienne peut donc porter le nom d'un autre plan. L'entrée couvre le
		// document entier : aucun contrôle du rejeu ne garde à part les montants du bilan archivé
		['commit' => 'c8cf7cc2aecc871211b5d6805756576211f57d89', 'date' => '2026-11-24 11:19:54', 'decision' => '2026-11-24, le bilan archivé lit le nom de chaque compte dans le plan de l\'exercice', 'check' => self::ARCHIVE, 'keys' => ['balance-sheet.ligne', 'opening.ligne', 'closing.ligne'], 'legalCategory' => NULL, 'accountingType' => NULL],
		// La clé d'un écart de TVA commence par sa case
		['commit' => '2e2d5e619fbf13a4e48c33498a792500382e84bb', 'date' => '2026-10-02 18:22:44', 'decision' => '2026-10-02, les subventions sortent de la case 0033 de la CA3', 'check' => self::VAT, 'keys' => ['case.0033'], 'legalCategory' => NULL, 'accountingType' => NULL],
		['commit' => '189cbac81847c16ac9572f776fb0416b6b784e97', 'date' => '2026-10-17 17:01:00', 'decision' => '2026-10-17, les ventes à 0 % passent de A1 en E2 (cases 0033 et 0979, avec la formule de A1)', 'check' => self::VAT, 'keys' => ['case.0033', 'case.0979'], 'legalCategory' => NULL, 'accountingType' => NULL],
		// Avant, sur un compte collectif de tiers dont l'ouverture portait des à-nouveaux nommés et une ligne sans tiers,
		// chaque tiers recevait son solde de clôture précédent en plus de son à-nouveau nommé : le total du compte restait
		// juste, sa part débitrice (actif) et sa part créditrice (dettes) non, et les totaux de ces deux rubriques avec elles
		['commit' => '0ce889bfbc71405d34f8b762e61ac5aafd3cbf54', 'date' => '2026-11-23 19:53:05', 'decision' => '2026-11-23, l\'ouverture d\'un compte collectif de tiers reprend la clôture précédente tiers par tiers (PCG art. 112-2)', 'check' => self::PHOTO, 'keys' => [
			'bilan.0.currentAssets.401.currentBrut', 'bilan.0.currentAssets.401.currentNet', 'bilan.0.debts.401.currentBrut', 'bilan.0.debts.401.currentNet',
			'bilan.0.currentAssets.404.currentBrut', 'bilan.0.currentAssets.404.currentNet', 'bilan.0.debts.404.currentBrut', 'bilan.0.debts.404.currentNet',
			'bilan.0.currentAssets.411.currentBrut', 'bilan.0.currentAssets.411.currentNet', 'bilan.0.debts.411.currentBrut', 'bilan.0.debts.411.currentNet',
			'bilan.1.currentAssets.currentBrut', 'bilan.1.currentAssets.currentNet', 'bilan.1.debts.currentBrut', 'bilan.1.debts.currentNet',
		], 'legalCategory' => NULL, 'accountingType' => NULL],
		// Avant, le registre d'un exercice portait aussi les fiches sans reprise acquises après sa clôture : un registre
		// archivé plus ancien liste des biens que la régénération n'y met plus
		['commit' => '09c9ad0e595d8305fda0acfa27ce49c92404ec2f', 'date' => '2026-12-02 22:12:17', 'decision' => '2026-12-02, le registre d\'un exercice ne porte plus une immobilisation acquise après sa clôture', 'check' => self::ARCHIVE, 'keys' => ['assets.ligne'], 'legalCategory' => NULL, 'accountingType' => NULL],
		// Avant, la valeur nette comptable du registre retranchait la valeur résiduelle, et sa valeur nette fiscale partait de
		// la base comptable sans ce que le fiscal avait déduit de l'excédent réintégré : un registre archivé plus ancien porte
		// d'autres valeurs nettes pour une fiche à valeur résiduelle ou dont la durée fiscale dépasse la durée comptable
		['commit' => '52b9e98275497c91b6c236a790018f9182163e54', 'date' => '2026-12-05 10:00:09', 'decision' => '2026-12-04, le registre dit la valeur nette comptable valeur résiduelle comprise, et la valeur nette fiscale sur le prix de revient', 'check' => self::ARCHIVE, 'keys' => ['assets.ligne'], 'legalCategory' => NULL, 'accountingType' => NULL],
		// Avant, le produit d'une pièce de régularisation de TVA entrait en E2 : la déclaration de TVA déposée plus
		// tôt porte une case 0033 que la régénération n'y met plus
		['commit' => '515f3751f6c8ee3fc00e4c35678b9ba4bf3a2cec', 'date' => '2026-12-15 11:01:26', 'decision' => '2026-12-15, le produit d\'une pièce de régularisation de TVA n\'entre plus en E2 (case 0033)', 'check' => self::VAT, 'keys' => ['case.0033'], 'legalCategory' => NULL, 'accountingType' => NULL],
	];

	/**
	 * Deux changements de code que le rejeu défait sur une archive des SIG plus ancienne, plutôt que de déclarer
	 * l'écart voulu : la clé d'un écart d'archive est la première ligne qui diffère, et une entrée de
	 * INTENDED_RULES couvrirait tout ce qui la suit. Avant 2037110b61, une cellule qui commence par +, - ou = ne
	 * recevait pas l'apostrophe de CsvLib::neutralizeFormulas(). Avant 7ea54b4fff, le 747 se rangeait dans les
	 * subventions d'exploitation, donc dans l'EBE, et non dans les autres produits d'exploitation (décidé le
	 * 2026-10-16) ; ce sont les trois seules lignes que le 747 fait bouger dans SigLib::compute(), le résultat
	 * d'exploitation prenant l'EBE et les autres produits ensemble. Le reste du classement relu par
	 * 7ea54b4fff et a96a8cd061 n'est pas défait : il reste contrôlé.
	 */
	const SIG_FORMULA_AT = '2026-09-22 23:14:51';
	const SIG_GRANT_AT = '2026-10-16 23:44:45';

	public static function isSetAside(\structure\Structure $eStructure): bool {
		return in_array($eStructure['id'], self::SET_ASIDE, TRUE) or $eStructure->isFixture();
	}

	/**
	 * Une copie partielle de la production ne porte pas toutes les bases de structure : la structure sans base se
	 * compte à part, et seule son absence, lue au catalogue du serveur, la range ainsi. Une exception levée sur une
	 * base présente reste une erreur du rejeu.
	 */
	public static function hasDatabase(\structure\Structure $eStructure): bool {
		return \data\SchemaLib::hasDatabase(\structure\StructureSetting::getDatabaseName($eStructure));
	}

	/**
	 * Une écriture tentée pendant le rejeu lève (« Cannot execute statement in a READ ONLY transaction ») :
	 * MySQL applique l'accès en lecture seule de la session à chaque transaction qui suit, autocommit compris.
	 * Une connexion par serveur (ModuleModel::db()), d'où la base commune et celle des structures.
	 */
	public static function readOnly(): void {

		foreach([\structure\Structure::model(), \journal\Operation::model()] as $mElement) {
			$mElement->pdo()->exec('SET SESSION TRANSACTION READ ONLY');
		}

	}

	/**
	 * Rend vrai quand chacune des deux connexions est en lecture seule. Sans elle, le rejeu ne part pas.
	 */
	public static function isReadOnly(): bool {

		foreach([\structure\Structure::model(), \journal\Operation::model()] as $mElement) {
			if((int)$mElement->pdo()->selectUnique('SELECT @@SESSION.transaction_read_only') !== 1) {
				return FALSE;
			}
		}

		return TRUE;

	}

	// Comparaisons, sans base

	/**
	 * Le solde signé de chaque compte, crédit positif, au centime.
	 */
	public static function sumByAccount(\Collection $cOperation): array {

		$sums = [];

		foreach($cOperation as $eOperation) {
			$sign = match($eOperation['type']) {
				\journal\Operation::CREDIT => 1,
				\journal\Operation::DEBIT => -1,
			};
			$sums[(string)$eOperation['accountLabel']] = ($sums[(string)$eOperation['accountLabel']] ?? 0.0) + $sign * $eOperation['amount'];
		}

		return array_map(fn($amount) => round($amount, 2), $sums);

	}

	/**
	 * Les sommes des écritures des immobilisations, le dérogatoire écrit avant ses comptes propres rangé sous eux : le 687
	 * nu sous le 68725, le 7876 sous le 78725 (PCG, art. 1221-68 et 1222-78). Une écriture passée au journal d'un exercice
	 * clos fait foi et ne se réécrit pas, alors que la simulation écrit aujourd'hui les comptes propres. Le rangement vaut
	 * des deux côtés : une reprise de dépréciation exceptionnelle de la même pièce, au 7876 elle aussi, s'y range de même
	 * et ne fait pas d'écart.
	 *
	 * @param array<string, float> $sums Les sommes par libellé de compte (sumByAccount())
	 * @return array<string, float>
	 */
	public static function mergeExcessAccounts(array $sums): array {

		$merged = [];

		foreach($sums as $accountLabel => $amount) {

			$accountLabel = (string)$accountLabel;

			if($accountLabel === \account\AccountLabelLib::pad((string)\account\AccountSetting::CHARGE_AMORTIZATION_EXCEPTIONAL_ACCOUNT_CLASS)) {
				$accountLabel = \account\AccountLabelLib::pad(\account\AccountSetting::EXCESS_AMORTIZATION_CHARGE_CLASS);
			} else if(\account\AccountLabelLib::isFromClass($accountLabel, \account\AccountSetting::RECOVERY_EXCEPTIONAL_ON_ASSET_DEPRECIATION)) {
				$accountLabel = \account\AccountLabelLib::pad(\account\AccountSetting::EXCESS_AMORTIZATION_RECOVERY_CLASS);
			}

			$merged[$accountLabel] = round(($merged[$accountLabel] ?? 0.0) + $amount, 2);

		}

		return $merged;

	}

	/**
	 * Les clés dont le montant diffère au centime, une clé absente d'un côté valant zéro.
	 *
	 * @return list<array{key: string, expected: float, base: float}>
	 */
	public static function compareAmounts(array $expected, array $base): array {

		$gaps = [];
		$keys = array_unique(array_merge(array_map(strval(...), array_keys($expected)), array_map(strval(...), array_keys($base))));
		sort($keys);

		foreach($keys as $key) {

			$amountExpected = round((float)($expected[$key] ?? 0.0), 2);
			$amountBase = round((float)($base[$key] ?? 0.0), 2);

			if(abs($amountExpected - $amountBase) >= 0.005) {
				$gaps[] = ['key' => $key, 'expected' => $amountExpected, 'base' => $amountBase];
			}

		}

		return $gaps;

	}

	/**
	 * Ce qui sépare deux contenus ligne à ligne : le nombre de lignes qui diffèrent, le numéro de la
	 * première, et celui de la première après l'en-tête, jamais leur texte, qui porte des libellés et des noms.
	 *
	 * @return array{lines: int, first: ?int, firstBody: ?int, countExpected: int, countBase: int}
	 */
	public static function compareLines(string $expected, string $base): array {

		$linesExpected = explode("\n", str_replace("\r\n", "\n", $expected));
		$linesBase = explode("\n", str_replace("\r\n", "\n", $base));

		$different = 0;
		$first = NULL;
		$firstBody = NULL;

		for($i = 0; $i < max(count($linesExpected), count($linesBase)); $i++) {

			if(($linesExpected[$i] ?? NULL) !== ($linesBase[$i] ?? NULL)) {
				$different++;
				$first ??= $i + 1;
				if($i > 0) {
					$firstBody ??= $i + 1;
				}
			}

		}

		return ['lines' => $different, 'first' => $first, 'firstBody' => $firstBody, 'countExpected' => count($linesExpected), 'countBase' => count($linesBase)];

	}

	/**
	 * Le premier numéro d'écriture qui précède un numéro d'à-nouveau, ou NULL : les écritures de reprise des
	 * soldes portent les premiers numéros de l'exercice (LPF, art. A47 A-1, VIII, 2°).
	 *
	 * @param list<array{number: ?int, isOpening: bool}> $lines
	 */
	public static function getNumberBeforeOpening(array $lines): ?int {

		$openingMax = NULL;
		$otherMin = NULL;

		foreach($lines as $line) {

			if($line['number'] === NULL) {
				continue;
			}

			if($line['isOpening']) {
				$openingMax = max($openingMax ?? $line['number'], $line['number']);
			} else {
				$otherMin = min($otherMin ?? $line['number'], $line['number']);
			}

		}

		if($openingMax === NULL or $otherMin === NULL or $otherMin > $openingMax) {
			return NULL;
		}

		return $otherMin;

	}

	/**
	 * Une écriture de reprise des soldes : une ligne d'à-nouveau, ou une ligne du groupe des à-nouveaux qui
	 * n'est ni l'affectation (`rn`) ni une extourne (`pn`), c'est-à-dire le résultat. Le hash aléatoire est
	 * hexadécimal : un `r` ou un `p` avant le `n` final ne vient que d'un marqueur.
	 */
	public static function isBalanceTakeover(bool $isOpening, string $hash): bool {
		return ($isOpening or preg_match('/(^|[^'.\journal\JournalSetting::HASH_LETTER_ALLOCATION.\journal\JournalSetting::HASH_LETTER_ACCRUAL.'])'.\journal\JournalSetting::HASH_LETTER_RETAINED.'$/', $hash) === 1);
	}

	/**
	 * Les feuilles numériques d'un calcul, à plat, sous un chemin de clés. Un morceau de chemin qui n'est pas
	 * un identifiant de code se remplace par son empreinte : une clé peut venir de la donnée.
	 */
	public static function flatten(mixed $value, string $path = ''): array {

		if(is_int($value) or is_float($value)) {
			return [$path => round((float)$value, 2)];
		}

		if($value instanceof \ArrayObject) {
			$value = $value->getArrayCopy();
		}

		if(is_array($value) === FALSE) {
			return [];
		}

		$values = [];

		foreach($value as $key => $child) {

			$key = (string)$key;

			if(preg_match('/^[A-Za-z0-9_-]{1,40}$/', $key) === 0) {
				$key = '#'.substr(hash('sha256', $key), 0, 8);
			}

			$values += self::flatten($child, $path === '' ? $key : $path.'.'.$key);

		}

		return $values;

	}

	/**
	 * La clé d'un écart telle que la sortie l'imprime. Celle d'une photo est un chemin du bilan, des SIG ou de la
	 * liasse, fait de noms de code que le filtre de sortie ne connaît pas : elle sort sous son empreinte, et la
	 * photo du dossier `photo=` la garde en clair.
	 */
	public static function getPrintedKey(array $gap): string {

		if($gap['check'] === self::PHOTO) {
			return '#'.substr(hash('sha256', $gap['key']), 0, 8);
		}

		return $gap['key'];

	}

	/**
	 * La fin d'une ligne ERREUR levée sur une base en retard sur le code rejoué : sa version et la tête, pour que la
	 * garde du matin sépare une base à migrer d'un défaut du code. Une base à la tête ou au-delà, et une structure qui
	 * n'a pas été lue, n'ajoutent rien. Une version en +5, celle d'une migration en cours ou abandonnée, est en retard.
	 */
	public static function getVersionSuffix(?int $version, int $head): string {

		if($version === NULL or $version >= $head) {
			return '';
		}

		return ' version='.$version.' tete='.$head;

	}

	/**
	 * La photo de la veille contre celle du jour. Une empreinte de donnée égale et un chiffre différent est
	 * une alerte ; une empreinte différente dit que la donnée a bougé, et la photo se remplace sans alerte.
	 *
	 * @return array{moved: bool, gaps: list<array{key: string, expected: float, base: float}>}
	 */
	public static function comparePhoto(array $before, array $after): array {

		if($before['fingerprint'] !== $after['fingerprint']) {
			return ['moved' => TRUE, 'gaps' => []];
		}

		// L'attendu est le chiffre du jour, la base celui de la veille
		return ['moved' => FALSE, 'gaps' => self::compareAmounts($after['values'], $before['values'])];

	}

	/**
	 * Le classement d'un écart : voulu quand une entrée le couvre sur une donnée antérieure à son commit,
	 * sinon régression présumée. La donnée bougée est décidée avant, par le contrôle qui le sait.
	 *
	 * @param array{check: string, key: string, dataDate: string, legalCategory: ?int, accountingType: ?string} $gap
	 * @return array{class: string, rule: ?int}
	 */
	public static function classify(array $gap, array $rules = self::INTENDED_RULES): array {

		foreach($rules as $index => $rule) {

			if(
				$rule['check'] !== $gap['check'] or
				($rule['legalCategory'] !== NULL and $rule['legalCategory'] !== $gap['legalCategory']) or
				($rule['accountingType'] !== NULL and $rule['accountingType'] !== $gap['accountingType'])
			) {
				continue;
			}

			$isKey = FALSE;

			foreach($rule['keys'] as $prefix) {
				if(self::isKeyCovered($gap['key'], $prefix)) {
					$isKey = TRUE;
				}
			}

			if($isKey and strcmp(substr($gap['dataDate'], 0, strlen($rule['date'])), $rule['date']) < 0) {
				return ['class' => self::INTENDED, 'rule' => $index];
			}

		}

		return ['class' => self::REGRESSION, 'rule' => NULL];

	}

	/**
	 * Le classement d'un écart quand son contrôle sait aussi dire que la donnée a bougé, ou que l'écart est
	 * un état : classify() d'abord, puis la classe du contrôle, qui ne remplace qu'une régression présumée.
	 * Un écart voulu le reste, sans quoi son entrée se dirait périmée.
	 *
	 * @return array{class: string, rule: ?int}
	 */
	public static function classifyWith(array $gap, ?string $class, array $rules = self::INTENDED_RULES): array {

		$classified = self::classify($gap, $rules);

		if($class !== NULL and $classified['class'] === self::REGRESSION) {
			$classified['class'] = $class;
		}

		return $classified;

	}

	/**
	 * Un préfixe couvre les clés qui commencent par lui. Un compte couvre ses sous-comptes (`108` couvre
	 * `10800000`), mais un numéro dans une clé de document ne se prolonge pas : `fec.ligne1` ne couvre pas
	 * `fec.ligne13`, `declaration` couvre `declaration3.case.0979`.
	 */
	public static function isKeyCovered(string $key, string $prefix): bool {

		if($key === $prefix) {
			return TRUE;
		}

		if(str_starts_with($key, $prefix) === FALSE) {
			return FALSE;
		}

		$isNumberCut = (ctype_digit(substr($prefix, -1)) and ctype_digit($key[strlen($prefix)]));

		return ctype_digit($prefix) or $isNumberCut === FALSE;

	}

	/**
	 * Les entrées qu'aucun écart classé voulu n'a employées.
	 */
	public static function getStaleRules(array $rulesUsed, array $rules = self::INTENDED_RULES): array {
		return array_values(array_diff(array_keys($rules), $rulesUsed));
	}

	/**
	 * Un exercice clos par une reprise FEC et non par la clôture de OTF : un import terminé, ou plus de la
	 * moitié de ses lignes au hash de l'import. Ses dotations sont celles du cabinet.
	 */
	public static function isReprise(int $importsDone, int $lines, int $linesImported): bool {
		return ($importsDone > 0 or ($lines > 0 and $linesImported * 2 > $lines));
	}

	// Lectures d'une structure, base ouverte

	private static function isFinancialYearReprise(FinancialYear $eFinancialYear): bool {

		$lines = \journal\Operation::model()
			->whereFinancialYear($eFinancialYear)
			->count();

		$linesImported = \journal\Operation::model()
			->whereFinancialYear($eFinancialYear)
			->where(new \Sql('hash LIKE "%'.\journal\JournalSetting::HASH_LETTER_FEC_IMPORT.'"'))
			->count();

		$importsDone = Import::model()
			->whereFinancialYear($eFinancialYear)
			->whereStatus(Import::DONE)
			->count();

		return self::isReprise($importsDone, $lines, $linesImported);

	}

	/**
	 * Tous les contrôles d'une structure, sur sa base déjà ouverte.
	 *
	 * @param array $checks les contrôles à jouer, parmi CHECKS
	 * @param ?array $photo la photo de la veille de la structure, NULL s'il n'y en a pas
	 * @return array{gaps: list<array>, counts: array<string, int>, errors: list<string>, photo: array}
	 */
	public static function replay(\structure\Structure $eStructure, array $checks, ?array $photo): array {

		$result = ['gaps' => [], 'counts' => array_fill_keys(self::CHECKS, 0), 'errors' => [], 'photo' => ['financialYears' => []], 'photoMoved' => 0];

		$cFinancialYear = FinancialYear::model()
			->select(FinancialYear::getSelection())
			->sort(['startDate' => SORT_ASC])
			->getCollection(index: 'id');

		// Le résultat passe par référence à chaque contrôle : une fonction fléchée capture par valeur
		$run = function(string $check, \Closure $callback) use (&$result, $checks) {
			self::runCheck($result, $check, $checks, self::isReadOnly(...), $callback);
		};

		foreach($cFinancialYear as $eFinancialYear) {

			if($eFinancialYear['status'] !== FinancialYear::CLOSE) {
				continue;
			}

			$eFinancialYearNext = FinancialYearLib::getNextFinancialYear($eFinancialYear);

			$run(self::OPENING, fn(array &$result) => self::checkOpening($result, $eStructure, $eFinancialYear, $eFinancialYearNext));
			$run(self::AMORTIZATION, fn(array &$result) => self::checkAmortization($result, $eStructure, $eFinancialYear));
			$run(self::FEC, fn(array &$result) => self::checkFec($result, $eFinancialYear));
			$run(self::PHOTO, fn(array &$result) => self::checkPhoto($result, $eStructure, $eFinancialYear, $photo));

		}

		$run(self::ARCHIVE, fn(array &$result) => self::checkArchives($result));
		$run(self::VAT, fn(array &$result) => self::checkVat($result, $eStructure));

		return $result;

	}

	/**
	 * Un contrôle demandé, joué sous la lecture seule relue juste avant : une connexion perdue en cours de
	 * structure se rouvre sans elle (Database::handleFailure()), et le contrôle ne part pas. Une exception
	 * du contrôle se compte en erreur, les autres contrôles de la structure jouent.
	 */
	public static function runCheck(array &$result, string $check, array $checks, \Closure $isReadOnly, \Closure $callback): void {

		if(in_array($check, $checks, TRUE) === FALSE) {
			return;
		}

		if($isReadOnly() === FALSE) {
			$result['errors'][] = $check.' lecture-seule-perdue';
			return;
		}

		try {
			$callback($result);
		} catch(\Throwable $e) {
			$result['errors'][] = $check.' '.get_class($e).' '.basename($e->getFile()).':'.$e->getLine();
		}

	}

	private static function addGap(array &$result, string $check, FinancialYear $eFinancialYear, string $key, float $expected, float $base, string $dataDate, ?string $class = NULL): void {

		$gap = [
			'check' => $check,
			'financialYear' => $eFinancialYear['id'],
			'key' => $key,
			'expected' => $expected,
			'base' => $base,
			'dataDate' => $dataDate,
			'legalCategory' => $eFinancialYear['legalCategory'],
			'accountingType' => $eFinancialYear['accountingType'],
		];

		$gap += self::classifyWith($gap, $class);

		$result['gaps'][] = $gap;

	}

	/**
	 * À-nouveaux, résultat et affectation d'une entreprise individuelle (PCG 112-2, C. com. L123-19). Les
	 * à-nouveaux se comparent aux lignes isOpening de N+1, compte par compte ; la ligne de résultat, qui ne
	 * porte pas le drapeau, au 120 ou au 129 du groupe des à-nouveaux ; l'affectation au groupe `rn`.
	 * La borne est la tenue, pas le régime fiscal : un micro-BA tenu en comptabilité a ses à-nouveaux, le
	 * livre des recettes n'en a pas.
	 *
	 * Après un micro-BA, la reprise est le bilan d'entrée (EntryBalanceLib::isEntryBalance()), une proposition
	 * que la structure ajuste, et non le solde de N : le rejeu la compare sous son propre contrôle, corrections
	 * comprises (getEntryBalanceExpected()), sans résultat ni affectation, puisque L123-19 n'y joue pas.
	 *
	 * Une écriture de N créée ou modifiée après les lignes d'ouverture de N+1 fait bouger le solde que le
	 * rejeu reprend : l'écart dit alors que la donnée a bougé, comme pour les dotations.
	 */
	private static function checkOpening(array &$result, \structure\Structure $eStructure, FinancialYear $eFinancialYear, FinancialYear $eFinancialYearNext): void {

		if($eFinancialYearNext->empty() or $eFinancialYearNext->isCashReceipts()) {
			return;
		}

		$isEntryBalance = EntryBalanceLib::isEntryBalance($eFinancialYear, $eFinancialYearNext);

		if($eFinancialYear->isCashReceipts() and $isEntryBalance === FALSE) {
			return;
		}

		$cOperationBase = \journal\Operation::model()
			->select(['accountLabel', 'amount', 'type', 'hash', 'isOpening', 'createdAt'])
			->whereFinancialYear($eFinancialYearNext)
			->whereDate($eFinancialYearNext['startDate'])
			->or(
				fn() => $this->whereIsOpening(TRUE),
				fn() => $this->where(new \Sql('hash LIKE "%'.\journal\JournalSetting::HASH_LETTER_RETAINED.'"')),
			)
			->getCollection();

		$cOperationOpening = $cOperationBase->find(fn($eOperation) => $eOperation['isOpening']);

		if($cOperationOpening->empty()) {
			return;
		}

		$dataDate = max($cOperationBase->getColumn('createdAt'));
		$openedAt = min($cOperationOpening->getColumn('createdAt'));

		$operationsMoved = \journal\Operation::model()
			->whereFinancialYear($eFinancialYear)
			->or(
				fn() => $this->whereCreatedAt('>', $openedAt),
				fn() => $this->whereUpdatedAt('>', $openedAt),
			)
			->count();

		if(in_array($eFinancialYearNext['id'], self::STATE_OPENINGS[$eStructure['id']] ?? [], TRUE)) {
			$class = self::STATE;
		} else if($operationsMoved > 0) {
			$class = self::DATA_MOVED;
		} else {
			$class = NULL;
		}

		$check = $isEntryBalance ? self::ENTRY_BALANCE : self::OPENING;

		$result['counts'][$check]++;

		$cOperationExpected = OpeningLib::getRetainedEarningsToWrite($eFinancialYear, $eFinancialYearNext, 'rejeu');

		if($isEntryBalance) {
			$cOperationExpected = self::getEntryBalanceExpected($eFinancialYear, $eFinancialYearNext, $cOperationExpected, self::sumByAccount($cOperationOpening));
		}

		// Une reprise FEC écrit la ligne de résultat avec les à-nouveaux, sous le hash de l'import : elle se
		// compare avec eux, et l'ouverture n'a ni résultat ni affectation à part
		$isOpeningWritten = $cOperationOpening->find(fn($eOperation) => self::isBalanceTakeover(FALSE, $eOperation['hash']))->notEmpty();

		if($isEntryBalance === FALSE and $isOpeningWritten === FALSE) {
			$cOperationExpected->mergeCollection(OpeningLib::getResultOperation($eFinancialYear, $eFinancialYearNext, 'rejeu', 'rejeu-rn')->find(fn($eOperation) => $eOperation['hash'] === 'rejeu'));
		}

		foreach(self::compareAmounts(self::sumByAccount($cOperationExpected), self::sumByAccount($cOperationOpening)) as $gap) {
			self::addGap($result, $check, $eFinancialYear, $gap['key'], $gap['expected'], $gap['base'], $dataDate, $class);
		}

		if($isEntryBalance or $isOpeningWritten === FALSE) {
			return;
		}

		$cOperationResult = OpeningLib::getResultOperation($eFinancialYear, $eFinancialYearNext, 'rejeu', 'rejeu-rn');

		$isResultAccount = fn($eOperation) => in_array(substr($eOperation['accountLabel'], 0, 3), [\account\AccountSetting::PROFIT_RESULT_CLASS, \account\AccountSetting::LOSS_RESULT_CLASS], TRUE);
		$isAllocation = fn($eOperation) => str_ends_with($eOperation['hash'], \journal\JournalSetting::HASH_LETTER_ALLOCATION.\journal\JournalSetting::HASH_LETTER_RETAINED);

		$result['counts'][self::RESULT]++;

		$expected = self::sumByAccount($cOperationResult->find(fn($eOperation) => $eOperation['hash'] === 'rejeu' and $isResultAccount($eOperation)));
		$base = self::sumByAccount($cOperationBase->find(fn($eOperation) => $eOperation['isOpening'] === FALSE and self::isBalanceTakeover(FALSE, $eOperation['hash']) and $isResultAccount($eOperation)));

		foreach(self::compareAmounts($expected, $base) as $gap) {
			self::addGap($result, self::RESULT, $eFinancialYear, $gap['key'], $gap['expected'], $gap['base'], $dataDate, $class);
		}

		// En société, l'affectation se date du procès-verbal et se saisit à part (ResultAllocationLib)
		if($eFinancialYearNext->isIndividual() === FALSE) {
			return;
		}

		$result['counts'][self::ALLOCATION]++;

		$expected = self::sumByAccount($cOperationResult->find(fn($eOperation) => $eOperation['hash'] === 'rejeu-rn'));
		$base = self::sumByAccount($cOperationBase->find($isAllocation));

		foreach(self::compareAmounts($expected, $base) as $gap) {
			self::addGap($result, self::ALLOCATION, $eFinancialYear, $gap['key'], $gap['expected'], $gap['base'], $dataDate, $class);
		}

	}

	/**
	 * Les à-nouveaux que l'ouverture devait écrire au bilan d'entrée qui suit un micro-BA, tenu en compta complète
	 * ou au livre des recettes : la proposition, avec les corrections de la structure appliquées par le produit
	 * (EntryBalanceLib::applyCorrections()), à-nouveaux seuls, comme les lignes de la base qu'ils rejoignent.
	 *
	 * Après un micro-BA tenu en compta complète, l'ouverture ne garde pas les valeurs saisies, seulement les lignes
	 * qu'elles fixent : le rejeu les relit sur la base (getEntryBalanceCorrections()), et le produit en refait le
	 * reste, dont le compte de l'exploitant. Les valeurs saisies n'étant conservées nulle part, le rejeu tient pour
	 * justes le stock et le 491 qu'il relit. Sur ces deux comptes et le 108, il vérifie encore leur équilibre et les
	 * plafonds : un 491 au-delà de ce que portent les créances corrigeables, un 491 au débit, un stock au crédit ou
	 * absent de la proposition restent des écarts. Il ne voit plus une dépréciation écrite TTC au lieu de hors taxes,
	 * ni un stock écrit à une autre valeur, quand le 108 suit l'une ou l'autre. Une ligne de stock oubliée sort en
	 * écart au 108 seul, sans que le compte fautif soit nommé.
	 *
	 * Après un livre des recettes, l'écran poste le solde et le sens de chaque compte bancaire, le solde d'un cahier,
	 * celui de la TVA et la durée d'un bien repris : le rejeu les relit sur la base et sur la fiche du bien
	 * (getEntryBalanceBookInput()), ne poste que ce que l'écran admet, et les passe par buildCorrections() comme lui ;
	 * le produit en recompose les à-nouveaux, dont le compte de l'exploitant. Restent des écarts : une ligne écrite sur
	 * un autre compte que le sien (un 512 sur un autre numéro, la TVA aux deux comptes ou au compte de l'autre sens, une
	 * TVA chez un non assujetti), un compte hors proposition, un cahier écrit dans l'autre sens, un 108 qui ne suit pas
	 * les saisies, et toute ligne qui garde sa proposition (dettes, créances, 4458x, biens non repris). Ne sont plus des
	 * écarts, dès que le 108 suit : le montant et le sens de chaque 512, la répartition entre les comptes d'un même
	 * numéro, le montant de la TVA, le montant d'un cahier, et la valeur retenue d'un bien repris, que sa fiche porte.
	 * Une créance dépréciée au 491 et un stock ajouté, que le rejeu ne relit pas, restent des écarts faux.
	 */
	public static function getEntryBalanceExpected(FinancialYear $eFinancialYearPrevious, FinancialYear $eFinancialYear, \Collection $cOperationProposal, array $base): \Collection {

		if($eFinancialYearPrevious->isCashReceipts()) {
			$corrections = EntryBalanceLib::buildCorrections($eFinancialYearPrevious, $eFinancialYear, self::getEntryBalanceBookInput($eFinancialYearPrevious, $eFinancialYear, $cOperationProposal, $base));
		} else {
			$corrections = self::getEntryBalanceCorrections($cOperationProposal, $base);
		}

		return EntryBalanceLib::applyCorrections($cOperationProposal, $eFinancialYearPrevious, $eFinancialYear, $corrections, 'rejeu')
			->find(fn($eOperation) => $eOperation['isOpening']);

	}

	/**
	 * Ce que l'écran d'une ouverture qui suit un livre a posté, relu sur ses à-nouveaux (`$base`, sumByAccount(), le
	 * crédit en positif), dans la forme de EntryBalanceLib::getBookInput() : la proposition, le solde relu de
	 * chaque compte de trésorerie et de la TVA, avec son sens, et la durée d'un bien repris (getEntryBalanceBookAsset()).
	 *
	 * Plusieurs comptes de trésorerie sur un même numéro ne se distinguent pas à la lecture : un seul prend ce que
	 * les autres n'expliquent pas, les autres comptes bancaires à zéro, les autres cahiers à leur solde proposé. C'est
	 * le dernier compte bancaire du numéro, qui porte un solde de l'un ou l'autre sens, et le dernier cahier seulement
	 * quand le numéro n'a aucun compte bancaire : un cahier ne prend pas de sens (buildBookAmount()), donc relu dans
	 * l'autre sens, il garde sa proposition et l'écart demeure. La comparaison se fait par compte, la répartition n'y
	 * change rien.
	 *
	 * La TVA prend le sens du solde de ses deux comptes, le compte suivant le sens : une ouverture qui écrit les deux,
	 * ou la TVA au compte de l'autre sens, reste un écart.
	 */
	public static function getEntryBalanceBookInput(FinancialYear $eFinancialYearPrevious, FinancialYear $eFinancialYear, \Collection $cOperationProposal, array $base): array {

		$input = EntryBalanceLib::getBookInput($cOperationProposal);

		$operationsByAccount = [];

		foreach($cOperationProposal as $eOperation) {

			if($eOperation['entryKey'] === NULL) {
				continue;
			}

			if($eOperation['entryRule'] === EntryBalanceLib::RULE_TREASURY) {
				$operationsByAccount[(string)$eOperation['accountLabel']][] = $eOperation;
			}

			if($eOperation['entryRule'] === EntryBalanceLib::RULE_ASSET and $eOperation['entryDurationFromAsset'] === FALSE) {
				$input = self::getEntryBalanceBookAsset($eFinancialYearPrevious, $eFinancialYear, $eOperation, $input);
			}

		}

		foreach($operationsByAccount as $accountLabel => $operations) {

			$balance = $base[$accountLabel] ?? 0.0;

			$operationsBank = array_filter($operations, fn($eOperation) => $eOperation['eBankAccount']->notEmpty());
			$eOperationLast = ($operationsBank === []) ? end($operations) : end($operationsBank);

			foreach($operations as $eOperation) {

				if($eOperation === $eOperationLast) {
					continue;
				}

				if($eOperation['eBankAccount']->notEmpty()) {
					$input['amount'][$eOperation['entryKey']] = '0';
					$input['type'][$eOperation['entryKey']] = \journal\Operation::DEBIT;
				} else {
					$balance -= match($eOperation['type']) {
						\journal\Operation::CREDIT => $eOperation['amount'],
						\journal\Operation::DEBIT => -$eOperation['amount'],
					};
				}

			}

			$balance = round($balance, 2);

			if($eOperationLast['eBankAccount']->notEmpty()) {

				$input['amount'][$eOperationLast['entryKey']] = (string)abs($balance);
				$input['type'][$eOperationLast['entryKey']] = ($balance > 0.0) ? \journal\Operation::CREDIT : \journal\Operation::DEBIT;

			} else {

				$amount = match($eOperationLast['type']) {
					\journal\Operation::CREDIT => $balance,
					\journal\Operation::DEBIT => -$balance,
				};

				if($amount >= 0.0) {
					$input['amount'][$eOperationLast['entryKey']] = (string)$amount;
				}

			}

		}

		$eOperationVat = $cOperationProposal->find(fn($eOperation) => $eOperation['entryRule'] === EntryBalanceLib::RULE_VAT and $eOperation['entryKey'] !== NULL)->first();

		if($eOperationVat !== NULL) {

			$balance = round(($base[\account\AccountLabelLib::pad(\account\AccountSetting::VAT_DEBIT_CLASS)] ?? 0.0) + ($base[\account\AccountLabelLib::pad(\account\AccountSetting::VAT_CREDIT_CLASS)] ?? 0.0), 2);

			$input['amount'][$eOperationVat['entryKey']] = (string)abs($balance);
			$input['type'][$eOperationVat['entryKey']] = ($balance > 0.0) ? \journal\Operation::CREDIT : \journal\Operation::DEBIT;

		}

		return $input;

	}

	/**
	 * La durée restante et la valeur retenue d'un bien repris au passage au réel, relues sur sa fiche :
	 * l'ouverture y a écrit la durée totale, écoulé compris, et le cumul qui laisse la valeur retenue
	 * (\asset\AssetLib::updateEntryBalance()), et aucune autre trace ne garde la durée saisie. Resté au micro-BA, la
	 * fiche reprise porte sa durée d'usage, que la proposition lit déjà (`entryDurationFromAsset`) : seule une fiche
	 * que l'ouverture n'a pas reprise arrive ici.
	 *
	 * Une fiche que cette ouverture n'a pas reprise, ou dont la durée a changé depuis au point que l'écran la
	 * refuserait, reçoit la plus courte durée admise, sans valeur retenue : la durée n'est là que pour que
	 * buildCorrections() ne refuse pas l'ouverture entière, et la ligne du bien, que la base ne porte pas ainsi,
	 * sort en écart. Une valeur retenue que l'écran refuserait ne se poste pas non plus : la proposée reste
	 * l'attendu, et l'écart sort au 28x.
	 */
	private static function getEntryBalanceBookAsset(FinancialYear $eFinancialYearPrevious, FinancialYear $eFinancialYear, \journal\Operation $eOperation, array $input): array {

		$key = $eOperation['entryKey'];
		$eAsset = $eOperation['eAsset'];

		$remaining = ($eAsset['resumeDate'] === $eFinancialYear['startDate']) ? $eAsset['fiscalDuration'] - $eOperation['entryElapsed'] : 0;
		$isRead = ($remaining >= 1 and $eOperation['entryElapsed'] + $remaining <= \asset\AssetSetting::AMORTIZATION_DURATION_MAX);

		if($isRead === FALSE) {
			$input['duration'][$key] = '1';
			return $input;
		}

		$input['duration'][$key] = (string)$remaining;

		$proposed = EntryBalanceLib::getAssetOperation($eAsset, $eFinancialYearPrevious, $eFinancialYear, $remaining)['entryProposed'];
		$retained = round($eAsset['value'] - $eAsset['economicAmortization'], 2);

		if($retained <= $proposed and $retained >= $eAsset['residualValue']) {
			$input['amount'][$key] = (string)$retained;
		}

		return $input;

	}

	/**
	 * Les corrections qu'une ouverture a reçues, relues sur ses à-nouveaux (`$base`, sumByAccount()), dans la
	 * forme de EntryBalanceLib::buildCorrections(). Un stock corrigeable prend la valeur que porte son compte.
	 * Le 491 écrit au-delà de la proposition va aux créances corrigeables dans leur ordre, chacune
	 * jusqu'à la part hors taxes de son nominal, au-delà de laquelle aucune valeur retenue ne descend : la
	 * comparaison est faite par compte, la répartition n'y change rien, et un reste qu'aucune créance ne porte
	 * demeure un écart.
	 *
	 * La valeur retenue d'une créance n'est pas arrondie, parce que applyCorrections() arrondit lui-même au
	 * centime l'écart qu'il en tire, et l'arrondir ici ne changerait pas la dépréciation.
	 */
	public static function getEntryBalanceCorrections(\Collection $cOperationProposal, array $base): array {

		$corrections = [];

		$accountLabelDepreciation = \account\AccountLabelLib::pad(\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEPRECIATION_CLASS);
		$depreciation = round(($base[$accountLabelDepreciation] ?? 0.0) - (self::sumByAccount($cOperationProposal)[$accountLabelDepreciation] ?? 0.0), 2);

		foreach($cOperationProposal as $eOperation) {

			if($eOperation['entryKey'] === NULL) {
				continue;
			}

			if($eOperation['entryRule'] === EntryBalanceLib::RULE_STOCK) {

				// Un stock est ouvert au débit, que sumByAccount() compte en négatif
				$retained = round(-($base[(string)$eOperation['accountLabel']] ?? 0.0), 2);

				if($retained >= 0.0 and $retained !== $eOperation['entryProposed']) {
					$corrections[$eOperation['entryKey']] = $retained;
				}

			} else if(
				$eOperation['entryRule'] === EntryBalanceLib::RULE_RECEIVABLE and
				$depreciation > 0.0 and
				$eOperation['entryHtRatio'] > 0.0
			) {

				$depreciationReceivable = min($depreciation, round($eOperation['entryProposed'] * $eOperation['entryHtRatio'], 2));

				if($depreciationReceivable > 0.0) {
					$corrections[$eOperation['entryKey']] = $eOperation['entryProposed'] - $depreciationReceivable / $eOperation['entryHtRatio'];
					$depreciation = round($depreciation - $depreciationReceivable, 2);
				}

			}

		}

		return $corrections;

	}

	/**
	 * Dotations d'un exercice clos dans OTF : la simulation de la clôture contre les lignes au hash des
	 * immobilisations datées du dernier jour, où la clôture les écrit. La reprise d'une subvention affectée à des
	 * biens n'est pas recalculée, la simulation rend celle que la clôture a enregistrée
	 * (AmortizationLib::computeGrantQuotePart()). Une cession écrit sous le même hash
	 * à sa date. Une dotation d'un exercice clos ne se recalcule pas (PCG 214-14, 1031-4) : quand une fiche a
	 * été modifiée après la clôture, la simulation lit la fiche d'aujourd'hui et l'écart dit que la donnée a
	 * bougé.
	 */
	private static function checkAmortization(array &$result, \structure\Structure $eStructure, FinancialYear $eFinancialYear): void {

		if($eFinancialYear->isCashReceipts()) {
			return;
		}

		if(self::isFinancialYearReprise($eFinancialYear)) {
			return;
		}

		$cOperationBase = \journal\Operation::model()
			->select(['accountLabel', 'amount', 'type', 'hash', 'createdAt'])
			->whereFinancialYear($eFinancialYear)
			->whereDate($eFinancialYear['endDate'])
			->where(new \Sql('hash LIKE "%'.\journal\JournalSetting::HASH_LETTER_ASSETS.'"'))
			->getCollection();

		// Une mise en service datée du dernier jour passe sous le même hash, du 23 au compte du bien : ce n'est pas
		// une écriture de la clôture, que la simulation refait
		$hashesInProgress = $cOperationBase
			->find(fn($eOperation) => \account\AccountLabelLib::isFromClass($eOperation['accountLabel'], \account\AccountSetting::IN_PROGRESS_ASSETS_CLASS))
			->getColumn('hash');

		$cOperationBase = $cOperationBase->find(fn($eOperation) => in_array($eOperation['hash'], $hashesInProgress, TRUE) === FALSE);

		$cAsset = \asset\AssetLib::getAssetsByFinancialYear($eFinancialYear);
		\asset\AmortizationLib::simulate($eFinancialYear, $cAsset, withAmortized: TRUE);

		$cAssetGrant = \asset\AssetLib::getGrantsByFinancialYear($eFinancialYear);
		\asset\AmortizationLib::simulateGrants($eFinancialYear, $cAssetGrant, withRecovered: TRUE);

		$cOperationExpected = new \Collection();

		foreach([$cAsset, $cAssetGrant] as $cAssetSimulated) {
			foreach($cAssetSimulated as $eAsset) {
				$cOperationExpected->mergeCollection($eAsset['operations']->find(fn($eOperation) => $eOperation['date'] === $eFinancialYear['endDate']));
			}
		}

		foreach($cAssetGrant as $eAsset) {
			$cOperationExpected->mergeCollection(self::getGrantEndOperations($eFinancialYear, $eAsset, \asset\AmortizationLib::isGrantSettledBefore($eAsset, $eFinancialYear)));
		}

		if($cOperationBase->empty() and $cOperationExpected->empty()) {
			return;
		}

		$result['counts'][self::AMORTIZATION]++;

		$dataDate = $cOperationBase->empty() ? (string)$eFinancialYear['closeDate'] : max($cOperationBase->getColumn('createdAt'));

		$assetIds = array_merge($cAsset->getIds(), $cAssetGrant->getIds());

		$assetsMoved = ($assetIds === [] or $eFinancialYear['closeDate'] === NULL) ? 0 : \asset\Asset::model()
			->whereId('IN', $assetIds)
			->whereUpdatedAt('>', $eFinancialYear['closeDate'].' 23:59:59')
			->count();

		foreach(self::compareAmounts(self::mergeExcessAccounts(self::sumByAccount($cOperationExpected)), self::mergeExcessAccounts(self::sumByAccount($cOperationBase))) as $gap) {

			if(self::isStateAmortization($eStructure['id'], $eFinancialYear['id'], $gap['key'])) {
				$class = self::STATE;
			} else if($assetsMoved > 0) {
				$class = self::DATA_MOVED;
			} else {
				$class = NULL;
			}

			self::addGap($result, self::AMORTIZATION, $eFinancialYear, $gap['key'], $gap['expected'], $gap['base'], $dataDate, $class);

		}

	}

	/**
	 * Un écart de dotations que STATE_AMORTIZATIONS déclare, sur le compte exact et l'exercice exact.
	 */
	public static function isStateAmortization(int $structureId, int $financialYearId, string $accountLabel, array $states = self::STATE_AMORTIZATIONS): bool {
		return in_array($accountLabel, $states[$structureId][$financialYearId] ?? [], TRUE);
	}

	/**
	 * Le solde de la subvention que la clôture écrit quand sa reprise s'achève (étape 4 de
	 * AmortizationLib::amortizeGrant()), que la simulation n'écrit pas : le 131 ou le 138 au débit, le 139 au
	 * crédit, de sa valeur. Il n'est écrit qu'une fois : rien n'est attendu quand un exercice antérieur l'a déjà
	 * passé (AmortizationLib::isGrantSettledBefore()). Ce qui est repris se lit sur les dotations enregistrées
	 * jusqu'à la fin de l'exercice, celle de l'exercice comprise, puisque l'exercice est clos et que les suivants
	 * ont pu l'être.
	 */
	public static function getGrantEndOperations(FinancialYear $eFinancialYear, \asset\Asset $eAsset, bool $isSettledBefore): \Collection {

		if($isSettledBefore or $eAsset['operations']->empty()) {
			return new \Collection();
		}

		$amortizedTotalValue = $eAsset['cAmortization']
			->find(fn($eAmortization) => $eAmortization['type'] === \asset\Amortization::ECONOMIC and $eAmortization['date'] <= $eFinancialYear['endDate'])
			->sum('amount');

		if($eAsset['resumeDate'] !== NULL) {
			$amortizedTotalValue += $eAsset['economicAmortization'];
		}

		if(\asset\AmortizationLib::isGrantEnded($eAsset, $eFinancialYear, round($amortizedTotalValue, 2)) === FALSE) {
			return new \Collection();
		}

		return new \Collection([
			new \journal\Operation(['accountLabel' => $eAsset['accountLabel'], 'amount' => (float)$eAsset['value'], 'type' => \journal\OperationElement::DEBIT]),
			new \journal\Operation(['accountLabel' => \account\AccountLabelLib::pad(\account\AccountSetting::INVESTMENT_GRANT_AMORTIZATION_CLASS), 'amount' => (float)$eAsset['value'], 'type' => \journal\OperationElement::CREDIT]),
		]);

	}

	/**
	 * Le FEC d'un exercice clos contre son journal : lignes, débit et crédit par compte, numéros. Puis l'ordre
	 * des numéros : la reprise des soldes porte les premiers (LPF, art. A47 A-1, VIII, 2°). La reprise, ce
	 * sont les lignes isOpening et la ligne de résultat du groupe des à-nouveaux ; l'affectation (`rn`) et les
	 * extournes (`pn`) sont des écritures de l'exercice. La numérotation suit la date puis l'id
	 * (OperationLib::lockWhere()) : un écart y dit un état du produit, constant d'une nuit à l'autre, et se
	 * classe à part. Un exercice repris d'un cabinet garde ses numéros : il n'est pas jugé.
	 */
	private static function checkFec(array &$result, FinancialYear $eFinancialYear): void {

		$fec = FecLib::generate($eFinancialYear, withZeroLines: TRUE);
		array_shift($fec);

		$cOperation = \journal\Operation::model()
			->select(['accountLabel', 'amount', 'type', 'number', 'isOpening', 'hash'])
			->whereFinancialYear($eFinancialYear)
			->getCollection();

		$result['counts'][self::FEC]++;

		$expected = ['lignes' => count($fec), 'numeros' => 0];
		$base = ['lignes' => $cOperation->count()];

		foreach($fec as $line) {
			$expected['compte.'.$line[4]] = ($expected['compte.'.$line[4]] ?? 0.0) + self::getFecAmount($line);
			$expected['numeros'] += (int)$line[2];
		}

		foreach(self::sumByAccount($cOperation) as $accountLabel => $amount) {
			$base['compte.'.$accountLabel] = $amount;
		}

		$base['numeros'] = array_sum(array_map(fn($number) => (int)$number, $cOperation->getColumn('number')));

		foreach(self::compareAmounts($expected, $base) as $gap) {
			self::addGap($result, self::FEC, $eFinancialYear, $gap['key'], $gap['expected'], $gap['base'], (string)$eFinancialYear['closeDate']);
		}

		if(self::isFinancialYearReprise($eFinancialYear)) {
			return;
		}

		$result['counts'][self::FEC_ORDER]++;

		$lines = [];

		foreach($cOperation as $eOperation) {
			$lines[] = ['number' => $eOperation['number'], 'isOpening' => self::isBalanceTakeover($eOperation['isOpening'], (string)$eOperation['hash'])];
		}

		$number = self::getNumberBeforeOpening($lines);

		if($number !== NULL) {
			self::addGap($result, self::FEC_ORDER, $eFinancialYear, 'numero', (float)$number, 0.0, (string)$eFinancialYear['closeDate'], self::STATE);
		}

	}

	/**
	 * Le solde d'une ligne du FEC, crédit positif comme sumByAccount() : Credit moins Debit, chacun lu comme un
	 * nombre. Une reprise garde les montants du cabinet tels quels, un crédit négatif compris (-6816,36 en
	 * colonne Credit), et un signe accolé à la chaîne en ferait --6816.36, que PHP lit 0.
	 */
	public static function getFecAmount(array $line): float {

		[$debit, $credit] = [$line[11], $line[12]];

		\Filter::normalize('float', $debit);
		\Filter::normalize('float', $credit);

		return (float)$credit - (float)$debit;

	}

	/**
	 * Chaque document d'une archive de clôture, régénéré par le générateur qui l'a écrit.
	 */
	private static function checkArchives(array &$result): void {

		$cArchiveDocument = ArchiveDocument::model()
			->select(['id'])
			->join(Archive::model(), 'm1.archive = m2.id')
			->where('m2.reason', Archive::CLOSING)
			->getCollection();

		// Par exercice et date d'archive : un exercice a ses documents archivés au même instant
		$movedByArchive = [];

		foreach($cArchiveDocument->getIds() as $archiveDocumentId) {

			$eArchiveDocument = ArchiveDocument::model()
				->select(ArchiveDocument::getSelection() + [
					'archive' => Archive::getSelection() + [
						'financialYear' => FinancialYear::getSelection(),
					],
				])
				->whereId($archiveDocumentId)
				->get();

			$result['counts'][self::ARCHIVE]++;

			if(Document::getKind($eArchiveDocument['type']) === ArchiveSetting::SIG) {
				$csv = self::generateSigAsArchived($eArchiveDocument['archive']['financialYear'], (string)$eArchiveDocument['archive']['createdAt']);
			} else {
				$csv = ArchiveDocumentLib::generate($eArchiveDocument);
			}

			if(hash('sha256', $csv) === $eArchiveDocument['sha256']) {
				continue;
			}

			$lines = self::compareLines($csv, $eArchiveDocument['csv']);

			$eFinancialYear = $eArchiveDocument['archive']['financialYear'];
			$archivedAt = (string)$eArchiveDocument['archive']['createdAt'];
			$movedKey = $eFinancialYear['id'].'@'.$archivedAt;

			$movedByArchive[$movedKey] ??= self::countMovedSince($eFinancialYear, $archivedAt);

			$class = self::isDocumentMoved($eArchiveDocument['type'], $movedByArchive[$movedKey]) ? self::DATA_MOVED : NULL;

			// Clé du document : son type, puis la première ligne qui diffère ; les montants sont des nombres de lignes.
			// L'en-tête se juge à part, pour qu'un en-tête changé ne cache pas un écart plus bas.
			if($lines['first'] === 1) {
				self::addGap($result, self::ARCHIVE, $eFinancialYear, $eArchiveDocument['type'].'.ligne1', (float)$lines['countExpected'], (float)$lines['countBase'], $archivedAt, $class);
			}

			if($lines['firstBody'] !== NULL) {
				self::addGap($result, self::ARCHIVE, $eFinancialYear, $eArchiveDocument['type'].'.ligne'.$lines['firstBody'], (float)$lines['countExpected'], (float)$lines['countBase'], $archivedAt, $class);
			}

		}

	}

	/**
	 * Le document des SIG régénéré tel que le code de la date de l'archive l'aurait écrit, pour les deux
	 * changements de SIG_FORMULA_AT et SIG_GRANT_AT seulement.
	 */
	public static function generateSigAsArchived(FinancialYear $eFinancialYear, string $archivedAt): string {

		$values = \overview\SigLib::compute($eFinancialYear);

		if($values !== [] and strcmp($archivedAt, self::SIG_GRANT_AT) < 0) {

			$grant = \journal\Operation::model()
				->select(['amount' => new \Sql('COALESCE(SUM(IF(type = "'.\journal\Operation::CREDIT.'", amount, -amount)), 0)', 'float')])
				->whereFinancialYear($eFinancialYear)
				->whereAccountLabel('LIKE', \account\AccountSetting::INVESTMENT_GRANT_TO_RESULT_CLASS.'%')
				->get()['amount'];

			$values = self::getSigGrantUndone($values, $grant);

		}

		return self::getSigAsArchived(\util\CsvLib::toCsv(ArchiveDocumentLib::getSigDocument($values)), $archivedAt);

	}

	/**
	 * Les soldes des SIG avec le 747 rangé comme avant SIG_GRANT_AT : dans les subventions d'exploitation et
	 * l'EBE, hors des autres produits d'exploitation, au centime de ce que l'exercice porte au 747.
	 */
	public static function getSigGrantUndone(array $values, float $grant): array {

		$values[\overview\SigLib::SUBVENTIONS_EXPLOITATION] = round($values[\overview\SigLib::SUBVENTIONS_EXPLOITATION] + $grant, 2);
		$values[\overview\SigLib::EBE] = round($values[\overview\SigLib::EBE] + $grant, 2);
		$values[\overview\SigLib::AUTRES_PRODUITS_EXPLOITATION] = round($values[\overview\SigLib::AUTRES_PRODUITS_EXPLOITATION] - $grant, 2);

		return $values;

	}

	/**
	 * Le CSV des SIG que l'archive aurait gardé : sans l'apostrophe que CsvLib::neutralizeFormulas() met devant un
	 * libellé qui commence par +, - ou =, quand l'archive précède SIG_FORMULA_AT. Seule cette apostrophe part : le
	 * libellé est la première cellule, entre guillemets quand il porte une espace.
	 */
	public static function getSigAsArchived(string $csv, string $archivedAt): string {

		$csv = trim($csv);

		if(strcmp($archivedAt, self::SIG_FORMULA_AT) >= 0) {
			return $csv;
		}

		return preg_replace('/^("?)\'([=+\-])/m', '$1$2', $csv);

	}

	/**
	 * Ce qui a été créé ou modifié après l'archive, par nature de donnée : les écritures de l'exercice, les
	 * fiches d'immobilisation qu'il lit, les comptes de son plan. Un document régénéré les lit, l'archive ne
	 * les avait pas.
	 *
	 * Les comptes se comptent deux fois. `accounts` les prend tous, comme le plan comptable, qui liste chacun.
	 * `accountsWritten` ne garde que ceux qu'une écriture de l'exercice emploie, sur le compte ou sur un
	 * sous-compte (`accountLabel` qui commence par sa classe) : les autres documents ne lisent un compte que
	 * pour nommer une ligne venue des écritures, et un compte créé sans écriture, comme celui qu'une migration
	 * ajoute à chaque plan, n'y change rien.
	 *
	 * @return array{operations: int, assets: int, accounts: int, accountsWritten: int}
	 */
	public static function countMovedSince(FinancialYear $eFinancialYear, string $archivedAt): array {

		$operations = \journal\Operation::model()
			->whereFinancialYear($eFinancialYear)
			->or(
				fn() => $this->whereCreatedAt('>', $archivedAt),
				fn() => $this->whereUpdatedAt('>', $archivedAt),
			)
			->count();

		$cAsset = \asset\AssetLib::getAssetsByFinancialYear($eFinancialYear);

		$assets = $cAsset->empty() ? 0 : \asset\Asset::model()
			->whereId('IN', $cAsset->getIds())
			->or(
				fn() => $this->whereCreatedAt('>', $archivedAt),
				fn() => $this->whereUpdatedAt('>', $archivedAt),
			)
			->count();

		$written = new \journal\OperationModel()
			->whereFinancialYear($eFinancialYear)
			->where(new \Sql('s1.accountLabel LIKE CONCAT(m1.class, \'%\')'))
			->existsSql();

		$eAccount = \account\Account::model()
			->select([
				'accounts' => new \Sql('COUNT(*)', 'int'),
				'accountsWritten' => new \Sql('COALESCE(SUM('.$written.'), 0)', 'int'),
			])
			->or(
				fn() => $this->whereFinancialYear($eFinancialYear),
				fn() => $this->whereFinancialYear(NULL),
			)
			->whereCreatedAt('>', $archivedAt)
			->get();

		return ['operations' => $operations, 'assets' => $assets, 'accounts' => $eAccount['accounts'], 'accountsWritten' => $eAccount['accountsWritten']];

	}

	/**
	 * La donnée qu'un document lit a-t-elle bougé depuis l'archive ? Le registre des immobilisations lit
	 * les fiches, la table des taux de TVA ne lit que le code, le plan comptable lit les écritures (les
	 * numéros de tiers mouvementés) et chaque compte du plan, les autres lisent les écritures et le nom des
	 * comptes qu'elles emploient. Un document dont la donnée n'a pas bougé et qui diffère dit un changement
	 * de code.
	 */
	public static function isDocumentMoved(string $type, array $moved): bool {

		return match(Document::getKind($type)) {
			ArchiveSetting::ASSETS => $moved['assets'] > 0,
			ArchiveSetting::VAT_TABLE => FALSE,
			ArchiveSetting::ACCOUNTING_PLAN => ($moved['operations'] + $moved['accounts']) > 0,
			default => ($moved['operations'] + $moved['accountsWritten']) > 0,
		};

	}

	/**
	 * Chaque déclaration déposée qui garde la photo de la comptabilité à son enregistrement : le calcul du
	 * jour contre elle, case arrondie à l'euro, la lecture que fait l'envoi. Une écriture de
	 * la période créée ou modifiée depuis l'enregistrement dit que la donnée a bougé. Le crédit reporté
	 * (8001 en CA3, 0058 en CA12) vient des déclarations des périodes antérieures : il bouge aussi quand l'une d'elles est
	 * déposée après celle qu'on contrôle.
	 */
	private static function checkVat(array &$result, \structure\Structure $eStructure): void {

		$cDeclaration = \vat\Declaration::model()
			->select(\vat\Declaration::getSelection() + [
				'financialYear' => FinancialYear::getSelection(),
			])
			->whereStatus('IN', [\vat\Declaration::DECLARED, \vat\Declaration::ACCOUNTED, \vat\Declaration::PAID])
			->whereCollectedData('!=', NULL)
			->sort(['from' => SORT_ASC])
			->getCollection();

		$declaredAts = [];

		foreach($cDeclaration as $eDeclaration) {
			$declaredAts[$eDeclaration['id']] = [$eDeclaration['from'], (string)($eDeclaration['declaredAt'] ?? $eDeclaration['createdAt'])];
		}

		foreach($cDeclaration as $eDeclaration) {

			$result['counts'][self::VAT]++;

			$search = \vat\VatLib::getSearchForPeriod($eDeclaration['from'], $eDeclaration['to']);
			$changes = \vat\VatLib::getAccountingChanges($eStructure, $search, $eDeclaration);

			if($changes === []) {
				continue;
			}

			// La photo est prise au dépôt : updatedAt bouge encore quand la déclaration est comptabilisée ou payée
			$savedAt = $eDeclaration['declaredAt'] ?? $eDeclaration['createdAt'];

			$moved = \journal\Operation::model()
				->whereDate('BETWEEN', new \Sql(\journal\Operation::model()->format($eDeclaration['from']).' AND '.\journal\Operation::model()->format($eDeclaration['to'])))
				->or(
					fn() => $this->whereCreatedAt('>', $savedAt),
					fn() => $this->whereUpdatedAt('>', $savedAt),
				)
				->count();

			$previousLater = array_filter($declaredAts, fn($declared) => $declared[0] < $eDeclaration['from'] and $declared[1] > (string)$savedAt);
			$previousCreditField = \vat\VatLib::resolveCerfaClass($eStructure, $eDeclaration['financialYear'], $search, $eDeclaration)::PREVIOUS_CREDIT_FIELD;

			foreach($changes as $field => $change) {

				$isMoved = ($moved > 0 or ((string)$field === $previousCreditField and $previousLater !== []));

				self::addGap($result, self::VAT, $eDeclaration['financialYear'], 'case.'.$field.'.declaration'.$eDeclaration['id'], (float)$change['after'], (float)$change['before'], (string)$savedAt, $isMoved ? self::DATA_MOVED : NULL);

			}

		}

	}

	/**
	 * Ce qui fait bouger le bilan, les SIG et la liasse de l'exercice : ses écritures et celles du précédent,
	 * les fiches d'immobilisation, les deux exercices.
	 */
	public static function getFingerprint(FinancialYear $eFinancialYear): string {

		$eFinancialYearPrevious = FinancialYearLib::getPreviousFinancialYear($eFinancialYear);
		$financialYears = array_filter([$eFinancialYear['id'], $eFinancialYearPrevious->empty() ? NULL : $eFinancialYearPrevious['id']]);

		$eOperation = \journal\Operation::model()
			->select([
				'count' => new \Sql('COUNT(*)', 'int'),
				'total' => new \Sql('ROUND(SUM(amount), 2)', 'float'),
				'idMax' => new \Sql('MAX(id)', 'int'),
				'updatedMax' => new \Sql('MAX(updatedAt)'),
			])
			->whereFinancialYear('IN', $financialYears)
			->get();

		$eAsset = \asset\Asset::model()
			->select([
				'count' => new \Sql('COUNT(*)', 'int'),
				'updatedMax' => new \Sql('MAX(updatedAt)'),
			])
			->get();

		$cFinancialYear = FinancialYear::model()
			->select(FinancialYear::getSelection())
			->whereId('IN', $financialYears)
			->getCollection();

		return hash('sha256', json_encode([$eOperation->getArrayCopy(), $eAsset->getArrayCopy(), $cFinancialYear->getArrayCopy()]));

	}

	/**
	 * La photo de l'exercice : bilan, SIG et liasse aplatis, et l'empreinte de la donnée qui les fait.
	 */
	private static function checkPhoto(array &$result, \structure\Structure $eStructure, FinancialYear $eFinancialYear, ?array $photo): void {

		$values = self::flatten(\overview\BalanceSheetLib::getData($eFinancialYear, new FinancialYear(), FALSE), 'bilan')
			+ self::flatten(\overview\SigLib::compute($eFinancialYear), 'sig');

		$form = \taxReturn\TaxReturnLib::getFormShown($eStructure, $eFinancialYear);

		if($form !== NULL) {

			$taxReturn = \taxReturn\DepositLib::getPhoto($eStructure, $eFinancialYear, $form);
			unset($taxReturn['accounts'], $taxReturn['descriptions']);

			$values += self::flatten($taxReturn, 'liasse.'.$form);

		}

		$after = ['fingerprint' => self::getFingerprint($eFinancialYear), 'values' => $values];
		$result['photo']['financialYears'][$eFinancialYear['id']] = $after;
		$result['counts'][self::PHOTO]++;

		$before = $photo['financialYears'][$eFinancialYear['id']] ?? NULL;

		if($before === NULL) {
			return;
		}

		$comparison = self::comparePhoto($before, $after);

		if($comparison['moved']) {
			$result['photoMoved']++;
			return;
		}

		// Un chiffre qui sonne garde sa valeur de la veille, avec la date de la photo qui la portait : l'alerte
		// revient chaque nuit jusqu'à ce qu'un écart voulu la couvre ou que la donnée bouge. Les autres
		// chiffres suivent le jour.
		foreach($comparison['gaps'] as $gap) {

			$since = $before['since'][$gap['key']] ?? $photo['date'];

			self::addGap($result, self::PHOTO, $eFinancialYear, $gap['key'], $gap['expected'], $gap['base'], $since);

			if(end($result['gaps'])['class'] !== self::INTENDED) {
				$result['photo']['financialYears'][$eFinancialYear['id']]['values'][$gap['key']] = $gap['base'];
				$result['photo']['financialYears'][$eFinancialYear['id']]['since'][$gap['key']] = $since;
			}

		}

	}

}
?>
