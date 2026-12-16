<?php
namespace invoicing;

/**
 * Verrouille la logique d'auto-facturation (BT-3, cf. InvoicingSetting::SELF_BILLED_TYPE_CODES) :
 * détection du type, rôle commercial réel (isSeller/isBuyer) et résolution du tiers
 * (InvoicingUi::getThirdPartyCounterpart). Si la nomenclature de codes normée change un jour, ce test
 * doit échouer et forcer une mise à jour consciente plutôt que de laisser les infos achat/vente
 * affichées devenir silencieusement fausses.
 *
 * Lancement : dev/test package=invoicing file=SelfBilling
 */
class SelfBillingTest extends \Test {

	public function testSelfBilledTypeCodesAreExactlyTheNormCodes(): void {

		// BT-3 : liste normée (XP Z12-012, codelist UNTDID 1001) des types "self-billed". Tout le
		// routage achat/vente/FEC en dépend — assertion exhaustive plutôt qu'un simple in_array,
		// pour forcer une revue explicite si un code est un jour ajouté ou retiré.
		$this->assertEquals([389, 500, 501, 471, 473, 261, 502], InvoicingSetting::SELF_BILLED_TYPE_CODES);

	}

	public function testIsSelfBilledType(): void {

		foreach(InvoicingSetting::SELF_BILLED_TYPE_CODES as $type) {
			$this->assertTrue(InvoicingLib::isSelfBilledType($type), 'type='.$type.' doit être détecté comme auto-facturé');
		}

		// Types normaux (facture, avoir, rectificative, acompte, affacturée) : jamais auto-facturés.
		foreach([380, 381, 384, 386, 393] as $type) {
			$this->assertFalse(InvoicingLib::isSelfBilledType($type), 'type='.$type.' ne doit PAS être détecté comme auto-facturé');
		}

		$this->assertFalse(InvoicingLib::isSelfBilledType(NULL));

	}

	public function testIsSellerIsBuyer(): void {

		// Vente normale : direction=OUT, type standard.
		$eOutNormal = new Invoicing(['direction' => Invoicing::OUT, 'type' => 380]);
		$this->assertTrue($eOutNormal->isSeller(), 'OUT + type normal = vente');
		$this->assertFalse($eOutNormal->isBuyer());

		// Achat normal : direction=IN, type standard.
		$eInNormal = new Invoicing(['direction' => Invoicing::IN, 'type' => 380]);
		$this->assertFalse($eInNormal->isSeller(), 'IN + type normal = achat');
		$this->assertTrue($eInNormal->isBuyer());

		// Vente auto-facturée reçue : le cas réel qu'OTF doit gérer (BT-3=389, direction=IN).
		$eInSelfBilled = new Invoicing(['direction' => Invoicing::IN, 'type' => 389]);
		$this->assertTrue($eInSelfBilled->isSeller(), 'IN + type=389 = VENTE pour nous malgré la direction protocolaire IN');
		$this->assertFalse($eInSelfBilled->isBuyer());

		// Achat auto-facturé émis : cas mandataire, non exposé dans OTF, mais la logique doit
		// rester juste si une donnée de ce type apparaissait un jour.
		$eOutSelfBilled = new Invoicing(['direction' => Invoicing::OUT, 'type' => 389]);
		$this->assertFalse($eOutSelfBilled->isSeller());
		$this->assertTrue($eOutSelfBilled->isBuyer(), 'OUT + type=389 = ACHAT pour nous (mandataire)');

	}

	/**
	 * 501, « Facture d'affacturage auto-facturée » (DSE cas d'usage v2.4, cas 19b), est émise par le
	 * client pour le fournisseur, puis la créance est cédée à un affactureur : reçue, c'est une vente,
	 * pour le PHP comme pour l'expression SQL du rôle, que le rapprochement et les listes lisent.
	 */
	public function testFactoredSelfBilledInvoiceReceivedIsASale(): void {

		$eInvoicing = new Invoicing(['direction' => Invoicing::IN, 'type' => 501]);
		$this->assertTrue($eInvoicing->isSeller(), 'IN + type=501 = VENTE pour nous');
		$this->assertFalse($eInvoicing->isBuyer(), 'IN + type=501 n\'est pas un achat');

		$sql = 'SELECT '.InvoicingLib::getRoleExpression().' AS role FROM (SELECT 1 AS id, "'.Invoicing::IN.'" AS direction, 501 AS type) t';
		$row = new \Database('payment')->select($sql)->fetch();
		$this->assertEquals(Invoicing::OUT, $row['role'], 'l\'expression SQL du rôle lit une 501 reçue comme une vente');

	}

	public function testGetThirdPartyCounterpart(): void {

		$eEmpty = new \thirdParty\ThirdParty();
		$eCoop  = new \thirdParty\ThirdParty(['id' => 1, 'name' => 'Coop']);

		// Vente normale (OUT) : nous sommes vendeur → contrepartie = buyer.
		$eOutNormal = new Invoicing(['direction' => Invoicing::OUT, 'type' => 380, 'seller' => $eEmpty, 'buyer' => $eCoop]);
		$this->assertTrue(InvoicingUi::getThirdPartyCounterpart($eOutNormal)->is($eCoop));

		// Vente auto-facturée reçue (IN, type=389) : nous sommes vendeur malgré la direction IN
		// → contrepartie = buyer, PAS seller (même si seller était par erreur non vide, le rôle
		// commercial doit primer sur l'état du champ).
		$eInSelfBilled = new Invoicing(['direction' => Invoicing::IN, 'type' => 389, 'seller' => $eEmpty, 'buyer' => $eCoop]);
		$this->assertTrue(InvoicingUi::getThirdPartyCounterpart($eInSelfBilled)->is($eCoop));

		// Achat normal (IN) : nous sommes acheteur → contrepartie = seller.
		$eInNormal = new Invoicing(['direction' => Invoicing::IN, 'type' => 380, 'seller' => $eCoop, 'buyer' => $eEmpty]);
		$this->assertTrue(InvoicingUi::getThirdPartyCounterpart($eInNormal)->is($eCoop));

	}

}
