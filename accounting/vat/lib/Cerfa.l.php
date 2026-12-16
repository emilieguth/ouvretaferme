<?php
namespace vat;

/**
 * Contrat commun à tous les formulaires de déclaration de TVA (CA3, CA12, CA12A), millésime par millésime.
 *
 * Un millésime = une classe. Le registre des millésimes et leur résolution sont dans VatSetting.
 * Ajouter un millésime : créer une classe qui étend celle du millésime précédent, ne surcharger que
 * ce qui change, et l'ajouter au registre.
 *
 * Le calcul est volontairement PUR : aucune requête, aucun accès à la structure connectée. Toute la
 * donnée arrive par $context, construit une seule fois par VatLib::getVatDataDeclaration() : la
 * donnée comptable (VatLib::getContext()) et le minimum de remboursement que la demande de la
 * déclaration fixe (refundMinimum). C'est ce qui permet de tester les formules sans base de données.
 *
 * Trois familles de cases :
 *  - collectées : pré-remplies depuis la comptabilité, l'utilisateur peut les corriger ;
 *  - saisies : le logiciel ne sait pas les déduire (acomptes, régularisations, taxes assimilées) ;
 *  - dérivées : calculées à partir des deux autres, verrouillées à l'écran et jamais relues du POST
 *    (sauf mode expert). Ce sont celles que liste getComputedFields().
 *
 * Une taxe à quantité n'est liquidée que si son tarif est un montant unitaire, unique et publié :
 * ANNEX_UNIT_PRICES en tient la liste (actes d'huissier, agrément alimentation animale, boissons
 * non alcooliques du II 1°). Les autres lignes à quantité — distance parcourue sur le réseau
 * autoroutier, passagers embarqués en Corse, tonnes de produits de la pêche, boissons sucrées et
 * édulcorées des lignes 124 et 126 — relèvent d'un barème dont les paramètres ne figurent pas sur
 * la déclaration : leur quantité est saisie à titre déclaratif, et leur montant reste à la charge
 * de l'utilisateur. L'écran le signale, ces lignes étant marquées comme non pré-remplies.
 */
abstract class CerfaLib {

	/**
	 * Classe du formulaire à appliquer : le millésime le plus récent qui ne dépasse pas celui
	 * demandé. Un millésime antérieur au premier formulaire connu retombe donc sur celui-ci.
	 *
	 * @return class-string<CerfaLib>
	 */
	public static function resolve(string $type, ?int $year = NULL): string {

		$versions = VatSetting::CERFA_VERSIONS[$type] ?? throw new \Exception('Unknown cerfa type '.$type);

		$year ??= \Clock::year();
		$resolved = NULL;

		foreach($versions as $versionYear => $class) {
			if($versionYear <= $year) {
				$resolved = $class;
			}
		}

		// Déclaration antérieure au plus ancien millésime connu
		return $resolved ?? first($versions);

	}

	/**
	 * Millésime applicable à une période de déclaration : celui de l'année où la période commence.
	 *
	 * C'est l'année déclarée qui fait le millésime, jamais l'année de publication du formulaire.
	 * Un exercice 2025 se déclare en 2026 sur un imprimé diffusé en 2026 : il relève quand même du
	 * millésime 2025.
	 */
	public static function getYearForPeriod(string $from): int {

		return (int)mb_substr($from, 0, 4);

	}

	/**
	 * Mois à partir duquel les formulaires de la campagne sont attendus en ligne : avant, on laisse à
	 * l'administration le temps de publier.
	 */
	const PUBLICATION_MONTH = 3;

	/**
	 * Millésimes que le registre devrait connaître et qui lui manquent.
	 *
	 * La DGFiP republie ses formulaires chaque année, parfois avec des lignes en plus, en moins, ou
	 * des taux changés, et rien ne nous prévient. Cette méthode dit ce qu'il manque ; à ses appelants
	 * — le test de veille et le cron qui alerte l'équipe — d'en faire quelque chose.
	 *
	 * Le calendrier n'est pas le même selon le formulaire : la CA3 de l'année N paraît fin N-1, alors
	 * que les déclarations annuelles (CA12, CA12A) de l'exercice N paraissent au début de N+1, quand
	 * elles se déposent.
	 *
	 * @return array<string, int> Type de formulaire => millésime attendu
	 */
	public static function getMissingVersions(?int $year = NULL, ?int $month = NULL): array {

		$year ??= \Clock::year();
		$month ??= (int)\Clock::format('n');

		if($month < self::PUBLICATION_MONTH) {
			return [];
		}

		$missing = [];

		foreach(VatSetting::CERFA_VERSIONS as $type => $versions) {

			$expected = ($type === Declaration::CA3) ? $year : $year - 1;
			$expected = min($expected, VatSetting::CERFA_LAST_YEAR[$type] ?? $expected);

			if(max(array_keys($versions)) < $expected) {
				$missing[$type] = $expected;
			}

		}

		return $missing;

	}

	/**
	 * Le registre n'a pas le millésime demandé et sert celui d'une autre année : de quel côté ?
	 *
	 * AHEAD  — la période est postérieure au dernier millésime connu, la DGFiP a publié un imprimé
	 *          que nous n'avons pas encore transcrit ;
	 * BEHIND — la période est antérieure au plus ancien, le registre n'est pas remonté jusque-là.
	 *
	 * resolve() sert dans les deux cas le millésime le plus proche : c'est le bon choix — refuser de
	 * servir un formulaire laisserait l'utilisateur sans rien à l'échéance — mais il ne doit pas
	 * rester tu. L'utilisateur remplit un imprimé qui n'est pas celui de son année, avec les lignes
	 * et les taux d'une autre.
	 *
	 * Le sens compte pour ce qu'on en dit : le premier cas se répare tout seul à la prochaine
	 * transcription et le cron de veille des formulaires le signale déjà à l'équipe ; le
	 * second ne se répare jamais de lui-même — il ne peut se voir que là, à l'écran de celui qui
	 * déclare. C'est précisément ce qui manquait au CA12A, dont le registre ne connaît pas 2024.
	 */
	const VERSION_AHEAD = 'ahead';
	const VERSION_BEHIND = 'behind';

