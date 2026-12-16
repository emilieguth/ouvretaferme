<?php
namespace taxReturn;

/**
 * La valeur ajoutée du 2033-E (ValueAddedLib) depuis des soldes posés à la main, et le seuil du tableau. Fonction
 * pure, aucune requête.
 *
 * Lancement : dev/test package=taxReturn file=Form2033ValueAdded
 */
class Form2033ValueAddedTest extends \Test {

	/** Chaque ligne prend les comptes que la notice lui donne, sans ceux qu'elle en retire, et les totaux s'en déduisent. */
	public function testAccounts(): void {

		$cases = ValueAddedLib::compute([
			'701' => -100000.0,
			'7061' => -50000.0,
			'751' => -1000.0,
			'752' => -500.0,
			'758' => -300.0,
			'755' => -999.0,
			'741' => -2000.0,
			'747' => -700.0,
			'601' => 30000.0,
			'6041' => 1500.0,
			'603' => 1000.0,
			'7135' => -3000.0,
			'7121' => -4000.0,
			'611' => 400.0,
			'6131' => 1200.0,
			'6122' => 900.0,
			'622' => 600.0,
			'651' => 50.0,
			'655' => 77.0,
			'658' => 30.0,
		], $this->values([]));

		$this->assertEquals(150000, $cases['108'], '108 lit les ventes des comptes 70');
		$this->assertEquals(1000, $cases['118'], '118 lit les redevances du 751');
		$this->assertEquals(800, $cases['115'], '115 lit 752 et 758, sans la quote-part de 755');
		$this->assertEquals(2000, $cases['113'], '113 lit 74 sans la quote-part de subvention d\'investissement de 747');
		$this->assertEquals(31500, $cases['121'], '121 lit les achats des comptes 60, achats d\'animaux compris, sans la variation de 603');
		$this->assertEquals([2000, 0], [$cases['111'], $cases['145']], '603 et 713 ensemble font une variation positive, sans la variation d\'inventaire des animaux immobilisés (712)');
		$this->assertEquals(1000, $cases['125'], '125 lit 61 et 62 sans les loyers de 612 et 613');
		$this->assertEquals(80, $cases['148'], '148 lit 65 sans la quote-part de 655');
		$this->assertEquals(0, $cases['150'], 'aucune cession, aucune moins-value');

		$this->assertEquals(151000, $cases['106'], 'le total 1 additionne 108, 118 et 119');
		$this->assertEquals(800 + 2000 + 2000, $cases['144'], 'le total 2 additionne 115, 143, 113, 111 et 153');
		$this->assertEquals(31500 + 1000 + 80, $cases['152'], 'le total 3 additionne les charges');
		$this->assertEquals(151000 + 4800 - 32580, $cases['137E'], 'la valeur ajoutée est total 1 + total 2 − total 3');

	}

	/** Les cases saisies entrent dans leurs totaux, et la part de plus-value rattachée au chiffre d'affaires quitte 115. */
	public function testEntries(): void {

		$balances = [
			'701' => -100000.0,
			'757' => -5000.0,
			'657' => 3000.0,
		];

		$cases = ValueAddedLib::compute($balances, $this->values([]));

		$this->assertEquals(2000, $cases['115'], 'la plus-value nette de cession va en 115');

		$cases = ValueAddedLib::compute($balances, $this->values(['119' => 500, '143' => 300, '153' => 100, '310E' => 1200, '133' => 400, '128' => 300, '135' => 50]));

		$this->assertEquals(1500, $cases['115'], '119 retire de 115 la part rattachée à une activité normale et courante');
		$this->assertEquals(100500, $cases['106'], 'et l\'ajoute au chiffre d\'affaires de référence');
		$this->assertEquals(1500 + 300 + 100, $cases['144'], '143 et 153 entrent dans le total 2');
		$this->assertEquals(1200 + 400 + 300 + 50, $cases['152'], '310, 133, 128 et 135 entrent dans le total 3');
		$this->assertEquals(100500 + 1900 - 1950, $cases['137E'], 'la valeur ajoutée suit');

	}

	/** Une moins-value nette va en 150 sans toucher 115, et une variation débitrice des stocks va en 145. */
	public function testLossAndStocksDecrease(): void {

		$cases = ValueAddedLib::compute([
			'758' => -300.0,
			'775' => -1000.0,
			'675' => 4000.0,
			'603' => 2500.0,
			'713' => -500.0,
		], $this->values([]));

		$this->assertEquals([300, 3000], [$cases['115'], $cases['150']], 'la moins-value nette de 775 et 675 va en 150');
		$this->assertEquals([0, 2000], [$cases['111'], $cases['145']], 'une variation débitrice va en 145');
		$this->assertEquals(2000 + 3000, $cases['152'], '145 et 150 entrent dans le total 3');

	}

	/** La part rattachée en 119 ne peut dépasser la plus-value nette de cession, une moins-value nette n'en laissant aucune. */
	public function testDisposalsGap(): void {

		$balances = ['757' => -5000.0, '657' => 3000.0];

		$this->assertEquals([], ValueAddedLib::getDisposalsGap($balances, 2000), '119 égale à la plus-value nette ne dépasse rien');
		$this->assertEquals(['value' => 2001, 'gain' => 2000], ValueAddedLib::getDisposalsGap($balances, 2001), 'un euro de plus la dépasse');
		$this->assertEquals(['value' => 1, 'gain' => 0], ValueAddedLib::getDisposalsGap(['775' => -1000.0, '675' => 4000.0], 1), 'une moins-value nette n\'admet aucune part en 119');

	}

	/** Le tableau est dû au-delà de 152 500 € de chiffre d'affaires ramené à douze mois, et pas à ce montant. */
	public function testThreshold(): void {

		$cases = ['210' => 50000, '214' => 30000, '218' => 0];

		$this->assertEquals(160000, ValueAddedLib::getTurnover($cases, 6), 'six mois se ramènent à douze');
		$this->assertEquals(TRUE, ValueAddedLib::isRequired(ValueAddedLib::getTurnover($cases, 6)), '160 000 € dépassent le seuil');
		$this->assertEquals(FALSE, ValueAddedLib::isRequired(ValueAddedLib::getTurnover($cases, 12)), '80 000 € sur douze mois ne le dépassent pas');

		$this->assertEquals(FALSE, ValueAddedLib::isRequired(ValueAddedLib::getTurnover(['210' => 0, '214' => 0, '218' => 152500], 12)), '152 500 € ne dépassent pas le seuil');
		$this->assertEquals(FALSE, ValueAddedLib::isRequired(ValueAddedLib::getTurnover(['210' => 0, '214' => 228750, '218' => 0], 18)), '228 750 € sur dix-huit mois font 152 500 €');
		$this->assertEquals(TRUE, ValueAddedLib::isRequired(ValueAddedLib::getTurnover(['210' => 0, '214' => 0, '218' => 152501], 12)), 'un euro de plus le dépasse');

	}

	private function values(array $values): array {
		return array_replace(array_fill_keys(Form2033_2026Lib::VALUE_ADDED_TO_FILL, NULL), $values);
	}

}
?>
