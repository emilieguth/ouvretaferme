<?php
namespace overview;

/**
 * Les seuils que la page de l'exercice suit pour l'activité annexe (bout 6 du chantier multi-activités).
 *
 * Ce Lib ne fait que lire : il mesure, compare à la limite et dit au conditionnel ce qu'un dépassement voudrait
 * dire. Il ne change aucun régime et ne bloque rien.
 *
 * Sous-lot 6a : le micro-BIC et le micro-BNC, ceux d'une entreprise individuelle au micro-BA dont l'activité
 * annexe ne se rattache pas au bénéfice agricole (le micro-BA ne connaît pas de rattachement). L'entreprise
 * individuelle au réel qui ne rattache pas les attendra de l'article 75 du CGI, en 6b.
 *
 * Sous-lot 6c : une seule déclaration de TVA (article 298 bis du CGI, III bis), qui lit les années de l'article 75.
 *
 * Sous-lot 6d : le micro-BA (article 69 du CGI, I, et article 71, 1°, pour un GAEC), qui lit lui aussi les années de
 * l'article 75. Ce n'est pas un seuil de l'annexe mais de l'activité agricole : il reste dans le bloc de
 * l'annexe, mais se lit pour tout exercice au micro-BA, sans la porte de l'annexe (décidé le 2026-11-09).
 */
class ThresholdLib {

	/** Les cartes de l'activité annexe. Le micro-BA, seuil de l'activité agricole, n'en est pas et n'a pas leur porte. */
	const ANCILLARY_TYPES = [self::ARTICLE_75, self::VAT, self::MICRO_BIC, self::MICRO_BNC];

	const MICRO_BIC = 'micro-bic';
	const MICRO_BNC = 'micro-bnc';

	const UNDER = 'under';
	const OVER = 'over';
	const INCOMPLETE = 'incomplete';

	/** La seule année de référence au-dessus : le régime tient encore, l'année jugée décidera de la suivante. */
	const CONSEQUENCE_NEXT = 'next';
	/** Les deux années de référence au-dessus : le régime cesse pour l'année jugée. */
	const CONSEQUENCE_NOW = 'now';

	/** Une année de référence lue en entier, une année que Ouvretaferme n'a pas, une année d'avant l'activité. */
	const COVERED = 'covered';
	const MISSING = 'missing';
	const BEFORE = 'before';

	/** Les catégories annexes, celles que range `incomeCategory`. */
	const CATEGORIES = [\account\Account::COMMERCIAL_SALES, \account\Account::COMMERCIAL_SERVICES, \account\Account::COMMERCIAL_FURNISHED_CLASSIFIED, \account\Account::COMMERCIAL_FURNISHED, \account\Account::NON_COMMERCIAL];

	/** Les catégories que juge la limite des prestations, le meublé classé et les chambres d'hôtes avec les services (article 50-0 du CGI, 1, 2°). */
	const SERVICES_CATEGORIES = [\account\Account::COMMERCIAL_SERVICES, \account\Account::COMMERCIAL_FURNISHED_CLASSIFIED];

	/** Le global du 1°, que toutes les catégories commerciales partagent (article 50-0 du CGI, 1, cinquième alinéa). */
	const GLOBAL = 'global';

	/**
	 * Les seuils du micro-BIC, par année jugée (B6-2) : article 50-0 du CGI, 1, 1° (ventes et fourniture de logement,
	 * qui borne aussi le global), 1° bis (meublé de tourisme non classé, non indexé) et 2° (autres prestations).
	 * BOI-BAREME-000044, version du 19/08/2026, § 1, § 10 et § 20, lus le 07/10/2026 : 2025 seule, puis
	 * « années 2026 à 2028 ». Un millésime absent n'hérite pas du précédent, la carte le dit.
	 */
	const MICRO_BIC_THRESHOLDS = [
		2025 => [self::GLOBAL => 188700, \account\Account::COMMERCIAL_FURNISHED => 15000, \account\Account::COMMERCIAL_SERVICES => 77700],
		2026 => [self::GLOBAL => 203100, \account\Account::COMMERCIAL_FURNISHED => 15000, \account\Account::COMMERCIAL_SERVICES => 83600],
		2027 => [self::GLOBAL => 203100, \account\Account::COMMERCIAL_FURNISHED => 15000, \account\Account::COMMERCIAL_SERVICES => 83600],
		2028 => [self::GLOBAL => 203100, \account\Account::COMMERCIAL_FURNISHED => 15000, \account\Account::COMMERCIAL_SERVICES => 83600],
	];

	/**
	 * Le seuil du micro-BNC, par année jugée : article 102 ter du CGI, 1. BOI-BAREME-000044 § 50, version du 19/08/2026,
	 * lu le 07/10/2026 : 77 700 € « pour les années 2023 à 2025 », 83 600 € « pour les années 2026 à 2028 ».
	 */
	const MICRO_BNC_THRESHOLDS = [
		2023 => 77700,
		2024 => 77700,
		2025 => 77700,
		2026 => 83600,
		2027 => 83600,
		2028 => 83600,
	];

	const MICRO_ENTREPRISE = 'micro-entreprise';

	/** Les activités d'une micro-entreprise, que la carte et le livre-journal présentent sans savoir laquelle elle exerce. */
	const SALES_GOODS = 'sales-goods';
	const SERVICES_OTHER = 'services-other';
	const FURNISHED_CLASSIFIED = 'furnished-classified';
	const FURNISHED_UNCLASSIFIED = 'furnished-unclassified';
	const FURNISHED_OTHER = 'furnished-other';
	const PROFESSION = 'profession';

	/**
	 * Pour chaque activité, ses cases de la 2042-C-PRO n° 11222*28 (revenus 2025) à titre professionnel, non
	 * professionnel et sous versement libératoire, et la clé de son seuil dans MICRO_BIC_THRESHOLDS, NULL pour le
	 * micro-BNC. Le formulaire n'a pas de ligne professionnelle propre au meublé de tourisme non classé : il se
	 * déclare avec les locations meublées, en 5KP. Le meublé classé et les chambres d'hôtes relèvent du seuil des
	 * prestations, le meublé non classé du sien (article 50-0 du CGI, 1, 1° bis et 2°).
	 */
	const MICRO_ENTREPRISE_ACTIVITIES = [
		self::SALES_GOODS => ['professional' => '5KO', 'nonProfessional' => '5NO', 'liberatory' => '5TA', 'threshold' => self::GLOBAL],
		self::SERVICES_OTHER => ['professional' => '5KP', 'nonProfessional' => '5NP', 'liberatory' => '5TB', 'threshold' => \account\Account::COMMERCIAL_SERVICES],
		self::FURNISHED_CLASSIFIED => ['professional' => '5KP', 'nonProfessional' => '5NG', 'liberatory' => '5TB', 'threshold' => \account\Account::COMMERCIAL_SERVICES],
		self::FURNISHED_UNCLASSIFIED => ['professional' => '5KP', 'nonProfessional' => '5NH', 'liberatory' => '5TB', 'threshold' => \account\Account::COMMERCIAL_FURNISHED],
		self::FURNISHED_OTHER => ['professional' => '5KP', 'nonProfessional' => '5NI', 'liberatory' => '5TB', 'threshold' => \account\Account::COMMERCIAL_SERVICES],
		self::PROFESSION => ['professional' => '5HQ', 'nonProfessional' => '5KU', 'liberatory' => '5TE', 'threshold' => NULL],
	];

	const ARTICLE_75 = 'article-75';

	/** Les deux limites de l'article 75 du CGI : le plafond, ou le seuil du groupement d'un GAEC, et la moitié des recettes agricoles. */
	const CEILING = 'ceiling';
	const GROUP = 'group';
	const HALF = 'half';

	/**
	 * Article 75, BOI-BA-CHAMP-10-40 § 270 à § 320 (B6-6) : 100 000 € TTC, multipliés pour un GAEC par le nombre
	 * d'associés exploitants, quatre au plus (article 71 du CGI, 1° bis, B6-7), et la moitié des recettes agricoles.
	 */
	const ARTICLE_75_CEILING = 100000;
	const ARTICLE_75_ASSOCIATES_MAX = 4;
	const ARTICLE_75_SHARE = 0.5;

	/**
	 * Les produits hors ventes qu'un compte rangé dans l'annexe apporte à ses recettes à l'article 75 : aides et
	 * subventions, ristournes, produits divers de gestion courante dont les indemnités du 7587 (BOI-BA-CHAMP-10-40
	 * § 280, qui compte tous les produits de l'activité). La quote-part des subventions d'équipement (747) n'est
	 * pas une somme encaissée, mais l'étalement d'une subvention déjà reçue. Le produit d'une cession (757) est
	 * celui d'un actif qui sort, pas une recette de l'activité (décidé le 2026-11-01, comme au micro-BNC).
	 */
	const ARTICLE_75_ANCILLARY_CLASSES = [\journal\IncomeBookLib::GRANT_CLASS, '754', '758'];

	/** Les trois premières années de l'activité agricole, l'article 75 ne lit que l'année précédente (§ 290). */
	const ARTICLE_75_FIRST_YEARS = 3;

	/** Les conséquences d'un dépassement de l'article 75, une par forme (B6-11). */
	const CONSEQUENCE_DETACHED = 'detached';
	const CONSEQUENCE_CORPORATE_TAX = 'corporate-tax';
	const CONSEQUENCE_SEPARATE = 'separate';

	const VAT = 'vat';

	/**
	 * Une seule déclaration de TVA, article 298 bis du CGI, III bis (B6-9) : 100 000 € TTC et la moitié des recettes
	 * agricoles, appréciés pour un GAEC au niveau du groupement, sans multiplication par le nombre d'associés
	 * (B6-A29) : l'article 71 du CGI, 1° bis, ne vise que l'article 75.
	 */
	const VAT_CEILING = 100000;
	const VAT_SHARE = 0.5;

	/** Au-delà du seuil de TVA, l'annexe relève du régime général sur une seconde déclaration (R20). */
	const CONSEQUENCE_GENERAL_VAT = 'general-vat';

	const MICRO_BA = 'micro-ba';

	/**
	 * Le seuil du micro-BA de l'article 69 du CGI, I, dont les montants par années sont ceux du barème : 120 000 € HT
	 * pour 2024 et 2025, 129 200 € pour 2026 à 2028 (BOI-BAREME-000044 § 30, version du 19/08/2026).
	 *
	 * Le barème ne remonte pas avant 2024 : les années antérieures se lisent dans les versions passées de
	 * l'article 69 du CGI, I, lues le 19/10/2026. 82 200 € pour 2016, la première année du micro-BA, dont la « première
	 * révision triennale prendra effet à compter du 1er janvier 2017 » (BOI-BA-REG-10-10 § 10, version du
	 * 07/09/2016, lu mot pour mot le 19/10/2026), puis une révision tous les trois ans (article 69 du CGI, VI) : 82 800 € de
	 * 2017 à 2019 (version du 05/05/2017), 85 800 € de 2020 à 2022 (version du 25/07/2020) et 91 900 € pour 2023
	 * (version du 03/06/2023), la limite passant à 120 000 € dès les revenus 2024 (version du 01/01/2024).
	 *
	 * Indexé par l'année des revenus que la carte juge, celle où se clôt l'exercice : la moyenne de N-3 à N-1 décide
	 * du régime des revenus N (BOI-BA-REG-10-10 § 10), et le bénéfice d'une année est celui de l'exercice clos au
	 * cours de cette année (BOI-BA-BASE-20-10-10).
	 */
	const MICRO_BA_THRESHOLDS = [
		2016 => 82200,
		2017 => 82800,
		2018 => 82800,
		2019 => 82800,
		2020 => 85800,
		2021 => 85800,
		2022 => 85800,
		2023 => 91900,
		2024 => 120000,
		2025 => 120000,
		2026 => 129200,
		2027 => 129200,
		2028 => 129200,
	];

	/**
	 * Les recettes retenues pour le seuil du micro-BA (R47), par racine de compte du plan agricole, la plus longue
	 * l'emportant : TRUE entre, FALSE sort. Ce sont les sommes encaissées au cours de l'année civile
	 * (BOI-BA-REG-10-20-10 § 1), lues en crédit moins débit : le 709 se soustrait ainsi sous le 70 (§ 180).
	 *
	 * Un compte de classe 7 qu'aucune racine ne couvre entre, et la lecture le nomme
	 * (`getMicroBaReceipts()`) : une recette retenue à tort fait prévenir la structure trop tôt, jamais trop tard.
	 * Le 741 est le seul compte dont l'objet change de plan (`isMicroBaRetained()`).
	 */
	const MICRO_BA_ACCOUNTS = [
		// Les ventes de la production, hors taxes (§ 180), et les prestations du 704 et du 706 (§ 260)
		\account\AccountSetting::PRODUCT_SOLD_ACCOUNT_CLASS => TRUE,
		// Les travaux pour le compte de tiers et l'achat-revente relèvent du micro-BIC (BOI-BA-CHAMP-10-40 § 200 et § 250)
		'7041' => FALSE,
		'707' => FALSE,
		// Les recettes accessoires non agricoles (§ 360) et les locations (§ 350)
		'7082' => FALSE,
		'7083' => FALSE,
		'7084' => FALSE,
		// Les variations de stocks, la production immobilisée et l'autoconsommation n'encaissent rien
		'71' => FALSE,
		\account\AccountSetting::CAPITALIZED_PRODUCTION_ACCOUNT_CLASS => FALSE,
		\account\AccountSetting::PRODUCT_SELF_CONSUMPTION_ACCOUNT_CLASS => FALSE,
		// Les aides PAC et les subventions qui compensent un manque à gagner ou complètent un prix (§ 260)
		'740' => TRUE,
		'742' => TRUE,
		'743' => TRUE,
		\account\AccountSetting::PRODUCT_PAC_DIRECT_ACCOUNT_CLASS => TRUE,
		\account\AccountSetting::INCOME_GRANT_CLASS => TRUE,
		\account\AccountSetting::PRODUCT_OTHER_SUBVENTION_CLASS => TRUE,
		// Le remboursement forfaitaire de TVA (§ 400) et la quote-part des subventions d'équipement (§ 340)
		\account\AccountSetting::PRODUCT_OPERATING_SUBVENTION_ACCOUNT_CLASS => FALSE,
		\account\AccountSetting::INVESTMENT_GRANT_TO_RESULT_CLASS => FALSE,
		// Les ristournes des coopératives (§ 240), les quotes-parts d'opérations faites en commun et les indemnités (§ 260)
		\account\AccountSetting::PRODUCT_OTHER_ACCOUNT_CLASS => TRUE,
		'754' => TRUE,
		\account\AccountSetting::PRODUCT_OTHER_CLASS => TRUE,
		// Les redevances (§ 350), les recettes non agricoles (§ 360), les cessions (§ 320) et ce qui n'est pas une recette (§ 1)
		'751' => FALSE,
		'752' => FALSE,
		'753' => FALSE,
		'756' => FALSE,
		\account\AccountSetting::PRODUCT_ASSET_VALUE_CLASS => FALSE,
		'7582' => FALSE,
		'7584' => FALSE,
		'7585' => FALSE,
		'7586' => FALSE,
		// Les produits financiers (§ 360), exceptionnels (§ 1), les reprises et les transferts, qui n'encaissent rien
		\account\AccountSetting::PRODUCT_FINANCIAL_ACCOUNT_CLASS => FALSE,
		\account\AccountSetting::PRODUCT_EXCEPTIONAL_ACCOUNT_CLASS => FALSE,
		'78' => FALSE,
		'79' => FALSE,
	];

