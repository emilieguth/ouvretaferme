<?php
namespace overview;

/**
 * Le résultat de l'activité annexe d'un exercice (bout 4 du chantier multi-activités) : par catégorie annexe
 * et pour l'annexe entière, les produits, les charges directes et leur différence.
 *
 * Qui le voit se lit sur l'exercice, par `FinancialYear::acceptAncillaryResult()`, qui consulte la porte.
 * Ces méthodes ne sont appelées que derrière elle : sans elle, aucune page ni route ne les atteint.
 *
 * Le résultat se calcule au numéro exact du compte, comme le livre-journal et le registre des achats : un
 * sous-compte non rangé n'hérite pas de la catégorie de son parent. Le compte de résultat agrège à trois
 * chiffres et ne peut pas servir ici, puisque 70881 et 70880 tombent dans la même ligne 708 et peuvent être
 * rangés dans deux catégories différentes.
 *
 * Aux écritures s'ajoute la part des dotations des immobilisations affectées à une catégorie (bout 5) : la
 * dotation de la fiche sur l'exercice, multipliée par sa part. Seule la dotation économique compte, sur un
 * exercice ouvert comme clos (B5-P1), pour qu'une part ne change pas de nature à la clôture.
 *
 * S'y ajoute aussi la part des charges partagées (bout 10) : le solde d'un compte de charge d'un moyen
 * d'exploitation utilisé par les deux activités, multiplié par la part que le compte porte sur l'exercice
 * (BOI-BA-CHAMP-10-40 § 440). Le solde est celui des écritures, avoirs déduits et part privée sortie quand la
 * clôture l'a passée sur le compte même.
 */
class AncillaryResultLib {

	const INDIVIDUAL = 'individual';
	const COMPANY_MICRO = 'company-micro';
	const COMPANY_REAL = 'company-real';

	/**
	 * L'exercice a-t-il de quoi calculer un résultat : un compte rangé dans une catégorie annexe, ou une fiche
	 * affectée ? Sans l'un ni l'autre, l'onglet s'ouvre sur un état vide qui dit de ranger les comptes, et il
	 * n'y a pas de document : il n'aurait rien à montrer.
	 */
	public static function hasContent(\financialYear\FinancialYear $eFinancialYear): bool {

		return (
			\account\AccountLib::getClassesByIncomeCategory($eFinancialYear) !== [] or
			\account\AccountLib::getShared($eFinancialYear) !== [] or
			\asset\AncillaryLib::existsByFinancialYear($eFinancialYear)
		);

	}

	/**
	 * Le texte qui accompagne le résultat dépend de la forme et du régime : l'entreprise individuelle choisit
	 * chaque année de rattacher, la société au micro-BA déclare son annexe au réel, la société au réel la
	 * rattache au niveau de la société (B4-7).
	 */
	public static function getKind(\financialYear\FinancialYear $eFinancialYear): string {

		if($eFinancialYear->isIndividual()) {
			return self::INDIVIDUAL;
		}

		if($eFinancialYear['taxSystem'] === \financialYear\FinancialYear::MICRO_BA) {
			return self::COMPANY_MICRO;
		}

		return self::COMPANY_REAL;

	}

