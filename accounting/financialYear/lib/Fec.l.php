<?php
namespace financialYear;

/**
 * https://www.legifrance.gouv.fr/codes/article_lc/LEGIARTI000027804775
 * https://rfcomptable.grouperf.com/webinaire/FEC_ERP/fec.pdf
 *
 * I. – Les copies mentionnées au I de l'article L. 47 A sont transmises, sous forme de fichiers à plat, à organisation séquentielle et structure zonée remplissant les critères suivants :
 *
 * 1° Les enregistrements sont séparés par le caractère de contrôle Retour chariot et/ ou Fin de ligne ;
 *
 * 2° Ils peuvent être de type mono ou multistructures ;
 *
 * 3° La longueur des enregistrements peut être fixe ou variable, avec ou sans séparateur de zone ;
 *
 * 4° Le caractère séparateur de zone éventuellement utilisé est unique et non équivoque dans chaque fichier.
 *
 * II. – Chaque fichier remis est obligatoirement accompagné d'une description, qui précise :
 *
 * 1° Le nom, la nature et la signification de chaque zone ;
 *
 * 2° La signification des codes utilisés comme valeurs de zone ;
 *
 * 3° Toutes les informations techniques nécessaires au traitement des fichiers, et notamment le jeu de caractères utilisé, le type de structure, la longueur des enregistrements, les caractères séparateur de zone et séparateur d'enregistrement.
 *
 * III. – Le codage des informations doit être conforme aux spécifications suivantes :
 *
 * 1° Les caractères utilisés appartiennent à l'un des jeux de caractères ASCII, norme ISO 8859-15 ou EBCDIC ;
 *
 * 2° Les valeurs numériques sont exprimées en mode caractère et en base décimale, cadrées à droite et complétées à gauche par des zéros pour les zones de longueur fixe. Le signe est indiqué par le premier caractère à partir de la gauche. La virgule sépare la fraction entière de la partie décimale. Aucun séparateur de millier n'est accepté ;
 *
 * 3° Les zones alphanumériques sont cadrées à gauche et complétées à droite par des espaces ;
 *
 * 4° Les dates sont exprimées au format AAAAMMJJ sans séparateur. Les heures sont exprimées au format HH : MM : SS.
 *
 * IV. – En accord avec le service vérificateur, d'autres solutions d'échange peuvent être retenues dans la mesure où elles sont de nature à faciliter le traitement des données transmises.
 *
 * V. – Les copies de fichiers sont remises sur des disques optiques de type CD ou DVD non réinscriptibles, clôturés de telle sorte qu'ils ne puissent plus recevoir de données et utilisant le système de fichiers UDF et/ ou ISO 9660.
 *
 * En accord avec le service vérificateur, d'autre supports pourront être utilisés.
 *
 * VI. – Les copies des fichiers mentionnées au I de l'article L. 47 A sont transmises, au choix du contribuable sous forme de :
 *
 * 1° Fichiers à plat, à organisation séquentielle et structure zonée remplissant les critères suivants :
 *
 * a. Les enregistrements sont séparés par le caractère de contrôle Retour chariot et/ ou Fin de ligne ;
 *
 * b. La longueur des enregistrements peut être fixe ou variable ;
 *
 * c. Les zones sont obligatoirement séparées par une tabulation ou le caractère " | " ;
 *
 * 2° Fichiers structurés, codés en XML, respectant la structure du fichier XSD dont les spécifications sont consultables sur internet sur le site public http :// www. impots. gouv. fr/.
 * Date : AAAAMMJJ
 * Alphanumérique : 2° Les valeurs numériques sont exprimées en mode caractère et en base décimale, cadrées à droite et complétées à gauche par des zéros pour les zones de longueur fixe. Le signe est indiqué par le premier caractère à partir de la gauche. La virgule sépare la fraction entière de la partie décimale. Aucun séparateur de millier n'est accepté ;
 *
 * 3° Les zones alphanumériques sont cadrées à gauche et complétées à droite par des espaces ;
 *
 *
 * Prérequis :
 *  - toutes les opérations doivent être dans un journal
 *  - toutes les opérations doivent avoir un numéro séquentiel
 *  - tous les journaux doivent être équilibrés
 *  - toutes les opérations doivent avoir une pièce justificative
 */
