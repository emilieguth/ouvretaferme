<?php
namespace preaccounting;

/**
 * La livraison répartie entre les biens d'une facture reçue (I4 du sujet « une immobilisation depuis une
 * ligne », bout 5a) : la part de chaque bien entre dans son écriture, ce qu'aucune part ne prend reste dans
 * le compte de la livraison. Seuls les coûts directement attribuables au bien entrent dans sa valeur
 * (PCG art. 213-8).
 *
 * La facture du décor est celle de la planche validée le 22/10 : une tronçonneuse à 1 240,00 HT, un
 * taille-haie à 620,00 HT et une livraison à 35,00 HT, toutes à 20 %, soit 1 895,00 HT, 379,00 de TVA et
 * 2 274,00 TTC. Les montants attendus sont posés à la main depuis elle :
 * - au prorata du HT, 35,00 × 1 240 / 1 860 = 23,333… arrondi à 23,33, le taille-haie prenant le reste,
 *   11,67 ; les biens s'écrivent 1 240,00 + 23,33 = 1 263,33 et 620,00 + 11,67 = 631,67 ;
 * - 10,00 laissés en charge, les 25,00 restants donnent 16,67 et 8,33, et les biens 1 256,67 et 628,33 ;
 * - non assujettie, le TTC entre dans la valeur : 1 488,00 + 23,33 × 1,2 = 1 516,00 au centime, et
 *   744,00 + 11,67 × 1,2 = 758,00, soit 2 274,00 ensemble.
 *
 * Lancement : dev/test package=preaccounting file=AssetFeeShare
 */
class AssetFeeShareTest extends AssetPurchaseFixtureTest {

	private const ACCOUNT_ASSET = '2154';
	private const ACCOUNT_ASSET_OTHER = '2183';
	private const ACCOUNT_FEE = '6241';
	private const ACCOUNT_FEE_OTHER = '6061';
	private const ACCOUNT_SUPPLIES = '6063';
	private const ACCOUNT_AMORTIZATION = '28154';
	private const SUPPLIER = '40';

	/** La proposition de répartition (I4b), sans base : le prorata, la charge, le bien seul et les centimes. */
	public function testProposal(): void {

		$eLineFee = new \invoicing\Line(['netPriceExcludingVat' => 35.00]);

		$cLineAsset = $this->lines([1 => 1240.00, 2 => 620.00]);

		$this->assertEquals([1 => 23.33, 2 => 11.67, 'charge' => 0.0], \invoicing\LineShareLib::getProposal($eLineFee, $cLineAsset), 'au prorata du HT, le dernier bien prend le reste');
		$this->assertEquals([1 => 16.67, 2 => 8.33, 'charge' => 10.0], \invoicing\LineShareLib::getProposal($eLineFee, $cLineAsset, 10.00), 'la charge sort d\'abord, le reste au prorata');
		$this->assertEquals([1 => 35.00, 'charge' => 0.0], \invoicing\LineShareLib::getProposal($eLineFee, $this->lines([1 => 1240.00])), 'un seul bien prend tout');

		$eLineCent = new \invoicing\Line(['netPriceExcludingVat' => 0.01]);

		$this->assertEquals([1 => 0.0, 2 => 0.0, 3 => 0.01, 'charge' => 0.0], \invoicing\LineShareLib::getProposal($eLineCent, $this->lines([1 => 100.00, 2 => 100.00, 3 => 100.00])), 'un centime entre trois biens égaux');

		// 0,02 entre quatre biens égaux arrondit chaque part à 0,01 : sans plafond au reste, le dernier
		// prendrait −0,01
		$proposal = \invoicing\LineShareLib::getProposal(new \invoicing\Line(['netPriceExcludingVat' => 0.02]), $this->lines([1 => 100.00, 2 => 100.00, 3 => 100.00, 4 => 100.00]));

		$this->assertEquals(0.02, round(array_sum($proposal), 2), 'deux centimes entre quatre biens : la somme est juste');
		$this->assertEquals([], array_filter($proposal, fn(float $amount) => $amount < 0.0), 'et aucune part n\'est négative');

	}

	/**
	 * Les quatre régimes, la livraison entièrement répartie puis 10,00 laissés en charge : chaque part
	 * entre dans l'écriture de son bien, la charge dans le compte de la livraison, et le livre des recettes
	 * écrit tout en achats.
	 */
	public function testEachRegime(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat): void {

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			$label = $accountingMode.' '.($hasVat ? 'assujettie' : 'non assujettie');
			$isCashReceipts = ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS);

