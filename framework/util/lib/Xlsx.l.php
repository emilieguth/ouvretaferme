<?php
namespace util;

/**
 * Écrit un classeur .xlsx sans librairie : quelques fichiers XML de SpreadsheetML mis dans un zip.
 *
 * Une feuille est un tableau de lignes, et une cellule un scalaire : NULL est vide, un entier ou un décimal
 * s'écrit en nombre (un décimal à deux chiffres après la virgule), une chaîne en texte. Aucune formule n'est
 * écrite, un total arrive déjà calculé.
 */
class XlsxLib {

	/** Type de colonne : une chaîne AAAA-MM-JJ y devient une date, triable et filtrable comme telle */
	const DATE = 'date';

	/** Ce qu'Excel accepte dans une cellule et dans un nom de feuille, au-delà il refuse d'ouvrir le fichier */
	const CELL_LENGTH = 32767;
	const SHEET_NAME_LENGTH = 31;

	/** Les styles de `getStyles()`, dans l'ordre de leur déclaration, chacun suivi de sa variante en gras */
	private const STYLE_TEXT = 0;
	private const STYLE_DECIMAL = 2;
	private const STYLE_DATE = 4;

	/** La version 2.0 du format zip, la première qui décompresse deflate, et le numéro de deflate */
	private const ZIP_VERSION = 20;
	private const ZIP_DEFLATE = 8;

	/**
	 * @param array<string, array{rows: list<list<int|float|string|null>>, columns?: array<int, string>, bold?: list<int>}> $sheets
	 *  Par nom de feuille : ses lignes, le type de certaines colonnes par leur position (`self::DATE`), et
	 *  les positions des lignes à écrire en gras.
	 * @return string le contenu du fichier
	 */
	public static function build(array $sheets): string {

		$files = [];
		$names = [];
		$position = 0;

		foreach($sheets as $name => $sheet) {

			$position++;

			$names[$position] = self::getSheetName((string)$name, $position, $names);
			$files['xl/worksheets/sheet'.$position.'.xml'] = self::getSheet($sheet['rows'], $sheet['columns'] ?? [], $sheet['bold'] ?? []);

		}

		$files = [
			'[Content_Types].xml' => self::getContentTypes(array_keys($names)),
			'_rels/.rels' => self::getRelationships(),
			'xl/workbook.xml' => self::getWorkbook($names),
			'xl/_rels/workbook.xml.rels' => self::getWorkbookRelationships(array_keys($names)),
			'xl/styles.xml' => self::getStyles(),
		] + $files;

		return self::zip($files);

	}

	/**
	 * L'archive est écrite octet par octet, ni par ZipArchive, dont l'extension n'est pas installée partout, ni par
	 * PharData, qui demande la version 0 pour un contenu compressé par deflate, quand la norme du zip en demande
	 * 2.0, et ajoute à chaque entrée un champ extra Unix et le drapeau UTF-8. Un tel fichier ne s'ouvrait pas dans
	 * Excel (« Nous avons trouvé un problème dans le contenu »). Chaque entrée prend ici la forme la plus simple que
	 * la norme admette : version 2.0, deflate, ni drapeau, ni champ extra, ni descripteur de données après le contenu.
	 */
	private static function zip(array $files): string {

		[$time, $date] = self::getDosDateTime();

		$entries = '';
		$directory = '';

		foreach($files as $path => $content) {

			$compressed = gzdeflate($content);

			// Commun aux deux en-têtes : version, drapeaux, méthode, heure, date, empreinte, tailles compressée et
			// d'origine, longueurs du nom et du champ extra
			$header = pack('vvvvvVVVvv', self::ZIP_VERSION, 0, self::ZIP_DEFLATE, $time, $date, crc32($content), strlen($compressed), strlen($content), strlen($path), 0);

			// L'en-tête central le précède de la version de l'auteur et le suit de la longueur du commentaire, du disque,
			// des attributs interne et externe et de la position de l'entrée
			$directory .= "PK\x01\x02".pack('v', self::ZIP_VERSION).$header.pack('vvvVV', 0, 0, 0, 0, strlen($entries)).$path;
			$entries .= "PK\x03\x04".$header.$path.$compressed;

		}

		// Disque, disque du répertoire, entrées sur ce disque et en tout, taille et position du répertoire, longueur du commentaire
		return $entries.$directory."PK\x05\x06".pack('vvvvVVv', 0, 0, count($files), count($files), strlen($directory), strlen($entries), 0);

	}

