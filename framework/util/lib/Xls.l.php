<?php
namespace util;

/**
 * Lit les cellules d'un classeur .xls d'Excel 97 à 2003 sans librairie : un flux `Workbook` au format BIFF8,
 * rangé dans un conteneur OLE2 (Compound File Binary, [MS-CFB]), dont les enregistrements sont décrits par
 * [MS-XLS].
 *
 * Seules les valeurs se lisent : texte, nombre, et résultat en cache d'une formule, que le tableur a calculé
 * avant d'enregistrer. Les styles, les formats de date, les fusions et les feuilles de graphique sont sautés.
 * Une date se lit donc comme son numéro de série, et un texte comme il est écrit.
 *
 * Le conteneur se lit jusqu'à 109 secteurs de FAT, ceux que l'en-tête désigne lui-même, soit un classeur
 * d'environ 6,8 Mo : au-delà, la FAT se poursuit dans des secteurs DIF, que ce lecteur ne suit pas.
 *
 * Le texte résultat d'une formule, dans le STRING qui la suit, se lit dans ce seul enregistrement : un texte
 * assez long pour se poursuivre dans un CONTINUE, au-delà de 8 224 octets, fait rendre NULL au classeur entier.
 */
class XlsLib {

	private const SIGNATURE = "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1";

	// Les numéros de secteur réservés de [MS-CFB] : tout ce qui est au-dessus ferme une chaîne
	private const SECTOR_LAST = 0xFFFFFFFA;
	private const END_OF_CHAIN = 0xFFFFFFFE;
	private const FREE_SECTOR = 0xFFFFFFFF;

	private const DIRECTORY_SIZE = 128;
	private const DIRECTORY_STREAM = 2;
	private const DIRECTORY_ROOT = 5;

	private const BIFF8 = 0x0600;

	private const RECORD_BOF = 0x0809;
	private const RECORD_EOF = 0x000A;
	private const RECORD_FILEPASS = 0x002F;
	private const RECORD_BOUNDSHEET = 0x0085;
	private const RECORD_SST = 0x00FC;
	private const RECORD_CONTINUE = 0x003C;
	private const RECORD_LABELSST = 0x00FD;
	private const RECORD_LABEL = 0x0204;
	private const RECORD_NUMBER = 0x0203;
	private const RECORD_RK = 0x027E;
	private const RECORD_MULRK = 0x00BD;
	private const RECORD_FORMULA = 0x0006;
	private const RECORD_STRING = 0x0207;

	// Le type d'une feuille dans BOUNDSHEET : 0 pour une feuille de calcul, les autres sont des graphiques ou des macros
	private const SHEET_WORKSHEET = 0;

	/**
	 * Les feuilles de calcul du classeur, dans l'ordre de leurs onglets : par nom de feuille, ses lignes, et dans
	 * chacune ses cellules non vides, par numéro de colonne. Lignes et colonnes se comptent depuis 0. NULL pour un
	 * contenu qui n'est pas un classeur BIFF8 lisible : autre format, classeur Excel 5 ou 95 (flux `Book`),
	 * classeur chiffré, conteneur abîmé ou trop grand pour la FAT de l'en-tête.
	 *
	 * @return array<string, array<int, array<int, float|string>>>|null
	 */
	public static function read(string $content): ?array {

		$stream = self::getWorkbook($content);

		if($stream === NULL) {
			return NULL;
		}

		return self::getSheets($stream);

	}

