<?php
namespace financialYear;

/**
 * Le format d'un FEC contrôlé au dépôt (article A. 47 A-1 du LPF) et la reconnaissance d'un export
 * de OTF, qui s'importe par « Importer les ventes » et non comme un FEC.
 *
 * Les fichiers de référence reprennent les formes mesurées sur les 78 imports de la dev le
 * 30/09/2026 : 43 en 21 colonnes séparées par |, 20 en 22 colonnes tabulées avec BOM et séparateur
 * final (ISACOMPTA), 6 en Montant/Sens, 5 en 22 colonnes, 4 en 18 colonnes. Les deux fichiers non
 * conformes étaient des exports de OTF, chez deux structures.
 *
 * Aucune écriture en base : checkFormat() et isExport() ne lisent que le contenu et le nom.
 *
 * Lancement : dev/test package=financialYear file=ImportFormat
 */
class ImportFormatTest extends \Test {

	const HEADER_18 = 'JournalCode|JournalLib|EcritureNum|EcritureDate|CompteNum|CompteLib|CompAuxNum|CompAuxLib|PieceRef|PieceDate|EcritureLib|Debit|Credit|EcritureLet|DateLet|ValidDate|Montantdevise|Idevise';
	const LINE_18 = 'VE|Ventes|1|20250110|70110000|Ventes|||F12|20250110|Vente|0|1234,56|||20250110||';

	public function testConformingHeaders(): void {

		$cases = [
			'engagement, 18 champs' => self::HEADER_18."\n".self::LINE_18,
			'trésorerie, 21 champs' => self::HEADER_18."|DateRglt|ModeRglt|NatOp\n".self::LINE_18."|20250112|Chèque|",
			'BNC, 22 champs' => self::HEADER_18."|DateRglt|ModeRglt|NatOp|IdClient\n".self::LINE_18."|20250112|Chèque||C1",
			'Montant et Sens' => str_replace('Debit|Credit', 'Montant|Sens', self::HEADER_18)."\n".str_replace('|0|1234,56|', '|1234,56|C|', self::LINE_18),
			// La forme d'ISACOMPTA, vue sur 20 imports de la dev.
			'tabulation, BOM et séparateur final' => "\xEF\xBB\xBF".str_replace('|', "\t", self::HEADER_18."|DateRglt|ModeRglt|NatOp|IdClient|")."\r\n".str_replace('|', "\t", self::LINE_18."|||||")."\r\n",
		];

		foreach($cases as $label => $content) {
			$this->assertFailures([], $content, $label);
		}

	}

	public function testLinesMayStopBeforeHeader(): void {

		$content = self::HEADER_18."|DateRglt|ModeRglt|NatOp\n".'VE|Ventes|1|20250110|70110000|Ventes|||F12|20250110|Vente|0|10,00';

		$this->assertFailures([], $content, 'les zones vides de queue peuvent manquer');

	}

	public function testHeaderMustFollowTheText(): void {

		$this->assertFailures(
			['header.column' => [5, 'Compte', 'CompteNum']],
			str_replace('CompteNum', 'Compte', self::HEADER_18)."\n".self::LINE_18,
			'le nom est celui de l\'arrêté'
		);

		$this->assertFailures(
			['header.column' => ['count' => 2, 'items' => [[11, 'Debit', 'EcritureLib'], [12, 'EcritureLib', 'Debit']]]],
			str_replace('EcritureLib|Debit', 'Debit|EcritureLib', self::HEADER_18)."\n".self::LINE_18,
			'l\'ordre est celui de l\'arrêté'
		);

		$this->assertFailures(
			['header.count' => [17, 18]],
			substr(self::HEADER_18, 0, -strlen('|Idevise'))."\n".substr(self::LINE_18, 0, -1),
			'les dix-huit premières colonnes sont imposées'
		);

	}