	public static function getVersionGap(string $type, ?int $year = NULL): ?string {

		$versions = VatSetting::CERFA_VERSIONS[$type] ?? NULL;

		if($versions === NULL) {
			return NULL;
		}

		$year ??= \Clock::year();
		$known = array_keys($versions);

		if($year > max($known)) {
			return self::VERSION_AHEAD;
		}

		if($year < min($known)) {
			return self::VERSION_BEHIND;
		}

		return NULL;

	}

	/**
	 * Le millésime demandé manque-t-il au registre, dans un sens ou dans l'autre ?
	 */
	public static function isVersionMissing(string $type, ?int $year = NULL): bool {

		return (self::getVersionGap($type, $year) !== NULL);

	}

	/**
	 * Forme d'un nom de case : un identifiant alphanumérique, éventuellement suffixé.
	 *
	 * Couvre tout ce que les formulaires servent — code de télédéclaration (0207), suffixe de base
	 * ou de compteur (0207-base, 4296-number), colonne d'une ligne composée (56a-c1, 65-deposit-a),
	 * repère d'accise (X1, ZB) ou nom de bloc (total-3310A, deposit).
	 */
	const FIELD_NAME_PATTERN = '/^[A-Za-z0-9]+(-[A-Za-z0-9]+)*$/';

	/**
	 * Bornes de ce qu'une déclaration peut porter. Le formulaire le plus fourni compte un peu plus
	 * de 400 cases et son nom le plus long en fait 22 : ces plafonds laissent de la marge à un
	 * millésime à venir sans laisser passer n'importe quoi.
	 */
	const FIELD_NAME_MAX_LENGTH = 40;
	const FIELD_VALUE_MAX_LENGTH = 100;
	const FIELD_MAX_COUNT = 800;
	const FIELD_ROWS_MAX_COUNT = 50;

	/**
	 * Ne garde du POST que ce qui a la forme d'une case de CERFA.
	 *
	 * La déclaration est enregistrée dans une colonne JSON, sans schéma : sans ce filtre, n'importe
	 * quelle clé postée y était conservée et relue, et rien ne bornait la taille de ce qu'on y
	 * écrivait. Le formulaire ne produit jamais que des noms de cases ; ce qui n'y ressemble pas
	 * vient d'ailleurs et n'a rien à faire dans la déclaration.
	 *
	 * On écarte en silence plutôt que d'échouer : une saisie légitime ne peut pas atteindre ces
	 * bornes, et refuser tout l'enregistrement pour une clé parasite ferait perdre à l'utilisateur
	 * un formulaire qu'il vient de remplir.
	 *
	 * Deux niveaux sont admis : les lignes répétées se postent en `propriete[<index>]`, et les
	 * acomptes du 3517-S en `deposit[<index>][paid]`.
	 */
	public static function sanitizeInput(array $input, int $depth = 0): array {

		$sanitized = [];
		$limit = ($depth === 0) ? self::FIELD_MAX_COUNT : self::FIELD_ROWS_MAX_COUNT;

		foreach($input as $field => $value) {

			if(count($sanitized) >= $limit) {
				break;
			}

			// Une clé numérique n'est légitime qu'en index de ligne répétée, donc jamais au premier
			// niveau : là, le nom de la case est le nom du champ
			$isIndex = ($depth > 0 and is_int($field));

			if($isIndex === FALSE and self::isFieldName((string)$field) === FALSE) {
				continue;
			}

			if(is_array($value)) {

				if($depth >= 2) {
					continue;
				}

				$sanitized[$field] = self::sanitizeInput($value, $depth + 1);

				continue;

			}

			if(is_scalar($value) === FALSE or mb_strlen((string)$value) > self::FIELD_VALUE_MAX_LENGTH) {
				continue;
			}

			$sanitized[$field] = $value;

		}

		return $sanitized;

	}

	public static function isFieldName(string $field): bool {

		return (
			$field !== ''
			and mb_strlen($field) <= self::FIELD_NAME_MAX_LENGTH
			and preg_match(self::FIELD_NAME_PATTERN, $field) === 1
		);

	}

	abstract public static function getType(): string;

	abstract public static function getYear(): int;

	/**
	 * La campagne EDI-TVA dont ce formulaire relève (celle que l'envoi déclare) : celle de son année pour la CA3, celle
	 * de l'année suivante pour une déclaration annuelle, déposée l'année d'après, comme la DGFiP publie ses millésimes
	 * (`getMissingVersions()`). Le CA12A de l'exercice 2026 part ainsi sous la campagne 2027 (cahier EDI-TVA 2027,
	 * formulaire 3517BCA12A applicable au 31/12/2026).
	 */
	public static function getEdiCampaign(): int {

		return match(static::getType()) {
			Declaration::CA3 => static::getYear(),
			Declaration::CA12, Declaration::CA12A => static::getYear() + 1,
		};

	}

	/**
	 * Taux de TVA → case du formulaire où se liquide sa taxe, pour la zone de la structure
	 * (`Structure::getVatZone()`). Les DOM déclarent sur leurs propres lignes, et le même 2,1 % n'y
	 * tombe pas dans la case métropolitaine.
	 *
	 * @return array<string, string>
	 */
	abstract public static function getTaxRates(?string $vatZone): array;

	/**
	 * Case qui plafonne l'imputation du crédit d'accise sur la TVA.
	 *
	 * Les trois formulaires ouvrent la même colonne (b) au cadre des accises, « crédit imputé sur la
	 * TVA, dans la limite de la ligne … », mais ne désignent pas la même ligne : TD sur la CA3, 33
	 * sur le 3517-S, 28 sur le 3517-AGR.
	 */
	const EXCISE_IMPUTATION_LIMIT_FIELD = '';

