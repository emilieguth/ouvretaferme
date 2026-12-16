<?php
namespace proof;

/**
 * L'intitulé que composent les valeurs lues (ProofUi::getName(), R-39a) : le tiers et la nature, puis
 * la référence. La date a sa colonne dans la liste et sa ligne sur la fiche, elle n'entre dans
 * l'intitulé que sans tiers, où il ne dirait rien sans elle.
 *
 * Aucune base : le nom se compose sur l'élément, sans requête.
 *
 * Lancement : dev/test package=proof file=ReadingName
 */
class ReadingNameTest extends \Test {

	public function testTheThirdPartyLeavesOutTheDate(): void {

		$name = $this->getName('Intermarché', '050127 00023 00 02', '2026-10-22');

		$this->assertEquals('Intermarché, ticket 050127 00023 00 02', $name, 'la seule phrase entière, le reste ne juge que la présence');
		$this->assertFalse(str_contains($this->getName('Intermarché', NULL, '2026-10-22'), '22/10/2026'), 'avec un tiers, la date reste à sa colonne');

	}

	public function testWithoutThirdPartyTheDateStays(): void {

		$this->assertTrue(str_contains($this->getName(NULL, NULL, '2026-10-22'), '22/10/2026'), 'sans tiers, la date nomme le justificatif');

		$name = $this->getName(NULL, '050127', '2026-10-22');
		$this->assertTrue(str_contains($name, '22/10/2026') and str_contains($name, '050127'), 'la référence suit la date');

	}

	public function testWithoutThirdPartyNorDateTheFileNameIsShown(): void {

		$this->assertEquals('scan_0042.pdf', $this->getName(NULL, '050127', NULL));

	}

	public function testAGivenNameIsKept(): void {

		$this->assertEquals('Courses du marché', $this->getName('Intermarché', '050127', '2026-10-22', 'Courses du marché'));

	}

	private function getName(?string $thirdPartyName, ?string $number, ?string $date, ?string $name = NULL): string {

		$eProof = new Proof([
			'name' => $name,
			'fileName' => 'scan_0042.pdf',
			'reading' => Proof::READ,
			'edited' => new \Set(),
			'thirdParty' => new \thirdParty\ThirdParty(),
			'thirdPartyName' => $thirdPartyName,
			'nature' => Proof::RECEIPT,
			'number' => $number,
			'date' => $date,
		]);

		return ProofUi::getName($eProof);

	}

}
?>