class FecLib  {

	const HEADER_MODEL_DEBIT_CREDIT = 'debit-credit';
	const HEADER_MODEL_MONTANT_SENS = 'montant-sens';

	const HEADER_COL_MONTANT = 'montant';
	const HEADER_COL_SENS = 'sens';
	const HEADER_SENS_VALUES = ['D', 'C', '+1', '-1'];
	const HEADER_SENS_CREDIT = ['C', '-1'];
	const HEADER_COL_COMPTE_NUM = 'comptenum';

	const HEADER_DATES = ['EcritureDate', 'PieceDate', 'DateLet', 'ValidDate', 'DateRglt'];
	const HEADER_AMOUNTS = ['Debit', 'Credit', 'Montant', 'Montantdevise'];

	public static function checkDataForFec(\structure\Structure $eStructure, FinancialYear $eFinancialYear): array {

		$eOperation = \journal\Operation::model()
			->select([
				'noJournal' => new \Sql('SUM(IF(journalCode IS NULL, 1, 0))', 'int'),
				'hasJournal' => new \Sql('SUM(IF(journalCode IS NOT NULL, 1, 0))', 'int'),
				'noDocument' => new \Sql('SUM(IF('.\journal\OperationLib::getMissingDocumentSql($eStructure).', 1, 0))', 'int'),
				'hasDocument' => new \Sql('SUM(IF(document IS NOT NULL, 1, 0))', 'int'),
			])
			->whereFinancialYear($eFinancialYear)
			->get();

		$eOperationByJournal = \journal\Operation::model()
			->select([
				'credit' => new \Sql('SUM(IF(type = "credit", amount, 0))', 'float'),
				'debit' => new \Sql('SUM(IF(type = "debit", amount, 0))', 'float'),
				'isBalanced' => new \Sql('SUM(IF(type = "debit", amount, 0)) = SUM(IF(type = "credit", amount, 0))', 'bool'),
				'journalCode'
			])
			->group('journalCode')
			->getCollection();

		return [
			'hasSiren' => $eStructure['siret'] !== NULL,
			'hasJournal' => $eOperation['hasJournal'],
			'noJournal' => $eOperation['noJournal'],
			'hasDocument' => $eOperation['hasDocument'],
			'noDocument' => $eOperation['noDocument'],
			'journalBalance' => $eOperationByJournal->getArrayCopy(),
		];

	}

	public static function getFilename(\structure\Structure $eStructure, FinancialYear $eFinancialYear): string {

		$filename = '';

		if($eStructure['siret'] !== NULL) {
			$filename .= mb_substr($eStructure['siret'], 0, 9);
		}

		$filename .= 'FEC';

		if($eFinancialYear->notEmpty() and $eFinancialYear->isClosed()) {
			$filename .= date('Ymd', strtotime($eFinancialYear['endDate']));
		} else {
			$filename .= \Clock::format('YmdHis');
		}

		return $filename;

	}

	public static function getHeader(bool $isCashAccounting = TRUE): array {

		$headers = [
			'JournalCode', // peut être vide Alphanumérique
			'JournalLib', // peut être vide Alphanumérique
			'EcritureNum', // Alphanumérique
			'EcritureDate', // Date
			'CompteNum', // peut être vide Alphanumérique
			'CompteLib', // Alphanumérique
			'CompAuxNum', // peut être vide Alphanumérique
			'CompAuxLib', // peut être vide Alphanumérique
			'PieceRef', // Alphanumérique
			'PieceDate', // Date sur la pièce ou date d'enregistrement Date
			'EcritureLib', // Alphanumérique
			'Debit', // Numérique
			'Credit', // Numérique
			'EcritureLet',// peut être vide Alphanumérique
			'DateLet', // peut être vide Date
			'ValidDate', // Date
			'Montantdevise', // peut être vide Alphanumérique
			'Idevise', // peut être vide Alphanumérique
		];

		if($isCashAccounting) {
			$headers[] = 'DateRglt'; // Utilisé en BA en compta de trésorerie uniquement Date
			$headers[] = 'ModeRglt'; // Utilisé en BA en compta de trésorerie uniquement Alphanumérique
			$headers[] = 'NatOp'; // peut être vide, Utilisé en BA en compta de trésorerie uniquement Alphanumérique
		}

		return $headers;

	}

