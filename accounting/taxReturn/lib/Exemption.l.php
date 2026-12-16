<?php
namespace taxReturn;

/**
 * L'exonération des plus-values professionnelles des petites entreprises (article 151 septies du CGI), seule
 * des exonérations de plus-value que Ouvretaferme sait juger : elle est de plein droit et ne dépend que des
 * recettes des deux années précédentes, de cinq années d'activité et du motif de la sortie. Le départ à la
 * retraite (article 151 septies A du CGI) et la transmission d'une entreprise (article 238 quindecies du CGI)
 * sont des options sur des faits que le logiciel ne connaît pas, et se saisissent à la liasse.
 *
 * Ce Lib ne fait que lire. Le taux se projette à chaque lecture, comme la ventilation fiscale de la cession : il
 * ne se fige nulle part, et une recette saisie après coup le change. La fiche et le panneau Céder en montrent le
 * taux (`applyToAsset()`), la liasse en tirera ses montants (`applyAmounts()`).
 *
 * Le seul écart qui élargit l'exonération affichée : les recettes de travail à façon, sur des animaux ou des
 * produits qui appartiennent à des tiers, comptent pour le triple (article 69 du CGI, VI ; BOI-BIC-PVMV-40-10-10-20
 * § 305), et aucun compte ne les sépare des autres ventes. Les indemnités d'abattage, retenues pour un tiers
 * (§ 310), et l'élevage industriel, abattu de 30 % (§ 330), se lisent entiers : les recettes en sont surestimées,
 * ce qui ne donne jamais une exonération plus large que la vraie.
 */
class ExemptionLib {

	/** L'entrée du registre des textes que la fiche cite et vers laquelle elle mène. */
	const REFERENCE = 'CGI 151 septies';

	/**
	 * Les seuils d'une activité agricole (article 151 septies du CGI, II, 1° c et 2° c) : exonération totale jusqu'au
	 * premier, recettes comprises, partielle jusqu'au second, au taux (second − recettes) / (second − premier). Les
	 * seuils majorés du d, pour la cession à un jeune agriculteur aidé, dépendent d'un cessionnaire que Ouvretaferme
	 * ne connaît pas : ils se saisissent à la liasse.
	 */
	const TOTAL_LIMIT = 350000;
	const PARTIAL_LIMIT = 450000;

	/** Les années d'activité que demande l'exonération, hors sinistre (article 151 septies du CGI, II et V). */
	const ACTIVITY_YEARS = 5;

	/** Les années civiles dont les exercices clos font la moyenne des recettes (article 151 septies du CGI, IV). */
	const RECEIPTS_YEARS = 2;

	/**
	 * Le matériel roulant que vise l'exclusion de la DEP rapportée (article 73 du CGI, II, 4) : tout véhicule ou matériel
	 * agricole à moteur ou remorqué (BOI-BA-BASE-30-45-30 § 290), au 2154 autant qu'au 2182.
	 */
	const DEP_ROLLING_CLASSES = ['2154', \account\AccountSetting::TRANSPORT_ASSETS_CLASS];

	// Ce qui fonde le taux
	const MICRO = 'micro';
	const RECEIPTS = 'receipts';
	const ACTIVITY = 'activity';
	const LOSS = 'loss';

	// Ce qui rend les montants nuls avant toute condition : aucune plus-value nette sur l'exercice (L9c)
	const NO_GAIN = 'no-gain';

	// Ce qui le laisse « à vérifier »
	const RECEIPTS_MISSING = 'receipts-missing';
	const STARTED_AT_MISSING = 'started-at-missing';
	const ACTIVITY_UNDECIDED = 'activity-undecided';
	const ANCILLARY = 'ancillary';
	const DEP = 'dep';
	const DEP_UNREAD = 'dep-unread';