	/**
	 * L'heure et la date d'une entrée au format MS-DOS, le seul d'un en-tête sans champ extra : les secondes par deux,
	 * les années depuis 1980.
	 *
	 * @return array{int, int}
	 */
	private static function getDosDateTime(): array {

		[$year, $month, $day, $hour, $minute, $second] = array_map(intval(...), explode(' ', \Clock::format('Y n j G i s')));

		return [
			($hour << 11) | ($minute << 5) | intdiv($second, 2),
			(($year - 1980) << 9) | ($month << 5) | $day
		];

	}

	private static function getSheet(array $rows, array $columns, array $bold): string {

		$bold = array_flip($bold);
		$widths = [];

		$xmlRows = '';

		foreach(array_values($rows) as $index => $row) {

			$isBold = isset($bold[$index]);
			$xmlCells = '';

			foreach(array_values($row) as $column => $value) {

				if($value === NULL) {
					continue;
				}

				$reference = self::getColumnLetter($column).($index + 1);

				[$xmlCell, $width] = self::getCell($reference, $value, $columns[$column] ?? NULL, $isBold);

				$xmlCells .= $xmlCell;
				$widths[$column] = max($widths[$column] ?? 0, $width);

			}

			$xmlRows .= '<row r="'.($index + 1).'">'.$xmlCells.'</row>';

		}

		$xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
		$xml .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';

			if($widths !== []) {

				ksort($widths);

				$xml .= '<cols>';
				foreach($widths as $column => $width) {
					// Une colonne de texte long s'arrête à 60 caractères : au-delà, la feuille ne se lit plus d'un coup d'œil
					$xml .= '<col min="'.($column + 1).'" max="'.($column + 1).'" width="'.min(60, $width + 2).'" customWidth="1"/>';
				}
				$xml .= '</cols>';

			}

			$xml .= '<sheetData>'.$xmlRows.'</sheetData>';

		$xml .= '</worksheet>';

		return $xml;

	}

	/**
	 * Une cellule et la largeur de ce qu'elle affiche, en caractères.
	 *
	 * @return array{string, int}
	 */
	private static function getCell(string $reference, int|float|string $value, ?string $type, bool $isBold): array {

		$shift = $isBold ? 1 : 0;

		if(is_int($value)) {
			return ['<c r="'.$reference.'" s="'.(self::STYLE_TEXT + $shift).'"><v>'.$value.'</v></c>', strlen((string)$value)];
		}

		if(is_float($value)) {

			if(is_finite($value) === FALSE) {
				return ['', 0];
			}

			return ['<c r="'.$reference.'" s="'.(self::STYLE_DECIMAL + $shift).'"><v>'.$value.'</v></c>', strlen(number_format($value, 2, ',', ' '))];

		}

		if($type === self::DATE) {

			$serial = self::getDateSerial($value);

			if($serial !== NULL) {
				return ['<c r="'.$reference.'" s="'.(self::STYLE_DATE + $shift).'"><v>'.$serial.'</v></c>', 10];
			}

		}

		$text = self::getText($value);

		return [
			'<c r="'.$reference.'" t="inlineStr" s="'.(self::STYLE_TEXT + $shift).'"><is><t xml:space="preserve">'.$text.'</t></is></c>',
			mb_strlen(htmlspecialchars_decode($text, ENT_XML1 | ENT_QUOTES))
		];

	}

	/**
	 * Le texte d'une cellule, prêt pour le XML, nettoyé dans cet ordre :
	 * - un octet UTF-8 invalide est remplacé, sans quoi l'échappement rendrait une chaîne vide ;
	 * - les caractères que XML 1.0 interdit sont retirés, sans quoi le fichier ne s'ouvre pas ;
	 * - une formule est neutralisée par l'apostrophe du CSV, après le retrait : « \x01=1+1 » commence alors par
	 *   « = ». Un texte n'est pas évalué à l'ouverture, mais un tableur le relit en formule dès qu'on édite la cellule ;
	 * - le texte est échappé, guillemets compris.
	 */
	public static function getText(string $value): string {

		$value = CsvLib::neutralizeFormulas([self::getValid($value)])[0];
		$value = mb_substr($value, 0, self::CELL_LENGTH);

		return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

	}

	/** Le nombre de jours depuis le 30/12/1899, origine des dates d'un tableur, ou NULL si ce n'est pas une date. */
	private static function getDateSerial(string $value): ?int {

		if(preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/', $value, $match) !== 1) {
			return NULL;
		}

		if(checkdate((int)$match[2], (int)$match[3], (int)$match[1]) === FALSE) {
			return NULL;
		}

		return new \DateTimeImmutable('1899-12-30', new \DateTimeZone('UTC'))
			->diff(new \DateTimeImmutable($value, new \DateTimeZone('UTC')))
			->days;

	}