	// Ce que devient une ligne de recette pour le seuil du micro-BA
	const RECEIPT_RETAINED = 'retained';
	const RECEIPT_EXCLUDED = 'excluded';
	const RECEIPT_ANCILLARY = 'ancillary';

	/**
	 * Pour un GAEC, la limite d'un exploitant multipliée par le nombre d'associés, quatre au plus, et 60 % de cette
	 * limite par associé à partir de cinq. L'article 71, 1° ne borne pas le nombre d'associés : le plafond de quatre
	 * vient du barème (BOI-BAREME-000044 § 40, version du 19/08/2026). Mêmes clés que `MICRO_BA_THRESHOLDS`.
	 *
	 * Avant 2024, le montant se lit dans les versions passées de l'article 71, 1°, au rythme de l'article 69 :
	 * 328 800 € pour 2016 (version du 01/01/2016), 331 000 € de 2017 à 2019 (versions du 05/05/2017 et du
	 * 01/01/2019), 343 000 € de 2020 à 2022 (version du 25/07/2020) et 367 000 € pour 2023 (version du
	 * 03/06/2023). Ces montants ne sont pas une limite mais la condition de l'exception : « Toutefois, elle est égale à
	 * la limite prévue pour les exploitants individuels multipliée par le nombre d'associés, lorsque la moyenne des
	 * recettes du groupement est inférieure ou égale à 517 000€. » (article 71, 1°, version en vigueur, lu mot pour
	 * mot le 19/10/2026 par l'API Légifrance). Pour les revenus 2024, le barème
	 * l'emporte sur l'article 71, resté à 367 000 € jusqu'au 16/02/2025 : la doctrine publiée pour ces années est
	 * ce que l'exploitant et l'administration appliquent.
	 */
	const MICRO_BA_GROUP_LIMITS = [
		2016 => 328800,
		2017 => 331000,
		2018 => 331000,
		2019 => 331000,
		2020 => 343000,
		2021 => 343000,
		2022 => 343000,
		2023 => 367000,
		2024 => 480000,
		2025 => 480000,
		2026 => 517000,
		2027 => 517000,
		2028 => 517000,
	];

	/**
	 * Les recettes d'élevage ou de culture faites pour des tiers comptent cinq fois, puis trois fois à partir des
	 * revenus 2020 « pour les exploitants soumis au régime des micro-exploitations » (article 69 du CGI, VI, loi de finances
	 * pour 2021, BOI ACTU-2021-00147, lu mot pour mot le 19/10/2026). Ouvretaferme ne les distingue pas des autres
	 * recettes : la carte nomme le coefficient de l'année jugée sans l'appliquer.
	 */
	const MICRO_BA_THIRD_PARTY_THREE_FROM = 2020;

	const MICRO_BA_ASSOCIATES_MAX = 4;
	const MICRO_BA_GROUP_SHARE = 0.6;

	/**
	 * Jusqu'aux revenus 2025, les associés de GAEC en âge de la retraite ne comptent pas (article 71, 1°, version du
	 * 2025-02-16), exclusion retirée à compter des revenus 2026 (BOI-BA-REG-10-40). Ouvretaferme ne connaît pas leur
	 * âge : hors périmètre (B6-A38), la carte d'un GAEC le dit pour ces années-là (B6-A45).
	 */
	const MICRO_BA_RETIRED_UNTIL = 2025;

	/** Au-delà du seuil du micro-BA, un régime réel dès les revenus de l'année jugée (article 69 du CGI, I). */
	const CONSEQUENCE_REAL = 'real';

	const REAL_NORMAL = 'real-normal';

	/**
	 * Le seuil du réel normal de l'article 69 du CGI, II b : 391 000 € HT pour 2024 et 2025, 421 000 € pour 2026 à 2028
	 * (BOI-BAREME-000044 § 30, version du 19/08/2026), par l'année où se clôt l'exercice jugé, comme
	 * `MICRO_BA_THRESHOLDS`, et au même rythme avant 2024, dans les mêmes versions de l'article 69 : 350 000 €
	 * pour 2016, 352 000 € de 2017 à 2019, 365 000 € de 2020 à 2022 et 391 000 € pour 2023.
	 */
	const REAL_NORMAL_THRESHOLDS = [
		2016 => 350000,
		2017 => 352000,
		2018 => 352000,
		2019 => 352000,
		2020 => 365000,
		2021 => 365000,
		2022 => 365000,
		2023 => 391000,
		2024 => 391000,
		2025 => 391000,
		2026 => 421000,
		2027 => 421000,
		2028 => 421000,
	];

	/**
	 * Pour un GAEC, 60 % de la limite par associé, sans le plafond de quatre associés du micro-BA (BOI-BAREME-000044
	 * § 40, ligne de la limite supérieure du réel simplifié).
	 */
	const REAL_NORMAL_GROUP_SHARE = 0.6;

	/** La période triennale de l'article 69 du CGI, III. */
	const REAL_NORMAL_EXERCISES = 3;

	/** Au-delà du seuil du réel normal, le réel normal dès l'exercice jugé, dont la liasse est la 2143 (article 69 du CGI, III). */
	const CONSEQUENCE_REAL_NORMAL = 'real-normal';

	const REAL_SIMPLIFIED = 'real-simplified';

	/** Les deux seuils du réel simplifié à l'impôt sur les sociétés, dont un seul s'applique, celui de l'activité principale. */
	const SALES = 'sales';
	const SERVICES = 'services';

	/**
	 * Le seuil du réel simplifié d'une société à l'impôt sur les sociétés, par année jugée : article 302 septies A bis
	 * du CGI, IV (LEGIARTI000054374027), qui renvoie au b du III, lui-même aux 1° et 2° de l'article L. 162-4 du code
	 * des impositions sur les biens et services (LEGIARTI000051216656) jusqu'au 31/12/2026. BOI-BAREME-000044, version
	 * du 19/08/2026, § 1 et § 20, lus le 28/10/2026 : 840 000 € et 254 000 € pour 2025, 945 000 € et 286 000 € pour
	 * « 2026 à 2028 ». Le III c qui remplace ce renvoi au 01/01/2027 (LEGIARTI000051221167) fixe ses propres montants,
	 * actualisés tous les trois ans, que le barème ne publie pas encore : à partir de 2027, la carte dit le seuil
	 * inconnu plutôt que de reprendre celui de 2026.
	 */
	const REAL_SIMPLIFIED_THRESHOLDS = [
		2025 => [self::SALES => 840000, self::SERVICES => 254000],
		2026 => [self::SALES => 945000, self::SERVICES => 286000],
	];

	/** Au réel normal, un chiffre d'affaires sous le seuil ouvre le réel simplifié, sauf option (article 302 septies A bis du CGI, IV et V). */
	const CONSEQUENCE_REAL_SIMPLIFIED = 'real-simplified';

	/**
	 * Les cartes de la synthèse de l'exercice, parmi toutes celles de `getAll()` : les seules qui demandent d'agir,
	 * un seuil dépassé (décidé le 23/10). Les autres ne se lisent que dans le panneau des seuils.
	 *
	 * @return array<string, array> par type de seuil
	 */
	public static function getSummary(array $thresholds): array {

		// Au réel normal, le seuil du réel simplifié dépassé justifie le régime, il ne demande rien
		return array_filter($thresholds, fn(array $threshold) => (
			$threshold['state'] === self::OVER and
			($threshold['type'] !== self::REAL_SIMPLIFIED or $threshold['isRealNormal'] === FALSE)
		));

	}

	/**
	 * Toutes les cartes de l'exercice, dans l'ordre de la planche : l'article 75, la TVA, le micro-BIC et le
	 * micro-BNC, la micro-entreprise, puis le micro-BA ou le réel normal, qui ne se montrent jamais ensemble, et enfin le réel simplifié à
	 * l'impôt sur les sociétés, qui ne se montre avec aucun des deux.
	 *
	 * L'article 75, la TVA et le micro-BA lisent les mêmes années de la même façon : elles se lisent une fois, quand
	 * l'une des cartes concerne la structure, et passent à chacune (C1 de l'architecte, en 6c puis en 6d). Le réel
	 * normal lit des exercices, et les lit seul.
	 *
	 * @return array<string, array> par type de seuil
	 */
	public static function getAll(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): array {

		$thresholds = [];
		$ancillary = [];

		$hasArticle75 = $eFinancialYear->acceptAncillaryResult();
		$hasVat = self::acceptVat($eStructure, $eFinancialYear);
		$hasMicroBa = self::acceptMicroBa($eFinancialYear);

		if($hasArticle75 or $hasVat or $hasMicroBa) {
			$ancillary = self::getAncillaryYears($eStructure, $eFinancialYear, $hasMicroBa);
		}

		if($hasArticle75) {
			$thresholds += self::buildArticle75($eFinancialYear, $ancillary);
		}

		if($hasVat) {
			$thresholds += self::buildVat($eFinancialYear, $ancillary);
		}

		$thresholds += self::getMicro($eStructure, $eFinancialYear);
		$thresholds += self::getMicroEntreprise($eFinancialYear);

		if($hasMicroBa) {
			$thresholds += self::buildMicroBa($eFinancialYear, $ancillary);
		}

		$thresholds += self::getRealNormal($eStructure, $eFinancialYear);
		$thresholds += self::getRealSimplified($eStructure, $eFinancialYear);

		return $thresholds;

	}

	/**
	 * Le rattachement de l'activité annexe au bénéfice agricole (article 75 du CGI), pour une structure dont l'exercice
	 * peut rattacher (`FinancialYear::acceptAncillaryResult()` : au réel, ou une société au micro-BA, jamais à
	 * l'impôt sur les sociétés). La structure a déclaré son activité annexe : la carte se montre même sans
	 * catégorie rangée, ses années se lisant alors inconnues et s'offrant à la saisie (B6-A6).
	 *
	 * Au micro-BA, l'article 75 ne s'applique pas et une société déclare toujours son annexe à part
	 * (BOI-BA-CHAMP-10-40 §§ 200 et 230) : la carte n'y mesure que le seuil de l'impôt sur les sociétés, qui ne
	 * compte que les recettes commerciales (article 206, 2 du CGI, § 220), avec les mêmes limites (§ 450).
	 *
	 * Les années lues sont celles de `getAncillaryYears()`, et leur moyenne TTC (B6-6). Pas de prorata, une
	 * année de création se lit telle quelle. Au premier exercice, l'annexe peut se rattacher au réel, par tolérance
	 * pour une société (BOI-BA-CHAMP-10-40 § 320), et une société au micro-BA reste hors de l'impôt sur les sociétés
	 * (§ 320, transposé par le renvoi du § 220).
	 *
	 * @return array<string, array> la carte, sous sa clé, ou rien
	 */
	public static function getArticle75(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): array {

		if($eFinancialYear->acceptAncillaryResult() === FALSE) {
			return [];
		}

		return self::buildArticle75($eFinancialYear, self::getAncillaryYears($eStructure, $eFinancialYear, FALSE));

	}

	/** La carte de l'article 75 sur une lecture des années déjà faite. */
	private static function buildArticle75(\financialYear\FinancialYear $eFinancialYear, array $ancillary): array {

		$eFinancialYear->expects(['associates']);

		$threshold = self::getAncillaryThreshold(self::ARTICLE_75, $eFinancialYear, $ancillary, $ancillary['yearArticle75'], $ancillary['yearsArticle75']);

		// Seule une société arrive ici au micro-BA (`acceptAncillaryResult()`), et le seuil n'y décide que de l'IS
		$threshold['isCorporateTaxOnly'] = ($eFinancialYear['taxSystem'] === \financialYear\FinancialYear::MICRO_BA);

		$categories = $ancillary['categories'];
		$threshold['hasCommercial'] = array_any(\financialYear\Income::COMMERCIAL, fn(string $category) => isset($categories[$category]));

		if($ancillary['isFirstExercise']) {
			return [self::ARTICLE_75 => $threshold];
		}

		if($threshold['missing'] !== []) {
			$threshold['state'] = self::INCOMPLETE;
			return [self::ARTICLE_75 => $threshold];
		}

		$years = $ancillary['yearsArticle75'];
		$income = array_intersect_key($ancillary['income'], array_flip($years));

		$measured = $threshold['isCorporateTaxOnly'] ? 'commercial' : 'ancillary';

		$ancillaryAverage = round(array_sum(array_column($income, $measured)) / count($years), 2);
		$agricultural = round(array_sum(array_column($income, 'agricultural')) / count($years), 2);

		foreach($years as $yearRead) {
			$threshold['annex'][$yearRead] = round($income[$yearRead][$measured], 2);
		}

		if($eFinancialYear->isGaec()) {

			$associates = $eFinancialYear['associates'];

			if($associates === NULL or $associates < 1) {
				$threshold['associatesMissing'] = TRUE;
				$limit = NULL;
			} else {
				$limit = self::ARTICLE_75_CEILING * min($associates, self::ARTICLE_75_ASSOCIATES_MAX);
			}

			$threshold['lines'][] = ['kind' => self::GROUP, 'amount' => $ancillaryAverage, 'limit' => $limit];

		} else {
			$threshold['lines'][] = ['kind' => self::CEILING, 'amount' => $ancillaryAverage, 'limit' => self::ARTICLE_75_CEILING];
		}

		$threshold['lines'][] = ['kind' => self::HALF, 'amount' => $ancillaryAverage, 'limit' => round($agricultural * self::ARTICLE_75_SHARE, 2)];

		if(self::isOver($threshold['lines'])) {

			$threshold['state'] = self::OVER;

			if($eFinancialYear->isIndividual()) {
				$threshold['consequence'] = self::CONSEQUENCE_DETACHED;
			// Au micro-BA, un dépassement ne se mesure que sur le commercial et ne mène qu'à l'IS, la déclaration à part étant déjà due
			} else if($threshold['isCorporateTaxOnly'] or $threshold['hasCommercial']) {
				$threshold['consequence'] = self::CONSEQUENCE_CORPORATE_TAX;
			} else {
				$threshold['consequence'] = self::CONSEQUENCE_SEPARATE;
			}

		} else if($threshold['associatesMissing']) {
			$threshold['state'] = self::INCOMPLETE;
		}

		return [self::ARTICLE_75 => $threshold];

	}

	/**
	 * Une seule déclaration de TVA pour les recettes agricoles et celles de l'activité annexe (article 298 bis du CGI,
	 * III bis, B6-9), pour une structure au simplifié agricole qui a déclaré son activité annexe, quel que soit
	 * son régime d'imposition des bénéfices.
	 *
	 * Mêmes années que l'article 75 (`getAncillaryYears()`), et le même dénominateur, qui ne compte déjà pas les
	 * cessions d'immobilisations (§ 290), à ceci près qu'il retire le remboursement forfaitaire, que l'article 75
	 * garde ; au numérateur, les seules recettes annexes à un taux de TVA non nul, ou la part taxée d'une année
	 * saisie (B6-A1). L'année de création réduit le plafond au prorata temporis quand son exercice se clôt au
	 * 31/12 (§ 280, B6-A32, B6-A37) : ses recettes se lisent telles quelles, et la moitié se compare aux
	 * recettes réelles. Un seul dépassement suffit (§ 330).
	 *
	 * @return array<string, array> la carte, sous sa clé, ou rien
	 */
	public static function getVat(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): array {

		if(self::acceptVat($eStructure, $eFinancialYear) === FALSE) {
			return [];
		}

		return self::buildVat($eFinancialYear, self::getAncillaryYears($eStructure, $eFinancialYear, FALSE));

	}

