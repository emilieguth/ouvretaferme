<?php
namespace taxReturn;

/**
 * Le 2139-Bis de la liasse fiscale (incrément 2) : le cadre D, immobilisations et amortissements,
 * calculé depuis les comptes, et le cadre E, plus-values et moins-values, calculé depuis le
 * registre des immobilisations.
 *
 * Spécification et planche validées le 25/09/2026 (règles R31 à R43 et R50 à R52).
 *
 * Le cadre D se remplit par compte et non par bien (U1) : il reste ainsi d'accord avec la 2139-A,
 * et il marche chez une structure reprise d'un cabinet qui n'a aucune fiche au registre. Le cadre E
 * ne peut venir que du registre : le classement en court terme et long terme demande la date
 * d'entrée et les amortissements de chaque bien, que les comptes ne connaissent pas. Une cession
 * écrite en 757 ou 775 sans fiche est montrée, à classer (R43).
 *
 * Le classement (classify()) et le cadre D sont purs, et se testent sans base (FixedAsset.t.php). Ce
 * qui lit le registre et les exercices se teste dans FixedAssetReputed.t.php.
 */
class FixedAssetLib {

	/**
	 * Les comptes du cadre D (R32). Les immobilisations financières (26, 27) ne s'amortissent pas et
	 * restent en AU sur la 2139-A (U4).
	 */
	const ACCOUNTS = ['20', '21', '22', '23', '24', '25'];

	const AMORTIZATION_ACCOUNT = '28';

	/**
	 * Les comptes où s'écrit le produit d'une cession : 757 depuis 2025, 775 avant (CL-83).
	 */
	const DISPOSAL_ACCOUNTS = ['757', '775'];

	/**
	 * Les comptes débités de la valeur nette d'un bien sorti : 657 depuis 2025, 675 avant
	 * (règlement ANC 2022-06).
	 */
	const NET_VALUE_ACCOUNTS = ['657', '675'];

	/**
	 * Le code sous lequel s'enregistrent les amortissements différés d'un bien cédé, avec le numéro de
	 * sa fiche pour clé. Ils n'ont jamais été comptabilisés, le registre ne peut donc pas les connaître.
	 */
	const DEFERRED = 'deferred';

	/**
	 * I11 : le produit des titres cédés s'écrit en 7671, leur valeur comptable en 6671 (plan agricole,
	 * règlement ANC 2022-06). Une vente que le panneau Céder écrit se rattache à la fiche du titre, et se lit
	 * sur elle ; celle saisie au livre journal ne se rattache à aucune fiche, et se lit sur ces comptes.
	 */
	const TITLE_PRODUCT_ACCOUNT = '7671';

	/**
	 * I11 : le 767 sans subdivision, seul compte de produits financiers de cession que portent la plupart
	 * des plans installés. Il ne classe rien, il empêche seulement une valeur comptable du même jour de passer
	 * pour une sortie à prix nul.
	 */
	const TITLE_PRODUCT_PARENT_ACCOUNT = '767';

	const TITLE_NET_VALUE_ACCOUNT = '6671';

	/**
	 * I11 : le code sous lequel s'enregistre la date d'acquisition de titres cédés, que les écritures ne
	 * portent pas, avec pour clé le numéro de l'écriture qui fait la ligne du cadre E.
	 */
	const TITLE_ENTRY = 'titleEntry';

	/**
	 * I11 : les quatre raisons qui laissent une cession de titres à classer.
	 */
	const TITLE_ENTRY_MISSING = 'entryMissing';
	const TITLE_NET_VALUE_MISSING = 'netValueMissing';
	const TITLE_AMBIGUOUS = 'ambiguous';
	const TITLE_PRODUCT_UNREAD = 'productUnread';

	const DOTATION_ACCOUNT = '6811';

	/**
	 * Les trois lignes de provision d'une fiche de titre au cadre E (getProvisions()) : la dotation et la reprise de
	 * l'exercice, et la reprise de la dépréciation de la part cédée à la sortie.
	 */
	const PROVISION_DOTATION = 'dotation';
	const PROVISION_RECOVERY = 'recovery';
	const PROVISION_DISPOSAL = 'disposal';

	const SHORT_GAIN = 'shortGain';
	const LONG_GAIN = 'longGain';
	const SHORT_LOSS = 'shortLoss';
	const LONG_LOSS = 'longLoss';

	/**
	 * Les colonnes 12 à 15 du cadre E, dans l'ordre du formulaire.
	 */
	const COLUMNS = [
		self::SHORT_GAIN => 12,
		self::LONG_GAIN => 13,
		self::SHORT_LOSS => 14,
		self::LONG_LOSS => 15,
	];

	/**
	 * Y16 : les comptes dont les biens ne s'amortissent jamais, quel que soit le mode de la fiche
	 * (arbitrage Y16 du 29/09/2026). Le terrain (211) et ses plantations non amortissables (2125), le
	 * droit au bail (206), le fonds (207), les améliorations du fonds (217), les immobilisations en cours
	 * (23) et financières (26, 27). L'amélioration du fonds « ne peut pas donner lieu à amortissement et
	 * elle doit figurer aux bilans ultérieurs pour le même montant » (BOI-BA-BASE-20-10-20 § 400).
	 * Une cession de titres se lit sur son 7671 ou son 6671, qui portent donc la nature des 26 et 27 (I11).
	 */
	const NATURE_NOT_AMORTIZABLE = ['206', '207', '211', '2125', '217', '23', '26', '27', self::TITLE_PRODUCT_ACCOUNT, self::TITLE_NET_VALUE_ACCOUNT];

	/**
	 * Y16 : les comptes dont les biens s'amortissent toujours, sauf ceux de NATURE_NOT_AMORTIZABLE et de
	 * NATURE_PENDING.
	 */
	const NATURE_AMORTIZABLE = ['20', '21', '24'];

	/**
	 * Y16 : les comptes dont la nature attend l'avis de l'expert (E9), le 212 qui n'est ni 2121 ni 2125.
	 * Leur cession suit la règle de la fiche et porte l'alerte `disposalNature`.
	 */
	const NATURE_PENDING = ['212'];

	/**
	 * Les quatre cas de R39 (BOI-BA-BASE-20-20-30-10, § 10 à 30).
	 */
	const HELD_SHORT = 'heldShort';
	const AMORTIZABLE_GAIN = 'amortizableGain';
	const AMORTIZABLE_LOSS = 'amortizableLoss';
	const NOT_AMORTIZABLE = 'notAmortizable';

	/**
	 * Le cadre D, une ligne par compte d'immobilisation qui porte un solde à la fin de l'exercice ou
	 * qu'une écriture de l'exercice a mouvementé (R31, R33) : un compte soldé par une cession garde sa
	 * ligne l'année de la sortie (I6, arbitrage du 29/09/2026).
	 *
	 * La colonne 7 prend les amortissements cumulés à l'ouverture, soit les à-nouveaux créditeurs des
	 * comptes 28 de la ligne, et la colonne 8 leurs crédits de l'exercice, biens cédés compris (I6).
	 * Quand un bien sort, 7 + 8 dépasse donc les amortissements de la 2139-A de ceux du bien sorti (R34).
	 *
	 * Un compte 28 qu'aucun compte d'immobilisation ne porte en propre, mais dont plusieurs prolongent la
	 * classe (2818 pour 2181 et 2182), amortit la classe entière : le plan comptable ventile 281 comme 21
	 * (e12). Ces comptes forment alors une seule ligne, nommée par la classe. Un 281 ou un 284 nu ne
	 * ventile rien : il fait sa propre ligne, sans valeur brute, et Y3 demande sa ventilation.
	 *
	 * @param array $balances Les soldes de TaxReturnLib::getBalances(), débit moins crédit
	 * @param array $movements Les mouvements de TaxReturnLib::getMovements()
	 * @param bool $hasVat L'assujettissement à la TVA au début de l'exercice
	 *
	 * - `column` : 5 si la structure est assujettie, 3 sinon ;
	 * - `rows` : pour chaque ligne, sa valeur brute au centime, ses comptes d'immobilisation avec leur
	 *   solde, ses comptes d'amortissement avec leurs à-nouveaux et leurs dotations, les colonnes 7 et 8 au
	 *   centime (NULL sans compte d'amortissement) et les cases arrondies ; à la suite, les comptes
	 *   d'amortissement nus, dont la valeur brute est NULL ;
	 * - `cases` : les totaux, qui additionnent les cases arrondies (R50) ;
	 * - `dotations` : le total de la colonne 8 au centime, que R36 compare au 6811.
	 */
	public static function computeFixedAssets(array $balances, array $movements, bool $hasVat): array {

		$rows = [];

		foreach($movements as $accountLabel => $movement) {

			$accountLabel = (string)$accountLabel;

			if(self::startsWith($accountLabel, self::ACCOUNTS) === FALSE) {
				continue;
			}

			$balance = $balances[$accountLabel] ?? 0.0;

			if($balance === 0.0 and $movement['debit'] === 0.0 and $movement['credit'] === 0.0) {
				continue;
			}

			$rows[$accountLabel] = [
				'gross' => $balance,
				'assets' => [$accountLabel => $balance],
				'amortizations' => [],
			];

		}

		ksort($rows, SORT_STRING);

		$assetLabels = array_map(strval(...), array_keys($rows));

		$bare = [];
		$classes = [];

		foreach($movements as $accountLabel => $movement) {

			$accountLabel = (string)$accountLabel;

			if(str_starts_with($accountLabel, self::AMORTIZATION_ACCOUNT) === FALSE) {
				continue;
			}

			$amortization = [
				'balance' => round(-($balances[$accountLabel] ?? 0.0), 2),
				'opening' => round(-$movement['opening'], 2),
				'dotation' => round($movement['credit'], 2),
				'reversal' => round($movement['debit'], 2),
			];

			$assetLabel = self::getAmortizedAccount($accountLabel, $assetLabels);

			if($assetLabel !== NULL) {
				$rows[$assetLabel]['amortizations'][$accountLabel] = $amortization;
				continue;
			}

			$class = '2'.mb_substr(rtrim($accountLabel, '0'), 2);
			$covered = array_values(array_filter($assetLabels, fn($assetLabel) => str_starts_with($assetLabel, $class)));

			// Un compte d'amortissement dont aucun bien n'est à l'actif ni sorti dans l'exercice ne fait pas
			// de ligne : sa dotation éventuelle manque alors à la colonne 8, et R36 le montre
			if($covered === []) {
				continue;
			}

			// La classe d'un 281 nu est 21, celle d'un 28 nu est 2 : rien de ventilé
			if(mb_strlen($class) <= 2) {
				$bare[$accountLabel] = [
					'gross' => NULL,
					'assets' => [],
					'amortizations' => [$accountLabel => $amortization],
				];
			} else if(count($covered) === 1) {
				$rows[$covered[0]]['amortizations'][$accountLabel] = $amortization;
			} else {
				$classes[$class]['covered'] = $covered;
				$classes[$class]['amortizations'][$accountLabel] = $amortization;
			}

		}

		// Une classe contenue dans une autre (2154 dans 215, quand 28154 et 2815 amortissent tous deux sans
		// compte d'immobilisation en propre) se fond dans la plus large, qui couvre déjà tous ses comptes :
		// deux lignes se disputeraient sinon les mêmes biens
		uksort($classes, fn($class1, $class2) => mb_strlen($class1) <=> mb_strlen($class2) ?: strcmp($class1, $class2));

		foreach(array_keys($classes) as $class) {

			foreach(array_keys($classes) as $parent) {

				if($parent !== $class and str_starts_with($class, $parent)) {
					$classes[$parent]['amortizations'] += $classes[$class]['amortizations'];
					unset($classes[$class]);
					break;
				}

			}

		}

		foreach($classes as $class => ['covered' => $covered, 'amortizations' => $amortizations]) {

			$row = [
				'gross' => 0.0,
				'assets' => [],
				'amortizations' => $amortizations,
			];

			foreach($covered as $assetLabel) {
				$row['gross'] = round($row['gross'] + $rows[$assetLabel]['gross'], 2);
				$row['assets'] += $rows[$assetLabel]['assets'];
				$row['amortizations'] += $rows[$assetLabel]['amortizations'];
				unset($rows[$assetLabel]);
			}

			$rows[$class] = $row;

		}

		ksort($rows, SORT_STRING);
		ksort($bare, SORT_STRING);

		$rows += $bare;

		$cases = [
			'gross' => 0,
			'previous' => 0,
			'dotation' => 0,
		];

		$dotations = 0.0;

		foreach($rows as $accountLabel => $row) {

			if($row['amortizations'] === []) {
				$previous = NULL;
				$dotation = NULL;
				$reversal = NULL;
			} else {
				$previous = round(array_sum(array_column($row['amortizations'], 'opening')), 2);
				$dotation = round(array_sum(array_column($row['amortizations'], 'dotation')), 2);
				$reversal = round(array_sum(array_column($row['amortizations'], 'reversal')), 2);
				$dotations += $dotation;
			}

			$rows[$accountLabel]['previous'] = $previous;
			$rows[$accountLabel]['dotation'] = $dotation;
			// Hors du cadre D, la reprise des biens sortis est ce qui sépare 7 + 8 du solde des comptes 28 (R34)
			$rows[$accountLabel]['reversal'] = $reversal;
			$rows[$accountLabel]['cases'] = [
				'gross' => ($row['gross'] === NULL) ? NULL : (int)round($row['gross']),
				'previous' => ($previous === NULL) ? NULL : (int)round($previous),
				'dotation' => ($dotation === NULL) ? NULL : (int)round($dotation),
			];

			foreach($rows[$accountLabel]['cases'] as $case => $value) {
				$cases[$case] += (int)$value;
			}

		}

		return [
			'column' => match($hasVat) {
				TRUE => 5,
				FALSE => 3,
			},
			'rows' => $rows,
			'cases' => $cases,
			'dotations' => round($dotations, 2),
		];

	}

