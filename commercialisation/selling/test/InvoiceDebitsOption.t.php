<?php
namespace selling;

/**
 * La mention « Option pour le paiement de la TVA d'après les débits » d'une facture et son code BT-8
 * (chantier multi-activités, bout BT-8).
 *
 * La décision se prend une fois, à l'émission (`InvoiceLib::fillVatMentions()`), et se fige sur la facture
 * (`mentionDebitsOption`) : le PDF, l'UBL et le Factur-X se construisent plus tard, sur la facture relue, et
 * la lisent tous trois. Ce fichier éprouve la décision et le PDF ; les deux XML sont éprouvés sur les mêmes
 * cas par `invoicing/CiiBuilder::testDebitOptionCode()`.
 *
 * La facture et la structure sont construites en mémoire, sans base : la configuration est posée dans les
 * mémos de `Structure::conf()` et de `ConfigurationLib::getByStructure()`, sous un id qu'aucune structure ne
 * porte, comme le fait `invoicing/CiiBuilder`.
 *
 * Lancement : dev/test package=selling file=InvoiceDebitsOption
 */
class InvoiceDebitsOptionTest extends \Test {

	private const STRUCTURE = 999999902;

	private const MENTION = 'Option pour le paiement de la TVA d’après les débits';

	public function tearDown(): void {

		foreach(self::getMemos() as $property) {
			$configurations = $property->getValue();
			unset($configurations[self::STRUCTURE]);
			$property->setValue(NULL, $configurations);
		}

		parent::tearDown();

	}

	private static function getMemos(): array {

		return [
			\structure\Configuration::class => new \ReflectionProperty(\structure\ConfigurationLib::class, 'cachedByStructure'),
			Configuration::class => new \ReflectionProperty(ConfigurationLib::class, 'cachedByStructure'),
		];

	}

	/** Les quatre cas arbitrés le 2026-11-05. */
	public function testTheFourCases(): void {

		$this->assertFalse(InvoiceLib::isDebitsOptionMentioned(FALSE, \financialYear\FinancialYear::REEL_SIMPLIFIE, FALSE), 'biens seuls sans l\'option : rien');
		$this->assertTrue(InvoiceLib::isDebitsOptionMentioned(TRUE, \financialYear\FinancialYear::REEL_SIMPLIFIE, FALSE), 'biens seuls avec l\'option au régime général : la mention, comme avant');
		$this->assertTrue(InvoiceLib::isDebitsOptionMentioned(TRUE, \financialYear\FinancialYear::REEL_SIMPLIFIE, TRUE), 'services avec l\'option : la mention');
		$this->assertFalse(InvoiceLib::isDebitsOptionMentioned(TRUE, \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, FALSE), 'biens seuls au régime simplifié agricole, option cochée : rien, la TVA des ventes y est exigible à l\'encaissement');

	}

	/** Au régime simplifié agricole, l'option garde sa prise sur les services, seuls ou mêlés à des biens. */
	public function testAServiceUnderTheAgriculturalRegimeKeepsTheOption(): void {

		$this->assertTrue(InvoiceLib::isDebitsOptionMentioned(TRUE, \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, TRUE), 'un service au régime simplifié agricole : la mention');
		$this->assertFalse(InvoiceLib::isDebitsOptionMentioned(FALSE, \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, TRUE), 'sans l\'option : rien');

	}

	/**
	 * La mention des encaissements ne se pose qu'au régime simplifié agricole, sur une facture qui porte un bien de
	 * l'activité annexe : sans service, l'option n'y a pas de prise ; avec un service, celui-ci l'emporte et les
	 * deux mentions coexistent.
	 */
	public function testAServiceOutweighsTheCashMention(): void {

		$this->assertFalse(InvoiceLib::isDebitsOptionMentioned(TRUE, \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, FALSE), 'régime simplifié agricole, mention des encaissements, biens seuls, option cochée : rien');
		$this->assertTrue(InvoiceLib::isDebitsOptionMentioned(TRUE, \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, TRUE), 'régime simplifié agricole, mention des encaissements, un service, option cochée : la mention');
		$this->assertEquals(3, \invoicing\UblBuilderLib::getDebitOptionCode(InvoiceLib::isDebitsOptionMentioned(TRUE, \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, TRUE)), 'et BT-8 = 3 en UBL');
		$this->assertEquals('5', \invoicing\CiiBuilderLib::getDebitOptionCode(InvoiceLib::isDebitsOptionMentioned(TRUE, \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, TRUE)), 'et 5 en CII');
		$this->assertFalse(InvoiceLib::isDebitsOptionMentioned(FALSE, \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, TRUE), 'le même sans l\'option : rien');

	}

