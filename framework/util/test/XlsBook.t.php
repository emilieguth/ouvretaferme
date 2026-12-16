<?php
namespace util;

/**
 * L'écrivain des classeurs que lisent les tests de `XlsLib::read()` et des lecteurs qui s'en servent
 * (`external\ReadAmapjTest`) : des enregistrements BIFF8 écrits un par un, dans un conteneur OLE2 assemblé
 * ici. Aucun fichier réel n'entre dans un test.
 *
 * Abstraite, donc ignorée par `TestLib::run()`.
 */
abstract class XlsBookTest {

	const END_OF_CHAIN = 0xFFFFFFFE;
	const FREE_SECTOR = 0xFFFFFFFF;
	const FAT_SECTOR = 0xFFFFFFFD;

	public static function record(int $type, string $data): string {
		return pack('vv', $type, strlen($data)).$data;
	}

	public static function bof(int $kind, int $version = 0x0600): string {
		return self::record(0x0809, pack('vvvvVV', $version, $kind, 0, 0, 0, 0));
	}

	public static function eof(): string {
		return self::record(0x000A, '');
	}

	// Un texte en Latin-1 sur un octet par caractère quand il y tient, en UTF-16LE sinon, comme Excel l'écrit
	public static function characters(string $text): array {

		$latin = mb_convert_encoding($text, 'ISO-8859-1', 'UTF-8');

		if(mb_convert_encoding($latin, 'UTF-8', 'ISO-8859-1') === $text) {
			return [$latin, 0x00];
		}

		return [mb_convert_encoding($text, 'UTF-16LE', 'UTF-8'), 0x01];

	}

	public static function string(string $text): string {

		[$bytes, $options] = self::characters($text);

		return pack('vC', mb_strlen($text), $options).$bytes;

	}

	public static function labelSst(int $row, int $column, int $index): string {
		return self::record(0x00FD, pack('vvvV', $row, $column, 0, $index));
	}

	public static function label(int $row, int $column, string $text): string {
		return self::record(0x0204, pack('vvv', $row, $column, 0).self::string($text));
	}

	public static function number(int $row, int $column, float $value): string {
		return self::record(0x0203, pack('vvve', $row, $column, 0, $value));
	}

	public static function rk(int $row, int $column, int $rk): string {
		return self::record(0x027E, pack('vvvV', $row, $column, 0, $rk));
	}

	public static function mulrk(int $row, int $column, array $rks): string {

		$data = pack('vv', $row, $column);

		foreach($rks as $rk) {
			$data .= pack('vV', 0, $rk);
		}

		return self::record(0x00BD, $data.pack('v', $column + count($rks) - 1));

	}

	public static function formulaNumber(int $row, int $column, float $value): string {
		return self::record(0x0006, pack('vvve', $row, $column, 0, $value).pack('vV', 0, 0));
	}

	// Une formule dont le résultat est un texte, suivie du STRING qui le porte
	public static function formulaString(int $row, int $column, string $text): string {
		return self::record(0x0006, pack('vvv', $row, $column, 0)."\x00\x00\x00\x00\x00\x00\xFF\xFF".pack('vV', 0, 0)).
			self::record(0x0207, self::string($text));
	}

	public static function sst(array $strings): string {

		$data = pack('VV', count($strings), count($strings));

		foreach($strings as $text) {
			$data .= self::string($text);
		}

		return self::record(0x00FC, $data);

	}

	/**
	 * Le flux `Workbook` : le bloc global avec une BOUNDSHEET par feuille, puis chaque feuille entre son BOF et son
	 * EOF. `$sheets` donne par nom les enregistrements de la feuille et son type de BOUNDSHEET (0 une feuille de
	 * calcul, 2 un graphique).
	 */
	public static function workbook(array $sheets, string $globals = '', int $version = 0x0600): string {

		$boundsheetSize = fn(string $name) => 4 + 6 + strlen(self::shortString($name));

		$offset = strlen(self::bof(0x0005)) + strlen($globals) + strlen(self::eof());

		foreach(array_keys($sheets) as $name) {
			$offset += $boundsheetSize($name);
		}

		$boundsheets = '';
		$streams = '';

		foreach($sheets as $name => ['records' => $records, 'kind' => $kind]) {

			$stream = self::bof(0x0010, $version).$records.self::eof();

			$boundsheets .= self::record(0x0085, pack('VCC', $offset + strlen($streams), 0, $kind).self::shortString($name));
			$streams .= $stream;

		}

		return self::bof(0x0005, $version).$globals.$boundsheets.self::eof().$streams;

	}

	public static function shortString(string $text): string {

		[$bytes, $options] = self::characters($text);

		return pack('CC', mb_strlen($text), $options).$bytes;

	}

	// Une entrée du répertoire de 128 octets
	public static function directoryEntry(string $name, int $type, int $child, int $start, int $size): string {

		$encoded = mb_convert_encoding($name, 'UTF-16LE', 'UTF-8')."\x00\x00";

		return str_pad($encoded, 64, "\x00").
			pack('vCC', ($name === '') ? 0 : strlen($encoded), $type, 1).
			pack('VVV', self::FREE_SECTOR, self::FREE_SECTOR, $child).
			str_repeat("\x00", 16 + 4 + 16).
			pack('VVV', $start, $size, 0);

	}

