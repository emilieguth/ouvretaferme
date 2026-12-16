<?php
namespace financialYear;

/**
 * La reprise des lettres d'un FEC importé quand l'engagement était fermé (ImportLetteringLib, script
 * financialYear/configure/lettresFec) : elle doit poser exactement ce que l'import aurait posé.
 *
 * Le fichier est traité pour de bon dans l'exercice 2026 de la structure de référence, engagement
 * ouvert, ce qui donne les lettres attendues. Ses écritures perdent ensuite leurs lettres et leur
 * colonne `import`, l'état d'un fichier importé engagement fermé avant que la colonne existe (la 1190,
 * mesurée le 14/12/2026), puis la reprise les repose. Ses libellés portent le préfixe `zzLetRe`.
 *
 * Lancement : dev/test package=financialYear file=ImportLetteringRestore
 */
class ImportLetteringRestoreTest extends \account\AccountingTest {

	const HEADER = "JournalCode|JournalLib|EcritureNum|EcritureDate|CompteNum|CompteLib|CompAuxNum|CompAuxLib|PieceRef|PieceDate|EcritureLib|Debit|Credit|EcritureLet|DateLet|ValidDate|Montantdevise|Idevise";

	/** Un groupe soldé avec la date du cabinet, un soldé sans date, un partiel, et une lettre qui revient sur un autre compte. */
	const LINES = [
		'ACH|Achats|1|20260310|6010000|Achats|||F1|20260310|zzLetRe achat charge|100,00|0,00||||',
		'ACH|Achats|1|20260310|4010000|Fournisseurs|||F1|20260310|zzLetRe achat tiers|0,00|100,00|AAB|20260430|||',
		'OD|OD|2|20260402|4010000|Fournisseurs|||R1|20260402|zzLetRe règlement tiers|100,00|0,00|AAB|20260430|||',
		'OD|OD|2|20260402|5120000|Banque|||R1|20260402|zzLetRe règlement banque|0,00|100,00||||',
		'VEN|Ventes|3|20260312|4110000|Clients|||V1|20260312|zzLetRe vente tiers|120,00|0,00|AAB||||',
		'VEN|Ventes|3|20260312|7010000|Ventes|||V1|20260312|zzLetRe vente produit|0,00|120,00||||',
		'OD|OD|4|20260403|4110000|Clients|||R2|20260403|zzLetRe vente règlement|0,00|120,00|AAB||||',
		'OD|OD|4|20260403|5120000|Banque|||R2|20260403|zzLetRe vente banque|120,00|0,00||||',
		'ACH|Achats|5|20260311|6010000|Achats|||F2|20260311|zzLetRe acompte charge|500,00|0,00||||',
		'ACH|Achats|5|20260311|4010000|Fournisseurs|||F2|20260311|zzLetRe acompte facture|0,00|500,00|ABC||||',
		'OD|OD|6|20260404|4010000|Fournisseurs|||R3|20260404|zzLetRe acompte règlement|200,00|0,00|ABC||||',
		'OD|OD|6|20260404|5120000|Banque|||R3|20260404|zzLetRe acompte banque|0,00|200,00||||',
	];

	/**
	 * Traite le fichier engagement ouvert, et rend les lettres qu'il a posées, indexées par libellé.
	 *
	 * @return array<string, array{lettering: ?string, letteredAt: ?string}>
	 */
	private function import(): array {

		$eFinancialYear = $this->financialYearByYear('2026');

		$eImport = new Import([
			'financialYear' => $eFinancialYear,
			'filename' => 'zzLetRe.txt',
			'status' => Import::CREATED,
			'financialYearStatus' => NULL,
			'content' => self::HEADER."\n".implode("\n", self::LINES),
			'rules' => [],
			'warningOpening' => FALSE,
			'warningResume' => FALSE,
			'createdBy' => new \user\User(['id' => 1]),
		]);

		// Le décor écrit l'import comme le dépôt l'aurait créé, sans formulaire : build() n'a rien à juger d'un fichier posé par le test
		Import::model()->insert($eImport);

		$this->assertTrue(ImportLib::treatImport($this->eStructure, ImportLib::getById($eImport['id'])), 'le fichier est écrit');

		return $this->getLetterings();

	}

	/** @return array<string, array{lettering: ?string, letteredAt: ?string}> */
	private function getLetterings(): array {

		$letterings = [];

		foreach(\journal\Operation::model()
			->select(['description', 'lettering', 'letteredAt'])
			->whereFinancialYear($this->financialYearByYear('2026'))
			->whereDescription('LIKE', 'zzLetRe%')
			->getCollection() as $eOperation) {

			$letterings[$eOperation['description']] = ['lettering' => $eOperation['lettering'], 'letteredAt' => $eOperation['letteredAt']];

		}

		return $letterings;

	}

	/**
	 * L'état d'un fichier importé engagement fermé, avant la colonne `import` : aucune lettre, aucun
	 * import. Le décor l'écrit en masse, aucun geste du produit ne retirant la colonne `import`.
	 */
	private function forgetLetterings(): void {

		\journal\Operation::model()
			->whereFinancialYear($this->financialYearByYear('2026'))
			->whereDescription('LIKE', 'zzLetRe%')
			->update(['lettering' => NULL, 'letteredAt' => NULL, 'import' => NULL]);

	}

	private function restore(): array {

		$eFinancialYear = $this->financialYearByYear('2026');

		return ImportLetteringLib::restore($eFinancialYear, ImportLetteringLib::getPlan($eFinancialYear));

	}