	/**
	 * Une seule requête sur les écritures, sur l'exercice et ses seuls comptes rangés, groupée par numéro de
	 * compte. Elle passe par l'index (financialYear, accountLabel) sur son premier champ. Un exercice clos ne
	 * bouge pas quand un compte change de catégorie ensuite : les comptes se recopient d'un exercice à l'autre,
	 * et ceux d'un exercice clos ne se rangent plus (`Account::acceptUpdateIncomeCategory()`).
	 *
	 * Sans compte rangé ni fiche affectée, le résultat est rendu vide sans requête sur les écritures,
	 * `hasContent` à faux. Un compte rangé suffit à ouvrir le document, même sans écriture : il dit alors
	 * qu'aucune n'est passée.
	 *
	 * Une catégorie n'a de colonne que si un de ses comptes porte une écriture ou qu'une fiche y est affectée,
	 * même à part nulle :
	 * une catégorie rangée mais sans mouvement sur l'exercice n'ajouterait qu'une colonne de zéros.
	 *
	 * Une seule voie par catégorie pour les dotations (B5-P2) : dès qu'une fiche est affectée à une catégorie,
	 * les comptes de dotation aux amortissements qui y sont rangés restent listés mais ne sont plus comptés. On
	 * ne peut pas savoir quelles fiches un tel sous-compte couvre, et la fiche est la mesure la plus fine.
	 *
	 * hasAmortization dit qu'une dotation de l'activité annexe est déjà suivie : par une fiche affectée, même à
	 * part nulle, ou par un sous-compte de 681 rangé qui porte un montant. Un 681 écarté l'est par une fiche de
	 * sa catégorie, qui suffit.
	 *
	 * hasShares dit qu'un compte à part porte des écritures sur l'exercice : comme un compte rangé, un compte
	 * à part sans mouvement n'ajouterait qu'une ligne à zéro.
	 *
	 * @return array{
	 *     kind: string,
	 *     isProvisional: bool,
	 *     hasContent: bool,
	 *     hasChargeClasses: bool,
	 *     hasAssets: bool,
	 *     hasAmortization: bool,
	 *     categories: array<string, array{products: float, charges: float, result: float}>,
	 *     total: array{products: float, charges: float, result: float},
	 *     products: array<array{class: string, description: string, category: string, amount: float, isCounted: bool}>,
	 *     charges: array<array{class: string, description: string, category: string, amount: float, isCounted: bool}>,
	 *     assets: array<array{asset: \asset\Asset, category: string, amortization: float, partPercent: float, amount: float}>,
	 *     assetsTotal: float,
	 *     hasShares: bool,
	 *     shares: array<array{class: string, description: string, category: string, balance: float, partPercent: float, amount: float}>,
	 *     sharesTotal: float
	 * }
	 */
	public static function getResult(\financialYear\FinancialYear $eFinancialYear): array {

		$categories = [];

		foreach(\account\AccountLib::getClassesByIncomeCategory($eFinancialYear) as $category => $classes) {
			foreach($classes as $class) {
				$categories[$class] = $category;
			}
		}

		$assets = self::getAssets($eFinancialYear);
		$assetCategories = array_unique(array_column($assets, 'category'));

		$shared = \account\AccountLib::getShared($eFinancialYear);

		$empty = ['products' => 0.0, 'charges' => 0.0, 'result' => 0.0];

		$result = [
			'kind' => self::getKind($eFinancialYear),
			'isProvisional' => ($eFinancialYear->isClosed() === FALSE),
			'hasContent' => ($categories !== [] or $assets !== [] or $shared !== []),
			'hasChargeClasses' => ($shared !== [] or array_any(array_keys($categories), fn($class) => \account\AccountLabelLib::isChargeClass((string)$class))),
			'hasAssets' => ($assets !== []),
			'hasAmortization' => FALSE,
			'categories' => [],
			'total' => $empty,
			'products' => [],
			'charges' => [],
			'assets' => [],
			'assetsTotal' => 0.0,
			'hasShares' => FALSE,
			'shares' => [],
			'sharesTotal' => 0.0,
		];

		if($result['hasContent'] === FALSE) {
			return $result;
		}

		$totals = [];

		if($categories !== [] or $shared !== []) {

			// Un compte à part n'est jamais rangé en entier (Account::properties()) : les deux listes ne se
			// recouvrent pas
			$cOperation = \journal\Operation::model()
				->select([
					'accountNumber',
					'amount' => new \Sql('SUM(IF(type = "'.\journal\Operation::CREDIT.'", amount, -amount))', 'float'),
				])
				->whereFinancialYear($eFinancialYear)
				->whereIsOpening(FALSE)
				->whereAccountNumber('IN', array_merge(array_keys($categories), array_keys($shared)))
				->group('accountNumber')
				->sort(['accountNumber' => SORT_ASC])
				->getCollection();

			$descriptions = \account\AccountLib::getIncomeDescriptions(new \Collection([$eFinancialYear]))[$eFinancialYear['id']];

			foreach($cOperation as $eOperation) {

				$class = $eOperation['accountNumber'];

				// Le solde est crédit moins débit, une charge se lit à l'opposé. La part s'arrondit avant de
				// s'ajouter, comme celle d'une fiche : le total est la somme de ce que la table montre
				if(array_key_exists($class, $shared)) {

					$balance = round(-$eOperation['amount'], 2);
					$amount = round($balance * $shared[$class]['partPercent'] / 100, 2);
					$category = $shared[$class]['category'];

					$result['shares'][] = [
						'class' => $class,
						'description' => $descriptions[$class],
						'category' => $category,
						'balance' => $balance,
						'partPercent' => $shared[$class]['partPercent'],
						'amount' => $amount,
					];

					$result['sharesTotal'] += $amount;

					$totals[$category] ??= $empty;
					$totals[$category]['charges'] += $amount;

					$result['total']['charges'] += $amount;

					continue;

				}

				$category = $categories[$class];

				// Le solde est crédit moins débit : un produit se lit tel quel, une charge à l'opposé
				$isCharge = \account\AccountLabelLib::isChargeClass($class);
				$amount = $isCharge ? -$eOperation['amount'] : $eOperation['amount'];
				$side = $isCharge ? 'charges' : 'products';

				$isAmortization = str_starts_with($class, \account\AccountSetting::ASSETS_AMORTIZATION_CHARGE_CLASS);
				$isCounted = ($isAmortization === FALSE or in_array($category, $assetCategories, TRUE) === FALSE);

				$result[$side][] = [
					'class' => $class,
					'description' => $descriptions[$class],
					'category' => $category,
					'amount' => round($amount, 2),
					'isCounted' => $isCounted,
				];

				if($isCounted === FALSE) {
					continue;
				}

				if($isAmortization and round($amount, 2) !== 0.0) {
					$result['hasAmortization'] = TRUE;
				}

				$totals[$category] ??= $empty;
				$totals[$category][$side] += $amount;

				$result['total'][$side] += $amount;

			}

		}

		// La part de chaque fiche s'arrondit avant de s'ajouter : c'est elle que la table des fiches montre, et
		// le total doit être la somme de ce qu'on lit. Une fiche à part nulle (exercice clos sans dotation
		// enregistrée, CL-01) ouvre quand même la colonne de sa catégorie : la synthèse au-dessus de la table des
		// fiches aurait sinon des libellés sans montant. Elle compte aussi comme une dotation prise en compte,
		// sans quoi le rappel du 681 inviterait à une écriture que la fiche remplace
		foreach($assets as $asset) {

			$result['assets'][] = $asset;
			$result['assetsTotal'] += $asset['amount'];
			$result['hasAmortization'] = TRUE;

			$totals[$asset['category']] ??= $empty;
			$totals[$asset['category']]['charges'] += $asset['amount'];

			$result['total']['charges'] += $asset['amount'];

		}

		$result['assetsTotal'] = round($result['assetsTotal'], 2);
		$result['sharesTotal'] = round($result['sharesTotal'], 2);
		$result['hasShares'] = ($result['shares'] !== []);

		foreach(\journal\IncomeBookLib::CATEGORIES as $category) {

			if(array_key_exists($category, $totals) === FALSE) {
				continue;
			}

			$result['categories'][$category] = self::round($totals[$category]);

		}

		$result['total'] = self::round($result['total']);

		return $result;

	}

