<?php
namespace preaccounting;

/**
 * Une suggestion ne se propose pas à l'indice de confiance 1.
 *
 * Le cas d'origine, sur une structure le 25/09/2026 : une facture TotalEnergies du 20/09 (119,81 €)
 * suggérée contre le prélèvement du 05/03 (117,07 €). Seul le nom du fournisseur concordait, et
 * n'importe lequel de ses prélèvements mensuels tenait dans la tolérance de montant
 * (`SuggestionLib::AMOUNT_DIFFERENCE_MAX`). Sur la copie de production, les suggestions à 1 sont
 * validées 31 fois et rejetées 391 fois.
 *
 * Aucune borne de date n'a été posée à la place : 31 des 32 rapprochements validés dont le mouvement
 * précède la facture de plus de trois mois sont des factures de vente émises après leur paiement
 * (une structure, facturation en juin 2026 de ventes payées en 2025).
 *
 * Le témoin est la même paire, le prélèvement daté du jour : la date concorde, l'indice passe à 2 et
 * la suggestion se crée. Sans lui, l'absence du premier cas ne prouverait pas que le test sait en
 * produire une.
 *
 * Le chemin éprouvé est `calculateForElement()`, celui de la facture qui arrive après le mouvement.
 *
 * Lancement : dev/test package=preaccounting file=SuggestionConfidence
 */
class SuggestionConfidenceTest extends \bank\BankFixtureTest {

	const INVOICING_AMOUNT = 119.81;
	const CASHFLOW_AMOUNT = -117.07;

	public function init(): void {

		parent::init();

		// Les suggestions lisent la structure connectée, dont la base de test ne charge que id et version
		$this->eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(static::STRUCTURE)
			->get();

		\structure\Structure::setConnected($this->eStructure);

	}

	protected function getThirdParty(): \thirdParty\ThirdParty {

		return $this->once('thirdPartyConfidence', function() {

			$eThirdParty = new \thirdParty\ThirdParty([
				'name' => 'Fournisseur mensuel '.uniqid(),
			]);

			\thirdParty\ThirdPartyLib::create($eThirdParty);

			return \thirdParty\ThirdPartyLib::getById($eThirdParty['id']);

		});

	}

	private function createInvoicing(): \invoicing\Invoicing {

		$partnerId = 990000000 + mt_rand(0, 9999999);

		$eInvoicing = new \invoicing\Invoicing([
			'partnerId' => $partnerId,
			'partner' => $this->getPartner(),
			'direction' => \invoicing\Invoicing::IN,
			'profile' => \invoicing\Invoicing::FINAL,
			'number' => 'AI-'.$partnerId,
			'type' => 380,
			'date' => date('Y-m-d'),
			'status' => \invoicing\Invoicing::SYNCHRONIZED,
			'seller' => $this->getThirdParty(),
			'buyer' => new \thirdParty\ThirdParty(),
			'invoice' => new \selling\Invoice(),
			'priceExcludingVat' => self::INVOICING_AMOUNT,
			'priceIncludingVat' => self::INVOICING_AMOUNT,
			'netPriceIncludingVat' => self::INVOICING_AMOUNT,
			'paymentAmount' => NULL,
			'paymentStatus' => NULL,
			'hasVat' => FALSE,
			'vat' => 0.0,
			'pdpStatus' => \invoicing\InvoicingSetting::STATUS_APPROVED,
			'createdAt' => date('Y-m-d H:i:s'),
		]);

		\invoicing\InvoicingLib::create($eInvoicing);

		return $eInvoicing;

	}

	/** Un prélèvement du fournisseur, sans le numéro de la facture, comme en portent les relevés. */
	private function createDebit(string $date): \bank\Cashflow {

		$eCashflow = new \bank\Cashflow([
			'date' => $date,
			'type' => \bank\Cashflow::DEBIT,
			'amount' => self::CASHFLOW_AMOUNT,
			'memo' => 'PRLV SEPA '.$this->getThirdParty()['name'],
			'account' => $this->getBankAccount(),
			'import' => $this->getImport(),
			'status' => \bank\Cashflow::WAITING,
			'cashStatus' => \bank\Cashflow::WAITING,
			'isSuggestionCalculated' => FALSE,
			'isSuggestedMethodEdited' => FALSE,
			'createdAt' => date('Y-m-d H:i:s'),
			'updatedAt' => date('Y-m-d H:i:s'),
		]);

		\bank\Cashflow::model()->insert($eCashflow);

		$eCashflow['cReconciliation'] = new \Collection();
		$eCashflow['cOperationCashflow'] = new \Collection();

		return $eCashflow;

	}

	/** Rend l'indice que la paire obtient, et si la suggestion a été créée depuis la facture. */
	private function suggest(string $cashflowDate): array {

		$eInvoicing = $this->createInvoicing();
		$eCashflow = $this->createDebit($cashflowDate);

		$eInvoicing['amountLeft'] = self::INVOICING_AMOUNT;
		$eInvoicing['cPayment'] = new \Collection();

		[, , $confidence] = SuggestionLib::weightCashflow($eCashflow, $eInvoicing);

		SuggestionLib::calculateForElement($this->eStructure, $eInvoicing);

		$exists = Suggestion::model()
			->whereCashflow($eCashflow)
			->whereInvoicing($eInvoicing)
			->exists();

		return [$confidence, $exists];

	}

	public function testASupplierNameAloneIsNotSuggested(): void {

		[$confidence, $exists] = $this->suggest(date('Y-m-d', strtotime('-199 days')));

		$this->assertEquals(1, $confidence, 'le prélèvement de six mois plus tôt ne concorde que par le nom du fournisseur');
		$this->assertFalse($exists, 'et il n\'est pas suggéré');

		[$confidence, $exists] = $this->suggest(date('Y-m-d'));

		$this->assertEquals(2, $confidence, 'témoin : le même prélèvement daté du jour concorde aussi par la date');
		$this->assertTrue($exists, 'et il est suggéré');

	}

}
?>
