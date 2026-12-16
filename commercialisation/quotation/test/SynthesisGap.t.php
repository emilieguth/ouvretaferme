<?php
namespace quotation;

/**
 * La distribution des écarts de la synthèse « Mes réponses » : chaque écart tombe
 * dans une tranche et une seule, la population des tranches est celle de la part
 * au-dessus, et la médiane se lit dans la tranche qu'elle habite.
 *
 * Test purement unitaire : aucune base, la collection est construite à la main
 * avec la seule propriété que la synthèse lit.
 *
 * Lancement : dev/test package=quotation file=SynthesisGap
 */
class SynthesisGapTest extends \Test {

	/**
	 * Un écart nul n'est pas au-dessus : il va dans la première tranche du dessous,
	 * comme le compte `above`. Une borne appartient à la tranche qu'elle ferme, et
	 * un écart calculé sur deux prix au centime s'y range aussi.
	 */
	public function testBinBoundaries(): void {

		$steps = SynthesisLib::DISTRIBUTION_STEPS;

		$this->assertEquals($steps - 1, SynthesisLib::getBin(0.0), 'un écart nul est dans la première tranche du dessous');
		$this->assertEquals($steps - 1, SynthesisLib::getBin(-0.10), 'la borne basse appartient à sa tranche');
		$this->assertEquals($steps - 2, SynthesisLib::getBin(-0.1001), 'un centième de plus la fait changer de tranche');
		$this->assertEquals($steps, SynthesisLib::getBin(0.05), 'le premier écart positif est dans la première tranche du dessus');
		$this->assertEquals($steps, SynthesisLib::getBin(0.10), 'la borne haute appartient à sa tranche');
		$this->assertEquals($steps, SynthesisLib::getBin((4.43 * 1.1 - 4.43) / 4.43), 'deux prix au centime qui font +10 % restent à +10 %');
		$this->assertEquals($steps + 1, SynthesisLib::getBin(0.1001), 'un centième de plus la fait changer de tranche');
		$this->assertEquals(0, SynthesisLib::getBin(-0.31), 'la tranche basse est ouverte');
		$this->assertEquals(0, SynthesisLib::getBin(-2.0), 'et recueille tout ce qui descend');
		$this->assertEquals($steps * 2 - 1, SynthesisLib::getBin(0.31), 'la tranche haute est ouverte');
		$this->assertEquals($steps * 2 - 1, SynthesisLib::getBin(4.0), 'et recueille tout ce qui monte');

	}

	/**
	 * Les tranches comptent exactement les comparables : ni les cotations sans
	 * écart, ni deux fois la même. La part au-dessus se retrouve en sommant les
	 * tranches du dessus.
	 */
	public function testBinsMatchComparables(): void {

		$cQuotation = new \Collection();

		foreach([-0.34, -0.28, -0.05, 0.0, 0.03, 0.13, 0.45, NULL, NULL] as $deviation) {
			$cQuotation[] = new Quotation(['deviation' => $deviation]);
		}

		$summary = SynthesisLib::getResponseSummary($cQuotation);
		$steps = SynthesisLib::DISTRIBUTION_STEPS;

		$this->assertEquals(7, $summary['comparables'], 'deux cotations sans écart ne comptent pas');
		$this->assertEquals(7, array_sum($summary['bins']), 'les tranches comptent les comparables et rien d\'autre');
		$this->assertEquals($summary['above'], array_sum(array_slice($summary['bins'], $steps)), 'la part au-dessus est la somme des tranches du dessus');
		$this->assertEquals([1, 1, 0, 2, 1, 1, 0, 1], $summary['bins'], 'chaque écart dans sa tranche : -34 sous la tranche ouverte, -28 entre -30 et -20');
		$this->assertEquals(0.0, $summary['average'], 'la médiane de sept écarts est le quatrième');

	}

}
?>
