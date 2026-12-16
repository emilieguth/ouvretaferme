<?php
namespace taxReturn;

/**
 * Le crédit d'impôt en faveur de l'agriculture biologique (CGI, art. 244 quater L, version LEGIARTI000053561953 ;
 * BOI-BA-RICI-20-40-20260603) et le crédit d'impôt HVE (article 151 de la loi n° 2020-1721 de finances pour 2021,
 * JORFTEXT000042753580, version LEGIARTI000053544021 ; BOI-BA-RICI-20-110-20260408,
 * https://bofip.impots.gouv.fr/bofip/14698-PGP.html/identifiant=BOI-BA-RICI-20-110-20260408), tels qu'une liasse à
 * l'impôt sur le revenu les prépare sur la 2079-BIO et la 2069-RCI.
 *
 * Ce que la comptabilité ne dit pas se saisit : la part des recettes certifiées en agriculture biologique, qui ouvre
 * le crédit à 40 % (art. 49 septies Z de l'annexe III au CGI), les aides à la conversion ou au maintien perçues au
 * titre de l'année civile, que le compte 744 mêle aux autres aides, les aides de minimis, la certification HVE et
 * les aides publiques reçues pour l'obtenir.
 * Les recettes de la ligne 1 se pré-calculent sur la liasse (getReceipts()) et se corrigent par une saisie. Le reste se
 * calcule ligne à ligne, dans l'ordre de l'imprimé : compute() ne lit rien en base, les autres exercices lui sont
 * passés (EntryLib::getCreditHistory()), et Credit.t.php l'éprouve sans décor.
 *
 * Les lignes des participations dans des sociétés de personnes (5, 13, 21, 31 et cadre III) et les plafonds de
 * minimis du secteur de la pêche (9b, 17b, 25b, 35b) restent vides.
 */
class CreditLib {

	const RECEIPTS = 'BIO-receipts';
	const SHARE = 'BIO-share';
	const HECTARES = 'BIO-hectares';
	const AIDS = 'BIO-aids';
	const MINIMIS = 'BIO-minimis';
	const HVE = 'RCI-hve';
	const HVE_AIDS = 'RCI-hveAids';

	/**
	 * Les cases saisies, avec leur sorte : aucune n'est due, une structure sans activité biologique ni certification
	 * HVE n'a rien à y mettre.
	 */
	const CASES = [
		self::RECEIPTS => DeclarationLib::AMOUNT,
		self::SHARE => DeclarationLib::PERCENT,
		self::HECTARES => DeclarationLib::AMOUNT,
		self::AIDS => DeclarationLib::AMOUNT,
		self::MINIMIS => DeclarationLib::AMOUNT,
		self::HVE => DeclarationLib::CHECK,
		self::HVE_AIDS => DeclarationLib::AMOUNT,
	];

	// Les deux montants que reporte la 2069-RCI
	const RCI_HVE = 'RCI-hveAmount';
	const RCI_BIO = 'RCI-bio';

	// Art. 49 septies Z de l'annexe III au CGI
	const SHARE_MINIMUM = 40;

