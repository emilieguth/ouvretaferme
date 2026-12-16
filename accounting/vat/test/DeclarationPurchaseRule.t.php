<?php
namespace vat;

/**
 * La date du droit à déduction d'une facture reçue, ligne par ligne, et la part qu'en prend une période
 * (DeclarationPurchaseLib::getRight(), getTaken(), getRemainingRatio()).
 *
 * Chaque date attendue se lit dans le texte qui fixe la branche, cité sur le cas : article 269 du CGI, 2-a et 2-c,
 * article 271 du CGI, I-2, article 242 nonies A de l'annexe II au CGI, I, 10°, BR-CL-06 et BR-FR-08. Les montants sont
 * posés à la main.
 *
 * Test purement unitaire : les factures sont fabriquées en mémoire, aucune connexion à la base n'est ouverte.
 *
 * Lancement : dev/test package=vat file=DeclarationPurchaseRule
 */
class DeclarationPurchaseRuleTest extends \Test {

	// Émise le 2 avril, livrée le 20 mars : deux dates qui ne se confondent pas
	const string ISSUE = '2026-04-02';
	const string DELIVERY = '2026-03-20';

	/**
	 * @param array $lines [id => [nature, base HT, taux, compte, catégorie]]
	 */
	private function invoicing(array $values = [], array $lines = [1 => [\invoicing\Line::GOOD, 100.0, 20.0, '6011', 'S']], ?string $delivery = self::DELIVERY, ?string $businessProcess = NULL): \invoicing\Invoicing {

		$cLine = new \Collection();

		foreach($lines as $id => [$nature, $base, $rate, $account, $category]) {
			$cLine[$id] = new \invoicing\Line([
				'id' => $id,
				'subtype' => NULL,
				'nature' => $nature,
				'netPriceExcludingVat' => $base,
				'vatRate' => $rate,
				'vatCode' => $category,
				'accountNumber' => $account,
			]);
		}

		$raw = [];

		if($delivery !== NULL) {
			$raw['delivery_information'] = ['delivery_date' => $delivery];
		}

		if($businessProcess !== NULL) {
			$raw['process_control'] = ['business_process_type' => $businessProcess];
		}

		return new \invoicing\Invoicing($values + [
			'id' => 1,
			'direction' => \invoicing\Invoicing::IN,
			'type' => 380,
			'date' => self::ISSUE,
			'vatDueDate' => NULL,
			'vatDueDateCode' => NULL,
			'vatDeductionChoice' => NULL,
			'raw' => $raw,
			'cLine' => $cLine,
			'seller' => new \thirdParty\ThirdParty(),
			'vatByRate' => [],
			'priceIncludingVat' => 120.0,
			'netPriceIncludingVat' => 120.0,
			'amountDueForPayment' => 120.0,
			'paymentDepositAmount' => NULL,
			'paymentAmount' => 0.0,
			'profile' => \invoicing\Invoicing::FINAL,
			'deposits' => [],
		]);

	}

	/** Un bien et une prestation sur la même facture, ids 1 et 2. */
	private function mixed(array $values = [], ?string $delivery = self::DELIVERY, ?string $businessProcess = NULL): \invoicing\Invoicing {

		return $this->invoicing($values, [
			1 => [\invoicing\Line::GOOD, 100.0, 20.0, '6011', 'S'],
			2 => [\invoicing\Line::SERVICE, 300.0, 20.0, '6226', 'S'],
		], $delivery, $businessProcess);

	}

	public function testVatDueDateDecidesFirst(): void {

		// BT-7 porte la date d'exigibilité, et la date d'exigibilité fait naître le droit (article 271 du CGI, I-2)
		$right = DeclarationPurchaseLib::getRight($this->mixed(['vatDueDate' => '2026-03-10'], businessProcess: 'S1'));

		$this->assertEquals(DeclarationPurchase::VAT_DUE_DATE, $right['origin']);
		$this->assertEquals([1 => '2026-03-10', 2 => '2026-03-10'], $right['dates'], 'BT-7 vaut pour toutes les lignes, prestation comprise');

	}

	public function testPaymentCodesLeaveEverythingToPayment(): void {

		foreach(['432', '72'] as $code) {

			$right = DeclarationPurchaseLib::getRight($this->mixed(['vatDueDateCode' => $code], businessProcess: 'B1'));

			$this->assertEquals(DeclarationPurchase::VAT_DUE_DATE_CODE, $right['origin'], $code);
			$this->assertEquals([1 => NULL, 2 => NULL], $right['dates'], $code.' : date de paiement, un bien compris, le code du vendeur prime sur la nature');

		}

	}

