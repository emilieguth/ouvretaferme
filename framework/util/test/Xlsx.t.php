<?php
namespace util;

/**
 * Le classeur écrit par `XlsxLib::build()` est un document remis à un tiers : ce test relit les en-têtes de son
 * archive, que tout lecteur de zip tolère et qu'Excel refuse, puis le XML de ses feuilles, pour ce qu'un tableur
 * fera de chaque cellule (nombre, date, texte), et pour l'échappement et la neutralisation des formules, qu'aucun
 * écran ne montre.
 *
 * Lancement : dev/test package=util file=Xlsx
 */
class XlsxTest extends \Test {

	/**
	 * L'archive lue octet par octet, depuis la fin de son répertoire central, sans lecteur de zip qui tolérerait ce
	 * qu'Excel refuse : chaque entrée avec son en-tête central, son en-tête local et son contenu décompressé.
	 *
	 * @return array{end: array, entries: list<array{central: array, local: array, content: string|false}>}
	 */
	private function unzip(string $archive): array {

		$end = unpack('Vsignature/vdisk/vdiskStart/vdiskEntries/ventries/Vsize/Voffset/vcommentLength', substr($archive, -22));

		$entries = [];
		$position = $end['offset'];

		for($index = 0; $index < $end['entries']; $index++) {

			$central = unpack('Vsignature/vmadeBy/vversion/vflags/vmethod/vtime/vdate/Vcrc/VcompressedSize/Vsize/vnameLength/vextraLength/vcommentLength/vdisk/vinternal/Vexternal/Voffset', substr($archive, $position, 46));
			$central['name'] = substr($archive, $position + 46, $central['nameLength']);

			$position += 46 + $central['nameLength'] + $central['extraLength'] + $central['commentLength'];

			$local = unpack('Vsignature/vversion/vflags/vmethod/vtime/vdate/Vcrc/VcompressedSize/Vsize/vnameLength/vextraLength', substr($archive, $central['offset'], 30));
			$local['name'] = substr($archive, $central['offset'] + 30, $local['nameLength']);
			$local['end'] = $central['offset'] + 30 + $local['nameLength'] + $local['extraLength'] + $central['compressedSize'];

			$entries[] = [
				'central' => $central,
				'local' => $local,
				'content' => gzinflate(substr($archive, $central['offset'] + 30 + $local['nameLength'] + $local['extraLength'], $central['compressedSize']))
			];

		}

		return ['end' => $end, 'entries' => $entries];

	}

	/** Les fichiers de l'archive, par chemin. */
	private function read(string $archive): array {

		$files = [];

		foreach($this->unzip($archive)['entries'] as $entry) {
			$files[$entry['central']['name']] = $entry['content'];
		}

		return $files;

	}

	/**
	 * Chaque entrée dans la forme la plus simple que la norme du zip admette : version 2.0 pour deflate, ni champ
	 * extra, ni drapeau, donc ni descripteur de données après le contenu, la même empreinte dans les deux en-têtes,
	 * et l'heure du serveur au format MS-DOS. L'archive de PharData, qu'Excel n'ouvrait pas, demandait la version 0
	 * et portait sur chaque entrée le champ extra Unix 0x756e et le drapeau UTF-8 0x0800.
	 */
	public function testArchive(): void {

		$this->setClock('2026-11-18 14:35:42');

		$archive = XlsxLib::build(['Une' => ['rows' => [['a', 1.5]]], 'Deux' => ['rows' => []]]);
		['end' => $end, 'entries' => $entries] = $this->unzip($archive);

		$this->assertEquals(0x06054b50, $end['signature'], 'la fin du répertoire central termine le fichier');
		$this->assertEquals(0, $end['commentLength'], 'l\'archive n\'a pas de commentaire');
		$this->assertEquals([0, 0], [$end['disk'], $end['diskStart']], 'l\'archive tient sur un seul disque');
		$this->assertEquals([7, 7], [$end['diskEntries'], $end['entries']], 'sept entrées annoncées sur ce disque et en tout');
		$this->assertEquals('[Content_Types].xml', $entries[0]['central']['name'], 'la table des types en première entrée');

		// 14:35:42 et le 18/11/2026 au format MS-DOS : les secondes par deux, les années depuis 1980
		$time = (14 << 11) | (35 << 5) | 21;
		$date = ((2026 - 1980) << 9) | (11 << 5) | 18;

		$position = 0;

		foreach($entries as ['central' => $central, 'local' => $local, 'content' => $content]) {

			$name = $central['name'];

			$this->assertEquals(0x02014b50, $central['signature'], $name.' a la signature d\'un en-tête central');
			$this->assertEquals(0x04034b50, $local['signature'], $name.' a la signature d\'un en-tête local');
			$this->assertEquals($position, $central['offset'], $name.' suit l\'entrée précédente');
			$this->assertEquals($name, $local['name'], $name.' porte le même nom dans ses deux en-têtes');

			$this->assertEquals(20, $local['version'], $name.' demande la version 2.0 dans son en-tête local');
			$this->assertEquals(20, $central['version'], $name.' demande la version 2.0 dans son en-tête central');
			$this->assertEquals(20, $central['madeBy'], $name.' est écrit en version 2.0 d\'un système MS-DOS');

			$this->assertEquals(0, $local['extraLength'], $name.' n\'a pas de champ extra dans son en-tête local');
			$this->assertEquals(0, $central['extraLength'], $name.' n\'a pas de champ extra dans son en-tête central');

			$this->assertEquals(0, $local['flags'], $name.' n\'a aucun drapeau dans son en-tête local');
			$this->assertEquals(0, $central['flags'], $name.' n\'a aucun drapeau dans son en-tête central');
			$this->assertEquals([8, 8], [$local['method'], $central['method']], $name.' est compressé par deflate dans ses deux en-têtes');

			$this->assertTrue(is_string($content) and simplexml_load_string($content) !== FALSE, $name.' se décompresse en XML bien formé');
			$this->assertEquals(crc32((string)$content), $local['crc'], $name.' porte l\'empreinte de son contenu dans son en-tête local');
			$this->assertEquals(crc32((string)$content), $central['crc'], $name.' porte l\'empreinte de son contenu dans son en-tête central');
			$this->assertEquals([strlen((string)$content), strlen((string)$content)], [$local['size'], $central['size']], $name.' porte sa taille dans ses deux en-têtes');
			$this->assertEquals($local['compressedSize'], $central['compressedSize'], $name.' porte la même taille compressée dans ses deux en-têtes');

			$this->assertEquals([$time, $date], [$local['time'], $local['date']], $name.' porte l\'heure du serveur dans son en-tête local');
			$this->assertEquals([$time, $date], [$central['time'], $central['date']], $name.' porte l\'heure du serveur dans son en-tête central');

			$position = $local['end'];

		}

		$this->assertEquals($position, $end['offset'], 'le répertoire central suit la dernière entrée');
		$this->assertEquals(strlen($archive), $end['offset'] + $end['size'] + 22, 'rien n\'est écrit entre le répertoire central et sa fin');

	}