	/**
	 * Les montants de la 2079-BIO par année du crédit (getPeriod()), chacun relu dans le texte en vigueur au 31 décembre
	 * de cette année-là : une année absente n'est pas préparée.
	 *
	 * - `credit` et `ceiling` : CGI, art. 244 quater L, II-1 et II-2. 3 500 € et 4 000 € jusqu'en 2022
	 *   (LEGIARTI000042913845), 4 500 € et 5 000 € depuis le 1er janvier 2023 (LEGIARTI000044983100,
	 *   LEGIARTI000048833472, puis LEGIARTI000053561953 depuis le 21 février 2026).
	 * - `minimis` : plafond des aides de minimis sur trois ans, lignes 7, 15, 23 et 33. 20 000 € au millésime 2024
	 *   (2079-BIO-SD n° 4636, ligne 7), 50 000 € aux millésimes 2025 et 2026 (n° 5082 et n° 5365). Le règlement (UE)
	 *   2024/3118, en vigueur le 16 décembre 2024, porte à 50 000 € l'article 3 § 2 du règlement (UE) n° 1408/2013, et
	 *   l'aide est octroyée quand le droit de la recevoir est conféré (même article, § 4) : le crédit de 2024, né au
	 *   31 décembre, relève déjà des 50 000 €.
	 * - `printed` : ce qu'écrit la ligne 30 de l'imprimé pour un GAEC de quatre associés ou plus (PRINTED_LINE).
	 *
	 * 2026 suit la loi lue et le dernier imprimé paru, comme le reste d'une liasse dont le millésime n'est pas paru.
	 * Le millésime 2023 de l'imprimé n'a pas été relu : 2022 et avant ne sont pas préparés.
	 */
	const AMOUNTS = [
		2023 => ['credit' => 4500, 'ceiling' => 5000, 'minimis' => 20000, 'printed' => 20000],
		2024 => ['credit' => 4500, 'ceiling' => 5000, 'minimis' => 50000, 'printed' => 50000],
		2025 => ['credit' => 4500, 'ceiling' => 5000, 'minimis' => 50000, 'printed' => 50000],
		2026 => ['credit' => 4500, 'ceiling' => 5000, 'minimis' => 50000, 'printed' => 50000],
	];

	/**
	 * Art. 151 de la loi n° 2020-1721, II-1 et II-2 : le plafond de 5 000 € porte ensemble sur les aides publiques
	 * reçues pour obtenir la certification HVE, sur le crédit d'impôt en faveur de l'agriculture biologique et sur le
	 * crédit d'impôt HVE, qui diminue de ce qui l'excède. Ces montants n'ont pas changé depuis la première version de
	 * l'article (LEGIARTI000042778699).
	 */
	const HVE_CREDIT = 2500;
	const HVE_CEILING = 5000;

	/**
	 * CGI, art. 244 quater L, II-3, et BOI-BA-RICI-20-40 § 60 : les montants d'un GAEC se multiplient par le nombre
	 * d'associés, sans que le crédit excède quatre fois celui d'un associé, ce qui borne le multiplicateur à quatre
	 * pour le crédit comme pour le plafond des aides. Les imprimés 2025 et 2026 écrivent 50 000 € à la ligne 30 pour un
	 * GAEC de quatre associés ou plus, là où le millésime 2024 écrivait 20 000 € : la loi n'ayant pas changé, ce montant
	 * ne s'applique pas, et compute() rend ce qu'il donnerait pour que le feuillet le dise.
	 *
	 * Le plafond de minimis se compte par associé d'un GAEC, sans cette borne (BOI-BA-RICI-20-110 § 70). Le crédit
	 * HVE y est soumis aussi (art. 151, VI), et le crédit biologique de l'exercice, aide de minimis lui-même, entre dans
	 * ce qu'il en reste.
	 */
	const GAEC_MULTIPLIER = 4;

	// La ligne de l'imprimé où s'écrit le plafond `printed`, que le feuillet annote
	const PRINTED_LINE = 'BIO-30';

	// Les années du crédit que la ligne 7 rappelle, avant celle de l'exercice (attestation de la 2079-BIO, trois années glissantes)
	const HISTORY_YEARS = 3;

	// Les lignes du crédit net, que le plafond de minimis réduit (A 1er cas, A 2e cas, B 1er cas, B 2e cas)
	const MINIMIS_REDUCED_LINES = ['BIO-9a', 'BIO-17a', 'BIO-25a', 'BIO-35a'];

	public static function isCase(string $code): bool {
		return array_key_exists($code, self::CASES);
	}

	public static function getKind(string $code): string {
		return self::CASES[$code];
	}

	/**
	 * Le code d'une ligne calculée de la 2079-BIO, d'après son numéro sur l'imprimé.
	 */
	public static function line(string $number): string {
		return 'BIO-'.$number;
	}

