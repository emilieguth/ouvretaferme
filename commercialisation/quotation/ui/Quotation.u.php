<?php
namespace quotation;

/**
 * Le describer des cotations.
 *
 * Le nom de cette classe est imposé par le framework — dynamicGroup() compose
 * \<package>\<Module>Ui — elle échappe donc au suffixe Ai.
 *
 * Sans lui, un formulaire monté à la main ne pose pas de `data-wrapper`, et un
 * fail de build() ne trouve plus son champ : il tombe dans le bandeau global, ou
 * nulle part si le message n'est pas déclaré.
 */
class QuotationUi {

	public static function url(\structure\Structure $eStructure): string {
		return \structure\StructureUi::urlStructure($eStructure).'/releves-de-prix';
	}

	/**
	 * L'entrée de menu rouvre l'onglet quitté.
	 *
	 * Séparée d'url() et non posée en défaut sur elle : six appelants y accrochent leur propre
	 * chemin — `/export`, `/methode`, `/resultats` — et un défaut qui rend déjà `/resultats` leur
	 * ferait produire `/resultats/methode`.
	 */
	public static function urlView(\structure\Structure $eStructure): string {

		$url = self::url($eStructure);

		return ($eStructure->getView('viewQuotation') === \structure\Member::ALL) ? $url.'/resultats' : $url;

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Quotation::model()->describer($property, [
			'name' => s("Nom"),
			'unit' => s("Unité"),
			'sector' => s("Filière"),
			'plant' => s("Espèce"),
			'seasonMonths' => s("Saison"),
		]);

		switch($property) {

			case 'name' :
				$d->placeholder = s("Panier de légumes");
				break;

			// Le champ de toutes les espèces, sur la recherche du référentiel (`queryPlant`) : la
			// cotation cite une espèce du référentiel, alors que la recherche des espèces du groupe
			// (`/plant/:query`) rend leurs copies, chacune sous un id à elle.
			case 'plant' :
				new \plant\PlantUi()->query($d);
				$d->autocompleteUrl = '/quotation/community:queryPlant';
				$d->autocompleteBody = fn(\util\FormUi $form, Quotation $e) => ['id' => $e['community']['id']];
				break;

			case 'sector' :
				// Les filières dépendent du groupe qui ajoute la cotation : la page les
				// prépare et les pose sur l'élément, comme les unités juste en dessous.
				$d->values = fn(Quotation $e) => $e['sectorValues'] ?? $e->expects(['sectorValues']);
				$d->required = TRUE;
				break;

			case 'seasonMonths' :
				$d->field = function(\util\FormUi $form, Quotation $e) use($d): string {

					$months = [];

					foreach(range(1, 12) as $month) {
						$months[$month] = ['month' => $month, 'checked' => in_array($month, $e['seasonMonths'], TRUE)];
					}

					return \main\DesignUi::getMonthsField($form, $d->name, $months, postEmpty: TRUE);

				};
				break;

			case 'unit' :
				// createDynamicField() rend nativement une propriété élément quand les
				// valeurs sont posées, et gère l'élément vide d'une cotation à créer.
				$d->values = fn(Quotation $e) => $e['unitValues'] ?? $e->expects(['unitValues']);
				$d->required = TRUE;
				break;

		}

		return $d;

	}

}
?>
