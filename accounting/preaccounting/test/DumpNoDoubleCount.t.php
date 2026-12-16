<?php
namespace preaccounting;

/**
 * Vérifie le NON-double-comptage invoice ↔ invoicing en précompta (vue engagement/document) :
 * une facture (selling\Invoice) ayant une facture électronique (invoicing) doit être comptabilisée
 * UNIQUEMENT via l'invoicing (FecInvoicingLib), pas via « Ventes facturées » (FecInvoiceLib).
 *
 * Le cas lisait la facture 18470 de la structure 7 et son numéro FA-2026-205, sur juin 2026 : une
 * facture de la copie de production, qu'un rechargement déplace et qu'un essai manuel peut annuler,
 * et une période qui sortirait du dernier exercice avec le temps. Le cas pose désormais sa vente, sa
 * facture et sa facture électronique, et vérifie la même chose sur elles :
 *   - la facture qui porte une invoicing est ABSENTE de InvoiceLib::getForExport (whereInvoicing(NULL))
 *   - l'invoicing est PRÉSENTE dans InvoicingLib::getForExport
 *   - dans le FEC fusionné, le document n'a QUE des lignes d'origine 'invoicing'
 *
 * Une seconde facture, sans facture électronique, sert de témoin : sans elle, une requête qui ne
 * rendrait jamais rien passerait au vert pour la mauvaise raison.
 *
 * Lancement : dev/test package=preaccounting file=DumpNoDoubleCount
 */
class DumpNoDoubleCountTest extends FecFixtureTest {

	/** Les filtres de l'export bornés au jour, le décor datant toutes ses écritures d'aujourd'hui. */
	private function getSearchOfDay(): \Search {

		$search = new \Search();
		$search->set('from', \Clock::date());
		$search->set('to', \Clock::date());

		return $search;

	}

	public function testNoDoubleCount(): void {

		if($this->requireFinancialYear() === FALSE or $this->requirePartner() === FALSE) {
			return;
		}

		$search = $this->getSearchOfDay();

		$eInvoiceWithInvoicing = $this->createInvoice($this->createSaleWithItems([[60.00, 5.5]]));
		$eInvoiceAlone = $this->createInvoice($this->createSaleWithItems([[40.00, 20.0]]));

		$this->createInvoicing($eInvoiceWithInvoicing);

		// 1. L'invoice ayant une invoicing est exclue de la source « Ventes facturées », le témoin non
		$cInvoice = InvoiceLib::getForExport($this->eStructure, $search);

		// `getForExport()` rend une liste sans index : ses clés numérotent le rang, pas l'identifiant, et
		// un `offsetExists()` y répondrait de travers quelle que soit la facture cherchée.
		$ids = array_map(intval(...), $cInvoice->getIds());

		$this->assertFalse(in_array($eInvoiceWithInvoicing['id'], $ids), 'la facture qui porte une facture électronique est exclue de getForExport');
		$this->assertTrue(in_array($eInvoiceAlone['id'], $ids), 'le contrôle sait trouver : la facture sans facture électronique y est');

		// 2. L'invoicing correspondante est bien dans la source invoicing
		$cInvoicing = InvoicingLib::getForExport($search);

		$this->assertTrue(
			$cInvoicing->find(fn($eInvoicing) => $eInvoicing['number'] === $eInvoiceWithInvoicing['number'])->notEmpty(),
			'la facture électronique '.$eInvoiceWithInvoicing['number'].' est dans getForExport'
		);

		// 3. Dans le FEC fusionné, le document n'existe QUE via l'invoicing
		$cAccount = $this->getAccounts();

		[$fecInvoice, ]   = new FecInvoiceLib($cAccount, eStructure: $this->eStructure, search: $search)->generate();
		[$fecInvoicing, ] = new FecInvoicingLib($cAccount, search: $search)->generate();

		$origins = fn(string $document) => array_keys(array_column(
			array_filter(
				array_merge($fecInvoice, $fecInvoicing),
				fn($line) => $line[FecLib::FEC_COLUMN_DOCUMENT] === $document
			),
			FecLib::EXTRA_FEC_COLUMN_ORIGIN,
			FecLib::EXTRA_FEC_COLUMN_ORIGIN
		));

		$this->assertEquals(['invoicing'], $origins($eInvoiceWithInvoicing['number']), 'le document facturé électroniquement ne vient que de la source invoicing');
		$this->assertEquals(['invoice'], $origins($eInvoiceAlone['number']), 'le témoin, lui, ne vient que de la source invoice');

	}

}
?>
