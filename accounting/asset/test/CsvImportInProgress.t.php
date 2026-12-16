<?php
namespace asset;

/**
 * L'import CSV et les immobilisations en cours (comptes 23x).
 *
 * `importAssets()` ne connaissait que ENDED et ONGOING : une fiche importée sur un compte 23x
 * sortait ONGOING, là où `AssetLib::create()` pose WAITING pour la même fiche saisie à l'écran.
 * Conséquence mesurée sur une structure : 5 fiches en 231 et 2346 qu'aucun écran ne pouvait
 * plus virer vers leur compte définitif, `page/index.p.php` refusant par NotExistsAction toute
 * source qui n'est pas WAITING.
 *
 * Lancement : dev/test package=asset file=CsvImportInProgress
 */
class CsvImportInProgressTest extends \account\AccountingTest {

	private function importOne(string $classLike, array $values = []): Asset {

		$eFinancialYear = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();

		// Le build de la fiche lit l'exercice sur la structure connectée, et l'insert horodate au
		// nom de l'utilisateur connecté ; en CLI il n'y a ni l'un ni l'autre, le test les pose.
		\structure\Structure::getConnected()['eFinancialYear'] = $eFinancialYear;
		\user\ConnectionLib::setOnline(
			\user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get()
		);

		$eAccount = \account\Account::model()
			->select(['id', 'class'])
			->whereClass('LIKE', $classLike)
			->whereFinancialYear($eFinancialYear)
			->sort(['id' => SORT_ASC])
			->get();

		$description = 'TEST import immo en cours '.uniqid();

		CsvLib::importAssets($eFinancialYear, [
			$values + [
				'accountId' => $eAccount['id'],
				'account' => $eAccount['class'],
				'description' => $description,
				'value' => 2796.04,
				'residualValue' => 0.0,
				'economicMode' => Asset::WITHOUT,
				'economicDuration' => NULL,
				'fiscalMode' => Asset::WITHOUT,
				'fiscalDuration' => NULL,
				'economicAmortization' => 0.0,
				'acquisitionDate' => '2024-12-31',
				'startDate' => '2024-12-31',
			],
		]);

		return Asset::model()
			->select(Asset::getSelection())
			->whereDescription($description)
			->get();

	}

	public function testInProgressAccountIsWaiting(): void {

		$eAsset = $this->importOne('231%');

		$this->assertEquals(TRUE, $eAsset->notEmpty(), 'la fiche est importée');
		$this->assertEquals(Asset::WAITING, $eAsset['status'], 'un compte 23x entre en attente de virement');

	}

	/** Le statut est celui qu'aurait la même fiche saisie à l'écran, condition du virement. */
	public function testWaitingAssetAcceptsTransfer(): void {

		$eAsset = $this->importOne('2346%');

		$this->assertEquals(TRUE, $eAsset->isInProgress(), 'la fiche est bien une immo en cours');
		$this->assertEquals(Asset::WAITING, $eAsset['status'], 'les plantations en cours entrent en attente aussi');

	}

	/** La correction ne déborde pas : un compte d'immobilisation ordinaire garde son statut. */
	public function testOrdinaryAccountKeepsItsStatus(): void {

		$eAsset = $this->importOne('215%', [
			'economicMode' => Asset::LINEAR,
			'economicDuration' => 96,
			'fiscalMode' => Asset::LINEAR,
			'fiscalDuration' => 96,
		]);

		$this->assertEquals(Asset::ONGOING, $eAsset['status'], 'un compte 215 reste en cours d\'amortissement');

	}

}
?>
