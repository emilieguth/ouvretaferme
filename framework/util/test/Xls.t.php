<?php
namespace util;

/**
 * `XlsLib::read()` lit des classeurs écrits par `XlsBookTest`, enregistrement par enregistrement, dans un
 * conteneur OLE2 assemblé par lui : aucun fichier réel n'entre dans le test. Chaque classeur porte les formes
 * qu'un tableur écrit pour une même valeur (texte partagé ou en ligne, nombre en double ou en RK, résultat d'une
 * formule), dans les deux façons de ranger le flux, dans la FAT ou dans le mini-flux, puis chaque classeur que le
 * lecteur doit refuser plutôt que lire de travers.
 *
 * Lancement : dev/test package=util file=Xls
 */
class XlsTest extends \Test {

	// Les cellules que chaque classeur porte, avec les valeurs qu'un lecteur doit en rendre
	private function cells(): array {

		return [
			'records' => XlsBookTest::labelSst(0, 0, 0).
				XlsBookTest::label(0, 1, 'Panier à 20 €').
				XlsBookTest::number(1, 0, 20.0).
				XlsBookTest::rk(1, 1, (7 << 2) | 0x02).
				XlsBookTest::rk(1, 2, (1234 << 2) | 0x03).
				XlsBookTest::rk(1, 3, 0x3FE00000).
				XlsBookTest::rk(1, 4, ((-3 << 2) | 0x02) & 0xFFFFFFFF).
				XlsBookTest::mulrk(2, 1, [(1 << 2) | 0x02, (2 << 2) | 0x02, (3 << 2) | 0x02]).
				XlsBookTest::formulaNumber(3, 0, 180.0).
				XlsBookTest::formulaString(3, 1, 'Cumul'),
			'expected' => [
				0 => [0 => 'Nom', 1 => 'Panier à 20 €'],
				1 => [0 => 20.0, 1 => 7.0, 2 => 12.34, 3 => 0.5, 4 => -3.0],
				2 => [1 => 1.0, 2 => 2.0, 3 => 3.0],
				3 => [0 => 180.0, 1 => 'Cumul'],
			],
		];

	}

	/**
	 * Un classeur au-dessus de 4 096 octets, rangé dans la FAT, avec deux feuilles de calcul et un graphique
	 * entre elles : les feuilles se rendent dans l'ordre de leurs onglets, sans le graphique.
	 */
	public function testFat(): void {

		['records' => $records, 'expected' => $expected] = $this->cells();

		// Des styles de cellule, que le lecteur saute, portent le flux au-dessus du seuil du mini-flux
		$globals = XlsBookTest::sst(['Nom']).str_repeat(XlsBookTest::record(0x00E0, str_repeat("\x00", 20)), 200);

		$stream = XlsBookTest::workbook([
			'24 novembre' => ['records' => $records, 'kind' => 0],
			'Graphique' => ['records' => '', 'kind' => 2],
			'1er décembre' => ['records' => XlsBookTest::labelSst(0, 0, 0), 'kind' => 0],
		], $globals);

		$this->assertTrue(strlen($stream) >= 4096, 'le flux dépasse le seuil du mini-flux');

		$this->assertEquals([
			'24 novembre' => $expected,
			'1er décembre' => [0 => [0 => 'Nom']],
		], XlsLib::read(XlsBookTest::container($stream)), 'chaque valeur se lit dans sa forme, feuille par feuille');

	}

	public function testMiniStream(): void {

		['records' => $records, 'expected' => $expected] = $this->cells();

		$stream = XlsBookTest::workbook(['Feuille' => ['records' => $records, 'kind' => 0]], XlsBookTest::sst(['Nom']));

		$this->assertTrue(strlen($stream) < 4096, 'le flux tient dans le mini-flux');
		$this->assertEquals(['Feuille' => $expected], XlsLib::read(XlsBookTest::container($stream)), 'le flux se lit dans le mini-flux');

	}

