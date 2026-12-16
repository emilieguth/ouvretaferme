<?php
namespace projection;

class ProjectionSetting extends \Settings {

	/**
	 * Le prévisionnel financier reste fermé hors du dev tant que la fonctionnalité n'est pas finie, sauf
	 * pour les structures de la liste bêta (charte du package, point 3, validée le 2026-10-18).
	 * Seul `isActive()` lit les deux : il garde l'entrée de menu, la page et chacune de ses actions. Le
	 * jour du lancement, cette constante passe à TRUE et la liste se vide.
	 */
	const IS_ACTIVE = (LIME_ENV === ENV_DEV);

	#[\ClosedSource]
	const PROJECTION_STRUCTURE_BETA = [];

	public static function isActive(\structure\Structure $eStructure): bool {
		return (self::IS_ACTIVE or self::isBeta($eStructure));
	}

	public static function isBeta(\structure\Structure $eStructure): bool {
		return in_array($eStructure['id'], self::PROJECTION_STRUCTURE_BETA);
	}

	/** Un prévisionnel couvre toujours douze mois calendaires, quelle que soit la durée de l'exercice. */
	const MONTHS = 12;

	/**
	 * Le compte de résultat au mois tient sans défiler jusqu'au repli de la colonne latérale, à 1100 px,
	 * tant qu'aucun montant ne dépasse six caractères (« -88 888 » et « 888 888 » en ont sept) : à sept
	 * dans chaque colonne, la page en couperait 34 px à 1100 px. Au-delà de six, le tableau défile dès
	 * que la colonne latérale le serre, sous 1200 px, plutôt que sous 992 px.
	 */
	const MONTHS_AMOUNT_WIDTH = 6;

	/** Le nombre de lignes de « Ce qui a le plus pesé », au-dessus du tableau quand des mois sont finis (R33). */
	const ACTUAL_DRIVERS = 4;

	/**
	 * Un profil de mois ne sert de modèle que si ses mois ne se compensent pas : au-delà de trois fois le
	 * net en valeur absolue, des mois de sens contraire s'annulent presque, et les poids, rapportés à ce
	 * net, gonflent chaque mois bien au-delà de la ligne (251 € à l'année, −10 458 € en avril).
	 */
	const COMPENSATION_LIMIT = 3;

	/** Les soldes intermédiaires de gestion qui ferment chaque bloc de lignes, dans l'ordre de `overview\SigLib`. */
	const VALUE_ADDED = 'valueAdded';
	const GROSS_OPERATING_SURPLUS = 'grossOperatingSurplus';
	const OPERATING_RESULT = 'operatingResult';
	const RESULT = 'result';

	const BALANCES = [self::VALUE_ADDED, self::GROSS_OPERATING_SURPLUS, self::OPERATING_RESULT, self::RESULT];

	/** Les postes de la cascade et les questions du paramétrage : les mêmes lignes, rangées comme l'exploitant les pense. */
	const SELL = 'sell';
	const GRANTS = 'grants';
	const PURCHASES = 'purchases';
	const COSTS = 'costs';
	const LABOUR = 'labour';
	const WEAR = 'wear';
	const OTHER = 'other';

	const GROUPS = [self::SELL, self::GRANTS, self::PURCHASES, self::COSTS, self::LABOUR, self::WEAR, self::OTHER];

	/**
	 * Le poste des lignes de trésorerie, que Paramétrage montre après ceux du résultat. Il reste hors de
	 * `GROUPS`, que la cascade parcourt : ses lignes ne font pas le résultat.
	 */
	const TREASURY = 'treasury';

	/**
	 * Le poste des hypothèses de TVA et de la TVA due au titre d'avant la période, montré à un redevable
	 * seulement. Il reste hors de `GROUPS` pour la même raison que la trésorerie.
	 */
	const VAT = 'vat';

	/**
	 * Le poste des investissements prévus (R32), hors de `GROUPS` comme la trésorerie, puisqu'ils ne font pas
	 * le résultat. Il précède la TVA, qu'il nourrit.
	 */
	const INVESTMENT = 'investment';

	const SETTINGS_GROUPS = [...self::GROUPS, self::INVESTMENT, self::VAT, self::TREASURY];

	/**
	 * Les panneaux du poste TVA, chacun avec sa liste de propriétés (`ProjectionLib::getPropertiesUpdate()`) :
	 * un panneau qui construirait les hypothèses d'un autre les effacerait. Les acomptes ne valent que pour une
	 * CA12A.
	 */
	const VAT_PANELS = ['system', 'credit', 'deposit'];

