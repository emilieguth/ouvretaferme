<?php
namespace pass;

/**
 * Les lignes du XML de la facture finale d'un abonnement (`PassLib::getInvoiceLines()`) : une par produit et par
 * livraison, au CII comme à l'UBL, quand sa vente n'en porte qu'une par taux. Ce qui est éprouvé :
 * - le partage du montant d'un produit entre les livraisons (`PassLib::getDeliveryAmounts()`), sur des valeurs posées à
 *   la main ;
 * - la date de chaque ligne (`Delivery::getInvoiceDate()`), celle d'une livraison faite ou à venir, aucune sur une
 *   livraison annulée ou un carnet pas encore fait, et l'instant de l'émission, après lequel plus rien ne bouge ;
 * - l'UBL d'une finale émise avec une ligne par taux, qui garde cette forme ;
 * - les autres pièces d'un abonnement, dont les lignes ne changent pas.
 *
 * Le contrat qui sert de fil vaut 60 € TTC, six livraisons d'un produit à 4,00 €, d'un autre à 3,40 € et d'un troisième à
 * 3,00 €, tous à 5,5 %. Parts du prix : 60 × 4 / 10,40 = 23,0769… soit 23,07 €, 60 × 3,40 / 10,40 = 19,6153… soit
 * 19,61 €, et le reste, 17,32 €. Hors taxes, 60 / 1,055 = 56,8720… soit 56,87 €, dont 21,86 €, 18,58 € et 16,43 €.
 *
 * Le jour du test est le dernier jour facturé de la structure, ou aujourd'hui, et jamais un mardi, jour des livraisons
 * de l'offre du décor.
 *
 * Lancement : dev/test package=pass file=InvoiceLines
 */
class InvoiceLinesTest extends InvoiceContentFixtureTest {

	/** Les montants de chaque produit du contrat, de la première à la sixième livraison. */
	private const AMOUNTS = [
		'Poireau du mois' => [3.64, 3.65, 3.64, 3.64, 3.65, 3.64],
		'Carotte du mois' => [3.10, 3.09, 3.10, 3.10, 3.09, 3.10],
		'Chou du mois' => [2.74, 2.74, 2.74, 2.73, 2.74, 2.74],
	];

	private const UNIT_PRICES = [
		'Poireau du mois' => 3.6433,
		'Carotte du mois' => 3.0967,
		'Chou du mois' => 2.7383,
	];

	public function testAmounts(): void {

		foreach([
			[21.86, self::AMOUNTS['Poireau du mois']],
			[18.58, self::AMOUNTS['Carotte du mois']],
			[16.43, self::AMOUNTS['Chou du mois']],
			[13.83, [3.46, 3.46, 3.45, 3.46]],
			[4.51, [1.13, 1.13, 1.12, 1.13]],
			[0.02, [0.01, 0.0, 0.01]],
			[0.0, [0.0, 0.0]],
			[12.34, [12.34]],
		] as [$amount, $expected]) {
			$this->assertEquals(array_combine(range(1, count($expected)), $expected), PassLib::getDeliveryAmounts($amount, count($expected)), $amount.' € en '.count($expected).' livraisons');
		}

		// 19,99 € en 200 livraisons, le plus que le schéma admette : le reste ne s'amasse pas sur la dernière
		$amounts = PassLib::getDeliveryAmounts(19.99, 200);

		$this->assertEquals(19.99, round(array_sum($amounts), 2), 'les deux cents parts font le montant');
		$this->assertEquals([0.09, 0.10], [min($amounts), max($amounts)], 'à un centime l\'une de l\'autre');

	}

