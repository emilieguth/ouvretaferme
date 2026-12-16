<?php
namespace asset;

class AmortizationLib extends \asset\AmortizationCrud {

	const DAYS_IN_MONTH = 30;
	const DAYS_IN_YEAR = 360;
	const MONTHS_IN_YEAR = 12;

	// La simulation des amortissements : l'exercice de départ et les cinq suivants.
	const PROJECTION_FINANCIAL_YEARS = 6;

	// Les états que le filtre du registre sait distinguer. Les libellés sont dans l'UI.
	const REGISTER_STATE_DISPOSED = 'disposed';
	const REGISTER_STATE_EXCESS = 'excess';
	const REGISTER_STATE_DEPRECIATED = 'depreciated';

	// Les deux formes d'une borne d'acquisition, préfixant l'année dans la valeur du filtre.
	const REGISTER_ACQUIRED_IN = 'in-';
	const REGISTER_ACQUIRED_BEFORE = 'before-';

	public static function isAmortizable(Asset $eAsset): bool {

		// Une subvention se reprend au résultat sur un plan, comme une immobilisation s'amortit, et
		// l'article 312-1 du PCG rend cette reprise obligatoire dès qu'elle est logée au compte 13.
		// Sans ce cas, computeTable() ne lui rendait aucune période — son compte n'étant pas de
		// classe 2 — et la clôture n'écrivait jamais sa quote-part.
		if(AssetLib::isGrant($eAsset['accountLabel'])) {
			return ($eAsset->exists() === FALSE or $eAsset['economicMode'] !== Asset::WITHOUT);
		}

		if($eAsset->exists() and $eAsset['economicMode'] === Asset::WITHOUT) {
			return FALSE;
		}

		return self::isAmortizableAccount($eAsset['accountLabel']);

	}

	public static function isAmortizableAccount(string $accountLabel): bool {

		if(str_starts_with($accountLabel, (string)\account\AccountSetting::ASSET_GENERAL_CLASS) === FALSE) {
			return FALSE;
		}

		$nonAmortizableAssetsClasses = [
			\account\AccountSetting::NON_AMORTIZABLE_IMPROVEMENTS_CLASS,
			\account\AccountSetting::ASSET_LEASEHOLD_RIGHTS_CLASS,
			\account\AccountSetting::ASSET_GOODWILL_CLASS,
			\account\AccountSetting::ASSET_LANDS_CLASS,
		];

		foreach($nonAmortizableAssetsClasses as $class) {
			if(str_starts_with($accountLabel, (string)$class)) {
				return FALSE;
			}
		}

		// Une immobilisation financière ne s'use pas : elle ne s'amortit jamais, et seule sa dépréciation (296, 297) dit une perte de valeur.
		if(AssetLib::isFinancialAsset($accountLabel)) {
			return FALSE;
		}

		return TRUE;

	}

	/**
	 * Calcul du ratio de prorata
	 * - si linéaire => date de mise en service
	 * - si dégressif => 1er jour du mois de la date d'acquisition
	 *
	 * @param string $firstDateOfFinancialYear
	 * @param Asset $eAsset
	 * @return void
	 */
	public static function computeProrataTemporis(\financialYear\FinancialYear $eFinancialYear, Asset $eAsset, string $type): float {

		// Le dégressif part du premier jour du mois d'acquisition : sa règle fiscale compte le mois
		// d'acquisition en entier, quel qu'en soit le jour.
		$startDate = ($eAsset[$type.'Mode'] === Asset::LINEAR)
			? $eAsset['startDate']
			: mb_substr($eAsset['acquisitionDate'], 0, 8).'01';

		// Une différence de rangs sur l'année commerciale, comme le reste du plan, et comptée jusqu'au
		// lendemain de la clôture. Compter jusqu'à la clôture elle-même perdait trente jours sur un
		// exercice se terminant un 28 ou 29 février : un bien mis en service au premier jour d'un tel
		// exercice ne recevait que onze douzièmes de son annuité.
		$days = self::getDayOfCommercialYear(date('Y-m-d', strtotime($eFinancialYear['endDate'].' + 1 DAY')))
			- self::getDayOfCommercialYear($startDate);

		// Une annuité couvre douze mois, quelle que soit la durée de l'exercice : un exercice de deux
		// ans en consomme deux, pas une. Diviser par la durée de l'exercice ramenait un exercice long
		// à une annuité unique.
		return max(0, $days) / self::DAYS_IN_YEAR;

	}

	/**
	 * La durée, en jours commerciaux, pendant laquelle le bien est présent sur cet exercice : de son
	 * ouverture, ou de la date de reprise si elle tombe dedans, jusqu'au lendemain de la clôture.
	 * C'est la durée que couvre l'annuité de l'exercice.
	 */
	private static function getDaysInFinancialYear(\financialYear\FinancialYear $eFinancialYear, Asset $eAsset): int {

		$startDate = max(
			$eFinancialYear['startDate'],
			$eAsset['startDate'] ?? $eFinancialYear['startDate'],
			$eAsset['resumeDate'] ?? $eFinancialYear['startDate']
		);

		return self::getDayOfCommercialYear(date('Y-m-d', strtotime($eFinancialYear['endDate'].' + 1 DAY')))
			- self::getDayOfCommercialYear($startDate);

	}

	/**
	 * La fiche naît en cours d'exercice avec un cumul repris : la part conservée d'une cession partielle, dont la
	 * `resumeDate` est la date de la cession. Son cumul repris couvre l'exercice jusqu'à ce jour, et sa première
	 * période ne court qu'à partir de lui (`getDaysInFinancialYear()`), même dans le premier exercice de son plan :
	 * le prorata depuis la mise en service (`computeProrataTemporis()`) y comptait une seconde fois ce que le bien
	 * entier avait amorti avant la cession. Une reprise ordinaire tombe à l'ouverture d'un exercice
	 * (`Asset::resumeDate.notOpen`), jamais en cours.
	 */
	private static function isResumedIn(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear): bool {

		return (
			$eAsset['resumeDate'] !== NULL and
			$eAsset['resumeDate'] > $eFinancialYear['startDate'] and
			$eAsset['resumeDate'] <= $eFinancialYear['endDate']
		);

	}

	/**
	 * Le rang d'une date dans l'année commerciale : douze mois de trente jours. La différence de deux
	 * rangs donne la durée qui sépare les dates, le jour d'arrivée n'étant pas compté — un bien cédé
	 * le 19 s'amortit sur les dix-huit jours écoulés. Le 31 d'un mois est ramené au 30, l'année
	 * commerciale ne le connaissant pas.
	 */
	private static function getDayOfCommercialYear(string $date): int {

		return self::DAYS_IN_YEAR * (int)mb_substr($date, 0, 4)
			+ self::DAYS_IN_MONTH * ((int)mb_substr($date, 5, 2) - 1)
			+ min((int)mb_substr($date, 8, 2) - 1, self::DAYS_IN_MONTH);

	}

	/**
	 * La dotation d'un plan linéaire, économique ou fiscal, de l'ouverture de l'exercice à la date de sortie :
	 * l'annuité que le plan de ce type donne à l'exercice, au prorata des jours que cette annuité couvre. C'est
	 * l'amortissement de la période d'utilisation dans l'exercice, au taux du plan (BOI-BIC-AMT-20-10 § 250),
	 * pour les deux plans.
	 *
	 * Sur la dernière période du plan, l'annuité ne couvre que les jours qui restaient à courir jusqu'à la fin du
	 * plan : le prorata s'y rapporte, et une sortie après cette fin, dans le même exercice, dote l'annuité entière,
	 * jamais plus. Ces jours sont déduits de la ligne du plan, par sa base et son taux, plutôt que d'une date de
	 * fin : la ligne porte ceux du segment, révisions comprises, et vaut pour les deux plans.
	 *
	 * Les deux plans partent de la même date et suivent le même décompte des jours ; ils diffèrent par la base,
	 * la durée, le cumul repris et les dépréciations, que le plan fiscal ignore (`computeLinearTable()`).
	 */
	private static function computeLinearAmortizationUntil(Asset $eAsset, string $endDate, string $type): float {

		$table = self::computeLinearTable($eAsset, $type);

		$found = FALSE;
		foreach($table as $amortizationYearData) {

			if($endDate >= $amortizationYearData['financialYear']['startDate'] and $endDate <= $amortizationYearData['financialYear']['endDate']) {
				$found = TRUE;
				break;
			}

		}

		if($found) {

			$startDate = max(
				$amortizationYearData['financialYear']['startDate'],
				$eAsset['startDate'],
				$eAsset['resumeDate'] ?? $amortizationYearData['financialYear']['startDate']
			);
			$endDate = min($amortizationYearData['financialYear']['endDate'], $endDate);

			// Une différence de rangs sur l'année commerciale, plutôt qu'un comptage de mois pleins
			// entouré de deux mois partiels : ce comptage ne tenait que si la période commençait un
			// premier du mois, et double-comptait les deux extrémités sinon. Un bien acquis le 10 mars
			// et cédé le 19 août s'amortissait ainsi sur 188 jours au lieu de 159.
			$days = self::getDayOfCommercialYear($endDate) - self::getDayOfCommercialYear($startDate);

			// Rapporté à la durée que l'annuité couvre, et non à l'année entière : celle de l'exercice
			// d'acquisition ou de reprise est déjà proratisée, la diviser par 360 la proratisait une
			// seconde fois.
			$daysCovered = self::getDaysInFinancialYear($amortizationYearData['financialYear'], $eAsset);

			if($daysCovered <= 0) {
				return 0;
			}

			// Une annuité couvre 360 jours au taux du segment : la dernière, réduite au solde, en couvre autant que
			// son montant rapporté à l'annuité pleine, et au moins un, celui de l'écart d'arrondi qu'un plan laisse à
			// l'exercice qui suit sa fin.
			if(round($amortizationYearData['endValue'], 2) <= 0.0 and $amortizationYearData['amortizationValue'] > 0) {

				$daysOfPlan = max(1, (int)round(
					$amortizationYearData['amortizationValue'] * self::DAYS_IN_YEAR / ($amortizationYearData['base'] * $amortizationYearData['rate'] / 100)
				));

				$daysCovered = min($daysCovered, $daysOfPlan);

			}

			$days = min($days, $daysCovered);

			return round(
				$amortizationYearData['amortizationValue'] * $days / $daysCovered,
				2
			);

		} else {

			return 0;

		}

	}

	/**
	 * La dotation dégressive de la période de sortie, en cas de vente ou de mise au rebut.
	 *
	 * Le principe est le prorata du temps écoulé jusqu'à la date de cession (BOI-BIC-AMT-20-20-30 § 270). Le même
	 * paragraphe admet pour le dégressif une simplification, retenue ici : la période court jusqu'au début du mois de
	 * la cession, qui n'est donc pas compté. La dotation vaut l'annuité de douze mois multipliée par les mois de la
	 * période, sur 12 (§ 280 à § 300 : 6/12 pour un exercice de six mois, 15/12 pour un exercice de quinze), et non le
	 * montant de l'exercice, qui compte déjà la durée de l'exercice. Dans l'exercice d'acquisition, la période part du
	 * premier jour du mois d'acquisition (§ 190, § 390, et article 23, 1°, de l'annexe II au CGI). Pour un bien acquis et vendu dans le même exercice, le début
	 * pris au § 190 et la fin prise au § 270 sont une lecture combinée des deux paragraphes, déduite : le BOI ne
	 * l'écrit pas en toutes lettres.
	 */
	private static function computeDegressiveAmortizationUntil(Asset $eAsset, string $endDate, string $type): float {

		// La période s'arrête au premier jour du mois de la cession, mais elle appartient à l'exercice de la cession :
		// chercher l'exercice depuis la veille de ce premier jour prenait celui d'avant pour une cession au premier mois
		// d'un exercice, et lui en donnait l'annuité une seconde fois.
		$monthStart = mb_substr($endDate, 0, 8).'01';

		$table = self::computeDegressiveTable($eAsset, $type);

		$found = FALSE;
		foreach($table as $amortizationYearData) {

			if($endDate >= $amortizationYearData['financialYear']['startDate'] and $endDate <= $amortizationYearData['financialYear']['endDate']) {
				$found = TRUE;
				break;
			}

		}

		if($found) {

			// Le premier exercice du plan part du mois d'acquisition, comme son prorata
			// (computeProrataTemporis()), et sa base est la base amortissable entière, comme dans
			// computeDegressiveTable().
			$isFirst = ($amortizationYearData['year'] === 1);

			$startDate = $isFirst
				? max($amortizationYearData['financialYear']['startDate'], mb_substr($eAsset['acquisitionDate'], 0, 8).'01')
				: $amortizationYearData['financialYear']['startDate'];

			$base = $isFirst
				? AssetLib::getAmortizableBase($eAsset, $type)
				: $amortizationYearData['base'];

			// Une cession au mois d'ouverture de l'exercice, ou au mois d'acquisition, ne compte aucun mois.
			$months = ($monthStart > $startDate) ? self::getMonthsBetweenTwoDates($startDate, $monthStart) : 0;

			$amortization = $base * $amortizationYearData['rate'] / 100 * $months / self::MONTHS_IN_YEAR;

			// La part conservée d'une cession partielle dans son exercice d'acquisition a déjà reçu son
			// cumul repris sur ces mois, comme dans computeDegressiveTable().
			if($isFirst and self::isResumedIn($eAsset, $amortizationYearData['financialYear'])) {
				$amortization -= self::getResumedAmortization($eAsset, $type);
			}

			// Jamais plus que la période de l'exercice, réduite au solde quand le plan s'achève.
			return round(min($amortization, $amortizationYearData['amortizationValue']), 2);

		} else {

			return 0;

		}

	}

	/**
	 * La fraction du cumul repris qui appartient à l'exercice affiché, pour une fiche née d'une
	 * cession partielle en cours d'exercice.
	 *
	 * Elle se calcule sur le plan que la fiche aurait suivi sans reprise : les ratios étant
	 * linéaires, l'annuité de la part conservée sur la période allant de l'ouverture à la scission
	 * est exactement sa quote-part de celle du bien entier.
	 *
	 * Réservé aux scissions : sur une fiche importée, le cumul repris est une saisie, et en
	 * reclasser une part en dotation de l'exercice annoncerait une charge que rien n'a comptabilisée.
	 */
	public static function getResumedInFinancialYear(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear): float {

		if(
			($eAsset['splitFrom'] ?? new Asset())->empty()
			or $eAsset['resumeDate'] === NULL
			or $eAsset['resumeDate'] <= $eFinancialYear['startDate']
			or $eAsset['resumeDate'] > $eFinancialYear['endDate']
		) {
			return 0.0;
		}

		// Le plan sans reprise est théorique : une dotation enregistrée sur la fiche, la clôture de l'exercice de la
		// scission par exemple, y remplacerait l'annuité de la part conservée entière par celle d'après la scission.
		$eAssetTheoretical = clone $eAsset;
		$eAssetTheoretical['resumeDate'] = NULL;
		$eAssetTheoretical['economicAmortization'] = 0;
		$eAssetTheoretical['cAmortization'] = new \Collection();

		return min(
			(float)$eAsset['economicAmortization'],
			self::computeAmortizationUntil($eAssetTheoretical, $eAsset['resumeDate'], 'economic')
		);

	}

	public static function computeAmortizationUntil(Asset $eAsset, string $endDate, string $type): float {

		if($eAsset[$type.'Mode'] === Asset::LINEAR) {

			return self::computeLinearAmortizationUntil($eAsset, $endDate, $type);

		} else if($eAsset[$type.'Mode'] === Asset::DEGRESSIVE) {

			return self::computeDegressiveAmortizationUntil($eAsset, $endDate, $type);

		}

		return 0.0;

	}

	/**
	 * Amortissement économique théorique cumulé AVANT une date (exercices entièrement antérieurs
	 * à $boundaryDate) = ce que la reprise (economicAmortization) DEVRAIT valoir à cette borne,
	 * pour une immo amortie selon la méthode et la durée saisies.
	 *
	 * computeTable/computeTheoricTable excluent les périodes antérieures à resumeDate (la reprise) ;
	 * on neutralise donc resumeDate pour obtenir le schéma complet depuis l'origine, puis on somme
	 * l'avant-borne. Sert au contrôle de cohérence de la reprise à l'import des immos.
	 */
	public static function getTheoreticalAmortizationBefore(Asset $eAsset, string $boundaryDate, string $type = 'economic'): float {

		if($eAsset->isAmortizable() === FALSE or $eAsset[$type.'Mode'] === Asset::WITHOUT) {
			return 0.0;
		}

		$eTheoretical = clone $eAsset;
		$eTheoretical['resumeDate'] = NULL;
		$eTheoretical['endedDate'] = NULL;

		$column = match($type) {
			'economic' => 'amortizationValue',
			'fiscal' => 'fiscalAmortizationValue',
		};

		$total = 0.0;

		foreach(self::computeTheoricTable($eTheoretical) as $period) {
			if($period['financialYear']['endDate'] < $boundaryDate) {
				$total = round($total + $period[$column], 2);
			}
		}

		return $total;

	}

	/**
	 * Le plan des amortissements linéaires réputés d'un bien jusqu'à sa sortie : le linéaire sur sa
	 * durée d'usage (`fiscalDuration`, qui ne doit pas être vide), sur sa valeur d'origine, depuis sa
	 * mise en service, à défaut son acquisition. Ni reprise, ni révision, ni dotation enregistrée : le
	 * réputé ne dépend que du bien.
	 *
	 * Il passe par le plan économique et son prorata de sortie : c'est le même code que le registre,
	 * et le réputé compte le temps comme lui, au jour sur l'année commerciale.
	 */
	public static function computeReputedTable(Asset $eAsset, string $endedDate): array {

		$eAssetReputed = clone $eAsset;
		$eAssetReputed['economicMode'] = Asset::LINEAR;
		$eAssetReputed['economicDuration'] = $eAsset['fiscalDuration'];
		$eAssetReputed['residualValue'] = 0.0;
		$eAssetReputed['economicAmortization'] = 0.0;
		$eAssetReputed['resumeDate'] = NULL;
		$eAssetReputed['isExcess'] = FALSE;
		$eAssetReputed['startDate'] = $eAsset['startDate'] ?? $eAsset['acquisitionDate'];
		$eAssetReputed['endedDate'] = $endedDate;
		$eAssetReputed['cRevision'] = new \Collection();
		$eAssetReputed['cAmortization'] = new \Collection();

		return self::computeTable($eAssetReputed);

	}

	/**
	 * Ce que le registre compte pour un bien sur des exercices désignés par leur date d'ouverture,
	 * économique et dérogatoire : les périodes de son plan qui s'y ouvrent, plus la part de sa reprise
	 * qui leur revient. L'excédent comptable que ces périodes réintègrent (getReintegrated()), moins ce
	 * qu'elles en déduisent (getReintegratedDeducted()), se rend à part du dérogatoire, comme la cession
	 * le retranche et l'affiche.
	 *
	 * La reprise est un cumul saisi en bloc pour les exercices d'avant `resumeDate`, excédent réintégré et pas encore
	 * déduit compris. Sa part se lit dans le plan que la fiche aurait suivi sans reprise : entière quand tous ces
	 * exercices sont désignés, nulle quand aucun ne l'est (getResumedShare()).
	 */
	public static function getAmortizedOn(Asset $eAsset, array $starts): array {

		$amortized = ['economic' => 0.0, 'excess' => 0.0, 'reintegrated' => 0.0];

		foreach(self::computeTable($eAsset) as $period) {

			if(in_array($period['financialYear']['startDate'], $starts, TRUE)) {
				$amortized['economic'] = round($amortized['economic'] + $period['amortizationValue'], 2);
				$amortized['excess'] = round($amortized['excess'] + ($period['excessDotation'] ?? 0) - ($period['excessRecovery'] ?? 0), 2);
				$amortized['reintegrated'] = round($amortized['reintegrated'] + self::getReintegrated($eAsset, $period) - $period['reintegratedDeducted'], 2);
			}

		}

		if($eAsset['resumeDate'] === NULL) {
			return $amortized;
		}

		$share = self::getResumedShare($eAsset, $starts);

		$amortized['economic'] = round($amortized['economic'] + (float)$eAsset['economicAmortization'] * $share['amortized'], 2);
		$amortized['excess'] = round($amortized['excess'] + ((float)$eAsset['excessAmortization'] - (float)$eAsset['excessRecovery']) * $share['excess'], 2);
		$amortized['reintegrated'] = round($amortized['reintegrated'] + (float)$eAsset['reintegratedAmortization'] * $share['reintegrated'], 2);

		return $amortized;

	}

