<?php
namespace proof;

/**
 * La vue « Achats » (lot V2, AC-1 à AC-8, planche validée le 2026-10-22) : un justificatif y
 * entre lu avec sa nature ou déposé depuis elle, hors dossier fixe et hors corbeille (AC-2), à côté des
 * factures électroniques reçues (AC-3). Un dépôt depuis elle porte le sens d'achat, que la lecture ne
 * retourne pas (AC-4), et son nom est réservé aux dossiers libres (AC-8).
 *
 * Lancement : dev/test package=proof file=PurchaseFolder
 */
class PurchaseFolderTest extends ProofFixtureTest {

	/** Après tout ce que la dev a déposé, pour que les deux lignes du décor ouvrent la liste. */
	const DATE = '2026-12-01 10:00:00';

	public function testASearchFindingOnlyInvoicingsOpensTheFolders(): void {

		$eInvoicing = $this->createInvoicingReceived('', 73.0);
		$search = ProofLib::getSearch($eInvoicing['number']);

		$this->assertEquals(0, array_sum(ProofLib::countByTab($search)), 'contrôle du décor : la recherche ne trouve aucun justificatif');
		$this->assertEquals(1, ProofLib::countPurchaseInvoicings($search), 'elle trouve la facture reçue');
		$this->assertEquals(['folders' => 1], array_intersect_key(ProofLib::getTabs($search), ['folders' => TRUE]), 'l\'onglet « Dossiers » la compte, sans quoi la page retomberait sur « Nouveaux »');

	}

	public function testInvoicingsAloneKeepTheFirstDepositScreen(): void {

		$cProof = Proof::model()->select('id')->whereStatus('!=', Proof::DELETED)->getCollection();

		foreach($cProof as $eProof) {
			$eProof['status'] = Proof::DELETED;
			ProofLib::update($eProof, ['status']); // Sans build() : la structure du cas n'a reçu que des factures, la mise à la corbeille n'est qu'un décor.
		}

		$eInvoicing = $this->createInvoicingReceived('', 88.0);

		$this->assertEquals(0, array_sum(ProofLib::countByTab(ProofLib::getSearch(''))), 'contrôle du décor : aucun justificatif hors corbeille');
		$this->assertTrue(ProofLib::countPurchaseInvoicings(ProofLib::getSearch('')) > 0, 'contrôle du décor : des factures reçues');

		$this->assertEquals([], ProofLib::getTabs(ProofLib::getSearch('')), 'sans recherche, aucun onglet ne compte : l\'écran du premier dépôt reste');
		$this->assertEquals(['folders' => 1], array_intersect_key(ProofLib::getTabs(ProofLib::getSearch($eInvoicing['number'])), ['folders' => TRUE]), 'une recherche qui ne trouve que la facture ouvre « Dossiers », donc Achats');

	}

	public function testPurchasesIsAReservedName(): void {

		$fw = new \FailWatch();

		new Folder()->build(['name'], ['name' => 'achats']);

		$this->assertTrue($fw->has('Folder::name.duplicate'), 'un dossier libre ne prend pas le nom de la vue, sans tenir compte de la casse (AC-8)');

		$this->assertFalse(array_key_exists('purchases', ProofUi::getFolderChoices(new \Collection())), 'la vue n\'est pas un choix de rangement');
		$this->assertTrue(array_key_exists('purchases', ProofUi::getFolderChoices(new \Collection(), hasPurchases: TRUE)), 'contrôle du contrôle : l\'omnibox la propose');

	}

}
?>