	/**
	 * Case qui porte le total des taxes assimilées : ligne 29 sur la CA3, où elle est reportée de
	 * l'annexe 3310-A, ligne 55 sur le 3517-S, ligne 40 sur le 3517-AGR.
	 *
	 * Sert à mesurer ce que la liquidation comptable laisse de côté (cf. VatLib).
	 */
	const ASSIMILATED_TAXES_FIELD = '';

	/**
	 * Case du remboursement de crédit demandé, et celle du montant qu'il ne peut dépasser : la CA3
	 * les porte aux lignes 26 et 25, le 3517-S et le 3517-AGR au cadre VII, cases d et c.
	 */
	const REFUND_REQUESTED_FIELD = '';
	const REFUND_MAXIMUM_FIELD = '';

	/**
	 * Case de l'excédent de versement compris dans le maximum, que le minimum de remboursement ne vise
	 * pas : cadre VII, case b du 3517-S, ligne 43 du 3517-AGR. La CA3 n'en porte pas.
	 */
	const REFUND_EXCESS_FIELD = '';

	/** Case du total à payer, que l'envoi aux impôts borne (`EDI_TOTAL_MAXIMUM`) : ligne 41 de la CA12A, 32 de la CA3. */
	const TOTAL_DUE_FIELD = '';

	/**
	 * Transcription du formulaire en EDI-TVA, que l'envoi lit : son nom dans le cahier des charges, puis, pour chaque case, le
	 * code de la donnée, le segment qui porte sa valeur (`MOA`, `QTY` ou `PCD`) et la ligne du formulaire qui la porte,
	 * par laquelle un refus d'envoi la nomme. Une colonne que le formulaire ne repère pas, celle du crédit d'accise
	 * constaté, a une ligne vide et se nomme par ce qu'elle porte. Un millésime qui ne porte pas la transcription ne se
	 * télédéclare pas : on n'envoie pas un formulaire sur la table d'une autre année.
	 *
	 * Une case que la transcription laisse de côté est nommée dans `EDI_IGNORED` avec sa raison, pour qu'une case ajoutée
	 * au formulaire ne parte pas en silence sans code.
	 */
	const EDI_FORM = '';
	const EDI_CODES = [];
	const EDI_IGNORED = [];

	/**
	 * Annexe qui part dans le même message que le formulaire, et la transcription de ses cases : la 3310A de la CA3. Une
	 * case de l'écran n'appartient qu'à l'une des deux tables.
	 */
	const EDI_ANNEX_FORM = '';
	const EDI_ANNEX_CODES = [];

	/**
	 * Cases que l'envoi ne sait pas transcrire, avec la ligne qui les porte : une déclaration qui en sert une se dépose
	 * dans l'espace professionnel.
	 */
	const EDI_UNSUPPORTED = [];

	/**
	 * Code de la donnée qui porte le type de déclaration, 12 ou 12E, que seule la CA12A connaît, et celui de la case
	 * néant, servie quand aucun montant ne part (rejet 049).
	 */
	const EDI_TYPE_CODE = '';
	const EDI_EMPTY_CODE = '';

	/** Plus grand total à payer que l'envoi accepte : six chiffres en CA12A (rejet 229), neuf en CA3 (rejet 227). */
	const EDI_TOTAL_MAXIMUM = 0;

	/**
	 * Bases et taxes qui se déclarent ensemble, case de la taxe vers la case de sa base, en montant ou en quantité, et le
	 * numéro de sa ligne : la DGFiP rejette l'une servie sans l'autre (contrôles 111 et 112).
	 */
	const EDI_PAIRED = [];

	/**
	 * Taxes de `EDI_PAIRED` que la DGFiP ne contrôle que dans un sens, une base servie sans sa taxe : une taxe sans base
	 * n'y est pas rejetée (la ligne n'est pas au contrôle 112).
	 */
	const EDI_PAIRED_FROM_BASE = [];

	/**
	 * Taxes que la DGFiP rapproche de leur base, case de la taxe vers sa base, le taux le plus bas et le plus haut
	 * admis (en %), et la ligne : une taxe hors de ces bornes, sur les montants arrondis, est rejetée (contrôle 117).
	 */
	const EDI_RATIOS = [];

	/**
	 * Taxes dont la DGFiP borne la base plutôt que la taxe, au même format que `EDI_RATIOS` : la base est rejetée hors de
	 * taxe × 100 / taux le plus haut et taxe × 100 / taux le plus bas, bornes arrondies (contrôle 244).
	 */
	const EDI_BASE_RATIOS = [];

	/**
	 * Une case servie qui exige qu'une au moins des cases citées le soit aussi, et la ligne qui la porte
	 * (contrôles 038 et 140 de la CA3, 135 de la CA12A, 257 de la 3310A).
	 */
	const EDI_REQUIRED = [];

	/**
	 * Une case qui ne peut être inférieure à la somme des cases qui la composent, en liste de `[case, [composantes],
	 * ligne]` puisqu'une même case peut en borner plusieurs (contrôles 131, 205, 251, 252, 254 et 255 de la CA3 et de la
	 * 3310A).
	 */
	const EDI_AT_MOST = [];

	/**
	 * Deux groupes de cases dont les sommes doivent être égales, en liste de `[[cases], [cases], [lignes], [lignes]]`
	 * (contrôles 281, 282 et 283 de la CA3).
	 */
	const EDI_EQUAL = [];

	/**
	 * Cases qui partent ensemble, zéros compris, dès que l'une est servie : la DGFiP rejette le groupe incomplet
	 * (contrôles 231, 256 et 318).
	 */
	const EDI_TOGETHER = [];

	/**
	 * Cases dont le code n'existe qu'à partir d'une date de fin de période, quand la table de l'année change en cours
	 * d'année, avec cette date et la ligne : une déclaration antérieure qui en sert une ne peut pas partir.
	 */
	const EDI_SINCE = [];