	public static function getOtherHeader(bool $isCashAccounting = TRUE): array {

		$headers = [
			'JournalCode', // peut être vide Alphanumérique
			'JournalLib', // peut être vide Alphanumérique
			'EcritureNum', // Alphanumérique
			'EcritureDate', // Date
			'CompteNum', // peut être vide Alphanumérique
			'CompteLib', // Alphanumérique
			'CompAuxNum', // peut être vide Alphanumérique
			'CompAuxLib', // peut être vide Alphanumérique
			'PieceRef', // Alphanumérique
			'PieceDate', // Date sur la pièce ou date d'enregistrement Date
			'EcritureLib', // Alphanumérique
			'Montant', // Numérique
			'Sens', // C/D
			'EcritureLet',// peut être vide Alphanumérique
			'DateLet', // peut être vide Date
			'ValidDate', // Date
			'Montantdevise', // peut être vide Alphanumérique
			'Idevise', // peut être vide Alphanumérique
		];

		if($isCashAccounting) {
			$headers[] = 'DateRglt'; // Utilisé en BA en compta de trésorerie uniquement Date
			$headers[] = 'ModeRglt'; // Utilisé en BA en compta de trésorerie uniquement Alphanumérique
			$headers[] = 'NatOp'; // peut être vide, Utilisé en BA en compta de trésorerie uniquement Alphanumérique
		}

		return $headers;

	}

	/**
	 * Ce qui romprait une zone ou un enregistrement du fichier : le séparateur de zone `|`, la tabulation que
	 * la norme admet aussi comme séparateur (LPF, art. A47 A-1, VI, 1°, c), le retour chariot et le saut de ligne
	 * qui séparent les enregistrements (VI, 1°, a), et les autres caractères de contrôle. La norme veut un
	 * séparateur de zone unique et non équivoque dans chaque fichier (I, 4°), et ne connaît aucun échappement
	 * (LEGIARTI000027804775, recopié en tête de ce fichier). Sans le drapeau `u` : ces octets n'entrent dans aucune
	 * séquence UTF-8 de plusieurs octets, et une zone mal encodée garde son texte au lieu de sortir vide.
	 */
	const LABEL_FORBIDDEN = '/[|\x00-\x1F\x7F]/';

	/**
	 * Un libellé qui part tel quel au FEC (journal, compte, tiers) se refuse à l'écriture s'il porte l'un de ces
	 * caractères : l'export le nettoierait, mais le fichier ne dirait plus ce que la structure a écrit.
	 */
	public static function acceptLabel(string $label): bool {

		return preg_match(self::LABEL_FORBIDDEN, $label) === 0;

	}

	/**
	 * Les lignes du FEC jointes par `|` et par le saut de ligne. Une zone qui porte déjà un caractère interdit,
	 * écrit avant le refus à l'écriture ou par un chemin qui ne le pose pas (le libellé d'une écriture importée
	 * de la banque), le perd pour une espace : chaque enregistrement garde le nombre de zones de l'en-tête.
	 *
	 * Ce remplacement est une limite du fichier, pas une règle de la norme, qui demande l'ensemble des données
	 * (VII, 1°) et ne prévoit aucun échappement. Le produit ne remet pas de description du fichier (XI) où
	 * l'écrire : un libellé qui portait l'un de ces caractères ne se lit dans le FEC qu'avec une espace à sa place.
	 */
	public static function formatFecData(array $operations): string {

		$flattenData = [];
		foreach($operations as $operation) {
			$flattenData[] = join('|', array_map(fn($value) => preg_replace(self::LABEL_FORBIDDEN, ' ', (string)$value), $operation));
		}
		return join("\n", $flattenData);

	}