	/** La reprise repose, ligne pour ligne, les lettres et les dates que l'import aurait posées. */
	public function testRestoreReproducesImport(): void {

		$expected = $this->import();

		$this->assertEquals('AAB', $expected['zzLetRe achat tiers']['lettering'], 'décor : la lettre du cabinet est posée par l\'import');
		$this->assertEquals('abc', $expected['zzLetRe acompte facture']['lettering'], 'décor : le groupe qui ne se solde pas est partiel');

		$this->forgetLetterings();

		$this->assertEquals(0, count(array_filter(array_column($this->getLetterings(), 'lettering'))), 'décor : plus aucune lettre');

		$restored = $this->restore();

		$this->assertEquals(6, $restored['operations'], 'les six lignes lettrées du fichier');
		$this->assertEquals($expected, $this->getLetterings(), 'les mêmes lettres et les mêmes dates qu\'à l\'import');

		$this->assertEquals(0, $this->restore()['operations'], 'rejouée, la reprise ne pose plus rien');
		$this->assertEquals($expected, $this->getLetterings());

	}

	/** Un groupe dont une écriture porte une lettre posée depuis l'import n'est pas touché, les autres sont repris. */
	public function testLetteredGroupIsLeft(): void {

		$expected = $this->import();
		$this->forgetLetterings();

		$eOperation = \journal\Operation::model()
			->select(['id'])
			->whereFinancialYear($this->financialYearByYear('2026'))
			->whereDescription('zzLetRe acompte règlement')
			->get();

		// Le décor pose la lettre d'un lettrage manuel sans passer par l'écran, dont ce test n'éprouve rien
		\journal\Operation::model()->update($eOperation, ['lettering' => 'zz', 'letteredAt' => NULL]);

		$this->restore();

		$letterings = $this->getLetterings();

		$this->assertEquals(['lettering' => 'zz', 'letteredAt' => NULL], $letterings['zzLetRe acompte règlement'], 'la lettre posée depuis reste');
		$this->assertEquals(['lettering' => NULL, 'letteredAt' => NULL], $letterings['zzLetRe acompte facture'], 'son groupe n\'est pas repris');
		$this->assertEquals($expected['zzLetRe achat tiers'], $letterings['zzLetRe achat tiers'], 'les autres groupes le sont');
		// La lettre de remplacement suit la plus haute portée dans l'exercice (LetteringLib::getNext()), zz comprise
		$this->assertEquals($expected['zzLetRe vente règlement']['letteredAt'], $letterings['zzLetRe vente règlement']['letteredAt']);
		$this->assertEquals($letterings['zzLetRe vente tiers'], $letterings['zzLetRe vente règlement'], 'le groupe du client reste ensemble');
		$this->assertTrue(preg_match('/^[A-Z]{2,}$/', (string)$letterings['zzLetRe vente règlement']['lettering']) === 1, 'soldé, en majuscules');

	}

	/** Une écriture supprimée ou retouchée depuis l'import laisse tout son groupe sans lettre. */
	public function testChangedOperationLeavesGroup(): void {

		$expected = $this->import();
		$this->forgetLetterings();

		$eOperation = \journal\Operation::model()
			->select(['id'])
			->whereFinancialYear($this->financialYearByYear('2026'))
			->whereDescription('zzLetRe vente règlement')
			->get();

		// Le décor retouche le montant en base, comme une correction faite depuis l'import
		\journal\Operation::model()->update($eOperation, ['amount' => 119.0]);

		$this->restore();

		$letterings = $this->getLetterings();

		$this->assertEquals(NULL, $letterings['zzLetRe vente tiers']['lettering'], 'la ligne restée intacte n\'est pas lettrée seule');
		$this->assertEquals(NULL, $letterings['zzLetRe vente règlement']['lettering']);
		$this->assertEquals($expected['zzLetRe achat tiers'], $letterings['zzLetRe achat tiers'], 'les autres groupes sont repris');

	}

	/** Un exercice sans engagement ne reçoit aucune lettre. */
	public function testNothingOnCashFinancialYear(): void {

		$this->import();
		$this->forgetLetterings();

		$eFinancialYear = clone $this->financialYearByYear('2026');
		$eFinancialYear['accountingType'] = FinancialYear::CASH;

		$plan = ImportLetteringLib::getPlan($eFinancialYear);

		$this->assertFalse($plan['accepted'], 'exercice en trésorerie : refusé');
		$this->assertTrue($plan['lines'] >= 6, 'les lignes lettrées du fichier sont comptées');
		$this->assertEquals(0, ImportLetteringLib::restore($eFinancialYear, $plan)['operations'], 'rien n\'est écrit');
		$this->assertEquals(0, count(array_filter(array_column($this->getLetterings(), 'lettering'))), 'aucune lettre en base');

	}

	/**
	 * Un exercice clos reçoit les lettres de son fichier, les mêmes qu'à l'import : elles viennent du cabinet,
	 * ce n'est pas un lettrage manuel, que l'exercice clos refuse.
	 */
	public function testClosedFinancialYearGetsItsLetterings(): void {

		$expected = $this->import();
		$this->forgetLetterings();

		$eFinancialYear = clone $this->financialYearByYear('2026');
		$eFinancialYear['status'] = FinancialYear::CLOSE;
		$eFinancialYear['closeDate'] = '2027-01-15';

		$this->assertFalse($eFinancialYear->acceptAccountingWrite(), 'le décor est bien un exercice qui refuse le lettrage manuel');

		$plan = ImportLetteringLib::getPlan($eFinancialYear);

		$this->assertTrue($plan['accepted'], 'exercice clos à l\'engagement : accepté');

		ImportLetteringLib::restore($eFinancialYear, $plan);

		$this->assertEquals($expected, $this->getLetterings(), 'les lettres posées sont celles de l\'import');

	}

}
?>
