<?php
namespace company;

/**
 * Ce que la comptabilité dit d'une structure qui s'inscrit à une formation : les conditions de
 * `learning\Course::checks` qui se lisent dans sa base, demandées par `learning\CourseLib::fillChecksMissing()`.
 */
class LearningLib {

	/**
	 * Les conditions remplies par chaque structure parmi celles demandées, par identifiant de
	 * structure. Toutes ont la comptabilité, l'appelant a écarté les autres.
	 *
	 * La base de chaque structure s'ouvre, donc migre, à chaque lecture (accepté le 2026-10-30 : la
	 * vérification se fait en direct). `keepConnection()` rend ensuite à la requête la structure et les
	 * bases qu'elle avait : la page qui demande lit la base commune, et continuerait sinon dans la base
	 * de la dernière structure lue.
	 */
	public static function getChecksMet(\Collection $cStructure, \Set $checks): array {

		return \structure\StructureLib::keepConnection(function() use($cStructure, $checks) {

			$checksMet = [];

			foreach($cStructure as $eStructure) {

				$eStructure->expects(['version']);

				\structure\StructureLib::connectDatabase($eStructure);

				$checksMet[$eStructure['id']] = self::getChecksMetByStructure($eStructure, $checks);

			}

			return $checksMet;

		});

	}

	/**
	 * L'exercice dont parlent les conditions est le dernier exercice ouvert : celui que la structure
	 * tient. Sans exercice ouvert, les quatre conditions qui portent sur lui manquent ensemble.
	 */
	private static function getChecksMetByStructure(\structure\Structure $eStructure, \Set $checks): \Set {

		$checksMet = new \Set();

		$eFinancialYear = \financialYear\FinancialYearLib::getLastOpen();

		if($eFinancialYear->notEmpty()) {

			$checksMet->value(\learning\Course::HAS_FINANCIAL_YEAR, TRUE);

			if($checks->value(\learning\Course::NO_OPERATION)) {
				$checksMet->value(\learning\Course::NO_OPERATION, \journal\Operation::model()->whereFinancialYear($eFinancialYear)->exists() === FALSE);
			}

			$checksMet->value(\learning\Course::FULL_ACCOUNTING, $eFinancialYear['accountingMode'] === \financialYear\FinancialYear::ACCOUNTING);

			if($checks->value(\learning\Course::HAS_VAT)) {
				$checksMet->value(\learning\Course::HAS_VAT, \financialYear\FinancialYearLib::getHasVatByFinancialYear($eStructure, $eFinancialYear));
			}

		}

		if($checks->value(\learning\Course::CLOSING_DUE)) {

			$closingDate = date('Y-m-d', \Clock::shift('+2 months'));

			$checksMet->value(\learning\Course::CLOSING_DUE, \financialYear\FinancialYearLib::getOpenFinancialYears()->contains(fn($e) => $e['endDate'] <= $closingDate));

		}

		if($checks->value(\learning\Course::HAS_CASHFLOW)) {
			$checksMet->value(\learning\Course::HAS_CASHFLOW, \bank\Cashflow::model()
				->whereStatus('!=', \bank\Cashflow::DELETED)
				->exists());
		}

		if($checks->value(\learning\Course::HAS_OPERATION)) {
			$checksMet->value(\learning\Course::HAS_OPERATION, \journal\Operation::model()->exists());
		}

		// Un cahier de caisse, quel que soit le moyen qu'il tient : la formation « Encaisser par carte et
		// sur les plateformes » apprend à le relier à SumUp ou à Stripe.
		if($checks->value(\learning\Course::HAS_REGISTER)) {
			$checksMet->value(\learning\Course::HAS_REGISTER, \cash\Register::model()->whereStatus(\cash\Register::ACTIVE)->exists());
		}

		return $checksMet;

	}

}
?>
