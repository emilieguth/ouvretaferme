<?php
namespace preaccounting;

/**
 * Une facture reçue dont les lignes de groupe (sous-type GROUP, BT-X-8) reprennent la somme de leurs lignes de
 * détail : seules les lignes de détail, ou sans sous-type, entrent dans les totaux (règle BR-FREXT-CO-13 de la norme
 * XP Z12-012, annexe A V1.2, citée dans `invoicing\BusinessRuleUi`). Une ligne de groupe ne se classe pas, ne pèse
 * dans aucune répartition par compte et ne porte aucune base de TVA (`invoicing\Line::isAccountable()`).
 *
 * La facture du décor a la forme de celle qui a révélé le défaut : deux groupes à deux taux, 848,95 HT à 5,5 % pour
 * trois lignes de détail en 607 (300,00 + 400,00 + 148,95) et 549,51 HT à 10 % pour deux lignes en 6061
 * (349,51 + 200,00), soit 1 398,46 HT. La TVA de chaque taux, arrondie au centime, fait 46,69 (848,95 × 5,5 %
 * = 46,692) et 54,95 (549,51 × 10 % = 54,951), soit 101,64 et 1 500,10 TTC. Le premier groupe est classé en 2154,
 * un autre compte que ses lignes de détail, et une immobilisation ; le second n'a pas de compte.
 *
 * Les montants attendus, posés à la main :
 * - assujettie, chaque compte reçoit le HT de ses lignes de détail, 848,95 en 607 et 549,51 en 6061, rien en 2154 ;
 *   compté avec le groupe, le taux de 5,5 % se partageait par moitié entre 607 et 2154 ;
 * - non assujettie, la TVA entre dans la charge sous un seul taux : 848,95 × 1,055 = 895,642 et 549,51 × 1,1 = 604,461,
 *   ramenés au TTC de 1 500,10, soit 895,64 en 607 et 604,46 en 6061 ;
 * - au livre des recettes, tout achat s'écrit au compte d'achats : le partage par compte ne s'y voit pas, et le cas
 *   vérifie seulement que rien n'entre en 2154.
 *
 * Lancement : dev/test package=preaccounting file=InvoicingGroupLine
 */
class InvoicingGroupLineTest extends AssetPurchaseFixtureTest {

	private const ACCOUNT_DETAIL_REDUCED = '607';
	private const ACCOUNT_DETAIL_INTERMEDIATE = '6061';
	private const ACCOUNT_GROUP = '2154';

	/** Les quatre régimes : la répartition par compte de la pièce de la facture ne lit que les lignes de détail. */
	public function testEachRegime(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat): void {

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			$label = $accountingMode.' '.($hasVat ? 'assujettie' : 'non assujettie');
			$isCashReceipts = ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS);

			$eInvoicing = $this->createGrouped();

			$aggregated = $this->aggregateFec($this->linesOf($this->generate($eInvoicing), $eInvoicing['id']));

			$this->assertEquals(0.0, $this->sumFromClass($aggregated, self::ACCOUNT_GROUP), $label.' : le compte du groupe ne reçoit rien');