	/**
	 * Le taux d'exonération des plus-values de l'exercice de sortie, avec ce qui le fonde. L'appelant ne demande
	 * qu'à l'impôt sur le revenu : à l'impôt sur les sociétés, le régime ne s'applique pas
	 * (BOI-BIC-PVMV-40-10-10-10 § 1), et la fiche n'y montre aucune plus-value fiscale.
	 *
	 * - `rate` : 1, la fraction du 2° du II, 0, ou NULL quand une condition est « à vérifier » ;
	 * - `reason` : la condition qui décide, ou celle qui manque ;
	 * - `activity` : TRUE, FALSE, ou NULL quand l'année de création ne tranche pas, et `startedAt` ;
	 * - `endDate`, la clôture de l'exercice, et `limitDate`, le dernier jour où l'activité a pu commencer pour avoir
	 *   cinq ans à cette clôture ;
	 * - `receiptsRate`, `receiptsReason` : le taux des seules recettes, que le sinistre retient sans les cinq ans ;
	 * - `receipts` : la moyenne des recettes, NULL au micro où elle n'est pas lue, et `years` les années civiles lues ;
	 * - `yearsMissing` : les années civiles à saisir pour que la moyenne se calcule, vide pour un exercice décalé,
	 *   que la saisie d'une année civile ne couvre pas.
	 *
	 * @return array{rate: ?float, reason: string, activity: ?bool, startedAt: ?int, endDate: string, limitDate: string, receiptsRate: ?float, receiptsReason: string, receipts: ?float, years: list<int>, yearsMissing: list<int>, reference: string}
	 */
	public static function getSmallBusiness(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): array {

		$eStructure->expects(['startedAt']);
		$eFinancialYear->expects(['endDate', 'taxSystem', 'legalCategory']);

		$year = (int)substr($eFinancialYear['endDate'], 0, 4);

		$exemption = [
			'rate' => NULL,
			'reason' => self::RECEIPTS,
			'activity' => self::isActivityMet($eStructure['startedAt'], $eFinancialYear['endDate']),
			'startedAt' => $eStructure['startedAt'],
			'endDate' => $eFinancialYear['endDate'],
			'limitDate' => new \DateTimeImmutable($eFinancialYear['endDate'])->modify('+1 day -'.self::ACTIVITY_YEARS.' years')->format('Y-m-d'),
			'receiptsRate' => NULL,
			'receiptsReason' => self::RECEIPTS,
			'receipts' => NULL,
			'years' => range($year - self::RECEIPTS_YEARS, $year - 1),
			'yearsMissing' => [],
			'reference' => self::REFERENCE,
		];

		// Au micro, la moyenne de trois années est au plus de 129 200 € (article 69 du CGI, I), donc la somme des deux
		// dernières au plus de 387 600 €, et leur moyenne au plus de 193 800 €, sous le premier seuil
		if($eFinancialYear->isMicro()) {
			$exemption['receiptsRate'] = 1.0;
			$exemption['receiptsReason'] = self::MICRO;
		} else {
			self::applyReceipts($exemption, $eStructure, $eFinancialYear);
		}

		if($exemption['activity'] === FALSE) {
			$exemption['rate'] = 0.0;
			$exemption['reason'] = self::ACTIVITY;
		} else if($exemption['receiptsRate'] === NULL) {
			$exemption['reason'] = $exemption['receiptsReason'];
		} else if($exemption['activity'] === NULL) {
			$exemption['reason'] = ($eStructure['startedAt'] === NULL) ? self::STARTED_AT_MISSING : self::ACTIVITY_UNDECIDED;
		} else {
			$exemption['rate'] = $exemption['receiptsRate'];
			$exemption['reason'] = $exemption['receiptsReason'];
		}

		return $exemption;

	}

	/**
	 * Les cinq ans courent du début de l'activité à la clôture de l'exercice de réalisation
	 * (BOI-BIC-PVMV-40-10-10-20 § 150), de date à date : du 1er janvier N au 31 décembre N+1, deux années (§ 40).
	 * Seule l'année de création Y est connue, et l'activité a commencé entre le 1er janvier et le 31 décembre de Y :
	 * une clôture avant le 31/12/(Y+4) n'a jamais les cinq ans, une clôture à partir du 31/12/(Y+5) les a toujours.
	 * Entre les deux, l'année ne tranche pas, même pour un exercice civil.
	 */
	private static function isActivityMet(?int $startedAt, string $endDate): ?bool {

		if($startedAt === NULL) {
			return NULL;
		}

		$year = $startedAt + self::ACTIVITY_YEARS;

		if($endDate >= $year.'-12-31') {
			return TRUE;
		} else if($endDate < ($year - 1).'-12-31') {
			return FALSE;
		} else {
			return NULL;
		}

	}