	/** Une facture datée hors de tout exercice suit le dernier exercice qui commence avant elle. */
	public function testADateOutsideAnyExerciseFollowsTheLastOne(): void {

		$cFinancialYear = new \Collection([
			1 => new \financialYear\FinancialYear(['id' => 1, 'startDate' => '2024-01-01', 'endDate' => '2024-12-31', 'taxSystem' => \financialYear\FinancialYear::BA_REEL_SIMPLIFIE, 'vatSystem' => \financialYear\FinancialYear::REEL_SIMPLIFIE, 'vatFrequency' => \financialYear\FinancialYear::ANNUALLY]),
			2 => new \financialYear\FinancialYear(['id' => 2, 'startDate' => '2025-01-01', 'endDate' => '2025-12-31', 'taxSystem' => \financialYear\FinancialYear::BA_REEL_SIMPLIFIE, 'vatSystem' => \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, 'vatFrequency' => \financialYear\FinancialYear::ANNUALLY]),
		]);

		$vatSystem = InvoiceLib::getVatSystemAt('2026-11-05', $cFinancialYear);

		$this->assertEquals(\financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, $vatSystem, 'aucun exercice ne couvre la date : le régime du dernier');
		$this->assertFalse(InvoiceLib::isDebitsOptionMentioned(TRUE, $vatSystem, FALSE), 'régime simplifié agricole, aucun exercice qui couvre la date, biens seuls, option cochée : rien');

		$this->assertEquals(\financialYear\FinancialYear::REEL_SIMPLIFIE, InvoiceLib::getVatSystemAt('2024-06-30', $cFinancialYear), 'une date couverte : son exercice, pas le dernier');
		$this->assertEquals(\financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, InvoiceLib::getVatSystemAt('2025-01-01', $cFinancialYear), 'le jour où l\'exercice commence : cet exercice');
		$this->assertEquals(NULL, InvoiceLib::getVatSystemAt('2023-06-30', $cFinancialYear), 'aucun exercice ne commence avant la date : régime inconnu');
		$this->assertEquals(NULL, InvoiceLib::getVatSystemAt('2026-11-05', new \Collection()), 'aucun exercice : régime inconnu');

	}

	/** Un exercice sans régime de TVA déclaré prend celui que son régime fiscal propose. */
	public function testAnUndeclaredRegimeFollowsTheTaxSystem(): void {

		$cFinancialYear = new \Collection([
			1 => new \financialYear\FinancialYear(['id' => 1, 'startDate' => '2026-01-01', 'endDate' => '2026-12-31', 'taxSystem' => \financialYear\FinancialYear::BA_REEL_SIMPLIFIE, 'vatSystem' => NULL, 'vatFrequency' => NULL]),
		]);

		$vatSystem = InvoiceLib::getVatSystemAt('2026-11-05', $cFinancialYear);

		$this->assertEquals(\financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, $vatSystem, 'bénéfice agricole réel simplifié sans régime de TVA : le simplifié agricole');
		$this->assertFalse(InvoiceLib::isDebitsOptionMentioned(TRUE, $vatSystem, FALSE), 'bénéfice agricole réel simplifié, régime de TVA non déclaré, biens seuls, option cochée : rien');
		$this->assertTrue(InvoiceLib::isDebitsOptionMentioned(TRUE, $vatSystem, TRUE), 'le même avec un service : la mention');

		$cFinancialYearMicro = new \Collection([
			1 => new \financialYear\FinancialYear(['id' => 1, 'startDate' => '2026-01-01', 'endDate' => '2026-12-31', 'taxSystem' => \financialYear\FinancialYear::MICRO_ENTREPRISE, 'vatSystem' => NULL, 'vatFrequency' => NULL]),
		]);

		$this->assertEquals(\financialYear\FinancialYear::REEL_SIMPLIFIE, InvoiceLib::getVatSystemAt('2026-11-05', $cFinancialYearMicro), 'micro-entreprise sans fréquence : le premier régime proposé');

	}