	/**
	 * Le FEC de l'exercice, en-tête compris : l'export de l'écran et de l'API, et les archives.
	 *
	 * Une archive garde les lignes à zéro (`$withZeroLines`) : elle conserve tout ce qui a été écrit au
	 * journal, alors que l'export ne transmet que ce qui porte un montant. Une archive manuelle couvre
	 * la période que son formulaire demande (`$from`, `$to`), une archive de clôture l'exercice entier.
	 */
	public static function generate(FinancialYear $eFinancialYear, bool $withZeroLines = FALSE, ?string $from = NULL, ?string $to = NULL): array {

		$headers = self::getHeader($eFinancialYear->isCashAccounting());
		$fecData = [
			$headers,
		];

		// Le numéro suit l'ordre de validation, qui n'est plus celui des dates depuis qu'une écriture saisie en retard garde la sienne ; les écritures non validées viennent après, dans l'ordre des dates
		$search = new \Search(['financialYear' => $eFinancialYear, 'minDate' => $from, 'maxDate' => $to], new \Sql('m1.number IS NULL, m1.number, m1.date, m1.id'));
		list($cOperation, , ) = \journal\OperationLib::getAllForJournal(page: NULL, search: $search);

		$pieces = self::getPieceRefs($cOperation);
		$cAccount = \account\AccountLib::getAll(new \Search(['financialYear' => $eFinancialYear]));
		$descriptions = self::getDescriptions($eFinancialYear, $cAccount);
		$thirdPartyAccountNames = self::getThirdPartyAccountNames($eFinancialYear, $descriptions);

		$journals = [];

		foreach($cOperation as $eOperation) {

			if($withZeroLines === FALSE and $eOperation['amount'] === 0.0) {
				continue;
			}

			$eJournal = self::extractJournal($cOperation, $eOperation, $journals);

			$operationData = [
				$eJournal['code'] ?? 'ODJ',
				$eJournal['name'] ?? 'Opérations Diverses Journal',
				$eOperation['number'] ?? '',
				date('Ymd', strtotime($eOperation['date'])),
				$eOperation['accountLabel'],
				// Un numéro de tiers porte le nom du tiers et non le libellé générique de son collectif (BOI-CF-IOR-60-40-20, § 150)
				$thirdPartyAccountNames[$eOperation['accountLabel']] ?? self::getAccountName((string)$eOperation['accountNumber'], $descriptions),
				'',
				'',
				empty($eOperation['document']) ? $pieces[$eOperation['hash']] : $eOperation['document'],
				$eOperation['documentDate'] !== NULL ? date('Ymd', strtotime($eOperation['documentDate'])) : date('Ymd', strtotime($eOperation['date'])),
				self::getLabel($eOperation),
				$eOperation['type'] === \journal\OperationElement::DEBIT ? number_format($eOperation['amount'], 2, ',', '') : '',
				$eOperation['type'] === \journal\OperationElement::CREDIT ? number_format($eOperation['amount'], 2, ',', '') : '',
				// La norme exige DateLet dès qu'EcritureLet est rempli : un lettrage partiel, sans date, ne sort pas
				$eOperation['letteredAt'] !== NULL ? $eOperation['lettering'] : '',
				$eOperation['letteredAt'] !== NULL ? date('Ymd', strtotime($eOperation['letteredAt'])) : '',
				// Une écriture d'un exercice ouvert n'est validée qu'à la clôture : sa date d'écriture n'est pas une date
				// de validation, et la porter dans ValidDate ferait passer le fichier pour celui d'un exercice clos
				$eOperation['validatedAt'] !== NULL ? date('Ymd', strtotime($eOperation['validatedAt'])) : '',
				number_format($eOperation['type'] === \journal\OperationElement::DEBIT ? $eOperation['amount'] : -$eOperation['amount'], 2, ',', ''),
				'EUR',
			];
			if($eFinancialYear['accountingType'] === FinancialYear::CASH) {
				$operationData[] = $eOperation['paymentDate'] !== NULL ? date('Ymd', strtotime($eOperation['paymentDate'])) : NULL;
				$operationData[] = $eOperation['paymentMethod']['name'] ?? '';
				$operationData[] = '';
			}
			$fecData[] = $operationData;

		}

		return $fecData;

	}