	/**
	 * Une table des textes partagés coupée par un CONTINUE au milieu d'un texte, qui y passe d'un octet à deux par
	 * caractère, puis un texte enrichi dont la mise en forme suit ses caractères et se saute.
	 */
	public function testSharedStringsContinue(): void {

		$first = 'Panier de légumes';
		$second = ' à 20 €';

		$sst = XlsBookTest::record(0x00FC, pack('VV', 3, 3).
			pack('vC', mb_strlen($first.$second), 0x00).mb_convert_encoding($first, 'ISO-8859-1', 'UTF-8')).
			XlsBookTest::record(0x003C, "\x01".mb_convert_encoding($second, 'UTF-16LE', 'UTF-8').
				pack('vCv', 4, 0x08, 1).'Gras'.pack('vv', 0, 1).
				XlsBookTest::string('Fin'));

		$stream = XlsBookTest::workbook(['Feuille' => ['records' => XlsBookTest::labelSst(0, 0, 0).XlsBookTest::labelSst(0, 1, 1).XlsBookTest::labelSst(0, 2, 2), 'kind' => 0]], $sst);

		$this->assertEquals(
			['Feuille' => [0 => [0 => 'Panier de légumes à 20 €', 1 => 'Gras', 2 => 'Fin']]],
			XlsLib::read(XlsBookTest::container($stream)),
			'le texte se recolle d\'un enregistrement au suivant'
		);

	}

	// Tout ce qui n'est pas un classeur BIFF8 lisible rend NULL, jamais un classeur à moitié lu
	public function testRefused(): void {

		$sheet = ['Feuille' => ['records' => XlsBookTest::labelSst(0, 0, 0), 'kind' => 0]];
		$valid = XlsBookTest::container(XlsBookTest::workbook($sheet, XlsBookTest::sst(['Nom'])));

		$this->assertEquals(['Feuille' => [0 => [0 => 'Nom']]], XlsLib::read($valid), 'le classeur de référence se lit');

		$this->assertEquals(NULL, XlsLib::read('%PDF-1.7'), 'un autre format');
		$this->assertEquals(NULL, XlsLib::read(substr($valid, 0, 1200)), 'un conteneur coupé');
		$this->assertEquals(NULL, XlsLib::read(XlsBookTest::container(XlsBookTest::workbook($sheet, XlsBookTest::sst(['Nom'])), difSectors: 1)), 'une FAT qui se poursuit dans un secteur DIF');
		$this->assertEquals(NULL, XlsLib::read(XlsBookTest::container(XlsBookTest::workbook($sheet, XlsBookTest::sst(['Nom'])), 'Book')), 'un flux Book, Excel 5 ou 95');
		$this->assertEquals(NULL, XlsLib::read(XlsBookTest::container(XlsBookTest::workbook($sheet, XlsBookTest::sst(['Nom']), 0x0500))), 'un BOF en BIFF5');
		$this->assertEquals(NULL, XlsLib::read(XlsBookTest::container(XlsBookTest::workbook($sheet, XlsBookTest::record(0x002F, str_repeat("\x00", 54)).XlsBookTest::sst(['Nom'])))), 'un classeur chiffré');
		$this->assertEquals(NULL, XlsLib::read(XlsBookTest::container(XlsBookTest::workbook($sheet))), 'un texte partagé absent de la table');

		// La FAT du classeur de référence, rebouclée sur son propre secteur de répertoire
		$loop = substr_replace($valid, pack('V', 1), 512 + 4, 4);
		$this->assertEquals(NULL, XlsLib::read($loop), 'une FAT qui boucle');

	}