	/**
	 * La carte de la TVA sur une lecture des années déjà faite. Le prorata s'applique ici, sur le plafond : la
	 * lecture est commune avec l'article 75, qui n'en a pas.
	 *
	 * Le § 280 réduit le plafond l'année qui suit le début d'activité, quand l'année précédente se lit seule,
	 * et seulement « dans le cas où l'exercice comptable coïncide avec l'année civile » : un premier exercice
	 * qui ne se clôt pas au 31/12 garde le plafond entier (B6-A37). Dans une moyenne de trois ans où entrerait
	 * l'année de création, le texte ne dit pas de prorata : le plafond reste entier (B6-A36).
	 */
	private static function buildVat(\financialYear\FinancialYear $eFinancialYear, array $ancillary): array {

		$threshold = self::getAncillaryThreshold(self::VAT, $eFinancialYear, $ancillary, $ancillary['yearArticle75'], $ancillary['yearsArticle75']);
		$threshold['isUntaxed'] = FALSE;

		if($ancillary['isFirstExercise']) {
			return [self::VAT => $threshold];
		}

		if($threshold['missing'] !== []) {
			$threshold['state'] = self::INCOMPLETE;
			return [self::VAT => $threshold];
		}

		$years = $ancillary['yearsArticle75'];

		$taxable = 0.0;
		$agricultural = 0.0;

		foreach($years as $yearRead) {

			$threshold['annex'][$yearRead] = round($ancillary['income'][$yearRead]['taxable'], 2);

			$taxable += $ancillary['income'][$yearRead]['taxable'];
			$agricultural += $ancillary['income'][$yearRead]['agricultural'] - $ancillary['income'][$yearRead]['agriculturalExcluded'];

		}

		$ceiling = self::VAT_CEILING;

		if(count($years) === 1) {

			$coverage = $ancillary['coverage'][$years[0]];
			$eFinancialYearCreation = $ancillary['cFinancialYearByYear'][$years[0]]->first();

			if(
				$coverage['startDate'] !== NULL and
				$eFinancialYearCreation['endDate'] === \journal\IncomeBookLib::getEndDate($years[0])
			) {
				$threshold['prorata'][$years[0]] = $coverage['startDate'];
				$ceiling = round(self::VAT_CEILING / $coverage['factor'], 2);
			}

		}

		$taxableAverage = round($taxable / count($years), 2);
		$agriculturalAverage = round($agricultural / count($years), 2);

		$threshold['isUntaxed'] = ($taxableAverage === 0.0);

		$threshold['lines'][] = ['kind' => self::CEILING, 'amount' => $taxableAverage, 'limit' => $ceiling];
		$threshold['lines'][] = ['kind' => self::HALF, 'amount' => $taxableAverage, 'limit' => round($agriculturalAverage * self::VAT_SHARE, 2)];

		if(self::isOver($threshold['lines'])) {
			$threshold['state'] = self::OVER;
			$threshold['consequence'] = self::CONSEQUENCE_GENERAL_VAT;
		}

		return [self::VAT => $threshold];

	}

	/**
	 * La structure suit-elle le seuil de TVA sur cet exercice ? Assujettie, au simplifié agricole confirmé
	 * (B6-A27), avec une activité annexe déclarée. Les années lues sont civiles : un exercice décalé sous
	 * l'option de l'exercice (B6-A28), ou dont l'option n'est pas encore renseignée (B6-A31), n'a pas de carte,
	 * la saisie ne pouvant compléter qu'une année civile.
	 */
	private static function acceptVat(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): bool {

		$eFinancialYear->expects(['startDate', 'vatSystem']);

		if(
			$eFinancialYear['vatSystem'] !== \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE or
			\account\Account::isAncillaryWritable() === FALSE
		) {
			return FALSE;
		}

		if(
			$eFinancialYear->isVatOptionFinancialYearAsked() and
			$eFinancialYear->getVatOptionFinancialYear() !== FALSE
		) {
			return FALSE;
		}

		return \structure\ConfigurationLib::getHasVatByDate($eStructure, $eFinancialYear['startDate']);

	}

	/**
	 * Le micro-BA (article 69 du CGI, I) : la moyenne HT des recettes retenues pour le seuil des trois années civiles avant
	 * celle où se clôt l'exercice (`getAncillaryYears()`), comparée au seuil des revenus de cette année de clôture
	 * (B6-A42), ou à celui du groupement pour un GAEC (article 71, 1°). Les recettes retenues sont celles de R47
	 * (`getMicroBaReceipts()`), hors activité annexe. Un seul dépassement suffit, sans seconde année (B6-A2).
	 *
	 * @return array<string, array> la carte, sous sa clé, ou rien
	 */
	public static function getMicroBa(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): array {

		if(self::acceptMicroBa($eFinancialYear) === FALSE) {
			return [];
		}

		return [self::MICRO_BA => self::measureMicroBa($eStructure, $eFinancialYear)];

	}

	/**
	 * La mesure de la carte du micro-BA, sans sa porte : la carte la lit pour un exercice au micro-BA, la création
	 * de l'exercice suivant pour proposer son régime (`FinancialYearLib::proposeTaxSystem()`), quel que soit le
	 * régime recopié. L'exercice peut ne pas être encore enregistré.
	 */
	public static function measureMicroBa(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): array {

		return self::buildMicroBa($eFinancialYear, self::getAncillaryYears($eStructure, $eFinancialYear, TRUE))[self::MICRO_BA];

	}

	/**
	 * Tout exercice au micro-BA, quelle que soit sa forme, avec ou sans activité annexe : la moyenne des recettes
	 * est celle de l'activité agricole (décidé le 2026-11-09).
	 */
	public static function acceptMicroBa(\financialYear\FinancialYear $eFinancialYear): bool {

		$eFinancialYear->expects(['taxSystem']);

		return ($eFinancialYear['taxSystem'] === \financialYear\FinancialYear::MICRO_BA);

	}

	/**
	 * La carte du micro-BA sur une lecture des années déjà faite.
	 *
	 * N est l'année civile de clôture, comme pour le micro-BIC : un exercice décalé touche deux années, et seule la
	 * seconde est encore à juger (B6-A42). Toujours N-3, N-2 et N-1 divisées par trois, dès l'année de création
	 * (B6-A40, BOI-BA-REG-10-10 § 20) : une année d'avant le début de l'activité agricole compte pour zéro, et le
	 * détail ne nomme que les années d'activité. L'année de création se lit telle quelle, sans prorata. L'EARL
	 * unipersonnelle issue d'une exploitation individuelle, qui garde ses recettes d'avant, est hors périmètre : rien
	 * ne la signale.
	 */
	private static function buildMicroBa(\financialYear\FinancialYear $eFinancialYear, array $ancillary): array {

		$threshold = self::getAncillaryThreshold(self::MICRO_BA, $eFinancialYear, array_merge($ancillary, $ancillary['microBa']), $ancillary['yearMicroBa'], $ancillary['yearsMicroBa']);

		return [self::MICRO_BA => self::buildMicroBaLines($threshold, $ancillary['microBa']['receipts'], $eFinancialYear)];

	}

	/**
	 * La moyenne, la limite et l'état d'une carte du micro-BA dont les années sont résolues, partagés par la carte et
	 * par la page du seuil du dossier de gestion (`ManagementFileLib::computeMicroThreshold()`), qui jugent la
	 * même année sur les mêmes recettes (R47). Une année qui manque laisse la carte incomplète, sans moyenne (R48).
	 *
	 * @param array<int, float> $receiptsByYear les recettes retenues de chaque année lue, zéro pour une année d'avant le début
	 */
	public static function buildMicroBaLines(array $threshold, array $receiptsByYear, \financialYear\FinancialYear $eFinancialYear): array {

		$eFinancialYear->expects(['associates']);

		$limit = self::MICRO_BA_THRESHOLDS[$threshold['year']] ?? NULL;
		$threshold['isKnown'] = ($limit !== NULL);
		$threshold['thirdPartyFactor'] = ($threshold['year'] >= self::MICRO_BA_THIRD_PARTY_THREE_FROM) ? 3 : 5;
		$threshold['kind'] = $eFinancialYear->isGaec() ? self::GROUP : self::CEILING;
		// La moyenne si l'exploitation a été créée avec le premier exercice, que seul le dossier calcule (R48)
		$threshold['conditional'] = NULL;
		// Le calcul de la limite d'un GAEC quand elle passe à 60 % par associé, que la carte détaille
		$threshold['groupShare'] = NULL;

		// Chaque année de la carte, avec son montant ou NULL quand elle manque : la carte les montre en regard, la
		// moyenne connue ou non
		$threshold['receipts'] = [];

		foreach($threshold['years'] as $yearRead) {
			$threshold['receipts'][$yearRead] = in_array($yearRead, $threshold['missing'], TRUE) ? NULL : round($receiptsByYear[$yearRead], 2);
		}

		if($eFinancialYear->isGaec()) {

			$associates = $eFinancialYear['associates'];

			if($associates === NULL or $associates < 1) {
				$threshold['associatesMissing'] = TRUE;
				$limit = NULL;
			}

		}

		if($threshold['missing'] !== []) {
			['limit' => $threshold['limit'], 'groupShare' => $threshold['groupShare']] = self::getMicroBaLimit($threshold['year'], $limit, $eFinancialYear, NULL);
			$threshold['state'] = self::INCOMPLETE;
			return $threshold;
		}

		$years = $threshold['years'];
		$total = 0.0;

		foreach($years as $yearRead) {
			$total += $receiptsByYear[$yearRead];
		}

		$average = round($total / count($years), 2);

		['limit' => $limit, 'groupShare' => $threshold['groupShare']] = self::getMicroBaLimit($threshold['year'], $limit, $eFinancialYear, $average);
		$threshold['limit'] = $limit;

		$threshold['lines'][] = ['kind' => $threshold['kind'], 'amount' => $average, 'limit' => $limit];

		if(self::isOver($threshold['lines'])) {
			$threshold['state'] = self::OVER;
			$threshold['consequence'] = self::CONSEQUENCE_REAL;
		} else if($threshold['associatesMissing'] or $threshold['isKnown'] === FALSE) {
			$threshold['state'] = self::INCOMPLETE;
		}

		return $threshold;

	}

	/**
	 * La limite d'un exploitant, ou celle du groupement pour un GAEC (article 71, 1°) : la limite multipliée par le
	 * nombre d'associés jusqu'à quatre tant que la moyenne reste sous `MICRO_BA_GROUP_LIMITS`, 60 % par associé
	 * sinon. Une moyenne entre `MICRO_BA_GROUP_LIMITS` et ce produit dépasse déjà, puisqu'elle passe aux 60 % : la
	 * limite montrée est donc le plus petit des deux, 367 000 € et non 4 × 91 900 € pour 2023. Sans moyenne, la carte montre la limite à quatre associés au plus : au-delà de `MICRO_BA_GROUP_LIMITS`,
	 * la moyenne dépasse de toute façon la limite à 60 %, qui est plus basse.
	 *
	 * `groupShare` détaille le calcul à 60 %, NULL quand il ne s'applique pas. `ceiling` n'y est posé que pour un
	 * groupement de quatre associés au plus, que sa moyenne a fait passer aux 60 %.
	 *
	 * @return array{limit: int|float|null, groupShare: ?array{share: float, limit: int|float, associates: int, total: float, ceiling: ?int}}
	 */
	private static function getMicroBaLimit(int $year, int|float|null $limit, \financialYear\FinancialYear $eFinancialYear, ?float $average): array {

		if($limit === NULL or $eFinancialYear->isGaec() === FALSE) {
			return ['limit' => $limit, 'groupShare' => NULL];
		}

		$associates = $eFinancialYear['associates'];

		if(
			$associates <= self::MICRO_BA_ASSOCIATES_MAX and
			($average === NULL or $average <= self::MICRO_BA_GROUP_LIMITS[$year])
		) {
			return ['limit' => min($limit * $associates, self::MICRO_BA_GROUP_LIMITS[$year]), 'groupShare' => NULL];
		}

		$total = round($limit * self::MICRO_BA_GROUP_SHARE * $associates, 2);

		return [
			'limit' => $total,
			'groupShare' => [
				'share' => self::MICRO_BA_GROUP_SHARE,
				'limit' => $limit,
				'associates' => $associates,
				'total' => $total,
				'ceiling' => ($associates <= self::MICRO_BA_ASSOCIATES_MAX) ? self::MICRO_BA_GROUP_LIMITS[$year] : NULL,
			],
		];

	}

	/**
	 * Le réel normal de l'article 69 du CGI, II b et III, pour un exercice au réel simplifié du bénéfice agricole, hors
	 * impôt sur les sociétés, que la structure ait ou non une activité annexe.
	 *
	 * La moyenne porte sur les trois exercices qui précèdent celui de la carte, et le réel normal s'appliquerait à
	 * celui-ci, « premier exercice suivant la période triennale » (article 69 du CGI, III ; BOI-BA-REG-10-10 § 110). Les
	 * recettes sont celles de chaque exercice (BOI-BA-REG-10-20-10 § 155) : les créances acquises à l'engagement
	 * (article 69 du CGI, V), les encaissements en trésorerie, que la carte nomme ainsi.
	 *
	 * Un exercice que la structure n'a pas dans le produit se suppose de douze mois. Civil, il se complète par la
	 * saisie de son année ; décalé, il laisse la carte à mesurer, la saisie ne couvrant qu'une année civile.
	 * La moyenne porte toujours sur trois exercices (BOI-BA-REG-10-10 § 110) : ceux d'avant le début de l'activité
	 * comptent pour zéro, « ces années sont considérées comme ayant des recettes nulles » (§ 20). Un exercice court
	 * ou long se lit tel quel, sans prorata, aucun texte ne le ramenant à douze mois (Q13). Au premier exercice,
	 * rien ne se mesure, et la carte ne se montre pas.
	 *
	 * @return array<string, array> la carte, sous sa clé, ou rien
	 */
	public static function getRealNormal(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): array {

		if(self::acceptRealNormal($eFinancialYear) === FALSE) {
			return [];
		}

		$threshold = self::measureRealNormal($eStructure, $eFinancialYear);

		return ($threshold === []) ? [] : [self::REAL_NORMAL => $threshold];

	}

	/**
	 * La mesure du réel normal, que lisent la carte des seuils au réel simplifié et la carte de la liasse au réel
	 * normal (lot régime), où elle dit si les recettes justifient le régime. Rien au premier exercice.
	 */
	public static function measureRealNormal(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): array {

		$exercises = self::getRealNormalExercises($eStructure, $eFinancialYear);

		if($exercises === []) {
			return [];
		}

		return self::buildRealNormal($eFinancialYear, $exercises, $eStructure['startedAt']);

	}

	/**
	 * Le seuil du réel normal tel que la loi l'énonce, par associé exploitant pour un GAEC, que disent la tuile de
	 * l'onboarding et la carte de la liasse. NULL quand le barème de l'année n'est pas publié : on ne dit jamais le seuil
	 * d'une autre année.
	 */
	public static function getRealNormalReference(int $year, bool $isGaec): ?float {

		$limit = self::REAL_NORMAL_THRESHOLDS[$year] ?? NULL;

		if($limit === NULL) {
			return NULL;
		}

		return $isGaec ? round($limit * self::REAL_NORMAL_GROUP_SHARE) : (float)$limit;

	}

