<?php
namespace proof;

/**
 * Le paiement d'impôt (chantier pieces-justificatives, lot paiement-impot) :
 * - la lecture le dit charge, au nom de l'administration fiscale, sans SIREN, sans TVA ni reste à régler,
 *   avec la date du prélèvement en échéance et la référence de la déclaration en numéro, et le laisse
 *   autre document au moindre doute ;
 * - il se propose contre le prélèvement qui le règle, que la fenêtre de son échéance atteint ;
 * - deux paiements de la même déclaration, d'une année à l'autre, ne sont pas des doublons ;
 * - aucune écriture ne s'en tire : ni saisie, ni demande de remboursement de TVA.
 *
 * Le cas réel du lot, relevé en dev sur la structure 7 et recopié en décor : un certificat de prise en
 * compte du paiement de TVA du 17/03/2026, 502,00 €, déclaration 3517BCA12A, prélevé « à compter du
 * 05/05/2026 », face au prélèvement « PRELEVEMENT B2B DGFIP TVA-052026-3517BCA12A ».
 *
 * Ce que la lecture rend et écrit s'éprouve avec elle, dans ses cas fermés : aucun cas d'ici ne lit une
 * pièce. Le décor vit dans la transaction du test.
 *
 * Lancement : dev/test package=proof file=TaxPayment
 */
class TaxPaymentTest extends ProofFixtureTest {

	const DATE = '2026-06-15 10:00:00';

	const DATE_PROOF = '2026-03-17';

	const DATE_DUE = '2026-05-05';

	const NUMBER = '3517BCA12A';

	public function setUp(): void {

		parent::setUp();

		$this->setClock(self::DATE);
		$this->connectAuthor();

	}

	/**
	 * La référence de la déclaration est un code de formulaire, le même chaque année : deux paiements de la
	 * même déclaration ne se disent doublons que par la même date et le même montant.
	 */
	public function testTheSameDeclarationIsNotADuplicate(): void {

		$eProofFirst = $this->writeTaxPayment(self::DATE_PROOF, 502.0);
		$eProofNextYear = $this->writeTaxPayment('2026-05-02', 615.0);
		$eProofAgain = $this->writeTaxPayment(self::DATE_PROOF, 502.0);

		$this->assertTrue($eProofNextYear['duplicateOf']->empty(), 'la même déclaration, à une autre date et pour un autre montant, n\'est pas un doublon');
		$this->assertEquals($eProofFirst['id'], $eProofAgain['duplicateOf']['id'], 'le même certificat déposé deux fois l\'est');

		// Sans date ni montant, un paiement d'impôt ne contredit pas la facture qui suit
		// (`MatchLib::whereNoOtherDateNorAmount()`) : seule sa nature l'écarte du même numéro
		$this->writeTaxPayment(NULL, NULL);

		$eProofInvoice = $this->writeTaxPayment('2026-07-01', 615.0, Proof::INVOICE);

		$this->assertTrue($eProofInvoice['duplicateOf']->empty(), 'en face d\'un paiement d\'impôt, une autre nature ne se dit pas doublon par le même numéro');

		$eProofInvoiceAgain = $this->writeTaxPayment('2026-07-01', 615.0, Proof::INVOICE);

		$this->assertEquals($eProofInvoice['id'], $eProofInvoiceAgain['duplicateOf']['id'], 'contrôle du décor : entre deux factures, le même numéro à la même date et au même montant suffit');

		$eProofLater = $this->writeTaxPayment('2026-09-01', 840.0);

		$this->assertTrue($eProofLater['duplicateOf']->empty(), 'ni un paiement d\'impôt déposé après une facture du même numéro');

		$eProofInvoiceOther = $this->writeTaxPayment('2026-09-01', 840.0, Proof::INVOICE, 'F-2026-77');

		$this->assertEquals($eProofLater['id'], $eProofInvoiceOther['duplicateOf']['id'], 'une facture d\'un autre numéro, à la date et au montant d\'un paiement d\'impôt, en est le doublon');

		$eProofInvoiceBefore = $this->writeTaxPayment('2026-10-01', 950.0, Proof::INVOICE, 'F-2026-78');
		$eProofTaxAfter = $this->writeTaxPayment('2026-10-01', 950.0);

		$this->assertEquals($eProofInvoiceBefore['id'], $eProofTaxAfter['duplicateOf']['id'], 'et dans l\'autre sens');

	}

	/**
	 * Un paiement d'impôt lu, ses valeurs écrites par `ProofLib::update()`, le chemin d'une lecture. Sans
	 * `build()`, qui vérifierait les valeurs postées d'une correction : le cas pose exactement le nom, le
	 * numéro, la date et le montant dont il éprouve la comparaison.
	 */
	private function writeTaxPayment(?string $date, ?float $amount, string $nature = Proof::TAX_PAYMENT, string $number = self::NUMBER): Proof {

		$eProof = $this->depositOk();

		$eProof['reading'] = Proof::READ;
		$eProof['nature'] = $nature;
		$eProof['direction'] = Proof::IN;
		$eProof['thirdPartyName'] = ReadLib::TAX_AUTHORITY;
		$eProof['number'] = $number;
		$eProof['amount'] = $amount;
		$eProof['date'] = $date;
		$eProof['currency'] = 'EUR';

		ProofLib::update($eProof, ['reading', 'nature', 'direction', 'thirdPartyName', 'number', 'amount', 'date', 'currency']);

		return $this->reload($eProof);

	}

}
?>
