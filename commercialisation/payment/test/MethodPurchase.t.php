<?php
namespace payment;

/**
 * Le mode de règlement d'un achat se choisit parmi les six modes fournis par défaut (décidé le
 * 2026-11-24) : carte, chèque, espèces, virement, prélèvement et effet de commerce, même désactivés
 * et quel que soit le type de client qu'ils servent. Un mode personnalisé, la carte en ligne, la carte
 * par SumUp et la cagnotte ne paient pas un fournisseur, et un mode supprimé ne se propose plus.
 *
 * Les modes se posent dans une transaction annulée à la fin du test.
 *
 * Lancement : dev/test package=payment file=MethodPurchase
 */
class MethodPurchaseTest extends \dev\TransactionTest {

	const STRUCTURE = \structure\FixtureLib::F1;

	protected function getTransactionModel(): \ModuleModel {
		return Method::model();
	}

	public function testAcceptPurchase(): void {

		foreach(MethodLib::PURCHASE as $fqn) {

			foreach([Method::ACTIVE, Method::INACTIVE] as $status) {
				$this->assertTrue(new Method(['fqn' => $fqn, 'status' => $status])->acceptPurchase(), $fqn.' '.$status.' paie un fournisseur');
			}

			$this->assertFalse(new Method(['fqn' => $fqn, 'status' => Method::DELETED])->acceptPurchase(), $fqn.' supprimé ne se propose plus');

		}

		foreach([NULL, MethodLib::ONLINE_CARD, MethodLib::SUMUP_CARD, MethodLib::WALLET] as $fqn) {
			$this->assertFalse(new Method(['fqn' => $fqn, 'status' => Method::ACTIVE])->acceptPurchase(), ($fqn ?? 'un mode personnalisé').' ne paie pas un fournisseur');
		}

	}

	public function testGetForPurchase(): void {

		$eStructure = \structure\StructureLib::getById(self::STRUCTURE);

		if($this->assertDecorPresent($eStructure->notEmpty(), 'la structure de référence') === FALSE) {
			return;
		}

		$eMethodCard = MethodLib::getByFqn($eStructure, MethodLib::CARD);

		if($eMethodCard->empty()) {
			$eMethodCard = new Method(['structure' => $eStructure, 'fqn' => MethodLib::CARD, 'name' => 'Carte bancaire', 'online' => FALSE, 'status' => Method::ACTIVE]);
			MethodLib::create($eMethodCard);
		}

		$eMethodCard['status'] = Method::INACTIVE;
		MethodLib::update($eMethodCard, ['status']);

		// Réservé aux particuliers : le type de client ne borne pas un achat
		$eMethodCheck = MethodLib::getByFqn($eStructure, MethodLib::CHECK);

		if($eMethodCheck->notEmpty()) {
			$eMethodCheck['customerType'] = Method::PRIVATE;
			MethodLib::update($eMethodCheck, ['customerType']);
		}

		$eMethodCustom = new Method(['structure' => $eStructure, 'fqn' => NULL, 'name' => 'Mode du test des achats', 'online' => FALSE, 'status' => Method::ACTIVE]);
		MethodLib::create($eMethodCustom);

		$cMethod = MethodLib::getForPurchase($eStructure);

		$this->assertTrue($cMethod->offsetExists($eMethodCard['id']), 'la carte désactivée se propose pour un achat');
		$this->assertFalse($cMethod->offsetExists($eMethodCustom['id']), 'le mode personnalisé actif ne se propose pas');

		if($eMethodCheck->notEmpty()) {
			$this->assertTrue($cMethod->offsetExists($eMethodCheck['id']), 'le chèque réservé aux particuliers se propose');
		}

		$this->assertEquals([], array_values(array_diff($cMethod->getColumn('fqn'), MethodLib::PURCHASE)), 'seuls les six modes fournis par défaut se proposent');

	}

}
?>