	/**
	 * Le compte d'immobilisation qu'amortit un compte 28, parmi ceux de l'exercice.
	 *
	 * Le plan d'Ouvretaferme insère un 8 après le premier chiffre (2154 → 28154,
	 * AccountLabelLib::getAmortizationClassFromClass()), mais un plan repris d'un cabinet ne le fait
	 * pas toujours : une structure amortit son 21540080 au 28154080, là où la règle donnerait 28154008. On
	 * cherche donc le même compte aux zéros de fin près, puis le seul compte qui porte les mêmes
	 * chiffres hors zéros, puis le compte le plus long dont il est le prolongement.
	 */
	public static function getAmortizedAccount(string $amortizationLabel, array $assetLabels): ?string {

		$class = '2'.mb_substr(rtrim($amortizationLabel, '0'), 2);

		foreach($assetLabels as $assetLabel) {
			if(rtrim((string)$assetLabel, '0') === $class) {
				return (string)$assetLabel;
			}
		}

		$digits = str_replace('0', '', $class);
		$same = array_values(array_filter($assetLabels, fn($assetLabel) => str_replace('0', '', (string)$assetLabel) === $digits));

		if(count($same) === 1) {
			return (string)$same[0];
		}

		$found = NULL;

		foreach($assetLabels as $assetLabel) {

			$assetClass = rtrim((string)$assetLabel, '0');

			if(
				str_starts_with($class, $assetClass) and
				($found === NULL or mb_strlen($assetClass) > mb_strlen(rtrim($found, '0')))
			) {
				$found = (string)$assetLabel;
			}

		}

		return $found;

	}

	/**
	 * Les cessions de l'exercice, dans l'ordre des dates : les biens sortis du registre pendant
	 * l'exercice (R37), puis les écritures au crédit de 757 ou 775 qu'aucune fiche ne porte (R43),
	 * puis les mises au rebut sans fiche, et les mouvements de provision des titres (getProvisions()).
	 *
	 * Une mise au rebut est assimilée à une cession, sa perte est une moins-value
	 * (BOI-BIC-PVMV-10-10-20 § 550) : elle ne laisse aucun produit, seulement la valeur nette au débit
	 * de 657 ou 675. Un débit qu'accompagne le même jour un produit sans fiche est la valeur nette de
	 * cette vente-là, déjà présente par son produit.
	 *
	 * Les montants d'un bien sortent du registre tel que l'affiche le tableau des amortissements
	 * (AmortizationLib::getByFinancialYear()) (R52), et une cession partielle y est déjà ramenée à la
	 * part sortie. Seuls les exercices au micro ou au livre des recettes s'en écartent : les
	 * amortissements de la fiche y sont remplacés par le linéaire réputé (getReputed()).
	 *
	 * @param array $amortizations Les lignes de AmortizationLib::getByFinancialYear($eFinancialYear, 'asset')
	 */
	public static function getDisposals(\financialYear\FinancialYear $eFinancialYear, array $amortizations): array {

		$financialYears = self::getFinancialYears();
		$deferred = EntryLib::getDeferred($eFinancialYear);

		$disposals = [];

		$amortizationsDisposed = array_values(array_filter($amortizations, fn(array $amortization) => self::isDisposedIn($amortization['asset'], $eFinancialYear)));
		$charges = self::getLossCharges(array_map(fn(array $amortization) => $amortization['asset']['id'], array_filter($amortizationsDisposed, fn(array $amortization) => $amortization['asset']['disposalReason'] === \asset\Asset::LOSS)));

		foreach($amortizationsDisposed as $amortization) {

			$eAsset = $amortization['asset'];

			if($eAsset['disposalReason'] === \asset\Asset::LOSS) {
				$disposals[] = self::classifyLoss($eAsset, $amortization, $financialYears, $deferred[$eAsset['id']] ?? 0.0, $eFinancialYear, $eFinancialYear, FALSE, self::getLossCharge($charges, $eAsset, $eFinancialYear));
			} else {
				$disposals[] = self::classifyAsset($eAsset, $amortization, $financialYears, $deferred[$eAsset['id']] ?? 0.0);
			}

		}

		$disposals = array_merge($disposals, self::getIndemnityDisposals($eFinancialYear, $financialYears, $deferred), self::getProvisions($eFinancialYear, $amortizations));

		$cOperation = \journal\Operation::model()
			->select(['id', 'date', 'accountLabel', 'description', 'amount', 'type'])
			->whereFinancialYear($eFinancialYear)
			->where(new \Sql('SUBSTRING(accountLabel, 1, 3)'), 'IN', array_merge(self::DISPOSAL_ACCOUNTS, self::NET_VALUE_ACCOUNTS, [self::TITLE_PRODUCT_PARENT_ACCOUNT, mb_substr(self::TITLE_NET_VALUE_ACCOUNT, 0, 3)]))
			->getCollection();

		$linkedIds = \journal\OperationAsset::model()
			->select(['operation'])
			->whereOperation('IN', $cOperation->getIds())
			->whereMode(\journal\OperationAsset::DISPOSAL)
			->getCollection()
			->getColumnCollection('operation')
			->getIds();

		$operations = [];

		foreach($cOperation as $eOperation) {

			if(in_array($eOperation['id'], $linkedIds)) {
				continue;
			}

			$operations[] = [
				'id' => $eOperation['id'],
				'accountLabel' => $eOperation['accountLabel'],
				'description' => $eOperation['description'],
				'date' => $eOperation['date'],
				'amount' => (float)$eOperation['amount'],
				'type' => $eOperation['type'],
			];

		}

		$disposals = array_merge($disposals, self::getDisposalsWithoutAsset($operations), self::getTitleDisposals($operations, EntryLib::getTitleEntries($eFinancialYear)));

		usort($disposals, fn($disposal1, $disposal2) => strcmp($disposal1['date'], $disposal2['date']));

		return $disposals;

	}

	/**
	 * La cession d'une fiche, classée comme au cadre E de l'exercice où elle sort : c'est par ici que
	 * la fiche d'immobilisation lit sa plus-value, pour qu'elle et la liasse donnent le même chiffre.
	 * Un sinistre dont l'assureur accorde l'indemnité après l'exercice de la sortie fait exception : la
	 * fiche porte la cession entière, que la liasse constate dans l'exercice de l'accord (classifyLoss()),
	 * avec les amortissements différés saisis à la liasse de cet exercice.
	 * Rend un tableau vide quand la fiche ne sort pas pendant cet exercice.
	 *
	 * La ligne du registre est celle que lit la liasse (R52), calculée pour la seule fiche sur une copie
	 * projetée comme le registre projette les siennes. La fiche reçue fait foi, et non sa ligne en base :
	 * le panneau de cession la passe sortie en mémoire seulement, par une simulation.
	 */
	public static function getAssetDisposal(\asset\Asset $eAsset, \financialYear\FinancialYear $eFinancialYear): array {

		if(self::isDisposedIn($eAsset, $eFinancialYear) === FALSE) {
			return [];
		}

		$eAssetProjected = \asset\AssetLib::getPartialDisposalProjection($eAsset, $eFinancialYear);

		$amortization = \asset\AmortizationLib::getRegisterRow($eAssetProjected, $eFinancialYear);

		$eFinancialYearDeferred = $eFinancialYear;

		if(
			$eAsset['disposalReason'] === \asset\Asset::LOSS and
			$eAsset['indemnityDate'] !== NULL and
			$eAsset['indemnityDate'] > $eFinancialYear['endDate']
		) {
			$eFinancialYearDeferred = \financialYear\FinancialYearLib::getByDate($eAsset['indemnityDate']);
		}

		$deferred = $eFinancialYearDeferred->empty() ? 0.0 : (EntryLib::getDeferred($eFinancialYearDeferred)[$eAsset['id']] ?? 0.0);

		return self::classifyAsset($eAssetProjected, $amortization, self::getFinancialYears(), $deferred);

	}