	/** Un exercice au réel du bénéfice agricole, simplifié ou normal, hors impôt sur les sociétés. */
	public static function acceptMeasureRealNormal(\financialYear\FinancialYear $eFinancialYear): bool {

		$eFinancialYear->expects(['taxSystem']);

		return (
			in_array($eFinancialYear['taxSystem'], [\financialYear\FinancialYear::BA_REEL_SIMPLIFIE, \financialYear\FinancialYear::BA_REEL_NORMAL], TRUE) and
			$eFinancialYear->isCorporateTax() === FALSE
		);

	}

	/** Un exercice au réel simplifié du bénéfice agricole, hors impôt sur les sociétés. */
	public static function acceptRealNormal(\financialYear\FinancialYear $eFinancialYear): bool {

		$eFinancialYear->expects(['taxSystem']);

		return (
			$eFinancialYear['taxSystem'] === \financialYear\FinancialYear::BA_REEL_SIMPLIFIE and
			$eFinancialYear->isCorporateTax() === FALSE
		);

	}

	/**
	 * Les exercices de la moyenne, du plus ancien au plus récent. Chacun porte ses dates, l'exercice qui le tient
	 * ou un exercice vide, l'année de sa saisie quand il est civil et absent, ses recettes HT, ou NULL quand rien
	 * ne les dit, et sa tenue.
	 *
	 * @return list<array{startDate: string, endDate: string, eFinancialYear: \financialYear\FinancialYear, year: ?int, amount: ?float, isCash: bool}>
	 */
	private static function getRealNormalExercises(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): array {

		$eStructure->expects(['startedAt']);

		$cFinancialYearAll = \financialYear\FinancialYearLib::getAll();

		$exercises = [];
		$eFinancialYearNext = $eFinancialYear;

		for($position = 0; $position < self::REAL_NORMAL_EXERCISES; $position++) {

			$dates = \financialYear\FinancialYearLib::getPreviousFinancialYearDates($eFinancialYearNext);
			$eFinancialYearRead = $cFinancialYearAll->find(fn(\financialYear\FinancialYear $eFinancialYearAll) => $eFinancialYearAll['endDate'] === $dates['endDate'])->first() ?? new \financialYear\FinancialYear();

			if($eFinancialYearRead->notEmpty()) {

				$exercises[] = [
					'startDate' => $eFinancialYearRead['startDate'],
					'endDate' => $eFinancialYearRead['endDate'],
					'eFinancialYear' => $eFinancialYearRead,
					'year' => NULL,
					'amount' => NULL,
					'isCash' => (\journal\IncomeBookLib::getTenure($eFinancialYearRead) !== \financialYear\FinancialYear::ACCRUAL),
				];

				$eFinancialYearNext = $eFinancialYearRead;

				continue;

			}

			// Un exercice qui commencerait avant l'année du début de l'activité n'a pas existé : celui qui précède un
			// premier exercice ouvert en cours d'année finit dans cette année-là, et seul son début l'écarte
			if(
				$eStructure['startedAt'] !== NULL and
				(int)substr($dates['startDate'], 0, 4) < $eStructure['startedAt']
			) {
				break;
			}

			$isCivil = (
				substr($dates['startDate'], 5) === '01-01' and
				substr($dates['endDate'], 5) === '12-31'
			);

			$exercises[] = [
				'startDate' => $dates['startDate'],
				'endDate' => $dates['endDate'],
				'eFinancialYear' => new \financialYear\FinancialYear(),
				'year' => $isCivil ? (int)substr($dates['startDate'], 0, 4) : NULL,
				'amount' => NULL,
				'isCash' => FALSE,
			];

			$eFinancialYearNext = new \financialYear\FinancialYear(['startDate' => $dates['startDate']]);

		}

		$exercises = array_reverse($exercises);

		$cFinancialYear = new \Collection();

		foreach($exercises as $exercise) {
			if($exercise['eFinancialYear']->notEmpty()) {
				$cFinancialYear[$exercise['eFinancialYear']['id']] = $exercise['eFinancialYear'];
			}
		}

		$amounts = self::getAgriculturalByFinancialYear($cFinancialYear);
		$cIncome = \financialYear\IncomeLib::getByYears(array_values(array_filter(array_column($exercises, 'year'))));

		foreach($exercises as $position => $exercise) {

			if($exercise['eFinancialYear']->notEmpty()) {
				$exercises[$position]['amount'] = round($amounts[$exercise['eFinancialYear']['id']], 2);
			} else if(
				$exercise['year'] !== NULL and
				$cIncome->offsetExists($exercise['year']) and
				$cIncome[$exercise['year']]->offsetExists(\financialYear\Income::AGRICULTURAL)
			) {
				$exercises[$position]['amount'] = $cIncome[$exercise['year']][\financialYear\Income::AGRICULTURAL]['amountExcludingVat'];
			}

		}

		return $exercises;

	}

	/**
	 * Les recettes agricoles HT de chaque exercice, sur toutes ses écritures, sans celles des comptes que la structure
	 * a rangés dans une catégorie de l'activité annexe. Le remboursement forfaitaire de TVA n'entre pas dans les
	 * recettes du seuil, au réel comme au micro-BA (BOI-BA-REG-10-20-10 § 400).
	 *
	 * @return array<int, float> par exercice
	 */
	private static function getAgriculturalByFinancialYear(\Collection $cFinancialYear): array {

		return array_map(fn(array $amounts) => $amounts[\financialYear\Income::AGRICULTURAL], self::getIncomeByFinancialYear($cFinancialYear, [(string)\account\AccountSetting::PRODUCT_OPERATING_SUBVENTION_ACCOUNT_CLASS]));

	}

	/**
	 * Les recettes HT de chaque exercice, par catégorie : l'activité agricole, et chaque catégorie annexe où la
	 * structure a rangé un compte. Ce sont les comptes que lit `getIncomeOperations()`, moins ceux dont le numéro
	 * commence par une des racines `$classesExcluded`, que l'appelant écarte pour une mesure qui ne les retient pas.
	 *
	 * @param list<string> $classesExcluded
	 * @return array<int, array<string, float>> par exercice, puis par catégorie de `Income::CATEGORIES`
	 */
	public static function getIncomeByFinancialYear(\Collection $cFinancialYear, array $classesExcluded = []): array {

		if($cFinancialYear->empty()) {
			return [];
		}

		$categoriesByClass = \journal\IncomeBookLib::getCategoriesByClass($cFinancialYear);
		$amounts = array_fill_keys($cFinancialYear->getIds(), array_fill_keys(\financialYear\Income::CATEGORIES, 0.0));

		foreach(self::getIncomeOperations($cFinancialYear) as $eOperation) {

			if(\account\AccountLabelLib::isFromClasses($eOperation['accountNumber'], $classesExcluded)) {
				continue;
			}

			$financialYearId = $eOperation['financialYear']['id'];
			$category = $categoriesByClass[$financialYearId][$eOperation['accountNumber']] ?? \financialYear\Income::AGRICULTURAL;

			$amounts[$financialYearId][$category] += $eOperation['incomeExcludingVat'];

		}

		return $amounts;

	}

	/**
	 * La carte du réel normal sur ses exercices, comme `buildMicroBa()` sur ses années. Sans début d'activité, un
	 * exercice qui manque peut n'avoir jamais existé : `isStartedAtMissing` le dit, puisque l'année du début
	 * écarte les exercices d'avant (`getRealNormalExercises()`).
	 *
	 * Ces exercices écartés comptent pour zéro dans la moyenne, et `endDatesWithout` donne la date où chacun aurait
	 * fini, douze mois avant le suivant, pour que la carte les nomme. `isCivilWithout` dit s'ils tombent sur des
	 * années civiles.
	 */
	private static function buildRealNormal(\financialYear\FinancialYear $eFinancialYear, array $exercises, ?int $startedAt): array {

		$eFinancialYear->expects(['associates', 'endDate']);

		$year = (int)substr($eFinancialYear['endDate'], 0, 4);
		$limit = self::REAL_NORMAL_THRESHOLDS[$year] ?? NULL;

		$endDatesWithout = [];
		$eFinancialYearNext = new \financialYear\FinancialYear(['startDate' => $exercises[0]['startDate']]);

		for($position = count($exercises); $position < self::REAL_NORMAL_EXERCISES; $position++) {

			$dates = \financialYear\FinancialYearLib::getPreviousFinancialYearDates($eFinancialYearNext);
			array_unshift($endDatesWithout, $dates['endDate']);

			$eFinancialYearNext = new \financialYear\FinancialYear(['startDate' => $dates['startDate']]);

		}

		$threshold = [
			'type' => self::REAL_NORMAL,
			'year' => $year,
			'eFinancialYear' => $eFinancialYear,
			'exercises' => $exercises,
			'lines' => [],
			'missing' => array_values(array_filter(array_map(fn(array $exercise) => ($exercise['amount'] === NULL) ? $exercise['year'] : NULL, $exercises))),
			'entered' => array_values(array_filter(array_map(fn(array $exercise) => ($exercise['amount'] !== NULL) ? $exercise['year'] : NULL, $exercises))),
			'endDatesWithout' => $endDatesWithout,
			'isCivilWithout' => (substr($exercises[0]['startDate'], 5) === '01-01'),
			'unranged' => [],
			'partial' => [],
			'replaced' => [],
			'prorata' => [],
			'associatesMissing' => FALSE,
			'isStartedAtMissing' => FALSE,
			'isKnown' => ($limit !== NULL),
			'limitReference' => self::getRealNormalReference($year, $eFinancialYear->isGaec()),
			'state' => self::UNDER,
			'consequence' => NULL,
		];

		if(in_array(NULL, array_column($exercises, 'amount'), TRUE)) {
			$threshold['state'] = self::INCOMPLETE;
			$threshold['isStartedAtMissing'] = ($startedAt === NULL and self::isMissingBeforeKnown($exercises));
			return $threshold;
		}

		$average = round(array_sum(array_column($exercises, 'amount')) / self::REAL_NORMAL_EXERCISES, 2);

		if($eFinancialYear->isGaec()) {

			$associates = $eFinancialYear['associates'];

			if($associates === NULL or $associates < 1) {
				$threshold['associatesMissing'] = TRUE;
				$limit = NULL;
			} else if($limit !== NULL) {
				$limit = round($limit * self::REAL_NORMAL_GROUP_SHARE * $associates, 2);
			}

			$threshold['lines'][] = ['kind' => self::GROUP, 'amount' => $average, 'limit' => $limit];

		} else {
			$threshold['lines'][] = ['kind' => self::CEILING, 'amount' => $average, 'limit' => $limit];
		}

		if(self::isOver($threshold['lines'])) {
			$threshold['state'] = self::OVER;
			$threshold['consequence'] = self::CONSEQUENCE_REAL_NORMAL;
		} else if($threshold['associatesMissing'] or $threshold['isKnown'] === FALSE) {
			$threshold['state'] = self::INCOMPLETE;
		}

		return $threshold;

	}

	/**
	 * Les exercices absents précèdent tous le premier exercice connu. Un exercice absent qui en suit un connu
	 * appartient à l'activité, et l'année du début ne le lèverait pas.
	 *
	 * @param array $exercises Les exercices de `getRealNormalExercises()`, du plus ancien au plus récent
	 */
	private static function isMissingBeforeKnown(array $exercises): bool {

		$isKnown = FALSE;

		foreach($exercises as $exercise) {

			if($exercise['amount'] !== NULL) {
				$isKnown = TRUE;
			} else if($isKnown) {
				return FALSE;
			}

		}

		return TRUE;

	}

	/**
	 * Le seuil du réel simplifié d'une société à l'impôt sur les sociétés, au réel simplifié comme au réel normal. Une
	 * société agricole à l'impôt sur les sociétés suit l'article 302 septies A bis du CGI, IV, jamais l'article 69, que
	 * l'article 209, I ne cite pas : elle compare le chiffre d'affaires hors taxes de l'année civile précédente à un
	 * seul seuil, celui de son activité principale (article L. 162-4 du CIBS), et non une moyenne de recettes.
	 *
	 * Le régime se garde la première année qui suit un dépassement (article 302 septies A bis du CGI, III b, second
	 * alinéa, auquel renvoie le IV) : comme au micro, N-1 décide et N-2 dit si la tolérance a déjà servi, et `build()`
	 * en tire l'état. L'année jugée est celle où se clôt l'exercice, et un exercice qui n'est pas de douze mois ne
	 * change rien aux années lues, qui sont civiles.
	 *
	 * La carte constate, elle ne change le régime de personne : au-dessus du seuil, la liasse 2033 reste produite.
	 *
	 * @return array<string, array> la carte, sous sa clé, ou rien
	 */
	public static function getRealSimplified(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): array {

		if(self::acceptRealSimplified($eFinancialYear) === FALSE) {
			return [];
		}

		$eStructure->expects(['startedAt']);

		$year = (int)substr($eFinancialYear['endDate'], 0, 4);
		$years = [$year - 1, $year - 2];

		$cFinancialYear = new \Collection();
		$coverage = [];

		foreach($years as $yearRead) {

			$cFinancialYearRead = \journal\IncomeBookLib::getFinancialYears($yearRead);
			$coverage[$yearRead] = self::getCoverage($cFinancialYearRead, $yearRead, $eStructure['startedAt']);

			foreach($cFinancialYearRead as $eFinancialYearRead) {
				$cFinancialYear[$eFinancialYearRead['id']] = $eFinancialYearRead;
			}

		}

		$turnover = self::getTurnover($years, $cFinancialYear, $coverage);

		// Une année qu'aucun exercice ne couvre en entier se lit dans la saisie de ses recettes, quand elle existe
		$yearsMissing = array_values(array_filter($years, fn(int $yearRead) => $coverage[$yearRead]['status'] === self::MISSING));
		$cIncome = \financialYear\IncomeLib::getByYears($yearsMissing);

		$entered = [];

		foreach($yearsMissing as $yearRead) {

			if($cIncome->offsetExists($yearRead) === FALSE) {
				continue;
			}

			$turnover[$yearRead] = self::getTurnoverEntered($cIncome[$yearRead]);
			$coverage[$yearRead] = ['status' => self::COVERED, 'startDate' => NULL, 'factor' => 1.0];
			$entered[] = $yearRead;

		}

		$threshold = self::buildRealSimplified($year, $years, $coverage, $turnover);

		$threshold['eFinancialYear'] = $eFinancialYear;
		$threshold['isRealNormal'] = in_array($eFinancialYear['taxSystem'], [\financialYear\FinancialYear::BA_REEL_NORMAL, \financialYear\FinancialYear::REEL_NORMAL_GENERAL], TRUE);
		$threshold['turnover'] = array_intersect_key($turnover, array_flip(array_column($threshold['lines'], 'year')));
		$threshold['entered'] = $entered;
		$threshold['replaced'] = [];
		$threshold['unranged'] = [];
		$threshold['partial'] = array_values(array_filter($threshold['missing'], fn(int $yearMissing) => \journal\IncomeBookLib::getFinancialYears($yearMissing)->notEmpty()));

		if($threshold['isRealNormal']) {

			// Au réel normal, seule N-1 sous le seuil dit quelque chose : le réel simplifié serait ouvert
			$threshold['consequence'] = ($threshold['state'] === self::UNDER) ? self::CONSEQUENCE_REAL_SIMPLIFIED : NULL;

		}

		// Une société créée l'année jugée n'a aucune année à comparer, et une carte sans montant ne dirait rien
		return ($threshold['lines'] === [] and $threshold['missing'] === []) ? [] : [self::REAL_SIMPLIFIED => $threshold];

	}