	// Un fichier forgé ne fait ni épuiser la mémoire ni relire la même feuille
	public function testBounded(): void {

		$boundsheet = fn(string $name, int $offset) => XlsBookTest::record(0x0085, pack('VCC', $offset, 0, 0).XlsBookTest::shortString($name));

		$offset = strlen(XlsBookTest::bof(0x0005)) + strlen($boundsheet('A', 0)) * 2 + strlen(XlsBookTest::eof());
		$stream = XlsBookTest::bof(0x0005).$boundsheet('A', $offset).$boundsheet('B', $offset).XlsBookTest::eof().
			XlsBookTest::bof(0x0010).XlsBookTest::label(0, 0, 'Nom').XlsBookTest::eof();

		$this->assertEquals(NULL, XlsLib::read(XlsBookTest::container($stream)), 'deux onglets sur la même feuille');

		$single = XlsBookTest::bof(0x0005).$boundsheet('A', $offset - strlen($boundsheet('B', 0))).XlsBookTest::eof().
			XlsBookTest::bof(0x0010).XlsBookTest::label(0, 0, 'Nom').XlsBookTest::eof();

		$this->assertEquals(['A' => [0 => [0 => 'Nom']]], XlsLib::read(XlsBookTest::container($single)), 'le même classeur avec un seul onglet se lit');

		// Les enregistrements se lisent au fil du flux : 200 000 enregistrements vides avant une cellule ne coûtent que leurs 800 000 octets
		$empty = XlsBookTest::bof(0x0010).str_repeat(XlsBookTest::record(0x0000, ''), 200000).XlsBookTest::label(0, 0, 'Nom').XlsBookTest::eof();
		$stream = XlsBookTest::bof(0x0005).$boundsheet('A', strlen(XlsBookTest::bof(0x0005)) + strlen($boundsheet('A', 0)) + strlen(XlsBookTest::eof())).XlsBookTest::eof().$empty;

		$this->assertEquals(['A' => [0 => [0 => 'Nom']]], XlsLib::read(XlsBookTest::container($stream)), '200 000 enregistrements vides se lisent');

		// Un onglet sur la cellule de la feuille plutôt que sur son BOF
		$offset = strlen(XlsBookTest::bof(0x0005)) + strlen($boundsheet('A', 0)) + strlen(XlsBookTest::eof()) + strlen(XlsBookTest::bof(0x0010));
		$stream = XlsBookTest::bof(0x0005).$boundsheet('A', $offset).XlsBookTest::eof().
			XlsBookTest::bof(0x0010).XlsBookTest::label(0, 0, 'Nom').XlsBookTest::label(1, 0, 'Prénom').XlsBookTest::eof();

		$this->assertEquals(NULL, XlsLib::read(XlsBookTest::container($stream)), 'un onglet qui ne désigne pas un BOF');

		// 50 000 onglets désignant chacun un enregistrement distinct, lui-même, qui n'est pas un BOF : le premier fait refuser le classeur
		$size = strlen($boundsheet('00000', 0));
		$boundsheets = implode('', array_map(fn(int $position) => $boundsheet(sprintf('%05d', $position), strlen(XlsBookTest::bof(0x0005)) + $position * $size), range(0, 49999)));
		$stream = XlsBookTest::bof(0x0005).$boundsheets.XlsBookTest::eof();

		$this->assertEquals(NULL, XlsLib::read(XlsBookTest::container($stream)), '50 000 onglets qui ne désignent pas un BOF');

		// Vingt BOF logés à quatre octets d'écart, dont chacun annonce un contenu qui mène droit à son propre EOF : sans BOF ni EOF décomptés, chaque onglet relirait la même région
		$count = 20;
		$offset = strlen(XlsBookTest::bof(0x0005)) + strlen($boundsheet('F10', 0)) * $count + strlen(XlsBookTest::eof());
		$boundsheets = implode('', array_map(fn(int $position) => $boundsheet('F'.($position + 10), $offset + $position * 4), range(0, $count - 1)));
		$region = str_repeat(pack('vv', 0x0809, 4 * $count - 4), $count).str_repeat(XlsBookTest::eof(), $count);
		$stream = XlsBookTest::bof(0x0005).$boundsheets.XlsBookTest::eof().$region;

		$this->assertEquals(NULL, XlsLib::read(XlsBookTest::container($stream)), 'des BOF qui se chevauchent');

		// Vingt BOF à la suite et un seul EOF : chaque onglet lirait les feuilles qui le suivent
		$names = array_map(fn(int $position) => 'F'.$position, range(10, 29));
		$offset = strlen(XlsBookTest::bof(0x0005)) + strlen($boundsheet('F10', 0)) * count($names) + strlen(XlsBookTest::eof());
		$boundsheets = implode('', array_map(fn(int $position) => $boundsheet($names[$position], $offset + $position * strlen(XlsBookTest::bof(0x0010))), array_keys($names)));
		$stream = XlsBookTest::bof(0x0005).$boundsheets.XlsBookTest::eof().str_repeat(XlsBookTest::bof(0x0010), count($names)).XlsBookTest::eof();

		$this->assertEquals(NULL, XlsLib::read(XlsBookTest::container($stream)), 'des feuilles qui se chevauchent');

	}

}
?>