	public function testDeliveryCodesTakeTheDeliveryDate(): void {

		foreach(['35', '29'] as $code) {

			$right = DeclarationPurchaseLib::getRight($this->mixed(['vatDueDateCode' => $code]));
			$this->assertEquals([1 => self::DELIVERY, 2 => self::DELIVERY], $right['dates'], $code.' : la date de livraison (BT-72)');

			// La date de livraison n'est due sur la facture que si elle diffère de son émission (242 nonies A, I, 10°)
			$right = DeclarationPurchaseLib::getRight($this->mixed(['vatDueDateCode' => $code], delivery: NULL));
			$this->assertEquals([1 => self::ISSUE, 2 => self::ISSUE], $right['dates'], $code.' sans BT-72 : la date d\'émission');

		}

	}

	public function testIssueCodesSplitGoodsFromServices(): void {

		foreach(['3', '5'] as $code) {

			// L'option pour les débits ne change que l'exigibilité des prestations (269, 2-c) : un bien reste à sa livraison (269, 2-a)
			$right = DeclarationPurchaseLib::getRight($this->mixed(['vatDueDateCode' => $code]));
			$this->assertEquals(DeclarationPurchase::VAT_DUE_DATE_CODE, $right['origin'], $code);
			$this->assertEquals([1 => self::DELIVERY, 2 => self::ISSUE], $right['dates'], $code.' : le bien à sa livraison, la prestation à l\'émission');

			$right = DeclarationPurchaseLib::getRight($this->mixed(['vatDueDateCode' => $code], delivery: NULL));
			$this->assertEquals([1 => self::ISSUE, 2 => self::ISSUE], $right['dates'], $code.' sans BT-72 : la date d\'émission pour les deux');

			// La nature se lit d'abord dans le cadre de facturation
			$right = DeclarationPurchaseLib::getRight($this->mixed(['vatDueDateCode' => $code], businessProcess: 'S1'));
			$this->assertEquals([1 => self::ISSUE, 2 => self::ISSUE], $right['dates'], $code.' sur une facture de prestations (S1)');

			$right = DeclarationPurchaseLib::getRight($this->mixed(['vatDueDateCode' => $code], businessProcess: 'B1'));
			$this->assertEquals([1 => self::DELIVERY, 2 => self::DELIVERY], $right['dates'], $code.' sur une facture de biens (B1)');

		}

	}

	public function testUnknownCodeFallsToBusinessProcess(): void {

		// Un code hors de 3, 35, 432, 5, 29, 72 ne passe pas BR-CL-06 : le cadre de facturation décide
		$right = DeclarationPurchaseLib::getRight($this->mixed(['vatDueDateCode' => '999'], businessProcess: 'B1'));

		$this->assertEquals(DeclarationPurchase::BUSINESS_PROCESS, $right['origin']);
		$this->assertEquals([1 => self::DELIVERY, 2 => self::DELIVERY], $right['dates']);

	}

	public function testBusinessProcess(): void {

		$cases = [
			// Facture de bien : à la livraison (269, 2-a)
			'B1' => [1 => self::DELIVERY, 2 => self::DELIVERY],
			// Facture de prestation : à l'encaissement (269, 2-c)
			'S1' => [1 => NULL, 2 => NULL],
			// Facture double : le cadre ne dit pas ce qui est un bien, au paiement
			'M1' => [1 => NULL, 2 => NULL],
			// Déjà payée : rien ne reste à régler
			'B2' => [1 => NULL, 2 => NULL],
			'S2' => [1 => NULL, 2 => NULL],
			'M2' => [1 => NULL, 2 => NULL],
			// Définitive après acompte : la lettre décide, l'acompte sort par le reste dû (getRemainingRatio())
			'B4' => [1 => self::DELIVERY, 2 => self::DELIVERY],
			'M4' => [1 => NULL, 2 => NULL],
			// Sous-traitance et cotraitance : des prestations
			'S3' => [1 => NULL, 2 => NULL],
			'S5' => [1 => NULL, 2 => NULL],
			'S6' => [1 => NULL, 2 => NULL],
		];

		foreach($cases as $businessProcess => $expected) {

			$right = DeclarationPurchaseLib::getRight($this->mixed(businessProcess: $businessProcess));

			$this->assertEquals(DeclarationPurchase::BUSINESS_PROCESS, $right['origin'], $businessProcess);
			$this->assertEquals($expected, $right['dates'], $businessProcess);

		}

		$right = DeclarationPurchaseLib::getRight($this->mixed(delivery: NULL, businessProcess: 'B1'));
		$this->assertEquals([1 => self::ISSUE, 2 => self::ISSUE], $right['dates'], 'B1 sans BT-72 : la date d\'émission');

	}