	/**
	 * Résilié après la deuxième livraison, alors que la finale n'existe pas encore : `PassLib::cancel()` la crée, puis
	 * l'avoir des quatre autres. Elle facture les dix-huit lignes du contrat, 60 € TTC, et seules les deux livraisons
	 * gardées ont une date.
	 */
	public function testCanceledWithTheFinal(): void {

		$this->setToday();

		$ePass = $this->subscribeDates(['payments' => 3]);

		$this->assertTrue(\selling\SaleLib::getById($ePass['sale']['id'])['invoice']->empty(), 'témoin : pas encore de finale');

		$this->assertTrue(PassLib::cancel(new Pass([
			'id' => $ePass['id'],
			'canceledReason' => 'Déménagement',
			'cancelEnd' => $this->getPosition($ePass, 2)['id']
		])), 'résilié');

		$dates = $this->getDates($ePass);
		$eInvoice = $this->getFinal($ePass);

		foreach($this->readFormats($eInvoice) as $format => $values) {

			$this->assertLines($ePass, [1 => $dates[1], 2 => $dates[2]], $values, $format);
			$this->assertEquals([$dates[1], $dates[2]], $values['period'], $format.' : de la première à la deuxième livraison (BG-14)');

		}

		[$cii, $ubl] = $this->readXml($eInvoice);

		$this->assertEquals([56.87, 60.0], [$cii['amountExcludingVat'], $cii['amountIncludingVat']], 'CII : le contrat entier');
		$this->assertEquals([56.87, 60.0], [$ubl['amountExcludingVat'], $ubl['amountIncludingVat']], 'UBL : le contrat entier');

	}

	/**
	 * La troisième livraison annulée entre la création de la finale et son émission n'a pas de date, la quatrième, annulée
	 * après, garde la sienne : l'UBL la lit dans le CII émis et, sans CII lisible, la déduit de l'instant de l'émission.
	 */
	public function testIssuedInvoiceKeepsItsDates(): void {

		$this->setToday();

		$ePass = $this->subscribeDates();
		$eInvoice = $this->getFinal($ePass);

		$dates = $this->getDates($ePass);
		$expected = array_diff_key($dates, [3 => NULL]);

		$this->cancelAt($ePass, 3, '10:00:00');

		foreach($this->readFormats($eInvoice) as $format => $values) {
			$this->assertLines($ePass, $expected, $values, $format.', à l\'émission');
			$this->assertEquals([$dates[1], $dates[6]], $values['period'], $format.' : les livraisons à venir comprises');
		}

		$reading = \invoicing\CiiReadLib::readIssued($this->buildCii(...$this->getElectronic($eInvoice)));

		// La même seconde que l'avoir de la troisième compte comme avant l'émission
		$this->setIssued($eInvoice, '10:00:00');
		$this->cancelAt($ePass, 4, '10:00:01');

		$this->assertLines($ePass, $expected, $this->readUblLines($this->generateUbl($eInvoice, $reading)), 'UBL, avec le CII émis');
		$this->assertLines($ePass, $expected, $this->readUblLines($this->generateUbl($eInvoice, [])), 'UBL, sans CII lisible');

		// Une date décalée depuis n'a pas d'historique : seul le CII émis la garde
		Delivery::model()
			->wherePass($ePass)
			->wherePosition(6)
			->update(['date' => date('Y-m-d', strtotime($dates[6].' + 1 day'))]);

		$values = $this->readUblLines($this->generateUbl($eInvoice, $reading));

		$this->assertLines($ePass, $expected, $values, 'UBL, avec le CII émis, une date décalée depuis');
		$this->assertEquals([$dates[1], $dates[6]], $values['period'], 'et sa période');

	}

