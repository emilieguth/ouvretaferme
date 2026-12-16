<?php
namespace financialYear;

/**
 * Reprise des lettres de lettrage d'un FEC à l'import (ImportLib::treatImport(),
 * LetteringLib::prepareFromFec()), arbitrée le 06/10/2026 sur la planche « Reprise des
 * lettres de lettrage » : tous les comptes, la lettre du cabinet gardée sauf collision, la date de la
 * dernière ligne quand le cabinet n'en donne pas, un groupe qui ne se solde pas repris en partiel et
 * tiers par tiers, et seulement sur un exercice où l'engagement est ouvert.
 *
 * Mesuré sur les FEC des cabinets le même jour : 31 % des lettres resservent sur un autre compte du
 * même exercice, et 11 structures sur 15 ne donnent pas la date de lettrage.
 *
 * Le fichier est traité pour de bon dans l'exercice 2026 de la structure de référence, dans la
 * transaction du test. Ses libellés portent le préfixe `zzLetAi` pour ne lire que ses écritures.
 *
 * Lancement : dev/test package=financialYear file=ImportLettering
 */
class ImportLetteringTest extends \account\AccountingTest {

	const HEADER = "JournalCode|JournalLib|EcritureNum|EcritureDate|CompteNum|CompteLib|CompAuxNum|CompAuxLib|PieceRef|PieceDate|EcritureLib|Debit|Credit|EcritureLet|DateLet|ValidDate|Montantdevise|Idevise";

	/**
	 * Traite un FEC fait des lignes données et rend la lettre et la date de lettrage de chaque ligne,
	 * indexées par son libellé.
	 *
	 * @param array<string> $lines lignes du fichier, sans l'en-tête
	 * @return array<string, array{lettering: ?string, letteredAt: ?string}>
	 */
	private function import(array $lines, string $filename = 'zzLetAi.txt'): array {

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

		$eStructure = \structure\StructureLib::getById(self::STRUCTURE);

		$this->assertTrue(ImportLib::treatImport($eStructure, ImportLib::getById($eImport['id'])), 'le fichier est écrit, sans renvoi à l\'utilisateur');

		$letterings = [];

		foreach(\journal\Operation::model()
			->select(['description', 'lettering', 'letteredAt'])
			->whereFinancialYear($eFinancialYear)
			->whereDescription('LIKE', 'zzLetAi%')
			->getCollection() as $eOperation) {

			$letterings[$eOperation['description']] = ['lettering' => $eOperation['lettering'], 'letteredAt' => $eOperation['letteredAt']];

		}

		return $letterings;

	}

	/** Un groupe soldé garde la lettre du cabinet et prend la date de sa dernière ligne, sur tous les comptes. */
	public function testSettledGroupKeepsLetterAndTakesLastDate(): void {

		$letterings = $this->import([
			'ACH|Achats|1|20260310|6010000|Achats|||F1|20260310|zzLetAi achat charge|100,00|0,00||||',
			'ACH|Achats|1|20260310|4010000|Fournisseurs|||F1|20260310|zzLetAi achat tiers|0,00|100,00|AAB||||',
			'OD|OD|2|20260402|4010000|Fournisseurs|||R1|20260402|zzLetAi règlement tiers|100,00|0,00|AAB||||',
			'OD|OD|2|20260402|5120000|Banque|||R1|20260402|zzLetAi règlement banque|0,00|100,00||||',
			'OD|OD|3|20260405|4670000|Autres comptes|||V1|20260405|zzLetAi virement départ|50,00|0,00|C||||',
			'OD|OD|3|20260405|5120000|Banque|||V1|20260405|zzLetAi virement banque|0,00|50,00||||',
			'OD|OD|4|20260407|4670000|Autres comptes|||V2|20260407|zzLetAi virement arrivée|0,00|50,00|C||||',
			'OD|OD|4|20260407|5120000|Banque|||V2|20260407|zzLetAi virement banque 2|50,00|0,00||||',
		]);

		$this->assertEquals('AAB', $letterings['zzLetAi achat tiers']['lettering'], 'la lettre du cabinet est gardée');
		$this->assertEquals('AAB', $letterings['zzLetAi règlement tiers']['lettering']);
		$this->assertEquals('2026-04-02', $letterings['zzLetAi achat tiers']['letteredAt'], 'sans DateLet, la date de la dernière ligne du groupe');
		$this->assertEquals('2026-04-02', $letterings['zzLetAi règlement tiers']['letteredAt']);

		$this->assertEquals('C', $letterings['zzLetAi virement départ']['lettering'], 'un compte hors tiers garde aussi sa lettre');
		$this->assertEquals('2026-04-07', $letterings['zzLetAi virement arrivée']['letteredAt']);

		$this->assertEquals(NULL, $letterings['zzLetAi achat charge']['lettering'], 'une ligne sans lettre reste sans lettre');
		$this->assertEquals(NULL, $letterings['zzLetAi achat charge']['letteredAt']);

	}