	/**
	 * La part de la reprise qui revient aux exercices désignés par leur date d'ouverture, lue sur le
	 * plan que la fiche aurait suivi sans reprise : celle de l'amortissement économique (`amortized`), celle
	 * du dérogatoire (`excess`) et celle de l'excédent réintégré (`reintegrated`). Sans plan théorique
	 * avant la reprise, rien ne permet de la répartir et la part est nulle.
	 *
	 * La reprise couvre les exercices d'avant `resumeDate`, et celui de la part conservée d'une cession
	 * partielle jusqu'à ce jour (isResumedIn()) : cet exercice prend sa part au prorata des jours qui
	 * précèdent la reprise.
	 *
	 * Un linéaire sans révision avant la reprise se répartit au temps, en jours commerciaux comme son
	 * plan, jusqu'à la fin de sa durée : ses annuités sont arrondies au centime chacune, et leur
	 * rapport décale la part d'un centime. Sur un bien de 33 mois repris après 31, la part de la
	 * dernière année valait 4 363,63 au lieu de 11 272,73 × 12 / 31 = 4 363,64, et laissait −0,01 de
	 * valeur nette fiscale à la cession. Un dégressif, ou un plan que révise une révision, n'est pas
	 * proportionnel au temps : sa part se lit au rapport de ses annuités.
	 *
	 * Le dérogatoire et l'excédent réintégré ne suivent pas le temps : ils naissent des seuls exercices où
	 * l'amortissement fiscal et le comptable divergent, et jamais au micro-BA, où seul le 145 doté avant se reprend
	 * (`Asset::isExcessRecoveryIn()`). Chacun se répartit donc au rapport de ce que chaque exercice du plan en
	 * constate : le dérogatoire doté moins le repris, l'excédent réintégré moins le déduit, comme la
	 * cession le cumule (getReintegratedAtDisposal()). Quand le plan n'en constate aucun avant la reprise,
	 * alors que la fiche en porte, le plan théorique ne dit pas d'où il vient, et il suit la part de
	 * l'amortissement économique, entière quand tous les exercices sont désignés. Ce sont les
	 * amortissements « déduits pour l'assiette de l'impôt » d'un exercice qui se retranchent du prix de
	 * revient (article 39 duodecies du CGI, 2, b), et ceux d'un exercice au micro-BA sont les linéaires
	 * réputés (BOI-BA-BASE-15-20 § 50) : la part réintégrée d'un exercice au réel ne revient pas à un
	 * exercice au micro, que le réputé remplace. Réparti au temps, un bien de 600 réintégrant 80 en 2026
	 * au réel, au micro en 2027 et 2028, en prêtait 40 à 2027.
	 *
	 * @return array{amortized: float, excess: float, reintegrated: float}
	 */
	private static function getResumedShare(Asset $eAsset, array $starts): array {

		// Le plan sans reprise est théorique : la dotation enregistrée de l'exercice de la reprise remplacerait son
		// annuité entière par celle d'après la reprise (getResumedInFinancialYear()), et le dérogatoire repris, compté
		// comme déjà constaté, bornerait les dotations des exercices qu'il couvre (computeTheoricTable()).
		$eAssetTheoretical = clone $eAsset;
		$eAssetTheoretical['resumeDate'] = NULL;
		$eAssetTheoretical['economicAmortization'] = 0.0;
		$eAssetTheoretical['excessAmortization'] = 0.0;
		$eAssetTheoretical['excessRecovery'] = 0.0;
		$eAssetTheoretical['reintegratedAmortization'] = 0.0;
		$eAssetTheoretical['cAmortization'] = new \Collection();

		$isTimeShare = (
			$eAsset['economicMode'] === Asset::LINEAR and
			$eAsset['cRevision']->find(fn($e) => $e['date'] < $eAsset['resumeDate'], limit: 1, default: new Revision())->empty()
		);

		// La fin du plan théorique, en rang de l'année commerciale comme ses annuités, sur sa durée d'origine
		// (computeLinearTable()) : un mois ajouté au calendrier déborde depuis un 31, et une révision de durée
		// postérieure à la reprise ne change pas les exercices d'avant.
		$eRevisionFirst = $eAsset['cRevision']->find(fn($e) => $e['durationOld'] !== NULL, limit: 1, default: new Revision());
		$planEnd = self::getDayOfCommercialYear($eAsset['startDate']) + (int)($eRevisionFirst['durationOld'] ?? $eAsset['economicDuration']) * self::DAYS_IN_MONTH;

		$weights = ['amortized' => 0.0, 'excess' => 0.0, 'reintegrated' => 0.0];
		$weightsOn = ['amortized' => 0.0, 'excess' => 0.0, 'reintegrated' => 0.0];

		foreach(self::computeTable($eAssetTheoretical) as $period) {

			$eFinancialYear = $period['financialYear'];

			if($eFinancialYear['startDate'] >= $eAsset['resumeDate']) {
				continue;
			}

			// La part de l'exercice de la reprise qui la précède, sur le plan théorique
			$resumedIn = self::isResumedIn($eAsset, $eFinancialYear)
				? self::computeAmortizationUntil($eAssetTheoretical, $eAsset['resumeDate'], 'economic')
				: NULL;

			if($isTimeShare) {

				$end = ($resumedIn !== NULL) ? $eAsset['resumeDate'] : date('Y-m-d', strtotime($eFinancialYear['endDate'].' + 1 DAY'));

				$weight = [
					'amortized' => max(0, min(self::getDayOfCommercialYear($end), $planEnd)
						- self::getDayOfCommercialYear(max($eFinancialYear['startDate'], $eAsset['startDate']))),
				];

			} else {

				$weight = [
					'amortized' => $resumedIn ?? $period['amortizationValue'],
				];

			}

			// L'exercice de la reprise ne constate que jusqu'à elle, comme la période de sortie du bien entier
			// (computeTable()) : l'écart des deux plans jusqu'à la reprise se dote au 145, ou s'y reprend dans la limite
			// de ce que les exercices d'avant y ont doté, le reste se réintégrant. Ce qu'il déduirait de l'excédent
			// réintégré après la reprise revient à la part conservée (getReintegratedAtDisposal()).
			if($resumedIn !== NULL) {

				$gap = $eAsset->isExcessRecoveryIn($eFinancialYear)
					? round(self::computeAmortizationUntil($eAssetTheoretical, $eAsset['resumeDate'], 'fiscal') - $resumedIn, 2)
					: 0.0;

				// Au micro, l'écart ne se dote ni ne se réintègre : seul le 145 déjà doté s'y reprend (`Asset::isExcessIn()`)
				if($gap > 0 and $eAsset->isExcessIn($eFinancialYear) === FALSE) {
					$gap = 0.0;
				}

				$recovery = ($gap < 0) ? min(-$gap, max(0.0, $weights['excess'])) : 0.0;

				$weight['excess'] = ($gap > 0) ? $gap : -$recovery;
				$weight['reintegrated'] = ($gap < 0 and $eAsset->isExcessIn($eFinancialYear)) ? -$gap - $recovery : 0.0;

			} else {
				$weight['excess'] = $period['excessDotation'] - $period['excessRecovery'];
				$weight['reintegrated'] = $period['reintegrated'] - $period['reintegratedDeducted'];
			}

			foreach($weight as $key => $value) {

				$weights[$key] += $value;

				if(in_array($eFinancialYear['startDate'], $starts, TRUE)) {
					$weightsOn[$key] += $value;
				}

			}

		}

		$share = ['amortized' => ($weights['amortized'] > 0) ? $weightsOn['amortized'] / $weights['amortized'] : 0.0];

		foreach(['excess', 'reintegrated'] as $key) {
			$share[$key] = ($weights[$key] > 0) ? $weightsOn[$key] / $weights[$key] : $share['amortized'];
		}

		return $share;

	}

	/**
	 * La période de sortie du tableau de la fiche (`computeTable()`), dans l'exercice de la sortie. Une sortie qui dote
	 * le 145 a une avance du fiscal sur l'économique dans cet exercice, donc une période à son tableau.
	 */
	private static function getDisposalPeriod(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear): array {

		foreach(self::computeTable($eAsset) as $period) {
			if($period['financialYear']['startDate'] === $eFinancialYear['startDate']) {
				return $period;
			}
		}

		throw new \Exception('La fiche '.$eAsset['id'].' n\'a pas de période de sortie dans l\'exercice '.$eFinancialYear['id']);

	}

	public static function computeTable(Asset $eAsset): array {

		if($eAsset->isAmortizable() === FALSE) {
			return [];
		}

		$table = self::computeTheoricTable($eAsset);

		if($eAsset['endedDate'] === NULL) {
			return $table;
		}

		$effectiveTable = [];

		// Comme au plan (`computeTheoricTable()`) : le dérogatoire constaté avant la période de sortie
		$excessConstated = (float)$eAsset['excessAmortization'] - (float)$eAsset['excessRecovery'];

		foreach($table as $year => $period) {

			// Les exercices entiers d'avant la sortie gardent la période du plan, cumul repris compris.
			if($eAsset['endedDate'] > $period['financialYear']['endDate']) {
				$effectiveTable[$year] = $period;
				$excessConstated = round($excessConstated + $period['excessDotation'] - $period['excessRecovery'], 2);
				continue;
			}

			// Déjà fini !
			if($eAsset['endedDate'] < $period['financialYear']['startDate']) {
				continue;
			}

			// calcul du prorata
			$amortization = self::computeAmortizationUntil($eAsset, $eAsset['endedDate'], 'economic');
			$amortizationFiscal = self::computeAmortizationUntil($eAsset, $eAsset['endedDate'], 'fiscal');

			// Une sortie déjà écrite fait foi, comme la dotation d'une clôture au plan (`computeTheoricTable()`) : le
			// calcul de la période peut avoir changé depuis, et le registre doit dire ce que le journal porte. Le fiscal
			// garde son écart au comptable, celui que la sortie a écrit au 145 quand elle en a doté, celui du calcul
			// sinon, puisque rien d'autre n'en est enregistré.
			$eAmortizationRecorded = self::getRecordedOn($eAsset, Amortization::ECONOMIC, $eAsset['endedDate']);
			$eAmortizationExcessRecorded = self::getRecordedOn($eAsset, Amortization::EXCESS, $eAsset['endedDate']);

			$gap = round($amortizationFiscal - $amortization, 2);

			if($eAmortizationRecorded->notEmpty()) {
				$amortization = (float)$eAmortizationRecorded['amount'];
			}

			// Le transfert et la reprise de la période de sortie suivent son annuité, au prorata comme elle
			['transfer' => $transfer, 'release' => $release] = self::getDisposalDepreciationMovements($eAsset, $table, $period, $amortization);

			if($eAmortizationRecorded->notEmpty()) {

				$gap = $eAmortizationExcessRecorded->notEmpty()
					? (float)$eAmortizationExcessRecorded['amount']
					: round($gap - $transfer, 2);

				$amortizationFiscal = round($amortization + $transfer + $gap, 2);

			}

			$economic = round($amortization + $transfer, 2);
			$transferCumulated = round(array_sum(array_map(fn($periodBefore) => ($periodBefore['financialYear']['endDate'] < $period['financialYear']['startDate']) ? $periodBefore['depreciationTransfer'] : 0.0, $table)) + $transfer, 2);

			// La période de sortie remplace la dotation de l'exercice par celle de la période, et garde ce que le plan
			// portait à l'ouverture de l'exercice : le cumul repris à l'entrée dans l'outil, que le plan pose au
			// premier exercice qui suit la reprise, et les dotations d'avant. La valeur de fin se lit de même sur
			// la base du segment, que la dépréciation ou la reprise d'un dégressif a déjà abaissée.
			$amortizationCumulated = round($period['amortizationValueCumulated'] - $period['amortizationValue'] + $amortization, 2);
			$amortizationFiscalCumulated = round(($period['fiscalAmortizationValueCumulated'] ?? 0) - ($period['fiscalAmortizationValue'] ?? 0) + $amortizationFiscal, 2);
			$endValue = round($period['endValue'] + $period['amortizationValue'] - $amortization, 2);

			$excessDotation = 0;
			$excessRecovery = 0;

			// Au micro, la période de sortie ne dote pas, et reprend le 145 comme une clôture (`Asset::isExcessRecoveryIn()`)
			if($eAsset->isExcessRecoveryIn($period['financialYear'])) {

				if($amortizationFiscal > $economic) {

					$excessDotation = $eAsset->isExcessIn($period['financialYear']) ? $amortizationFiscal - $economic : 0.0;
					$excessRecovery = 0;

					// Pas de dotation sans avance du cumul fiscal sur le cumul économique (`computeTheoricTable()`)
					$excessAvailable = round($amortizationFiscalCumulated - $amortizationCumulated - $transferCumulated - $excessConstated, 2);

					if($excessAvailable < round($excessDotation, 2)) {
						$excessDotation = max(0.0, $excessAvailable);
					}

				} else if($economic > $amortizationFiscal) {

					$excessDotation = 0;
					$excessRecovery = min($economic - $amortizationFiscal, self::getExcessAvailableOnDisposal($eAsset, $table));
				}

			}

			$effectiveTable[$year] = [
				'year' => $year,
				'financialYear' => $period['financialYear'],
				'base' => $period['base'],
				'rate' => $period['rate'],
				// Les deux taux d'un plan dégressif (`computeDegressiveTable()`), que la fiche affiche à côté du taux retenu
				...array_intersect_key($period, array_flip(['linearRate', 'degressiveRate'])),
				'amortizationValue' => max(0, $amortization),
				'amortizationValueCumulated' => $amortizationCumulated,
				'endValue' => $endValue,
				'fiscalAmortizationValue' => $amortizationFiscal,
				'fiscalAmortizationValueCumulated' => $amortizationFiscalCumulated,
				'excessDotation' => $excessDotation,
				'excessRecovery' => $excessRecovery,
				'depreciationTransfer' => $transfer,
				'depreciationRelease' => $release,
			];

			$effectiveTable[$year]['reintegrated'] = self::getReintegrated($eAsset, $effectiveTable[$year]);
			$effectiveTable[$year]['reintegratedDeducted'] = self::getReintegratedDeducted($eAsset, $effectiveTable[$year]);

		}

		return $effectiveTable;
	}

	/**
	 * Ce que la sortie peut reprendre du dérogatoire de la fiche : le solde créditeur de son 145 à la veille de la
	 * sortie, cumul repris à l'entrée dans l'outil compris, plus le dérogatoire que le plan donne aux exercices d'avant,
	 * encore ouverts et sans dotation, que la sortie dotera avant elle (`AssetLib::amortizeBeforeDisposal()`).
	 * Jamais négatif.
	 *
	 * Une reprise compense une provision initialement constituée (BOI-BIC-AMT-10-50-10 § 30) : au-delà, il n'y a rien
	 * à reprendre. L'excédent de l'amortissement comptable sur le fiscal d'un plan fiscal plus lent se réintègre hors
	 * comptabilité (BOI-BIC-AMT-10-40-10 § 40), il ne passe pas au 145. Un solde nul ou débiteur ne donne donc aucune
	 * reprise, et jamais une écriture en sens inverse.
	 *
	 * @param array $table Le plan de la fiche (`computeTheoricTable()`)
	 */
	private static function getExcessAvailableOnDisposal(Asset $eAsset, array $table): float {

		$available = self::sumExcessBalance($eAsset, [self::getExcessOperations($eAsset)], $eAsset['endedDate']);

		foreach($table as $period) {

			if(
				$period['financialYear']['endDate'] >= $eAsset['endedDate'] or
				self::isPast($period['financialYear'])
			) {
				continue;
			}

			if(self::isRecorded($eAsset, $period) === FALSE) {
				$available += ($period['excessDotation'] ?? 0) - ($period['excessRecovery'] ?? 0);
			}

		}

		return max(0.0, round($available, 2));

	}

	/**
	 * La ligne de dotation d'un type écrite à une date, vide s'il n'y en a pas. Une fiche simulée, que la base n'a
	 * pas encore, vient sans ses dotations, comme au plan (`computeTheoricTable()`).
	 */
	private static function getRecordedOn(Asset $eAsset, string $type, string $date): Amortization {

		if(isset($eAsset['cAmortization']) === FALSE) {
			return new Amortization();
		}

		return $eAsset['cAmortization']->find(
			fn($e) => $e['date'] === $date and $e['type'] === $type,
			limit: 1,
			default: new Amortization()
		);

	}

	/** Une dotation est enregistrée pour l'exercice de la période : la clôture ou une sortie l'a écrite au journal. */
	private static function isRecorded(Asset $eAsset, array $period): bool {

		$eAsset->expects(['cAmortization']);

		return $eAsset['cAmortization']->find(
			fn($e) => $e['date'] === $period['financialYear']['endDate'] and $e['type'] === Amortization::ECONOMIC,
			limit: 1,
			default: new Amortization()
		)->notEmpty();

	}

	/**
	 * Les écritures du 145 de la fiche. Le plan d'une fiche se calcule plusieurs fois par page : elles restent sur la
	 * fiche une fois lues, et une boucle sur des fiches les lit pour toutes en une requête (`fillExcessOperations()`).
	 */
	private static function getExcessOperations(Asset $eAsset): array {

		// Une fiche que la base n'a pas encore n'a aucune écriture
		if($eAsset->exists() === FALSE) {
			return [];
		}

		$eAsset['excessOperations'] ??= self::readExcessOperations([$eAsset['id']])[$eAsset['id']];

		return $eAsset['excessOperations'];

	}

	/**
	 * La reprise qu'une clôture a écrite au 145 de la fiche à la fin d'un exercice. Une sortie datée de ce jour écrit aussi
	 * au débit du 145, mais sa période remplace celle du plan (`computeTable()`) : ses écritures n'en sont pas.
	 */
	private static function getExcessRecoveryRecorded(Asset $eAsset, string $endDate): float {
		return self::sumExcessRecordedOn($eAsset, $endDate, \journal\Operation::DEBIT);
	}

	/** La dotation qu'une clôture a écrite au 145 de la fiche à la fin d'un exercice. */
	private static function getExcessDotationRecorded(Asset $eAsset, string $endDate): float {
		return self::sumExcessRecordedOn($eAsset, $endDate, \journal\Operation::CREDIT);
	}

	private static function sumExcessRecordedOn(Asset $eAsset, string $endDate, string $type): float {

		$amount = 0.0;

		foreach(self::getExcessOperations($eAsset) as $eOperation) {

			if(
				$eOperation['date'] === $endDate and
				$eOperation['type'] === $type and
				($eAsset['endedDate'] === NULL or $eOperation['date'] < $eAsset['endedDate'])
			) {
				$amount += (float)$eOperation['amount'];
			}

		}

		return round($amount * self::getExcessShare($eAsset), 2);

	}

	/**
	 * La part des écritures de la fiche que porte la fiche lue : la part sortie d'une cession partielle
	 * (`AssetLib::projectPartialDisposal()`) ne porte que la sienne des écritures passées au nom du bien entier.
	 */
	private static function getExcessShare(Asset $eAsset): float {
		return $eAsset['disposedShare'] ?? 1.0;
	}

	/**
	 * L'amortissement comptable d'une période qui excède le fiscal sans que le 145 de la fiche le reprenne : à la sortie,
	 * la reprise bornée au solde du 145 (`getExcessAvailableOnDisposal()`) ; à une clôture, la reprise bornée de même
	 * (`computeTheoricTable()`), ou celle que le journal porte pour un exercice déjà doté. Le plan rend ce montant sur
	 * chaque période (`reintegrated`). L'écriture n'en dit rien, mais cet excédent n'est pas admis en déduction :
	 * il se réintègre hors comptabilité (BOI-BIC-AMT-10-40-10 § 40), et la plus-value de cession se mesure sur les
	 * seuls amortissements admis en déduction (BOI-BIC-PVMV-10-20 § 30), donc sans lui.
	 */
	private static function getReintegrated(Asset $eAsset, array $period): float {

		if($eAsset->isExcessIn($period['financialYear']) === FALSE) {
			return 0.0;
		}

		return max(0.0, round(self::getEconomicWithTransfer($period) - $period['fiscalAmortizationValue'] - ($period['excessRecovery'] ?? 0), 2));

	}

	/**
	 * L'amortissement fiscal d'une période qui excède le comptable sans que le 145 de la fiche le dote : le fiscal rattrape
	 * l'excédent comptable réintégré les exercices d'avant (`getReintegrated()`), qui se déduit alors hors comptabilité
	 * (BOI-BIC-AMT-10-40-10 § 40). Le plan rend ce montant sur chaque période (`reintegratedDeducted`).
	 */
	private static function getReintegratedDeducted(Asset $eAsset, array $period): float {

		if($eAsset->isExcessIn($period['financialYear']) === FALSE) {
			return 0.0;
		}

		return max(0.0, round($period['fiscalAmortizationValue'] - self::getEconomicWithTransfer($period) - $period['excessDotation'], 2));

	}

	/** Ce que la période de la fiche ouverte sur l'exercice réintègre, et rien sur un exercice que son plan ne couvre pas. */
	private static function getReintegratedInFinancialYear(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear): float {

		foreach(self::computeTable($eAsset) as $period) {

			if($period['financialYear']['startDate'] === $eFinancialYear['startDate']) {
				return $period['reintegrated'];
			}

		}

		return 0.0;

	}

	/**
	 * L'excédent comptable réintégré et pas encore déduit d'une fiche sortie, à sa date de sortie : celui de sa reprise,
	 * plus ce que ses périodes réintègrent (`getReintegrated()`), moins ce que celles d'avant l'exercice de sortie en
	 * déduisent (`getReintegratedDeducted()`). La période de sortie réintègre en FN de l'exercice de la sortie, au nom
	 * de la fiche qui sort, et ne déduit pas sa part de l'exercice : ce qu'elle déduirait reste à déduire, et la sortie
	 * le déduit avec le reste, en FR, 350 et WZ (`\taxReturn\FixedAssetLib::getExcessReintegration()`).
	 */
	public static function getReintegratedAtDisposal(Asset $eAsset): float {

		$balance = (float)$eAsset['reintegratedAmortization'];

		foreach(self::computeTable($eAsset) as $period) {

			$balance += $period['reintegrated'];

			if($period['financialYear']['endDate'] < $eAsset['endedDate']) {
				$balance -= $period['reintegratedDeducted'];
			}

		}

		return round($balance, 2);

	}

	/** Le plan d'une fiche a au moins une période dont l'excédent comptable n'est pas admis en déduction (`getReintegrated()`). */
	public static function hasReintegrated(Asset $eAsset, array $table): bool {
		return self::hasPeriodAmount($eAsset, $table, 'reintegrated');
	}

	/** Le plan d'une fiche a au moins une période qui déduit hors comptabilité l'excédent réintégré (`getReintegratedDeducted()`). */
	public static function hasReintegratedDeducted(Asset $eAsset, array $table): bool {
		return self::hasPeriodAmount($eAsset, $table, 'reintegratedDeducted');
	}

	private static function hasPeriodAmount(Asset $eAsset, array $table, string $key): bool {

		// Le plan d'une subvention (`computeGrantTable()`) n'a ni amortissement fiscal ni excédent
		if($eAsset['isGrant']) {
			return FALSE;
		}

		foreach($table as $period) {
			if(($period[$key] ?? 0.0) > 0.0) {
				return TRUE;
			}
		}

		return FALSE;

	}

	/**
	 * Ce que la sortie d'une fiche reprend de son 145 après la dotation ou la reprise de sa période (`recoverExcess()`) :
	 * le solde que la fiche porte à la veille de la sortie (`getExcessAvailableOnDisposal()`), plus le dérogatoire que la
	 * période dote, moins ce qu'elle reprend, pour la part cédée. Le tableau de la fiche ne porte que l'écart de la
	 * période : cette reprise s'y montre à part, pour qu'il dise ce que le journal écrit.
	 *
	 * La valeur n'entre dans aucun cumul : le registre, la liasse et la valeur nette fiscale lisent le dérogatoire sur le
	 * tableau (`getRegisterRow()`), où la période de sortie le laisse au 145.
	 */
	public static function getExcessRecoveredOnDisposal(Asset $eAsset): float {

		if(
			$eAsset['isExcess'] === FALSE or
			in_array($eAsset['status'], [Asset::SOLD, Asset::SCRAPPED], TRUE) === FALSE
		) {
			return 0.0;
		}

		$table = self::computeTable($eAsset);

		$recovered = self::getExcessAvailableOnDisposal($eAsset, $table);

		foreach($table as $period) {

			if(
				$period['financialYear']['startDate'] <= $eAsset['endedDate'] and
				$period['financialYear']['endDate'] >= $eAsset['endedDate']
			) {
				$recovered += $period['excessDotation'] - $period['excessRecovery'];
			}

		}

		return max(0.0, round($recovered * AssetLib::getDisposedRatio($eAsset, $eAsset['disposedValue']), 2));

	}

	/**
	 * L'amortissement comptable d'une période que le fiscal compare : l'annuité du plan, plus le transfert du 29 au 28
	 * (`fillDepreciationMovements()`). Le transfert est une dotation aux amortissements (avis CNC 2006-12 « Suivi des
	 * dépréciations », sous PCG, art. 214-18) : avec lui, le cumul comptable rejoint le plan fiscal, qui ignore la
	 * dépréciation, et le 145 ne dote plus l'écart qu'elle ouvrait.
	 */
	private static function getEconomicWithTransfer(array $period): float {

		return round($period['amortizationValue'] + $period['depreciationTransfer'], 2);

	}

