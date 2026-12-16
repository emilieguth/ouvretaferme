<?php
namespace invoicing;

class UnitUi {

	public function getTextByCode(string $code, float $quantity): ?string {

		return match($code) {
			'XPU'         => p("Plateau", "Plateaux", $quantity),
			'BB'          => p("Boîte", "Boîtes", $quantity),
			'XBH'         => p("Bouquet", "Bouquets", $quantity),
			'XBO'         => p("Bouteille", "Bouteilles", $quantity),
			'CLT'         => p("Centilitre", "Centilitres", $quantity),
			'XPC'         => p("Colis", "Colis", $quantity),
			'XPK'         => p("Paquet", "Paquets", $quantity),
			'GRM', 'CTG'  => p("Gramme", "Grammes", $quantity),
			'HUR'         => p("Heure", "Heures", $quantity),
			'KGM'         => p("Kg", "Kg", $quantity),
			'LTR'         => p("Litre", "Litres", $quantity),
			'MLT'         => p("Millilitre", "Millilitres", $quantity),
			'C62'         => p("Unité", "Unités", $quantity),
			'EA'          => p("Unité", "Unités", $quantity),
			'XBG'         => p("Sac", "Sacs", $quantity),
			'TNE'         => p("Tonne", "Tonnes", $quantity),
			default       => NULL,
		};

	}

}