	/** La date de lettrage du cabinet, quand il la donne, est gardée. */
	public function testCabinetDateIsKept(): void {

		$letterings = $this->import([
			'ACH|Achats|1|20260310|6010000|Achats|||F1|20260310|zzLetAi achat charge|100,00|0,00||||',
			'ACH|Achats|1|20260310|4010000|Fournisseurs|||F1|20260310|zzLetAi achat tiers|0,00|100,00|AAB|20260430|||',
			'OD|OD|2|20260402|4010000|Fournisseurs|||R1|20260402|zzLetAi règlement tiers|100,00|0,00|AAB|20260430|||',
			'OD|OD|2|20260402|5120000|Banque|||R1|20260402|zzLetAi règlement banque|0,00|100,00||||',
		]);

		$this->assertEquals('2026-04-30', $letterings['zzLetAi achat tiers']['letteredAt']);
		$this->assertEquals('2026-04-30', $letterings['zzLetAi règlement tiers']['letteredAt']);

	}

	/**
	 * Le cabinet compte ses lettres par compte : la même lettre sur un fournisseur et un client fait
	 * deux groupes, et le second prend une lettre de notre suite. Un code sans lettre aussi.
	 */
	public function testCollidingLetterIsReplaced(): void {

		$letterings = $this->import([
			'ACH|Achats|1|20260310|6010000|Achats|||F1|20260310|zzLetAi achat charge|100,00|0,00||||',
			'ACH|Achats|1|20260310|4010000|Fournisseurs|||F1|20260310|zzLetAi achat tiers|0,00|100,00|AAB||||',
			'OD|OD|2|20260402|4010000|Fournisseurs|||R1|20260402|zzLetAi achat règlement|100,00|0,00|AAB||||',
			'OD|OD|2|20260402|5120000|Banque|||R1|20260402|zzLetAi achat banque|0,00|100,00||||',
			'VEN|Ventes|3|20260312|4110000|Clients|||V1|20260312|zzLetAi vente tiers|120,00|0,00|AAB||||',
			'VEN|Ventes|3|20260312|7010000|Ventes|||V1|20260312|zzLetAi vente produit|0,00|120,00||||',
			'OD|OD|4|20260403|4110000|Clients|||R2|20260403|zzLetAi vente règlement|0,00|120,00|AAB||||',
			'OD|OD|4|20260403|5120000|Banque|||R2|20260403|zzLetAi vente banque|120,00|0,00||||',
			'OD|OD|5|20260405|4670000|Autres comptes|||W1|20260405|zzLetAi virement départ|50,00|0,00|12||||',
			'OD|OD|5|20260405|5120000|Banque|||W1|20260405|zzLetAi virement banque|0,00|50,00||||',
			'OD|OD|6|20260407|4670000|Autres comptes|||W2|20260407|zzLetAi virement arrivée|0,00|50,00|12||||',
			'OD|OD|6|20260407|5120000|Banque|||W2|20260407|zzLetAi virement banque 2|50,00|0,00||||',
		]);

		$supplier = $letterings['zzLetAi achat tiers']['lettering'];
		$customer = $letterings['zzLetAi vente tiers']['lettering'];
		$transfer = $letterings['zzLetAi virement départ']['lettering'];

		$this->assertEquals('AAB', $supplier, 'le premier groupe garde la lettre du cabinet');
		$this->assertDiffer('AAB', $customer, 'le second en prend une autre');
		$this->assertEquals($customer, $letterings['zzLetAi vente règlement']['lettering'], 'les lignes du second groupe restent ensemble');
		$this->assertTrue(preg_match('/^[A-Z]{2,}$/', $customer) === 1, 'une lettre de notre suite, en majuscules');

		$this->assertTrue(preg_match('/^[A-Z]{2,}$/', $transfer) === 1, 'un code sans lettre est remplacé');
		$this->assertDiffer($customer, $transfer, 'deux groupes, deux lettres');
		$this->assertEquals($transfer, $letterings['zzLetAi virement arrivée']['lettering']);

	}

	/** Une lettre déjà portée dans l'exercice, par un import précédent, n'est pas reprise une seconde fois. */
	public function testLetterTakenInFinancialYearIsReplaced(): void {

		$this->import([
			'ACH|Achats|1|20260310|6010000|Achats|||F1|20260310|zzLetAi premier charge|100,00|0,00||||',
			'ACH|Achats|1|20260310|4010000|Fournisseurs|||F1|20260310|zzLetAi premier tiers|0,00|100,00|AAB||||',
			'OD|OD|2|20260402|4010000|Fournisseurs|||R1|20260402|zzLetAi premier règlement|100,00|0,00|AAB||||',
			'OD|OD|2|20260402|5120000|Banque|||R1|20260402|zzLetAi premier banque|0,00|100,00||||',
		], 'zzLetAi-1.txt');

		$letterings = $this->import([
			'ACH|Achats|1|20260510|6010000|Achats|||F2|20260510|zzLetAi second charge|40,00|0,00||||',
			'ACH|Achats|1|20260510|4010000|Fournisseurs|||F2|20260510|zzLetAi second tiers|0,00|40,00|aab||||',
			'OD|OD|2|20260602|4010000|Fournisseurs|||R2|20260602|zzLetAi second règlement|40,00|0,00|aab||||',
			'OD|OD|2|20260602|5120000|Banque|||R2|20260602|zzLetAi second banque|0,00|40,00||||',
		], 'zzLetAi-2.txt');

		$this->assertEquals('AAB', $letterings['zzLetAi premier tiers']['lettering']);
		$this->assertDiffer('AAB', $letterings['zzLetAi second tiers']['lettering'], 'la casse ne sépare pas deux lettres');
		$this->assertEquals($letterings['zzLetAi second tiers']['lettering'], $letterings['zzLetAi second règlement']['lettering']);

	}