	/**
	 * Pourcentages, la ligne qui les porte et la plus grande valeur admise, quand ils sont servis : strictement positifs,
	 * au plus 100 en CA12A, sous 100 en CA3 (contrôle 116).
	 */
	const EDI_PERCENT = [];

	/**
	 * Cases du cadre des accises qu'un envoi ne peut pas servir, faute de produire l'annexe 3310TIC, et la seule taxe qui
	 * part sans elle, avec les totaux qui la reprennent : la DGFiP rejette sans l'annexe tout crédit ou taxe d'accise, sauf
	 * la taxe sur le gazole non routier agricole (contrôle 013). Le contrôle 013 ne vise que les deux totaux, mais un crédit
	 * imputé ou remboursé ne se sert pas sans le crédit constaté qui le porte (contrôle 287) : refuser la colonne entière ne
	 * rejette rien de plus que ce que la DGFiP rejetterait.
	 */
	const EDI_EXCISE_FIELDS = [];
	const EDI_EXCISE_ALONE = [];

	/* Formulaire de la demande de remboursement : avec la CA12A, avec la CA3 */
	const string REFUND_3517DDR = '3517DDR';
	const string REFUND_3519 = '3519';

	/**
	 * Formulaire de la demande de remboursement, qui part seule dans le flux de remboursement,
	 * et ses montants, case de la déclaration vers le code de la donnée. La DGFiP n'applique que la version la plus récente
	 * du formulaire, quelle que soit la période (vol. III 3.2.16 et 3.2.17) : la demande ne dépend pas du millésime.
	 */
	const EDI_REFUND_FORM = '';
	const EDI_REFUND_CODES = [];

	/**
	 * Ligne du chiffre d'affaires que le cadre A déduit du cadre des taux, cases qui disent, par nature, la base
	 * d'opération imposable à un taux sans ligne, et case du taux constaté : cette base sort alors du chiffre
	 * d'affaires sans entrer dans aucune ligne, ce qu'aucun calcul ne rattrape (`Ca3_2025Lib::deriveUnlined()`, R-96).
	 */
	const SALES_FIELD = '';
	const UNLINED_FIELDS = [];
	const UNLINED_RATE_FIELD = '';

	/**
	 * Lignes du taux déclarées en base × taux, case vers numéro de ligne. La TVA collectée de la comptabilité y reste lisible sous
	 * `<case>-accounted`, pour que l'écran dise un écart et que la liquidation solde le 4457 réellement passé.
	 */
	const RATE_TAX_FIELDS = [];

	/**
	 * Cases que `collect()` ne pose que servies, absentes de la photo de la comptabilité quand elles valent zéro. Le relevé
	 * des changements (`getChangedFields()`) les lit à zéro des deux côtés, pour annoncer celle qui paraît comme celle
	 * qui disparaît.
	 */
	const SERVED_FIELDS = [];

	/** Écart entre le 4457 d'un taux et sa base × taux en deçà duquel les arrondis l'expliquent. */
	const RATE_TAX_TOLERANCE = 1.0;

	/**
	 * Ce que le 4457 de chaque ligne du taux porte de plus que base × taux, et de moins (négatif), au-delà de l'arrondi.
	 * La ligne se lit avant le report des avoirs en excès (`carryCreditNotes()`) : le report ne crée ni n'efface d'écart.
	 */
	public static function getRateTaxGaps(array $values): array {

		$gaps = [];

		foreach(array_keys(static::RATE_TAX_FIELDS) as $field) {

			$gap = round(self::get($values, $field.'-accounted') - self::getBeforeCarry($values, $field), 2);

			if(abs($gap) >= static::RATE_TAX_TOLERANCE) {
				$gaps[$field] = $gap;
			}

		}

		return $gaps;

	}

	/**
	 * Ce que le 4457 de la comptabilité porte au-delà de ce que la déclaration en déclare, sur chaque ligne du taux dont le
	 * 4457 dépasse base × taux : une taxe facturée et non déclarée, ou une écriture fausse. La liquidation ne le passe pas
	 * en produit (`VatLib::createOperations()`).
	 *
	 * @param array $calculated Les cases de la comptabilité, au centime
	 * @param array $declared Les cases de la déclaration
	 */
	public static function getRateTaxUndeclared(array $calculated, array $declared): array {

		$undeclared = [];

		foreach(self::getRateTaxGaps($calculated) as $field => $gap) {

			// Le déclaré est lui aussi ramené à la ligne d'avant le report. Une déclaration enregistrée avant le report porte
			// la ligne négative telle quelle, et son `data` n'est jamais recalculé : seule une ligne déclarée positive ou
			// nulle a pu voir sa taxe reportée
			$declaredBeforeCarry = self::get($declared, $field);

			if($declaredBeforeCarry >= 0.0) {
				$declaredBeforeCarry -= self::get($calculated, $field.'-credit-notes');
			}

			$excess = round(self::get($calculated, $field.'-accounted') - $declaredBeforeCarry, 2);

			if($gap > 0 and $excess >= static::RATE_TAX_TOLERANCE) {
				$undeclared[$field] = $excess;
			}

		}

		return $undeclared;

	}

	/** Ce que le 4457 des lignes du taux porte de plus que base × taux, toutes lignes confondues, au centime. */
	public static function getRateTaxAccountedGap(array $calculated): float {

		$gap = 0.0;

		foreach(array_keys(static::RATE_TAX_FIELDS) as $field) {
			$gap += self::get($calculated, $field.'-accounted') - self::getBeforeCarry($calculated, $field);
		}

		return round($gap, 2);

	}

	/** La ligne du taux telle que la comptabilité la mesure, avant que les avoirs en excès n'en soient reportés. */
	private static function getBeforeCarry(array $values, string $field): float {

		return self::get($values, $field) - self::get($values, $field.'-credit-notes');

	}

