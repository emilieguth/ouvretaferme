<?php
namespace financialYear;

/**
 * Comptes de tiers reconstitués depuis les auxiliaires d'un FEC (ImportLib::extractThirdParties(),
 * createThirdParties(), treatImport()).
 *
 * Un cabinet porte le tiers dans CompAuxNum, à côté du collectif (4010000 + ABCONS). L'import
 * refusait jusqu'ici tout code auxiliaire qu'on ne rattachait pas à un compte du plan, et aucun ne
 * pouvait l'être : un code alphabétique se ramène à 00000000, que isFromClass() refuse face à tout
 * compte. Les 176 codes d'une structure bloquaient ainsi sa reprise. Désormais une ligne à l'engagement
 * garde son collectif en accountNumber, prend le compte du tiers en accountLabel (401ABCON, la forme
 * que ThirdParty::supplierAccountNumber.format exige), et le tiers porte ce numéro.
 *
 * Tout se joue dans l'exercice 2026 de la structure de référence, passé à l'engagement dans la
 * transaction du test. Libellés d'écriture préfixés `zzTiersAi`, tiers nommés `zzTiersAi …`.
 *
 * Lancement : dev/test package=financialYear file=ImportThirdPartyAccount
 */
class ImportThirdPartyAccountTest extends \account\AccountingTest {

	const HEADER = "JournalCode|JournalLib|EcritureNum|EcritureDate|CompteNum|CompteLib|CompAuxNum|CompAuxLib|PieceRef|PieceDate|EcritureLib|Debit|Credit";

	private function setAccountingType(string $accountingType): FinancialYear {

		$eFinancialYear = $this->financialYearByYear('2026');
		$eFinancialYear['accountingType'] = $accountingType;

		FinancialYear::model()->select(['accountingType'])->update($eFinancialYear);
		FinancialYearLib::deleteCache($this->eStructure);

		return $eFinancialYear;

	}

	/**
	 * Traite un FEC fait des lignes données et rend ses écritures, indexées par leur libellé.
	 *
	 * @param array<string> $lines lignes du fichier, sans l'en-tête
	 */
	private function import(array $lines, string $filename = 'zzTiersAi.txt'): \Collection {

		$eFinancialYear = $this->financialYearByYear('2026');

		$eImport = new Import([
			'financialYear' => $eFinancialYear,
			'filename' => $filename,
			'status' => Import::CREATED,
			'financialYearStatus' => NULL,
			'content' => self::HEADER."\n".implode("\n", $lines),
			'rules' => [],
			'warningOpening' => FALSE,
			'warningResume' => FALSE,
			'createdBy' => new \user\User(['id' => 1]),
		]);

		Import::model()->insert($eImport);

		// La file passe la structure entière, dont matchVatOperations() lit le pays
		$eStructure = \structure\StructureLib::getById(self::STRUCTURE);

		$this->assertTrue(ImportLib::treatImport($eStructure, ImportLib::getById($eImport['id'])), 'le fichier est écrit, sans renvoi à l\'utilisateur');

		return \journal\Operation::model()
			->select(['description', 'accountNumber', 'accountLabel', 'thirdParty' => ['name', 'supplierAccountNumber', 'customerAccountNumber']])
			->whereFinancialYear($eFinancialYear)
			->whereDescription('LIKE', 'zzTiersAi%')
			->getCollection(index: 'description');

	}