	public function testNothingElseLeavesToPayment(): void {

		// Ni date, ni code, ni cadre : la nature de la ligne ne dit pas ce qui est un bien, au paiement
		$right = DeclarationPurchaseLib::getRight($this->mixed());

		$this->assertEquals(DeclarationPurchase::LINE_NATURE, $right['origin']);
		$this->assertEquals([1 => NULL, 2 => NULL], $right['dates']);

	}

	/**
	 * Le cadre de facturation (B, S, M, absent) croisé avec le code de la date d'exigibilité, sur un bien et une prestation.
	 * Sans code, B à la livraison (269, 2-a), S au paiement (269, 2-c), M et l'absence de cadre au paiement, le cadre ne
	 * disant pas ce qui est un bien. Un code au paiement (432, 72) ou à la livraison (35, 29) vaut pour toutes les lignes.
	 * Un code à l'émission (3, 5) : un bien reste à sa livraison, une prestation prend l'émission, la nature de la ligne
	 * départageant sous M et sans cadre.
	 */
	public function testBusinessProcessByCode(): void {

		// Une clé vide : sans code
		$byCode = [
			'' => [
				'B1' => [1 => self::DELIVERY, 2 => self::DELIVERY],
				'S1' => [1 => NULL, 2 => NULL],
				'M1' => [1 => NULL, 2 => NULL],
				'' => [1 => NULL, 2 => NULL],
			],
			'432' => ['B1' => [1 => NULL, 2 => NULL], 'S1' => [1 => NULL, 2 => NULL], 'M1' => [1 => NULL, 2 => NULL], '' => [1 => NULL, 2 => NULL]],
			'72' => ['B1' => [1 => NULL, 2 => NULL], 'S1' => [1 => NULL, 2 => NULL], 'M1' => [1 => NULL, 2 => NULL], '' => [1 => NULL, 2 => NULL]],
			'35' => ['B1' => [1 => self::DELIVERY, 2 => self::DELIVERY], 'S1' => [1 => self::DELIVERY, 2 => self::DELIVERY], 'M1' => [1 => self::DELIVERY, 2 => self::DELIVERY], '' => [1 => self::DELIVERY, 2 => self::DELIVERY]],
			'29' => ['B1' => [1 => self::DELIVERY, 2 => self::DELIVERY], 'S1' => [1 => self::DELIVERY, 2 => self::DELIVERY], 'M1' => [1 => self::DELIVERY, 2 => self::DELIVERY], '' => [1 => self::DELIVERY, 2 => self::DELIVERY]],
			'3' => ['B1' => [1 => self::DELIVERY, 2 => self::DELIVERY], 'S1' => [1 => self::ISSUE, 2 => self::ISSUE], 'M1' => [1 => self::DELIVERY, 2 => self::ISSUE], '' => [1 => self::DELIVERY, 2 => self::ISSUE]],
			'5' => ['B1' => [1 => self::DELIVERY, 2 => self::DELIVERY], 'S1' => [1 => self::ISSUE, 2 => self::ISSUE], 'M1' => [1 => self::DELIVERY, 2 => self::ISSUE], '' => [1 => self::DELIVERY, 2 => self::ISSUE]],
		];

		foreach($byCode as $code => $byBusinessProcess) {

			foreach($byBusinessProcess as $businessProcess => $expected) {

				$right = DeclarationPurchaseLib::getRight($this->mixed(['vatDueDateCode' => ($code === '') ? NULL : (string)$code], businessProcess: ($businessProcess === '') ? NULL : $businessProcess));

				$this->assertEquals($expected, $right['dates'], 'code '.($code === '' ? 'absent' : $code).', cadre '.($businessProcess === '' ? 'absent' : $businessProcess));

			}

		}

	}