	/**
	 * Le taux d'une ligne de banque quand la référence n'en donne pas : les achats et les services
	 * extérieurs mêlent 5,5 %, 10 % et 20 %, et 10 % est la médiane mesurée sur le parc en 2025 (achats
	 * 10,8 %, services 10,3 %). Les ventes prennent le taux réduit du prévisionnel des ventes
	 * (`\plant\ForecastLib::getPrivateVatRate()`), les autres lignes de banque ne portent pas de TVA.
	 */
	const VAT_RATE_PURCHASES = 10.0;
	const VAT_RATE_OTHER = 0.0;

	/**
	 * Le réel simplifié disparaît pour les exercices ouverts après le 31 décembre 2026 : l'exercice qui
	 * comprend ce jour est le dernier où il se choisit (`ProjectionLib::getSimplifiedEnd()`).
	 */
	const VAT_SIMPLIFIED_LAST_DAY = '2026-12-31';

	/** Une ligne qui ne vaut que pour une partie des structures, et la ligne qui reprend ses comptes ailleurs. */
	const NON_REDEVABLE = 'nonRedevable';
	const ASSOCIATION = 'association';

	/**
	 * Les trente lignes du compte de résultat prévisionnel, dans l'ordre du compte de résultat (charte, point
	 * 10). Chaque compte de classe 6 ou 7 va dans la ligne qui porte son plus long préfixe, si bien qu'un
	 * préfixe plus long rangé ailleurs vaut exception (741 sort des 74). Chaque ligne tient dans un seul
	 * bloc des soldes intermédiaires (`balance`), pour que les soldes prévus se calculent comme les réels,
	 * et dit si elle passe en banque : la trésorerie du lot 3 n'en lit pas d'autre.
	 *
	 * `scope` réserve une ligne aux non redevables de la TVA du plan agricole, seul où 741 est le
	 * remboursement forfaitaire, ou au plan associatif ; ailleurs, ses comptes vont dans `fallback`. `source` vaut FALSE pour la seule ligne qui n'a aucune source : un report en
	 * fonds dédiés est un constat de clôture, à zéro tant qu'il n'est pas saisi.
	 */
	const LINES = [
		ProjectionLine::SALES => ['prefixes' => ['70'], 'product' => TRUE, 'bank' => TRUE, 'balance' => self::VALUE_ADDED, 'group' => self::SELL],
		ProjectionLine::PRODUCTION_STORED => ['prefixes' => ['71', '72', '73'], 'product' => TRUE, 'bank' => FALSE, 'balance' => self::VALUE_ADDED, 'group' => self::SELL],
		ProjectionLine::PURCHASES => ['prefixes' => ['60'], 'product' => FALSE, 'bank' => TRUE, 'balance' => self::VALUE_ADDED, 'group' => self::PURCHASES],
		ProjectionLine::PURCHASES_STOCK_VARIATION => ['prefixes' => ['603'], 'product' => FALSE, 'bank' => FALSE, 'balance' => self::VALUE_ADDED, 'group' => self::PURCHASES],
		ProjectionLine::EXTERNAL_SERVICES => ['prefixes' => ['61', '62'], 'product' => FALSE, 'bank' => TRUE, 'balance' => self::VALUE_ADDED, 'group' => self::COSTS],
		ProjectionLine::GRANTS => ['prefixes' => ['74'], 'product' => TRUE, 'bank' => TRUE, 'balance' => self::GROSS_OPERATING_SURPLUS, 'group' => self::GRANTS],
		ProjectionLine::FLAT_RATE_REFUND => ['prefixes' => ['741'], 'product' => TRUE, 'bank' => TRUE, 'balance' => self::GROSS_OPERATING_SURPLUS, 'group' => self::GRANTS, 'scope' => self::NON_REDEVABLE, 'fallback' => ProjectionLine::GRANTS],
		ProjectionLine::TAXES => ['prefixes' => ['63'], 'product' => FALSE, 'bank' => TRUE, 'balance' => self::GROSS_OPERATING_SURPLUS, 'group' => self::COSTS],
		ProjectionLine::SALARIES => ['prefixes' => ['64'], 'product' => FALSE, 'bank' => TRUE, 'balance' => self::GROSS_OPERATING_SURPLUS, 'group' => self::LABOUR],
		ProjectionLine::OPERATOR_REMUNERATION => ['prefixes' => ['644', '646'], 'product' => FALSE, 'bank' => TRUE, 'balance' => self::GROSS_OPERATING_SURPLUS, 'group' => self::LABOUR],
		ProjectionLine::OTHER_INCOME => ['prefixes' => ['75'], 'product' => TRUE, 'bank' => TRUE, 'balance' => self::OPERATING_RESULT, 'group' => self::OTHER],
		ProjectionLine::GRANT_SHARE_AND_REVERSALS => ['prefixes' => ['747', '78', '79'], 'product' => TRUE, 'bank' => FALSE, 'balance' => self::OPERATING_RESULT, 'group' => self::OTHER],
		ProjectionLine::DEDICATED_FUNDS_USE => ['prefixes' => ['789'], 'product' => TRUE, 'bank' => FALSE, 'balance' => self::OPERATING_RESULT, 'group' => self::OTHER, 'scope' => self::ASSOCIATION, 'fallback' => ProjectionLine::GRANT_SHARE_AND_REVERSALS],
		ProjectionLine::OTHER_EXPENSES => ['prefixes' => ['65'], 'product' => FALSE, 'bank' => TRUE, 'balance' => self::OPERATING_RESULT, 'group' => self::OTHER],
		ProjectionLine::LIVESTOCK_SOLD_VALUE => ['prefixes' => ['657'], 'product' => FALSE, 'bank' => FALSE, 'balance' => self::OPERATING_RESULT, 'group' => self::OTHER],
		ProjectionLine::DEPRECIATION => ['prefixes' => ['68'], 'product' => FALSE, 'bank' => FALSE, 'balance' => self::OPERATING_RESULT, 'group' => self::WEAR],
		ProjectionLine::DEDICATED_FUNDS_REPORT => ['prefixes' => ['689'], 'product' => FALSE, 'bank' => FALSE, 'balance' => self::OPERATING_RESULT, 'group' => self::OTHER, 'scope' => self::ASSOCIATION, 'fallback' => ProjectionLine::DEPRECIATION, 'source' => FALSE],
		ProjectionLine::JOINT_PROFIT_SHARE => ['prefixes' => ['755'], 'product' => TRUE, 'bank' => TRUE, 'balance' => self::RESULT, 'group' => self::OTHER],
		ProjectionLine::FINANCIAL_INCOME => ['prefixes' => ['76'], 'product' => TRUE, 'bank' => TRUE, 'balance' => self::RESULT, 'group' => self::OTHER],
		ProjectionLine::FINANCIAL_REVERSALS => ['prefixes' => ['786', '796'], 'product' => TRUE, 'bank' => FALSE, 'balance' => self::RESULT, 'group' => self::OTHER],
		ProjectionLine::EXCEPTIONAL_INCOME => ['prefixes' => ['77'], 'product' => TRUE, 'bank' => TRUE, 'balance' => self::RESULT, 'group' => self::OTHER],
		// 777, la quote-part de subvention virée au résultat des exercices ouverts avant 2025, ne passe pas en banque
		ProjectionLine::EXCEPTIONAL_REVERSALS => ['prefixes' => ['777', '787', '797'], 'product' => TRUE, 'bank' => FALSE, 'balance' => self::RESULT, 'group' => self::OTHER],
		ProjectionLine::JOINT_LOSS_SHARE => ['prefixes' => ['655'], 'product' => FALSE, 'bank' => TRUE, 'balance' => self::RESULT, 'group' => self::OTHER],
		ProjectionLine::FINANCIAL_EXPENSES => ['prefixes' => ['66'], 'product' => FALSE, 'bank' => TRUE, 'balance' => self::RESULT, 'group' => self::OTHER],
		ProjectionLine::FINANCIAL_PROVISIONS => ['prefixes' => ['686'], 'product' => FALSE, 'bank' => FALSE, 'balance' => self::RESULT, 'group' => self::OTHER],
		ProjectionLine::EXCEPTIONAL_EXPENSES => ['prefixes' => ['67'], 'product' => FALSE, 'bank' => TRUE, 'balance' => self::RESULT, 'group' => self::OTHER],
		ProjectionLine::ASSETS_SOLD_VALUE => ['prefixes' => ['675'], 'product' => FALSE, 'bank' => FALSE, 'balance' => self::RESULT, 'group' => self::OTHER],
		ProjectionLine::EXCEPTIONAL_PROVISIONS => ['prefixes' => ['687'], 'product' => FALSE, 'bank' => FALSE, 'balance' => self::RESULT, 'group' => self::OTHER],
		ProjectionLine::EMPLOYEE_PROFIT_SHARING => ['prefixes' => ['691'], 'product' => FALSE, 'bank' => TRUE, 'balance' => self::RESULT, 'group' => self::OTHER],
		ProjectionLine::INCOME_TAX => ['prefixes' => ['69'], 'product' => FALSE, 'bank' => TRUE, 'balance' => self::RESULT, 'group' => self::OTHER],
	];

