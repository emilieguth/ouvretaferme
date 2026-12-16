<?php
namespace financialYear;

/**
 * `FinancialYearLib::loadFinancialYear()` rend un exercice, jamais `NULL`.
 *
 * L'exercice regardé par le membre (`MemberLib::getViewCached()`) vit en redis et désigne une ligne de la
 * base de la structure : rien ne relie les deux, donc rien ne garantit qu'elle y existe encore.
 * `FinancialYearLib::delete()` oublie la vue, mais une base de structure remise à zéro par un autre chemin
 * la laisse en place. Vu le 2026-09-30 sur la copie de dev :
 * `dev_structure_7.financialYear` vide, cinq membres de la 7 qui pointaient vers les exercices 2 et 4,
 * et `loadFinancialYear()` levait un TypeError (`planning`, fichiers `TaskWeek`, `HarvestEntry`,
 * `HarvestDay`). Une structure comptable sans aucun exercice levait de même par l'adresse, `first()`
 * rendant `NULL` sur une collection vide.
 *
 * Redis n'est pas dans la transaction du test : `tearDown()` oublie la vue posée par chaque cas.
 *
 * Lancement : dev/test package=financialYear file=LoadFinancialYear
 */
class LoadFinancialYearTest extends \account\AccountingTest {

	private \user\User $eUserInitial;

	public function setUp(): void {

		parent::setUp();

		$this->eUserInitial = \user\ConnectionLib::getOnline();

		$eMember = \structure\Member::model()
			->select(['user'])
			->whereStructure($this->eStructure)
			->sort(['id' => SORT_ASC])
			->get();

		\user\ConnectionLib::setOnline($eMember['user']);
		\structure\MemberLib::clearCache();

		unset($_GET['financialYear']);

	}

	public function tearDown(): void {

		unset($_GET['financialYear']);

		\structure\MemberLib::setViewCached('viewAccountingYear', $this->eStructure, new FinancialYear());

		\user\ConnectionLib::setOnline($this->eUserInitial);
		\structure\MemberLib::clearCache();

		parent::tearDown();

	}

	public function testRememberedYearGoneFallsBackOnMostRecent(): void {

		$cFinancialYear = FinancialYearLib::getAll();
		$this->assertTrue($cFinancialYear->count() > 0, 'la structure de référence porte au moins un exercice');

		\structure\MemberLib::setViewCached('viewAccountingYear', $this->eStructure, new FinancialYear(['id' => max($cFinancialYear->getIds()) + 1000]));

		$eFinancialYear = FinancialYearLib::loadFinancialYear($this->eStructure, FALSE);

		$this->assertEquals($cFinancialYear->first()['id'], $eFinancialYear['id']);

	}

	public function testRememberedYearKeptWhenItExists(): void {

		$cFinancialYear = FinancialYearLib::getAll();
		$this->assertTrue($cFinancialYear->count() > 1, 'la structure de référence porte plusieurs exercices');

		$eFinancialYearRemembered = $cFinancialYear[$cFinancialYear->getIds()[1]];
		\structure\MemberLib::setViewCached('viewAccountingYear', $this->eStructure, $eFinancialYearRemembered);

		$eFinancialYear = FinancialYearLib::loadFinancialYear($this->eStructure, FALSE);

		$this->assertEquals($eFinancialYearRemembered['id'], $eFinancialYear['id']);

	}

	public function testNoYearGivesEmptyYear(): void {

		\structure\MemberLib::setViewCached('viewAccountingYear', $this->eStructure, new FinancialYear(['id' => 1]));

		// Suppression par le modèle et non par FinancialYearLib::delete() : celle-ci oublie la vue des membres,
		// alors que le cas éprouvé est justement une vue restée sur un exercice parti ; annulé à la fin.
		FinancialYear::model()
			->where('id > 0')
			->delete();

		FinancialYearLib::deleteCache($this->eStructure);

		$this->assertTrue(FinancialYearLib::loadFinancialYear($this->eStructure, FALSE)->empty(), 'par la vue du membre');

		$_GET['financialYear'] = '1';

		$this->assertTrue(FinancialYearLib::loadFinancialYear($this->eStructure, TRUE)->empty(), 'par l\'adresse');

	}

}
?>