	/**
	 * Le transfert annuel du 29 au 28 (`depreciationTransfer`) et la reprise annuelle de la part non déductible
	 * (`depreciationRelease`), période par période.
	 *
	 * La part déductible d'une dépréciation abaisse la base du plan (`DepreciationLib::create()`), et l'annuité baisse
	 * d'autant. L'avis CNC 2006-12 « Suivi des dépréciations », sous PCG, art. 214-18, transfère chaque année du 29 au 28
	 * l'écart entre l'annuité du plan sans dépréciation et l'annuité réelle, pour que la déduction fiscale suive le
	 * plan d'origine. Le transfert ne dépasse pas la part déductible qui reste au 29.
	 *
	 * La part non déductible laisse la base inchangée, et se reprend « à concurrence des amortissements constatés sur
	 * la partie dépréciée » (note CNC sous PCG 214-14) : l'annuité multipliée par la part qui reste au 29 et divisée
	 * par la base restant à amortir à l'ouverture de la période.
	 *
	 * Une clôture déjà écrite fait foi pour les deux, comme pour l'annuité : son exercice garde ce que le journal porte,
	 * 0 sans ligne.
	 *
	 * Limite connue : une révision de durée, de valeur ou de résiduelle postérieure à une dépréciation garde dans le plan
	 * sans dépréciation la base qu'elle a enregistrée, dépréciation déduite. Le transfert des périodes qui suivent est
	 * alors sous-estimé, et ce qui reste au 29 se reprend à la sortie.
	 */
	private static function fillDepreciationMovements(Asset $eAsset, array $table): array {

		foreach($table as $key => $period) {
			$table[$key]['depreciationTransfer'] = 0.0;
			$table[$key]['depreciationRelease'] = 0.0;
		}

		if(
			$table === [] or
			isset($eAsset['cDepreciation']) === FALSE or
			$eAsset['cDepreciation']->empty()
		) {
			return $table;
		}

		$tableWithout = [];

		foreach(self::computeEconomicTableWithoutDepreciation($eAsset) as $period) {
			$tableWithout[$period['financialYear']['startDate']] = $period;
		}

		['transfer' => $transferred, 'release' => $released] = self::getDepreciationMovementsBeforeResume($eAsset);

		foreach($table as $key => $period) {

			$movements = DepreciationLib::sumBefore($eAsset, $period['financialYear']['startDate']);

			if(isset($eAsset['cAmortization']) and self::isRecorded($eAsset, $period)) {

				$transfer = (float)(self::getRecordedOn($eAsset, Amortization::TRANSFER, $period['financialYear']['endDate'])['amount'] ?? 0.0);
				$release = (float)(self::getRecordedOn($eAsset, Amortization::RELEASE, $period['financialYear']['endDate'])['amount'] ?? 0.0);

			} else {

				$annuityWithout = (float)($tableWithout[$period['financialYear']['startDate']]['amortizationValue'] ?? 0.0);

				$transfer = self::boundTransfer($annuityWithout - $period['amortizationValue'], $movements['deductible'] - $transferred);
				$release = self::computeRelease($period['amortizationValue'], $movements['nonDeductible'] - $released, $period['endValue'] + $period['amortizationValue']);

			}

			$table[$key]['depreciationTransfer'] = $transfer;
			$table[$key]['depreciationRelease'] = $release;

			$transferred = round($transferred + $transfer, 2);
			$released = round($released + $release, 2);

		}

		return $table;

	}

	/**
	 * Ce qui a été transféré au 28 ou repris de la part non déductible avant la reprise de la fiche dans l'outil : les
	 * lignes qu'une part conservée reçoit du bien entier (`DepreciationLib::copyToKeptAsset()`).
	 */
	public static function getDepreciationMovementsBeforeResume(Asset $eAsset): array {

		$sum = ['transfer' => 0.0, 'release' => 0.0];

		if($eAsset['resumeDate'] === NULL or isset($eAsset['cAmortization']) === FALSE) {
			return $sum;
		}

		foreach($eAsset['cAmortization'] as $eAmortization) {

			if($eAmortization['date'] < $eAsset['resumeDate']) {

				match($eAmortization['type']) {
					Amortization::TRANSFER => $sum['transfer'] += (float)$eAmortization['amount'],
					Amortization::RELEASE => $sum['release'] += (float)$eAmortization['amount'],
					default => NULL,
				};

			}

		}

		return [
			'transfer' => round($sum['transfer'], 2),
			'release' => round($sum['release'], 2),
		];

	}

	/** Le transfert d'une période, jamais négatif ni au-delà de la part déductible qui reste au 29. */
	private static function boundTransfer(float $gap, float $deductibleLeft): float {

		return round(max(0.0, min($gap, $deductibleLeft)), 2);

	}

	/** La reprise annuelle de la part non déductible (`fillDepreciationMovements()`), jamais au-delà de ce qui en reste. */
	private static function computeRelease(float $annuity, float $nonDeductibleLeft, float $baseLeft): float {

		if($nonDeductibleLeft <= 0.0 or $annuity <= 0.0) {
			return 0.0;
		}

		if($baseLeft <= 0.0) {
			return round($nonDeductibleLeft, 2);
		}

		return round(min($nonDeductibleLeft, $annuity * $nonDeductibleLeft / $baseLeft), 2);

	}

	/**
	 * Le transfert et la reprise de la période de sortie : l'annuité au prorata du plan sans dépréciation moins
	 * l'annuité au prorata, et la reprise sur l'annuité au prorata. Une sortie déjà écrite fait foi.
	 *
	 * @param array $table Le plan de la fiche (`computeTheoricTable()`)
	 */
	private static function getDisposalDepreciationMovements(Asset $eAsset, array $table, array $period, float $amortization): array {

		if(isset($eAsset['cDepreciation']) === FALSE or $eAsset['cDepreciation']->empty()) {
			return ['transfer' => 0.0, 'release' => 0.0];
		}

		if(self::getRecordedOn($eAsset, Amortization::ECONOMIC, $eAsset['endedDate'])->notEmpty()) {

			return [
				'transfer' => (float)(self::getRecordedOn($eAsset, Amortization::TRANSFER, $eAsset['endedDate'])['amount'] ?? 0.0),
				'release' => (float)(self::getRecordedOn($eAsset, Amortization::RELEASE, $eAsset['endedDate'])['amount'] ?? 0.0),
			];

		}

		['transfer' => $transferred, 'release' => $released] = self::getDepreciationMovementsBeforeResume($eAsset);

		foreach($table as $periodBefore) {

			if($periodBefore['financialYear']['endDate'] < $period['financialYear']['startDate']) {
				$transferred += $periodBefore['depreciationTransfer'];
				$released += $periodBefore['depreciationRelease'];
			}

		}

		$movements = DepreciationLib::sumBefore($eAsset, $period['financialYear']['startDate']);

		$annuityWithout = self::computeAmortizationUntil(self::getAssetWithoutDepreciation($eAsset), $eAsset['endedDate'], 'economic');

		return [
			'transfer' => self::boundTransfer($annuityWithout - $amortization, $movements['deductible'] - $transferred),
			'release' => self::computeRelease($amortization, $movements['nonDeductible'] - $released, $period['endValue'] + $period['amortizationValue']),
		];

	}

	/**
	 * La fiche telle qu'elle serait sans dépréciation : ni révision de dépréciation, ni dépréciation. Les dotations
	 * écrites jusqu'à la première dépréciation restent, puisque les deux plans sont les mêmes jusque-là ; celles d'après
	 * suivent le plan déprécié et ne disent rien du plan d'origine.
	 */
	private static function getAssetWithoutDepreciation(Asset $eAsset): Asset {

		$first = min($eAsset['cDepreciation']->getColumn('date'));

		$eAssetWithout = clone $eAsset;
		$eAssetWithout['cRevision'] = $eAsset['cRevision']->find(fn($e) => $e['type'] !== Revision::DEPRECIATION);
		$eAssetWithout['cDepreciation'] = new \Collection();
		$eAssetWithout['cAmortization'] = isset($eAsset['cAmortization'])
			? $eAsset['cAmortization']->find(fn($e) => $e['type'] === Amortization::ECONOMIC and $e['date'] <= $first)
			: new \Collection();

		return $eAssetWithout;

	}

	private static function computeEconomicTableWithoutDepreciation(Asset $eAsset): array {

		$eAssetWithout = self::getAssetWithoutDepreciation($eAsset);

		return match($eAsset['economicMode']) {
			Asset::LINEAR => self::computeLinearTable($eAssetWithout, 'economic'),
			Asset::DEGRESSIVE => self::computeDegressiveTable($eAssetWithout, 'economic'),
			default => [],
		};

	}

	public static function computeTheoricTable(Asset $eAsset, bool $isReplayed = FALSE): array {

		$economicTable = match($eAsset['economicMode']) {
			Asset::LINEAR => self::computeLinearTable($eAsset, 'economic'),
			Asset::DEGRESSIVE => self::computeDegressiveTable($eAsset, 'economic'),
			default => [],
		};

		$fiscalTable = match($eAsset['fiscalMode']) {
			Asset::LINEAR => self::computeLinearTable($eAsset, 'fiscal'),
			Asset::DEGRESSIVE => self::computeDegressiveTable($eAsset, 'fiscal'),
			default => [],
		};

		$economicTable = self::fillDepreciationMovements($eAsset, $economicTable);

		if($eAsset['isExcess'] === FALSE) {

			if(in_array($eAsset['economicMode'], [Asset::LINEAR, Asset::DEGRESSIVE], TRUE) === FALSE) {
				return [];
			}

			// Sans volet fiscal, rien ne se dote ni ne se reprend au 145, rien ne se réintègre ni ne se déduit hors comptabilité
			foreach($economicTable as $key => $period) {
				$economicTable[$key]['excessDotation'] = 0.0;
				$economicTable[$key]['excessRecovery'] = 0.0;
				$economicTable[$key]['reintegrated'] = 0.0;
				$economicTable[$key]['reintegratedDeducted'] = 0.0;
			}

			return $economicTable;

		}

		// Fusion par EXERCICE, jamais par indice : depuis que le dégressif part du mois d'acquisition
		// et le linéaire de la mise en service, les deux tables peuvent s'ouvrir sur des exercices
		// différents — la position dans le tableau ne désigne plus le même exercice des deux côtés.
		$fiscalByStart = [];
		foreach($fiscalTable as $period) {
			$fiscalByStart[$period['financialYear']['startDate']] = $period;
		}

		$economicByStart = [];
		foreach($economicTable as $period) {
			$economicByStart[$period['financialYear']['startDate']] = $period;
		}

		$starts = array_keys($economicByStart + $fiscalByStart);
		sort($starts);

		// Le cumul économique du dernier exercice vu, pour les exercices que seule la table fiscale
		// couvre : avant le premier exercice économique il vaut la reprise, après le dernier il vaut
		// le plan soldé.
		$economicCumulated = ($eAsset['resumeDate'] !== NULL) ? (float)$eAsset['economicAmortization'] : 0.0;
		$amortizableBase = AssetLib::getAmortizableBase($eAsset, 'economic');

		// De même, le cumul fiscal des exercices que seule la table économique couvre : la reprise avant le premier
		// exercice fiscal, le total amorti après le dernier, quand le plan fiscal est plus court que l'économique
		$fiscalCumulated = ($eAsset['resumeDate'] !== NULL) ? self::getResumedAmortization($eAsset, 'fiscal') : 0.0;

		$excessRecorded = self::getExcessRecorded($eAsset);

		// Le dérogatoire que le plan donne aux exercices ouverts d'avant, qu'aucune dotation n'a encore enregistré : le 145
		// ne le porte pas encore, mais leur clôture l'y écrira avant celle de l'exercice qui reprend. Un exercice clos sans
		// dotation n'en écrira plus : son dérogatoire ne compte pas, comme à la sortie (`getExcessAvailableOnDisposal()`).
		// Le plan rejoué d'une fiche reprise (`resume()`) compte tous ses exercices, que la comptabilité tenue ailleurs a
		// clos avec leurs écritures.
		$excessProjected = 0.0;

		// Le dérogatoire que le plan a constaté avant l'exercice, repris compris : une dotation ne le porte pas au-delà de
		// l'avance du cumul fiscal sur le cumul économique.
		$excessConstated = (float)$eAsset['excessAmortization'] - (float)$eAsset['excessRecovery'];

		// Le transfert du 29 au 28 compte dans l'amortissement comptable que le fiscal compare (`getEconomicWithTransfer()`)
		$transferCumulated = 0.0;

		$table = [];

		foreach($starts as $start) {

			if(isset($economicByStart[$start])) {

				$period = $economicByStart[$start];
				$transferCumulated = round($transferCumulated + $period['depreciationTransfer'], 2);
				$economicCumulated = round((float)$period['amortizationValueCumulated'] + $transferCumulated, 2);
				$economic = self::getEconomicWithTransfer($period);

				$fiscalCumulated = (float)($fiscalByStart[$start]['amortizationValueCumulated'] ?? $fiscalCumulated);

				$period['fiscalAmortizationValue'] = ($fiscalByStart[$start]['amortizationValue'] ?? 0);
				$period['fiscalAmortizationValueCumulated'] = $fiscalCumulated;

				// Dotation
				if($period['fiscalAmortizationValue'] > $economic) { // Si AF > AC

					$period['excessDotation'] = $period['fiscalAmortizationValue'] - $economic;
					$period['excessRecovery'] = 0;

					// Pas de dotation sans avance du cumul fiscal sur le cumul économique, dérogatoire déjà constaté
					// déduit : quand le fiscal rattrape un retard (fiscal plus lent mis en service en cours d'exercice,
					// fiscal dégressif plus long que l'économique), ce qu'il prend au-delà de l'économique est la
					// déduction de l'excédent réintégré les exercices d'avant, sans écriture (`reintegratedDeducted`).
					// C'est une lecture déduite des textes, pas un texte : BOI-BIC-AMT-10-50-10 § 20 raisonne annuité par
					// annuité et, lu seul, doterait cet écart au 145. BOI-BIC-AMT-10-40-10 § 40 vise le bien dont
					// l'amortissement comptable excède le fiscal : la fraction réintégrée est admise en déduction à la
					// cession, ou hors comptabilité sur la durée résiduelle d'usage. Un bien dont la comptabilité a
					// toujours devancé le fiscal en cumul relève de ce § 40 toute sa vie. Pour un fiscal dégressif, la
					// déduction suit les annuités fiscales ; son équivalence avec une déduction linéaire sur la durée
					// résiduelle n'est pas vérifiée (`ExcessRecoveryBoundTest::testDegressiveSlowerFiscalCatchUp()`).
					$excessAvailable = round($period['fiscalAmortizationValueCumulated'] - $economicCumulated - $excessConstated, 2);

					if($excessAvailable < round($period['excessDotation'], 2)) {
						$period['excessDotation'] = max(0.0, $excessAvailable);
					}

					// Reprise
				} else if($period['fiscalAmortizationValue'] < $economic) { // Si AF < AC

					$period['excessDotation'] = 0;
					$period['excessRecovery'] = $economic - $period['fiscalAmortizationValue'];

				}

			} else {

				// Exercice couvert par la seule table fiscale : rien ne s'amortit économiquement.
				$period = $fiscalByStart[$start];
				$period['fiscalAmortizationValue'] = $period['amortizationValue'];
				$period['fiscalAmortizationValueCumulated'] = $period['amortizationValueCumulated'];
				$fiscalCumulated = (float)$period['amortizationValueCumulated'];
				$period['amortizationValue'] = 0;
				$period['amortizationValueCumulated'] = round($economicCumulated - $transferCumulated, 2);
				$period['base'] = round($amortizableBase - $period['amortizationValueCumulated'], 2);
				$period['endValue'] = $period['base'];
				$period['depreciationTransfer'] = 0.0;
				$period['depreciationRelease'] = 0.0;

				// La provision dérogatoire ne peut pas être négative : une dotation suppose que le
				// fiscal a pris de l'avance sur l'économique. Avant la mise en service (chevauchement
				// d'acquisition), l'avance est réelle et la dotation part en dérogatoire ; après un
				// plan économique déjà soldé (fiscal plus long), le retard fiscal se traite en
				// réintégration extra-comptable, jamais par la provision.
				$excessAvailable = round($period['fiscalAmortizationValueCumulated'] - $economicCumulated, 2);

				if($excessAvailable > 0 and $period['fiscalAmortizationValue'] > 0) {
					$period['excessDotation'] = min($period['fiscalAmortizationValue'], $excessAvailable);
					$period['excessRecovery'] = 0;
				}

			}

			// Une période sans écart entre les deux plans ne dote ni ne reprend rien
			$period += ['excessDotation' => 0.0, 'excessRecovery' => 0.0];

			// Les deux branches ci-dessus calculent l'écart ; l'exercice dit s'il se constate. Au micro, seule la reprise
			// du 145 déjà doté peut suivre le plan (`Asset::isExcessRecoveryIn()`).
			if($eAsset->isExcessIn($period['financialYear']) === FALSE) {
				$period['excessDotation'] = 0;
			}

			if($eAsset->isExcessRecoveryIn($period['financialYear']) === FALSE) {

				$period['excessRecovery'] = 0;

			} else if(self::isRecorded($eAsset, $period)) {

				if(isset($excessRecorded[$period['financialYear']['endDate']])) {
					$period['excessDotation'] = $excessRecorded[$period['financialYear']['endDate']];
				} else if($period['excessDotation'] < $period['fiscalAmortizationValue'] - self::getEconomicWithTransfer($period)) {
					// Une clôture d'avant la garde de la dotation a pu doter l'écart entier : l'exercice garde ce qu'elle a écrit.
					$period['excessDotation'] = self::getExcessDotationRecorded($eAsset, $period['financialYear']['endDate']);
				}

				// La reprise d'un exercice doté est celle que le journal porte, bornée ou non : une clôture d'avant la
				// borne garde la reprise qu'elle a écrite, et le registre, la liasse et le rejeu disent le journal.
				if($period['excessRecovery'] > 0) {
					$period['excessRecovery'] = self::getExcessRecoveryRecorded($eAsset, $period['financialYear']['endDate']);
				}

			} else {

				// La reprise ne dépasse pas le solde créditeur du 145 de la fiche, ce que la clôture y aura porté avant
				// elle compris. Les amortissements dérogatoires « sont réintégrés » par la reprise (PCG, art. 1222-78) et
				// se comptabilisent dans les provisions réglementées (PCG, art. 214-8) : on ne réintègre que ce qui a été
				// doté. Aucune phrase de ces articles ne borne la reprise mot pour mot, c'est leur lecture. Au-delà, l'excédent
				// comptable se réintègre hors comptabilité, sans écriture (BOI-BIC-AMT-10-40-10 § 40), et `getReintegrated()`
				// le rend. C'est aussi là que va le centime d'un écart d'arrondi qui dépasserait le solde en fin de plan :
				// non doté, il ne se reprend pas.
				if($period['excessRecovery'] > 0) {

					$excessBalance = round(self::sumExcessBalance($eAsset, [self::getExcessOperations($eAsset)], $period['financialYear']['startDate']) + $excessProjected, 2);
					$period['excessRecovery'] = min($period['excessRecovery'], max(0.0, $excessBalance));

				}

				if($isReplayed or self::isPast($period['financialYear']) === FALSE) {
					$excessProjected = round($excessProjected + $period['excessDotation'] - $period['excessRecovery'], 2);
				}

			}

			$excessConstated = round($excessConstated + $period['excessDotation'] - $period['excessRecovery'], 2);

			$period['reintegrated'] = self::getReintegrated($eAsset, $period);
			$period['reintegratedDeducted'] = self::getReintegratedDeducted($eAsset, $period);

			$table[] = $period;

		}

		return $table;

	}

	/**
	 * Le dérogatoire enregistré avec chaque dotation d'une fiche à seule divergence de résiduelle, par date de
	 * dotation. Comme la dotation, il fait foi, 0 s'il n'y en a pas : un exercice au réel clos sans dérogatoire a
	 * perdu sa part, qui ne se rattrape ni sur les annuités suivantes ni en fin de plan (article 39 B du CGI,
	 * BOI-BIC-AMT-10-50-40 § 190). Les autres divergences gardent leur plan théorique.
	 */
	private static function getExcessRecorded(Asset $eAsset): array {

		if($eAsset['isExcess'] === FALSE or $eAsset->isResidualOnlyDivergence() === FALSE) {
			return [];
		}

		$eAsset->expects(['cAmortization']);

		$excessRecorded = [];

		foreach($eAsset['cAmortization'] as $eAmortization) {

			$date = $eAmortization['date'];
			$excessRecorded[$date] ??= 0.0;

			if($eAmortization['type'] === Amortization::EXCESS) {
				$excessRecorded[$date] = round($excessRecorded[$date] + (float)$eAmortization['amount'], 2);
			}

		}

		return $excessRecorded;

	}

	/**
	 * Les fiches qu'une clôture au réel doterait sans le dérogatoire que leur valeur résiduelle ouvre : créées avant
	 * qu'une résiduelle l'ouvre, et jamais modifiées depuis. Au réel, la base fiscale est le prix de revient entier
	 * (BOI-BIC-AMT-10-30-20 § 20, article 72 du CGI), et le linéaire sur ce prix est un minimum : ce qui manque
	 * dessous à la clôture ne se déduit plus jamais (article 39 B du CGI, BOI-BIC-AMT-10-50-40 § 190).
	 *
	 * Seule la résiduelle sur un plan linéaire de même durée des deux côtés est retenue, parce que l'écart de l'année
	 * y est exactement ce qui manque sous ce minimum. Un dégressif comptable peut rester au-dessus du linéaire, et un
	 * dégressif fiscal non constaté est régulièrement différé (BOI-BIC-AMT-10-50-40 § 250) : ni l'un ni l'autre n'est
	 * perdu. Au micro, l'abattement couvre le linéaire (article 64 bis du CGI) : rien ne s'y perd.
	 *
	 * Chaque fiche retenue porte `excessMissing`, la part du dérogatoire de l'exercice, lu dans son propre plan mis en
	 * dérogatoire, qui manque sous le linéaire cumulé à la clôture, et `isUpdatable`, qui dit si sa modification peut
	 * encore le poser.
	 */
	public static function getExcessMissing(\financialYear\FinancialYear $eFinancialYear, \Collection $cAsset): \Collection {

		if($eFinancialYear->isCashReceipts() or $eFinancialYear->isMicro()) {
			return new \Collection();
		}

		$cAssetMissing = new \Collection();

		foreach($cAsset as $eAsset) {

			if(
				$eAsset['status'] !== Asset::ONGOING or
				$eAsset['isExcess'] or
				// Un profil divergent n'est pas retenu : son écart est régulièrement différé, ou dépend d'une durée normale
				// d'utilisation que la fiche ne dit pas.
				$eAsset->isResidualOnlyDivergence() === FALSE or
				$eAsset['economicMode'] !== Asset::LINEAR or
				// Une durée fiscale plus longue ne dit pas quelle est la durée normale d'utilisation : rien n'est sûr d'être perdu.
				$eAsset['economicDuration'] !== $eAsset['fiscalDuration'] or
				// 39 B compare le linéaire cumulé aux amortissements effectivement pratiqués : une fiche qui porte un solde
				// de dérogatoire repris en a déjà pratiqué une part, que le cumul comptable ne compte pas.
				round((float)$eAsset['excessAmortization'] - (float)$eAsset['excessRecovery'], 2) !== 0.0
			) {
				continue;
			}

			$eAssetExcess = clone $eAsset;
			$eAssetExcess['isExcess'] = TRUE;

			$periodExcess = self::getPeriodOf(self::computeTable($eAssetExcess), $eFinancialYear);
			$periodLinear = self::getPeriodOf(self::computeReputedTable($eAsset, $eFinancialYear['endDate']), $eFinancialYear);

			// Hors du plan (bien pas encore en service sur l'exercice), rien n'est dû.
			if($periodExcess === [] or $periodLinear === []) {
				continue;
			}

			// 39 B se juge en cumul (BOI-BIC-AMT-10-50-30 § 90) : seul est perdu ce qui manque sous le linéaire cumulé
			// à la clôture. Une fiche reprise peut porter un cumul comptable saisi au-dessus de ce minimum, et l'écart
			// de l'année n'y est alors perdu qu'en partie, ou pas du tout.
			$shortfall = round($periodLinear['amortizationValueCumulated'] - $periodExcess['amortizationValueCumulated'], 2);
			$excessMissing = round(min($periodExcess['excessDotation'], max(0.0, $shortfall)), 2);

			if($excessMissing <= 0.0) {
				continue;
			}

			$eAsset['excessMissing'] = $excessMissing;
			$eAsset['isUpdatable'] = $eAsset->acceptUpdateAll();

			$cAssetMissing[$eAsset['id']] = $eAsset;

		}

		return $cAssetMissing;

	}

