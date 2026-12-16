<?php
namespace proof;

/**
 * L'onglet « Justificatifs » d'une immobilisation nomme chaque document comme la liste des
 * justificatifs : par son tiers quand il est lu (`ProofUi::getName()`). Le tiers vient de la sélection
 * de `AssetLib::getByAsset()`, qui doit donc porter son nom.
 *
 * Lancement : dev/test package=proof file=AssetThirdParty
 */
class AssetThirdPartyTest extends ProofFixtureTest {

	public function testTheAssetTabNamesTheProofByItsThirdParty(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eThirdParty = $this->createThirdPartyByName('Garage Quenouillerie');
		$eAsset = $this->createAsset('Clio Quenouillerie');

		$eProof = $this->depositOk(name: 'facture-garage.pdf');

		// Par le modèle : la lecture que le dépôt aurait faite, dont ce cas n'éprouve que le résultat
		Proof::model()->update($eProof, [
			'reading' => Proof::READ,
			'nature' => Proof::INVOICE,
			'thirdParty' => $eThirdParty,
			'amount' => 120.0,
		]);

		$this->attachAsset($eProof, $eAsset);

		$cProofAsset = AssetLib::getByAsset($eAsset);

		$this->assertEquals([$eProof['id']], $cProofAsset->getColumnCollection('proof')->getIds(), 'le document paraît sous son immobilisation');

		$eProofShown = $cProofAsset->first()['proof'];

		$this->assertEquals('Garage Quenouillerie', $eProofShown->getThirdPartyName(), 'le document porte le nom de son tiers');
		$this->assertEquals('Garage Quenouillerie, facture', ProofUi::getName($eProofShown), 'et l\'onglet le nomme comme la liste des justificatifs');

	}

}
?>