	/**
	 * Seules les premières colonnes sont imposées, celles qui suivent sont libres (article A. 47 A-1
	 * du LPF, VII 1°) : jusqu'au 05/10/2026, seuls 18, 21 ou 22 champs passaient, et les colonnes 19 à
	 * 22 devaient porter les noms de la trésorerie.
	 */
	public function testColumnsAfterMandatoryAreFree(): void {

		$cases = [
			'engagement, une colonne propre au logiciel' => [self::HEADER_18.'|Analytique', '|A1'],
			'engagement, deux colonnes propres' => [self::HEADER_18.'|Analytique|Lettrage2', '|A1|L'],
			'engagement, trois colonnes propres à la place de la trésorerie' => [self::HEADER_18.'|Analytique|Lettrage2|Code', '|A1|L|X'],
			'trésorerie incomplète' => [self::HEADER_18.'|DateRglt|ModeRglt', '|20250112|Chèque'],
			'BNC suivi d\'une colonne propre' => [self::HEADER_18.'|DateRglt|ModeRglt|NatOp|IdClient|Analytique', '|20250112|Chèque||C1|A1'],
			'Montant et Sens, une colonne propre' => [str_replace('Debit|Credit', 'Montant|Sens', self::HEADER_18).'|Analytique', '|A1'],
		];

		foreach($cases as $label => [$header, $values]) {

			$line = str_contains($header, 'Montant|Sens') ? str_replace('|0|1234,56|', '|1234,56|C|', self::LINE_18) : self::LINE_18;

			$this->assertFailures([], $header."\n".$line.$values, $label);

		}

	}

	/**
	 * Une colonne libre qui porte un nom de la norme ne change pas la lecture des colonnes imposées :
	 * un « Sens » en 19e ne fait pas d'un FEC Debit/Credit un FEC Montant/Sens, et un « Montant » en
	 * 19e reste contrôlé comme un montant.
	 */
	public function testFreeColumnWithStandardName(): void {

		$this->assertFailures([], self::HEADER_18."|Sens\n".self::LINE_18.'|X', 'un « Sens » libre');

		$this->assertEquals(FecLib::HEADER_MODEL_DEBIT_CREDIT, ImportLib::extractModel(explode('|', self::HEADER_18.'|Montant|Sens')), 'le modèle se lit sur les colonnes imposées');

		$this->assertFailures(
			['content.amount' => [2, 'Montant', '12.5']],
			self::HEADER_18."|Montant\n".self::LINE_18.'|12.5',
			'un « Montant » libre reste un montant'
		);

	}

	public function testDelimiter(): void {

		$this->assertFailures(
			['content.delimiter' => []],
			str_replace('|', ';', self::HEADER_18."\n".self::LINE_18),
			'le point-virgule n\'est pas un séparateur de la norme'
		);

		$this->assertFailures(
			['content.delimiter' => []],
			str_replace('|', ',', self::HEADER_18."\n".self::LINE_18),
			'la virgule d\'un réenregistrement en CSV n\'est pas un séparateur de la norme'
		);

	}

	/**
	 * Un en-tête mal écrit dans un fichier séparé par | doit nommer la colonne fautive, et non dire
	 * que le séparateur est mauvais.
	 */
	public function testHeaderMisspelledKeepsDelimiter(): void {

		$quoted = '"'.str_replace('|', '"|"', self::HEADER_18).'"';

		$content = $quoted."\n".self::LINE_18;

		$this->assertEquals('|', ImportLib::extractDelimiter($content), 'noms entre guillemets : le séparateur');

		$problems = ImportLib::checkFormat($content, '|');

		$this->assertEquals([[1, '"JournalCode"', 'JournalCode'], [2, '"JournalLib"', 'JournalLib']], array_slice($problems['header.column']['items'] ?? [], 0, 2), 'noms entre guillemets : les colonnes nommées');

		$this->assertEquals("\t", ImportLib::extractDelimiter("\xEF\xBB\xBF".str_replace('|', "\t", self::HEADER_18)), 'la tabulation après un BOM');
		$this->assertEquals('|', ImportLib::extractDelimiter('JournalCode | JournalLib | EcritureNum'), 'des espaces autour du séparateur');
		$this->assertEquals(NULL, ImportLib::extractDelimiter("Date|Compte\n".self::HEADER_18), 'un en-tête qui n\'est pas sur la première ligne');

	}

	public function testDates(): void {

		$this->assertFailures(
			['content.date' => [3, 'EcritureDate', '2025-01-11']],
			self::HEADER_18."\n".self::LINE_18."\n".str_replace('|1|20250110|', '|1|2025-01-11|', self::LINE_18),
			'une date avec séparateurs, nommée par sa ligne dans le fichier'
		);

		$this->assertFailures(
			['content.date' => [2, 'ValidDate', '20250231']],
			self::HEADER_18."\n".str_replace('|||20250110||', '|||20250231||', self::LINE_18),
			'une date qui n\'existe pas'
		);

	}