	/** Le texte sans octet UTF-8 invalide, que l'échappement viderait, ni caractère que XML 1.0 interdit. */
	private static function getValid(string $value): string {

		$value = mb_scrub($value, 'UTF-8');

		return preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $value);

	}

	/**
	 * Le nom d'une feuille, sans les caractères qu'un tableur refuse, borné à sa longueur et échappé pour l'attribut.
	 * Il n'est pas neutralisé comme une cellule : un nom de feuille n'est jamais lu en formule, et l'apostrophe en tête
	 * le ferait refuser. Un tableur refuse aussi deux feuilles du même nom, sans égard à la casse : un nom que la coupe
	 * rend identique à un précédent prend sa position en suffixe.
	 */
	private static function getSheetName(string $name, int $position, array $namesTaken): string {

		$name = self::getValid($name);
		$name = trim(str_replace(['[', ']', ':', '*', '?', '/', '\\'], '', $name), "' ");
		$name = mb_substr($name, 0, self::SHEET_NAME_LENGTH);

		$taken = array_map(fn($nameTaken) => mb_strtolower(htmlspecialchars_decode($nameTaken, ENT_XML1 | ENT_QUOTES)), $namesTaken);

		if($name === '') {
			$name = (string)$position;
		} else if(in_array(mb_strtolower($name), $taken, TRUE)) {
			$suffix = ' ('.$position.')';
			$name = mb_substr($name, 0, self::SHEET_NAME_LENGTH - mb_strlen($suffix)).$suffix;
		}

		return htmlspecialchars($name, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

	}

	/** A pour la première colonne, Z pour la vingt-sixième, AA pour la suivante. */
	private static function getColumnLetter(int $column): string {

		$letter = '';

		for($column++; $column > 0; $column = intdiv($column - 1, 26)) {
			$letter = chr(65 + ($column - 1) % 26).$letter;
		}

		return $letter;

	}

	private static function getContentTypes(array $positions): string {

		$xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
		$xml .= '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">';
			$xml .= '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>';
			$xml .= '<Default Extension="xml" ContentType="application/xml"/>';
			$xml .= '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>';
			$xml .= '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
			foreach($positions as $position) {
				$xml .= '<Override PartName="/xl/worksheets/sheet'.$position.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
			}
		$xml .= '</Types>';

		return $xml;

	}

	private static function getRelationships(): string {

		$xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
		$xml .= '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
			$xml .= '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>';
		$xml .= '</Relationships>';

		return $xml;

	}

	private static function getWorkbook(array $names): string {

		$xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
		$xml .= '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">';
			$xml .= '<sheets>';
				foreach($names as $position => $name) {
					$xml .= '<sheet name="'.$name.'" sheetId="'.$position.'" r:id="rId'.$position.'"/>';
				}
			$xml .= '</sheets>';
		$xml .= '</workbook>';

		return $xml;

	}

	private static function getWorkbookRelationships(array $positions): string {

		$xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
		$xml .= '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
			foreach($positions as $position) {
				$xml .= '<Relationship Id="rId'.$position.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$position.'.xml"/>';
			}
			$xml .= '<Relationship Id="rId'.(count($positions) + 1).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';
		$xml .= '</Relationships>';

		return $xml;

	}

	/**
	 * Texte, décimal et date, chacun suivi de sa variante en gras. Les deux formats sont écrits en toutes lettres :
	 * le format de date prédéfini d'un tableur suit la langue du poste, et rendrait 01/31/2026 en anglais.
	 */
	private static function getStyles(): string {

		$xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
		$xml .= '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
			$xml .= '<numFmts count="2">';
				$xml .= '<numFmt numFmtId="164" formatCode="#,##0.00"/>';
				$xml .= '<numFmt numFmtId="165" formatCode="dd/mm/yyyy"/>';
			$xml .= '</numFmts>';
			$xml .= '<fonts count="2">';
				$xml .= '<font><sz val="11"/><name val="Calibri"/></font>';
				$xml .= '<font><b/><sz val="11"/><name val="Calibri"/></font>';
			$xml .= '</fonts>';
			$xml .= '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>';
			$xml .= '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>';
			$xml .= '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>';
			$xml .= '<cellXfs count="6">';
				$xml .= '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>';
				$xml .= '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>';
				$xml .= '<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>';
				$xml .= '<xf numFmtId="164" fontId="1" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1"/>';
				$xml .= '<xf numFmtId="165" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>';
				$xml .= '<xf numFmtId="165" fontId="1" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1"/>';
			$xml .= '</cellXfs>';
		$xml .= '</styleSheet>';

		return $xml;

	}

}
?>