	/**
	 * Le flux `Workbook` du conteneur, lu dans la FAT, ou dans le mini-flux quand il est plus petit que le seuil
	 * de l'en-tête (4 096 octets d'ordinaire).
	 */
	private static function getWorkbook(string $content): ?string {

		if(strlen($content) < 512 or str_starts_with($content, self::SIGNATURE) === FALSE) {
			return NULL;
		}

		$header = unpack('vsectorShift/vminiSectorShift', $content, 0x1E) +
			unpack('VfatSectors/VdirectoryStart', $content, 0x2C) +
			unpack('VminiCutoff/VminiFatStart/VminiFatSectors/VdifStart/VdifSectors', $content, 0x38);

		if(
			in_array($header['sectorShift'], [9, 12], TRUE) === FALSE or
			$header['miniSectorShift'] !== 6 or
			$header['difSectors'] !== 0 or
			$header['fatSectors'] > 109
		) {
			return NULL;
		}

		$sectorSize = 1 << $header['sectorShift'];

		$fat = [];

		foreach(array_slice(unpack('V109', $content, 0x4C), 0, $header['fatSectors']) as $sector) {

			$data = self::getSector($content, $sector, $sectorSize);

			if($data === NULL) {
				return NULL;
			}

			array_push($fat, ...array_values(unpack('V'.($sectorSize / 4), $data)));

		}

		$directory = self::getChain($content, $fat, $header['directoryStart'], $sectorSize);

		if($directory === NULL) {
			return NULL;
		}

		$root = NULL;
		$workbook = NULL;

		for($position = 0; $position + self::DIRECTORY_SIZE <= strlen($directory); $position += self::DIRECTORY_SIZE) {

			$entry = unpack('vnameLength/Ctype', $directory, $position + 64) + unpack('Vstart/Vsize', $directory, $position + 116);
			// Le nom tient dans les 64 premiers octets de l'entrée : une longueur forgée au-delà lirait les champs qui suivent
			$name = mb_convert_encoding(substr($directory, $position, min(64, max(0, $entry['nameLength'] - 2))), 'UTF-8', 'UTF-16LE');

			if($entry['type'] === self::DIRECTORY_ROOT) {
				$root = $entry;
			} else if($entry['type'] === self::DIRECTORY_STREAM and $name === 'Workbook') {
				$workbook = $entry;
			}

		}

		// Un classeur sans flux `Workbook` est soit autre chose qu'un classeur, soit un Excel 5 ou 95, dont le flux `Book` est en BIFF5
		if($root === NULL or $workbook === NULL) {
			return NULL;
		}

		if($workbook['size'] >= $header['miniCutoff']) {
			$stream = self::getChain($content, $fat, $workbook['start'], $sectorSize);
		} else {

			$miniFat = self::getChain($content, $fat, $header['miniFatStart'], $sectorSize);
			$miniStream = self::getChain($content, $fat, $root['start'], $sectorSize);

			if($miniFat === NULL or $miniStream === NULL) {
				return NULL;
			}

			$stream = self::getMiniChain($miniStream, array_values(unpack('V'.(strlen($miniFat) / 4), $miniFat)), $workbook['start']);

		}

		if($stream === NULL or strlen($stream) < $workbook['size']) {
			return NULL;
		}

		return substr($stream, 0, $workbook['size']);

	}

	private static function getSector(string $content, int $sector, int $sectorSize): ?string {

		$data = substr($content, ($sector + 1) * $sectorSize, $sectorSize);

		return (strlen($data) === $sectorSize) ? $data : NULL;

	}

	/**
	 * Les secteurs d'une chaîne de la FAT mis bout à bout. Un secteur déjà lu ferme la chaîne en erreur : une
	 * FAT abîmée qui boucle ne fait pas tourner la lecture sans fin.
	 */
	private static function getChain(string $content, array $fat, int $sector, int $sectorSize): ?string {

		$data = '';
		$seen = [];

		while($sector <= self::SECTOR_LAST) {

			if(isset($seen[$sector]) or isset($fat[$sector]) === FALSE) {
				return NULL;
			}

			$seen[$sector] = TRUE;

			$part = self::getSector($content, $sector, $sectorSize);

			if($part === NULL) {
				return NULL;
			}

			$data .= $part;
			$sector = $fat[$sector];

		}

		return ($sector === self::END_OF_CHAIN or $sector === self::FREE_SECTOR) ? $data : NULL;

	}

	private static function getMiniChain(string $miniStream, array $miniFat, int $sector): ?string {

		$data = '';
		$seen = [];

		while($sector <= self::SECTOR_LAST) {

			if(isset($seen[$sector]) or isset($miniFat[$sector]) === FALSE) {
				return NULL;
			}

			$seen[$sector] = TRUE;

			$part = substr($miniStream, $sector * 64, 64);

			if(strlen($part) !== 64) {
				return NULL;
			}

			$data .= $part;
			$sector = $miniFat[$sector];

		}

		return ($sector === self::END_OF_CHAIN) ? $data : NULL;

	}

