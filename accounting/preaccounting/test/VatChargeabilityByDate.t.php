<?php
namespace preaccounting;

/**
 * L'exigibilité de la TVA des ventes lue à la date du document, et non au réglage du jour.
 *
 * Le réglage `vatChargeability` a un historique (`structureConfigurationHistory`), écrit à chaque
 * changement depuis une valeur déjà posée, et chaque entrée porte la valeur nouvelle. Jusqu'au
 * 18/10/2026, l'export lisait le réglage du jour : une structure passée de l'encaissement aux débits
 * réécrivait ses ventes d'avant le changement comme si leur TVA était due dès la facture, et le
 * règlement d'une vente d'avant ne soldait plus le compte d'attente (44588) que sa pièce avait crédité.
 *
 * La lecture : l'historique l'emporte sur le réglage, dans l'ordre des dates d'effet ; avant la première
 * entrée vaut l'autre valeur, celle qu'elle a remplacée ; sans historique, le réglage du jour.
 *
 * Lancement : dev/test package=preaccounting file=VatChargeabilityByDate
 */
class VatChargeabilityByDateTest extends FecFixtureTest {

	private const ITEMS_VAT = [[120.00, 20.0]];
	private const ITEMS_NO_VAT = [[120.00, 0.0]];

	/** Une structure passée de l'encaissement aux débits au 1er juillet. */
	public function testHistoryIsReadAtTheDate(): void {

		$this->setVatChargeability(\structure\Configuration::DEBIT);
		$this->addHistory('2026-07-01', \structure\Configuration::DEBIT);

		$this->assertEquals(
			['2026-06-30' => \structure\Configuration::CASH, '2026-07-01' => \structure\Configuration::DEBIT, '2026-12-31' => \structure\Configuration::DEBIT],
			$this->read(['2026-06-30', '2026-07-01', '2026-12-31']),
			'passée aux débits au 1er juillet : l\'encaissement avant, les débits à partir du jour d\'effet'
		);

	}

	/** Le changement inverse : des débits à l'encaissement. */
	public function testHistoryIsReadTheOtherWay(): void {

		$this->setVatChargeability(\structure\Configuration::CASH);
		$this->addHistory('2026-07-01', \structure\Configuration::CASH);

		$this->assertEquals(
			['2026-06-30' => \structure\Configuration::DEBIT, '2026-07-01' => \structure\Configuration::CASH],
			$this->read(['2026-06-30', '2026-07-01']),
			'passée à l\'encaissement au 1er juillet : les débits avant'
		);

	}

	/** Sans historique, le réglage du jour vaut pour toutes les dates. */
	public function testWithoutHistoryTheSettingHolds(): void {

		$this->setVatChargeability(\structure\Configuration::DEBIT);

		$this->assertEquals(
			['2020-01-01' => \structure\Configuration::DEBIT, '2026-07-01' => \structure\Configuration::DEBIT],
			$this->read(['2020-01-01', '2026-07-01']),
			'sans historique : le réglage partout'
		);

	}

	/** Deux entrées saisies à rebours : la lecture suit les dates d'effet, pas l'ordre de saisie. */
	public function testEntriesAreReadInEffectiveOrder(): void {

		$this->setVatChargeability(\structure\Configuration::CASH);
		$this->addHistory('2026-07-01', \structure\Configuration::CASH);
		$this->addHistory('2026-03-01', \structure\Configuration::DEBIT);

		$this->assertEquals(
			['2026-02-28' => \structure\Configuration::CASH, '2026-03-01' => \structure\Configuration::DEBIT, '2026-06-30' => \structure\Configuration::DEBIT, '2026-07-01' => \structure\Configuration::CASH],
			$this->read(['2026-02-28', '2026-03-01', '2026-06-30', '2026-07-01']),
			'saisie à rebours : l\'encaissement avant mars, les débits de mars à juin, l\'encaissement ensuite'
		);

	}

