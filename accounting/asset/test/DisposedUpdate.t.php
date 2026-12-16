<?php
namespace asset;

/**
 * Une fiche sortie de l'actif ne se modifie plus, sauf ce que sa sortie fiscale demande encore (chantier
 * cession-immo, lot L18).
 *
 * La sortie a passé ses écritures d'après la fiche telle qu'elle était : la modifier, la supprimer ou la
 * réécrire par l'API ferait diverger la fiche du journal. Restent ouverts, sur une fiche sortie sans
 * dotation enregistrée, les dates d'entrée et le plan fiscal, que la plus-value lit pour son court ou long
 * terme et ses amortissements réputés (`AssetLib::getPropertiesUpdateFiscal()`), et leur saisie passe par
 * les mêmes contrôles que la modification complète, bien qu'elle ne poste ni le compte ni le mode économique.
 *
 * Décor : F1, celui de `SaleFixtureTest`, exercice 2026 ouvert.
 *
 * Lancement : dev/test package=asset file=DisposedUpdate
 */
class DisposedUpdateTest extends SaleFixtureTest {

	public function testDisposedAssetIsNoLongerUpdatable(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->disposeTitle();

		$this->assertFalse($eAsset->acceptUpdate(), 'un titre cédé ne se modifie plus');
		$this->assertFalse($eAsset->acceptDelete(), 'ni ne se supprime, sans dotation enregistrée pourtant');
		$this->assertTrue($eAsset->acceptUpdateFiscal(), 'mais sa sortie fiscale se complète encore');

		$eAssetScrapped = new Asset(['status' => Asset::SCRAPPED]);
		$this->assertFalse($eAssetScrapped->acceptUpdate(), 'une fiche mise au rebut non plus');

	}

	public function testDisposedAssetWithAmortizationIsFrozen(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset();
		AssetLib::disposeFromInput(AssetLib::getById($eAsset['id']), $this->input(['thirdParty' => (string)$this->eThirdParty()['id']]), sale: TRUE);

		$eAsset = AssetLib::getById($eAsset['id']);

		if($this->assertDecorPresent(AssetLib::hasAmortization($eAsset), 'la dotation de sortie du tracteur cédé au '.self::ENDED_DATE) === FALSE) {
			return;
		}

		$this->assertFalse($eAsset->acceptUpdate(), 'un bien amorti cédé ne se modifie plus');
		$this->assertFalse($eAsset->acceptUpdateFiscal(), 'et sa dotation de sortie, calculée sur ses dates et son plan, les fige');

	}

	public function testAssetOnBalanceSheetStaysUpdatable(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->assertTrue($this->createAsset()->acceptUpdate(), 'une fiche en service se modifie');
		$this->assertTrue(new Asset(['status' => Asset::ENDED])->acceptUpdate(), 'une fiche au bout de son plan reste à l\'actif et se modifie');
		$this->assertFalse($this->createAsset()->acceptUpdateFiscal(), 'la modification réduite ne sert qu\'aux fiches sorties');

	}

	public function testFiscalUpdateKeepsTheChecksOfTheFullForm(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->disposeTitle();

		$this->assertEquals('asset\\Asset::acquisitionDate.future', $this->getFiscalRefusal($eAsset, ['acquisitionDate' => '2099-01-01']), 'une date d\'acquisition future se refuse, sans compte posté');
		$this->assertEquals('asset\\Asset::acquisitionDate.inProgress', $this->getFiscalRefusal($eAsset, ['acquisitionDate' => '']), 'une date d\'acquisition vide aussi, comme au formulaire complet');
		$this->assertEquals('asset\\Asset::fiscalMode.incompatible', $this->getFiscalRefusal($eAsset, ['fiscalMode' => Asset::LINEAR, 'fiscalDuration' => '60']), 'un titre ne s\'amortit pas fiscalement, sans compte posté');
		$this->assertEquals('asset\\Asset::startDate.inconsistency', $this->getFiscalRefusal($eAsset, ['startDate' => '2022-01-01']), 'la mise en service ne précède pas l\'acquisition');

		$this->assertEquals(NULL, $this->getFiscalRefusal($eAsset, ['acquisitionDate' => '2023-01-15', 'startDate' => '2023-01-15']), 'des dates cohérentes passent');

		$this->assertEquals('2023-01-15', AssetLib::getById($eAsset['id'])['acquisitionDate'], 'et s\'enregistrent');

	}

	public function testCabinetPurgeTakesTheDisposedAssetAlong(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->disposeTitle();

		// Sans build() : resumeDate.notOpen veut la date d'ouverture d'un exercice, que d'autres fiches du
		// décor portent aussi. La purge ne lit que l'égalité de la date, et celle-ci isole la fiche du test.
		$eAsset['resumeDate'] = self::PURGE_RESUME_DATE;
		AssetLib::update($eAsset, ['resumeDate']);

		$this->assertFalse($eAsset->acceptDelete(), 'le titre cédé ne se supprime pas à l\'écran');

		$purged = CabinetImportLib::purge(self::PURGE_RESUME_DATE, 1, TRUE, fn(string $line) => NULL, 'purge');

		$this->assertEquals(1, $purged, 'mais la purge de sa reprise l\'emporte');
		$this->assertTrue(AssetLib::getById($eAsset['id'])->empty(), 'et il n\'est plus en base');

	}

	// ----- Le décor -----

	/** Une date de reprise qu'aucune autre fiche du décor ne porte, pour que la purge ne vise que celle du test. */
	const PURGE_RESUME_DATE = '2026-02-01';

	private function disposeTitle(): Asset {

		$eAsset = $this->createAsset(acquisitionVat: NULL, input: [
			'accountNumber' => '271',
			'accountLabel' => \account\AccountLabelLib::pad('271'),
			'description' => 'Titres 271',
			'value' => 1000.0,
			'acquisitionDate' => '2023-03-01',
			'startDate' => '2023-03-01',
			'economicMode' => Asset::WITHOUT,
			'fiscalMode' => Asset::WITHOUT,
			'economicDuration' => NULL,
			'fiscalDuration' => NULL,
			'resumeDate' => $this->eFinancialYear()['startDate'],
		]);

		AssetLib::disposeFromInput(AssetLib::getById($eAsset['id']), $this->input([
			'amountSold' => '800',
			'thirdParty' => (string)$this->eThirdParty()['id'],
		]), sale: TRUE);

		return AssetLib::getById($eAsset['id']);

	}

	/** Le refus de la page `doUpdateFiscal`, la fiche relue comme elle la relit et le POST complété des valeurs de la fiche. */
	private function getFiscalRefusal(Asset $eAsset, array $input): ?string {

		$eAssetLoaded = AssetLib::getById($eAsset['id']);

		$input += [
			'acquisitionDate' => $eAssetLoaded['acquisitionDate'],
			'startDate' => $eAssetLoaded['startDate'],
			'fiscalMode' => $eAssetLoaded['fiscalMode'],
			'fiscalDuration' => '',
			'fiscalDurationScale' => 'month',
		];

		return $this->getRefusal(function() use($eAssetLoaded, $input) {

			$fw = new \FailWatch();

			$properties = AssetLib::getPropertiesUpdateFiscal();
			$eAssetLoaded->build($properties, $input, new \PropertyList('update'));

			$fw->validate();

			AssetLib::update($eAssetLoaded, $properties);

		});

	}

}
?>