	/** Un exercice au réel, simplifié ou normal, agricole ou non, à l'impôt sur les sociétés. */
	public static function acceptRealSimplified(\financialYear\FinancialYear $eFinancialYear): bool {

		$eFinancialYear->expects(['taxSystem']);

		return (
			in_array($eFinancialYear['taxSystem'], [\financialYear\FinancialYear::BA_REEL_SIMPLIFIE, \financialYear\FinancialYear::BA_REEL_NORMAL, ...\financialYear\FinancialYear::REAL_GENERAL], TRUE) and
			$eFinancialYear->isCorporateTax()
		);

	}

	/**
	 * Le chiffre d'affaires hors taxes de chaque année lue en entier, en ventes et en services, déjà ramené à une
	 * année entière l'année de création comme au micro (`getCoverage()`).
	 *
	 * Ce sont les comptes 70, à-nouveaux exclus, rangés comme la liasse 2033 les range au 2033-B : la case 218 en
	 * services, les cases 210 et 214 en ventes de biens (`Form2033_2026Lib::ACCOUNTS`), pour que la carte compte ce
	 * que la liasse montre. Les aides (74) et les autres produits n'entrent pas dans le chiffre d'affaires.
	 *
	 * @return array<int, array<string, float>> par année, puis SALES et SERVICES
	 */
	private static function getTurnover(array $years, \Collection $cFinancialYear, array $coverage): array {

		$yearsCovered = array_values(array_filter($years, fn(int $year) => $coverage[$year]['status'] === self::COVERED));

		$turnover = array_fill_keys($years, [self::SALES => 0.0, self::SERVICES => 0.0]);

		if($yearsCovered === []) {
			return $turnover;
		}

		$cOperation = \journal\Operation::model()
			->select([
				'financialYear',
				'accountLabel',
				'year' => new \Sql('YEAR(m1.date)', 'int'),
				'income' => new \Sql('SUM(IF(m1.type = "'.\journal\Operation::CREDIT.'", m1.amount, -m1.amount))', 'float'),
			])
			->whereFinancialYear('IN', $cFinancialYear)
			->whereDate('BETWEEN', new \Sql(\journal\Operation::model()->format(\journal\IncomeBookLib::getStartDate(min($yearsCovered))).' AND '.\journal\Operation::model()->format(\journal\IncomeBookLib::getEndDate(max($yearsCovered)))))
			->whereIsOpening(FALSE)
			->whereAccountLabel('LIKE', \journal\IncomeBookLib::SALES_CLASS.'%')
			->group(['financialYear', 'accountLabel', new \Sql('YEAR(m1.date)')])
			->getCollection();

		foreach($cOperation as $eOperation) {

			if(in_array($eOperation['year'], $yearsCovered, TRUE) === FALSE) {
				continue;
			}

			$isAgriculturalPlan = ($cFinancialYear[$eOperation['financialYear']['id']]['plan'] === \financialYear\FinancialYear::AGRICULTURAL);
			$case = \taxReturn\TaxReturnLib::getCase($eOperation['accountLabel'], -$eOperation['income'], \taxReturn\Form2033_2026Lib::class, $isAgriculturalPlan);

			// Un compte 70 qu'aucune case ne prend reste hors du chiffre d'affaires, comme il reste hors du 2033-B
			$kind = match($case) {
				'210', '214' => self::SALES,
				'218' => self::SERVICES,
				default => NULL,
			};

			if($kind === NULL) {
				continue;
			}

			$turnover[$eOperation['year']][$kind] += $eOperation['income'];

		}

		foreach($yearsCovered as $year) {
			foreach($turnover[$year] as $kind => $amount) {
				$turnover[$year][$kind] = round($amount * $coverage[$year]['factor'], 2);
			}
		}

		return $turnover;

	}

	/**
	 * Le chiffre d'affaires d'une année saisie à la main : les recettes de toutes les catégories, sans les aides que
	 * porte la ligne agricole. La production agricole et les ventes relèvent du 1° de
	 * l'article L. 162-4 du CIBS, avec l'hôtellerie qu'il nomme mise à disposition de logement ; les meublés, classés
	 * ou non, les chambres d'hôtes, les services et les recettes non commerciales relèvent du 2°.
	 *
	 * @param \Collection $cIncome les saisies de l'année, par catégorie
	 * @return array<string, float> SALES et SERVICES
	 */
	private static function getTurnoverEntered(\Collection $cIncome): array {

		$turnover = [self::SALES => 0.0, self::SERVICES => 0.0];

		foreach($cIncome as $category => $eIncome) {

			// La fourniture du logement est l'hôtellerie (BOI-BAREME-000044-20260819, A, remarque 1) : les meublés,
			// classés ou non, et les chambres d'hôtes sont aux autres activités (BOI-BAREME-000044-20260819, B et C).
			$kind = match($category) {
				\financialYear\Income::AGRICULTURAL, \financialYear\Income::COMMERCIAL_SALES => self::SALES,
				\financialYear\Income::COMMERCIAL_SERVICES, \financialYear\Income::COMMERCIAL_FURNISHED, \financialYear\Income::COMMERCIAL_FURNISHED_CLASSIFIED, \financialYear\Income::NON_COMMERCIAL => self::SERVICES,
			};

			$turnover[$kind] += $eIncome['amountExcludingVat'] - ($eIncome['amountSubsidy'] ?? 0.0);

		}

		return $turnover;

	}

	/**
	 * Une ligne par année lue, le chiffre d'affaires total à la limite de l'activité principale de cette année, celle
	 * qui porte la plus grande part. À parts égales, les ventes de biens l'emportent : c'est un choix de produit,
	 * qu'aucun texte ne tranche.
	 */
	private static function buildRealSimplified(int $year, array $years, array $coverage, array $turnover): array {

		$limits = self::REAL_SIMPLIFIED_THRESHOLDS[$year] ?? NULL;

		$lines = [];

		foreach($years as $yearRead) {

			if($coverage[$yearRead]['status'] !== self::COVERED) {
				continue;
			}

			$kind = ($turnover[$yearRead][self::SERVICES] > $turnover[$yearRead][self::SALES]) ? self::SERVICES : self::SALES;

			$lines[] = [
				'year' => $yearRead,
				'kind' => $kind,
				'amount' => round($turnover[$yearRead][self::SALES] + $turnover[$yearRead][self::SERVICES], 2),
				'limit' => ($limits === NULL) ? NULL : $limits[$kind],
			];

		}

		$threshold = self::build(self::REAL_SIMPLIFIED, $year, $years, $limits !== NULL, $coverage, $lines);

		// Le texte nomme le seuil de l'activité principale de N-1, à défaut celui de la dernière année lue
		$kindNamed = ($lines === []) ? NULL : $lines[0]['kind'];
		$threshold['limitsNamed'] = ($limits === NULL or $kindNamed === NULL) ? [] : [$kindNamed => $limits[$kindNamed]];

		return $threshold;

	}

	/**
	 * Les années que lisent l'article 75, la TVA et le micro-BA, et ce que chacune dit, dans une seule lecture que
	 * `getAll()` passe aux trois cartes. Chaque carte prend ensuite ses années dans cette lecture
	 * (`getAncillaryThreshold()`).
	 *
	 * L'article 75 et la TVA lisent les trois années civiles avant celle où s'ouvre l'exercice (B6-6, § 250 du
	 * BOI-TVA-SECT-80-10-20-30 sans l'option de l'exercice). Les trois premières années de l'activité, l'année
	 * précédente seule ; au premier exercice, aucune (le III bis renvoie à l'article 75 pour ces années).
	 * Le micro-BA lit toujours les trois années civiles avant celle où se clôt l'exercice (B6-A40, B6-A42,
	 * BOI-BA-REG-10-10 § 15 et § 20) : une année d'avant le début de l'activité agricole y compte pour zéro. Elle ne
	 * manque pas, et aucune saisie ne la remplit. Sur un exercice décalé, ces années ne sont pas celles de l'article
	 * 75. Les exercices, leurs catégories et les saisies se lisent une fois pour l'union des années ; chaque carte
	 * juge ensuite les siennes, le micro-BA à part (`getMicroBaYears()`), puisqu'une même année peut être couverte
	 * pour l'article 75 et ne pas l'être pour lui.
	 *
	 * Chaque année se lit d'une seule source, ses deux côtés ensemble : l'exercice quand il couvre l'année et
	 * range une catégorie, sinon la saisie, dont la ligne agricole fait foi (B6-8, B6-A6). Une saisie que
	 * l'exercice couvre ensuite n'est plus lue, et la carte le dit.
	 *
	 * Les catégories, qui choisissent la conséquence de l'article 75, ne se lisent que sur ses années à lui : une
	 * année que seul le micro-BA lit ne change pas ce que dit l'article 75.
	 *
	 * @return array{yearArticle75: int, yearsArticle75: int[], yearsMicroBa: int[], yearMicroBa: int, startedAt: ?int, isFirstExercise: bool, isFirstYears: bool, categories: array<string, true>, cFinancialYearByYear: array<int, \Collection>, coverage: array<int, array>, income: array<int, array>, missing: int[], before: int[], unranged: array<int, \Collection>, partial: int[], entered: int[], replaced: array<int, \Collection>, microBa: array}
	 */
	private static function getAncillaryYears(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, bool $hasMicroBa): array {

		$eStructure->expects(['startedAt']);
		$eFinancialYear->expects(['startDate', 'endDate']);

		$year = (int)substr($eFinancialYear['startDate'], 0, 4);
		$yearMicroBa = (int)substr($eFinancialYear['endDate'], 0, 4);
		$startedAt = $eStructure['startedAt'];

		$isFirstExercise = ($startedAt !== NULL and $startedAt >= $year);
		$isFirstYears = ($startedAt !== NULL and $year - $startedAt < self::ARTICLE_75_FIRST_YEARS);

		$yearsMicroBa = $hasMicroBa ? [$yearMicroBa - 3, $yearMicroBa - 2, $yearMicroBa - 1] : [];

		if($isFirstExercise) {
			$yearsArticle75 = [];
		} else if($isFirstYears) {
			$yearsArticle75 = [$year - 1];
		} else {
			$yearsArticle75 = [$year - 3, $year - 2, $year - 1];
		}

		$years = array_values(array_unique([...$yearsArticle75, ...$yearsMicroBa]));
		sort($years);

		// Les catégories rangées se lisent sur l'exercice de la carte et sur ceux des années de l'article 75, pas sur
		// toute l'histoire : ce sont ces années qui disent quelle activité annexe dépasse, donc quelle conséquence.
		// L'exercice proposé à la création n'a encore ni id ni compte rangé : il n'a rien à apporter à ces lectures.
		$cFinancialYear = new \Collection();
		$cFinancialYearCategories = new \Collection();

		if($eFinancialYear->exists()) {
			$cFinancialYear[$eFinancialYear['id']] = $eFinancialYear;
			$cFinancialYearCategories[$eFinancialYear['id']] = $eFinancialYear;
		}

		$cFinancialYearByYear = [];

		foreach($years as $yearRead) {

			$cFinancialYearByYear[$yearRead] = \journal\IncomeBookLib::getFinancialYears($yearRead);

			foreach($cFinancialYearByYear[$yearRead] as $eFinancialYearRead) {

				$cFinancialYear[$eFinancialYearRead['id']] = $eFinancialYearRead;

				if(in_array($yearRead, $yearsArticle75, TRUE)) {
					$cFinancialYearCategories[$eFinancialYearRead['id']] = $eFinancialYearRead;
				}

			}

		}

		$coverage = [];

		foreach($yearsArticle75 as $yearRead) {
			$coverage[$yearRead] = self::getCoverage($cFinancialYearByYear[$yearRead], $yearRead, $startedAt);
		}

		// Le micro-BA ne lit que des encaissements (R45) : un exercice à l'engagement ne couvre pas son année
		$cFinancialYearCashByYear = [];
		$coverageMicroBa = [];

		foreach($yearsMicroBa as $yearRead) {
			$cFinancialYearCashByYear[$yearRead] = $cFinancialYearByYear[$yearRead]->find(fn(\financialYear\FinancialYear $eFinancialYearRead) => $eFinancialYearRead->isAccrualEnabled() === FALSE);
			$coverageMicroBa[$yearRead] = self::getCoverage($cFinancialYearCashByYear[$yearRead], $yearRead, $startedAt);
		}

		$yearsBefore = array_values(array_filter($yearsArticle75, fn(int $yearRead) => $coverage[$yearRead]['status'] === self::BEFORE));

		// Une année d'avant le début de l'activité l'est pour les deux cartes, `startedAt` seul en décidant
		$coverageAll = $coverage + $coverageMicroBa;
		$yearsActive = array_values(array_filter($years, fn(int $yearRead) => $coverageAll[$yearRead]['status'] !== self::BEFORE));

		$categoriesByClass = \journal\IncomeBookLib::getCategoriesByClass($cFinancialYear);
		$cIncome = \financialYear\IncomeLib::getByYears($yearsActive);

		$categories = self::getCategoriesRanged(array_intersect_key($categoriesByClass, array_flip($cFinancialYearCategories->getIds())));

		foreach($cIncome as $yearRead => $cIncomeOfYear) {

			if(in_array($yearRead, $yearsArticle75, TRUE) === FALSE) {
				continue;
			}

			foreach($cIncomeOfYear as $category => $eIncome) {
				if($category !== \financialYear\Income::AGRICULTURAL) {
					$categories[$category] = TRUE;
				}
			}

		}

		$ancillary = [
			'yearArticle75' => $year,
			'yearsArticle75' => $yearsArticle75,
			'yearsMicroBa' => $yearsMicroBa,
			'yearMicroBa' => $yearMicroBa,
			'startedAt' => $startedAt,
			'isFirstExercise' => $isFirstExercise,
			'isFirstYears' => $isFirstYears,
			'categories' => $categories,
			'cFinancialYearByYear' => $cFinancialYearByYear,
			'coverage' => $coverage,
			'income' => [],
			'missing' => [],
			'before' => $yearsBefore,
			'unranged' => [],
			'partial' => [],
			'entered' => [],
			'replaced' => [],
			'microBa' => self::getMicroBaYears($yearsMicroBa, $coverageMicroBa, $cFinancialYearCashByYear, $categoriesByClass, $cIncome),
		];

		$cFinancialYearUnrangedByYear = self::getYearsUnranged($coverage, array_intersect_key($cFinancialYearByYear, $coverage), $categoriesByClass);

		$readsExercise = [];

		foreach($yearsArticle75 as $yearRead) {
			$readsExercise[$yearRead] = (
				array_key_exists($yearRead, $cFinancialYearUnrangedByYear) and
				$cFinancialYearUnrangedByYear[$yearRead]->empty()
			);
		}

		// Le remboursement forfaitaire de TVA est un produit d'exploitation, que l'article 75 compte dans les recettes
		// agricoles (BOI-BA-CHAMP-10-40 § 280), et non une recette d'opération agricole pour la TVA
		// (BOI-TVA-SECT-80-10-20-30 § 290) : la carte de la TVA le retire (`buildVat()`)
		$ancillary['income'] = self::getAncillaryIncome($yearsArticle75, $categoriesByClass, $readsExercise, $cIncome, [(string)\account\AccountSetting::PRODUCT_OPERATING_SUBVENTION_ACCOUNT_CLASS]);

		foreach(array_diff($yearsArticle75, $yearsBefore) as $yearRead) {

			$cIncomeOfYear = $cIncome->offsetExists($yearRead) ? $cIncome[$yearRead] : new \Collection();

			if($readsExercise[$yearRead]) {

				if($cIncomeOfYear->notEmpty()) {
					$ancillary['replaced'][$yearRead] = $cFinancialYearByYear[$yearRead];
				}

			} else if($cIncomeOfYear->offsetExists(\financialYear\Income::AGRICULTURAL)) {
				$ancillary['entered'][] = $yearRead;
			} else {

				$ancillary['missing'][] = $yearRead;

				if(array_key_exists($yearRead, $cFinancialYearUnrangedByYear)) {
					$ancillary['unranged'][$yearRead] = $cFinancialYearUnrangedByYear[$yearRead];
				} else if($cFinancialYearByYear[$yearRead]->notEmpty()) {
					$ancillary['partial'][] = $yearRead;
				}

			}

		}

		return $ancillary;

	}