	/**
	 * Le conteneur OLE2 en secteurs de 512 octets : la FAT en tête, en autant de secteurs qu'il en faut, le répertoire, puis le flux. Un flux
	 * sous 4 096 octets va dans le mini-flux, comme le veut [MS-CFB] : sa mini-FAT au secteur 2, le mini-flux à la
	 * suite, porté par l'entrée racine.
	 */
	public static function container(string $stream, string $name = 'Workbook', int $difSectors = 0): string {

		// Les secteurs de données se numérotent d'abord depuis 0, puis se décalent derrière la FAT et le répertoire
		$sectors = [];
		$fat = [];

		$chain = function(string $data) use (&$sectors, &$fat): int {

			$start = count($fat);
			$count = max(1, (int)ceil(strlen($data) / 512));

			for($position = 0; $position < $count; $position++) {
				$sectors[] = str_pad(substr($data, $position * 512, 512), 512, "\x00");
				$fat[] = ($position === $count - 1) ? self::END_OF_CHAIN : $start + $position + 1;
			}

			return $start;

		};

		if(strlen($stream) < 4096) {

			$count = (int)ceil(strlen($stream) / 64);
			$miniFat = [];

			for($position = 0; $position < $count; $position++) {
				$miniFat[] = ($position === $count - 1) ? self::END_OF_CHAIN : $position + 1;
			}

			$miniFatStart = $chain(pack('V*', ...array_pad($miniFat, 128, self::FREE_SECTOR)));

			$miniStream = str_pad($stream, $count * 64, "\x00");
			$rootStart = $chain($miniStream);

			$directory = self::directoryEntry('Root Entry', 5, 1, $rootStart, strlen($miniStream)).
				self::directoryEntry($name, 2, self::FREE_SECTOR, 0, strlen($stream));

			$miniFatSectors = 1;

		} else {

			$streamStart = $chain($stream);

			$directory = self::directoryEntry('Root Entry', 5, 1, self::END_OF_CHAIN, 0).
				self::directoryEntry($name, 2, self::FREE_SECTOR, $streamStart, strlen($stream));

			$miniFatStart = self::END_OF_CHAIN;
			$miniFatSectors = 0;

		}

		$directory = str_pad($directory, 512, self::directoryEntry('', 0, self::FREE_SECTOR, self::FREE_SECTOR, 0));

		$fatSectors = (int)ceil((count($fat) + 1) / 127);
		$shift = fn(int $sector) => in_array($sector, [self::END_OF_CHAIN, self::FREE_SECTOR], TRUE) ? $sector : $sector + $fatSectors + 1;

		$fat = [
			...array_fill(0, $fatSectors, self::FAT_SECTOR),
			self::END_OF_CHAIN,
			...array_map($shift, $fat),
		];

		// Le flux rangé dans le mini-flux se compte en mini-secteurs, qui ne se décalent pas
		$directory = self::shiftDirectory($directory, $shift, ($miniFatSectors > 0) ? [0] : [0, 1]);
		$miniFatStart = $shift($miniFatStart);

		$header = "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1".str_repeat("\x00", 16).
			pack('vvvvv', 0x003E, 3, 0xFFFE, 9, 6).str_repeat("\x00", 6).
			pack('VVVVV', 0, $fatSectors, $fatSectors, 0, 4096).
			pack('VVVV', $miniFatStart, $miniFatSectors, ($difSectors > 0) ? 4 : self::END_OF_CHAIN, $difSectors).
			pack('V*', ...array_pad(range(0, $fatSectors - 1), 109, self::FREE_SECTOR));

		return $header.
			pack('V*', ...array_pad($fat, $fatSectors * 128, self::FREE_SECTOR)).
			$directory.
			implode('', $sectors);

	}

	// Le premier secteur des entrées du répertoire qui pointent la FAT, décalé derrière elle
	private static function shiftDirectory(string $directory, \Closure $shift, array $entries): string {

		foreach($entries as $entry) {
			$position = $entry * 128 + 116;
			$directory = substr_replace($directory, pack('V', $shift(unpack('V', $directory, $position)[1])), $position, 4);
		}

		return $directory;

	}

	/**
	 * Un classeur d'une feuille, depuis ses cellules rangées par ligne puis par colonne : un texte en
	 * LABEL, un nombre en NUMBER.
	 *
	 * @param array<int, array<int, float|string>> $rows
	 */
	public static function getBook(array $rows, string $name = 'Feuille'): string {
		return self::container(self::workbook([$name => ['records' => self::getRecords($rows), 'kind' => 0]]));
	}

	/**
	 * @param array<string, array<int, array<int, float|string>>> $sheets
	 */
	public static function getBookSheets(array $sheets): string {
		return self::container(self::workbook(array_map(fn(array $rows) => ['records' => self::getRecords($rows), 'kind' => 0], $sheets)));
	}

	private static function getRecords(array $rows): string {

		$records = '';

		foreach($rows as $row => $cells) {
			foreach($cells as $column => $value) {
				$records .= is_string($value) ? self::label($row, $column, $value) : self::number($row, $column, (float)$value);
			}
		}

		return $records;

	}

}
?>