	/**
	 * Une ligne sans date d'écriture est refusée, nommée par sa ligne ; les autres dates restent
	 * libres d'être vides (DateLet et PieceDate de la ligne type).
	 */
	public function testEcritureDateEmpty(): void {

		$this->assertFailures(
			['content.dateEmpty' => [3]],
			self::HEADER_18."\n".self::LINE_18."\n".str_replace('|1|20250110|', '|1| |', self::LINE_18),
			'une date d\'écriture vide, espaces compris'
		);

		$this->assertFailures(
			[],
			self::HEADER_18."\n".str_replace('|F12|20250110|', '|F12||', self::LINE_18),
			'une date de pièce vide'
		);

	}

	public function testAmounts(): void {

		foreach(['-100,00', '+5,90', '1234', '0,5', '125,00-', '125,00+', '125-'] as $amount) {
			$this->assertFailures([], self::HEADER_18."\n".str_replace('|0|1234,56|', '|0|'.$amount.'|', self::LINE_18), $amount.' est un montant de la norme');
		}

		$this->assertFailures(
			['content.amount' => [2, 'Credit', '7.59']],
			self::HEADER_18."\n".str_replace('|0|1234,56|', '|0|7.59|', self::LINE_18),
			'un point décimal, comme l\'un des deux exports non conformes'
		);

		$this->assertFailures(
			['content.amount' => [2, 'Credit', '1 234,56']],
			self::HEADER_18."\n".str_replace('|0|1234,56|', '|0|1 234,56|', self::LINE_18),
			'un séparateur de milliers'
		);

		foreach(['-125,00-', '125,00 -', '12-5,00'] as $amount) {
			$this->assertFailures(
				['content.amount' => [2, 'Credit', $amount]],
				self::HEADER_18."\n".str_replace('|0|1234,56|', '|0|'.$amount.'|', self::LINE_18),
				$amount.' n\'est pas signé au premier ni au dernier caractère'
			);
		}

		$this->assertFailures(
			['content.amount' => [2, 'Montantdevise', '12,5 EUR']],
			self::HEADER_18."\n".substr(self::LINE_18, 0, -2).'|12,5 EUR|EUR',
			'Montantdevise est un montant'
		);

	}

	public function testSens(): void {

		$header = str_replace('Debit|Credit', 'Montant|Sens', self::HEADER_18);

		foreach(['D', 'C', '+1', '-1'] as $sens) {
			$this->assertFailures([], $header."\n".str_replace('|0|1234,56|', '|1234,56|'.$sens.'|', self::LINE_18), $sens.' est un sens de la norme');
		}

		foreach(['1', 'c', 'Crédit', ''] as $sens) {
			$this->assertFailures(
				['content.sens' => [2, $sens]],
				$header."\n".str_replace('|0|1234,56|', '|1234,56|'.$sens.'|', self::LINE_18),
				'« '.$sens.' » n\'est pas un sens de la norme (BOI-CF-IOR-60-40-20, § 230)'
			);
		}

	}

	/**
	 * Le sens porte le montant au débit ou au crédit : +1 et D au débit, -1 et C au crédit. Avant le
	 * 30/09/2026, tout ce qui n'était pas C allait au débit, -1 compris.
	 */
	public function testSensSplitsAmount(): void {

		$header = str_replace('Debit|Credit', 'Montant|Sens', self::HEADER_18);
		$headerCols = explode('|', $header);

		$cases = [
			'D' => ['1234,56', '0,00'],
			'+1' => ['1234,56', '0,00'],
			'C' => ['0,00', '1234,56'],
			'-1' => ['0,00', '1234,56'],
		];

		foreach($cases as $sens => [$debit, $credit]) {

			$line = str_replace('|0|1234,56|', '|1234,56|'.$sens.'|', self::LINE_18);
			$elements = ImportLib::extractLineElements(ImportLib::extractDelimiter($header."\n".$line), $line, $headerCols, ImportLib::extractModel($headerCols));

			$this->assertEquals([$debit, $credit], [$elements[11], $elements[12]], 'sens '.$sens);

		}

	}