	/** La cellule `$reference` de la première feuille, telle qu'écrite. */
	private function cell(array $rows, string $reference, array $columns = []): string {

		$sheet = $this->read(XlsxLib::build(['Feuille' => ['rows' => $rows, 'columns' => $columns]]))['xl/worksheets/sheet1.xml'];

		preg_match('/<c r="'.$reference.'"[^>]*>.*?<\/c>/', $sheet, $match);

		return $match[0] ?? '';

	}

	public function testPackage(): void {

		$files = $this->read(XlsxLib::build(['Une' => ['rows' => [['a']]], 'Deux' => ['rows' => []]]));

		$paths = array_keys($files);
		sort($paths);

		$this->assertEquals(
			['[Content_Types].xml', '_rels/.rels', 'xl/_rels/workbook.xml.rels', 'xl/styles.xml', 'xl/workbook.xml', 'xl/worksheets/sheet1.xml', 'xl/worksheets/sheet2.xml'],
			$paths,
			'les parties d\'un classeur, une feuille par entrée'
		);

		foreach($files as $path => $content) {
			$this->assertTrue(simplexml_load_string($content) !== FALSE, $path.' est du XML bien formé');
		}

		$this->assertTrue(str_contains($files['xl/workbook.xml'], '<sheet name="Une" sheetId="1" r:id="rId1"/><sheet name="Deux" sheetId="2" r:id="rId2"/>'), 'les feuilles dans l\'ordre donné');

	}

	public function testNumbersAreNumbers(): void {

		$this->assertEquals('<c r="A1" s="2"><v>1234.5</v></c>', $this->cell([[1234.5]], 'A1'), 'un décimal en nombre, au format à deux chiffres');
		$this->assertEquals('<c r="B1" s="0"><v>12</v></c>', $this->cell([[NULL, 12]], 'B1'), 'un entier en nombre, après une cellule vide');
		$this->assertEquals('<c r="A1" s="2"><v>-12.5</v></c>', $this->cell([[-12.5]], 'A1'), 'un nombre négatif reste un nombre');
		$this->assertEquals('', $this->cell([[INF]], 'A1'), 'un nombre infini n\'est pas écrit');
		$this->assertEquals('<c r="AA2" s="0"><v>1</v></c>', $this->cell([[], array_merge(array_fill(0, 26, NULL), [1])], 'AA2'), 'la vingt-septième colonne est AA');

	}

	public function testDates(): void {

		$this->assertEquals('<c r="A1" s="4"><v>46037</v></c>', $this->cell([['2026-01-15']], 'A1', [0 => XlsxLib::DATE]), 'une date en numéro de série');
		$this->assertEquals('<c r="A1" s="4"><v>2</v></c>', $this->cell([['1900-01-01']], 'A1', [0 => XlsxLib::DATE]), 'l\'origine des tableurs est le 30/12/1899');
		$this->assertTrue(str_contains($this->cell([['Total']], 'A1', [0 => XlsxLib::DATE]), 't="inlineStr"'), 'un libellé dans une colonne de dates reste un texte');
		$this->assertTrue(str_contains($this->cell([['2026-02-30']], 'A1', [0 => XlsxLib::DATE]), '<t xml:space="preserve">2026-02-30</t>'), 'une date impossible reste un texte');
		$this->assertTrue(str_contains($this->cell([['=2026-01-15']], 'A1', [0 => XlsxLib::DATE]), '&apos;=2026-01-15'), 'et passe par la neutralisation');
		$this->assertTrue(str_contains($this->cell([['2026-01-15']], 'A1'), 't="inlineStr"'), 'hors d\'une colonne de dates, une date est un texte');

	}