	/**
	 * La période d'un plan qui couvre l'exercice, vide hors du plan. Par les dates : au-delà des exercices créés, une
	 * période porte un exercice fabriqué, sans id.
	 */
	private static function getPeriodOf(array $table, \financialYear\FinancialYear $eFinancialYear): array {

		foreach($table as $period) {

			if(
				$period['financialYear']['startDate'] === $eFinancialYear['startDate'] and
				$period['financialYear']['endDate'] === $eFinancialYear['endDate']
			) {
				return $period;
			}

		}

		return [];

	}

	/**
	 * Retourne le nombre de mois complets entre 2 dates
	 *
	 * @param string $date1
	 * @param string $date2
	 * @return int
	 */
	public static function getMonthsBetweenTwoDates(string $date1, string $date2): int {

		if($date1 < $date2) {
			$datetime1 = new \DateTime($date1);
			$datetime2 = new \DateTime($date2);
		} else {
			$datetime1 = new \DateTime($date2);
			$datetime2 = new \DateTime($date1);
		}
		$interval = $datetime1->diff($datetime2);

		// Gère le cas où l'exercice comptable dure + que 1 an
		return floor((int)$interval->format('%d') / self::DAYS_IN_MONTH) + (int)$interval->format('%m') + 12 * (int)$interval->format('%y');

	}

	/**
	 * Les mois que la période entame, d'une date à l'autre, sur l'année commerciale : un mois commencé
	 * compte pour un mois entier, quand getMonthsBetweenTwoDates() ne compte que les mois complets.
	 */
	public static function getMonthsStartedBetweenTwoDates(string $date1, string $date2): int {

		return (int)ceil((self::getDayOfCommercialYear($date2) - self::getDayOfCommercialYear($date1)) / self::DAYS_IN_MONTH);

	}

	private static function findFirstFinancialYearForAsset(Asset $eAsset, \Collection $cFinancialYear, ?string $startDate = NULL): \financialYear\FinancialYear {

		$startDate ??= $eAsset['startDate'];

		// La boucle ci-dessous avance d'exercice en exercice jusqu'à encadrer $startDate. Sans date
		// elle ne peut pas converger : toute date est supérieure à NULL une fois comparée comme
		// chaîne, la condition d'arrêt reste fausse à chaque tour et le processus tourne sans fin,
		// à 100 % d'un cœur. Mesuré le 07/09/2026 depuis l'import CSV, sur une ligne dont la
		// colonne start_date était vide.
		if($startDate === NULL) {
			throw new \Exception('findFirstFinancialYearForAsset: aucune date de départ');
		}

		$found = FALSE;
		foreach($cFinancialYear as $eFinancialYear) {
			if($eFinancialYear['startDate'] <= $startDate and $eFinancialYear['endDate'] >= $startDate) {
				$found = TRUE;
				break;
			}
		}

		$financialYearStartDate = $eFinancialYear['startDate'];
		$financialYearEndDate = $eFinancialYear['endDate'];

		if($startDate > $financialYearEndDate) {
			$direction = '+';
		} else if($startDate < $financialYearStartDate) {
			$direction = '-';
		}

		while($found === FALSE) {

			// On décale de 1 an par rapport à la startdate pour couvrir le cas d'un 1er exercice comptable < 1 an
			if($direction === '+') {

				$financialYearStartDate = date('Y-m-d', strtotime($financialYearEndDate. ' + 1 DAY'));
				$financialYearEndDate = date('Y-m-d', strtotime($financialYearEndDate. ' + 1 YEAR'));

			} else {

				$financialYearEndDate = date('Y-m-d', strtotime($financialYearStartDate. ' - 1 DAY'));
				$financialYearStartDate = date('Y-m-d', strtotime($financialYearStartDate. ' - 1 YEAR'));

			}

			if($financialYearStartDate <= $startDate and $financialYearEndDate >= $startDate) {
				$found = TRUE;
			}
		}

		return new \financialYear\FinancialYear([
			'startDate' => $financialYearStartDate,
			'endDate' => $financialYearEndDate,
			'taxSystem' => self::getTaxSystemNearest($cFinancialYear, $financialYearStartDate),
		]);
	}


	/**
	 * Le régime d'une période fabriquée : celui de l'exercice existant le plus récent commencé avant elle, quels que
	 * soient son régime et son statut, à défaut celui du premier exercice.
	 * Le dérogatoire d'une période en dépend (Asset::isExcessIn()), et une période fabriquée n'est qu'une
	 * projection : avant l'arrivée de la structure, ou au-delà de son dernier exercice.
	 */
	private static function getTaxSystemNearest(\Collection $cFinancialYear, string $startDate): ?string {

		$eFinancialYearBefore = new \financialYear\FinancialYear();
		$eFinancialYearFirst = new \financialYear\FinancialYear();

		foreach($cFinancialYear as $eFinancialYear) {

			if($eFinancialYear['startDate'] <= $startDate and ($eFinancialYearBefore->empty() or $eFinancialYear['startDate'] > $eFinancialYearBefore['startDate'])) {
				$eFinancialYearBefore = $eFinancialYear;
			}

			if($eFinancialYearFirst->empty() or $eFinancialYear['startDate'] < $eFinancialYearFirst['startDate']) {
				$eFinancialYearFirst = $eFinancialYear;
			}

		}

		if($eFinancialYearBefore->notEmpty()) {
			return $eFinancialYearBefore['taxSystem'];
		} else if($eFinancialYearFirst->notEmpty()) {
			return $eFinancialYearFirst['taxSystem'];
		} else {
			return NULL;
		}

	}

	/**
	 * L'exercice qui suit celui-ci dans un plan d'amortissement.
	 *
	 * Les périodes d'un plan ne sont pas des années glissantes : elles suivent les exercices réels de
	 * la structure. amortize() retrouve la période à doter par égalité stricte des deux dates, donc
	 * une période fabriquée qui tombe à côté d'un exercice réel laisse la dotation à zéro sans le
	 * moindre message. On ne fabrique que là où il n'y a rien à trouver : avant l'arrivée de la
	 * structure dans l'outil, et au-delà du dernier exercice créé.
	 *
	 * Le vrai exercice n'est retenu que s'il chevauche les douze mois qui suivent : plus loin, c'est
	 * qu'on est dans un trou d'historique, et sauter jusqu'à lui laisserait un plan troué.
	 */
	public static function getNextFinancialYearForPlan(\financialYear\FinancialYear $eFinancialYear, \Collection $cFinancialYear): \financialYear\FinancialYear {

		$startDate = date('Y-m-d', strtotime($eFinancialYear['endDate'].' + 1 DAY'));
		$endDate = date('Y-m-d', strtotime($startDate.' + 1 YEAR - 1 DAY'));

		$eFinancialYearNext = new \financialYear\FinancialYear();

		foreach($cFinancialYear as $eFinancialYearReal) {

			if($eFinancialYearReal['startDate'] > $endDate or $eFinancialYearReal['endDate'] < $startDate) {
				continue;
			}

			if($eFinancialYearNext->empty() or $eFinancialYearReal['startDate'] < $eFinancialYearNext['startDate']) {
				$eFinancialYearNext = $eFinancialYearReal;
			}

		}

		if($eFinancialYearNext->notEmpty()) {
			return $eFinancialYearNext;
		}

		return new \financialYear\FinancialYear([
			'startDate' => $startDate,
			'endDate' => $endDate,
			'taxSystem' => self::getTaxSystemNearest($cFinancialYear, $startDate),
		]);

	}

	private static function computeLinearTable(Asset $eAsset, string $type): array {

		$cRevision = $eAsset['cRevision'];

		// La durée du premier segment est celle qui s'appliquait avant la première révision, pas la
		// durée courante : un exercice clos garde le taux et la base qui ont réellement servi. Sans
		// ça, réviser une durée réécrit rétroactivement le taux des exercices déjà dotés, qui
		// annoncent alors une annuité que leur propre dotation contredit.
		// La durée d'origine du plan se lit sur la première révision qui en porte une : une
		// dépréciation intercalée avant un changement de durée n'en porte pas de nouvelle, et
		// s'arrêter à la première révision venue ferait repartir le plan sur la durée courante.
		$eRevisionFirst = $cRevision->find(fn($e) => $e['durationOld'] !== NULL, limit: 1, default: new Revision());

		$durationInMonths = (int)($eRevisionFirst['durationOld'] ?? $eAsset[$type.'Duration']);

		$durationInYears = $durationInMonths / 12;
		$rate = self::getLinearRate($durationInYears);

		$cFinancialYearAll = \financialYear\FinancialYearLib::getAll();

		$table = [];

		$eFinancialYear = self::findFirstFinancialYearForAsset($eAsset, $cFinancialYearAll);

		$amortizableBase = AssetLib::getAmortizableBase($eAsset, $type);

		// On a une reprise à faire : on repart de là
		if($eAsset['resumeDate'] !== NULL) {
			$amortizationCumulated = self::getResumedAmortization($eAsset, $type);
		} else {
			$amortizationCumulated = 0;
		}

		// Le plan se découpe en segments : une révision de durée, de valeur ou de valeur résiduelle,
		// comme une dépréciation, ouvre un segment dont la base est la valeur nette comptable à sa
		// date et le taux celui de la durée qui reste. Sans révision il n'y a qu'un segment, et tout
		// ce qui suit vaut exactement ce que le code faisait auparavant.
		//
		// Le cumul du segment courant : il repart à la base du segment, alors que $amortizationCumulated
		// suit le bien depuis l'origine. Les deux coïncident tant qu'aucune révision n'est intervenue.
		$segmentBase = $amortizableBase;
		$segmentCumulated = $amortizationCumulated;

		// Une durée qui n'est pas un multiple de douze mois ne tombait sur aucun indice entier : la
		// période de solde n'était jamais atteinte et le plan s'arrêtait sans amortir toute la base.
		$lastIndex = (int)ceil($durationInYears);

		// Une fiche reprise après la fin nominale de son plan, avec un reste que l'ancien outil n'avait
		// pas amorti, doit encore atteindre l'exercice de reprise : la période de solde l'y prend.
		$isResumePending = ($eAsset['resumeDate'] !== NULL);

		for($i = 0; $i <= $lastIndex or $isResumePending; $i++) {

			// Compté jusqu'au lendemain de la clôture : d'une date de début à une date de fin,
			// getMonthsBetweenTwoDates rend 11 mois et 29 jours pour un exercice de mars à février,
			// et tronque à 11. Du 1er mars au 1er mars, il rend 12.
			//
			// Et compté depuis la date de reprise quand celle-ci tombe DANS l'exercice : une fiche née
			// en cours d'année — la part conservée d'une cession partielle — ne s'amortit qu'à partir
			// de ce jour-là, pas sur l'exercice entier. Sans cela son premier exercice recevait une
			// annuité pleine qui recouvrait une période où elle n'existait pas encore.
			//
			$daysInFinancialYear = self::getDaysInFinancialYear($eFinancialYear, $eAsset);

			// Une révision datée dans cet exercice ouvre un segment : à partir d'ici, la base est la
			// valeur nette comptable qu'elle a figée, et le taux celui des mois qui restent à courir.
			// Un exercice peut porter plusieurs révisions : une dépréciation et un changement de durée
			// décidés le même jour sont deux décisions distinctes. La base vient de l'une, la durée de
			// l'autre.
			$cRevisionYear = RevisionLib::getByFinancialYear($cRevision, $eFinancialYear);

			// Le plan fiscal ignore les dépréciations : elles abaissent la base amortissable
			// comptable et laissent la base fiscale courir sur sa valeur d'origine. C'est
			// précisément cet écart que l'amortissement dérogatoire porte, et le partager
			// entre les deux plans revenait à ne jamais le constater.
			if($type === 'fiscal') {
				$cRevisionYear = $cRevisionYear->find(fn($e) => $e['type'] !== Revision::DEPRECIATION);
			}

			$eRevision = RevisionLib::getForBase($cRevisionYear);
			$eRevisionDuration = RevisionLib::getForDuration($cRevisionYear);

			if($eRevision->notEmpty()) {

				$monthsRemaining = RevisionLib::getMonthsRemaining($eAsset, $eRevisionDuration, $cRevision);

				// La base enregistrée sur la révision est la valeur nette COMPTABLE à sa date :
				// elle porte les dépréciations déjà constatées. Le plan fiscal repart donc de sa
				// propre valeur nette, qu'il tient déjà, au lieu de relire celle de l'autre plan.
				$segmentBase = ($type === 'fiscal')
					? round($segmentBase - $segmentCumulated, 2)
					: (float)$eRevision['amortizableBase'];

				$segmentCumulated = 0.0;
				$rate = 100 * self::MONTHS_IN_YEAR / $monthsRemaining;
				$lastIndex = $i + (int)ceil($monthsRemaining / self::MONTHS_IN_YEAR);

			}

			// Une dotation déjà enregistrée pour cet exercice fait foi : le plan montre ce qui est en
			// comptabilité, pas ce que la théorie prévoyait.
			$amortization = NULL;

			if($type === 'economic' and isset($eAsset['cAmortization'])) {

				$eAmortizationExisting = $eAsset['cAmortization']->find(
					fn($e) => $e['date'] === $eFinancialYear['endDate'] and $e['type'] === Amortization::ECONOMIC,
					limit: 1,
					default: new Amortization()
				);

				if($eAmortizationExisting->notEmpty()) {
					$amortization = (float)$eAmortizationExisting['amount'];
				}

			}

			if($amortization === NULL) {

				if($i >= $lastIndex) {

					// Période de solde : elle absorbe les arrondis des précédentes. Testée avant le
					// premier exercice, au cas où la durée d'amortissement est inférieure à un an (DJA).
					$amortization = round($segmentBase - $segmentCumulated, 2);

				} else if($i === 0 and self::isResumedIn($eAsset, $eFinancialYear) === FALSE) {

					$amortization = round($segmentBase * $rate * self::computeProrataTemporis($eFinancialYear, $eAsset, $type) / 100, 2);

				} else {

					// Une annuité couvre douze mois : un exercice plus court ou plus long est proratisé.
					$amortization = round($segmentBase * $rate / 100 * $daysInFinancialYear / self::DAYS_IN_YEAR, 2);

				}

				// Aucune période ne dépasse ce qui reste à amortir : avec des exercices de durées
				// inégales, la dernière période pleine peut tomber avant que la durée soit épuisée.
				$amortization = min($amortization, round($segmentBase - $segmentCumulated, 2));

			}

			if($eAsset['resumeDate'] === NULL or $eFinancialYear['endDate'] >= $eAsset['resumeDate']) {

				// Cumul arrondi à chaque pas : sommer des flottants laisse un epsilon qui empêche la
				// comparaison de fin de plan de se déclencher. Les dotations étant déjà arrondies au
				// centime, l'arrondi du cumul ne perd rien.
				$amortizationCumulated = round($amortizationCumulated + $amortization, 2);
				$segmentCumulated = round($segmentCumulated + $amortization, 2);
				$isResumePending = FALSE;

				$table[] = [
					'year' => $i,
					'financialYear' => $eFinancialYear,
					'base' => $segmentBase,
					'rate' => $rate,
					'amortizationValue' => $amortization,
					'amortizationValueCumulated' => $amortizationCumulated,
					'endValue' => round($segmentBase - $segmentCumulated, 2),
				];

			}

			// On n'amortit pas + que ce qui reste sur le segment courant
			if(round($segmentBase - $segmentCumulated, 2) <= 0) {
				break;
			}

			$eFinancialYear = self::getNextFinancialYearForPlan($eFinancialYear, $cFinancialYearAll);

		}

		return $table;

	}

	/**
	 * Ce qu'une fiche reprise avait amorti avant d'entrer dans le logiciel, sur le plan demandé. Le
	 * plan fiscal y ajoute le solde du dérogatoire, que l'ancien outil avait déduit en plus, et en retire
	 * l'excédent comptable réintégré et pas encore déduit, que l'impôt n'a pas admis (BOI-BIC-AMT-10-40-10 § 40) :
	 * le plan le déduit ensuite, à mesure que le fiscal rattrape le comptable (getReintegratedDeducted()).
	 */
	private static function getResumedAmortization(Asset $eAsset, string $type): float {

		if($type === 'economic') {
			return $eAsset['economicAmortization'];
		}

		$eAsset->expects(['reintegratedAmortization']);

		$resumed = round($eAsset['economicAmortization'] - $eAsset['reintegratedAmortization'], 2);

		if($eAsset['isExcess']) {

			$eAsset->expects(['excessAmortization', 'excessRecovery']);

			$resumed = round($resumed + $eAsset['excessAmortization'] - $eAsset['excessRecovery'], 2);

			// Une fiche reprise sans le dérogatoire de sa résiduelle a déduit moins que le linéaire minimum sur le
			// prix de revient. La part manquante est perdue (article 39 B du CGI) : elle ne s'ajoute ni aux annuités
			// suivantes ni à la période de solde (BOI-BIC-AMT-10-50-40 § 190). Le plan fiscal repart donc du
			// linéaire théorique, qui vaut aussi le réputé des années au micro-BA (article 38 sexdecies L de
			// l'annexe III au CGI).
			if($eAsset->isResidualOnlyDivergence()) {
				$resumed = max($resumed, self::getTheoreticalAmortizationBefore($eAsset, $eAsset['resumeDate'], 'fiscal'));
			}

		}

		return $resumed;

	}

	private static function getLinearRate(float $duration): float {

		if($duration === 0.0) {
			return 100;
		}

		return 100 / $duration;

	}

	private static function getDegressiveCoefficient(int $duration): float {

		if($duration === 3 or $duration === 4) {

			$degressiveCoefficient = 1.25;

		} else if($duration === 5 or $duration === 6) {

			$degressiveCoefficient = 1.75;

		} else {

			$degressiveCoefficient = 2.25;

		}

		return $degressiveCoefficient;

	}

	private static function computeDegressiveTable(Asset $eAsset, string $type): array {

		$cFinancialYearAll = \financialYear\FinancialYearLib::getAll();

		// Le plan se découpe en segments, comme en linéaire : une révision ouvre un segment dont le
		// taux se recalcule sur la durée révisée. Le dégressif n'a pas besoin d'une base de segment,
		// son annuité se calcule déjà sur la valeur nette restante — seule la durée change.
		$cRevision = $eAsset['cRevision'];

		// La durée du premier segment est celle d'avant la première révision : un exercice clos garde
		// le taux qui a réellement servi.
		// La durée d'origine du plan se lit sur la première révision qui en porte une : une
		// dépréciation intercalée avant un changement de durée n'en porte pas de nouvelle, et
		// s'arrêter à la première révision venue ferait repartir le plan sur la durée courante.
		$eRevisionFirst = $cRevision->find(fn($e) => $e['durationOld'] !== NULL, limit: 1, default: new Revision());

		// Le coefficient dégressif se lit sur une durée en années entières, c'est le barème fiscal.
		// La durée elle-même reste en mois : round($duration / 12) perdait deux mois sur une durée
		// de 94, et le plan s'arrêtait avant d'avoir tout amorti.
		$durationInMonths = ($eRevisionFirst['durationOld'] ?? $eAsset[$type.'Duration']);

		$durationInYears = $durationInMonths / 12;

		$baseLinearRate = self::getLinearRate($durationInYears);
		$degressiveCoefficient = self::getDegressiveCoefficient((int)round($durationInYears));

		$table = [];

		// Le plan d'une fiche reprise se rejoue depuis l'acquisition, dont dépendent le taux et la
		// durée restante, mais ses annuités d'avant la reprise ne s'ajoutent pas à ce que l'ancien
		// outil avait amorti : ce cumul les remplace au premier exercice qui suit la reprise. Cet
		// exercice est atteint même après la fin nominale du plan, où le taux linéaire sur la durée
		// restante vaut 100 % et solde le reste.
		$amortizationCumulated = 0;
		$isResumePending = ($eAsset['resumeDate'] !== NULL);

		// Le dégressif part du 1er jour du mois d'ACQUISITION (le prorata compte déjà depuis ce
		// mois-là) : quand la mise en service tombe sur un exercice ultérieur, le plan s'ouvre sur
		// l'exercice de l'acquisition, sans quoi ce premier exercice perdait son mois de dotation et
		// le suivant recevait plus de douze mois d'annuité. Le linéaire, lui, part bien de la mise
		// en service.
		$departureDate = ($eAsset['acquisitionDate'] ?? NULL) !== NULL
			? mb_substr($eAsset['acquisitionDate'], 0, 8).'01'
			: $eAsset['startDate'];

		$eFinancialYear = self::findFirstFinancialYearForAsset($eAsset, $cFinancialYearAll, $departureDate);

		$amortizableBase = AssetLib::getAmortizableBase($eAsset, $type);

		// Une dépréciation abaisse la valeur nette sans être un amortissement : elle vit au 29x, pas
		// au 28x. La retrancher du cumul d'amortissement fausserait la colonne de cumul et l'écriture
		// de clôture qui s'en sert — d'où un compteur séparé, retranché partout où l'on calcule la
		// valeur nette.
		$depreciationApplied = 0.0;

		$lastIndex = (int)ceil($durationInYears);

		for($i = 0; $i < $lastIndex or $isResumePending; $i++) {

			if($i !== 0) {

				// Les exercices réels de la structure, comme en linéaire : avancer d'un an sur les
				// dates de l'exercice précédent faisait perdre les dotations dès qu'un exercice ne
				// faisait pas douze mois, sans le moindre message.
				$eFinancialYear = self::getNextFinancialYearForPlan($eFinancialYear, $cFinancialYearAll);

			}

			if($isResumePending and $eFinancialYear['endDate'] >= $eAsset['resumeDate']) {
				$amortizationCumulated = self::getResumedAmortization($eAsset, $type);
				$isResumePending = FALSE;
			}

			// Une révision datée dans cet exercice change la durée : le taux dégressif se recalcule
			// sur la durée totale révisée — coefficient compris, le barème en dépend — et la bascule
			// vers le linéaire se mesure désormais sur les mois qui restent réellement à courir.
			$cRevisionYear = RevisionLib::getByFinancialYear($cRevision, $eFinancialYear);

			// Une dépréciation datée dans cet exercice ramène la valeur nette à la base décidée.
			// Le plan fiscal, lui, n'en tient pas compte : sa base reste celle d'origine.
			$eRevisionDepreciation = ($type === 'economic')
				? $cRevisionYear->find(fn($e) => $e['type'] === Revision::DEPRECIATION, limit: 1, default: new Revision())
				: new Revision();

			if($eRevisionDepreciation->notEmpty()) {

				// Jamais négatif : une base enregistrée au-dessus de la valeur nette du plan — donnée
				// incohérente, jamais produite par DepreciationLib qui la calcule sur ce même plan —
				// ferait REMONTER la valeur du bien, ce qu'aucune dépréciation ne fait.
				$depreciationApplied = max(0.0, round($amortizableBase - $amortizationCumulated - (float)$eRevisionDepreciation['amortizableBase'], 2));

			}

			$eRevision = RevisionLib::getForDuration($cRevisionYear);

			if($eRevision->notEmpty() and $eRevision['durationNew'] !== NULL) {

				$monthsRemaining = RevisionLib::getMonthsRemaining($eAsset, $eRevision, $cRevision);

				$durationRevisedInYears = (int)$eRevision['durationNew'] / 12;
				$baseLinearRate = self::getLinearRate($durationRevisedInYears);
				$degressiveCoefficient = self::getDegressiveCoefficient((int)round($durationRevisedInYears));

				// Exprimée depuis l'origine du plan, pour que la bascule 1/(durée - i) continue de
				// compter les années restantes sans changer de repère.
				$durationInYears = $i + $monthsRemaining / 12;
				$lastIndex = $i + (int)ceil($monthsRemaining / 12);

			}

			$linearRate = round(1 / max(1, $durationInYears - $i) * 100, 2);
			$degressiveRate = round($baseLinearRate * $degressiveCoefficient, 2);

			$rate = round(max($linearRate, $degressiveRate), 2);

			// Compté jusqu'au lendemain de la clôture, comme en linéaire : d'une date de début à une
			// date de fin, getMonthsBetweenTwoDates rend 11 mois et 29 jours pour un exercice de mars
			// à février, et tronque à 11.
			$monthsInFinancialYear = self::getMonthsBetweenTwoDates(
				$eFinancialYear['startDate'],
				date('Y-m-d', strtotime($eFinancialYear['endDate'].' + 1 DAY'))
			);

			// Une dotation déjà enregistrée pour cet exercice fait foi : le plan montre ce qui est en
			// comptabilité, pas ce que la théorie prévoyait. Sans quoi modifier une fiche déjà dotée
			// réécrirait ses exercices clos avec des montants que le journal contredit.
			$amortization = NULL;

			if($type === 'economic' and isset($eAsset['cAmortization'])) {

				$eAmortizationExisting = $eAsset['cAmortization']->find(
					fn($e) => $e['date'] === $eFinancialYear['endDate'] and $e['type'] === Amortization::ECONOMIC,
					limit: 1,
					default: new Amortization()
				);

				if($eAmortizationExisting->notEmpty()) {
					$amortization = (float)$eAmortizationExisting['amount'];
				}

			}

			if($amortization === NULL) {

				if($i === 0 and self::isResumedIn($eAsset, $eFinancialYear)) {

					// La part conservée d'une cession partielle dans l'exercice d'acquisition : son cumul
					// repris, arrêté au mois qui précède la cession, appartient tout entier à cet exercice.
					// Elle reçoit le reste de sa quote-part de l'annuité, sans quoi le prorata depuis
					// l'acquisition comptait une seconde fois les mois déjà repris.
					$amortization = round($amortizableBase * ($rate / 100) * AmortizationLib::computeProrataTemporis($eFinancialYear, $eAsset, $type) - $amortizationCumulated, 2);

				} else if($i === 0) {

					$amortization = round($amortizableBase * ($rate / 100) * AmortizationLib::computeProrataTemporis($eFinancialYear, $eAsset, $type), 2);

				} else {

					// Une annuité couvre douze mois : un exercice plus court ou plus long est proratisé.
					$amortization = round(($amortizableBase - $amortizationCumulated - $depreciationApplied) * $rate / 100 * $monthsInFinancialYear / self::MONTHS_IN_YEAR, 2);

				}

				// Aucune période ne dépasse ce qui reste à amortir.
				$amortization = min($amortization, round($amortizableBase - $amortizationCumulated - $depreciationApplied, 2));

			}

			$base = round($amortizableBase - $amortizationCumulated - $depreciationApplied, 2);
			$amortizationCumulated = round($amortizationCumulated + $amortization, 2);

			if($eAsset['resumeDate'] === NULL or $eFinancialYear['endDate'] >= $eAsset['resumeDate']) {

				$table[] = [
					'year' => $i + 1,
					'financialYear' => $eFinancialYear,
					'base' => $base,
					'linearRate' => $linearRate,
					'degressiveRate' => $degressiveRate,
					'rate' => $rate,
					'amortizationValue' => $amortization,
					'amortizationValueCumulated' => round($amortizationCumulated, 2),
					'endValue' => round($amortizableBase - $amortizationCumulated - $depreciationApplied, 2),
				];

			}

			// Le plan s'arrête dès que la base est soldée : avec des exercices de durées inégales, la
			// dernière période peut tomber avant que la durée nominale soit épuisée.
			if(round($amortizableBase - $amortizationCumulated - $depreciationApplied, 2) <= 0 and $isResumePending === FALSE) {
				break;
			}

		}

		return $table;

	}

