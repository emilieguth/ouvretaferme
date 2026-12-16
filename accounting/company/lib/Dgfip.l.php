<?php
namespace company;

/**
 * Ce que la DGFiP accepte dans une zone de ses formulaires, quel que soit le canal du dépôt : le jeu de caractères, la
 * longueur des noms et des textes libres, la forme juridique par sa catégorie INSEE. L'écran et les contrôles de saisie
 * le lisent pour refuser ce qui ne partirait pas. Rien n'y lit la base ni l'horloge.
 *
 * Cahier des charges EDI-TVA 2026, vol. IV 4.2.5.2 pour le jeu de caractères et vol. III 3.2.3 pour les zones.
 */
class DgfipLib {

	/* Un nom, une qualité, une ville ou un titulaire de compte tient sur 35 caractères (an..35) */
	const int NAME_LENGTH = 35;

	/* Un texte libre tient dans une à cinq zones de 512 caractères (vol. III 3.2.3.4) */
	const int TEXT_LENGTH = 512;
	const int TEXT_ZONES = 5;

	/* Signes typographiques absents de l'ISO 8859-15, que la saisie produit couramment */
	const array TRANSLITERATIONS = [
		"\u{2018}" => "'", "\u{2019}" => "'", "\u{201C}" => '"', "\u{201D}" => '"',
		"\u{2013}" => '-', "\u{2014}" => '-', "\u{2026}" => '...', "\u{202F}" => ' ',
	];

	/**
	 * Une valeur part si elle s'écrit en ISO 8859-15 et tient dans la longueur de sa donnée, comptée après translittération.
	 */
	public static function fits(string $value, int $length): bool {

		$encoded = self::encode($value);

		return ($encoded !== NULL and strlen($encoded) <= $length);

	}

	/**
	 * Une valeur répartie sur des composants de même longueur, coupée entre deux mots quand c'est possible. La longueur se
	 * compte en ISO 8859-15, et chaque morceau revient en UTF-8.
	 *
	 * @return string[] Vide si la valeur ne s'écrit pas en ISO 8859-15
	 */
	public static function split(string $value, int $length): array {

		$encoded = self::encode($value);

		if($encoded === NULL) {
			return [];
		}

		return array_map(
			fn(string $line) => mb_convert_encoding($line, 'UTF-8', 'ISO-8859-15'),
			explode("\n", wordwrap($encoded, $length, "\n", TRUE))
		);

	}

	/**
	 * Une valeur en ISO 8859-15, syntaxe UNOL (vol. IV 4.2.5.2.1). Les signes typographiques courants sont ramenés à leur
	 * équivalent, et un caractère qui reste hors du jeu ne peut pas partir.
	 */
	public static function encode(string $value): ?string {

		$value = strtr($value, self::TRANSLITERATIONS);
		$encoded = mb_convert_encoding($value, 'ISO-8859-15', 'UTF-8');

		if(mb_convert_encoding($encoded, 'UTF-8', 'ISO-8859-15') !== $value) {
			return NULL;
		}

		return $encoded;

	}

	/**
	 * La forme juridique d'une structure par sa catégorie INSEE, dans la table des formes juridiques et d'exploitation du
	 * volume III commun EDI (EZ26V03C99.txt, l. 1190 et suivantes), que la liasse et la 3519 suivent toutes deux (R-103).
	 * Une catégorie sans code dans la table ne se sert pas : la zone est facultative, et un code inventé vaudrait moins
	 * qu'une zone vide.
	 */
	public static function getLegalForm(?int $category): ?string {

		return match($category) {
			\structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL => 'EI',
			\structure\StructureSetting::CATEGORIE_GAEC => 'GEC',
			5410 => 'SRL',
			5500 => 'SA',
			5710 => 'SAS',
			6317 => 'SCB',
			6597 => 'SEA',
			6598 => 'ARL',
			default => NULL,
		};

	}

}
?>