	/**
	 * EcritureLib d'une écriture. La norme n'a pas de zone pour la survenance quand l'écriture est
	 * comptabilisée à une autre date (LPF, art. A47 A-1), EcritureDate portant la date de comptabilisation et
	 * PieceDate celle de la pièce. Le libellé le dit alors, et seulement alors.
	 * La mention part dans EcritureLib, zone du FEC que fixe l'article A47 A-1 du LPF. L'article L123-22 du Code
	 * de commerce veut les documents comptables en langue française, et la méthode l'écrit donc sans `s()`, quelle
	 * que soit la langue de l'interface.
	 */
	public static function getLabel(\journal\Operation $eOperation): string {

		if($eOperation['occurredAt'] === $eOperation['date']) {
			return $eOperation['description'];
		}

		return $eOperation['description'].', survenance le '.date('d/m/Y', strtotime($eOperation['occurredAt']));

	}

	/**
	 * Les libellés que le FEC de l'exercice peut donner à un compte, par numéro : ceux du plan de l'exercice
	 * (`plan`), ceux que la structure a donnés dans le plan de ses autres exercices, du plus récent au plus
	 * ancien (`other`), puis ceux du plan générique de l'exercice (`generic`). Le plan de l'exercice exporté
	 * et non celui du dernier exercice ouvert, qui peut ne plus porter un compte que l'exercice exporté
	 * mouvemente : un exercice clos après l'ouverture du suivant levait sur ses à-nouveaux.
	 *
	 * @param \Collection $cAccount le plan comptable de l'exercice
	 * @return array{plan: array<string, string>, other: array<string, string>, generic: array<string, string>}
	 */
	public static function getDescriptions(FinancialYear $eFinancialYear, \Collection $cAccount): array {

		$eFinancialYear->expects(['plan']);

		$plan = [];

		foreach($cAccount as $eAccount) {
			$plan[(string)$eAccount['class']] = $eAccount['description'];
		}

		$cFinancialYearOther = FinancialYear::model()
			->select(['id'])
			->whereId('!=', $eFinancialYear['id'])
			->sort(['endDate' => SORT_DESC])
			->getCollection();

		$cAccountOther = \account\Account::model()
			->select(['class', 'description', 'financialYear'])
			->whereFinancialYear('IN', $cFinancialYearOther)
			->getCollection();

		$byFinancialYear = [];

		foreach($cAccountOther as $eAccount) {
			$byFinancialYear[$eAccount['financialYear']['id']][(string)$eAccount['class']] = $eAccount['description'];
		}

		$other = [];

		foreach($cFinancialYearOther as $eFinancialYearOther) {
			$other += $byFinancialYear[$eFinancialYearOther['id']] ?? [];
		}

		$generic = [];

		foreach(\company\GenericAccountLib::deferred($eFinancialYear['plan']) as $eGenericAccount) {
			$generic[(string)$eGenericAccount['class']] = $eGenericAccount['description'];
		}

		return ['plan' => $plan, 'other' => $other, 'generic' => $generic];

	}

	/**
	 * Le libellé d'un compte dans le FEC. Un compte absent du plan de son exercice, qu'un report d'à-nouveaux
	 * a recopié de l'exercice précédent, prend celui que la structure lui a donné dans un autre exercice, puis
	 * celui du plan générique, puis celui de son compte parent le plus proche, cherché dans le même ordre :
	 * chaque ligne du fichier porte un CompteLib, celui de l'entreprise plutôt qu'un libellé générique
	 * (BOI-CF-IOR-60-40-20, § 150).
	 *
	 * @param array{plan: array<string, string>, other: array<string, string>, generic: array<string, string>} $descriptions (`getDescriptions()`)
	 */
	public static function getAccountName(string $class, array $descriptions): string {

		for($length = mb_strlen($class); $length > 0; $length--) {

			$prefix = mb_substr($class, 0, $length);

			foreach(['plan', 'other', 'generic'] as $source) {

				if(isset($descriptions[$source][$prefix])) {
					return $descriptions[$source][$prefix];
				}

			}

		}

		throw new \NotExpectedAction('Account '.$class.' has no parent in the plan of its financial year nor in the generic plan');

	}