	/**
	 * Historique `debit` au 01/03, `cash` au 01/07, réglage `cash`, et la première entrée supprimée depuis
	 * le panneau. La suppression ne réaligne ni les autres entrées ni le réglage : la lecture ne rend que
	 * ce que l'entrée qui reste dit, donc les débits avant le 01/07, alors que l'encaissement valait
	 * avant le 01/03.
	 */
	public function testDeletedFirstEntryLeavesTheOtherOne(): void {

		$this->setVatChargeability(\structure\Configuration::CASH);
		$this->addHistory('2026-03-01', \structure\Configuration::DEBIT);
		$this->addHistory('2026-07-01', \structure\Configuration::CASH);

		\structure\ConfigurationHistoryLib::deleteHistory($this->eStructure, '2026-03-01', 'vatChargeability');

		$this->assertEquals(
			['2026-02-28' => \structure\Configuration::DEBIT, '2026-06-30' => \structure\Configuration::DEBIT, '2026-07-01' => \structure\Configuration::CASH],
			$this->read(['2026-02-28', '2026-06-30', '2026-07-01']),
			'première entrée supprimée : les débits avant le 01/07, l\'encaissement ensuite'
		);

	}

	/**
	 * Même historique, la dernière entrée supprimée : il reste `debit` au 01/03, qui l'emporte sur le
	 * réglage du jour resté à `cash`.
	 */
	public function testDeletedLastEntryOverridesTheSetting(): void {

		$this->setVatChargeability(\structure\Configuration::CASH);
		$this->addHistory('2026-03-01', \structure\Configuration::DEBIT);
		$this->addHistory('2026-07-01', \structure\Configuration::CASH);

		\structure\ConfigurationHistoryLib::deleteHistory($this->eStructure, '2026-07-01', 'vatChargeability');

		$this->assertEquals(
			['2026-02-28' => \structure\Configuration::CASH, '2026-03-01' => \structure\Configuration::DEBIT, '2026-12-31' => \structure\Configuration::DEBIT],
			$this->read(['2026-02-28', '2026-03-01', '2026-12-31']),
			'dernière entrée supprimée : l\'encaissement avant le 01/03, les débits ensuite, malgré le réglage'
		);

	}

	/** L'exigibilité un jour au moins sur une période, pour l'avertissement de la page de TVA. */
	public function testChargeabilityDuringAPeriod(): void {

		$this->setVatChargeability(\structure\Configuration::CASH);
		$this->addHistory('2026-07-01', \structure\Configuration::CASH);

		$this->assertTrue(\structure\ConfigurationLib::hasVatChargeabilityDuring($this->eStructure, \structure\Configuration::DEBIT, '2026-01-01', '2026-12-31'), 'aux débits jusqu\'au 30/06 : l\'exercice 2026 y est un jour au moins');
		$this->assertFalse(\structure\ConfigurationLib::hasVatChargeabilityDuring($this->eStructure, \structure\Configuration::DEBIT, '2026-07-01', '2027-06-30'), 'à l\'encaissement depuis le 01/07 : l\'exercice suivant jamais');

	}