	/**
	 * Un carnet ne date une livraison que quand elle est faite : ni ligne ni facture n'ont de période avant la première. Une
	 * livraison faite avant l'émission a sa date, une livraison faite après n'en prend pas.
	 */
	public function testCount(): void {

		$this->setToday();

		$ePass = $this->subscribeContent(['type' => Offer::COUNT, 'deliveries' => 6], ['startAt' => NULL]);
		$eInvoice = $this->getFinal($ePass);

		foreach($this->readFormats($eInvoice) as $format => $values) {
			$this->assertLines($ePass, [], $values, $format.', rien de fait');
			$this->assertEquals(NULL, $values['period'], $format.' : pas de période');
		}

		$this->doneAt($ePass, 1, '10:00:00');

		foreach($this->readFormats($eInvoice) as $format => $values) {

			$this->assertLines($ePass, [1 => \Clock::date()], $values, $format.', la première faite');
			$this->assertEquals([\Clock::date(), \Clock::date()], $values['period'], $format.' : le jour de la première');

		}

		$this->assertFalse(str_contains($this->buildCii(...$this->getElectronic($eInvoice)), 'BT-72'), 'une période d\'un jour ne fait pas une livraison effectuée');

		$this->setIssued($eInvoice, '10:00:00');
		$this->doneAt($ePass, 2, '10:00:01');

		$this->assertLines($ePass, [1 => \Clock::date()], $this->readUblLines($this->generateUbl($eInvoice, [])), 'UBL, sans CII lisible, la deuxième faite depuis');

	}

	/** Sans aucune date, l'UBL garde l'exigibilité de la TVA (BT-8) seule dans le bloc de la période (BR-CO-19), et l'omet sans elle. */
	public function testDebitOptionWithoutPeriod(): void {

		$this->setToday();

		$ePass = $this->subscribeContent(['type' => Offer::COUNT, 'deliveries' => 6], ['startAt' => NULL]);

		[$eStructure, $eInvoice] = $this->getElectronic($this->getFinal($ePass));

		foreach([[TRUE, 1], [FALSE, 0]] as [$mentionDebitsOption, $expected]) {

			$eInvoice['mentionDebitsOption'] = $mentionDebitsOption;

			$ubl = $this->getUblXpath($this->buildUbl($eStructure, $eInvoice));

			$this->assertEquals($expected, $ubl->query('/*/cac:InvoicePeriod')->length, 'le bloc de la période');
			$this->assertEquals($expected, $ubl->query('/*/cac:InvoicePeriod/cbc:DescriptionCode')->length, 'BT-8');
			$this->assertEquals(0, $ubl->query('/*/cac:InvoicePeriod/*[not(self::cbc:DescriptionCode)]')->length, 'aucune borne');

		}

	}

	/** Une finale émise avec une ligne par taux, au nom de l'offre, garde cette forme à l'UBL. */
	public function testIssuedByRate(): void {

		$this->setToday();

		$ePass = $this->subscribeDates();
		$eInvoice = $this->getFinal($ePass);

		[$eStructure, $eInvoiceByRate] = $this->getElectronic($eInvoice);
		$eInvoiceByRate->offsetUnset('passLines');

		$reading = \invoicing\CiiReadLib::readIssued($this->buildCii($eStructure, $eInvoiceByRate));

		$this->setIssued($eInvoice, '10:00:00');

		$values = $this->readUblLines($this->generateUbl($eInvoice, $reading));

		$this->assertEquals([(string)\selling\ItemLib::getBySale($ePass['sale'])->first()['id']], array_map(strval(...), array_keys($values['lines'])), 'la ligne de l\'article');
		$this->assertEquals([56.87], array_column($values['lines'], 'amount'), 'tout le taux');

	}

	/**
	 * Une facture d'acompte et l'avoir d'un acompte gardent leurs lignes, une par taux. L'avoir d'une livraison prend les
	 * siennes, une par produit (`CreditNoteLinesTest`).
	 */
	public function testOtherDocuments(): void {

		$this->setToday();

		$ePass = $this->subscribeDates(['payments' => 3]);

		$eInvoiceDeposit = \selling\Invoice::model()
			->select('id')
			->whereDepositSale($ePass['sale'])
			->get();

		$this->assertByRate($eInvoiceDeposit, 'facture d\'acompte');

		$this->assertTrue(PassLib::cancel(new Pass(['id' => $ePass['id'], 'canceledReason' => 'Déménagement', 'cancelEnd' => 0]), new \payment\Payment([
			'method' => \payment\MethodLib::getForManualPayment($this->eStructure, new \selling\Customer())->first(),
			'paidAt' => \Clock::date(),
		])), 'résilié avant toute livraison');

		$eInvoiceDepositCredit = \selling\Invoice::model()
			->select('id')
			->whereCreditNoteOf($eInvoiceDeposit)
			->get();

		$this->assertByRate($eInvoiceDepositCredit, 'avoir d\'acompte');

		$ePass = $this->subscribeDates();
		$this->assertTrue(DeliveryLib::cancel($this->getPosition($ePass, 3)), 'une livraison annulée');

		[$eStructure, $eInvoiceCredit] = $this->getElectronic(\selling\SaleLib::getById($this->getPosition($ePass, 3)['creditNote']['id'])['invoice']);

		$this->assertEquals(3, count($this->readCiiLines($this->buildCii($eStructure, $eInvoiceCredit))['lines']), 'avoir d\'une livraison : une ligne par produit');

	}