	/**
	 * L'année au titre de laquelle se demande le crédit biologique : celle du 31 décembre que contient l'exercice, le
	 * seuil de 40 % s'appréciant à cette date quelle que soit la date de clôture (BOI-BA-RICI-20-40 § 20). Un exercice
	 * qui n'en contient aucun, ou deux, prend l'année de sa clôture, et le feuillet le signale.
	 */
	public static function getPeriod(string $startDate, string $endDate): array {

		$decembers = [];

		for($year = (int)mb_substr($startDate, 0, 4); $year <= (int)mb_substr($endDate, 0, 4); $year++) {

			$december = $year.'-12-31';

			if($december >= $startDate and $december <= $endDate) {
				$decembers[] = $year;
			}

		}

		return [
			'startDate' => $startDate,
			'year' => (count($decembers) === 1) ? $decembers[0] : (int)mb_substr($endDate, 0, 4),
			'decembers' => count($decembers),
			'isCalendar' => ($startDate === mb_substr($endDate, 0, 4).'-01-01' and mb_substr($endDate, 5) === '12-31'),
		];

	}

	/**
	 * Les recettes agricoles de la liasse, qui pré-remplissent la ligne 1 : les ventes de produits végétaux, animaux et
	 * transformés et d'animaux, avec les ventes restées en 701 et 709. L'autre production vendue (EE à la 2139, FO à la
	 * 2143) en est écartée, la notice de la 2139 y rangeant les produits des activités accessoires de l'article 75 du
	 * CGI, que le rapport de 40 % ne compte pas (BOI-BA-RICI-20-40 § 30).
	 */
	const RECEIPTS_CASES = [
		Form2139_2026Lib::class => ['EA', 'EB', 'EC', 'ED', TaxReturnLib::UNVENTILATED_SALES],
		Form2143_2026Lib::class => ['FC', 'FF', 'FI', 'FL', TaxReturnLib::UNVENTILATED_SALES],
	];

	public static function getReceipts(array $cases, string $formClass): int {
		return (int)round(array_sum(array_map(fn(string $code) => (float)$cases[$code], self::RECEIPTS_CASES[$formClass])));
	}

	/**
	 * Les recettes agricoles se gardent d'un chargement complet de la liasse pour la saisie d'une case des deux
	 * imprimés, qui redessine la ligne 1 : les relire demanderait de relire les comptes de l'exercice, qui coûte bien
	 * plus que la saisie elle-même. Une clé qui a expiré rend NULL, et la ligne 1 attend alors le chargement suivant.
	 */
	const RECEIPTS_TIMEOUT = 86400;

	public static function keepReceipts(\financialYear\FinancialYear $eFinancialYear, int $receipts): void {
		\Cache::redis()->set(self::getReceiptsKey($eFinancialYear), $receipts, self::RECEIPTS_TIMEOUT);
	}

	public static function getKeptReceipts(\financialYear\FinancialYear $eFinancialYear): ?int {

		$receipts = \Cache::redis()->get(self::getReceiptsKey($eFinancialYear));

		return is_int($receipts) ? $receipts : NULL;

	}

	// La base de l'exercice nomme sa structure : deux structures ont chacune leur exercice numéro 1
	private static function getReceiptsKey(\financialYear\FinancialYear $eFinancialYear): string {
		return 'tax-return-credit-receipts-'.\financialYear\FinancialYear::model()->getDatabase().'-'.$eFinancialYear['id'];
	}

