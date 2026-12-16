<?php
namespace taxReturn;

/**
 * Le 2033-C de la société à l'impôt sur les sociétés au réel simplifié : les immobilisations et leurs amortissements
 * par catégorie depuis les mouvements des comptes, comme le 2033-A les lit, puis les plus et moins-values depuis les
 * cessions de FixedAssetLib::getDisposals().
 *
 * À l'IS, une plus ou moins-value de cession est à court terme quelle que soit la durée de détention (article 219
 * du CGI, I, a quater), sans l'exonération de l'article 151 septies du CGI, réservée à l'impôt sur le revenu
 * (BOI-BIC-PVMV-40-10-10-10 § 1). Seuls les titres de participation détenus depuis deux ans au moins
 * (BOI-IS-BASE-20-20-10-10 § 30) en sortent, au taux de 0 % (article 219 du CGI, I, a quinquies). Les
 * amortissements différés en contravention à l'article 39 B du CGI restent dans la valeur résiduelle et majorent la
 * plus-value (article 39 duodecies du CGI, 2, b) : le Cerfa les porte en régularisation, sous les totaux. Les
 * amortissements réputés du micro-BA n'y entrent pas, une société à l'IS n'étant jamais au micro-BA.
 */
class FixedAsset2033Lib {

	/**
	 * Le cadre I : les comptes d'immobilisation, 28 et 29 exclus, rangés dans leur catégorie
	 * (Form2033_2026Lib::FIXED_ASSET_CATEGORIES). Un virement de poste à poste compte en augmentation sur le compte
	 * qui reçoit et en diminution sur celui qui cède, comme le Cerfa le demande.
	 *
	 * @param array $movements Les mouvements de TaxReturnLib::getMovements()
	 * @return array{categories: array<string, array>, total: array<string, int>, cases: array<string, int>}
	 */
	public static function computeAssets(array $movements): array {

		$amounts = array_fill_keys(array_keys(Form2033_2026Lib::FIXED_ASSETS), ['opening' => 0.0, 'increase' => 0.0, 'decrease' => 0.0, 'closing' => 0.0]);

		foreach($movements as $accountLabel => $movement) {

			$accountLabel = (string)$accountLabel;

			if(
				str_starts_with($accountLabel, '2') === FALSE or
				str_starts_with($accountLabel, '28') or
				str_starts_with($accountLabel, '29')
			) {
				continue;
			}

			$category = ProvisionLib::getCategory($accountLabel, Form2033_2026Lib::FIXED_ASSET_CATEGORIES);

			if($category === NULL) {
				continue;
			}

			$amounts[$category]['opening'] += $movement['opening'];
			$amounts[$category]['increase'] += $movement['debit'];
			$amounts[$category]['decrease'] += $movement['credit'];
			$amounts[$category]['closing'] += $movement['opening'] + $movement['debit'] - $movement['credit'];

		}

		return self::getFrame($amounts, Form2033_2026Lib::FIXED_ASSETS, Form2033_2026Lib::FIXED_ASSETS_TOTAL);

	}

	/**
	 * Le cadre II : les comptes 28, rangés dans la catégorie de la classe qu'ils amortissent (2815 amortit 215, 28154
	 * amortit 2154). Un compte qui ne dit pas sa classe, comme 281 ou 28 nu, va avec les autres immobilisations
	 * corporelles, où le 2033-A le compte aussi (Form2033_2026Lib::BARE).
	 *
	 * Les augmentations ne comptent que les dotations de l'exercice, comme leur libellé, et les diminutions les
	 * amortissements des éléments sortis et les reprises. Le Cerfa n'a aucune colonne de virement au cadre II,
	 * contrairement au cadre I : un virement d'un compte 28 à un autre, ou une correction passée sur un 28 sans
	 * dotation en face, reste hors des colonnes, et la fin d'exercice, qui est le solde des comptes comme au 2033-A,
	 * ne se déduit plus des trois autres. La ligne s'explique alors en annexe (getAmortizationGaps()).
	 *
	 * @param array $movements Les mouvements de TaxReturnLib::getMovements()
	 * @param array $amortizationMovements Les dotations et les virements de TaxReturnLib::getAmortizationMovements()
	 */
	public static function computeAmortizations(array $movements, array $amortizationMovements): array {

		['amounts' => $amounts, 'unmatched' => $unmatched] = self::getAmortizationAmounts($movements, $amortizationMovements, array_keys(Form2033_2026Lib::AMORTIZATIONS), self::getAmortizationCategory(...));

		$frame = self::getFrame($amounts, Form2033_2026Lib::AMORTIZATIONS, Form2033_2026Lib::AMORTIZATIONS_TOTAL);
		$frame['unmatched'] = $unmatched;

		return $frame;

	}

