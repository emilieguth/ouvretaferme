<?php
namespace asset;

/**
 * L'affectation d'une immobilisation à une catégorie de l'activité annexe, pour un exercice et pour une part
 * de son usage (bout 5 du chantier multi-activités, R13, Q5). L'absence de ligne vaut l'activité agricole ou
 * principale : une fiche n'est jamais affectée sans qu'on l'ait demandé.
 *
 * Le pourcentage se calcule au temps d'utilisation, ou à la surface pour un bâtiment utilisé en même temps
 * par les deux activités (BOI-BA-CHAMP-10-40 § 440). La ligne vit par exercice parce que l'usage change d'une
 * année à l'autre, et un exercice clos garde la part qu'il avait.
 */
class AncillaryLib extends AncillaryCrud {

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['incomeCategory', 'partPercent'];
	}

	public static function getByAsset(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear): Ancillary {

		return Ancillary::model()
			->select(Ancillary::getSelection())
			->whereAsset($eAsset)
			->whereFinancialYear($eFinancialYear)
			->get();

	}

	/**
	 * Les fiches affectées d'un exercice, chacune avec tout ce que son plan d'amortissement demande : sur un
	 * exercice ouvert, la part se lit sur le plan (`AmortizationLib::getPeriodAmortization()`).
	 */
	public static function getByFinancialYear(\financialYear\FinancialYear $eFinancialYear): \Collection {

		return Ancillary::model()
			->select(Ancillary::getSelection() + [
				'asset' => Asset::getSelection(),
			])
			->whereFinancialYear($eFinancialYear)
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	public static function existsByFinancialYear(\financialYear\FinancialYear $eFinancialYear): bool {

		return Ancillary::model()
			->whereFinancialYear($eFinancialYear)
			->exists();

	}

	/**
	 * Les catégories qu'une fiche peut prendre sur un exercice, par la règle commune aux parts de l'activité
	 * annexe (`AccountLib::getAncillaryCategories()`), qui garde la sienne même sans compte rangé (CL-07).
	 *
	 * @return array<string, bool> la catégorie, et vrai quand elle n'a plus de compte rangé
	 */
	public static function getCategories(\financialYear\FinancialYear $eFinancialYear, Ancillary $eAncillaryExisting): array {

		return \account\AccountLib::getAncillaryCategories($eFinancialYear, $eAncillaryExisting->empty() ? NULL : $eAncillaryExisting['incomeCategory']);

	}

	/**
	 * Une fiche n'a qu'une affectation par exercice (B5-2) : une seconde saisie remplace la première, et
	 * « Non, activité agricole » arrive sans catégorie et retire la ligne (B5-3). L'élément reste alors sans
	 * id, et c'est ainsi que l'appelant sait quel message afficher.
	 */
	public static function create(Ancillary $e): void {

		$e->expects(['asset', 'financialYear', 'incomeCategory']);

		Ancillary::model()->beginTransaction();

			$eAncillaryExisting = self::getByAsset($e['asset'], $e['financialYear']);

			if($eAncillaryExisting->notEmpty()) {
				parent::delete($eAncillaryExisting);
			}

			if($e['incomeCategory'] !== NULL) {
				parent::create($e);
			}

		Ancillary::model()->commit();

	}

	/**
	 * Recopie à l'ouverture d'un exercice les affectations de l'exercice qui le précède, comme le plan de
	 * comptes recopie la catégorie de ses comptes (B5-4, CL-06). Une reprise oubliée ferait tomber la part à
	 * zéro sans rien dire.
	 *
	 * Elle part du seul exercice précédent : sans lui, il n'y a pas d'usage connu à reconduire. Elle ne passe
	 * par aucune porte et ne lit pas la structure connectée, parce que l'import et la reprise d'une
	 * comptabilité créent leurs exercices en ligne de commande. L'auteur de la ligne recopiée reste celui de
	 * l'affectation d'origine : en ligne de commande, il n'y a pas d'utilisateur à qui l'attribuer.
	 *
	 * Une fiche sortie avant le début du nouvel exercice n'y dote plus rien et n'est pas recopiée.
	 */
	public static function duplicateForFinancialYear(\financialYear\FinancialYear $eFinancialYear): void {

		$eFinancialYearPrevious = \financialYear\FinancialYearLib::getPreviousFinancialYear($eFinancialYear);

		if($eFinancialYearPrevious->empty()) {
			return;
		}

		$cAncillary = Ancillary::model()
			->select([
				'asset' => ['endedDate'],
				'incomeCategory', 'partPercent', 'createdBy',
			])
			->whereFinancialYear($eFinancialYearPrevious)
			->getCollection();

		foreach($cAncillary as $eAncillary) {

			if(
				$eAncillary['asset']['endedDate'] !== NULL and
				$eAncillary['asset']['endedDate'] < $eFinancialYear['startDate']
			) {
				continue;
			}

			self::create(new Ancillary([
				'asset' => $eAncillary['asset'],
				'financialYear' => $eFinancialYear,
				'incomeCategory' => $eAncillary['incomeCategory'],
				'partPercent' => $eAncillary['partPercent'],
				'createdBy' => $eAncillary['createdBy'],
			]));

		}

	}

	/**
	 * Une cession partielle scinde le bien en deux fiches. La part cédée dote jusqu'à la cession et garde son
	 * affectation (CL-04) ; la part conservée continue de doter sur le même usage, et reçoit donc la même
	 * affectation sur chaque exercice encore ouvert. Sans elle, la part conservée sortirait du résultat de
	 * l'annexe, et l'exercice suivant n'aurait rien à recopier. Un exercice clos garde ce qu'il avait.
	 *
	 * La ligne recopiée garde l'auteur de l'affectation d'origine : la cession ne choisit pas l'usage, elle le
	 * reconduit, et c'est celui qui l'a déclaré qui en répond. C'est aussi la règle de la recopie à
	 * l'ouverture d'un exercice.
	 */
	public static function copyToKeptAsset(Asset $eAssetDisposed, Asset $eAssetKept): void {

		$cAncillary = Ancillary::model()
			->select([
				'financialYear' => ['status'],
				'incomeCategory', 'partPercent', 'createdBy',
			])
			->whereAsset($eAssetDisposed)
			->getCollection();

		foreach($cAncillary as $eAncillary) {

			if($eAncillary['financialYear']['status'] !== \financialYear\FinancialYear::OPEN) {
				continue;
			}

			self::create(new Ancillary([
				'asset' => $eAssetKept,
				'financialYear' => $eAncillary['financialYear'],
				'incomeCategory' => $eAncillary['incomeCategory'],
				'partPercent' => $eAncillary['partPercent'],
				'createdBy' => $eAncillary['createdBy'],
			]));

		}

	}

	/** Une affectation ne survit pas à sa fiche : elle remonterait au résultat comme une fiche affectée. */
	public static function deleteByAsset(Asset $eAsset): void {

		self::deleteCollection(
			Ancillary::model()
				->select(['id'])
				->whereAsset($eAsset)
				->getCollection()
		);

	}

	/** Le pendant de `deleteByAsset()` pour une suppression en masse de fiches. */
	public static function deleteByAssets(array $ids): void {

		if($ids === []) {
			return;
		}

		self::deleteCollection(
			Ancillary::model()
				->select(['id'])
				->whereAsset('IN', $ids)
				->getCollection()
		);

	}

	/** Une affectation ne survit pas non plus à son exercice. */
	public static function deleteByFinancialYear(\financialYear\FinancialYear $eFinancialYear): void {

		self::deleteCollection(
			Ancillary::model()
				->select(['id'])
				->whereFinancialYear($eFinancialYear)
				->getCollection()
		);

	}

	private static function deleteCollection(\Collection $cAncillary): void {

		foreach($cAncillary as $eAncillary) {
			self::delete($eAncillary);
		}

	}

}
?>