	/**
	 * L'enregistrement qui commence à `$position`, au moins quatre octets avant la fin du flux : son type, son
	 * contenu et la position du suivant. NULL quand le contenu annoncé dépasse la fin du flux.
	 *
	 * Les enregistrements se lisent ainsi un à un, à la position où l'on en est, sans que le flux soit découpé
	 * d'avance : ce qui reste en mémoire est le flux et les cellules lues, quel que soit le nombre
	 * d'enregistrements qu'il porte.
	 *
	 * @return array{type: int, data: string, next: int}|null
	 */
	private static function getRecord(string $stream, int $position): ?array {

		['type' => $type, 'size' => $size] = unpack('vtype/vsize', $stream, $position);

		if($position + 4 + $size > strlen($stream)) {
			return NULL;
		}

		return ['type' => $type, 'data' => substr($stream, $position + 4, $size), 'next' => $position + 4 + $size];

	}

	// BOUNDSHEET désigne sa feuille par la position de son BOF dans le flux, qu'un fichier forgé peut faire tomber sur n'importe quel octet
	private static function isBof(string $stream, int $position): bool {

		return ($position + 4 <= strlen($stream) and unpack('v', $stream, $position)[1] === self::RECORD_BOF);

	}

	private static function getSheets(string $stream): ?array {

		$length = strlen($stream);

		$record = ($length >= 4) ? self::getRecord($stream, 0) : NULL;

		if($record === NULL or $record['type'] !== self::RECORD_BOF or strlen($record['data']) < 2) {
			return NULL;
		}

		if(unpack('v', $record['data'])[1] !== self::BIFF8) {
			return NULL;
		}

		$strings = [];
		$sheets = [];

		// Les positions déjà désignées par un onglet : deux onglets sur le même BOF feraient relire la même feuille autant de fois
		$sheetPositions = [];

		// Le bloc global, jusqu'à son EOF : les feuilles et la table des textes partagés
		for($position = 0; $position + 4 <= $length; $position = $record['next']) {

			$record = self::getRecord($stream, $position);

			if($record === NULL) {
				return NULL;
			}

			if($record['type'] === self::RECORD_EOF) {
				break;
			}

			switch($record['type']) {

				case self::RECORD_FILEPASS :
					return NULL;

				case self::RECORD_BOUNDSHEET :

					if(strlen($record['data']) < 8) {
						return NULL;
					}

					['offset' => $offset, 'kind' => $kind] = unpack('Voffset/Cstate/Ckind', $record['data']);

					if($kind === self::SHEET_WORKSHEET) {

						$name = self::getShortString($record['data'], 6);

						if($name === NULL or isset($sheetPositions[$offset]) or self::isBof($stream, $offset) === FALSE) {
							return NULL;
						}

						$sheetPositions[$offset] = TRUE;
						$sheets[$name] = $offset;

					}

					break;

				case self::RECORD_SST :

					$parts = [$record['data']];

					// Un CONTINUE illisible arrête la table ici, et le bloc global le refuse quand il y arrive
					for($next = $record['next']; $next + 4 <= $length; $next = $continue['next']) {

						$continue = self::getRecord($stream, $next);

						if($continue === NULL or $continue['type'] !== self::RECORD_CONTINUE) {
							break;
						}

						$parts[] = $continue['data'];

					}

					$strings = self::getSharedStrings($parts);

					if($strings === NULL) {
						return NULL;
					}

					break;

			}

		}

		$workbook = [];

		// Les feuilles se lisent toutes ensemble sur au plus la longueur du flux, chaque enregistrement compté de son BOF à son EOF : des onglets forgés dont les feuilles se chevauchent ne font pas relire le flux une fois par onglet
		$budget = $length;

		foreach($sheets as $name => $start) {

			$cells = self::getCells($stream, $start, $strings, $budget);

			if($cells === NULL) {
				return NULL;
			}

			$workbook[$name] = $cells;

		}

		return $workbook;

	}

