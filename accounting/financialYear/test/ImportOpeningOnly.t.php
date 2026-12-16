<?php
namespace financialYear;

/**
 * Un fichier FEC qui ne porte que des à-nouveaux, le bilan d'ouverture qu'un cabinet remet avant toute autre
 * saisie de l'exercice.
 *
 * ImportLib::extractPeriod() écartait les à-nouveaux sans rien garder à leur place : read() acceptait ce fichier
 * sans startDate ni endDate, et l'écran du lot, qui dit ce que l'import écrira (ImportUi::getWeigh()), levait sur
 * ces dates vides à chaque ouverture, en production le 02/12/2026 (Import.u.php:1853 puis DateUi::numeric(),
 * Date.u.php:157). La période d'un tel fichier est le premier jour de l'exercice, où treatImport() écrit ses
 * à-nouveaux. Sur un exercice qui a déjà les siens et dont OTF ne peut pas les retirer, le fichier n'écrirait rien
 * (Import::SKIP) : read() le refuse alors et dit quoi déposer.
 *
 * Le dépôt ne dépend ni du mode de tenue ni de l'assujettissement : read() ne lit aucun des deux, et l'écran
 * d'import est fermé au livre des recettes (financialYear/page/fec.p.php).
 *
 * Lancement : dev/test package=financialYear file=ImportOpeningOnly
 */
class ImportOpeningOnlyTest extends \account\AccountingTest {

	const HEADER = 'JournalCode|JournalLib|EcritureNum|EcritureDate|CompteNum|CompteLib|CompAuxNum|CompAuxLib|PieceRef|PieceDate|EcritureLib|Debit|Credit|EcritureLet|DateLet|ValidDate|Montantdevise|Idevise';

	/** Les à-nouveaux d'un exercice 2023, que la structure de référence n'a pas (elle part de 2024). */
	const LINES_OPENING = [
		'AN|A NOUVEAUX|0|20230101|51200000|BANQUE|||AN|20230101|zzOpeningOnlyAi report|300,00|0,00||||||',
		'AN|A NOUVEAUX|0|20230101|10100000|CAPITAL|||AN|20230101|zzOpeningOnlyAi report|0,00|300,00||||||',
	];

	const LINES = [
		'ACH|ACHATS|1|20230105|60100000|ACHATS|||F1|20230105|zzOpeningOnlyAi achat|100,00|0,00||||||',
		'ACH|ACHATS|1|20230105|40100000|FOURNISSEURS|||F1|20230105|zzOpeningOnlyAi achat|0,00|100,00||||||',
	];

	public function setUp(): void {

		parent::setUp();

		// Le lot est l'ensemble des imports en attente de réponse : un import laissé par un essai dans le produit y
		// entrerait et l'écran pèserait aussi le sien.
		$nImport = Import::model()->whereStatus(Import::FEEDBACK_REQUESTED)->count();

		if($nImport > 0) {
			throw new \Exception($nImport.' import(s) en attente de réponse sur la structure '.self::STRUCTURE.' : le lot du test ne serait pas le seul');
		}

		$this->eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(self::STRUCTURE)
			->get();

	}

	public function testPeriod(): void {

		$this->assertEquals(['2023-01-01', '2023-01-01'], ImportLib::extractPeriod(self::HEADER."\n".implode("\n", self::LINES_OPENING), '2023-01-01'), 'un fichier d\'à-nouveaux seuls couvre le premier jour de l\'exercice');
		$this->assertEquals(['2023-01-05', '2023-01-05'], ImportLib::extractPeriod(self::HEADER."\n".implode("\n", array_merge(self::LINES_OPENING, self::LINES)), '2023-01-01'), 'à côté d\'autres écritures, les à-nouveaux restent écartés de la période');
		$this->assertEquals([NULL, NULL], ImportLib::extractPeriod(self::HEADER, '2023-01-01'), 'un fichier sans écriture n\'a pas de période');

	}