	/**
	 * Le dépôt trime les noms de colonnes : un en-tête Montant/Sens dont les noms portent une espace
	 * finale y passe, et doit donc se lire en Montant/Sens partout ensuite. Lu en Debit/Credit, chaque
	 * montant valait 0. Aucun import de la copie de production ne portait ce cas le 05/10/2026.
	 */
	/**
	 * L'en-tête de LAURUX : Journallib, credit et MontantDevise, et un séparateur en fin de ligne.
	 */
	public function testColumnNamesIgnoreCase(): void {

		$header = str_replace(['JournalLib', 'Credit', 'Montantdevise'], ['Journallib', 'credit', 'MontantDevise'], self::HEADER_18).'|';

		$this->assertFailures([], $header."\n".self::LINE_18, 'casse de LAURUX');
		$this->assertFailures([], mb_strtoupper(self::HEADER_18)."\n".self::LINE_18, 'noms en capitales');

		$line = str_replace('1234,56', '12a', self::LINE_18);
		$this->assertFailures(['content.amount' => [2, 'Credit', '12a']], $header."\n".$line, 'le montant de credit reste contrôlé');

		$this->assertEquals('Credit', ImportLib::getHeaderColumns($header, '|')[12], 'le nom de la norme');
		$this->assertEquals(18, count(ImportLib::getHeaderColumns($header, '|')), 'le séparateur final n\'ajoute aucune colonne');

	}

	/**
	 * LAURUX encode ses accents deux fois en UTF-8, « Ã© » pour « é », et coupe ses libellés au milieu
	 * d'un accent. Un fichier correct reste tel quel.
	 */
	public function testDoubleEncodedAccents(): void {

		$line = str_replace('|Vente|', '|Vente de légumes à Noël, 2 °C|', self::LINE_18);
		$doubled = mb_convert_encoding($line, 'UTF-8', 'ISO-8859-1');

		$cases = [
			'encodé deux fois' => [$doubled, $line],
			'encodé deux fois et coupé' => [$doubled.'|Ã', $line.'|Ã'],
			'encodé deux fois avec un euro' => [$doubled.'€', $line.'€'],
			'correct' => [$line, $line],
		];

		foreach($cases as $label => [$given, $expected]) {

			$eImport = new Import();
			ImportLib::readFormat($eImport, 'FEC.txt', self::HEADER_18."\n".$given);

			$this->assertEquals(self::HEADER_18."\n".$expected, $eImport['content'], $label);

		}

	}

	public function testPaddedColumnNames(): void {

		$header = str_replace('Debit|Credit', 'Montant |Sens ', self::HEADER_18);
		$headerCols = explode('|', $header);
		$line = str_replace('|0|1234,56|', '|1234,56|C|', self::LINE_18);
		$content = $header."\n".$line;

		$this->assertFailures([], $content, 'admis au dépôt');

		$this->assertEquals(FecLib::HEADER_MODEL_MONTANT_SENS, ImportLib::extractModel($headerCols), 'le modèle');

		$elements = ImportLib::extractLineElements(ImportLib::extractDelimiter($content), $line, $headerCols, ImportLib::extractModel($headerCols));
		$this->assertEquals(['0,00', '1234,56'], [$elements[11], $elements[12]], 'la ligne lue par l\'import');

		$cols = iterator_to_array(ImportLib::extractLines($content, '|'), FALSE)[0];
		$this->assertEquals([0.0, 1234.56], [$cols[\preaccounting\FecLib::FEC_COLUMN_DEBIT], $cols[\preaccounting\FecLib::FEC_COLUMN_CREDIT]], 'la ligne lue par extractLines()');

	}

	/**
	 * LAURUX écrit ses champs à longueur fixe, complétés par des espaces.
	 */
	public function testPaddedValues(): void {

		$headerCols = explode('|', self::HEADER_18);
		$line = 'VE      |Ventes     |2040       |20250110|701000  |Ventes de produits      |        |        |F12     |20250110|Vente marché     |0      |1234,56   ||||||';
		$elements = ImportLib::extractLineElements(ImportLib::extractDelimiter(self::HEADER_18."\n".$line), $line, $headerCols, ImportLib::extractModel($headerCols));

		$this->assertEquals('70100000', $elements[\preaccounting\FecLib::FEC_COLUMN_ACCOUNT_LABEL], 'le compte, ramené à huit chiffres');
		$this->assertEquals(['VE', '2040', 'F12', 'Vente marché'], [$elements[0], $elements[2], $elements[8], $elements[10]], 'le journal, le numéro, la pièce et le libellé, sans bourrage');
		$this->assertEquals(['0', '1234,56'], [$elements[11], $elements[12]], 'Debit et Credit');

	}