	/**
	 * Les lignes de la trésorerie qui ne font pas le résultat, décrites avec les clés de `LINES` pour passer
	 * par le même calcul : aucun compte de charge ou de produit, toutes en banque, aucun solde intermédiaire.
	 * Le solde d'ouverture est un stock et non un flux, et les subventions d'investissement n'ont aucune
	 * source, à zéro tant qu'elles ne sont pas saisies. La TVA d'avant la période est un solde de même
	 * nature, rangé dans le poste TVA : elle ne vit que pour une CA3 dont une période close avant le début
	 * se verse dans la période (`ProjectionLib::prepare()`).
	 */
	const TREASURY_LINES = [
		ProjectionLine::OPENING_BALANCE => ['prefixes' => [], 'product' => TRUE, 'bank' => TRUE, 'balance' => NULL, 'group' => self::TREASURY],
		ProjectionLine::OPERATOR_CONTRIBUTIONS => ['prefixes' => [], 'product' => TRUE, 'bank' => TRUE, 'balance' => NULL, 'group' => self::TREASURY],
		ProjectionLine::INVESTMENT_GRANTS => ['prefixes' => [], 'product' => TRUE, 'bank' => TRUE, 'balance' => NULL, 'group' => self::TREASURY, 'source' => FALSE],
		ProjectionLine::OPERATOR_DRAWINGS => ['prefixes' => [], 'product' => FALSE, 'bank' => TRUE, 'balance' => NULL, 'group' => self::TREASURY],
		ProjectionLine::VAT_PREVIOUS => ['prefixes' => [], 'product' => FALSE, 'bank' => TRUE, 'balance' => NULL, 'group' => self::VAT],
	];

