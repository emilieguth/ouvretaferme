<?php
namespace quotation;

class Suggestion extends SuggestionElement {

	public function canRead(): bool {
		return TRUE;
	}

	/**
	 * Un prix déclaré par une structure sur une cotation.
	 *
	 * La cotation et le canal étaient jusqu'ici tirés du nom du champ
	 * (`price[<cotation>_<canal>]`) et vérifiés à la main dans le Lib. Les passer
	 * par build() les fait valider une seule fois, pour la page comme pour l'API :
	 * le nom du champ n'est plus qu'une façon d'adresser la ligne, il ne décide
	 * plus de ce qui est recevable.
	 */
	public static function properties(\PropertyList $l): void {

		$l->property('quotation')
			->addAfterCheck('active', function(Quotation $eQuotation): bool {

				return Quotation::model()
					->select(Quotation::getSelection())
					->whereStatus(Quotation::ACTIVE)
					->get($eQuotation);

			});

			// Les bornes métier, que le schéma ne porte pas : il accepte jusqu'à huit
			// chiffres, et un prix au kilo à quatre chiffres est une faute de frappe et
			// non une déclaration. Elles s'appliquaient déjà à l'agrégation
			// (`ReferenceLib`) et au suivi automatique, mais pas à la saisie : un prix
			// hors bornes était donc accepté, enregistré, puis silencieusement écarté de
			// tous les relevés. Ici pour valoir aussi pour le tunnel public et l'API.
		$l->property('price')
			->replaceCheck(fn(float $price): bool => (
				$price >= QuotationSetting::MIN_PRICE and
				$price <= QuotationSetting::MAX_PRICE
			));

	}

}
?>