	/**
	 * Les années du micro-BA, jugées comme celles de l'article 75 sur des exercices en trésorerie seulement, et
	 * leurs recettes retenues pour le seuil. Une année que ces exercices ne couvrent pas, parce qu'elle est tenue à
	 * l'engagement ou qu'elle précède Ouvretaferme, se rabat sur la saisie de l'année quand elle existe (R48, Q14).
	 * La saisie ne connaît que la ligne agricole HT, aides d'exploitation comprises (B6-A41).
	 *
	 * @param array<int, array> $coverage la couverture de chaque année par ses exercices en trésorerie
	 * @param array<int, \Collection> $cFinancialYearByYear les exercices en trésorerie de chaque année
	 * @return array{missing: int[], before: int[], unranged: array<int, \Collection>, partial: int[], entered: int[], replaced: array<int, \Collection>, receipts: array<int, float>}
	 */
	private static function getMicroBaYears(array $years, array $coverage, array $cFinancialYearByYear, array $categoriesByClass, \Collection $cIncome): array {

		$microBa = [
			'missing' => [],
			'before' => [],
			'unranged' => [],
			'partial' => [],
			'entered' => [],
			'replaced' => [],
			'receipts' => [],
		];

		// Sans activité annexe, aucun compte ne se range et toutes les recettes sont agricoles, comme au dossier de
		// gestion (`ManagementFileLib::computeMicroThreshold()`) : aucun exercice n'y fait manquer son année. La carte
		// du micro-BA y arrive comme la mesure de la proposition de régime, `acceptMicroBa()` ne demandant pas l'annexe.
		if(\account\Account::isAncillaryWritable()) {
			$cFinancialYearUnrangedByYear = self::getYearsUnranged($coverage, $cFinancialYearByYear, $categoriesByClass);
		} else {
			$cFinancialYearUnrangedByYear = array_map(fn() => new \Collection(), array_filter($coverage, fn(array $coverageYear) => $coverageYear['status'] === self::COVERED));
		}

		$cFinancialYearReadByYear = [];

		foreach($years as $year) {

			if($coverage[$year]['status'] === self::BEFORE) {
				$microBa['before'][] = $year;
				$microBa['receipts'][$year] = 0.0;
				continue;
			}

			$cIncomeOfYear = $cIncome->offsetExists($year) ? $cIncome[$year] : new \Collection();

			if(
				array_key_exists($year, $cFinancialYearUnrangedByYear) and
				$cFinancialYearUnrangedByYear[$year]->empty()
			) {

				$cFinancialYearReadByYear[$year] = $cFinancialYearByYear[$year];

				if($cIncomeOfYear->notEmpty()) {
					$microBa['replaced'][$year] = $cFinancialYearByYear[$year];
				}

			} else if($cIncomeOfYear->offsetExists(\financialYear\Income::AGRICULTURAL)) {
				$microBa['entered'][] = $year;
				$microBa['receipts'][$year] = $cIncomeOfYear[\financialYear\Income::AGRICULTURAL]['amountExcludingVat'];
			} else {

				$microBa['missing'][] = $year;

				if(array_key_exists($year, $cFinancialYearUnrangedByYear)) {
					$microBa['unranged'][$year] = $cFinancialYearUnrangedByYear[$year];
				} else if($cFinancialYearByYear[$year]->notEmpty()) {
					$microBa['partial'][] = $year;
				}

			}

		}

		foreach(self::getMicroBaReceipts($cFinancialYearReadByYear, $categoriesByClass)['years'] as $year => $reading) {
			$microBa['receipts'][$year] = $reading['receipts'];
		}

		return $microBa;

	}

	/**
	 * La carte de l'article 75, de la TVA ou du micro-BA avant toute mesure, avec ce que la lecture des années a
	 * relevé sur les seules années `$years` de la carte, et l'année `$year` qu'elle juge. La page du seuil du
	 * dossier de gestion part du même tableau pour rendre celui de la carte (R49).
	 */
	public static function getAncillaryThreshold(string $type, \financialYear\FinancialYear $eFinancialYear, array $ancillary, int $year, array $years): array {

		$isRead = fn(int $year) => in_array($year, $years, TRUE);
		$byYear = array_flip($years);

		return [
			'type' => $type,
			'year' => $year,
			'years' => $years,
			'startedAt' => $ancillary['startedAt'],
			'eFinancialYear' => $eFinancialYear,
			'isFirstExercise' => $ancillary['isFirstExercise'],
			'isFirstYears' => $ancillary['isFirstYears'],
			'isCorporateTaxOnly' => FALSE,
			'lines' => [],
			'annex' => [],
			'missing' => array_values(array_filter($ancillary['missing'], $isRead)),
			'before' => array_values(array_filter($ancillary['before'], $isRead)),
			'unranged' => array_intersect_key($ancillary['unranged'], $byYear),
			'partial' => array_values(array_filter($ancillary['partial'], $isRead)),
			'entered' => array_values(array_filter($ancillary['entered'], $isRead)),
			'replaced' => array_intersect_key($ancillary['replaced'], $byYear),
			'associatesMissing' => FALSE,
			'prorata' => [],
			'isKnown' => TRUE,
			'state' => self::UNDER,
			'consequence' => NULL,
			'overKind' => NULL,
		];

	}

	/** Une limite connue suffit à faire dépasser : celle qu'on ne connaît pas ne compte pas. */
	private static function isOver(array $lines): bool {

		return array_any($lines, fn(array $line) => (
			$line['limit'] !== NULL and
			$line['amount'] > $line['limit']
		));

	}

	/**
	 * Les exercices non rangés des années que leurs exercices couvrent en entier, vides quand tous rangent une
	 * catégorie annexe. Une année absente du tableau n'est pas couverte. Elle se lit à l'exercice quand elle y
	 * figure sans exercice non rangé (B6-8, B6-A6) : un exercice non rangé confond les recettes annexes avec les
	 * agricoles, et ses deux côtés sont faux ensemble.
	 *
	 * @param array<int, array> $coverage la couverture de chaque année lue
	 * @param array<int, \Collection> $cFinancialYearByYear les exercices de chaque année lue
	 * @return array<int, \Collection>
	 */
	private static function getYearsUnranged(array $coverage, array $cFinancialYearByYear, array $categoriesByClass): array {

		$cFinancialYearUnrangedByYear = [];

		foreach($cFinancialYearByYear as $year => $cFinancialYearOfYear) {
			if($coverage[$year]['status'] === self::COVERED) {
				$cFinancialYearUnrangedByYear[$year] = self::getUnranged($cFinancialYearOfYear, $categoriesByClass);
			}
		}

		return $cFinancialYearUnrangedByYear;

	}

	/** Les exercices qui ne rangent aucun compte dans une catégorie annexe. */
	public static function getUnranged(\Collection $cFinancialYear, array $categoriesByClass): \Collection {

		return $cFinancialYear->find(fn(\financialYear\FinancialYear $eFinancialYear) => array_key_exists($eFinancialYear['id'], $categoriesByClass) === FALSE);

	}

	/**
	 * Les recettes TTC de chaque année, agricoles et annexes, et la part des annexes soumise à la TVA, lues de la
	 * source de l'année.
	 *
	 * Côté exercice, une seule requête groupée sur les comptes que lit le livre-journal des recettes
	 * (`IncomeBookLib::getSections()`) : les ventes (70, dont le 709 vient en moins, comme au micro-BA) et les
	 * produits agricoles hors ventes (74, 754, 7587, hors 747), à-nouveaux exclus, et les produits divers (758)
	 * qu'un compte rangé dans l'annexe peut lui apporter. Une ligne se range par la catégorie de son compte exact
	 * sur son exercice. Un produit hors ventes rangé en catégorie annexe (`ARTICLE_75_ANCILLARY_CLASSES`) est une
	 * recette de l'annexe, que l'article 75 compte avec ses ventes (BOI-BA-CHAMP-10-40 § 270 et § 280) ; non
	 * rangé, il reste agricole, et seuls les comptes du livre-journal le sont
	 * (`IncomeBookLib::isAgriculturalIncome()`). Le TTC se reconstitue ligne par ligne par son taux, et une ligne
	 * à un taux non nul est soumise à la TVA (B6-9) : la part taxée est une colonne de la même requête. Un avoir
	 * vient en moins.
	 *
	 * Côté saisie, les montants TTC des lignes de l'année : la ligne agricole d'un côté, les lignes annexes de
	 * l'autre, une catégorie annexe sans ligne valant zéro, et la part taxée des lignes annexes (B6-A1).
	 *
	 * Les deux cartes ne comptent pas les mêmes recettes agricoles : `agriculturalExcluded` porte la part de
	 * `agricultural` que font les comptes des racines `$classesExcluded`, tirée des mêmes lignes, pour la carte qui
	 * ne les retient pas. Une année saisie n'a pas de comptes : sa ligne agricole se prend telle que la structure
	 * l'a déclarée, comme au micro-BA et au réel normal, et sa part exclue vaut zéro.
	 *
	 * @param list<string> $classesExcluded
	 * @return array<int, array{agricultural: float, agriculturalExcluded: float, ancillary: float, commercial: float, taxable: float}>
	 */
	private static function getAncillaryIncome(array $years, array $categoriesByClass, array $readsExercise, \Collection $cIncome, array $classesExcluded): array {

		$income = [];

		foreach($years as $year) {
			$income[$year] = ['agricultural' => 0.0, 'agriculturalExcluded' => 0.0, 'ancillary' => 0.0, 'commercial' => 0.0, 'taxable' => 0.0];
		}

		// Les saisies sont celles de toutes les années des cartes, celles du micro-BA comprises
		foreach($cIncome as $year => $cIncomeOfYear) {

			if(
				in_array($year, $years, TRUE) === FALSE or
				$readsExercise[$year]
			) {
				continue;
			}

			foreach($cIncomeOfYear as $eIncome) {

				if($eIncome->isAgricultural()) {
					$income[$year]['agricultural'] += $eIncome['amountIncludingVat'];
				} else {
					$income[$year]['ancillary'] += $eIncome['amountIncludingVat'];
					$income[$year]['taxable'] += $eIncome['amountTaxableIncludingVat'];

					if(in_array($eIncome['incomeCategory'], \financialYear\Income::COMMERCIAL, TRUE)) {
						$income[$year]['commercial'] += $eIncome['amountIncludingVat'];
					}
				}

			}

		}

		$yearsCovered = array_values(array_filter($years, fn(int $year) => $readsExercise[$year]));

		if($yearsCovered === []) {
			return $income;
		}

		$cFinancialYear = new \Collection();

		foreach($yearsCovered as $year) {
			foreach(\journal\IncomeBookLib::getFinancialYears($year) as $eFinancialYear) {
				$cFinancialYear[$eFinancialYear['id']] = $eFinancialYear;
			}
		}

		$cOperation = self::getIncomeOperations($cFinancialYear, $yearsCovered, [...\journal\IncomeBookLib::AGRICULTURAL_CLASSES, ...self::ARTICLE_75_ANCILLARY_CLASSES]);

		foreach($cOperation as $eOperation) {

			$year = $eOperation['year'];

			if(in_array($year, $yearsCovered, TRUE) === FALSE) {
				continue;
			}

			$category = $categoriesByClass[$eOperation['financialYear']['id']][$eOperation['accountNumber']] ?? \financialYear\Income::AGRICULTURAL;

			if($category === \financialYear\Income::AGRICULTURAL) {

				if(\journal\IncomeBookLib::isAgriculturalIncome($eOperation['accountNumber']) === FALSE) {
					continue;
				}

				$income[$year]['agricultural'] += $eOperation['income'];

				if(\account\AccountLabelLib::isFromClasses($eOperation['accountNumber'], $classesExcluded)) {
					$income[$year]['agriculturalExcluded'] += $eOperation['income'];
				}

			} else if(str_starts_with($eOperation['accountNumber'], \journal\IncomeBookLib::SALES_CLASS)) {
				$income[$year]['ancillary'] += $eOperation['income'];
				$income[$year]['taxable'] += $eOperation['taxable'];

				if(in_array($category, \financialYear\Income::COMMERCIAL, TRUE)) {
					$income[$year]['commercial'] += $eOperation['income'];
				}
			} else if(\account\AccountLabelLib::isFromClasses($eOperation['accountNumber'], self::ARTICLE_75_ANCILLARY_CLASSES)) {
				// Un produit hors ventes ne touche pas la part taxée (B6-9), et la part commerciale ne compte que des ventes
				$income[$year]['ancillary'] += $eOperation['income'];
			}

		}

		return $income;

	}

	/**
	 * Les recettes des exercices, par exercice, par compte et par année civile : ventes et comptes hors ventes `$classes`
	 * que lisent l'article 75, la TVA et le réel normal, hors écritures d'ouverture et hors 747, bornées aux années
	 * `$years` quand elles sont données. Le micro-BA a sa propre lecture (`getMicroBaReceipts()`).
	 *
	 * @param list<string> $classes les racines lues en plus des ventes
	 */
	private static function getIncomeOperations(\Collection $cFinancialYear, array $years = [], array $classes = \journal\IncomeBookLib::AGRICULTURAL_CLASSES): \Collection {

		$mOperation = \journal\Operation::model()
			->select([
				'financialYear',
				'accountNumber',
				'year' => new \Sql('YEAR(m1.date)', 'int'),
				'income' => new \Sql('SUM(IF(m1.type = "'.\journal\Operation::CREDIT.'", m1.amount, -m1.amount) * (1 + m1.vatRate / 100))', 'float'),
				'incomeExcludingVat' => new \Sql('SUM(IF(m1.type = "'.\journal\Operation::CREDIT.'", m1.amount, -m1.amount))', 'float'),
				'taxable' => new \Sql('SUM(IF(m1.vatRate > 0, IF(m1.type = "'.\journal\Operation::CREDIT.'", m1.amount, -m1.amount) * (1 + m1.vatRate / 100), 0))', 'float'),
			])
			->whereFinancialYear('IN', $cFinancialYear);

		if($years !== []) {
			$mOperation->whereDate('BETWEEN', new \Sql(\journal\Operation::model()->format(\journal\IncomeBookLib::getStartDate(min($years))).' AND '.\journal\Operation::model()->format(\journal\IncomeBookLib::getEndDate(max($years)))));
		}

		return $mOperation
			->whereIsOpening(FALSE)
			->or(
				fn() => $this->whereAccountLabel('LIKE', \journal\IncomeBookLib::SALES_CLASS.'%'),
				...array_map(fn(string $class) => fn() => $this->whereAccountLabel('LIKE', $class.'%'), array_unique($classes))
			)
			->whereAccountLabel('NOT LIKE', \journal\IncomeBookLib::AGRICULTURAL_EXCLUDED_CLASS.'%')
			->group(['financialYear', 'accountNumber', new \Sql('YEAR(m1.date)')])
			->getCollection();

	}