	/** Le collectif reste le compte, le tiers devient le libellé de compte et porte son numéro. */
	public function testAuxiliaryBecomesThirdPartyAccount(): void {

		$this->setAccountingType(FinancialYear::ACCRUAL);

		$cOperation = $this->import([
			'ACH|Achats|1|20260310|6010000|Achats|||F1|20260310|zzTiersAi achat charge|100,00|0,00',
			'ACH|Achats|1|20260310|4010000|Fournisseurs|ABCONS|zzTiersAi Agribio Conseil|F1|20260310|zzTiersAi achat tiers|0,00|100,00',
			'VEN|Ventes|2|20260311|4110000|Clients|9CLI01|zzTiersAi Client Un|V1|20260311|zzTiersAi vente tiers|50,00|0,00',
			'VEN|Ventes|2|20260311|7010000|Ventes|||V1|20260311|zzTiersAi vente produit|0,00|50,00',
		]);

		$eOperation = $cOperation['zzTiersAi achat tiers'];

		$this->assertEquals('401', $eOperation['accountNumber']);
		$this->assertEquals('401ABCON', $eOperation['accountLabel']);
		$this->assertEquals('zzTiersAi Agribio Conseil', $eOperation['thirdParty']['name']);
		$this->assertEquals('401ABCON', $eOperation['thirdParty']['supplierAccountNumber']);

		$eOperation = $cOperation['zzTiersAi vente tiers'];

		$this->assertEquals('411', $eOperation['accountNumber']);
		$this->assertEquals('4119CLI0', $eOperation['accountLabel']);
		$this->assertEquals('4119CLI0', $eOperation['thirdParty']['customerAccountNumber']);

		$this->assertEquals('601', mb_substr($cOperation['zzTiersAi achat charge']['accountLabel'], 0, 3), 'une ligne sans auxiliaire garde son compte');
		$this->assertTrue($cOperation['zzTiersAi achat charge']['thirdParty']->empty());

	}

	/**
	 * Un code qui porte déjà son collectif ne le reçoit pas une seconde fois : 411CANON reste 411CANON, là où
	 * l'import écrivait 411411CA, et un code plus court se complète par des 0 comme les autres.
	 */
	public function testAuxiliaryWithCollectiveKeepsIt(): void {

		$this->setAccountingType(FinancialYear::ACCRUAL);

		$cOperation = $this->import([
			'VEN|Ventes|1|20260311|4110000|Clients|411CANON|zzTiersAi Client Canon|V1|20260311|zzTiersAi client canon|50,00|0,00',
			'VEN|Ventes|1|20260311|4110000|Clients|411LFC|zzTiersAi Client Court|V1|20260311|zzTiersAi client court|20,00|0,00',
			'VEN|Ventes|1|20260311|7010000|Ventes|||V1|20260311|zzTiersAi vente produit|0,00|70,00',
			'ACH|Achats|2|20260312|6010000|Achats|||F1|20260312|zzTiersAi achat charge|30,00|0,00',
			'ACH|Achats|2|20260312|4010000|Fournisseurs|401ABCONS|zzTiersAi Fournisseur|F1|20260312|zzTiersAi fournisseur|0,00|30,00',
		]);

		$this->assertEquals('411CANON', $cOperation['zzTiersAi client canon']['accountLabel']);
		$this->assertEquals('411CANON', $cOperation['zzTiersAi client canon']['thirdParty']['customerAccountNumber']);
		$this->assertEquals('411LFC00', $cOperation['zzTiersAi client court']['accountLabel']);
		$this->assertEquals('401ABCON', $cOperation['zzTiersAi fournisseur']['accountLabel'], 'le collectif d\'un fournisseur ne se répète pas non plus');

	}

	/** Deux codes qui se rejoignent à cinq caractères prennent deux numéros. */
	public function testCollidingCodesGetDistinctNumbers(): void {

		$this->setAccountingType(FinancialYear::ACCRUAL);

		$cOperation = $this->import([
			'ACH|Achats|1|20260310|6010000|Achats|||F1|20260310|zzTiersAi charge|30,00|0,00',
			'ACH|Achats|1|20260310|4010000|Fournisseurs|0FERM0|zzTiersAi Ferme Zéro|F1|20260310|zzTiersAi tiers zéro|0,00|10,00',
			'ACH|Achats|1|20260310|4010000|Fournisseurs|0FERMA|zzTiersAi Ferme A|F1|20260310|zzTiersAi tiers a|0,00|20,00',
		]);

		$this->assertEquals('4010FERM', $cOperation['zzTiersAi tiers zéro']['accountLabel']);
		$this->assertEquals('4010FER1', $cOperation['zzTiersAi tiers a']['accountLabel']);
		$this->assertDiffer($cOperation['zzTiersAi tiers zéro']['thirdParty']['id'], $cOperation['zzTiersAi tiers a']['thirdParty']['id']);

	}

