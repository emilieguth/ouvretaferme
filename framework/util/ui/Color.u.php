<?php
namespace util;

/**
 * Calculs de couleur des personnalisations : luminance relative et contraste
 * WCAG, encres dérivées d'une couleur choisie.
 *
 * Les seuils, eux, restent chez l'appelant : ce qui est lisible sur un bouton
 * de boutique ne l'est pas forcément dans le corps de texte d'un site.
 */
class ColorUi {

	protected static function parse(string $color): ?array {

		$rgb = sscanf($color, '#%02x%02x%02x');

		if($rgb === NULL or in_array(NULL, $rgb, TRUE)) {
			return NULL;
		}

		return $rgb;

	}

	protected static function toLinear(int $value): float {

		$value /= 255;

		return $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;

	}

	protected static function fromLinear(float $value): int {

		$value = $value <= 0.0031308 ? $value * 12.92 : 1.055 * $value ** (1 / 2.4) - 0.055;

		return (int)round(max(0.0, min(1.0, $value)) * 255);

	}

	protected static function getLuminance(array $rgb): float {

		return 0.2126 * self::toLinear($rgb[0]) + 0.7152 * self::toLinear($rgb[1]) + 0.0722 * self::toLinear($rgb[2]);

	}

	protected static function getRatio(array $rgb, float $luminance): float {

		$value = self::getLuminance($rgb);

		return (max($value, $luminance) + 0.05) / (min($value, $luminance) + 0.05);

	}

	/**
	 * Rapport de contraste WCAG entre une couleur et l'encre posée dessus.
	 *
	 * Rend NULL sur une couleur illisible : à l'appelant de décider si un tel cas
	 * passe, la seule chose sûre étant qu'on ne peut pas le mesurer.
	 */
	public static function getContrast(string $color, bool $isTextBlack): ?float {

		$rgb = self::parse($color);

		if($rgb === NULL) {
			return NULL;
		}

		return self::getRatio($rgb, $isTextBlack ? 0.0 : 1.0);

	}

	/**
	 * Rapport de contraste WCAG entre une couleur et une encre quelconque, et non
	 * seulement le noir ou le blanc purs de `getContrast()`.
	 */
	public static function getContrastWith(string $color, string $ink): ?float {

		$rgb = self::parse($color);
		$rgbInk = self::parse($ink);

		if($rgb === NULL or $rgbInk === NULL) {
			return NULL;
		}

		return self::getRatio($rgb, self::getLuminance($rgbInk));

	}

	public static function getTextOnColor(string $color): string {

		$rgb = self::parse($color);

		if($rgb === NULL) {
			return 'white';
		}

		return self::getLuminance($rgb) > 0.4 ? '#1A1A1A' : 'white';

	}

	/**
	 * La couleur, éclaircie ou foncée pas à pas jusqu'à se lire sur le fond.
	 */
	public static function getInkOnBackground(string $color, string $background): string {

		$rgb = self::parse($color);
		$rgbBackground = self::parse($background);

		if($rgb === NULL or $rgbBackground === NULL) {
			return $color;
		}

		$luminanceBackground = self::getLuminance($rgbBackground);

		$toward = self::getRatio([255, 255, 255], $luminanceBackground) > self::getRatio([0, 0, 0], $luminanceBackground) ? 255 : 0;

		$rgbInk = $rgb;

		for($step = 0; $step < 24 and self::getRatio($rgbInk, $luminanceBackground) < 4.5; $step++) {
			$rgbInk = array_map(fn($c) => (int)round($c + ($toward - $c) * 0.12), $rgbInk);
		}

		return sprintf('#%02X%02X%02X', $rgbInk[0], $rgbInk[1], $rgbInk[2]);

	}

	public static function getInkOnLight(string $color): string {

		return self::getInkOnBackground($color, '#FFFFFF');

	}

