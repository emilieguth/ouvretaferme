<?php
namespace journal;

/**
 * Les reports de charges et de produits constatés d'avance, écrits par le point de clôture qui les
 * passe (`financialYear\ClosingDeferralLib`) et relus par la clôture suivante. Ce Lib ne calcule
 * rien : il pose, relit et retire les lignes, et journalise.
 */
class DeferralLib extends DeferralCrud {

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['type', 'financialYear', 'operation', 'startDate', 'endDate', 'amount', 'status'];
	}

	public static function create(Deferral $e): void {

		$e->expects(['type', 'operation', 'amount']);

		Deferral::model()->insert($e);

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_DEFERRAL_CREATE, [
			'deferral' => $e,
			'type' => match($e['type']) {
				Deferral::CHARGE => 'charge',
				Deferral::PRODUCT => 'product',
			},
		]);

	}

	/**
	 * Les reports que la clôture d'un exercice a posés, avec l'écriture qui les porte : ceux d'un
	 * exercice passé pour la part qui déborde encore, ceux de l'exercice en cours pour relire ce que
	 * son groupe a reporté.
	 */
	public static function getByFinancialYear(\financialYear\FinancialYear $eFinancialYear): \Collection {

		return Deferral::model()
			->select(Deferral::getSelection())
			->whereFinancialYear($eFinancialYear)
			->sort(['startDate' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

	}

	public static function getByOperations(\Collection $cOperation): \Collection {

		if($cOperation->empty()) {
			return new \Collection();
		}

		return Deferral::model()
			->select(Deferral::getSelection())
			->whereOperation('IN', $cOperation->getIds())
			->getCollection();

	}

	/**
	 * Les reports d'un groupe d'écritures qu'on supprime.
	 *
	 * Rien ne les emportait : un report ne vit que par l'écriture qu'il étale, et aucune contrainte de
	 * clé étrangère ne le retient. Supprimer le groupe, ou le modifier, ce qui revient au même tant
	 * qu'une modification détruit puis recrée, laissait un report désignant une écriture disparue,
	 * que l'écran de clôture affichait encore, sans libellé, sans montant et sans date d'origine.
	 *
	 * Un report posé sur une écriture d'origine ne passe pas ici : acceptDelete() le refuse, c'est le
	 * filet, et l'écriture se corrige par la clôture qui l'a reportée.
	 */
	public static function deleteByOperations(\Collection $cOperation): void {

		foreach(self::getByOperations($cOperation) as $eDeferral) {

			$eDeferral->validate('acceptDelete');

			self::delete($eDeferral);

			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_DEFERRAL_DELETE, $eDeferral);

		}

	}

	/**
	 * Tous les reports d'un exercice, quand sa clôture remplace ou retire son groupe : ils en sont la
	 * mémoire, y compris ceux posés sur une écriture d'origine, et le groupe suivant les recrée. Pas
	 * de validation, la clôture est seule à les écrire et seule à les retirer.
	 */
	public static function deleteByFinancialYear(\financialYear\FinancialYear $eFinancialYear): void {

		foreach(self::getByFinancialYear($eFinancialYear) as $eDeferral) {

			self::delete($eDeferral);

			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_DEFERRAL_DELETE, $eDeferral);

		}

	}

	/**
	 * Les écritures d'un groupe qui portent un report, par identifiant.
	 *
	 * Une écriture qui en porte un ne peut plus être retirée du groupe : le report l'étale sur
	 * l'exercice suivant, et le perdre laisserait la clôture sans la charge qu'elle attend. Le compte
	 * se fait en une requête pour tout le groupe, l'alternative étant une requête par ligne affichée.
	 *
	 * @return array<int, true>
	 */
	public static function getOperationsWithDeferral(\Collection $cOperation): array {

		if($cOperation->empty()) {
			return [];
		}

		$cDeferral = Deferral::model()
			->select(['operation'])
			->whereOperation('IN', $cOperation->getIds())
			->getCollection();

		$operations = [];

		foreach($cDeferral as $eDeferral) {
			$operations[$eDeferral['operation']['id']] = TRUE;
		}

		return $operations;

	}

}
?>