	/**
	 * Les recettes retenues pour le seuil du micro-BA (R47) de chaque année civile, lues sur les exercices donnés
	 * pour elle : la lecture que partagent la carte et la page du seuil du dossier de gestion, pour qu'une même
	 * année n'ait qu'une moyenne. L'appelant choisit les exercices, qui doivent couvrir l'année.
	 *
	 * Une seule requête groupée par exercice, compte et année, sur la classe 7 en crédit moins débit, bornée aux
	 * années lues : un exercice décalé donne à chacune ses lignes. Les à-nouveaux, leurs extournes et les produits
	 * constatés à la clôture, à l'engagement ou d'avance, ne sont pas des sommes encaissées dans l'année (§ 1) :
	 * la lettre de leur groupe les écarte. Une ligne d'un compte rangé dans une catégorie annexe sort, quel que soit
	 * son numéro (BOI-BA-CHAMP-10-40 § 200 et § 210), et se compte à part ; les autres suivent `MICRO_BA_ACCOUNTS`.
	 *
	 * `vatRefund` porte le remboursement forfaitaire de TVA de chaque exercice au plan agricole, sorti du seuil mais
	 * compté dans le bénéfice déclaré (BOI-BA-BASE-15-10), que la page du seuil rappelle.
	 *
	 * @param array<int, \Collection> $cFinancialYearByYear les exercices lus de chaque année
	 * @param array<int, array<string, string>> $categoriesByClass `IncomeBookLib::getCategoriesByClass()` sur ces exercices
	 * @return array{years: array<int, array{receipts: float, accounts: array<string, array{amount: float, rule: string}>, unlisted: array<string, float>, ancillary: float}>, vatRefund: array<int, float>}
	 */
	public static function getMicroBaReceipts(array $cFinancialYearByYear, array $categoriesByClass): array {

		$reading = [
			'years' => [],
			'vatRefund' => [],
		];

		$cFinancialYear = new \Collection();

		foreach($cFinancialYearByYear as $year => $cFinancialYearOfYear) {

			$reading['years'][$year] = ['receipts' => 0.0, 'accounts' => [], 'unlisted' => [], 'ancillary' => 0.0];

			foreach($cFinancialYearOfYear as $eFinancialYear) {
				$cFinancialYear[$eFinancialYear['id']] = $eFinancialYear;
				$reading['vatRefund'][$eFinancialYear['id']] = 0.0;
			}

		}

		if($cFinancialYear->empty()) {
			return $reading;
		}

		$years = array_keys($cFinancialYearByYear);

		$cOperation = \journal\Operation::model()
			->select([
				'financialYear',
				'accountNumber',
				'accountLabel',
				'year' => new \Sql('YEAR(m1.date)', 'int'),
				'amount' => new \Sql('SUM(IF(m1.type = "'.\journal\Operation::CREDIT.'", m1.amount, -m1.amount))', 'float'),
			])
			->whereFinancialYear('IN', $cFinancialYear)
			->whereDate('BETWEEN', new \Sql(\journal\Operation::model()->format(\journal\IncomeBookLib::getStartDate(min($years))).' AND '.\journal\Operation::model()->format(\journal\IncomeBookLib::getEndDate(max($years)))))
			->whereAccountLabel('LIKE', \account\AccountSetting::PRODUCT_ACCOUNT_CLASS.'%')
			->whereIsOpening(FALSE)
			->or(
				fn() => $this->whereHash(NULL),
				fn() => $this
					->whereHash('NOT LIKE', '%'.\journal\JournalSetting::HASH_LETTER_RETAINED)
					->whereHash('NOT LIKE', '%'.\journal\JournalSetting::HASH_LETTER_ACCRUAL)
					->whereHash('NOT LIKE', '%'.\journal\JournalSetting::HASH_LETTER_DEFERRAL),
			)
			->group(['financialYear', 'accountNumber', 'accountLabel', new \Sql('YEAR(m1.date)')])
			->getCollection();

		foreach($cOperation as $eOperation) {

			$year = $eOperation['year'];

			// Les bornes des années lues en recouvrent une qui ne l'est pas quand elles ne se suivent pas
			if(array_key_exists($year, $reading['years']) === FALSE) {
				continue;
			}

			$eFinancialYear = $cFinancialYear[$eOperation['financialYear']['id']];
			$accountLabel = $eOperation['accountLabel'];
			$amount = $eOperation['amount'];

			$category = $categoriesByClass[$eFinancialYear['id']][$eOperation['accountNumber']] ?? \financialYear\Income::AGRICULTURAL;

			if($category !== \financialYear\Income::AGRICULTURAL) {

				$rule = self::RECEIPT_ANCILLARY;
				$reading['years'][$year]['ancillary'] += $amount;

			} else {

				$isRetained = self::isMicroBaRetained($accountLabel, $eFinancialYear->isAgriculturalPlan());

				if($isRetained === FALSE) {

					$rule = self::RECEIPT_EXCLUDED;

					if(
						$eFinancialYear->isAgriculturalPlan() and
						\account\AccountLabelLib::isFromClass($accountLabel, (string)\account\AccountSetting::PRODUCT_OPERATING_SUBVENTION_ACCOUNT_CLASS)
					) {
						$reading['vatRefund'][$eFinancialYear['id']] += $amount;
					}

				} else {

					$rule = self::RECEIPT_RETAINED;
					$reading['years'][$year]['receipts'] += $amount;

					if($isRetained === NULL) {
						$reading['years'][$year]['unlisted'][$accountLabel] = ($reading['years'][$year]['unlisted'][$accountLabel] ?? 0.0) + $amount;
					}

				}

			}

			$reading['years'][$year]['accounts'][$accountLabel] = [
				'amount' => ($reading['years'][$year]['accounts'][$accountLabel]['amount'] ?? 0.0) + $amount,
				'rule' => $rule,
			];

		}

		foreach($reading['years'] as $year => $receipts) {
			$reading['years'][$year]['receipts'] = round($receipts['receipts'], 2);
			$reading['years'][$year]['ancillary'] = round($receipts['ancillary'], 2);
		}

		$reading['vatRefund'] = array_map(fn(float $amount) => round($amount, 2), $reading['vatRefund']);

		return $reading;

	}

	/**
	 * La règle de `MICRO_BA_ACCOUNTS` pour un compte, à sa plus longue racine, ou NULL quand aucune ne le couvre. Le
	 * plan général range au 741 les subventions d'exploitation, qui entrent (§ 260), là où le plan agricole y met le
	 * remboursement forfaitaire de TVA (ANC 2020-04, art. 131-1) : c'est le seul compte que le plan départage.
	 */
	private static function isMicroBaRetained(string $accountLabel, bool $isAgriculturalPlan): ?bool {

		if(
			$isAgriculturalPlan === FALSE and
			\account\AccountLabelLib::isFromClass($accountLabel, (string)\account\AccountSetting::PRODUCT_OPERATING_SUBVENTION_ACCOUNT_CLASS)
		) {
			return TRUE;
		}

		for($length = mb_strlen($accountLabel); $length > 0; $length--) {

			$prefix = mb_substr($accountLabel, 0, $length);

			if(array_key_exists($prefix, self::MICRO_BA_ACCOUNTS)) {
				return self::MICRO_BA_ACCOUNTS[$prefix];
			}

		}

		return NULL;

	}

	/**
	 * Les cartes du micro-BIC et du micro-BNC de l'exercice, dans cet ordre, chacune seulement si une de ses
	 * catégories est rangée sur l'exercice de la page ou sur un exercice des deux années de référence. Une
	 * annexe mixte fait masse au micro-BNC, et la carte du micro-BIC n'y reste que pour le meublé de tourisme
	 * non classé.
	 *
	 * Rien hors de la porte et de la case de la structure, et rien avant elles : la page de l'exercice est
	 * vue par toutes les structures, et celles qui n'ont pas d'activité annexe ne paient aucune requête.
	 *
	 * L'année jugée est celle où l'exercice se termine : celle des revenus qu'il déclare.
	 *
	 * @return array<string, array> par type de seuil
	 */
	public static function getMicro(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): array {

		if(
			\account\Account::isAncillaryWritable() === FALSE or
			$eFinancialYear->isIndividual() === FALSE or
			$eFinancialYear['taxSystem'] !== \financialYear\FinancialYear::MICRO_BA
		) {
			return [];
		}

		$year = (int)substr($eFinancialYear['endDate'], 0, 4);
		$years = [$year - 1, $year - 2];

		$cFinancialYear = new \Collection();
		$cFinancialYear[$eFinancialYear['id']] = $eFinancialYear;

		$cFinancialYearByYear = [];

		foreach($years as $yearRead) {

			$cFinancialYearByYear[$yearRead] = \journal\IncomeBookLib::getFinancialYears($yearRead);

			foreach($cFinancialYearByYear[$yearRead] as $eFinancialYearRead) {
				$cFinancialYear[$eFinancialYearRead['id']] = $eFinancialYearRead;
			}

		}

		$categoriesByClass = \journal\IncomeBookLib::getCategoriesByClass($cFinancialYear);
		$categories = self::getCategoriesRanged($categoriesByClass);

		$hasCommercial = array_any(\financialYear\Income::COMMERCIAL, fn(string $category) => isset($categories[$category]));
		$hasNonCommercial = isset($categories[\account\Account::NON_COMMERCIAL]);

		if($hasCommercial === FALSE and $hasNonCommercial === FALSE) {
			return [];
		}

		$eStructure->expects(['startedAt']);

		$coverage = [];

		foreach($years as $yearRead) {
			$coverage[$yearRead] = self::getCoverage($cFinancialYearByYear[$yearRead], $yearRead, $eStructure['startedAt']);
		}

		// Un compte d'un exercice clos ne reçoit plus de catégorie (`Account::acceptUpdateIncomeCategory()`) :
		// un exercice sans compte rangé n'a pas été trié, ses recettes annexes ne se distinguent pas des agricoles,
		// et l'année qu'il recoupe, lue à 0 € sur sa part, dirait « sous les limites » sans le savoir (B6-A6).
		// Un seul exercice non rangé suffit : c'est le cas d'un exercice décalé qui adopte l'activité annexe.
		$cFinancialYearUnrangedByYear = [];

		foreach($years as $yearRead) {

			if($coverage[$yearRead]['status'] !== self::COVERED) {
				continue;
			}

			$cFinancialYearUnranged = self::getUnranged($cFinancialYearByYear[$yearRead], $categoriesByClass);

			if($cFinancialYearUnranged->notEmpty()) {
				$coverage[$yearRead] = ['status' => self::MISSING, 'startDate' => NULL, 'factor' => 1.0];
				$cFinancialYearUnrangedByYear[$yearRead] = $cFinancialYearUnranged;
			}

		}

		$income = self::getIncome($years, $cFinancialYear, $categoriesByClass, $coverage);

		$thresholds = [];

		// Une annexe commerciale et non commerciale d'un exploitant individuel, exercée dans une même entreprise, fait
		// masse de ses recettes au seuil du micro-BNC, les recettes agricoles restant hors de la masse (article 96 B du
		// CGI ; BOI-BIC-DECLA-10-10-20 § 110 ; BOI-BA-CHAMP-10-40 § 200 et § 210). Des entreprises séparées se
		// jugent chacune à son seuil (BOI-BNC-DECLA-20-10 § 290), mais leur critère, une clientèle, des locaux et une
		// organisation distincts, ne se lit pas dans les comptes : la masse est supposée, et la carte le dit. La part
		// commerciale garde la seule limite propre plus basse que la masse, celle du meublé de tourisme non classé (96 B,
		// troisième phrase) : le global du 1° et les services du 2°, au moins égaux au seuil du micro-BNC, ne jugent plus
		// rien. La masse demande des recettes non commerciales sur les années comparées : un compte rangé qui n'a rien
		// encaissé ne fait pas d'une annexe commerciale une annexe mixte.
		$isMixed = (
			$hasCommercial and
			$hasNonCommercial and
			array_any($years, fn(int $yearRead) => $income[$yearRead][\account\Account::NON_COMMERCIAL] !== 0.0)
		);

		if($hasCommercial and ($isMixed === FALSE or isset($categories[\account\Account::COMMERCIAL_FURNISHED]))) {
			$thresholds[self::MICRO_BIC] = self::buildMicroBic($year, $years, $categories, $coverage, $income, $isMixed);
		}

		if($hasNonCommercial) {
			$thresholds[self::MICRO_BNC] = self::buildMicroBnc($year, $years, $coverage, $income, $isMixed);
		}

		// Une année qui manque parce que ses exercices ne rangent rien (B6-A15), ou parce qu'un exercice n'en couvre
		// qu'une part (B6-A25), ne se dit pas comme une année qu'aucun exercice ne touche
		foreach($thresholds as $type => $threshold) {
			$thresholds[$type]['unranged'] = array_intersect_key($cFinancialYearUnrangedByYear, array_flip($threshold['missing']));
			ksort($thresholds[$type]['unranged']);
			$thresholds[$type]['partial'] = array_values(array_filter(
				$threshold['missing'],
				fn(int $yearMissing) => (array_key_exists($yearMissing, $cFinancialYearUnrangedByYear) === FALSE and $cFinancialYearByYear[$yearMissing]->notEmpty())
			));
		}

		// Une structure créée l'année jugée n'a aucune année à comparer et ne manque d'aucune : le régime
		// s'applique de droit, et une carte sans montant ne dirait rien (maquetteur, verdict du 6a).
		return array_filter($thresholds, fn(array $threshold) => $threshold['lines'] !== [] or $threshold['missing'] !== []);

	}

	/**
	 * La carte d'une micro-entreprise : les recettes de l'exercice, lues comme le livre-journal, face au seuil de
	 * chaque activité. Sans activité déclarée, Ouvretaferme ne sait pas quel seuil vaut pour elle : la carte ne rend
	 * aucun verdict, et `getSummary()` ne la retient jamais.
	 *
	 * L'année des seuils est celle où se clôt l'exercice, celle des revenus qu'il déclare, comme au micro-BIC.
	 *
	 * @return array<string, array> par type de seuil
	 */
	public static function getMicroEntreprise(\financialYear\FinancialYear $eFinancialYear): array {

		if($eFinancialYear->acceptMicroEntreprise() === FALSE) {
			return [];
		}

		$year = (int)substr($eFinancialYear['endDate'], 0, 4);

		$sections = \journal\IncomeBookLib::getSections(
			$eFinancialYear['startDate'],
			$eFinancialYear['endDate'],
			new \Collection([$eFinancialYear['id'] => $eFinancialYear])
		);

		return [
			self::MICRO_ENTREPRISE => [
				'type' => self::MICRO_ENTREPRISE,
				'year' => $year,
				'state' => NULL,
				'total' => round(array_sum(array_column($sections, 'total')), 2),
				'aid' => round(array_sum(array_column($sections, 'aid')), 2),
				'activities' => self::getMicroEntrepriseActivities($year),
			],
		];

	}

