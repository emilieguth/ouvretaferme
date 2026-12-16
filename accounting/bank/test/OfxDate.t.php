<?php
namespace bank;

/**
 * Les dates d'un fichier OFX, qui viennent de l'extérieur et ne respectent pas toujours la norme.
 *
 * La norme veut AAAAMMJJ, suivi au besoin de l'heure. Mais une partie des fichiers importés sort
 * d'un convertisseur PDF vers OFX : il recopie la date du relevé en JJ/MM/AAAA, et écrit un
 * libellé à la place sur les lignes de solde (« SOLDE CREDITEUR AU 30/04/2026 »). Un new \DateTime
 * y lève une exception qui emporte tout l'import, avec un message technique dans la table des
 * erreurs : c'est arrivé en production le 07/09/2026 sur une structure, sur DTEND.
 *
 * Lancement : dev/test package=bank file=OfxDate
 */
class OfxDateTest extends \Test {

	/** Le format de la norme, avec ou sans l'heure et le fuseau qui peuvent le suivre. */
	public function testStandardFormatIsParsed(): void {

		$this->assertEquals('2026-05-28', OfxParserLib::parseDate('20260528'));
		$this->assertEquals('2026-05-28', OfxParserLib::parseDate('20260528090845'));
		$this->assertEquals('2026-05-28', OfxParserLib::parseDate('20260528090845.000[-5:EST]'));
		$this->assertEquals('2026-05-28', OfxParserLib::parseDate('  20260528  '));

	}

	/**
	 * Le format des convertisseurs PDF vers OFX.
	 *
	 * ⚠️ Il ne survit pas à une troncature : le code d'origine coupait à huit caractères avant de
	 * parser, ce qui donne « 20/04/20 », lu comme l'an 20. La coupe ne vaut que pour AAAAMMJJ.
	 */
	public function testFrenchFormatIsParsed(): void {

		$this->assertEquals('2026-04-20', OfxParserLib::parseDate('20/04/2026'));
		$this->assertEquals('2026-04-30', OfxParserLib::parseDate('30/04/2026'));

	}

	/**
	 * Ce qui n'est pas une date rend NULL, sans lever.
	 *
	 * La chaîne vide compte autant que le reste : new \DateTime('') rend la date du jour, donc une
	 * balise vide passait pour aujourd'hui sans que rien ne le signale.
	 */
	public function testNonDatesReturnNull(): void {

		$values = [
			'SOLDE CREDITEUR AU 30/04/2026',
			'Transaction Date Date valeur',
			'',
			'   ',
			NULL,
			'20/04/20',
			'2026-04-20',
		];

		foreach($values as $value) {
			$this->assertEquals(NULL, OfxParserLib::parseDate($value), 'refusé : '.var_export($value, TRUE));
		}

	}

	/**
	 * Un quantième impossible est refusé, pas reporté.
	 *
	 * createFromFormat rend le 3 mars pour un 31 février : une date que le format a dû corriger
	 * n'est pas celle du fichier, et daterait un mouvement d'un jour qui n'y figure pas.
	 */
	public function testImpossibleDayIsRefused(): void {

		$this->assertEquals(NULL, OfxParserLib::parseDate('20260231'));
		$this->assertEquals(NULL, OfxParserLib::parseDate('31/02/2026'));
		$this->assertEquals(NULL, OfxParserLib::parseDate('20261301'));

	}

	/** La période déclarée du relevé est lue quand elle est conforme. */
	public function testPeriodIsReadFromDeclaration(): void {

		$ofx = self::buildOfx('20260401', '20260430', ['20260410', '20260420']);

		$this->assertEquals(
			['startDate' => '2026-04-01', 'endDate' => '2026-04-30'],
			OfxParserLib::extractImport($ofx)
		);

	}

	/**
	 * Une période illisible se déduit des opérations, qui la décrivent tout aussi bien.
	 *
	 * Le cas de production : DTEND portait le libellé d'une ligne de solde. Refuser le fichier
	 * bloquerait un utilisateur dont les opérations, elles, sont parfaitement datées.
	 */
	public function testPeriodFallsBackOnOperations(): void {

		$ofx = self::buildOfx('SOLDE CREDITEUR AU 30/04/2026', '', ['20/04/2026', '10/04/2026', '08/04/2026']);

		$this->assertEquals(
			['startDate' => '2026-04-08', 'endDate' => '2026-04-20'],
			OfxParserLib::extractImport($ofx)
		);

	}

	/** Sans aucune date lisible, le fichier est refusé avec un message, pas avec une exception. */
	public function testFileWithoutAnyDateIsRefused(): void {

		$ofx = self::buildOfx('', '', ['SOLDE CREDITEUR AU 30/04/2026']);

		$fw = new \FailWatch();

		$this->assertEquals([], OfxParserLib::extractImport($ofx));
		$this->assertTrue($fw->has('Import::ofxDate'), 'le refus se signale par le fail attendu');

		// Le nom du fail choisit le message : sans entrée dans le match, le refus reste muet.
		$this->assertDiffer(
			NULL,
			AlertUi::getError('Import::ofxDate'),
			'le fail porte un message'
		);

	}

	/** Construit un OFX au format SGML, celui que les banques envoient réellement. */
	protected static function buildOfx(string $start, string $end, array $posted): \DOMDocument {

		$transactions = '';

		foreach($posted as $index => $date) {
			$transactions .= '
					<STMTTRN>
						<TRNTYPE>CREDIT
						<DTPOSTED>'.$date.'
						<TRNAMT>10.00
						<FITID>TEST-'.$index.'
						<NAME>Test
					</STMTTRN>';
		}

		$content = 'OFXHEADER:100
DATA:OFXSGML

<OFX>
	<BANKMSGSRSV1>
		<STMTTRNRS>
			<STMTRS>
				<BANKACCTFROM>
					<BANKID>30003
					<ACCTID>00012345678
				</BANKACCTFROM>
				<BANKTRANLIST>
					<DTSTART>'.$start.'
					<DTEND>'.$end.$transactions.'
				</BANKTRANLIST>
			</STMTRS>
		</STMTTRNRS>
	</BANKMSGSRSV1>
</OFX>';

		$filepath = tempnam(sys_get_temp_dir(), 'ofx');
		file_put_contents($filepath, $content);

		$ofx = OfxParserLib::extractFile($filepath);

		unlink($filepath);

		return $ofx;

	}

}
?>