	/**
	 * La moyenne des recettes HT des exercices clos au cours des deux années civiles qui précèdent la clôture de
	 * l'exercice de réalisation, chacun ramené à douze mois (article 151 septies du CGI, IV). Une année civile où ne
	 * se clôt aucun exercice de Ouvretaferme se lit dans les recettes saisies (`financialYear\Income`), sauf si elle
	 * précède l'année de création, dont les recettes sont nulles (BOI-BIC-PVMV-40-10-10-20 § 190).
	 *
	 * Les recettes annexes s'ajoutent tant que l'article 75 du CGI les rattache au bénéfice agricole : la carte
	 * des seuils en juge pour chaque exercice lu, sur sa propre fenêtre et en TTC (`ThresholdLib::getArticle75()`),
	 * et ce Lib ne refait pas sa mesure. Au-delà, chaque activité se compare à son seuil, ce qui n'est pas lu ici.
	 */
	private static function applyReceipts(array &$exemption, \structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): void {

		$isCivil = (substr($eFinancialYear['endDate'], 5) === '12-31');

		$cFinancialYearAll = \financialYear\FinancialYearLib::getAll();
		$cFinancialYearRead = $cFinancialYearAll->find(fn(\financialYear\FinancialYear $eFinancialYearAll) => in_array((int)substr($eFinancialYearAll['endDate'], 0, 4), $exemption['years'], TRUE));

		// Une année entièrement comprise dans un exercice de Ouvretaferme, sous un exercice de plus de douze mois, n'a
		// aucun exercice clos et rien ne lui manque : la moyenne ne porte que sur les exercices clos (IV ;
		// BOI-BIC-PVMV-40-10-10-20 § 490, exemple 2). Couverte en partie, elle laisse le reste à un exercice tenu hors
		// de Ouvretaferme, qui a pu s'y clôturer. Un exercice ouvert pendant l'année de création et qui la dépasse la
		// couvre, en supposant qu'il est le premier de la structure : rien ne le précède que des recettes nulles,
		// celles d'avant le début de l'activité (§ 190)
		$yearsCovered = array_values(array_filter($exemption['years'], fn(int $year) => $cFinancialYearAll->find(fn(\financialYear\FinancialYear $eFinancialYearAll) => (
			$eFinancialYearAll['startDate'] <= ($year === $eStructure['startedAt'] ? $year.'-12-31' : $year.'-01-01') and
			$eFinancialYearAll['endDate'] >= ($year + 1).'-01-01'
		))->notEmpty()));

		// Le remboursement forfaitaire de TVA du plan agricole n'est pas une recette (BOI-BIC-PVMV-40-10-10-20 § 420),
		// que les autres comptes lus par la carte des seuils sont
		$incomes = \overview\ThresholdLib::getIncomeByFinancialYear($cFinancialYearRead, [(string)\account\AccountSetting::PRODUCT_OPERATING_SUBVENTION_ACCOUNT_CLASS]);
		$yearsRead = array_map(fn(string $endDate) => (int)substr($endDate, 0, 4), $cFinancialYearRead->getColumn('endDate'));

		$amounts = [];

		foreach($cFinancialYearRead as $eFinancialYearRead) {

			$income = $incomes[$eFinancialYearRead['id']];
			$amount = $income[\financialYear\Income::AGRICULTURAL];
			$ancillary = array_sum(array_intersect_key($income, array_flip(\financialYear\Income::ANCILLARY)));

			if($ancillary !== 0.0) {

				$article75 = \overview\ThresholdLib::getArticle75($eStructure, $eFinancialYearRead);

				// Une structure sans activité annexe déclarée n'a pas de carte : rien à ajouter
				if($article75 !== []) {

					// Une société au micro-BA déclare toujours son annexe à part (BOI-BA-CHAMP-10-40 § 230)
					if(
						$article75[\overview\ThresholdLib::ARTICLE_75]['isCorporateTaxOnly'] or
						$article75[\overview\ThresholdLib::ARTICLE_75]['state'] !== \overview\ThresholdLib::UNDER
					) {
						$exemption['receiptsReason'] = self::ANCILLARY;
						return;
					}

					$amount += $ancillary;

				}

			}

			$amounts[] = $amount * 12 / TaxReturnLib::getProratedMonths($eFinancialYearRead['startDate'], $eFinancialYearRead['endDate']);

		}

		$yearsUnread = array_values(array_diff($exemption['years'], $yearsRead, $yearsCovered));

		$cIncome = \financialYear\IncomeLib::getByYears($yearsUnread);

		foreach($yearsUnread as $yearUnread) {

			if(
				$eStructure['startedAt'] !== NULL and
				$yearUnread < $eStructure['startedAt']
			) {
				$amounts[] = 0.0;
			} else if($cIncome->offsetExists($yearUnread)) {

				// Une année saisie ne dit pas si l'article 75 rattachait ses recettes annexes : sans exercice, la carte
				// des seuils ne la juge pas
				if($cIncome[$yearUnread]->find(fn(\financialYear\Income $eIncome) => $eIncome->isAgricultural() === FALSE and $eIncome['amountExcludingVat'] > 0)->notEmpty()) {
					$exemption['receiptsReason'] = self::ANCILLARY;
					return;
				}

				$amounts[] = $cIncome[$yearUnread]->offsetExists(\financialYear\Income::AGRICULTURAL) ? $cIncome[$yearUnread][\financialYear\Income::AGRICULTURAL]['amountExcludingVat'] : 0.0;

			} else if($isCivil) {
				$exemption['yearsMissing'][] = $yearUnread;
			} else {
				$exemption['receiptsReason'] = self::RECEIPTS_MISSING;
			}

		}

		if(
			$exemption['yearsMissing'] !== [] or
			$amounts === []
		) {
			$exemption['receiptsReason'] = self::RECEIPTS_MISSING;
		}

		if($exemption['receiptsReason'] === self::RECEIPTS_MISSING) {
			return;
		}

		$receipts = round(array_sum($amounts) / count($amounts), 2);

		// Un GAEC compte ses recettes au niveau du groupement, comme toute société de personnes (article 151 septies du
		// CGI, IV, dernier alinéa ; BOI-BIC-PVMV-40-10-10-20 § 670). Sa transparence (article L323-13 du code rural et
		// de la pêche maritime) ne fixe aucune modalité de ce seuil, et l'article 71 du CGI ne multiplie un seuil par le
		// nombre d'associés que pour le micro-BA et pour l'article 75
		$exemption['receipts'] = $receipts;
		$exemption['receiptsRate'] = self::getRate($receipts);

	}

