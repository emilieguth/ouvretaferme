<?php
namespace financialYear;

/**
 * Requalification du type de comptabilité d'un exercice, en dehors de l'écran.
 *
 * L'écran d'exercice fige accountingType dès la première écriture, et ne laisse plus que le format
 * GAEC sur un exercice clos : getPropertiesUpdate() ne construit plus la propriété, donc rien ne la
 * change, POST forgé compris. C'est le bon contrat pour un utilisateur, dont une écriture a été
 * saisie sous un type donné. Ce n'est pas le bon pour corriger une étiquette que le code a posée
 * lui-même : jusqu'au 16/09/2026, accountingType valait ACCRUAL pour tout exercice hors micro, sans
 * que personne l'ait choisi.
 *
 * La liste des propriétés construites est fixée à la main, mais build() reste le point de passage :
 * les étapes accountingType.reelNormal et accountingType.cashReceipts s'appliquent, et le réel
 * normal comme le livre des recettes gardent le type que la loi leur impose. La méthode rend alors
 * FALSE sans rien écrire, plutôt que d'écrire ce que le schéma vient de corriger.
 */
class AccountingTypeLib {

	/**
	 * Rend TRUE quand le type a été écrit, FALSE quand build() l'a ramené à sa valeur d'avant.
	 */
	public static function requalify(FinancialYear $eFinancialYear, string $accountingType): bool {

		$eFinancialYear->expects(['id', 'taxSystem', 'accountingMode', 'accountingType']);

		$fw = new \FailWatch();

		// update() lit ce compteur sans garde : c'est d'ordinaire la page qui le pose.
		$eFinancialYear['nOperation'] = \journal\OperationLib::countByFinancialYear($eFinancialYear);

		// update() journalise les changements en comparant l'élément à son état d'avant.
		$eFinancialYear['eOld'] = clone $eFinancialYear;

		// Les trois propriétés voyagent ensemble : les étapes reelNormal et cashReceipts ne se
		// prononcent que si taxSystem et accountingMode ont été construits, et laisseraient passer
		// n'importe quelle valeur si on ne postait que le type.
		$eFinancialYear->build(['taxSystem', 'accountingMode', 'accountingType'], [
			'taxSystem' => $eFinancialYear['taxSystem'],
			'accountingMode' => $eFinancialYear['accountingMode'],
			'accountingType' => $accountingType,
		]);

		$fw->validate();

		if($eFinancialYear['accountingType'] === $eFinancialYear['eOld']['accountingType']) {
			return FALSE;
		}

		FinancialYearLib::update($eFinancialYear, ['accountingType']);

		return TRUE;

	}

}
?>