	/**
	 * Ce que l'imputation du crédit d'accise dépasse du plafond, 0 quand elle le respecte.
	 *
	 * Les cases X1 à XA sont saisies : rien n'empêche d'y porter plus que la TVA due. Comme la TVA
	 * nette due est plancher à zéro, le dépassement était absorbé sans trace — la ligne 28 tombait à
	 * zéro, le reliquat à rembourser ne récupérait pas l'excédent, et le crédit d'accise était perdu
	 * en silence. On calcule donc l'écart ici pour que l'écran puisse le dire.
	 *
	 * Volontairement pas de plafonnement automatique : la ligne X5 est un report pur de X4 sur les
	 * trois formulaires, la corriger d'office ferait diverger l'écran du papier. C'est une saisie à
	 * reprendre, pas un calcul à rectifier.
	 */
	protected static function deriveExciseOverImputation(array $values, int $precision): float {

		if(static::EXCISE_IMPUTATION_LIMIT_FIELD === '') {
			return 0.0;
		}

		return round(
			max(0.0, self::get($values, 'X4') - self::get($values, static::EXCISE_IMPUTATION_LIMIT_FIELD)),
			$precision
		);

	}

	/**
	 * Les cases dérivées. Source unique : l'UI s'en sert pour verrouiller, saveCerfa pour ignorer le POST.
	 *
	 * Toujours des chaînes. PHP convertit en entiers les clés numériques d'un littéral de tableau —
	 * `['4213' => 1]` donne la clé `4213` —, si bien que les listes bâties sur `array_keys()` des
	 * tarifs mêlaient `int` et `string`. Rien n'en souffrait, tout ce qui les consomme comparant en
	 * chaînes, mais le type annoncé n'était pas celui rendu, et une comparaison stricte posée un
	 * jour dessus aurait échoué sur la moitié de la liste sans rien dire.
	 *
	 * @return string[]
	 */
	final public static function getComputedFields(): array {

		return array_map(strval(...), static::defineComputedFields());

	}

	/**
	 * Ce que chaque millésime déclare comme cases dérivées ; normalisé par getComputedFields().
	 */
	abstract protected static function defineComputedFields(): array;

	/**
	 * Cases pré-remplies à partir de la comptabilité.
	 */
	abstract protected static function collect(array $context, int $precision): array;

	/**
	 * Ce que la comptabilité dit, case par case.
	 *
	 * Sert à signaler les cases dont la valeur déclarée s'écarte du journal : l'utilisateur a le
	 * droit de les corriger (ventes réalisées hors de {siteName}, régularisation), mais l'écart
	 * doit rester visible — sur l'écran comme à la relecture de la déclaration.
	 */
	public static function getCollected(array $context, int $precision = 0): array {

		return static::collect($context, $precision);

	}

	/**
	 * Cases dont la valeur a changé entre deux photos de la comptabilité.
	 *
	 * Comparaison pure : ce sont les appelants qui décident ce qu'ils comparent. Les cases absentes
	 * de $after sont ignorées — un formulaire qui gagne une case ne doit pas la faire passer pour
	 * un changement du journal. Les cases de `SERVED_FIELDS` font exception : leur absence vaut zéro.
	 *
	 * @return array<string, array{before: float, after: float}>
	 */
	public static function getChangedFields(array $before, array $after): array {

		$changes = [];
		$served = array_fill_keys(static::SERVED_FIELDS, 0.0);

		foreach($before + $served as $field => $valueBefore) {

			// Le report des avoirs en excès se lit sur les lignes du taux et la ligne 21 qui le portent
			if(
				(array_key_exists($field, $after) === FALSE and array_key_exists($field, $served) === FALSE) or
				str_ends_with($field, '-credit-notes')
			) {
				continue;
			}

			$valueBefore = round((float)$valueBefore, 2);
			$valueAfter = round(self::get($after, $field), 2);

			if($valueBefore === $valueAfter) {
				continue;
			}

			$changes[$field] = [
				'before' => $valueBefore,
				'after' => $valueAfter,
			] + static::getFieldLine($field);

		}

		return $changes;

	}

	/**
	 * Repère d'une case sur le CERFA : numéro de ligne et libellé, tels que l'utilisateur les lit
	 * sur le formulaire. Le code de télédéclaration (0207) ne lui parle pas.
	 *
	 * Une case de base porte le même repère que sa taxe, la distinction étant faite par la mention
	 * « base HT ».
	 *
	 * @return array{line: string, label: string}
	 */
	public static function getFieldLine(string $field): array {

		$isBase = str_ends_with($field, '-base');
		$code = $isBase ? mb_substr($field, 0, -mb_strlen('-base')) : $field;

		[$line, $label] = static::COLLECTED_LINES[$code] ?? ['', $code];

		return [
			'line' => $line,
			'label' => $isBase ? $label.' — '.s("base HT") : $label,
		];

	}

	/**
	 * Cases dérivées des autres cases. Reçoit les valeurs collectées et saisies, renvoie uniquement
	 * les cases dérivées.
	 */
	abstract protected static function derive(array $values, array $context, int $precision): array;

	/**
	 * La case a du cadre VII des formulaires annuels ne porte que le crédit remboursable : sous le minimum,
	 * hors événement, il se reporte sur la déclaration suivante, et seul l'excédent de versement se
	 * rembourse (R-94). Le seuil se juge sur l'euro arrondi, comme la case.
	 */
	protected static function deriveRefundableCredit(float $credit, array $context): float {

		return round($credit) >= $context['refundMinimum'] ? $credit : 0.0;

	}

	/**
	 * @param array $context Donnée comptable (cf. VatLib::getContext()) et minimum de remboursement
	 * @param array $input Cases saisies par l'utilisateur ; vide au premier rendu
	 */
	public static function compute(array $context, array $input = [], int $precision = 0): array {

		$values = static::collect($context, $precision);

		// La saisie prime sur le pré-remplissage, mais jamais sur une case dérivée
		$computed = array_flip(static::getComputedFields());

		foreach($input as $field => $value) {

			if(isset($computed[$field])) {
				continue;
			}

			$values[$field] = is_numeric($value) ? (float)$value : $value;

		}

		return array_replace($values, static::derive($values, $context, $precision));

	}

