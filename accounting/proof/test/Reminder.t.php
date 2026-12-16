<?php
namespace proof;

/**
 * La relance d'un fournisseur (chantier pieces-justificatives, lot relance-fournisseur) :
 * - la lecture la dit charge, au nom du fournisseur qui réclame, avec le numéro de la facture relancée, le
 *   total demandé et la date de la relance, sans échéance, TVA ni reste à régler, et la laisse autre
 *   document au moindre doute ;
 * - elle se propose contre le virement qui la solde, au total demandé ;
 * - aucune écriture ne s'en tire : ni saisie, ni reprise dans la saisie du virement, ni demande de
 *   remboursement de TVA ;
 * - elle n'est pas le doublon de la facture qu'elle réclame, ni la facture le sien, malgré le même numéro.
 *
 * Le cas du lot, relevé en dev et recopié en décor sous des noms et des numéros fictifs : une relance du
 * 10/04/2026 qui réclame une facture du 13/02/2026 de 46,20 €, plus 40,00 € de frais, soit 86,20 €, réglée
 * par un virement du 20/04/2026.
 *
 * Ce que la lecture rend et écrit s'éprouve avec elle, dans ses cas fermés : aucun cas d'ici ne lit une
 * pièce. Le décor vit dans la transaction du test.
 *
 * Lancement : dev/test package=proof file=Reminder
 */
class ReminderTest extends ProofFixtureTest {

	const DATE = '2026-06-15 10:00:00';

	const DATE_INVOICE = '2026-02-13';

	const DATE_REMINDER = '2026-04-10';

	const DATE_TRANSFER = '2026-04-20';

	const NUMBER = 'FE-TEST-4867';

	const SELLER = 'Graines du Décor';

	const SIREN = '000000042';

	public function setUp(): void {

		parent::setUp();

		$this->setClock(self::DATE);
		$this->connectAuthor();

	}

	/**
	 * Une relance porte le numéro de la facture qu'elle réclame : ni l'une ni l'autre ne se dit doublon par
	 * ce numéro, dans un sens comme dans l'autre, pas plus que deux rappels successifs de la même facture. Le
	 * même document déposé deux fois l'est, par la même date et le même montant.
	 */
	public function testTheInvoiceIsNotADuplicate(): void {

		// La facture n'a ni date ni montant, qui ne contredisent alors rien (`MatchLib::whereNoOtherDateNorAmount()`) :
		// seul le numéro de la relance, qui ne compte pas, l'écarte de la facture
		$eProofInvoice = $this->writeProof(Proof::INVOICE, NULL, NULL);
		$eProofReminder = $this->writeProof(Proof::REMINDER, self::DATE_REMINDER, 86.2);

		$this->assertTrue($eProofReminder['duplicateOf']->empty(), 'la relance n\'est pas le doublon de la facture qu\'elle réclame');

		$eProofReminderAgain = $this->writeProof(Proof::REMINDER, self::DATE_REMINDER, 86.2);

		$this->assertEquals($eProofReminder['id'], $eProofReminderAgain['duplicateOf']['id'], 'la même relance déposée deux fois l\'est');

		$eProofReminderSecond = $this->writeProof(Proof::REMINDER, '2026-05-12', 126.2);

		$this->assertTrue($eProofReminderSecond['duplicateOf']->empty(), 'un second rappel de la même facture ne l\'est pas');

		$eProofInvoiceAgain = $this->writeProof(Proof::INVOICE, '2026-07-01', 46.2);

		$this->assertEquals($eProofInvoice['id'], $eProofInvoiceAgain['duplicateOf']['id'], 'contrôle du décor : entre deux factures, le même numéro suffit quand l\'une n\'a ni date ni montant');

		$this->assertTrue($this->reload($eProofInvoice)['duplicateOf']->empty(), 'la facture reste sans doublon');

	}

	/**
	 * Dans l'autre sens : une facture déposée après sa relance n'en est pas le doublon. La relance n'a ni date
	 * ni montant, qui ne contredisent alors rien (`MatchLib::whereNoOtherDateNorAmount()`) : seule sa nature
	 * l'écarte du même numéro.
	 */
	public function testTheInvoiceAfterItsReminderIsNotADuplicate(): void {

		$this->writeProof(Proof::REMINDER, NULL, NULL);
		$eProofInvoice = $this->writeProof(Proof::INVOICE, self::DATE_INVOICE, 46.2);

		$this->assertTrue($eProofInvoice['duplicateOf']->empty(), 'la facture n\'est pas le doublon de sa relance');

	}

	/** Rattachée au virement qui la règle, elle ne remplit pas la saisie de l'opération bancaire, frais compris. */
	public function testTheTransferTakesNothingFromIt(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$amount = $this->getAmount();

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$amount, 'VIR SEPA '.mb_strtoupper(self::SELLER), self::DATE_TRANSFER);

		$eProof = $this->writeProof(Proof::REMINDER, self::DATE_REMINDER, $amount);

		$this->attachCashflow($eProof, $eCashflow)->validate();

		$prepare = fn() => WritingLib::prepareCashflow($eCashflow, new \Collection([$eCashflow]), $amount, TRUE, \financialYear\FinancialYearLib::getByDate($eCashflow['date']));

		$this->assertTrue($prepare() === NULL, 'la saisie du virement ne reprend rien de la relance');

		$eProof['nature'] = Proof::INVOICE;
		ProofLib::update($eProof, ['nature']);

		$this->assertTrue($prepare() !== NULL, 'contrôle du décor : la même pièce en facture se reprend');

	}

	/**
	 * Un justificatif lu, ses valeurs écrites par `ProofLib::update()`, le chemin d'une lecture. Sans
	 * `build()`, qui vérifierait les valeurs postées d'une correction : le cas pose exactement la nature, le
	 * nom, le numéro, la date et le montant dont il éprouve la comparaison.
	 */
	private function writeProof(string $nature, ?string $date, ?float $amount): Proof {

		$eProof = $this->depositOk();

		$eProof['reading'] = Proof::READ;
		$eProof['nature'] = $nature;
		$eProof['direction'] = Proof::IN;
		$eProof['thirdPartyName'] = self::SELLER;
		$eProof['number'] = self::NUMBER;
		$eProof['amount'] = $amount;
		$eProof['date'] = $date;
		$eProof['currency'] = 'EUR';

		ProofLib::update($eProof, ['reading', 'nature', 'direction', 'thirdPartyName', 'number', 'amount', 'date', 'currency']);

		return $this->reload($eProof);

	}

	/** Un montant qu'aucune opération de la structure ne porte, au signe près. */
	private function getAmount(): float {

		do {
			$amount = random_int(10000, 99999) / 100;
		} while(\bank\Cashflow::model()->whereAmount('IN', [$amount, -$amount])->exists());

		return $amount;

	}

}
?>