	/** La description d'une ligne, du résultat ou de la trésorerie. */
	public static function getDescription(string $line): array {
		return (self::LINES + self::TREASURY_LINES)[$line];
	}

	/**
	 * Les comptes qu'un plan redéfinit, vers la ligne de leur sens dans ce plan : le plan associatif fait
	 * de 73 des concours publics, de 755 des contributions financières et de 657 des aides financières,
	 * tous d'exploitation et encaissés ou décaissés (ANC 2018-06, art. 320-2 et 422-1).
	 */
	const PLAN_PREFIXES = [
		\financialYear\FinancialYear::ASSOCIATION => [
			'73' => ProjectionLine::GRANTS,
			'755' => ProjectionLine::OTHER_INCOME,
			'657' => ProjectionLine::OTHER_EXPENSES,
		],
	];

	/** Les classes que la partition range : les charges et les produits. */
	const CLASSES = ['6', '7'];

	/**
	 * Le rang de la trésorerie où va le réalisé d'une contrepartie de la banque, par le plus long préfixe de son
	 * compte (R33, `TreasuryLib::getActualSource()`) : `line` pour une charge ou un produit, rangé par la partition
	 * comme au résultat, `loan` pour un emprunt (débloqué au crédit, remboursé au débit), `owner` pour
	 * l'exploitant et les associés (apport au crédit, prélèvement au débit), `internal` pour ce qui reste en
	 * banque ou en caisse, `others` pour ce que le prévisionnel ne prévoit pas, qu'« Autres mouvements » solde.
	 * Chaque classe a un préfixe, si bien qu'aucun compte n'en manque.
	 */
	const ACTUAL_PREFIXES = [
		'1' => 'others',
		'108' => 'owner',
		'13' => 'grant',
		'164' => 'loan',
		'2' => 'investments',
		'28' => 'others',
		'29' => 'others',
		'3' => 'others',
		'4' => 'others',
		'455' => 'owner',
		'4456' => 'vatFlows',
		'4457' => 'vatFlows',
		'44551' => 'vatPayments',
		'44567' => 'vatPayments',
		'44581' => 'vatPayments',
		'44583' => 'vatPayments',
		'5' => 'others',
		'51' => 'internal',
		'53' => 'internal',
		'54' => 'internal',
		'58' => 'internal',
		'6' => 'line',
		'7' => 'line',
		'8' => 'others',
		'9' => 'others',
	];

	/** Le compte des fonds dédiés, dont le solde à l'ouverture préremplit leur utilisation. */
	const DEDICATED_FUNDS_CLASS = '19';

}
?>
