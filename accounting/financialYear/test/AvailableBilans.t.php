<?php
namespace financialYear;

/**
 * Filtrage des bilans affichables (DocumentLib::getAvailableBilans) selon l'état réel
 * de l'exercice (hasOpen / isClosed / existence d'un N-1). Source unique du listing États financiers
 * et du menu de la page bilan.
 *
 * Sur F5 : 2025 clos avec ses pièces, 2026 ouvert sur son à-nouveau, 2027 créé sans à-nouveau.
 * Les exercices ouverts sans à-nouveau d'un premier exercice sont dans AvailableBilansWithoutOpening.
 *
 * La liste est gardée 24 h dans Redis : chaque lecture vide d'abord le cache de l'exercice, sans quoi
 * l'assertion lirait le calcul d'un passage précédent, fait sur un autre état de l'exercice.
 *
 * Lancement : dev/test package=financialYear file=AvailableBilans
 */
class AvailableBilansTest extends \account\AccountingTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	public function testFilterPerState(): void {

		$eFinancialYear2025 = $this->findFinancialYearByYear('2025');
		$eFinancialYear2026 = $this->findFinancialYearByYear('2026');
		$eFinancialYear2027 = $this->findFinancialYearByYear('2027');

		$this->assertEquals(
			[DocumentLib::OPENING, DocumentLib::OPENING_DETAILED, DocumentLib::CLOSING, DocumentLib::CLOSING_DETAILED],
			$this->getAvailableBilans($eFinancialYear2025),
			'2025 (clos) : ouverture + clôture définitifs'
		);

		$this->assertEquals(
			[DocumentLib::OPENING, DocumentLib::OPENING_DETAILED, DocumentLib::CLOSING_PROVISIONAL],
			$this->getAvailableBilans($eFinancialYear2026),
			'2026 (ouvert, ouverture faite) : ouverture définitif + clôture provisoire'
		);

		$this->assertEquals(
			[DocumentLib::OPENING_PROVISIONAL],
			$this->getAvailableBilans($eFinancialYear2027),
			'2027 : ouverture provisoire seule (pas de clôture provisoire par-dessus)'
		);

	}

	public function testResolveBilanType(): void {

		$eFinancialYearOpen = $this->findFinancialYearByYear('2026');
		$eFinancialYearClosed = $this->findFinancialYearByYear('2025');

		DocumentLib::cleanBilanCache($eFinancialYearOpen);

		$this->assertEquals(DocumentLib::CLOSING_PROVISIONAL, DocumentLib::resolveBilanType($eFinancialYearOpen, NULL, FALSE), 'ouvert, défaut → clôture provisoire');
		$this->assertEquals(DocumentLib::OPENING, DocumentLib::resolveBilanType($eFinancialYearOpen, DocumentLib::OPENING, FALSE), 'ouvert, balanceType=opening → ouverture');
		$this->assertEquals(DocumentLib::OPENING_DETAILED, DocumentLib::resolveBilanType($eFinancialYearOpen, DocumentLib::OPENING, TRUE), 'ouvert, opening + détaillé → ouverture détaillée');
		$this->assertEquals(DocumentLib::OPENING_PROVISIONAL, DocumentLib::resolveBilanType($eFinancialYearOpen, DocumentLib::OPENING_PROVISIONAL, FALSE), 'ouvert, balanceType=opening-provisional → ouverture provisoire');

		$this->assertEquals(DocumentLib::CLOSING, DocumentLib::resolveBilanType($eFinancialYearClosed, NULL, FALSE), 'clos, défaut → clôture définitif');
		$this->assertEquals(DocumentLib::CLOSING_DETAILED, DocumentLib::resolveBilanType($eFinancialYearClosed, NULL, TRUE), 'clos, détaillé → clôture définitif détaillée');

	}

	public function testOpenCloseGuards(): void {

		// acceptClose() refuse un exercice avant sa date de fin : 2026 doit être échu pour répondre sur son ouverture
		$this->setClock('2027-01-15 10:00:00');

		$eFinancialYear2025 = $this->findFinancialYearByYear('2025');
		$eFinancialYear2026 = $this->findFinancialYearByYear('2026');

		$this->assertFalse($eFinancialYear2026->acceptOpen(), '2026 : ouverture déjà matérialisée → pas de ré-ouverture');
		$this->assertTrue($eFinancialYear2026->acceptClose(), '2026 : ouverture matérialisée → clôture possible');
		$this->assertTrue($eFinancialYear2026->acceptCloseView(), '2026 : ouverture matérialisée → écran de clôture accessible');
		$this->assertFalse($eFinancialYear2025->acceptOpen(), '2025 : clos → pas d\'ouverture');
		$this->assertFalse($eFinancialYear2025->acceptClose(), '2025 : déjà clos → pas de clôture');

	}

	private function getAvailableBilans(FinancialYear $eFinancialYear): array {

		DocumentLib::cleanBilanCache($eFinancialYear);

		return DocumentLib::getAvailableBilans($eFinancialYear);

	}

}
?>