	/**
	 * Les deux imprimés, d'après les saisies de l'exercice.
	 *
	 * @param ?int $associates Le nombre d'associés d'un GAEC, NULL quand l'exercice ne le dit pas, ignoré hors GAEC
	 * @param \Collection $cAssociate Les associés entre qui se répartit le crédit d'une société (cadre IV), aucun pour une entreprise individuelle
	 * @param array $period L'année du crédit et les dates de l'exercice (getPeriod())
	 * @param ?int $receipts Les recettes agricoles de la liasse (getReceipts()), calcul de la ligne 1
	 * @param array $history Les autres exercices de la structure et leurs saisies (EntryLib::getCreditHistory())
	 */
	public static function compute(array $entries, bool $isGaec, ?int $associates, \Collection $cAssociate, array $period, ?int $receipts = NULL, array $history = []): array {

		$cases = [];

		foreach(self::CASES as $code => $kind) {
			$cases[$code] = DeclarationLib::getEnteredCase($kind, $entries[$code] ?? NULL, TRUE);
		}

		$cases[self::RECEIPTS] = DeclarationLib::getPrecomputedCase(self::CASES[self::RECEIPTS], $receipts, $entries[self::RECEIPTS] ?? NULL);

		$amounts = self::AMOUNTS[$period['year']] ?? NULL;

		$share = $cases[self::SHARE]['value'];
		$aids = (int)$cases[self::AIDS]['value'];
		$minimis = $cases[self::MINIMIS]['value'];
		$hveAids = (int)$cases[self::HVE_AIDS]['value'];

		$isPrepared = ($amounts !== NULL);
		$isBio = ($isPrepared and $share !== NULL and $share >= self::SHARE_MINIMUM);
		$isHve = ($isPrepared and (int)$cases[self::HVE]['value'] === 1);
		$isAssociatesMissing = ($isGaec and ($associates === NULL or $associates < 1));

		$credit = [
			'cases' => $cases,
			'hidden' => [],
			'period' => $period,
			'isPrepared' => $isPrepared,
			'isGaec' => $isGaec,
			'hasAids' => ($aids > 0),
			'isBio' => $isBio,
			'isAssociatesMissing' => $isAssociatesMissing,
			'rows' => [],
			'bio' => 0,
			'printed' => NULL,
			'minimisCeiling' => NULL,
			'minimisPrinted' => NULL,
			'isMinimisAbove' => FALSE,
			'isMinimisReduced' => FALSE,
			'hve' => 0,
			'isHve' => $isHve,
			'isHveReduced' => FALSE,
			'isHveMinimisReduced' => FALSE,
			'shares' => [],
			'hveShares' => [],
			'previous' => self::getPrevious($period['year'], $history),
			'alerts' => self::getAlerts($period, $isBio, $isHve, $history),
		];

		// Une année dont les montants ne sont pas connus ne calcule rien, comme un GAEC sans nombre d'associés
		if(
			$isPrepared === FALSE or
			$isAssociatesMissing
		) {
			$credit['isClaimed'] = ($isBio or $isHve);
			return self::withAmounts($credit);
		}

		$count = $isGaec ? $associates : 1;
		$multiplier = min($count, self::GAEC_MULTIPLIER);

		// Lignes 7, 15, 23 et 33 : la saisie s'imprime dans la limite du plafond, qu'elle ne peut que dire atteint
		$minimisCeiling = $amounts['minimis'] * $count;

		$credit['minimisCeiling'] = $minimisCeiling;
		$credit['minimisPrinted'] = ($minimis === NULL) ? NULL : min($minimis, $minimisCeiling);
		$credit['isMinimisAbove'] = ($minimis !== NULL and $minimis > $minimisCeiling);

		$minimisLeft = $minimisCeiling - (int)$credit['minimisPrinted'];

		if($isBio) {

			[$credit['rows'], $lines, $gross, $credit['bio'], $credit['printed']] = self::computeBio($amounts, $isGaec, $count, $multiplier, $aids, (int)$credit['minimisPrinted'], $minimisLeft);

			$credit['isMinimisReduced'] = ($credit['bio'] < $gross);

			foreach($lines as $code => $value) {
				$credit['cases'][$code] = self::computed($value);
			}

			$credit['shares'] = self::share($credit['bio'], $cAssociate);

		}

		// Art. 151 de la loi n° 2020-1721, II-2 et VI : passé le plafond commun ou celui des minimis, c'est le crédit
		// HVE qui diminue
		if($isHve) {

			$hveCommon = min(self::HVE_CREDIT * $multiplier, self::HVE_CEILING * $multiplier - $credit['bio'] - $hveAids);
			$hveMinimis = $minimisLeft - $credit['bio'];

			$credit['hve'] = max(0, min($hveCommon, $hveMinimis));
			$credit['isHveReduced'] = ($credit['hve'] < self::HVE_CREDIT * $multiplier);
			$credit['isHveMinimisReduced'] = ($hveMinimis < $hveCommon);

			// Art. 151, III : le crédit d'une société de personnes s'utilise par ses associés à proportion de leurs droits
			$credit['hveShares'] = self::share($credit['hve'], $cAssociate);

		}

		$credit['isClaimed'] = ($isBio or $isHve);

		return self::withAmounts($credit);

	}