	/**
	 * Un numéro que la fiche refuserait passe au candidat suivant : le compte 4017 du plan s'écrit 40170000
	 * au journal, et 401DUPON commence le numéro 401DUPONAA d'un tiers.
	 */
	public function testANumberTheFormRefusesIsSkipped(): void {

		$this->setAccountingType(FinancialYear::ACCRUAL);

		// Sans build(), qui vérifierait la classe saisie et ses collisions : le test pose exactement le compte court dont il éprouve la rencontre
		\account\AccountLib::create(new \account\Account([
			'financialYear' => $this->financialYearByYear('2026'),
			'class' => '4017',
			'description' => 'zzTiersAi compte court',
			'custom' => TRUE,
			'visible' => TRUE,
			'status' => \account\Account::ACTIVE,
			'createdBy' => new \user\User(['id' => 1]),
		]));

		$eThirdParty = new \thirdParty\ThirdParty();
		$eThirdParty->build(['name', 'supplierAccountNumber'], ['name' => 'zzTiersAi Dupont existant', 'supplierAccountNumber' => 'DUPONAA']);
		\thirdParty\ThirdPartyLib::create($eThirdParty);

		$cOperation = $this->import([
			'ACH|Achats|1|20260310|6010000|Achats|||F1|20260310|zzTiersAi charge|30,00|0,00',
			'ACH|Achats|1|20260310|4010000|Fournisseurs|7|zzTiersAi Sept|F1|20260310|zzTiersAi tiers sept|0,00|10,00',
			'ACH|Achats|1|20260310|4010000|Fournisseurs|DUPON|zzTiersAi Dupont repris|F1|20260310|zzTiersAi tiers dupont|0,00|20,00',
		]);

		$this->assertEquals('40170001', $cOperation['zzTiersAi tiers sept']['accountLabel'], '40170000 est le libellé au journal du compte 4017');
		$this->assertEquals('401DUPO1', $cOperation['zzTiersAi tiers dupont']['accountLabel'], '401DUPON commence 401DUPONAA');

	}

	/** Un code repris par un import précédent garde son numéro et son tiers. */
	public function testSecondImportReusesNumber(): void {

		$this->setAccountingType(FinancialYear::ACCRUAL);

		$cOperationFirst = $this->import([
			'ACH|Achats|1|20260310|6010000|Achats|||F1|20260310|zzTiersAi premier charge|10,00|0,00',
			'ACH|Achats|1|20260310|4010000|Fournisseurs|ABCONS|zzTiersAi Agribio Conseil|F1|20260310|zzTiersAi premier tiers|0,00|10,00',
		], 'zzTiersAi1.txt');

		$cOperationSecond = $this->import([
			'ACH|Achats|2|20260410|6010000|Achats|||F2|20260410|zzTiersAi second charge|20,00|0,00',
			'ACH|Achats|2|20260410|4010000|Fournisseurs|ABCONS|zzTiersAi Agribio Conseil|F2|20260410|zzTiersAi second tiers|0,00|20,00',
		], 'zzTiersAi2.txt');

		$this->assertEquals('401ABCON', $cOperationSecond['zzTiersAi second tiers']['accountLabel'], 'le numéro pris par le premier import ne pousse pas le second vers 401ABCO1');
		$this->assertEquals($cOperationFirst['zzTiersAi premier tiers']['thirdParty']['id'], $cOperationSecond['zzTiersAi second tiers']['thirdParty']['id']);

	}

	/** Un tiers de la structure au même nom reçoit le numéro au lieu d'être doublé. */
	public function testNamesakeWithoutNumberReceivesIt(): void {

		$this->setAccountingType(FinancialYear::ACCRUAL);

		$eThirdParty = new \thirdParty\ThirdParty(['name' => 'zzTiersAi Agribio Conseil']);
		\thirdParty\ThirdPartyLib::create($eThirdParty);

		$cOperation = $this->import([
			'ACH|Achats|1|20260310|6010000|Achats|||F1|20260310|zzTiersAi charge|10,00|0,00',
			'ACH|Achats|1|20260310|4010000|Fournisseurs|ABCONS|zzTiersAi Agribio Conseil|F1|20260310|zzTiersAi tiers|0,00|10,00',
		]);

		$this->assertEquals($eThirdParty['id'], $cOperation['zzTiersAi tiers']['thirdParty']['id']);
		$this->assertEquals('401ABCON', $cOperation['zzTiersAi tiers']['thirdParty']['supplierAccountNumber']);

	}

