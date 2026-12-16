<?php
namespace financialYear;

/**
 * Les points de clôture que l'utilisateur déclare avoir vérifiés lui-même.
 *
 * L'assistant de clôture se parcourt en plusieurs fois : sans trace, on reprend tout depuis le
 * début à chaque séance. La coche est un marque-page, jamais une dérogation — elle ne débloque
 * rien et ne change aucun décompte, elle replie.
 */
Class CheckLib extends CheckCrud {

	public static function getByFinancialYear(FinancialYear $eFinancialYear): \Collection {

		return Check::model()
			->select(Check::getSelection())
			->whereFinancialYear($eFinancialYear)
			->getCollection(index: 'checkKey');

	}

	/**
	 * Déclare un point vérifié, ou remplace la déclaration précédente.
	 */
	public static function verify(FinancialYear $eFinancialYear, string $checkKey, array $signature): void {

		$eCheck = new Check([
			'financialYear' => $eFinancialYear,
			'checkKey' => $checkKey,
			'signature' => $signature,
		]);

		Check::model()
			->option('add-replace')
			->insert($eCheck);

	}

	/**
	 * Retire la déclaration de vérification d'un point.
	 */
	public static function unverify(FinancialYear $eFinancialYear, string $checkKey): void {

		Check::model()
			->whereFinancialYear($eFinancialYear)
			->whereCheckKey($checkKey)
			->delete();

	}

}
?>