	/**
	 * Ce que l'année du crédit et les autres exercices font signaler sur chaque imprimé.
	 *
	 * - `noDecember`, `twoDecembers` : le crédit biologique naît au 31 décembre de chaque année (BOI-BA-RICI-20-40 § 20),
	 *   un exercice qui n'en contient aucun n'en ouvre aucun, celui qui en contient deux en ouvre deux.
	 * - `sameYear` : un autre exercice de la même année du crédit atteint déjà 40 %, et il n'y a qu'un crédit par année.
	 * - `hveAgain` : le crédit HVE ne se demande qu'une fois (BOI-BA-RICI-20-110 § 30).
	 */
	private static function getAlerts(array $period, bool $isBio, bool $isHve, array $history): array {

		$alerts = ['bio' => [], 'rci' => []];

		if($isBio) {

			if($period['decembers'] === 0) {
				$alerts['bio'][] = 'noDecember';
			} else if($period['decembers'] > 1) {
				$alerts['bio'][] = 'twoDecembers';
			}

			foreach($history as $previous) {

				$share = $previous['entries'][self::SHARE]['value'] ?? NULL;

				if(
					$previous['period']['year'] === $period['year'] and
					$share !== NULL and
					(int)$share >= self::SHARE_MINIMUM
				) {
					$alerts['bio'][] = 'sameYear';
					break;
				}

			}

		}

		if($isHve) {

			foreach($history as $previous) {

				if(
					$previous['endDate'] < $period['startDate'] and
					(int)($previous['entries'][self::HVE]['value'] ?? 0) === 1
				) {
					$alerts['rci'][] = 'hveAgain';
					break;
				}

			}

		}

		return $alerts;

	}

	/**
	 * Les crédits biologique et HVE que la liasse a calculés pour les années du crédit des trois années qui précèdent :
	 * des aides de minimis à compter à la ligne 7. NULL quand aucun exercice n'en porte.
	 */
	private static function getPrevious(int $year, array $history): ?int {

		$total = 0;

		foreach($history as $previous) {

			if(
				$previous['period']['year'] < $year - self::HISTORY_YEARS or
				$previous['period']['year'] >= $year
			) {
				continue;
			}

			$credit = self::compute($previous['entries'], $previous['isGaec'], $previous['associates'], new \Collection(), $previous['period']);

			$total += $credit['bio'] + $credit['hve'];

		}

		return ($total > 0) ? $total : NULL;

	}

	/**
	 * Le crédit d'une société au prorata des droits de chaque associé dans les bénéfices (cadre IV, ligne 37). Quand ces
	 * droits font 100 %, le dernier associé porte l'écart des arrondis, pour que le total redonne le crédit ; sinon
	 * chaque part s'arrondit seule, et le total peut différer du crédit, comme la note 5 de l'imprimé le prévoit.
	 */
	private static function share(int $amount, \Collection $cAssociate): array {

		$isWhole = (round((float)$cAssociate->sum('profitShare'), 2) === 100.0);
		$last = $cAssociate->count();

		$shares = [];
		$left = $amount;
		$position = 0;

		foreach($cAssociate as $eAssociate) {

			$position++;

			$part = ($isWhole and $position === $last) ? $left : (int)round($amount * $eAssociate['profitShare'] / 100);
			$left -= $part;

			$shares[] = [
				'eAssociate' => $eAssociate,
				'amount' => $part,
			];

		}

		return $shares;

	}

