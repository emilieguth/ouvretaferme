<?php
namespace financialYear;

/**
 * Les écritures déséquilibrées d'un FEC, contrôlées au dépôt par ImportLib::extractBalance(), et
 * la clé qui réunit les lignes d'une écriture (ImportLib::getEntryKey()), la même pour le dépôt et pour
 * treatImport(). Le contrôle de la reprise (FecVerifyLib::verifyEntries()) compte les écritures en base
 * par hash, et un hash par cette clé : tant qu'une seule méthode la forme, le dépôt et la reprise
 * relèvent les mêmes écritures.
 *
 * Les FEC sont inventés. Le dernier cas écrit pour de bon dans l'exercice 2026 de la structure de
 * référence, dans la transaction du test, ses libellés portant le préfixe `zzUnbalancedAi`.
 *
 * Lancement : dev/test package=financialYear file=ImportUnbalancedEntries
 */
class ImportUnbalancedEntriesTest extends \account\AccountingTest {

	const HEADER = 'JournalCode|JournalLib|EcritureNum|EcritureDate|CompteNum|CompteLib|CompAuxNum|CompAuxLib|PieceRef|PieceDate|EcritureLib|Debit|Credit';

	/**
	 * Une écriture numérotée, deux écritures sans numéro séparées par leur date, et le même numéro dans
	 * deux journaux : seules celles dont le débit et le crédit diffèrent reviennent, dans l'ordre du
	 * fichier, avec leurs totaux.
	 */
	public function testUnbalancedEntries(): void {

		$unbalanced = ImportLib::extractBalance(self::HEADER."\n".implode("\n", [
			'ACH|Achats|1|20260310|6010000|Achats|||F1|20260310|zzUnbalancedAi a|100,00|0,00',
			'ACH|Achats|1|20260310|4010000|Fournisseurs|||F1|20260310|zzUnbalancedAi a|0,00|100,00',
			'VEN|Ventes|1|20260311|4110000|Clients|||V1|20260311|zzUnbalancedAi b|80,00|0,00',
			'VEN|Ventes|1|20260311|7010000|Ventes|||V1|20260311|zzUnbalancedAi b|0,00|79,99',
			'OD|OD||20260312|6010000|Achats|||O1|20260312|zzUnbalancedAi c|10,00|0,00',
			'OD|OD||20260312|5120000|Banque|||O1|20260312|zzUnbalancedAi c|0,00|10,00',
			'OD|OD||20260313|6010000|Achats|||O2|20260313|zzUnbalancedAi d|12,50|0,00',
			'',
			'OD|OD||20260313|5120000|Banque|||O2|20260313|zzUnbalancedAi d|0,00|2,50',
		]), '|')['unbalanced'];

		$this->assertEquals([
			['journal' => 'VEN', 'number' => '1', 'date' => '2026-03-11', 'debit' => 80.0, 'credit' => 79.99],
			['journal' => 'OD', 'number' => '', 'date' => '2026-03-13', 'debit' => 12.5, 'credit' => 2.5],
		], $unbalanced, 'le numéro 1 d\'achat et de vente sont deux écritures, les écritures sans numéro se séparent par leur date');

	}

	/**
	 * Des montants qui ne tombent pas juste en virgule flottante (0,1 + 0,2) et un montant négatif,
	 * qui exprime le sens opposé : c'est le net au centime qui juge l'écriture.
	 */
	public function testBalancedByNetAmount(): void {

		$this->assertEquals([], ImportLib::extractBalance(self::HEADER."\n".implode("\n", [
			'OD|OD|5|20260310|6010000|Achats|||F1|20260310|zzUnbalancedAi|0,10|0,00',
			'OD|OD|5|20260310|6010000|Achats|||F1|20260310|zzUnbalancedAi|0,20|0,00',
			'OD|OD|5|20260310|5120000|Banque|||F1|20260310|zzUnbalancedAi|0,00|0,30',
			'OD|OD|6|20260311|6010000|Achats|||F2|20260311|zzUnbalancedAi|-20,00|0,00',
			'OD|OD|6|20260311|5120000|Banque|||F2|20260311|zzUnbalancedAi|0,00|-20,00',
		]), '|')['unbalanced'], 'équilibrées au centime');

	}