	public function testBold(): void {

		$sheet = $this->read(XlsxLib::build(['Feuille' => ['rows' => [['a', 1.5, '2026-01-15'], ['b']], 'columns' => [2 => XlsxLib::DATE], 'bold' => [0]]]))['xl/worksheets/sheet1.xml'];

		$this->assertTrue(str_contains($sheet, '<c r="A1" t="inlineStr" s="1">'), 'un texte en gras');
		$this->assertTrue(str_contains($sheet, '<c r="B1" s="3">'), 'un nombre en gras');
		$this->assertTrue(str_contains($sheet, '<c r="C1" s="5">'), 'une date en gras');
		$this->assertTrue(str_contains($sheet, '<c r="A2" t="inlineStr" s="0">'), 'la ligne suivante ne l\'est pas');

	}

	/**
	 * Un texte n'est pas évalué à l'ouverture, mais un tableur le relit en formule quand on édite la cellule : il
	 * prend l'apostrophe du CSV, même derrière un caractère de contrôle que le XML retire.
	 */
	public function testFormulasAreNeutralized(): void {

		$this->assertEquals('&apos;=1+1', XlsxLib::getText('=1+1'));
		$this->assertEquals('&apos;=1+1', XlsxLib::getText("\x01=1+1"), 'le caractère de contrôle est retiré avant la neutralisation');
		$this->assertEquals('&apos;@SUM(A1)', XlsxLib::getText('@SUM(A1)'));
		$this->assertEquals('&apos;+33 6', XlsxLib::getText('+33 6'));
		$this->assertEquals('-12.5', XlsxLib::getText('-12.5'), 'un nombre seul n\'appelle rien');
		$this->assertEquals('Vente du marché', XlsxLib::getText('Vente du marché'));

	}

	public function testTextIsEscaped(): void {

		$this->assertEquals('a&lt;b &amp; &quot;c&quot; &apos;d&apos;', XlsxLib::getText('a<b & "c" \'d\''), 'chevrons, esperluette et guillemets');
		$this->assertEquals('ab', XlsxLib::getText("a\x00\x0Bb"), 'les caractères que XML interdit sont retirés');
		$this->assertEquals("a\tb\nc", XlsxLib::getText("a\tb\nc"), 'tabulation et saut de ligne restent');
		$this->assertEquals('a?b', XlsxLib::getText("a\xFFb"), 'un octet invalide est remplacé, le texte n\'est pas perdu');
		$this->assertEquals(XlsxLib::CELL_LENGTH, mb_strlen(XlsxLib::getText(str_repeat('é', XlsxLib::CELL_LENGTH + 10))), 'borné à ce qu\'une cellule accepte');

	}

	public function testSheetNames(): void {

		$workbook = $this->read(XlsxLib::build([
			'Recettes [2026] : a/b' => ['rows' => []],
			'<script>&"' => ['rows' => []],
			str_repeat('x', 40) => ['rows' => []],
			'??' => ['rows' => []],
			str_repeat('x', 40).'y' => ['rows' => []],
			'-Recettes' => ['rows' => []],
			'=a' => ['rows' => []],
			'TOTAL' => ['rows' => []],
			'total' => ['rows' => []],
		]))['xl/workbook.xml'];

		$this->assertTrue(str_contains($workbook, 'name="Recettes 2026  ab"'), 'sans les caractères qu\'un tableur refuse');
		$this->assertTrue(str_contains($workbook, 'name="&lt;script&gt;&amp;&quot;"'), 'échappé en attribut');
		$this->assertTrue(str_contains($workbook, 'name="'.str_repeat('x', XlsxLib::SHEET_NAME_LENGTH).'"'), 'borné à 31 caractères');
		$this->assertTrue(str_contains($workbook, 'name="4" sheetId="4"'), 'un nom vide prend sa position');
		$this->assertTrue(str_contains($workbook, 'name="'.str_repeat('x', XlsxLib::SHEET_NAME_LENGTH - 4).' (5)" sheetId="5"'), 'un nom que la coupe rend identique à un précédent prend sa position');
		$this->assertTrue(str_contains($workbook, 'name="-Recettes"'), 'un nom de feuille n\'est pas neutralisé comme une formule');
		$this->assertTrue(str_contains($workbook, 'name="=a"'), 'un nom de feuille n\'est pas neutralisé comme une formule');
		$this->assertTrue(str_contains($workbook, 'name="total (9)" sheetId="9"'), 'deux noms qui ne diffèrent que par la casse sont le même nom');

	}

}
?>
