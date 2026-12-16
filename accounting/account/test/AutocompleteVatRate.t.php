<?php
namespace account;

/**
 * Le taux de TVA que l'autocomplétion d'un compte propose à la saisie.
 *
 * Le plan générique agricole porte « 60 Achats » avec un taux de 20 % et sans compte de TVA
 * (`vatClass`), dans la majorité des bases de la dev mesurées le 2026-10-07. L'autocomplétion ne lisait un
 * taux que par `vatClass` : choisir 60 dans le panneau d'une opération bancaire, au livre-journal ou
 * au cahier de caisse remettait le taux à 0, alors que la règle restait « Avec TVA (déductible) » et
 * que le panneau, au livre des recettes, s'ouvrait au taux du même compte (`CashflowUi`).
 *
 * Le taux propre d'un compte de charge ou de produit (classes 6 et 7) sans `vatClass` est donc
 * repris. Ailleurs il ne l'est pas : 44566 porte le taux qu'il recueille, et un compte de tiers (401x)
 * ou de stock (3x) qui porte un taux ne reçoit pas pour autant de règle de TVA ; l'appliquer à leur
 * ligne couperait son montant en HT et TVA.
 *
 * Aucune écriture en base : les comptes sont construits en mémoire, et l'assujettissement est posé
 * sur la configuration mémoïsée de la structure, rendue telle quelle en fin de méthode.
 *
 * Lancement : dev/test package=account file=AutocompleteVatRate
 */
class AutocompleteVatRateTest extends AccountingTest {

	private ?bool $hasVatBefore = NULL;

	public function setUp(): void {

		parent::setUp();

		$this->hasVatBefore = $this->eStructure->conf()['hasVat'];
		$this->eStructure->conf()['hasVat'] = TRUE;

	}

	public function tearDown(): void {

		$this->eStructure->conf()['hasVat'] = $this->hasVatBefore;

		parent::tearDown();

	}

	public function testOwnRateIsKeptWithoutVatAccount(): void {

		$autocomplete = $this->autocomplete('60', NULL, 20.0);

		$this->assertEquals(\journal\Operation::VAT_STD_DEDUCTIBLE, $autocomplete['vatRule'], '60 sans compte de TVA reste « Avec TVA (déductible) »');
		$this->assertEquals(20.0, (float)$autocomplete['vatRate'], 'et garde son taux de 20 %');
		$this->assertEquals('', $autocomplete['vatClass'], 'sans compte de TVA proposé');

	}

	public function testVatAccountKeepsZero(): void {

		$autocomplete = $this->autocomplete('44566', NULL, 20.0);

		$this->assertEquals(0.0, (float)$autocomplete['vatRate'], 'un compte de TVA ne se voit pas appliquer le taux qu\'il recueille');

	}

	public function testThirdPartyAccountKeepsZero(): void {

		$autocomplete = $this->autocomplete('4011', NULL, 20.0);

		$this->assertEquals(0.0, (float)$autocomplete['vatRate'], 'un compte de tiers ne porte pas de TVA, quel que soit le taux posé sur lui');

	}

	public function testAccountWithoutRateKeepsZero(): void {

		$autocomplete = $this->autocomplete('641', NULL, NULL);

		$this->assertEquals(0.0, (float)$autocomplete['vatRate'], 'un compte sans taux ni compte de TVA reste à 0');

	}

	/** Un salaire ou une charge sociale propose « Hors champ », pas la TVA déductible de la classe 6. */
	public function testPayrollAccountProposesOutOfScope(): void {

		foreach(['6411', '645'] as $class) {
			$this->assertEquals(\journal\Operation::VAT_HC, $this->autocomplete($class, NULL, NULL)['vatRule'], $class.' propose « Hors champ »');
		}

	}

	/** Rattaché à un compte de TVA à 20 %, un compte hors champ ne propose pas ce taux. */
	public function testOutOfScopeAccountKeepsZeroWithVatAccount(): void {

		$autocomplete = $this->autocomplete('6416', '44566', 20.0);

		$this->assertEquals(\journal\Operation::VAT_HC, $autocomplete['vatRule'], '6416 propose « Hors champ »');
		$this->assertEquals(0.0, (float)$autocomplete['vatRate'], 'sans le taux de son compte de TVA');

	}

	public function testVatAccountRateIsUnchanged(): void {

		$autocomplete = $this->autocomplete('6063', '44566', 5.5);

		$this->assertEquals(5.5, (float)$autocomplete['vatRate'], 'un compte rattaché à un compte de TVA garde son taux propre');
		$this->assertEquals('44566', $autocomplete['vatClass'], 'et son compte de TVA');

	}

	public function testNoVatStructureStaysAtZero(): void {

		$this->eStructure->conf()['hasVat'] = FALSE;

		$autocomplete = $this->autocomplete('60', NULL, 20.0);

		$this->assertEquals(\journal\Operation::VAT_0, $autocomplete['vatRule'], 'non redevable, la règle est sans TVA');
		$this->assertEquals(0.0, (float)$autocomplete['vatRate'], 'et le taux reste à 0');

	}

	private function autocomplete(string $class, ?string $vatClass, ?float $vatRate): array {

		$eAccount = new Account([
			'class' => $class,
			'description' => 'Compte '.$class,
			'vatClass' => $vatClass,
			'vatRate' => $vatRate,
		]);

		AccountLib::applyVatRule($this->eStructure, new \Collection([$eAccount]), new \financialYear\FinancialYear(), \Clock::date());

		return AccountUi::getAutocomplete($this->eStructure, $eAccount, new \Search(['withVat' => TRUE]));

	}

}
?>
