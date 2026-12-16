<?php
namespace company;

/**
 * Les conditions d'inscription à une formation que la comptabilité lit dans la base de la structure
 * (`LearningLib::getChecksMet()`), sur la ferme F2 du décor : la comptabilité activée, un seul
 * exercice, ouvert du 01/01/2026 au 31/12/2026, au livre des recettes, sans TVA.
 *
 * Le test ne fait que lire. La base de F2 s'ouvre par `connectDatabase()`, qui la migre si elle est en
 * retard, comme à chaque lecture en direct.
 *
 * Lancement : dev/test package=company file=LearningChecksMet
 */
class LearningChecksMetTest extends \Test {

	const STRUCTURE = \structure\FixtureLib::F2;

	private function getChecksMet(\Set $checks): \Set {

		$eStructure = \structure\StructureLib::getById(self::STRUCTURE);

		$checksMet = LearningLib::getChecksMet(new \Collection([$eStructure['id'] => $eStructure]), $checks);

		$this->assertEquals([self::STRUCTURE], array_keys($checksMet), 'une réponse par structure demandée');

		return $checksMet[self::STRUCTURE];

	}

	private function getChecksAll(): \Set {

		return new \Set(
			\learning\Course::HAS_FINANCIAL_YEAR | \learning\Course::NO_OPERATION | \learning\Course::HAS_CASHFLOW |
			\learning\Course::HAS_OPERATION | \learning\Course::HAS_REGISTER | \learning\Course::HAS_VAT |
			\learning\Course::FULL_ACCOUNTING | \learning\Course::CLOSING_DUE
		);

	}

	/**
	 * L'exercice ouvert, ce qu'il tient et ce qu'il ne tient pas.
	 */
	public function testFinancialYear(): void {

		$this->setClock('2026-11-15 10:00:00');

		$checksMet = $this->getChecksMet($this->getChecksAll());

		$this->assertTrue($checksMet->value(\learning\Course::HAS_FINANCIAL_YEAR), 'un exercice ouvert');
		$this->assertFalse($checksMet->value(\learning\Course::FULL_ACCOUNTING), 'tenu au livre des recettes, pas en comptabilité complète');
		$this->assertFalse($checksMet->value(\learning\Course::HAS_VAT), 'pas redevable de la TVA');

		// F2 n'a qu'un exercice : aucune écriture sur lui veut dire aucune écriture du tout.
		$this->assertEquals(
			$checksMet->value(\learning\Course::NO_OPERATION),
			$checksMet->value(\learning\Course::HAS_OPERATION) === FALSE,
			'« aucune écriture sur l\'exercice » et « des écritures enregistrées » s\'excluent sur un seul exercice'
		);

	}

	/**
	 * La fin d'exercice passée ou dans les deux mois se lit à la date du jour.
	 */
	public function testClosingDue(): void {

		$this->setClock('2026-11-15 10:00:00');

		$this->assertTrue($this->getChecksMet(new \Set(\learning\Course::CLOSING_DUE))->value(\learning\Course::CLOSING_DUE), 'le 15/11, la fin du 31/12 est dans les deux mois');

		$this->setClock('2026-06-01 10:00:00');

		$this->assertFalse($this->getChecksMet(new \Set(\learning\Course::CLOSING_DUE))->value(\learning\Course::CLOSING_DUE), 'le 01/06, elle est à sept mois');

	}

	/**
	 * Une condition que personne ne demande ne se lit pas.
	 */
	public function testOnlyRequested(): void {

		$this->setClock('2026-11-15 10:00:00');

		$checksMet = $this->getChecksMet(new \Set(\learning\Course::HAS_CASHFLOW));

		$this->assertFalse($checksMet->value(\learning\Course::CLOSING_DUE), 'la fin d\'exercice, non demandée, ne se lit pas');
		$this->assertFalse($checksMet->value(\learning\Course::HAS_OPERATION), 'les écritures non plus');

	}

	/**
	 * La fiche d'une formation lit ces conditions par `learning\CourseLib::fillChecksMissing()`, qui
	 * appelle cette lecture pour chaque structure qui a la comptabilité.
	 */
	public function testReadByCourse(): void {

		$this->setClock('2026-11-15 10:00:00');

		$eStructure = \structure\StructureLib::getById(self::STRUCTURE);

		$eCourse = new \learning\Course([
			'checks' => new \Set(\learning\Course::HAS_FINANCIAL_YEAR | \learning\Course::FULL_ACCOUNTING)
		]);

		\learning\CourseLib::fillChecksMissing(new \Collection([$eCourse]), new \Collection([$eStructure['id'] => $eStructure]));

		$this->assertEquals(
			\learning\Course::FULL_ACCOUNTING,
			$eCourse['checksMissing'][self::STRUCTURE]->get(),
			'l\'exercice ouvert est lu dans la comptabilité, la comptabilité complète manque'
		);

	}

	/**
	 * La lecture rend à la requête les bases qu'elle avait : la page qui demande continue dans la base
	 * commune, et non dans celle de F2.
	 */
	public function testConnectionKept(): void {

		$packages = \Database::getPackages();

		$this->getChecksMet($this->getChecksAll());

		$this->assertEquals($packages, \Database::getPackages(), 'les bases de la requête sont rendues');

	}

}
?>