	/**
	 * Un montant signé au dernier caractère (article A. 47 A-1 du LPF, XII 2°) se lit négatif : un
	 * simple (float) sur « 125,00- » rend 125.
	 */
	public function testTrailingSignIsRead(): void {

		foreach(['125,00-' => '-125,00', '125,00+' => '125,00', '125-' => '-125', '-125,00' => '-125,00', ' 7,5 ' => '7,5', '' => ''] as $value => $normalized) {
			$this->assertEquals($normalized, ImportLib::normalizeAmount($value), '« '.$value.' »');
		}

		$headerCols = explode('|', self::HEADER_18);
		$line = str_replace('|0|1234,56|', '|1234,56-|0|', self::LINE_18);
		$elements = ImportLib::extractLineElements(ImportLib::extractDelimiter(self::HEADER_18."\n".$line), $line, $headerCols, ImportLib::extractModel($headerCols));
		$this->assertEquals(['-1234,56', '0'], [$elements[11], $elements[12]], 'Debit et Credit');

		$header = str_replace('Debit|Credit', 'Montant|Sens', self::HEADER_18);
		$headerCols = explode('|', $header);
		$line = str_replace('|0|1234,56|', '|1234,56-|C|', self::LINE_18);
		$elements = ImportLib::extractLineElements(ImportLib::extractDelimiter($header."\n".$line), $line, $headerCols, ImportLib::extractModel($headerCols));
		$this->assertEquals(['0,00', '-1234,56'], [$elements[11], $elements[12]], 'Montant et Sens');

		$balanced = self::HEADER_18."\n".str_replace('|0|1234,56|', '|1234,56-|0|', self::LINE_18)."\n".str_replace('|0|1234,56|', '|0|1234,56-|', self::LINE_18);
		$this->assertTrue(ImportLib::isBalanced(new Import(['content' => $balanced])), 'un débit et un crédit négatifs de même montant s\'équilibrent');

		$unbalanced = self::HEADER_18."\n".str_replace('|0|1234,56|', '|1234,56-|0|', self::LINE_18)."\n".self::LINE_18;
		$this->assertFalse(ImportLib::isBalanced(new Import(['content' => $unbalanced])), 'un débit négatif et un crédit positif ne s\'équilibrent pas');

	}

	public function testOwnExportIsConforming(): void {

		foreach([TRUE, FALSE] as $isCashAccounting) {

			$header = FecLib::getHeader($isCashAccounting);
			$line = ['VE', 'Ventes', '1', '20250110', '70110000', 'Ventes', '', '', 'F12', '20250110', 'Vente', '', number_format(1234.56, 2, ',', ''), '', '', '20250110', number_format(-1234.56, 2, ',', ''), 'EUR'];

			if($isCashAccounting) {
				array_push($line, '20250112', 'Chèque', '');
			}

			$this->assertFailures([], implode('|', $header)."\n".implode('|', $line), 'l\'export FEC de OTF, '.($isCashAccounting ? 'trésorerie' : 'engagement'));

		}

	}

	public function testExport(): void {

		$content = self::HEADER_18."\n".self::LINE_18;

		$this->assertEquals(TRUE, ImportLib::isExport('000000034FEC20260807150236.txt', $content), 'le nom horodaté que FecLib::getFilename() donne à l\'export de la précomptabilité');
		$this->assertEquals(TRUE, ImportLib::isExport('000000034FEC20260807150236 (1).txt', $content), 'le même, renommé par le navigateur');
		$this->assertEquals(TRUE, ImportLib::isExport('FEC20260807150236.txt', $content), 'une structure sans SIRET');
		$this->assertEquals(TRUE, ImportLib::isExport('000000042FEC20250101.txt', str_replace('Montantdevise|Idevise', 'MontantDevise|IDevise', $content)), 'l\'en-tête écrit par OTF avant le 30/09/2026');

		$this->assertEquals(FALSE, ImportLib::isExport('000000059FEC20260731 (1).txt', $content), 'un FEC renommé par le navigateur');
		$this->assertEquals(FALSE, ImportLib::isExport('000000042FEC20241231 dossier FEC.TXT', $content), 'un FEC du cabinet renommé');
		$this->assertEquals(FALSE, ImportLib::isExport('00000002600013FEC20251231.txt', $content), 'un SIRET en tête de nom');

	}

