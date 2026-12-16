<?php
namespace financialYear;

/**
 * Bilans affichables et gardes du cycle de vie sur des exercices ouverts dont l'à-nouveau n'est pas
 * écrit, alors que leur date d'ouverture est posée.
 *
 * Garde-fou contre le bug « openDate non fiable » : la date d'ouverture seule ne fait pas un exercice
 * ouvert. Un exercice qui a un N-1 non clôturé n'a qu'une ouverture provisoire ; un premier exercice
 * n'a aucune ouverture à montrer, il n'a rien à reporter.
 *
 * Sur F7 : 2026, premier exercice, et 2027, ouverts tous deux sans à-nouveau ni clôture. Le cas pose
 * leur `openDate` dans sa transaction ; sans elle, `acceptOpen()` de 2026 répond TRUE et le cas ne
 * contrôle plus la date d'ouverture.
 *
 * Reprend sur le décor les cas que AvailableBilans menait sur deux structures réelles.
 *
 * Lancement : dev/test package=financialYear file=AvailableBilansWithoutOpening
 */
class AvailableBilansWithoutOpeningTest extends \account\AccountingTest {

	const STRUCTURE = \structure\FixtureLib::F7;

	public function testOpenDateWithoutEntriesIsProvisional(): void {

		[$eFinancialYear2026, $eFinancialYear2027] = $this->setOpenDates();

		$this->assertEquals(
			[DocumentLib::OPENING_PROVISIONAL],
			$this->getAvailableBilans($eFinancialYear2027),
			'2027 : ouverture PROVISOIRE seule (à-nouveau absents malgré openDate, pas de clôture par-dessus)'
		);

		$this->assertEquals(
			[DocumentLib::CLOSING_PROVISIONAL],
			$this->getAvailableBilans($eFinancialYear2026),
			'2026 : premier exercice sans à-nouveau → pas d\'ouverture, seulement clôture provisoire'
		);

		// Comme la clôture provisoire n'est pas proposée pour 2027, le défaut bascule sur l'ouverture provisoire
		$this->assertEquals(
			DocumentLib::OPENING_PROVISIONAL,
			DocumentLib::resolveBilanType($eFinancialYear2027, NULL, FALSE),
			'2027 : bilan par défaut = ouverture provisoire (pas de clôture dispo)'
		);

	}

	/**
	 * Ouverture rejouable seulement sans à-nouveau ET avec un N-1 clôturé, ou pas encore jouée quand il
	 * n'y a pas de N-1 du tout ; clôture interdite tant que l'ouverture n'est pas matérialisée, sauf sur
	 * un premier exercice.
	 */
	public function testOpenCloseGuards(): void {

		// acceptClose() refuse un exercice avant sa date de fin : 2026 et 2027 doivent être échus pour
		// que la réponse vienne de la condition d'ouverture
		$this->setClock('2028-01-15 10:00:00');

		[$eFinancialYear2026, $eFinancialYear2027] = $this->setOpenDates();

		$this->assertFalse($eFinancialYear2027->acceptOpen(), '2027 : N-1 (2026) non clôturé → pas d\'ouverture');
		$this->assertTrue(\Clock::date() > $eFinancialYear2027['endDate'], '2027 échu : le refus de clôture qui suit vient de l\'ouverture, pas de la date de fin');
		$this->assertFalse($eFinancialYear2027->acceptClose(), '2027 : ouverture non matérialisée + N-1 → clôture interdite (évite ouverture prov. + clôture déf.)');
		$this->assertFalse($eFinancialYear2027->acceptCloseView(), '2027 : ouverture non matérialisée + N-1 → écran de clôture refusé');

		$this->assertTrue($eFinancialYear2026->acceptCloseView(), '2026 : premier exercice → écran de clôture accessible, il n\'a rien à reporter');
		$this->assertTrue($eFinancialYear2026->acceptClose(), '2026 : premier exercice (pas de N-1) → clôture possible');
		$this->assertFalse($eFinancialYear2026->acceptOpen(), '2026 : premier exercice (pas de N-1) déjà ouvert → pas de ré-ouverture, elle n\'aurait rien à reporter');

	}

	public function testFirstExerciseNoProvisionalOpening(): void {

		[$eFinancialYear2026] = $this->setOpenDates();

		$bilans = $this->getAvailableBilans($eFinancialYear2026);

		$this->assertFalse(in_array(DocumentLib::OPENING_PROVISIONAL, $bilans), '2026 : pas d\'ouverture provisoire (premier exercice)');
		$this->assertTrue(in_array(DocumentLib::CLOSING_PROVISIONAL, $bilans), '2026 : clôture provisoire présente (exercice ouvert)');

	}

	/**
	 * Pose la date d'ouverture de 2026 et 2027, puis les relit.
	 *
	 * @return FinancialYear[] 2026 puis 2027
	 */
	private function setOpenDates(): array {

		foreach(['2026', '2027'] as $year) {

			$eFinancialYear = $this->findFinancialYearByYear($year);

			// Sans build() ni le geste d'ouverture : ce geste écrirait l'à-nouveau, que le cas veut
			// justement absent, et `openDate` n'a rien à valider de plus que sa date.
			FinancialYear::model()->update($eFinancialYear, ['openDate' => $eFinancialYear['startDate']]);

		}

		// Les exercices sont mémoïsés par structure : sans ce vidage, la relecture rendrait les
		// éléments d'avant l'écriture
		FinancialYearLib::deleteCache($this->eStructure);

		return [
			$this->findFinancialYearByYear('2026'),
			$this->findFinancialYearByYear('2027'),
		];

	}

	/**
	 * Le résultat est gardé 24 h dans Redis : sans le vider, l'assertion lirait le calcul d'un passage
	 * précédent, fait sur un autre état de l'exercice.
	 */
	private function getAvailableBilans(FinancialYear $eFinancialYear): array {

		DocumentLib::cleanBilanCache($eFinancialYear);

		return DocumentLib::getAvailableBilans($eFinancialYear);

	}

}
?>