	/**
	 * Les quatre colonnes d'un cadre d'amortissements au centime, par catégorie, et les catégories qui ne se bouclent
	 * pas avec leur écart. Le 2148 de la 2143 les lit de même, avec ses propres lignes.
	 *
	 * @param list<string> $categories Les catégories du cadre, dans son ordre
	 * @param \Closure(string): string $getCategory La catégorie d'un compte 28
	 * @return array{amounts: array<string, array{opening: float, increase: float, decrease: float, closing: float}>, unmatched: array<string, float>}
	 */
	public static function getAmortizationAmounts(array $movements, array $amortizationMovements, array $categories, \Closure $getCategory): array {

		$amounts = array_fill_keys($categories, ['opening' => 0.0, 'increase' => 0.0, 'decrease' => 0.0, 'closing' => 0.0]);

		// Un amortissement est créditeur : son à-nouveau et son solde se lisent au crédit
		foreach($movements as $accountLabel => $movement) {

			if(str_starts_with((string)$accountLabel, '28') === FALSE) {
				continue;
			}

			$category = $getCategory((string)$accountLabel);

			$amounts[$category]['opening'] -= $movement['opening'];
			$amounts[$category]['decrease'] += $movement['debit'];
			$amounts[$category]['closing'] += $movement['credit'] - $movement['debit'] - $movement['opening'];

		}

		foreach($amortizationMovements['dotations'] as $accountLabel => $amount) {
			$amounts[$getCategory((string)$accountLabel)]['increase'] += $amount;
		}

		foreach($amortizationMovements['transfers'] as $accountLabel => $amount) {
			$amounts[$getCategory((string)$accountLabel)]['decrease'] -= $amount;
		}

		$unmatched = [];

		foreach($amounts as $category => $amount) {

			$difference = round($amount['closing'] - ($amount['opening'] + $amount['increase'] - $amount['decrease']), 2);

			if($difference !== 0.0) {
				$unmatched[$category] = $difference;
			}

		}

		return [
			'amounts' => $amounts,
			'unmatched' => $unmatched,
		];

	}

	private static function getAmortizationCategory(string $accountLabel): string {

		// Un compte non subdivisé se reconnaît avant la lecture de sa classe : 28000000 deviendrait 2000000, que le
		// préfixe 20 range en incorporelles, alors que le 2033-A le lit en 030 avec les corporelles
		if(array_key_exists(rtrim($accountLabel, '0'), Form2033_2026Lib::BARE)) {
			return ProvisionLib::OTHER_TANGIBLE;
		}

		$category = ProvisionLib::getCategory('2'.mb_substr($accountLabel, 2), Form2033_2026Lib::FIXED_ASSET_CATEGORIES);

		if(array_key_exists((string)$category, Form2033_2026Lib::AMORTIZATIONS) === FALSE) {
			return ProvisionLib::OTHER_TANGIBLE;
		}

		return $category;

	}

	/**
	 * Les lignes du cadre II dont la fin d'exercice ne se déduit pas du début, des dotations et des diminutions, sous
	 * la case de leur fin d'exercice, avec l'écart arrondi à l'euro.
	 */
	public static function getAmortizationGaps(array $amortizations): array {

		$gaps = [];

		foreach($amortizations['unmatched'] as $category => $difference) {
			$gaps[Form2033_2026Lib::AMORTIZATIONS[$category][3]] = (int)round($difference);
		}

		return $gaps;

	}

	/**
	 * Les cases d'un cadre à quatre colonnes, arrondies à l'euro, la fin étant le solde des comptes au centime puis
	 * arrondi, et les totaux additionnant les cases arrondies comme au 2033-A.
	 */
	private static function getFrame(array $amounts, array $codes, array $totalCodes): array {

		$categories = [];
		$total = array_fill_keys(['opening', 'increase', 'decrease', 'closing'], 0);

		foreach($amounts as $category => $amount) {

			$values = [
				'opening' => (int)round($amount['opening']),
				'increase' => (int)round($amount['increase']),
				'decrease' => (int)round($amount['decrease']),
				'closing' => (int)round($amount['closing']),
			];

			$categories[$category] = $values;

			foreach($values as $column => $value) {
				$total[$column] += $value;
			}

		}

		$cases = [];

		foreach($categories as $category => $values) {
			$cases += array_combine($codes[$category], array_values($values));
		}

		$cases += array_combine($totalCodes, array_values($total));

		return [
			'categories' => $categories,
			'total' => $total,
			'cases' => $cases,
		];

	}

