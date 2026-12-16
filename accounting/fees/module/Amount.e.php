<?php
namespace fees;

class Amount extends AmountElement {

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

	public function canWrite(): bool {
		return \structure\Structure::getConnected()->canManageAccounting();
	}

	public static function properties(\PropertyList $l): void {

		// Une somme versée au bénéficiaire ne se déclare pas en négatif, le schéma n'ayant pas de borne basse
		$l->property('amountDeclared')
			->addAfterCheck('negative', function(?float $amountDeclared): bool {
				return ($amountDeclared === NULL or $amountDeclared >= 0.0);
			});

	}

}
?>
