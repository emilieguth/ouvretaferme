<?php
namespace fees;

class HistoryLib extends HistoryCrud {

	/** Les dépôts et les réouvertures d'une déclaration, du plus récent au plus ancien. */
	public static function getByDeclaration(Declaration $eDeclaration): \Collection {

		if($eDeclaration->empty()) {
			return new \Collection();
		}

		return History::model()
			->select(History::getSelection() + [
				'doneBy' => \user\User::getSelection(),
			])
			->whereDeclaration($eDeclaration)
			->sort(['doneAt' => SORT_DESC, 'id' => SORT_DESC])
			->getCollection();

	}

	/** Le total déclaré de chaque dépôt, par identifiant d'historique. Une réouverture n'a pas d'instantané, donc pas de total. */
	public static function getTotals(\Collection $cHistory): array {

		$totals = [];

		foreach($cHistory as $eHistory) {
			$totals[$eHistory['id']] = ($eHistory['snapshot'] === NULL) ? NULL : round(array_sum(array_map(
				fn(array $beneficiary) => array_sum(array_column($beneficiary['amounts'], 'declared')),
				$eHistory['snapshot']['beneficiaries']
			)), 2);
		}

		return $totals;

	}

}
?>