	/**
	 * Le cadre III, une ligne par cession de l'exercice, les mouvements de provision des titres exclus : ils n'ont
	 * pas de ligne au 2033-C, la dotation et la reprise étant déjà au résultat comptable.
	 *
	 * La colonne des amortissements porte les amortissements techniques et dérogatoires (notice 2033), la valeur
	 * résiduelle ce qu'ils laissent de la valeur d'actif. Une cession sans fiche ne connaît que son prix ou sa valeur
	 * nette : la valeur nette seule, d'une mise au rebut, fait une moins-value du même montant, et le prix seul ne
	 * fait aucune plus-value tant que la valeur nette qui lui répond n'est pas connue. Une cession sans prix reste sans
	 * résultat, que le contrôle des cessions sans prix bloque. Un titre de participation sans date d'entrée reste
	 * aussi sans résultat : seule cette date le range au court ou au long terme. Un titre sans fiche dont le prix ou
	 * la valeur comptable ne se lit pas sans ambiguïté (FixedAssetLib::classifyTitle()) reste sans résultat, sa raison
	 * sous sa nature, comme au cadre E de la 2139.
	 *
	 * Un sinistre indemnisé après l'exercice de la sortie se constate entier dans l'exercice de l'accord
	 * (BOI-BIC-PVMV-20-30-10 § 380, FixedAssetLib::classifyLoss()) : la ligne de l'exercice de la sortie n'y porte
	 * aucun montant, faute de quoi la valeur nette compterait deux fois d'un exercice à l'autre. La comptabilité a
	 * passé cette valeur nette en charge l'année de la sortie : elle se réintègre alors en 330 (`lossReintegrated`),
	 * puis se déduit en 350 l'année de l'accord (`lossDeducted`), comme en FP et FR à la 2139 (getPrecomputed()). La règle vaut à l'IS,
	 * le § 230 ouvrant la section aux sociétés. La plus-value entière va au court terme, que l'article 39 quaterdecies
	 * 1 ter du code général des impôts (CGI 39 quaterdecies) permet d'étaler sur option quand elle porte sur des biens
	 * amortissables indemnisés par une assurance. L'option n'est pas calculée : l'étalement se saisit en 350, puis en
	 * 330 les exercices suivants.
	 *
	 * @param array $disposals Les cessions de FixedAssetLib::getDisposals()
	 * @return array{disposals: list<array>, cases: array<string, ?int>, participationShare: int, deferred: int, lossReintegrated: int, lossDeducted: int}
	 */
	public static function computeDisposals(array $disposals): array {

		$rows = [];
		$losses = ['lossReintegrated' => 0, 'lossDeducted' => 0];

		foreach($disposals as $disposal) {

			if($disposal['type'] === 'provision') {
				continue;
			}

			$rows[] = self::getDisposalRow($disposal);

			if($disposal['type'] === 'asset') {
				foreach($losses as $key => $loss) {
					$losses[$key] = $loss + (int)round($disposal[$key]);
				}
			}

		}

		$cases = array_fill_keys(array_values(Form2033_2026Lib::DISPOSAL_TOTALS), 0);
		$adjustments = ['short' => 0, 'long0' => 0];
		$gains = 0.0;

		foreach($rows as $row) {

			foreach(Form2033_2026Lib::DISPOSAL_TOTALS as $column => $code) {
				$cases[$code] += (int)$row['cases'][$column];
			}

			if($row['column'] !== NULL) {
				$adjustments[$row['column']] += (int)round($row['deferred']);
			}

			if(
				$row['column'] === 'long0' and
				$row['result'] > 0
			) {
				$gains += $row['result'];
			}

		}

		foreach(['long19', 'long15'] as $column) {
			$cases[Form2033_2026Lib::DISPOSAL_TOTALS[$column]] = NULL;
			$cases[Form2033_2026Lib::DISPOSAL_ADJUSTMENTS[$column]] = NULL;
			$cases[Form2033_2026Lib::DISPOSAL_GRAND_TOTALS[$column]] = NULL;
		}

		foreach($adjustments as $column => $adjustment) {
			$cases[Form2033_2026Lib::DISPOSAL_ADJUSTMENTS[$column]] = $adjustment;
			$cases[Form2033_2026Lib::DISPOSAL_GRAND_TOTALS[$column]] = $cases[Form2033_2026Lib::DISPOSAL_TOTALS[$column]] + $adjustment;
		}

		return [
			'disposals' => $rows,
			'cases' => $cases,
			'participationShare' => (int)round($gains * Form2033_2026Lib::PARTICIPATION_SHARE),
			'deferred' => array_sum($adjustments),
		] + $losses;

	}