	public function testDepositWeighs(): void {

		// Le membre qui dépose, que la page connecte et que le test n'a pas
		$eImport = new Import([
			'createdBy' => \user\User::model()
				->select(['id'])
				->whereId(\structure\Member::model()->select('user')->whereStructure($this->eStructure)->getValue('user'))
				->get(),
		]);

		$problems = ImportLib::read($this->eStructure, $eImport, 'zzOpeningOnlyAi.txt', self::HEADER."\n".implode("\n", self::LINES_OPENING));

		$this->assertEquals([], $problems, 'le bilan d\'ouverture d\'un exercice à créer est accepté : '.json_encode(array_keys($problems)));
		$this->assertEquals(['2023-01-01', '2023-01-01'], [$eImport['startDate'], $eImport['endDate']], 'sa période est enregistrée avec lui');

		ImportLib::create($eImport);

		// Le chemin de la trace du 02/12/2026 : fec:doDeposit rend le lot par ImportUi::getContent(), qui pèse
		// chaque import par getWeigh()
		$lot = ImportLib::getLotContext($this->eStructure, []);

		$this->assertEquals(2, $lot['cImport']->first()['linesWritten'], 'les deux à-nouveaux seront écrits');
		$this->assertTrue(is_string(new ImportUi()->getWeigh($lot)), 'l\'écran du lot pèse l\'import sans lever');

	}

	public function testRefusedWhenOpeningKept(): void {

		$eFinancialYear = $this->financialYearByYear('2027');

		if($eFinancialYear->isClosed()) {
			throw new \Exception('L\'exercice 2027 de la structure '.self::STRUCTURE.' est clôturé : le refus n\'est plus éprouvé');
		}

		// Sans OperationLib : le test pose l'à-nouveau qu'un import précédent aurait écrit, que la structure ne
		// peut pas saisir à la main et que build() refuserait donc. Son hash n'est pas celui d'une ouverture
		// calculée par OTF (HASH_LETTER_RETAINED) : l'à-nouveau ne se remplace pas.
		$eOperation = new \journal\Operation([
			'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE),
			'financialYear' => $eFinancialYear,
			'accountLabel' => '51200000',
			'date' => $eFinancialYear['startDate'],
			'description' => 'zzOpeningOnlyAi report en place',
			'amount' => 300.0,
			'type' => \journal\Operation::DEBIT,
			'isOpening' => TRUE,
		]);

		$eOperation['occurredAt'] ??= $eOperation['date'];
		\journal\Operation::model()->insert($eOperation);

		$this->assertTrue(FinancialYearLib::hasOpeningOperations($eFinancialYear), 'l\'exercice a ses à-nouveaux');
		$this->assertFalse(ImportLib::isOpeningReplaceable($eFinancialYear), 'OTF ne peut pas les retirer');

		$opening = str_replace('|20230101|', '|20270101|', self::LINES_OPENING);
		$lines = str_replace('|20230105|', '|20270105|', self::LINES);

		$problems = ImportLib::read($this->eStructure, new Import(), 'zzOpeningOnlyAi.txt', self::HEADER."\n".implode("\n", $opening));

		$this->assertEquals(['content.openingOnly'], array_keys($problems), 'des à-nouveaux seuls n\'écriraient rien : '.json_encode(array_keys($problems)));
		$this->assertTrue($problems['content.openingOnly']['items'][0][0]->is($eFinancialYear), 'le refus nomme l\'exercice');

		$eImport = new Import();
		$problems = ImportLib::read($this->eStructure, $eImport, 'zzOpeningOnlyAi.txt', self::HEADER."\n".implode("\n", array_merge($opening, $lines)));

		$this->assertEquals([], $problems, 'avec d\'autres écritures, le fichier est accepté et ses à-nouveaux s\'écartent : '.json_encode(array_keys($problems)));
		$this->assertTrue($eImport['warningOpening'], 'l\'écart des à-nouveaux est signalé');

	}

}
?>
