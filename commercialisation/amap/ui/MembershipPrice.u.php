<?php
namespace amap;

class MembershipPriceUi {

	public static function getNameDefault(): string {
		return s("Cotisation");
	}

	/** Le montant d'un tarif tel que le foyer le lit : un tarif à 0 n'est pas un montant oublié. */
	public static function getAmount(float $amount): string {

		if($amount === 0.0) {
			return s("Gratuit");
		}

		return \util\TextUi::money($amount);

	}

	/**
	 * Le complément qui nomme un tarif dans une phrase, « au tarif Soutien ». Le nom est libre, et beaucoup le disent
	 * déjà (« Tarif réduit », « Plein tarif ») : il se lit alors seul, sans première majuscule, et
	 * « au tarif » s'écrit seulement devant un nom qui ne le dit pas.
	 */
	public static function getAtPrice(string $name): string {

		if(preg_match('/\btarif\b/iu', $name) === 0) {
			return s("au tarif {price}", ['price' => encode($name)]);
		}

		// La majuscule de début de libellé tombe au milieu de la phrase, celle d'un sigle reste.
		if(preg_match('/^\p{Lu}\p{Ll}/u', $name) === 1) {
			$name = mb_strtolower(mb_substr($name, 0, 1)).mb_substr($name, 1);
		}

		// L'élision suit la voyelle, jamais le « h », qui reste aspiré dans « haut tarif ».
		if(preg_match('/^[aeiouyàâäéèêëîïôöùûü]/iu', $name) === 1) {
			return s("à l'{price}", ['price' => encode($name)]);
		}

		return s("au {price}", ['price' => encode($name)]);

	}

	public static function p(string $property): \PropertyDescriber {

		return MembershipPrice::model()->describer($property, [
			'name' => s("Tarif"),
			'amount' => s("Montant")
		]);

	}

}
?>