	private static function getDisposalRow(array $disposal): array {

		$isIndemnityAfter = (
			$disposal['type'] === 'asset' and
			$disposal['isIndemnityAfter']
		);

		$isParticipation = self::isParticipation($disposal);
		$isTitleUnread = (
			$disposal['type'] === 'title' and
			self::isTitleRead($disposal) === FALSE
		);

		if($isIndemnityAfter) {
			$gross = NULL;
			$amortization = NULL;
			$residual = NULL;
			$deferred = 0.0;
		} else if($disposal['type'] === 'operation') {
			$gross = NULL;
			$amortization = NULL;
			$residual = $disposal['netValue'];
			$deferred = 0.0;
		} else {
			$gross = $disposal['gross'];
			$amortization = ($gross === NULL) ? NULL : round($disposal['economic'] + $disposal['excess'], 2);
			$residual = ($gross === NULL) ? NULL : round($gross - $amortization, 2);
			$deferred = $disposal['deferred'];
		}

		$price = $isIndemnityAfter ? NULL : $disposal['price'];
		$column = NULL;
		$result = NULL;

		if(
			$price !== NULL and
			$residual !== NULL and
			$isTitleUnread === FALSE
		) {

			if($isParticipation === FALSE) {
				$column = 'short';
			} else if($disposal['entryDate'] !== NULL) {
				$column = ($disposal['date'] >= FixedAssetLib::getTwoYearsDate($disposal['entryDate'])) ? 'long0' : 'short';
			}

			if($column !== NULL) {
				$result = round($price - $residual, 2);
			}

		}

		$cases = array_fill_keys(array_keys(Form2033_2026Lib::DISPOSAL_TOTALS), NULL);
		$cases['gross'] = ($gross === NULL) ? NULL : (int)round($gross);
		$cases['amortization'] = ($amortization === NULL) ? NULL : (int)round($amortization);
		$cases['residual'] = ($residual === NULL) ? NULL : (int)round($residual);
		$cases['price'] = ($price === NULL) ? NULL : (int)round($price);

		if($column !== NULL) {
			$cases[$column] = (int)round($result);
		}

		return [
			'type' => $disposal['type'],
			'asset' => ($disposal['type'] === 'asset') ? $disposal['asset'] : NULL,
			'accountLabel' => $disposal['accountLabel'],
			'description' => $disposal['description'],
			'date' => $disposal['date'],
			'reason' => $isTitleUnread ? $disposal['reason'] : NULL,
			'isIndemnityAfter' => $isIndemnityAfter,
			'lossDate' => ($disposal['type'] === 'asset') ? $disposal['lossDate'] : NULL,
			'isUndated' => self::isParticipationUndated($disposal),
			'column' => $column,
			'result' => $result,
			'deferred' => $deferred,
			'cases' => $cases,
		];

	}

	/**
	 * Ce que le cadre III ne sait pas classer seul :
	 * - `disposals` : les cessions sans fiche au registre, comme à la 2139 ;
	 * - `unpriced` : les cessions du registre sans prix ;
	 * - `disposalTitles` : les titres cédés lus au compte 7671 sans fiche, que rien ne dit de participation, et dont le
	 *   résultat se calcule. Ils vont au court terme, au taux normal, quand un titre de participation détenu depuis
	 *   deux ans au moins irait au taux de 0 % avec sa fiche en 261 ;
	 * - `disposalTitlesUnread` : les titres cédés lus au compte 7671 sans fiche, dont le prix ou la valeur comptable
	 *   ne se lit pas sans ambiguïté (FixedAssetLib::classifyTitle()), et que le cadre III laisse sans résultat ;
	 * - `participationUndated` : les cessions de titres de participation du registre sans date d'entrée, dont la
	 *   durée de détention ne se calcule pas, et que le cadre III laisse donc sans résultat.
	 *
	 * @param array $disposals Les cessions de FixedAssetLib::getDisposals()
	 */
	public static function getGaps(array $disposals): array {

		$titles = array_values(array_filter($disposals, fn($disposal) => $disposal['type'] === 'title'));
		$titlesRead = array_values(array_filter($titles, fn($disposal) => self::isTitleRead($disposal)));
		$titlesUnread = count($titles) - count($titlesRead);

		return [
			'disposals' => FixedAssetLib::getWithoutAssetGap($disposals),
			'unpriced' => FixedAssetLib::countUnpriced($disposals),
			'disposalTitles' => ($titlesRead === []) ? [] : [
				'count' => count($titlesRead),
				'amount' => round(array_sum(array_column($titlesRead, 'price')), 2),
			],
			'disposalTitlesUnread' => $titlesUnread,
			'participationUndated' => count(array_filter($disposals, fn($disposal) => self::isParticipationUndated($disposal))),
		];

	}