			if($isCashReceipts === FALSE) {

				$this->assertEquals($hasVat ? 848.95 : 895.64, $this->sumFromClass($aggregated, self::ACCOUNT_DETAIL_REDUCED), $label.' : le compte des lignes de détail à 5,5 % reçoit tout leur taux');
				$this->assertEquals($hasVat ? 549.51 : 604.46, $this->sumFromClass($aggregated, self::ACCOUNT_DETAIL_INTERMEDIATE), $label.' : le compte des lignes de détail à 10 % reçoit tout leur taux');
				$this->assertEquals($hasVat ? 101.64 : 0.0, $this->sumFromClass($aggregated, '4456'), $label.' : la TVA de la facture, inchangée');
				$this->assertEquals(-1500.10, $this->sumFromClass($aggregated, '40'), $label.' : le fournisseur porte le TTC');

				// Les lignes à classer de l'écran des achats : les cinq lignes de détail, jamais un groupe
				$this->assertEquals(5, $this->countMissing($eInvoicing, TRUE), $label.' : cinq lignes à classer, réglées comprises');
				$this->assertEquals(0, $this->countMissing($eInvoicing, FALSE), $label.' : le groupe sans compte n\'attend aucun compte');

			}

		});

		// La structure connectée mémoïse son assujettissement au-delà de la transaction du test
		$this->setHasVat(TRUE);

	}

	/**
	 * La TVA déductible de la facture (BG-23, `DeclarationPurchaseLib::getTaken()`) : le groupe classé en
	 * immobilisation ne déplace aucune base vers le 44562, et un groupe sans unité, lu comme une prestation sous un
	 * code d'exigibilité à l'émission, n'avance aucune taxe à la date de la facture.
	 */
	public function testVatBase(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);
		$this->setHasVat(TRUE);

		$eInvoicing = $this->createGrouped();
		$date = $eInvoicing['date'];

		// Un bien livré à la date de la facture (cadre B1) : toute la taxe, et rien au 44562
		$eInvoicing['vatDueDate'] = NULL;
		$eInvoicing['vatDueDateCode'] = NULL;
		$eInvoicing['vatDeductionChoice'] = NULL;
		$eInvoicing['seller'] = new \thirdParty\ThirdParty();
		$eInvoicing['raw'] = ['process_control' => ['business_process_type' => 'B1']];

		$right = \vat\DeclarationPurchaseLib::getRight($eInvoicing);

		$this->assertEquals(5, count($right['dates']), 'seules les lignes de détail ont une date de droit');

		$this->assertEquals(
			['rightDate' => $date, 'amountExcludingVat' => 1398.46, 'vat' => 101.64, 'vatAsset' => 0.0],
			\vat\DeclarationPurchaseLib::getTaken($eInvoicing, $right['dates'], $date, 1.0),
			'la taxe de la facture entière, aucune part en immobilisation'
		);

		// Facture double (M1), taxe exigible à l'émission, livraison le lendemain de la période : les biens attendent leur
		// livraison, et le groupe, sans unité donc une prestation, n'avance rien à la date de la facture
		$eInvoicing['vatDueDateCode'] = \invoicing\InvoicingSetting::VAT_DUE_DATE_UBL_INVOICE_ISSUE;
		$eInvoicing['raw'] = [
			'process_control' => ['business_process_type' => 'M1'],
			'delivery_information' => ['delivery_date' => date('Y-m-d', strtotime($date.' + 1 day'))],
		];

		$right = \vat\DeclarationPurchaseLib::getRight($eInvoicing);

		$this->assertEquals(
			['rightDate' => NULL, 'amountExcludingVat' => 0.0, 'vat' => 0.0, 'vatAsset' => 0.0],
			\vat\DeclarationPurchaseLib::getTaken($eInvoicing, $right['dates'], $date, 1.0),
			'rien de pris avant la livraison'
		);

		$this->setHasVat(TRUE);

	}

	/**
	 * Une ligne de groupe n'est pas un article : le dictionnaire des natures ne l'apprend pas
	 * (`DictionaryItemLib::prepareByInvoicing()`), et l'approbation partielle envoyée à la plateforme (MDG-43) ne
	 * compte que le TTC des lignes de détail, 300,00 × 1,055 + 400,00 × 1,055 + 148,95 × 1,055 = 316,50 + 422,00 +
	 * 157,14 = 895,64 à 5,5 %, et 349,51 × 1,1 + 200,00 × 1,1 = 384,46 + 220,00 = 604,46 à 10 %.
	 */
	public function testNotAnArticle(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);
		$this->setHasVat(TRUE);

		$eInvoicing = $this->createGrouped();

		// Le vendeur du décor n'a pas de SIREN, sans lequel aucun article n'entre au dictionnaire
		$cInvoicingDictionary = \invoicing\InvoicingLib::getByDirection(\invoicing\Invoicing::IN, $eInvoicing);
		$cInvoicingDictionary->first()['seller']['siren'] = '123456782';

		$this->assertEquals(
			['pommes', 'poires', 'coings', 'carottes', 'poireaux'],
			array_map(fn(string $key) => explode('|', $key)[1], array_keys(\company\DictionaryItemLib::prepareByInvoicing($cInvoicingDictionary)->getArrayCopy())),
			'le dictionnaire apprend les cinq lignes de détail'
		);

		$this->assertEquals(
			[
				['currency_code' => 'EUR', 'amount' => 895.64, 'type_code' => \invoicing\InvoicingSetting::AMOUNT_APPROVED_INCLUDING_VAT, 'value_percent' => 5.5],
				['currency_code' => 'EUR', 'amount' => 604.46, 'type_code' => \invoicing\InvoicingSetting::AMOUNT_APPROVED_INCLUDING_VAT, 'value_percent' => 10.0],
			],
			\invoicing\EventLib::buildPartialApprovalReportedData($eInvoicing['cLine'], $eInvoicing['cLine']->getIds()),
			'l\'approbation de toutes les lignes compte le TTC des lignes de détail'
		);

	}

	/**
	 * La facture du décor, datée du jour et réglée par un virement du jour rapproché, relue comme l'export la lit.
	 * Les lignes de détail sont des biens (une unité), les groupes n'en ont pas, comme le connecteur de la plateforme
	 * les lit.
	 */
	private function createGrouped(): \invoicing\Invoicing {

		// Le plan de la structure ne porte que les sous-comptes qu'elle a créés : sans eux, l'export écrirait ces lignes
		// sans compte, et le cas ne verrait pas ce que chacun reçoit
		$this->openAccount(self::ACCOUNT_DETAIL_INTERMEDIATE, 'Fournitures non stockables');
		$this->openAccount(self::ACCOUNT_GROUP, 'Matériel industriel');

		$eInvoicing = $this->createInvoicingIn(1500.10, 5.5, [
			'priceExcludingVat' => 1398.46,
			'vat' => 101.64,
			'vatByRate' => [
				['vatRate' => 5.5, 'amount' => 848.95, 'vat' => 46.69, 'vatCategoryCode' => 'S'],
				['vatRate' => 10.0, 'amount' => 549.51, 'vat' => 54.95, 'vatCategoryCode' => 'S'],
			],
		]);

		// Les lignes que le décor pose par taux font place à celles de la facture
		\invoicing\Line::model()->whereInvoicing($eInvoicing)->delete();

		$lines = [
			['Fruits', \invoicing\Line::GROUP, 848.95, 5.5, self::ACCOUNT_GROUP, \invoicing\Line::SERVICE],
			['Pommes', \invoicing\Line::DETAIL, 300.00, 5.5, self::ACCOUNT_DETAIL_REDUCED, \invoicing\Line::GOOD],
			['Poires', \invoicing\Line::DETAIL, 400.00, 5.5, self::ACCOUNT_DETAIL_REDUCED, \invoicing\Line::GOOD],
			['Coings', \invoicing\Line::DETAIL, 148.95, 5.5, self::ACCOUNT_DETAIL_REDUCED, \invoicing\Line::GOOD],
			['Légumes', \invoicing\Line::GROUP, 549.51, 10.0, NULL, \invoicing\Line::SERVICE],
			['Carottes', \invoicing\Line::DETAIL, 349.51, 10.0, self::ACCOUNT_DETAIL_INTERMEDIATE, \invoicing\Line::GOOD],
			['Poireaux', \invoicing\Line::DETAIL, 200.00, 10.0, self::ACCOUNT_DETAIL_INTERMEDIATE, \invoicing\Line::GOOD],
		];

		foreach($lines as $position => [$name, $subtype, $amount, $vatRate, $accountNumber, $nature]) {

			// Écrite comme la synchronisation l'écrit (`SuperpdpSynchronizer`), sans `build()` : la ligne vient de la
			// plateforme, aucun formulaire ne la saisit
			\invoicing\LineLib::createIgnore(new \invoicing\Line([
				'invoicing' => $eInvoicing,
				'identifier' => (string)($position + 1),
				'subtype' => $subtype,
				'name' => $name,
				'description' => '',
				'netPriceExcludingVat' => $amount,
				'netPriceIncludingVat' => round($amount * (1 + $vatRate / 100), 2),
				'vatRate' => $vatRate,
				'vatCode' => 'S',
				'nature' => $nature,
				'accountNumber' => $accountNumber,
			]));

		}

		$this->createPaymentOnInvoicing($eInvoicing, 1500.10, $this->createCashflowOnBankAccount(\bank\Cashflow::DEBIT, 1500.10, 'Virement fournisseur du décor'));

		$eInvoicing = InvoicingLib::getByIds([$eInvoicing['id']])->first();
		InvoicingLib::attachItemsToLines(new \Collection([$eInvoicing]));

		return $eInvoicing;

	}

	/** Les lignes de la facture que l'écran des achats du mois du règlement propose de classer. */
	private function countMissing(\invoicing\Invoicing $eInvoicing, bool $withSettled): int {

		$from = $this->getPaymentMonth();

		$cItemMissing = ResumeLib::getMissingAccounts($this->getStructureAccounting(), 'invoicing', $from, date('Y-m-t', strtotime($from)), \invoicing\Invoicing::IN, withSettled: $withSettled);

		$lines = [];

		foreach($cItemMissing as $eItemMissing) {
			foreach($eItemMissing['cLineCouple'] as $eLine) {
				if($eLine['invoicing']->is($eInvoicing)) {
					$lines[$eLine['id']] = TRUE;
				}
			}
		}

		return count($lines);

	}

}
?>