	/**
	 * Le libellé de chaque numéro de tiers que l'exercice mouvemente hors du plan, la règle unique du FEC
	 * et du plan comptable archivé : le nom de la fiche qui porte le numéro, sinon celui du tiers quand
	 * les lignes du numéro n'en portent qu'un, sinon la description du collectif, faute de nom sûr.
	 *
	 * @param array{plan: array<string, string>, other: array<string, string>, generic: array<string, string>} $descriptions (`getDescriptions()`)
	 * @return array<string, string> le libellé, par numéro
	 */
	public static function getThirdPartyAccountNames(FinancialYear $eFinancialYear, array $descriptions): array {

		$accountLabelsPlan = array_values(array_unique(array_map(\account\AccountLabelLib::pad(...), array_map(strval(...), array_keys($descriptions['plan'])))));

		$cOperation = \journal\OperationLib::getThirdPartyAccountsByFinancialYear($eFinancialYear, $accountLabelsPlan);

		if($cOperation->empty()) {
			return [];
		}

		$namesByAccountNumber = \thirdParty\ThirdPartyLib::getNamesByAccountNumber();

		$thirdPartyIds = [];

		foreach($cOperation as $eOperation) {

			if($eOperation['thirdParties'] === 1) {
				$thirdPartyIds[] = $eOperation['thirdPartyId'];
			}

		}

		$cThirdParty = \thirdParty\ThirdParty::model()
			->select(['id', 'name'])
			->whereId('IN', $thirdPartyIds)
			->getCollection(index: 'id');

		$names = [];

		foreach($cOperation as $accountLabel => $eOperation) {

			if(array_key_exists($accountLabel, $namesByAccountNumber)) {
				$names[$accountLabel] = $namesByAccountNumber[$accountLabel];
			} else if($eOperation['thirdParties'] === 1) {
				$names[$accountLabel] = $cThirdParty[$eOperation['thirdPartyId']]['name'];
			} else {
				$names[$accountLabel] = self::getAccountName((string)$eOperation['accountNumber'], $descriptions);
			}

		}

		return $names;

	}

	/**
	 * La PieceRef de chaque écriture (`hash`), que l'export de l'écran, l'API et l'archive de clôture écrivent
	 * toutes par `generate()` : une écriture désigne une seule pièce. LPF, art. A47 A-1, XI, et
	 * BOI-CF-IOR-60-40-20, § 180 : une référence figurant sur la pièce justificative, à défaut une valeur
	 * conventionnelle. Dans l'ordre :
	 * 1. le numéro de pièce de l'écriture, celui de sa ligne au plus petit identifiant qui en porte un, et non
	 *    de la première lue : le résultat ne dépend pas de l'ordre dans lequel l'appelant a lu ses écritures ;
	 * 2. le numéro de la facture électronique reçue ou de la facture de vente reliée par `accountingHash` ;
	 * 3. le numéro du premier justificatif rattaché qui en porte un, sauf sur un groupe repris d'un FEC ;
	 * 4. `OTF-` suivi du plus petit identifiant du groupe, que la modification de l'écriture garde tant que
	 *    cette ligne y reste : une valeur conventionnelle, que son préfixe distingue d'une référence de pièce.
	 *
	 * Une ligne à zéro ne désigne pas la pièce d'une écriture qui porte des montants. Une écriture dont
	 * toutes les lignes sont à zéro prend sa pièce par la même règle sur ces lignes-là, pour le générateur
	 * qui les sort.
	 *
	 * Pour tous les groupes sans pièce à la fois, l'étage 2 se lit en deux requêtes au plus (facture électronique, puis facture de vente en base commune) et l'étage 3 en une.
	 */
	public static function getPieceRefs(\Collection $cOperation): array {

		$groups = [];
		$groupsZero = [];

		foreach($cOperation as $eOperation) {

			if($eOperation['amount'] === 0.0) {
				self::addPieceRef($groupsZero, $eOperation);
			} else {
				self::addPieceRef($groups, $eOperation);
			}

		}

		$groups = array_replace($groupsZero, $groups);

		$hashes = array_keys(array_filter($groups, fn(array $group) => $group['document'] === NULL));

		$invoices = self::getInvoiceNumbers($hashes);
		$proofs = self::getProofNumbers($hashes);

		$pieces = [];

		foreach($groups as $hash => $group) {
			$pieces[$hash] = $group['document'] ?? $invoices[$hash] ?? $proofs[$hash] ?? 'OTF-'.$group['id'];
		}

		return $pieces;

	}

