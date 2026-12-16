<?php
namespace proof;

/**
 * La période d'achat que disent les Factur-X rattachés à un groupe d'écritures (`ReadLib::getPeriodByHash()`), que la
 * clôture reprend sur une ligne de report saisie. Seul un Factur-X en donne une ; ses lignes l'emportent sur la facture
 * quand elles n'en disent qu'une ; des justificatifs discordants n'en donnent aucune ; une facture électronique reçue
 * se reporte elle-même.
 *
 * Les PDF sont déposés comme la page les dépose, et l'outil Factur-X est simulé : chaque contenu déposé rend le XML
 * que le cas lui donne, aucun appel à `node` ne part, sauf pour le délai de lecture, éprouvé sur un vrai Factur-X.
 *
 * Lancement : dev/test package=proof file=ReadPeriod
 */
class ReadPeriodTest extends ProofFixtureTest {

	const PERIOD = ['20261101', '20270131'];
	const PERIOD_READ = ['2026-11-01', '2027-01-31'];

	/** Le XML que rend l'outil Factur-X simulé, par contenu de PDF. */
	private array $xmls = [];

	public function setUp(): void {

		parent::setUp();

		$this->xmls = [];

	}

	public function testTheInvoicePeriodIsRead(): void {

		$hash = $this->createPurchaseGroup(120.0);
		$this->attach($hash, $this->getCii(self::PERIOD, [NULL, NULL]));

		$this->assertEquals(self::PERIOD_READ, $this->getPeriod($hash), 'la période de la facture (BG-14), aucune ligne n\'en portant');

	}

	public function testASingleLinePeriodPrevails(): void {

		$hash = $this->createPurchaseGroup(120.0);
		$this->attach($hash, $this->getCii(self::PERIOD, [['20261201', '20271130'], ['20261201', '20271130']]));

		$this->assertEquals(['2026-12-01', '2027-11-30'], $this->getPeriod($hash), 'les lignes disent une seule période (BG-26), qui l\'emporte sur celle de la facture');

		$hash = $this->createPurchaseGroup(120.0);
		$this->attach($hash, $this->getCii(NULL, [['20261201', '20271130'], ['20261201', '20271130']]));

		$this->assertEquals(['2026-12-01', '2027-11-30'], $this->getPeriod($hash), 'et la donne sans période de facture');

		$hash = $this->createPurchaseGroup(120.0);
		$this->attach($hash, $this->getCii(self::PERIOD, [self::PERIOD, NULL]));

		$this->assertEquals(self::PERIOD_READ, $this->getPeriod($hash), 'une ligne sans période prend celle de la facture');

	}

	public function testSeveralLinePeriods(): void {

		$hash = $this->createPurchaseGroup(120.0);
		$this->attach($hash, $this->getCii(self::PERIOD, [['20261201', '20271130'], ['20270101', '20271231']]));

		$this->assertEquals(self::PERIOD_READ, $this->getPeriod($hash), 'des lignes de périodes différentes : celle de la facture');

		$hash = $this->createPurchaseGroup(120.0);
		$this->attach($hash, $this->getCii(NULL, [['20261201', '20271130'], ['20270101', '20271231']]));

		$this->assertEquals(NULL, $this->getPeriod($hash), 'sans période de facture, aucune');

		$hash = $this->createPurchaseGroup(120.0);
		$this->attach($hash, $this->getCii(['20261201', '20271130'], [NULL, ['20270101', '20271231']]));

		$this->assertEquals(['2026-12-01', '2027-11-30'], $this->getPeriod($hash), 'une ligne sans période prend celle de la facture, qui diffère de l\'autre ligne : celle de la facture');

	}

	public function testOnlyAFacturxGivesAPeriod(): void {

		$hash = $this->createPurchaseGroup(120.0);
		$this->attach($hash, NULL);

		$this->assertEquals(NULL, $this->getPeriod($hash), 'un PDF simple');

		$hash = $this->createPurchaseGroup(120.0);
		$this->attach($hash, $this->getCii(NULL, [NULL]));

		$this->assertEquals(NULL, $this->getPeriod($hash), 'un Factur-X sans période');

		$hash = $this->createPurchaseGroup(120.0);
		$this->assertTrue($this->attachOperation($this->depositOk(self::getImage('jpeg'), 'ticket.jpg'), $hash)->ok(), 'contrôle du décor : une photo rattachée');

		$this->assertEquals(NULL, ReadLib::getPeriodByHash($hash, fn(string $pdf) => $this->getCii(self::PERIOD, [])), 'une photo, que l\'outil Factur-X ne lit pas');

		$hash = $this->createPurchaseGroup(120.0);
		$this->attach($hash, $this->getCii(self::PERIOD, []));

		$this->assertEquals(NULL, ReadLib::getPeriodByHash($hash, fn(string $pdf) => throw new \Exception('outil Factur-X en échec')), 'un outil Factur-X en échec');
		$this->assertEquals(self::PERIOD_READ, $this->getPeriod($hash), 'le témoin : le même PDF lu');

		$this->assertEquals(NULL, $this->getPeriod($this->createPurchaseGroup(120.0)), 'un groupe sans justificatif');

	}