			// Le livre des recettes écrit tout en achats (`RatioTransactionLib::getAccountFromItem()`), une
			// structure non assujettie porte le TTC
			$byRegime = fn(mixed $vat, mixed $withoutVat, mixed $cashReceipts) => $isCashReceipts ? $cashReceipts : ($hasVat ? $vat : $withoutVat);

			[$eInvoicing, $eLineFee, $eLineChainsaw, $eLineHedge] = $this->createDelivery();

			$this->distribute($eLineFee, [$eLineChainsaw['id'] => '23.33', $eLineHedge['id'] => '11.67', 'charge' => '0']);

			$document = $this->documentOf($eInvoicing);
			$aggregated = $this->aggregateFec($document);

			$chainsaw = 'Tronçonneuse · '.$eInvoicing['number'];
			$hedge = 'Taille-haie · '.$eInvoicing['number'];

			$this->assertEquals(
				$byRegime([[$chainsaw, 1263.33], [$hedge, 631.67]], [[$chainsaw, 1516.00], [$hedge, 758.00]], []),
				$this->assetEntriesOf($document),
				$label.' : chaque bien porte sa part de la livraison'
			);
			$this->assertEquals(0, $this->countFromClass($document, self::ACCOUNT_FEE), $label.' : une livraison entièrement répartie n\'écrit aucune ligne en 6241, pas même à zéro');
			$this->assertEquals($isCashReceipts ? 0.0 : -2274.00, $this->sumFromClass($aggregated, self::SUPPLIER), $label.' : le fournisseur porte le TTC de la facture');

			if($isCashReceipts === FALSE) {
				$this->assertEquals($hasVat ? 379.00 : 0.0, $this->sumFromClass($aggregated, '4456'), $label.' : la TVA de la facture, inchangée');
			}

			// 10,00 laissés en charge
			$this->distribute($eLineFee, [$eLineChainsaw['id'] => '16.67', $eLineHedge['id'] => '8.33', 'charge' => '10']);

			$document = $this->documentOf($eInvoicing);

