<?php
namespace financialYear;

/**
 * La porte de l'assujettissement à la TVA d'un exercice (lot I16) : ce que chaque page qui la pose
 * prépare, et le refus des écritures qui arriveraient sans être passées par elle.
 */
class HasVatLib {

	/**
	 * Prépare la porte sur $data quand l'exercice ne dit pas si la structure était redevable, et dit
	 * s'il faut la montrer. La page qui l'appelle rend alors la porte à la place de son écran : la vue
	 * partagée `financialYear/hasVat:panel` pour un panneau, sa propre vue pour une page.
	 *
	 * Le droit de répondre est celui de modifier la TVA de la structure, comme à la porte de la
	 * liasse : c'est dans sa configuration que la réponse s'écrit.
	 */
	public static function prepare(\stdClass $data, FinancialYear $eFinancialYear, string $gesture): bool {

		if(FinancialYearLib::isHasVatMissing($data->eStructure, $eFinancialYear) === FALSE) {
			return FALSE;
		}

		$data->gesture = $gesture;
		$data->eFinancialYearHasVat = $eFinancialYear;
		$data->eConfiguration = $data->eStructure->conf();
		$data->isHasVatWritable = self::isWritable($data->eStructure);

		return TRUE;

	}

	/**
	 * Répondre à la question, à la porte comme à l'étape Importer d'une reprise FEC qui crée un
	 * exercice, c'est modifier la TVA de la structure.
	 */
	public static function isWritable(\structure\Structure $eStructure): bool {

		$eConfiguration = $eStructure->conf();

		return (
			$eConfiguration->canUpdate() and
			$eConfiguration->acceptUpdateVat()
		);

	}

	/**
	 * Le premier exercice non renseigné d'une liste, l'exercice en cours d'abord. Sert aux écrans dont
	 * le formulaire laisse choisir l'exercice (import FEC, date d'une cession) : la porte se pose sur
	 * tous ceux qu'il propose, sinon celui qu'on choisit serait refusé sans question pour y répondre.
	 * Un exercice n'est non renseigné que s'il précède la première réponse de l'historique, donc ce
	 * sont surtout les exercices passés, justement ceux qu'une reprise FEC vise.
	 */
	public static function getMissing(\structure\Structure $eStructure, \Collection $cFinancialYear): FinancialYear {

		$eFinancialYearCurrent = $eStructure['eFinancialYear'];

		if(
			$eFinancialYearCurrent->notEmpty() and
			$cFinancialYear->offsetExists($eFinancialYearCurrent['id']) and
			FinancialYearLib::isHasVatMissing($eStructure, $eFinancialYearCurrent)
		) {
			return $eFinancialYearCurrent;
		}

		foreach($cFinancialYear as $eFinancialYear) {

			if(FinancialYearLib::isHasVatMissing($eStructure, $eFinancialYear)) {
				return $eFinancialYear;
			}

		}

		return new FinancialYear();

	}

	/**
	 * Une écriture postée sur un exercice non renseigné n'est pas passée par la porte : l'écran a été
	 * contourné, ou la réponse a été retirée entre-temps. Elle se refuse, sinon elle s'écrirait sur une
	 * lecture de la TVA que personne n'a donnée. Rend FALSE sur un refus, pour l'appelant qui doit
	 * s'arrêter avant d'écrire plutôt qu'à la validation qui suit (`ImportLib::create()`).
	 */
	public static function check(\structure\Structure $eStructure, FinancialYear $eFinancialYear): bool {

		if(FinancialYearLib::isHasVatMissing($eStructure, $eFinancialYear)) {
			\Fail::log('FinancialYear::hasVatMissing', [$eFinancialYear]);
			return FALSE;
		}

		return TRUE;

	}

	/**
	 * Même refus, sur les exercices où viennent de s'écrire des écritures. L'exercice se relit en
	 * base plutôt que dans la liste mémoïsée : au livre des recettes, une date postérieure crée
	 * l'exercice suivant pendant l'écriture même.
	 */
	public static function checkOperations(\structure\Structure $eStructure, \Collection $cOperation): void {

		$ids = [];

		foreach($cOperation as $eOperation) {
			$ids[] = $eOperation['financialYear']['id'];
		}

		if($ids === []) {
			return;
		}

		$cFinancialYear = FinancialYear::model()
			->select('id', 'startDate')
			->whereId('IN', array_unique($ids))
			->getCollection();

		foreach($cFinancialYear as $eFinancialYear) {
			self::check($eStructure, $eFinancialYear);
		}

	}

}
?>
