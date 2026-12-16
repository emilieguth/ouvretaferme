<?php
namespace entry;

class CrateWeightComplementUi {

	/**
	 * La question du champ tant que le poids d'une caisse manque, le nombre de caisses dit : le poids se dit dans
	 * la phrase, « 3 caisses de 8 kg », et s'écrit sur l'espèce avec la récolte. Tout membre l'écrit, donc
	 * quiconque lit une récolte (`Plant::canRead()`, `HarvestIntentionLib::canWrite()`).
	 */
	public static function getQuestion(\plant\Plant $ePlant): string {
		return s("Combien pèse une caisse {plant} ?", ['plant' => HarvestIntentionUi::of($ePlant['name'])]);
	}

	/**
	 * Le grisé de la place du poids (`CrateWeightComplementLib::getHint()`) : « de ? kg », « ? kg », puis « kg »
	 * derrière le poids en frappe. Ses mots sont ceux que la lecture comprend (`EntrySetting::LINKS`,
	 * `UnitComplementLib::WORDS`), qui ne se traduisent pas plus qu'elle ; « ? » tient la place du poids. Tab et
	 * la flèche prennent un mot à taper tel quel, jamais une place à remplir.
	 */
	public static function getHint(array $hint): array {

		$words = match($hint['place']) {
			CrateWeightComplementLib::HINT_LINK => ['de', '?', 'kg'],
			CrateWeightComplementLib::HINT_WEIGHT => ['?', 'kg'],
			CrateWeightComplementLib::HINT_UNIT => ['kg'],
		};

		return [
			'suffix' => ($hint['space'] ? ' ' : '').implode(' ', $words),
			'takable' => ($hint['place'] === CrateWeightComplementLib::HINT_UNIT),
		];

	}

	/**
	 * Le poids que la récolte écrit sur l'espèce, dans le détail du bouton qui écrit : il vaudra pour les caisses suivantes,
	 * ici comme dans le panneau Consigner.
	 */
	public static function getChange(\plant\Plant $ePlant, float $crateWeight): string {
		return s("Une caisse {plant} pèsera {value} kg", ['plant' => HarvestIntentionUi::of($ePlant['name']), 'value' => \util\TextUi::number($crateWeight, NULL)]);
	}

}
?>
