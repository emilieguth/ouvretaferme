<?php
namespace taxReturn;

/**
 * Le 2033-F et le 2033-G du lot 2065 : les cases 901 à 906 (ShareLib::getCapital2033()), les titres sans filiale
 * (SubsidiaryLib::getMissingGap()) et les propriétés qu'un associé demande selon le formulaire de l'écran
 * (AssociateLib::getPropertiesCreate()). Associés, soldes et filiales posés à la main : aucune requête.
 *
 * Lancement : dev/test package=taxReturn file=Form2033CapitalAi
 */
class Form2033CapitalAiTest extends \Test {

	private function associate(int $id, string $type, float $capitalShare, int $shares): Associate {

		return new Associate([
			'id' => $id,
			'type' => $type,
			'capitalShare' => $capitalShare,
			'shares' => $shares,
		]);

	}

	public function testCapital2033(): void {

		$capital = ShareLib::getCapital2033(new \Collection());

		$this->assertEquals(TRUE, $capital['isEmpty'], 'sans associé, le 2033-F est à remplir');
		$this->assertEquals(['count' => 0, 'shares' => 0], $capital['totals'][ShareLib::TOTAL], 'et son total est nul');

		$cAssociate = new \Collection([
			1 => $this->associate(1, Associate::NATURAL, 45.0, 450),
			2 => $this->associate(2, Associate::NATURAL, 5.0, 50),
			3 => $this->associate(3, Associate::LEGAL, 50.0, 500),
		]);

		$capital = ShareLib::getCapital2033($cAssociate);

		$this->assertEquals(['count' => 2, 'shares' => 500], $capital['totals'][Associate::NATURAL], '903 et 904 comptent les personnes physiques, sous le seuil compris');
		$this->assertEquals(['count' => 1, 'shares' => 500], $capital['totals'][Associate::LEGAL], '901 et 902 les personnes morales');
		$this->assertEquals(['count' => 3, 'shares' => 1000], $capital['totals'][ShareLib::TOTAL], '905 et 906 les deux réunies');
		$this->assertEquals([3, 1], $capital['cAssociateListed']->getIds(), 'la liste à 10 % ou plus est celle de la 2139-C');

		$this->assertEquals([], array_diff_key($capital['totals'], Form2033_2026Lib::CAPITAL) + array_diff_key(Form2033_2026Lib::CAPITAL, $capital['totals']), 'chaque ligne du 2033-F a ses deux cases');

	}

	public function testMissingSubsidiary(): void {

		$balances = [
			'26100000' => 1500.0,
			'26610000' => 200.0,
			'27100000' => 300.0,
			'51200000' => 40.0,
		];

		$this->assertEquals(['26100000' => 1500.0, '26610000' => 200.0], SubsidiaryLib::getMissingGap($balances, new \Collection()), '261 et 266 sans filiale font l\'écart, pas les titres immobilisés de 271');
		$this->assertEquals([], SubsidiaryLib::getMissingGap($balances, new \Collection([1 => new Subsidiary(['id' => 1])])), 'une filiale saisie le ferme');
		$this->assertEquals([], SubsidiaryLib::getMissingGap(['27100000' => 300.0], new \Collection()), 'sans titre de participation, rien à signaler');

	}

	public function testPropertiesByForm(): void {

		$properties2139 = AssociateLib::getPropertiesCreate()(new Associate(['form' => TaxReturnLib::FORM_2139]));
		$properties2033 = AssociateLib::getPropertiesCreate()(new Associate(['form' => TaxReturnLib::FORM_2065_2033]));

		$this->assertEquals(['birthDate', 'birthCity', 'birthCountry', 'birthDepartment', 'compensation', 'interest', 'youngFarmerAllowance'], array_values(array_diff($properties2139, $properties2033)), 'la 2033 ne demande ni la naissance ni ce qui ne sert qu\'au cadre F');
		$this->assertEquals([], array_diff($properties2033, $properties2139), 'et rien que la 2139 ne demande');
		$this->assertEquals(TRUE, in_array('profitShare', $properties2033), 'les droits dans les bénéfices restent demandés, le taux réduit en dépend (BOI-IS-LIQ-20-10 § 200)');

	}

}
?>