	/**
	 * Les variables d'une marque (`.badge`, puce teintée d'une omnibox) dont la teinte est une donnée saisie,
	 * pour son attribut style. Sur une couleur #RRGGBB, rend `--badge-tint`, `--badge-ink` et `--badge-edge`.
	 *
	 * Une autre valeur ne rend `--badge-tint` que si c'est un jeton `var(--…)`, que pose le code (la teinte
	 * par défaut d'un code journal, `var(--secondary)`), et rien sinon : `encode()` protège le HTML, pas le
	 * CSS, et une valeur comme « red; position: fixed » poserait ses propres déclarations. Les teintes
	 * saisies sont des colonnes `color`, que `build()` borne à #RRGGBB.
	 *
	 * Le CSS de la marque dilue la teinte à 14 % dans le blanc pour le fond et la mêle à 66 % de noir pour
	 * l'encre : sur une teinte claire, comme #FFEB3B ou #FFFFFF, l'encre tombe sous 4,5:1 et le liseré plein
	 * du survol sous 3:1. `--badge-edge` est la teinte assombrie jusqu'à tenir 3:1 contre le blanc : le
	 * liseré du survol la prend, et le fond et le liseré de repos la diluent, si bien qu'une marque blanche
	 * garde un fond et un bord. `--badge-ink` est l'encre du CSS assombrie jusqu'à tenir 4,5:1 sur ce fond.
	 * Une teinte qui tient déjà ces seuils les rend inchangées. L'assombrissement garde la teinte : les trois
	 * canaux sont multipliés par un même facteur en lumière linéaire.
	 *
	 * `setBadgeTint()` de lime.js fait le même calcul pour une marque posée en JS, et les deux se changent
	 * ensemble.
	 */
	public static function getBadgeStyle(string $color): string {

		if(preg_match('/^#[0-9a-f]{6}\z/i', $color) === 0) {
			return preg_match('/^var\(--[a-z0-9-]+\)\z/', $color) === 1 ? '--badge-tint: '.$color : '';
		}

		$rgb = self::parse($color);

		$rgbEdge = self::darkenUntil($rgb, 1.0, 3.0);

		// Le fond arrondi vers le bas, donc plus foncé d'un rien que celui que dessine le navigateur : l'encre qui y tient tient sur lui
		$rgbBackground = array_map(fn(int $value) => (int)floor($value * 0.14 + 255 * 0.86), $rgbEdge);
		$rgbInk = self::darkenUntil(array_map(fn(int $value) => (int)round($value * 0.66), $rgb), self::getLuminance($rgbBackground), 4.5);

		return '--badge-tint: '.self::format($rgb).'; --badge-ink: '.self::format($rgbInk).'; --badge-edge: '.self::format($rgbEdge);

	}

	/**
	 * La couleur, assombrie d'un même facteur sur ses trois canaux en lumière linéaire, jusqu'à tenir le
	 * contraste demandé sur un fond plus clair qu'elle.
	 */
	protected static function darkenUntil(array $rgb, float $luminanceBackground, float $ratio): array {

		$luminance = self::getLuminance($rgb);
		$luminanceTarget = ($luminanceBackground + 0.05) / $ratio - 0.05;

		if($luminance <= $luminanceTarget) {
			return $rgb;
		}

		$factor = $luminanceTarget / $luminance;
		$rgbDark = array_map(fn(int $value) => self::fromLinear(self::toLinear($value) * $factor), $rgb);

		// L'arrondi à 8 bits peut rendre un rien de luminance
		while(self::getRatio($rgbDark, $luminanceBackground) < $ratio) {
			$rgbDark = array_map(fn(int $value) => max(0, $value - 1), $rgbDark);
		}

		return $rgbDark;

	}

	protected static function format(array $rgb): string {

		return sprintf('#%02X%02X%02X', $rgb[0], $rgb[1], $rgb[2]);

	}

	/**
	 * L'encre du texte, rapprochée du fond tant qu'elle reste lisible : une
	 * teinte discrète qui tient encore le contraste, plutôt qu'un gris fixe.
	 */
	public static function getMutedOnBackground(string $background, bool $isTextBlack): string {

		$rgbBackground = self::parse($background);

		if($rgbBackground === NULL) {
			return $isTextBlack ? '#6A6A6A' : '#CCCCCC';
		}

		$luminanceBackground = self::getLuminance($rgbBackground);

		$rgbMuted = $isTextBlack ? [17, 17, 17] : [255, 255, 255];

		if(self::getRatio($rgbMuted, $luminanceBackground) < 4.5) {
			return $isTextBlack ? '#6A6A6A' : '#CCCCCC';
		}

		for($step = 0; $step < 24; $step++) {

			$rgbNext = [];

			foreach($rgbMuted as $index => $value) {
				$rgbNext[$index] = (int)round($value + ($rgbBackground[$index] - $value) * 0.08);
			}

			if(self::getRatio($rgbNext, $luminanceBackground) < 4.5) {
				break;
			}

			$rgbMuted = $rgbNext;

		}

		return sprintf('#%02X%02X%02X', $rgbMuted[0], $rgbMuted[1], $rgbMuted[2]);

	}

}
?>