	/**
	 * Les cellules d'une feuille, depuis son BOF jusqu'à son EOF. `$budget` est ce qu'il reste d'octets à lire,
	 * toutes feuilles confondues.
	 *
	 * @return array<int, array<int, float|string>>|null
	 */
	private static function getCells(string $stream, int $start, array $strings, int &$budget): ?array {

		$length = strlen($stream);
		$cells = [];

		// La valeur texte d'une formule suit la formule, dans un STRING
		$formula = NULL;

		$record = self::getRecord($stream, $start);

		if($record === NULL) {
			return NULL;
		}

		// Le BOF et l'EOF se décomptent comme les cellules : des feuilles forgées faites de leurs seuls BOF et EOF ne lisent pas le flux sans fin
		$budget -= $record['next'] - $start;

		if($budget < 0) {
			return NULL;
		}

		for($recordPosition = $record['next']; $recordPosition + 4 <= $length; $recordPosition = $record['next']) {

			$record = self::getRecord($stream, $recordPosition);

			if($record === NULL) {
				return NULL;
			}

			$budget -= $record['next'] - $recordPosition;

			if($budget < 0) {
				return NULL;
			}

			if($record['type'] === self::RECORD_EOF) {
				break;
			}

			['type' => $type, 'data' => $data] = $record;

			if(in_array($type, [self::RECORD_LABELSST, self::RECORD_LABEL, self::RECORD_NUMBER, self::RECORD_RK, self::RECORD_MULRK, self::RECORD_FORMULA], TRUE)) {

				if(strlen($data) < 6) {
					return NULL;
				}

				['row' => $row, 'column' => $column] = unpack('vrow/vcolumn', $data);

			}

			switch($type) {

				case self::RECORD_LABELSST :

					if(strlen($data) < 10) {
						return NULL;
					}

					$value = $strings[unpack('V', $data, 6)[1]] ?? NULL;

					if($value === NULL) {
						return NULL;
					}

					$cells[$row][$column] = $value;
					break;

				case self::RECORD_LABEL :

					$value = self::getString($data, 6);

					if($value === NULL) {
						return NULL;
					}

					$cells[$row][$column] = $value;
					break;

				case self::RECORD_NUMBER :

					if(strlen($data) < 14) {
						return NULL;
					}

					$cells[$row][$column] = unpack('e', $data, 6)[1];
					break;

				case self::RECORD_RK :

					if(strlen($data) < 10) {
						return NULL;
					}

					$cells[$row][$column] = self::getRk(unpack('V', $data, 6)[1]);
					break;

				case self::RECORD_MULRK :

					// Une suite de couples (style, valeur) de six octets, de la colonne lue jusqu'à la dernière, écrite à la fin
					$count = intdiv(strlen($data) - 6, 6);

					for($position = 0; $position < $count; $position++) {
						$cells[$row][$column + $position] = self::getRk(unpack('V', $data, 4 + $position * 6 + 2)[1]);
					}

					break;

				case self::RECORD_FORMULA :

					if(strlen($data) < 14) {
						return NULL;
					}

					// Un résultat qui n'est pas un nombre porte 0xFFFF dans ses deux derniers octets, et son genre dans le
					// premier : 0 un texte, écrit dans le STRING qui suit, 3 un texte vide ; un booléen ou une erreur ne se lit pas
					if(substr($data, 12, 2) === "\xFF\xFF") {

						$formula = (ord($data[6]) === 0) ? [$row, $column] : NULL;

						if(ord($data[6]) === 3) {
							$cells[$row][$column] = '';
						}

					} else {
						$cells[$row][$column] = unpack('e', $data, 6)[1];
					}

					break;

				case self::RECORD_STRING :

					if($formula !== NULL) {

						$value = self::getString($data, 0);

						if($value === NULL) {
							return NULL;
						}

						$cells[$formula[0]][$formula[1]] = $value;
						$formula = NULL;

					}

					break;

			}

		}

		ksort($cells);

		foreach(array_keys($cells) as $row) {
			ksort($cells[$row]);
		}

		return $cells;

	}

	/**
	 * Un nombre RK : un entier signé sur 30 bits, ou les 30 bits de poids fort d'un double, divisé par 100 quand
	 * son premier bit le dit.
	 */
	private static function getRk(int $rk): float {

		if($rk & 0x02) {
			$value = (float)(($rk >> 2) - (($rk & 0x80000000) ? 0x40000000 : 0));
		} else {
			$value = unpack('e', "\x00\x00\x00\x00".pack('V', $rk & 0xFFFFFFFC))[1];
		}

		return ($rk & 0x01) ? $value / 100 : $value;

	}