	/** La dotation qu'un plan porte pour cet exercice, nulle s'il n'en porte aucune. */
	public static function getPeriodAmortization(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear): float {

		return self::getTableAmortization(self::computeTable($eAsset), $eFinancialYear);

	}

	private static function getTableAmortization(array $table, \financialYear\FinancialYear $eFinancialYear): float {

		foreach($table as $period) {

			if(
				$period['financialYear']['startDate'] === $eFinancialYear['startDate']
				and $period['financialYear']['endDate'] === $eFinancialYear['endDate']
			) {
				return (float)$period['amortizationValue'];
			}

		}

		return 0.0;

	}

	/**
	 * L'amortissement économique d'un bien depuis son début jusqu'à une date, cumul repris à l'entrée dans l'outil
	 * compris. `$table` est son plan (`computeTable()`). Un exercice passé ne compte que pour sa dotation enregistrée
	 * (`isAmortizationMissing()`).
	 *
	 * La part conservée d'une cession partielle porte un cumul repris à la date de la cession. Avant elle, son cumul est
	 * sa part de celui du bien entier.
	 */
	public static function getCumulatedAmortization(Asset $eAsset, array $table, string $date): float {

		if($eAsset['resumeDate'] !== NULL and $eAsset['resumeDate'] > $date and $eAsset['splitFrom']->notEmpty()) {

			$eAssetOrigin = AssetLib::getById($eAsset['splitFrom']['id']);

			if($eAssetOrigin->notEmpty() and (float)$eAssetOrigin['value'] > 0) {
				return self::getCumulatedAmortization($eAssetOrigin, self::computeTable($eAssetOrigin), $date) * (float)$eAsset['value'] / (float)$eAssetOrigin['value'];
			}

		}

		$cumulated = $eAsset['resumeDate'] !== NULL ? (float)$eAsset['economicAmortization'] : 0.0;

		foreach($table as $period) {
			if(
				$period['financialYear']['endDate'] <= $date and
				self::isAmortizationMissing($eAsset, $period) === FALSE
			) {
				$cumulated += (float)$period['amortizationValue'];
			}
		}

		return round($cumulated, 2);

	}

	/**
	 * Un exercice passé du plan dont la dotation n'a jamais été enregistrée : la fiche a été saisie tard, ou l'exercice
	 * n'en portait pas. Une subvention suit la dotation pratiquée (CGI, art. 42 septies, 1) et le rythme de
	 * l'amortissement du bien (PCG, art. 312-1) : elle ne reprend pas la part d'une annuité que les comptes n'ont pas
	 * passée.
	 */
	private static function isAmortizationMissing(Asset $eAsset, array $period): bool {

		return (
			self::isPast($period['financialYear']) and
			$eAsset['cAmortization']->find(fn($e) => (
				$e['date'] >= $period['financialYear']['startDate'] and
				$e['date'] <= $period['financialYear']['endDate'] and
				$e['type'] === Amortization::ECONOMIC
			))->empty()
		);

	}

	/** Les annuités passées d'un bien que les comptes n'ont pas enregistrées (`isAmortizationMissing()`). */
	public static function getMissingAmortization(Asset $eAsset, array $table): float {

		$missing = 0.0;

		foreach($table as $period) {
			if(self::isAmortizationMissing($eAsset, $period)) {
				$missing += (float)$period['amortizationValue'];
			}
		}

		return $missing;

	}

	/** Un exercice du plan qu'aucune clôture ne fera plus : clos, ou fabriqué avant un exercice de la structure. */
	private static function isPast(\financialYear\FinancialYear $eFinancialYear): bool {

		if($eFinancialYear->exists()) {
			return $eFinancialYear->isClosed();
		}

		// Le plan recompose son premier exercice d'après ses dates : le statut se lit sur l'exercice de la structure
		$cFinancialYear = \financialYear\FinancialYearLib::getAll();
		$eFinancialYearReal = $cFinancialYear->find(fn($e) => $e['startDate'] === $eFinancialYear['startDate'], limit: 1, default: new \financialYear\FinancialYear());

		if($eFinancialYearReal->notEmpty()) {
			return $eFinancialYearReal->isClosed();
		}

		return $cFinancialYear->find(fn($e) => $e['startDate'] > $eFinancialYear['endDate'])->notEmpty();

	}

	/** Un bien financé par la subvention a une annuité passée sans dotation enregistrée. */
	public static function hasAmortizationMissing(Asset $eGrant): bool {

		foreach(AllocationLib::getByGrant($eGrant) as $eAllocation) {

			$eAsset = AssetLib::getById($eAllocation['asset']['id']);

			if($eAsset->empty() or $eAllocation->isSettled()) {
				continue;
			}

			foreach(self::computeTable($eAsset) as $period) {
				if($period['amortizationValue'] > 0 and self::isAmortizationMissing($eAsset, $period)) {
					return TRUE;
				}
			}

		}

		return FALSE;

	}

	/**
	 * La simulation des dotations aux amortissements, sur $number exercices à partir de
	 * $eFinancialYearFirst, pour les immobilisations à l'actif à $inPlaceAt. C'est le seul calcul de
	 * cette simulation : l'écran des immobilisations la demande depuis l'exercice sélectionné, la
	 * page 6 du dossier de gestion depuis l'exercice qui suit celui qu'elle présente.
	 *
	 * Chaque montant est celui du plan de la fiche (`computeTable()`), où la dotation enregistrée
	 * remplace l'annuité : le passé fait foi. Le dérogatoire n'y est pas, c'est une provision
	 * réglementée et non un amortissement (PCG art. 214-8). La première période peut être fabriquée par
	 * `getNextFinancialYearForPlan()` : seuls ses dates et son régime sont lus.
	 *
	 * `isBeforeResume` dit qu'une fiche a été reprise après l'ouverture de la première période. Le
	 * cumul repris est un bloc sans répartition par exercice, la dotation de cette période est donc
	 * incomplète, alors que les suivantes sont justes et restent calculées : c'est l'appelant qui
	 * décide quoi en montrer. Une fiche née d'une scission n'y compte pas, sa `resumeDate` étant la
	 * date de la cession partielle.
	 *
	 * La tenue n'est pas lue ici : au livre des recettes, aucune dotation ne s'enregistre, et c'est
	 * à l'appelant de ne pas demander la simulation (`hasProjection()`). Le régime fiscal de chaque
	 * période l'est, pour `hasExcess` (`Asset::isExcessRecoveryIn()`).
	 *
	 * @return array Les clés `periods` (les exercices, dans l'ordre), `accounts` (par numéro de
	 *         compte : `accountLabel`, `accountDescription`, `amounts` par période, `cAsset` dont
	 *         chaque fiche porte ses montants en `projection`), `totals` par période, `hasExcess`,
	 *         `isBeforeResume` et `resumeDate`.
	 */
	public static function getProjection(\financialYear\FinancialYear $eFinancialYearFirst, int $number, string $inPlaceAt): array {

		$periods = self::getProjectionPeriods($eFinancialYearFirst, $number);
		$zero = array_fill(0, $number, 0.0);

		$projection = [
			'periods' => $periods,
			'accounts' => [],
			'totals' => $zero,
			'hasExcess' => FALSE,
			'isBeforeResume' => FALSE,
			'resumeDate' => NULL,
		];

		$resumeDates = [];

		foreach(AssetLib::getProjectionAssets($eFinancialYearFirst, $inPlaceAt) as $eAsset) {

			if(
				$eAsset['splitFrom']->empty() and
				$eAsset['resumeDate'] !== NULL and
				$eAsset['resumeDate'] > $eFinancialYearFirst['startDate']
			) {
				$resumeDates[] = $eAsset['resumeDate'];
			}

			$amounts = self::getProjectionAmounts($eAsset, $periods);

			// Une dépréciation ou un cumul repris peut éteindre un plan avant sa fin nominale
			if(array_filter($amounts) === []) {
				continue;
			}

			$eAsset['projection'] = $amounts;

			$accountLabel = $eAsset['accountLabel'];

			$projection['accounts'][$accountLabel] ??= [
				'accountLabel' => $accountLabel,
				'accountDescription' => $eAsset['account?']()->fetch()['description'],
				'amounts' => $zero,
				'cAsset' => new \Collection(),
			];

			$projection['accounts'][$accountLabel]['cAsset'][$eAsset['id']] = $eAsset;

			foreach($amounts as $index => $amount) {
				$projection['accounts'][$accountLabel]['amounts'][$index] = round($projection['accounts'][$accountLabel]['amounts'][$index] + $amount, 2);
				$projection['totals'][$index] = round($projection['totals'][$index] + $amount, 2);
			}

			if(array_filter($periods, fn(\financialYear\FinancialYear $eFinancialYear) => $eAsset->isExcessRecoveryIn($eFinancialYear)) !== []) {
				$projection['hasExcess'] = TRUE;
			}

		}

		if($resumeDates !== []) {
			$projection['isBeforeResume'] = TRUE;
			$projection['resumeDate'] = max($resumeDates);
		}

		ksort($projection['accounts'], SORT_STRING);

		return $projection;

	}

	/**
	 * Les périodes de la simulation : $eFinancialYearFirst, puis les exercices qui le suivent,
	 * fabriqués par `getNextFinancialYearForPlan()` au-delà de ceux qui existent.
	 */
	private static function getProjectionPeriods(\financialYear\FinancialYear $eFinancialYearFirst, int $number): array {

		$cFinancialYear = \financialYear\FinancialYearLib::getAll();

		$periods = [$eFinancialYearFirst];

		for($index = 1; $index < $number; $index++) {
			$periods[] = self::getNextFinancialYearForPlan($periods[$index - 1], $cFinancialYear);
		}

		return $periods;

	}

	/**
	 * Les dotations d'une fiche sur les périodes de la simulation, dans leur ordre, lues sur son
	 * plan (`computeTable()`). Une période que le plan ne couvre pas vaut zéro.
	 */
	private static function getProjectionAmounts(Asset $eAsset, array $periods): array {

		$starts = array_map(fn(\financialYear\FinancialYear $eFinancialYear) => $eFinancialYear['startDate'], $periods);
		$amounts = array_fill(0, count($periods), 0.0);

		foreach(self::computeTable($eAsset) as $period) {

			$index = array_search($period['financialYear']['startDate'], $starts, TRUE);

			if($index !== FALSE) {
				$amounts[$index] = round($amounts[$index] + $period['amortizationValue'], 2);
			}

		}

		return $amounts;

	}

	/**
	 * Y a-t-il une simulation des amortissements à montrer sur l'exercice : l'entrée du menu se
	 * décide à chaque affichage des écrans des immobilisations. Au livre des recettes, aucune
	 * dotation ne s'enregistre. Ailleurs, la réponse est celle de la simulation, sur les mêmes fiches
	 * et par le même calcul, parce qu'une dépréciation ou un cumul repris peut éteindre un plan avant
	 * sa fin nominale et que seul le plan le dit. Le calcul s'arrête à la première fiche qui dote.
	 */
	public static function hasProjection(\financialYear\FinancialYear $eFinancialYear): bool {

		if($eFinancialYear->isCashReceipts()) {
			return FALSE;
		}

		$periods = self::getProjectionPeriods($eFinancialYear, self::PROJECTION_FINANCIAL_YEARS);

		foreach(AssetLib::getProjectionAssets($eFinancialYear, $eFinancialYear['endDate']) as $eAsset) {

			if(array_filter(self::getProjectionAmounts($eAsset, $periods)) !== []) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/**
	 * Le premier exercice que la simulation peut prendre en entier après une reprise du $resumeDate :
	 * celui de la reprise, ou le suivant quand elle tombe en cours d'exercice, qui laisse celui-là
	 * incomplet à son tour. Un élément vide quand aucun exercice ne convient.
	 */
	public static function getFinancialYearResume(string $resumeDate): \financialYear\FinancialYear {

		$eFinancialYear = \financialYear\FinancialYearLib::getFinancialYearForDate($resumeDate, \financialYear\FinancialYearLib::getAll());

		if(
			$eFinancialYear->notEmpty() and
			$eFinancialYear['startDate'] < $resumeDate
		) {
			return \financialYear\FinancialYearLib::getNextFinancialYear($eFinancialYear);
		}

		return $eFinancialYear;

	}

	/**
	 * La quote-part d'une subvention à virer au résultat sur l'exercice.
	 *
	 * Sans affectation, elle suit la durée saisie sur sa fiche — c'est le comportement d'origine, et
	 * il couvre les subventions qui ne financent aucun bien : DJA, aide à l'installation, étude.
	 *
	 * Avec des affectations, chacune suit l'amortissement du bien qu'elle finance, au prorata de ce qu'elle y a mis
	 * (`AllocationLib::computeQuoteParts()`). La part non affectée garde la durée de la fiche, une subvention pouvant
	 * n'être rattachée qu'en partie.
	 *
	 * C'est le montant de son plan (`computeGrantTable()`) : l'aperçu d'un exercice compte ce que la clôture du précédent,
	 * encore ouvert, reprendra, et un exercice clos rend ce que sa clôture a enregistré.
	 */
	public static function computeGrantQuotePart(Asset $eGrant, \financialYear\FinancialYear $eFinancialYear): float {

		return round(self::getTableAmortization(self::computeGrantTable($eGrant), $eFinancialYear), 2);

	}

	/**
	 * La subvention sans ses reprises enregistrées, pour lire les annuités de sa seule fiche. Son plan se recale sur ce
	 * qui est enregistré, et ce qui l'est comprend les reprises des biens financés, que la part non affectée n'a pas à
	 * suivre.
	 */
	private static function getWithoutRecorded(Asset $eGrant): Asset {

		$eAssetGrant = clone $eGrant;
		$eAssetGrant['cAmortization'] = new \Collection();

		return $eAssetGrant;

	}

	/**
	 * Le plan d'une subvention tel que la fiche et la clôture le montrent : celui de sa fiche si elle ne finance
	 * aucun bien, sinon les quotes-parts que `computeGrantQuotePart()` reprendra d'exercice en exercice, au rythme
	 * des biens financés. Le plan de la fiche seul annoncerait une reprise que la clôture n'écrit pas.
	 *
	 * Une reprise enregistrée par une clôture fait foi pour son exercice, comme dans `computeTable()`. Celle d'une cession
	 * n'en tient pas lieu, même datée du dernier jour : elle solde le bien sorti, et la clôture reprend encore les
	 * autres (`AllocationLib::getClosingRecoveries()`). Les exercices suivants repartent de ce que les affectations ont
	 * rendu et de ce qui reste à reprendre sur la subvention.
	 *
	 * Le `catchUp` d'une ligne est la part qui vient des amortissements pratiqués avant l'exercice et qu'aucune clôture
	 * n'aura reprise : la subvention est arrivée après le début de l'amortissement, ou une clôture passée en a repris
	 * moins. `NULL` quand il n'y en a pas, un écart de moins d'un euro n'étant que l'arrondi des reprises passées.
	 */
	public static function computeGrantTable(Asset $eGrant): array {

		$cAllocation = AllocationLib::getByGrant($eGrant);

		if($cAllocation->empty()) {
			return array_map(fn(array $period) => $period + ['catchUp' => NULL], self::computeTable($eGrant));
		}

		$periods = [];

		foreach(self::computeTable(self::getWithoutRecorded($eGrant)) as $period) {
			$periods[$period['financialYear']['startDate']] = [
				'financialYear' => $period['financialYear'],
				'grant' => (float)$period['amortizationValue'],
				'rate' => $period['rate'],
			];
		}

		$assets = AllocationLib::getAssets($eGrant, $cAllocation);

		foreach($assets as ['table' => $tableAsset]) {

			foreach($tableAsset as $period) {

				$start = $period['financialYear']['startDate'];

				$periods[$start] ??= [
					'financialYear' => $period['financialYear'],
					'grant' => 0.0,
					'rate' => NULL,
				];

				// Le taux affiché est celui du bien dont la subvention suit le rythme
				$periods[$start]['rate'] ??= $period['rate'];

			}

		}

		// Une clôture reprend ce qui reste sur un exercice que ni la fiche ni les biens ne couvrent plus
		foreach(\financialYear\FinancialYearLib::getAll() as $eFinancialYear) {

			if($eGrant['endedDate'] === NULL or $eGrant['endedDate'] >= $eFinancialYear['startDate']) {
				$periods[$eFinancialYear['startDate']] ??= [
					'financialYear' => $eFinancialYear,
					'grant' => 0.0,
					'rate' => NULL,
				];
			}

		}

		ksort($periods);

		// Une subvention ne se reprend jamais au-delà de ce qu'elle vaut : les rythmes des biens n'ont aucune raison de
		// tomber juste sur son solde
		$remaining = max(0.0, (float)$eGrant['value'] - $eGrant->sumAmortizations());
		$base = AssetLib::getAmortizableBase($eGrant, 'economic');

		$recovered = AllocationLib::getRecovered($cAllocation);
		$unallocatedBalance = AllocationLib::getUnallocatedBalance($eGrant, $cAllocation);

		$grantTable = [];
		// Le cumul repris avant l'entrée dans l'outil compte dans ce qui reste à reprendre, comme dans `sumAmortizations()`
		$cumulated = ($eGrant['resumeDate'] !== NULL) ? (float)$eGrant['economicAmortization'] : 0.0;
		$closings = AllocationLib::getClosingRecoveries($eGrant);

		foreach($periods as $start => $period) {

			$catchUp = NULL;

			if(array_key_exists($period['financialYear']['endDate'], $closings)) {

				$amortization = $closings[$period['financialYear']['endDate']];

			} else if(
				self::isPast($period['financialYear']) or
				$period['financialYear']['endDate'] < $eGrant['startDate']
			) {

				// Un exercice passé ne reprend plus rien, et un exercice fini avant la subvention n'a rien eu à reprendre :
				// seule une reprise enregistrée s'y affiche, et les affectations n'ont rien rendu de plus
				continue;

			} else {

				$late = min($remaining, array_sum(AllocationLib::computeQuoteParts(
					$cAllocation,
					AllocationLib::getDue($assets, date('Y-m-d', strtotime($period['financialYear']['startDate'].' -1 day'))),
					$recovered
				)));

				if($late >= 1) {
					$catchUp = round($late, 2);
				}

				$amortization = 0.0;

				foreach(AllocationLib::computeQuoteParts($cAllocation, AllocationLib::getDue($assets, $period['financialYear']['endDate']), $recovered) as $allocationId => $quotePart) {

					$recovered[$allocationId] = round($recovered[$allocationId] + $quotePart, 2);
					$amortization += $quotePart;

				}

				// Ce qui reste de la part libre est réparti sur les annuités de la fiche encore à venir, qui ne donnent que le
				// rythme : une révision de la durée repart d'une base où les reprises des biens comptent aussi
				$grantLeft = array_sum(array_map(
					fn(array $periodNext) => $periodNext['financialYear']['startDate'] >= $start ? $periodNext['grant'] : 0.0,
					$periods
				));

				if($period['grant'] > 0) {

					$quotePartUnallocated = round($unallocatedBalance * $period['grant'] / $grantLeft, 2);
					$unallocatedBalance = round($unallocatedBalance - $quotePartUnallocated, 2);
					$amortization += $quotePartUnallocated;

				}

				$amortization = round(min($amortization, $remaining), 2);
				$remaining = round($remaining - $amortization, 2);

			}

			if($amortization <= 0) {
				continue;
			}

			$cumulated = round($cumulated + $amortization, 2);

			$grantTable[] = [
				'year' => count($grantTable),
				'financialYear' => $period['financialYear'],
				'base' => $base,
				'rate' => $period['rate'],
				'amortizationValue' => $amortization,
				'catchUp' => $catchUp,
				'amortizationValueCumulated' => $cumulated,
				'endValue' => round($base - $cumulated, 2),
			];

		}

		return $grantTable;

	}

	public static function amortizeGrant(\financialYear\FinancialYear $eFinancialYear, Asset $eAsset, bool $simulate): \Collection {

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_ASSETS);

		$grantDebitClass = \account\AccountSetting::INVESTMENT_GRANT_AMORTIZATION_CLASS;
		$amortizationChargeClass = \account\AccountSetting::INVESTMENT_GRANT_TO_RESULT_CLASS;

		$eJournalCode = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD_BILAN);

		$cOperation = new \Collection();

		// La quote-part suit les biens financés quand il y en a, la durée de la fiche sinon.
		$eAsset['table'] = self::computeGrantTable($eAsset);
		$amortizationValue = round(self::getTableAmortization($eAsset['table'], $eFinancialYear), 2);

		$eAccountGrantDebit = \account\AccountLib::askByClass($grantDebitClass);

		if($amortizationValue === 0.0) {
			return self::settleGrantRecovered($eFinancialYear, $eAsset, $eAccountGrantDebit, $hash, $eJournalCode, $simulate);
		}

		// Étape 1 : On débite 139
		$values = [
			'accountNumber' => $eAccountGrantDebit['class'],
			'accountLabel' => \account\AccountLabelLib::pad($eAccountGrantDebit['class']),
			'document' => new \financialYear\FinancialYearUi()->getTranslation('amortize', \financialYear\FinancialYearUi::getYear($eFinancialYear)),
			'date' => $eFinancialYear['endDate'],
			'paymentDate' => NULL, // OD : pas de règlement
			'description' => $eAccountGrantDebit['description'].' - '.$eAsset['description'],
			'amount' => $amortizationValue,
			'type' => \journal\OperationElement::DEBIT,
			'financialYear' => $eFinancialYear['id'],
			'hash' => $hash,
			'journalCode' => $eJournalCode['id'],
		];
		if($simulate) {
			$cOperation->append(new \journal\Operation($values));
		} else {
			$cOperation->append(\journal\OperationLib::createFromValues($values, eAsset: $eAsset, assetMode: \journal\OperationAsset::AMORTIZATION));
		}

		// Étape 2 : on crédite 747
		$eAccountGrantAmortization = \account\AccountLib::askByClass($amortizationChargeClass);
		$values = [
			'accountNumber' => $eAccountGrantAmortization['class'],
			'accountLabel' => \account\AccountLabelLib::pad($eAccountGrantAmortization['class']),
			'document' => new \financialYear\FinancialYearUi()->getTranslation('amortize', \financialYear\FinancialYearUi::getYear($eFinancialYear)),
			'date' => $eFinancialYear['endDate'],
			'paymentDate' => NULL, // OD : pas de règlement
			'description' => $eAccountGrantAmortization['description'].' - '.$eAsset['description'],
			'amount' => $amortizationValue,
			'type' => \journal\OperationElement::CREDIT,
			'financialYear' => $eFinancialYear['id'],
			'hash' => $hash,
			'journalCode' => $eJournalCode['id'],
		];
		if($simulate) {
			$cOperation->append(new \journal\Operation($values));
		} else {
			$cOperation->append(\journal\OperationLib::createFromValues($values, eAsset: $eAsset, assetMode: \journal\OperationAsset::AMORTIZATION));
		}

		if($simulate) {
			return $cOperation;
		}

		// Chaque affectation avance de sa part : c'est ce qui rend son solde exact, et non déduit de
		// la valeur nette du bien.
		AllocationLib::advance($eAsset, $eFinancialYear);

		// Étape 3 : on inscrit cet amortissement dans la base de données de la subvention
		$eAmortization = new Amortization([
			'asset' => $eAsset,
			'amount' => $amortizationValue,
			'type' => Amortization::ECONOMIC,
			'date' => $eFinancialYear['endDate'],
			'financialYear' => $eFinancialYear,
		]);
		Amortization::model()->insert($eAmortization);

		$valuesToUpdate = [
			'updatedAt' => new \Sql('NOW()'),
		];

		// Étape 4 : Si la sub est entièrement amortie, il faut débiter le compte d'origine (131 ou 138) et créditer 139 du montant total
		$amortizedTotalValue = round($amortizationValue + $eAsset->sumAmortizations(), 2);

		if(self::isGrantEnded($eAsset, $eFinancialYear, $amortizedTotalValue) and self::isGrantSettledBefore($eAsset, $eFinancialYear) === FALSE) {

			$valuesToUpdate['status'] = Asset::ENDED;

			$cOperation->mergeCollection(self::writeGrantSettlement($eFinancialYear, $eAsset, $eAccountGrantDebit, $hash, $eJournalCode, $simulate));

		}

		self::updateGrant($eAsset, $valuesToUpdate);

		return $cOperation;

	}