	public function testUserChoiceForThePeriod(): void {

		$right = DeclarationPurchaseLib::getRight($this->mixed(['vatDeductionChoice' => \invoicing\Invoicing::PERIOD], businessProcess: 'S1'));

		$this->assertEquals(DeclarationPurchase::USER, $right['origin']);
		$this->assertEquals([1 => self::ISSUE, 2 => self::ISSUE], $right['dates'], 'la période choisie : la date d\'émission pour ce que la règle laissait au paiement');

		$right = DeclarationPurchaseLib::getRight($this->mixed(['vatDeductionChoice' => \invoicing\Invoicing::PERIOD], businessProcess: 'B1'));
		$this->assertEquals([1 => self::DELIVERY, 2 => self::DELIVERY], $right['dates'], 'la date de la règle reste quand elle en donne une');

		// Une facture sans cadre, que la règle laisse au paiement, prend sa date d'émission
		$right = DeclarationPurchaseLib::getRight($this->mixed(['vatDeductionChoice' => \invoicing\Invoicing::PERIOD]));
		$this->assertEquals([1 => self::ISSUE, 2 => self::ISSUE], $right['dates'], 'sans cadre, la période choisie prend la date d\'émission');

	}

	/** Un vendeur à la TVA sur les encaissements (hasSupplierVatOnPayment), ou non. */
	private function seller(bool $hasSupplierVatOnPayment): \thirdParty\ThirdParty {

		return new \thirdParty\ThirdParty([
			'id' => 1,
			'hasSupplierVatOnPayment' => $hasSupplierVatOnPayment,
		]);

	}

	/**
	 * La taxe des livraisons de biens d'un exploitant agricole au régime simplifié agricole, ou d'un négociant en bestiaux,
	 * est exigible à l'encaissement, sauf option pour les débits (article 298 bis du CGI, I, 2° et II, 4°) : sa facture de
	 * biens (B1) est au paiement, sans date, que la règle lirait sinon à la livraison (269, 2-a).
	 */
	public function testSupplierOnPaymentLeavesGoodsToPayment(): void {

		foreach(['B1', 'B4'] as $businessProcess) {

			$right = DeclarationPurchaseLib::getRight($this->mixed(['seller' => $this->seller(TRUE)], businessProcess: $businessProcess));

			$this->assertEquals(DeclarationPurchaseLib::SUPPLIER_ON_PAYMENT, $right['origin'], $businessProcess);
			$this->assertEquals([1 => NULL, 2 => NULL], $right['dates'], $businessProcess.' d\'un vendeur marqué : au paiement');

		}

		// La marque se lit sur le vendeur : sans elle, le même B1 reste à sa livraison
		$right = DeclarationPurchaseLib::getRight($this->mixed(['seller' => $this->seller(FALSE)], businessProcess: 'B1'));
		$this->assertEquals(DeclarationPurchase::BUSINESS_PROCESS, $right['origin']);
		$this->assertEquals([1 => self::DELIVERY, 2 => self::DELIVERY], $right['dates'], 'B1 d\'un vendeur sans marque');

		// Sans vendeur, rien à lire
		$right = DeclarationPurchaseLib::getRight($this->mixed(businessProcess: 'B1'));
		$this->assertEquals([1 => self::DELIVERY, 2 => self::DELIVERY], $right['dates'], 'B1 sans vendeur');

		// Lue sans la marque (getDeducted(), getCovered()), la facture garde sa livraison
		$right = DeclarationPurchaseLib::getRight($this->mixed(['seller' => $this->seller(TRUE)], businessProcess: 'B1'), withSupplier: FALSE);
		$this->assertEquals(DeclarationPurchase::BUSINESS_PROCESS, $right['origin']);
		$this->assertEquals([1 => self::DELIVERY, 2 => self::DELIVERY], $right['dates'], 'B1 lue sans la marque');

	}