	/**
	 * Lecture défensive d'une case : une case jamais servie vaut 0.
	 *
	 * Certaines cases du CERFA sont postées en série (propriete[0], propriete[1]...) et remontent
	 * donc en tableau. Les caster en float donnerait 1 pour tout tableau non vide : elles ne sont
	 * lisibles que par sumIndexed().
	 */
	protected static function get(array $values, string $field): float {

		$value = $values[$field] ?? 0;

		return is_array($value) ? 0.0 : (float)$value;

	}

	protected static function sum(array $values, array $fields, int $precision): float {

		$total = 0.0;

		foreach($fields as $field) {
			$total += self::get($values, $field);
		}

		return round($total, $precision);

	}

	/**
	 * Base HT collectée pour un taux donné, tous comptes de produits confondus.
	 */
	protected static function base(array $context, string $vatRate, int $precision): float {

		return round($context['sales'][$vatRate]['amount'] ?? 0, $precision);

	}

	/**
	 * Total d'un compte de TVA, tous taux confondus.
	 */
	protected static function accountTax(array $context, string $account, int $precision): float {

		return round(array_sum(array_column($context['taxes'][$account] ?? [], 'amount')), $precision);

	}

	/**
	 * Total d'une classe de comptes de TVA, sous-comptes compris, moins les classes qu'on en écarte.
	 *
	 * La collecte ramène les comptes de TVA par préfixe (4456 pour la déductible, 4457 pour la
	 * collectée) mais les indexe sous leur numéro exact. Les lire un par un fait donc disparaître de
	 * la déclaration tout ce qu'un plan comptable subdivise — un 44568 lu nulle part, c'est de la
	 * TVA déductible perdue.
	 *
	 * $excluded sert aux comptes qui ont leur propre ligne sur le formulaire : les immobilisations
	 * (44562) ne doivent pas revenir dans la ligne des autres biens et services.
	 *
	 * $vatRate limite la somme à un taux, pour les lignes du cadre B qui ventilent la TVA collectée
	 * taux par taux ; NULL les prend tous. Le taux est celui de l'écriture de produit ou de charge à
	 * laquelle la ligne de TVA est rattachée, pas celui du compte : un sous-compte de TVA collectée
	 * tombe donc dans la ligne du taux de ses opérations.
	 */
	public static function accountTaxUnder(array $context, string $class, array $excluded, int $precision, ?string $vatRate = NULL): float {

		$total = 0.0;

		foreach(($context['taxes'] ?? []) as $account => $byRate) {

			if(str_starts_with((string)$account, $class) === FALSE) {
				continue;
			}

			foreach($excluded as $excludedClass) {
				if(str_starts_with((string)$account, $excludedClass)) {
					continue 2;
				}
			}

			$total += ($vatRate === NULL)
				? array_sum(array_column($byRate, 'amount'))
				: ($byRate[$vatRate]['amount'] ?? 0);

		}

		return round($total, $precision);

	}

	/**
	 * La TVA déductible des comptes de la classe, sans celle des écritures rattrapées : sa déduction s'inscrit
	 * à part, à la ligne des omissions (article 208 de l'annexe II au CGI), ou se perd une fois son délai passé
	 * (VatLib::getCaughtUpTaxes()). S'y ajoute la taxe des factures reçues dont le droit est né dans la période
	 * et qui restent dues à sa fin (DeclarationPurchaseLib::getContext()), qu'aucune écriture ne porte encore.
	 */
	protected static function deductibleTaxUnder(array $context, string $class, array $excluded, int $precision): float {

		return round(
			self::accountTaxUnder($context, $class, $excluded, $precision)
			- self::accountTaxUnder(['taxes' => $context['caughtUp']['allowed'] ?? []], $class, $excluded, $precision)
			- self::accountTaxUnder(['taxes' => $context['caughtUp']['lost'] ?? []], $class, $excluded, $precision)
			+ self::accountTaxUnder(['taxes' => $context['purchaseRight']['period'] ?? []], $class, $excluded, $precision),
			$precision
		);

	}

	/**
	 * La TVA des avoirs de fournisseurs d'une classe de comptes (`RawLib::getVatReversalContext()`), au centime,
	 * avec les mêmes exclusions que `accountTaxUnder()`. Un contexte composé à la main pour un formulaire qui ne
	 * les lit pas n'en porte pas, comme il ne porte pas toujours de taxes ni d'écritures rattrapées.
	 */
	public static function deductibleTaxCreditUnder(array $context, string $class, array $excluded): float {

		$taxes = [];

		foreach(($context['deductibleTaxCredits'] ?? []) as $account => $amount) {
			$taxes[$account] = [['amount' => $amount]];
		}

		// Les avoirs qui rectifient une facture prise sur la période de son droit (DeclarationPurchaseLib::getContext())
		foreach(($context['purchaseRight']['credits'] ?? []) as $account => $amount) {
			$taxes[$account][] = ['amount' => $amount];
		}

		return self::accountTaxUnder(['taxes' => $taxes], $class, $excluded, 2);

	}

	/**
	 * La TVA déductible des écritures rattrapées dont la déduction est encore dans son délai : la ligne des
	 * omissions de déduction, case 0059 sur les trois formulaires. S'y ajoute celle des factures reçues dont le droit
	 * est né avant la période et que la déclaration de leur période n'a pas pu prendre (DeclarationPurchaseLib).
	 */
	protected static function caughtUpDeductible(array $context, int $precision): float {

		return round(
			self::accountTaxUnder(['taxes' => $context['caughtUp']['allowed'] ?? []], \account\AccountSetting::VAT_BUY_CLASS_PREFIX, [], $precision)
			+ self::accountTaxUnder(['taxes' => $context['purchaseRight']['caughtUp'] ?? []], \account\AccountSetting::VAT_BUY_CLASS_PREFIX, [], $precision),
			$precision
		);

	}