	/** Les seuils comptent leur borne : « inférieures ou égales à » 350 000 € (article 151 septies du CGI, II, 1°). */
	private static function getRate(float $receipts): float {

		if($receipts <= self::TOTAL_LIMIT) {
			return 1.0;
		} else if($receipts >= self::PARTIAL_LIMIT) {
			return 0.0;
		} else {
			return round((self::PARTIAL_LIMIT - $receipts) / (self::PARTIAL_LIMIT - self::TOTAL_LIMIT), 4);
		}

	}

	/**
	 * Le taux d'une cession, sur la ligne que la liasse classe (`FixedAssetLib::getAssetDisposal()`), avec son
	 * compte, son motif et sa durée de détention :
	 *
	 * - un sinistre se passe des cinq ans (article 151 septies du CGI, V) et garde le taux de ses recettes, pour sa
	 *   seule plus-value (BOI-BIC-PVMV-40-10-10-30 § 30) ;
	 * - un terrain garde son taux, sauf s'il est à bâtir (article 1594-0 G du CGI, A), ce que Ouvretaferme ne sait
	 *   pas : `isLand` le fait dire ;
	 * - un matériel roulant acquis lors d'un exercice au titre duquel la DEP a été rapportée, et cédé dans les deux
	 *   ans, n'est pas exonéré (article 73 du CGI, II, 4). Les exceptions de l'alinéa (départ à la retraite,
	 *   transmission à titre gratuit, apport de l'exploitation ou d'une branche complète d'activité à une société,
	 *   dissolution, décès) ne se lisent pas dans Ouvretaferme : l'apport d'une fiche seule n'en est pas un
	 *   (BOI-BA-BASE-30-45-30 § 320), et la cession reste à vérifier. Un exercice d'acquisition absent de Ouvretaferme
	 *   laisse la DEP inconnue, et la cession à vérifier aussi. La ligne de FP lue (`EntryLib::getDepReported()`)
	 *   additionne la DEP, la DPI et la DPA : une DPI ou une DPA rapportée met la cession à vérifier de même.
	 *
	 * @return array{rate: ?float, reason: string, isLand: bool}
	 */
	public static function applyToAsset(array $exemption, array $disposal): array {

		$asset = [
			'rate' => $exemption['rate'],
			'reason' => $exemption['reason'],
			'isLand' => \account\AccountLabelLib::isFromClass((string)$disposal['accountLabel'], (string)\account\AccountSetting::ASSET_LANDS_CLASS),
		] + $exemption;

		if(
			$disposal['disposalReason'] === \asset\Asset::LOSS and
			$exemption['activity'] !== TRUE
		) {
			$asset['rate'] = $exemption['receiptsRate'];
			$asset['reason'] = ($exemption['receiptsRate'] > 0.0) ? self::LOSS : $exemption['receiptsReason'];
		}

		if(
			$asset['rate'] !== NULL and
			$asset['rate'] > 0.0
		) {

			$reasonDep = self::getDepReason($disposal);

			if($reasonDep !== NULL) {
				$asset['rate'] = NULL;
				$asset['reason'] = $reasonDep;
			}

		}

		return $asset;

	}