	/** Sans structure connectée ni comptabilité, le régime n'est pas connu : l'option déclarée vaut pour la facture. */
	public function testAnUnknownRegimeKeepsTheOption(): void {

		$this->assertTrue(InvoiceLib::isDebitsOptionMentioned(TRUE, NULL, FALSE), 'régime inconnu, biens seuls : la mention');

	}

	/**
	 * Le PDF d'une facture imprime la mention selon la facture, pas selon la configuration ; le bon de commande
	 * garde l'option déclarée. Le texte se lit ici parce que le PDF est remis au client et que son XML Factur-X
	 * doit dire la même chose que lui.
	 */
	public function testThePdfFollowsTheInvoice(): void {

		$eStructure = $this->getStructure(vatDebitsOption: TRUE);

		$this->assertTrue(str_contains($this->getBottom(Pdf::INVOICE, $this->getInvoice(TRUE), $eStructure), self::MENTION), 'facture décidée avec l\'option : la mention');
		$this->assertFalse(str_contains($this->getBottom(Pdf::INVOICE, $this->getInvoice(FALSE), $eStructure), self::MENTION), 'facture décidée sans l\'option, structure qui l\'a cochée : rien');
		$this->assertTrue(str_contains($this->getBottom(Pdf::ORDER_FORM, new Sale(), $eStructure), self::MENTION), 'bon de commande : l\'option déclarée');

		$eInvoice = $this->getInvoice(TRUE);
		$eInvoice['mentionCashChargeability'] = TRUE;
		$bottom = $this->getBottom(Pdf::INVOICE, $eInvoice, $eStructure);

		$this->assertTrue(str_contains($bottom, self::MENTION) and str_contains($bottom, \invoicing\TranslationUi::cashChargeability()), 'facture mixte qui porte les deux mentions : les deux s\'impriment');

		$eStructure = $this->getStructure(vatDebitsOption: FALSE);

		$this->assertTrue(str_contains($this->getBottom(Pdf::INVOICE, $this->getInvoice(TRUE), $eStructure), self::MENTION), 'une facture émise avec l\'option la garde quand la structure la décoche');
		$this->assertFalse(str_contains($this->getBottom(Pdf::ORDER_FORM, new Sale(), $eStructure), self::MENTION), 'bon de commande sans l\'option : rien');

	}

	private function getBottom(string $type, Sale|Invoice $e, \structure\Structure $eStructure): string {

		return new \ReflectionMethod(PdfUi::class, 'getDocumentBottom')->invoke(new PdfUi(), $type, $e, $eStructure, NULL, NULL);

	}

	private function getStructure(bool $vatDebitsOption): \structure\Structure {

		$eStructure = new \structure\Structure(['id' => self::STRUCTURE]);

		$configurations = [
			\structure\Configuration::class => [
				'hasVat' => TRUE,
				'vatChargeability' => \structure\Configuration::DEBIT,
				'vatDebitsOption' => $vatDebitsOption,
			],
			Configuration::class => [
				'invoiceCollection' => NULL,
				'invoiceLateFees' => NULL,
				'invoiceDiscount' => NULL,
				'paymentMode' => NULL,
			],
		];

		foreach(self::getMemos() as $class => $property) {
			$memo = $property->getValue();
			$memo[self::STRUCTURE] = new $class($configurations[$class] + ['structure' => $eStructure]);
			$property->setValue(NULL, $memo);
		}

		return $eStructure;

	}

	private function getInvoice(bool $mentionDebitsOption): Invoice {

		return new Invoice([
			'priceExcludingVat' => 10.0,
			'mentionArticle293' => FALSE,
			'mentionArticle262' => FALSE,
			'mentionArticle259' => FALSE,
			'mentionAutoliquidation' => FALSE,
			'mentionCashChargeability' => FALSE,
			'mentionDebitsOption' => $mentionDebitsOption,
		]);

	}

}
?>