	/** La fiche d'une subvention après sa reprise de clôture, ou son solde. */
	private static function updateGrant(Asset $eAsset, array $values): void {

		Asset::model()->update($eAsset, $values);

	}

	/**
	 * Une subvention qu'une cession a reprise en entier, la dernière reprise de ses biens étant celle de leur sortie : la
	 * clôture n'a plus rien à reprendre, mais solde encore le 131 ou le 138 contre le 139 (PCG 1211-13), une fois. Une
	 * fiche reprise en entier hors d'une cession, celle d'un cabinet par exemple, n'est pas soldée ici : son solde a pu
	 * être passé dans une comptabilité que l'outil ne relie pas à la fiche.
	 */
	private static function settleGrantRecovered(\financialYear\FinancialYear $eFinancialYear, Asset $eAsset, \account\Account $eAccountGrantDebit, string $hash, \journal\JournalCode $eJournalCode, bool $simulate): \Collection {

		$lastRecovery = $eAsset['cAmortization']->find(fn($e) => $e['type'] === Amortization::ECONOMIC)->getColumn('date');
		$lastRecovery = ($lastRecovery === []) ? NULL : max($lastRecovery);

		// Une cession saisie dans l'exercice suivant avant cette clôture se solde à la clôture de son propre exercice
		if(
			$lastRecovery === NULL or
			$lastRecovery > $eFinancialYear['endDate'] or
			array_key_exists($lastRecovery, AllocationLib::getClosingRecoveries($eAsset)) or
			round($eAsset->sumAmortizations(), 2) < round((float)$eAsset['value'], 2) or
			self::isGrantSettled($eAsset, '<=', $eFinancialYear['endDate'])
		) {
			return new \Collection();
		}

		$cOperation = self::writeGrantSettlement($eFinancialYear, $eAsset, $eAccountGrantDebit, $hash, $eJournalCode, $simulate);

		if($simulate === FALSE) {
			self::updateGrant($eAsset, [
				'status' => Asset::ENDED,
				'updatedAt' => new \Sql('NOW()'),
			]);
		}

		return $cOperation;

	}

	/** Le solde du 131 ou du 138 d'une subvention contre le 139, à la clôture. */
	private static function writeGrantSettlement(\financialYear\FinancialYear $eFinancialYear, Asset $eAsset, \account\Account $eAccountGrantDebit, string $hash, \journal\JournalCode $eJournalCode, bool $simulate): \Collection {

		$cOperation = new \Collection();

		$values = [
			'accountNumber' => $eAsset['accountNumber'],
			'accountLabel' => $eAsset['accountLabel'],
			'document' => new \financialYear\FinancialYearUi()->getTranslation('amortize', \financialYear\FinancialYearUi::getYear($eFinancialYear)),
			'date' => $eFinancialYear['endDate'],
			'paymentDate' => NULL, // OD : pas de règlement
			'description' => $eAsset['description'],
			'amount' => $eAsset['value'],
			'type' => \journal\OperationElement::DEBIT,
			'financialYear' => $eFinancialYear['id'],
			'hash' => $hash,
			'journalCode' => $eJournalCode['id'],
		];
		if($simulate) {
			$cOperation->append(new \journal\Operation($values));
		} else {
			$cOperation->append(\journal\OperationLib::createFromValues($values, eAsset: $eAsset, assetMode: \journal\OperationAsset::AMORTIZATION));
		}

		$values = [
			'accountNumber' => $eAccountGrantDebit['class'],
			'accountLabel' => \account\AccountLabelLib::pad($eAccountGrantDebit['class']),
			'document' => new \financialYear\FinancialYearUi()->getTranslation('amortize', \financialYear\FinancialYearUi::getYear($eFinancialYear)),
			'date' => $eFinancialYear['endDate'],
			'paymentDate' => NULL, // OD : pas de règlement
			'description' => $eAccountGrantDebit['description'].' - '.$eAsset['description'],
			'amount' => $eAsset['value'],
			'type' => \journal\OperationElement::CREDIT,
			'financialYear' => $eFinancialYear['id'],
			'hash' => $hash,
			'journalCode' => $eJournalCode['id'],
		];
		if($simulate) {
			$cOperation->append(new \journal\Operation($values));
		} else {
			$cOperation->append(\journal\OperationLib::createFromValues($values, eAsset: $eAsset, assetMode: \journal\OperationAsset::AMORTIZATION));
		}

		return $cOperation;

	}

	/**
	 * Une subvention dont la reprise au résultat s'achève sur l'exercice : sa durée se termine, ou ce qui est
	 * repris atteint sa valeur. La clôture solde alors le 131 ou le 138 contre le 139 (PCG 1211-13).
	 */
	public static function isGrantEnded(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear, float $amortizedTotalValue): bool {
		return $eAsset['endDate'] <= $eFinancialYear['endDate'] or $amortizedTotalValue >= $eAsset['value'];
	}

	/**
	 * Le 131 ou le 138 d'une subvention a déjà été soldé contre le 139 sur un exercice antérieur. La fiche peut finir avant les biens
	 * qu'elle finance et continuer à être reprise : le solde, lui, ne s'écrit qu'une fois.
	 *
	 * Lu sur le journal : une fiche importée terminée porte le statut sans qu'aucun solde ait été écrit.
	 */
	public static function isGrantSettledBefore(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear): bool {
		return self::isGrantSettled($eAsset, '<', $eFinancialYear['startDate']);
	}

	private static function isGrantSettled(Asset $eAsset, string $operator, string $date): bool {

		return \journal\OperationAsset::model()
			->join(\journal\Operation::model(), 'm1.operation = m2.id')
			->where('m1.asset', $eAsset)
			->where('m1.mode', \journal\OperationAsset::AMORTIZATION)
			->where('m2.accountLabel', $eAsset['accountLabel'])
			->where('m2.type', \journal\Operation::DEBIT)
			->where('m2.date', $operator, $date)
			->exists();

	}

	/**
	 * L'aperçu des dotations que la clôture de l'exercice écrira. Une fiche déjà dotée sur l'exercice est sautée,
	 * comme la clôture la saute, sauf avec `$withAmortized` : le rejeu d'un exercice clos refait toutes ses
	 * dotations pour les comparer à celles qu'il porte.
	 */
	public static function simulate(\financialYear\FinancialYear $eFinancialYear, \Collection $cAsset, bool $withAmortized = FALSE): void {

		// L'écran de clôture calcule ensuite le plan de chaque fiche (`ClosingLib`), au livre des recettes aussi
		self::fillExcessOperations($cAsset);

		// L'aperçu de clôture doit annoncer ce qui sera écrit : au livre des recettes, rien.
		if($eFinancialYear->isCashReceipts()) {
			return;
		}

		$eJournalCode = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD_BILAN);

		// Même garde que la clôture (`AssetLib::amortizeAll()`)
		$amortizedIds = $withAmortized ? [] : self::getAmortizedIds($eFinancialYear);