	/**
	 * Ce que dit la facture l'emporte sur la marque : BT-7, l'option pour les débits (3, 5 ; article 77 de l'annexe III au
	 * CGI, 1), la livraison (35, 29), et un code au paiement (432, 72) dit la même chose avec sa propre origine. La marque
	 * ne touche ni une prestation (S1, déjà au paiement par 269, 2-c), ni une facture double ou sans cadre, ni une facture
	 * déjà payée (chiffre 2).
	 */
	public function testSupplierOnPaymentYieldsToTheInvoice(): void {

		$marked = ['seller' => $this->seller(TRUE)];

		$right = DeclarationPurchaseLib::getRight($this->mixed($marked + ['vatDueDate' => '2026-03-10'], businessProcess: 'B1'));
		$this->assertEquals(DeclarationPurchase::VAT_DUE_DATE, $right['origin']);
		$this->assertEquals([1 => '2026-03-10', 2 => '2026-03-10'], $right['dates'], 'BT-7 l\'emporte');

		foreach(['3', '5', '35', '29'] as $code) {
			$right = DeclarationPurchaseLib::getRight($this->mixed($marked + ['vatDueDateCode' => $code], businessProcess: 'B1'));
			$this->assertEquals(DeclarationPurchase::VAT_DUE_DATE_CODE, $right['origin'], $code);
			$this->assertEquals([1 => self::DELIVERY, 2 => self::DELIVERY], $right['dates'], $code.' l\'emporte : le bien à sa livraison');
		}

		foreach(['432', '72'] as $code) {
			$right = DeclarationPurchaseLib::getRight($this->mixed($marked + ['vatDueDateCode' => $code], businessProcess: 'B1'));
			$this->assertEquals(DeclarationPurchase::VAT_DUE_DATE_CODE, $right['origin'], $code);
			$this->assertEquals([1 => NULL, 2 => NULL], $right['dates'], $code);
		}

		foreach(['S1', 'M1', 'B2', 'S2', 'M2'] as $businessProcess) {
			$right = DeclarationPurchaseLib::getRight($this->mixed($marked, businessProcess: $businessProcess));
			$this->assertEquals(DeclarationPurchase::BUSINESS_PROCESS, $right['origin'], $businessProcess);
			$this->assertEquals([1 => NULL, 2 => NULL], $right['dates'], $businessProcess);
		}

		$right = DeclarationPurchaseLib::getRight($this->mixed($marked));
		$this->assertEquals(DeclarationPurchase::LINE_NATURE, $right['origin'], 'sans cadre, l\'origine reste la nature des lignes');

		// Sous le choix de la période, la marque n'est pas lue : le B1 prend sa livraison, avec la marque comme sans elle
		$eInvoicing = $this->mixed($marked + ['vatDeductionChoice' => \invoicing\Invoicing::PERIOD], businessProcess: 'B1');
		$right = DeclarationPurchaseLib::getRight($eInvoicing);
		$this->assertEquals(DeclarationPurchase::USER, $right['origin']);
		$this->assertEquals([1 => self::DELIVERY, 2 => self::DELIVERY], $right['dates'], 'choix de la période sur un B1 d\'un vendeur marqué');
		$this->assertEquals($right, DeclarationPurchaseLib::getRight($eInvoicing, withSupplier: FALSE), 'la même date sans la marque');

	}