	/**
	 * Une facture datée du début de l'exercice, réglée aujourd'hui, et un passage aux débits entre les
	 * deux. La pièce de la facture met sa TVA en attente, l'exigibilité étant l'encaissement à sa date ;
	 * la pièce du règlement, à une date où la structure est aux débits, solde quand même cette attente,
	 * parce qu'elle lit la date de la facture qu'elle règle. Lue à sa propre date, elle laisserait 20,00
	 * au 44588 pour toujours.
	 *
	 * Au livre des recettes et sans TVA, rien n'attend, avant comme après le changement.
	 */
	public function testSettlementOfAnEarlierInvoiceReleasesItsPendingVat(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$change = date('Y-m-d', strtotime($this->getFinancialYear()['startDate'].' + 1 day'));

		// Le règlement est daté du jour : le premier jour de l'exercice, l'horloge passe au lendemain pour qu'une
		// date d'effet tienne entre la facture et lui
		if(\Clock::date() < $change) {
			$this->setClock($change.' 12:00:00');
		}

		$this->setVatChargeability(\structure\Configuration::DEBIT);
		$this->addHistory($change, \structure\Configuration::DEBIT);

		try {

			$this->eachRegime(function(string $accountingMode, bool $hasVat) {

				$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

				$this->setRegime($accountingMode);

				[$eInvoice, $ePayment] = $this->createInvoiceReconciled($hasVat ? self::ITEMS_VAT : self::ITEMS_NO_VAT, 120.00);

				$fec = $this->generateInvoice($eInvoice);

				$document = $this->aggregateFec($this->linesOf($fec, $eInvoice['id']));
				$payment = $this->aggregateFec($this->linesOf($fec, $ePayment['id']));

				$pending = ($accountingMode === \financialYear\FinancialYear::ACCOUNTING and $hasVat);

				$this->assertEquals(
					$pending ? [-20.00, 20.00, -20.00] : [0.0, 0.0, 0.0],
					[
						$this->sumFromClass($document, \account\AccountSetting::VAT_SELL_PENDING_CLASS),
						$this->sumFromClass($payment, \account\AccountSetting::VAT_SELL_PENDING_CLASS),
						$this->sumFromClass($payment, \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT),
					],
					$label.' : la facture d\'avant le changement met sa TVA en attente, son règlement d\'après la solde vers le collecté'
				);

			});

		} finally {
			$this->setVatChargeability(\structure\Configuration::CASH);
		}

	}

	/** Une facture datée d'après le changement aux débits : sa TVA est collectée dès la facture, rien n'attend. */
	public function testLaterInvoiceWaitsForNothing(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);
		$this->setVatChargeability(\structure\Configuration::CASH);
		$this->addHistory($this->getFinancialYear()['startDate'], \structure\Configuration::DEBIT);

		[$eInvoice, $ePayment] = $this->createInvoiceReconciled(self::ITEMS_VAT, 120.00);

		$fec = $this->generateInvoice($eInvoice);

		$document = $this->aggregateFec($this->linesOf($fec, $eInvoice['id']));
		$payment = $this->aggregateFec($this->linesOf($fec, $ePayment['id']));

		$this->assertEquals(
			[0.0, -20.00, 0.0],
			[
				$this->sumFromClass($document, \account\AccountSetting::VAT_SELL_PENDING_CLASS),
				$this->sumFromClass($document, \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT),
				$this->sumFromClass($payment, \account\AccountSetting::VAT_SELL_PENDING_CLASS),
			],
			'aux débits à la date de la facture, malgré un réglage du jour à l\'encaissement : la TVA est collectée dès la facture'
		);

	}

	private function read(array $dates): array {

		return \structure\ConfigurationLib::getVatChargeabilityByDates($this->eStructure, $dates);

	}

	/**
	 * Une entrée d'historique posée directement : `ConfigurationLib::update()` ne l'écrit que sur un
	 * changement posté avec sa date d'effet, et le test veut des entrées à rebours ou qui contredisent
	 * le réglage, que ce chemin ne produit pas d'un seul geste.
	 */
	private function addHistory(string $effectiveAt, string $vatChargeability): void {

		$eConfigurationHistory = new \structure\ConfigurationHistory([
			'structure' => $this->eStructure,
			'field' => 'vatChargeability',
			'value' => ['vatChargeability' => $vatChargeability],
			'effectiveAt' => $effectiveAt,
		]);

		\structure\ConfigurationHistory::model()->insert($eConfigurationHistory);

	}

	/** Les lignes qui portent cet élément : le document ou le règlement. */
	private function linesOf(array $fec, int $elementId): array {

		return array_values(array_filter($fec, fn($line) => $line[FecLib::EXTRA_FEC_COLUMN_ELEMENT_ID] === $elementId));

	}

}
?>