	/**
	 * Les lignes hors de l'exercice, que treatImport() écarterait sans rien dire. Le cas réel est
	 * celui d'une structure : un FEC du 01/07/2024 au 31/12/2025 importé le 13/02/2026 sur l'exercice 2025, dont 269
	 * lignes, bilan d'ouverture compris, n'ont jamais été écrites (mesuré le 30/09/2026, seul import
	 * du parc dans ce cas sur 78).
	 */
	public function testDatesOutside(): void {

		$eFinancialYear = new FinancialYear(['startDate' => '2025-01-01', 'endDate' => '2025-12-31']);

		$line = fn(string $date) => str_replace('20250110', $date, self::LINE_18);

		$this->assertEquals([], ImportLib::extractDatesOutside(self::HEADER_18."\n".$line('20250101')."\n".$line('20251231'), '|', $eFinancialYear), 'le premier et le dernier jour sont dans l\'exercice');

		$this->assertEquals(
			['2024-07-01', '2024-12-31', '2026-01-01'],
			ImportLib::extractDatesOutside(self::HEADER_18."\n".$line('20240701')."\n".$line('20250615')."\n".$line('20241231')."\n".$line('20260101'), '|', $eFinancialYear),
			'une date par ligne hors exercice, avant comme après'
		);

		$this->assertEquals(['2024-07-01'], ImportLib::extractDatesOutside(str_replace('|', "\t", self::HEADER_18."\n".$line('20240701'))."\n", "\t", $eFinancialYear), 'séparateur tabulation et ligne vide finale');

	}

	/**
	 * Les règles se lisent de la même façon à l'extraction, où elles portent des éléments, et une fois
	 * relues en base, où le JSON en a fait des tableaux. Jusqu'au 30/09/2026, la seconde lecture
	 * rendait toujours vrai : une règle manquante passait la revérification.
	 */
	public function testRulesImportable(): void {

		$complete = [
			'journaux' => ['VE' => ['journalCode' => new \journal\JournalCode(['id' => 1]), 'label' => 'Ventes']],
			'comptes' => ['70110000' => ['account' => 12, 'label' => 'Ventes']],
			'paiements' => ['CHQ' => ['payment' => new \payment\Method(['id' => 3]), 'label' => 'CHQ']],
		];

		$stored = json_decode(json_encode($complete), TRUE);

		foreach(['éléments' => $complete, 'relues en base' => $stored] as $label => $rules) {

			$this->assertTrue(ImportLib::isImportable($rules), $label.' : toutes les règles résolues');

			$missing = $rules;
			$missing['journaux']['VE']['journalCode'] = ($label === 'éléments') ? new \journal\JournalCode() : [];
			$this->assertFalse(ImportLib::isImportable($missing), $label.' : un journal manquant');

			$missing = $rules;
			$missing['comptes']['70110000']['account'] = NULL;
			$this->assertFalse(ImportLib::isImportable($missing), $label.' : un compte manquant');

			$missing = $rules;
			$missing['paiements']['CHQ']['payment'] = ($label === 'éléments') ? new \payment\Method() : [];
			$this->assertFalse(ImportLib::isImportable($missing), $label.' : un moyen de paiement manquant');

		}

		$this->assertTrue(ImportLib::isImportable(['journaux' => [], 'comptes' => [], 'paiements' => []]), 'un fichier sans règle à poser');

	}

	/**
	 * checkFormat() compte chaque problème par nature et en détaille les occurrences. Un problème
	 * rencontré une fois se déclare par ses seuls arguments, les autres par leur compte et leurs
	 * occurrences.
	 *
	 * @param array<string, array> $expected problèmes attendus, par code
	 */
	private function assertFailures(array $expected, string $content, string $label): void {

		$problems = ImportLib::checkFormat($content, ImportLib::extractDelimiter($content));

		$found = array_map(fn(array $problem) => $problem['count'] === 1 ? $problem['items'][0] : $problem, $problems);

		$this->assertEquals($expected, $found, $label.' : '.json_encode($found, JSON_UNESCAPED_UNICODE));

	}

}
?>