	/**
	 * Une facture reçue dit son fournisseur à la TVA sur les encaissements (article 298 bis du CGI, I, 2°) quand elle est
	 * une facture de biens B1 dont le code d'exigibilité est au paiement (432, 72). Le régime de la structure n'y entre
	 * pas : le prédicat ne lit que la facture.
	 */
	public function testSupplierVatOnPaymentStated(): void {

		foreach(['432', '72'] as $code) {
			$this->assertTrue(DeclarationPurchaseLib::isSupplierVatOnPaymentStated($this->invoicing(['vatDueDateCode' => $code], businessProcess: 'B1')), 'B1 + '.$code);
		}

		$cases = [
			'S1 + 432' => $this->invoicing(['vatDueDateCode' => '432'], businessProcess: 'S1'),
			'M1 + 432' => $this->invoicing(['vatDueDateCode' => '432'], businessProcess: 'M1'),
			'B2 + 432, déjà payée' => $this->invoicing(['vatDueDateCode' => '432'], businessProcess: 'B2'),
			'B4 + 432, définitive après acompte' => $this->invoicing(['vatDueDateCode' => '432'], businessProcess: 'B4'),
			'B7 + 432, e-reporting' => $this->invoicing(['vatDueDateCode' => '432'], businessProcess: 'B7'),
			'B8 + 432, multi-vendeurs' => $this->invoicing(['vatDueDateCode' => '432'], businessProcess: 'B8'),
			'sans cadre + 432' => $this->invoicing(['vatDueDateCode' => '432']),
			'B1 sans code' => $this->invoicing(businessProcess: 'B1'),
			'B1 + 3, option pour les débits' => $this->invoicing(['vatDueDateCode' => '3'], businessProcess: 'B1'),
			'B1 + 35, à la livraison' => $this->invoicing(['vatDueDateCode' => '35'], businessProcess: 'B1'),
			'acompte 386' => $this->invoicing(['vatDueDateCode' => '432', 'type' => 386, 'profile' => \invoicing\Invoicing::DEPOSIT], businessProcess: 'B1'),
			'type 386 sans le profil' => $this->invoicing(['vatDueDateCode' => '432', 'type' => 386], businessProcess: 'B1'),
			'profil acompte sans le type' => $this->invoicing(['vatDueDateCode' => '432', 'profile' => \invoicing\Invoicing::DEPOSIT], businessProcess: 'B1'),
			'avoir 381' => $this->invoicing(['vatDueDateCode' => '432', 'type' => 381], businessProcess: 'B1'),
			'avoir en 380 aux totaux négatifs' => $this->invoicing(['vatDueDateCode' => '432', 'priceIncludingVat' => -120.0], businessProcess: 'B1'),
			'autofacture reçue 389' => $this->invoicing(['vatDueDateCode' => '432', 'type' => 389], businessProcess: 'B1'),
			'autofacture émise 389' => $this->invoicing(['vatDueDateCode' => '432', 'type' => 389, 'direction' => \invoicing\Invoicing::OUT], businessProcess: 'B1'),
			'facture de vente' => $this->invoicing(['vatDueDateCode' => '432', 'direction' => \invoicing\Invoicing::OUT], businessProcess: 'B1'),
			'avoir de vente 381' => $this->invoicing(['vatDueDateCode' => '432', 'direction' => \invoicing\Invoicing::OUT, 'type' => 381], businessProcess: 'B1'),
		];

		foreach($cases as $label => $eInvoicing) {
			$this->assertFalse(DeclarationPurchaseLib::isSupplierVatOnPaymentStated($eInvoicing), $label);
		}

	}

	public function testTakenPartOfAMixedInvoice(): void {

		// 100 de bien et 300 de prestation à 20 % : la ventilation porte 400 et 80, le bien en prend le quart
		$eInvoicing = $this->mixed(['vatByRate' => [['vatRate' => 20.0, 'amount' => 400.0, 'vat' => 80.0, 'vatCategoryCode' => 'S']]]);

		$taken = DeclarationPurchaseLib::getTaken($eInvoicing, [1 => self::DELIVERY, 2 => NULL], '2026-03-31', 1.0);

		$this->assertEquals(['rightDate' => self::DELIVERY, 'amountExcludingVat' => 100.0, 'vat' => 20.0, 'vatAsset' => 0.0], $taken);

		// Le droit né après la fin de la période n'est pas pris
		$taken = DeclarationPurchaseLib::getTaken($eInvoicing, [1 => self::DELIVERY, 2 => NULL], '2026-02-28', 1.0);

		$this->assertEquals(['rightDate' => NULL, 'amountExcludingVat' => 0.0, 'vat' => 0.0, 'vatAsset' => 0.0], $taken);

	}

	public function testAssetGoesTo44562(): void {

		// Un tracteur de 1 000 au 2154 et des semences de 500 au 6011, à 20 % : 200 au 44562 (0703), 100 au 44566 (0702)
		$eInvoicing = $this->invoicing(['vatByRate' => [['vatRate' => 20.0, 'amount' => 1500.0, 'vat' => 300.0, 'vatCategoryCode' => 'S']]], [
			1 => [\invoicing\Line::GOOD, 1000.0, 20.0, '2154', 'S'],
			2 => [\invoicing\Line::GOOD, 500.0, 20.0, '6011', 'S'],
		]);

		$taken = DeclarationPurchaseLib::getTaken($eInvoicing, [1 => self::DELIVERY, 2 => self::DELIVERY], '2026-03-31', 1.0);

		$this->assertEquals(['rightDate' => self::DELIVERY, 'amountExcludingVat' => 1500.0, 'vat' => 100.0, 'vatAsset' => 200.0], $taken);

	}

