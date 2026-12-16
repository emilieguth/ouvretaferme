<?php
namespace selling;

/**
 * Le régime de TVA et l'exercice que lit la mention « TVA exigible sur les encaissements » (chantier
 * multi-activités, suites de BT-8) : les mêmes que ceux de l'option pour les débits.
 *
 * - une facture datée hors de tout exercice suit le dernier exercice qui commence avant elle, régime et
 *   catégories des comptes compris (`InvoiceLib::getFinancialYearForVat()`) ;
 * - un exercice sans régime de TVA déclaré prend celui que son régime fiscal propose (`FinancialYear::getVatSystemOrProposed()`) ;
 * - une structure sans comptabilité ne porte pas la mention.
 *
 * Tout se construit en mémoire, sans base. Le dernier cas connecte une structure qui n'existe qu'en mémoire, sous
 * un id qu'aucune structure ne porte, ses réglages posés dans les mémos de `Structure::conf()` et retirés par
 * `tearDown()` avec la connexion. Hors de la bêta de l'activité annexe, `Account::isAncillaryWritable()` rend
 * FALSE juste après la garde : le cas tient le résultat, il ne prouve pas à lui seul que la garde passe avant.
 *
 * Lancement : dev/test package=selling file=InvoiceCashChargeabilityRegime
 */
class InvoiceCashChargeabilityRegimeTest extends \Test {

	private const STRUCTURE = 999999903;

	public function tearDown(): void {

		foreach([\structure\FeatureLib::class, \account\ConfigurationLib::class] as $class) {
			$property = new \ReflectionProperty($class, 'cachedByStructure');
			$memo = $property->getValue();
			unset($memo[self::STRUCTURE]);
			$property->setValue(NULL, $memo);
		}

		\structure\Structure::resetConnected();

		parent::tearDown();

	}

	/** Le régime et les comptes se lisent sur le dernier exercice qui commence avant la facture. */
	public function testADateOutsideAnyExerciseReadsTheLastOne(): void {

		$cFinancialYear = new \Collection([
			1 => new \financialYear\FinancialYear(['id' => 1, 'startDate' => '2024-01-01', 'endDate' => '2024-12-31', 'taxSystem' => \financialYear\FinancialYear::BA_REEL_SIMPLIFIE, 'vatSystem' => \financialYear\FinancialYear::REEL_SIMPLIFIE, 'vatFrequency' => \financialYear\FinancialYear::ANNUALLY]),
			2 => new \financialYear\FinancialYear(['id' => 2, 'startDate' => '2025-01-01', 'endDate' => '2025-12-31', 'taxSystem' => \financialYear\FinancialYear::BA_REEL_SIMPLIFIE, 'vatSystem' => \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, 'vatFrequency' => \financialYear\FinancialYear::ANNUALLY]),
		]);

		$eFinancialYear = InvoiceLib::getFinancialYearForVat('2026-11-05', $cFinancialYear);

		$this->assertEquals(2, $eFinancialYear['id'], 'aucun exercice ne couvre la date : le dernier, dont les comptes se lisent');
		$this->assertEquals(\financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, $eFinancialYear->getVatSystemOrProposed($eFinancialYear['vatFrequency']), 'et son régime : la mention reste due');
		$this->assertEquals(1, InvoiceLib::getFinancialYearForVat('2024-06-30', $cFinancialYear)['id'], 'une date couverte : son exercice, pas le dernier');
		$this->assertEquals(2, InvoiceLib::getFinancialYearForVat('2025-01-01', $cFinancialYear)['id'], 'le jour où l\'exercice commence : cet exercice');
		$this->assertTrue(InvoiceLib::getFinancialYearForVat('2023-06-30', $cFinancialYear)->empty(), 'aucun exercice ne commence avant la date : aucun');
		$this->assertEquals(NULL, InvoiceLib::getVatSystemAt('2023-06-30', $cFinancialYear), 'et aucun régime');

		$cFinancialYearGap = new \Collection([
			1 => new \financialYear\FinancialYear(['id' => 1, 'startDate' => '2024-01-01', 'endDate' => '2024-06-30', 'taxSystem' => \financialYear\FinancialYear::BA_REEL_SIMPLIFIE, 'vatSystem' => \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, 'vatFrequency' => \financialYear\FinancialYear::ANNUALLY]),
			2 => new \financialYear\FinancialYear(['id' => 2, 'startDate' => '2025-01-01', 'endDate' => '2025-12-31', 'taxSystem' => \financialYear\FinancialYear::BA_REEL_SIMPLIFIE, 'vatSystem' => \financialYear\FinancialYear::REEL_NORMAL, 'vatFrequency' => \financialYear\FinancialYear::QUARTERLY]),
		]);

		$this->assertEquals(1, InvoiceLib::getFinancialYearForVat('2024-09-15', $cFinancialYearGap)['id'], 'une date entre deux exercices : celui qui la précède, pas le dernier');

	}

	/** Un exercice sans régime de TVA déclaré prend celui que son régime fiscal propose. */
	public function testAnUndeclaredRegimeFollowsTheTaxSystem(): void {

		$eFinancialYear = new \financialYear\FinancialYear(['id' => 1, 'startDate' => '2026-01-01', 'endDate' => '2026-12-31', 'taxSystem' => \financialYear\FinancialYear::BA_REEL_SIMPLIFIE, 'vatSystem' => NULL, 'vatFrequency' => NULL]);

		$this->assertEquals(\financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, $eFinancialYear->getVatSystemOrProposed($eFinancialYear['vatFrequency']), 'bénéfice agricole réel simplifié sans régime de TVA : le simplifié agricole, la mention reste due');

		$eFinancialYear['taxSystem'] = \financialYear\FinancialYear::MICRO_ENTREPRISE;
		$this->assertEquals(\financialYear\FinancialYear::REEL_SIMPLIFIE, $eFinancialYear->getVatSystemOrProposed($eFinancialYear['vatFrequency']), 'micro-entreprise sans fréquence : le premier régime proposé, sans mention');

		$eFinancialYear['vatSystem'] = \financialYear\FinancialYear::REEL_NORMAL;
		$this->assertEquals(\financialYear\FinancialYear::REEL_NORMAL, $eFinancialYear->getVatSystemOrProposed($eFinancialYear['vatFrequency']), 'un régime déclaré l\'emporte');

	}

	/** Une structure sans comptabilité ne porte pas la mention, même avec l'activité annexe et la lettre envoyée. */
	public function testWithoutAccountingNoMention(): void {

		$eStructure = new \structure\Structure(['id' => self::STRUCTURE]);

		$this->setMemo(\structure\FeatureLib::class, new \structure\Feature(['structure' => $eStructure, 'hasAccounting' => FALSE]));
		$this->setMemo(\account\ConfigurationLib::class, new \account\Configuration(['hasAncillaryActivity' => TRUE, 'ancillaryTaxOfficeInformedAt' => '2026-01-15']));

		\structure\Structure::setConnected($eStructure);

		$eInvoice = new Invoice(['structure' => $eStructure, 'date' => '2026-10-07']);

		$this->assertFalse($eStructure->hasAccounting(), 'la structure du cas n\'a pas la comptabilité');
		$this->assertFalse(new \ReflectionMethod(InvoiceLib::class, 'isCashChargeable')->invoke(NULL, $eInvoice, new \Collection()), 'sans comptabilité : aucune mention');

	}

	private function setMemo(string $class, \Element $e): void {

		$property = new \ReflectionProperty($class, 'cachedByStructure');
		$memo = $property->getValue();
		$memo[self::STRUCTURE] = $e;
		$property->setValue(NULL, $memo);

	}

}
?>