		foreach($cAsset as &$eAsset) {

			$eAsset['operations'] = in_array($eAsset['id'], $amortizedIds)
				? new \Collection()
				: self::amortize($eFinancialYear, $eAsset, endDate: NULL, eJournalCode: $eJournalCode, simulate: TRUE);

			// La dotation aux dépréciations doit figurer dans l'aperçu de clôture au même titre que
			// celle aux amortissements : sans elle, l'utilisateur validerait une clôture dont le
			// montant annoncé ne correspond pas à ce qui sera écrit.
			$eAsset['operations']->mergeCollection(
				DepreciationLib::write($eFinancialYear, $eAsset, $eJournalCode, simulate: TRUE)
			);

		}

	}

	/**
	 * L'aperçu des reprises de subvention que la clôture de l'exercice écrira, avec la même garde et la même
	 * exception que `simulate()`.
	 */
	public static function simulateGrants(\financialYear\FinancialYear $eFinancialYear, \Collection $cAssetGrant, bool $withRecovered = FALSE): void {

		if($eFinancialYear->isCashReceipts()) {
			return;
		}

		// Même garde que la clôture (`AssetLib::amortizeAll()`). Une subvention dont la reprise de l'exercice est déjà
		// écrite, par une cession d'un exercice suivant, garde son plan, et la clôture n'en écrit rien : elle n'a pas de
		// période à annoncer (`closingPeriod`). Les autres reçoivent leur plan d'`amortizeGrant()`.
		foreach($cAssetGrant as &$eAsset) {

			$eAsset['isRecovered'] = ($withRecovered === FALSE and AllocationLib::hasClosingRecoveryIn($eAsset, $eFinancialYear));

			if($eAsset['isRecovered']) {
				$eAsset['table'] = self::computeGrantTable($eAsset);
				$eAsset['operations'] = new \Collection();
				$eAsset['closingPeriod'] = [];
			} else {
				$eAsset['operations'] = self::amortizeGrant($eFinancialYear, $eAsset, TRUE);
				$eAsset['closingPeriod'] = self::getPeriodOf($eAsset['table'], $eFinancialYear);
			}

		}

	}

	/**
	 * Les fiches déjà dotées sur l'exercice, par sa clôture ou par une cession d'un exercice suivant
	 * (`AssetLib::amortizeBeforeDisposal()`). Le type economic couvre les biens et les subventions.
	 */
	public static function getAmortizedIds(\financialYear\FinancialYear $eFinancialYear): array {

		return Amortization::model()
			->select(['asset'])
			->whereFinancialYear($eFinancialYear)
			->whereType(Amortization::ECONOMIC)
			->getColumn('asset')
			->getIds();

	}

	/**
	 * Amortit l'immobilisation sur l'exercice comptable dépendant de sa date d'acquisition / date de fin d'amortissement
	 * Crée une entrée "Dotation aux amortissements" (classe 6) au débit et une entrée "Amortissement" (classe 2) au crédit
	 *
	 */
	public static function amortize(\financialYear\FinancialYear $eFinancialYear, Asset $eAsset, ?string $endDate, \journal\JournalCode $eJournalCode, bool $simulate, \Collection $cOperationPending = new \Collection()): \Collection {

		if($eAsset['economicDuration'] === Asset::WITHOUT) {
			return new \Collection();
		}

		$cOperation = new \Collection();
		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_ASSETS);
		$eJournalCodeOD = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD);

		if($endDate === NULL) {

			$endDate = $eFinancialYear['endDate'];
			$isBilan = TRUE;
			$eAsset['table'] = self::computeTable($eAsset);
			// On récupère la période de l'amortissement concernée
			$currentPeriod = NULL;
			foreach($eAsset['table'] as $period) {
				if(
					$period['financialYear']['startDate'] === $eFinancialYear['startDate'] and
					$period['financialYear']['endDate'] === $eFinancialYear['endDate']
				) {
					$currentPeriod = $period;
					break;
				}
			}
			if($currentPeriod === NULL) {
				$amortizationEconomicValue = 0;
				$amortizationFiscalValue = 0;
				$depreciationTransfer = 0.0;
				$depreciationRelease = 0.0;
			} else {
				$amortizationEconomicValue = $period['amortizationValue'];
				$amortizationFiscalValue = $period['fiscalAmortizationValue'] ?? 0;
				$depreciationTransfer = $period['depreciationTransfer'];
				$depreciationRelease = $period['depreciationRelease'];
			}

		} else {

			// Cas où on sort l'immo manuellement (cassé, mise au rebus etc.)
			$isBilan = FALSE;
			$amortizationEconomicValue = self::computeAmortizationUntil($eAsset, $endDate, 'economic');
			$amortizationFiscalValue = self::computeAmortizationUntil($eAsset, $endDate, 'fiscal');

		}

		if($eAsset['endedDate'] !== NULL and $eAsset['endedDate'] < $endDate) {
			return new \Collection();
		}

		// Un plan soldé avant la sortie n'a pas de période de sortie : rien à transférer
		if($isBilan === FALSE) {

			$periodDisposal = self::getPeriodOf(self::computeTable($eAsset), $eFinancialYear);

			if($periodDisposal === []) {
				$depreciationTransfer = 0.0;
				$depreciationRelease = 0.0;
			} else {
				$depreciationTransfer = $periodDisposal['depreciationTransfer'];
				$depreciationRelease = $periodDisposal['depreciationRelease'];
			}

		}

		// Le fiscal se compare à l'amortissement comptable transfert compris (`getEconomicWithTransfer()`)
		$amortizationEconomicWithTransfer = round($amortizationEconomicValue + $depreciationTransfer, 2);

		$amortizationValue = $amortizationEconomicValue;
		$amortizationExcessValue = 0;
		$amortizationExcessRecoverValue = 0;

		// La dotation se lit dans la période, nulle au micro, où seule la reprise du 145 suit le plan (`Asset::isExcessRecoveryIn()`)
		if($eAsset->isExcessRecoveryIn($eFinancialYear)) {

			$amortizationExcessClass = \account\AccountSetting::EXCESS_AMORTIZATION_CLASS;
			$eAccountExcessAmortization = \account\AccountLib::askByClass($amortizationExcessClass);

			if($amortizationFiscalValue > $amortizationEconomicWithTransfer) { // Dotation

				// Une clôture écrit la dotation du plan, qui ne porte pas le 145 au-delà de l'avance du fiscal sur
				// l'économique (`computeTheoricTable()`), et une sortie celle de la période de sortie, bornée de même
				// (`computeTable()`) : la fiche, le panneau Céder et le journal disent la même dotation.
				if($isBilan) {
					$amortizationExcessValue = round($currentPeriod['excessDotation'], 2);
				} else {
					$amortizationExcessValue = round(self::getDisposalPeriod($eAsset, $eFinancialYear)['excessDotation'], 2);
				}

			} else if($amortizationEconomicWithTransfer > $amortizationFiscalValue) { // Reprise

				// Une clôture écrit la reprise du plan, bornée au solde du 145 de la fiche (`computeTheoricTable()`), pour
				// que le registre, la fiche et la liasse disent ce que le journal porte. Une sortie ne reprend que le 145
				// que la fiche porte à sa veille, écritures que la sortie vient de simuler avant elle comprises
				// (`getExcessAvailableOnDisposal()`).
				if($isBilan) {
					$amortizationExcessRecoverValue = round($currentPeriod['excessRecovery'], 2);
				} else {
					$amortizationExcessRecoverValue = min(
						$amortizationEconomicWithTransfer - $amortizationFiscalValue,
						max(0.0, self::getExcessBalance($eAsset, $cOperationPending, before: $endDate))
					);
				}

			}
		}

		// Le plan fiscal peut doter le 145 après la fin du plan comptable, quand sa durée est plus longue : l'annuité
		// comptable de la période est nulle, et le dérogatoire s'écrit seul. Une période sans annuité ni dérogatoire
		// n'écrit rien.
		$hasAmortization = (round((float)$amortizationValue, 2) !== 0.0);

		if(
			$hasAmortization === FALSE and
			$amortizationExcessValue <= 0 and
			$amortizationExcessRecoverValue <= 0 and
			$depreciationTransfer <= 0 and
			$depreciationRelease <= 0
		) {
			return new \Collection();
		}

		// Étape 1 : Dotation aux amortissements, on débite 6811XXXX
		if($eAsset->isIntangible()) {
			$amortizationChargeClass = \account\AccountSetting::INTANGIBLE_ASSETS_AMORTIZATION_CHARGE_CLASS;
		} else {
			$amortizationChargeClass = \account\AccountSetting::TANGIBLE_ASSETS_AMORTIZATION_CHARGE_CLASS;
		}

		$eAccountAmortizationCharge = \account\AccountLib::askByClass($amortizationChargeClass);
		$accountLabel = \account\AccountLabelLib::pad($amortizationChargeClass.mb_substr($eAsset['accountLabel'], 0, 3));

		$description = new AssetUi()->getTranslation($amortizationChargeClass).' '.$eAsset['description'];
		$values = [
			'accountNumber' => $eAccountAmortizationCharge['class'],
			'accountLabel' => $accountLabel,
			'document' => new \financialYear\FinancialYearUi()->getTranslation('amortize', \financialYear\FinancialYearUi::getYear($eFinancialYear)),
			'date' => $endDate,
			'paymentDate' => NULL, // OD : pas de règlement
			'description' => $description,
			'amount' => $amortizationValue,
			'type' => \journal\OperationElement::DEBIT,
			'financialYear' => $eFinancialYear['id'],
			'hash' => $hash,
			'journalCode' => $isBilan ? $eJournalCode['id'] : $eAccountAmortizationCharge['journalCode']['id'] ?? $eJournalCodeOD['id'],
		];

		if($hasAmortization) {
			if($simulate) {
				$cOperation->append(new \journal\Operation($values));
			} else {
				$cOperation->append(\journal\OperationLib::createFromValues($values, eAsset: $eAsset, assetMode: \journal\OperationAsset::AMORTIZATION));
			}
		}

		// Étape 1b : Amortissement dérogatoire, on débite 68725
		if($amortizationExcessValue > 0) {

			$eAccountExcessAmortizationCharge = self::getExcessAccount(\account\AccountSetting::EXCESS_AMORTIZATION_CHARGE_CLASS, $eFinancialYear, $simulate);
			$description = new AssetUi()->getTranslation(\account\AccountSetting::EXCESS_AMORTIZATION_CHARGE_CLASS).' '.$eAsset['description'];
			$values = [
				'accountNumber' => $eAccountExcessAmortizationCharge['class'],
				'accountLabel' => \account\AccountLabelLib::pad($eAccountExcessAmortizationCharge['class']),
				'document' => new \financialYear\FinancialYearUi()->getTranslation('amortize', \financialYear\FinancialYearUi::getYear($eFinancialYear)),
				'date' => $endDate,
				'paymentDate' => NULL, // OD : pas de règlement
				'description' => $description,
				'amount' => $amortizationExcessValue,
				'type' => \journal\OperationElement::DEBIT,
				'financialYear' => $eFinancialYear['id'],
				'hash' => $hash,
				'journalCode' => $isBilan ? $eJournalCode['id'] : $eAccountAmortizationCharge['journalCode']['id'] ?? $eJournalCodeOD['id'],
			];
			if($simulate) {
				$cOperation->append(new \journal\Operation($values));
			} else {
				$cOperation->append(\journal\OperationLib::createFromValues($values, eAsset: $eAsset, assetMode: \journal\OperationAsset::AMORTIZATION));
			}

			// Étape 1c : Reprise d'amortissement dérogatoire, on débite 145
		} else if($amortizationExcessRecoverValue > 0) {

			$description = new AssetUi()->getTranslation(\account\AccountSetting::EXCESS_AMORTIZATION_CLASS).' '.$eAsset['description'];
			$values = [
				'accountNumber' => $eAccountExcessAmortization['class'],
				'accountLabel' => \account\AccountLabelLib::pad($eAccountExcessAmortization['class']),
				'document' => new \financialYear\FinancialYearUi()->getTranslation('amortize', \financialYear\FinancialYearUi::getYear($eFinancialYear)),
				'date' => $endDate,
				'paymentDate' => NULL, // OD : pas de règlement
				'description' => $description,
				'amount' => $amortizationExcessRecoverValue,
				'type' => \journal\OperationElement::DEBIT,
				'financialYear' => $eFinancialYear['id'],
				'hash' => $hash,
				'journalCode' => $isBilan ? $eJournalCode['id'] : $eAccountExcessAmortization['journalCode']['id'] ?? $eJournalCodeOD['id'],
			];
			if($simulate) {
				$cOperation->append(new \journal\Operation($values));
			} else {
				$cOperation->append(\journal\OperationLib::createFromValues($values, eAsset: $eAsset, assetMode: \journal\OperationAsset::AMORTIZATION));
			}

		}

		// Étape 2 : Amortissement, on crédite 28XXXXXX
		$values = self::getAmortizationOperationValues($eFinancialYear, $eAsset, $endDate, $amortizationValue, $eJournalCode);
		$values['hash'] = $hash;

		if($isBilan) {

			$values['journalCode'] = $eJournalCode['id'];

		} else {

			$eAccount = $eAsset['account?']()->fetch();

			if($eAccount->notEmpty() and $eAccount['journalCode']->notEmpty()) {

				$values['journalCode'] = $eAccount['journalCode']['id'] ?? $eJournalCodeOD['id'];

			} else {

				$values['journalCode'] = $eJournalCodeOD['id'];

			}
		}

		if($hasAmortization) {
			if($simulate) {
				$cOperation->append(new \journal\Operation($values));
			} else {
				$cOperation->append(\journal\OperationLib::createFromValues($values, eAsset: $eAsset, assetMode: \journal\OperationAsset::AMORTIZATION));
			}
		}

		// Étape 2b : Amortissement dérogatoire, on crédite 145
		if($amortizationExcessValue > 0) {

			$eAccountExcessAmortization = \account\AccountLib::askByClass($amortizationExcessClass);
			$description = new AssetUi()->getTranslation($amortizationExcessClass).' '.$eAsset['description'];
			$values = [
				'accountNumber' => $eAccountExcessAmortization['class'],
				'accountLabel' => \account\AccountLabelLib::pad($eAccountExcessAmortization['class']),
				'document' => new \financialYear\FinancialYearUi()->getTranslation('amortize', \financialYear\FinancialYearUi::getYear($eFinancialYear)),
				'date' => $endDate,
				'paymentDate' => NULL, // OD : pas de règlement
				'description' => $description,
				'amount' => $amortizationExcessValue,
				'type' => \journal\OperationElement::CREDIT,
				'financialYear' => $eFinancialYear['id'],
				'hash' => $hash,
				'journalCode' => $isBilan ? $eJournalCode['id'] : $eAccountAmortizationCharge['journalCode']['id'] ?? $eJournalCodeOD['id'],
			];
			if($simulate) {
				$cOperation->append(new \journal\Operation($values));
			} else {
				$cOperation->append(\journal\OperationLib::createFromValues($values, eAsset: $eAsset, assetMode: \journal\OperationAsset::AMORTIZATION));
			}


		// Étape 2c : Reprise d'amortissement dérogatoire, on crédite 78725
		} else if($amortizationExcessRecoverValue > 0) {

			$eAccountExcessRecoveryAmortization = self::getExcessAccount(\account\AccountSetting::EXCESS_AMORTIZATION_RECOVERY_CLASS, $eFinancialYear, $simulate);
			$description = new AssetUi()->getTranslation(\account\AccountSetting::EXCESS_AMORTIZATION_RECOVERY_CLASS).' '.$eAsset['description'];
			$values = [
				'accountNumber' => $eAccountExcessRecoveryAmortization['class'],
				'accountLabel' => \account\AccountLabelLib::pad($eAccountExcessRecoveryAmortization['class']),
				'document' => new \financialYear\FinancialYearUi()->getTranslation('amortize', \financialYear\FinancialYearUi::getYear($eFinancialYear)),
				'date' => $endDate,
				'paymentDate' => NULL, // OD : pas de règlement
				'description' => $description,
				'amount' => $amortizationExcessRecoverValue,
				'type' => \journal\OperationElement::CREDIT,
				'financialYear' => $eFinancialYear['id'],
				'hash' => $hash,
				'journalCode' => $isBilan ? $eJournalCode['id'] : $eAccountExcessRecoveryAmortization['journalCode']['id'] ?? $eJournalCodeOD['id'],
			];
			if($simulate) {
				$cOperation->append(new \journal\Operation($values));
			} else {
				$cOperation->append(\journal\OperationLib::createFromValues($values, eAsset: $eAsset, assetMode: \journal\OperationAsset::AMORTIZATION));
			}

		}

		// Étape 2d : transfert du 29 au 28 et reprise de la part non déductible (`fillDepreciationMovements()`)
		$cOperation->mergeCollection(self::writeDepreciationMovements(
			$eFinancialYear, $eAsset, $endDate, $depreciationTransfer, $depreciationRelease,
			$isBilan ? $eJournalCode : $eJournalCodeOD, $simulate
		));

		if($simulate === FALSE) {

			// Étape 3 : Entrée dans la table Amortization. La ligne économique s'écrit même à 0 : c'est elle qui dit
			// l'exercice doté, et une clôture refermée n'écrit pas une seconde fois le dérogatoire (`getAmortizedIds()`).
			$eAmortization = new Amortization(
				[
					'asset' => $eAsset,
					'amount' => $amortizationValue,
					'type' => Amortization::ECONOMIC,
					'date' => $endDate,
					'financialYear' => $eFinancialYear,
				]
			);

			Amortization::model()->insert($eAmortization);

			if($amortizationExcessValue > 0) {

				$eAmortization = new Amortization(
					[
						'asset' => $eAsset,
						'amount' => $amortizationExcessValue,
						'type' => Amortization::EXCESS,
						'date' => $endDate,
						'financialYear' => $eFinancialYear,
					]
				);

				Amortization::model()->insert($eAmortization);

			}

			foreach([Amortization::TRANSFER => $depreciationTransfer, Amortization::RELEASE => $depreciationRelease] as $type => $amount) {

				if($amount > 0) {

					$eAmortization = new Amortization([
						'asset' => $eAsset,
						'amount' => $amount,
						'type' => $type,
						'date' => $endDate,
						'financialYear' => $eFinancialYear,
					]);

					Amortization::model()->insert($eAmortization);

				}

			}

			// Étape 4 : Mise à jour de l'immobilisation
			// Attention, ne pas mettre à jour economicAmortization, excessAmortization et excessRecovery qui servent uniquement à connaître les reprises
			Asset::model()->update(
				$eAsset,
				[
					'status' => new \Sql('IF(economicAmortization >= value OR endDate <= "'.$endDate.'", "'.Asset::ENDED.'", status)'),
					'updatedAt' => new \Sql('NOW()'),
				]
			);
		}

		return $cOperation;

	}

	/**
	 * Écrit le transfert du 29 au 28 et la reprise de la part non déductible d'une période, sous un hash à eux.
	 *
	 * Le transfert : débit 29x et crédit 7876, débit 6871 et crédit 28x. L'avis CNC 2006-12 « Suivi des
	 * dépréciations », sous PCG, art. 214-18, les écrit en résultat exceptionnel, quel que soit le compte de la dotation
	 * d'origine : ce sont des écritures d'origine fiscale (PCG 513-5).
	 *
	 * La reprise de la part non déductible : débit 29x et crédit 7816, ou 7876 quand la dotation est passée en 6876.
	 * C'est une reprise de dépréciation (PCG 1212-29), pas une écriture d'origine fiscale : son compte suit celui de
	 * la dotation, par l'usage, aucun texte n'écrivant cette symétrie (`DepreciationLib::getReleaseType()`).
	 *
	 * Au micro, le transfert s'écrit aussi : aucun texte ne l'y impose ni ne l'interdit, le résultat ne change pas, et
	 * la fiche garde un seul plan, sans rupture à son passage au réel. Choix de cohérence.
	 */
	private static function writeDepreciationMovements(\financialYear\FinancialYear $eFinancialYear, Asset $eAsset, string $date, float $transfer, float $release, \journal\JournalCode $eJournalCode, bool $simulate): \Collection {

		$cOperation = new \Collection();

		if($transfer <= 0 and $release <= 0) {
			return $cOperation;
		}

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_ASSETS);
		$document = new \financialYear\FinancialYearUi()->getTranslation('amortize', \financialYear\FinancialYearUi::getYear($eFinancialYear));
		$accountLabelDepreciation = DepreciationLib::getAccountLabel($eAsset);
		$eAccountDepreciation = \account\AccountLib::askByClass(mb_substr($accountLabelDepreciation, 0, 3));

		$write = function(array $values) use($cOperation, $eAsset, $simulate) {

			if($simulate) {
				$cOperation->append(new \journal\Operation($values));
			} else {
				$cOperation->append(\journal\OperationLib::createFromValues($values, eAsset: $eAsset, assetMode: \journal\OperationAsset::AMORTIZATION));
			}

		};

		$values = fn(string $accountNumber, string $accountLabel, string $description, float $amount, string $type) => [
			'accountNumber' => $accountNumber,
			'accountLabel' => $accountLabel,
			'document' => $document,
			'date' => $date,
			'paymentDate' => NULL, // OD : pas de règlement
			'description' => $description.' '.$eAsset['description'],
			'amount' => $amount,
			'type' => $type,
			'financialYear' => $eFinancialYear['id'],
			'hash' => $hash,
			'journalCode' => $eJournalCode['id'],
		];

		if($transfer > 0) {

			$recoveryClass = \account\AccountSetting::RECOVERY_EXCEPTIONAL_ON_ASSET_DEPRECIATION;
			$chargeClass = \account\AccountSetting::DEPRECIATION_TRANSFER_CHARGE_CLASS;

			$write($values($eAccountDepreciation['class'], $accountLabelDepreciation, new AssetUi()->getTranslation('depreciation-transfer'), $transfer, \journal\OperationElement::DEBIT));
			$write($values(\account\AccountLib::askByClass($recoveryClass)['class'], \account\AccountLabelLib::pad($recoveryClass), new AssetUi()->getTranslation('recovery-depreciation-exceptional'), $transfer, \journal\OperationElement::CREDIT));
			$write($values(\account\AccountLib::askByClass($chargeClass)['class'], \account\AccountLabelLib::pad($chargeClass), new AssetUi()->getTranslation($chargeClass), $transfer, \journal\OperationElement::DEBIT));

			$valuesAmortization = self::getAmortizationOperationValues($eFinancialYear, $eAsset, $date, $transfer, $eJournalCode);
			$valuesAmortization['hash'] = $hash;
			$valuesAmortization['journalCode'] = $eJournalCode['id'];

			$write($valuesAmortization);

		}

		if($release > 0) {

			$type = DepreciationLib::getReleaseType($eAsset, $date);
			$recoveryClass = DepreciationLib::getRecoveryClass($eAsset, $type);

			$write($values($eAccountDepreciation['class'], $accountLabelDepreciation, new AssetUi()->getTranslation('depreciation-asset'), $release, \journal\OperationElement::DEBIT));
			$write($values(\account\AccountLib::askByClass($recoveryClass)['class'], \account\AccountLabelLib::pad($recoveryClass), new AssetUi()->getTranslation(($type === Depreciation::EXCEPTIONAL) ? 'recovery-depreciation-exceptional' : 'recovery-depreciation-asset'), $release, \journal\OperationElement::CREDIT));

		}

		return $cOperation;

	}

	/**
	 * Renvoie les valeurs d'une opération d'amortissement pour l'immobilisation et le montant donnés
	 * Opération en 28xxx
	 *
	 * @return array
	 */
	public static function getAmortizationOperationValues(\financialYear\FinancialYear $eFinancialYear, Asset $eAsset, string $date, float $amount, \journal\JournalCode $eJournalCodeDefault): array {

		// Trouve le compte le plus proche
		$cAccountAmortization = \account\AccountLib::askLikeClass(\account\AccountSetting::ASSET_AMORTIZATION_GENERAL_CLASS);
		$assetAmortizationClass = rtrim(\account\AccountLabelLib::getAmortizationClassFromClass($eAsset['accountLabel']), '0');
		$eAccountAmortizationFound = new \account\Account();
		for($i = 0; $i < mb_strlen($assetAmortizationClass); $i++) {
			$accountLabel = mb_substr($assetAmortizationClass, 0, mb_strlen($assetAmortizationClass) - $i);
			foreach($cAccountAmortization as $offset => $eAccountAmortization) {
				if($eAccountAmortization['class'] !== $accountLabel) {
					$cAccountAmortization->offsetUnset($offset);
				} else {
					$eAccountAmortizationFound = $eAccountAmortization;
					break 2;
				}
			}
		}

		// Pas trouvé ? Le compte général à 3 chiffres
		if($eAccountAmortizationFound->empty()) {
			if($eAsset->isTangibleLiving()) {
				$eAccountAmortizationFound = \account\AccountLib::askByClass(\account\AccountSetting::ASSET_AMORTIZATION_TANGIBLE_LIVING_CLASS);
			} else if($eAsset->isTangible()) {
				$eAccountAmortizationFound = \account\AccountLib::askByClass(\account\AccountSetting::ASSET_AMORTIZATION_TANGIBLE_CLASS);
			} else {
				$eAccountAmortizationFound = \account\AccountLib::askByClass(\account\AccountSetting::ASSET_AMORTIZATION_INTANGIBLE_CLASS);
			}
		}

		$amortizationAccountLabel = \account\AccountLabelLib::pad(rtrim(\account\AccountLabelLib::getAmortizationClassFromClass($eAsset['accountLabel']), '0'));

		$description = new AssetUi()->getTranslation('amortization').' '.$eAsset['description'];

		return [
			'accountNumber' => $eAccountAmortizationFound['class'],
			'accountLabel' => \account\AccountLabelLib::pad($amortizationAccountLabel),
			'document' => new \financialYear\FinancialYearUi()->getTranslation('amortize', \financialYear\FinancialYearUi::getYear($eFinancialYear)),
			'date' => $date,
			'paymentDate' => NULL, // OD : pas de règlement
			'description' => $description,
			'amount' => $amount,
			'type' => \journal\OperationElement::CREDIT,
			'financialYear' => $eFinancialYear['id'],
			'journalCode' => $eAccountAmortizationFound['journalCode']['id'] ?? $eJournalCodeDefault['id'],
		];

	}

	/**
	 * Les critères que le registre affiché peut proposer, tirés de ses propres lignes.
	 *
	 * Rien qui n'ait de matière : proposer « dérogatoire » à une structure qui n'en a pas donne un
	 * filtre qui ne rend jamais rien, et proposer un compte absent du tableau en donne autant. Les
	 * libellés restent à l'UI, on ne rend ici que des valeurs.
	 */
	public static function getRegisterCriteria(array $amortizations): array {

		$accounts = [];
		$modes = [];
		$states = [];
		$years = [];

		foreach($amortizations as $amortization) {

			// Les lignes de sous-total n'ont pas d'id : elles portent le libellé du compte, pas une
			// fiche, et ne doivent donc rien proposer.
			if(($amortization['id'] ?? '') === '') {
				continue;
			}

			$accounts[$amortization['accountLabel']] = $amortization['accountDescription'];

			if(in_array($amortization['economicMode'], $modes) === FALSE) {
				$modes[] = $amortization['economicMode'];
			}

			foreach(self::getRegisterStates($amortization) as $state) {
				if(in_array($state, $states) === FALSE) {
					$states[] = $state;
				}
			}

			$year = self::getRegisterYear($amortization);

			if($year !== NULL and in_array($year, $years) === FALSE) {
				$years[] = $year;
			}

		}

		ksort($accounts);
		sort($years);

		// L'omnibox propose des choix, elle ne saisit pas de date : la borne se prend donc parmi les
		// années réellement présentes. « Avant » ne paraît pas sur la plus ancienne, où il ne
		// désignerait aucune fiche.
		$acquired = [];

		foreach($years as $index => $year) {

			if($index > 0) {
				$acquired[] = self::REGISTER_ACQUIRED_BEFORE.$year;
			}

			$acquired[] = self::REGISTER_ACQUIRED_IN.$year;

		}

		return ['account' => $accounts, 'mode' => $modes, 'state' => $states, 'acquired' => $acquired];

	}

	/**
	 * L'année d'acquisition d'une ligne, quand elle en a une. Une fiche reprise d'un ancien logiciel
	 * peut n'avoir aucune date d'acquisition : elle ne propose alors pas de borne et n'est retenue
	 * par aucune.
	 */
	private static function getRegisterYear(array $amortization): ?int {

		$date = $amortization['acquisitionDate'] ?? NULL;

		return ($date === NULL or $date === '') ? NULL : (int)mb_substr((string)$date, 0, 4);

	}

	/**
	 * Ce qu'une ligne a de remarquable, au sens du filtre : sortie de l'exercice, dérogatoire,
	 * dépréciée. Une même ligne peut en porter plusieurs.
	 */
	private static function getRegisterStates(array $amortization): array {

		$states = [];

		if(($amortization['grossValueDiminution'] ?? 0) > 0) {
			$states[] = self::REGISTER_STATE_DISPOSED;
		}

		$excess = $amortization['excess'] ?? [];

		if(
			($excess['endFinancialYearValue'] ?? 0) != 0
			or ($excess['currentFinancialYearAmortization'] ?? 0) != 0
			or ($excess['currentFinancialYearRecovery'] ?? 0) != 0
		) {
			$states[] = self::REGISTER_STATE_EXCESS;
		}

		$depreciation = $amortization['depreciation'] ?? [];

		if(
			($depreciation['endFinancialYearValue'] ?? 0) != 0
			or ($depreciation['currentFinancialYearRecovery'] ?? 0) != 0
		) {
			$states[] = self::REGISTER_STATE_DEPRECIATED;
		}

		return $states;

	}

	/**
	 * Restreint le registre aux lignes qui répondent aux critères posés.
	 *
	 * ⚠️ Le filtre s'applique AVANT `getTBody()`, jamais après : les sous-totaux par compte et le
	 * total général sont calculés à partir de ce tableau. Masquer des lignes en JS laisserait des
	 * totaux qui ne correspondent plus à ce qui est sous les yeux.
	 */
	public static function applyRegisterFilters(array $amortizations, array $filters): array {

		if($filters === []) {
			return $amortizations;
		}

		return array_values(array_filter($amortizations, function($amortization) use ($filters) {

			if(($amortization['id'] ?? '') === '') {
				return FALSE;
			}

			if(isset($filters['account']) and $amortization['accountLabel'] !== $filters['account']) {
				return FALSE;
			}

			if(isset($filters['mode']) and $amortization['economicMode'] !== $filters['mode']) {
				return FALSE;
			}

			if(isset($filters['state']) and in_array($filters['state'], self::getRegisterStates($amortization)) === FALSE) {
				return FALSE;
			}

			if(isset($filters['acquired'])) {

				$year = self::getRegisterYear($amortization);

				if($year === NULL) {
					return FALSE;
				}

				if(str_starts_with($filters['acquired'], self::REGISTER_ACQUIRED_BEFORE)) {

					if($year >= (int)mb_substr($filters['acquired'], mb_strlen(self::REGISTER_ACQUIRED_BEFORE))) {
						return FALSE;
					}

				} else if($year !== (int)mb_substr($filters['acquired'], mb_strlen(self::REGISTER_ACQUIRED_IN))) {

					return FALSE;

				}

			}

			return TRUE;

		}));

	}

	public static function countByFinancialYear(\financialYear\FinancialYear $eFinancialYear): int {

		return AssetLib::countAssetsByFinancialYear($eFinancialYear) + AssetLib::countGrantsByFinancialYear($eFinancialYear);

	}

	/**
	 * Au livre des recettes, les lignes du registre d'une année : les biens entrés au plus tard le dernier jour de
	 * l'année, une fiche sans date d'acquisition entrant à sa mise en service. Le registre, ses critères de filtre
	 * et le PDF lisent les mêmes lignes, que cette méthode leur donne avant tout le reste.
	 */
	public static function applyEnteredByFinancialYear(array $amortizations, \financialYear\FinancialYear $eFinancialYear): array {

		return array_values(array_filter($amortizations, function(array $amortization) use($eFinancialYear) {

			$eAsset = $amortization['asset'];
			$enteredDate = ($eAsset['acquisitionDate'] !== NULL) ? $eAsset['acquisitionDate'] : $eAsset['startDate'];

			return ($enteredDate <= $eFinancialYear['endDate']);

		}));

	}

	/**
	 * Le registre au livre des recettes : une ligne par bien, groupée par compte, avec ce que la cession lira
	 * (la valeur d'acquisition, la durée des amortissements réputés, la sortie), aucun plan d'amortissement ne
	 * s'y tenant. Les totaux comptent les biens sortis dans l'année, qui restent au registre de cette année.
	 */
	public static function getCashReceiptsRegister(array $amortizations, \financialYear\FinancialYear $eFinancialYear): array {

		$register = [
			'accounts' => [],
			'total' => 0.0,
			'hasDisposal' => FALSE,
		];

		foreach($amortizations as $amortization) {

			$eAsset = $amortization['asset'];
			$accountLabel = $amortization['accountLabel'];
			$isDisposed = ($eAsset['endedDate'] !== NULL and $eAsset['endedDate'] <= $eFinancialYear['endDate']);

			$register['accounts'][$accountLabel] ??= [
				'accountLabel' => $accountLabel,
				'accountDescription' => $amortization['accountDescription'],
				'lines' => [],
				'total' => 0.0,
			];

			$register['accounts'][$accountLabel]['lines'][] = [
				'eAsset' => $eAsset,
				'value' => (float)$eAsset['value'],
				'isDisposed' => $isDisposed,
			];

			$register['accounts'][$accountLabel]['total'] = round($register['accounts'][$accountLabel]['total'] + $eAsset['value'], 2);
			$register['total'] = round($register['total'] + $eAsset['value'], 2);

			if($isDisposed) {
				$register['hasDisposal'] = TRUE;
			}

		}

		return $register;

	}

	public static function getByFinancialYear(\financialYear\FinancialYear $eFinancialYear, string $type): array {

		$cAsset = match($type) {
			'asset' => AssetLib::getAssetsByFinancialYear($eFinancialYear),
			'grant' => AssetLib::getGrantsByFinancialYear($eFinancialYear),
			'inProgress' => AssetLib::getInProgressByFinancialYear(),
		};

		return self::getByAssets($cAsset, $eFinancialYear);

	}

	/**
	 * Le registre de fiches déjà lues, pour l'appelant qui s'en sert aussi ailleurs (la liasse les
	 * rapproche du journal par AssetLib::getBrutDiscrepancies()).
	 */
	public static function getByAssets(\Collection $cAsset, \financialYear\FinancialYear $eFinancialYear): array {

		self::fillExcessOperations($cAsset);

		$amortizations = [];

		foreach($cAsset as $eAsset) {
			$amortizations[] = self::getRegisterRow($eAsset, $eFinancialYear);
		}

		return $amortizations;

	}

	/**
	 * La ligne de la fiche au registre de l'exercice, telle que getByFinancialYear() l'affiche : la fiche
	 * doit arriver ramenée à l'exercice par AssetLib::projectPartialDisposal().
	 */
	public static function getRegisterRow(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear): array {

		// La dépréciation vit au 29, hors du plan d'amortissement : elle se lit sur les mouvements
		// enregistrés, pas sur le plan, et concerne aussi les fiches non amortissables.
		$depreciation = DepreciationLib::getRegisterAmounts($eAsset, $eFinancialYear);

		// Un bien sorti pendant l'exercice y figure encore — le registre doit rendre compte des
		// mouvements de l'année — mais il ne vaut plus rien au 31/12. Sa valeur brute part en
		// diminution, et sa valeur nette tombe à zéro : sans cela le registre annonçait une valeur
		// que le bilan ne portait plus, et son total le contredisait d'autant.
		$isDisposed = ($eAsset['endedDate'] !== NULL and $eAsset['endedDate'] <= $eFinancialYear['endDate']);

		if($eAsset->isAmortizable() === FALSE) {

			$amortization = [
				'id' => $eAsset['id'],
				'accountLabel' => $eAsset['accountLabel'],
				'accountDescription' => $eAsset['account?']()->fetch()['description'],
				'description' => $eAsset['description'],

				'status' => $eAsset['status'],
				'economicMode' => $eAsset['economicMode'],
				'fiscalMode' => $eAsset['fiscalMode'],

				'acquisitionDate' => $eAsset['acquisitionDate'],
				'startDate' => $eAsset['startDate'],
				'endDate' => $eAsset['endDate'],

				'duration' => $eAsset['economicDuration'],

				'acquisitionValue' => $eAsset['value'],

				// Economic amortization
				'economic' => [
					// Début exercice : NULL si acquis durant l'exercice comptable
					'startFinancialYearValue' => 0,
					'currentFinancialYearAmortization' => 0, // Dotation pour l'exercice
					'currentFinancialYearDegressiveAmortization' => 0,
					'endFinancialYearValue' => 0, // Cumul de toutes les dotations
				],

				// Diminution de valeur brut : ce qui est sorti du patrimoine cette année
				'grossValueDiminution' => $isDisposed ? (float)$eAsset['value'] : 0,

				// Dépréciations (compte 29)
				'depreciation' => $depreciation,

				// VNC
				'netFinancialValue' => $isDisposed ? 0.0 : round($eAsset['value'] - $depreciation['endFinancialYearValue'], 2),

				// Excess amortization (amortissement dérogatoire)
				'excess' => [
					'startFinancialYearValue' => 0,
					'currentFinancialYearAmortization' => 0,
					'currentFinancialYearRecovery' => 0,
					'endFinancialYearValue' => 0,
				],

				'reintegrated' => 0.0,
				'reintegratedDeducted' => 0.0,
				'reintegratedInFinancialYear' => 0.0,
				'reintegratedDeductedInFinancialYear' => 0.0,
				'reintegratedOnDisposal' => 0.0,

				// VNF
				'fiscalNetValue' => $isDisposed ? 0.0 : round($eAsset['value'] - $depreciation['endFinancialYearValue'], 2),

				'asset' => $eAsset,
			];
		} else {

			$table = self::computeTable($eAsset);
			$accountLabel = $eAsset['accountLabel'];

			// La part conservée d'une cession partielle naît en cours d'exercice : la fraction de son
			// cumul repris qui court de l'ouverture à la scission appartient à l'exercice affiché,
			// pas aux précédents. La laisser en cumul antérieur faisait annoncer une dotation
			// inférieure à la charge que le 6811 supporte réellement.
			$resumedInFinancialYear = self::getResumedInFinancialYear($eAsset, $eFinancialYear);

			$alreadyAmortized = $eAsset['economicAmortization'] - $resumedInFinancialYear;
			$alreadyExcessAmortized = round((float)$eAsset['excessAmortization'] - (float)$eAsset['excessRecovery'], 2);

			$currentAmortization = $resumedInFinancialYear;
			$currentExcessAmortization = 0;
			$currentExcessRecovery = 0;
			// Comme le cumul économique repris, l'excédent réintégré et pas encore déduit à la reprise ouvre le cumul
			$reintegrated = (float)$eAsset['reintegratedAmortization'];
			$reintegratedDeducted = 0.0;
			$currentReintegrated = 0.0;
			$currentReintegratedDeducted = 0.0;

			foreach($table as $period) {

				if($period['financialYear']['startDate'] > $eFinancialYear['startDate']) {
					continue;
				}

				$reintegrated += self::getReintegrated($eAsset, $period);
				$reintegratedDeducted += $period['reintegratedDeducted'];

				if($period['financialYear']['startDate'] === $eFinancialYear['startDate']) {

					// Le transfert d'une dépréciation au 28 est une dotation de l'exercice (2033-C, 2139, 2149)
					$currentAmortization += self::getEconomicWithTransfer($period);
					$currentExcessAmortization = ($period['excessDotation'] ?? 0);
					$currentExcessRecovery = ($period['excessRecovery'] ?? 0);
					$currentReintegrated = self::getReintegrated($eAsset, $period);
					$currentReintegratedDeducted = $period['reintegratedDeducted'];

				} else {

					$alreadyAmortized += self::getEconomicWithTransfer($period);

					$alreadyExcessAmortized += ($period['excessDotation'] ?? 0);
					$alreadyExcessAmortized -= ($period['excessRecovery'] ?? 0);

				}

			}

			// Ce que la sortie déduit au cadre E (`\taxReturn\FixedAssetLib::classifyAsset()`) : le réintégré pas encore
			// déduit, période de sortie comprise, qu'aucun FR n'a déduit (`getReintegratedAtDisposal()`)
			$reintegratedOnDisposal = $isDisposed ? round($reintegrated - ($reintegratedDeducted - $currentReintegratedDeducted), 2) : 0.0;

			// La part cédée d'une cession partielle sort à la place du bien entier, qui a amorti la période de sortie :
			// l'exercice de la cession réintègre l'excédent de la période entière au nom de la fiche d'origine (décidé
			// le 2026-12-01), et la part conservée garde sa quote-part dans sa colonne, sans la réintégrer une seconde
			// fois. La part cédée déduit à sa sortie le reste de ce que le bien entier n'a pas déduit, la part conservée
			// sa quote-part (`AssetLib::getReintegratedKept()`). Seule une cession partielle pose le bien entier
			// (`AssetLib::projectPartialDisposal()`) : une vente totale sort sans lui, la fiche étant le bien entier.
			if($isDisposed and isset($eAsset['disposedWhole'])) {

				$eAssetWhole = $eAsset['disposedWhole'];
				// Les mêmes écritures du 145, celles du bien entier
				$eAssetWhole['excessOperations'] ??= self::getExcessOperations($eAsset);

				$currentReintegrated = self::getReintegratedInFinancialYear($eAssetWhole, $eFinancialYear);

				$reintegratedWhole = self::getReintegratedAtDisposal($eAssetWhole);
				$reintegratedOnDisposal = round($reintegratedWhole - AssetLib::getReintegratedKept($eAssetWhole, $reintegratedWhole), 2);

			}

			// VNC et VNF se déduisent des cumuls affichés, pas de sumAmortizations() : sur un exercice
			// clos, la dotation de l'exercice est déjà enregistrée, et la retrancher en plus du cumul
			// la comptait deux fois (VNC minorée d'une annuité).
			$amortizationCumulated = $alreadyAmortized + $currentAmortization;
			$excessCumulated = $alreadyExcessAmortized + $currentExcessAmortization - $currentExcessRecovery;

			// La VNC est celle de la fiche et de l'écran de clôture (`AssetLib::getNetValue()`) : la valeur entière,
			// valeur résiduelle comprise, moins les cumuls de fin d'exercice.
			//
			// La VNF part du prix de revient entier, base de l'amortissement fiscal (BOI-BIC-AMT-10-30-20 § 20), et
			// retranche ce que le fiscal a déduit : l'économique, moins l'excédent réintégré hors comptabilité, plus
			// ce que les exercices suivants en ont déduit (BOI-BIC-AMT-10-40-10 § 40), puis le dérogatoire non apuré
			// (BOI-BIC-PVMV-20-10 § 180). C'est la formule que la cession applique au cadre E
			// (`\taxReturn\FixedAssetLib::classifyAsset()`), où la sortie déduit le réintégré qui reste.
			//
			// La dépréciation ne se retranche que de la VNC : la base fiscale ne se minore pas des provisions
			// (BOI-BIC-AMT-10-30-20 § 40), et la plus-value se calcule sans elle (BOI-BIC-PROV-50 § 70).
			$vnc = AssetLib::getNetValueFrom($eAsset, $amortizationCumulated, $depreciation['endFinancialYearValue']);
			$vnf = round((float)$eAsset['value'] - ($amortizationCumulated - $reintegrated + $reintegratedDeducted) - $excessCumulated, 2);

			// Au micro-BA, l'abattement « est réputé tenir compte des amortissements pratiqués selon le mode linéaire »,
			// et « la valeur nette fiscale est obtenue en retranchant du prix de revient le montant des amortissements
			// linéaires » (BOI-BA-BASE-15-20 § 50) : le linéaire réputé sur la durée d'usage, quel que soit le mode de la
			// fiche. Le registre le lit au cadre E (`\taxReturn\FixedAssetLib::getReputed()`), qui décide seul des années
			// qu'il remplace : une fiche reprise garde son cumul repris pour les années d'avant le premier exercice, une
			// fiche qui déclare des années hors micro compte son cumul déclaré. Les cumuls de la fiche sur les années
			// remplacées sortent de la VNF, comme à la cession (`\taxReturn\FixedAssetLib::classifyAsset()`), pour que le
			// registre et le cadre E disent la même valeur. Sans durée d'usage, rien ne calcule le réputé, et la fiche
			// garde la valeur de ses cumuls.
			//
			// Une subvention d'équipement n'a pas de valeur nette fiscale réputée : le § 50 vise le prix de revient d'un
			// élément d'actif cédé, et la subvention, exclue des recettes du micro-BA, n'est « pas imposée par ailleurs »
			// (BOI-BA-BASE-15-10 § 250). Sa ligne garde la valeur de ses cumuls, la même que sa valeur nette comptable.
			if(
				$eFinancialYear->isMicro() and
				$eAsset['isGrant'] === FALSE and
				(int)$eAsset['fiscalDuration'] > 0
			) {

				$reputed = \taxReturn\FixedAssetLib::getReputed($eAsset, $eFinancialYear['endDate'], \taxReturn\FixedAssetLib::getFinancialYears());
				$replaced = $reputed['replaced'];

				$vnf = round($vnf + $replaced['economic'] - $replaced['reintegrated'] + $replaced['excess'] - $reputed['reputed'] - $reputed['fiscalBefore'], 2);

			}

			if($isDisposed) {
				$vnc = 0.0;
				$vnf = 0.0;
			}

			$amortization = [
				'id' => $eAsset['id'],
				'accountLabel' => $accountLabel,
				'accountDescription' => $eAsset['account?']()->fetch(\structure\Structure::getConnected(), $eFinancialYear)['description'],
				'description' => $eAsset['description'],

				'status' => $eAsset['status'],
				'economicMode' => $eAsset['economicMode'],
				'fiscalMode' => $eAsset['fiscalMode'],

				'acquisitionDate' => $eAsset['acquisitionDate'],
				'startDate' => $eAsset['startDate'],
				'endDate' => $eAsset['endDate'],

				'duration' => $eAsset['economicDuration'],

				'acquisitionValue' => $eAsset['value'],

				// Economic amortization
				'economic' => [
					// Cumul des dotations antérieures à l'exercice, comme le bloc excess : cumul antérieur
					// + dotation = cumul fin, et la VNC se lit brut - cumul fin.
					'startFinancialYearValue' => $alreadyAmortized,
					'currentFinancialYearAmortization' => $currentAmortization, // Dotation pour l'exercice
					'currentFinancialYearDegressiveAmortization' => $currentExcessAmortization,
					'endFinancialYearValue' => $amortizationCumulated, // Cumul de toutes les dotations
				],

				// Diminution de valeur brut : ce qui est sorti du patrimoine cette année
				'grossValueDiminution' => $isDisposed ? (float)$eAsset['value'] : 0,

				// Dépréciations (compte 29)
				'depreciation' => $depreciation,

				// VNC
				'netFinancialValue' => $vnc,

				// Excess amortization (amortissement dérogatoire)
				'excess' => [
					'startFinancialYearValue' => $alreadyExcessAmortized,
					'currentFinancialYearAmortization' => $currentExcessAmortization,
					'currentFinancialYearRecovery' => $currentExcessRecovery,
					'endFinancialYearValue' => $excessCumulated,
				],

				// Le bloc excess suit le 145 tel qu'il est écrit, que le cadre B rapproche du compte. La cession au cadre E
				// retranche en plus ce cumul, que le 145 n'a pas repris et que l'impôt n'a pas admis (getReintegrated()).
				'reintegrated' => round($reintegrated, 2),
				// Ce que le fiscal a déduit de ce cumul hors comptabilité (`getReintegratedDeducted()`). Le registre ne
				// l'affiche pas.
				'reintegratedDeducted' => round($reintegratedDeducted, 2),
				// La part de l'exercice de ces deux cumuls, que la liasse réintègre et déduit (`FixedAssetLib::getExcessReintegration()`)
				'reintegratedInFinancialYear' => $currentReintegrated,
				'reintegratedDeductedInFinancialYear' => $currentReintegratedDeducted,
				'reintegratedOnDisposal' => $reintegratedOnDisposal,

				// VNF
				'fiscalNetValue' => $vnf,

				'asset' => $eAsset,
			];
		}

		return $amortization;

	}

	/**
	 * Le dérogatoire non apuré d'une fiche : le solde repris à l'entrée dans le logiciel, plus ce que
	 * les clôtures et la dotation complémentaire ont porté au 145 en son nom. $cOperationPending porte
	 * les écritures d'une simulation, que la base ne connaît pas. `$before` arrête le solde à la veille
	 * d'une date : celui que la sortie trouve, sans les écritures datées de la sortie elle-même.
	 */
	public static function getExcessBalance(Asset $eAsset, \Collection $cOperationPending = new \Collection(), ?string $before = NULL): float {

		$cOperation = \journal\OperationAsset::model()
			->select(['operation' => ['accountLabel', 'type', 'amount', 'date']])
			->whereAsset($eAsset)
			->getCollection()
			->getColumnCollection('operation');

		return self::sumExcessBalance($eAsset, [$cOperation, $cOperationPending], $before);

	}

	/**
	 * Les écritures du 145 de chaque fiche, que le plan lit pour borner la reprise (`computeTheoricTable()`) et la sortie
	 * (`getExcessAvailableOnDisposal()`), lues pour toutes les fiches en une requête : sans elle, une boucle qui calcule
	 * les plans en fait une par fiche.
	 */
	public static function fillExcessOperations(\Collection $cAsset): void {

		// `find()` clone par défaut (`framework/core/Data.php`) : les écritures seraient posées sur des copies
		$cAssetSaved = $cAsset->find(fn($eAsset) => $eAsset->exists(), clone: FALSE);

		if($cAssetSaved->empty()) {
			return;
		}

		$operations = self::readExcessOperations($cAssetSaved->getIds());

		foreach($cAssetSaved as $eAsset) {
			$eAsset['excessOperations'] = $operations[$eAsset['id']];
		}

	}

	/** Les écritures du 145 des fiches, par fiche. */
	private static function readExcessOperations(array $ids): array {

		$operations = array_fill_keys($ids, []);

		$cOperationAsset = \journal\OperationAsset::model()
			->select(['asset', 'operation' => ['accountLabel', 'type', 'amount', 'date']])
			->whereAsset('IN', $ids)
			->whereOperation('IN', new \journal\OperationModel()->select('id')->whereAccountLabel('LIKE', \account\AccountSetting::EXCESS_AMORTIZATION_CLASS.'%')->getSql())
			->getCollection();

		foreach($cOperationAsset as $eOperationAsset) {
			$operations[$eOperationAsset['asset']['id']][] = $eOperationAsset['operation'];
		}

		return $operations;

	}

	/**
	 * Le dérogatoire repris à l'entrée dans le logiciel, plus les mouvements du 145 des listes d'écritures reçues, dans la
	 * part qu'en porte la fiche lue (`getExcessShare()`).
	 */
	private static function sumExcessBalance(Asset $eAsset, array $operationLists, ?string $before): float {

		$balance = (float)$eAsset['excessAmortization'] - (float)$eAsset['excessRecovery'];
		$share = self::getExcessShare($eAsset);

		foreach($operationLists as $cOperationExcess) {

			foreach($cOperationExcess as $eOperation) {

				if(
					\account\AccountLabelLib::isFromClass($eOperation['accountLabel'], \account\AccountSetting::EXCESS_AMORTIZATION_CLASS) === FALSE or
					($before !== NULL and $eOperation['date'] >= $before)
				) {
					continue;
				}

				$balance += $share * match($eOperation['type']) {
					\journal\Operation::CREDIT => (float)$eOperation['amount'],
					\journal\Operation::DEBIT => -(float)$eOperation['amount'],
				};

			}

		}

		return round($balance, 2);

	}

	/**
	 * Le compte de la dotation ou de la reprise du dérogatoire, 68725 ou 78725 (PCG, art. 1221-68 et 1222-78).
	 *
	 * Le plan d'un exercice ne suit pas les ajouts du plan générique (`AccountLib::duplicateForFinancialYear()`) : ces deux
	 * comptes manquent aux plans des exercices ouverts avant leur entrée au plan générique, et l'écriture réelle les y crée.
	 * Une simulation n'écrit rien, et l'écran de clôture, le panneau Céder et le rejeu d'un exercice clos la lancent sur un
	 * plan qui peut ne pas les avoir : elle lit alors le compte du plan générique de l'exercice, que l'écriture réelle
	 * recopierait (`AccountLib::createFromGeneric()`, qui ne recopie pas le journal).
	 */
	private static function getExcessAccount(string $class, \financialYear\FinancialYear $eFinancialYear, bool $simulate): \account\Account {

		$eFinancialYear->expects(['plan']);

		if($simulate === FALSE) {
			return \account\AccountLib::getOrCreateFromGeneric($class, $eFinancialYear);
		}

		$eAccount = \account\AccountLib::askByClass($class, $eFinancialYear);

		if($eAccount->notEmpty()) {
			return $eAccount;
		}

		$eGenericAccount = \account\AccountLib::getGenericByClass($class, $eFinancialYear);

		return new \account\Account([
			'class' => $eGenericAccount['class'],
			'description' => $eGenericAccount['description'],
			'journalCode' => new \journal\JournalCode(),
		]);

	}

	/**
	 * Reprise du dérogatoire non apuré de la part cédée
	 *
	 * débite 145
	 * crédite 78725
	 */
	public static function recoverExcess(\financialYear\FinancialYear $eFinancialYear, Asset $eAsset, string $endDate, bool $simulate, float $disposedRatio = 1.0, \Collection $cOperationPending = new \Collection()): \Collection {

		if($eAsset['isExcess'] === FALSE) {
			return new \Collection();
		}

		$amount = round(self::getExcessBalance($eAsset, $cOperationPending) * $disposedRatio, 2);

		if($amount <= 0.0) {
			return new \Collection();
		}

		$cOperations = new \Collection();

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_ASSETS);
		$eJournalCodeOD = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD);

		// Débite 145
		$eAccountExcessAmortization = \account\AccountLib::askByClass(\account\AccountSetting::EXCESS_AMORTIZATION_CLASS);
		$description = new AssetUi()->getTranslation(\account\AccountSetting::EXCESS_AMORTIZATION_CLASS).' '.$eAsset['description'];
		$values = [
			'accountNumber' => $eAccountExcessAmortization['class'],
			'accountLabel' => \account\AccountLabelLib::pad($eAccountExcessAmortization['class']),
			'document' => new \financialYear\FinancialYearUi()->getTranslation('amortize', \financialYear\FinancialYearUi::getYear($eFinancialYear)),
			'date' => $endDate,
			'paymentDate' => NULL, // OD : pas de règlement
			'description' => $description,
			'amount' => $amount,
			'type' => \journal\OperationElement::DEBIT,
			'asset' => $eAsset,
			'financialYear' => $eFinancialYear['id'],
			'hash' => $hash,
			'journalCode' => $eAccountExcessAmortization['journalCode']['id'] ?? $eJournalCodeOD['id'],
		];

		if($simulate) {
			$cOperations->append(new \journal\Operation($values));
		} else {
			\journal\OperationLib::createFromValues($values, eAsset: $eAsset, assetMode: \journal\OperationAsset::AMORTIZATION);
		}

		// Crédite 78725
		$eAccountExcessRecoveryAmortization = self::getExcessAccount(\account\AccountSetting::EXCESS_AMORTIZATION_RECOVERY_CLASS, $eFinancialYear, $simulate);
		$description = new AssetUi()->getTranslation(\account\AccountSetting::EXCESS_AMORTIZATION_RECOVERY_CLASS).' '.$eAsset['description'];
		$values = [
			'accountNumber' => $eAccountExcessRecoveryAmortization['class'],
			'accountLabel' => \account\AccountLabelLib::pad($eAccountExcessRecoveryAmortization['class']),
			'document' => new \financialYear\FinancialYearUi()->getTranslation('amortize', \financialYear\FinancialYearUi::getYear($eFinancialYear)),
			'date' => $endDate,
			'paymentDate' => NULL, // OD : pas de règlement
			'description' => $description,
			'amount' => $amount,
			'type' => \journal\OperationElement::CREDIT,
			'asset' => $eAsset,
			'financialYear' => $eFinancialYear['id'],
			'hash' => $hash,
			'journalCode' => $eAccountExcessRecoveryAmortization['journalCode']['id'] ?? $eJournalCodeOD['id'],
		];
		if($simulate) {
			$cOperations->append(new \journal\Operation($values));
		} else {
			\journal\OperationLib::createFromValues($values, eAsset: $eAsset, assetMode: \journal\OperationAsset::AMORTIZATION);
		}

		return $cOperations;

	}

	// On ne crée pas d'entrée dans amortization. On initialise juste les champs dans asset
	public static function resume(Asset $eAsset): void {

		if($eAsset['resumeDate'] === NULL) {
			return;
		}

		// Le plan d'une fiche reprise n'émet AUCUNE période antérieure à sa date de reprise : les
		// sommer sur ce plan-là revenait à sommer un ensemble vide, et le cumul repris valait donc
		// toujours zéro — mesuré sur une fiche acquise en 2022 et reprise en 2026, deux exercices
		// antérieurs disponibles, cumul rendu 0 au lieu de 480 €.
		//
		// On rejoue donc le plan comme si la fiche n'était pas reprise, ce qui est exactement la
		// question posée : qu'avait-elle amorti avant d'entrer dans le logiciel ? clone protège ici,
		// Element étendant ArrayObject dont le __clone copie le stockage.
		$eAssetTheoretical = clone $eAsset;
		$eAssetTheoretical['resumeDate'] = NULL;
		$eAssetTheoretical['economicAmortization'] = 0;
		// Le plan rejoué part d'un 145 vide : le dérogatoire repris est ce qu'il calcule, pas ce que la fiche ou son
		// journal portent.
		$eAssetTheoretical['excessAmortization'] = 0;
		$eAssetTheoretical['excessRecovery'] = 0;
		$eAssetTheoretical['excessOperations'] = [];

		$table = $eAssetTheoretical->isAmortizable() ? AmortizationLib::computeTheoricTable($eAssetTheoretical, isReplayed: TRUE) : [];

		$economicAmortization = 0;
		$excessAmortization = 0;
		$excessRecovery = 0;

		foreach($table as $period) {

			if($period['financialYear']['endDate'] < $eAsset['resumeDate']) {

				$economicAmortization += $period['amortizationValue'];

				if($eAsset['isExcess']) {
					$excessAmortization += $period['excessDotation'];
					$excessRecovery += $period['excessRecovery'];
				}

			}

		}

		// Le dérogatoire repris à l'entrée est une provision réglementée, au passif (PCG, art. 214-8) : son solde ne descend
		// pas sous zéro. Ce que le plan reprend au-delà n'a jamais été doté, et l'écart n'en devient pas une dotation.
		if($excessRecovery > $excessAmortization) {
			$excessRecovery = $excessAmortization;
		}

		$eAsset['economicAmortization'] = $economicAmortization;

		Asset::model()
			->update($eAsset, [
				'economicAmortization' => $economicAmortization,
				'excessAmortization' => $excessAmortization,
				'excessRecovery' => $excessRecovery,
			]);
	}

}
?>