	public function testAProofOfTheCashflowOrCashGivesAPeriod(): void {

		// Rattaché à l'opération bancaire dont le groupe est issu
		$hash = $this->createPurchaseGroup(120.0);
		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -120.0, 'Achat du décor des périodes');
		$this->linkCashflow($eCashflow, $hash);
		$this->attachSource($eCashflow, $this->getCii(self::PERIOD, []));

		$this->assertEquals(self::PERIOD_READ, $this->getPeriod($hash), 'un Factur-X rattaché à l\'opération bancaire du groupe');

		// Rattaché à l'opération bancaire que rapproche la ligne de caisse versée en comptabilité
		$hash = $this->createPurchaseGroup(120.0);
		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -120.0, 'Achat du décor des périodes');

		// Par le modèle : seul compte ici le lien du rapprochement vers le groupe, que le versement de la
		// caisse en comptabilité pose, et non le parcours du rapprochement.
		$eReconciliation = new \bank\Reconciliation([
			'cashflow' => $eCashflow,
			'source' => \bank\Reconciliation::CASH,
			'amount' => -120.0,
			'paidAt' => $eCashflow['date'],
			'accountingHash' => $hash,
		]);

		\bank\Reconciliation::model()->insert($eReconciliation);

		$this->attachSource($eCashflow, $this->getCii(self::PERIOD, []));

		$this->assertEquals(self::PERIOD_READ, $this->getPeriod($hash), 'un Factur-X rattaché à l\'opération bancaire que rapproche la ligne de caisse');

		// Rattaché à la ligne de caisse dont le groupe est issu
		$hash = $this->createPurchaseGroup(120.0);
		$eCash = $this->createCashForProof($this->createRegisterOpen(200.0), \cash\Cash::BUY_MANUAL, 120.0);
		$this->linkCash($eCash, $hash);
		$this->attachSource($eCash, $this->getCii(self::PERIOD, []));

		$this->assertEquals(self::PERIOD_READ, $this->getPeriod($hash), 'un Factur-X rattaché à la ligne de caisse du groupe');

		$this->attachSource($eCash, $this->getCii(['20261201', '20271130'], []));

		$this->assertEquals(NULL, $this->getPeriod($hash), 'avec un second Factur-X d\'une autre période sur la ligne de caisse : aucune');

	}

	public function testABoundedReadGivesNoPeriod(): void {

		$hash = $this->createPurchaseGroup(120.0);
		$pdf = \invoicing\FacturxLib::embed(\invoicing\FacturxReadTest::getPdf(), $this->getCii(self::PERIOD, []), 'FX-1', 'Fournisseur du décor');
		$this->attachPdf($hash, $pdf);

		$this->assertEquals(self::PERIOD_READ, ReadLib::getPeriodByHash($hash), 'contrôle du décor : le Factur-X lu par node, dans le délai de la clôture');

		$started = hrtime(TRUE);
		$period = ReadLib::getPeriodByHash($hash, fn(string $pdf) => \invoicing\FacturxLib::read($pdf, 0.01));
		$milliseconds = (hrtime(TRUE) - $started) / 1000000;

		$this->assertEquals(NULL, $period, 'une lecture qui dépasse son délai ne donne pas de période, sans lever');
		$this->assertTrue($milliseconds < 1000, 'node arrêté au délai, et non au bout de sa lecture ('.round($milliseconds).' ms)');

	}

	public function testSeveralProofs(): void {

		$hash = $this->createPurchaseGroup(120.0);
		$this->attach($hash, $this->getCii(self::PERIOD, []));
		$this->attach($hash, $this->getCii(self::PERIOD, []));
		$this->attach($hash, NULL);

		$this->assertEquals(self::PERIOD_READ, $this->getPeriod($hash), 'deux Factur-X de la même période, et un PDF simple qui n\'en dit rien');

		$hash = $this->createPurchaseGroup(120.0);
		$this->attach($hash, $this->getCii(self::PERIOD, []));
		$this->attach($hash, $this->getCii(['20261201', '20271130'], []));

		$this->assertEquals(NULL, $this->getPeriod($hash), 'deux Factur-X de périodes différentes : aucune');

	}

	public function testAReceivedInvoiceIsLeftOut(): void {

		// Le justificatif qui porte la facture reçue ne compte pas
		$hash = $this->createPurchaseGroup(120.0);
		$eProof = $this->attach($hash, $this->getCii(self::PERIOD, []));

		$this->assertEquals(self::PERIOD_READ, $this->getPeriod($hash), 'contrôle du décor : la période lue avant le lien');

		// Sans `build()` : la facture reçue se lie par le rapprochement (`MatchLib::match()`), qui n'est pas le cas éprouvé
		Proof::model()->update($eProof, ['invoicing' => $this->createInvoicingReceived(\journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE), 120.0)]);

		$this->assertEquals(NULL, $this->getPeriod($hash), 'le justificatif d\'une facture reçue ne donne pas sa période');

		// Le groupe issu d'une facture reçue n'en prend aucune
		$hash = $this->createPurchaseGroup(120.0);
		$this->attach($hash, $this->getCii(self::PERIOD, []));
		$this->createInvoicingReceived($hash, 120.0);

		$this->assertEquals(NULL, $this->getPeriod($hash), 'le groupe d\'une facture reçue, qui se reporte elle-même');

	}

	public function testAnErasedOrDeletedProofIsLeftOut(): void {

		$hash = $this->createPurchaseGroup(120.0);
		$eProof = $this->attach($hash, $this->getCii(self::PERIOD, []));

		// Sans `FileLib` : l'effacement passe par la conservation, que le cas ne date pas ; seul compte le fichier parti
		File::model()->whereProof($eProof)->update(['hash' => NULL]);

		$this->assertEquals(NULL, $this->getPeriod($hash), 'un fichier effacé');

		$hash = $this->createPurchaseGroup(120.0);
		$eProof = $this->attach($hash, $this->getCii(self::PERIOD, []));

		// Sans `ProofLib::delete()` : il détache aussi le justificatif, et le cas veut le rattachement resté
		Proof::model()->update($eProof, ['status' => Proof::DELETED]);

		$this->assertEquals(NULL, $this->getPeriod($hash), 'un justificatif supprimé');

	}

	private function getPeriod(string $hash): ?array {

		return ReadLib::getPeriodByHash($hash, fn(string $pdf) => $this->xmls[$pdf] ?? NULL);

	}

	/** Un PDF déposé et rattaché au groupe, que l'outil Factur-X simulé lit en `$xml`, ou en PDF simple. */
	private function attach(string $hash, ?string $xml): Proof {

		$pdf = self::getPdf();
		$this->xmls[$pdf] = $xml;

		$eProof = $this->depositOk($pdf, 'facture.pdf');

		if($this->attachOperation($eProof, $hash)->ko()) {
			throw new \Exception('rattachement refusé');
		}

		return $eProof;

	}

	/** Un PDF déposé et rattaché à l'opération bancaire ou à la ligne de caisse, que l'outil Factur-X simulé lit en `$xml`. */
	private function attachSource(\bank\Cashflow|\cash\Cash $eSource, string $xml): Proof {

		$pdf = self::getPdf();
		$this->xmls[$pdf] = $xml;

		$eProof = $this->depositOk($pdf, 'facture.pdf');

		$fw = match($eSource::class) {
			\bank\Cashflow::class => $this->attachCashflow($eProof, $eSource),
			\cash\Cash::class => $this->attachCash($eProof, $eSource),
		};

		if($fw->ko()) {
			throw new \Exception('rattachement refusé');
		}

		return $eProof;

	}

	/** Un Factur-X réel déposé et rattaché au groupe, que lit `node`. */
	private function attachPdf(string $hash, string $pdf): Proof {

		$eProof = $this->depositOk($pdf, 'facture.pdf');

		if($this->attachOperation($eProof, $hash)->ko()) {
			throw new \Exception('rattachement refusé');
		}

		return $eProof;

	}

	/** Une facture d'achat CII, sa période et celle de chaque ligne en AAAAMMJJ, ou `NULL` sans elle. */
	private function getCii(?array $period, array $periodsLine): string {

		$getPeriod = fn(?array $period) => ($period === NULL) ? '' : '<ram:BillingSpecifiedPeriod><ram:StartDateTime><udt:DateTimeString format="102">'.$period[0].'</udt:DateTimeString></ram:StartDateTime><ram:EndDateTime><udt:DateTimeString format="102">'.$period[1].'</udt:DateTimeString></ram:EndDateTime></ram:BillingSpecifiedPeriod>';

		$lines = '';

		foreach($periodsLine as $position => $periodLine) {
			$lines .= '<ram:IncludedSupplyChainTradeLineItem><ram:AssociatedDocumentLineDocument><ram:LineID>'.($position + 1).'</ram:LineID></ram:AssociatedDocumentLineDocument><ram:SpecifiedLineTradeSettlement>'.$getPeriod($periodLine).'</ram:SpecifiedLineTradeSettlement></ram:IncludedSupplyChainTradeLineItem>';
		}

		return '<?xml version="1.0" encoding="UTF-8"?>
<rsm:CrossIndustryInvoice xmlns:rsm="'.\invoicing\CiiReadLib::RSM.'" xmlns:ram="'.\invoicing\CiiReadLib::RAM.'" xmlns:udt="'.\invoicing\CiiReadLib::UDT.'">
	<rsm:ExchangedDocument><ram:ID>FX-'.mt_rand(1, 999999).'</ram:ID><ram:TypeCode>380</ram:TypeCode></rsm:ExchangedDocument>
	<rsm:SupplyChainTradeTransaction>'.$lines.'
		<ram:ApplicableHeaderTradeSettlement>'.$getPeriod($period).'<ram:SpecifiedTradeSettlementHeaderMonetarySummation><ram:GrandTotalAmount>120.00</ram:GrandTotalAmount></ram:SpecifiedTradeSettlementHeaderMonetarySummation></ram:ApplicableHeaderTradeSettlement>
	</rsm:SupplyChainTradeTransaction>
</rsm:CrossIndustryInvoice>';

	}

}
?>
