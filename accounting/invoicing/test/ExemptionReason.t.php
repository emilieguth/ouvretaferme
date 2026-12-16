<?php
namespace invoicing;

/**
 * Motif d'exonération de TVA (BT-120 / BT-121) dans la facture émise,
 * UblBuilderLib::getTaxExemptionReasonCode().
 *
 * `VATEX-FR-FRANCHISE` déclare la franchise en base, un régime réservé aux structures non
 * assujetties. Il était pourtant émis pour toute catégorie `E`, y compris chez une structure
 * assujettie qui facture une ligne exonérée au milieu de lignes taxées — le client lisait alors,
 * sur une facture qui porte le numéro de TVA du vendeur, un régime que ce vendeur n'a pas.
 *
 * Le motif de cette ligne tient à l'opération et le produit ne le connaît pas : aucun code VATEX
 * ne le décrit, et BR-E-10 se contentant d'un code ou d'un texte, le texte part seul. Un motif
 * absent se corrige, un motif faux se croit.
 *
 * La décision est vérifiée seule, sans facture ni base : la sortir de la construction du XML est
 * ce qui la rend éprouvable, comme pour getDebitOptionCode() (cf. DebitOption).
 *
 * Lancement : dev/test package=invoicing file=ExemptionReason
 */
class ExemptionReasonTest extends \Test {

	/** Le cas qui a motivé la correction. */
	public function testLiableStructureClaimsNoFranchise(): void {

		$this->assertEquals(
			NULL,
			UblBuilderLib::getTaxExemptionReasonCode('E', hasVat: TRUE),
			'un assujetti n\'est pas en franchise en base : pas de code, le texte suffit'
		);

	}

	/** Le régime qu'il décrit vraiment, et qui ne doit pas disparaître au passage. */
	public function testNonLiableStructureKeepsFranchise(): void {

		$this->assertEquals(
			'VATEX-FR-FRANCHISE',
			UblBuilderLib::getTaxExemptionReasonCode('E', hasVat: FALSE),
			'la structure non assujettie est bien en franchise en base'
		);

	}

	/**
	 * Les autres catégories décrivent l'opération elle-même, pas le régime du vendeur : leur code
	 * vaut donc dans les deux sens.
	 */
	public function testOtherCategoriesDoNotDependOnTheSeller(): void {

		foreach(['G' => 'VATEX-EU-G', 'K' => 'VATEX-EU-IC', 'AE' => 'VATEX-EU-AE', 'O' => 'VATEX-EU-O'] as $vatCode => $reasonCode) {

			foreach([TRUE, FALSE] as $hasVat) {
				$this->assertEquals($reasonCode, UblBuilderLib::getTaxExemptionReasonCode($vatCode, $hasVat), $vatCode.' : code indépendant du régime du vendeur');
			}

		}

	}

	/**
	 * `VATEX-EU-151` code l'exonération de l'article 151 de la directive — missions diplomatiques,
	 * organismes internationaux, forces armées — et non l'export ordinaire, que la norme couvre par
	 * `VATEX-EU-G` (BR-G-10). Il annonçait donc un motif que le vendeur n'invoque pas, sous un
	 * libellé français qui disait, lui, la vérité.
	 */
	public function testExportUsesItsOwnCode(): void {

		$this->assertEquals('VATEX-EU-G', UblBuilderLib::getTaxExemptionReasonCode('G', hasVat: TRUE), 'export hors UE : VATEX-EU-G');

		foreach(['S', 'Z', 'E', 'AE', 'K', 'G', 'O'] as $vatCode) {

			foreach([TRUE, FALSE] as $hasVat) {
				$this->assertTrue(UblBuilderLib::getTaxExemptionReasonCode($vatCode, $hasVat) !== 'VATEX-EU-151', $vatCode.' : l\'article 151 n\'est jamais émis');
			}

		}

	}

	/** Une catégorie taxée n'a aucun motif à déclarer. */
	public function testTaxedCategoriesHaveNoReason(): void {

		foreach(['S', 'Z'] as $vatCode) {
			$this->assertEquals(NULL, UblBuilderLib::getTaxExemptionReasonCode($vatCode, hasVat: TRUE), $vatCode.' : pas de motif');
		}

	}

	/**
	 * La catégorie d'une ligne se ramène au régime du vendeur, UblBuilderLib::resolveVatCode().
	 *
	 * Le forçage valait pour toute catégorie et écrasait donc `K`, `AE` et `G`, que
	 * ItemLib::prepareCreate() pose précisément chez une structure non assujettie qui vend en
	 * intracommunautaire ou à l'export. La facture perdait la catégorie qui la qualifie, et avec
	 * elle le pays de livraison que buildDelivery() n'émet que pour `K` (BR-IC-12).
	 */
	public function testNonLiableStructureKeepsItsOperationCategory(): void {

		foreach(['K', 'AE', 'G', 'O', 'E'] as $vatCode) {
			$this->assertEquals($vatCode, UblBuilderLib::resolveVatCode($vatCode, hasVat: FALSE), $vatCode.' : la catégorie dit l\'opération, pas le régime');
		}

	}

	/** Ce que le forçage doit continuer d'attraper : une catégorie taxée chez un non assujetti. */
	public function testNonLiableStructureNeverEmitsATaxedCategory(): void {

		foreach(['S', 'Z', NULL] as $vatCode) {
			$this->assertEquals('E', UblBuilderLib::resolveVatCode($vatCode, hasVat: FALSE), ($vatCode ?? 'sans code').' : ramené à l\'exonération');
		}

	}

	/** L'assujetti garde ce que porte sa ligne, sauf « Non soumis à la TVA ». */
	public function testLiableStructureKeepsEveryCategory(): void {

		foreach(['S', 'Z', 'E', 'AE', 'K', 'G'] as $vatCode) {
			$this->assertEquals($vatCode, UblBuilderLib::resolveVatCode($vatCode, hasVat: TRUE), $vatCode.' : conservé tel quel');
		}

	}

	/**
	 * Un assujetti n'émet jamais O : la facture porte son numéro de TVA (BR-O-2) et ses autres
	 * catégories (BR-O-11). Rejet de la facture #34497 d'une structure le 30/09/2026.
	 */
	public function testLiableStructureNeverEmitsOutOfScope(): void {

		$this->assertEquals('E', UblBuilderLib::resolveVatCode('O', hasVat: TRUE), 'O ramené à l\'exonération');
		$this->assertEquals('E', UblBuilderLib::resolveVatCode('o', hasVat: TRUE), 'quelle que soit la casse stockée');

	}

	/** Le texte accompagne toujours le code, et tient debout quand il n'y en a pas. */
	public function testEveryReasonCodeIsTranslated(): void {

		foreach(['VATEX-EU-G', 'VATEX-FR-FRANCHISE', 'VATEX-EU-IC', 'VATEX-EU-AE', 'VATEX-EU-O', NULL] as $reasonCode) {
			$this->assertTrue(TranslationUi::getTaxExemptionReason($reasonCode) !== '', ($reasonCode ?? 'sans code').' : BT-120 renseigné');
		}

	}

	/** Le libellé sans code ne doit annoncer aucun régime particulier. */
	public function testReasonWithoutCodeClaimsNoRegime(): void {

		$this->assertTrue(
			mb_stripos(TranslationUi::getTaxExemptionReason(NULL), 'franchise') === FALSE,
			'le motif par défaut ne parle pas de franchise en base'
		);

	}

}
?>