	/**
	 * Une fiche vendue ou mise au rebut pendant l'exercice.
	 */
	private static function isDisposedIn(\asset\Asset $eAsset, \financialYear\FinancialYear $eFinancialYear): bool {

		return (
			$eAsset['endedDate'] !== NULL and
			$eAsset['endedDate'] >= $eFinancialYear['startDate'] and
			$eAsset['endedDate'] <= $eFinancialYear['endDate'] and
			in_array($eAsset['status'], [\asset\Asset::SOLD, \asset\Asset::SCRAPPED], TRUE)
		);

	}

	/**
	 * Le classement d'une cession du registre depuis sa ligne au registre de l'exercice de sortie.
	 * Les amortissements des exercices au micro ou au livre des recettes y sont remplacés par les
	 * amortissements linéaires réputés (getReputed()).
	 *
	 * `resultWithRecovery` ne parle que de la sortie : une fiche sortie ne reçoit plus aucun mouvement de dépréciation à
	 * partir du jour de sa sortie, ses seuls mouvements de l'exercice sont donc la cession et la reprise qu'elle écrit. La
	 * dotation de la part conservée d'une cession partielle reste sur sa nouvelle fiche, et se lit au cadre E (getProvisions()).
	 *
	 * @param array $amortization La ligne de la fiche dans AmortizationLib::getByFinancialYear()
	 * @param array $financialYears Les exercices de la structure, de getFinancialYears()
	 * @param float $deferred Les amortissements différés saisis pour la fiche à la liasse
	 */
	public static function classifyAsset(\asset\Asset $eAsset, array $amortization, array $financialYears, float $deferred): array {

		$entryDate = $eAsset['acquisitionDate'] ?? $eAsset['startDate'];
		$reputed = self::getReputed($eAsset, $eAsset['endedDate'], $financialYears);
		// Le réintégré que le fiscal n'a pas encore déduit hors comptabilité (BOI-BIC-AMT-10-40-10 § 40) : les exercices
		// d'avant la sortie en ont déduit une part en FR, et la cession déduit le reste, période de sortie comprise
		// (`AmortizationLib::getRegisterRow()`), en FR aussi, le résultat comptable n'en tenant pas compte
		// (getExcessReintegration()).
		$reintegrated = round($amortization['reintegratedOnDisposal'] - $reputed['replaced']['reintegrated'], 2);
		$excessRemaining = round((float)$amortization['excess']['endFinancialYearValue'] - $reputed['replaced']['excess'], 2);

		$disposal = self::classify([
			'type' => 'asset',
			'asset' => $eAsset['id'],
			'accountLabel' => $eAsset['accountLabel'],
			'description' => $eAsset['description'],
			'date' => $eAsset['endedDate'],
			'disposalReason' => $eAsset['disposalReason'],
			'price' => self::getPrice($eAsset),
			'gross' => (float)$eAsset['value'],
			'economic' => round((float)$amortization['economic']['endFinancialYearValue'] - $reputed['replaced']['economic'], 2),
			// Le dérogatoire déduit : ce que le 145 porte, moins l'excédent comptable réintégré (BOI-BIC-AMT-10-40-10 § 40),
			// hors des périodes que l'amortissement réputé remplace, qui n'ont ni l'un ni l'autre. Ses deux termes
			// sont rendus à part, pour le détail de la cession qui les affiche chacun sur sa ligne.
			'excess' => round($excessRemaining - $reintegrated, 2),
			'excessRemaining' => $excessRemaining,
			'reintegrated' => $reintegrated,
			'deferred' => $deferred,
			'reputed' => $reputed['reputed'],
			'fiscalBefore' => $reputed['fiscalBefore'],
			'reputedFrom' => $reputed['reputedFrom'],
			'isReputedDurationMissing' => $reputed['isDurationMissing'],
			'fiscalMode' => $eAsset['fiscalMode'],
			'fiscalDuration' => $eAsset['fiscalDuration'],
			'acquisitionDate' => $entryDate,
			'startDate' => $eAsset['startDate'],
			'isStartedAtReal' => self::isStartedAtReal($eAsset, $financialYears),
			'lossDate' => NULL,
			'isIndemnityDeposited' => FALSE,
			'isIndemnityAfter' => FALSE,
			'isLossChargeMissing' => FALSE,
			'lossReintegrated' => 0.0,
			'lossDeducted' => 0.0,
			'provisionRecovery' => self::getDisposalRecovery($eAsset, $amortization),
		] + self::getEntry($entryDate, $financialYears));

		return self::applyRecovery($disposal);

	}

	/**
	 * La tuile de la fiche lit la sortie avec la reprise de provision que la sortie écrit (getProvisions()) : une
	 * cession à résultat nul a encore cette reprise à déclarer.
	 */
	private static function applyRecovery(array $disposal): array {

		$disposal['resultWithRecovery'] = ($disposal['isClassified'] ? round($disposal['result'] + $disposal['provisionRecovery'], 2) : NULL);
		$disposal['hasToDeclare'] = ($disposal['isClassified'] === FALSE or $disposal['result'] !== 0.0 or $disposal['provisionRecovery'] > 0.0);

		return $disposal;

	}

	/**
	 * W : la provision pour dépréciation d'un titre suit le régime des moins-values à long terme, et sa reprise celui
	 * des plus-values à long terme (article 39 du CGI, 1, 5°). La 2139 ne lui donne pas de ligne : chaque mouvement
	 * entre au cadre E sous la fiche du titre, la dotation en colonne 15 et les reprises en colonne 13, pour compter
	 * dans le net à long terme (getDisposalTotals()) que FP réintègre ou que FR déduit. Le résultat comptable porte
	 * déjà le 6866 et le 7866 : rien d'autre ne se réintègre.
	 *
	 * Les montants sont ceux du registre, lus sur les mouvements de la fiche, pour que le registre et la liasse disent
	 * la même chose, y compris d'une dotation que la clôture n'a pas encore écrite. Les prêts, les dépôts et les
	 * créances rattachées ne sont pas des titres (isTitle()) : leur dépréciation reste au résultat courant.
	 *
	 * @param array $amortizations Les lignes de AmortizationLib::getByFinancialYear($eFinancialYear, 'asset')
	 */
	public static function getProvisions(\financialYear\FinancialYear $eFinancialYear, array $amortizations): array {

		$provisions = [];

		foreach($amortizations as $amortization) {

			$eAsset = $amortization['asset'];

			if(self::isTitle($eAsset) === FALSE) {
				continue;
			}

			$movements = [
				self::PROVISION_DOTATION => [$eFinancialYear['endDate'], self::LONG_LOSS, (float)$amortization['depreciation']['currentFinancialYearDepreciation']],
				self::PROVISION_RECOVERY => [$eFinancialYear['endDate'], self::LONG_GAIN, (float)$amortization['depreciation']['currentFinancialYearRecovery']],
			];

			if(self::isDisposedIn($eAsset, $eFinancialYear)) {
				$movements[self::PROVISION_DISPOSAL] = [$eAsset['endedDate'], self::LONG_GAIN, self::getDisposalRecovery($eAsset, $amortization)];
			}

			foreach($movements as $way => [$date, $column, $amount]) {

				if($amount <= 0.0) {
					continue;
				}

				$amounts = array_fill_keys(array_keys(self::COLUMNS), 0.0);
				$amounts[$column] = $amount;

				$provisions[] = [
					'type' => 'provision',
					'provision' => $eAsset['id'].'-'.$way,
					'asset' => $eAsset['id'],
					'way' => $way,
					'accountLabel' => $eAsset['accountLabel'],
					'description' => $eAsset['description'],
					'date' => $date,
					'disposalReason' => NULL,
					'price' => NULL,
					'isClassified' => TRUE,
					'result' => ($column === self::LONG_GAIN) ? $amount : -$amount,
					'amounts' => $amounts,
					'cases' => array_map(fn($amount) => (int)round($amount), $amounts),
				];

			}

		}

		return $provisions;

	}

	/**
	 * W : le cadre E lit les mouvements de provision d'un titre sur sa fiche (getProvisions()), le compte de résultat
	 * les lit au 6866 et au 7866 que la clôture écrit. Tant qu'elle ne les a pas écrits, le net à long terme que FP
	 * réintègre ou que FR déduit compte un mouvement que le résultat ne compte pas encore, et l'alerte dit lequel des
	 * deux comptes ne répond pas à la fiche, par une clé :
	 * - `dotation` : les dotations des fiches et le solde débiteur du 6866 ;
	 * - `recovery` : les reprises des fiches, de l'exercice et de la sortie, et le solde créditeur du 7866.
	 *
	 * Ces deux comptes reçoivent les mouvements de toute immobilisation financière, titre ou non
	 * (`\asset\DepreciationLib::getChargeClass()`) : ils se comparent donc à toutes les fiches financières, et un sens ne
	 * se signale que si un titre y porte un mouvement. Ils reçoivent aussi la dépréciation des valeurs mobilières de
	 * placement (comptes 59), qui n'ont pas de fiche : une structure qui en dote ou en reprend une l'année où un titre
	 * bouge garde l'alerte jusqu'à la clôture.
	 *
	 * Un exercice clos n'a plus d'écriture à attendre : une dotation qu'il a écrite au 6816, avant que L10 la dirige au
	 * 6866, ne lève donc rien. Le 6816 ne se compte pas, il reçoit aussi les dépréciations des biens non financiers.
	 *
	 * @param array $amortizations Les lignes de AmortizationLib::getByFinancialYear($eFinancialYear, 'asset')
	 * @param float $financialCharge Le solde débiteur des comptes 6866 de l'exercice
	 * @param float $financialProduct Le solde créditeur des comptes 7866 de l'exercice
	 */
	public static function getProvisionGap(\financialYear\FinancialYear $eFinancialYear, array $amortizations, float $financialCharge, float $financialProduct): array {

		if($eFinancialYear->isClosed()) {
			return [];
		}

		$registers = [
			self::PROVISION_DOTATION => ['financial' => 0.0, 'title' => 0.0, 'account' => $financialCharge],
			self::PROVISION_RECOVERY => ['financial' => 0.0, 'title' => 0.0, 'account' => $financialProduct],
		];

		foreach($amortizations as $amortization) {

			$eAsset = $amortization['asset'];

			if($eAsset->isFinancial() === FALSE) {
				continue;
			}

			// La sortie reprend ce que la fiche porte encore et l'écrit au 7866 sur-le-champ (getDisposalRecovery())
			$movements = [
				self::PROVISION_DOTATION => (float)$amortization['depreciation']['currentFinancialYearDepreciation'],
				self::PROVISION_RECOVERY => (float)$amortization['depreciation']['currentFinancialYearRecovery']
					+ (self::isDisposedIn($eAsset, $eFinancialYear) ? (float)$amortization['depreciation']['endFinancialYearValue'] : 0.0),
			];

			foreach($movements as $way => $amount) {

				$registers[$way]['financial'] += $amount;

				if(self::isTitle($eAsset)) {
					$registers[$way]['title'] += $amount;
				}

			}

		}

		$gaps = [];

		foreach($registers as $way => ['financial' => $financial, 'title' => $title, 'account' => $account]) {

			$register = (int)round($financial);
			$account = (int)round($account);

			if($title > 0.0 and $register !== $account) {
				$gaps[$way] = [
					'register' => $register,
					'account' => $account,
					'difference' => abs($register - $account),
				];
			}

		}

		return $gaps;

	}