	/**
	 * Une ligne du taux ne se déclare jamais négative : la télédéclaration refuse tout montant négatif
	 * (`VatMessageLib::checkNegative()`). La taxe des avoirs qui dépassent les ventes d'un taux est une déduction, que
	 * la ligne des omissions et régularisations reçoit (CA3 ligne 21, 3517-S ligne 25, 3517-AGR ligne 20), et la ligne du
	 * taux ne garde que sa part autoliquidée. Chaque taux se juge seul, sans compensation avec un autre
	 * (Q2). Un montant arrondi à -0 ne compte pas, comme la ligne E2 (R-96).
	 *
	 * Seule la taxe des ventes et prestations du redevable, avoirs compris, se reporte : le 4457 du taux, ou base × taux
	 * sur un formulaire à `RATE_TAX_FIELDS`. L'article 272, 1 du CGI ne rend récupérable que la taxe perçue sur des
	 * ventes. La taxe autoliquidée que la ligne du taux contient aussi (`$selfAssessed`, base et taxe par case) est
	 * due par le redevable et ne devient déductible que déclarée (CGI, art. 271, II, 2, b) : elle reste dans la ligne,
	 * avec sa base, et la CA3 la rappelle en ligne 17, que le contrôle EDI 254 borne par la ligne 16. Ce qui décide du
	 * report est donc le signe de la part des ventes, ligne moins taxe autoliquidée, et non celui de la ligne entière :
	 * un 4457 de -5 à côté de 11 de taxe autoliquidée reporte 5 et laisse 11. La base se juge de même, et la base
	 * reportée est celle des ventes seule. Ce qui sort de la ligne est exactement ce qui est reporté, arrondi compris.
	 * Le 3517-AGR déclare l'autoliquidation sur ses propres lignes et ne passe rien sous `$selfAssessed`.
	 *
	 * La taxe reportée reste lisible sous `0059-credit-notes` : la liquidation la retranche du débit du 44571, qui
	 * solde le 4457 réellement passé, et la base de dispense des acomptes de la TVA brute. Sous `<case>-credit-notes`
	 * aussi, taux par taux, sur un formulaire à `RATE_TAX_FIELDS`, où l'écart au 4457 se mesure sur la ligne d'avant le
	 * report.
	 *
	 * Rend à part la taxe des seuls taux dont la base est aussi reportée : sur la CA3, seule la part venue des avoirs entre
	 * dans le détail HH de la ligne 21, et le contrôle 140 n'accepte HH qu'avec une base en B5.
	 *
	 * @param array<string, array{base: float, tax: float}> $selfAssessed La base et la taxe autoliquidées que contient la ligne de chaque case
	 * @return array{0: array, 1: float, 2: float} Les valeurs, la base reportée, et la taxe des taux dont la base est reportée
	 */
	protected static function carryCreditNotes(array $values, ?string $vatZone, int $precision, array $selfAssessed = []): array {

		$baseCarried = 0.0;
		$taxCarried = 0.0;
		$taxCarriedWithBase = 0.0;

		foreach(static::getTaxRates($vatZone) as $field) {

			$selfAssessedBase = round($selfAssessed[$field]['base'] ?? 0.0, $precision);
			$selfAssessedTax = round($selfAssessed[$field]['tax'] ?? 0.0, $precision);

			$base = round(self::get($values, $field.'-base') - $selfAssessedBase, $precision);
			$tax = round(self::get($values, $field) - $selfAssessedTax, $precision);

			// Une part des ventes arrondie à zéro par le bas vaut -0, que < 0 ne reporte pas : la ligne reprend alors sa seule
			// part autoliquidée, sans quoi elle afficherait -0, comme E2 (`Ca3_2025Lib::collect()`)
			if($base < 0) {
				$baseCarried -= $base;
				$values[$field.'-base'] = $selfAssessedBase;
			} else if($base == 0.0) {
				$values[$field.'-base'] = $selfAssessedBase;
			}

			if($tax < 0) {

				$taxCarried -= $tax;
				$values[$field] = $selfAssessedTax;

				if($base < 0) {
					$taxCarriedWithBase -= $tax;
				}

				if(isset(static::RATE_TAX_FIELDS[$field])) {
					$values[$field.'-credit-notes'] = -$tax;
				}

			} else if($tax == 0.0) {
				$values[$field] = $selfAssessedTax;
			}

		}

		$values['0059-credit-notes'] = round($taxCarried, $precision);

		return [$values, round($baseCarried, $precision), round($taxCarriedWithBase, $precision)];

	}

	protected static function raw(array $context, string $key): float {

		return (float)($context['raw'][$key] ?? 0);

	}

	/**
	 * Base HT des cessions d'immobilisations, tous taux confondus.
	 */
	protected static function assetDisposalBase(array $context): float {

		return array_sum($context['assetDisposal']['base'] ?? []);

	}

	/**
	 * Base HT des cessions d'immobilisations, pour un taux.
	 */
	protected static function assetDisposalBaseAtRate(array $context, string $vatRate): float {

		return (float)($context['assetDisposal']['base'][$vatRate] ?? 0);

	}

	/**
	 * TVA collectée sur les cessions d'immobilisations, tous taux confondus.
	 */
	protected static function assetDisposalTax(array $context): float {

		return array_sum($context['assetDisposal']['tax'] ?? []);

	}

	/**
	 * TVA antérieurement déduite à reverser, écrite dans la pièce de sortie des immobilisations et dans le
	 * groupe de la TVA rendue sur l'autoconsommation (`RawLib::vatReversal()`), et au livre des recettes, où
	 * ni l'une ni l'autre ne s'écrit, gardée sur la fiche (`RawLib::vatReversalFromSheet()`) et sur la ligne
	 * de la TVA rendue (`RawLib::vatReversalFromSelfConsumption()`). Un préremplissage : la saisie de la
	 * ligne le remplace.
	 */
	protected static function vatReversal(array $context, int $precision): float {

		return round((float)$context['vatReversal'], $precision);

	}

