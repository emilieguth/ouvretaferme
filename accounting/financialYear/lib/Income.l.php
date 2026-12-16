<?php
namespace financialYear;

/**
 * Les recettes saisies à la main d'une année civile que Ouvretaferme n'a pas (R17).
 *
 * Une saisie ne remplace jamais un exercice : quand un exercice couvre ensuite l'année, c'est lui que lisent les
 * seuils, et la saisie se dit remplacée sans être effacée (B6-8). `overview\ThresholdLib` en décide, ce Lib ne fait
 * que lire et écrire les lignes.
 */
class IncomeLib extends IncomeCrud {

	/** Les années qu'on peut saisir : le schéma n'en connaît pas avant, et une année non close n'a pas de total. */
	public static function acceptYear(int $year): bool {

		return (
			$year >= Income::model()->getPropertyRange('year')[0] and
			$year < \Clock::year()
		);

	}

	/**
	 * La saisie complète aussi l'année agricole d'un exercice civil absent, avec ou sans activité annexe, pour trois
	 * seuils : celui du réel normal, que lit toute structure dont un exercice est au réel simplifié ou normal, celui
	 * du réel simplifié d'une société à l'impôt sur les sociétés, et celui du micro-BA, que lit tout exercice à ce
	 * régime (décidé le 2026-11-09).
	 */
	public static function isAgriculturalWritable(): bool {

		return FinancialYearLib::getAll()
			->find(fn(FinancialYear $eFinancialYear) => (
				\overview\ThresholdLib::acceptMeasureRealNormal($eFinancialYear) or
				\overview\ThresholdLib::acceptRealSimplified($eFinancialYear) or
				\overview\ThresholdLib::acceptMicroBa($eFinancialYear)
			))
			->notEmpty();

	}

	/**
	 * L'année est lue par le seuil du réel simplifié d'une société à l'impôt sur les sociétés, qui la mesure en
	 * chiffre d'affaires : celui-ci lit les deux années civiles qui précèdent la clôture de l'exercice.
	 */
	public static function isTurnover(int $year): bool {

		return FinancialYearLib::getAll()
			->find(fn(FinancialYear $eFinancialYear) => (
				\overview\ThresholdLib::acceptRealSimplified($eFinancialYear) and
				in_array((int)substr($eFinancialYear['endDate'], 0, 4) - $year, [1, 2], TRUE)
			))
			->notEmpty();

	}

	/**
	 * Les lignes des années demandées, par année puis par catégorie.
	 *
	 * @return \Collection<int, \Collection<string, Income>>
	 */
	public static function getByYears(array $years): \Collection {

		if($years === []) {
			return new \Collection();
		}

		return Income::model()
			->select(Income::getSelection())
			->whereYear('IN', $years)
			->getCollection(index: ['year', 'incomeCategory']);

	}

	/** Les lignes d'une année, par catégorie. */
	public static function getByYear(int $year): \Collection {

		return Income::model()
			->select(Income::getSelection())
			->whereYear($year)
			->getCollection(index: 'incomeCategory');

	}

	/**
	 * Les catégories que le panneau d'une année propose, dans l'ordre de `Income::CATEGORIES` : l'activité
	 * agricole, celles que la structure a rangées sur un de ses exercices, et celles que l'année a déjà saisies.
	 * Hors de la porte de l'activité annexe, la seule activité agricole, que lisent le réel normal et le micro-BA.
	 */
	public static function getCategories(\Collection $cIncome): array {

		if(\account\Account::isAncillaryWritable() === FALSE) {

			if(self::isAgriculturalWritable()) {
				return [Income::AGRICULTURAL];
			}

			return [];

		}

		$categories = [
			Income::AGRICULTURAL,
			...array_merge([], ...array_values(\journal\IncomeBookLib::getCategoriesByClass(FinancialYearLib::getAll()))),
			...$cIncome->getKeys(),
		];

		return array_values(array_intersect(Income::CATEGORIES, $categories));

	}

	/**
	 * Une année entière en un geste : les lignes construites s'écrivent, une ligne neuve se crée, et une catégorie
	 * vidée perd sa ligne. L'unicité (année, catégorie) tient par le Lib, qui part toujours des lignes en base.
	 *
	 * Le geste se journalise (B6-A14) : ces montants font le seuil de l'article 75 au même titre que le nombre
	 * d'associés, journalisé avec la modification de l'exercice.
	 *
	 * @param \Collection<string, Income> $cIncomeSaved les lignes à écrire, par catégorie
	 * @param \Collection<string, Income> $cIncomeDeleted les lignes à retirer, par catégorie
	 */
	public static function saveYear(int $year, \Collection $cIncomeSaved, \Collection $cIncomeDeleted): void {

		Income::model()->beginTransaction();

			foreach($cIncomeSaved as $eIncome) {

				if($eIncome->exists()) {
					self::update($eIncome, Income::getPropertiesByCategory($eIncome['incomeCategory']));
				} else {
					self::create($eIncome);
				}

			}

			foreach($cIncomeDeleted as $eIncome) {
				self::delete($eIncome);
			}

			if($cIncomeSaved->notEmpty() or $cIncomeDeleted->notEmpty()) {
				\securing\LogLib::createByValues(\securing\LogSetting::EVENT_FINANCIAL_YEAR_INCOME, [
					'year' => $year,
					'cIncomeSaved' => $cIncomeSaved,
					'cIncomeDeleted' => $cIncomeDeleted,
				]);
			}

		Income::model()->commit();

	}

	public static function update(Income $e, array $properties): void {

		$e['updatedAt'] = new \Sql('NOW()');

		parent::update($e, [...$properties, 'updatedAt']);

	}

}
?>
