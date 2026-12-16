<?php
namespace account;

/**
 * Les comptes de personnel (64) et de cession d'immobilisations (757) des plans génériques ne désignent aucun compte de TVA.
 *
 * Un salaire, une cotisation sociale ou la rémunération de l'exploitant ne paient ni une livraison ni une prestation
 * d'un assujetti (CGI, art. 256 A ; CGI, art. 256) : aucun compte de TVA ne leur revient. Le premier exercice d'une
 * structure copie le plan générique de son type, et une structure sans exercice le lit (`AccountLib::askAll()`).
 * La cession d'une immobilisation est exonérée ou taxable selon le droit à déduction ouvert à son achat (article 261 du CGI,
 * 3, 1° a) : le plan ne peut pas en décider pour la structure.
 * Le plan association liait les premiers au 44566 et les seconds au 44571 jusqu'à
 * migration/2026-12-12-plan-association-comptes-sans-tva.md.
 *
 * Aucun décor : le test lit le plan générique.
 *
 * Lancement : dev/test package=account file=GenericAccountVat
 */
class GenericAccountVatTest extends AccountingTest {

	public function testGenericPersonnelAccountsCarryNoVatAccount(): void {

		foreach([\company\Plan::AGRICULTURAL, \company\Plan::ASSOCIATION, \company\Plan::GENERAL] as $type) {

			$cGenericAccount = \company\GenericAccountLib::deferred($type);

			$this->assertTrue($cGenericAccount->contains(fn($e) => $e['class'] === AccountSetting::EMPLOYEE_SALARY_CLASS), 'plan '.$type.' : le 641 est au plan');

			$linked = $cGenericAccount
				->find(fn($e) => (
					(
						str_starts_with($e['class'], '64') or
						AccountLabelLib::isFromClass($e['class'], AccountSetting::PRODUCT_ASSET_VALUE_CLASS)
					) and
					$e['vatClass'] !== NULL
				))
				->getColumn('class');

			$this->assertEquals([], array_values($linked), 'plan '.$type.' : aucun compte de personnel ni de cession ne désigne un compte de TVA');

		}

	}

}
?>