	/**
	 * TVA collectée sur les cessions d'immobilisations, pour un taux.
	 */
	protected static function assetDisposalTaxAtRate(array $context, string $vatRate): float {

		return (float)($context['assetDisposal']['tax'][$vatRate] ?? 0);

	}

	/**
	 * Base HT des retraits d'un bien dans le patrimoine privé, tous taux confondus : ceux du journal et ceux
	 * de la fiche seule (`RawLib::assetInKindFromSheet()`).
	 */
	protected static function assetWithdrawalBase(array $context): float {

		return self::assetWithdrawalJournalBase($context) + self::assetInKindSheetBase($context, \asset\Asset::WITHDRAWAL);

	}

	/**
	 * TVA des retraits d'un bien dans le patrimoine privé, tous taux confondus, journal et fiche seule.
	 */
	protected static function assetWithdrawalTax(array $context): float {

		return array_sum($context['assetWithdrawal']['tax']) + self::assetInKindSheetTax($context, \asset\Asset::WITHDRAWAL);

	}

	/**
	 * Base HT des apports ou des retraits de la fiche seule, d'un exercice au livre des recettes, tous taux
	 * confondus (`RawLib::assetInKindFromSheet()`).
	 */
	protected static function assetInKindSheetBase(array $context, string $disposalReason): float {

		return array_sum($context['assetInKindSheet'][$disposalReason]['base']);

	}

	/**
	 * TVA des apports ou des retraits de la fiche seule, tous taux confondus.
	 */
	protected static function assetInKindSheetTax(array $context, string $disposalReason): float {

		return array_sum($context['assetInKindSheet'][$disposalReason]['tax']);

	}

	/**
	 * Base HT des retraits passés au journal, tous taux confondus : la part que les ventes du journal comptent déjà.
	 */
	protected static function assetWithdrawalJournalBase(array $context): float {

		return array_sum($context['assetWithdrawal']['base']);

	}

	/**
	 * Base HT des retraits passés au journal, pour un taux.
	 */
	protected static function assetWithdrawalJournalBaseAtRate(array $context, string $vatRate): float {

		return (float)($context['assetWithdrawal']['base'][$vatRate] ?? 0);

	}

	/**
	 * TVA des retraits passés au journal, pour un taux.
	 */
	protected static function assetWithdrawalJournalTaxAtRate(array $context, string $vatRate): float {

		return (float)($context['assetWithdrawal']['tax'][$vatRate] ?? 0);

	}

	/**
	 * Base HT de l'autoconsommation taxée, livraison à soi-même, tous taux confondus
	 * (`RawLib::selfConsumptionBase()`).
	 */
	protected static function selfConsumptionBase(array $context): float {

		return array_sum($context['selfConsumption']['base']);

	}

	/**
	 * Base HT de l'autoconsommation taxée, pour un taux.
	 */
	protected static function selfConsumptionBaseAtRate(array $context, string $vatRate): float {

		return (float)($context['selfConsumption']['base'][$vatRate] ?? 0);

	}

	/**
	 * TVA collectée sur l'autoconsommation taxée, tous taux confondus (`RawLib::selfConsumptionTaxByRate()`).
	 */
	protected static function selfConsumptionTax(array $context): float {

		return array_sum($context['selfConsumption']['tax']);

	}

	/**
	 * TVA collectée sur l'autoconsommation taxée, pour un taux.
	 */
	protected static function selfConsumptionTaxAtRate(array $context, string $vatRate): float {

		return (float)($context['selfConsumption']['tax'][$vatRate] ?? 0);

	}

	/**
	 * Base HT des apports et des retraits de la fiche seule, pour un taux : aucune écriture ne la porte.
	 */
	protected static function assetInKindSheetBaseAtRate(array $context, string $vatRate): float {

		return array_sum(array_map(fn(array $byRate) => (float)($byRate['base'][$vatRate] ?? 0), $context['assetInKindSheet']));

	}

	/**
	 * TVA des apports et des retraits de la fiche seule, pour un taux.
	 */
	protected static function assetInKindSheetTaxAtRate(array $context, string $vatRate): float {

		return array_sum(array_map(fn(array $byRate) => (float)($byRate['tax'][$vatRate] ?? 0), $context['assetInKindSheet']));

	}

	/**
	 * Base HT des opérations autoliquidées d'une nature donnée ('goods' ou 'services'), tous taux
	 * confondus.
	 */
	protected static function intracomBase(array $context, string $nature): float {

		return array_sum($context['intracom']['base'][$nature] ?? []);

	}

	/**
	 * Base HT des opérations autoliquidées d'une nature donnée, pour un taux.
	 */
	protected static function intracomBaseAtRate(array $context, string $nature, string $vatRate): float {

		return (float)($context['intracom']['base'][$nature][$vatRate] ?? 0);

	}

	/**
	 * TVA due sur les opérations autoliquidées d'une nature donnée, tous taux confondus.
	 */
	protected static function intracomTax(array $context, string $nature): float {

		return array_sum($context['intracom']['tax'][$nature] ?? []);

	}

	/**
	 * TVA due sur les opérations autoliquidées d'une nature donnée, pour un taux.
	 */
	protected static function intracomTaxAtRate(array $context, string $nature, string $vatRate): float {

		return (float)($context['intracom']['tax'][$nature][$vatRate] ?? 0);

	}

	/**
	 * Somme d'une série indexée (propriete[0], propriete[1]...), utilisée par les lignes du CERFA
	 * ventilées par collectivité.
	 *
	 * PHP remonte ces champs sous forme de tableau sur une clé unique. Le caster en float donnerait
	 * 1 pour tout tableau non vide, d'où la somme explicite.
	 */
	protected static function sumIndexed(array $values, string $field, int $precision): float {

		$value = $values[$field] ?? [];

		if(is_array($value) === FALSE) {
			return round((float)$value, $precision);
		}

		$total = 0.0;

		foreach($value as $item) {
			$total += (float)$item;
		}

		return round($total, $precision);

	}

}
?>