	/**
	 * La dépréciation de la part cédée d'un titre, que la sortie reprend au 7866 sans l'enregistrer en reprise sur la
	 * fiche (AssetLib::dispose()) : le solde à la fin de l'exercice de sa ligne, projetée sur la part cédée.
	 */
	private static function getDisposalRecovery(\asset\Asset $eAsset, array $amortization): float {

		if(self::isTitle($eAsset) === FALSE) {
			return 0.0;
		}

		return (float)$amortization['depreciation']['endFinancialYearValue'];

	}

	/**
	 * Un titre que le panneau Céder sait vendre, comme L10 l'entend (Asset::acceptDispose()) : une immobilisation
	 * financière hors créances rattachées, versements restant à effectuer, dépôts et titres de l'activité de portefeuille.
	 */
	private static function isTitle(\asset\Asset $eAsset): bool {

		return (
			$eAsset->isFinancial() and
			\account\AccountLabelLib::isFromClasses($eAsset['accountLabel'], \account\AccountSetting::FINANCIAL_ASSETS_NOT_DISPOSABLE_CLASSES) === FALSE
		);

	}

	/**
	 * Les sinistres sortis avant l'exercice dont l'assureur accorde l'indemnité pendant l'exercice. Le registre de
	 * l'exercice ne les porte plus (`AssetLib::applyAssetConditions()`) : leur ligne se lit sur l'exercice de la
	 * sortie, où l'amortissement s'est arrêté, et classifyLoss() en tire la part de l'exercice. Une sortie hors de
	 * tout exercice de Ouvretaferme n'a pas de ligne au registre, et la clôture relève son 757 sans fiche
	 * (`AssetLib::getDisposalReconciliation()`).
	 */
	private static function getIndemnityDisposals(\financialYear\FinancialYear $eFinancialYear, array $financialYears, array $deferred): array {

		$cAsset = \asset\Asset::model()
			->select(\asset\Asset::getSelection())
			->whereDisposalReason(\asset\Asset::LOSS)
			->whereStatus('IN', [\asset\Asset::SOLD, \asset\Asset::SCRAPPED])
			->whereEndedDate('<', $eFinancialYear['startDate'])
			->whereIndemnityDate('BETWEEN', new \Sql(\asset\Asset::model()->format($eFinancialYear['startDate']).' AND '.\asset\Asset::model()->format($eFinancialYear['endDate'])))
			->getCollection();

		$disposals = [];
		$charges = self::getLossCharges($cAsset->getIds());

		$cAssetProjected = new \Collection();
		$assets = [];
		$financialYearsEnded = [];

		foreach($cAsset as $eAsset) {

			$eFinancialYearEnded = \financialYear\FinancialYearLib::getByDate($eAsset['endedDate']);

			if($eFinancialYearEnded->empty()) {
				continue;
			}

			$cAssetProjected[$eAsset['id']] = \asset\AssetLib::getPartialDisposalProjection($eAsset, $eFinancialYearEnded);
			$assets[$eAsset['id']] = $eAsset;
			$financialYearsEnded[$eAsset['id']] = $eFinancialYearEnded;

		}

		// Sur les parts sorties, que le solde du 145 se lit à partir de leurs montants projetés
		\asset\AmortizationLib::fillExcessOperations($cAssetProjected);

		foreach($cAssetProjected as $id => $eAssetProjected) {

			$eAsset = $assets[$id];
			$eFinancialYearEnded = $financialYearsEnded[$id];

			$amortization = \asset\AmortizationLib::getRegisterRow($eAssetProjected, $eFinancialYearEnded);

			$disposals[] = self::classifyLoss($eAssetProjected, $amortization, $financialYears, $deferred[$id] ?? 0.0, $eFinancialYear, $eFinancialYearEnded, self::isIndemnityDeposited($eAsset, $eFinancialYearEnded), self::getLossCharge($charges, $eAsset, $eFinancialYearEnded));

		}

		return $disposals;

	}

	/**
	 * Un sinistre ou un vol au cadre E de l'exercice déclaré, quand l'assureur accorde l'indemnité après l'exercice de
	 * la sortie. La plus-value se réalise dans l'exercice où la créance d'indemnité est certaine dans son principe et
	 * dans son montant (BOI-BIC-PVMV-20-30-10 § 380) : la cession se constate entière dans l'exercice de l'accord, la
	 * durée de détention arrêtée à la sortie.
	 *
	 * La comptabilité a pourtant porté la valeur nette en charge dans l'exercice de la sortie, au 657 ou au 675.
	 * Cette charge se réintègre en FP dans l'exercice de la sortie (`lossReintegrated`) et se déduit en FR dans celui
	 * de l'accord (`lossDeducted`), qui se lit alors comme une cession ordinaire de son exercice. Le montant est celui
	 * de l'écriture, et non la valeur nette fiscale : l'écart entre les deux se traite comme pour toute cession, par
	 * les amortissements différés en FP. Ceux-ci majorent la cession entière, et ne vivent donc que sur la ligne de
	 * l'accord. Sans écriture de charge, les deux lignes restent à classer (`isLossChargeMissing`).
	 *
	 * La ligne de l'exercice de la sortie reste au cadre E pour que le bien s'y voie, sans prix ni montant.
	 *
	 * Une liasse de l'exercice de la sortie déposée avant cette lecture a pu porter la fiche avec l'indemnité, ou avec
	 * sa moins-value : `isIndemnityDeposited` le dit, et l'alerte `disposalIndemnityDeposited` renvoie à une
	 * rectificative.
	 *
	 * Sans date d'accord, l'accord se lit à la date de la sortie, comme au contrôle de clôture : c'est la date que les
	 * sorties d'avant la colonne ont toujours eue (do221, retirée depuis au plancher de MigrateLib).
	 *
	 * @param array $amortization La ligne de la fiche au registre de l'exercice de la sortie
	 * @param float $deferred Les amortissements différés saisis pour la fiche à la liasse de l'exercice déclaré
	 * @param bool $isIndemnityDeposited La liasse en vigueur de l'exercice de la sortie porte la fiche avec un montant (isIndemnityDeposited())
	 * @param ?float $charge La charge écrite à la sortie (getLossCharges()), NULL sans écriture
	 */
	public static function classifyLoss(\asset\Asset $eAsset, array $amortization, array $financialYears, float $deferred, \financialYear\FinancialYear $eFinancialYear, \financialYear\FinancialYear $eFinancialYearEnded, bool $isIndemnityDeposited, ?float $charge): array {

		$indemnityDate = $eAsset['indemnityDate'] ?? $eAsset['endedDate'];

		$isAccordIn = (
			$indemnityDate >= $eFinancialYear['startDate'] and
			$indemnityDate <= $eFinancialYear['endDate']
		);

		if($eFinancialYear->is($eFinancialYearEnded) and $isAccordIn) {
			return self::classifyAsset($eAsset, $amortization, $financialYears, $deferred);
		}

		$amount = round($charge ?? 0.0, 2);

		if($eFinancialYear->is($eFinancialYearEnded)) {

			// La nature et la durée de détention viennent de la fiche, que le prix ne change pas
			$eAssetWithoutIndemnity = clone $eAsset;
			$eAssetWithoutIndemnity['amountSold'] = 0.0;

			$disposal = self::classifyAsset($eAssetWithoutIndemnity, $amortization, $financialYears, 0.0);

			$disposal['price'] = 0.0;
			// La règle suit le signe du résultat de la cession entière, qui ne se constate qu'à l'accord
			$disposal['rule'] = NULL;
			$disposal['isIndemnityAfter'] = TRUE;
			$disposal['lossReintegrated'] = $amount;

			if($disposal['isClassified']) {
				$disposal['result'] = 0.0;
				$disposal['amounts'] = array_fill_keys(array_keys(self::COLUMNS), 0.0);
				$disposal['cases'] = array_fill_keys(array_keys(self::COLUMNS), 0);
				$disposal['isDeferredMissing'] = FALSE;
			}

		} else {

			$disposal = self::classifyAsset($eAsset, $amortization, $financialYears, $deferred);

			$disposal['date'] = $eAsset['indemnityDate'];
			$disposal['lossDate'] = $eAsset['endedDate'];
			$disposal['isIndemnityDeposited'] = $isIndemnityDeposited;
			$disposal['lossDeducted'] = $amount;
			// La reprise de provision s'écrit à la sortie, dans l'exercice de la sortie
			$disposal['provisionRecovery'] = 0.0;

		}

		if($charge === NULL) {
			$disposal['isLossChargeMissing'] = TRUE;
			$disposal['isClassified'] = FALSE;
		}

		return self::applyRecovery($disposal);

	}

	/**
	 * La charge que la sortie de chaque sinistre a écrite au 657 ou au 675, lue dans l'écriture comme
	 * `AssetLib::getDisposalResult()` lit la sortie : la dotation enregistrée fait foi. Toute fiche rattachée à une
	 * écriture de sortie a sa clé, à zéro quand la sortie n'a rien écrit à ces comptes : `AssetLib::dispose()`
	 * n'écrit pas de valeur nette nulle, celle d'un bien entièrement amorti. Une fiche n'a qu'une sortie, donc
	 * l'exercice de ses écritures n'a pas à borner la lecture.
	 *
	 * @return array<int, float>
	 */
	private static function getLossCharges(array $assetIds): array {

		if($assetIds === []) {
			return [];
		}

		$cOperationAsset = \journal\OperationAsset::model()
			->select([
				'asset',
				'operation' => ['accountLabel', 'amount', 'type'],
			])
			->whereAsset('IN', $assetIds)
			->whereMode(\journal\OperationAsset::DISPOSAL)
			->getCollection();

		$charges = [];

		foreach($cOperationAsset as $eOperationAsset) {

			$eOperation = $eOperationAsset['operation'];
			$assetId = $eOperationAsset['asset']['id'];

			$charges[$assetId] ??= 0.0;

			if(self::startsWith($eOperation['accountLabel'], self::NET_VALUE_ACCOUNTS) === FALSE) {
				continue;
			}

			$amount = match($eOperation['type']) {
				\journal\Operation::DEBIT => (float)$eOperation['amount'],
				\journal\Operation::CREDIT => -(float)$eOperation['amount'],
			};

			$charges[$assetId] = round($charges[$assetId] + $amount, 2);

		}

		return $charges;

	}

