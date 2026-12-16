<?php
namespace financialYear;

/**
 * Le régime d'un exercice au réel normal, enregistré par l'utilisateur sur la synthèse de l'exercice (lot régime de la
 * liasse fiscale). La confirmation vaut pour un exercice et pour le régime confirmé : elle tombe quand le régime
 * change, ne passe pas à l'exercice suivant et ne se poste ni par le formulaire ni par l'API.
 *
 * Le décor est celui des éditions du micro (`journal\MicroBookFixtureTest`) : l'exercice 2024 de F1, mis au réel
 * normal dans la transaction de chaque méthode.
 *
 * Lancement : dev/test package=financialYear file=TaxSystemConfirm
 */
class TaxSystemConfirmTest extends \journal\MicroBookFixtureTest {

	public function testConfirmWritesTheClock(): void {

		$this->setClock('2026-10-20 10:00:00');

		$eFinancialYear = $this->prepareRealNormal();

		$this->assertTrue($eFinancialYear->acceptConfirmTaxSystem(), 'un exercice ouvert au réel normal, à l\'impôt sur le revenu');
		$this->assertEquals(NULL, $eFinancialYear['taxSystemConfirmedAt'], 'rien de confirmé au départ');

		FinancialYearLib::confirmTaxSystem($eFinancialYear);

		$this->assertEquals('2026-10-20 10:00:00', FinancialYearLib::getById($eFinancialYear['id'])['taxSystemConfirmedAt']);

	}

	/** CL-05 : le même régime renvoyé par le formulaire garde la confirmation, un autre la fait tomber. */
	public function testAnotherTaxSystemDropsTheConfirmation(): void {

		$this->setClock('2026-10-20 10:00:00');

		$eFinancialYear = $this->prepareRealNormal();
		FinancialYearLib::confirmTaxSystem($eFinancialYear);

		$this->updateTaxSystem($eFinancialYear['id'], FinancialYear::BA_REEL_NORMAL);
		$this->assertEquals('2026-10-20 10:00:00', FinancialYearLib::getById($eFinancialYear['id'])['taxSystemConfirmedAt'], 'le même régime garde la confirmation');

		$this->updateTaxSystem($eFinancialYear['id'], FinancialYear::BA_REEL_SIMPLIFIE);

		$eFinancialYearSimplified = FinancialYearLib::getById($eFinancialYear['id']);

		$this->assertEquals(FinancialYear::BA_REEL_SIMPLIFIE, $eFinancialYearSimplified['taxSystem'], 'le régime a changé');
		$this->assertEquals(NULL, $eFinancialYearSimplified['taxSystemConfirmedAt'], 'un autre régime se confirme à nouveau');

		$this->updateTaxSystem($eFinancialYear['id'], FinancialYear::BA_REEL_NORMAL);
		$this->assertEquals(NULL, FinancialYearLib::getById($eFinancialYear['id'])['taxSystemConfirmedAt'], 'revenu au réel normal, il redemande la confirmation');

	}

	public function testAcceptConfirmTaxSystem(): void {

		$eFinancialYear = $this->prepareRealNormal();

		$eFinancialYearSimplified = clone $eFinancialYear;
		$eFinancialYearSimplified['taxSystem'] = FinancialYear::BA_REEL_SIMPLIFIE;
		$this->assertFalse($eFinancialYearSimplified->acceptConfirmTaxSystem(), 'au réel simplifié, rien à confirmer');

		$eFinancialYearCorporate = clone $eFinancialYear;
		$eFinancialYearCorporate['incomeTax'] = FinancialYear::IS;
		$this->assertFalse($eFinancialYearCorporate->acceptConfirmTaxSystem(), 'à l\'impôt sur les sociétés, la liasse est la 2065');

		$eFinancialYearClosed = clone $eFinancialYear;
		$eFinancialYearClosed['status'] = FinancialYear::CLOSE;
		$eFinancialYearClosed['closeDate'] = '2025-03-31';
		$this->assertFalse($eFinancialYearClosed->acceptConfirmTaxSystem(), 'un exercice clos ne se réécrit pas');

	}

	/** CL-07 et CL-09 : ni l'exercice suivant, ni le formulaire, ni l'API ne portent la confirmation. */
	public function testTheConfirmationIsNeverPosted(): void {

		$this->setClock('2026-10-20 10:00:00');

		$eFinancialYear = $this->prepareRealNormal();
		FinancialYearLib::confirmTaxSystem($eFinancialYear);

		$eFinancialYearConfirmed = FinancialYearLib::getById($eFinancialYear['id']);
		$eFinancialYearConfirmed['nOperation'] = 0;

		foreach([NULL, 'api', 'onboarding'] as $origin) {
			$this->assertFalse(in_array('taxSystemConfirmedAt', FinancialYearLib::getPropertiesCreate($origin), TRUE), 'absente de la création ('.($origin ?? 'formulaire').')');
			$this->assertFalse(in_array('taxSystemConfirmedAt', (FinancialYearLib::getPropertiesUpdate($origin))($eFinancialYearConfirmed), TRUE), 'absente de la modification ('.($origin ?? 'formulaire').')');
		}

		$eFinancialYearNext = FinancialYearLib::buildFromNeighbour($this->eStructure, $eFinancialYearConfirmed, ['startDate' => '2031-01-01', 'endDate' => '2031-12-31']);

		$this->assertEquals(FinancialYear::BA_REEL_NORMAL, $eFinancialYearNext['taxSystem'], 'l\'exercice suivant reprend le régime');
		$this->assertFalse($eFinancialYearNext->offsetExists('taxSystemConfirmedAt'), 'et pas sa confirmation, qui se repose chaque année');

	}

	/** L'exercice 2024 de F1 ouvert, au réel normal, à l'impôt sur le revenu, sans confirmation. */
	private function prepareRealNormal(): FinancialYear {

		$this->updateFinancialYear($this->financialYearByYear('2024'), [
			'status' => FinancialYear::OPEN,
			'closeDate' => NULL,
			'legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL,
			'taxSystem' => FinancialYear::BA_REEL_NORMAL,
			'incomeTax' => FinancialYear::IR,
			'taxSystemConfirmedAt' => NULL,
		]);

		return FinancialYearLib::getById($this->financialYearByYear('2024')['id']);

	}

	/** Le régime changé comme le geste de la synthèse le change : `build()` sur le seul régime, puis `update()`, avec ce que la page pose. */
	private function updateTaxSystem(int $id, string $taxSystem): void {

		$eFinancialYear = FinancialYearLib::getById($id);
		$eFinancialYear['eOld'] = clone $eFinancialYear;
		$eFinancialYear['nOperation'] = \journal\OperationLib::countByFinancialYear($eFinancialYear);

		$fw = new \FailWatch();

		$eFinancialYear->build(['taxSystem'], ['taxSystem' => $taxSystem]);

		$this->assertTrue($fw->ok(), 'le régime '.$taxSystem.' se construit ('.$fw.')');

		FinancialYearLib::update($eFinancialYear, ['taxSystem']);

		$this->forget();

	}

}
?>