	/**
	 * L'avoir d'une livraison émis avec une ligne par taux, avant que l'avoir désigne ses livraisons, garde cette forme à
	 * l'UBL : son CII ne connait pas les lignes par livraison.
	 */
	public function testIssuedCreditNoteByRate(): void {

		$this->setToday();

		$ePass = $this->subscribeDates();
		$this->assertTrue(DeliveryLib::cancel($this->getPosition($ePass, 3)), 'une livraison annulée');

		$eInvoice = \selling\SaleLib::getById($this->getPosition($ePass, 3)['creditNote']['id'])['invoice'];

		[$eStructure, $eInvoiceByRate] = $this->getElectronic($eInvoice);
		$this->assertTrue($eInvoiceByRate->offsetExists('passLines'), 'précondition : l\'avoir du jour désigne ses livraisons');
		$eInvoiceByRate->offsetUnset('passLines');

		$reading = \invoicing\CiiReadLib::readIssued($this->buildCii($eStructure, $eInvoiceByRate));

		$this->setIssued($eInvoice, '10:00:00');

		$xpath = $this->getUblXpath($this->generateUbl($eInvoice, $reading));
		$lines = $xpath->query('//cac:CreditNoteLine/cbc:ID');

		$this->assertEquals([(string)\selling\ItemLib::getBySale(\selling\SaleLib::getById($this->getPosition($ePass, 3)['creditNote']['id']))->first()['id']], [$lines->item(0)?->textContent], 'la ligne de l\'article, seule');
		$this->assertEquals(1, $lines->length, 'une ligne pour le taux');
		$this->assertEquals(0, $xpath->query('//cac:CreditNoteLine/cbc:Note')->length, 'sans note');

	}

	private function assertByRate(\selling\Invoice $eInvoice, string $case): void {

		if($this->assertDecorPresent($eInvoice->notEmpty(), $case) === FALSE) {
			return;
		}

		[$eStructure, $eInvoice] = $this->getElectronic($eInvoice);

		$this->assertFalse($eInvoice->offsetExists('passLines'), $case.' : aucune ligne par livraison');
		$this->assertEquals(1, count($this->readCiiLines($this->buildCii($eStructure, $eInvoice))['lines']), $case.' : une ligne pour le taux');

	}

	/** Les dix-huit lignes du contrat, dans l'ordre des produits puis des livraisons, datées comme `$dates` le dit par position. */
	private function assertLines(Pass $ePass, array $dates, array $values, string $case): void {

		$item = \selling\ItemLib::getBySale($ePass['sale'])->first()['id'];

		$expected = [];

		foreach(array_keys(self::AMOUNTS) as $key => $name) {

			foreach(self::AMOUNTS[$name] as $delivery => $amount) {

				$position = $delivery + 1;
				$id = $item.'-'.($key + 1).'-'.$position;

				$expected[$id] = [
					'id' => $id,
					'name' => $name,
					'quantity' => 1.0,
					'unitPrice' => self::UNIT_PRICES[$name],
					'amount' => $amount,
					'vatRate' => 5.5,
					'period' => isset($dates[$position]) ? [$dates[$position], $dates[$position]] : NULL,
				];

			}

		}

		$this->assertEquals($expected, $values['lines'], $case);

	}