	/**
	 * Le numéro de la facture électronique reçue ou de la facture de vente que porte chaque groupe, par son
	 * `accountingHash`. Les ventes vivent dans la base commune et les écritures dans celle de la structure :
	 * deux requêtes, et celle de la base commune se borne à la structure, un hash n'étant unique que dans la
	 * sienne.
	 */
	private static function getInvoiceNumbers(array $hashes): array {

		if($hashes === []) {
			return [];
		}

		$numbers = [];

		$cInvoicing = \invoicing\Invoicing::model()
			->select(['id', 'accountingHash', 'number'])
			->whereAccountingHash('IN', $hashes)
			->whereNumber('!=', NULL)
			->sort('id')
			->getCollection();

		foreach($cInvoicing as $eInvoicing) {
			if($eInvoicing['number'] !== '') {
				$numbers[$eInvoicing['accountingHash']] ??= $eInvoicing['number'];
			}
		}

		$hashesRemaining = array_values(array_diff($hashes, array_keys($numbers)));

		if($hashesRemaining === []) {
			return $numbers;
		}

		$cInvoice = \selling\Invoice::model()
			->select(['id', 'accountingHash', 'number'])
			->whereStructure(\structure\Structure::getConnected())
			->whereAccountingHash('IN', $hashesRemaining)
			->whereNumber('!=', NULL)
			->sort('id')
			->getCollection();

		foreach($cInvoice as $eInvoice) {
			if($eInvoice['number'] !== '') {
				$numbers[$eInvoice['accountingHash']] ??= $eInvoice['number'];
			}
		}

		return $numbers;

	}

	/**
	 * Le numéro du premier justificatif rattaché à chaque groupe : le plus ancien rattachement dont le
	 * justificatif est actif et porte un numéro (lu sur la pièce ou corrigé à la main), à défaut le suivant.
	 * Un groupe repris d'un FEC n'en prend aucun : sa PieceRef est celle du fichier importé, et un
	 * justificatif joint après coup ne la change pas.
	 */
	private static function getProofNumbers(array $hashes): array {

		$hashes = array_values(array_filter($hashes, fn(string $hash) => \journal\OperationLib::isFecImportHash($hash) === FALSE));

		if($hashes === []) {
			return [];
		}

		$cProofOperation = \proof\Operation::model()
			->select(['hash', 'proof' => ['number', 'status']])
			->whereHash('IN', $hashes)
			->sort('id')
			->getCollection();

		$numbers = [];

		foreach($cProofOperation as $eProofOperation) {

			$eProof = $eProofOperation['proof'];

			if($eProof['status'] === \proof\Proof::ACTIVE and $eProof['number'] !== NULL and $eProof['number'] !== '') {
				$numbers[$eProofOperation['hash']] ??= $eProof['number'];
			}

		}

		return $numbers;

	}

	private static function addPieceRef(array &$groups, \journal\Operation $eOperation): void {

		$group = $groups[$eOperation['hash']] ?? [
			'id' => $eOperation['id'],
			'document' => NULL,
			'documentId' => NULL,
		];

		$group['id'] = min($group['id'], $eOperation['id']);

		if(
			empty($eOperation['document']) === FALSE and
			($group['documentId'] === NULL or $eOperation['id'] < $group['documentId'])
		) {
			$group['document'] = $eOperation['document'];
			$group['documentId'] = $eOperation['id'];
		}

		$groups[$eOperation['hash']] = $group;

	}

	private static function extractJournal(\Collection $cOperation, \journal\Operation $eOperation, array &$journals): \journal\JournalCode {

		// On va utiliser le même journal pour toutes les opérations du même hash :
		// utile dans l'import sur d'autres logiciels de compta pour l'équilibre des écritures
		if(isset($journals[$eOperation['hash']]) === FALSE) {
			if($eOperation['journalCode']->notEmpty()) {
				$journals[$eOperation['hash']] = $eOperation['journalCode'];
			} else {
				$cOperationHash = $cOperation->find(function($e) use($eOperation) {
					return $e['hash'] === $eOperation['hash'] and $e['journalCode']->notEmpty();
				});
				if($cOperationHash->notEmpty()) {
					$journals[$eOperation['hash']] = $cOperationHash->first()['journalCode'];
				}
			}
		}

		return $journals[$eOperation['hash']] ?? new \journal\JournalCode();

	}

}