	/**
	 * Un titre de participation du registre, que seule sa date d'entrée range au court ou au long terme.
	 */
	private static function isParticipation(array $disposal): bool {

		return (
			$disposal['type'] === 'asset' and
			str_starts_with((string)$disposal['accountLabel'], Form2033_2026Lib::PARTICIPATION)
		);

	}

	private static function isParticipationUndated(array $disposal): bool {

		return (
			self::isParticipation($disposal) and
			$disposal['entryDate'] === NULL
		);

	}

	/**
	 * Un titre sans fiche dont le prix et la valeur comptable se lisent sans ambiguïté : sa date d'acquisition ne lui
	 * manque qu'à la 2139, puisqu'à l'IS il va au court terme sans elle.
	 */
	private static function isTitleRead(array $disposal): bool {
		return in_array($disposal['reason'], [NULL, FixedAssetLib::TITLE_ENTRY_MISSING], TRUE);
	}

	/**
	 * Les divers que les cessions font réintégrer (330) et déduire (350) : la quote-part de frais et charges des
	 * titres de participation et la valeur nette des sinistres indemnisés après l'exercice de leur sortie en 330, cette
	 * même valeur nette en 350 l'exercice de l'accord (computeDisposals()).
	 *
	 * Le résultat net de la colonne 8 (599) est dans le résultat comptable, alors qu'il s'impose à 0 % (article 219
	 * du CGI, I, a quinquies) : net positif, il se déduit en 350 ; net négatif, la moins-value n'est pas déductible et
	 * se réintègre en 330 (notice 2033, lignes 330 et 350). Seule la quote-part de 12 % reste imposée.
	 *
	 * Les amortissements différés des biens cédés (article 39 B du CGI), jamais comptabilisés, augmentent la
	 * plus-value du 2033-C sans toucher le résultat comptable : ils se réintègrent en 330, comme en FP à la 2139.
	 *
	 * L'excédent d'amortissement comptable des fiches sur le fiscal se réintègre en 318, comme en FN à la 2139, et ce que
	 * le fiscal en déduit hors comptabilité en 350, comme la ligne `ResultLib::REINTEGRATED_DEDUCTED` de FR
	 * (BOI-BIC-AMT-10-40-10 § 40).
	 *
	 * Les reprises de la part non déductible des dépréciations se déduisent aussi en 350, comme la ligne
	 * `ResultLib::DEPRECIATION_RECOVERED` de FR : le cadre C du 2033-D n'a que la colonne des dotations, et la notice
	 * 2033-NOT-SD ne leur donne pas d'autre ligne. C'est une lecture du formulaire, pas une phrase de la notice.
	 *
	 * @param array $excessReintegration FixedAssetLib::getExcessReintegration()
	 * @param array $nonDeductibleDepreciation TaxReturnLib::getNonDeductibleDepreciation()
	 */
	public static function getPrecomputed(array $disposals, array $excessReintegration, array $nonDeductibleDepreciation = ['dotation' => NULL, 'recovery' => NULL]): array {

		$long = (int)$disposals['cases'][Form2033_2026Lib::DISPOSAL_GRAND_TOTALS['long0']];

		return array_combine(Form2033_2026Lib::DISPOSAL_PRECOMPUTED, [
			$disposals['participationShare'] + $disposals['lossReintegrated'] + $disposals['deferred'] + max(-$long, 0),
			$disposals['lossDeducted'] + max($long, 0) + (int)$excessReintegration['deducted'] + (int)$nonDeductibleDepreciation['recovery'],
		]) + [
			Form2033_2026Lib::EXCESS_REINTEGRATED => $excessReintegration['reintegrated'],
		];

	}

}
?>