	/** `DEP`, `DEP_UNREAD` quand l'exercice d'acquisition n'est pas dans Ouvretaferme, ou NULL hors exclusion. */
	private static function getDepReason(array $disposal): ?string {

		if(
			$disposal['isClassified'] === FALSE or
			$disposal['isHeldTwoYears'] or
			\account\AccountLabelLib::isFromClasses((string)$disposal['accountLabel'], self::DEP_ROLLING_CLASSES) === FALSE
		) {
			return NULL;
		}

		$eFinancialYearAcquisition = \financialYear\FinancialYearLib::getByDate($disposal['entryDate']);

		if($eFinancialYearAcquisition->empty()) {
			return self::DEP_UNREAD;
		} else if(EntryLib::getDepReported($eFinancialYearAcquisition) > 0.0) {
			return self::DEP;
		} else {
			return NULL;
		}

	}

	/**
	 * Les montants exonérés de l'exercice, pour les lignes 7 de la page 1 de la 2139 : le taux appliqué aux plus-values
	 * nettes à court et à long terme, après compensation avec les moins-values de même nature (article 151 septies du
	 * CGI, VI), en euros entiers. Les cessions reçues sont celles du cadre E, telles que la liasse les classe ; un
	 * abattement fiche par fiche, qui précède la compensation, s'applique sur elles avant l'appel. Les reprises de
	 * provision de titre en sont écartées (W) : `long` est le net exonérable et non le net à long terme du cadre E,
	 * que FixedAssetLib::getDisposalTotals() rend.
	 *
	 * Ce qui est « à vérifier » se lit sur les montants NULL, jamais sur le taux. Une cession à vérifier laisse
	 * l'exercice à vérifier, avec sa raison. Sans les cinq ans, seuls les sinistres sont exonérés, sur la plus-value
	 * nette de leurs plus et moins-values (BOI-BIC-PVMV-40-10-10-30 § 30), que le net de l'exercice borne. Hors
	 * conditions, les montants sont nuls, avec leur raison. Un terme dont le net n'est pas positif rend 0, même sous
	 * un taux à vérifier : il n'y a rien à exonérer. Quand aucun des deux termes n'est positif, c'est la raison de
	 * l'exercice, avant toute condition, qu'aucune ne peut changer.
	 *
	 * Le reste de getSmallBusiness() suit, pour que la note et le panneau de la liasse disent ce qui fonde le taux, et
	 * `recovery` dit les reprises de provision de titre écartées du net exonérable.
	 *
	 * @return array{rate: ?float, reason: string, short: int, long: int, recovery: int, shortExempt: ?int, longExempt: ?int, activity: ?bool, startedAt: ?int, endDate: string, limitDate: string, receiptsRate: ?float, receiptsReason: string, receipts: ?float, years: list<int>, yearsMissing: list<int>, reference: string}
	 */
	public static function applyAmounts(array $exemption, array $disposals): array {

		$totalsDisposal = FixedAssetLib::getDisposalTotals($disposals);

		// W : la reprise d'une provision de titre rejoint le long terme par assimilation (article 39 du CGI, 1, 5°), sans
		// être une plus-value de cession, la seule que le II exonère (BOI-BIC-PVMV-40-10-10-10 § 370, déduit et non lu
		// en toutes lettres) : elle reste hors du net exonérable. La dotation y entre et le diminue, par un choix de
		// prudence validé le 20/10/2026 et non par une règle lue : le montant exonéré n'excède jamais ce qu'il devrait
		// être.
		$disposals = array_values(array_filter(
			$disposals,
			fn(array $disposal) => $disposal['type'] !== 'provision' or $disposal['way'] === FixedAssetLib::PROVISION_DOTATION
		));

		$totals = FixedAssetLib::getDisposalTotals($disposals);

		$amounts = [
			'short' => $totals['short'],
			'long' => $totals['long'],
			'recovery' => $totalsDisposal['long'] - $totals['long'],
			'shortExempt' => NULL,
			'longExempt' => NULL,
		] + $exemption;

		if($totals['short'] <= 0 and $totals['long'] <= 0) {
			$amounts['reason'] = self::NO_GAIN;
			$amounts['shortExempt'] = 0;
			$amounts['longExempt'] = 0;
			return $amounts;
		}

		$disposalsLoss = [];
		$isLossExempt = FALSE;

		foreach($disposals as $disposal) {

			if($disposal['isClassified'] === FALSE) {
				continue;
			}

			// Le net du sinistre compte ses moins-values comme ses plus-values
			if($disposal['disposalReason'] === \asset\Asset::LOSS) {
				$disposalsLoss[] = $disposal;
			}

			if($disposal['result'] <= 0.0) {
				continue;
			}

			$asset = self::applyToAsset($exemption, $disposal);

			// Une cession à vérifier laisse tout l'exercice à vérifier, le net d'un sinistre lu avant elle compris
			if($asset['rate'] === NULL) {
				$amounts['rate'] = NULL;
				$amounts['reason'] = $asset['reason'];
				$isLossExempt = FALSE;
				break;
			}

			if($asset['reason'] === self::LOSS) {
				$isLossExempt = TRUE;
			}

		}

		if($isLossExempt) {

			$totalsLoss = FixedAssetLib::getDisposalTotals($disposalsLoss);

			$amounts['rate'] = $exemption['receiptsRate'];
			$amounts['reason'] = self::LOSS;
			$amounts['shortExempt'] = self::getExempt($amounts['rate'], min($totalsLoss['short'], $totals['short']));
			$amounts['longExempt'] = self::getExempt($amounts['rate'], min($totalsLoss['long'], $totals['long']));

			return $amounts;

		}

		$amounts['shortExempt'] = self::getExempt($amounts['rate'], $totals['short']);
		$amounts['longExempt'] = self::getExempt($amounts['rate'], $totals['long']);

		return $amounts;

	}