	/** Les lignes du CII et de l'UBL bâtis avec les données du moment. */
	private function readFormats(\selling\Invoice $eInvoice): array {

		[$eStructure, $eInvoice] = $this->getElectronic($eInvoice);

		return [
			'CII' => $this->readCiiLines($this->buildCii($eStructure, $eInvoice)),
			'UBL' => $this->readUblLines($this->buildUbl($eStructure, $eInvoice)),
		];

	}

	/**
	 * L'UBL que l'envoi bâtit (`\selling\InvoicingLib::generate()`), avec ce que le CII émis dit de la facture, ou sans CII
	 * lisible. Les adresses électroniques sont posées, sans quoi il les chercherait dans l'annuaire.
	 */
	private function generateUbl(\selling\Invoice $eInvoice, array $reading): string {
		return \selling\InvoicingLib::generate($eInvoice, ['pdf' => NULL, 'reading' => $reading]);
	}

	/**
	 * La facture émise à cette heure du jour. Sans build() ni `\selling\InvoiceLib::generate()`, qui daterait l'émission de
	 * l'heure de la base, la même pour tout le test, et écrirait un PDF sur le disque.
	 */
	private function setIssued(\selling\Invoice $eInvoice, string $time): void {

		$ePdfContent = new \selling\PdfContent(['hash' => substr(md5(uniqid()), 0, 20)]);
		\selling\PdfContent::model()->insert($ePdfContent);

		\selling\Invoice::model()->update($eInvoice, [
			'number' => $eInvoice['number'] ?? 'FA-DECOR',
			'content' => $ePdfContent,
			'createdAt' => \Clock::date().' '.$time,
			'customerElectronicAddress' => '000000026_ACHATS',
			'structureElectronicAddress' => '123456789_STD',
		]);

		// L'UBL lit le SIRET du client, que le particulier du décor n'a pas
		\selling\Customer::model()->update($eInvoice['customer'], ['siret' => '00000003400025']);

	}

	// L'avoir porte l'heure de la base, la même pour tout le test : elle se pose, sans build()
	private function cancelAt(Pass $ePass, int $position, string $time): void {

		$this->assertTrue(DeliveryLib::cancel($this->getPosition($ePass, $position)), 'livraison '.$position.' annulée');

		\selling\Sale::model()->update($this->getPosition($ePass, $position)['creditNote'], ['createdAt' => \Clock::date().' '.$time]);

	}

	// De même pour l'heure à laquelle une livraison est faite
	private function doneAt(Pass $ePass, int $position, string $time): void {

		$this->assertTrue(DeliveryLib::done($this->getPosition($ePass, $position)), 'livraison '.$position.' faite');

		Delivery::model()->update($this->getPosition($ePass, $position), ['doneAt' => \Clock::date().' '.$time]);

	}

	private function subscribeDates(array $input = []): Pass {
		return $this->subscribeContent([], $input);
	}

	/** Le contrat de 60 € réglé à la souscription, ou sa première échéance. Le contenu suit l'ordre de création des produits. */
	private function subscribeContent(array $offer, array $input): Pass {

		$numbers = [];

		foreach(['Poireau du mois' => 4.0, 'Carotte du mois' => 3.4, 'Chou du mois' => 3.0] as $name => $privatePrice) {
			$numbers[$this->createProduct($name, ['privatePrice' => $privatePrice, 'vat' => $this->getVat(5.5)])['id']] = 1;
		}

		return $this->subscribe($this->createOffer($offer + ['price' => 60.0], $numbers), $input + $this->getPaid(\Clock::date()));

	}

	private function getFinal(Pass $ePass): \selling\Invoice {
		return \selling\InvoiceLib::getById(\selling\SaleLib::getById($ePass['sale']['id'])['invoice']['id']);
	}

	private function getPosition(Pass $ePass, int $position): Delivery {
		return $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === $position)->first();
	}

	// La date de chaque livraison, par position
	private function getDates(Pass $ePass): array {
		return array_column($this->getDeliveries($ePass)->getArrayCopy(), 'date', 'position');
	}

}
?>