	/**
	 * La charge d'un sinistre, NULL quand elle ne se lit pas. Le livre des recettes n'a pas de bilan, et sa sortie
	 * n'écrit aucune valeur nette (`AssetLib::dispose()`) : il n'y a rien à réintégrer ni à déduire. En comptabilité
	 * d'engagement, une fiche sortie sans aucune écriture rattachée ne dit pas ce que la comptabilité a déduit.
	 *
	 * @param array<int, float> $charges Les charges des sinistres (getLossCharges())
	 */
	private static function getLossCharge(array $charges, \asset\Asset $eAsset, \financialYear\FinancialYear $eFinancialYearEnded): ?float {

		if(array_key_exists($eAsset['id'], $charges)) {
			return $charges[$eAsset['id']];
		}

		if($eFinancialYearEnded->isCashReceipts()) {
			return 0.0;
		}

		return NULL;

	}

	/**
	 * La liasse en vigueur de l'exercice de la sortie porte la fiche avec un montant : déposée avant la lecture de
	 * classifyLoss(), elle a rangé l'indemnité à la date du sinistre, ou la moins-value de la valeur nette dans
	 * l'exercice de la sortie. L'une et l'autre appartiennent à l'exercice de l'accord.
	 */
	private static function isIndemnityDeposited(\asset\Asset $eAsset, \financialYear\FinancialYear $eFinancialYearEnded): bool {

		return in_array($eAsset['id'], DepositLib::getDepositedAssets($eFinancialYearEnded), TRUE);

	}

	/**
	 * Un bien acheté pendant un exercice au micro ou au livre des recettes et mis en service pendant un exercice au
	 * réel. Le réputé part de la mise en service (BOI-BIC-AMT-20-10 § 120), donc rien n'est compté entre les deux
	 * dates, et une date de mise en service mal saisie change la plus-value sans que rien ne le montre : l'alerte
	 * `disposalStartReal` donne les deux dates à relire. Elle ne compare que des dates qu'un exercice de
	 * Ouvretaferme couvre : avant le premier, le régime se déduit de l'exercice qui suit (getReputed()), et deux
	 * dates qui en héritent ne diffèrent jamais.
	 */
	private static function isStartedAtReal(\asset\Asset $eAsset, array $financialYears): bool {

		if(
			$eAsset['acquisitionDate'] === NULL or
			$eAsset['startDate'] === NULL
		) {
			return FALSE;
		}

		return (
			self::isReputedFinancialYearOn($financialYears, $eAsset['acquisitionDate']) === TRUE and
			self::isReputedFinancialYearOn($financialYears, $eAsset['startDate']) === FALSE
		);

	}

	/** Si l'exercice de Ouvretaferme qui couvre la date est réputé, NULL quand aucun ne la couvre. */
	private static function isReputedFinancialYearOn(array $financialYears, string $date): ?bool {

		foreach($financialYears as $financialYear) {

			if(
				$financialYear['startDate'] <= $date and
				$financialYear['endDate'] >= $date
			) {
				return $financialYear['isReputed'];
			}

		}

		return NULL;

	}

	/**
	 * Les exercices de la structure, pour getEntry() et getReputed(). `isReputed` désigne ceux dont les
	 * amortissements sont réputés : au micro-BA, ou tenus au livre des recettes.
	 */
	public static function getFinancialYears(): array {

		$financialYears = [];

		foreach(\financialYear\FinancialYearLib::getAll() as $eFinancialYear) {
			$financialYears[] = [
				'startDate' => $eFinancialYear['startDate'],
				'endDate' => $eFinancialYear['endDate'],
				'isMicro' => $eFinancialYear->isMicro(),
				'isReputed' => ($eFinancialYear->isMicro() or $eFinancialYear->isCashReceipts()),
			];
		}

		return $financialYears;

	}

	/**
	 * Les amortissements linéaires réputés d'un bien amortissable, pour les exercices au micro-BA ou
	 * au livre des recettes pendant lesquels il a été détenu.
	 *
	 * Au micro-BA, l'abattement forfaitaire « est réputé tenir compte des amortissements pratiqués
	 * selon le mode linéaire » (article 64 bis, I, du CGI), et « la valeur nette fiscale est obtenue en
	 * retranchant du prix de revient le montant des amortissements linéaires »
	 * (BOI-BA-BASE-15-20-20160907 § 50). Ils remplacent donc, pour ces exercices, ce que la fiche y
	 * compte, reprise comprise : un bien porté au réel avec ses amortissements du micro déjà saisis
	 * ne les compte pas deux fois. Les exercices au réel gardent les dotations de la fiche.
	 *
	 * Le linéaire court « à compter du jour de la mise en service », et « le temps couru s'apprécie en
	 * nombre de jours » (BOI-BIC-AMT-20-10-20120912 § 120 et § 240) : il se calcule par le plan du
	 * registre (AmortizationLib::computeReputedTable()), pour que la fiche et la liasse ne divergent
	 * pas d'un centime.
	 *
	 * Une période du plan se rattache à un exercice par sa date d'ouverture. Une période qu'aucun
	 * exercice de Ouvretaferme ne couvre, celles d'avant le premier surtout, prend le régime de
	 * l'exercice qui la suit : le réputé court depuis la mise en service, et un premier exercice au
	 * réel laisse la fiche faire foi sur les années d'avant. Trois fiches gardent ces années sur leur
	 * fiche (isReputedBefore()) :
	 * - une fiche reprise (`resumeDate`), dont le cumul saisi couvre déjà les années d'avant sa reprise
	 *   (décidé le 21/10/2026) ;
	 * - une fiche mise en service sous le forfait sans cumul déclaré, dont aucun texte lu ne dit
	 *   comment ces années se comptent (`AssetSetting::REPUTED_MICRO_FROM`) ;
	 * - une fiche sans durée d'usage, qui ne calcule rien.
	 *
	 * Une fiche qui déclare des années hors micro (`fiscalAmortizationBefore`, au réel ou au forfait)
	 * compte son cumul pour ces années (`fiscalBefore`), et le réputé ne court qu'à partir de
	 * `reputedFrom`.
	 *
	 * Sans durée d'usage, rien ne se calcule (`isDurationMissing`) : le § 50 renvoie aux taux
	 * fiscalement admis, que la durée comptable de la fiche ne remplace pas.
	 *
	 * @param array $financialYears Les exercices de la structure, de getFinancialYears()
	 */
	public static function getReputed(\asset\Asset $eAsset, string $disposalDate, array $financialYears): array {

		$reputed = [
			'reputed' => 0.0,
			'fiscalBefore' => 0.0,
			'reputedFrom' => NULL,
			'replaced' => ['economic' => 0.0, 'excess' => 0.0, 'reintegrated' => 0.0],
			'isDurationMissing' => FALSE,
		];

		$isAmortizable = match(self::getNature((string)$eAsset['accountLabel'])) {
			TRUE => TRUE,
			FALSE => FALSE,
			NULL => ($eAsset['fiscalMode'] !== \asset\Asset::WITHOUT),
		};

		$startDate = $eAsset['startDate'] ?? $eAsset['acquisitionDate'];

		if(
			$isAmortizable === FALSE or
			$startDate === NULL
		) {
			return $reputed;
		}

		$isReputedHeld = FALSE;

		foreach($financialYears as $financialYear) {

			if(
				$financialYear['isReputed'] and
				$financialYear['endDate'] >= $startDate and
				$financialYear['startDate'] <= $disposalDate
			) {
				$isReputedHeld = TRUE;
			}

		}

		if($isReputedHeld === FALSE) {
			return $reputed;
		}

		if($eAsset['fiscalDuration'] === NULL or $eAsset['fiscalDuration'] === 0) {
			$reputed['isDurationMissing'] = TRUE;
			return $reputed;
		}

		$isReputedBefore = self::isReputedBefore($eAsset);

		$isReputedOn = function(string $date) use ($financialYears, $isReputedBefore): bool {

			$isReputed = self::isReputedFinancialYearOn($financialYears, $date);

			if($isReputed !== NULL) {
				return $isReputed;
			}

			if($isReputedBefore === FALSE) {
				return FALSE;
			}

			$next = NULL;

			foreach($financialYears as $financialYear) {

				if($financialYear['startDate'] > $date and ($next === NULL or $financialYear['startDate'] < $next['startDate'])) {
					$next = $financialYear;
				}

			}

			return ($next !== NULL and $next['isReputed']);

		};

		$starts = [];

		foreach(\asset\AmortizationLib::computeReputedTable($eAsset, $disposalDate) as $period) {

			if($isReputedOn($period['financialYear']['startDate'])) {
				$starts[] = $period['financialYear']['startDate'];
				$reputed['reputed'] = round($reputed['reputed'] + $period['amortizationValue'], 2);
			}

		}

		$reputed['replaced'] = \asset\AmortizationLib::getAmortizedOn($eAsset, $starts);

		if($eAsset['fiscalAmortizationBefore'] === NULL) {
			return $reputed;
		}

		// Les années d'avant `reputedFrom` comptent le cumul déclaré, et le linéaire qui leur revient
		// s'en retire : la part du plan réputé jusqu'à ce jour, que computeReputedTable() arrête à sa veille.
		$reputedBefore = 0.0;

		foreach(\asset\AmortizationLib::computeReputedTable($eAsset, $eAsset['reputedFrom']) as $period) {

			if(in_array($period['financialYear']['startDate'], $starts, TRUE)) {
				$reputedBefore += $period['amortizationValue'];
			}

		}

		$reputed['fiscalBefore'] = (float)$eAsset['fiscalAmortizationBefore'];

		// Un réputé qui court dès la mise en service ne laisse aucune année avant lui : c'est le cas de la part
		// conservée d'un bien qui ne déclarait rien (AssetLib::disposePartially()), et le cadre E n'a pas de ligne
		// à montrer. Un cumul nul déclaré pour des années hors micro en montre une.
		$reputed['reputedFrom'] = ($eAsset['reputedFrom'] > $startDate) ? $eAsset['reputedFrom'] : NULL;

		// Après des années au réel, le réputé reprend l'annuité d'origine du linéaire, et non la valeur
		// restante sur la durée restante, qui diverge après un dégressif (arbitrage A de L30, rendu le
		// 21/10/2026) : le micro-BA calcule ses amortissements linéaires selon BOI-BIC-AMT-20-10
		// (BOI-BA-BASE-15-20 § 50), qui divise le prix de revient par la période normale d'amortissement
		// (BOI-BIC-AMT-20-10 § 190). Étaler la valeur restante est la sortie du dégressif, que le linéaire
		// ne connaît pas. Le cumul ne dépasse jamais le prix de revient (BOI-BIC-AMT-20-10 § 210).
		$reputed['reputed'] = round(max(0.0, min(
			$reputed['reputed'] - $reputedBefore,
			(float)$eAsset['value'] - $reputed['fiscalBefore']
		)), 2);

		return $reputed;

	}

