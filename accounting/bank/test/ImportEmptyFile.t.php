<?php
namespace bank;

/**
 * Un relevé OFX sans aucun mouvement ne se confond pas avec un relevé déjà importé.
 *
 * Le Crédit Mutuel rend, pour une période qu'il ne couvre pas, un fichier valide qui ne porte que
 * l'en-tête et le solde : `BANKTRANLIST` vide, `DTSTART` et `DTEND` à la date de l'export. Une
 * structure en a importé trois le 07/10/2026, et l'écran lui a répondu « n'avez-vous pas déjà
 * importé ce fichier ? » : elle a cherché un doublon là où la banque ne lui avait rien donné.
 *
 * Le cas « déjà importé » reste couvert, sans quoi un message qui dirait toujours « fichier vide »
 * passerait ce test.
 *
 * Lancement : dev/test package=bank file=ImportEmptyFile
 */
class ImportEmptyFileTest extends BankFixtureTest {

	public function testEmptyFileSaysItIsEmpty(): void {

		$fw = $this->import($this->getOfx(''));

		$this->assertTrue($fw->has('Import::ofxEmpty'), 'un relevé sans mouvement le dit, lu : '.json_encode($fw->get()));
		$this->assertFalse($fw->has('Import::nothingImported'), 'il ne suggère pas un fichier déjà importé');

	}

	public function testFileAlreadyImportedSaysSo(): void {

		$date = str_replace('-', '', \Clock::date());

		$ofx = $this->getOfx('
				<STMTTRN>
					<TRNTYPE>DEBIT
					<DTPOSTED>'.$date.'
					<TRNAMT>-12.50
					<FITID>decor-vide-'.uniqid().'
					<NAME>Mouvement du décor
				</STMTTRN>');

		$this->import($ofx);
		$fw = $this->import($ofx);

		$this->assertTrue($fw->has('Import::nothingImported'), 'le second import du même fichier suggère un doublon, lu : '.json_encode($fw->get()));
		$this->assertFalse($fw->has('Import::ofxEmpty'), 'un fichier qui porte un mouvement n\'est pas vide');

	}

	private function import(string $ofx): \FailWatch {

		$filepath = tempnam(sys_get_temp_dir(), 'ofx');
		file_put_contents($filepath, $ofx);

		$fw = new \FailWatch();

		ImportLib::importFile(\structure\Structure::getConnected(), $this->getBankAccount(), $filepath, 'decor-vide.ofx');

		unlink($filepath);

		return $fw;

	}

	/** La forme du fichier vide importé, identifiants du compte remplacés. */
	private function getOfx(string $transactions): string {

		$date = str_replace('-', '', \Clock::date()).'000000';

		return 'OFXHEADER:100
DATA:OFXSGML
VERSION:102
SECURITY:NONE
ENCODING:USASCII
CHARSET:1252
COMPRESSION:NONE
OLDFILEUID:NONE
NEWFILEUID:NONE

<OFX>
<BANKMSGSRSV1>
	<STMTTRNRS>
		<STMTRS>
			<CURDEF>EUR
			<BANKACCTFROM>
				<BANKID>99999
				<BRANCHID>00001
				<ACCTID>00000000001
				<ACCTTYPE>CHECKING
			</BANKACCTFROM>
			<BANKTRANLIST>
				<DTSTART>'.$date.'
				<DTEND>'.$date.$transactions.'
			</BANKTRANLIST>
			<LEDGERBAL>
				<BALAMT>100.00
				<DTASOF>'.$date.'
			</LEDGERBAL>
		</STMTRS>
	</STMTTRNRS>
</BANKMSGSRSV1>
</OFX>';

	}

}
?>
