<?php
namespace asset;

/**
 * La suppression d'une fiche sans dotation enregistrée emporte ses dépréciations et ses révisions de
 * plan (chantier cession-immo, lot L20). Elle les laissait en base, rattachées à une fiche disparue.
 *
 * Une dépréciation ne s'écrit au journal qu'à la clôture : tant qu'elle ne l'est pas, elle n'est qu'une
 * saisie sur la fiche et part avec elle. Écrite, elle retient la fiche, sans quoi le journal clos
 * garderait un 29 qui ne déprécie plus rien. Le cas se pose sur un bien sans plan d'amortissement, qu'aucune
 * dotation aux amortissements ne retient.
 *
 * Lancement : dev/test package=asset file=AssetDeleteDepreciation
 */
class AssetDeleteDepreciationTest extends AssetFixtureTest {

	public function setUp(): void {

		parent::setUp();

		// La dépréciation et ses révisions horodatent au nom de l'utilisateur connecté ; en CLI il n'y en a pas.
		\user\ConnectionLib::setOnline(
			\user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get()
		);

	}

	public function testDeletionCarriesDepreciationsAndRevisions(): void {

		$eFinancialYear = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();

		if($this->assertDecorPresent($eFinancialYear->notEmpty(), 'un exercice ouvert sur la structure '.static::STRUCTURE) === FALSE) {
			return;
		}

		$eAsset = self::asset($eFinancialYear, ['value' => 10000.0, 'description' => 'Tracteur test suppression']);

		$this->createDepreciation($eAsset, $eFinancialYear);

		// Sans build() : ce que le formulaire du changement de durée vérifie (date d'effet, bornes de la
		// durée) n'est pas l'objet du cas, qui ne lit que la révision laissée en base et que la
		// suppression doit emporter.
		RevisionLib::create(new Revision([
			'asset' => AssetLib::getById($eAsset['id']),
			'type' => Revision::DURATION,
			'date' => $eFinancialYear['startDate'],
			'financialYear' => $eFinancialYear,
			'amortizableBase' => 10000.0,
			'durationOld' => 60,
			'durationNew' => 48,
		]));

		$this->assertEquals(2, $this->countRevisions($eAsset), 'la dotation et le changement de durée ouvrent chacun leur segment');

		$eAsset = AssetLib::getById($eAsset['id']);

		$this->assertTrue($eAsset->acceptDelete(), 'une dépréciation que la clôture n\'a pas écrite ne retient pas la fiche');

		AssetLib::delete($eAsset);

		$this->assertEquals(0, DepreciationLib::countByAsset($eAsset), 'la suppression emporte la dépréciation');
		$this->assertEquals(0, $this->countRevisions($eAsset), 'et les deux révisions');

	}

	public function testBookedDepreciationKeepsTheAsset(): void {

		$eFinancialYear = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();

		if($this->assertDecorPresent($eFinancialYear->notEmpty(), 'un exercice ouvert sur la structure '.static::STRUCTURE) === FALSE) {
			return;
		}

		// 211 : un terrain, sans plan d'amortissement, donc sans dotation aux amortissements qui le retienne.
		$eAsset = self::asset($eFinancialYear, [
			'accountNumber' => '211',
			'accountLabel' => '21100000',
			'value' => 10000.0,
			'description' => 'Parcelle test suppression',
			'economicMode' => Asset::WITHOUT,
			'economicDuration' => NULL,
			'fiscalMode' => Asset::WITHOUT,
			'fiscalDuration' => NULL,
		]);

		$this->createDepreciation($eAsset, $eFinancialYear);

		$this->assertTrue(AssetLib::getById($eAsset['id'])->acceptDelete(), 'saisie, la dépréciation ne retient pas le terrain');

		$eJournalCode = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD_BILAN);
		$cOperation = DepreciationLib::write($eFinancialYear, AssetLib::getById($eAsset['id']), $eJournalCode, simulate: FALSE);

		$this->assertEquals(2, $cOperation->count(), 'la clôture écrit la dotation');
		$this->assertFalse(AssetLib::getById($eAsset['id'])->acceptDelete(), 'écrite, elle le retient');

	}

	/**
	 * Le terrain dont la dépréciation est écrite ne se modifie plus en entier (lot L21) : le 68 et le 29 ont été
	 * calculés sur sa valeur et ses dates, que rien ne rattrape ensuite. La purge d'un import et le rattachement d'une
	 * écriture en complément le retiennent pareil.
	 */
	public function testBookedDepreciationFreezesTheLand(): void {

		$eFinancialYear = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();

		if($this->assertDecorPresent($eFinancialYear->notEmpty(), 'un exercice ouvert sur la structure '.static::STRUCTURE) === FALSE) {
			return;
		}

		$eAsset = self::asset($eFinancialYear, [
			'accountNumber' => '211',
			'accountLabel' => '21100000',
			'value' => 10000.0,
			'description' => 'Parcelle test modification',
			'economicMode' => Asset::WITHOUT,
			'economicDuration' => NULL,
			'fiscalMode' => Asset::WITHOUT,
			'fiscalDuration' => NULL,
		]);

		$this->createDepreciation($eAsset, $eFinancialYear);

		$eAssetSaved = AssetLib::getById($eAsset['id']);

		$this->assertTrue($eAssetSaved->acceptUpdateAll(), 'saisie, la dépréciation laisse modifier le terrain');
		$this->assertTrue($eAssetSaved->acceptPurge(), 'et purger son import');
		$this->assertTrue($eAssetSaved->acceptAttach(), 'et lui rattacher une écriture en complément');

		$eJournalCode = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD_BILAN);
		DepreciationLib::write($eFinancialYear, AssetLib::getById($eAsset['id']), $eJournalCode, simulate: FALSE);

		$eAssetBooked = AssetLib::getById($eAsset['id']);

		$this->assertFalse($eAssetBooked->acceptUpdateAll(), 'écrite, elle fige le terrain');
		$this->assertFalse($eAssetBooked->acceptPurge(), 'et retient la purge');
		$this->assertFalse($eAssetBooked->acceptAttach(), 'comme le rattachement d\'une écriture qui augmenterait sa valeur');
		$this->assertTrue($eAssetBooked->acceptUpdate(), 'le champ rapide de la description reste ouvert');

	}

	private function createDepreciation(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear): void {

		// Sans build() : le formulaire borne le montant par la valeur à la clôture, que le décor ne pose pas.
		DepreciationLib::create(new Depreciation([
			'asset' => AssetLib::getById($eAsset['id']),
			'financialYear' => $eFinancialYear,
			'amount' => 1500.0,
			'way' => Depreciation::DOTATION,
			'type' => Depreciation::NORMAL,
			'reason' => 'Décor',
		]));

	}

	private function countRevisions(Asset $eAsset): int {

		return Revision::model()
			->whereAsset($eAsset)
			->count();

	}

}
?>