	/**
	 * Si les années d'une fiche que ne couvre aucun exercice de Ouvretaferme se comptent en réputé,
	 * quand l'exercice qui les suit l'est (getReputed()). Une fiche reprise les garde sur son cumul
	 * repris, et une fiche du forfait sans cumul déclaré sur sa fiche.
	 *
	 * Un cumul déclaré se lit avant la reprise : seule la part conservée d'une cession partielle porte les deux,
	 * sa reprise à la date de la cession ne faisant que reporter la quote-part du cumul de son bien d'origine,
	 * dont elle garde le cumul déclaré et sa date (AssetLib::disposePartially()). Elle répond alors comme lui,
	 * sans quoi les années d'avant le premier exercice ne se compteraient plus nulle part pour la part qui reste.
	 */
	public static function isReputedBefore(\asset\Asset $eAsset): bool {

		$eAsset->expects(['resumeDate', 'fiscalAmortizationBefore', 'startDate', 'acquisitionDate']);

		if($eAsset['fiscalAmortizationBefore'] !== NULL) {
			return TRUE;
		}

		if($eAsset['resumeDate'] !== NULL) {
			return FALSE;
		}

		return (($eAsset['startDate'] ?? $eAsset['acquisitionDate']) >= \asset\AssetSetting::REPUTED_MICRO_FROM);

	}

	/**
	 * Les cessions que portent les écritures sans fiche : chaque produit de cession, pour son montant,
	 * et chaque valeur nette débitée sans produit le même jour, qui est une mise au rebut, à prix nul.
	 * Aucune ne se classe, la date d'entrée et les amortissements du bien manquant. Une vente dont le produit et la
	 * valeur nette sont passés des jours différents se lit donc en vente sans résultat et en mise au rebut : seule sa
	 * fiche au registre, qui les porte ensemble, la range juste.
	 *
	 * @param array $operations Les écritures des comptes de cession que ne rattache aucune fiche
	 */
	public static function getDisposalsWithoutAsset(array $operations): array {

		$isProduct = fn(array $operation) => (
			$operation['type'] === \journal\Operation::CREDIT and
			self::startsWith((string)$operation['accountLabel'], self::DISPOSAL_ACCOUNTS)
		);

		$isNetValue = fn(array $operation) => (
			$operation['type'] === \journal\Operation::DEBIT and
			self::startsWith((string)$operation['accountLabel'], self::NET_VALUE_ACCOUNTS)
		);

		$productDates = array_column(array_filter($operations, $isProduct), 'date');

		$disposals = [];

		foreach($operations as $operation) {

			if($isProduct($operation)) {
				$price = round($operation['amount'], 2);
				$netValue = NULL;
			} else if($isNetValue($operation) and in_array($operation['date'], $productDates, TRUE) === FALSE) {
				$price = 0.0;
				$netValue = round($operation['amount'], 2);
			} else {
				continue;
			}

			$disposals[] = [
				'type' => 'operation',
				'operation' => $operation['id'],
				'accountLabel' => $operation['accountLabel'],
				'description' => $operation['description'],
				'date' => $operation['date'],
				'price' => $price,
				'netValue' => $netValue,
				'isClassified' => FALSE,
			];

		}

		return $disposals;

	}

	/**
	 * I11 : les cessions de titres, une par produit en 7671, appariée à la valeur comptable en 6671 du
	 * même jour, comme 757 et 657. Deux produits le même jour ne savent pas se partager les valeurs
	 * comptables et restent à classer ; une valeur comptable sans produit ce jour-là est une sortie à prix
	 * nul, sauf si le 767 porte un produit ce jour-là : la plupart des plans n'ont pas de 7671 et le prix y
	 * est peut-être, alors la cession reste à classer plutôt que de passer pour une perte. La date
	 * d'acquisition, que les écritures ne portent pas, vient de la saisie (TITLE_ENTRY) ; sans elle la
	 * cession reste à classer. Les titres ne s'amortissent pas (Y16) : sous deux ans de
	 * détention la cession est à court terme, au-delà à long terme (R39).
	 *
	 * @param array $operations Les écritures des comptes de cession que ne rattache aucune fiche
	 * @param array $titleEntries Les dates d'acquisition saisies, par numéro d'écriture
	 */
	public static function getTitleDisposals(array $operations, array $titleEntries): array {

		$products = [];
		$netValues = [];
		$otherProductDates = [];

		foreach($operations as $operation) {

			$accountLabel = (string)$operation['accountLabel'];

			if(
				$operation['type'] === \journal\Operation::CREDIT and
				str_starts_with($accountLabel, self::TITLE_PRODUCT_ACCOUNT)
			) {
				$products[$operation['date']][] = $operation;
			} else if(
				$operation['type'] === \journal\Operation::CREDIT and
				str_starts_with($accountLabel, self::TITLE_PRODUCT_PARENT_ACCOUNT)
			) {
				$otherProductDates[$operation['date']] = TRUE;
			} else if(
				$operation['type'] === \journal\Operation::DEBIT and
				str_starts_with($accountLabel, self::TITLE_NET_VALUE_ACCOUNT)
			) {
				$netValues[$operation['date']][] = $operation;
			}

		}

		$disposals = [];

		foreach($products as $date => $productsOfDate) {

			$netValue = array_key_exists($date, $netValues) ? round(array_sum(array_column($netValues[$date], 'amount')), 2) : NULL;

			foreach($productsOfDate as $product) {
				$disposals[] = self::classifyTitle($product, round($product['amount'], 2), (count($productsOfDate) === 1) ? $netValue : NULL, (count($productsOfDate) > 1) ? self::TITLE_AMBIGUOUS : NULL, $titleEntries);
			}

		}

		foreach($netValues as $date => $netValuesOfDate) {

			if(array_key_exists($date, $products)) {
				continue;
			}

			$blocked = array_key_exists($date, $otherProductDates) ? self::TITLE_PRODUCT_UNREAD : NULL;

			foreach($netValuesOfDate as $netValue) {
				$disposals[] = self::classifyTitle($netValue, 0.0, round($netValue['amount'], 2), $blocked, $titleEntries);
			}

		}

		return $disposals;

	}

	private static function classifyTitle(array $operation, float $price, ?float $netValue, ?string $blocked, array $titleEntries): array {

		$entryDate = array_key_exists($operation['id'], $titleEntries) ? $titleEntries[$operation['id']] : NULL;

		$disposal = [
			'type' => 'title',
			'title' => $operation['id'],
			'accountLabel' => $operation['accountLabel'],
			'description' => $operation['description'],
			'date' => $operation['date'],
			'disposalReason' => NULL,
			'price' => $price,
			'gross' => $netValue,
			'economic' => 0.0,
			'excess' => 0.0,
			'deferred' => 0.0,
			'reputed' => 0.0,
			'fiscalBefore' => 0.0,
			'reputedFrom' => NULL,
			'isReputedDurationMissing' => FALSE,
			'fiscalMode' => \asset\Asset::WITHOUT,
			'fiscalDuration' => NULL,
			'acquisitionDate' => $entryDate,
			'entryDate' => $entryDate,
			'isEntryFromMicro' => FALSE,
		];

		if($blocked !== NULL) {
			$reason = $blocked;
		} else if($netValue === NULL) {
			$reason = self::TITLE_NET_VALUE_MISSING;
		} else if($entryDate === NULL) {
			$reason = self::TITLE_ENTRY_MISSING;
		} else {
			return self::classify($disposal) + ['reason' => NULL];
		}

		return $disposal + [
			'reason' => $reason,
			'netValue' => $netValue,
			'nature' => FALSE,
			'isAmortizable' => FALSE,
			'isNaturePending' => FALSE,
			'isClassified' => FALSE,
			'isDeferredMissing' => FALSE,
			'result' => NULL,
			'rule' => NULL,
			'held' => NULL,
			'isHeldTwoYears' => NULL,
		];

	}

	/**
	 * Les cessions que la liasse ne classe pas faute de fiche : les écritures sans fiche (R43), et les
	 * titres cédés qu'il reste à classer (I11). Le prix sans fiche d'une cession du registre, lui, bloque.
	 */
	public static function countUnclassifiedWithoutAsset(array $disposals): int {

		return count(array_filter($disposals, fn($disposal) => (
			$disposal['type'] === 'operation' or
			($disposal['type'] === 'title' and $disposal['isClassified'] === FALSE)
		)));

	}

	/**
	 * Le prix de cession de la colonne 11 : le montant de la fiche, qui est l'indemnité d'assurance
	 * pour un sinistre ou un vol (BOI-BIC-PVMV-10-10-20 § 570 et § 600), et zéro pour une sortie sèche
	 * sans montant. Une vente sans prix enregistré n'a pas un prix nul, elle rend NULL (CL-71).
	 */
	public static function getPrice(\asset\Asset $eAsset): ?float {

		if($eAsset['disposalReason'] === NULL) {
			$hasPrice = ($eAsset['status'] === \asset\Asset::SOLD);
		} else {
			$hasPrice = \asset\AssetLib::requireDisposalAmount($eAsset['disposalReason']);
		}

		if($hasPrice) {
			return ($eAsset['amountSold'] === NULL) ? NULL : round((float)$eAsset['amountSold'], 2);
		} else {
			return round((float)($eAsset['amountSold'] ?? 0.0), 2);
		}

	}