	/**
	 * Ce qui reste imposable de chaque terme du 2139-Bis après le montant exonéré calculé, pour le panneau de la liasse :
	 * NULL quand ce montant est à vérifier, ou que le terme n'a pas de plus-value nette.
	 *
	 * @param array $amounts Les montants exonérés (applyAmounts())
	 * @param array $disposalTotals Les totaux du cadre E (FixedAssetLib::getDisposalTotals())
	 * @return array{short: ?int, long: ?int}
	 */
	public static function getTaxed(array $amounts, array $disposalTotals): array {

		$taxed = [];

		foreach(['short' => 'shortExempt', 'long' => 'longExempt'] as $term => $key) {
			$taxed[$term] = ($amounts[$key] === NULL or $disposalTotals[$term] <= 0) ? NULL : $disposalTotals[$term] - $amounts[$key];
		}

		return $taxed;

	}

	/**
	 * Ce que l'écran d'une exonération propose, sur la fiche, au panneau Céder et à la liasse : l'article qui la
	 * porte, et la saisie de ce qui manque pour la trancher, à qui peut la faire. Une année sans recette se saisit
	 * par qui peut créer les recettes d'une année que la saisie accepte (`yearsWritable`), et les autres
	 * (`yearsUnwritable`) laissent la part exonérée à la déclaration de résultats (`isLeftToTaxReturn`), dans la
	 * liasse de l'exercice quand ses cases s'écrivent par qui consulte (`canTaxReturn`) ; l'année de création, par
	 * qui gère la structure et peut changer sa présentation.
	 */
	public static function applyLinks(array $exemption, \structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): array {

		$exemption['url'] = \law\ReferenceLib::getUrl($exemption['reference'], \law\ReferenceLib::getVersion($exemption['reference']));
		$exemption['yearsWritable'] = new \financialYear\Income()->assertCreate()
			? array_values(array_filter($exemption['yearsMissing'], fn(int $year) => \financialYear\IncomeLib::acceptYear($year)))
			: [];
		$exemption['yearsUnwritable'] = array_values(array_diff($exemption['yearsMissing'], $exemption['yearsWritable']));
		$exemption['canWriteStartedAt'] = (
			$eStructure->canManage() and
			$eStructure->acceptPresentation()
		);
		$exemption['eFinancialYear'] = $eFinancialYear;
		$exemption['isLeftToTaxReturn'] = self::isLeftToTaxReturn($exemption);
		$exemption['canTaxReturn'] = (
			$exemption['isLeftToTaxReturn'] and
			$eFinancialYear->notEmpty() and
			$eFinancialYear->acceptTaxReturn() and
			new Entry(['isDeposited' => DepositLib::getCurrent($eFinancialYear)->notEmpty()])->assertWrite()
		);

		return $exemption;

	}

	/**
	 * La part exonérée revient à la déclaration de résultats quand Ouvretaferme ne peut pas la trancher : une
	 * activité annexe, une déduction pour épargne de précaution possible, ou des recettes manquantes qu'aucune saisie
	 * ne remplace. Des recettes toutes saisissables se saisissent, et le calcul les reprend.
	 */
	private static function isLeftToTaxReturn(array $exemption): bool {

		if($exemption['reason'] === self::RECEIPTS_MISSING) {
			return (
				$exemption['yearsMissing'] === [] or
				$exemption['yearsWritable'] !== $exemption['yearsMissing']
			);
		} else {
			return in_array($exemption['reason'], [self::ANCILLARY, self::DEP, self::DEP_UNREAD], TRUE);
		}

	}

	/**
	 * Une moins-value nette reste déductible ou reportable (BOI-BIC-PVMV-40-10-10-30 § 10) : rien ne s'exonère, et
	 * un taux à vérifier n'y a rien à décider. La case de la liasse dit alors 0, jamais une case vide.
	 */
	private static function getExempt(?float $rate, int $net): ?int {

		if($net <= 0) {
			return 0;
		} else if($rate === NULL) {
			return NULL;
		} else {
			return (int)round($rate * $net);
		}

	}

}
?>