			$this->assertEquals(
				$byRegime([[$chainsaw, 1256.67], [$hedge, 628.33]], [[$chainsaw, 1508.00], [$hedge, 754.00]], []),
				$this->assetEntriesOf($document),
				$label.' : avec une charge, les biens portent les parts restantes'
			);
			$this->assertEquals(
				$byRegime(10.00, 12.00, 0.0),
				$this->sumFromClass($this->aggregateFec($document), self::ACCOUNT_FEE),
				$label.' : la charge reste dans le compte de la livraison'
			);

		});

		// La structure connectée mémoïse son assujettissement au-delà de la transaction du test
		$this->setHasVat(TRUE);

	}

	/**
	 * Hors de l'écriture par bien (clôtures, cahier de caisse), la part prend quand même le compte de son
	 * bien : une charge à payer écrirait sinon en 6241 ce que l'import écrit en 2154.
	 */
	public function testShareKeepsAssetAccountWithoutSplit(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);
		$this->setHasVat(TRUE);

		[$eInvoicing, $eLineFee, $eLineChainsaw, $eLineHedge] = $this->createDelivery();

		$this->distribute($eLineFee, [$eLineChainsaw['id'] => '16.67', $eLineHedge['id'] => '8.33', 'charge' => '10']);

		$eInvoicing = InvoicingLib::getByIds([$eInvoicing['id']])->first();

		$this->assertEquals([self::ACCOUNT_ASSET => [1885.00, 377.00], self::ACCOUNT_FEE => [10.00, 2.00]], $this->accountTotalsOf($eInvoicing, FALSE), 'les parts restent en 2154 sans écriture par bien');
		$this->assertEquals($this->accountTotalsOf($eInvoicing, FALSE), $this->accountTotalsOf($eInvoicing, TRUE), 'et chaque compte garde son HT et sa TVA, ses biens découpés ou non');

	}

	/**
	 * En trésorerie, deux règlements de 1 137,00 : chaque pièce porte la moitié de chaque bien, parts
	 * comprises, et aucune écriture de livraison. Les deux pièces font ensemble ce que font deux biens qui
	 * porteraient d'eux-mêmes 1 263,33 et 631,67 HT, et le HT des biens au centime.
	 *
	 * Chaque pièce de règlement découpe par bien la part qu'elle paie et arrondit pour elle seule
	 * (`RatioTransactionLib::splitByAssets()`, bout 3) : 631,665 s'arrondit deux fois à 631,67, et rien
	 * ne solde un bien d'une pièce à l'autre. La part de livraison n'y ajoute aucun arrondi, ce que prouve
	 * la comparaison avec les deux biens sans livraison.
	 */
	public function testCashPartialPayments(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->setAccountingType(\financialYear\FinancialYear::CASH);
		$this->setHasVat(TRUE);

		[$eInvoicing, $eLineFee, $eLineChainsaw, $eLineHedge, $ePaymentFirst] = $this->createDelivery(1137.00);

		$this->distribute($eLineFee, [$eLineChainsaw['id'] => '23.33', $eLineHedge['id'] => '11.67', 'charge' => '0']);

		[$eInvoicing, $ePaymentLast] = $this->addPayment($eInvoicing, 1137.00);

		// Les mêmes biens sans livraison, leur HT portant déjà la part
		[$eInvoicingWithout, $ePaymentWithoutFirst] = $this->createPurchase([
			[self::ACCOUNT_ASSET, 1516.00, ['name' => 'Tronçonneuse', 'netPriceExcludingVat' => 1263.33]],
			[self::ACCOUNT_ASSET, 758.00, ['name' => 'Taille-haie', 'netPriceExcludingVat' => 631.67]],
		], 1137.00);

		[$eInvoicingWithout, $ePaymentWithoutLast] = $this->addPayment($eInvoicingWithout, 1137.00);

		$this->import($this->getPaymentMonth());

		$totals = $this->assetTotalsOf($eInvoicing, [$ePaymentFirst, $ePaymentLast]);

		$this->assertEquals($this->assetTotalsOf($eInvoicingWithout, [$ePaymentWithoutFirst, $ePaymentWithoutLast]), $totals, 'les parts écrivent ce qu\'écriraient deux biens qui les porteraient d\'eux-mêmes');
		$this->assertEquals(1895.00, round(array_sum($totals), 2), 'les biens portent ensemble tout le HT de la facture, au centime');
		$this->assertTrue(abs($totals['Tronçonneuse'] - 1263.33) <= 0.01 and abs($totals['Taille-haie'] - 631.67) <= 0.01, 'chaque bien à un centime près de sa valeur');

	}

	/**
	 * Le HT de chaque bien sur les pièces des règlements d'une facture, par nom de ligne : chaque pièce
	 * importée, équilibrée, porte une écriture par bien et aucune de livraison.
	 *
	 * @return array<string, float>
	 */
	private function assetTotalsOf(\invoicing\Invoicing $eInvoicing, array $payments): array {

		$totals = [];

		foreach($payments as $position => $ePayment) {

			$label = $eInvoicing['number'].', règlement '.($position + 1);
			$hash = \payment\PaymentLib::getById($ePayment['id'])['accountingHash'];

			if($this->assertDiffer(NULL, $hash, $label.' : importé') === FALSE) {
				continue;
			}

			$entries = $this->assetOperationsOf($hash);

			$this->assertEquals(['Tronçonneuse · '.$eInvoicing['number'], 'Taille-haie · '.$eInvoicing['number']], array_column($entries, 0), $label.' : une écriture par bien');
			$this->assertTrue(abs($entries[0][1] - 631.665) <= 0.005 and abs($entries[1][1] - 315.835) <= 0.005, $label.' : la moitié de chaque bien');
			$this->assertEquals(0.0, round(array_sum($this->aggregateOperations($hash)), 2), $label.' : pièce équilibrée');
			$this->assertEquals(0.0, $this->sumFromClass($this->aggregateOperations($hash), self::ACCOUNT_FEE), $label.' : aucune écriture de livraison');

			foreach($entries as [$description, $amount]) {
				$name = mb_substr($description, 0, mb_strpos($description, ' · '));
				$totals[$name] = round(($totals[$name] ?? 0.0) + $amount, 2);
			}

		}

		return $totals;

	}

	/**
	 * Un HT de document qui ne fait pas la somme de ses lignes (remise de document, BG-20, de 10,00) : le
	 * redressement au taux solde, et le fournisseur crédité par la facture est celui que son règlement
	 * solde, au centime.
	 */
	public function testDocumentAllowance(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);
		$this->setHasVat(TRUE);

		$properties = [
			'priceExcludingVat' => 1885.00,
			'priceIncludingVat' => 2262.00,
			'netPriceIncludingVat' => 2262.00,
			'paymentAmount' => 2262.00,
			'vat' => 377.00,
			'vatByRate' => [['vatRate' => 20.0, 'amount' => 1885.00, 'vat' => 377.00]],
		];

		[$eInvoicing, $eLineFee, $eLineChainsaw, $eLineHedge, $ePayment] = $this->createDelivery(2262.00, $properties);

		$this->distribute($eLineFee, [$eLineChainsaw['id'] => '23.33', $eLineHedge['id'] => '11.67', 'charge' => '0']);

		$eInvoicing = InvoicingLib::getByIds([$eInvoicing['id']])->first();

		$this->assertEquals($this->accountTotalsOf($eInvoicing, FALSE), $this->accountTotalsOf($eInvoicing, TRUE), 'chaque compte garde son HT et sa TVA, ses biens découpés ou non');

		$fec = $this->generate($eInvoicing);
		$document = $this->linesOf($fec, $eInvoicing['id']);

		$this->assertEquals(1885.00, round(array_sum(array_column($this->assetEntriesOf($document), 1)), 2), 'les biens portent tout le HT du document');
		$this->assertEquals(0.0, $this->sumFromClass($this->aggregateFec(array_merge($document, $this->linesOf($fec, $ePayment['id']))), self::SUPPLIER), 'le fournisseur est soldé au centime sur les deux pièces');

	}

	/**
	 * Trois comptes qui arrondissent, 2154, 2183 et 6063, et une remise de document de 10,05 (HT de 1 985,00
	 * pour 1 995,05 de lignes) : la livraison entièrement répartie n'a aucune entrée, pas même celle des
	 * centimes que la dernière clé du taux prend au redressement, découpée par bien ou non.
	 */
	public function testFullyDistributedLeavesNoRounding(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);
		$this->setHasVat(TRUE);

		$properties = [
			'priceExcludingVat' => 1985.00,
			'priceIncludingVat' => 2382.00,
			'netPriceIncludingVat' => 2382.00,
			'paymentAmount' => 2382.00,
			'vat' => 397.00,
			'vatByRate' => [['vatRate' => 20.0, 'amount' => 1985.00, 'vat' => 397.00]],
		];

		[$eInvoicing, $eLineFee, $eLineChainsaw, $eLineHedge] = $this->createDelivery(properties: $properties);

		$eLineHedge['accountNumber'] = self::ACCOUNT_ASSET_OTHER;
		\invoicing\LineLib::update($eLineHedge, ['accountNumber']);

		$this->createLine($eLineFee, ['name' => 'Fournitures', 'accountNumber' => self::ACCOUNT_SUPPLIES, 'netPriceExcludingVat' => 100.05, 'netPriceIncludingVat' => 120.06]);

		$this->distribute($eLineFee, [$eLineChainsaw['id'] => '23.33', $eLineHedge['id'] => '11.67', 'charge' => '0']);

		$eInvoicing = InvoicingLib::getByIds([$eInvoicing['id']])->first();

		foreach([FALSE => 'non découpée', TRUE => 'découpée par bien'] as $splitAssets => $label) {
			$this->assertEquals([], array_filter(array_keys($this->accountTotalsOf($eInvoicing, (bool)$splitAssets)), fn($account) => str_starts_with((string)$account, self::ACCOUNT_FEE)), 'ventilation '.$label.' : aucune entrée en 6241');
		}

		$this->assertEquals(0, $this->countFromClass($this->documentOf($eInvoicing), self::ACCOUNT_FEE), 'la pièce n\'a aucune ligne en 6241');

	}

	/** Une somme fausse, une part négative, des biens qui ne sont plus ceux de l'écran : rien ne s'écrit. */
	public function testValidation(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		[, $eLineFee, $eLineChainsaw, $eLineHedge] = $this->createDelivery();

		$this->assertEquals(
			[['LineShare::amount.sum', ['sum' => 30.0, 'total' => 35.0], 'amount']],
			$this->distributeFails($eLineFee, [$eLineChainsaw['id'] => '20', $eLineHedge['id'] => '10', 'charge' => '0']),
			'une somme fausse dit les deux montants, sous le tableau'
		);
		$this->assertEquals([], $this->sharesOf($eLineFee), 'et n\'écrit rien');

		$this->assertEquals(
			[['LineShare::amount.check', 'amount['.$eLineHedge['id'].']']],
			array_map(fn(array $fail) => [$fail[0], $fail[2]], $this->distributeFails($eLineFee, [$eLineChainsaw['id'] => '36', $eLineHedge['id'] => '-1', 'charge' => '0'])),
			'une part négative est refusée sous son champ'
		);
		$this->assertEquals([], $this->sharesOf($eLineFee), 'et n\'écrit rien');

		// Une somme fausse après une répartition valide laisse la répartition valide
		$this->distribute($eLineFee, [$eLineChainsaw['id'] => '23.33', $eLineHedge['id'] => '11.67', 'charge' => '0']);
		$this->distributeFails($eLineFee, [$eLineChainsaw['id'] => '20', $eLineHedge['id'] => '10', 'charge' => '0']);

		$this->assertEquals([$eLineChainsaw['id'] => 23.33, $eLineHedge['id'] => 11.67], $this->sharesOf($eLineFee), 'la dernière répartition valide reste');

		// Un bien d'une autre facture, d'un autre taux, un amortissement : l'écran ne montre plus ce que la base porte
		[, , $eLineElsewhere] = $this->createDelivery();

		$eLineOtherRate = $this->createLine($eLineFee, ['name' => 'Débroussailleuse', 'accountNumber' => self::ACCOUNT_ASSET, 'netPriceExcludingVat' => 500.00, 'netPriceIncludingVat' => 550.00, 'vatRate' => 10.0]);
		$eLineAmortization = $this->createLine($eLineFee, ['name' => 'Reprise', 'accountNumber' => self::ACCOUNT_AMORTIZATION]);

		foreach([
			'un bien d\'une autre facture' => $eLineElsewhere,
			'un bien d\'un autre taux' => $eLineOtherRate,
			'une ligne d\'amortissement' => $eLineAmortization,
		] as $case => $eLineIllegitimate) {

			$this->assertEquals(
				['Purchase::goodsChanged'],
				array_column($this->distributeFails($eLineFee, [$eLineChainsaw['id'] => '23.33', $eLineHedge['id'] => '11.67', $eLineIllegitimate['id'] => '0', 'charge' => '0']), 0),
				$case.' : le geste est refusé'
			);

		}

		$this->assertEquals(['Purchase::goodsChanged'], array_column($this->distributeFails($eLineFee, [$eLineChainsaw['id'] => '35', 'charge' => '0']), 0), 'un bien de l\'écran manque : le geste est refusé');
		$this->assertEquals([$eLineChainsaw['id'] => 23.33, $eLineHedge['id'] => 11.67], $this->sharesOf($eLineFee), 'aucun refus n\'a touché la répartition');

		// Une part nulle ne s'écrit pas : le taille-haie ne reçoit rien
		$this->distribute($eLineFee, [$eLineChainsaw['id'] => '35', $eLineHedge['id'] => '0', 'charge' => '0']);

		$this->assertEquals([$eLineChainsaw['id'] => 35.0], $this->sharesOf($eLineFee), 'une part nulle ne s\'écrit pas');

		// Une facture émise peut porter une ligne en classe 2, la cession d'un bien : rien ne s'y répartit
		[, $eLineFeeOut, $eLineChainsawOut, $eLineHedgeOut] = $this->createDelivery(properties: ['direction' => \invoicing\Invoicing::OUT]);

		$this->assertEquals(
			['Purchase::goodsChanged'],
			array_column($this->distributeFails($eLineFeeOut, [$eLineChainsawOut['id'] => '23.33', $eLineHedgeOut['id'] => '11.67', 'charge' => '0']), 0),
			'une facture émise : le geste est refusé'
		);
		$this->assertEquals([], $this->sharesOf($eLineFeeOut), 'et n\'écrit rien');

	}

	/**
	 * La remise de la livraison à sa proposition de charge (I4e), un cas par chemin d'écriture du compte,
	 * et l'acceptation de la proposition d'un bien, qui la garde.
	 */
	public function testResetPaths(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$shares = fn(\invoicing\Line $eLineChainsaw, \invoicing\Line $eLineHedge) => [$eLineChainsaw['id'] => '23.33', $eLineHedge['id'] => '11.67', 'charge' => '0'];

		// Le compte du bien passe à un autre compte d'immobilisation, puis à une charge
		foreach([self::ACCOUNT_ASSET_OTHER, self::ACCOUNT_SUPPLIES] as $accountNumber) {

			[, $eLineFee, $eLineChainsaw, $eLineHedge] = $this->createDelivery();

			$this->distribute($eLineFee, $shares($eLineChainsaw, $eLineHedge));

			$eLineChainsaw['accountNumber'] = $accountNumber;
			\invoicing\LineLib::update($eLineChainsaw, ['accountNumber']);

			$this->assertEquals([[], NULL], [$this->sharesOf($eLineFee), $this->accountOf($eLineFee)], 'bien passé en '.$accountNumber.' : la livraison retrouve sa proposition, entière');

		}

		// Le bien sort de son groupe
		[, $eLineFee, $eLineChainsaw, $eLineHedge] = $this->createDelivery();

		$this->distribute($eLineFee, $shares($eLineChainsaw, $eLineHedge));

		\invoicing\LineLib::removeAccountNumber($eLineHedge);

		$this->assertEquals([[], NULL], [$this->sharesOf($eLineFee), $this->accountOf($eLineFee)], 'bien sorti : la livraison retrouve sa proposition, entière');

		// La livraison change de compte depuis la facture
		[, $eLineFee, $eLineChainsaw, $eLineHedge] = $this->createDelivery();

		$this->distribute($eLineFee, $shares($eLineChainsaw, $eLineHedge));

		\invoicing\LineLib::updateCollection(new \Collection([$eLineFee['id'] => $eLineFee]), new \invoicing\Line(['accountNumber' => self::ACCOUNT_FEE_OTHER]), ['accountNumber']);

		$this->assertEquals([[], self::ACCOUNT_FEE_OTHER], [$this->sharesOf($eLineFee), $this->accountOf($eLineFee)], 'livraison passée en 6061 : ses parts partent, son nouveau compte reçoit tout');

		// « Ne plus répartir »
		[, $eLineFee, $eLineChainsaw, $eLineHedge] = $this->createDelivery();

		$this->distribute($eLineFee, $shares($eLineChainsaw, $eLineHedge));

		\invoicing\LineShareLib::resetByLine($eLineFee);

		$this->assertEquals([[], NULL], [$this->sharesOf($eLineFee), $this->accountOf($eLineFee)], 'ne plus répartir : la livraison retrouve sa proposition, entière');

		// La réinitialisation de la comptabilité efface le plan qui portait le bien
		[, $eLineFee, $eLineChainsaw, $eLineHedge] = $this->createDelivery();

		$this->distribute($eLineFee, $shares($eLineChainsaw, $eLineHedge));

		\invoicing\LineLib::removeAccountNumbers([self::ACCOUNT_FEE]);

		$this->assertEquals([[], self::ACCOUNT_FEE], [$this->sharesOf($eLineFee), $this->accountOf($eLineFee)], 'réinitialisation : les parts partent avec le compte du bien');

		// Le compte proposé d'un bien accepté (rien, puis 2154) ne change rien
		[, $eLineFee, $eLineChainsaw, $eLineHedge] = $this->createDelivery(lineProperties: ['accountNumber' => NULL]);

		$this->distribute($eLineFee, $shares($eLineChainsaw, $eLineHedge), [$eLineChainsaw['id'] => self::ACCOUNT_ASSET]);

		\invoicing\LineLib::updateCollection(new \Collection([$eLineChainsaw['id'] => $eLineChainsaw]), new \invoicing\Line(['accountNumber' => self::ACCOUNT_ASSET]), ['accountNumber']);

		$this->assertEquals([$eLineChainsaw['id'] => 23.33, $eLineHedge['id'] => 11.67], $this->sharesOf($eLineFee), 'la proposition du bien acceptée garde les parts');

		// Le même geste qui réécrit le compte déjà posé ne change rien non plus
		\invoicing\LineLib::update($eLineHedge, ['accountNumber']);

		$this->assertEquals([$eLineChainsaw['id'] => 23.33, $eLineHedge['id'] => 11.67], $this->sharesOf($eLineFee), 'le compte du bien réécrit à l\'identique garde les parts');

		// Une livraison seulement proposée reçoit son compte à la répartition : la passer ensuite à une
		// autre charge retire ses parts, comme depuis un compte posé
		[, $eLineFee, $eLineChainsaw, $eLineHedge] = $this->createDelivery();

		\invoicing\LineLib::removeAccountNumber($eLineFee);

		$this->distribute($eLineFee, $shares($eLineChainsaw, $eLineHedge), [$eLineFee['id'] => self::ACCOUNT_FEE]);

		$this->assertEquals(self::ACCOUNT_FEE, $this->accountOf($eLineFee), 'la livraison répartie reçoit son compte proposé');

		\invoicing\LineLib::updateCollection(new \Collection([$eLineFee['id'] => $eLineFee]), new \invoicing\Line(['accountNumber' => self::ACCOUNT_FEE_OTHER]), ['accountNumber']);

		$this->assertEquals([[], self::ACCOUNT_FEE_OTHER], [$this->sharesOf($eLineFee), $this->accountOf($eLineFee)], 'livraison proposée passée en 6061 : ses parts partent');

		// Un bien seulement proposé reçoit son compte à la répartition (CL-I4-08), un bien sans part le garde
		// proposé
		[, $eLineFee, $eLineChainsaw, $eLineHedge] = $this->createDelivery(lineProperties: ['accountNumber' => NULL, 'proposedAccountNumber' => self::ACCOUNT_ASSET]);

		$this->distribute($eLineFee, [$eLineChainsaw['id'] => '0', $eLineHedge['id'] => '35', 'charge' => '0'], [$eLineChainsaw['id'] => self::ACCOUNT_ASSET]);

		$this->assertEquals(NULL, $this->accountOf($eLineChainsaw), 'un bien sans part reste seulement proposé');

		$this->distribute($eLineFee, $shares($eLineChainsaw, $eLineHedge), [$eLineChainsaw['id'] => self::ACCOUNT_ASSET]);

		$this->assertEquals(self::ACCOUNT_ASSET, $this->accountOf($eLineChainsaw), 'un bien qui reçoit une part reçoit son compte proposé');

		// Une réinitialisation qui garde 2154 et 6241 garde les parts
		\invoicing\LineLib::removeAccountNumbers([self::ACCOUNT_ASSET, self::ACCOUNT_FEE]);

		$this->assertEquals([$eLineChainsaw['id'] => 23.33, $eLineHedge['id'] => 11.67], $this->sharesOf($eLineFee), 'réinitialisation qui garde 2154 et 6241 : les parts restent');

		// La même qui ne garde que 6241 vide le compte du bien, et ses parts partent
		\invoicing\LineLib::removeAccountNumbers([self::ACCOUNT_FEE]);

		$this->assertEquals([], $this->sharesOf($eLineFee), 'réinitialisation qui ne garde que 6241 : les parts partent');

	}

	/**
	 * La facture du décor, réglée quand un montant est dit, et ses trois lignes relues : la livraison, la
	 * tronçonneuse et le taille-haie. `$lineProperties` s'applique à la tronçonneuse.
	 *
	 * @return array{0: \invoicing\Invoicing, 1: \invoicing\Line, 2: \invoicing\Line, 3: \invoicing\Line, 4: \payment\Payment}
	 */
	private function createDelivery(?float $paid = NULL, array $properties = [], array $lineProperties = []): array {

		[$eInvoicing, $ePayment] = $this->createPurchase([
			[self::ACCOUNT_ASSET, 1488.00, $lineProperties + ['name' => 'Tronçonneuse']],
			[self::ACCOUNT_ASSET, 744.00, ['name' => 'Taille-haie']],
			[self::ACCOUNT_FEE, 42.00, ['name' => 'Livraison']],
		], $paid, $properties);

		$cLine = $this->getLines($eInvoicing);

		return [$eInvoicing, $cLine['Livraison'], $cLine['Tronçonneuse'], $cLine['Taille-haie'], $ePayment];

	}

	/** Une ligne de plus sur la facture d'une ligne donnée, à 20 % et 100,00 HT sauf ce que `$properties` dit. */
	private function createLine(\invoicing\Line $eLineSibling, array $properties): \invoicing\Line {

		$eLine = new \invoicing\Line($properties + [
			'invoicing' => $eLineSibling['invoicing'],
			'identifier' => (string)mt_rand(100, 999999),
			'description' => '',
			'netPriceExcludingVat' => 100.00,
			'netPriceIncludingVat' => 120.00,
			'vatRate' => 20.0,
		]);

		\invoicing\LineLib::createIgnore($eLine);

		return $eLine;

	}

	/** Les lignes d'une facture par nom, avec ce que la répartition et l'apprentissage de la nature lisent. */
	private function getLines(\invoicing\Invoicing $eInvoicing): \Collection {

		return \invoicing\Line::model()
			->select(['id', 'subtype', 'name', 'accountNumber', 'proposedAccountNumber', 'dictionaryNature', 'vatRate', 'netPriceExcludingVat', 'invoicing' => ['profile', 'direction']])
			->whereInvoicing($eInvoicing)
			->getCollection(index: 'name');

	}

	/** Des lignes de bien sans base, pour la proposition : leur id et leur HT. */
	private function lines(array $amounts): \Collection {

		$cLine = new \Collection();

		foreach($amounts as $id => $amount) {
			$cLine[$id] = new \invoicing\Line(['id' => $id, 'netPriceExcludingVat' => $amount]);
		}

		return $cLine;

	}

	/**
	 * La répartition, avec les lignes seulement proposées que l'étape des comptes accepterait : la ligne
	 * n'a ici ni nature ni règle à apprendre, donc l'acceptation se réduit aux colonnes du compte.
	 *
	 * @param array<int, string> $accountsProposed le compte proposé, par id de ligne
	 */
	private function distribute(\invoicing\Line $eLineFee, array $amounts, array $accountsProposed = []): void {

		$cLineAccepted = new \Collection();

		foreach($accountsProposed as $id => $accountNumber) {
			$cLineAccepted[$id] = new \invoicing\Line([
				'id' => $id,
				'accountNumber' => $accountNumber,
				'proposedAccountNumber' => $accountNumber,
				'proposedAccountOrigin' => NULL,
			]);
		}

		\invoicing\LineShareLib::distribute($eLineFee, ['amount' => $amounts], $cLineAccepted, \preaccounting\PurchaseLib::PROPERTIES_ACCEPT);

	}

	/** Les refus d'une répartition, en nom, arguments et champ. */
	private function distributeFails(\invoicing\Line $eLineFee, array $amounts): array {

		$fw = new \FailWatch();

		try {
			$this->distribute($eLineFee, $amounts);
		} catch(\FailAction) {
		}

		return array_map(fn(array $fail) => [$fail[1], $fail[2], $fail[3]], $fw->get());

	}

	/** @return array<int, float> les parts écrites d'une ligne de frais, par id de ligne de bien */
	private function sharesOf(\invoicing\Line $eLineFee): array {

		$shares = [];

		$cLineShare = \invoicing\LineShare::model()
			->select(['lineAsset', 'amount'])
			->whereLine($eLineFee)
			->sort(['lineAsset' => SORT_ASC])
			->getCollection();

		foreach($cLineShare as $eLineShare) {
			$shares[$eLineShare['lineAsset']['id']] = $eLineShare['amount'];
		}

		return $shares;

	}

	private function accountOf(\invoicing\Line $eLine): ?string {

		return \invoicing\Line::model()
			->select('accountNumber')
			->whereId($eLine['id'])
			->get()['accountNumber'];

	}

	/** La pièce de la facture, relue avec ses parts. */
	private function documentOf(\invoicing\Invoicing $eInvoicing): array {

		$eInvoicing = InvoicingLib::getByIds([$eInvoicing['id']])->first();

		return $this->linesOf($this->generate($eInvoicing), $eInvoicing['id']);

	}

	/** Le HT et la TVA de chaque compte dans la ventilation de la facture à l'engagement, ses biens découpés ou non. */
	private function accountTotalsOf(\invoicing\Invoicing $eInvoicing, bool $splitAssets): array {

		$ratio = new RatioTransactionLib($eInvoicing, $this->getAccounts(), cPayment: new \Collection(), isAccrual: TRUE, splitAssets: $splitAssets);

		$byAccount = [];

		foreach($ratio->getByVat() as $byVat) {
			foreach($byVat['splitByPayments'] as $byPayment) {
				foreach($byPayment['splitByAccounts'] as $entry) {
					$byAccount[$entry['account']] ??= [0.0, 0.0];
					$byAccount[$entry['account']] = [round($byAccount[$entry['account']][0] + $entry['amountExcludingVat'], 2), round($byAccount[$entry['account']][1] + $entry['vat'], 2)];
				}
			}
		}

		return $byAccount;

	}

	/** Le nombre de lignes d'une pièce dont le compte part de cette classe, une ligne à zéro comprise. */
	private function countFromClass(array $lines, string $class): int {

		return count(array_filter($lines, fn(array $line) => \account\AccountLabelLib::isFromClass((string)$line[FecLib::FEC_COLUMN_ACCOUNT_LABEL], $class)));

	}

	/** Les lignes de bien d'une pièce (classe 2 hors 28), dans leur ordre, en libellé et solde signé. */
	private function assetEntriesOf(array $lines): array {

		$entries = [];

		foreach($lines as $line) {

			$accountLabel = $line[FecLib::FEC_COLUMN_ACCOUNT_LABEL];

			if($accountLabel !== '' and \asset\AssetLib::isAsset($accountLabel)) {
				$entries[] = [$line[FecLib::FEC_COLUMN_DESCRIPTION], round($line[FecLib::FEC_COLUMN_DEBIT] - $line[FecLib::FEC_COLUMN_CREDIT], 2)];
			}

		}

		return $entries;

	}

	/** Les écritures de bien importées sous ce hash (classe 2 hors 28), dans leur ordre, en libellé et solde signé. */
	private function assetOperationsOf(string $hash): array {

		$cOperation = \journal\Operation::model()
			->select(['accountLabel', 'description', 'amount', 'type'])
			->whereHash($hash)
			->whereAccountLabel('LIKE', \account\AccountSetting::ASSET_GENERAL_CLASS.'%')
			->sort(['id' => SORT_ASC])
			->getCollection();

		$entries = [];

		foreach($cOperation as $eOperation) {

			if(\asset\AssetLib::isAsset($eOperation['accountLabel'])) {
				$signed = ($eOperation['type'] === \journal\Operation::DEBIT) ? $eOperation['amount'] : -$eOperation['amount'];
				$entries[] = [$eOperation['description'], round($signed, 2)];
			}

		}

		return $entries;

	}

}
?>