	public function testReverseChargeIsLeftOut(): void {

		// L'autoliquidation (AE) déclare sa taxe ailleurs : seul le taux normal est pris
		$eInvoicing = $this->invoicing(['vatByRate' => [
			['vatRate' => 20.0, 'amount' => 100.0, 'vat' => 20.0, 'vatCategoryCode' => 'S'],
			['vatRate' => 0.0, 'amount' => 500.0, 'vat' => 0.0, 'vatCategoryCode' => 'AE'],
		]], [
			1 => [\invoicing\Line::GOOD, 100.0, 20.0, '6011', 'S'],
			2 => [\invoicing\Line::GOOD, 500.0, 0.0, '6011', 'AE'],
		], businessProcess: 'B1');

		$taken = DeclarationPurchaseLib::getTaken($eInvoicing, DeclarationPurchaseLib::getRight($eInvoicing)['dates'], '2026-03-31', 1.0);

		$this->assertEquals(['rightDate' => self::DELIVERY, 'amountExcludingVat' => 100.0, 'vat' => 20.0, 'vatAsset' => 0.0], $taken);

	}

	/**
	 * Une ligne de groupe et sa ligne de détail (BT-X-7, Factur-X EXTENDED) portent la même base : la taxe se lit dans la
	 * ventilation (BG-23), jamais en additionnant les lignes, et les lignes ne donnent que la part prise. 20 € sur 100 € HT.
	 */
	public function testGroupAndDetailAreNotCountedTwice(): void {

		$eInvoicing = $this->invoicing(['vatByRate' => [['vatRate' => 20.0, 'amount' => 100.0, 'vat' => 20.0, 'vatCategoryCode' => 'S']]], [
			1 => [\invoicing\Line::GOOD, 100.0, 20.0, '2154', 'S'],
			2 => [\invoicing\Line::GOOD, 100.0, 20.0, '2154', 'S'],
		], businessProcess: 'B1');

		$eInvoicing['cLine'][1]['subtype'] = \invoicing\Line::GROUP;
		$eInvoicing['cLine'][2]['subtype'] = \invoicing\Line::DETAIL;

		$taken = DeclarationPurchaseLib::getTaken($eInvoicing, DeclarationPurchaseLib::getRight($eInvoicing)['dates'], '2026-03-31', 1.0);

		$this->assertEquals(['rightDate' => self::DELIVERY, 'amountExcludingVat' => 100.0, 'vat' => 0.0, 'vatAsset' => 20.0], $taken);

	}

	public function testCreditNoteIsNegative(): void {

		$eInvoicing = $this->invoicing(['type' => 381, 'vatByRate' => [['vatRate' => 20.0, 'amount' => 50.0, 'vat' => 10.0, 'vatCategoryCode' => 'S']]], [
			1 => [\invoicing\Line::GOOD, 50.0, 20.0, '6011', 'S'],
		]);

		$taken = DeclarationPurchaseLib::getTaken($eInvoicing, [1 => '2026-03-25'], '2026-03-31', 1.0);

		$this->assertEquals(['rightDate' => '2026-03-25', 'amountExcludingVat' => -50.0, 'vat' => -10.0, 'vatAsset' => 0.0], $taken);

	}

	public function testRemainingRatio(): void {

		$this->assertEquals(1.0, DeclarationPurchaseLib::getRemainingRatio($this->invoicing(), 0.0), 'rien de réglé');

		// Réglée à moitié avant la fin de la période : la trace prend la moitié restante
		$this->assertEquals(0.5, DeclarationPurchaseLib::getRemainingRatio($this->invoicing(['paymentAmount' => 60.0]), 0.0), 'réglée à moitié avant la fin');

		// Réglée entre la fin de la période et le dépôt : due à la fin de la période, elle est prise entière
		$this->assertEquals(1.0, DeclarationPurchaseLib::getRemainingRatio($this->invoicing(['paymentAmount' => 120.0]), 120.0), 'réglée après la fin');

		// Arrivée soldée (BT-115 à zéro, BT-113 au total) : rien ne reste
		$this->assertEquals(0.0, DeclarationPurchaseLib::getRemainingRatio($this->invoicing(['amountDueForPayment' => 0.0, 'paymentDepositAmount' => 120.0]), 0.0), 'arrivée soldée');

		// Définitive après un acompte de 20 : la taxe de l'acompte était exigible à son encaissement (269, 2-a)
		$this->assertEquals(round(100 / 120, 6), round(DeclarationPurchaseLib::getRemainingRatio($this->invoicing(['amountDueForPayment' => 100.0, 'paymentDepositAmount' => 20.0]), 0.0), 6), 'part d\'acompte retirée');

	}

}
?>
