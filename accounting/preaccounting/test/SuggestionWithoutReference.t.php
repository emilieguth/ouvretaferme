<?php
namespace preaccounting;

/**
 * Sans tiers ni référence, une suggestion ne se crée que sur un montant exact au centime.
 *
 * La garde de `SuggestionLib::createSuggestion()` comparait un `&` binaire à FALSE, ce qu'un entier
 * n'est jamais : elle ne s'appliquait pas. Le montant exact se comparait aussi en égalité stricte de
 * flottants, entre un mouvement et un reste qui porte le signe de son document. Relevé le 23/10/2026.
 * L'indice de confiance (`SuggestionLib::computeConfidence()`) lit le même montant exact.
 *
 * Le témoin est le même couple au montant exact : l'absence du premier cas ne prouverait pas que le
 * test sait en produire un.
 *
 * Lancement : dev/test package=preaccounting file=SuggestionWithoutReference
 */
class SuggestionWithoutReferenceTest extends \bank\BankFixtureTest {

	const AMOUNT = 84.20;

	public function testAmountIsExactToTheCent(): void {

		$this->assertTrue(SuggestionLib::isExactAmount(0.1 + 0.2, 0.3), 'deux flottants égaux au centime');
		$this->assertTrue(SuggestionLib::isExactAmount(-self::AMOUNT, self::AMOUNT), 'un débit face au reste positif d\'une facture');
		$this->assertFalse(SuggestionLib::isExactAmount(-self::AMOUNT, self::AMOUNT + 0.03), 'trois centimes d\'écart');
		$this->assertFalse(SuggestionLib::isExactAmount(-self::AMOUNT, NULL), 'un règlement sans montant');

	}

	public function testConfidenceCountsAnAmountExactToTheCent(): void {

		$this->assertEquals(1, SuggestionLib::computeConfidence(new \Set(Suggestion::AMOUNT), 0.1 + 0.2, 0.3), 'le montant exact au centime compte, même quand deux flottants diffèrent d\'un ulp');
		$this->assertEquals(0, SuggestionLib::computeConfidence(new \Set(Suggestion::AMOUNT), self::AMOUNT, self::AMOUNT + 0.03), 'témoin : trois centimes d\'écart ne comptent pas');
		$this->assertEquals(4, SuggestionLib::computeConfidence(new \Set(Suggestion::THIRD_PARTY | Suggestion::REFERENCE | Suggestion::AMOUNT), 0.1 + 0.2, 0.3), 'tiers, référence et montant exact au centime donnent la confiance pleine');

	}

	public function testNoSuggestionWithoutThirdPartyReferenceNorExactAmount(): void {

		$eInvoicing = $this->createInvoicing();
		$eCashflow = $this->createDebit();

		SuggestionLib::createSuggestion($this->getSuggestion($eCashflow, $eInvoicing), SuggestionLib::isExactAmount($eCashflow['amount'], self::AMOUNT + 0.03));

		$this->assertFalse(Suggestion::model()->whereCashflow($eCashflow)->whereInvoicing($eInvoicing)->exists(), 'ni tiers, ni référence, et trois centimes d\'écart : rien n\'est suggéré');

		SuggestionLib::createSuggestion($this->getSuggestion($eCashflow, $eInvoicing), SuggestionLib::isExactAmount($eCashflow['amount'], self::AMOUNT));

		$this->assertTrue(Suggestion::model()->whereCashflow($eCashflow)->whereInvoicing($eInvoicing)->exists(), 'témoin : le même couple, au centime et sans signe, est suggéré');

	}

	// Pas de build() : une suggestion n'a pas de formulaire, le produit la compose lui aussi avant createSuggestion()
	private function getSuggestion(\bank\Cashflow $eCashflow, \invoicing\Invoicing $eInvoicing): Suggestion {

		return new Suggestion([
			'cashflow' => $eCashflow,
			'invoicing' => $eInvoicing,
			'invoice' => new \selling\Invoice(),
			'payment' => new \payment\Payment(),
			'paymentMethod' => new \payment\Method(),
			'reason' => new \Set(Suggestion::AMOUNT | Suggestion::DATE),
			'weight' => 180,
			'confidence' => 2,
			'source' => Suggestion::INVOICING,
			'status' => Suggestion::WAITING,
		]);

	}

	// Pas de build() : le décor pose une facture reçue synchronisée, que seule la plateforme agréée écrit
	private function createInvoicing(): \invoicing\Invoicing {

		$partnerId = 990000000 + mt_rand(0, 9999999);

		$eInvoicing = new \invoicing\Invoicing([
			'partnerId' => $partnerId,
			'partner' => $this->getPartner(),
			'direction' => \invoicing\Invoicing::IN,
			'profile' => \invoicing\Invoicing::FINAL,
			'number' => 'AI-'.$partnerId,
			'type' => 380,
			'date' => \Clock::date(),
			'status' => \invoicing\Invoicing::SYNCHRONIZED,
			'seller' => new \thirdParty\ThirdParty(),
			'buyer' => new \thirdParty\ThirdParty(),
			'invoice' => new \selling\Invoice(),
			'priceExcludingVat' => self::AMOUNT,
			'priceIncludingVat' => self::AMOUNT,
			'netPriceIncludingVat' => self::AMOUNT,
			'paymentAmount' => NULL,
			'paymentStatus' => NULL,
			'hasVat' => FALSE,
			'vat' => 0.0,
			'pdpStatus' => \invoicing\InvoicingSetting::STATUS_APPROVED,
			'createdAt' => \Clock::datetime(),
		]);

		\invoicing\InvoicingLib::create($eInvoicing);

		return $eInvoicing;

	}

	// Pas de build() : une opération bancaire vient d'un relevé importé, sans formulaire
	private function createDebit(): \bank\Cashflow {

		$eCashflow = new \bank\Cashflow([
			'date' => \Clock::date(),
			'type' => \bank\Cashflow::DEBIT,
			'amount' => -self::AMOUNT,
			'memo' => 'PRLV SEPA SANS NOM',
			'import' => $this->getImport(),
			'status' => \bank\Cashflow::WAITING,
			'cashStatus' => \bank\Cashflow::WAITING,
			'isSuggestionCalculated' => FALSE,
			'isSuggestedMethodEdited' => FALSE,
			'createdAt' => \Clock::datetime(),
			'updatedAt' => \Clock::datetime(),
		]);

		\bank\Cashflow::model()->insert($eCashflow);

		return $eCashflow;

	}

}
?>