	/**
	 * Les activités de la micro-entreprise avec leurs cases et le seuil de l'année jugée, NULL pour un millésime que
	 * le barème ne donne pas encore.
	 *
	 * @return array<string, array{professional: string, nonProfessional: string, liberatory: string, threshold: ?int}>
	 */
	public static function getMicroEntrepriseActivities(int $year): array {

		$activities = [];

		foreach(self::MICRO_ENTREPRISE_ACTIVITIES as $activity => $properties) {

			$properties['threshold'] = match($properties['threshold']) {
				NULL => self::MICRO_BNC_THRESHOLDS[$year] ?? NULL,
				default => self::MICRO_BIC_THRESHOLDS[$year][$properties['threshold']] ?? NULL,
			};

			$activities[$activity] = $properties;

		}

		return $activities;

	}

	/**
	 * Les catégories annexes que rangent les exercices lus, en ensemble (catégorie => TRUE).
	 *
	 * @param array<int, array<string, string>> $categoriesByClass `IncomeBookLib::getCategoriesByClass()`
	 * @return array<string, true>
	 */
	private static function getCategoriesRanged(array $categoriesByClass): array {

		return array_fill_keys(array_merge([], ...array_values($categoriesByClass)), TRUE);

	}

	/**
	 * Ce que Ouvretaferme sait d'une année civile de référence.
	 *
	 * Elle est lue en entier quand ses exercices la couvrent du 01/01 au 31/12 sans trou. L'année où la structure
	 * a commencé (`structure.startedAt`) et où s'ouvre son tout premier exercice est lue elle aussi, ramenée à
	 * une année entière au nombre de jours (article 50-0 du CGI, 1 ; article 102 ter du CGI, 1 ; BOI-BIC-DECLA-10-10-20 § 30,
	 * jours sur 365). Sans `startedAt`, aucune année n'est une année de création : un premier exercice ouvert
	 * en cours d'année laisse alors l'année incomplète plutôt que de la proratiser sur une date supposée.
	 * Une année d'avant `startedAt` n'a pas de recette à lire, et ne manque pas.
	 *
	 * Seule la contiguïté se juge ici, sur les exercices de l'année (`IncomeBookLib::getFinancialYears()`) que
	 * l'appelant retient : le micro-BA écarte ceux qui sont tenus à l'engagement, et le dossier de gestion aussi
	 * ceux qui ne sont pas clos (R48).
	 *
	 * @param \Collection $cFinancialYear les exercices retenus qui recoupent l'année, par date de début
	 * @return array{status: string, startDate: ?string, factor: float}
	 */
	public static function getCoverage(\Collection $cFinancialYear, int $year, ?int $startedAt): array {

		if($startedAt !== NULL and $year < $startedAt) {
			return ['status' => self::BEFORE, 'startDate' => NULL, 'factor' => 1.0];
		}

		$missing = ['status' => self::MISSING, 'startDate' => NULL, 'factor' => 1.0];

		if($cFinancialYear->empty()) {
			return $missing;
		}

		$startDate = \journal\IncomeBookLib::getStartDate($year);
		$endDate = \journal\IncomeBookLib::getEndDate($year);

		$eFinancialYearFirst = $cFinancialYear->first();
		$isCreation = (
			$startedAt === $year and
			$eFinancialYearFirst['startDate'] > $startDate and
			\financialYear\FinancialYearLib::getAll()->contains(fn(\financialYear\FinancialYear $eFinancialYear) => $eFinancialYear['startDate'] < $eFinancialYearFirst['startDate']) === FALSE
		);

		$cursor = $isCreation ? $eFinancialYearFirst['startDate'] : $startDate;

		foreach($cFinancialYear as $eFinancialYear) {

			if($eFinancialYear['startDate'] > $cursor) {
				return $missing;
			}

			$cursor = max($cursor, self::getNextDay($eFinancialYear['endDate']));

		}

		if($cursor <= $endDate) {
			return $missing;
		}

		if($isCreation === FALSE) {
			return ['status' => self::COVERED, 'startDate' => NULL, 'factor' => 1.0];
		}

		$days = new \DateTimeImmutable($eFinancialYearFirst['startDate'])->diff(new \DateTimeImmutable($endDate))->days + 1;

		return ['status' => self::COVERED, 'startDate' => $eFinancialYearFirst['startDate'], 'factor' => 365 / $days];

	}

	private static function getNextDay(string $date): string {
		return new \DateTimeImmutable($date)->modify('+1 day')->format('Y-m-d');
	}

	/**
	 * Les recettes HT de chaque catégorie annexe, par année de référence lue en entier, déjà ramenées à une
	 * année entière l'année de création.
	 *
	 * Une seule requête groupée, sans charger les lignes : ce sont les comptes que lit le livre-journal des
	 * recettes pour une catégorie annexe (`IncomeBookLib::isAncillaryIncome()`, à-nouveaux exclus), rangés
	 * comme lui par le numéro exact du compte sur son exercice. Le 709 vient en moins de la catégorie où il est
	 * rangé ; non rangé, il n'est lu par aucune, comme toute vente non rangée. Un avoir vient en moins.
	 *
	 * Les aides et subventions (74) et les produits divers de gestion courante (758) n'entrent pas dans le
	 * chiffre d'affaires du micro-BIC (BOI-BIC-DECLA-10-10-20 § 1), mais sont des recettes du micro-BNC
	 * (BOI-BNC-BASE-20-20 § 110 ; BOI-BNC-DECLA-20-10 § 40, § 60 et § 80) : un 74x ou un 758x rangé dans la non commerciale se lit donc, ailleurs non. Le 747 reste dehors : au micro-BNC, une
	 * subvention d'équipement compte en entier l'année où elle est encaissée, et son étalement ne vaut qu'en
	 * déclaration contrôlée (BOI-BNC-BASE-20-20 § 130 et § 140). Une subvention d'investissement passée au 13
	 * n'est pas lue non plus : un compte de bilan ne reçoit pas de catégorie (`Account::isIncomeClass()`), rien
	 * ne la rattache à l'activité annexe. Les cessions d'immobilisations (775) restent dehors dans les deux cas.
	 *
	 * @return array<int, array<string, float>> par année, puis par catégorie
	 */
	private static function getIncome(array $years, \Collection $cFinancialYear, array $categoriesByClass, array $coverage): array {

		$yearsCovered = array_values(array_filter($years, fn(int $year) => $coverage[$year]['status'] === self::COVERED));

		$income = array_fill_keys($years, array_fill_keys(self::CATEGORIES, 0.0));

		if($yearsCovered === []) {
			return $income;
		}

		$cOperation = \journal\Operation::model()
			->select([
				'financialYear',
				'accountNumber',
				'year' => new \Sql('YEAR(m1.date)', 'int'),
				'income' => new \Sql('SUM(IF(m1.type = "'.\journal\Operation::CREDIT.'", m1.amount, -m1.amount))', 'float'),
			])
			->whereFinancialYear('IN', $cFinancialYear)
			->whereDate('BETWEEN', new \Sql(\journal\Operation::model()->format(\journal\IncomeBookLib::getStartDate(min($yearsCovered))).' AND '.\journal\Operation::model()->format(\journal\IncomeBookLib::getEndDate(max($yearsCovered)))))
			->whereIsOpening(FALSE)
			->or(
				fn() => $this->whereAccountLabel('LIKE', \journal\IncomeBookLib::SALES_CLASS.'%'),
				...array_map(fn(string $class) => fn() => $this->whereAccountLabel('LIKE', $class.'%'), \journal\IncomeBookLib::NON_COMMERCIAL_CLASSES)
			)
			->group(['financialYear', 'accountNumber', new \Sql('YEAR(m1.date)')])
			->getCollection();

		foreach($cOperation as $eOperation) {

			$category = $categoriesByClass[$eOperation['financialYear']['id']][$eOperation['accountNumber']] ?? NULL;

			if(
				$category === NULL or
				in_array($eOperation['year'], $yearsCovered, TRUE) === FALSE or
				\journal\IncomeBookLib::isAncillaryIncome($category, $eOperation['accountNumber']) === FALSE
			) {
				continue;
			}

			$income[$eOperation['year']][$category] += $eOperation['income'];

		}

		foreach($yearsCovered as $year) {
			foreach($income[$year] as $category => $amount) {
				$income[$year][$category] = round($amount * $coverage[$year]['factor'], 2);
			}
		}

		return $income;

	}

	/**
	 * Le micro-BIC, année par année : le global de toutes les recettes commerciales au seuil du 1°, et les
	 * services et le meublé de tourisme non classé à leur limite propre quand une de leurs catégories est rangée
	 * (article 50-0 du CGI, 1, cinquième alinéa). La limite des services juge aussi le meublé classé et les chambres
	 * d'hôtes, prestations du 2°, sous la clé COMMERCIAL_SERVICES. Dans une annexe mixte, le meublé non classé seul
	 * (`getMicro()`).
	 */
	private static function buildMicroBic(int $year, array $years, array $categories, array $coverage, array $income, bool $isMixed): array {

		$limits = self::MICRO_BIC_THRESHOLDS[$year] ?? NULL;

		$kinds = $isMixed ? [] : [self::GLOBAL];

		if($isMixed === FALSE and array_any(self::SERVICES_CATEGORIES, fn(string $category) => isset($categories[$category]))) {
			$kinds[] = \account\Account::COMMERCIAL_SERVICES;
		}

		if(isset($categories[\account\Account::COMMERCIAL_FURNISHED])) {
			$kinds[] = \account\Account::COMMERCIAL_FURNISHED;
		}

		$lines = [];

		foreach($years as $yearRead) {

			if($coverage[$yearRead]['status'] !== self::COVERED) {
				continue;
			}

			foreach($kinds as $kind) {

				$amount = match($kind) {
					self::GLOBAL => array_sum(array_intersect_key($income[$yearRead], array_flip(\financialYear\Income::COMMERCIAL))),
					\account\Account::COMMERCIAL_SERVICES => array_sum(array_intersect_key($income[$yearRead], array_flip(self::SERVICES_CATEGORIES))),
					\account\Account::COMMERCIAL_FURNISHED => $income[$yearRead][$kind],
				};

				$lines[] = ['year' => $yearRead, 'kind' => $kind, 'amount' => round($amount, 2), 'limit' => ($limits === NULL) ? NULL : $limits[$kind]];

			}

		}

		$threshold = self::build(self::MICRO_BIC, $year, $years, $limits !== NULL, $coverage, $lines);

		// Le texte de la carte nomme les limites dépassées une des deux années, à défaut celles qui s'appliquent
		$kindsOver = array_values(array_unique(array_column(array_filter($lines, fn(array $line) => (
			$line['limit'] !== NULL and
			$line['amount'] > $line['limit']
		)), 'kind')));

		$threshold['limitsNamed'] = ($limits === NULL) ? [] : array_intersect_key($limits, array_flip(($kindsOver === []) ? $kinds : $kindsOver));
		$threshold['isMixed'] = $isMixed;

		return $threshold;

	}

	/**
	 * Le micro-BNC, année par année : les recettes non commerciales, et dans une annexe mixte la masse de toutes
	 * les recettes de l'annexe (`getMicro()`).
	 */
	private static function buildMicroBnc(int $year, array $years, array $coverage, array $income, bool $isMixed): array {

		$limit = self::MICRO_BNC_THRESHOLDS[$year] ?? NULL;

		$lines = [];

		foreach($years as $yearRead) {

			if($coverage[$yearRead]['status'] !== self::COVERED) {
				continue;
			}

			$amount = $isMixed ? array_sum($income[$yearRead]) : $income[$yearRead][\account\Account::NON_COMMERCIAL];

			$lines[] = ['year' => $yearRead, 'kind' => \account\Account::NON_COMMERCIAL, 'amount' => round($amount, 2), 'limit' => $limit];

		}

		$threshold = self::build(self::MICRO_BNC, $year, $years, $limit !== NULL, $coverage, $lines);
		$threshold['limitsNamed'] = ($limit === NULL) ? [] : [\account\Account::NON_COMMERCIAL => $limit];
		$threshold['isMixed'] = $isMixed;

		return $threshold;

	}

	/**
	 * L'état et la conséquence d'un micro (B6-3, B6-5, B6-A2). Le régime s'applique en N si N-1 n'a pas dépassé,
	 * ou, N-1 au-dessus, si N-2 n'a pas dépassé ; il cesse en N après deux années au-dessus (BOI-BIC-DECLA-10-10-10
	 * § 30, BOI-BNC-DECLA-20-10 § 100). Seule N-1 décide donc de la marque : N-2 seule au-dessus ne change rien
	 * au régime, son rail le montre sans que la carte passe « Au-dessus ».
	 *
	 * Incomplet quand la question ne se tranche pas : millésime absent, N-1 absente, ou N-1 au-dessus et N-2
	 * absente. Une N-2 absente sous une N-1 en dessous ne manque à rien.
	 *
	 * @return array{type: string, year: int, years: int[], lines: array, missing: int[], prorata: array<int, string>, isKnown: bool, state: string, consequence: ?string, overKind: ?string}
	 */
	private static function build(string $type, int $year, array $years, bool $isKnown, array $coverage, array $lines): array {

		[$yearPrevious, $yearBefore] = $years;

		$isOver = fn(int $yearRead) => array_any($lines, fn(array $line) => (
			$line['year'] === $yearRead and
			$line['limit'] !== NULL and
			$line['amount'] > $line['limit']
		));

		$missing = [];
		$consequence = NULL;
		$overKind = NULL;

		if($isKnown === FALSE or $coverage[$yearPrevious]['status'] === self::MISSING) {
			$state = self::INCOMPLETE;
			$missing = array_values(array_filter($years, fn(int $yearRead) => $coverage[$yearRead]['status'] === self::MISSING));
		} else if($coverage[$yearPrevious]['status'] === self::BEFORE or $isOver($yearPrevious) === FALSE) {
			$state = self::UNDER;
		} else if($coverage[$yearBefore]['status'] === self::MISSING) {
			$state = self::INCOMPLETE;
			$missing = [$yearBefore];
		} else {
			$state = self::OVER;
			$consequence = ($coverage[$yearBefore]['status'] === self::COVERED and $isOver($yearBefore)) ? self::CONSEQUENCE_NOW : self::CONSEQUENCE_NEXT;
			$overKind = self::getOverKind($lines, $yearPrevious);
		}

		sort($missing);

		$prorata = [];

		foreach($years as $yearRead) {
			if($coverage[$yearRead]['startDate'] !== NULL) {
				$prorata[$yearRead] = $coverage[$yearRead]['startDate'];
			}
		}

		return [
			'type' => $type,
			'year' => $year,
			'years' => $years,
			'lines' => $lines,
			'missing' => $missing,
			'prorata' => $prorata,
			'isKnown' => $isKnown,
			'state' => $state,
			'consequence' => $consequence,
			'overKind' => $overKind,
		];

	}

	/**
	 * La limite propre que N-1 dépasse, quand c'est la seule : la conséquence la nomme, la phrase se lisant
	 * sans le rail. Le global, ou plusieurs limites à la fois, se disent « la limite ».
	 */
	private static function getOverKind(array $lines, int $yearPrevious): ?string {

		$kinds = [];

		foreach($lines as $line) {
			if(
				$line['year'] === $yearPrevious and
				$line['limit'] !== NULL and
				$line['amount'] > $line['limit']
			) {
				$kinds[] = $line['kind'];
			}
		}

		if(count($kinds) !== 1 or $kinds[0] === self::GLOBAL or $kinds[0] === \account\Account::NON_COMMERCIAL) {
			return NULL;
		}

		return $kinds[0];

	}

}
?>
