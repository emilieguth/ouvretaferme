<?php
namespace preaccounting;

/**
 * La liste de l'écran des achats d'une structure de la bêta des natures, lue sur
 * ResumeLib::getMissingAccounts() : les rangs qu'elle forme et la proposition qu'ils portent.
 *
 * F8 est dans `NATURE_STRUCTURE_BETA` en dev, F1 n'y est pas : la bêta se lit sur le décor, sans
 * connecter de structure réelle.
 *
 * Lancement : dev/test package=preaccounting file=NatureScreen
 */
class NatureScreenTest extends NatureFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F8;

	/** Deux lignes du même article sur une facture, sous la question du seuil, font deux rangs. */
	public function testSplitBySameItem(): void {

		$this->assertTrue(\company\CompanySetting::isNatureActive($this->eStructure), 'le décor est dans la bêta');

		$siren = $this->getSiren();

		$this->createItem($siren, 'Tondeuse', NULL, NULL, decided: \company\NatureLib::MOBILIER);
		$this->createItem($siren, 'Abonnement fibre', NULL, NULL, decided: \company\NatureLib::TELECOM_INTERNET);

		$cLineMissing = $this->getMissingRows($this->createInvoicingReceived($siren, [
			['Tondeuse', 600.0],
			['Tondeuse', 650.0],
			['Abonnement fibre', 30.0],
			['Abonnement fibre', 30.0],
		]));

		$cLineSplit = $cLineMissing->find(fn($eLine) => $eLine['proposal']['nature'] === \company\NatureLib::MOBILIER);
		$cLineGrouped = $cLineMissing->find(fn($eLine) => $eLine['proposal']['nature'] === \company\NatureLib::TELECOM_INTERNET);

		$this->assertEquals(2, $cLineSplit->count(), 'chaque tondeuse pose sa propre question de durée');
		$this->assertEquals(1, $cLineGrouped->count(), 'contrôle du contrôle : sans question de portée ligne, le même article forme un seul rang');
		$this->assertEquals(60.0, $this->getRowAmount($cLineGrouped), 'le rang porte ses deux lignes');

		foreach($cLineMissing as $eLine) {
			$this->assertTrue($eLine['isNature'], 'un rang de la bêta porte la proposition par nature');
		}

	}

	private function getRowAmount(\Collection $cLine): float {

		PurchaseLib::applyAmounts($cLine);

		return $cLine->first()['amount'];

	}

}
?>
