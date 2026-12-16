<?php
namespace account;

/**
 * Le compte de TVA des comptes d'achat 60 des plans génériques.
 *
 * Un sous-compte qu'un import FEC crée nu sous un compte d'achat trouve son compte de TVA en remontant les classes
 * (`AccountLib::getVatClassForClass()`) : un compte d'achat du plan livré sans compte de TVA laisse donc sans
 * contrepartie la TVA de tous les achats de ses sous-comptes, et la déclaration ne la compte pas.
 *
 * Ce que le test garantit :
 *  - dans chaque plan générique, tout compte 60 désigne un compte de TVA, sauf les 603 de variation de stock et le
 *    60 lui-même, qui les couvre aussi ;
 *  - le plan générique agricole résout un 6013 créé nu vers le 44566. Le premier exercice d'une structure part de ce
 *    plan, les suivants de l'exercice précédent, que `MigrateLib::do333` corrige.
 *
 * Aucun décor : le test lit le plan générique.
 *
 * Lancement : dev/test package=account file=PurchaseAccountVat
 */
class PurchaseAccountVatTest extends AccountingTest {

	public function testGenericPurchaseAccountsCarryAVatAccount(): void {

		foreach([\company\Plan::AGRICULTURAL, \company\Plan::ASSOCIATION, \company\Plan::GENERAL] as $type) {

			$missing = \company\GenericAccountLib::deferred($type)
				->find(fn($e) => (
					str_starts_with($e['class'], '60') and
					$e['class'] !== '60' and
					str_starts_with($e['class'], '603') === FALSE and
					$e['vatClass'] === NULL
				))
				->getColumn('class');

			$this->assertEquals([], array_values($missing), 'plan '.$type.' : chaque compte d\'achat hors 603 désigne un compte de TVA (migration/2026-11-24-compte-601-tva-deductible.md pour le 601 agricole)');

		}

	}

	public function testGenericAgriculturalPlanResolvesABare601SubAccount(): void {

		$vatClasses = [];

		foreach(\company\GenericAccountLib::deferred(\company\Plan::AGRICULTURAL) as $eGenericAccount) {
			if($eGenericAccount['vatClass'] !== NULL) {
				$vatClasses[$eGenericAccount['class']] = $eGenericAccount['vatClass'];
			}
		}

		$this->assertEquals(AccountSetting::VAT_BUY_CLASS_ACCOUNT, AccountLib::getVatClassForClass('6013', $vatClasses), 'un 6013 nu trouve le 44566 par le 601');

	}

}
?>