	/**
	 * Un texte de BIFF8 dont les caractères tiennent sur un octet (premier bit des options à 0, Latin-1) ou sur
	 * deux (UTF-16LE).
	 */
	private static function getCharacters(string $bytes, bool $wide): string {

		return mb_convert_encoding($bytes, 'UTF-8', $wide ? 'UTF-16LE' : 'ISO-8859-1');

	}

	// ShortXLUnicodeString : longueur sur un octet, options, caractères
	private static function getShortString(string $data, int $position): ?string {

		if(strlen($data) < $position + 2) {
			return NULL;
		}

		$length = ord($data[$position]);
		$wide = (bool)(ord($data[$position + 1]) & 0x01);
		$bytes = substr($data, $position + 2, $length * ($wide ? 2 : 1));

		return (strlen($bytes) === $length * ($wide ? 2 : 1)) ? self::getCharacters($bytes, $wide) : NULL;

	}

	// XLUnicodeString : longueur sur deux octets, options, caractères
	private static function getString(string $data, int $position): ?string {

		if(strlen($data) < $position + 3) {
			return NULL;
		}

		$length = unpack('v', $data, $position)[1];
		$wide = (bool)(ord($data[$position + 2]) & 0x01);
		$bytes = substr($data, $position + 3, $length * ($wide ? 2 : 1));

		return (strlen($bytes) === $length * ($wide ? 2 : 1)) ? self::getCharacters($bytes, $wide) : NULL;

	}

	/**
	 * La table des textes partagés (SST), lue sur l'enregistrement et ses CONTINUE. Un texte peut passer d'un
	 * enregistrement au suivant au milieu de ses caractères : le CONTINUE reprend alors par un octet d'options,
	 * qui dit si la suite tient sur un ou deux octets. Les mises en forme et les données phonétiques qui suivent un
	 * texte, elles, passent la frontière sans cet octet.
	 *
	 * @param list<string> $parts
	 * @return list<string>|null
	 */
	private static function getSharedStrings(array $parts): ?array {

		$part = 0;
		$position = 8;

		if(strlen($parts[0]) < 8) {
			return NULL;
		}

		$unique = unpack('V', $parts[0], 4)[1];

		// Lit `$size` octets de suite, d'un enregistrement au suivant au besoin
		$take = function(int $size) use ($parts, &$part, &$position): ?string {

			$bytes = '';

			while($size > 0) {

				if(isset($parts[$part]) === FALSE) {
					return NULL;
				}

				if($position >= strlen($parts[$part])) {
					$part++;
					$position = 0;
					continue;
				}

				$chunk = substr($parts[$part], $position, $size);
				$bytes .= $chunk;
				$position += strlen($chunk);
				$size -= strlen($chunk);

			}

			return $bytes;

		};

		$strings = [];

		for($index = 0; $index < $unique; $index++) {

			$head = $take(3);

			if($head === NULL) {
				return NULL;
			}

			$length = unpack('v', $head)[1];
			$options = ord($head[2]);

			$runs = 0;
			$extension = 0;

			if($options & 0x08) {

				$bytes = $take(2);

				if($bytes === NULL) {
					return NULL;
				}

				$runs = unpack('v', $bytes)[1];

			}

			if($options & 0x04) {

				$bytes = $take(4);

				if($bytes === NULL) {
					return NULL;
				}

				$extension = unpack('V', $bytes)[1];

			}

			$wide = (bool)($options & 0x01);
			$text = '';

			while($length > 0) {

				if(isset($parts[$part]) === FALSE) {
					return NULL;
				}

				// Les caractères s'arrêtent à la fin de l'enregistrement : le suivant reprend par son octet d'options
				if($position >= strlen($parts[$part])) {

					$part++;

					if(isset($parts[$part]) === FALSE or $parts[$part] === '') {
						return NULL;
					}

					$wide = (bool)(ord($parts[$part][0]) & 0x01);
					$position = 1;
					continue;

				}

				$width = $wide ? 2 : 1;
				$available = min($length, intdiv(strlen($parts[$part]) - $position, $width));

				if($available === 0) {
					return NULL;
				}

				$text .= self::getCharacters(substr($parts[$part], $position, $available * $width), $wide);
				$position += $available * $width;
				$length -= $available;

			}

			if($take($runs * 4 + $extension) === NULL) {
				return NULL;
			}

			$strings[] = $text;

		}

		return $strings;

	}

}
?>