	/**
	 * Un groupe qui ne se solde pas est repris en partiel : en minuscules, sans date. Une lettre partagée
	 * par deux comptes auxiliaires d'un collectif est coupée tiers par tiers.
	 */
	public function testUnsettledGroupIsPartialByThirdParty(): void {

		$letterings = $this->import([
			'ACH|Achats|1|20260310|6010000|Achats|||F1|20260310|zzLetAi acompte charge|500,00|0,00||||',
			'ACH|Achats|1|20260310|4010000|Fournisseurs|||F1|20260310|zzLetAi acompte facture|0,00|500,00|ABC||||',
			'OD|OD|2|20260402|4010000|Fournisseurs|||R1|20260402|zzLetAi acompte règlement|200,00|0,00|ABC||||',
			'OD|OD|2|20260402|5120000|Banque|||R1|20260402|zzLetAi acompte banque|0,00|200,00||||',
			'ACH|Achats|3|20260311|6010000|Achats|||F2|20260311|zzLetAi auxiliaires charge|90,00|0,00||||',
			'ACH|Achats|3|20260311|4010000|Fournisseurs|FZZA|Fournisseur A|F2|20260311|zzLetAi auxiliaire A facture|0,00|60,00|ABD||||',
			'ACH|Achats|3|20260311|4010000|Fournisseurs|FZZB|Fournisseur B|F2|20260311|zzLetAi auxiliaire B facture|0,00|30,00|ABD||||',
			'OD|OD|4|20260403|4010000|Fournisseurs|FZZA|Fournisseur A|R2|20260403|zzLetAi auxiliaire A règlement|60,00|0,00|ABD||||',
			'OD|OD|4|20260403|5120000|Banque|||R2|20260403|zzLetAi auxiliaires banque|0,00|60,00||||',
		]);

		$this->assertEquals('abc', $letterings['zzLetAi acompte facture']['lettering'], 'en minuscules');
		$this->assertEquals('abc', $letterings['zzLetAi acompte règlement']['lettering']);
		$this->assertEquals(NULL, $letterings['zzLetAi acompte facture']['letteredAt'], 'sans date : les lignes restent ouvertes');
		$this->assertEquals(NULL, $letterings['zzLetAi acompte règlement']['letteredAt']);

		$supplierA = $letterings['zzLetAi auxiliaire A facture'];
		$supplierB = $letterings['zzLetAi auxiliaire B facture'];

		$this->assertEquals('ABD', $supplierA['lettering'], 'le tiers soldé garde la lettre en majuscules');
		$this->assertEquals('2026-04-03', $supplierA['letteredAt']);
		$this->assertEquals($supplierA, $letterings['zzLetAi auxiliaire A règlement']);
		$this->assertDiffer('ABD', strtoupper((string)$supplierB['lettering']), 'l\'autre tiers fait son propre groupe');
		$this->assertTrue($supplierB['lettering'] === strtolower((string)$supplierB['lettering']) and $supplierB['letteredAt'] === NULL, 'seul et non soldé, il est partiel');

	}

	/** Sans engagement ouvert sur l'exercice, les lettres sont jetées comme avant. */
	public function testNoLetteringWithoutAccrual(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		// Le décor ferme l'engagement sur l'exercice : aucun formulaire ne change ce type sur un exercice
		// qui porte des écritures, build() le refuserait, et c'est la porte que le test éprouve
		FinancialYear::model()->update($eFinancialYear, ['accountingType' => FinancialYear::CASH]);
		FinancialYearLib::deleteCache($this->eStructure);

		$letterings = $this->import([
			'ACH|Achats|1|20260310|6010000|Achats|||F1|20260310|zzLetAi achat charge|100,00|0,00||||',
			'ACH|Achats|1|20260310|4010000|Fournisseurs|||F1|20260310|zzLetAi achat tiers|0,00|100,00|AAB||||',
			'OD|OD|2|20260402|4010000|Fournisseurs|||R1|20260402|zzLetAi règlement tiers|100,00|0,00|AAB||||',
			'OD|OD|2|20260402|5120000|Banque|||R1|20260402|zzLetAi règlement banque|0,00|100,00||||',
		]);

		$this->assertEquals(NULL, $letterings['zzLetAi achat tiers']['lettering']);
		$this->assertEquals(NULL, $letterings['zzLetAi règlement tiers']['letteredAt']);

	}

}
?>