	/**
	 * La date d'où court le délai de deux ans (R40) : la date d'acquisition, y compris pour un bien
	 * acquis pendant un exercice au micro et porté au bilan d'ouverture du premier exercice au réel,
	 * dont le délai « est décompté à partir de la date de l'acquisition ou de la création du bien »
	 * (BOI-BA-BASE-20-20-30-10 § 40). `isEntryFromMicro` le signale au détail, sans déplacer la date.
	 *
	 * Le même paragraphe fait courir le délai de l'inscription à l'actif pour un bien inscrit au cours
	 * d'un exercice ultérieur : la fiche ne porte pas cette date, le cas n'est donc pas distingué. Le détail de la
	 * cession le dit quand le délai compté depuis l'acquisition atteint deux ans, seul cas où une inscription plus
	 * tardive changerait le classement (`FixedAssetUi::getHeld()`).
	 *
	 * @param array $financialYears Les exercices de la structure, chacun avec `startDate`, `endDate` et `isMicro`
	 */
	public static function getEntry(?string $acquisitionDate, array $financialYears): array {

		$entry = [
			'entryDate' => $acquisitionDate,
			'isEntryFromMicro' => FALSE,
		];

		if($acquisitionDate === NULL) {
			return $entry;
		}

		usort($financialYears, fn($financialYear1, $financialYear2) => strcmp($financialYear1['startDate'], $financialYear2['startDate']));

		$isMicro = FALSE;

		foreach($financialYears as $financialYear) {

			if($financialYear['endDate'] < $acquisitionDate) {
				continue;
			}

			if($financialYear['startDate'] <= $acquisitionDate) {
				$isMicro = $financialYear['isMicro'];
				continue;
			}

			if($isMicro and $financialYear['isMicro'] === FALSE) {
				$entry['isEntryFromMicro'] = TRUE;
				break;
			}

		}

		return $entry;

	}

	/**
	 * Le jour où un bien entré à l'actif à cette date a été détenu deux ans. Un bien entré un 29
	 * février les atteint le 28 février, faute de 29 dans l'année d'anniversaire (CL-74).
	 */
	public static function getTwoYearsDate(string $entryDate): string {

		[$year, $month, $day] = explode('-', $entryDate);

		if($month === '02' and $day === '29') {
			$day = '28';
		}

		return ((int)$year + 2).'-'.$month.'-'.$day;

	}

	/**
	 * La durée de détention en années, mois et jours, de l'entrée à l'actif à la cession.
	 */
	public static function getHeld(string $entryDate, string $disposalDate): array {

		$interval = new \DateTime($entryDate)->diff(new \DateTime($disposalDate));

		return [
			'years' => $interval->y,
			'months' => $interval->m,
			'days' => $interval->d,
		];

	}

	/**
	 * Y16 : la nature d'un bien d'après son compte, TRUE s'il est amortissable, FALSE s'il ne l'est
	 * jamais, NULL quand le compte ne la décide pas (212 non subdivisé en attente de l'expert, 22 et 25
	 * hors de la liste arbitrée). Le compte le plus précis l'emporte : 2121 est amortissable, 2125
	 * ne l'est pas, 212 attend.
	 */
	public static function getNature(string $accountLabel): ?bool {

		if(self::startsWith($accountLabel, self::NATURE_NOT_AMORTIZABLE)) {
			return FALSE;
		}

		if(
			str_starts_with($accountLabel, '2121') === FALSE and
			self::startsWith($accountLabel, self::NATURE_PENDING)
		) {
			return NULL;
		}

		if(self::startsWith($accountLabel, self::NATURE_AMORTIZABLE)) {
			return TRUE;
		}

		return NULL;

	}

	/**
	 * Le classement d'une cession du registre (R39) : la valeur nette fiscale, la plus-value ou la
	 * moins-value, le cas qui la range et le montant de chaque colonne, au centime puis arrondi à
	 * l'euro case par case (R50).
	 *
	 * Le compte décide d'abord si le bien est amortissable (Y16, getNature()). Quand il ne le décide
	 * pas, ce sont les amortissements déduits, dérogatoires non repris compris (BOI-BIC-PVMV-20-10), qui
	 * rangent la plus-value à court terme (BOI-BIC-PVMV-20-10 § 180) : un bien sans mode
	 * d'amortissement fiscal sur sa fiche, mais amorti dans les comptes, est un bien amortissable. Une
	 * cession sans prix, sans date d'entrée, ou sans la durée d'usage que demandent ses amortissements
	 * réputés (getReputed()), ne se classe pas (`isClassified`) : ses colonnes restent vides.
	 *
	 * Les amortissements différés en contravention à l'article 39 B du CGI majorent la plus-value à
	 * court terme (article 39 duodecies 2 b du CGI, BOI-BIC-PVMV-20-10 § 320 et § 390) : ils se
	 * retirent de la valeur nette comme s'ils avaient été déduits. Les amortissements exclus des
	 * charges déductibles sont comptabilisés, donc déjà dans `economic` (BOI-BIC-AMT-20-40-50 § 150).
	 */
	public static function classify(array $disposal): array {

		$disposal['deducted'] = round($disposal['economic'] + $disposal['excess'] + $disposal['deferred'] + $disposal['reputed'] + $disposal['fiscalBefore'], 2);
		$disposal['nature'] = self::getNature((string)$disposal['accountLabel']);

		if($disposal['nature'] === NULL) {
			$disposal['isAmortizable'] = (
				$disposal['fiscalMode'] !== \asset\Asset::WITHOUT or
				$disposal['deducted'] > 0
			);
		} else {
			$disposal['isAmortizable'] = $disposal['nature'];
		}

		$disposal['isNaturePending'] = (
			$disposal['nature'] === NULL and
			self::startsWith((string)$disposal['accountLabel'], self::NATURE_PENDING)
		);
		$disposal['netValue'] = round($disposal['gross'] - $disposal['deducted'], 2);

		if(
			$disposal['price'] === NULL or
			$disposal['entryDate'] === NULL or
			$disposal['isReputedDurationMissing']
		) {
			$disposal['isClassified'] = FALSE;
			$disposal['isDeferredMissing'] = FALSE;
			$disposal['result'] = NULL;
			$disposal['rule'] = NULL;
			$disposal['held'] = NULL;
			$disposal['isHeldTwoYears'] = NULL;
			return $disposal;
		}

		$result = round($disposal['price'] - $disposal['netValue'], 2);

		$disposal['isClassified'] = TRUE;
		$disposal['result'] = $result;
		$disposal['held'] = self::getHeld($disposal['entryDate'], $disposal['date']);
		$disposal['isHeldTwoYears'] = ($disposal['date'] >= self::getTwoYearsDate($disposal['entryDate']));

		$amounts = array_fill_keys(array_keys(self::COLUMNS), 0.0);

		if($disposal['isHeldTwoYears'] === FALSE) {

			$disposal['rule'] = self::HELD_SHORT;
			$amounts[($result > 0) ? self::SHORT_GAIN : self::SHORT_LOSS] = abs($result);

		} else if($disposal['isAmortizable']) {

			if($result > 0) {
				$disposal['rule'] = self::AMORTIZABLE_GAIN;
				$amounts[self::SHORT_GAIN] = min($result, $disposal['deducted']);
				$amounts[self::LONG_GAIN] = round($result - $amounts[self::SHORT_GAIN], 2);
			} else {
				$disposal['rule'] = self::AMORTIZABLE_LOSS;
				$amounts[self::SHORT_LOSS] = abs($result);
			}

		} else {

			$disposal['rule'] = self::NOT_AMORTIZABLE;
			$amounts[($result > 0) ? self::LONG_GAIN : self::LONG_LOSS] = abs($result);

		}

		$disposal['amounts'] = $amounts;
		$disposal['cases'] = array_map(fn($amount) => (int)round($amount), $amounts);

		// Y16 : un bien amortissable qu'aucun amortissement n'a diminué a pu en différer, qui réduiraient
		// la moins-value à court terme (article 39 duodecies du CGI, 4 ; BOI-BA-BASE-20-20-30-10 § 20)
		$disposal['isDeferredMissing'] = (
			$disposal['isAmortizable'] and
			$disposal['deducted'] === 0.0 and
			$amounts[self::SHORT_LOSS] > 0
		);

		return $disposal;

	}

	/**
	 * L'excédent d'amortissement comptable sur le fiscal des fiches de l'exercice, que la liasse réintègre (FN, 318, WF),
	 * et ce que le fiscal en déduit hors comptabilité quand il rattrape l'économique (ligne `REINTEGRATED_DEDUCTED` de
	 * FR, 350, WZ), lus sur les lignes du registre déjà calculées (`AmortizationLib::getRegisterRow()`).
	 *
	 * Une fiche sortie pendant l'exercice y réintègre l'excédent de sa période de sortie, au nom de la fiche qui sort,
	 * bien entier compris pour une cession partielle : la comptabilité a déduit la dotation de la période, et seul
	 * l'amortissement fiscalement déductible l'est (BOI-BIC-AMT-10-40-10 § 40). La cession lui ajoute en déduction tout
	 * le réintégré pas encore déduit, période de sortie comprise, celui que sa valeur nette fiscale porte au cadre E
	 * (classifyAsset(), BOI-BIC-PVMV-10-20 § 30) : le résultat comptable porte la plus-value ou la moins-value
	 * comptable, et seule la part à long terme du cadre E, calculée sur les valeurs fiscales (classify()), en est
	 * retranchée ailleurs. Sans cette déduction, l'écart entre les deux plus-values ne se déduisait nulle part (décidé
	 * le 2026-12-01). Elle suit la ligne du cadre E qui constate la cession, celle de l'accord pour un sinistre indemnisé
	 * après l'exercice de la sortie (classifyLoss()), et ne remplace pas la part de l'exercice, que FR ne déduit pas
	 * pour une fiche qui sort.
	 *
	 * L'excédent réintégré n'est ici que la fraction reportée du BOI-BIC-AMT-10-40-10, qui se déduit à la sortie : le
	 * code ne calcule aucun plafond de l'article 39-4 du CGI. Un amortissement exclu des charges déductibles à ce titre,
	 * comme la part d'un véhicule de tourisme au-delà de son plafond, ne serait jamais déduit, pas même à la cession
	 * (CGI art. 39 duodecies, 4, b). La structure le porte elle-même en FN : sa saisie remplace la case calculée
	 * (`ResultLib::precomputed()`), et ce qu'elle ajoute au calcul n'est porté par aucune fiche. La déduction de sortie
	 * ne lit que les fiches (`reintegratedOnDisposal`, `AmortizationLib::getRegisterRow()`) : aucune part saisie en FN
	 * n'y entre.
	 *
	 * Rend `reintegrated` et `deducted` arrondis à l'euro, NULL quand aucune fiche n'en porte, et `assets` les fiches
	 * qui les font, avec leurs montants de l'exercice ; `deductedOnDisposal` est la part de `deducted` que la cession
	 * déduit.
	 *
	 * @param array $amortizations Les lignes du registre de l'exercice (AmortizationLib::getByAssets())
	 * @param array $disposals Les cessions du cadre E de l'exercice (getDisposals())
	 */
	public static function getExcessReintegration(array $amortizations, \financialYear\FinancialYear $eFinancialYear, array $disposals): array {

		$reintegrated = 0.0;
		$deducted = 0.0;
		$assets = [];

		foreach($amortizations as $amortization) {

			$assetReintegrated = $amortization['reintegratedInFinancialYear'];
			$assetDeducted = self::isDisposedIn($amortization['asset'], $eFinancialYear) ? 0.0 : $amortization['reintegratedDeductedInFinancialYear'];

			if($assetReintegrated === 0.0 and $assetDeducted === 0.0) {
				continue;
			}

			$reintegrated += $assetReintegrated;
			$deducted += $assetDeducted;

			$assets[$amortization['id']] = [
				'id' => $amortization['id'],
				'description' => $amortization['description'],
				'reintegrated' => $assetReintegrated,
				'deducted' => $assetDeducted,
				'deductedOnDisposal' => 0.0,
			];

		}

		// Au micro, la plus-value se déclare elle-même, sur les valeurs fiscales du cadre E : aucun résultat comptable n'y
		// est à corriger
		foreach($eFinancialYear->isMicro() ? [] : $disposals as $disposal) {

			if(
				$disposal['type'] !== 'asset' or
				$disposal['isIndemnityAfter'] or
				$disposal['reintegrated'] === 0.0
			) {
				continue;
			}

			$deducted += $disposal['reintegrated'];

			$assets[$disposal['asset']] ??= [
				'id' => $disposal['asset'],
				'description' => $disposal['description'],
				'reintegrated' => 0.0,
				'deducted' => 0.0,
				'deductedOnDisposal' => 0.0,
			];

			$assets[$disposal['asset']]['deducted'] = round($assets[$disposal['asset']]['deducted'] + $disposal['reintegrated'], 2);
			$assets[$disposal['asset']]['deductedOnDisposal'] = $disposal['reintegrated'];

		}

		return [
			'reintegrated' => ($reintegrated > 0.0) ? (int)round($reintegrated) : NULL,
			'deducted' => ($deducted > 0.0) ? (int)round($deducted) : NULL,
			'assets' => array_values($assets),
		];

	}