	/**
	 * Un fichier tabulé en Montant et Sens : le sens dit de quel côté tombe chaque montant.
	 */
	public function testMontantSensTabulated(): void {

		$header = str_replace(['|Debit|Credit', '|'], ['|Montant|Sens', "\t"], self::HEADER);

		$unbalanced = ImportLib::extractBalance($header."\n".implode("\n", [
			"HA\tAchats\t2\t20260314\t2154000\tOutil\t\t\tP2\t20260314\tOutil\t2500,00\tD",
			"HA\tAchats\t2\t20260314\t4040000\tFournisseur\t\t\tP2\t20260314\tOutil\t2400,00\tC",
		]), "\t")['unbalanced'];

		$this->assertEquals([['journal' => 'HA', 'number' => '2', 'date' => '2026-03-14', 'debit' => 2500.0, 'credit' => 2400.0]], $unbalanced, 'le crédit se lit dans le sens');

	}

	/**
	 * Le fichier écrit par treatImport() : chaque écriture que le dépôt dit déséquilibrée devient un hash
	 * dont les lignes ne s'équilibrent pas, et aucun autre hash ne l'est, avec comme sans numéro. Les deux
	 * écarts se compensent, dix euros de chaque côté : le dépôt refuse un fichier déséquilibré en total.
	 */
	public function testSameEntriesAsImport(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		$content = self::HEADER."\n".implode("\n", [
			'ACH|Achats|1|20260310|6010000|Achats|||F1|20260310|zzUnbalancedAi a1|100,00|0,00',
			'ACH|Achats|1|20260310|4010000|Fournisseurs|||F1|20260310|zzUnbalancedAi a2|0,00|90,00',
			'VEN|Ventes|1|20260311|4110000|Clients|||V1|20260311|zzUnbalancedAi b1|80,00|0,00',
			'VEN|Ventes|1|20260311|7010000|Ventes|||V1|20260311|zzUnbalancedAi b2|0,00|80,00',
			'OD|OD||20260312|6010000|Achats|||O1|20260312|zzUnbalancedAi c1|10,00|0,00',
			'OD|OD||20260312|5120000|Banque|||O1|20260312|zzUnbalancedAi c2|0,00|10,00',
			'OD|OD||20260313|6010000|Achats|||O2|20260313|zzUnbalancedAi d1|2,50|0,00',
			'OD|OD||20260313|5120000|Banque|||O2|20260313|zzUnbalancedAi d2|0,00|12,50',
		]);

		$unbalanced = ImportLib::extractBalance($content, '|')['unbalanced'];

		$this->assertEquals([['ACH', '1'], ['OD', '']], array_map(fn(array $entry) => [$entry['journal'], $entry['number']], $unbalanced), 'deux écritures déséquilibrées au dépôt');

		// Sans ImportLib::create() ni read() : l'import se pose déjà lu, comme la file le reçoit, read()
		// refusant un fichier daté dans un exercice que le décor peut avoir clôturé.
		$eImport = new Import([
			'financialYear' => $eFinancialYear,
			'filename' => 'zzUnbalancedAi.txt',
			'status' => Import::CREATED,
			'financialYearStatus' => NULL,
			'content' => $content,
			'rules' => [],
			'warningOpening' => FALSE,
			'warningResume' => FALSE,
			'createdBy' => new \user\User(['id' => 1]),
		]);

		Import::model()->insert($eImport);

		$this->assertTrue(ImportLib::treatImport(\structure\StructureLib::getById(self::STRUCTURE), ImportLib::getById($eImport['id'])), 'le fichier est écrit');

		$cOperation = \journal\Operation::model()
			->select(['hash', 'description', 'type', 'amount'])
			->whereFinancialYear($eFinancialYear)
			->whereDescription('LIKE', 'zzUnbalancedAi%')
			->getCollection();

		$this->assertEquals(8, $cOperation->count(), 'les huit lignes sont écrites');

		$gaps = [];
		$descriptions = [];

		foreach($cOperation as $eOperation) {
			$gaps[$eOperation['hash']] = round(($gaps[$eOperation['hash']] ?? 0.0) + ($eOperation['type'] === \journal\Operation::DEBIT ? $eOperation['amount'] : -$eOperation['amount']), 2);
			$descriptions[$eOperation['hash']][] = $eOperation['description'];
		}

		$this->assertEquals(4, count($gaps), 'quatre écritures, comme au dépôt');

		$hashesUnbalanced = array_keys(array_filter($gaps, fn(float $gap) => $gap !== 0.0));

		$this->assertEquals(count($unbalanced), count($hashesUnbalanced), 'autant d\'écritures déséquilibrées en base qu\'au dépôt');

		$entries = array_map(function(string $hash) use ($descriptions) {
			sort($descriptions[$hash]);
			return $descriptions[$hash];
		}, $hashesUnbalanced);

		sort($entries);

		$this->assertEquals([
			['zzUnbalancedAi a1', 'zzUnbalancedAi a2'],
			['zzUnbalancedAi d1', 'zzUnbalancedAi d2'],
		], $entries, 'ce sont les mêmes écritures');

	}

}
?>