	/** Un tiers de la structure au même nom, déjà numéroté, prête son numéro au lieu d'être doublé. */
	public function testNamesakeWithNumberLendsIt(): void {

		$this->setAccountingType(FinancialYear::ACCRUAL);

		$eThirdParty = new \thirdParty\ThirdParty(['name' => 'zzTiersAi Agribio Conseil', 'supplierAccountNumber' => '401ZZOLD']);
		\thirdParty\ThirdPartyLib::create($eThirdParty);

		$cOperation = $this->import([
			'ACH|Achats|1|20260310|6010000|Achats|||F1|20260310|zzTiersAi charge|10,00|0,00',
			'ACH|Achats|1|20260310|4010000|Fournisseurs|ABCONS|ZZTIERSAI AGRIBIO CONSEIL |F1|20260310|zzTiersAi tiers|0,00|10,00',
		]);

		$this->assertEquals('401ZZOLD', $cOperation['zzTiersAi tiers']['accountLabel']);
		$this->assertEquals($eThirdParty['id'], $cOperation['zzTiersAi tiers']['thirdParty']['id']);

	}

	/**
	 * Deux codes d'un même tiers, dans un fichier (0AMA00 et 0GROUP pour GROUPAMA) ou d'un exercice à
	 * l'autre (0AJP00 puis AJPIMM), mènent au même compte.
	 */
	public function testTwoCodesOfOneThirdPartyShareAccount(): void {

		$this->setAccountingType(FinancialYear::ACCRUAL);

		$cOperationFirst = $this->import([
			'ACH|Achats|1|20260310|6010000|Achats|||F1|20260310|zzTiersAi premier charge|30,00|0,00',
			'ACH|Achats|1|20260310|4010000|Fournisseurs|0AMA00|zzTiersAi Groupama|F1|20260310|zzTiersAi premier code a|0,00|10,00',
			'ACH|Achats|1|20260310|4010000|Fournisseurs|0GROUP|zzTiersAi Groupama |F1|20260310|zzTiersAi premier code b|0,00|20,00',
		], 'zzTiersAi1.txt');

		$cOperationSecond = $this->import([
			'ACH|Achats|2|20260410|6010000|Achats|||F2|20260410|zzTiersAi second charge|20,00|0,00',
			'ACH|Achats|2|20260410|4010000|Fournisseurs|GRPAMA|zzTiersAi Groupama|F2|20260410|zzTiersAi second code|0,00|20,00',
		], 'zzTiersAi2.txt');

		$accountLabel = $cOperationFirst['zzTiersAi premier code a']['accountLabel'];

		$this->assertEquals('4010AMA0', $accountLabel);
		$this->assertEquals($accountLabel, $cOperationFirst['zzTiersAi premier code b']['accountLabel'], 'deux codes au même libellé dans un fichier');
		$this->assertEquals($accountLabel, $cOperationSecond['zzTiersAi second code']['accountLabel'], 'un code nouveau d\'un exercice suivant');
		$this->assertEquals($cOperationFirst['zzTiersAi premier code a']['thirdParty']['id'], $cOperationSecond['zzTiersAi second code']['thirdParty']['id']);

	}

	/** En trésorerie, l'auxiliaire ne bloque plus l'import et la ligne reste sur son compte. */
	public function testCashKeepsCollectiveAccount(): void {

		$this->setAccountingType(FinancialYear::CASH);

		$cOperation = $this->import([
			'ACH|Achats|1|20260310|6010000|Achats|||F1|20260310|zzTiersAi charge|10,00|0,00',
			'ACH|Achats|1|20260310|4010000|Fournisseurs|ABCONS|zzTiersAi Agribio Conseil|F1|20260310|zzTiersAi tiers|0,00|10,00',
		]);

		$this->assertEquals('40100000', $cOperation['zzTiersAi tiers']['accountLabel'], 'extractLineElements() ramène le compte à huit caractères');
		$this->assertTrue($cOperation['zzTiersAi tiers']['thirdParty']->empty());

	}

}
?>
