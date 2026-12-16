<?php
namespace asset;

/**
 * L'import CSV et le dérogatoire.
 *
 * Deux défauts couverts : l'import n'empruntait pas AssetLib::create(), donc isExcess n'était
 * jamais calculé — une fiche importée avec un plan fiscal plus rapide ne dotait jamais son 145 ;
 * et le solde dérogatoire de l'ancien outil n'avait pas de colonne pour entrer.
 *
 * Lancement : dev/test package=asset file=CsvImportExcess
 */
class CsvImportExcessTest extends \account\AccountingTest {

	private function importOne(array $values): Asset {

		$eFinancialYear = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();

		// Le build de la fiche lit l'exercice sur la structure connectée, et l'insert horodate au
		// nom de l'utilisateur connecté ; en CLI il n'y a ni l'un ni l'autre, le test les pose.
		\structure\Structure::getConnected()['eFinancialYear'] = $eFinancialYear;
		\user\ConnectionLib::setOnline(
			\user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get()
		);

		$eAccount = \account\Account::model()
			->select(['id', 'class'])
			->whereClass('LIKE', '215%')
			->whereFinancialYear($eFinancialYear)
			->sort(['id' => SORT_ASC])
			->get();

		$description = 'TEST import dérogatoire '.uniqid();

		CsvLib::importAssets($eFinancialYear, [
			$values + [
				'accountId' => $eAccount['id'],
				'account' => $eAccount['class'],
				'description' => $description,
				'value' => 9000.0,
				'residualValue' => 0.0,
				'economicMode' => Asset::LINEAR,
				'economicDuration' => 96,
				'fiscalMode' => Asset::LINEAR,
				'fiscalDuration' => 96,
				'economicAmortization' => 1000.0,
				'acquisitionDate' => '2024-06-01',
				'startDate' => '2024-06-01',
			],
		]);

		return Asset::model()
			->select(Asset::getSelection())
			->whereDescription($description)
			->get();

	}

	public function testFasterFiscalPlanOpensExcess(): void {

		$eAsset = $this->importOne(['fiscalMode' => Asset::DEGRESSIVE, 'fiscalDuration' => 60]);

		$this->assertEquals(TRUE, $eAsset->notEmpty(), 'la fiche est importée');
		$this->assertEquals(TRUE, $eAsset['isExcess'], 'le plan fiscal plus rapide ouvre le dérogatoire');

	}

	/**
	 * Une durée fiscale plus longue, sans valeur résiduelle : l'excédent de la dotation comptable se réintègre hors
	 * comptabilité (BOI-BIC-AMT-10-40-10 § 40), et le plan ne le calcule que sur une fiche marquée.
	 */
	public function testSlowerFiscalPlanIsFollowed(): void {

		$eAsset = $this->importOne(['economicDuration' => 36, 'fiscalDuration' => 60]);

		$this->assertEquals(TRUE, $eAsset->notEmpty(), 'la fiche est importée');
		$this->assertEquals(TRUE, $eAsset['isExcess'], 'le plan fiscal plus long est suivi');

	}

	public function testDeclaredExcessBalanceIsStored(): void {

		$eAsset = $this->importOne(['fiscalMode' => Asset::DEGRESSIVE, 'fiscalDuration' => 60, 'excessAmortization' => 320.5]);

		$this->assertEquals(320.5, round((float)$eAsset['excessAmortization'], 2), 'le solde dérogatoire du fichier est enregistré');

	}

	/** Un fichier sans la colonne : la valeur est absente du tableau, l'import ne casse pas. */
	public function testLegacyFileWithoutColumn(): void {

		$eAsset = $this->importOne([]);

		$this->assertEquals(TRUE, $eAsset->notEmpty(), 'la fiche est importée');
		$this->assertEquals(FALSE, $eAsset['isExcess'], 'deux plans identiques ne dérogent pas');
		$this->assertEquals(0.0, round((float)$eAsset['excessAmortization'], 2), 'le solde dérogatoire vaut zéro par défaut');

	}

	/**
	 * La fin du plan d'une fiche importée est celle qu'aurait la même fiche saisie à l'écran.
	 *
	 * `importAssets()` recalculait la date sans retirer le dernier jour, là où `updateEndDate()` le
	 * retire : toute fiche importée finissait un jour trop tard. Mesuré sur une structure avant
	 * correction : 102 fiches sur 104, soit exactement celles issues de l'import.
	 */
	public function testEndDateMatchesTheLib(): void {

		$eAsset = $this->importOne([]);

		$expected = AssetLib::updateEndDate($eAsset);

		$this->assertEquals($expected, $eAsset['endDate'], 'la fin du plan suit la règle du Lib');
		$this->assertEquals('2032-05-31', $eAsset['endDate'], 'soit le dernier jour du 96e mois');

	}

}
?>