	/**
	 * Les rangs du cadre II qui s'applique, chacun par son numéro sur l'imprimé et le code de sa case, les montants des
	 * lignes calculées, le crédit brut (ligne 6, 14, 22 ou 32), le crédit net, et ce que donnerait la ligne 30 imprimée
	 * quand elle diverge.
	 *
	 * Sans aide à la conversion ni au maintien, le crédit vaut le montant de l'année (1er cas) ; avec, il est diminué
	 * pour que aides et crédit ne dépassent pas le plafond (2e cas). Les deux montants se multiplient au GAEC (cadre
	 * II B). Le 1er cas n'a pas de ligne pour les aides : leur saisie y vient en tête, sans numéro, et le fait passer
	 * au 2e.
	 */
	private static function computeBio(array $amounts, bool $isGaec, int $count, int $multiplier, int $aids, int $minimis, int $minimisLeft): array {

		$majored = $amounts['credit'] * $multiplier;
		$printed = NULL;

		if($aids > 0) {

			$credit = min($majored, max(0, $amounts['ceiling'] * $multiplier - $aids));

			if(
				$isGaec and
				$count >= self::GAEC_MULTIPLIER
			) {
				$printedCredit = min($majored, max(0, $amounts['printed'] - $aids));
				$printed = ($printedCredit !== $credit) ? $printedCredit : NULL;
			}

		} else {
			$credit = $majored;
		}

		// Lignes 9a, 17a, 25a et 35a : le crédit net ne fait pas dépasser le plafond de minimis
		$net = min($credit, max(0, $minimisLeft));

		$values = [];

		if($isGaec === FALSE) {

			if($aids === 0) {
				$rows = [['', self::AIDS], ['4', 4], ['5', 5], ['6', 6], ['7', self::MINIMIS], ['8', 8], ['9a', '9a']];
				$values = [4 => $amounts['credit'], 5 => NULL, 6 => $credit, 8 => $credit + $minimis, '9a' => $net];
			} else {
				$rows = [['10', 10], ['11', self::AIDS], ['12', 12], ['13', 13], ['14', 14], ['15', self::MINIMIS], ['16', 16], ['17a', '17a']];
				$values = [10 => $amounts['credit'], 12 => $credit, 13 => NULL, 14 => $credit, 16 => $credit + $minimis, '17a' => $net];
			}

		} else {

			if($aids === 0) {
				$rows = [['', self::AIDS], ['18', 18], ['19', 19], ['20', 20], ['21', 21], ['22', 22], ['23', self::MINIMIS], ['24', 24], ['25a', '25a']];
				$values = [18 => $amounts['credit'], 19 => $count, 20 => $credit, 21 => NULL, 22 => $credit, 24 => $credit + $minimis, '25a' => $net];
			} else {
				$rows = [['26', 26], ['27', 27], ['28', 28], ['29', self::AIDS], ['30', 30], ['31', 31], ['32', 32], ['33', self::MINIMIS], ['34', 34], ['35a', '35a']];
				$values = [26 => $amounts['credit'], 27 => $count, 28 => $majored, 30 => $credit, 31 => NULL, 32 => $credit, 34 => $credit + $minimis, '35a' => $net];
			}

		}

		// Une ligne calculée se range sous son code, une case saisie garde le sien
		$rows = array_map(fn(array $row) => [$row[0], self::isCase((string)$row[1]) ? $row[1] : self::line((string)$row[1])], $rows);

		$lines = [];

		foreach($values as $number => $value) {
			$lines[self::line((string)$number)] = $value;
		}

		return [$rows, $lines, $credit, $net, $printed];

	}

	private static function withAmounts(array $credit): array {

		$credit['cases'][self::RCI_HVE] = self::computed($credit['isHve'] ? $credit['hve'] : NULL);
		$credit['cases'][self::RCI_BIO] = self::computed($credit['isBio'] ? $credit['bio'] : NULL);

		return $credit;

	}

	/**
	 * Une ligne calculée, qui se lit comme une case recopiée de la page 1 : rien ne s'y saisit.
	 */
	private static function computed(?int $value): array {

		return [
			'nature' => ResultLib::COPIED,
			'computed' => $value,
			'value' => $value,
			'isManual' => FALSE,
			'isToFill' => FALSE,
			'changed' => NULL,
			'entry' => NULL,
		];

	}

}
?>