	/**
	 * La part de chaque fiche affectée à une catégorie sur l'exercice. Sur un exercice clos, la dotation est
	 * celle qu'OTF a enregistrée à la clôture, qui fait foi et ne se recalcule pas ; une fiche reprise après la
	 * clôture n'en a pas, et sa part est nulle (CL-01). Sur un exercice ouvert, c'est celle de la période sur le
	 * plan, qui s'arrête à la cession (CL-04), comme la dotation que le compte de résultat ajoute.
	 *
	 * @return array<array{asset: \asset\Asset, category: string, amortization: float, partPercent: float, amount: float}>
	 */
	private static function getAssets(\financialYear\FinancialYear $eFinancialYear): array {

		$cAncillary = \asset\AncillaryLib::getByFinancialYear($eFinancialYear);

		if($cAncillary->empty()) {
			return [];
		}

		$amortizations = [];

		if($eFinancialYear->isClosed()) {

			$cAmortization = \asset\Amortization::model()
				->select([
					'asset',
					'amount' => new \Sql('SUM(amount)', 'float'),
				])
				->whereFinancialYear($eFinancialYear)
				->whereType(\asset\Amortization::ECONOMIC)
				->whereAsset('IN', $cAncillary->getColumnCollection('asset')->getIds())
				->group('asset')
				->getCollection();

			foreach($cAmortization as $eAmortization) {
				$amortizations[$eAmortization['asset']['id']] = $eAmortization['amount'];
			}

		}

		$assets = [];

		foreach($cAncillary as $eAncillary) {

			$eAsset = $eAncillary['asset'];

			// Une fiche cédée en partie sur l'exercice garde en base sa valeur entière ; le registre et le compte
			// de résultat la ramènent à la part sortie, et la part de l'annexe se lit sur la même mesure. Les
			// dotations enregistrées suivent le même rapport, comme dans `projectPartialDisposal()`
			$value = (float)$eAsset['value'];

			\asset\AssetLib::projectPartialDisposal($eAsset, $eFinancialYear);

			$amortization = $eFinancialYear->isClosed()
				? ($amortizations[$eAsset['id']] ?? 0.0) * ($value > 0 ? (float)$eAsset['value'] / $value : 1.0)
				: \asset\AmortizationLib::getPeriodAmortization($eAsset, $eFinancialYear);

			// La part conservée d'une cession partielle porte, sur l'exercice de la cession, la dotation d'avant la
			// cession : enregistrée au nom du bien entier, que la ligne ci-dessus ramène à sa part sortie, elle n'est pas
			// sur son plan, qui part de la cession. Le registre la lui rend par le même calcul.
			$amortization += \asset\AmortizationLib::getResumedInFinancialYear($eAsset, $eFinancialYear);

			$assets[] = [
				'asset' => $eAsset,
				'category' => $eAncillary['incomeCategory'],
				'amortization' => round($amortization, 2),
				'partPercent' => $eAncillary['partPercent'],
				'amount' => round($amortization * $eAncillary['partPercent'] / 100, 2),
			];

		}

		return $assets;

	}

	private static function round(array $amounts): array {

		return [
			'products' => round($amounts['products'], 2),
			'charges' => round($amounts['charges'], 2),
			'result' => round($amounts['products'] - $amounts['charges'], 2),
		];

	}

}
?>
