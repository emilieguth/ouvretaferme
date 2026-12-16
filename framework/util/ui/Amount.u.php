<?php
namespace util;

/**
 * Common methods for text
 *
 */
class AmountUi {

	public static function fromIncluding(float $including, float $vatRate): float {
		return round($including / (1 + $vatRate / 100), 2);
	}

	public static function vatFromIncluding(float $including, float $vatRate): float {
		return round($including - self::fromIncluding($including, $vatRate), 2);
	}

	/*
	 * Depuis un montant hors taxes, la TVA se calcule d'abord, montant multiplié par le taux puis arrondi au
	 * centime, et le TTC en est la somme : c'est l'arithmétique de EN 16931 (BR-S-09, BR-CO-15), celle que refait
	 * le destinataire d'une facture électronique. Le flottant ne représente pas 1 + taux / 100 : 1,055 y vaut
	 * 1,05499…, et par 1 + taux / 100, 21 € HT à 5,5 % donnent 22,154999…, arrondis à 22,15 € au lieu de 22,16 €.
	 */

	public static function vatFromExcluding(float $excluding, float $vatRate): float {
		return round($excluding * $vatRate / 100, 2);
	}

	public static function fromExcluding(float $excluding, float $vatRate): float {
		return round($excluding + self::vatFromExcluding($excluding, $vatRate), 2);
	}

}
?>