	/**
	 * Les totaux du cadre E, qui additionnent les cases arrondies (R50), et la compensation que la
	 * notice demande sous le total (R42), pour information.
	 *
	 * - `price` : le total de la colonne 11, cessions sans fiche comprises (U2) ;
	 * - `cases` : le total de chaque colonne de 12 à 15 ;
	 * - `short`, `long` : les nettes à court et à long terme, plus-values moins moins-values ;
	 * - `classified`, `toClassify` : le nombre de cessions classées et à classer ;
	 * - `deferred` : les amortissements différés saisis par fiche, classée ou non, que FP réintègre
	 *   (ResultLib::DISPOSAL_DEFERRED), et `deferredDisposals` les cessions qui en portent, avec leur
	 *   montant arrondi ;
	 * - `lossReintegrated`, `lossDeducted` : la charge des sinistres indemnisés après l'exercice de la sortie, que
	 *   FP réintègre dans celui-ci et que FR déduit dans celui de l'accord (classifyLoss()), et
	 *   `lossReintegratedDisposals`, `lossDeductedDisposals` les cessions qui la portent, avec leur montant arrondi.
	 */
	public static function getDisposalTotals(array $disposals): array {

		$totals = [
			'price' => 0,
			'cases' => array_fill_keys(array_keys(self::COLUMNS), 0),
			'classified' => 0,
			'toClassify' => 0,
			'deferred' => 0,
			'deferredDisposals' => [],
			'lossReintegrated' => 0,
			'lossReintegratedDisposals' => [],
			'lossDeducted' => 0,
			'lossDeductedDisposals' => [],
		];

		foreach($disposals as $disposal) {

			if($disposal['price'] !== NULL) {
				$totals['price'] += (int)round($disposal['price']);
			}

			if($disposal['type'] === 'asset') {

				$deferred = (int)round($disposal['deferred']);

				if($deferred > 0) {
					$totals['deferred'] += $deferred;
					$totals['deferredDisposals'][] = ['disposal' => $disposal, 'amount' => $deferred];
				}

				foreach(['lossReintegrated', 'lossDeducted'] as $key) {

					$amount = (int)round($disposal[$key]);

					if($amount > 0) {
						$totals[$key] += $amount;
						$totals[$key.'Disposals'][] = ['disposal' => $disposal, 'amount' => $amount];
					}

				}

			}

			if($disposal['isClassified']) {

				$totals['classified']++;

				foreach($disposal['cases'] as $column => $case) {
					$totals['cases'][$column] += $case;
				}

			} else {
				$totals['toClassify']++;
			}

		}

		$totals['short'] = $totals['cases'][self::SHORT_GAIN] - $totals['cases'][self::SHORT_LOSS];
		$totals['long'] = $totals['cases'][self::LONG_GAIN] - $totals['cases'][self::LONG_LOSS];

		return $totals;

	}

	/**
	 * Les écarts du 2139-Bis (R19), dans l'ordre où ils s'affichent, sans rien corriger.
	 *
	 * - `dotations` : le total de la colonne 8 et le 6811 quand ils diffèrent une fois arrondis (R36),
	 *   et si l'écart ne vient que des arrondis, comme l'écart entre l'actif et le passif ;
	 * - `disposals` : les cessions sans fiche (R43), leur nombre, leur total et leurs comptes ;
	 * - `unpriced` : les cessions du registre sans prix (CL-71) ;
	 * - `undated` : les cessions du registre sans date d'acquisition ni de mise en service, dont la durée de
	 *   détention ne se calcule pas ;
	 * - `disposalNature` : les cessions du registre dont le compte attend l'avis de l'expert (Y16), leur
	 *   nombre et leurs comptes ;
	 * - `disposalDeferred` : les cessions d'un bien amortissable jamais amorti classées en moins-value à
	 *   court terme (Y16), leur nombre et le total de ces moins-values ;
	 * - `disposalStartReal` : les biens achetés au micro ou au livre des recettes et mis en service au réel ;
	 * - `disposalIndemnityDeposited` : les indemnités de sinistre qu'une liasse déposée de l'exercice de la sortie
	 *   porte déjà (classifyLoss()).
	 *
	 * Les quatre derniers viennent de getDisposalGaps(), que la 2152 lit aussi.
	 *
	 * @param float $dotationCharge Le solde débiteur des comptes 6811 de l'exercice
	 */
	public static function getGaps(array $fixedAssets, array $disposals, float $dotationCharge): array {

		$gaps = [
			'dotations' => [],
			'disposals' => [],
			'unpriced' => 0,
			'undated' => 0,
		];

		$charge = (int)round($dotationCharge);

		if($fixedAssets['cases']['dotation'] !== $charge) {

			$gaps['dotations'] = [
				'column' => $fixedAssets['cases']['dotation'],
				'charge' => $charge,
				'difference' => abs($fixedAssets['cases']['dotation'] - $charge),
				'isRounding' => (round($fixedAssets['dotations'] - $dotationCharge, 2) === 0.0),
			];

		}

		$gaps['disposals'] = self::getWithoutAssetGap($disposals);
		$gaps['unpriced'] = self::countUnpriced($disposals);
		$gaps['undated'] = self::countUndated($disposals);

		return $gaps + self::getDisposalGaps($disposals);

	}

	/**
	 * Ce que les cessions du registre lues par getDisposals() demandent de regarder, à la 2139 comme à la 2152 :
	 * `disposalNature`, `disposalDeferred`, `disposalStartReal` et `disposalIndemnityDeposited` (getGaps()).
	 */
	public static function getDisposalGaps(array $disposals): array {

		$gaps = [
			'disposalNature' => [],
			'disposalDeferred' => [],
			'disposalStartReal' => [],
			'disposalIndemnityDeposited' => [],
		];

		$assets = array_values(array_filter($disposals, fn($disposal) => $disposal['type'] === 'asset'));

		$pending = array_values(array_filter($assets, fn($disposal) => $disposal['isNaturePending']));

		if($pending !== []) {

			$accounts = array_values(array_unique(array_map(fn($disposal) => (string)$disposal['accountLabel'], $pending)));
			sort($accounts, SORT_STRING);

			$gaps['disposalNature'] = [
				'count' => count($pending),
				'accounts' => $accounts,
			];

		}

		$deferredMissing = array_values(array_filter($assets, fn($disposal) => $disposal['isDeferredMissing']));

		if($deferredMissing !== []) {

			$gaps['disposalDeferred'] = [
				'count' => count($deferredMissing),
				'amount' => array_sum(array_map(fn($disposal) => $disposal['cases'][self::SHORT_LOSS], $deferredMissing)),
			];

		}

		foreach($assets as $disposal) {

			if($disposal['isStartedAtReal']) {
				$gaps['disposalStartReal'][] = [
					'description' => $disposal['description'],
					'acquisitionDate' => $disposal['acquisitionDate'],
					'startDate' => $disposal['startDate'],
				];
			}

			if($disposal['isIndemnityDeposited']) {
				$gaps['disposalIndemnityDeposited'][] = [
					'description' => $disposal['description'],
					'date' => $disposal['date'],
					'lossDate' => $disposal['lossDate'],
				];
			}

		}

		return $gaps;

	}

	/**
	 * Les cessions lues sur les comptes de cession sans fiche au registre : leur nombre, le total de leurs prix et
	 * leurs comptes, que la 2139 et la 2033 signalent pareil.
	 */
	public static function getWithoutAssetGap(array $disposals): array {

		$operations = array_values(array_filter($disposals, fn($disposal) => $disposal['type'] === 'operation'));

		if($operations === []) {
			return [];
		}

		$accounts = array_values(array_unique(array_map(fn($disposal) => mb_substr((string)$disposal['accountLabel'], 0, 3), $operations)));
		sort($accounts, SORT_STRING);

		return [
			'count' => count($operations),
			'amount' => round(array_sum(array_column($operations, 'price')), 2),
			'accounts' => $accounts,
		];

	}

	/**
	 * Les cessions du registre sans prix, dont le résultat ne se calcule pas.
	 */
	public static function countUnpriced(array $disposals): int {
		return count(array_filter($disposals, fn($disposal) => $disposal['type'] === 'asset' and $disposal['price'] === NULL));
	}

	/**
	 * Les cessions du registre sans date d'acquisition ni de mise en service, dont la durée de détention ne se calcule pas.
	 */
	public static function countUndated(array $disposals): int {
		return count(array_filter($disposals, fn($disposal) => $disposal['type'] === 'asset' and $disposal['entryDate'] === NULL));
	}

	private static function startsWith(string $accountLabel, array $prefixes): bool {

		foreach($prefixes as $prefix) {
			if(str_starts_with($accountLabel, $prefix)) {
				return TRUE;
			}
		}

		return FALSE;

	}

}
?>
